<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PendingTest extends TestCase
{
    use RefreshDatabase;

    // 承認待ちの社員が確認メールのリンクを押すと、403 ではなく「管理者の承認を待っています」の画面が出る
    public function test_pending_member_sees_pending_page_after_verifying_email(): void
    {
        $company = Company::factory()->create(['name' => 'A不動産']);
        $member = User::factory()->pending()->unverified()->create(['company_id' => $company->id]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $member->id, 'hash' => sha1($member->email),
        ]);

        $this->actingAs($member)->followingRedirects()->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $this->pendingPage($page, 'member_pending', 'A不動産'));
    }

    // 会社が承認待ちの社長がログインすると、「会社の承認を待っています」の画面が出る
    public function test_founder_of_pending_company_sees_pending_page_after_login(): void
    {
        $company = Company::factory()->pending()->create(['name' => 'A不動産株式会社']);
        $founder = User::factory()->admin()->create(['company_id' => $company->id, 'email' => 'watanabe@a.test']);

        $this->followingRedirects()->post('/login', ['email' => $founder->email, 'password' => 'password'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $this->pendingPage($page, 'company_pending', 'A不動産株式会社'));
    }

    // 会社が止められていると、「この会社は利用を停止しています」の画面が出る
    public function test_member_of_suspended_company_sees_suspended_message(): void
    {
        $company = Company::factory()->create(['status' => CompanyStatus::Suspended, 'name' => 'A不動産']);
        $this->actingAs(User::factory()->active()->create(['company_id' => $company->id]));

        $this->get('/dashboard')->assertRedirect(route('pending', absolute: false));
        $this->get('/pending')->assertInertia(fn (Assert $page) => $this->pendingPage($page, 'company_suspended', 'A不動産'));
    }

    // 使える社員が /pending を開くと、dashboard へ移る
    public function test_users_who_can_use_the_app_are_sent_to_dashboard(): void
    {
        $this->actingAs(User::factory()->active()->create());

        $this->get('/pending')->assertRedirect(route('dashboard', absolute: false));
    }

    // 本人が止められた人は、今は 403（Task 8 でログアウトさせる形にする）
    public function test_suspended_user_gets_forbidden(): void
    {
        $this->actingAs(User::factory()->suspended()->create());

        $this->get('/dashboard')->assertForbidden();
        $this->get('/pending')->assertForbidden();
    }

    // ログインしていない人は、ログインの画面へ
    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/pending')->assertRedirect(route('login', absolute: false));
    }

    private function pendingPage(Assert $page, string $state, string $companyName): Assert
    {
        // 第2引数の false：ファイルがあるかは確かめない。Inertia のテストは resources/js/Pages（大文字）を
        // 探すが、このアプリは resources/js/pages（小文字）なので、Linux のコンテナでは見つからないため
        return $page->component('auth/pending', false)
            ->where('state', $state)
            ->where('companyName', $companyName);
    }
}
