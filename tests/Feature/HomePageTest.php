<?php

namespace Tests\Feature;

use App\Enums\CaseStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

// ホームの画面に渡すもの。だれに何が見えるか・並び順は HomeQueryTest で確かめる
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sato;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-12-14 は月曜日
        $this->travelTo('2026-12-14 10:00:00');
        $company = Company::factory()->create();
        $this->admin = User::factory()->for($company)->admin()->create();
        $this->sato = User::factory()->for($company)->active()->create();
    }

    private function caseOf(User $assignee, string $nickname, CaseStatus $status = CaseStatus::Hearing): CustomerCase
    {
        return CustomerCase::factory()->assignedTo($assignee)->status($status)->create(['nickname' => $nickname]);
    }

    /** @return TestResponse<Response> */
    private function open(User $user, string $query = ''): TestResponse
    {
        return $this->actingAs($user)->get("/{$query}")->assertOk();
    }

    // 1行に渡すもの。ここに書いたもの以外（案件のメモ、担当者のメールアドレスなど）は渡さない
    public function test_passes_only_what_the_page_uses(): void
    {
        $case = $this->caseOf($this->sato, '田中さん', CaseStatus::Screening);
        $case->update(['has_new_contact' => true, 'last_action_at' => now()->subDays(4), 'memo' => 'ひみつのメモ']);
        $later = Todo::factory()->for($case)->create(['title' => 'あとで', 'due_date' => null]);
        $first = Todo::factory()->for($case)->due('2026-12-12')->create(['title' => '審査結果を確認する']);
        foreach (['1つ目', '2つ目', '3つ目', '4つ目'] as $hour => $body) {
            $case->messages()->create([
                'channel' => 'line', 'direction' => 'in', 'counterpart' => 'customer', 'body' => $body, 'occurred_at' => "2026-12-13 0{$hour}:05",
            ]);
        }

        $this->open($this->sato)->assertInertia(fn (Assert $page) => $page
            ->component('home/index')
            ->where('today', '12月14日（月）')
            ->where('counts', ['overdue' => 1, 'due_today' => 0, 'new_contact' => 1])
            ->has('cases', 1)
            ->where('cases.0', fn ($row): bool => $row->keys()->all() === [
                'id', 'nickname', 'status', 'reasons', 'idle_days', 'next_todo', 'todos', 'messages',
            ])
            ->where('cases.0.id', $case->id)
            ->where('cases.0.status', '審査')
            ->where('cases.0.reasons', ['overdue', 'new_contact', 'stale'])
            ->where('cases.0.idle_days', 4)
            ->where('cases.0.next_todo', ['title' => '審査結果を確認する', 'due_on' => '12/12', 'due_in' => '2日すぎ', 'urgency' => 'overdue'])
            ->where('cases.0.todos', fn ($todos): bool => $todos->pluck('id')->all() === [$first->id, $later->id])
            // 新しい順に3件だけ
            ->where('cases.0.messages', fn ($messages): bool => $messages->pluck('body')->all() === ['4つ目', '3つ目', '2つ目'])
            ->where('cases.0.messages.0', fn ($message): bool => $message->except('id')->all() === [
                'occurred_at' => '12/13（日）3:05', 'counterpart' => 'お客さん', 'direction' => '受信', 'body' => '4つ目',
            ]));
    }

    // 期限の言葉。年をまたぐ期限も、大きく出す場所なので年はつけない
    public function test_describes_how_many_days_are_left(): void
    {
        $dues = ['2026-12-13' => '1日すぎ', '2026-12-14' => '今日', '2026-12-15' => 'あと1日', '2027-01-03' => 'あと20日'];
        foreach (array_keys($dues) as $due) {
            Todo::factory()->for($this->caseOf($this->sato, $due))->due($due)->create();
        }
        $this->caseOf($this->sato, 'なし');

        $this->open($this->sato)->assertInertia(fn (Assert $page) => $page
            ->where('cases', fn ($rows): bool => $rows->pluck('next_todo.due_in', 'nickname')->all() === [...$dues, 'なし' => null])
            ->where('cases.3.next_todo.due_on', '1/3')
            ->where('cases.4.next_todo', null));
    }

    // 最近の連絡は、お客さんごとに3件（全員で合わせて3件、ではない）
    public function test_shows_three_messages_for_each_case(): void
    {
        foreach (['一', '二'] as $name) {
            $case = $this->caseOf($this->sato, $name);
            foreach ([1, 2, 3, 4] as $day) {
                $case->messages()->create([
                    'channel' => 'line', 'direction' => 'in', 'counterpart' => 'customer', 'body' => "{$name}の{$day}日", 'occurred_at' => "2026-12-0{$day}",
                ]);
            }
        }

        $this->open($this->sato)->assertInertia(fn (Assert $page) => $page
            ->where('cases', fn ($rows): bool => $rows->map(fn (array $row): array => array_column($row['messages'], 'body'))->all() === [
                ['一の4日', '一の3日', '一の2日'],
                ['二の4日', '二の3日', '二の2日'],
            ]));
    }

    // 長い文面は、一覧では頭だけにする（全部送ると、開くのが遅くなる。全文は案件詳細で読める）
    public function test_shortens_long_messages(): void
    {
        $this->caseOf($this->sato, '田中さん')->messages()->create([
            'channel' => 'line', 'direction' => 'in', 'counterpart' => 'customer', 'body' => str_repeat('あ', 5000), 'occurred_at' => now(),
        ]);

        $this->open($this->sato)->assertInertia(fn (Assert $page) => $page
            ->where('cases.0.messages.0.body', str_repeat('あ', 100).'...'));
    }

    // 営業には「全員」の切り替えを出さず、URL に書いても自分の分だけ
    public function test_scope_and_search_come_from_url(): void
    {
        $this->caseOf($this->sato, '田中さん');
        $this->caseOf($this->admin, '山田さん');
        $names = fn (array $expected) => fn ($rows): bool => $rows->pluck('nickname')->all() === $expected;

        $this->open($this->sato, '?scope=all')->assertInertia(fn (Assert $page) => $page
            ->where('canSeeAll', false)->where('scope', 'mine')->where('cases', $names(['田中さん'])));
        $this->open($this->admin)->assertInertia(fn (Assert $page) => $page
            ->where('canSeeAll', true)->where('scope', 'mine')->where('cases', $names(['山田さん'])));
        $this->open($this->admin, '?scope=all')->assertInertia(fn (Assert $page) => $page
            ->where('scope', 'all')->where('cases', $names(['田中さん', '山田さん'])));
        // 検索中は、件数を出さない（探した人だけの数になり、まぎらわしいため）
        $this->open($this->admin, '?scope=all&q=田中')->assertInertia(fn (Assert $page) => $page
            ->where('q', '田中')->where('counts', null)->where('cases', $names(['田中さん'])));
    }

    // 文字でない値（?q[]=…）が来ても、エラーにしない
    public function test_ignores_values_that_are_not_text(): void
    {
        $this->caseOf($this->sato, '田中さん');

        $this->open($this->sato, '?scope[]=all&q[]=x')->assertInertia(fn (Assert $page) => $page
            ->where('scope', 'mine')->where('q', '')->has('cases', 1));
    }

    // 一覧が空の理由を分ける（「まだお客さんがいません」と、まちがえて出さないように）
    public function test_tells_why_list_is_empty(): void
    {
        $reason = fn (User $user, string $query, ?string $expected) => $this->open($user, $query)
            ->assertInertia(fn (Assert $page) => $page->where('emptyReason', $expected));

        $reason($this->sato, '', 'no_cases');
        $theirs = $this->caseOf($this->admin, '担当外');
        $reason($this->sato, '', 'no_cases');
        // 担当が0人でも、検索したら「合う人がいない」。担当外の人に合っても合わなくても、答えは同じ（いることを知らせない）
        $reason($this->sato, '?q=担当外', 'no_match');
        $reason($this->sato, '?q=いない人', 'no_match');

        // 管理者は、自分の担当が0人でも、会社にお客さんがいれば「まだいない」ではない
        $theirs->assignees()->sync([$this->sato->id => ['is_primary' => true]]);
        $reason($this->admin, '', 'nothing_to_do');
        $theirs->delete();

        $this->caseOf($this->sato, '田中さん', CaseStatus::MovedIn);
        $reason($this->sato, '', 'nothing_to_do');
        $reason($this->sato, '?q=鈴木', 'no_match');
        $reason($this->sato, '?q=田中', null);
    }

    // 担当者がみんな停止になったお客さんは、だれの「自分の担当」にも出ない。管理者が見落とさないように、人数を渡す
    public function test_tells_admin_how_many_cases_have_no_active_assignee(): void
    {
        $count = fn (User $user, string $query, int $expected) => $this->open($user, $query)
            ->assertInertia(fn (Assert $page) => $page->where('unassignedCount', $expected));
        $stopped = User::factory()->for($this->sato->company)->create(['status' => UserStatus::Suspended]);

        $this->caseOf($stopped, '田中さん');
        // 1人でも使える担当者がいれば、数えない
        $this->caseOf($stopped, '山田さん')->assignees()->attach($this->sato, ['is_primary' => false]);
        // 入居済みで、やることもない人は、「全員」の一覧にも出ないので数えない。「連絡あり」なら出るので数える
        $this->caseOf($stopped, '鈴木さん', CaseStatus::MovedIn);
        $this->caseOf($stopped, '伊藤さん', CaseStatus::MovedIn)->update(['has_new_contact' => true]);
        // 停止だけでなく、使えない人はみんな同じ
        foreach ([UserStatus::Pending, UserStatus::Rejected, UserStatus::Reported] as $status) {
            $this->caseOf(User::factory()->for($this->sato->company)->create(['status' => $status]), $status->value);
        }
        // ほかの会社
        $this->caseOf(User::factory()->for(Company::factory())->create(['status' => UserStatus::Suspended]), '佐々木さん');

        $count($this->admin, '', 5);
        $count($this->admin, '?scope=all', 5);
        // 「全員」の一覧で、「担当者がいません」の印がつく人数と同じ
        $this->open($this->admin, '?scope=all')->assertInertia(fn (Assert $page) => $page
            ->where('cases', fn ($rows): bool => $rows->filter(fn (array $row): bool => in_array('no_assignee', $row['reasons'], true))->count() === 5));
        $count($this->admin, '?q=田中', 0);
        $count($this->sato, '', 0);
    }

    // ホームで直している間に、ほかの人が同じやることを変えていたら、保存しなかった理由を画面に渡す
    // （渡さないと、保存できたようにダイアログが閉じてしまう）
    public function test_tells_when_todo_was_changed_by_someone_else(): void
    {
        $todo = Todo::factory()->for($this->caseOf($this->sato, '田中さん'))->create();
        $this->open($this->sato)->assertInertia(fn (Assert $page) => $page->where('status', null));

        $this->from('/')->followingRedirects()
            ->patch(route('todos.update', $todo), ['title' => '書きかえ', 'due_date' => null, 'version' => '古い合い札'])
            ->assertInertia(fn (Assert $page) => $page->component('home/index')->where('status', 'case-changed'));
    }

    // 「戻る」で前のホームが出たことに、画面が気づけるように、開くたびにちがう印をつける
    public function test_each_load_has_its_own_id(): void
    {
        $id = fn (): string => $this->open($this->sato)->inertiaProps('loadId');

        $this->assertNotSame($id(), $id());
    }

    // デモデータでは、田中さんが一番上
    public function test_demo_data_starts_with_tanaka(): void
    {
        $this->seed();

        $this->open(User::query()->where('email', 'sato@a.test')->sole())
            ->assertInertia(fn (Assert $page) => $page->where('cases.0.nickname', '田中さん'));
    }
}
