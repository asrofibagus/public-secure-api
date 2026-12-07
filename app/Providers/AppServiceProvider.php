<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        /*
         * Placeholder guard API. Validasi Bearer JWT akan diimplementasikan
         * bersama league/oauth2-server; sampai saat itu semua request API
         * yang memakai guard ini dianggap unauthenticated.
         */
        Auth::viaRequest('jwt', fn (Request $request) => null);
    }
}
