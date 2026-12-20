<?php

namespace Database\Factories;

use App\Enums\GuaranteeBase;
use App\Models\Company;
use App\Models\GuaranteeCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuaranteeCompany>
 */
class GuaranteeCompanyFactory extends Factory
{
    /**
     * 初期値は「家賃＋共益費の50%、最低金額なし」
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->lastName().'保証',
            'initial_rate' => '50.00',
            'base' => GuaranteeBase::RentAndCommonFee,
            'min_amount' => null,
            'fixed_amount' => null,
            'is_default' => false,
            'is_active' => true,
        ];
    }

    // 率で計算する保証会社（$rate は '50.00' のような文字、$min は最低金額の円）
    public function rate(string $rate, ?int $min = null): static
    {
        return $this->state(fn (array $attributes) => [
            'initial_rate' => $rate,
            'min_amount' => $min,
            'fixed_amount' => null,
        ]);
    }

    // 定額の保証会社
    public function fixed(int $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'initial_rate' => null,
            'min_amount' => null,
            'fixed_amount' => $amount,
        ]);
    }
}
