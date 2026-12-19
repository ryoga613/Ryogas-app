<?php

namespace Database\Factories;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'license_number' => '大阪府知事(1)第'.fake()->unique()->numerify('#####').'号',
            'join_code' => fake()->unique()->regexify('[A-Z0-9]{4}-[A-Z0-9]{4}'),
            'status' => CompanyStatus::Active,
            'approved_at' => now(),
        ];
    }
}
