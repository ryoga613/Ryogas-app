<?php

namespace Tests\Feature\Auth;

use App\Actions\Company\SendJoinRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    // 使える人が、あとからメールアドレスを変えて打ちまちがえたときは、この画面からプロフィールへ行って直せる。
    // 承認待ちの人は、プロフィールを開けない（/pending へ移される）ので、リンクを出さない
    public function test_only_users_who_can_use_the_app_see_link_to_fix_email(): void
    {
        $users = [
            [User::factory()->active()->unverified()->create(), true],
            [User::factory()->developer()->unverified()->create(), true],
            [User::factory()->pending()->unverified()->create(), false],
        ];

        foreach ($users as [$user, $expected]) {
            $this->actingAs($user)->get('/verify-email')
                ->assertInertia(fn (Assert $page) => $page->component('auth/verify-email')->where('canEditEmail', $expected));
        }
    }

    public function test_email_can_be_verified(): void
    {
        // 使える社員で確かめる（承認待ちの社員は、管理者に申請を送るので、行き先が変わる。JoinRequestTest で確かめる）
        $user = User::factory()->active()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    // 期限の切れたリンクを押した人は、エラーの画面ではなく、メールを送り直せる画面へ移し、理由を出す
    public function test_expired_link_leads_to_resend_page(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->subMinute(),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)->get($url)
            ->assertRedirect(route('verification.notice', absolute: false))->assertSessionHas('status', 'verification-link-expired');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    // リンクを開いている途中（照合のあと、書きかえの前）にアドレスが変わったら、確認済みにしない。
    // リンクが届いたのは前のアドレスで、変えたあとのアドレスは、まだだれも確かめていないため
    public function test_email_changed_while_opening_the_link_is_not_verified(): void
    {
        $user = User::factory()->active()->unverified()->create(['email' => 'mine@a.test']);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        // SendJoinRequest は、リンクの照合のあとに用意される。そこで、別の画面からアドレスを変えたことにする
        $this->app->resolving(
            SendJoinRequest::class,
            fn () => User::query()->whereKey($user->id)->update(['email' => 'other@a.test']),
        );
        $this->actingAs($user)->get($url);

        $user = $user->fresh();
        $this->assertSame('other@a.test', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
    }
}
