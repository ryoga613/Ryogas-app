<?php

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureUserCanUseApp;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * ログインの入口は2つ。開発者は /developer/login だけ、それ以外の人は /login だけから入れる
 */
class DeveloperLoginTest extends TestCase
{
    use RefreshDatabase;

    private const FAILED = 'メールアドレスかパスワードがちがいます。';

    public function test_developer_can_log_in_only_from_developer_page(): void
    {
        $developer = User::factory()->developer()->create();

        $this->get('/developer/login')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('developer/login'));

        // ふつうのログイン画面からは入れない。開発者だと教えないよう、パスワードちがいと同じ文にする
        $this->login('/login', $developer)->assertSessionHasErrors(['email' => self::FAILED]);
        $this->assertGuest();

        $this->login('/developer/login', $developer)->assertRedirect(route('developer.companies', absolute: false));
        $this->assertAuthenticatedAs($developer);
    }

    public function test_company_users_cannot_log_in_from_developer_page(): void
    {
        foreach ([User::factory()->active(), User::factory()->admin(), User::factory()->pending(), User::factory()->suspended()] as $factory) {
            $this->login('/developer/login', $factory->create())->assertSessionHasErrors(['email' => self::FAILED]);
            $this->assertGuest();
        }
    }

    public function test_wrong_password_is_rejected_on_both_pages(): void
    {
        $this->login('/login', User::factory()->active()->create(), 'wrong')->assertSessionHasErrors(['email' => self::FAILED]);
        $this->login('/developer/login', User::factory()->developer()->create(), 'wrong')->assertSessionHasErrors(['email' => self::FAILED]);
        $this->assertGuest();
    }

    // 停止・却下・報告済みの人は、パスワードが合っていてもログインさせない
    #[DataProvider('unusableStatuses')]
    public function test_unusable_users_cannot_log_in(UserStatus $status): void
    {
        $user = User::factory()->active()->create(['status' => $status]);

        $this->login('/login', $user)->assertSessionHasErrors(['email' => EnsureUserCanUseApp::UNUSABLE_MESSAGE]);
        $this->assertGuest();

        // パスワードがちがう人には、止められていることを教えない
        $this->login('/login', $user, 'wrong')->assertSessionHasErrors(['email' => self::FAILED]);
    }

    /** @return array<string, array{UserStatus}> */
    public static function unusableStatuses(): array
    {
        return [
            '停止' => [UserStatus::Suspended],
            '却下' => [UserStatus::Rejected],
            '報告済み' => [UserStatus::Reported],
        ];
    }

    // 承認待ちの人は、「承認を待っています」の画面を見るためにログインできる
    public function test_pending_user_can_log_in(): void
    {
        $user = User::factory()->pending()->create();

        $this->login('/login', $user)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('pending', absolute: false));
    }

    // 開発者は active だけ。開発者に会社はないので、「会社の管理者に連絡」は出さない
    public function test_only_active_developers_can_log_in(): void
    {
        foreach ([UserStatus::Pending, UserStatus::Suspended] as $status) {
            $developer = User::factory()->developer()->create(['status' => $status]);

            $this->login('/developer/login', $developer)
                ->assertSessionHasErrors(['email' => EnsureUserCanUseApp::DEVELOPER_UNUSABLE_MESSAGE]);
            $this->assertGuest();
        }
    }

    // 失敗の回数は、2つの入口で合わせて数える（別々だと、試せる回数が2倍になる）
    public function test_failed_attempts_are_counted_across_both_pages(): void
    {
        $developer = User::factory()->developer()->create();

        foreach (['/login', '/login', '/login', '/developer/login', '/developer/login'] as $url) {
            $this->login($url, $developer, 'wrong');
        }

        // 6回目は、パスワードが合っていても止まる
        $this->login('/developer/login', $developer);
        $this->assertStringContainsString('ログインの試行回数が多すぎます', session('errors')->first('email'));
        $this->assertGuest();
    }

    // 「ログインしたままにする」は、開発者には使わせない（画面になくても、直接送られることがある）
    public function test_developer_is_never_remembered(): void
    {
        $developer = User::factory()->developer()->create();

        $this->post('/developer/login', ['email' => $developer->email, 'password' => 'password', 'remember' => true])
            ->assertCookieMissing(auth()->guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($developer);
    }

    // ログインせずに開発者の画面を開くと開発者用のログインへ移り、ログインしたら開こうとした画面へ進む
    public function test_guest_on_developer_page_is_sent_to_developer_login(): void
    {
        $this->get('/developer/blocked-emails')->assertRedirect(route('developer.login', absolute: false));
        $this->get('/dashboard')->assertRedirect(route('login', absolute: false));

        $this->get('/developer/blocked-emails');
        $this->login('/developer/login', User::factory()->developer()->create())
            ->assertRedirect(route('developer.blocked-emails', absolute: false));
    }

    public function test_logout_returns_to_own_entrance(): void
    {
        $this->actingAs(User::factory()->developer()->create())->post('/logout')
            ->assertRedirect(route('developer.login', absolute: false));
        $this->assertGuest();

        $this->actingAs(User::factory()->active()->create())->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_developer_returns_to_developer_login_after_password_reset(): void
    {
        Notification::fake();
        $developer = User::factory()->developer()->create();
        $this->post('/forgot-password', ['email' => $developer->email]);

        Notification::assertSentTo($developer, ResetPassword::class, function (ResetPassword $notification) use ($developer): bool {
            $this->post('/reset-password', [
                'token' => $notification->token, 'email' => $developer->email,
                'password' => 'new-password', 'password_confirmation' => 'new-password',
            ])->assertSessionHasNoErrors()->assertRedirect(route('developer.login', absolute: false));

            return true;
        });
    }

    /** @return TestResponse<Response> */
    private function login(string $url, User $user, string $password = 'password'): TestResponse
    {
        return $this->post($url, ['email' => $user->email, 'password' => $password]);
    }
}
