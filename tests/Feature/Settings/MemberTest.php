<?php

namespace Tests\Feature\Settings;

use App\Actions\Members\ApproveMember;
use App\Actions\Members\ChangeTakkenNumber;
use App\Actions\Members\SuspendMember;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\TakkenNumberChangedException;
use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use App\Notifications\MemberApproved;
use App\Notifications\MemberReported;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

// 会社設定の社員タブ：承認・報告・役割の変更・停止・再開・宅建士の番号
class MemberTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/settings/members';

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create(['name' => 'A不動産', 'join_code' => 'K7P2-QX9M']);
        $this->admin = User::factory()->admin()->create([
            'company_id' => $this->company->id, 'name' => '渡辺', 'email' => 'watanabe@a.test',
        ]);
    }

    // 承認すると使えるようになり、本人にメールが届いて、記録が残る。役割を送らなければ営業になる
    public function test_approving_member_activates_as_sales_by_default(): void
    {
        Notification::fake();
        $member = $this->member('pending');

        $this->actingAs($this->admin)->from(self::URL)->post($this->url($member, 'approve'))
            ->assertRedirect(self::URL)
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '承認しました。本人にメールを送りました。');

        $member->refresh();
        $this->assertSame(UserStatus::Active, $member->status);
        $this->assertSame(UserRole::Sales, $member->role);
        $this->assertNotNull($member->approved_at);
        Notification::assertSentToTimes($member, MemberApproved::class, 1);
        $this->assertRecorded('member.approved', $member);
        $this->actingAs($member)->get('/dashboard')->assertOk();
    }

    public function test_member_can_be_approved_as_admin(): void
    {
        Notification::fake();
        $member = $this->member('pending');

        $this->actingAs($this->admin)->post($this->url($member, 'approve'), ['role' => 'admin'])->assertSessionHasNoErrors();

        $this->assertSame(UserRole::Admin, $member->refresh()->role);
    }

    // 役割は sales と admin だけ。ほかの値なら、承認も変更もされない
    public function test_unknown_role_is_rejected(): void
    {
        $pending = $this->member('pending');
        $active = $this->member('active');
        $this->actingAs($this->admin);

        foreach (['developer', '', null, ['admin']] as $role) {
            $this->postJson($this->url($pending, 'approve'), ['role' => $role])->assertUnprocessable();
            $this->putJson($this->url($active), ['role' => $role])->assertUnprocessable();
        }

        $this->assertSame(UserStatus::Pending, $pending->refresh()->status);
        $this->assertSame(UserRole::Sales, $active->refresh()->role);
    }

    // メール認証がまだの人は、承認も報告もできない。
    // 他人のアドレスで申請した人を報告すると、関係ない本人が登録できなくなってしまうため
    public function test_unverified_member_cannot_be_approved_or_reported(): void
    {
        Notification::fake();
        $member = $this->member('pending', ['email_verified_at' => null]);
        $this->actingAs($this->admin);

        foreach (['approve', 'report'] as $action) {
            $this->post($this->url($member, $action))->assertSessionHasErrors([
                'member' => 'この人はメールアドレスの確認がまだ済んでいません。本人が確認を済ませるまで、承認も報告もできません',
            ]);
        }

        $this->assertSame(UserStatus::Pending, $member->refresh()->status);
        $this->assertSame(0, BlockedEmail::query()->count());
        $this->assertSame(0, AuditLog::query()->count());
        Notification::assertNothingSent();
    }

    // 報告すると、その人は使えなくなり、メールアドレスが止まり、使える開発者にだけメールが届く
    public function test_reporting_member_blocks_email_and_notifies_developers(): void
    {
        Notification::fake();
        $developer = User::factory()->developer()->create();
        $stopped = User::factory()->developer()->create(['status' => UserStatus::Suspended]);
        $member = $this->member('pending', ['email' => 'someone@example.com']);

        $this->actingAs($this->admin)->post($this->url($member, 'report'))
            ->assertSessionHasNoErrors()->assertInertiaFlash('success', '報告しました。このメールアドレスは、もう登録できません。');

        $member->refresh();
        $this->assertSame(UserStatus::Reported, $member->status);
        $this->assertNotNull($member->reported_at);
        $this->assertSame($this->admin->id, $member->reported_by);
        $this->assertDatabaseHas('blocked_emails', [
            'email' => 'someone@example.com', 'reported_company_id' => $this->company->id, 'reported_by' => $this->admin->id,
        ]);
        Notification::assertSentToTimes($developer, MemberReported::class, 1);
        Notification::assertNotSentTo([$stopped, $member], MemberReported::class);
        $this->assertRecorded('member.reported', $member);
        $this->actingAs($member)->get('/pending')->assertRedirect(route('dashboard', absolute: false));
        $this->get('/dashboard')->assertRedirect(route('login', absolute: false));
    }

    // 承認・報告は承認待ちの人だけ。とくに、使ったことのある人を報告できると、開発者が解除したときに、その人の行が消えてしまう
    public function test_each_action_needs_right_status(): void
    {
        $this->actingAs($this->admin);
        $allowed = ['approve' => 'pending', 'report' => 'pending', 'suspend' => 'active', 'resume' => 'suspended'];

        foreach (['pending', 'active', 'suspended', 'rejected', 'reported'] as $status) {
            $member = $this->member($status);

            foreach ($allowed as $action => $expected) {
                if ($status !== $expected) {
                    $this->postJson($this->url($member, $action))->assertUnprocessable()->assertJsonValidationErrorFor('member');
                }
            }
            if ($status !== 'active') {
                $this->putJson($this->url($member), ['role' => 'admin'])->assertUnprocessable();
                $this->putJson($this->url($member), ['takken_number' => '大阪 第1号', 'takken_number_seen' => ''])
                    ->assertUnprocessable()->assertJsonValidationErrorFor('member');
            }
            $this->assertSame($status, $member->refresh()->status->value);
        }

        $this->assertSame(0, AuditLog::query()->count());
    }

    // 停止すると、次に画面を開いたときにログアウトする。再開するとまた使える（承認した日時は変わらない）
    public function test_member_can_be_suspended_and_resumed(): void
    {
        $member = $this->member('active', ['approved_at' => '2026-12-01 09:00:00']);

        $this->actingAs($this->admin)->post($this->url($member, 'suspend'))->assertInertiaFlash('success', '停止しました。');
        $this->assertRecorded('member.suspended', $member);
        $this->actingAs($member->refresh())->get('/dashboard')->assertRedirect(route('login', absolute: false));
        $this->assertGuest();

        $this->actingAs($this->admin)->post($this->url($member, 'resume'))->assertInertiaFlash('success', '再開しました。');
        $this->assertRecorded('member.resumed', $member);
        $this->assertSame('2026-12-01 09:00:00', $member->refresh()->approved_at?->format('Y-m-d H:i:s'));
        $this->actingAs($member)->get('/dashboard')->assertOk();
    }

    public function test_role_and_takken_number_can_be_changed(): void
    {
        $member = $this->member('active');
        $this->actingAs($this->admin);

        $this->put($this->url($member), ['role' => 'admin'])->assertInertiaFlash('success', '保存しました。');
        $this->assertSame(UserRole::Admin, $member->refresh()->role);
        $this->assertRecorded('member.role_changed', $member);

        $this->put($this->url($member), ['takken_number' => ' 大阪 第012345号 ', 'takken_number_seen' => ''])->assertSessionHasNoErrors();
        $this->assertSame('大阪 第012345号', $member->refresh()->takken_number);
        $this->assertRecorded('member.takken_number_changed', $member);
        // 送らなかった役割は、そのまま
        $this->assertSame(UserRole::Admin, $member->role);

        // 空にすると、番号を消せる
        $this->put($this->url($member), ['takken_number' => '', 'takken_number_seen' => '大阪 第012345号'])->assertSessionHasNoErrors();
        $this->assertNull($member->refresh()->takken_number);

        $this->put($this->url($member), ['takken_number' => str_repeat('あ', 256), 'takken_number_seen' => ''])
            ->assertSessionHasErrors('takken_number');
    }

    // 古い画面の番号で、ほかの管理者が先に入れた番号を上書きしない
    public function test_stale_takken_number_does_not_overwrite_newer_one(): void
    {
        $member = $this->member('active', ['takken_number' => '大阪 第2号']);
        $this->actingAs($this->admin);

        foreach (['', '大阪 第3号'] as $number) {
            $this->from(self::URL)->put($this->url($member), ['takken_number' => $number, 'takken_number_seen' => '大阪 第1号'])
                ->assertRedirect(self::URL)
                ->assertSessionHas('status', 'takken-number-changed')
                ->assertInertiaFlashMissing('success');
            $this->assertSame('大阪 第2号', $member->refresh()->takken_number);
            $this->flushSession();
            $this->actingAs($this->admin);
        }
        $this->assertSame(0, AuditLog::query()->count());
    }

    // 入れたい番号がもう入っていれば（2回押したときなど）、止めずに終わる。変わっていないので、記録もしない
    public function test_same_takken_number_is_fine_even_from_old_page(): void
    {
        $member = $this->member('active', ['takken_number' => '大阪 第2号']);

        $this->actingAs($this->admin)
            ->put($this->url($member), ['takken_number' => '大阪 第2号', 'takken_number_seen' => ''])
            ->assertInertiaFlash('success', '保存しました。');

        $this->assertSame(0, AuditLog::query()->count());
    }

    // 画面を開いたときの番号ではなく、保存する直前（ロックしたあと）の番号とくらべる
    public function test_seen_takken_number_is_compared_with_the_current_one(): void
    {
        $member = $this->member('active');
        $old = User::query()->findOrFail($member->id);
        $member->update(['takken_number' => '大阪 第2号']);

        $this->assertThrows(
            fn () => app(ChangeTakkenNumber::class)->handle($this->admin, $old, '大阪 第3号', null),
            TakkenNumberChangedException::class,
        );
        $this->assertSame('大阪 第2号', $member->refresh()->takken_number);
    }

    // 開いたときの番号を送らないと、くらべられないので、入力エラーにする
    public function test_seen_takken_number_is_required(): void
    {
        $member = $this->member('active');

        $this->actingAs($this->admin)->put($this->url($member), ['takken_number' => '大阪 第1号'])
            ->assertSessionHasErrors('takken_number_seen');
        $this->assertNull($member->refresh()->takken_number);
    }

    // 自分自身は、承認・報告・停止・再開・役割の変更ができない（管理者がいなくなるのを防ぐ）。宅建士の番号だけは入れられる
    public function test_admin_cannot_manage_themselves(): void
    {
        $this->actingAs($this->admin);

        foreach (['approve', 'report', 'suspend', 'resume'] as $action) {
            $this->post($this->url($this->admin, $action))->assertForbidden();
        }
        $this->put($this->url($this->admin), ['role' => 'sales'])->assertForbidden();
        $this->put($this->url($this->admin), ['role' => 'sales', 'takken_number' => '大阪 第1号', 'takken_number_seen' => ''])->assertForbidden();
        $this->assertSame(UserRole::Admin, $this->admin->refresh()->role);
        $this->assertNull($this->admin->takken_number);

        $this->put($this->url($this->admin), ['takken_number' => '大阪 第1号', 'takken_number_seen' => ''])->assertSessionHasNoErrors();
        $this->assertSame('大阪 第1号', $this->admin->refresh()->takken_number);
    }

    // 営業は、画面を開くことも、同じ会社の人（自分もふくむ）を操作することもできない
    public function test_sales_cannot_open_or_manage(): void
    {
        $sales = $this->member('active');
        $this->actingAs($sales);

        $this->get(self::URL)->assertForbidden();
        $this->post('/settings/join-code')->assertForbidden();
        foreach ([$this->member('pending'), $sales] as $target) {
            foreach (['approve', 'report', 'suspend', 'resume'] as $action) {
                $this->post($this->url($target, $action))->assertForbidden();
            }
            $this->put($this->url($target), ['takken_number' => 'x'])->assertForbidden();
        }

        $this->assertSame('K7P2-QX9M', $this->company->refresh()->join_code);
    }

    // ほかの会社の人・開発者・いない人は、管理者にも営業にも、まったく同じ 404 になる
    // （JSON の文までちがいがないこと。ちがうと、ID を試した人に、その人がいるかがわかってしまう）
    public function test_people_outside_company_look_the_same_as_missing(): void
    {
        config(['app.debug' => false]);
        $other = User::factory()->pending()->create();
        $developer = User::factory()->developer()->create();
        $missing = User::factory()->make()->newUniqueId();

        foreach ([$this->admin, $this->member('active')] as $actor) {
            $this->actingAs($actor);
            foreach (['approve', 'report', 'suspend', 'resume', null] as $action) {
                $bodies = [];
                foreach ([$other->id, $developer->id, $missing] as $id) {
                    $url = self::URL."/{$id}".($action === null ? '' : "/{$action}");
                    $bodies[] = $this->json($action === null ? 'PUT' : 'POST', $url, ['role' => 'admin'])->assertNotFound()->getContent();
                }
                $this->assertCount(1, array_unique($bodies), (string) $action);
            }
        }

        $this->assertSame(UserStatus::Pending, $other->refresh()->status);
    }

    // 承認待ちの人や開発者には、ある ID もない ID も同じ答えを返す
    public function test_existing_and_missing_ids_look_the_same_to_unusable_users(): void
    {
        $missing = User::factory()->make()->newUniqueId();
        $pending = User::factory()->pending()->create();
        $developer = User::factory()->developer()->create();

        foreach ([$this->admin->id, $missing] as $id) {
            $this->actingAs($pending)->post(self::URL."/{$id}/approve")->assertRedirect(route('pending', absolute: false));
            $this->actingAs($developer)->post(self::URL."/{$id}/approve")->assertRedirect(route('developer.companies', absolute: false));
        }
    }

    // 2人が同時に押したとき：手元の人が「承認待ち」のままでも、DB の今の状態を見て止まり、メールは1通だけ
    public function test_approval_checks_latest_status_in_database(): void
    {
        Notification::fake();
        $member = $this->member('pending');
        $stale = User::query()->findOrFail($member->id);
        app(ApproveMember::class)->handle($this->admin, $member, UserRole::Sales);

        try {
            app(ApproveMember::class)->handle($this->admin, $stale, UserRole::Admin);
            $this->fail('2回目の承認が通ってしまった');
        } catch (ValidationException) {
            $this->assertSame(UserRole::Sales, $member->refresh()->role);
            Notification::assertSentToTimes($member, MemberApproved::class, 1);
        }
    }

    // 管理者2人が同時にお互いを停止しても、管理者が1人は残る。
    // あとの人は、待っている間に自分が停止されているので、そこで止まる
    public function test_two_admins_cannot_suspend_each_other(): void
    {
        $second = $this->member('active', ['role' => UserRole::Admin]);
        $staleSecond = User::query()->findOrFail($second->id);
        app(SuspendMember::class)->handle($this->admin, $second);

        try {
            app(SuspendMember::class)->handle($staleSecond, $this->admin);
            $this->fail('お互いの停止が通ってしまった');
        } catch (AuthorizationException) {
            $this->assertSame(UserStatus::Active, $this->admin->refresh()->status);
        }
    }

    // 押したあと、処理が始まる前に会社が停止されたら、承認できない
    public function test_action_stops_when_company_was_just_suspended(): void
    {
        $member = $this->member('pending');
        $this->assertTrue($this->admin->canUseApp()); // 会社を読みこんでおく（「利用中」のまま）
        $this->company->update(['status' => CompanyStatus::Suspended]);

        $this->expectException(AuthorizationException::class);
        app(ApproveMember::class)->handle($this->admin, $member, UserRole::Sales);
    }

    // 会社の行をロックしてから、人の状態を見る
    public function test_company_row_is_locked_first(): void
    {
        $member = $this->member('active');

        DB::enableQueryLog();
        app(SuspendMember::class)->handle($this->admin, $member);
        $first = DB::getQueryLog()[0]['query'];
        DB::disableQueryLog();

        $this->assertStringContainsString('from `companies`', $first);
        $this->assertStringEndsWith('for update', $first);
    }

    // メールは、確定してから送る。送れなくても承認は残り、送れなかったことを画面に出す
    public function test_approval_stays_when_mail_fails(): void
    {
        $member = $this->member('pending');
        $levels = [];
        Event::listen(MessageSending::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
            throw new RuntimeException('メールサーバーにつながりません');
        });
        $outside = DB::transactionLevel();

        $this->actingAs($this->admin)->post($this->url($member, 'approve'))
            ->assertSessionHas('status', 'member-approved-mail-failed');

        $this->assertSame([$outside], $levels);
        $this->assertSame(UserStatus::Active, $member->refresh()->status);
    }

    // 名前に書かれた Markdown のリンクは、ただの文字になる。ボタンは、止めたメールアドレスの画面へ
    public function test_reported_mail_escapes_input(): void
    {
        $member = $this->member('pending', ['name' => '[ここを押す](https://evil.test)', 'email' => 'someone@example.com']);
        $mail = (new MemberReported($member, $this->company))->toMail(User::factory()->developer()->create());

        $html = (string) app(Markdown::class)->render((string) $mail->markdown, $mail->data());

        $this->assertSame('知らない人の報告がありました', $mail->subject);
        $this->assertSame(route('developer.blocked-emails'), $mail->actionUrl);
        $this->assertStringContainsString('A不動産', $html);
        $this->assertStringContainsString('someone', $html);
        $this->assertStringNotContainsString('href="https://evil.test"', $html);
    }

    // 画面に渡すのは、自分の会社の人の、決めた項目だけ。却下・報告された人は出さない。
    // 申請日時の年は、今年でないときだけ出す
    public function test_page_sends_only_needed_fields(): void
    {
        $this->travelTo('2027-01-05 10:00:00');
        $sales = $this->member('active', ['name' => '佐藤', 'email' => 'sato@a.test', 'takken_number' => '大阪 第012345号']);
        $suspended = $this->member('suspended', ['name' => '池田', 'email' => 'ikeda@a.test']);
        $unverified = $this->member('pending', [
            'name' => '橋本', 'email' => 'hashimoto@a.test', 'email_verified_at' => null, 'created_at' => '2026-12-13 09:05:00',
        ]);
        $pending = $this->member('pending', ['name' => '山本', 'email' => 'yamamoto@a.test', 'created_at' => '2027-01-04 10:12:00']);
        $this->member('rejected');
        $this->member('reported');
        User::factory()->active()->create();
        User::factory()->pending()->create();

        $this->actingAs($this->admin)->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/members')
            ->where('joinCode', 'K7P2-QX9M')
            ->where('applicants', [
                ['id' => $pending->id, 'name' => '山本', 'email' => 'yamamoto@a.test', 'applied_at' => '1/4 10:12', 'is_verified' => true],
                ['id' => $unverified->id, 'name' => '橋本', 'email' => 'hashimoto@a.test', 'applied_at' => '2026/12/13 09:05', 'is_verified' => false],
            ])
            ->where('members', [
                ['id' => $this->admin->id, 'name' => '渡辺', 'email' => 'watanabe@a.test', 'role' => 'admin', 'takken_number' => null, 'is_me' => true],
                ['id' => $sales->id, 'name' => '佐藤', 'email' => 'sato@a.test', 'role' => 'sales', 'takken_number' => '大阪 第012345号', 'is_me' => false],
            ])
            ->where('suspended', [
                ['id' => $suspended->id, 'name' => '池田', 'email' => 'ikeda@a.test', 'role' => 'sales', 'takken_number' => null, 'is_me' => false],
            ]));
    }

    /** @param array<string, mixed> $attributes */
    private function member(string $status, array $attributes = []): User
    {
        return User::factory()->active()->create([
            'company_id' => $this->company->id, 'status' => UserStatus::from($status), ...$attributes,
        ]);
    }

    private function url(User $member, ?string $action = null): string
    {
        return self::URL."/{$member->id}".($action === null ? '' : "/{$action}");
    }

    private function assertRecorded(string $action, User $member): void
    {
        $this->assertDatabaseHas('audit_logs', [
            'action' => $action, 'subject_type' => 'user', 'subject_id' => $member->id,
            'company_id' => $this->company->id, 'user_id' => $this->admin->id,
        ]);
    }
}
