<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\ChangeCaseStatus;
use App\Actions\Cases\SetViewingDate;
use App\Enums\CaseStatus;
use App\Enums\TodoKey;
use App\Exceptions\CaseChangedException;
use App\Exceptions\ViewingDateChangedException;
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

    // 項目がないのを「空」と受けとると、内見日を消したり、ほかの人が変えたことに気づけなかったりするので、受けつけない
    public function test_both_dates_are_required_when_moving_to_viewing(): void
    {
        $this->actingAs($this->sales)->put("/cases/{$this->case->id}/status", ['to' => 'viewing'])
            ->assertRedirect()->assertSessionHasErrors(['viewing_date', 'viewing_date_seen']);
        $this->assertNothingChanged();
    }

    // 内見のほかに進めるときは、内見日が送られてきても使わない
    public function test_viewing_date_is_kept_when_moving_to_other_statuses(): void
    {
        $this->case->update(['viewing_date' => '2027-12-05']);

        $this->putStatus(['to' => 'hearing', 'viewing_date' => 'x'])->assertSessionHasNoErrors();

        $this->assertSame('2027-12-05', $this->case->refresh()->viewing_date?->toDateString());
    }

    // もう「内見」の案件に、空のまま「内見」を送っても、入っている内見日は消さない
    // （過ぎた内見日は欄に最初から入らないので、消すつもりがなくても空で届くため。消すのは鉛筆から）
    public function test_sending_viewing_again_with_an_empty_date_keeps_the_date(): void
    {
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-12']);
        $this->travelTo('2027-12-14 10:00');
        $this->flushSession();

        $this->putStatus(['to' => 'viewing', 'viewing_date' => ''])->assertInertiaFlashMissing('success');

        $this->assertSame('2027-12-12', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-13'], $this->todos());
    }

    // 今と同じ「物件提案」を送っても、内見日は消えない
    public function test_sending_the_same_status_keeps_the_viewing_date(): void
    {
        $this->putViewingDate('2027-12-20');

        $this->putStatus(['to' => 'proposal']);

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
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
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20', 'viewing_date_seen' => ''])
            ->assertInertiaFlashMissing('success')->assertSessionMissing('status');

        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertSame(['内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // ほかの人が先に「内見」にしていても、入れた内見日は捨てない。ステータスは変わらないので、履歴は増えない
    public function test_date_is_saved_even_if_the_case_is_already_in_viewing(): void
    {
        $this->putStatus(['to' => 'viewing']);
        $this->flushSession();
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20', 'viewing_date_seen' => '', 'status_seen' => 'proposal'])
            ->assertInertiaFlash('success', '内見日を保存しました。');

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.updated', 'subject_id' => $this->case->id]);
        $this->assertSame(['内見の日程を決める 2027-12-11', '内見の感想を聞く 2027-12-21'], $this->todos());
    }

    /**
     * 画面を開いたあとに、ほかの人が内見日を 12/25 に変えていたら、古い画面からの操作では何も変えずに知らせる。
     * もう「内見」になっていても、まだ「物件提案」のままでも同じ
     */
    #[DataProvider('staleViewingDates')]
    public function test_date_changed_by_someone_else_is_not_overwritten(bool $alreadyViewing, string $seen, string $sent): void
    {
        $this->putViewingDate('2027-12-20');
        $alreadyViewing
            ? $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-25'])
            : $this->putViewingDate('2027-12-25');
        $statusBefore = $this->case->refresh()->status;
        $logs = DB::table('audit_logs')->count();
        $this->flushSession();

        $this->putStatus(['to' => 'viewing', 'viewing_date' => $sent, 'viewing_date_seen' => $seen])
            ->assertRedirect()->assertInertiaFlashMissing('success')
            ->assertSessionHas('status', 'viewing-date-changed');

        $this->case->refresh();
        $this->assertSame($statusBefore, $this->case->status);
        $this->assertSame('2027-12-25', $this->case->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-26'], $this->todos());
        $this->assertDatabaseCount('audit_logs', $logs);
    }

    /** @return array<string, array{bool, string, string}> */
    public static function staleViewingDates(): array
    {
        return [
            '物件提案のまま、古い日付を送る' => [false, '2027-12-20', '2027-12-20'],
            '物件提案のまま、別の日付を送る' => [false, '2027-12-20', '2027-12-22'],
            '物件提案のまま、空で送る' => [false, '2027-12-20', ''],
            '開いたときは空だった' => [false, '', '2027-12-22'],
            'もう内見で、古い日付を送る' => [true, '2027-12-20', '2027-12-20'],
            'もう内見で、空で送る' => [true, '', ''],
        ];
    }

    /**
     * 「物件提案」の画面を開いたあとに、ほかの人が別のステータスに変えていたら、何も変えずに知らせる
     *
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('staleStatuses')]
    public function test_status_changed_by_someone_else_is_not_overwritten(CaseStatus $now, array $input): void
    {
        app(ChangeCaseStatus::class)->handle($this->case, $now, null);
        $todos = $this->todos();
        $logs = DB::table('audit_logs')->count();

        $this->putStatus([...$input, 'status_seen' => 'proposal'])
            ->assertRedirect()->assertInertiaFlashMissing('success')->assertSessionHas('status', 'case-changed');

        $this->assertSame($now, $this->case->refresh()->status);
        $this->assertSame($todos, $this->todos());
        $this->assertDatabaseCount('case_status_histories', 1);
        $this->assertDatabaseCount('audit_logs', $logs);
    }

    /** @return array<string, array{CaseStatus, array<string, mixed>}> */
    public static function staleStatuses(): array
    {
        return [
            '入居済みになっていた' => [CaseStatus::MovedIn, ['to' => 'hearing']],
            '手では選べない契約になっていた' => [CaseStatus::Contract, ['to' => 'hearing']],
            '入居済みになっていて、内見を選ぶ' => [CaseStatus::MovedIn, ['to' => 'viewing', 'viewing_date' => '2027-12-20']],
            // 内見日もずれているが、ステータスのほうを知らせる（内見日だけを直しても、進めてはいけないため）
            '内見日もずれている' => [CaseStatus::MovedIn, ['to' => 'viewing', 'viewing_date' => '2027-12-20', 'viewing_date_seen' => '2027-12-15']],
        ];
    }

    // 古い画面からでも、選んだものがもう今のステータスなら、食いちがいはないので止めない（2回押したときなど）
    public function test_choosing_the_current_status_from_an_old_page_is_fine(): void
    {
        $this->putStatus(['to' => 'hearing', 'status_seen' => 'proposal'])->assertSessionMissing('status');
        $this->flushSession();
        $this->putStatus(['to' => 'hearing', 'status_seen' => 'proposal'])
            ->assertSessionHasNoErrors()->assertSessionMissing('status')->assertInertiaFlashMissing('success');

        $this->assertSame(CaseStatus::Hearing, $this->case->refresh()->status);
        $this->assertDatabaseCount('case_status_histories', 1);
    }

    // ほかの人が先に同じステータスに変えていたら、書いた理由は残せない。だまって消さずに知らせる
    public function test_note_that_could_not_be_saved_is_reported(): void
    {
        app(ChangeCaseStatus::class)->handle($this->case, CaseStatus::Hearing, User::factory()->active()->create(), '条件が変わった');

        $this->putStatus(['to' => 'hearing', 'status_seen' => 'proposal', 'note' => '予算が変わった'])
            ->assertRedirect()->assertSessionHas('status', 'note-not-saved')->assertInertiaFlashMissing('success');

        $this->assertSame(['条件が変わった'], $this->case->statusHistories()->pluck('note')->all());
    }

    // 自分が2回送っただけなら、理由は1回目で残っているので、知らせない
    public function test_sending_twice_with_a_note_is_fine(): void
    {
        $input = ['to' => 'hearing', 'status_seen' => 'proposal', 'note' => '予算が変わった'];
        $this->putStatus($input)->assertSessionMissing('status');
        $this->flushSession();
        $this->putStatus($input)->assertSessionMissing('status')->assertInertiaFlashMissing('success');

        $this->assertSame(['予算が変わった'], $this->case->statusHistories()->pluck('note')->all());
    }

    // ほかの人が先に「内見」にしていたら、入れた内見日は保存し、理由だけを「保存していない」と知らせる
    public function test_date_is_saved_even_if_the_note_is_not(): void
    {
        app(ChangeCaseStatus::class)->handle($this->case, CaseStatus::Viewing, User::factory()->active()->create());

        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20', 'viewing_date_seen' => '', 'status_seen' => 'proposal', 'note' => '日程が決まった'])
            ->assertInertiaFlash('success', '内見日を保存しました。')->assertSessionHas('status', 'note-not-saved');

        $this->assertSame('2027-12-20', $this->case->refresh()->viewing_date?->toDateString());
    }

    // くらべる相手は、渡された案件（古いかもしれない）ではなく、ロックして読み直した今のステータス
    public function test_seen_status_is_compared_with_the_current_one(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $this->case->update(['status' => CaseStatus::MovedIn]);

        $this->expectException(CaseChangedException::class);

        app(ChangeCaseStatus::class)->handle($readBefore, CaseStatus::Hearing, $this->sales, statusSeen: CaseStatus::Proposal);
    }

    // 2人が同じ日付を選んだだけなら、食いちがいはないので、そのまま進める
    public function test_same_date_chosen_by_two_people_is_fine(): void
    {
        $this->putViewingDate('2027-12-25');
        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-25', 'viewing_date_seen' => '2027-12-20'])
            ->assertSessionMissing('status');

        $this->assertSame(CaseStatus::Viewing, $this->case->refresh()->status);
    }

    // くらべる相手は、渡された案件（古いかもしれない）ではなく、ロックして読み直した今の内見日
    public function test_seen_date_is_compared_with_the_current_one(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $this->case->update(['viewing_date' => '2027-12-25']);

        $this->expectException(ViewingDateChangedException::class);

        app(ChangeCaseStatus::class)->handle($readBefore, CaseStatus::Viewing, $this->sales);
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

        app(SetViewingDate::class)->handle($this->case, $this->sales, CarbonImmutable::parse('2027-12-20'), seen: null);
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

    // ステータスを行き来しても、終わっていない同じやることは増やさない。期限も、はじめに決めたまま
    public function test_open_todo_is_not_duplicated_when_status_comes_back(): void
    {
        foreach ([CaseStatus::Hearing, CaseStatus::Proposal, CaseStatus::Hearing, CaseStatus::Proposal] as $to) {
            app(ChangeCaseStatus::class)->handle($this->case->refresh(), $to, $this->sales);
            $this->travel(1)->days();
        }

        $this->assertSame(['希望条件を聞く 2027-12-11', '物件を提案して初期費用の概算を送る 2027-12-13'], $this->todos());
    }

    // まちがえて「入居済み」にして戻したら、「入居後の様子を聞く」は消す。
    // 残すと、入居していないのに期限切れになり、本当に入居したときも、前の早い期限のままになる
    public function test_moved_in_todo_is_removed_when_the_status_goes_back(): void
    {
        $change = fn (CaseStatus $to) => app(ChangeCaseStatus::class)->handle($this->case->refresh(), $to, $this->sales);
        $change(CaseStatus::Hearing);
        $change(CaseStatus::MovedIn);

        $change(CaseStatus::Hearing);
        $this->assertSame(['希望条件を聞く 2027-12-11'], $this->todos());

        $this->travelTo('2028-02-20 10:00');
        $change(CaseStatus::MovedIn);
        $this->assertSame(['希望条件を聞く 2027-12-11', '入居後の様子を聞く 2028-03-20'], $this->todos());
    }

    // 聞き終えたものと、自分で足した同じ文言のやることは、「入居済み」から戻しても残す
    public function test_finished_and_manual_todos_are_kept_when_leaving_moved_in(): void
    {
        $change = fn (CaseStatus $to) => app(ChangeCaseStatus::class)->handle($this->case->refresh(), $to, $this->sales);
        $change(CaseStatus::MovedIn);
        $this->case->todos()->sole()->update(['completed_at' => now()]);
        Todo::factory()->for($this->case)->create(['title' => '入居後の様子を聞く', 'due_date' => '2028-01-15']);

        $change(CaseStatus::Applying);

        $this->assertSame(['入居後の様子を聞く 2028-01-10', '入居後の様子を聞く 2028-01-15'], $this->todos());
    }

    // 2件つくる「契約」では、終わったものだけを、もう一度つくる
    public function test_only_finished_todo_is_created_again(): void
    {
        $this->case->update(['status' => CaseStatus::Screening]);
        $change = fn (CaseStatus $to) => app(ChangeCaseStatus::class)->handle($this->case->refresh(), $to, $this->sales);

        $change(CaseStatus::Contract);
        $this->case->todos()->where('title', '初期費用を確定して送る')->sole()->update(['completed_at' => now()]);
        $change(CaseStatus::Screening);
        $change(CaseStatus::Contract);

        $titles = $this->case->openTodos()->where('auto_key', TodoKey::Contract)->pluck('title')->sort()->values()->all();
        $this->assertSame(['初期費用を確定して送る', '重要事項説明の日程を決める'], $titles);
        $this->assertSame(3, $this->case->todos()->where('auto_key', TodoKey::Contract)->count());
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
            '開いたときのステータスがない' => [['to' => 'hearing', 'status_seen' => ''], 'status_seen'],
            '開いたときのステータスがおかしい' => [['to' => 'hearing', 'status_seen' => 'x'], 'status_seen'],
            '開いたときの内見日が日付でない' => [['to' => 'viewing', 'viewing_date_seen' => '12/20'], 'viewing_date_seen'],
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

    /** 鉛筆を開いたあとに、ほかの人が内見日を 12/25 に変えていたら、何も変えずに知らせる */
    #[DataProvider('staleDatesFromThePencil')]
    public function test_pencil_does_not_overwrite_a_date_changed_by_someone_else(string $seen, string $sent): void
    {
        $this->putViewingDate('2027-12-25');
        $this->flushSession();

        $this->putViewingDate($sent, seen: $seen)
            ->assertRedirect()->assertInertiaFlashMissing('success')->assertSessionHas('status', 'viewing-date-changed');

        $this->assertSame('2027-12-25', $this->case->refresh()->viewing_date?->toDateString());
        $this->assertSame(['内見の感想を聞く 2027-12-26'], $this->todos());
        $this->assertDatabaseCount('audit_logs', 1);
    }

    /** @return array<string, array{string, string}> */
    public static function staleDatesFromThePencil(): array
    {
        return [
            '直さずに保存する' => ['2027-12-12', '2027-12-12'],
            '別の日付にする' => ['2027-12-12', '2027-12-22'],
            '空にする' => ['2027-12-12', ''],
            '開いたときは空だった' => ['', '2027-12-22'],
        ];
    }

    // 鉛筆を開いたあとに、ほかの人が内見日を空にしていたとき
    public function test_pencil_does_not_bring_back_a_cleared_date(): void
    {
        $this->putViewingDate('2027-12-12', seen: '2027-12-12')->assertSessionHas('status', 'viewing-date-changed');

        $this->assertNothingChanged();
    }

    // 古い画面からでも、入れた日付がもう今の内見日なら、食いちがいはないので止めない（2回押したときなど）
    public function test_same_date_from_an_old_pencil_is_fine(): void
    {
        $this->putViewingDate('2027-12-20');
        $this->putViewingDate('2027-12-20', seen: '')->assertSessionHasNoErrors()->assertSessionMissing('status');

        $this->assertDatabaseCount('audit_logs', 1);
    }

    // くらべる相手は、渡された案件（古いかもしれない）ではなく、ロックして読み直した今の内見日
    public function test_date_seen_in_the_pencil_is_compared_with_the_current_one(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $this->case->update(['viewing_date' => '2027-12-25']);

        $this->expectException(ViewingDateChangedException::class);

        app(SetViewingDate::class)->handle($readBefore, $this->sales, CarbonImmutable::parse('2027-12-20'), seen: null);
    }

    // 開いたときの内見日が届かなければ、くらべられないので、保存しない
    public function test_date_seen_in_the_pencil_is_required(): void
    {
        $this->actingAs($this->sales)->put("/cases/{$this->case->id}/viewing-date", ['viewing_date' => '2027-12-20'])
            ->assertSessionHasErrors('viewing_date_seen');

        $this->assertNothingChanged();
    }

    // ほかの人が先に同じ日付を入れていたら、読み直して気づき、何もしない
    public function test_viewing_date_is_read_again_before_changing(): void
    {
        $readBefore = CustomerCase::query()->findOrFail($this->case->id);
        $action = app(SetViewingDate::class);

        $action->handle($this->case, $this->sales, CarbonImmutable::parse('2027-12-20'), seen: null);
        $action->handle($readBefore, $this->sales, CarbonImmutable::parse('2027-12-20'), seen: null);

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

    // 「日程を決める」が残ったまま、物件提案に戻してまた「内見」に進めても、2件にしない
    public function test_open_schedule_todo_is_not_duplicated_when_moving_to_viewing_again(): void
    {
        $this->putStatus(['to' => 'viewing']);
        $this->putStatus(['to' => 'proposal']);
        $this->putStatus(['to' => 'viewing']);

        $this->assertSame(1, $this->case->todos()->where('auto_key', TodoKey::ViewingSchedule)->count());
    }

    // 感想を聞き終えたあと、同じ内見日のまま「内見」に進め直しても、もう一度は聞かせない
    public function test_finished_followup_is_not_created_again_for_the_same_date(): void
    {
        $this->putViewingDate('2027-12-20');
        Todo::query()->sole()->update(['completed_at' => now()]);

        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-20']);

        $this->assertDatabaseCount('todos', 1);
    }

    // ---- もう終わった内見（12/12）の「感想を聞く」は、聞くまで残す ----

    public function test_followup_of_a_finished_viewing_is_kept_when_moving_to_viewing_without_a_date(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');

        $this->putStatus(['to' => 'viewing', 'viewing_date' => '']);

        $this->assertSame(['内見の感想を聞く 2027-12-13', '内見の日程を決める 2027-12-15'], $this->todos());
    }

    public function test_followup_of_a_finished_viewing_is_kept_when_clearing_the_date(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');

        $this->putViewingDate('');

        $this->assertSame(['内見の感想を聞く 2027-12-13'], $this->todos());
    }

    // 次の内見日を入れても、前の「感想を聞く」は動かさない。次の内見だけがなくなったら、次の分だけを消す
    public function test_next_viewing_has_its_own_followup(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');

        $this->putViewingDate('2027-12-20');
        $this->assertSame(['内見の感想を聞く 2027-12-13', '内見の感想を聞く 2027-12-21'], $this->todos());

        $this->putViewingDate('2027-12-22');
        $this->assertSame(['内見の感想を聞く 2027-12-13', '内見の感想を聞く 2027-12-23'], $this->todos());

        $this->putViewingDate('');
        $this->assertSame(['内見の感想を聞く 2027-12-13'], $this->todos());
    }

    // いったん日付を空にしてから次の内見日を入れても、前の「感想を聞く」は動かさない
    public function test_finished_followup_is_not_moved_after_the_date_was_cleared(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');
        $this->putViewingDate('');

        $this->putViewingDate('2027-12-20');

        $this->assertSame(['内見の感想を聞く 2027-12-13', '内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // 次の分をもう完了にしていても、代わりに前の「感想を聞く」を消したりしない
    public function test_finished_followup_is_kept_even_if_the_next_one_is_done(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');
        $this->putViewingDate('2027-12-20');
        $this->case->todos()->whereDate('due_date', '2027-12-21')->sole()->update(['completed_at' => now()]);

        $this->putViewingDate('');

        $this->assertSame(['内見の感想を聞く 2027-12-13', '内見の感想を聞く 2027-12-21'], $this->todos());
    }

    // 内見日が今日なら、まだ行っていないと考える（当日に延期や中止になることのほうが多いため）
    public function test_viewing_today_is_treated_as_not_done_yet(): void
    {
        $this->putViewingDate('2027-12-10');
        $this->putViewingDate('2027-12-15');
        $this->assertSame(['内見の感想を聞く 2027-12-16'], $this->todos());

        $this->travelTo('2027-12-15 23:00');
        $this->putViewingDate('');
        $this->assertSame([], $this->todos());
    }

    // 過ぎた日付でも、同じ日付のまま「内見」に進めたなら同じ内見なので、2件にしない
    public function test_same_past_date_does_not_duplicate_the_followup(): void
    {
        $this->putViewingDate('2027-12-12');
        $this->travelTo('2027-12-14 10:00');

        $this->putStatus(['to' => 'viewing', 'viewing_date' => '2027-12-12']);

        $this->assertSame(['内見の感想を聞く 2027-12-13'], $this->todos());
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
     * 開いたばかりの画面（今のステータスと内見日が見えている）から送った形にする。
     * 古い画面から送るときは、status_seen や viewing_date_seen を書く
     *
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function putStatus(array $input, ?User $by = null): TestResponse
    {
        $input += ['status_seen' => $this->case->refresh()->status->value];
        if (($input['to'] ?? null) === 'viewing') {
            $input += ['viewing_date' => '', 'viewing_date_seen' => $this->case->viewing_date?->toDateString()];
        }

        return $this->actingAs($by ?? $this->sales)->put("/cases/{$this->case->id}/status", $input);
    }

    /**
     * $seen は、鉛筆を開いたときの内見日。書かなければ、開いたばかりの画面（今の内見日が見えている）から送った形にする
     *
     * @return TestResponse<Response>
     */
    private function putViewingDate(string $date, ?User $by = null, ?string $seen = null): TestResponse
    {
        return $this->actingAs($by ?? $this->sales)->put("/cases/{$this->case->id}/viewing-date", [
            'viewing_date' => $date,
            'viewing_date_seen' => $seen ?? $this->case->refresh()->viewing_date?->toDateString(),
        ]);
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
