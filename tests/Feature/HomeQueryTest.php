<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use App\Support\HomeCase;
use App\Support\HomeQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// ホームの一覧：だれに、どの案件を、どの順で出すか
class HomeQueryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private User $sato;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-14 10:00:00');
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->for($this->company)->admin()->create();
        $this->sato = User::factory()->for($this->company)->active()->create();
    }

    private function caseOf(User $assignee, string $nickname, CaseStatus $status = CaseStatus::Hearing): CustomerCase
    {
        return CustomerCase::factory()->assignedTo($assignee)->status($status)->create(['nickname' => $nickname]);
    }

    private function todo(CustomerCase $case, string $title, ?string $dueDate): void
    {
        Todo::factory()->for($case)->create(['title' => $title, 'due_date' => $dueDate]);
    }

    /** @return list<string> 一覧に出る呼び名を、上から順に */
    private function names(User $user, string $scope = 'mine', ?string $q = null): array
    {
        $this->actingAs($user);

        return HomeQuery::for($user, $scope, $q)->map(fn (HomeCase $row): string => $row->case->nickname)->all();
    }

    // 営業は自分が担当の案件だけ。画面から「全員」を送っても増えない
    public function test_sales_sees_only_own_cases_in_any_scope(): void
    {
        $this->caseOf($this->sato, '田中さん');
        $this->caseOf($this->admin, '山田さん');

        $this->assertSame(['田中さん'], $this->names($this->sato));
        $this->assertSame(['田中さん'], $this->names($this->sato, 'all'));
        $this->assertSame([], $this->names($this->sato, 'all', '山田'));
    }

    // 管理者は「自分の担当」と「全員」を切り替えられる。知らない言葉が来たら、せまいほうにする
    public function test_admin_switches_between_own_and_all_cases(): void
    {
        $this->caseOf($this->sato, '田中さん');
        $this->caseOf($this->admin, '山田さん');

        $this->assertSame(['山田さん'], $this->names($this->admin));
        $this->assertSame(['田中さん', '山田さん'], $this->names($this->admin, 'all'));
        $this->assertSame(['山田さん'], $this->names($this->admin, 'everyone'));
    }

    // ほかの会社の案件は、管理者の「全員」にも、検索にも出ない
    public function test_never_shows_cases_of_other_companies(): void
    {
        $this->caseOf(User::factory()->for(Company::factory())->active()->create(), '田中さん');

        $this->assertSame([], $this->names($this->admin, 'all'));
        $this->assertSame([], $this->names($this->admin, 'all', '田中'));
    }

    // 削除した案件は出さない。入居済みは、急ぐ理由がなければ、検索したときだけ出す
    public function test_hides_deleted_and_moved_in_cases(): void
    {
        $this->caseOf($this->sato, '田中さん')->delete();
        $this->caseOf($this->sato, '山田さん', CaseStatus::MovedIn);

        $this->assertSame([], $this->names($this->sato));
        $this->assertSame(['山田さん'], $this->names($this->sato, q: 'さん'));
    }

    // 入居済みでも、やることの期限が来たら出す（「入居後の様子を聞く」を忘れないように）。完了にしたら、また出さない
    public function test_shows_moved_in_case_when_todo_is_due(): void
    {
        $this->todo($this->caseOf($this->sato, '明日', CaseStatus::MovedIn), '様子を聞く', '2026-12-15');
        $this->todo($this->caseOf($this->sato, '期限なし', CaseStatus::MovedIn), '様子を聞く', null);
        $this->todo($this->caseOf($this->sato, '今日', CaseStatus::MovedIn), '様子を聞く', '2026-12-14');
        $this->todo($this->caseOf($this->sato, '過ぎた', CaseStatus::MovedIn), '様子を聞く', '2026-12-13');
        Todo::factory()->for($this->caseOf($this->sato, '完了', CaseStatus::MovedIn))->done()->due('2026-12-13')->create();
        // ほかの人の担当は、期限が来ても出さない
        $this->todo($this->caseOf($this->admin, '担当外', CaseStatus::MovedIn), '様子を聞く', '2026-12-14');

        $this->assertSame(['過ぎた', '今日'], $this->names($this->sato));
    }

    // 入居済みでも、「連絡あり」なら出す（入居後の困りごとに、返信を忘れないように）
    public function test_shows_moved_in_case_with_new_contact(): void
    {
        $this->caseOf($this->sato, '田中さん', CaseStatus::MovedIn)->update(['has_new_contact' => true]);
        $this->caseOf($this->admin, '担当外', CaseStatus::MovedIn)->update(['has_new_contact' => true]);

        $this->assertSame(['田中さん'], $this->names($this->sato));
    }

    // 呼び名の一部で探す。前後の空白は無視し、空白だけなら、検索していないのと同じにする
    public function test_searches_by_part_of_nickname(): void
    {
        $this->caseOf($this->sato, '田中さん');
        $this->caseOf($this->sato, '山田さん');
        $this->caseOf($this->sato, '木村さん', CaseStatus::MovedIn);

        $this->assertSame(['田中さん', '山田さん'], $this->names($this->sato, q: '田'));
        $this->assertSame(['山田さん'], $this->names($this->sato, q: ' 山田　'));
        $this->assertSame(['田中さん', '山田さん'], $this->names($this->sato, q: '　'));
        $this->assertSame([], $this->names($this->sato, q: '鈴木'));
    }

    // % と _ は、DB の検索では「何でもよい」という記号。ただの文字として探す
    public function test_search_treats_wildcards_as_plain_characters(): void
    {
        $this->caseOf($this->sato, '田中さん');
        $this->caseOf($this->sato, '100%さん');
        $this->caseOf($this->sato, 'a_bさん');
        $this->caseOf($this->sato, 'c\\dさん');

        $this->assertSame(['100%さん'], $this->names($this->sato, q: '%'));
        $this->assertSame(['a_bさん'], $this->names($this->sato, q: '_'));
        $this->assertSame(['c\\dさん'], $this->names($this->sato, q: '\\'));
        // 「0」は PHP では空と同じにあつかわれやすい。ちゃんと検索する
        $this->assertSame(['100%さん'], $this->names($this->sato, q: '0'));
    }

    // 点数の高い順。同じ点数なら期限の早い順で、期限なしは後ろ。それも同じなら、登録した順
    public function test_orders_by_score_then_due_date(): void
    {
        $this->caseOf($this->sato, '期限なし1');
        $this->caseOf($this->sato, '期限なし2');
        $this->todo($this->caseOf($this->sato, '20日'), '連絡する', '2026-12-20');
        $this->todo($this->caseOf($this->sato, '18日'), '連絡する', '2026-12-18');
        $this->caseOf($this->sato, '審査', CaseStatus::Screening);
        $this->todo($this->caseOf($this->sato, '今日'), '連絡する', '2026-12-14');
        $this->todo($this->caseOf($this->sato, '期限切れ'), '連絡する', '2026-12-13');

        $this->assertSame(['期限切れ', '今日', '審査', '18日', '20日', '期限なし1', '期限なし2'], $this->names($this->sato));
    }

    // 1行の中身：点数・印・一番急ぐやること・動きのない日数。終わったやることは数えない
    public function test_builds_each_row(): void
    {
        $case = $this->caseOf($this->sato, '田中さん');
        $case->update(['last_action_at' => now()->subDays(4)]);
        Todo::factory()->for($case)->done()->due('2026-12-01')->create();
        $this->todo($case, '期限なし', null);
        $this->todo($case, 'あとで', '2026-12-20');
        $this->todo($case, '今日やる', '2026-12-14');
        $this->actingAs($this->sato);

        $row = HomeQuery::for($this->sato)->sole();

        $this->assertSame(40, $row->urgency);
        $this->assertSame(['due_today', 'stale'], $row->reasons);
        $this->assertSame('今日やる', $row->nextTodo?->title);
        $this->assertSame(['今日やる', 'あとで', '期限なし'], $row->openTodos->pluck('title')->all());
        $this->assertSame(4, $row->idleDays);
    }

    // やることがなければ、一番急ぐやることは空。期限なしだけなら、それを出す
    public function test_next_todo_can_be_missing_or_without_due_date(): void
    {
        $this->caseOf($this->sato, 'なし');
        $this->todo($this->caseOf($this->sato, '期限なし'), 'いつか連絡する', null);
        $this->actingAs($this->sato);

        $titles = HomeQuery::for($this->sato)->map(fn (HomeCase $row): ?string => $row->nextTodo?->title)->all();

        $this->assertSame([null, 'いつか連絡する'], $titles);
    }

    // 担当者がみんな停止中の案件は、管理者の「全員」に印つきで出る
    public function test_admin_sees_cases_without_active_assignee(): void
    {
        $this->caseOf(User::factory()->for($this->company)->suspended()->create(), '田中さん');
        $this->actingAs($this->admin);

        $this->assertSame(['no_assignee'], HomeQuery::for($this->admin, 'all')->sole()->reasons);
    }

    // デモデータでは、田中さんが一番上（期限切れ50＋連絡あり40＋審査20＋動きなし10）
    public function test_demo_data_starts_with_tanaka(): void
    {
        $this->seed();
        $sato = User::query()->where('email', 'sato@a.test')->sole();
        $this->actingAs($sato);

        $first = HomeQuery::for($sato)->firstOrFail();

        $this->assertSame('田中さん', $first->case->nickname);
        $this->assertSame(120, $first->urgency);
    }

    // 案件が増えても、DB に聞く回数は変わらない（1件ずつ読むと、案件の数だけ増えて遅くなる）
    public function test_query_count_does_not_grow_with_cases(): void
    {
        $this->actingAs($this->admin);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            HomeQuery::for($this->admin, 'all');
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->todo($this->caseOf($this->sato, '1人目'), '連絡する', '2026-12-14');
        $one = $count();

        foreach (range(2, 20) as $i) {
            $this->todo($this->caseOf($this->sato, "{$i}人目"), '連絡する', '2026-12-14');
        }

        $this->assertSame(4, $one);
        $this->assertSame($one, $count());
    }
}
