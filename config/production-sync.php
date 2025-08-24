<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Production Server Configuration
    |--------------------------------------------------------------------------
    */
    'production' => [
        'host'       => env('PRODUCTION_HOST'),
        'user'       => env('PRODUCTION_USER'),
        'path'       => env('PRODUCTION_PATH'),
        'php_binary' => env('PRODUCTION_PHP_BINARY', 'php'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup Configuration
    |--------------------------------------------------------------------------
    */
    'backup' => [
        'storage_path'        => storage_path('backups'),
        'keep_local_backups'  => 5,
        'keep_remote_backups' => 3,
        'chunk_size'          => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync Directories
    |--------------------------------------------------------------------------
    */
    'sync_directories' => [
        'storage/app',
        'public/images',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    */
    'database' => [
        'exclude_tables' => [
            'cache',
            'sessions',
            'jobs',
            'failed_jobs',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Sanitization
    |--------------------------------------------------------------------------
    */
    'sanitization' => [
        'enabled' => true,
        'tables'  => [
            'users' => [
                'password'       => null,
                'remember_token' => null,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Local Development Configuration
    |--------------------------------------------------------------------------
    */
    'local' => [
        'use_ddev'           => true,
        'backup_before_sync' => true,
    ],
];
