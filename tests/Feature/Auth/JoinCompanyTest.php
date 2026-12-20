<?php

namespace Tests\Feature\Auth;

use App\Actions\Company\JoinCompany;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use App\Notifications\MemberJoinRequested;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class JoinCompanyTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND = 'この会社コードは見つかりません。管理者に確かめてください';

    // 小文字・前後の空白つきのコードでも参加でき、承認待ちの営業ができて、その会社の管理者全員に知らせが届く
    public function test_member_can_join_with_code_and_admins_are_notified(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $admins = User::factory()->admin()->count(2)->create(['company_id' => $company->id]);
        $sales = User::factory()->active()->create(['company_id' => $company->id]);
        $otherAdmin = User::factory()->admin()->create();

        $this->post('/register/join', $this->validInput(['join_code' => ' k7p2-qx9m ']))
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::query()->where('email', 'yamamoto@a.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($company->id, $user->company_id);
        $this->assertSame(UserRole::Sales, $user->role);
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertFalse($user->is_developer);
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentTo($admins, MemberJoinRequested::class);
        Notification::assertNotSentTo([$sales, $otherAdmin], MemberJoinRequested::class);
    }

    // 違うコードはエラー
    public function test_wrong_code_is_rejected(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);

        $this->post('/register/join', $this->validInput(['join_code' => 'AAAA-BBBB']))
            ->assertSessionHasErrors(['join_code' => self::NOT_FOUND]);

        $this->assertGuest();
        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->exists());
    }

    // 承認待ち・停止中の会社のコードも、存在しないときと同じエラー（コードが本物かどうかを外に教えない）
    public function test_codes_of_pending_or_suspended_companies_are_rejected_with_same_message(): void
    {
        Company::factory()->pending()->create(['join_code' => 'PEND-2222']);
        Company::factory()->create(['join_code' => 'STOP-3333', 'status' => CompanyStatus::Suspended]);

        foreach (['PEND-2222', 'STOP-3333'] as $code) {
            $this->post('/register/join', $this->validInput(['join_code' => $code]))
                ->assertSessionHasErrors(['join_code' => self::NOT_FOUND]);
        }

        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->exists());
    }

    // 止めたメールアドレスは、大文字で入れても参加できない
    public function test_blocked_email_cannot_join(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        BlockedEmail::query()->create(['email' => 'yamamoto@a.test']);

        $this->post('/register/join', $this->validInput(['email' => 'YAMAMOTO@a.test']))
            ->assertSessionHasErrors(['email' => 'このメールアドレスは登録できません']);

        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->exists());
    }

    // 会社コード・名前・メール・パスワードは必須。同じメールアドレスでは参加できない
    public function test_inputs_are_validated(): void
    {
        $this->post('/register/join', $this->validInput(['join_code' => '', 'name' => '', 'email' => '', 'password' => '']))
            ->assertSessionHasErrors(['join_code', 'name', 'email', 'password']);

        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        User::factory()->create(['email' => 'yamamoto@a.test']);

        $this->post('/register/join', $this->validInput())
            ->assertSessionHasErrors('email');
    }

    // 画面から役割や状態を送っても、承認待ちの営業になる（まとめて代入されない）
    public function test_permission_fields_from_request_are_ignored(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $other = Company::factory()->create();

        $this->post('/register/join', $this->validInput([
            'is_developer' => true, 'role' => 'admin', 'status' => 'active', 'company_id' => $other->id,
        ]));

        $user = User::query()->where('email', 'yamamoto@a.test')->sole();
        $this->assertFalse($user->is_developer);
        $this->assertSame(UserRole::Sales, $user->role);
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertSame($company->id, $user->company_id);
    }

    // 同時に2回送られて、2回目が入力チェックをすり抜けても、500 ではなくメールアドレスの入力エラーになる
    public function test_duplicate_email_that_slips_past_validation_becomes_a_validation_error(): void
    {
        Notification::fake();
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        User::factory()->create(['email' => 'yamamoto@a.test']);

        try {
            app(JoinCompany::class)->handle([
                'join_code' => 'K7P2-QX9M', 'name' => '山本', 'email' => 'yamamoto@a.test', 'password' => 'password1234',
            ]);
            $this->fail('ValidationException が出るはず');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }
    }

    // ログイン中の人は参加できない
    public function test_logged_in_user_cannot_join(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);

        $this->actingAs(User::factory()->active()->create())
            ->post('/register/join', $this->validInput())
            ->assertRedirect();

        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->exists());
    }

    // 管理者へのメールに、名前とメールアドレスと社員タブへのボタンが入る
    public function test_admin_mail_has_name_email_and_members_link(): void
    {
        $member = User::factory()->pending()->create(['name' => '山本', 'email' => 'yamamoto@a.test']);
        $mail = (new MemberJoinRequested($member))->toMail(User::factory()->admin()->create());

        $this->assertSame('参加の申請：山本さん', $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('山本', $html);
        $this->assertStringContainsString('yamamoto@a.test', html_entity_decode($html));
        $this->assertSame(url('/settings/members'), $mail->actionUrl);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'join_code' => 'K7P2-QX9M',
            'name' => '山本',
            'email' => 'Yamamoto@A.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
        ], $overrides);
    }
}
