<?php

namespace Blaufeld\ProductionSync\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseExporter
{
    protected Connection $connection;
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->connection = DB::connection($config['connection'] ?? null);
    }

    public function export(string $filePath, bool $sanitize = false): bool
    {
        $handle = fopen($filePath, 'w');
        if (!$handle) {
            throw new \RuntimeException("Cannot create export file: {$filePath}");
        }

        try {
            $this->writeHeader($handle);
            $this->exportTables($handle, $sanitize);
            return true;
        } finally {
            fclose($handle);
        }
    }

    protected function writeHeader($handle): void
    {
        $header = [
            "-- Laravel Production Sync Database Export",
            "-- Generated: " . now()->toDateTimeString(),
            "-- Connection: " . $this->connection->getName(),
            "",
            "SET FOREIGN_KEY_CHECKS=0;",
            "",
        ];

        foreach ($header as $line) {
            fwrite($handle, $line . "\n");
        }
    }

    protected function exportTables($handle, bool $sanitize): void
    {
        $tables = $this->getTablesToExport();
        
        foreach ($tables as $table) {
            $this->exportTable($handle, $table, $sanitize);
        }

        fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
    }

    protected function getTablesToExport(): array
    {
        $allTables = Schema::getTableListing();
        $excludeTables = $this->config['exclude_tables'] ?? [];
        
        return array_diff($allTables, $excludeTables);
    }

    protected function exportTable($handle, string $table, bool $sanitize): void
    {
        fwrite($handle, "\n-- Table: {$table}\n");
        
        // Create table structure
        $createTable = $this->getCreateTableStatement($table);
        fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
        fwrite($handle, $createTable . ";\n\n");

        // Export data
        $this->exportTableData($handle, $table, $sanitize);
    }

    protected function getCreateTableStatement(string $table): string
    {
        $driver = $this->connection->getDriverName();
        
        if ($driver === 'mysql') {
            $result = $this->connection->select("SHOW CREATE TABLE `{$table}`");
            return $result[0]->{'Create Table'};
        }
        
        // For other databases, we'd need different implementations
        throw new \RuntimeException("Database driver {$driver} not yet supported");
    }

    protected function exportTableData($handle, string $table, bool $sanitize): void
    {
        $chunkSize = $this->config['chunk_size'] ?? 1000;
        $totalRows = $this->connection->table($table)->count();
        
        if ($totalRows === 0) {
            return;
        }

        fwrite($handle, "-- Data for table {$table} ({$totalRows} rows)\n");

        $this->connection->table($table)
            ->orderBy($this->getPrimaryKey($table))
            ->chunk($chunkSize, function ($rows) use ($handle, $table, $sanitize) {
                $this->writeInsertStatements($handle, $table, $rows, $sanitize);
            });
    }

    protected function getPrimaryKey(string $table): string
    {
        $columns = Schema::getColumnListing($table);
        
        // Try common primary key names
        $primaryKeys = ['id', 'uuid'];
        foreach ($primaryKeys as $key) {
            if (in_array($key, $columns)) {
                return $key;
            }
        }
        
        // Fall back to first column
        return $columns[0] ?? 'id';
    }

    protected function writeInsertStatements($handle, string $table, $rows, bool $sanitize): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $columns = array_keys((array) $rows->first());
        $columnList = '`' . implode('`, `', $columns) . '`';
        
        fwrite($handle, "INSERT INTO `{$table}` ({$columnList}) VALUES\n");
        
        $values = [];
        foreach ($rows as $row) {
            $rowData = (array) $row;
            
            if ($sanitize) {
                $rowData = $this->sanitizeRow($table, $rowData);
            }
            
            $escapedValues = array_map([$this, 'escapeValue'], $rowData);
            $values[] = '(' . implode(', ', $escapedValues) . ')';
        }
        
        fwrite($handle, implode(",\n", $values) . ";\n\n");
    }

    protected function sanitizeRow(string $table, array $row): array
    {
        $sanitizationRules = $this->config['sanitization']['tables'][$table] ?? [];
        
        foreach ($sanitizationRules as $column => $replacement) {
            if (isset($row[$column])) {
                if ($replacement === null) {
                    unset($row[$column]);
                } else {
                    $row[$column] = $replacement;
                }
            }
        }
        
        return $row;
    }

    protected function escapeValue($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        
        if (is_numeric($value)) {
            return (string) $value;
        }
        
        return "'" . addslashes((string) $value) . "'";
    }
}