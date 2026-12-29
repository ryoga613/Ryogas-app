<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// ホームを開ける人・開けない人
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_home(): void
    {
        $this->actingAs(User::factory()->active()->create());

        $this->get('/')->assertOk();
    }

    // メールアドレスを確かめていない人は、確認の画面へ戻される
    public function test_unverified_users_are_redirected_to_the_verification_notice(): void
    {
        $this->actingAs(User::factory()->active()->unverified()->create());

        $this->get('/')->assertRedirect(route('verification.notice', absolute: false));
    }

    // 承認待ちの社員は、ホームを開けず、「承認待ち」の画面へ移る
    public function test_pending_users_are_redirected_to_the_pending_page(): void
    {
        $this->actingAs(User::factory()->pending()->create());

        $this->get('/')->assertRedirect(route('pending', absolute: false));
    }
}
