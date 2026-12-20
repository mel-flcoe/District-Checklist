<?php

use App\Http\Middleware\EnsureDistrictAccess;
use App\Http\Middleware\EnsureDistrictAdmin;
use App\Http\Middleware\EnsureElevatedDistrictAdmin;
use App\Http\Middleware\ValidateEntraJwt;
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
        $middleware->alias([
            'entra.jwt' => ValidateEntraJwt::class,
            'district.admin' => EnsureDistrictAccess::class,
            'district.admin.only' => EnsureDistrictAdmin::class,
            'district.elevated-admin' => EnsureElevatedDistrictAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
