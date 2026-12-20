<?php

namespace Tests\Feature;

use App\Enums\ApplyMethod;
use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Models\CustomerCase;
use App\Models\GuaranteeCompany;
use App\Models\ManagementCompany;
use App\Models\Property;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// あとのテストで使う Factory の形が、思ったとおりのデータを作るか
class FactoryTest extends TestCase
{
    use RefreshDatabase;

    // 受け付け方がどれでも、管理会社を作れる（DB の CHECK 制約に引っかからない）
    #[DataProvider('applyMethods')]
    public function test_management_company_factory_fits_constraint(ApplyMethod $method): void
    {
        $company = ManagementCompany::factory()->method($method)->create();

        $this->assertSame($method, $company->apply_method);
    }

    /** @return array<string, array{ApplyMethod}> */
    public static function applyMethods(): array
    {
        return ['web' => [ApplyMethod::Web], 'email' => [ApplyMethod::Email], 'fax' => [ApplyMethod::Fax]];
    }

    // 物件の管理会社は、物件と同じ会社のもの
    public function test_property_management_company_is_same_company(): void
    {
        $property = Property::factory()->withManagementCompany(ApplyMethod::Fax)->create();

        $management = ManagementCompany::query()->findOrFail($property->management_company_id);
        $this->assertSame($property->company_id, $management->company_id);
    }

    // 担当者をつけた案件は、その人の会社のもので、その人が主担当
    public function test_case_assigned_to_user(): void
    {
        $user = User::factory()->active()->create();

        $case = CustomerCase::factory()->assignedTo($user)->create();

        $this->assertSame($user->company_id, $case->company_id);
        $this->assertSame($user->id, $case->primaryAssignee()?->id);
    }

    // やることは、案件と同じ会社のものになる。auto() は自動のやることになる
    public function test_todo_factory(): void
    {
        $todo = Todo::factory()->auto(TodoKey::Screening)->due('2026-12-24')->create();

        $case = CustomerCase::query()->findOrFail($todo->customer_case_id);
        $this->assertSame($case->company_id, $todo->company_id);
        $this->assertSame(TodoSource::Auto, $todo->source);
        $this->assertSame(TodoKey::Screening, $todo->auto_key);
        $this->assertSame('2026-12-24', $todo->due_date?->toDateString());
        $this->assertNotNull(Todo::factory()->done()->create()->completed_at);
    }

    // 開発者は会社なしで使える。承認待ち・停止の人は使えない
    public function test_user_states(): void
    {
        $this->assertTrue(User::factory()->developer()->create()->canUseApp());
        $this->assertFalse(User::factory()->pending()->create()->canUseApp());
        $this->assertFalse(User::factory()->suspended()->create()->canUseApp());
    }

    // 保証会社の率と定額
    public function test_guarantee_company_states(): void
    {
        $rate = GuaranteeCompany::factory()->rate('40.00', 20000)->create();
        $this->assertSame('40.00', $rate->initial_rate);
        $this->assertSame(20000, $rate->min_amount);

        $fixed = GuaranteeCompany::factory()->fixed(30000)->create();
        $this->assertNull($fixed->initial_rate);
        $this->assertSame(30000, $fixed->fixed_amount);
    }
}
