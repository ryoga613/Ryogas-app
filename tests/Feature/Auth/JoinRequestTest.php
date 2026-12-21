<?php

namespace Tests\Feature\Auth;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\MemberJoinRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

// 参加の申請（管理者への知らせ）を送る・送れなかったときに送り直す
class JoinRequestTest extends TestCase
{
    use RefreshDatabase;

    // 管理者に1人も送れなかったら、「承認を待っています」の画面に、送れなかったことを出す
    public function test_failure_message_is_shown_when_no_admin_can_be_notified(): void
    {
        [$company, $member] = $this->pendingMember();
        User::factory()->admin()->create(['company_id' => $company->id]);
        $this->failAllMail();

        $this->verifyEmail($member)
            ->assertRedirect(route('pending', absolute: false))
            ->assertSessionHas('status', 'join-request-failed');

        $this->assertTrue($member->refresh()->hasVerifiedEmail());
        $this->get('/pending')->assertInertia(fn (Assert $page) => $page
            ->component('auth/pending', false)
            ->where('state', 'member_pending')
            ->where('status', 'join-request-failed'));
    }

    // 「管理者にもう一度知らせる」を押すと、もう一度送る
    public function test_member_can_resend_join_request(): void
    {
        Notification::fake();
        [$company, $member] = $this->pendingMember(verified: true);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);

        $this->actingAs($member)->post('/pending/join-request')
            ->assertRedirect(route('pending', absolute: false))
            ->assertSessionHas('status', 'join-request-sent');

        Notification::assertSentTo($admin, MemberJoinRequested::class);
    }

    // 送り直しても送れなかったら、送れなかったことを出す
    public function test_resend_failure_is_shown(): void
    {
        [$company, $member] = $this->pendingMember(verified: true);
        User::factory()->admin()->create(['company_id' => $company->id]);
        $this->failAllMail();

        $this->actingAs($member)->post('/pending/join-request')
            ->assertSessionHas('status', 'join-request-failed');
    }

    // 送り直しは、1時間に3回まで（管理者にメールを送りつけられないように）。4回目は送らずに、画面で知らせる
    public function test_resend_is_rate_limited(): void
    {
        Notification::fake();
        [$company, $member] = $this->pendingMember(verified: true);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($member)->post('/pending/join-request')->assertSessionHas('status', 'join-request-sent');
        }
        $this->actingAs($member)->post('/pending/join-request')
            ->assertRedirect(route('pending', absolute: false))
            ->assertSessionHas('status', 'join-request-throttled');

        Notification::assertSentToTimes($admin, MemberJoinRequested::class, 3);
    }

    // 送り直せるのは、承認待ちの社員だけ（会社が承認待ちの社長・使える社員・会社が停止の人は 403 か画面の移動）
    public function test_only_pending_members_can_resend(): void
    {
        Notification::fake();
        $founder = User::factory()->admin()->create(['company_id' => Company::factory()->pending()->create()->id]);
        $this->actingAs($founder)->post('/pending/join-request')->assertForbidden();

        $active = User::factory()->active()->create();
        $this->actingAs($active)->post('/pending/join-request')->assertForbidden();

        $suspendedCompany = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        $member = User::factory()->pending()->create(['company_id' => $suspendedCompany->id]);
        $this->actingAs($member)->post('/pending/join-request')->assertForbidden();

        Notification::assertNothingSent();
    }

    // メール認証していない人は、送り直せず、「承認を待っています」の画面も開けない（まだ申請を送っていないため）
    public function test_unverified_member_is_sent_to_verification_notice(): void
    {
        [, $member] = $this->pendingMember();

        $this->actingAs($member)->get('/pending')->assertRedirect(route('verification.notice', absolute: false));
        $this->actingAs($member)->post('/pending/join-request')->assertRedirect(route('verification.notice', absolute: false));
    }

    // 参加のあとで会社が止められたら、本人が承認待ちでも「この会社は利用を停止しています」を出す
    public function test_suspended_company_takes_priority_over_member_pending(): void
    {
        [$company, $member] = $this->pendingMember(verified: true);
        $company->update(['status' => CompanyStatus::Suspended]);

        $this->actingAs($member)->get('/pending')
            ->assertInertia(fn (Assert $page) => $page->component('auth/pending', false)->where('state', 'company_suspended'));
    }

    /** @return array{Company, User} */
    private function pendingMember(bool $verified = false): array
    {
        $company = Company::factory()->create(['name' => 'A不動産']);
        $factory = User::factory()->pending();
        $member = ($verified ? $factory : $factory->unverified())->create(['company_id' => $company->id]);

        return [$company, $member];
    }

    // メールを送る直前に、すべて失敗させる（メールサーバーが落ちているとき）
    private function failAllMail(): void
    {
        Event::listen(MessageSending::class, function (): void {
            throw new RuntimeException('メールサーバーにつながりません');
        });
    }

    /** @return TestResponse<Response> */
    private function verifyEmail(User $user): TestResponse
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        return $this->actingAs($user)->get($url);
    }
}
