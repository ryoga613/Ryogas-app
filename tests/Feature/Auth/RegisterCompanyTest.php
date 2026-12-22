<?php

namespace Tests\Feature\Auth;

use App\Actions\Company\RegisterCompany;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use App\Notifications\CompanyRegistered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class RegisterCompanyTest extends TestCase
{
    use RefreshDatabase;

    // 会社を登録すると、会社・管理者・設定ができて、本人に確認メール、開発者に知らせが届く
    public function test_registering_company_creates_company_admin_and_settings_and_notifies(): void
    {
        Notification::fake();
        $dev = User::factory()->developer()->create();

        $this->post('/register/company', $this->validInput())
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::query()->where('email', 'watanabe@a.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertFalse($user->is_developer);
        $this->assertNull($user->email_verified_at);

        $company = Company::query()->findOrFail($user->company_id);
        $this->assertSame('A不動産株式会社', $company->name);
        $this->assertSame('大阪府知事(1)第12345号', $company->license_number);
        $this->assertSame(CompanyStatus::Pending, $company->status);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $company->join_code);
        $this->assertSame('10.00', CompanySetting::query()->where('company_id', $company->id)->sole()->tax_rate);

        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentTo($dev, CompanyRegistered::class);
    }

    // メールアドレスは、前後の空白を取って小文字で保存する
    public function test_email_is_saved_in_lowercase(): void
    {
        Notification::fake();

        $this->post('/register/company', $this->validInput(['email' => '  Watanabe@A.TEST ']));

        $this->assertTrue(User::query()->where('email', 'watanabe@a.test')->exists());
    }

    // 止めたメールアドレスは、大文字で入れても登録できない
    public function test_blocked_email_cannot_register(): void
    {
        BlockedEmail::query()->create(['email' => 'watanabe@a.test']);

        $this->post('/register/company', $this->validInput(['email' => 'WATANABE@a.test']))
            ->assertSessionHasErrors(['email' => 'このメールアドレスは登録できません']);

        $this->assertSame(0, Company::query()->count());
    }

    // 同じメールアドレスでは2回登録できない
    public function test_same_email_cannot_register_twice(): void
    {
        User::factory()->create(['email' => 'watanabe@a.test']);

        $this->post('/register/company', $this->validInput(['email' => 'Watanabe@A.test']))
            ->assertSessionHasErrors('email');
    }

    // 会社名と免許番号は必須。免許番号は50文字まで
    public function test_company_name_and_license_number_are_validated(): void
    {
        $this->post('/register/company', $this->validInput(['company_name' => '', 'license_number' => '']))
            ->assertSessionHasErrors(['company_name', 'license_number']);

        $this->post('/register/company', $this->validInput(['license_number' => str_repeat('あ', 51)]))
            ->assertSessionHasErrors('license_number');

        $this->assertSame(0, Company::query()->count());
    }

    // 画面から役割や開発者の印を送っても、ふつうの管理者になる（まとめて代入されない）
    public function test_permission_fields_from_request_are_ignored(): void
    {
        Notification::fake();
        $other = Company::factory()->create();

        $this->post('/register/company', $this->validInput([
            'is_developer' => true, 'role' => 'sales', 'status' => 'suspended', 'company_id' => $other->id,
        ]));

        $user = User::query()->where('email', 'watanabe@a.test')->sole();
        $this->assertFalse($user->is_developer);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotSame($other->id, $user->company_id);
    }

    // メールの送信に失敗しても、登録・ログイン・確認画面への移動までは済ませる（確認メールは画面から送り直せる）
    public function test_registration_completes_even_if_sending_mail_fails(): void
    {
        User::factory()->developer()->create();
        // メールを送る直前に、メールサーバーが落ちているときと同じように例外を投げる
        Event::listen(MessageSending::class, function (): void {
            throw new RuntimeException('メールサーバーにつながりません');
        });

        $this->post('/register/company', $this->validInput())
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::query()->where('email', 'watanabe@a.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, Company::query()->count());
    }

    // 会社名などに Markdown のリンクを書いても、開発者へのメールでは押せるリンクにならない
    public function test_inputs_are_not_rendered_as_links_in_developer_mail(): void
    {
        $company = Company::factory()->pending()->create([
            'name' => '[開発者用画面で承認する](https://phish.example/login)',
        ]);
        $admin = User::factory()->create(['name' => '**渡辺**']);
        $dev = User::factory()->developer()->create();

        $html = (string) (new CompanyRegistered($company, $admin))->toMail($dev)->render();

        $this->assertStringNotContainsString('phish.example/login"', $html);
        $this->assertStringContainsString('[開発者用画面で承認する](https://phish.example/login)', $html);
        $this->assertStringNotContainsString('<strong>渡辺</strong>', $html);
    }

    // 「&」や「'」は化けずに、HTML 版にも文字だけの版にもそのまま出る
    public function test_symbols_in_inputs_are_shown_as_is_in_developer_mail(): void
    {
        $company = Company::factory()->pending()->create(['name' => "A&B不動産's [本店]"]);
        $admin = User::factory()->create(['name' => '渡辺 <太郎>']);
        $mail = (new CompanyRegistered($company, $admin))->toMail(User::factory()->developer()->create());

        $html = html_entity_decode(strip_tags((string) $mail->render()), ENT_QUOTES);
        $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

        foreach ([$html, $text] as $body) {
            $this->assertStringContainsString("会社名：A&B不動産's [本店]", $body);
            $this->assertStringContainsString('管理者：渡辺 <太郎>', $body);
            $this->assertStringNotContainsString('&amp;', $body);
            $this->assertStringNotContainsString('\\', $body);
        }
    }

    // 同時に2回送られて、2回目が入力チェックをすり抜けても、500 ではなくメールアドレスの入力エラーになる
    public function test_duplicate_email_that_slips_past_validation_becomes_a_validation_error(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'watanabe@a.test']);
        $companiesBefore = Company::query()->count();

        try {
            // 入力チェックを通ったあとの値を、Action に直接渡す（同時の2回目と同じ状態）
            app(RegisterCompany::class)->handle([
                'company_name' => 'A不動産株式会社', 'license_number' => '大阪府知事(1)第12345号',
                'name' => '渡辺', 'email' => 'watanabe@a.test', 'password' => 'password1234',
            ]);
            $this->fail('ValidationException が出るはず');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        // トランザクションが取り消され、会社だけが残ることはない
        $this->assertSame($companiesBefore, Company::query()->count());
    }

    // 止められた開発者には、登録の知らせを送らない
    public function test_suspended_developers_are_not_notified(): void
    {
        Notification::fake();
        $dev = User::factory()->developer()->create();
        $suspendedDev = User::factory()->developer()->create(['status' => UserStatus::Suspended]);

        $this->post('/register/company', $this->validInput());

        Notification::assertSentTo($dev, CompanyRegistered::class);
        Notification::assertNotSentTo($suspendedDev, CompanyRegistered::class);
    }

    // 1人の開発者への送信が失敗しても、ほかの開発者には届く
    public function test_other_developers_are_notified_even_if_one_fails(): void
    {
        User::factory()->developer()->create(['email' => 'broken@dev.test']);
        User::factory()->developer()->create(['email' => 'ok@dev.test']);

        $sentTo = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$sentTo): void {
            $to = $event->message->getTo()[0]->getAddress();
            if ($to === 'broken@dev.test') {
                throw new RuntimeException('このアドレスには送れません');
            }
            $sentTo[] = $to;
        });

        $this->post('/register/company', $this->validInput());

        $this->assertContains('ok@dev.test', $sentTo);
    }

    // 件名には、入力された会社名を入れない（アプリの言葉に見えて、だましに使われないように）
    public function test_company_registered_subject_does_not_contain_the_company_name(): void
    {
        $company = Company::factory()->pending()->create(['name' => '至急：下記URLから承認']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);

        $mail = (new CompanyRegistered($company, $admin))->toMail(User::factory()->developer()->create());

        $this->assertSame('新しい会社の登録がありました', $mail->subject);
    }

    // ログイン中の人は登録できない
    public function test_logged_in_user_cannot_register(): void
    {
        $this->actingAs(User::factory()->active()->create())
            ->post('/register/company', $this->validInput())
            ->assertRedirect();

        $this->assertFalse(User::query()->where('email', 'watanabe@a.test')->exists());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'A不動産株式会社',
            'license_number' => '大阪府知事(1)第12345号',
            'name' => '渡辺',
            'email' => 'Watanabe@A.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
        ], $overrides);
    }
}
