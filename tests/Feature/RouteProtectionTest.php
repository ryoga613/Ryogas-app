<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCompanyMember;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureUserCanUseApp;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * 全部のルートを1つずつ見て、守りのミドルウェアがついているかを確かめる。
 * あとで画面を足したとき、ルートのグループの外に書いてしまっても、このテストが落ちて気づける。
 *
 * 「守らなくてよいルート」を許可リストに書き、それ以外は全部守られているかを見る（書き忘れたものが通らないように）。
 * 許可リストは「メソッド＋URI」で持つ。URI だけだと、あとで同じ URI に守りのない POST などを足しても通ってしまうため
 */
class RouteProtectionTest extends TestCase
{
    // ログインしていなくても開けるルート（トップ・死活の確認・ログイン・登録・パスワードを忘れたとき）
    private const PUBLIC = [
        'GET /', 'GET up',
        // どのルートにも合わない URL（404 の画面を出すだけ）
        'GET {fallbackPlaceholder}', 'POST {fallbackPlaceholder}', 'PUT {fallbackPlaceholder}',
        'PATCH {fallbackPlaceholder}', 'DELETE {fallbackPlaceholder}',
        'GET login', 'POST login',
        'GET developer/login', 'POST developer/login',
        'GET register', 'POST register/company', 'POST register/join',
        'GET forgot-password', 'POST forgot-password',
        'GET reset-password/{token}', 'POST reset-password',
        // Laravel が用意する、ファイルを返す・受けとるルート。署名つきの URL でないと 403 になる（ServeFile・ReceiveFile）
        'GET storage/{path}', 'PUT storage/{path}',
    ];

    // ログインは要るが、使えない人も来るルート（ログアウト・メール認証・承認待ち・パスワードの確認）
    private const AUTH_ONLY = [
        'POST logout',
        'GET verify-email', 'PATCH verify-email', 'GET verify-email/{id}/{hash}', 'POST email/verification-notification',
        'GET confirm-password', 'POST confirm-password',
        'GET pending', 'POST pending/join-request',
    ];

    // 自分の設定の画面（会社に関係なく、開発者も使う）。ログインと can-use-app だけでよいのは、この URI だけ。
    // 頭の文字（settings/…）で決めないのは、Task 10・21 で足す会社の設定（settings/members など）が、
    // 会社の画面の守り（verified・company-member）なしで通ってしまうため
    private const PERSONAL_SETTINGS_URIS = [
        'settings', 'settings/profile', 'settings/password',
    ];

    public function test_every_route_is_protected(): void
    {
        $problems = $this->problemsIn(RouteFacade::getRoutes()->getRoutes());

        $this->assertSame([], $problems, "守りのミドルウェアが足りないルートがあります：\n".implode("\n", $problems));
    }

    // このテスト自身が、守りのないルートを本当に見つけられるかを確かめる
    public function test_unprotected_routes_are_detected(): void
    {
        $company = ['web', 'auth', 'verified', 'can-use-app', 'company-member'];

        $routes = [
            // グループの外に書いてしまった会社の画面
            RouteFacade::middleware(['web', 'auth'])->get('test-forgotten', fn () => 'x'),
            // グループの中で、守りを1つ外してしまった画面（withoutMiddleware）
            RouteFacade::middleware($company)->withoutMiddleware('can-use-app')->get('test-excluded', fn () => 'x'),
            // 会社の設定を、自分の設定と同じ守りで書いてしまった画面
            RouteFacade::middleware(['web', 'auth', 'can-use-app'])->get('settings/members', fn () => 'x'),
            // 開発者の画面に developer をつけ忘れた画面
            RouteFacade::middleware(['web', 'auth', 'verified', 'can-use-app'])->get('developer/test', fn () => 'x'),
            // 公開してよい URI に、守りのない別のメソッドを足してしまったもの
            RouteFacade::middleware(['web'])->delete('login', fn () => 'x'),
            // ミドルウェアを別名ではなくクラス名で書いた、正しく守られた画面（見つけてはいけない）
            RouteFacade::middleware([
                'web', Authenticate::class, EnsureEmailIsVerified::class, EnsureUserCanUseApp::class, EnsureCompanyMember::class,
            ])->get('test-by-class', fn () => 'x'),
        ];

        $problems = implode("\n", $this->problemsIn($routes));

        $this->assertStringContainsString('GET test-forgotten に can-use-app がない', $problems);
        $this->assertStringContainsString('GET test-excluded に can-use-app がない', $problems);
        $this->assertStringContainsString('GET settings/members に company-member がない', $problems);
        $this->assertStringContainsString('GET developer/test に developer がない', $problems);
        $this->assertStringContainsString('DELETE login に auth がない', $problems);
        $this->assertStringNotContainsString('test-by-class', $problems);
    }

    /**
     * @param  iterable<Route>  $routes
     * @return list<string>
     */
    private function problemsIn(iterable $routes): array
    {
        $problems = [];

        foreach ($routes as $route) {
            $uri = $route->uri();
            $middleware = $this->middlewareOf($route);

            foreach ($route->methods() as $method) {
                // HEAD は GET といっしょに作られるので、GET で見る
                if ($method === 'HEAD') {
                    continue;
                }

                $key = "{$method} {$uri}";

                if (in_array($key, self::PUBLIC, true)) {
                    continue;
                }

                if (in_array($key, self::AUTH_ONLY, true)) {
                    $this->expect($problems, $key, $middleware, ['auth']);

                    continue;
                }

                // 残りは全部、使える人だけ
                $this->expect($problems, $key, $middleware, ['auth', 'can-use-app']);

                if ($uri === 'developer' || str_starts_with($uri, 'developer/')) {
                    // 開発者の画面：開発者だけ（developers-… のような会社の画面とまちがえないよう、/ まで見る）
                    $this->expect($problems, $key, $middleware, ['verified', 'developer']);
                } elseif (! in_array($uri, self::PERSONAL_SETTINGS_URIS, true)) {
                    // 会社の画面（会社の設定も含む）：メール認証が済んだ、会社の人だけ（開発者は開発者の画面へ移す）
                    $this->expect($problems, $key, $middleware, ['verified', 'company-member']);
                }
            }
        }

        return $problems;
    }

    /**
     * 本当に動くミドルウェアを、別名で返す。
     * Router::gatherRouteMiddleware は、別名とグループ（web など）をクラス名にほどき、withoutMiddleware で外したものを除く。
     * それをこのテストで使う別名にもどして比べる（クラス名で書いたミドルウェアも、正しく認めるため）
     *
     * @return list<string>
     */
    private function middlewareOf(Route $route): array
    {
        $names = [
            Authenticate::class => 'auth',
            EnsureEmailIsVerified::class => 'verified',
            EnsureUserCanUseApp::class => 'can-use-app',
            EnsureCompanyMember::class => 'company-member',
            EnsureDeveloper::class => 'developer',
        ];

        $result = [];
        foreach (app(Router::class)->gatherRouteMiddleware($route) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            // 「クラス名:引数」の引数を取りのぞく
            $class = explode(':', $middleware, 2)[0];
            $result[] = $names[$class] ?? $class;
        }

        return $result;
    }

    /**
     * @param  list<string>  $problems
     * @param  list<string>  $middleware
     * @param  list<string>  $required
     */
    private function expect(array &$problems, string $key, array $middleware, array $required): void
    {
        foreach ($required as $name) {
            if (! in_array($name, $middleware, true)) {
                $problems[] = "{$key} に {$name} がない";
            }
        }
    }
}
