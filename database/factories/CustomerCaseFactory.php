<?php

namespace Database\Factories;

use App\Enums\CaseStatus;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\User;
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

    // ステータスを決めて作る
    public function status(CaseStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }

    // 担当者をつけて作る。案件はその人の会社のものにする
    public function assignedTo(User $user, bool $primary = true): static
    {
        return $this
            ->state(fn (array $attributes) => ['company_id' => $user->company_id])
            ->afterCreating(function (CustomerCase $case) use ($user, $primary): void {
                $case->assignees()->attach($user->id, ['is_primary' => $primary]);
            });
    }
}
