<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\CompanyStatus;
use App\Enums\TodoSource;
use App\Enums\UserStatus;
use App\Enums\WishSource;
use App\Models\Application;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModelTest extends TestCase
{
    use RefreshDatabase;

    // ほかの会社の案件は見えない
    public function test_cases_of_other_companies_are_hidden(): void
    {
        $me = User::factory()->active()->create();
        CustomerCase::factory()->for($me->company)->count(2)->create();
        CustomerCase::factory()->count(3)->create();

        $this->actingAs($me);

        $this->assertSame(2, CustomerCase::count());
    }

    // ログインしていないとき（シーダー・コマンド・お客さん用フォーム）は絞らない
    public function test_cases_are_not_filtered_without_login(): void
    {
        CustomerCase::factory()->count(3)->create();

        $this->assertSame(3, CustomerCase::count());
    }

    // 開発者は会社に属さないので、絞らない
    public function test_developer_sees_all_companies(): void
    {
        CustomerCase::factory()->count(3)->create();
        $this->actingAs(User::factory()->create(['is_developer' => true, 'company_id' => null]));

        $this->assertSame(3, CustomerCase::count());
    }

    // 会社に入っていないのに開発者でもない人は、何も見えない（入口をすり抜けたときの守り）
    public function test_user_without_company_sees_nothing(): void
    {
        CustomerCase::factory()->count(3)->create();
        // DB の CHECK 制約で保存できない人なので、保存せずに make で作る（すり抜けた場合を再現する）
        $this->actingAs(User::factory()->make(['is_developer' => false, 'company_id' => null]));

        $this->assertSame(0, CustomerCase::count());
    }

    // 開発者でなければ会社が必須（DB の CHECK 制約。MySQL のときだけ）
    public function test_db_rejects_non_developer_without_company(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('CHECK 制約は MySQL のときだけ足している');
        }

        $this->expectException(QueryException::class);

        User::factory()->create(['is_developer' => false, 'company_id' => null]);
    }

    // やることには案件の会社IDが自動で入る
    public function test_todo_gets_company_id_from_case(): void
    {
        $case = CustomerCase::factory()->create();

        $todo = $case->todos()->create(['title' => '審査結果を確認する', 'source' => TodoSource::Manual]);

        $this->assertSame($case->company_id, $todo->company_id);
    }

    // 案件にひもづかないものには、ログイン中の人の会社IDが入る
    public function test_company_id_is_filled_from_logged_in_user(): void
    {
        $me = User::factory()->active()->create();
        $this->actingAs($me);

        $property = Property::factory()->create(['company_id' => null]);

        $this->assertSame($me->company_id, $property->company_id);
    }

    // 今の希望条件は一番新しい行
    public function test_current_wish_is_latest_row(): void
    {
        $case = CustomerCase::factory()->create();
        $case->wishes()->create(['budget' => 80000, 'source' => WishSource::Manual]);
        $case->wishes()->create(['budget' => 85000, 'source' => WishSource::Manual]);

        $this->assertSame(85000, $case->fresh()?->currentWish?->budget);
    }

    // 主担当は is_primary の人
    public function test_primary_assignee_is_the_primary_one(): void
    {
        $case = CustomerCase::factory()->create();
        $sub = User::factory()->active()->create(['company_id' => $case->company_id]);
        $main = User::factory()->active()->create(['company_id' => $case->company_id]);
        $case->assignees()->attach($sub, ['is_primary' => false]);
        $case->assignees()->attach($main, ['is_primary' => true]);

        $this->assertTrue($case->primaryAssignee()?->is($main));
    }

    // 未完了のやることだけを取れる
    public function test_open_todos_excludes_completed(): void
    {
        $case = CustomerCase::factory()->create();
        $case->todos()->create(['title' => '内見の日程を決める', 'source' => TodoSource::Manual]);
        $case->todos()->create(['title' => '希望条件を聞く', 'source' => TodoSource::Manual, 'completed_at' => now()]);

        $this->assertSame(['内見の日程を決める'], $case->openTodos()->pluck('title')->all());
    }

    // 最後に対応した日時を今にする
    public function test_touch_last_action_sets_now(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $case = CustomerCase::factory()->create(['last_action_at' => '2026-12-01 09:00:00']);

        $case->touchLastAction();

        $this->assertSame('2026-12-19 10:00:00', $case->fresh()?->last_action_at->format('Y-m-d H:i:s'));
    }

    // 列の値が Enum として読める
    public function test_status_is_cast_to_enum(): void
    {
        $case = CustomerCase::factory()->create(['status' => CaseStatus::Viewing]);

        $this->assertSame(CaseStatus::Viewing, $case->fresh()?->status);
    }

    // 申込みの入力内容はDBに平文で残らない
    public function test_application_answers_are_encrypted_in_db(): void
    {
        $app = Application::factory()->create(['answers' => ['name' => '田中一郎']]);

        $raw = DB::table('applications')->where('id', $app->id)->value('answers');

        $this->assertIsString($raw);
        $this->assertStringNotContainsString('田中一郎', $raw);
        $this->assertSame(['name' => '田中一郎'], $app->fresh()?->answers);
    }

    // 使えるのは、有効な人で、開発者か、会社が有効なときだけ
    public function test_can_use_app(): void
    {
        $active = User::factory()->active()->create();
        $pending = User::factory()->active()->create(['status' => UserStatus::Pending]);
        $suspendedCompany = User::factory()->active()->create([
            'company_id' => Company::factory()->create(['status' => CompanyStatus::Suspended])->id,
        ]);
        $developer = User::factory()->create(['is_developer' => true, 'company_id' => null, 'status' => UserStatus::Active]);

        $this->assertTrue($active->canUseApp());
        $this->assertFalse($pending->canUseApp());
        $this->assertFalse($suspendedCompany->canUseApp());
        $this->assertTrue($developer->canUseApp());
    }

    // 管理者かどうか
    public function test_is_admin(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->isAdmin());
        $this->assertFalse(User::factory()->active()->create()->isAdmin());
    }

    // 権限や所属の列（role・status・company_id）は、fill() でまとめて入れられない。
    // 画面から来た値をそのまま fill() しても、自分を管理者にしたり、ほかの会社に入ったりできないように
    public function test_permission_columns_are_not_mass_assignable(): void
    {
        $user = User::factory()->active()->create();

        foreach (['role' => 'admin', 'status' => 'active', 'company_id' => (string) Str::ulid()] as $column => $value) {
            try {
                $user->fill([$column => $value]);
                $this->fail("{$column} が一括代入できてしまう");
            } catch (MassAssignmentException) {
                $this->addToAssertionCount(1); // 止まったので OK
            }
        }
    }

    // 会社ごとにしぼるモデルの company_id も、fill() でまとめて入れられない。
    // 画面から来た値に company_id がまざっても、ほかの会社のデータを作れないように
    public function test_company_id_is_not_mass_assignable_on_company_models(): void
    {
        foreach ([new Property, new CustomerCase, new Application] as $model) {
            try {
                $model->fill(['company_id' => (string) Str::ulid()]);
                $this->fail($model::class.' の company_id が一括代入できてしまう');
            } catch (MassAssignmentException) {
                $this->addToAssertionCount(1); // 止まったので OK
            }
        }
    }
}
