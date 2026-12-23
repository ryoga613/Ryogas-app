<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

// 確認メールの画面で、打ちまちがえたメールアドレスを直す
class CorrectEmailTest extends TestCase
{
    use RefreshDatabase;

    // 会社を登録したばかりの社長。会社が承認待ちなので、プロフィールは開けない
    private function newOwner(): User
    {
        return User::factory()->admin()->unverified()->create([
            'email' => 'typo@a.test',
            'company_id' => Company::factory()->pending()->create()->id,
        ]);
    }

    // 社長・参加した社員・使える人・開発者のだれでも、確認が済むまでは直せる
    public function test_unverified_users_can_correct_their_email(): void
    {
        Notification::fake();
        $users = [
            '社長' => $this->newOwner(),
            '社員' => User::factory()->pending()->unverified()->create(),
            '使える人' => User::factory()->active()->unverified()->create(),
            '開発者' => User::factory()->developer()->unverified()->create(),
        ];

        foreach (array_values($users) as $i => $user) {
            $label = array_keys($users)[$i];

            $this->actingAs($user)->from('/verify-email')->patch('/verify-email', ['email' => " Right{$i}@A.test "])
                ->assertSessionHasNoErrors()
                ->assertRedirect('/verify-email')
                ->assertSessionHas('status', 'verification-email-changed');

            $user = $user->fresh();
            $this->assertSame("right{$i}@a.test", $user->email, $label);
            $this->assertFalse($user->hasVerifiedEmail(), $label);
            // 古いアドレスではなく、直したあとのアドレスに送る
            Notification::assertSentTo($user, VerifyEmail::class, fn ($mail, $channels, User $to): bool => $to->email === "right{$i}@a.test");
        }
    }

    // 直すまえと同じアドレスなら、「変えました」とは言わず、メールだけをもう一度送る
    public function test_same_email_only_resends_mail(): void
    {
        Notification::fake();
        $user = $this->newOwner();

        $this->actingAs($user)->patch('/verify-email', ['email' => 'typo@a.test'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    // ほかの人のアドレス・止めたアドレス・アドレスでない文字には変えられない
    public function test_email_must_be_available(): void
    {
        Notification::fake();
        User::factory()->active()->create(['email' => 'used@a.test']);
        BlockedEmail::query()->create(['email' => 'blocked@a.test']);
        $user = $this->newOwner();

        foreach (['used@a.test', 'BLOCKED@a.test', 'abc', ''] as $email) {
            $this->actingAs($user)->patch('/verify-email', ['email' => $email])->assertSessionHasErrors('email');
        }

        $this->assertSame('typo@a.test', $user->fresh()->email);
        Notification::assertNothingSent();
    }

    // 確認が済んだ人は、ここからは変えられない（変えるのは、使える人だけが開けるプロフィールから）
    public function test_verified_users_cannot_change_email_here(): void
    {
        Notification::fake();
        $user = User::factory()->pending()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/verify-email', ['email' => 'other@a.test'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame('sato@a.test', $user->fresh()->email);
        Notification::assertNothingSent();
    }

    // 停止中の人は、ログインの印が残っていても、変えられない
    public function test_suspended_users_cannot_change_email(): void
    {
        $user = User::factory()->suspended()->unverified()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/verify-email', ['email' => 'other@a.test'])->assertForbidden();

        $this->assertSame('sato@a.test', $user->fresh()->email);
    }

    // メールを送れなくても、アドレスは直る。送れなかったことを画面に出す
    public function test_email_is_corrected_even_if_mail_fails(): void
    {
        Event::listen(MessageSending::class, fn () => throw new RuntimeException('メールサーバーにつながらない'));
        $user = $this->newOwner();

        $this->actingAs($user)->patch('/verify-email', ['email' => 'right@a.test'])
            ->assertSessionHas('status', 'verification-mail-failed');

        $this->assertSame('right@a.test', $user->fresh()->email);
        $this->assertSame(CompanyStatus::Pending, $user->fresh()->company->status);
    }

    // 知らない人のアドレスに、何度もメールを送れないように、1分に6回までにする
    public function test_correcting_email_is_rate_limited(): void
    {
        Notification::fake();
        $user = $this->newOwner();

        foreach (range(1, 6) as $i) {
            $this->actingAs($user)->patch('/verify-email', ['email' => "right{$i}@a.test"])->assertRedirect();
        }

        $this->actingAs($user)->patch('/verify-email', ['email' => 'right7@a.test'])->assertTooManyRequests();
    }
}
