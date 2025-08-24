<?php

namespace Blaufeld\ProductionSync;

use Illuminate\Support\ServiceProvider;
use Blaufeld\ProductionSync\Commands\BackupCreateCommand;
use Blaufeld\ProductionSync\Commands\SyncPullProductionCommand;

class ProductionSyncServiceProvider extends ServiceProvider
{
    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                BackupCreateCommand::class,
                SyncPullProductionCommand::class,
            ]);
        }

        $this->publishes([
            __DIR__ . '/../config/production-sync.php' => config_path('production-sync.php'),
        ], 'production-sync-config');
    }

    public function register()
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/production-sync.php',
            'production-sync'
        );
    }
}