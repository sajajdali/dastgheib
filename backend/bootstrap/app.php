<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => [
            \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class,
            \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class,
            'tenant.active',
            'web',
            'auth',
        ]],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->validateCsrfTokens(except: [
            'central-api/*',
            'login',
            'quick-login',
            'logout',
            'api/*',
            'broadcasting/auth',
        ]);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'tenant.active' => \App\Http\Middleware\EnsureTenantIsActive::class,
            'tenant.subscription' => \App\Http\Middleware\EnsureTenantSubscriptionActive::class,
            'central.admin' => \App\Http\Middleware\EnsureCentralAdmin::class,
            'tenant.module' => \App\Http\Middleware\EnsureTenantModuleEnabled::class,
            'report.module' => \App\Http\Middleware\EnsureReportModuleEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
