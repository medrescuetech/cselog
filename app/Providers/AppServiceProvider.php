<?php

namespace App\Providers;

use App\Support\SiteBoundary;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One site boundary per request: the geometries load once, then stay in memory.
        $this->app->scoped(SiteBoundary::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
    }
}
