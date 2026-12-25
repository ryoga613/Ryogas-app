<?php

namespace Tests\Feature\Settings;

use App\Enums\CompanyStatus;
use App\Http\Requests\Settings\ProfileUpdateRequest;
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

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->active()->create();

        $response = $this
            ->actingAs($user)
            ->get('/settings/profile');

        $response->assertOk();
    }

    // 使えない人（承認待ち・停止中・会社が止まっている）は、プロフィールを開けず、変えられない
    public function test_users_who_cannot_use_the_app_cannot_open_or_update_profile(): void
    {
        $suspendedCompany = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        // 承認待ち・会社が停止の人は「承認待ち」の画面へ、本人が停止中の人はログアウトしてログイン画面へ
        $users = [
            '承認待ち' => [User::factory()->pending()->create(['email' => 'pending@a.test']), 'pending'],
            '停止中' => [User::factory()->suspended()->create(['email' => 'suspended@a.test']), 'login'],
            '会社が停止' => [User::factory()->active()->create(['email' => 'stopped@a.test', 'company_id' => $suspendedCompany->id]), 'pending'],
        ];

        foreach ($users as $label => [$user, $expected]) {
            $show = $this->actingAs($user)->get('/settings/profile');
            $update = $this->actingAs($user)->patch('/settings/profile', ['name' => '変えた名前', 'email' => 'changed@a.test']);

            foreach ([$show, $update] as $response) {
                $response->assertRedirect(route($expected, absolute: false));
            }
            $this->assertNotSame('changed@a.test', $user->refresh()->email, $label);
        }
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->active()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    // メールアドレスを変えたら、新しいアドレスに確認メールを送る。変えないときは送らない
    public function test_verification_mail_is_sent_only_when_email_changes(): void
    {
        Notification::fake();
        $user = User::factory()->active()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato@a.test']);
        Notification::assertNothingSent();

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato2@a.test']);
        // 古いアドレスではなく、新しいアドレスに送る
        Notification::assertSentTo($user->fresh(), VerifyEmail::class, fn ($mail, $channels, User $to): bool => $to->email === 'sato2@a.test');
    }

    // 画面は、メールアドレスを変えたときだけ送ってくる。届かなければ、今のアドレスのまま名前だけを変える
    // （いつも送ると、古い画面で名前だけを直したときに、前のアドレスに戻ってしまう）
    public function test_email_is_kept_when_it_is_not_sent(): void
    {
        Notification::fake();
        $user = User::factory()->active()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '保存しました。');

        $user->refresh();
        $this->assertSame(['佐藤', 'sato@a.test', true], [$user->name, $user->email, $user->hasVerifiedEmail()]);
        Notification::assertNothingSent();

        // 空にして送ったときは、これまでどおり入力エラー
        $this->patch('/settings/profile', ['name' => '佐藤', 'email' => ''])->assertSessionHasErrors('email');
    }

    // 保存できたことをトーストで知らせる。メールアドレスを変えたときは、確認メールを送ったことも伝える
    public function test_saving_profile_shows_toast(): void
    {
        Notification::fake();
        $user = User::factory()->active()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato@a.test'])
            ->assertInertiaFlash('success', '保存しました。');
        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato2@a.test'])
            ->assertInertiaFlash('success', '保存しました。新しいメールアドレスに、確認メールを送りました。')
            ->assertSessionMissing('status');
    }

    // 確認メールを送れなくても、保存はする。送れなかったことは、消えるトーストではなく、画面の中に出す
    public function test_profile_is_saved_and_tells_when_verification_mail_fails(): void
    {
        Event::listen(MessageSending::class, fn () => throw new RuntimeException('メールサーバーにつながらない'));
        $user = User::factory()->active()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato2@a.test'])
            ->assertRedirect('/settings/profile')
            ->assertSessionHas('status', 'verification-mail-failed')
            ->assertInertiaFlashMissing('success');

        $this->assertSame('sato2@a.test', $user->refresh()->email);
    }

    // 保存の途中で、前のアドレスの確認が終わっても、新しいアドレスは未確認にする
    public function test_new_email_is_unverified_even_if_old_one_is_verified_while_saving(): void
    {
        Notification::fake();
        $user = User::factory()->active()->unverified()->create(['email' => 'mine@a.test']);

        // 入力チェックのあと、保存の前に、別の画面で確認のリンクを開いたことにする
        $this->app->afterResolving(
            ProfileUpdateRequest::class,
            fn () => User::query()->whereKey($user->id)->update(['email_verified_at' => now()]),
        );
        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'other@a.test']);

        $user = $user->fresh();
        $this->assertSame('other@a.test', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
    }

    // アドレスを変えるたびに確認メールを送るので、知らない人に送り続けられないように、1分に6回までにする。
    // 確認メールの画面から送る回数と、合わせて数える
    public function test_changing_email_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->active()->create();

        foreach (range(1, 6) as $i) {
            $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => "sato{$i}@a.test"])->assertRedirect();
        }

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato7@a.test'])->assertTooManyRequests();
        $this->actingAs($user)->patch('/verify-email', ['email' => 'sato7@a.test'])->assertTooManyRequests();
        $this->assertSame('sato6@a.test', $user->fresh()->email);
    }

    // 止めたメールアドレスには、大文字で入れても変えられない
    public function test_email_cannot_be_changed_to_a_blocked_address(): void
    {
        BlockedEmail::query()->create(['email' => 'blocked@example.com']);
        $user = User::factory()->active()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => '佐藤', 'email' => 'BLOCKED@example.com'])
            ->assertSessionHasErrors(['email' => 'このメールアドレスは登録できません']);

        $this->assertSame('sato@a.test', $user->refresh()->email);
    }

    // メールアドレスは、前後の空白を取って小文字で保存する（登録と同じ）
    public function test_email_is_saved_in_lowercase(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => '佐藤', 'email' => '  Sato@A.TEST '])
            ->assertSessionHasNoErrors();

        $this->assertSame('sato@a.test', $user->refresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->active()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    // 自分のアカウントは消せない。辞めた人は消さずに「停止」にする
    // （最後の管理者が消えたり、だれが操作したかの記録がなくなったりしないように）
    public function test_users_cannot_delete_their_account(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertNotFound();

        $this->assertModelExists($user);
    }
}
