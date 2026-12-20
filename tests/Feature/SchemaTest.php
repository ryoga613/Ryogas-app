<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    // v1の21テーブルが全部ある
    public function test_all_v1_tables_exist(): void
    {
        foreach (['companies', 'users', 'blocked_emails', 'customer_cases', 'customer_wishes', 'case_assignees',
            'case_status_histories', 'todos', 'messages', 'applications', 'company_settings',
            'guarantee_companies', 'fixed_fees', 'management_companies', 'properties', 'cost_estimates',
            'cost_estimate_items', 'disclosure_templates', 'property_disclosures', 'disclosure_documents', 'audit_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "{$t} がない");
        }
    }

    // 期限の日数の表はやめた（日数は config/status_todos.php に固定）
    public function test_todo_deadline_rules_table_is_dropped(): void
    {
        $this->assertFalse(Schema::hasTable('todo_deadline_rules'));
    }

    // users に足した列がある
    public function test_users_has_added_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['company_id', 'role', 'status', 'is_developer', 'takken_number',
            'approved_at', 'reported_at', 'reported_by']));
    }
}
