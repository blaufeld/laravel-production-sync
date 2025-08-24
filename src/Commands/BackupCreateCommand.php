<?php

namespace Blaufeld\ProductionSync\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Blaufeld\ProductionSync\Services\DatabaseExporter;
use Blaufeld\ProductionSync\Services\FileArchiver;

class BackupCreateCommand extends Command
{
    protected $signature = 'backup:create 
                            {--sanitize : Apply data sanitization rules}
                            {--database-only : Only backup the database}
                            {--files-only : Only backup files}
                            {--output= : Custom output directory}';

    protected $description = 'Create a backup of database and files';

    public function handle(): int
    {
        $config = Config::get('production-sync');
        $timestamp = now()->format('Y-m-d-His');
        $outputDir = $this->option('output') ?: $config['backup']['storage_path'];
        
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
            file_put_contents($outputDir . '/.gitignore', "*\n");
        }

        $this->info("Creating backup with timestamp: {$timestamp}");

        try {
            $backupFiles = [];

            // Create database backup
            if (!$this->option('files-only')) {
                $this->info('Exporting database...');
                $dbFile = $this->createDatabaseBackup($outputDir, $timestamp, $config);
                if ($dbFile) {
                    $backupFiles['database'] = $dbFile;
                    $this->info("Database backup created: " . basename($dbFile));
                }
            }

            // Create files backup
            if (!$this->option('database-only')) {
                $this->info('Creating files archive...');
                $filesArchive = $this->createFilesBackup($outputDir, $timestamp, $config);
                if ($filesArchive) {
                    $backupFiles['files'] = $filesArchive;
                    $this->info("Files backup created: " . basename($filesArchive));
                }
            }

            // Create manifest file
            $manifestFile = $this->createManifest($outputDir, $timestamp, $backupFiles, $config);
            
            $this->info("Backup completed successfully!");
            $this->info("Manifest file: " . basename($manifestFile));
            
            // Cleanup old backups
            $this->cleanupOldBackups($outputDir, $config);
            
            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Backup failed: " . $e->getMessage());
            return Command::FAILURE;
        }
    }

    protected function createDatabaseBackup(string $outputDir, string $timestamp, array $config): ?string
    {
        $filename = "backup-{$timestamp}.sql";
        $filepath = "{$outputDir}/{$filename}";
        
        $sanitize = $this->option('sanitize') && ($config['sanitization']['enabled'] ?? false);
        
        $exporter = new DatabaseExporter([
            'connection' => $config['database']['connection'] ?? null,
            'exclude_tables' => $config['database']['exclude_tables'] ?? [],
            'chunk_size' => $config['backup']['chunk_size'] ?? 1000,
            'sanitization' => $config['sanitization'] ?? [],
        ]);
        
        if ($exporter->export($filepath, $sanitize)) {
            return $filepath;
        }
        
        return null;
    }

    protected function createFilesBackup(string $outputDir, string $timestamp, array $config): ?string
    {
        $filename = "backup-{$timestamp}-files.tar.gz";
        $filepath = "{$outputDir}/{$filename}";
        
        $archiver = new FileArchiver($config);
        $directories = $config['sync_directories'] ?? [];
        
        if (empty($directories)) {
            $this->warn('No directories configured for file backup');
            return null;
        }
        
        if ($archiver->createArchive($filepath, $directories)) {
            return $filepath;
        }
        
        return null;
    }

    protected function createManifest(string $outputDir, string $timestamp, array $backupFiles, array $config): string
    {
        $filename = "backup-{$timestamp}.json";
        $filepath = "{$outputDir}/{$filename}";
        
        $manifest = [
            'timestamp' => $timestamp,
            'created_at' => now()->toISOString(),
            'environment' => app()->environment(),
            'laravel_version' => app()->version(),
            'database_connection' => $config['database']['connection'] ?? config('database.default'),
            'sanitized' => $this->option('sanitize'),
            'files' => [],
        ];

        foreach ($backupFiles as $type => $file) {
            $manifest['files'][$type] = [
                'path' => $file,
                'size' => file_exists($file) ? filesize($file) : 0,
                'basename' => basename($file),
            ];
        }

        if (isset($backupFiles['files'])) {
            $archiver = new FileArchiver($config);
            $manifest['archived_directories'] = $archiver->listArchiveContents($backupFiles['files']);
        }

        file_put_contents($filepath, json_encode($manifest, JSON_PRETTY_PRINT));
        
        return $filepath;
    }

    protected function cleanupOldBackups(string $outputDir, array $config): void
    {
        $keepCount = $config['backup']['keep_local_backups'] ?? 5;
        
        if ($keepCount <= 0) {
            return;
        }

        $files = glob("{$outputDir}/backup-*.json");
        rsort($files); // Sort by newest first
        
        $filesToDelete = array_slice($files, $keepCount);
        
        foreach ($filesToDelete as $manifestFile) {
            $manifest = json_decode(file_get_contents($manifestFile), true);
            
            // Delete associated backup files
            if (isset($manifest['files'])) {
                foreach ($manifest['files'] as $backupFile) {
                    if (file_exists($backupFile['path'])) {
                        unlink($backupFile['path']);
                    }
                }
            }
            
            // Delete manifest file
            unlink($manifestFile);
        }
        
        if (!empty($filesToDelete)) {
            $this->info("Cleaned up " . count($filesToDelete) . " old backup(s)");
        }
    }
}