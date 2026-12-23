<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    // 開発者に送るリンクにだけ印をつける。期限が切れていてやり直すときも、開発者用のログイン画面へ戻れるようにするため
    public function test_only_reset_link_for_developer_has_the_mark(): void
    {
        Notification::fake();

        $member = User::factory()->active()->create();
        $developer = User::factory()->developer()->create();

        foreach ([[$member, null], [$developer, 'developer']] as [$user, $from]) {
            $this->post('/forgot-password', ['email' => $user->email]);

            Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, $from): bool {
                $url = $notification->toMail($user)->actionUrl;
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                $this->assertSame(url('/reset-password/'.$notification->token), strtok($url, '?'));
                $this->assertSame($user->email, $query['email']);
                $this->assertSame($from, $query['from'] ?? null);

                return true;
            });
        }
    }

    // 登録があってもなくても、同じ文を返す（文がちがうと、その人がいるかがわかってしまう）
    public function test_invalid_token_and_unknown_email_get_the_same_error(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'none@a.test'] as $email) {
            $this->post('/reset-password', [
                'token' => 'dummy', 'email' => $email,
                'password' => 'new-password', 'password_confirmation' => 'new-password',
            ])->assertSessionHasErrors([
                'email' => '再設定のリンクが無効か、期限が切れています。もう一度、パスワードの再設定をやり直してください。',
            ]);
        }
    }

    // 機械で大量に調べたり、メールを送らせたりできないように、2つの送信を合わせて1分に6回まで。
    // 会員登録の回数とは別に数える
    public function test_password_reset_requests_are_limited(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post('/forgot-password', ['email' => "none{$i}@a.test"])->assertRedirect();
            $this->post('/reset-password', ['token' => 'dummy', 'email' => "none{$i}@a.test"])->assertRedirect();
        }

        $this->post('/forgot-password', ['email' => 'none@a.test'])->assertTooManyRequests();
        $this->post('/reset-password', ['token' => 'dummy', 'email' => 'none@a.test'])->assertTooManyRequests();
        $this->post('/register/join', [])->assertRedirect();
    }
}
