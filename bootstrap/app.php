<?php

use App\Http\Middleware\EnsureCompanyMember;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureUserCanUseApp;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutWhenPasswordChanged;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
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
            // 画面をブラウザに保存させない。HTML には名前などのデータがそのまま入っているので、
            // 保存されると、ログアウトしたあとに「戻る」で見えてしまう（config/inertia.php の暗号化は、Inertia の履歴にしか効かない）
            'cache.headers:no_store',
        ]);

        // パスワードが変わったら、ログイン中のほかの端末をログアウトさせる（下の auth.session）。
        // 画面を開くたびに、セッションに覚えたパスワードの印と、今のパスワードを比べて、ちがえばログイン画面へ送る
        $middleware->authenticateSessions();

        // ルートで ->middleware('can-use-app') と書けるように、短い名前をつける
        $middleware->alias([
            // authenticateSessions() が使う名前。Laravel のものを、開発者を開発者用のログイン画面へ送るものに差しかえる
            'auth.session' => LogoutWhenPasswordChanged::class,
            'can-use-app' => EnsureUserCanUseApp::class,
            'company-member' => EnsureCompanyMember::class,
            'developer' => EnsureDeveloper::class,
        ]);

        // ログインしていない人の行き先：開発者の画面を開こうとした人は開発者用のログイン、それ以外はふつうのログイン
        $middleware->redirectGuestsTo(
            fn (Request $request): string => $request->is('developer', 'developer/*') ? route('developer.login') : route('login')
        );

        // URL の {company} などを DB から探すのは SubstituteBindings。そのままだと、下の門番より先に動き、
        // 開発者でない人にも「ある ID は 403・ない ID は 404」と、会社があるかどうかがわかってしまう。
        // そこで、門番を SubstituteBindings より先に動かす（書いた順に、SubstituteBindings のすぐ前へ並ぶ）。
        // ログインを確かめる Authenticate は Laravel の並びにもう入っているので、足さない
        foreach ([
            EnsureEmailIsVerified::class,
            EnsureUserCanUseApp::class,
            EnsureCompanyMember::class,
            EnsureDeveloper::class,
        ] as $first) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $first);
        }

        // HandleInertiaRequests は、ログインの確認も含めて、全部の門番より前に置く。
        // DELETE などのあとの移動を 302 から 303（GET で開き直す）に直す係で、門番の外側にいないと、
        // 門番が返す移動（ログイン画面へ、など）を直せず、ブラウザが移動先にも DELETE を送ってしまうため
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: HandleInertiaRequests::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
