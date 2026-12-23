<?php

namespace Tests\Feature\Developer;

use App\Actions\Members\UnblockEmail;
use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// 開発者の画面：止めたメールアドレスの一覧と解除
class BlockedEmailTest extends TestCase
{
    use RefreshDatabase;

    // 解除すると、報告された人の行も消え、同じメールアドレスで本当に登録し直せる
    public function test_unblocked_person_can_register_again(): void
    {
        Notification::fake();
        [$blocked, $reported] = $this->reportedMember();
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)->from('/developer/blocked-emails')
            ->delete("/developer/blocked-emails/{$blocked->id}")
            ->assertRedirect('/developer/blocked-emails')
            ->assertInertiaFlash('success', '解除しました。このメールアドレスで、また登録できます。');

        $this->assertModelMissing($blocked);
        $this->assertModelMissing($reported);
        // だれが解除したかを残す（報告した会社の記録として）
        foreach (['blocked_email.unblocked' => $blocked, 'member.deleted' => $reported] as $action => $subject) {
            $this->assertDatabaseHas('audit_logs', [
                'action' => $action, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id,
                'company_id' => $blocked->reported_company_id, 'user_id' => $developer->id,
            ]);
        }

        $this->post('/logout');
        $this->post('/register/join', [
            'join_code' => Company::query()->findOrFail($blocked->reported_company_id)->join_code,
            'name' => '山本', 'email' => 'yamamoto@a.test',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertSame(UserStatus::Pending, User::query()->where('email', 'yamamoto@a.test')->sole()->status);
    }

    // 消すのは「報告された」人だけ。同じメールアドレスでも、使っている人は消さない。ほかの報告された人も消さない
    public function test_only_reported_user_with_same_email_is_deleted(): void
    {
        $active = User::factory()->active()->create(['email' => 'sato@a.test']);
        $blocked = BlockedEmail::query()->create(['email' => 'sato@a.test']);
        [$otherBlocked, $otherReported] = $this->reportedMember();

        $this->actingAs(User::factory()->developer()->create())->delete("/developer/blocked-emails/{$blocked->id}");

        $this->assertModelMissing($blocked);
        $this->assertModelExists($active);
        $this->assertModelExists($otherBlocked);
        $this->assertModelExists($otherReported);
    }

    // もう解除されていたら、404 の画面ではなく、一覧に戻して知らせる
    public function test_already_unblocked_email_returns_to_list(): void
    {
        [$blocked] = $this->reportedMember();
        $this->actingAs(User::factory()->developer()->create());
        $url = "/developer/blocked-emails/{$blocked->id}";

        $this->delete($url)->assertInertiaFlash('success', '解除しました。このメールアドレスで、また登録できます。');
        $this->delete($url)->assertRedirect(route('developer.blocked-emails', absolute: false))
            ->assertSessionHas('status', 'email-already-unblocked');
    }

    // 2人が同時に押したとき：どちらも行を見つけたあとでも、2回目は何もせず、記録も1回分だけ
    public function test_unblocking_twice_records_once(): void
    {
        [$blocked] = $this->reportedMember();
        $developer = User::factory()->developer()->create();
        $stale = BlockedEmail::query()->findOrFail($blocked->id);

        app(UnblockEmail::class)->handle($blocked, $developer);
        app(UnblockEmail::class)->handle($stale, $developer);

        $this->assertDatabaseCount('audit_logs', 2); // 解除と、報告された人の削除
    }

    // 一覧には、メールアドレス・報告した会社と人・日時だけを、新しい順に渡す
    public function test_list_sends_only_needed_fields(): void
    {
        [$blocked] = $this->reportedMember();
        $blocked->forceFill(['created_at' => '2026-12-14 10:20:00'])->save();
        $older = new BlockedEmail(['email' => 'old@a.test']);
        $older->forceFill(['created_at' => '2026-12-01 08:05:00'])->save();

        $this->actingAs(User::factory()->developer()->create())->get('/developer/blocked-emails')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('developer/blocked-emails')->where('blockedEmails', [
                ['id' => $blocked->id, 'email' => 'yamamoto@a.test', 'company_name' => 'A不動産', 'reporter_name' => '渡辺', 'reported_at' => '2026/12/14 10:20'],
                ['id' => $older->id, 'email' => 'old@a.test', 'company_name' => null, 'reporter_name' => null, 'reported_at' => '2026/12/1 08:05'],
            ]));
    }

    /** @return array{BlockedEmail, User} 止めたメールアドレスと、報告された人（Task 10 の ReportMember が作る形） */
    private function reportedMember(): array
    {
        $company = Company::factory()->create(['name' => 'A不動産']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id, 'name' => '渡辺']);
        $reported = User::factory()->pending()->state([
            'status' => UserStatus::Reported, 'reported_at' => now(), 'reported_by' => $admin->id,
        ])->create(['company_id' => $company->id, 'email' => 'yamamoto@a.test']);
        $blocked = BlockedEmail::query()->create([
            'email' => 'yamamoto@a.test', 'reported_company_id' => $company->id, 'reported_by' => $admin->id,
        ]);

        return [$blocked, $reported];
    }
}
