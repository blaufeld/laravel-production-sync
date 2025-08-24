<?php

namespace Blaufeld\ProductionSync\Tests\Unit;

use Blaufeld\ProductionSync\Services\FileArchiver;
use Blaufeld\ProductionSync\Tests\Support\TestCase;

class FileArchiverTest extends TestCase
{
    protected FileArchiver $archiver;
    protected string $testDir;
    protected string $archivePath;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->archiver = new FileArchiver([
            'sync_directories' => ['storage/test', 'public/test-images'],
        ]);

        $this->testDir = sys_get_temp_dir() . '/file_archiver_test_' . uniqid();
        $this->archivePath = $this->testDir . '/test-archive.tar.gz';
        
        mkdir($this->testDir, 0755, true);
        $this->createTestFiles();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestFiles();
        parent::tearDown();
    }

    protected function createTestFiles(): void
    {
        // Create test directories and files
        $dirs = [
            base_path('storage/test'),
            base_path('public/test-images'),
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }

        // Create test files
        file_put_contents(base_path('storage/test/test-file.txt'), 'Test content');
        file_put_contents(base_path('storage/test/test-data.json'), json_encode(['test' => 'data']));
        file_put_contents(base_path('public/test-images/image.jpg'), 'fake image content');
    }

    protected function cleanupTestFiles(): void
    {
        // Clean up test directories
        $dirs = [
            base_path('storage/test'),
            base_path('public/test-images'),
            $this->testDir,
        ];

        foreach ($dirs as $dir) {
            if (is_dir($dir)) {
                $this->removeDirectory($dir);
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $files = array_diff(scandir($directory), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $directory . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        
        rmdir($directory);
    }

    /** @test */
    public function it_can_create_archive_with_specified_directories()
    {
        $directories = ['storage/test', 'public/test-images'];
        
        $result = $this->archiver->createArchive($this->archivePath, $directories);

        $this->assertTrue($result);
        $this->assertFileExists($this->archivePath);
        $this->assertGreaterThan(0, filesize($this->archivePath));
    }

    /** @test */
    public function it_can_create_archive_with_default_directories()
    {
        $result = $this->archiver->createArchive($this->archivePath);

        $this->assertTrue($result);
        $this->assertFileExists($this->archivePath);
    }

    /** @test */
    public function it_creates_empty_archive_when_no_directories_exist()
    {
        $this->cleanupTestFiles();
        
        $result = $this->archiver->createArchive($this->archivePath, ['nonexistent/dir']);

        $this->assertTrue($result);
        $this->assertFileExists($this->archivePath);
    }

    /** @test */
    public function it_can_extract_archive()
    {
        // Create archive first
        $directories = ['storage/test'];
        $this->archiver->createArchive($this->archivePath, $directories);

        // Remove original files
        $this->removeDirectory(base_path('storage/test'));

        // Extract archive
        $result = $this->archiver->extractArchive($this->archivePath, base_path());

        $this->assertTrue($result);
        $this->assertFileExists(base_path('storage/test/test-file.txt'));
        $this->assertEquals('Test content', file_get_contents(base_path('storage/test/test-file.txt')));
    }

    /** @test */
    public function it_can_get_archive_size()
    {
        $this->archiver->createArchive($this->archivePath, ['storage/test']);

        $size = $this->archiver->getArchiveSize($this->archivePath);

        $this->assertGreaterThan(0, $size);
        $this->assertEquals(filesize($this->archivePath), $size);
    }

    /** @test */
    public function it_returns_zero_size_for_nonexistent_archive()
    {
        $size = $this->archiver->getArchiveSize('/nonexistent/archive.tar.gz');

        $this->assertEquals(0, $size);
    }

    /** @test */
    public function it_can_delete_archive()
    {
        $this->archiver->createArchive($this->archivePath, ['storage/test']);
        $this->assertFileExists($this->archivePath);

        $result = $this->archiver->deleteArchive($this->archivePath);

        $this->assertTrue($result);
        $this->assertFileDoesNotExist($this->archivePath);
    }

    /** @test */
    public function it_returns_true_when_deleting_nonexistent_archive()
    {
        $result = $this->archiver->deleteArchive('/nonexistent/archive.tar.gz');

        $this->assertTrue($result);
    }

    /** @test */
    public function it_can_list_archive_contents()
    {
        $this->archiver->createArchive($this->archivePath, ['storage/test']);

        $contents = $this->archiver->listArchiveContents($this->archivePath);

        $this->assertIsArray($contents);
        $this->assertNotEmpty($contents);
        
        $flatContents = implode(' ', $contents);
        $this->assertStringContainsString('storage/test/test-file.txt', $flatContents);
        $this->assertStringContainsString('storage/test/test-data.json', $flatContents);
    }

    /** @test */
    public function it_returns_empty_array_for_nonexistent_archive_contents()
    {
        $contents = $this->archiver->listArchiveContents('/nonexistent/archive.tar.gz');

        $this->assertIsArray($contents);
        $this->assertEmpty($contents);
    }

    /** @test */
    public function it_creates_output_directory_if_not_exists()
    {
        $newDir = $this->testDir . '/new/nested/directory';
        $archivePath = $newDir . '/archive.tar.gz';

        $result = $this->archiver->createArchive($archivePath, ['storage/test']);

        $this->assertTrue($result);
        $this->assertFileExists($archivePath);
        $this->assertTrue(is_dir($newDir));
    }

    /** @test */
    public function it_throws_exception_on_archive_creation_failure()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to create archive');

        // Try to create archive in a location that would cause tar to fail
        $invalidPath = '/root/restricted/archive.tar.gz';
        $this->archiver->createArchive($invalidPath, ['storage/test']);
    }

    /** @test */
    public function it_throws_exception_on_extraction_failure()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Archive file does not exist');

        $this->archiver->extractArchive('/nonexistent/archive.tar.gz');
    }
}