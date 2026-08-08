<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // ADR-003: Sanctum SPA cookie auth — required so /api/* requests
        // carrying the Sanctum cookie are treated as stateful, not bearer-token.
        $middleware->statefulApi();

        $middleware->alias([
            'leader' => \App\Http\Middleware\EnsureUserIsLeader::class,
            'account.active' => \App\Http\Middleware\EnsureAccountIsActive::class,
            'internal' => \App\Http\Middleware\EnsureRequestIsInternal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
