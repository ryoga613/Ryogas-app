<?php

namespace Database\Factories;

use App\Actions\Company\CreateCompanyDefaults;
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

    // 会社を作ったら、本番の登録と同じように設定の1行も作る
    public function configure(): static
    {
        return $this->afterCreating(function (Company $company): void {
            app(CreateCompanyDefaults::class)->handle($company);
        });
    }

    // 承認されて使える会社（初期値と同じ。テストで「使える会社」とはっきり書きたいとき用）
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CompanyStatus::Active,
            'approved_at' => now(),
        ]);
    }

    // 開発者の承認待ちの会社
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CompanyStatus::Pending,
            'approved_at' => null,
        ]);
    }
}
