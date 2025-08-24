<?php

namespace Blaufeld\ProductionSync\Tests\Support;

use Blaufeld\ProductionSync\ProductionSyncServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDatabase();
    }

    protected function getPackageProviders($app): array
    {
        return [
            ProductionSyncServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);

        // Override production-sync config for testing
        config()->set('production-sync', [
            'production' => [
                'host'       => 'test-host',
                'user'       => 'test-user',
                'path'       => '/test/path',
                'php_binary' => 'php',
            ],
            'backup' => [
                'storage_path'        => storage_path('test-backups'),
                'keep_local_backups'  => 2,
                'keep_remote_backups' => 1,
                'chunk_size'          => 10,
            ],
            'sync_directories' => [
                'storage/test',
                'public/test-images',
            ],
            'database' => [
                'connection'     => 'testing',
                'exclude_tables' => ['cache', 'sessions'],
            ],
            'sanitization' => [
                'enabled' => true,
                'tables'  => [
                    'users' => [
                        'password' => null,
                        'email'    => 'test@example.com',
                    ],
                ],
            ],
            'local' => [
                'use_ddev'           => false,
                'backup_before_sync' => true,
            ],
        ]);
    }

    protected function setUpDatabase(): void
    {
        $this->artisan('migrate', ['--database' => 'testing']);

        // Create test tables
        $this->app['db']->connection('testing')->getSchemaBuilder()->create('test_table', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->timestamps();
        });

        $this->app['db']->connection('testing')->getSchemaBuilder()->create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });
    }

    protected function createTestDirectories(): void
    {
        $directories = [
            storage_path('test-backups'),
            base_path('storage/test'),
            base_path('public/test-images'),
        ];

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
        }
    }

    protected function cleanupTestDirectories(): void
    {
        $directories = [
            storage_path('test-backups'),
            base_path('storage/test'),
            base_path('public/test-images'),
        ];

        foreach ($directories as $directory) {
            if (is_dir($directory)) {
                $this->removeDirectory($directory);
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        $files = array_diff(scandir($directory), ['.', '..']);

        foreach ($files as $file) {
            $path = $directory . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }

    protected function tearDown(): void
    {
        $this->cleanupTestDirectories();
        parent::tearDown();
    }
}
