<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\RequireTenantContext;
use App\Http\Middleware\RequireTenantPermission;
use App\Http\Middleware\RequirePlatformPermission;
use App\Http\Middleware\TrackUserSession;
use App\Http\Middleware\RequireLocationAccess;
use App\Http\Middleware\EnsurePasswordLifecycle;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', TrackUserSession::class);
        $middleware->appendToGroup('web', EnsurePasswordLifecycle::class);
        $middleware->alias([
            'tenant.context' => RequireTenantContext::class,
            'tenant.permission' => RequireTenantPermission::class,
            'platform.permission' => RequirePlatformPermission::class,
            'location.access' => RequireLocationAccess::class,
        ]);

        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
