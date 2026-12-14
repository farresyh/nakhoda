<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentCredentialSession;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureRequestIsInternal;
use App\Http\Middleware\EnsureUserBelongsToOrganization;
use App\Http\Middleware\EnsureUserIsLeader;
use App\Http\Middleware\SyncBrowserSessionIndicator;
use App\Support\ChatCompletionRequest;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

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
        $middleware->api(append: [SyncBrowserSessionIndicator::class]);
        $middleware->web(append: [SyncBrowserSessionIndicator::class]);
        // Inside session/encryption, wrapping rejected as well as successful routes.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SyncBrowserSessionIndicator::class);

        // ADR-092: the completion acknowledgement must retain the exact streamed
        // answer. Keep normal trimming for legacy updates and every other route.
        $middleware->trimStrings(except: [
            fn (Request $request) => ChatCompletionRequest::isVersionedCompletion($request),
        ]);

        // ADR-001: API-only app, no web `login` route exists. Without this,
        // an unauthenticated request that doesn't send `Accept:
        // application/json` (a plain browser navigation or curl, not this
        // app's own apiFetch() which always sets that header) makes
        // Illuminate\Auth\Middleware\Authenticate::redirectTo() try
        // route('login') and throw RouteNotFoundException — an uncaught 500
        // instead of the intended 401 (docs/adr.md ADR-072).
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'leader' => EnsureUserIsLeader::class,
            'account.active' => EnsureAccountIsActive::class,
            'credentials.session' => EnsureCurrentCredentialSession::class,
            'credentials.ready' => EnsurePasswordChanged::class,
            'organization' => EnsureUserBelongsToOrganization::class,
            'internal' => EnsureRequestIsInternal::class,
            // docs/adr.md ADR-044 #2.
            'platform_admin' => EnsurePlatformAdmin::class,
            // docs/adr.md ADR-046 #1 / ADR-049 #1.
            'module' => EnsureModuleEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Without this, Laravel's exception handler never forwards reported
        // exceptions to Sentry — only manual Sentry::captureException() calls
        // (e.g. `sentry:test`) would show up, silently missing every real
        // request/queue-job failure in production.
        Integration::handles($exceptions);
    })->create();
