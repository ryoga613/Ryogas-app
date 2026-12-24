<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\ChangeCaseStatus;
use App\Actions\Cases\SetViewingDate;
use App\Enums\CaseStatus;
use App\Enums\TodoKey;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * ステータスと内見日を変える。営業の佐藤が、担当している田中さん（物件提案）の案件を動かす形で確かめる。
 * 「今」は 2027-12-10 15:00
 */
class ChangeStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00');
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->case = CustomerCase::factory()->assignedTo($this->sales)->status(CaseStatus::Proposal)
            ->create(['nickname' => '田中さん', 'last_action_at' => '2027-12-01 10:00']);
    }

    // ---- だれが変えてよいか ----

    public function test_admin_can_change_a_case_of_others(): void
    {
        $admin = User::factory()->admin()->create(['company_id' => $this->sales->company_id]);

        $this->putStatus(['to' => 'hearing'], $admin)->assertRedirect()->assertSessionHasNoErrors();
        $this->putViewingDate('2027-12-20', $admin)->assertRedirect()->assertSessionHasNoErrors();

        $this->case->refresh();
        $this->assertSame(CaseStatus::Hearing, $this->case->status);
        $this->assertSame('2027-12-20', $this->case->viewing_date?->toDateString());
    }

    // 同じ会社でも、担当でない営業は 403。ほかの会社の人には、案件があるかどうかも教えない（404）
    public function test_people_who_cannot_change_the_case(): void
    {
        $people = [
            '担当でない営業' => [User::factory()->active()->create(['company_id' => $this->sales->company_id]), 403],
            'ほかの会社の管理者' => [User::factory()->admin()->create(), 404],
        ];

        foreach ($people as $who => [$user, $code]) {
            $this->assertSame($code, $this->putStatus(['to' => 'hearing'], $user)->getStatusCode(), $who);
            $this->assertSame($code, $this->putViewingDate('2027-12-20', $user)->getStatusCode(), $who);
        }
        $this->assertNothingChanged();
    }

    public function test_guests_cannot_change_the_case(): void
    {
        $this->put("/cases/{$this->case->id}/status", ['to' => 'hearing'])->assertRedirect(route('login', absolute: false));
        $this->put("/cases/{$this->case->id}/viewing-date", ['viewing_date' => null])->assertRedirect(route('login', absolute: false));
        $this->assertNothingChanged();
    }

    public function test_deleted_or_missing_case_is_404(): void
    {
        $this->case->delete();
        $this->putStatus(['to' => 'hearing'])->assertNotFound();

        $this->case->id = strtolower((string) Str::ulid());
        $this->putStatus(['to' => 'hearing'])->assertNotFound();
    }

    // ---- ステータスを変える ----

    public function test_changing_status_records_everything(): void
    {
        $this->putStatus(['to' => 'viewing', 'note' => '気に入った部屋があった'])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', 'ステータスを「内見」に変えました。');

        $this->case->refresh();
        $this->assertSame(CaseStatus::Viewing, $this->case->status);
        $this->assertNull($this->case->viewing_date);
        $this->assertSame('2027-12-10 15:00:00', $this->case->last_action_at->toDateTimeString());

        $history = $this->case->statusHistories()->sole();
        $this->assertSame(
            [CaseStatus::Proposal, CaseStatus::Viewing, $this->sales->id, '気に入った部屋があった'],
            [$history->from_status, $history->to_status, $history->changed_by, $history->note],
        );

        $this->assertSame(['内見の日程を決める 2027-12-11'], $this->todos());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.status_changed', 'subject_id' => $this->case->id,
            'user_id' => $this->sales->id, 'company_id' => $this->sales->company_id,
        ]);
    }

    public function test_moving_to_viewing_with_a_date_asks_for_impressions_the_next_day(): void
    {
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20']);

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // 2回目の内見で日付を空にしたら、前の内見の日付は残さない（過ぎた日付のやることができてしまうため）
    public function test_old_viewing_date_is_not_reused(): void
    {
        $this->case->update(['viewing_date' => '2027-12-01']);

        $this->putStatus(['to' => 'viewing', 'viewing_date' => '']);

        $this->assertNull($this->case->refresh()->viewing_date);
        $this->assertSame(['内見の日程を決める 2027-12-11'], $this->todos());
    }

    // 内見のほかに進めるときは、内見日が送られてきても使わない
    public function test_viewing_date_is_kept_when_moving_to_other_statuses(): void
    {
        $this->case->update(['viewing_date' => '2027-12-05']);

        $this->putStatus(['to' => 'hearing', 'viewing_date' => 'x'])->assertSessionHasNoErrors();

        $this->assertSame('2027-12-05', $this->case->refresh()->viewing_date?->toDateString());
    }

    // ボタンを2回続けて押しても、履歴もやることも1つだけ
    public function test_sending_twice_changes_only_once(): void
    {
        $this->putStatus(['to' => 'viewing']);
        // 知らせは次の画面を開くまで残るので、1回目の分を片付けてから2回目を送る
        $this->flushSession();
        $this->putStatus(['to' => 'viewing'])->assertRedirect()->assertInertiaFlashMissing('success');

        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseCount('todos', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'case.status_changed')->count());
    }

    // 日付を入れて2回続けて押しても、2回目は何も変えず、「内見日を保存しました。」も出さない
    public function test_sending_twice_with_a_date_changes_only_once(): void
    {
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20']);
        $this->flushSession();
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20'])->assertInertiaFlashMissing('success');

        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // ほかの人が先に「内見」にしていても、入れた内見日は捨てない。ステータスは変わらないので、履歴は増えない
    public function test_date_is_saved_even_if_the_case_is_already_in_viewing(): void
    {
        $this->putStatus(['to' => 'viewing']);
        $this->flushSession();
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20'])
            ->assertInertiaFlash('success', '内見日を保存しました。');

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.updated', 'subject_id' => $this->case->id]);
        $this->assertSame(['内見の日程を決める 2027-12-11', '内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // ほかの人が先に内見日を入れていたら、空のまま「内見」を押しても、その日付を消さない
    public function test_empty_date_does_not_clear_the_date_someone_already_set(): void
    {
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20']);
        $this->flushSession();
        $this->putStatus(['to' => 'viewing', 'viewing_date' => ''])->assertInertiaFlashMissing('success');

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // 2人が同時に押したとき。あとの人が持っている案件は、前の人が変える前に読んだもの（物件提案のまま）なので、
    // それを信じずに、DB の今の状態を読み直して「もう変わっている」と気づけるか
    public function test_status_is_read_again_before_changing(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $action = app(ChangeCaseStatus::class);

        $this->assertTrue($action->handle($this->case, CaseStatus::Viewing, $this->sales));
        $this->assertFalse($action->handle($readBefore, CaseStatus::Viewing, $this->sales));

        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseCount('todos', 1);
    }

    // 上のテストは順番に動かすので、ロック（for update）を書き忘れても通ってしまう。
    // 本当に同時に来たときに待たせられるよう、案件をロックして読んでいることを SQL で確かめる
    public function test_case_is_locked_while_changing(): void
    {
        $locks = 0;
        DB::listen(function (QueryExecuted $query) use (&$locks): void {
            if (str_contains($query->sql, 'from `customer_cases`') && str_ends_with($query->sql, 'for update')) {
                $locks++;
            }
        });

        app(ChangeCaseStatus::class)->handle($this->case, CaseStatus::Viewing, $this->sales);
        $this->assertSame(1, $locks);

        app(SetViewingDate::class)->handle($this->case, $this->sales, CarbonImmutable::parse('2027-12-20'));
        $this->assertSame(2, $locks);
    }

    /** @param  list<string>  $todos */
    #[DataProvider('todosByStatus')]
    public function test_next_todo_depends_on_status(CaseStatus $from, CaseStatus $to, array $todos): void
    {
        $this->case->update(['status' => $from]);

        app(ChangeCaseStatus::class)->handle($this->case, $to, $this->sales);

        $this->assertSame($todos, $this->todos());
    }

    /** @return array<string, array{CaseStatus, CaseStatus, list<string>}> */
    public static function todosByStatus(): array
    {
        return [
            '条件ヒアリングに戻す' => [CaseStatus::Proposal, CaseStatus::Hearing, ['希望条件を聞く 2027-12-11']],
            '物件提案' => [CaseStatus::Hearing, CaseStatus::Proposal, ['物件を提案して初期費用の概算を送る 2027-12-12']],
            // 申込みのやることは、申込みを作る処理（Task 28）が入れる
            '申込み' => [CaseStatus::Viewing, CaseStatus::Applying, []],
            '審査' => [CaseStatus::Applying, CaseStatus::Screening, ['審査結果を確認する 2027-12-13']],
            '契約' => [CaseStatus::Screening, CaseStatus::Contract, ['初期費用を確定して送る 2027-12-11', '重要事項説明の日程を決める 2027-12-11']],
            '入居済み' => [CaseStatus::Contract, CaseStatus::MovedIn, ['入居後の様子を聞く 2028-01-10']],
        ];
    }

    // 審査に落ちて物件提案に戻すとき（Task 31）は、いつもの「物件を提案して…」ではなく、別のやることを入れる
    public function test_going_back_with_another_todo_and_note(): void
    {
        $this->case->update(['status' => CaseStatus::Screening]);

        app(ChangeCaseStatus::class)->handle($this->case, CaseStatus::Proposal, null, '審査NG', 'rejected');

        $history = $this->case->statusHistories()->sole();
        $this->assertSame([CaseStatus::Screening, CaseStatus::Proposal, '審査NG'], [$history->from_status, $history->to_status, $history->note]);
        // お客さんがフォームから送ったときなど、社員がいない場面もある
        $this->assertNull($history->changed_by);
        $this->assertSame(['別の物件を提案する 2027-12-11'], $this->todos());
    }

    // 途中で失敗したら、ステータスも履歴も元のまま
    public function test_nothing_is_saved_if_something_fails_on_the_way(): void
    {
        config(['status_todos.hearing' => null]);

        $this->putStatus(['to' => 'hearing'])->assertServerError();

        $this->assertNothingChanged();
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidStatusInputs')]
    public function test_invalid_status_input_is_rejected(array $input, string $field): void
    {
        $this->putStatus($input)->assertRedirect()->assertSessionHasErrors($field);
        $this->assertNothingChanged();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidStatusInputs(): array
    {
        return [
            // 申込み・審査・契約は、申込みの操作に合わせてアプリが変えるので、手では選べない
            '申込み' => [['to' => 'applying'], 'to'],
            '審査' => [['to' => 'screening'], 'to'],
            '契約' => [['to' => 'contract'], 'to'],
            'ないステータス' => [['to' => 'x'], 'to'],
            '空' => [[], 'to'],
            '文字でない' => [['to' => ['viewing']], 'to'],
            '理由が256文字' => [['to' => 'hearing', 'note' => str_repeat('あ', 256)], 'note'],
            '内見日が日付でない' => [['to' => 'viewing', 'viewing_date' => '12/20'], 'viewing_date'],
        ];
    }

    // ---- 内見日を変える ----

    public function test_setting_viewing_date_creates_a_followup(): void
    {
        $this->putViewingDate('2027-12-20')->assertRedirect()->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '内見日を保存しました。');

        $this->case->refresh();
        $this->assertSame('2027-12-20', $this->case->viewing_date?->toDateString());
        $this->assertSame('2027-12-10 15:00:00', $this->case->last_action_at->toDateTimeString());
        // ステータスは変わらない
        $this->assertSame(CaseStatus::Proposal, $this->case->status);
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.updated', 'subject_id' => $this->case->id, 'user_id' => $this->sales->id]);
    }

    public function test_same_viewing_date_does_nothing(): void
    {
        $this->putViewingDate('2027-12-20');
        Todo::query()->sole()->update(['completed_at' => now()]);

        $this->putViewingDate('2027-12-20');

        $this->assertDatabaseCount('todos', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    // ほかの人が先に同じ日付を入れていたら、読み直して気づき、何もしない
    public function test_viewing_date_is_read_again_before_changing(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $action = app(SetViewingDate::class);

        $action->handle($this->case, $this->sales, CarbonImmutable::parse('2027-12-20'));
        $action->handle($readBefore, $this->sales, CarbonImmutable::parse('2027-12-20'));

        $this->assertDatabaseCount('audit_logs', 1);
    }

    // 途中で失敗したら、内見日も元のまま
    public function test_viewing_date_is_not_saved_if_something_fails_on_the_way(): void
    {
        config(['status_todos.viewing_followup' => null]);

        $this->putViewingDate('2027-12-20')->assertServerError();

        $this->assertNothingChanged();
    }

    public function test_first_and_last_allowed_viewing_dates(): void
    {
        foreach (['2000-01-01', '2099-12-31'] as $date) {
            $this->putViewingDate($date)->assertSessionHasNoErrors();
            $this->assertSame($date, $this->case->refresh()->viewing_date?->toDateString());
        }
    }

    // 内見が延びたら、「感想を聞く」を2件にせず、期限を動かす
    public function test_changing_viewing_date_moves_the_open_followup(): void
    {
        $this->putViewingDate('2027-12-20');
        $this->putViewingDate('2027-12-25');

        $this->assertSame(['内見の感想を聞く 2027-12-26'], $this->todos());
    }

    // 先に内見日を入れてから「内見」に進めても、2件にならない
    public function test_moving_to_viewing_after_setting_the_date_does_not_duplicate(): void
    {
        $this->putViewingDate('2027-12-20');
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-22']);

        $this->assertSame(['内見の感想を聞く 2027-12-23'], $this->todos());
    }

    // 感想を聞き終えたあとの日付は、次の内見なので、新しく作る
    public function test_new_followup_is_created_after_the_old_one_is_done(): void
    {
        $this->putViewingDate('2027-12-20');
        Todo::query()->sole()->update(['completed_at' => now()]);

        $this->putViewingDate('2027-12-25');

        $this->assertSame(['内見の感想を聞く 2027-12-21', '内見の感想を聞く 2027-12-26'], $this->todos());
    }

    // ほかのお客さんや、ほかの種類のやることは動かさない
    public function test_other_todos_are_not_moved(): void
    {
        $other = CustomerCase::factory()->assignedTo($this->sales)->create();
        Todo::factory()->auto(TodoKey::ViewingFollowup)->due('2027-12-15')->create(['customer_case_id' => $other->id]);
        Todo::factory()->auto(TodoKey::ViewingSchedule)->due('2027-12-11')->create(['customer_case_id' => $this->case->id]);

        $this->putViewingDate('2027-12-20');

        $this->assertSame('2027-12-15', $other->todos()->sole()->due_date?->toDateString());
        $this->assertSame(['内見の日程を決める 2027-12-11', '内見の感想を聞く 2027-12-21'], $this->todos());
    }

    public function test_viewing_date_can_be_cleared(): void
    {
        $this->case->update(['viewing_date' => '2027-12-20']);

        $this->putViewingDate('')->assertSessionHasNoErrors();

        $this->assertNull($this->case->refresh()->viewing_date);
        $this->assertDatabaseCount('todos', 0);
    }

    // 内見が流れて、日付を空にして「内見」に進めたら、前の日付の「感想を聞く」は残さない
    public function test_open_followup_is_removed_when_moving_to_viewing_without_a_date(): void
    {
        $this->putViewingDate('2027-12-20');
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '']);

        $this->assertSame(['内見の日程を決める 2027-12-11'], $this->todos());
    }

    // 「内見」の案件で日付だけを空にしたら、感想の代わりに「日程を決める」を入れる（やることが0件になって忘れないように）
    public function test_clearing_the_date_in_viewing_asks_to_schedule_again(): void
    {
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20']);
        $this->putViewingDate('');

        $this->assertSame(['内見の日程を決める 2027-12-11'], $this->todos());
    }

    // 「日程を決める」がまだ残っていれば、2件にしない
    public function test_clearing_the_date_does_not_duplicate_the_schedule_todo(): void
    {
        $this->putStatus(['to' => 'viewing']);
        $this->putViewingDate('2027-12-20');
        $this->travelTo('2027-12-15 10:00');
        $this->putViewingDate('');

        $this->assertSame(['内見の日程を決める 2027-12-11'], $this->todos());
    }

    // 「内見」でない案件なら、「感想を聞く」を消すだけ
    public function test_clearing_the_date_outside_viewing_only_removes_the_followup(): void
    {
        $this->putViewingDate('2027-12-20');
        $this->putViewingDate('');

        $this->assertSame([], $this->todos());
    }

    // 消すのは、この案件の、終わっていない「感想を聞く」だけ
    public function test_clearing_the_date_keeps_finished_and_other_todos(): void
    {
        $other = CustomerCase::factory()->assignedTo($this->sales)->create();
        Todo::factory()->auto(TodoKey::ViewingFollowup)->due('2027-12-15')->create(['customer_case_id' => $other->id]);
        Todo::factory()->auto(TodoKey::Proposal)->due('2027-12-12')->create(['customer_case_id' => $this->case->id]);
        $this->putViewingDate('2027-12-20');
        $this->case->todos()->where('auto_key', TodoKey::ViewingFollowup)->sole()->update(['completed_at' => now()]);
        $this->putViewingDate('2027-12-25');

        $this->putViewingDate('');

        $this->assertDatabaseCount('todos', 3);
        $this->assertSame(1, $other->todos()->count());
        $this->assertSame(
            [TodoKey::Proposal, TodoKey::ViewingFollowup],
            $this->case->todos()->orderBy('id')->get()->pluck('auto_key')->all(),
        );
        $this->assertNotNull($this->case->todos()->where('auto_key', TodoKey::ViewingFollowup)->sole()->completed_at);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidViewingDates')]
    public function test_invalid_viewing_date_is_rejected(array $input): void
    {
        $this->actingAs($this->sales)->put("/cases/{$this->case->id}/viewing-date", $input)
            ->assertRedirect()->assertSessionHasErrors('viewing_date');
        $this->assertNothingChanged();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidViewingDates(): array
    {
        return [
            // 項目がないのを「空にする」と受けとって、内見日を消してしまわないように
            '項目がない' => [[]],
            'ない日' => [['viewing_date' => '2027-02-30']],
            '形がちがう' => [['viewing_date' => '2027/12/20']],
            '文字でない' => [['viewing_date' => ['2027-12-20']]],
            // 年の打ちまちがい（9999-12-31 だと、その翌日が DB に入らない日付になる）
            '2100年から先' => [['viewing_date' => '2100-01-01']],
            '1999年より前' => [['viewing_date' => '1999-12-31']],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function putStatus(array $input, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->sales)->put("/cases/{$this->case->id}/status", $input);
    }

    /** @return TestResponse<Response> */
    private function putViewingDate(string $date, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->sales)->put("/cases/{$this->case->id}/viewing-date", ['viewing_date' => $date]);
    }

    /** @return list<string> この案件のやること。「文言 期限」の形で、作った順 */
    private function todos(): array
    {
        return $this->case->todos()->orderBy('id')->get()
            ->map(fn (Todo $todo): string => "{$todo->title} {$todo->due_date?->toDateString()}")
            ->values()->all();
    }

    private function assertNothingChanged(): void
    {
        $this->case->refresh();
        $this->assertSame(CaseStatus::Proposal, $this->case->status);
        $this->assertNull($this->case->viewing_date);
        $this->assertSame('2027-12-01 10:00:00', $this->case->last_action_at->toDateTimeString());
        foreach (['case_status_histories', 'todos', 'audit_logs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
