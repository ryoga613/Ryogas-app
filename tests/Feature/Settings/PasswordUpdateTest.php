<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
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
            ->assertRedirect('/settings/password')
            ->assertInertiaFlash('success', 'パスワードを変えました。');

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

        // 変える前は、セッションが切れていても、クッキーだけで入れる。
        // 返事にこのクッキーの名前がない＝「消す」という命令も出ていないので、次も入れる
        $this->forgetLogin();
        $this->withCookie($cookieName, $cookie)->get('/dashboard')->assertOk()->assertCookieMissing($cookieName);

        $this->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        $this->forgetLogin();
        $this->withCookie($cookieName, $cookie)->get('/dashboard')->assertRedirect(route('login', absolute: false));
    }

    // パスワードを変えた本人の端末は、ログインしたまま。「ログインしたままにする」のクッキーも新しくなる
    public function test_device_that_changed_password_stays_logged_in(): void
    {
        $user = User::factory()->active()->create();
        $cookieName = Auth::guard('web')->getRecallerName();
        $oldCookie = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->getCookie($cookieName)?->getValue();
        $this->assertNotNull($oldCookie);

        $newCookie = $this->withCookie($cookieName, $oldCookie)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors()->getCookie($cookieName)?->getValue();
        $this->assertNotNull($newCookie);

        Auth::forgetGuards();
        $this->get('/settings/password')->assertOk();

        // セッションが切れても、新しいクッキーで入れる
        $this->forgetLogin();
        $this->withCookie($cookieName, $newCookie)->get('/settings/password')->assertOk();
    }

    // 「ログインしたままにする」を使っていない人に、そのクッキーを勝手に渡さない
    public function test_remember_cookie_is_not_given_to_those_who_did_not_ask(): void
    {
        $user = User::factory()->active()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors()->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    // ほかの端末でパスワードが変わったら、この端末は次に画面を開いたときにログアウトになり、自分のログイン画面へ移る
    public function test_other_devices_are_logged_out_after_password_change(): void
    {
        $member = User::factory()->active()->create();
        $developer = User::factory()->developer()->create();

        // 開発者は、URL が developer/ で始まらない画面でも、開発者用のログイン画面へ（ふつうのログイン画面からは入れないため）
        foreach ([
            [$member, '/login', '/dashboard', 'login'],
            [$developer, '/developer/login', '/developer/companies', 'developer.login'],
            [$developer, '/developer/login', '/settings/password', 'developer.login'],
        ] as [$user, $loginUrl, $page, $loginRoute]) {
            $user->update(['password' => Hash::make('password')]);
            $this->post($loginUrl, ['email' => $user->email, 'password' => 'password']);
            Auth::forgetGuards();
            $this->get($page)->assertOk();

            // ほかの端末で変えた
            $user->update(['password' => Hash::make('new-password')]);

            Auth::forgetGuards();
            $this->get($page)->assertRedirect(route($loginRoute, absolute: false));
            $this->assertGuest();
        }
    }

    // セッションが切れた状態にする（クッキーは残る）
    private function forgetLogin(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
        // テストでは、前の返事で渡したクッキーが送る列に残り、次の返事にもついてしまうので、空にする（本番では毎回空から始まる）
        Cookie::flushQueuedCookies();
    }
}
