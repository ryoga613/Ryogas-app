<?php

namespace Database\Factories;

use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Models\CustomerCase;
use App\Models\Todo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Todo>
 */
class TodoFactory extends Factory
{
    /**
     * 初期値は「手で足した、期限なし・未完了」のやること。
     * company_id は書かない（BelongsToCompany が案件の会社を入れる）
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_case_id' => CustomerCase::factory(),
            'title' => 'お客さんに連絡する',
            'due_date' => null,
            'source' => TodoSource::Manual,
        ];
    }

    // 期限をつける（'2026-12-20' の形）
    public function due(string $date): static
    {
        return $this->state(fn (array $attributes) => [
            'due_date' => $date,
        ]);
    }

    // 完了したやること
    public function done(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed_at' => now(),
        ]);
    }

    // ステータスの変更などで自動でできたやること
    public function auto(TodoKey $key): static
    {
        return $this->state(fn (array $attributes) => [
            'title' => $key->label(),
            'source' => TodoSource::Auto,
            'auto_key' => $key,
        ]);
    }
}
