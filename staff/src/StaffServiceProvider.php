<?php

namespace Staff;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Staff\Http\Middleware\StaffFence;
use Staff\Http\Middleware\StaffRole;

/**
 * Regional Head / Sales panel. Everything lives in the staff/ folder;
 * see staff/README.md for the few one-line registrations in existing files.
 */
class StaffServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'staff');

        $router = $this->app['router'];
        $router->aliasMiddleware('staff.role', StaffRole::class);
        $router->pushMiddlewareToGroup('web', StaffFence::class);

        if (!$this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__ . '/../routes/web.php');
        }
    }
}
