<?php

namespace Blaufeld\ProductionSync\Tests\Unit;

use Blaufeld\ProductionSync\Services\DatabaseExporter;
use Blaufeld\ProductionSync\Tests\Support\TestCase;
use Illuminate\Support\Facades\DB;

class DatabaseExporterTest extends TestCase
{
    protected DatabaseExporter $exporter;
    protected string $tempFile;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->exporter = new DatabaseExporter([
            'connection' => 'testing',
            'exclude_tables' => ['cache', 'sessions'],
            'chunk_size' => 10,
            'sanitization' => [
                'tables' => [
                    'users' => [
                        'password' => null,
                        'email' => 'sanitized@example.com',
                    ],
                ],
            ],
        ]);

        $this->tempFile = tempnam(sys_get_temp_dir(), 'db_export_test_');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
        parent::tearDown();
    }

    /** @test */
    public function it_can_export_database_without_sanitization()
    {
        // Insert test data
        DB::table('test_table')->insert([
            ['name' => 'John Doe', 'email' => 'john@example.com'],
            ['name' => 'Jane Doe', 'email' => 'jane@example.com'],
        ]);

        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        $this->assertFileExists($this->tempFile);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringContainsString('Laravel Production Sync Database Export', $content);
        $this->assertStringContainsString('john@example.com', $content);
        $this->assertStringContainsString('jane@example.com', $content);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=0;', $content);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=1;', $content);
    }

    /** @test */
    public function it_can_export_database_with_sanitization()
    {
        // Insert test data
        DB::table('users')->insert([
            [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'password' => 'secret123',
                'remember_token' => 'abc123',
            ],
        ]);

        $result = $this->exporter->export($this->tempFile, true);

        $this->assertTrue($result);
        $this->assertFileExists($this->tempFile);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringContainsString('sanitized@example.com', $content);
        $this->assertStringNotContainsString('john@example.com', $content);
        $this->assertStringNotContainsString('secret123', $content);
        $this->assertStringNotContainsString('abc123', $content);
    }

    /** @test */
    public function it_excludes_configured_tables()
    {
        // Create cache table
        DB::statement('CREATE TABLE cache (id INTEGER PRIMARY KEY, key TEXT, value TEXT)');
        DB::table('cache')->insert(['key' => 'test', 'value' => 'data']);

        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringNotContainsString('CREATE TABLE `cache`', $content);
        $this->assertStringNotContainsString('INSERT INTO `cache`', $content);
    }

    /** @test */
    public function it_creates_proper_sql_structure()
    {
        DB::table('test_table')->insert([
            ['name' => 'Test User', 'email' => 'test@example.com'],
        ]);

        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        
        $content = file_get_contents($this->tempFile);
        
        // Check for proper SQL structure
        $this->assertStringContainsString('DROP TABLE IF EXISTS `test_table`;', $content);
        $this->assertStringContainsString('CREATE TABLE', $content);
        $this->assertStringContainsString('INSERT INTO `test_table`', $content);
        $this->assertStringContainsString('Test User', $content);
    }

    /** @test */
    public function it_handles_empty_tables()
    {
        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        $this->assertFileExists($this->tempFile);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringContainsString('CREATE TABLE', $content);
        $this->assertStringNotContainsString('INSERT INTO', $content);
    }

    /** @test */
    public function it_escapes_special_characters_in_values()
    {
        DB::table('test_table')->insert([
            ['name' => "John's \"Quote\" Test", 'email' => 'john@example.com'],
        ]);

        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringContainsString("John\'s \\\"Quote\\\" Test", $content);
    }

    /** @test */
    public function it_handles_null_values()
    {
        DB::table('users')->insert([
            [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'password' => 'secret',
                'remember_token' => null,
            ],
        ]);

        $result = $this->exporter->export($this->tempFile, false);

        $this->assertTrue($result);
        
        $content = file_get_contents($this->tempFile);
        $this->assertStringContainsString('NULL', $content);
    }

    /** @test */
    public function it_throws_exception_for_invalid_file_path()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot create export file');

        $invalidPath = '/invalid/path/that/does/not/exist/file.sql';
        $this->exporter->export($invalidPath, false);
    }
}