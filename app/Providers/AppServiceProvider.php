<?php

namespace App\Providers;

use App\Services\Media\LocalMediaStorage;
use App\Services\Media\MediaStorage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MediaStorage::class, function (): MediaStorage {
            // v1: local disk. Future: switch by config('media.storage_disk').
            return LocalMediaStorage::fromConfig();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
