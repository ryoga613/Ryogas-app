<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\DisclosureTemplate;
use App\Models\User;
use Database\Seeders\DisclosureTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    // 会社は3つ（使える会社2つ・承認待ち1つ）で、どの会社にも設定が1行ある
    public function test_seeds_three_companies_with_settings(): void
    {
        $this->seed();

        $this->assertSame(2, Company::query()->where('status', CompanyStatus::Active)->count());
        $this->assertSame(1, Company::query()->where('status', CompanyStatus::Pending)->count());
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

    // 使える人・使えない人が、それぞれの状態で入っている。開発者は入れない
    public function test_seeds_users_in_each_state(): void
    {
        $this->seed();

        $this->assertTrue(User::query()->where('email', 'sato@a.test')->sole()->canUseApp());
        $this->assertFalse(User::query()->where('email', 'yamamoto@a.test')->sole()->canUseApp());
        // 伊藤さんは active だが、会社（C不動産）が承認待ちなので使えない
        $this->assertFalse(User::query()->where('email', 'ito@c.test')->sole()->canUseApp());

        // 全部の会社が見える開発者は、デモデータに入れない（要るときは user:make-developer で作る）
        $this->assertFalse(User::query()->where('is_developer', true)->exists());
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
