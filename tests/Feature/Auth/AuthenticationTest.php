<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    // スターターキットの新規登録（POST /register）は消した（会社に入っていない社員ができてしまうため）。
    // 画面（GET /register）はあるので、「その URL では POST を受け付けない（405）」になる
    public function test_starter_kit_registration_is_removed(): void
    {
        $this->post('/register', ['name' => 'a', 'email' => 'a@example.com', 'password' => 'password'])->assertMethodNotAllowed();
        $this->assertDatabaseMissing('users', ['email' => 'a@example.com']);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    // チェックなしでログインしたら、前に残っていた「ログインしたままにする」のクッキーを消す。
    // 残しておくと、パスワードを変えたときに、頼んでいない人にも有効なクッキーができてしまう
    public function test_login_without_remember_removes_old_remember_cookie(): void
    {
        $user = User::factory()->active()->create();
        $cookieName = Auth::guard('web')->getRecallerName();

        $this->withCookie($cookieName, 'old-cookie')
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertCookieExpired($cookieName);
    }

    // チェックを入れてログインしたら、前のクッキーが残っていても、新しいクッキーを渡す（消さない）
    public function test_login_with_remember_keeps_remember_cookie(): void
    {
        $user = User::factory()->active()->create();
        $cookieName = Auth::guard('web')->getRecallerName();

        $this->withCookie($cookieName, 'old-cookie')
            ->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertCookieNotExpired($cookieName);
    }
}
