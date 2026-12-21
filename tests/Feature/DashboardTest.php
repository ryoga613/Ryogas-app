<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $this->actingAs($user = User::factory()->active()->create());

        $this->get('/dashboard')->assertOk();
    }

    // メールアドレスを確かめていない人は、確認の画面へ戻される
    public function test_unverified_users_are_redirected_to_the_verification_notice(): void
    {
        $this->actingAs(User::factory()->active()->unverified()->create());

        $this->get('/dashboard')->assertRedirect(route('verification.notice', absolute: false));
    }

    // 承認待ちの社員は、dashboard を開けず、「承認待ち」の画面へ移る
    public function test_pending_users_are_redirected_to_the_pending_page(): void
    {
        $this->actingAs(User::factory()->pending()->create());

        $this->get('/dashboard')->assertRedirect(route('pending', absolute: false));
    }
}
