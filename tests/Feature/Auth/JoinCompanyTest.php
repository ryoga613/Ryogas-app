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
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class JoinCompanyTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND = 'この会社コードは見つかりません。管理者に確かめてください';

    // 小文字・空白つきの会社コードでも参加でき、営業・承認待ちの社員ができる
    public function test_member_can_join_with_lowercase_code(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);

        $this->post('/register/join', $this->validInput(['join_code' => ' k7p2-qx9m ']))
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::query()->where('email', 'yamamoto@a.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($company->id, $user->company_id);
        $this->assertSame(UserRole::Sales, $user->role);
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertFalse($user->is_developer);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    // 参加しただけでは、管理者に知らせない（本人がメールアドレスを確かめるまで待つ）
    public function test_admins_are_not_notified_before_email_verification(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);

        $this->post('/register/join', $this->validInput());

        Notification::assertNotSentTo($admin, MemberJoinRequested::class);
    }

    // メール認証が済むと、その会社の active な管理者だけに知らせが届く
    public function test_only_active_admins_of_the_company_are_notified_after_verification(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $admin1 = User::factory()->admin()->create(['company_id' => $company->id]);
        $admin2 = User::factory()->admin()->create(['company_id' => $company->id]);
        $suspendedAdmin = User::factory()->admin()->create(['company_id' => $company->id, 'status' => UserStatus::Suspended]);
        $sales = User::factory()->active()->create(['company_id' => $company->id]);
        $otherAdmin = User::factory()->admin()->create();

        $this->post('/register/join', $this->validInput());
        $this->verifyEmail(User::query()->where('email', 'yamamoto@a.test')->sole());

        Notification::assertSentTo([$admin1, $admin2], MemberJoinRequested::class);
        Notification::assertNotSentTo([$suspendedAdmin, $sales, $otherAdmin], MemberJoinRequested::class);
    }

    // 違うコード、承認待ち・停止中の会社のコードは、どれも同じエラー
    public function test_unknown_or_unusable_codes_are_rejected(): void
    {
        Company::factory()->pending()->create(['join_code' => 'PEND-2222']);
        Company::factory()->create(['join_code' => 'STOP-3333', 'status' => 'suspended']);

        foreach (['ZZZZ-9999', 'PEND-2222', 'STOP-3333'] as $code) {
            $this->post('/register/join', $this->validInput(['join_code' => $code]))
                ->assertSessionHasErrors(['join_code' => self::NOT_FOUND]);
        }

        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->exists());
    }

    // 会員登録で入ったときも、前に残っていた「ログインしたままにする」のクッキーを消す
    public function test_joining_removes_old_remember_cookie(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $cookieName = Auth::guard('web')->getRecallerName();

        $this->withCookie($cookieName, 'old-cookie')
            ->post('/register/join', $this->validInput())
            ->assertCookieExpired($cookieName);
    }

    // 止めたメールアドレスは、大文字で入れても参加できない
    public function test_blocked_email_cannot_join(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        BlockedEmail::query()->create(['email' => 'yamamoto@a.test']);

        $this->post('/register/join', $this->validInput(['email' => 'YAMAMOTO@a.test']))
            ->assertSessionHasErrors(['email' => 'このメールアドレスは登録できません']);
    }

    // 同じメールアドレスでは2回参加できない
    public function test_same_email_cannot_join_twice(): void
    {
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        User::factory()->create(['email' => 'yamamoto@a.test']);

        $this->post('/register/join', $this->validInput(['email' => 'Yamamoto@A.test']))
            ->assertSessionHasErrors('email');
    }

    // 画面から役割や開発者の印を送っても、営業・承認待ちになる（まとめて代入されない）
    public function test_permission_fields_from_request_are_ignored(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);

        $this->post('/register/join', $this->validInput([
            'is_developer' => true, 'role' => 'admin', 'status' => 'active', 'company_id' => Company::factory()->create()->id,
        ]));

        $user = User::query()->where('email', 'yamamoto@a.test')->sole();
        $this->assertFalse($user->is_developer);
        $this->assertSame(UserRole::Sales, $user->role);
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertSame($company->id, $user->company_id);
    }

    // 参加のあとで会社が止められたら、メール認証しても、止められた会社の管理者には知らせない
    public function test_admins_of_a_suspended_company_are_not_notified(): void
    {
        Notification::fake();
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);
        $this->post('/register/join', $this->validInput());

        $company->update(['status' => CompanyStatus::Suspended]);
        $this->verifyEmail(User::query()->where('email', 'yamamoto@a.test')->sole());

        Notification::assertNotSentTo($admin, MemberJoinRequested::class);
    }

    // 件名には、申請した人が入力した名前を入れない（アプリの言葉に見えて、だましに使われないように）
    public function test_join_request_subject_does_not_contain_the_name(): void
    {
        $member = User::factory()->pending()->create(['name' => '至急：アカウント停止のおそれ']);

        $mail = (new MemberJoinRequested($member))->toMail(User::factory()->admin()->create());

        $this->assertSame('参加の申請がありました', $mail->subject);
        $this->assertStringContainsString('至急：アカウント停止のおそれ', (string) $mail->render());
    }

    // 会社を登録した社長がメール認証しても、参加の申請の知らせは送らない（承認待ちの社員ではないため）
    public function test_company_founder_verification_does_not_send_join_request(): void
    {
        Notification::fake();
        $company = Company::factory()->pending()->create();
        $founder = User::factory()->admin()->unverified()->create(['company_id' => $company->id]);

        $this->verifyEmail($founder);

        Notification::assertNothingSent();
    }

    // 1人の管理者への送信が失敗しても、ほかの管理者には届き、メール認証も済む
    public function test_other_admins_are_notified_even_if_one_fails(): void
    {
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        User::factory()->admin()->create(['company_id' => $company->id, 'email' => 'broken@a.test']);
        User::factory()->admin()->create(['company_id' => $company->id, 'email' => 'watanabe@a.test']);

        $sentTo = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$sentTo): void {
            $to = $event->message->getTo()[0]->getAddress();
            if ($to === 'broken@a.test') {
                throw new RuntimeException('このアドレスには送れません');
            }
            $sentTo[] = $to;
        });

        $this->post('/register/join', $this->validInput());
        $member = User::query()->where('email', 'yamamoto@a.test')->sole();

        // 1人にでも届いていれば、申請は送れたとして、ふつうに先へ進む
        $this->verifyEmail($member)->assertRedirect()->assertSessionMissing('status');

        $this->assertContains('watanabe@a.test', $sentTo);
        $this->assertTrue($member->refresh()->hasVerifiedEmail());
    }

    // 同時に2回送られて、2回目が入力チェックをすり抜けても、500 ではなくメールアドレスの入力エラーになる
    public function test_duplicate_email_that_slips_past_validation_becomes_a_validation_error(): void
    {
        Notification::fake();
        Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        User::factory()->create(['email' => 'yamamoto@a.test']);
        $usersBefore = User::query()->count();

        try {
            // 入力チェックを通ったあとの値を、Action に直接渡す（同時の2回目と同じ状態）
            app(JoinCompany::class)->handle([
                'join_code' => 'K7P2-QX9M', 'name' => '山本', 'email' => 'yamamoto@a.test', 'password' => 'password1234',
            ]);
            $this->fail('ValidationException が出るはず');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        $this->assertSame($usersBefore, User::query()->count());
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

    /**
     * メールの確認リンクを、本人として開く
     *
     * @return TestResponse<Response>
     */
    private function verifyEmail(User $user): TestResponse
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        return $this->actingAs($user)->get($url);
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
