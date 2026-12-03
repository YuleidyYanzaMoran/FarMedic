<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);

        // Las cookies de sesión las emite también el callback OAuth (grupo `web`,
        // que cifra cookies). Se excluyen para que la API (sin cifrado) las lea
        // tal cual. Siguen protegidas por HttpOnly + Secure + SameSite.
        $middleware->encryptCookies(except: ['auth_token', 'auth_role']);

        // Cabeceras de seguridad (anti-clickjacking, nosniff, CSP de la API).
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
