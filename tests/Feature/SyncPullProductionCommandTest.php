<?php

namespace Blaufeld\ProductionSync\Tests\Feature;

use Blaufeld\ProductionSync\Services\SshConnector;
use Blaufeld\ProductionSync\Tests\Support\TestCase;
use Illuminate\Support\Facades\DB;

class SyncPullProductionCommandTest extends TestCase
{
    protected string $backupPath;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->backupPath = storage_path('test-backups');
        $this->createTestDirectories();
        
        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0755, true);
        }
    }

    /** @test */
    public function it_fails_when_production_configuration_is_missing()
    {
        // Remove production config
        config(['production-sync.production.host' => null]);

        $this->artisan('sync:pull-production')
            ->expectsOutput('Missing required configuration: production.host')
            ->assertExitCode(1);
    }

    /** @test */
    public function it_fails_when_ssh_connection_fails()
    {
        // Mock SSH connector that fails connection
        $this->app->bind(SshConnector::class, function () {
            $mock = $this->createMock(SshConnector::class);
            $mock->method('testConnection')->willReturn(false);
            return $mock;
        });

        $this->artisan('sync:pull-production')
            ->expectsOutput('Testing SSH connection...')
            ->expectsOutput('Failed to connect to production server. Please check your SSH configuration.')
            ->assertExitCode(1);
    }

    /** @test */
    public function it_prompts_for_confirmation_by_default()
    {
        // Mock successful SSH connection
        $this->app->bind(SshConnector::class, function () {
            $mock = $this->createMock(SshConnector::class);
            $mock->method('testConnection')->willReturn(true);
            return $mock;
        });

        $this->artisan('sync:pull-production')
            ->expectsOutput('Testing SSH connection...')
            ->expectsOutput('SSH connection successful.')
            ->expectsQuestion('Do you want to continue?', false)
            ->expectsOutput('Sync cancelled.')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_can_skip_confirmation_with_force_flag()
    {
        // Create a more comprehensive mock
        $mockSsh = $this->createMock(SshConnector::class);
        
        // Mock SSH connection test
        $mockSsh->method('testConnection')->willReturn(true);
        
        // Mock production backup creation
        $mockSsh->method('executeArtisanCommand')
            ->with('backup:create', $this->anything())
            ->willReturn([
                'success' => true,
                'output' => "Database backup created: backup-test.sql\nFiles backup created: backup-test-files.tar.gz\nManifest file: backup-test.json",
                'error' => '',
                'exit_code' => 0,
            ]);
        
        // Mock file downloads
        $mockSsh->method('downloadFile')->willReturn(true);
        
        // Mock file deletion
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        // Create mock backup files that the command expects to download
        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --force --no-backup')
            ->expectsOutput('Testing SSH connection...')
            ->expectsOutput('Creating production backup...')
            ->expectsOutput('Downloading production backup...')
            ->doesntExpectQuestion('Do you want to continue?')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_creates_local_backup_before_sync()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')->willReturn([
            'success' => true,
            'output' => "Database backup created: backup-test.sql\nManifest file: backup-test.json",
            'error' => '',
            'exit_code' => 0,
        ]);
        $mockSsh->method('downloadFile')->willReturn(true);
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --force')
            ->expectsOutput('Creating local safety backup...')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_can_sync_database_only()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')
            ->with('backup:create', ['sanitize' => false, 'database-only' => true, 'files-only' => false])
            ->willReturn([
                'success' => true,
                'output' => "Database backup created: backup-test.sql\nManifest file: backup-test.json",
                'error' => '',
                'exit_code' => 0,
            ]);
        $mockSsh->method('downloadFile')->willReturn(true);
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --database-only --force --no-backup')
            ->expectsOutput('Creating production backup...')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_can_sync_files_only()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')
            ->with('backup:create', ['sanitize' => false, 'database-only' => false, 'files-only' => true])
            ->willReturn([
                'success' => true,
                'output' => "Files backup created: backup-test-files.tar.gz\nManifest file: backup-test.json",
                'error' => '',
                'exit_code' => 0,
            ]);
        $mockSsh->method('downloadFile')->willReturn(true);
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --files-only --force --no-backup')
            ->expectsOutput('Creating production backup...')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_can_sync_with_sanitization()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')
            ->with('backup:create', ['sanitize' => true, 'database-only' => false, 'files-only' => false])
            ->willReturn([
                'success' => true,
                'output' => "Database backup created: backup-test.sql\nFiles backup created: backup-test-files.tar.gz\nManifest file: backup-test.json",
                'error' => '',
                'exit_code' => 0,
            ]);
        $mockSsh->method('downloadFile')->willReturn(true);
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --sanitize --force --no-backup')
            ->expectsOutput('Creating production backup...')
            ->assertExitCode(0);
    }

    /** @test */
    public function it_handles_production_backup_failure()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')->willReturn([
            'success' => false,
            'output' => '',
            'error' => 'Backup creation failed',
            'exit_code' => 1,
        ]);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->artisan('sync:pull-production --force --no-backup')
            ->expectsOutput('Sync failed: Failed to create production backup: Backup creation failed')
            ->assertExitCode(1);
    }

    /** @test */
    public function it_handles_download_failure()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        $mockSsh->method('executeArtisanCommand')->willReturn([
            'success' => true,
            'output' => "Database backup created: backup-test.sql\nManifest file: backup-test.json",
            'error' => '',
            'exit_code' => 0,
        ]);
        $mockSsh->method('downloadFile')->willReturn(false);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->artisan('sync:pull-production --force --no-backup')
            ->expectsOutput('Sync failed: Failed to download database backup file')
            ->assertExitCode(1);
    }

    protected function createMockBackupFiles(): void
    {
        // Create mock SQL file
        $sqlFile = $this->backupPath . '/backup-test.sql';
        file_put_contents($sqlFile, "-- Mock database backup\nCREATE TABLE test (id INT);");

        // Create mock archive file (just an empty file for testing)
        $archiveFile = $this->backupPath . '/backup-test-files.tar.gz';
        file_put_contents($archiveFile, 'mock archive content');

        // Create mock manifest file
        $manifestFile = $this->backupPath . '/backup-test.json';
        $manifest = [
            'timestamp' => now()->format('Y-m-d-His'),
            'files' => [
                'database' => ['path' => $sqlFile],
                'files' => ['path' => $archiveFile],
            ],
        ];
        file_put_contents($manifestFile, json_encode($manifest));
    }

    /** @test */
    public function it_parses_backup_output_correctly()
    {
        $mockSsh = $this->createMock(SshConnector::class);
        $mockSsh->method('testConnection')->willReturn(true);
        
        $backupOutput = implode("\n", [
            'Creating backup...',
            'Database backup created: backup-20241224-123456.sql',
            'Files backup created: backup-20241224-123456-files.tar.gz',
            'Manifest file: backup-20241224-123456.json',
            'Backup completed successfully!',
        ]);
        
        $mockSsh->method('executeArtisanCommand')->willReturn([
            'success' => true,
            'output' => $backupOutput,
            'error' => '',
            'exit_code' => 0,
        ]);
        $mockSsh->method('downloadFile')->willReturn(true);
        $mockSsh->method('deleteRemoteFile')->willReturn(true);

        $this->app->bind(SshConnector::class, function () use ($mockSsh) {
            return $mockSsh;
        });

        $this->createMockBackupFiles();

        $this->artisan('sync:pull-production --force --no-backup')
            ->expectsOutput('Downloading database: backup-20241224-123456.sql')
            ->expectsOutput('Downloading files: backup-20241224-123456-files.tar.gz')
            ->expectsOutput('Downloading manifest: backup-20241224-123456.json')
            ->assertExitCode(0);
    }
}