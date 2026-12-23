<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

// エラーのときに、英語の画面ではなく、日本語のエラーの画面（pages/errors/error.tsx）を出す（bootstrap/app.php）
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{int}> */
    public static function statuses(): array
    {
        return ['権限がない' => [403], 'ない' => [404], '押しすぎ' => [429], 'アプリの中のエラー' => [500]];
    }

    #[DataProvider('statuses')]
    public function test_error_page_is_shown_and_not_stored(int $status): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/test-error', fn () => abort($status));

        $response = $this->get('/test-error');

        $this->assertErrorPage($response, $status);
        // ログイン中の人が見ると、共有 props の名前とメールアドレスが入るので、ブラウザに保存させない
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    // ない URL でも、だれがログインしているかがわかる（わからないと、ブラウザが「人が変わった」と思って、履歴の鍵を捨ててしまう）
    public function test_unknown_url_shows_error_page_with_user(): void
    {
        $user = User::factory()->active()->create();

        $this->assertErrorPage($this->get('/nai-page'), 404);
        $this->assertErrorPage($this->actingAs($user)->get('/nai/page'), 404)
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $user->id));
    }

    // 開発中は、原因を調べられるように、Laravel のくわしいエラー画面のままにする
    public function test_unexpected_error_shows_details_only_in_debug(): void
    {
        Route::middleware('web')->get('/test-error', fn () => throw new RuntimeException('secret-detail'));
        // 英字にするのは、props の日本語は「\u3072…」の形で HTML に入り、もれても見つけられないため

        config(['app.debug' => true]);
        $this->get('/test-error')->assertStatus(500)->assertSee('secret-detail');

        config(['app.debug' => false]);
        $this->assertErrorPage($this->get('/test-error'), 500)->assertDontSee('secret-detail');
    }

    // 419（時間切れ）は、Inertia の画面にしない。すると、ブラウザの protect-history.ts が気づけず、データを取り直せなくなる
    public function test_expired_request_is_not_an_inertia_page(): void
    {
        Route::middleware('web')->post('/test-error', fn () => abort(419));

        $this->post('/test-error', [], ['X-Inertia' => 'true'])->assertStatus(419)->assertHeaderMissing('X-Inertia');
    }

    // ボタンで送信したときのエラーは、画面を替えない。替えると、入力した文字が消え、URL も送信専用のものに変わって、
    // 読みこみ直せなくなる。印（ヘッダー）をつけて返し、ブラウザの lib/toasts.ts が、もとの画面のまま知らせる
    public function test_failed_submit_keeps_the_page(): void
    {
        config(['app.debug' => false]);

        foreach ([403, 404, 429, 500] as $status) {
            Route::middleware('web')->post("/test-error-{$status}", fn () => abort($status));

            $this->post("/test-error-{$status}", [], ['X-Inertia' => 'true'])->assertStatus($status)
                ->assertHeader('X-Show-As-Toast', 'true')->assertHeaderMissing('X-Inertia');
        }

        // もうない URL への送信も、同じ（新しい版を出したあと、古い画面のままの人がボタンを押したときなど）
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->call($method, '/nai/page', server: ['HTTP_X_INERTIA' => 'true'])->assertNotFound()
                ->assertHeader('X-Show-As-Toast', 'true');
        }

        // 画面を開いたときは、エラーの画面を出す
        $version = (string) app(HandleInertiaRequests::class)->version(request());
        $this->get('/nai/page', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->assertNotFound()
            ->assertHeader('X-Inertia', 'true')->assertHeaderMissing('X-Show-As-Toast');
    }

    // 開発中の 500 は、送信でも、Laravel のくわしい画面を出す（印をつけない）
    public function test_failed_submit_shows_details_while_developing(): void
    {
        config(['app.debug' => true]);
        Route::middleware('web')->post('/test-error', fn () => throw new RuntimeException('secret-detail'));

        $this->post('/test-error', [], ['X-Inertia' => 'true'])->assertStatus(500)
            ->assertHeaderMissing('X-Show-As-Toast')->assertSee('secret-detail');
    }

    // エラーの画面を作れないとき（サーバーで画面のファイルを作り直している間など）は、真っ白にせず、Laravel の画面を出す
    public function test_falls_back_to_plain_page_when_error_page_cannot_be_built(): void
    {
        Vite::useHotFile('nai')->useBuildDirectory('nai');

        $this->get('/nai-page')->assertNotFound()->assertHeaderMissing('X-Inertia')->assertSee('404');
    }

    // JSON をほしがる相手には、画面ではなく JSON を返す
    public function test_json_request_gets_json(): void
    {
        $this->getJson('/nai-page')->assertNotFound()->assertJsonStructure(['message']);
    }

    // 「何秒待てばよいか」などのヘッダーは、画面を差しかえても残す
    public function test_retry_after_header_is_kept(): void
    {
        Route::middleware(['web', 'throttle:1,1'])->get('/test-error', fn () => 'ok');
        $this->get('/test-error')->assertOk();

        $this->assertErrorPage($this->get('/test-error'), 429)->assertHeader('Retry-After');
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    private function assertErrorPage(TestResponse $response, int $status): TestResponse
    {
        return $response->assertStatus($status)
            ->assertInertia(fn (Assert $page) => $page->component('errors/error')->where('status', $status));
    }
}
