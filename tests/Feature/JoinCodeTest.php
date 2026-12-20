<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Support\JoinCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JoinCodeTest extends TestCase
{
    use RefreshDatabase;

    // 見まちがえやすい I・O・0・1 を使わない「4文字-4文字」
    public function test_generate_returns_code_in_the_decided_shape(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', JoinCode::generate());
        }
    }

    // ほかの会社が使っているコードは返さない
    public function test_generate_skips_codes_already_used(): void
    {
        $used = Company::factory()->create()->join_code;

        for ($i = 0; $i < 50; $i++) {
            $this->assertNotSame($used, JoinCode::generate());
        }
    }

    // 入力は大文字にして、前後の空白を取る
    public function test_normalize(): void
    {
        $this->assertSame('K7P2-QX9M', JoinCode::normalize('  k7p2-qx9m '));
    }
}
