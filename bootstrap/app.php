<?php

use App\Http\Middleware\EnsureCompanyMember;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureUserCanUseApp;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // ルートで ->middleware('can-use-app') と書けるように、短い名前をつける
        $middleware->alias([
            'can-use-app' => EnsureUserCanUseApp::class,
            'company-member' => EnsureCompanyMember::class,
            'developer' => EnsureDeveloper::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
