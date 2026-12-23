<?php

namespace Tests\Feature\Developer;

use App\Actions\Company\ApproveCompany;
use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyApproved;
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

// 開発者の画面：会社の一覧・承認・停止・再開
class CompanyTest extends TestCase
{
    use RefreshDatabase;

    // 承認すると、会社が使えるようになり、管理者に会社コード入りのメールが届いて、記録が残る
    public function test_approving_company_activates_it_and_notifies_admin(): void
    {
        Notification::fake();
        [$company, $admin] = $this->pendingCompany();
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)->from('/developer/companies')
            ->post("/developer/companies/{$company->id}/approve")
            ->assertRedirect('/developer/companies')
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '承認しました。管理者に、会社コード入りのメールを送りました。');

        $company->refresh();
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertNotNull($company->approved_at);
        $this->assertNotNull($admin->refresh()->approved_at);

        Notification::assertSentToTimes($admin, CompanyApproved::class, 1);
        $this->assertRecorded('company.approved', $company, $developer);
        $this->actingAs($admin)->get('/dashboard')->assertOk();
    }

    // メールには会社コードとログインのボタンが入り、会社名に書かれた Markdown のリンクは、ただの文字になる
    public function test_approved_mail_has_join_code_and_escapes_company_name(): void
    {
        $company = Company::factory()->create(['name' => '[ここを押す](https://evil.test)', 'join_code' => 'K7P2-QX9M']);
        $mail = (new CompanyApproved($company))->toMail(User::factory()->create());

        $html = (string) app(Markdown::class)->render((string) $mail->markdown, $mail->data());

        $this->assertSame('ご利用の準備ができました', $mail->subject);
        $this->assertSame(route('login'), $mail->actionUrl);
        $this->assertStringContainsString('K7P2-QX9M', html_entity_decode($html));
        $this->assertStringNotContainsString('href="https://evil.test"', $html);
    }

    // 2回目の承認は止まり、メールは1通だけ（JSON で送ると 422、画面からだと、もとの画面にエラーが出る）
    public function test_only_pending_company_can_be_approved(): void
    {
        Notification::fake();
        [$company, $admin] = $this->pendingCompany();
        $this->actingAs(User::factory()->developer()->create());
        $url = "/developer/companies/{$company->id}/approve";

        $this->post($url)->assertSessionHasNoErrors();
        $this->post($url)->assertSessionHasErrors(['company' => 'この会社は承認待ちではありません。画面を開き直して、今の状態を確かめてください']);
        $this->postJson($url)->assertUnprocessable();

        $company->update(['status' => CompanyStatus::Suspended]);
        $this->postJson($url)->assertUnprocessable();

        $this->assertSame(CompanyStatus::Suspended, $company->refresh()->status);
        Notification::assertSentToTimes($admin, CompanyApproved::class, 1);
    }

    // 2人が同時に押したとき：手元の会社が「承認待ち」のままでも、DB の今の状態を見て止まる
    public function test_approval_checks_latest_status_in_database(): void
    {
        Notification::fake();
        [$company] = $this->pendingCompany();
        $developer = User::factory()->developer()->create();
        $stale = Company::query()->findOrFail($company->id);
        $approve = app(ApproveCompany::class);

        $approve->handle($company, $developer);

        $this->assertSame(CompanyStatus::Pending, $stale->status);
        $this->expectException(ValidationException::class);
        $approve->handle($stale, $developer);
    }

    // 会社の行をロックしてから状態を見る（ロックがないと、同時に押されたとき、2つとも「承認待ち」を読んでしまう）
    public function test_company_row_is_locked_before_checking_status(): void
    {
        Notification::fake();
        [$company] = $this->pendingCompany();
        $developer = User::factory()->developer()->create();

        DB::enableQueryLog();
        app(ApproveCompany::class)->handle($company, $developer);
        $first = DB::getQueryLog()[0]['query'];
        DB::disableQueryLog();

        $this->assertStringContainsString('from `companies`', $first);
        $this->assertStringEndsWith('for update', $first);
    }

    // メールは、承認が DB で確定してから送る（確定の前に送ると、失敗して取り消されても、メールだけ届いてしまう）
    public function test_mail_is_sent_after_commit(): void
    {
        [$company] = $this->pendingCompany();
        $developer = User::factory()->developer()->create();
        $levels = [];
        Event::listen(MessageSending::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });

        // テスト自身もトランザクションの中で動くので、その深さとくらべる
        $outside = DB::transactionLevel();
        app(ApproveCompany::class)->handle($company, $developer);

        $this->assertSame([$outside], $levels);
    }

    // 管理者のメール認証が済むまで承認できない（打ちまちがえたアドレスの他人に、会社コードを送らないため）
    public function test_company_with_unverified_admin_cannot_be_approved(): void
    {
        Notification::fake();
        [$company, $admin] = $this->pendingCompany(verified: false);

        $this->actingAs(User::factory()->developer()->create())
            ->post("/developer/companies/{$company->id}/approve")
            ->assertSessionHasErrors(['company' => '管理者のメール認証がまだ済んでいないので、承認できません']);

        $this->assertSame(CompanyStatus::Pending, $company->refresh()->status);
        $this->assertNull($admin->refresh()->approved_at);
        $this->assertSame(0, AuditLog::query()->count());
        Notification::assertNothingSent();
    }

    // メールを送れなくても承認は残り、送れなかったことを画面に出す
    public function test_approval_stays_when_mail_fails(): void
    {
        [$company] = $this->pendingCompany();
        Event::listen(MessageSending::class, function (): void {
            throw new RuntimeException('メールサーバーにつながりません');
        });

        $this->actingAs(User::factory()->developer()->create())
            ->post("/developer/companies/{$company->id}/approve")
            ->assertSessionHas('status', 'company-approved-mail-failed');

        $this->assertSame(CompanyStatus::Active, $company->refresh()->status);
    }

    // 停止すると、その会社の人は次に画面を開いたときに使えなくなり、再開するとまた使える
    public function test_company_can_be_suspended_and_resumed(): void
    {
        $company = Company::factory()->create(['approved_at' => '2026-12-01 09:00:00']);
        $member = User::factory()->active()->create(['company_id' => $company->id]);
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)->post("/developer/companies/{$company->id}/suspend")
            ->assertSessionHasNoErrors()->assertInertiaFlash('success', '停止しました。');
        $this->assertSame(CompanyStatus::Suspended, $company->refresh()->status);
        $this->assertRecorded('company.suspended', $company, $developer);
        $this->actingAs($member->refresh())->get('/dashboard')->assertRedirect(route('pending', absolute: false));

        $this->actingAs($developer)->post("/developer/companies/{$company->id}/resume")
            ->assertSessionHasNoErrors()->assertInertiaFlash('success', '再開しました。');
        $this->assertSame(CompanyStatus::Active, $company->refresh()->status);
        // はじめて承認した日時は、再開しても変わらない
        $this->assertSame('2026-12-01 09:00:00', $company->approved_at?->format('Y-m-d H:i:s'));
        $this->assertRecorded('company.resumed', $company, $developer);
        $this->actingAs($member->refresh())->get('/dashboard')->assertOk();
    }

    // 停止は利用中だけ、再開は停止中だけ。とくに、承認待ちの会社を「再開」で使えるようにできない
    public function test_suspend_and_resume_need_right_status(): void
    {
        [$pending] = $this->pendingCompany();
        $active = Company::factory()->create();
        $this->actingAs(User::factory()->developer()->create());

        $this->post("/developer/companies/{$pending->id}/suspend")->assertSessionHasErrors('company');
        $this->post("/developer/companies/{$pending->id}/resume")->assertSessionHasErrors('company');
        $this->post("/developer/companies/{$active->id}/resume")->assertSessionHasErrors('company');

        $this->assertSame(CompanyStatus::Pending, $pending->refresh()->status);
        $this->assertSame(CompanyStatus::Active, $active->refresh()->status);
        $this->assertSame(0, AuditLog::query()->count());
    }

    // 一覧に渡すのは、決めた項目だけ（会社コードや案件は渡さない）
    public function test_list_sends_only_needed_fields(): void
    {
        $this->travelTo('2026-12-20');
        $company = Company::factory()->create(['name' => 'A不動産', 'license_number' => '大阪府知事(1)第1号', 'created_at' => '2026-12-01 09:00:00']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id, 'name' => '渡辺', 'email' => 'watanabe@a.test']);
        User::factory()->active()->create(['company_id' => $company->id]);
        User::factory()->pending()->create(['company_id' => $company->id]);
        // 却下・報告された人は、社員数に入れない
        foreach ([UserStatus::Rejected, UserStatus::Reported] as $status) {
            User::factory()->active()->state(['status' => $status])->create(['company_id' => $company->id]);
        }

        $this->actingAs(User::factory()->developer()->create())->get('/developer/companies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('developer/companies')->where('companies', [[
                'id' => $company->id,
                'name' => 'A不動産',
                'license_number' => '大阪府知事(1)第1号',
                'status' => 'active',
                'status_label' => '利用中',
                'registered_on' => '12/1',
                'admins' => [['id' => $admin->id, 'name' => '渡辺', 'email' => 'watanabe@a.test', 'is_verified' => true]],
                'members_count' => 3,
                'can_approve' => false,
            ]]));
    }

    // 承認待ちが上、その中では新しい順。状態でしぼれて、知らない値は「全部」と同じ
    public function test_list_is_ordered_and_filtered(): void
    {
        $old = Company::factory()->create(['created_at' => '2026-12-01']);
        $new = Company::factory()->create(['created_at' => '2026-12-10']);
        [$waiting] = $this->pendingCompany();
        $waiting->forceFill(['created_at' => '2026-11-01'])->save();
        $this->actingAs(User::factory()->developer()->create());

        $all = [$waiting->id, $new->id, $old->id];
        $this->assertSame($all, $this->listedIds('/developer/companies'));
        $this->assertSame([$waiting->id], $this->listedIds('/developer/companies?status=pending'));
        $this->assertSame([], $this->listedIds('/developer/companies?status=suspended'));
        $this->assertSame($all, $this->listedIds('/developer/companies?status=unknown'));
        $this->assertSame($all, $this->listedIds('/developer/companies?status[]=pending'));
    }

    // 登録日は、年がちがうときだけ年も出す
    public function test_registered_date_has_year_only_when_it_differs(): void
    {
        $this->travelTo('2027-01-05');
        Company::factory()->create(['created_at' => '2026-12-14']);

        $this->actingAs(User::factory()->developer()->create())->get('/developer/companies')
            ->assertInertia(fn (Assert $page) => $page->where('companies.0.registered_on', '2026/12/14'));
    }

    // 承認待ちの件数は、しぼり込んでいても、全体の数を出す（しぼっている間に、承認待ちを見落とさないように）
    public function test_pending_count_ignores_filter(): void
    {
        $this->pendingCompany();
        $this->pendingCompany();
        Company::factory()->create();
        $this->actingAs(User::factory()->developer()->create());

        foreach (['', '?status=active'] as $query) {
            $this->get("/developer/companies{$query}")->assertInertia(fn (Assert $page) => $page->where('pendingCount', 2));
        }
    }

    // 承認のボタンを押せるのは、承認待ちで、管理者のメール認証が済んでいる会社だけ
    public function test_list_tells_whether_company_can_be_approved(): void
    {
        [$ready] = $this->pendingCompany();
        [$notReady] = $this->pendingCompany(verified: false);

        $this->actingAs(User::factory()->developer()->create())->get('/developer/companies')
            ->assertInertia(function (Assert $page) use ($ready, $notReady): void {
                $flags = array_column($page->toArray()['props']['companies'], 'can_approve', 'id');
                $this->assertTrue($flags[$ready->id]);
                $this->assertFalse($flags[$notReady->id]);
            });
    }

    /** @return array{Company, User} 承認待ちの会社と、登録した管理者 */
    private function pendingCompany(bool $verified = true): array
    {
        $company = Company::factory()->pending()->create();
        $admin = User::factory()->admin()->create([
            'company_id' => $company->id,
            'email_verified_at' => $verified ? now() : null,
        ]);

        return [$company, $admin];
    }

    /** @return list<string> */
    private function listedIds(string $url): array
    {
        $props = $this->get($url)->assertOk()->viewData('page')['props'];

        return array_column($props['companies'], 'id');
    }

    private function assertRecorded(string $action, Company $company, User $developer): void
    {
        $this->assertDatabaseHas('audit_logs', [
            'action' => $action, 'subject_type' => 'company', 'subject_id' => $company->id,
            'company_id' => $company->id, 'user_id' => $developer->id,
        ]);
    }
}
