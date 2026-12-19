<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // 開発者でなければ会社が必須（DB の CHECK 制約）なので、ふつうに作っても会社に入れる。
            // 会社なしの人（開発者など）を作るときは ['company_id' => null] を渡す
            'company_id' => Company::factory(),
        ];
    }

    // 会社に入っていて、使える営業の人
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Sales,
            'status' => UserStatus::Active,
        ]);
    }

    // 会社に入っていて、使える管理者
    public function admin(): static
    {
        return $this->active()->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
