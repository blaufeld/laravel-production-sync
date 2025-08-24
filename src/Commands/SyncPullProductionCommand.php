<?php

namespace Blaufeld\ProductionSync\Commands;

use Blaufeld\ProductionSync\Services\FileArchiver;
use Blaufeld\ProductionSync\Services\SshConnector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Symfony\Component\Process\Process;

class SyncPullProductionCommand extends Command
{
    protected $signature = 'sync:pull-production 
                            {--no-backup : Skip creating local backup before sync}
                            {--database-only : Only sync the database}
                            {--files-only : Only sync files}
                            {--sanitize : Apply data sanitization during sync}
                            {--force : Skip confirmation prompts}';

    protected $description = 'Pull data from production server and sync to local environment';

    protected SshConnector $ssh;

    protected array $config;

    protected string $timestamp;

    public function handle(): int
    {
        $this->config = Config::get('production-sync');
        $this->timestamp = now()->format('Y-m-d-His');

        if (!$this->validateConfiguration()) {
            return Command::FAILURE;
        }

        $this->ssh = new SshConnector($this->config['production']);

        if (!$this->testConnection()) {
            return Command::FAILURE;
        }

        if (!$this->option('force') && !$this->confirmSync()) {
            $this->info('Sync cancelled.');
            return Command::SUCCESS;
        }

        try {
            // Step 1: Create local backup (safety)
            if (!$this->option('no-backup') && $this->config['local']['backup_before_sync']) {
                $this->createLocalBackup();
            }

            // Step 2: Create production backup
            $this->info('Creating production backup...');
            $productionBackupFiles = $this->createProductionBackup();

            // Step 3: Download production backup files
            $this->info('Downloading production backup...');
            $localBackupFiles = $this->downloadProductionBackup($productionBackupFiles);

            // Step 4: Apply the sync
            $this->applySyncToLocal($localBackupFiles);

            // Step 5: Cleanup
            $this->cleanupRemoteBackup($productionBackupFiles);

            $this->info('Production sync completed successfully!');
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Sync failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    protected function validateConfiguration(): bool
    {
        $required = ['production.host', 'production.user', 'production.path'];

        foreach ($required as $key) {
            if (!Config::get("production-sync.{$key}")) {
                $this->error("Missing required configuration: {$key}");
                return false;
            }
        }

        return true;
    }

    protected function testConnection(): bool
    {
        $this->info('Testing SSH connection...');

        if (!$this->ssh->testConnection()) {
            $this->error('Failed to connect to production server. Please check your SSH configuration.');
            return false;
        }

        $this->info('SSH connection successful.');
        return true;
    }

    protected function confirmSync(): bool
    {
        $host = $this->config['production']['host'];

        $this->warn("⚠️  WARNING: This will replace your local data with production data from {$host}");
        $this->warn('   Any local changes will be lost!');

        return $this->confirm('Do you want to continue?', false);
    }

    protected function createLocalBackup(): void
    {
        $this->info('Creating local safety backup...');

        $options = [];
        if ($this->option('database-only')) {
            $options[] = '--database-only';
        }
        if ($this->option('files-only')) {
            $options[] = '--files-only';
        }

        $command = 'backup:create ' . implode(' ', $options);
        $exitCode = $this->call($command);

        if ($exitCode !== 0) {
            throw new \RuntimeException('Failed to create local backup');
        }
    }

    protected function createProductionBackup(): array
    {
        $options = [
            'sanitize'      => $this->option('sanitize'),
            'database-only' => $this->option('database-only'),
            'files-only'    => $this->option('files-only'),
        ];

        $result = $this->ssh->executeArtisanCommand('backup:create', $options);

        if (!$result['success']) {
            throw new \RuntimeException('Failed to create production backup: ' . $result['error']);
        }

        // Parse the output to find backup files
        return $this->parseBackupOutput($result['output']);
    }

    protected function parseBackupOutput(string $output): array
    {
        $files = [];
        $lines = explode("\n", $output);

        foreach ($lines as $line) {
            if (preg_match('/Database backup created: (.+)/', $line, $matches)) {
                $files['database'] = $this->config['production']['path'] . '/storage/backups/' . trim($matches[1]);
            }
            if (preg_match('/Files backup created: (.+)/', $line, $matches)) {
                $files['files'] = $this->config['production']['path'] . '/storage/backups/' . trim($matches[1]);
            }
            if (preg_match('/Manifest file: (.+)/', $line, $matches)) {
                $files['manifest'] = $this->config['production']['path'] . '/storage/backups/' . trim($matches[1]);
            }
        }

        return $files;
    }

    protected function downloadProductionBackup(array $productionFiles): array
    {
        $localFiles = [];
        $localBackupDir = $this->config['backup']['storage_path'];

        if (!is_dir($localBackupDir)) {
            mkdir($localBackupDir, 0755, true);
        }

        foreach ($productionFiles as $type => $remoteFile) {
            $localFile = $localBackupDir . '/' . basename($remoteFile);

            $this->info("Downloading {$type}: " . basename($remoteFile));

            if (!$this->ssh->downloadFile($remoteFile, $localFile)) {
                throw new \RuntimeException("Failed to download {$type} backup file");
            }

            $localFiles[$type] = $localFile;
        }

        return $localFiles;
    }

    protected function applySyncToLocal(array $backupFiles): void
    {
        // Apply database sync
        if (isset($backupFiles['database']) && !$this->option('files-only')) {
            $this->applyDatabaseSync($backupFiles['database']);
        }

        // Apply files sync
        if (isset($backupFiles['files']) && !$this->option('database-only')) {
            $this->applyFilesSync($backupFiles['files']);
        }
    }

    protected function applyDatabaseSync(string $sqlFile): void
    {
        $this->info('Importing database...');

        if ($this->config['local']['use_ddev']) {
            $command = "ddev import-db --file='{$sqlFile}'";
        } else {
            // Fallback to Laravel database import
            $command = 'mysql -h' . config('database.connections.mysql.host') .
                      ' -u' . config('database.connections.mysql.username') .
                      ' -p' . config('database.connections.mysql.password') .
                      ' ' . config('database.connections.mysql.database') .
                      " < '{$sqlFile}'";
        }

        $process = Process::fromShellCommandline($command);
        $process->setTimeout(600);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Failed to import database: ' . $process->getErrorOutput());
        }

        $this->info('Database imported successfully.');
    }

    protected function applyFilesSync(string $archiveFile): void
    {
        $this->info('Extracting files...');

        $archiver = new FileArchiver($this->config);

        if (!$archiver->extractArchive($archiveFile, base_path())) {
            throw new \RuntimeException('Failed to extract files archive');
        }

        $this->info('Files extracted successfully.');
    }

    protected function cleanupRemoteBackup(array $productionFiles): void
    {
        $this->info('Cleaning up remote backup files...');

        foreach ($productionFiles as $remoteFile) {
            $this->ssh->deleteRemoteFile($remoteFile);
        }
    }
}
