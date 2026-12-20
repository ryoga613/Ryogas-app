<?php

namespace Tests\Feature;

use App\Enums\ProrationMethod;
use App\Enums\Rounding;
use App\Models\Company;
use App\Models\CompanySetting;
use Database\Seeders\DisclosureTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateCompanyDefaultsTest extends TestCase
{
    use RefreshDatabase;

    // Factory で会社を作ると、設定が初期値で1行できる
    public function test_company_factory_creates_default_setting(): void
    {
        $company = Company::factory()->create();

        $setting = CompanySetting::query()->where('company_id', $company->id)->sole();
        $this->assertSame('1.00', $setting->brokerage_fee_months);
        $this->assertSame('10.00', $setting->tax_rate);
        $this->assertSame(ProrationMethod::DaysInMonth, $setting->proration_method);
        $this->assertTrue($setting->prorate_common_fee);
        $this->assertSame(Rounding::Floor, $setting->rounding);
        $this->assertNull($setting->next_next_month_from_day);
        $this->assertSame(7, $setting->form_link_expire_days);
        // 重説のひな形がまだないので null
        $this->assertNull($setting->disclosure_template_id);
    }

    // 重説のひな形があれば、それを設定に入れる
    public function test_setting_uses_disclosure_template(): void
    {
        $this->seed(DisclosureTemplateSeeder::class);

        $company = Company::factory()->create();

        $this->assertNotNull($company->setting()->sole()->disclosure_template_id);
    }
}
