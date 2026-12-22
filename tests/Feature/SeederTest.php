<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\DisclosureTemplate;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\DisclosureTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    // 会社は5つ（使える会社2つ・承認待ち2つ・停止中1つ）で、どの会社にも設定が1行ある
    public function test_seeds_companies_in_each_status_with_settings(): void
    {
        $this->seed();

        $this->assertSame(2, Company::query()->where('status', CompanyStatus::Active)->count());
        $this->assertSame(2, Company::query()->where('status', CompanyStatus::Pending)->count());
        $this->assertSame(1, Company::query()->where('status', CompanyStatus::Suspended)->count());
        $this->assertFalse(Company::query()->whereDoesntHave('setting')->exists());
    }

    // A不動産の案件は14件で、田中さんは審査中・「連絡あり」・期限切れのやることつき
    public function test_seeds_cases_of_company_a(): void
    {
        $this->seed();
        $a = Company::query()->where('name', 'A不動産')->sole();

        $this->assertSame(14, CustomerCase::query()->where('company_id', $a->id)->count());

        $tanaka = CustomerCase::query()->where('nickname', '田中さん')->sole();
        $this->assertSame(CaseStatus::Screening, $tanaka->status);
        $this->assertTrue($tanaka->has_new_contact);
        $this->assertTrue($tanaka->openTodos()->where('due_date', '<', today())->exists());
    }

    // 使える人・使えない人が、それぞれの状態で入っている。開発者は1人だけ
    public function test_seeds_users_in_each_state(): void
    {
        $this->seed();

        $this->assertTrue(User::query()->where('email', 'sato@a.test')->sole()->canUseApp());
        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->sole()->canUseApp());
        // 伊藤さんは active だが、会社（C不動産）が承認待ちなので使えない
        $this->assertFalse(User::query()->where('email', 'ito@c.test')->sole()->canUseApp());

        // 開発者は会社にも役割にも入らず、使える状態で入っている
        $developer = User::query()->where('is_developer', true)->sole();
        $this->assertSame('nakano@dev.test', $developer->email);
        $this->assertNull($developer->company_id);
        $this->assertNull($developer->role);
        $this->assertTrue($developer->canUseApp());
    }

    // 画面を確かめるのに要る「使えない人」が、種類ごとに入っている
    public function test_seeds_every_kind_of_unusable_user(): void
    {
        $this->seed();
        $find = fn (string $email): User => User::query()->where('email', $email)->sole();

        // 本人が理由で使えない人（待っても使えるようにならない）
        $expected = [
            'ikeda@a.test' => UserStatus::Suspended,
            'ishikawa@a.test' => UserStatus::Reported,
            'maeda@a.test' => UserStatus::Rejected,
        ];
        foreach ($expected as $email => $status) {
            $this->assertSame($status, $find($email)->status, $email);
            $this->assertNull($find($email)->pendingReason(), $email);
        }

        // 待てば使えるようになる人
        $this->assertSame('member_pending', $find('hashimoto@a.test')->pendingReason());
        $this->assertSame('company_suspended', $find('fujita@d.test')->pendingReason());
        $this->assertSame('company_suspended', $find('abe@d.test')->pendingReason());
        $this->assertSame('company_pending', $find('okada@e.test')->pendingReason());

        // メール認証がまだの人
        $this->assertFalse($find('hashimoto@a.test')->hasVerifiedEmail());
        $this->assertFalse($find('okada@e.test')->hasVerifiedEmail());

        // 2人目の管理者（管理者どうしの操作を確かめる用）
        $this->assertTrue($find('saito@a.test')->canUseApp());
        $this->assertSame(UserRole::Admin, $find('saito@a.test')->role);

        // 報告された人のアドレスは、止めたメールアドレスにも入っている
        $blocked = BlockedEmail::query()->sole();
        $this->assertSame('ishikawa@a.test', $blocked->email);
        $this->assertSame($find('watanabe@a.test')->id, $blocked->reported_by);
    }

    // デモの人は、全員が同じパスワードでログインできる
    public function test_all_demo_users_share_the_same_password(): void
    {
        $this->seed();

        $this->assertSame(15, User::query()->count());
        foreach (User::query()->get() as $user) {
            $this->assertTrue(Hash::check(DemoSeeder::PASSWORD, $user->password), $user->email);
        }
    }

    // もう入っている手元の DB にも流せるように、2回流しても増えない。変えた状態も、もとに戻さない
    public function test_demo_user_seeder_can_run_twice(): void
    {
        $this->seed();
        $ikeda = User::query()->where('email', 'ikeda@a.test')->sole();
        $ikeda->status = UserStatus::Active;
        $ikeda->save();

        $this->seed(DemoUserSeeder::class);

        $this->assertSame(15, User::query()->count());
        $this->assertSame(5, Company::query()->count());
        $this->assertSame(1, BlockedEmail::query()->count());
        $this->assertSame(UserStatus::Active, $ikeda->refresh()->status);
    }

    // 足す分だけのシーダーを直接流しても、手元とテスト以外では入らない
    public function test_demo_user_seeder_does_not_run_in_other_environments(): void
    {
        $this->app['env'] = 'staging';

        $this->seed(DemoUserSeeder::class);

        $this->assertSame(0, User::query()->count());
    }

    // 手元（local）とテスト（testing）以外では、デモデータを入れない
    public function test_demo_data_is_not_seeded_in_other_environments(): void
    {
        $this->app['env'] = 'staging';

        $this->seed();

        $this->assertSame(0, Company::query()->count());
        $this->assertSame(0, User::query()->count());
        // 重説のひな形は、どの環境でも入れる
        $this->assertSame(1, DisclosureTemplate::query()->count());
    }

    // 重説のひな形は本番でも流すので、2回流しても1行のまま
    public function test_disclosure_template_seeder_can_run_twice(): void
    {
        $this->seed(DisclosureTemplateSeeder::class);
        $this->seed(DisclosureTemplateSeeder::class);

        $this->assertSame(1, DisclosureTemplate::query()->count());
    }
}
