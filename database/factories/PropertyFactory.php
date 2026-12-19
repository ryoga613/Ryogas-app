<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->streetName().'マンション',
            'room_number' => (string) fake()->numberBetween(101, 905),
            'rent' => 80000,
        ];
    }
}
