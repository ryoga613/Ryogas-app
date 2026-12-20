<?php

namespace Tests\Feature\Settings;

use App\Models\BlockedEmail;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/settings/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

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
        $user = User::factory()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato@a.test']);
        Notification::assertNothingSent();

        $this->actingAs($user)->patch('/settings/profile', ['name' => '佐藤', 'email' => 'sato2@a.test']);
        Notification::assertSentTo($user->refresh(), VerifyEmail::class);
    }

    // 止めたメールアドレスには、大文字で入れても変えられない
    public function test_email_cannot_be_changed_to_a_blocked_address(): void
    {
        BlockedEmail::query()->create(['email' => 'blocked@example.com']);
        $user = User::factory()->create(['email' => 'sato@a.test']);

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => '佐藤', 'email' => 'BLOCKED@example.com'])
            ->assertSessionHasErrors(['email' => 'このメールアドレスは登録できません']);

        $this->assertSame('sato@a.test', $user->refresh()->email);
    }

    // メールアドレスは、前後の空白を取って小文字で保存する（登録と同じ）
    public function test_email_is_saved_in_lowercase(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => '佐藤', 'email' => '  Sato@A.TEST '])
            ->assertSessionHasNoErrors();

        $this->assertSame('sato@a.test', $user->refresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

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

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/settings/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/profile')
            ->delete('/settings/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->fresh());
    }
}
