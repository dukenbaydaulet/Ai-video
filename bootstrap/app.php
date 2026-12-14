<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [App\Http\Middleware\HandleInertiaRequests::class, App\Http\Middleware\EnsureStudioWorker::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
