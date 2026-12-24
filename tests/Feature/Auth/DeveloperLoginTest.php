<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureUserCanUseApp;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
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
        foreach ([UserStatus::Pending, UserStatus::Suspended, UserStatus::Rejected, UserStatus::Reported] as $status) {
            $developer = User::factory()->developer()->create(['status' => $status]);

            $this->login('/developer/login', $developer)
                ->assertSessionHasErrors(['email' => EnsureUserCanUseApp::DEVELOPER_UNUSABLE_MESSAGE]);
            $this->assertGuest();
        }
    }

    // 使っている途中で止められた開発者は、開発者用のログイン画面で理由を見る
    public function test_suspended_developer_sees_reason_on_developer_login(): void
    {
        $this->actingAs(User::factory()->developer()->suspended()->state(['company_id' => null])->create())
            ->followingRedirects()->get('/developer/companies')
            ->assertInertia(fn (Assert $page) => $page->component('developer/login')
                ->where('accountError', EnsureUserCanUseApp::DEVELOPER_UNUSABLE_MESSAGE));
        $this->assertGuest();
    }

    // 会社が停止中の人も、「利用を停止しています」の画面を見るためにログインできる
    public function test_user_of_suspended_company_can_log_in(): void
    {
        $company = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        $user = User::factory()->active()->create(['company_id' => $company->id]);

        $this->login('/login', $user)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('pending', absolute: false));
    }

    // 会社の人が開発者の画面を開こうとしたあとにログインしても、403 ではなく会社の画面へ進む。
    // それ以外の「開こうとした画面」には、今までどおり進む
    public function test_company_user_is_not_sent_to_developer_page_after_login(): void
    {
        $user = User::factory()->active()->create();

        foreach (['/developer/companies', '/developer/blocked-emails?page=2'] as $url) {
            $this->get($url);
            $this->login('/login', $user)->assertRedirect(route('dashboard', absolute: false));
            $this->post('/logout');
        }

        $this->get('/settings/profile');
        $this->login('/login', $user)->assertRedirect(route('profile.edit', absolute: false));
    }

    // 失敗の返事は、理由に関係なく0.5秒まで待ってから返す。
    // 待たないと、返事の速さの差から、その人がいるか・開発者かどうかを当てられるため。成功したときは待たない
    public function test_failed_logins_wait_until_fixed_time(): void
    {
        $developer = User::factory()->developer()->create();
        $sales = User::factory()->active()->create();
        $suspended = User::factory()->active()->create(['status' => UserStatus::Suspended]);

        foreach ([
            '入口ちがい（開発者）' => ['/login', $developer->email, 'password'],
            '入口ちがい（会社の人）' => ['/developer/login', $sales->email, 'password'],
            'パスワードちがい' => ['/login', $sales->email, 'wrong'],
            'いない人' => ['/login', 'none@a.test', 'password'],
            '停止中' => ['/login', $suspended->email, 'password'],
        ] as $case => [$url, $email, $password]) {
            // Sleep::fake：本当には待たずに、待とうとした時間だけを記録する
            Sleep::fake();
            $this->post($url, ['email' => $email, 'password' => $password])->assertSessionHasErrors('email');

            // テストではパスワードの照合がすぐ終わるので、0.5秒のほとんどを待つ（Laravel の初期値の0.2秒では届かない）
            $waited = 0;
            Sleep::assertSlept(function (CarbonInterval $duration) use (&$waited): bool {
                $waited = $duration->totalMicroseconds;

                return true;
            });
            $this->assertGreaterThan(250000, $waited, $case);
        }

        Sleep::fake();
        $this->login('/login', $sales)->assertSessionHasNoErrors();
        Sleep::assertNeverSlept();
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

    // 止まるのは1分だけ。1分たったら、正しいパスワードでまた入れる
    public function test_login_is_possible_again_after_one_minute(): void
    {
        $this->freezeTime();
        $user = User::factory()->active()->create();
        for ($count = 1; $count <= 5; $count++) {
            $this->login('/login', $user, 'wrong');
        }

        $this->travel(59)->seconds();
        $this->login('/login', $user);
        $this->assertGuest();

        $this->travel(2)->seconds();
        $this->login('/login', $user)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    // 「ログインしたままにする」は、開発者には使わせない（画面になくても、直接送られることがある）
    public function test_developer_is_never_remembered(): void
    {
        $developer = User::factory()->developer()->create();

        $this->post('/developer/login', ['email' => $developer->email, 'password' => 'password', 'remember' => true])
            ->assertCookieMissing(auth()->guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($developer);
    }

    // 会社の人は「ログインしたままにする」を使える
    public function test_company_user_can_be_remembered(): void
    {
        $user = User::factory()->active()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertCookie(auth()->guard('web')->getRecallerName());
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
