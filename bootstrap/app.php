<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php', // ← هذا مهم
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(HandleCors::class);
//        $middleware->append(\App\Http\Middleware\CorsMiddleware::class);

        // حد عام للطلبات على مسارات api (معرَّف في AppServiceProvider).
        $middleware->throttleApi('api');
        $middleware->appendToGroup('api', \App\Http\Middleware\RecordMobileAppUse::class);

        $middleware->alias([
            'csrf' => \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

