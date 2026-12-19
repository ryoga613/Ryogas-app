<?php

namespace Tests\Feature;

use App\Enums\ApplyMethod;
use App\Enums\GuaranteeBase;
use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// DB の制約（CHECK 制約・ユニーク制約）が、まちがったデータを止めるかを確かめる。
// 制約は MySQL のときだけ足しているので、ほかの DB ではスキップする
class DatabaseConstraintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('制約は MySQL のときだけ足している');
        }
    }

    // web なのに申込み URL がない管理会社は、保存できない
    public function test_management_company_needs_destination_for_its_method(): void
    {
        $company = Company::factory()->create();

        $this->expectException(QueryException::class);

        $company->managementCompanies()->create([
            'name' => '大阪住宅管理',
            'apply_method' => ApplyMethod::Web,
            'email' => 'apply@example.com', // メールはあっても、web なら URL が必要
        ]);
    }

    // 方法に合う送り先があれば、保存できる
    public function test_management_company_with_matching_destination_is_saved(): void
    {
        $company = Company::factory()->create();

        foreach ([
            [ApplyMethod::Web, 'apply_url', 'https://example.com/apply'],
            [ApplyMethod::Email, 'email', 'apply@example.com'],
            [ApplyMethod::Fax, 'fax', '06-1234-5678'],
        ] as [$method, $column, $value]) {
            $company->managementCompanies()->create([
                'name' => "{$method->value} の管理会社",
                'apply_method' => $method,
                $column => $value,
            ]);
        }

        $this->assertSame(3, $company->managementCompanies()->count());
    }

    // 同じ会社に「最初に選んでおく保証会社」を2つ作れない
    public function test_only_one_default_guarantee_company_per_company(): void
    {
        $company = Company::factory()->create();
        $this->createGuarantee($company, 'A保証', isDefault: true);

        $this->expectException(QueryException::class);

        $this->createGuarantee($company, 'B保証', isDefault: true);
    }

    // ちがう会社なら、それぞれ1つずつ持てる。最初に選ばないものは、いくつでも持てる
    public function test_default_guarantee_is_per_company_and_non_defaults_are_free(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $this->createGuarantee($companyA, 'A保証', isDefault: true);
        $this->createGuarantee($companyB, 'A保証', isDefault: true);
        $this->createGuarantee($companyA, 'B保証', isDefault: false);
        $this->createGuarantee($companyA, 'C保証', isDefault: false);

        $this->assertSame(3, $companyA->guaranteeCompanies()->count());
        $this->assertSame(1, $companyB->guaranteeCompanies()->count());
    }

    private function createGuarantee(Company $company, string $name, bool $isDefault): void
    {
        $company->guaranteeCompanies()->create([
            'name' => $name,
            'initial_rate' => '50.00',
            'base' => GuaranteeBase::cases()[0],
            'is_default' => $isDefault,
        ]);
    }
}
