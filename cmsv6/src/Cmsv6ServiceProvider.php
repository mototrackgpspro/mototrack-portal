<?php

namespace Cmsv6;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Registers everything for the CMSV6 module from inside the cmsv6/ folder:
 * config, services, routes, views, artisan commands and the sync schedule.
 */
class Cmsv6ServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/cmsv6.php', 'cmsv6');

        $this->app->singleton(Cmsv6Client::class, function ($app) {
            return new Cmsv6Client($app['config']['cmsv6']);
        });

        $this->app->singleton(DeviceDirectory::class, function ($app) {
            return new DeviceDirectory($app->make(Cmsv6Client::class), $app['config']['cmsv6.device_map'] ?? []);
        });

        $this->app->singleton(VideoUrls::class, function ($app) {
            return new VideoUrls($app->make(Cmsv6Client::class), $app['config']['cmsv6']);
        });
    }

    public function boot()
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'cmsv6');

        if (!$this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__ . '/../routes/web.php');
            Route::middleware('api')->prefix('api')->group(__DIR__ . '/../routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\SyncCommand::class,
                Console\TestCommand::class,
            ]);

            $this->app->booted(function () {
                if (!config('cmsv6.enabled') || !config('cmsv6.sync.enabled')) {
                    return;
                }

                $this->app->make(Schedule::class)
                    ->command('cmsv6:sync')
                    ->everyMinute()
                    ->withoutOverlapping(5)
                    ->onOneServer()   // MotoTrack: several servers - only one may poll, or positions are pushed twice
                    ->runInBackground();
            });
        }
    }
}
