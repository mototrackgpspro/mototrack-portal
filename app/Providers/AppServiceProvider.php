<?php namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;

class AppServiceProvider extends ServiceProvider {

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Route::singularResourceParameters(false);

        try {
            $this->app['config']->set('app.name', settings('main_settings.server_name'));
        } catch (\Exception $exception) {}
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        View::addLocation(base_path().'/Tobuli/Views');
        View::addNamespace('admin', base_path().'/Tobuli/Views/Admin');
        View::addNamespace('front', base_path().'/Tobuli/Views/Frontend');

        Blade::withoutDoubleEncoding();

        Paginator::useBootstrap();

        // MotoTrack: with a local read-only copy of the database (DB_READ_HOST), table / column checks must ask the
        // main database (see App\Database\ReadCopyMySqlConnection). Without DB_READ_HOST nothing changes.
        \Illuminate\Database\Connection::resolverFor('mysql', function ($connection, $database, $prefix, $config) {
            return new \App\Database\ReadCopyMySqlConnection($connection, $database, $prefix, $config);
        });
    }
}