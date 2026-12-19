<?php

namespace Database\Factories;

use App\Enums\ApplicationStatus;
use App\Enums\ApplyMethod;
use App\Models\Application;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            // 案件と物件は、申込みと同じ会社のものにする（上の company_id が先に決まってから呼ばれる）
            'customer_case_id' => fn (array $attributes) => CustomerCase::factory()->state(['company_id' => $attributes['company_id']]),
            'property_id' => fn (array $attributes) => Property::factory()->state(['company_id' => $attributes['company_id']]),
            'method' => ApplyMethod::Email,
            'status' => ApplicationStatus::Preparing,
        ];
    }
}
