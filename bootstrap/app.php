<?php

use App\Http\Middleware\EnsureCompanyMember;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureUserCanUseApp;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;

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

        // URL の {company} などを DB から探すのは SubstituteBindings。そのままだと、下の門番より先に動き、
        // 開発者でない人にも「ある ID は 403・ない ID は 404」と、会社があるかどうかがわかってしまう。
        // そこで、門番を SubstituteBindings より先に動かす（書いた順に、SubstituteBindings のすぐ前へ並ぶ）。
        // HandleInertiaRequests も、門番より前に置く。DELETE などのあとの移動を、302 から 303 に直す係で、
        // 門番の外側にいないと、門番が返す移動（ログイン画面へ、など）を直せないため。
        // Authenticate は Laravel の並びにもう入っているので、足さない
        foreach ([
            HandleInertiaRequests::class,
            EnsureEmailIsVerified::class,
            EnsureUserCanUseApp::class,
            EnsureCompanyMember::class,
            EnsureDeveloper::class,
        ] as $first) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $first);
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
