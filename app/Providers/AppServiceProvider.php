<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Beri tahu Laravel untuk merender tombol pagination menggunakan gaya Bootstrap 5
        Paginator::useBootstrapFive();

        // Paksa skema HTTPS di production / Vercel agar form & OAuth tidak memakai http://
        if ($this->app->environment('production') || isset($_SERVER['VERCEL'])) {
            URL::forceScheme('https');
        }
    }
}