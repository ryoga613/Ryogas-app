<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->active()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/password');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->active()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/settings/password');
    }

    // 「ログインしたままにする」のクッキーには、パスワードから作った印も入っている。
    // パスワードを変えると印が合わなくなり、ほかの端末に残った古いクッキーでは入れない
    public function test_old_remember_cookie_stops_working_after_password_change(): void
    {
        $user = User::factory()->active()->create();
        $cookieName = Auth::guard('web')->getRecallerName();
        $cookie = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->getCookie($cookieName)?->getValue();
        $this->assertNotNull($cookie);

        // 変える前は、セッションが切れていても、クッキーだけで入れる
        $this->forgetLogin();
        $this->withCookie($cookieName, $cookie)->get('/dashboard')->assertOk();

        $this->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        $this->forgetLogin();
        $this->withCookie($cookieName, $cookie)->get('/dashboard')->assertRedirect(route('login', absolute: false));
    }

    // セッションが切れた状態にする（クッキーは残る）
    private function forgetLogin(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }
}
