<?php

namespace Database\Factories;

use App\Enums\ApplyMethod;
use App\Models\Company;
use App\Models\ManagementCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManagementCompany>
 */
class ManagementCompanyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->lastName().'管理',
            'apply_method' => ApplyMethod::Email,
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
        ];
    }

    /**
     * 申込みの受け付け方を決めて作る。
     * 受け付け方に合う送り先（URL・メール・FAX）が必ず要る（DB の CHECK 制約）ので、それだけを入れる
     */
    public function method(ApplyMethod $method): static
    {
        return $this->state(fn (array $attributes) => [
            'apply_method' => $method,
            'apply_url' => $method === ApplyMethod::Web ? fake()->url() : null,
            'email' => $method === ApplyMethod::Email ? fake()->safeEmail() : null,
            'fax' => $method === ApplyMethod::Fax ? fake()->phoneNumber() : null,
        ]);
    }
}
