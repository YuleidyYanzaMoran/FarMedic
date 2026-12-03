<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap application services.
     */
    public function boot(): void
    {
        $this->configureSessionSecurity();
    }

    /**
     * Configure cookie-based authentication for Sanctum.
     */
    private function configureSessionSecurity(): void
    {
        Sanctum::getAccessTokenFromRequestUsing(function (Request $request) {
            return $request->cookie(
                config('session_security.cookie.token_name', 'auth_token')
            ) ?: $request->bearerToken();
        });
    }
}