<?php

namespace Tests\Feature\Settings;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// 会社コードの作り直し
class JoinCodeRegenerationTest extends TestCase
{
    use RefreshDatabase;

    // 作り直すと、古いコードでは参加できず、新しいコードで参加できる。ほかの会社のコードは変わらない
    public function test_old_code_stops_working_after_regeneration(): void
    {
        $company = Company::factory()->create(['join_code' => 'K7P2-QX9M']);
        $other = Company::factory()->create(['join_code' => 'AAAA-BBBB']);
        $admin = User::factory()->admin()->create(['company_id' => $company->id]);

        $this->actingAs($admin)->from('/settings/members')->post('/settings/join-code')
            ->assertRedirect('/settings/members')->assertInertiaFlash('success', '会社コードを作り直しました。古いコードはもう使えません。');

        $newCode = $company->refresh()->join_code;
        $this->assertNotSame('K7P2-QX9M', $newCode);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $newCode);
        $this->assertSame('AAAA-BBBB', $other->refresh()->join_code);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'company.join_code_regenerated', 'subject_id' => $company->id, 'user_id' => $admin->id,
        ]);

        auth()->guard('web')->logout();
        $input = ['name' => '山本', 'email' => 'yamamoto@a.test', 'password' => 'password1234', 'password_confirmation' => 'password1234'];
        $this->post('/register/join', ['join_code' => 'K7P2-QX9M', ...$input])->assertSessionHasErrors('join_code');
        $this->post('/register/join', ['join_code' => $newCode, ...$input])->assertSessionHasNoErrors();
        $this->assertSame($company->id, User::query()->where('email', 'yamamoto@a.test')->sole()->company_id);
    }
}
