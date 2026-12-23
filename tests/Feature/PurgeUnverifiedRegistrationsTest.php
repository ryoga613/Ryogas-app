<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// 最後に確認メールを送ってから7日たっても、確認が済まない登録を消すコマンド
class PurgeUnverifiedRegistrationsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 7日と少し前に登録したことにする
     *
     * @return array<string, CarbonInterface>
     */
    private function old(): array
    {
        $date = now()->subDays(7)->subMinute();

        return ['created_at' => $date, 'updated_at' => $date];
    }

    private function purge(): void
    {
        $this->artisan('registrations:purge-unverified')->assertSuccessful();
    }

    // 7日たった、未確認で承認待ちの社員だけを消す。会社は残る
    public function test_old_unverified_applicants_are_deleted(): void
    {
        $company = Company::factory()->active()->create($this->old());
        $in = ['company_id' => $company->id];
        $target = User::factory()->pending()->unverified()->create($in + $this->old());
        $kept = [
            'まだ7日たっていない' => User::factory()->pending()->unverified()->create($in + ['updated_at' => now()->subDays(7)->addMinute()] + $this->old()),
            '確認が済んで、承認待ち' => User::factory()->pending()->create($in + $this->old()),
            '使える人が、アドレスを変えて未確認' => User::factory()->active()->unverified()->create($in + $this->old()),
            '停止中' => User::factory()->suspended()->unverified()->create($in + $this->old()),
            '開発者' => User::factory()->developer()->unverified()->create($this->old()),
        ];

        $this->purge();

        $this->assertModelMissing($target);
        foreach ($kept as $label => $user) {
            $this->assertNotNull($user->fresh(), $label);
        }
        $this->assertModelExists($company);
    }

    // 7日たっても管理者が確認していない、承認待ちの会社を、管理者と設定ごと消す
    public function test_old_companies_without_verified_admin_are_deleted(): void
    {
        $company = Company::factory()->pending()->create($this->old());
        $admin = User::factory()->admin()->unverified()->create(['company_id' => $company->id] + $this->old());

        $this->purge();

        $this->assertModelMissing($company);
        $this->assertModelMissing($admin);
        $this->assertSame(0, CompanySetting::query()->where('company_id', $company->id)->count());
    }

    public function test_other_companies_are_kept(): void
    {
        $make = function (Company $company, bool $verified): Company {
            $factory = User::factory()->admin();
            ($verified ? $factory : $factory->unverified())->create(['company_id' => $company->id] + $this->old());

            return $company;
        };
        $kept = [
            'まだ7日たっていない' => $make(Company::factory()->pending()->create(['created_at' => now()->subDays(6)] + $this->old()), false),
            '管理者の確認が済んで、開発者の承認待ち' => $make(Company::factory()->pending()->create($this->old()), true),
            '承認された会社（管理者がアドレスを変えて未確認）' => $make(Company::factory()->active()->create($this->old()), false),
        ];

        $this->purge();

        foreach ($kept as $label => $company) {
            $this->assertNotNull($company->fresh(), $label);
            $this->assertSame(1, $company->users()->count(), $label);
        }
    }

    // 確認メールを送ったら、その日から7日待つ。送った直後に消えると、届いたリンクを押しても先に進めないため
    public function test_sending_verification_mail_restarts_the_seven_days(): void
    {
        Notification::fake();
        $company = Company::factory()->pending()->create($this->old());
        $users = [
            '社長' => User::factory()->admin()->unverified()->create(['company_id' => $company->id] + $this->old()),
            '送り直した社員' => User::factory()->pending()->unverified()->create($this->old()),
            'アドレスを直した社員' => User::factory()->pending()->unverified()->create($this->old()),
            '同じアドレスのまま送った社員' => User::factory()->pending()->unverified()->create(['email' => 'same@a.test'] + $this->old()),
        ];
        $this->actingAs($users['社長'])->post('/email/verification-notification');
        $this->actingAs($users['送り直した社員'])->post('/email/verification-notification');
        $this->actingAs($users['アドレスを直した社員'])->patch('/verify-email', ['email' => 'right@a.test']);
        $this->actingAs($users['同じアドレスのまま送った社員'])->patch('/verify-email', ['email' => 'same@a.test']);
        Notification::assertCount(4);
        // コマンドは、だれもログインしていない状態で動く（ログインしていると、その人の会社のデータだけにしぼられる）
        Auth::logout();

        $this->purge();
        foreach ($users as $label => $user) {
            $this->assertNotNull($user->fresh(), $label);
        }
        $this->assertModelExists($company);

        $this->travel(8)->days();
        $this->purge();
        foreach ($users as $label => $user) {
            $this->assertNull($user->fresh(), $label);
        }
        $this->assertModelMissing($company);
    }

    // 1社が消せなくても、ほかの会社は消し、失敗したことを伝える
    public function test_one_failure_does_not_stop_the_others(): void
    {
        $stuck = Company::factory()->pending()->create($this->old());
        // 物件が残っていると、外部キーで止まって消せない
        Property::factory()->create(['company_id' => $stuck->id]);
        $admin = User::factory()->admin()->unverified()->create(['company_id' => $stuck->id] + $this->old());
        $other = Company::factory()->pending()->create($this->old());

        $this->artisan('registrations:purge-unverified')->assertFailed();

        // 途中まで消した管理者も、もとに戻る
        $this->assertModelExists($stuck);
        $this->assertModelExists($admin);
        $this->assertModelMissing($other);
    }

    // 他人にアドレスを使われていた本人が、消えたあとに登録できる
    public function test_real_owner_can_register_after_purge(): void
    {
        Notification::fake();
        User::factory()->pending()->unverified()->create(['email' => 'sato@a.test'] + $this->old());
        $input = [
            'company_name' => '佐藤不動産', 'license_number' => '大阪府知事(1)第11111号', 'name' => '佐藤',
            'email' => 'sato@a.test', 'password' => 'password-1234', 'password_confirmation' => 'password-1234',
        ];
        $this->post('/register/company', $input)->assertSessionHasErrors('email');

        $this->purge();

        $this->post('/register/company', $input)->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    // 毎日、自動で動く
    public function test_command_is_scheduled_daily(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'registrations:purge-unverified'));

        $this->assertCount(1, $events);
        $this->assertSame('30 3 * * *', $events->first()->expression);
    }
}
