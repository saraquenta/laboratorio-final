<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Render termina TLS en su proxy: forzamos https para que el callback de Google OAuth
        // y los assets se generen siempre con https://
        if (config('app.env') === 'production' || config('peaje.force_https')) {
            URL::forceScheme('https');
        }
        Paginator::useBootstrapFive();
    }
}
