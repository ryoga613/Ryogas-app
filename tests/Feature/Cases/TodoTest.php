<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\SetTodoCompleted;
use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Enums\UserStatus;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use App\Support\CaseVersion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 案件のやることを、足す・完了にする・直す・消す。営業の佐藤が、担当している田中さんの案件を動かす形で確かめる。
 * 「今」は 2027-12-10 15:00
 */
class TodoTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00');
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->case = CustomerCase::factory()->assignedTo($this->sales)
            ->create(['nickname' => '田中さん', 'last_action_at' => '2027-12-01 10:00']);
    }

    // ---- だれがさわってよいか ----

    /** @param  array<string, mixed>  $input */
    #[DataProvider('operations')]
    public function test_only_admins_and_assignees_can_touch_todos(string $method, string $path, array $input): void
    {
        $todo = $this->todo();
        $send = function (?User $by) use ($method, $path, $input, $todo): TestResponse {
            $this->flushSession();
            $input = isset($input['version']) ? [...$input, 'version' => CaseVersion::todo($todo)] : $input;

            return ($by === null ? $this : $this->actingAs($by))
                ->call($method, strtr($path, ['CASE' => $this->case->id, 'TODO' => $todo->id]), $input);
        };

        $send(null)->assertRedirect(route('login'));
        // 同じ会社でも、担当でない営業は 403。ほかの会社の人には、あるかどうかも教えない
        $send(User::factory()->active()->for($this->sales->company)->create())->assertForbidden();
        $send(User::factory()->active()->admin()->create())->assertNotFound();
        $this->assertUntouched($todo);

        $send(User::factory()->active()->admin()->for($this->sales->company)->create())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('operations')]
    public function test_todos_of_a_deleted_case_are_404(string $method, string $path, array $input): void
    {
        $todo = $this->todo();
        $this->case->delete();

        $this->actingAs($this->sales)
            ->call($method, strtr($path, ['CASE' => $this->case->id, 'TODO' => $todo->id]), $input)->assertNotFound();

        $this->assertUntouched($todo);
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function operations(): array
    {
        return [
            '足す' => ['POST', '/cases/CASE/todos', ['title' => '電話する', 'due_date' => '']],
            '完了にする' => ['PUT', '/todos/TODO/completion', ['completed' => true]],
            '直す' => ['PATCH', '/todos/TODO', ['title' => '電話する', 'due_date' => '', 'version' => 'x']],
            '消す' => ['DELETE', '/todos/TODO', ['version' => 'x']],
        ];
    }

    // ---- 足す ----

    public function test_todo_can_be_added(): void
    {
        $this->actingAs($this->sales)->post("/cases/{$this->case->id}/todos", ['title' => '14時 内見', 'due_date' => '2027-12-20'])
            ->assertRedirect()->assertInertiaFlash('success', 'やることを追加しました。');

        $todo = $this->case->todos()->sole();
        $this->assertSame(['14時 内見', '2027-12-20'], [$todo->title, $todo->due_date?->toDateString()]);
        $this->assertSame([TodoSource::Manual, null, $this->sales->id], [$todo->source, $todo->auto_key, $todo->created_by]);
        $this->assertNull($todo->completed_at);
        $this->assertSame($this->case->company_id, $todo->company_id);
        $this->assertLastAction('2027-12-10 15:00:00');
        $this->assertLogged(1);
    }

    public function test_todo_can_be_added_without_a_due_date(): void
    {
        $this->actingAs($this->sales)->post("/cases/{$this->case->id}/todos", ['title' => str_repeat('あ', 100), 'due_date' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->case->todos()->sole()->due_date);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        $input += ['title' => '電話する', 'due_date' => ''];
        $todo = $this->todo();
        $this->actingAs($this->sales);

        $this->post("/cases/{$this->case->id}/todos", $input)->assertSessionHasErrors($field);
        $this->flushSession();
        $this->actingAs($this->sales)->patch("/todos/{$todo->id}", [...$input, 'version' => CaseVersion::todo($todo)])->assertSessionHasErrors($field);

        $this->assertUntouched($todo);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidInputs(): array
    {
        return [
            '内容が空' => [['title' => ''], 'title'],
            '内容が空白だけ' => [['title' => '　 '], 'title'],
            '内容が101文字' => [['title' => str_repeat('あ', 101)], 'title'],
            '内容が文字でない' => [['title' => ['電話']], 'title'],
            'ない日' => [['due_date' => '2027-02-30'], 'due_date'],
            '年の打ちまちがい' => [['due_date' => '2100-01-01'], 'due_date'],
        ];
    }

    // 項目そのものがないのを「期限なしにする」と受けとって、期限を消してしまわないように
    public function test_due_date_must_be_sent(): void
    {
        $this->actingAs($this->sales)->post("/cases/{$this->case->id}/todos", ['title' => '電話する'])->assertSessionHasErrors('due_date');
    }

    // ---- 完了にする ----

    public function test_todo_can_be_completed_and_reopened(): void
    {
        $todo = $this->todo();

        $this->complete($todo, true)->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('completedTodo', $todo->id);
        $this->assertSame('2027-12-10 15:00:00', $todo->refresh()->completed_at?->toDateTimeString());
        $this->assertLastAction('2027-12-10 15:00:00');

        // まちがえて押したのを戻しただけなので、最後に対応した日時は変えない
        $this->travelTo('2027-12-11 09:00');
        $this->flushSession();
        $this->complete($todo, false)->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '未完了に戻しました。')->assertInertiaFlashMissing('completedTodo');
        $this->assertNull($todo->refresh()->completed_at);
        $this->assertLastAction('2027-12-10 15:00:00');
        $this->assertLogged(2);
    }

    // 2人が続けて「完了にする」を押しても、未完了には戻らず、はじめに終えた日時のまま
    public function test_completing_twice_changes_only_once(): void
    {
        $todo = $this->todo();
        $this->complete($todo, true);
        $this->travelTo('2027-12-11 09:00');
        $this->flushSession();

        // completedTodo を送ると［元に戻す］が出て、先に終えた人の記録を消せてしまう
        $this->complete($todo, true)->assertRedirect()
            ->assertInertiaFlash('info', 'もう完了になっています。')->assertInertiaFlashMissing('completedTodo');

        $this->assertSame('2027-12-10 15:00:00', $todo->refresh()->completed_at?->toDateTimeString());
        $this->assertLastAction('2027-12-10 15:00:00');
        $this->assertLogged(1);
    }

    public function test_reopening_twice_changes_only_once(): void
    {
        $todo = $this->todo();

        $this->complete($todo, false)->assertRedirect()
            ->assertInertiaFlash('info', 'もう未完了になっています。')->assertInertiaFlashMissing('success');

        $this->assertUntouched($todo);
    }

    // 画面を開いている間に利用を止められた人は、ログイン画面へ移る。そこで「完了にしました」と出さないように
    public function test_suspended_user_is_not_told_that_the_todo_was_completed(): void
    {
        $todo = $this->todo();
        $this->sales->status = UserStatus::Suspended;
        $this->sales->save();

        $this->complete($todo, true)->assertRedirect(route('login'))->assertInertiaFlashMissing('completedTodo');

        $this->assertUntouched($todo);
    }

    public function test_completed_must_be_true_or_false(): void
    {
        $todo = $this->todo();

        $this->actingAs($this->sales)->put("/todos/{$todo->id}/completion", [])->assertSessionHasErrors('completed');
        $this->assertUntouched($todo);
    }

    // 渡されたやることは古いかもしれないので、案件をロックしてから、今の状態を読み直す
    public function test_todo_is_read_again_after_locking_the_case(): void
    {
        $todo = $this->todo();
        $readBefore = Todo::query()->findOrFail($todo->id);
        $todo->update(['completed_at' => '2027-12-09 10:00']);
        $locks = 0;
        DB::listen(function (QueryExecuted $query) use (&$locks): void {
            $locks += (int) (str_contains($query->sql, 'from `customer_cases`') && str_ends_with($query->sql, 'for update'));
        });

        $this->assertFalse(app(SetTodoCompleted::class)->handle($readBefore, $this->sales, true));

        $this->assertSame(1, $locks);
        $this->assertSame('2027-12-09 10:00:00', $todo->refresh()->completed_at?->toDateTimeString());
    }

    // ---- 直す ----

    // 予定を直しただけで「3日動きなし」の印が消えないように、最後に対応した日時は変えない
    public function test_todo_can_be_edited(): void
    {
        $todo = $this->todo();

        $this->edit($todo, ['title' => '書類を送る', 'due_date' => ''])
            ->assertRedirect()->assertInertiaFlash('success', 'やることを保存しました。');

        $todo->refresh();
        $this->assertSame(['書類を送る', null], [$todo->title, $todo->due_date]);
        $this->assertLastAction('2027-12-01 10:00:00');
        $this->assertLogged(1);
    }

    // 自動のやることの内容は、同じものがもうあるかを見分けるのに使うので、変えない
    public function test_only_the_due_date_of_an_auto_todo_can_be_edited(): void
    {
        $todo = $this->todo(auto: true);

        $this->edit($todo, ['title' => '書きかえた', 'due_date' => '2027-12-25'])->assertSessionHasNoErrors();

        $todo->refresh();
        $this->assertSame([TodoKey::Screening->label(), '2027-12-25'], [$todo->title, $todo->due_date?->toDateString()]);
    }

    /** @param  array<string, mixed>  $byOther */
    #[DataProvider('changesByOthers')]
    public function test_change_by_someone_else_is_not_overwritten(array $byOther): void
    {
        $todo = $this->todo();
        $version = CaseVersion::todo($todo);
        $todo->update($byOther);
        $todo->refresh();

        $this->edit($todo, ['title' => '書類を送る', 'due_date' => '2027-12-12'], $version)
            ->assertRedirect()->assertSessionHas('status', 'case-changed')->assertInertiaFlashMissing('success');

        $this->assertUntouched($todo);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function changesByOthers(): array
    {
        return [
            '内容' => [['title' => 'メールする']],
            '期限' => [['due_date' => '2027-12-30']],
            '完了にした' => [['completed_at' => '2027-12-10 14:00']],
        ];
    }

    // 2回続けて押したとき。2回目の合い札は古いが、内容は今と同じなので止めない
    public function test_saving_twice_changes_only_once(): void
    {
        $todo = $this->todo();
        $version = CaseVersion::todo($todo);
        $input = ['title' => '書類を送る', 'due_date' => '2027-12-20'];

        $this->edit($todo, $input, $version);
        $this->flushSession();
        $this->edit($todo, $input, $version)->assertSessionMissing('status');

        $this->assertLogged(1);
    }

    // ---- 消す ----

    public function test_manual_todo_can_be_deleted(): void
    {
        $todo = $this->todo();

        $this->remove($todo)
            ->assertRedirect()->assertInertiaFlash('success', 'やることを削除しました。');

        $this->assertModelMissing($todo);
        $this->assertLastAction('2027-12-01 10:00:00');
        $this->assertLogged(1);
    }

    public function test_auto_todo_cannot_be_deleted(): void
    {
        $todo = $this->todo(auto: true);

        $this->remove($todo)->assertForbidden();

        $this->assertUntouched($todo);
    }

    // 消すと元に戻せないので、確かめている間にほかの人が完了にしたり直したりしたものは、消さない
    /** @param  array<string, mixed>  $byOther */
    #[DataProvider('changesByOthers')]
    public function test_todo_changed_by_someone_else_is_not_deleted(array $byOther): void
    {
        $todo = $this->todo();
        $version = CaseVersion::todo($todo);
        $todo->update($byOther);
        $todo->refresh();

        $this->remove($todo, $version)
            ->assertRedirect()->assertSessionHas('status', 'case-changed')->assertInertiaFlashMissing('success');

        $this->assertUntouched($todo);
    }

    public function test_version_is_required_to_delete(): void
    {
        $todo = $this->todo();

        $this->actingAs($this->sales)->delete("/todos/{$todo->id}")->assertSessionHasErrors('version');

        $this->assertUntouched($todo);
    }

    // ---- 部品 ----

    // 期限が 12/15 のやること
    private function todo(bool $auto = false): Todo
    {
        $factory = Todo::factory()->for($this->case)->due('2027-12-15');

        return ($auto ? $factory->auto(TodoKey::Screening) : $factory)->create()->refresh();
    }

    /** @return TestResponse<Response> */
    private function complete(Todo $todo, bool $completed): TestResponse
    {
        return $this->actingAs($this->sales)->put("/todos/{$todo->id}/completion", ['completed' => $completed]);
    }

    /**
     * $version を書かなければ、開いたばかりの画面から送った形にする
     *
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function edit(Todo $todo, array $input, ?string $version = null): TestResponse
    {
        return $this->actingAs($this->sales)->patch("/todos/{$todo->id}", [...$input, 'version' => $version ?? CaseVersion::todo($todo)]);
    }

    /** @return TestResponse<Response> */
    private function remove(Todo $todo, ?string $version = null): TestResponse
    {
        return $this->actingAs($this->sales)->delete("/todos/{$todo->id}", ['version' => $version ?? CaseVersion::todo($todo)]);
    }

    private function assertLastAction(string $expected): void
    {
        $this->assertSame($expected, $this->case->refresh()->last_action_at->toDateTimeString());
    }

    private function assertLogged(int $times): void
    {
        $this->assertSame($times, DB::table('audit_logs')->where(['action' => 'case.updated', 'subject_id' => $this->case->id])->count());
        $this->assertDatabaseCount('audit_logs', $times);
    }

    // やることは渡したときのまま1件だけで、案件にも記録が残っていない
    private function assertUntouched(Todo $todo): void
    {
        $this->assertSame($todo->getAttributes(), Todo::withoutGlobalScopes()->sole()->getAttributes());
        $this->assertSame('2027-12-01 10:00:00', DB::table('customer_cases')->where('id', $this->case->id)->value('last_action_at'));
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
