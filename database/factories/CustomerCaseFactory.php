<?php

namespace Database\Factories;

use App\Enums\CaseStatus;
use App\Models\Company;
use App\Models\CustomerCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerCase>
 */
class CustomerCaseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'nickname' => fake()->lastName().'さん',
            'status' => CaseStatus::Hearing,
            'last_action_at' => now(),
        ];
    }
}
