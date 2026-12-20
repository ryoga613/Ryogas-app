<?php

namespace Tests\Feature\Auth;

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
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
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

        $this->post('/register/company', $this->validInput([
            'is_developer' => true, 'role' => 'sales', 'status' => 'suspended', 'company_id' => 999,
        ]));

        $user = User::query()->where('email', 'watanabe@a.test')->sole();
        $this->assertFalse($user->is_developer);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotSame(999, $user->company_id);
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
