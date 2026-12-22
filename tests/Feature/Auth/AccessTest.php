<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// だれが、どの画面を開けるか（Task 8）。上から順に「ログイン → メール認証 → 本人の状態 → 会社の状態 → 開発者か」で、ふり分ける
class AccessTest extends TestCase
{
    use RefreshDatabase;

    private const UNUSABLE_MESSAGE = 'このアカウントは使えません。会社の管理者に連絡してください。';

    // 本人が停止・却下・報告された人は、ログアウトして、ログイン画面で理由を見る
    public function test_suspended_rejected_and_reported_users_are_logged_out(): void
    {
        foreach ([UserStatus::Suspended, UserStatus::Rejected, UserStatus::Reported] as $status) {
            $user = User::factory()->active()->create(['status' => $status]);

            $this->actingAs($user)->get('/dashboard')
                ->assertRedirect(route('login', absolute: false))
                ->assertSessionHas('account_error', self::UNUSABLE_MESSAGE);
            $this->assertGuest();
        }
    }

    // ログイン中に管理者がその人を止めたら、次に画面を開いたときにログアウトされ、ログイン画面に理由が出る
    public function test_user_suspended_while_logged_in_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->active()->create();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->followingRedirects()->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->component('auth/login', false)->where('accountError', self::UNUSABLE_MESSAGE));
        $this->assertGuest();
    }

    // 止められた人がログインしても、そのあとの画面でログアウトされ、理由が出る
    public function test_suspended_user_sees_message_after_login(): void
    {
        $user = User::factory()->suspended()->create(['email' => 'suzuki@a.test']);

        $this->followingRedirects()->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertInertia(fn (Assert $page) => $page->component('auth/login', false)->where('accountError', self::UNUSABLE_MESSAGE));
        $this->assertGuest();
    }

    // 停止・却下・報告された人は、設定の画面でも承認待ちの画面でもログアウトされる（PATCH などの書きかえも通さない）
    public function test_unusable_users_cannot_use_settings_or_pending(): void
    {
        foreach ([UserStatus::Suspended, UserStatus::Rejected, UserStatus::Reported] as $status) {
            $user = User::factory()->active()->create(['status' => $status, 'name' => '鈴木 一郎']);

            $this->actingAs($user)->patch('/settings/profile', ['name' => '変えた名前', 'email' => $user->email])
                ->assertRedirect(route('login', absolute: false))
                ->assertSessionHas('account_error', self::UNUSABLE_MESSAGE);
            $this->assertGuest();
            $this->assertSame('鈴木 一郎', $user->refresh()->name, $status->value);

            $this->actingAs($user)->followingRedirects()->get('/pending')
                ->assertInertia(fn (Assert $page) => $page->component('auth/login', false)->where('accountError', self::UNUSABLE_MESSAGE));
            $this->assertGuest();
        }
    }

    // pending の開発者・止められた開発者も、使えない人としてログアウトされる
    public function test_unusable_developers_are_logged_out(): void
    {
        foreach ([UserStatus::Pending, UserStatus::Suspended] as $status) {
            $developer = User::factory()->developer()->create(['status' => $status]);

            $this->actingAs($developer)->get('/developer/companies')
                ->assertRedirect(route('login', absolute: false))
                ->assertSessionHas('account_error', self::UNUSABLE_MESSAGE);
            $this->assertGuest();
        }
    }

    // 開発者は、会社の画面ではなく、開発者の画面へ移る
    public function test_developer_is_sent_from_company_pages_to_developer_page(): void
    {
        $this->actingAs(User::factory()->developer()->create());

        $this->get('/dashboard')->assertRedirect(route('developer.companies', absolute: false));
        $this->get('/pending')->assertRedirect(route('dashboard', absolute: false));
        $this->get('/developer/companies')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('developer/companies', false));
    }

    // 開発者も、自分の設定（プロフィール・パスワード）は開ける
    public function test_developer_can_open_settings(): void
    {
        $this->actingAs(User::factory()->developer()->create());

        $this->get('/settings/profile')->assertOk();
        $this->get('/settings/password')->assertOk();
    }

    // 営業・管理者は、開発者の画面を開けない（全部の会社が見えるので）
    public function test_sales_and_admins_cannot_open_developer_page(): void
    {
        $this->actingAs(User::factory()->active()->create())->get('/developer/companies')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/developer/companies')->assertForbidden();
    }

    // 承認待ちの人・会社が止められた人は、開発者の画面を開こうとしても、承認待ちの画面へ
    public function test_pending_users_are_sent_to_pending_from_developer_page(): void
    {
        $this->actingAs(User::factory()->pending()->create())->get('/developer/companies')
            ->assertRedirect(route('pending', absolute: false));

        $suspendedCompany = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        $this->actingAs(User::factory()->active()->create(['company_id' => $suspendedCompany->id]))
            ->get('/developer/companies')
            ->assertRedirect(route('pending', absolute: false));
    }

    // メール認証の前の開発者は、確認メールの画面へ
    public function test_unverified_developer_is_sent_to_verification_notice(): void
    {
        $this->actingAs(User::factory()->developer()->unverified()->create())
            ->get('/developer/companies')
            ->assertRedirect(route('verification.notice', absolute: false));
    }

    // ログインしたあとの行き先：開発者は開発者の画面、それ以外は dashboard
    public function test_login_redirects_by_kind_of_user(): void
    {
        $developer = User::factory()->developer()->create();
        $this->post('/login', ['email' => $developer->email, 'password' => 'password'])
            ->assertRedirect(route('developer.companies', absolute: false));
        $this->post('/logout');

        $sales = User::factory()->active()->create();
        $this->post('/login', ['email' => $sales->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    // 使える営業・管理者は、会社の画面を開ける
    public function test_active_sales_and_admins_can_open_company_pages(): void
    {
        $this->actingAs(User::factory()->active()->create())->get('/dashboard')->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertOk();
    }

    // 「ログインしたままにする」の印（remember_token）も、ログアウトのときに作り直す。
    // 古いクッキーで、また自動でログインされないようにするため
    public function test_logout_of_unusable_user_cycles_remember_token(): void
    {
        $user = User::factory()->suspended()->create(['remember_token' => 'old-remember-token']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('login', absolute: false));

        $this->assertGuest();
        $this->assertNotSame('old-remember-token', $user->refresh()->remember_token);
    }

    // 会社が承認待ちの社長は、会社の画面も設定の画面も、承認待ちの画面へ
    public function test_founder_of_pending_company_is_sent_to_pending(): void
    {
        $company = Company::factory()->pending()->create();
        $this->actingAs(User::factory()->admin()->create(['company_id' => $company->id]));

        $this->get('/dashboard')->assertRedirect(route('pending', absolute: false));
        $this->get('/settings/profile')->assertRedirect(route('pending', absolute: false));
    }

    // 開発者は、会社の状態に関係なく使える（会社に入っていても、その会社が止められていても）
    public function test_developer_can_use_app_even_if_linked_company_is_suspended(): void
    {
        $company = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        $this->actingAs(User::factory()->developer()->create(['company_id' => $company->id]));

        $this->get('/developer/companies')->assertOk();
    }

    // ログインの前に開こうとしていた画面（intended）があっても、ふるいは変わらない
    public function test_intended_url_does_not_bypass_checks(): void
    {
        // 開発者が会社の画面を開こうとしてログインした → 最後は開発者の画面
        $developer = User::factory()->developer()->create();
        $this->get('/dashboard')->assertRedirect(route('login', absolute: false));
        $this->followingRedirects()->post('/login', ['email' => $developer->email, 'password' => 'password'])
            ->assertInertia(fn (Assert $page) => $page->component('developer/companies', false));
        $this->post('/logout');

        // 営業が開発者の画面を開こうとしてログインした → 403
        $sales = User::factory()->active()->create();
        $this->get('/developer/companies')->assertRedirect(route('login', absolute: false));
        $this->post('/login', ['email' => $sales->email, 'password' => 'password'])
            ->assertRedirect(route('developer.companies', absolute: false));
        $this->get('/developer/companies')->assertForbidden();
    }

    // 承認待ちの画面に、お問い合わせのメールアドレスを出す（設定があるときだけ）
    public function test_pending_page_shows_contact_email_only_when_configured(): void
    {
        $this->actingAs(User::factory()->pending()->create());

        config(['app.contact_email' => 'support@ryogas.test']);
        $this->get('/pending')->assertInertia(fn (Assert $page) => $page->where('contactEmail', 'support@ryogas.test'));

        config(['app.contact_email' => null]);
        $this->get('/pending')->assertInertia(fn (Assert $page) => $page->where('contactEmail', null));
    }

    // 全部の画面に渡す auth.user は、画面で使う列だけ。User を丸ごと渡すと、門番が読みこんだ会社（会社コードなど）や、
    // 本人に見せない列（reported_by など）まで、ブラウザに届いてしまう
    public function test_only_needed_user_columns_are_sent_to_browser(): void
    {
        $visits = [
            '/dashboard' => User::factory()->active()->create(),
            '/pending' => User::factory()->pending()->create(),
            '/developer/companies' => User::factory()->developer()->create(),
        ];

        foreach ($visits as $url => $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertInertia(function (Assert $page) use ($url, $user) {
                $sent = $page->toArray()['props']['auth']['user'];

                $this->assertSame(['id', 'name', 'email', 'email_verified_at', 'role'], array_keys($sent), $url);
                $this->assertSame($user->name, $sent['name'], $url);
            });
        }
    }
}
