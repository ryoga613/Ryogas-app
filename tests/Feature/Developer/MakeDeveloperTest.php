<?php

namespace Tests\Feature\Developer;

use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\User;
use App\Notifications\CompanyRegistered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

// 開発者を作るコマンド（user:make-developer）
class MakeDeveloperTest extends TestCase
{
    use RefreshDatabase;

    // 作った開発者は、すぐにログインでき、新しい会社の登録の知らせも届く
    public function test_developer_can_log_in_and_is_notified_of_new_company(): void
    {
        Notification::fake();
        $this->makeDeveloper(' Tanaka@Dev.TEST ', 'password')->assertSuccessful()->execute();

        $developer = User::query()->where('email', 'tanaka@dev.test')->sole();
        $this->assertTrue($developer->is_developer);
        $this->assertSame(UserStatus::Active, $developer->status);
        $this->assertNull($developer->role);
        $this->assertNull($developer->company_id);

        $this->post('/developer/login', ['email' => 'tanaka@dev.test', 'password' => 'password'])
            ->assertRedirect(route('developer.companies', absolute: false));
        $this->get('/developer/companies')->assertOk();
        $this->post('/logout');

        $this->post('/register/company', [
            'company_name' => 'A不動産', 'license_number' => '大阪府知事(1)第1号', 'name' => '渡辺',
            'email' => 'watanabe@a.test', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();
        Notification::assertSentTo($developer, CompanyRegistered::class);
    }

    // 正しくない入力では作らない
    public function test_invalid_input_is_rejected(): void
    {
        User::factory()->create(['email' => 'used@dev.test']);
        BlockedEmail::query()->create(['email' => 'blocked@dev.test']);

        $this->makeDeveloper('used@dev.test', 'password')->assertFailed()->execute();
        $this->makeDeveloper('blocked@dev.test', 'password')->assertFailed()->execute();
        $this->makeDeveloper('not-an-email', 'password')->assertFailed()->execute();
        $this->makeDeveloper('tanaka@dev.test', 'short')->assertFailed()->execute();
        $this->makeDeveloper('tanaka@dev.test', 'password', 'different')->assertFailed()->execute();

        $this->assertFalse(User::query()->where('is_developer', true)->exists());
    }

    private function makeDeveloper(string $email, string $password, ?string $confirmation = null): PendingCommand
    {
        $command = $this->artisan('user:make-developer', ['email' => $email, 'name' => '田中']);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command
            ->expectsQuestion('パスワード', $password)
            ->expectsQuestion('パスワード（もう一度）', $confirmation ?? $password);
    }
}
