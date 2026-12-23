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
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
        // 確認メールのリンクの期限が切れていたら、403 の画面ではなく、メールを送り直せる画面へ
        $exceptions->render(fn (InvalidSignatureException $exception, Request $request) => $request->routeIs('verification.verify')
            ? redirect()->route('verification.notice')->with('status', 'verification-link-expired')
            : null);

        // エラーのとき、Laravel の英語の画面ではなく、日本語の画面（pages/errors/error.tsx）を返す。
        // respond は、Laravel がエラーの返事を作ったあとに呼ばれ、それを差しかえられる
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            // 419（時間切れ）は入れない。Inertia の画面にすると、ブラウザの protect-history.ts が気づけず、
            // データを取り直して知らせることができなくなる
            $hasPage = in_array($status, [403, 404, 429, 500], true);
            // 開発中の 500 は、原因を調べられるように、Laravel のくわしい画面のままにする
            $isDebugging = $status === 500 && config()->boolean('app.debug');
            if (! $hasPage || $isDebugging || $request->expectsJson()) {
                return $response;
            }

            // ボタンで送信したとき（Inertia の GET 以外）は、画面を替えない。替えると、入力した文字が消え、
            // URL も送信専用のものに変わって、読みこみ直せなくなる。印をつけて返し、ブラウザの lib/toasts.ts が知らせる
            if ($request->hasHeader('X-Inertia') && ! $request->isMethod('GET')) {
                $response->headers->set('X-Show-As-Toast', 'true');

                return $response;
            }

            try {
                $page = Inertia::render('errors/error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            } catch (Throwable $e) {
                // サーバーで画面のファイルを作り直している間などは、エラーの画面も作れない。
                // ここで止めないと、真っ白な画面になる
                report($e);

                return $response;
            }

            // 429 の「何秒待てばよいか」（Retry-After）など、エラーが持っているヘッダーを移す
            if ($exception instanceof HttpExceptionInterface) {
                $page->headers->add($exception->getHeaders());
            }
            // 共有 props に名前とメールアドレスが入るので、ブラウザに保存させない。
            // 上の cache.headers:no_store は、うまくいった返事（200 番台）にしかつかない
            $page->headers->set('Cache-Control', 'no-store, private');

            return $page;
        });
    })->create();
