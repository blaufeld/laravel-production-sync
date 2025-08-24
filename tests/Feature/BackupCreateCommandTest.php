<?php

namespace Blaufeld\ProductionSync\Tests\Feature;

use Blaufeld\ProductionSync\Tests\Support\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupCreateCommandTest extends TestCase
{
    protected string $backupPath;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->backupPath = storage_path('test-backups');
        $this->createTestDirectories();
        
        // Ensure backup directory exists
        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0755, true);
        }
    }

    /** @test */
    public function it_can_create_full_backup()
    {
        // Insert test data
        DB::table('test_table')->insert([
            ['name' => 'John Doe', 'email' => 'john@example.com'],
        ]);

        $this->artisan('backup:create')
            ->expectsOutput('Creating backup with timestamp: ')
            ->expectsOutput('Exporting database...')
            ->expectsOutput('Creating files archive...')
            ->expectsOutput('Database backup created: ')
            ->expectsOutput('Files backup created: ')
            ->expectsOutput('Backup completed successfully!')
            ->assertExitCode(0);

        // Check that backup files were created
        $files = glob($this->backupPath . '/backup-*.sql');
        $this->assertNotEmpty($files, 'Database backup file should exist');

        $files = glob($this->backupPath . '/backup-*-files.tar.gz');
        $this->assertNotEmpty($files, 'Files backup should exist');

        $files = glob($this->backupPath . '/backup-*.json');
        $this->assertNotEmpty($files, 'Manifest file should exist');
    }

    /** @test */
    public function it_can_create_database_only_backup()
    {
        DB::table('test_table')->insert([
            ['name' => 'John Doe', 'email' => 'john@example.com'],
        ]);

        $this->artisan('backup:create --database-only')
            ->expectsOutput('Exporting database...')
            ->doesntExpectOutput('Creating files archive...')
            ->assertExitCode(0);

        // Check that only database backup was created
        $files = glob($this->backupPath . '/backup-*.sql');
        $this->assertNotEmpty($files);

        $files = glob($this->backupPath . '/backup-*-files.tar.gz');
        $this->assertEmpty($files, 'Files backup should not exist for database-only backup');
    }

    /** @test */
    public function it_can_create_files_only_backup()
    {
        $this->artisan('backup:create --files-only')
            ->expectsOutput('Creating files archive...')
            ->doesntExpectOutput('Exporting database...')
            ->assertExitCode(0);

        // Check that only files backup was created
        $files = glob($this->backupPath . '/backup-*-files.tar.gz');
        $this->assertNotEmpty($files);

        $files = glob($this->backupPath . '/backup-*.sql');
        $this->assertEmpty($files, 'Database backup should not exist for files-only backup');
    }

    /** @test */
    public function it_can_create_sanitized_backup()
    {
        DB::table('users')->insert([
            [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'password' => 'secret123',
                'remember_token' => 'token123',
            ],
        ]);

        $this->artisan('backup:create --sanitize')
            ->expectsOutput('Exporting database...')
            ->assertExitCode(0);

        // Check that backup file contains sanitized data
        $files = glob($this->backupPath . '/backup-*.sql');
        $this->assertNotEmpty($files);
        
        $content = file_get_contents($files[0]);
        $this->assertStringNotContainsString('john@example.com', $content);
        $this->assertStringNotContainsString('secret123', $content);
        $this->assertStringNotContainsString('token123', $content);
    }

    /** @test */
    public function it_creates_manifest_file_with_correct_structure()
    {
        DB::table('test_table')->insert([
            ['name' => 'Test User', 'email' => 'test@example.com'],
        ]);

        $this->artisan('backup:create')
            ->assertExitCode(0);

        $manifestFiles = glob($this->backupPath . '/backup-*.json');
        $this->assertNotEmpty($manifestFiles);

        $manifest = json_decode(file_get_contents($manifestFiles[0]), true);

        // Check manifest structure
        $this->assertArrayHasKey('timestamp', $manifest);
        $this->assertArrayHasKey('created_at', $manifest);
        $this->assertArrayHasKey('environment', $manifest);
        $this->assertArrayHasKey('laravel_version', $manifest);
        $this->assertArrayHasKey('files', $manifest);
        $this->assertArrayHasKey('database', $manifest['files']);
        $this->assertArrayHasKey('files', $manifest['files']);

        // Check file information
        $this->assertArrayHasKey('path', $manifest['files']['database']);
        $this->assertArrayHasKey('size', $manifest['files']['database']);
        $this->assertArrayHasKey('basename', $manifest['files']['database']);
    }

    /** @test */
    public function it_can_use_custom_output_directory()
    {
        $customDir = storage_path('custom-backup-dir');
        
        if (!is_dir($customDir)) {
            mkdir($customDir, 0755, true);
        }

        $this->artisan("backup:create --output={$customDir}")
            ->assertExitCode(0);

        // Check that files were created in custom directory
        $files = glob($customDir . '/backup-*.json');
        $this->assertNotEmpty($files);

        // Cleanup
        array_map('unlink', glob($customDir . '/*'));
        rmdir($customDir);
    }

    /** @test */
    public function it_handles_backup_creation_failure_gracefully()
    {
        // Try to create backup in non-writable directory (simulate failure)
        $this->artisan('backup:create --output=/root/restricted')
            ->expectsOutput('Backup failed:')
            ->assertExitCode(1);
    }

    /** @test */
    public function it_cleans_up_old_backups()
    {
        // Create multiple backups to test cleanup
        for ($i = 0; $i < 3; $i++) {
            $this->artisan('backup:create')
                ->assertExitCode(0);
            
            // Sleep briefly to ensure different timestamps
            usleep(100000); // 0.1 seconds
        }

        // Check that cleanup happened (should keep only 2 based on test config)
        $manifestFiles = glob($this->backupPath . '/backup-*.json');
        $this->assertLessThanOrEqual(2, count($manifestFiles));
    }

    /** @test */
    public function it_handles_empty_database_gracefully()
    {
        $this->artisan('backup:create --database-only')
            ->assertExitCode(0);

        $files = glob($this->backupPath . '/backup-*.sql');
        $this->assertNotEmpty($files);

        // Backup should contain table structure even if no data
        $content = file_get_contents($files[0]);
        $this->assertStringContainsString('CREATE TABLE', $content);
    }

    /** @test */
    public function it_warns_when_no_directories_configured_for_files_backup()
    {
        // Temporarily override config to have no sync directories
        config(['production-sync.sync_directories' => []]);

        $this->artisan('backup:create --files-only')
            ->expectsOutput('No directories configured for file backup')
            ->assertExitCode(0);
    }
}