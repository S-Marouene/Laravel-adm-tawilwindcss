<?php

// Load application helpers
require_once __DIR__.'/../app/helpers.php';

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        \App\Providers\MailSettingsServiceProvider::class,
    ])
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        using: function () {
            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
        },
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'formateur' => \App\Http\Middleware\FormateurMiddleware::class,
        ]);

        // Trust proxy headers so HTTPS/preview-proxy URLs work (fixed paths for assets)
        $middleware->trustProxies(at: '*');

        $middleware->web(prepend: [
            \App\Http\Middleware\LocalizationMiddleware::class,
        ]);

        // Temporary trainer accounts may only reach the formateur portal.
        $middleware->web(append: [
            \App\Http\Middleware\RestrictFormateurAccess::class,
        ]);

        // Exclude user_locale from encryption so JS-set cookies are readable
        $middleware->encryptCookies(except: [
            'user_locale',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
