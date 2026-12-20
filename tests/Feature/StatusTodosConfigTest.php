<?php

namespace Tests\Feature;

use App\Enums\TodoKey;
use Tests\TestCase;

// config/status_todos.php の書きまちがいを見つける
class StatusTodosConfigTest extends TestCase
{
    // TodoKey の10種類が、どれも config のどこかで使われている
    public function test_every_todo_key_has_a_rule(): void
    {
        $usedKeys = array_column(config('status_todos'), 'auto_key');

        foreach (TodoKey::cases() as $key) {
            $this->assertContains($key->value, $usedKeys, "{$key->value} の決まりがない");
        }
    }

    // どの決まりも、決めた形で書かれている
    public function test_every_rule_has_valid_shape(): void
    {
        foreach (config('status_todos') as $name => $rule) {
            $this->assertNotNull(TodoKey::tryFrom($rule['auto_key']), "{$name} の auto_key が TodoKey にない");
            $this->assertNotEmpty($rule['titles'], "{$name} に文言がない");
            foreach ($rule['titles'] as $title) {
                // todos.title は100文字まで
                $this->assertLessThanOrEqual(100, mb_strlen($title), "{$name} の文言が長すぎる");
            }
            $this->assertIsInt($rule['days']);
            $this->assertGreaterThanOrEqual(0, $rule['days']);
            $this->assertContains($rule['unit'], ['days', 'months'], "{$name} の unit がおかしい");
            $this->assertContains($rule['from'], ['today', 'viewing_date'], "{$name} の from がおかしい");
        }
    }
}
