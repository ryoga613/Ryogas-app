<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ログインまわりの画面が、正しい URL で開けるか
 */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function guestPages(): array
    {
        return [
            'ログイン' => ['/login', 'auth/login'],
            '会員登録' => ['/register', 'auth/register'],
            'パスワードを忘れた' => ['/forgot-password', 'auth/forgot-password'],
            'パスワードの再設定' => ['/reset-password/dummy', 'auth/reset-password'],
        ];
    }

    #[DataProvider('guestPages')]
    public function test_guest_can_open_page(string $url, string $component): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
    }

    // ログイン中の人は、会員登録の画面を開けない（登録すると、別の人に切りかわってしまうため）
    public function test_logged_in_user_cannot_open_register_page(): void
    {
        $this->actingAs(User::factory()->active()->create());

        $this->get('/register')->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_unverified_user_sees_verify_email_page(): void
    {
        $this->actingAs(User::factory()->active()->unverified()->create());

        $this->get('/verify-email')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/verify-email'));
    }

    // ログアウトしたあとに「戻る」を押しても、前の画面の中身が見えないようにする。
    // 履歴はどの画面でも暗号化し、ログイン画面が出たら、その鍵をブラウザに捨てさせる
    public function test_history_is_encrypted_and_login_pages_throw_away_the_key(): void
    {
        foreach (['/login', '/developer/login'] as $url) {
            $page = $this->get($url)->assertOk()->inertiaPage();
            $this->assertTrue($page['encryptHistory']);
            $this->assertTrue($page['clearHistory']);
        }

        // ログイン中の画面では捨てない（捨てると、「戻る」のたびにサーバーに聞き直すことになる）
        $page = $this->actingAs(User::factory()->active()->create())->get('/dashboard')->assertOk()->inertiaPage();
        $this->assertTrue($page['encryptHistory']);
        $this->assertFalse($page['clearHistory']);
    }

    // 画面の HTML には、名前などのデータがそのまま入っている。ブラウザに保存させると、
    // ログアウトしたあとに「戻る」で見えてしまうので、どの画面にも no-store（保存しない）をつける
    public function test_pages_are_not_stored_by_browser(): void
    {
        $this->assertTrue($this->get('/login')->assertOk()->baseResponse->headers->hasCacheControlDirective('no-store'));

        $this->actingAs(User::factory()->admin()->create());
        foreach (['/dashboard', '/settings/members', '/settings/profile'] as $url) {
            $this->assertTrue($this->get($url)->assertOk()->baseResponse->headers->hasCacheControlDirective('no-store'), $url);
        }

        $this->actingAs(User::factory()->developer()->create());
        $this->assertTrue($this->get('/developer/companies')->assertOk()->baseResponse->headers->hasCacheControlDirective('no-store'));
    }

    // 「/」には画面を置かず、/dashboard へ送る。そこから先は、/dashboard の門番がその人に合った画面へ送る
    public function test_root_leads_each_person_to_their_own_page(): void
    {
        $this->followingRedirects()->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));

        $this->actingAs(User::factory()->active()->create())->followingRedirects()->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('dashboard'));

        $this->actingAs(User::factory()->developer()->create())->followingRedirects()->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('developer/companies'));
    }

    // 開発者用のログイン画面から来た人だけ、「ログインに戻る」の行き先を開発者用の画面にする
    public function test_forgot_password_page_knows_where_to_go_back(): void
    {
        $this->get('/forgot-password')
            ->assertInertia(fn (Assert $page) => $page->where('fromDeveloper', false));
        $this->get('/forgot-password?from=developer')
            ->assertInertia(fn (Assert $page) => $page->where('fromDeveloper', true));
        // 決めた言葉のほかは、ふつうの画面から来たのと同じ扱いにする
        $this->get('/forgot-password?from[]=developer')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('fromDeveloper', false));
    }

    // 開発者に送ったリンクの印を、「やり直す」のリンクに引きつぐ。
    // メールアドレスから開発者かを調べると、ほかの人にもわかってしまうので、印がなければ開発者でも false のまま
    public function test_reset_password_page_takes_over_the_mark(): void
    {
        $email = urlencode(User::factory()->developer()->create()->email);

        $this->get("/reset-password/dummy?email={$email}&from=developer")
            ->assertInertia(fn (Assert $page) => $page->where('fromDeveloper', true));
        $this->get("/reset-password/dummy?email={$email}")
            ->assertInertia(fn (Assert $page) => $page->where('fromDeveloper', false));
    }

    // メールを送ったあとも、戻るリンクの行き先は変わらない
    public function test_forgot_password_keeps_the_way_back_after_sending(): void
    {
        $this->from('/forgot-password?from=developer')
            ->followingRedirects()
            ->post('/forgot-password', ['email' => 'none@a.test'])
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/forgot-password')
                ->where('fromDeveloper', true)
                // 登録があるかどうかを教えない文にする
                ->where('status', '登録のあるメールアドレスなら、再設定のメールを送りました。'));
    }
}
