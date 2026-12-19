<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    // 操作ログが1行でき、だれが・何を・どれにしたかが入る
    public function test_record_writes_one_row(): void
    {
        $case = CustomerCase::factory()->create();
        $user = User::factory()->active()->create(['company_id' => $case->company_id]);

        Audit::record('case.viewed', $case, $user);

        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $case->company_id,
            'user_id' => $user->id,
            'action' => 'case.viewed',
            'subject_type' => 'customer_case', // クラス名ではなく短い名前（morph map）
            'subject_id' => $case->id,
            'ip_address' => '127.0.0.1',
        ]);
    }

    // $by を省くと、ログイン中の人になる
    public function test_record_uses_logged_in_user_by_default(): void
    {
        $case = CustomerCase::factory()->create();
        $user = User::factory()->active()->create(['company_id' => $case->company_id]);
        $this->actingAs($user);

        Audit::record('case.viewed', $case);

        $this->assertSame($user->id, AuditLog::sole()->user_id);
    }

    // 記録から、対象の案件をたどれる
    public function test_subject_can_be_loaded(): void
    {
        $case = CustomerCase::factory()->create();

        Audit::record('case.viewed', $case, User::factory()->active()->create(['company_id' => $case->company_id]));

        $this->assertTrue(AuditLog::sole()->subject?->is($case));
    }

    // 会社そのものについての記録は、その会社の記録になる
    public function test_record_for_company_uses_its_own_id(): void
    {
        $user = User::factory()->active()->create();

        Audit::record('company.updated', $user->company()->sole(), $user);

        $this->assertSame($user->company_id, AuditLog::sole()->company_id);
    }
}
