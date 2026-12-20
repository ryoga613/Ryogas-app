<?php

namespace Database\Factories;

use App\Enums\ApplyMethod;
use App\Models\Company;
use App\Models\ManagementCompany;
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

    // 申込みの受け付け方を決めた管理会社をつけて作る。管理会社は物件と同じ会社のものにする
    public function withManagementCompany(ApplyMethod $method): static
    {
        // 列の値を関数にすると、company_id が決まった（会社が作られた）あとで呼ばれる。
        // state() の関数の中だと company_id はまだ Company::factory() のままなので、別の会社ができてしまう
        return $this->state([
            'management_company_id' => fn (array $attributes) => ManagementCompany::factory()
                ->method($method)
                ->state(['company_id' => $attributes['company_id']]),
        ]);
    }
}
