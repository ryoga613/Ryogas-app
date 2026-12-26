<?php

namespace Tests\Feature\Cases;

use App\Enums\ApplicationStatus;
use App\Enums\CaseStatus;
use App\Enums\EstimateType;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\CustomerCase;
use App\Models\Property;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 案件詳細の画面。営業の佐藤が主担当、管理者の渡辺も担当の、田中さんの案件で確かめる
 */
class ShowCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $admin;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00'); // 金曜日
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->admin = User::factory()->admin()->create(['name' => '渡辺', 'company_id' => $this->sales->company_id]);
        $this->case = CustomerCase::factory()->assignedTo($this->admin, primary: false)->assignedTo($this->sales)->create([
            'nickname' => '田中さん', 'referral_source' => 'SUUMO', 'memo' => '猫がいる',
            'status' => CaseStatus::Viewing, 'viewing_date' => '2027-12-12', 'has_new_contact' => true,
        ]);
    }

    // ---- だれが見てよいか ----

    public function test_admin_and_assignee_can_open(): void
    {
        $others = CustomerCase::factory()->create(['company_id' => $this->sales->company_id]);

        $this->open($this->sales)->assertOk();
        $this->open($this->admin)->assertOk();
        // 管理者は、担当でない案件も開ける
        $this->actingAs($this->admin)->get("/cases/{$others->id}")->assertOk();
    }

    // 開けなかったときは、「見た」という記録も残さない
    public function test_people_who_cannot_open(): void
    {
        $this->open(User::factory()->active()->create(['company_id' => $this->sales->company_id]))->assertForbidden();
        $this->open(User::factory()->admin()->create())->assertNotFound();
        $this->open(User::factory()->developer()->create())->assertRedirect(route('developer.companies', absolute: false));
        Auth::logout();
        $this->get("/cases/{$this->case->id}")->assertRedirect(route('login', absolute: false));

        $this->assertDatabaseCount('audit_logs', 0);
    }

    // ほかの会社の案件と、ない案件で、返すものを同じにする（ID を試した人に、案件があることを教えない）
    public function test_case_of_another_company_looks_the_same_as_a_missing_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $bodies = [];
        foreach ([$this->case->id, strtolower((string) Str::ulid())] as $id) {
            // 送った ID がそのまま文に入るので、そこだけそろえてから比べる
            $bodies[] = str_replace($id, 'ID', $this->getJson("/cases/{$id}")->assertNotFound()->json('message'));
        }

        $this->assertSame($bodies[1], $bodies[0]);
    }

    public function test_deleted_case_is_not_found(): void
    {
        $this->case->delete();

        $this->open($this->admin)->assertNotFound();
    }

    // 「/cases/deleted」や「/cases/create」が、案件の id とまちがえられない
    public function test_other_case_pages_still_open(): void
    {
        $this->actingAs($this->sales);

        $this->get('/cases/deleted')->assertInertia(fn (Assert $page) => $page->component('cases/deleted'));
        $this->get('/cases/create')->assertInertia(fn (Assert $page) => $page->component('cases/create'));
    }

    // だれが見たかを、開くたびに残す
    public function test_opening_is_recorded(): void
    {
        $this->open($this->sales);
        $this->open($this->admin);
        $this->open($this->admin); // 同じ人が2回開いたら、2行

        $logs = AuditLog::query()->oldest('id')->get();
        $this->assertSame([$this->sales->id, $this->admin->id, $this->admin->id], $logs->pluck('user_id')->all());
        $this->assertSame(['case.viewed'], $logs->pluck('action')->unique()->all());
        $this->assertSame([$this->case->id], $logs->pluck('subject_id')->unique()->all());
    }

    // ---- 何が出るか ----

    public function test_basics_and_status(): void
    {
        $this->open()->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->where('case', [
                'id' => $this->case->id, 'nickname' => '田中さん', 'referral_source' => 'SUUMO', 'memo' => '猫がいる',
                'status' => 'viewing', 'viewing_date' => '12/12（日）', 'viewing_date_seen' => '2027-12-12', 'viewing_date_input' => '2027-12-12',
                'has_new_contact' => true,
            ])
            ->has('statuses', 7)
            ->where('statuses.0', ['value' => 'hearing', 'label' => '条件ヒアリング'])
            ->where('statuses.6.label', '入居済み'));
    }

    // 主担当が先。停止中の人は、わかるようにする
    public function test_assignees_show_primary_first_and_suspended_people(): void
    {
        $suspended = User::factory()->suspended()->create(['name' => '池田', 'company_id' => $this->sales->company_id]);
        $this->case->assignees()->attach($suspended->id, ['is_primary' => false]);

        $this->open()->assertInertia(fn (Assert $page) => $page->where('assignees', [
            ['id' => $this->sales->id, 'name' => '佐藤', 'is_primary' => true, 'is_usable' => true],
            ['id' => $this->admin->id, 'name' => '渡辺', 'is_primary' => false, 'is_usable' => true],
            ['id' => $suspended->id, 'name' => '池田', 'is_primary' => false, 'is_usable' => false],
        ]));

        // 主担当を渡辺に替えたら、渡辺が先になる（たまたまその順に並んでいただけ、ではないことを確かめる）
        $this->case->assignees()->updateExistingPivot($this->sales->id, ['is_primary' => false]);
        $this->case->assignees()->updateExistingPivot($this->admin->id, ['is_primary' => true]);
        $this->open()->assertInertia(fn (Assert $page) => $page->where('assignees.0.name', '渡辺')->where('assignees.0.is_primary', true));
    }

    // 希望条件は新しい順。同じ秒に2回変えても、あとから入れたものが上（今の条件）
    public function test_wishes_are_newest_first(): void
    {
        $this->case->wishes()->create(['budget' => 80000, 'area' => '梅田周辺', 'source' => 'manual', 'created_by' => $this->sales->id]);
        $this->case->wishes()->create(['budget' => 85000, 'must_haves' => '2階以上', 'source' => 'manual']);

        $this->open()->assertInertia(fn (Assert $page) => $page->has('wishes', 2)
            ->where('wishes.0', [
                'id' => $this->case->currentWish()->first()?->id, 'budget' => 85000, 'area' => null, 'layout' => null,
                'move_in_timing' => null, 'must_haves' => '2階以上', 'created_on' => '12/10（金）', 'creator_name' => null,
            ])
            ->where('wishes.1.area', '梅田周辺')
            ->where('wishes.1.creator_name', '佐藤'));
    }

    public function test_status_histories_are_newest_first(): void
    {
        $this->case->statusHistories()->create(['to_status' => CaseStatus::Hearing, 'changed_by' => $this->sales->id]);
        $this->case->statusHistories()->create(['from_status' => CaseStatus::Hearing, 'to_status' => CaseStatus::Viewing, 'note' => '急ぎ']);

        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('statusHistories.0', [
                'id' => $this->case->statusHistories()->first()?->id, 'from' => '条件ヒアリング', 'to' => '内見',
                'note' => '急ぎ', 'changed_at' => '12/10（金）15:00', 'changer_name' => null,
            ])
            ->where('statusHistories.1.from', null)
            ->where('statusHistories.1.changer_name', '佐藤'));
    }

    // 終わっていないやることは、期限の早い順で、期限なしは最後。終わったものは、最近終えた順
    public function test_todos_are_sorted_by_due_date(): void
    {
        foreach ([['期限なし', null, null], ['明日', '2027-12-11', null], ['昨日', '2027-12-09', null], ['今日', '2027-12-10', null],
            ['前に終えた', '2027-12-01', '2027-12-02 10:00'], ['さっき終えた', null, '2027-12-10 14:00']] as [$title, $due, $done]) {
            Todo::factory()->create(['customer_case_id' => $this->case->id, 'title' => $title, 'due_date' => $due, 'completed_at' => $done]);
        }

        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('openTodos', fn ($todos): bool => $todos->map(fn (array $todo): array => [$todo['title'], $todo['due_on'], $todo['urgency']])->all() === [
                ['昨日', '12/9（木）', 'overdue'], ['今日', '12/10（金）', 'today'], ['明日', '12/11（土）', null], ['期限なし', null, null],
            ])
            ->where('openTodos.0.due_date', '2027-12-09')->where('openTodos.0.is_manual', true)->has('openTodos.0.version')
            ->where('completedTodos', fn ($todos): bool => $todos->pluck('title')->all() === ['さっき終えた', '前に終えた'])
            ->where('completedTodos.0.completed_on', '12/10（金）'));
    }

    // 年がちがう日付には、年をつける
    public function test_messages_are_newest_first(): void
    {
        $base = ['channel' => 'line', 'direction' => 'in', 'counterpart' => 'customer'];
        $this->case->messages()->create([...$base, 'body' => '古い', 'occurred_at' => '2026-12-31 09:00']);
        $new = $this->case->messages()->create([...$base, 'body' => "1行目\n2行目", 'occurred_at' => '2027-12-10 09:05', 'created_by' => $this->sales->id]);

        $this->open()->assertInertia(fn (Assert $page) => $page->has('messages', 2)
            ->where('messages.0', [
                'id' => $new->id, 'occurred_at' => '12/10（金）9:05', 'direction' => '受信', 'channel' => 'LINE',
                'counterpart' => 'お客さん', 'body' => "1行目\n2行目", 'creator_name' => '佐藤',
                'edit' => ['counterpart' => 'customer', 'direction' => 'in', 'channel' => 'line', 'occurred_at' => '2027-12-10T09:05', 'body' => "1行目\n2行目"],
            ])
            // ほかの人が書いた記録は、直せない
            ->where('messages.1.edit', null)
            ->where('messages.1.occurred_at', '2026/12/31 9:00'));
    }

    public function test_applications_and_estimates(): void
    {
        $property = Property::factory()->create(['company_id' => $this->sales->company_id, 'name' => '梅田マンション', 'room_number' => '302']);
        $application = $this->applicationFor($property);
        $estimate = $this->case->costEstimates()->create([
            'property_name' => '梅田マンション 302', 'move_in_date' => '2028-01-15', 'type' => EstimateType::Estimate, 'total' => 457332,
        ]);

        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('applications', [[
                'id' => $application->id, 'property_name' => '梅田マンション 302', 'status' => '送付済み', 'method' => 'メール',
                'sent_on' => '12/9（木）', 'result_on' => null,
            ]])
            ->where('costEstimates', [[
                'id' => $estimate->id, 'property_name' => '梅田マンション 302', 'type' => '概算', 'total' => 457332,
                'move_in_on' => '2028/1/15', 'sent_on' => null,
            ]]));

        // 2件目を作ると、新しいほうが上になる
        $newApplication = $this->applicationFor($property);
        $newEstimate = $this->case->costEstimates()->create([
            'property_name' => '別の部屋', 'move_in_date' => '2028-01-15', 'type' => EstimateType::Final, 'total' => 1,
        ]);
        $this->open()->assertInertia(fn (Assert $page) => $page
            ->where('applications.0.id', $newApplication->id)->where('applications.1.id', $application->id)
            ->where('costEstimates.0.id', $newEstimate->id)->where('costEstimates.1.id', $estimate->id));
    }

    // 申込みの個人情報と、フォームの URL の鍵は、画面に送らない（画面に出さなくても、ブラウザの中身を見れば読めてしまうため）
    public function test_private_data_of_applications_is_not_sent(): void
    {
        $this->applicationFor(Property::factory()->create(['company_id' => $this->sales->company_id]));

        $html = (string) $this->open()->assertOk()->getContent();

        $this->assertStringNotContainsString('himitsu-no-kagi', $html);
        $this->assertStringNotContainsString('himitsu-no-kotae', $html);
        $this->assertStringNotContainsString($this->admin->email, $html);
    }

    // ほかの案件のものが、まざらない
    public function test_page_shows_only_its_own_data(): void
    {
        $other = CustomerCase::factory()->assignedTo($this->sales)->create();
        $other->wishes()->create(['area' => '別の人', 'source' => 'manual']);
        Todo::factory()->create(['customer_case_id' => $other->id]);

        $this->open()->assertInertia(fn (Assert $page) => $page->has('wishes', 0)->has('openTodos', 0)->has('assignees', 2));
    }

    // 件数が増えても、DB に聞く回数は変わらない
    public function test_number_of_queries_does_not_grow(): void
    {
        $add = function (): void {
            $by = User::factory()->active()->create(['company_id' => $this->sales->company_id]);
            $this->case->assignees()->attach($by->id, ['is_primary' => false]);
            $this->case->wishes()->create(['source' => 'manual', 'created_by' => $by->id]);
            $this->case->statusHistories()->create(['to_status' => CaseStatus::Hearing, 'changed_by' => $by->id]);
            $this->case->messages()->create([
                'channel' => 'line', 'direction' => 'in', 'counterpart' => 'customer', 'body' => 'x', 'occurred_at' => now(), 'created_by' => $by->id,
            ]);
            $this->applicationFor(Property::factory()->create(['company_id' => $this->sales->company_id]));
        };
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->open()->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $add();
        $count(); // 1回目だけ、ログイン中の人の会社を読む。それを数に入れないように、先に1回開いておく
        $before = $count();
        $add();
        $add();

        $this->assertSame($before, $count());
    }

    // ---- 直すために渡すもの ----

    public function test_edit_options(): void
    {
        User::factory()->suspended()->create(['company_id' => $this->sales->company_id]);
        User::factory()->active()->create(); // ほかの会社の人

        $this->open()->assertInertia(fn (Assert $page) => $page
            // 担当者に選べるのは、同じ会社の、今使える人だけ。自分が先
            ->where('members', [['id' => $this->sales->id, 'name' => '佐藤'], ['id' => $this->admin->id, 'name' => '渡辺']])
            ->where('manualTargets', ['hearing', 'proposal', 'viewing', 'moved_in'])
            ->where('can', ['update' => true, 'delete' => true])
            ->where('canSeeAllCases', false)
            ->where('status', null));

        $this->open($this->admin)->assertInertia(fn (Assert $page) => $page->where('canSeeAllCases', true)->where('members.0.name', '渡辺'));
    }

    // 過ぎた内見日は、「内見」に進めるときの欄には入れない。ただし、変わっていないかを確かめる日付としては、そのまま渡す
    public function test_past_viewing_date_is_not_prefilled(): void
    {
        foreach ([['2027-12-09', null], ['2027-12-10', '2027-12-10'], [null, null]] as [$date, $input]) {
            $this->case->update(['viewing_date' => $date]);

            $this->open()->assertInertia(fn (Assert $page) => $page
                ->where('case.viewing_date_seen', $date)->where('case.viewing_date_input', $input));
        }
    }

    // 画面に渡した合い札を送り返すと、3つとも保存できる
    public function test_can_save_with_versions_from_the_page(): void
    {
        $versions = $this->versions();

        $this->put("/cases/{$this->case->id}", ['nickname' => '田中様', 'referral_source' => null, 'memo' => null, 'version' => $versions['basics']])
            ->assertInertiaFlash('success', '基本情報を保存しました。');
        $this->flushSession();
        $this->actingAs($this->sales)->post("/cases/{$this->case->id}/wishes", $this->wish($versions['wish']))
            ->assertInertiaFlash('success', '希望条件を保存しました。');
        $this->flushSession();
        $this->actingAs($this->sales)->put("/cases/{$this->case->id}/assignees", [
            'assignee_ids' => [$this->sales->id], 'primary_assignee_id' => $this->sales->id, 'version' => $versions['assignees'],
        ])->assertInertiaFlash('success', '担当者を保存しました。');

        $this->assertSame('田中様', $this->case->refresh()->nickname);
        $this->assertSame('梅田', $this->case->currentWish()->sole()->area);
        $this->assertSame([$this->sales->id], $this->case->assignees()->pluck('users.id')->all());
    }

    // 古い合い札だと止まり、その知らせが画面に届く
    public function test_result_of_a_stopped_save_reaches_the_page(): void
    {
        $version = $this->versions()['basics'];
        $this->case->update(['memo' => 'ほかの人が変えた']);

        $this->from("/cases/{$this->case->id}")->followingRedirects()
            ->put("/cases/{$this->case->id}", ['nickname' => '上書き', 'referral_source' => null, 'memo' => null, 'version' => $version])
            ->assertInertia(fn (Assert $page) => $page->component('cases/show')
                ->where('status', 'case-changed')->where('case.memo', 'ほかの人が変えた'));
    }

    public function test_result_of_a_changed_viewing_date_reaches_the_page(): void
    {
        $this->case->update(['status' => CaseStatus::Proposal]);

        $this->actingAs($this->sales)->from("/cases/{$this->case->id}")->followingRedirects()
            ->put("/cases/{$this->case->id}/status", [
                'to' => 'viewing', 'note' => null, 'status_seen' => 'proposal', 'viewing_date' => '2027-12-20', 'viewing_date_seen' => null,
            ])
            ->assertInertia(fn (Assert $page) => $page
                ->where('status', 'viewing-date-changed')->where('case.viewing_date_seen', '2027-12-12'));
    }

    // 画面のデータを読んでいる途中で、ほかの人が変えたとき。
    // 「古い内容と新しい合い札」の組で渡すと、気づかずに上書きできてしまうので、合い札は必ず先に作る
    public function test_version_is_never_newer_than_the_shown_data(): void
    {
        $changed = false;
        DB::listen(function (QueryExecuted $query) use (&$changed): void {
            if (! $changed && str_starts_with($query->sql, 'select * from `customer_wishes`')) {
                $changed = true;
                $this->case->wishes()->create(['area' => 'ほかの人', 'source' => 'manual']);
            }
        });

        $version = $this->versions()['wish'];
        $this->assertTrue($changed);

        $this->post("/cases/{$this->case->id}/wishes", $this->wish($version))->assertSessionHas('status', 'case-changed');
    }

    /** @return array<string, string> 画面に渡された合い札 */
    private function versions(): array
    {
        $versions = [];
        $this->open()->assertInertia(function (Assert $page) use (&$versions): void {
            $versions = $page->toArray()['props']['versions'];
        });

        return $versions;
    }

    /** @return array<string, string|null> */
    private function wish(string $version): array
    {
        return ['budget' => null, 'area' => '梅田', 'layout' => null, 'move_in_timing' => null, 'must_haves' => null, 'version' => $version];
    }

    private function applicationFor(Property $property): Application
    {
        return Application::factory()->create([
            'company_id' => $this->sales->company_id, 'customer_case_id' => $this->case->id, 'property_id' => $property->id,
            'status' => ApplicationStatus::Sent, 'sent_at' => '2027-12-09 11:00',
            'form_token' => 'himitsu-no-kagi-'.Str::random(20), 'answers' => ['name' => 'himitsu-no-kotae'],
        ]);
    }

    /** @return TestResponse<Response> */
    private function open(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->sales)->get("/cases/{$this->case->id}");
    }
}
