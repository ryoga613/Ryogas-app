<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStatus;
use App\Enums\WishSource;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\CustomerWish;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * お客さんの登録。営業の佐藤が、同じ会社の管理者の渡辺といっしょに担当する形で確かめる
 */
class CreateCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::factory()->create();
        $this->sales = User::factory()->active()->create(['company_id' => $company->id, 'name' => '佐藤']);
        $this->admin = User::factory()->admin()->create(['company_id' => $company->id, 'name' => '渡辺']);
    }

    public function test_page_lists_only_usable_members_of_own_company_with_me_first(): void
    {
        User::factory()->pending()->create(['company_id' => $this->sales->company_id]);
        User::factory()->suspended()->create(['company_id' => $this->sales->company_id]);
        User::factory()->active()->create();

        // 渡辺のほうがあとに入ったが、自分なので一番上に出る
        $this->actingAs($this->admin)->get('/cases/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cases/create')
                // 名前と id だけを送る（メールアドレスなどは、画面で使わないので送らない）
                ->where('members', [
                    ['id' => $this->admin->id, 'name' => '渡辺'],
                    ['id' => $this->sales->id, 'name' => '佐藤'],
                ])
                ->where('canSeeAllCases', true));

        $this->actingAs($this->sales)->get('/cases/create')
            ->assertInertia(fn (Assert $page) => $page->where('members.0.id', $this->sales->id)->where('canSeeAllCases', false));
    }

    public function test_registering_creates_everything(): void
    {
        $this->travelTo('2027-02-10 15:00');

        $this->store([
            'referral_source' => 'SUUMO',
            'memo' => '電話は夕方から',
            'assignee_ids' => [$this->sales->id, $this->admin->id],
            'primary_assignee_id' => $this->admin->id,
            'budget' => '85000',
            'area' => '梅田周辺',
            'layout' => '1LDK',
            'move_in_timing' => '2〜3か月以内',
            'must_haves' => '2階以上',
        ])->assertInertiaFlash('success', '田中さんを登録しました')
            ->assertRedirect(route('cases.show', $case = CustomerCase::query()->sole(), absolute: false));

        $this->assertSame($this->sales->company_id, $case->company_id);
        $this->assertSame('田中さん', $case->nickname);
        $this->assertSame('SUUMO', $case->referral_source);
        $this->assertSame('電話は夕方から', $case->memo);
        $this->assertSame(CaseStatus::Hearing, $case->status);
        $this->assertSame('2027-02-10 15:00:00', $case->last_action_at->toDateTimeString());

        $this->assertEqualsCanonicalizing([$this->sales->id, $this->admin->id], $case->assignees()->pluck('users.id')->all());
        $this->assertSame($this->admin->id, $case->primaryAssignee()?->id);
        $this->assertSame(1, $case->assignees()->wherePivot('is_primary', true)->count());

        $wish = CustomerWish::query()->sole();
        $this->assertSame(
            [$case->id, 85000, '梅田周辺', '1LDK', '2〜3か月以内', '2階以上', WishSource::Manual, $this->sales->id],
            [$wish->customer_case_id, $wish->budget, $wish->area, $wish->layout, $wish->move_in_timing, $wish->must_haves, $wish->source, $wish->created_by],
        );

        $history = $case->statusHistories()->sole();
        $this->assertNull($history->from_status);
        $this->assertSame(CaseStatus::Hearing, $history->to_status);
        $this->assertSame($this->sales->id, $history->changed_by);

        $todo = $case->todos()->sole();
        $this->assertSame('希望条件を聞く', $todo->title);
        $this->assertSame('2027-02-11', $todo->due_date?->toDateString());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.created', 'subject_id' => $case->id,
            'user_id' => $this->sales->id, 'company_id' => $this->sales->company_id,
        ]);
    }

    // 必須なのは、呼び名と担当者だけ。希望条件が空なら、空っぽの行は作らない
    public function test_only_nickname_and_assignees_are_required(): void
    {
        $this->store(['budget' => '', 'area' => ' ', 'must_haves' => null])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('customer_cases', 1);
        $this->assertDatabaseCount('customer_wishes', 0);
    }

    // 途中で失敗したら、案件も担当者も履歴も残さない
    public function test_nothing_is_saved_if_something_fails_on_the_way(): void
    {
        // 決まりを消しておくと、案件・担当者・希望条件・履歴のあとの「自動のやること」でエラーになる
        config(['status_todos.hearing' => null]);

        $this->store(['area' => '梅田'])->assertServerError();

        foreach (['customer_cases', 'case_assignees', 'customer_wishes', 'case_status_histories', 'todos', 'audit_logs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    // 担当にできるのは、同じ会社の、今使える人だけ。画面の候補に出ない人の id を直接送ってきても止める
    public function test_only_usable_members_of_own_company_can_be_assigned(): void
    {
        $companyId = $this->sales->company_id;
        $others = [
            'ほかの会社の人' => User::factory()->active()->create()->id,
            '承認待ちの人' => User::factory()->pending()->create(['company_id' => $companyId])->id,
            '停止中の人' => User::factory()->suspended()->create(['company_id' => $companyId])->id,
            '開発者' => User::factory()->developer()->create()->id,
            'いない人' => strtolower((string) Str::ulid()),
        ];

        foreach ($others as $who => $id) {
            $response = $this->store(['assignee_ids' => [$this->sales->id, $id]]);

            $this->assertSame(['assignee_ids.1'], array_keys(session('errors')?->toArray() ?? []), $who);
            $response->assertSessionHasErrors(['assignee_ids.1' => '選べなくなった人がいたので、担当者から外しました。確かめてから、もう一度登録してください。']);
        }
        $this->assertDatabaseCount('customer_cases', 0);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        $this->store($input)->assertSessionHasErrors($field);
        $this->assertDatabaseCount('customer_cases', 0);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidInputs(): array
    {
        return [
            '呼び名が空' => [['nickname' => ''], 'nickname'],
            '呼び名が51文字' => [['nickname' => str_repeat('あ', 51)], 'nickname'],
            '紹介元が51文字' => [['referral_source' => str_repeat('あ', 51)], 'referral_source'],
            '担当者が0人' => [['assignee_ids' => []], 'assignee_ids'],
            '担当者が配列でない' => [['assignee_ids' => 'x'], 'assignee_ids'],
            '担当者の中身が文字でない' => [['assignee_ids' => [['x']]], 'assignee_ids.0'],
            '主担当がない' => [['primary_assignee_id' => null], 'primary_assignee_id'],
            '主担当が担当者の中にいない' => [['primary_assignee_id' => 'x'], 'primary_assignee_id'],
            '予算がマイナス' => [['budget' => '-1'], 'budget'],
            '予算が1,000万円をこえる' => [['budget' => '10000001'], 'budget'],
            '予算が数字でない' => [['budget' => '8万'], 'budget'],
            'エリアが256文字' => [['area' => str_repeat('あ', 256)], 'area'],
            '間取りが256文字' => [['layout' => str_repeat('あ', 256)], 'layout'],
            '入居したい時期が256文字' => [['move_in_timing' => str_repeat('あ', 256)], 'move_in_timing'],
            'ゆずれない条件が2001文字' => [['must_haves' => str_repeat('あ', 2001)], 'must_haves'],
            'メモが2001文字' => [['memo' => str_repeat('あ', 2001)], 'memo'],
        ];
    }

    // DB は、大文字と小文字、全角と半角を同じとみなす。形のちがう id で、同じ人を2回入れられないようにする
    public function test_same_person_cannot_be_assigned_twice(): void
    {
        $id = $this->sales->id;

        foreach (['同じ' => $id, '大文字' => strtoupper($id), '全角' => mb_convert_kana($id, 'A'), '文字でない' => []] as $case => $second) {
            $this->store(['assignee_ids' => [$id, $second]])->assertRedirect();
            $this->assertTrue(session('errors')?->has('assignee_ids.1') ?? false, $case);
        }
        $this->assertDatabaseCount('customer_cases', 0);
    }

    // カンマだけなら、空と同じ。空の文字のまま DB に入れようとして、エラーにならないように
    public function test_budget_with_only_commas_is_treated_as_empty(): void
    {
        foreach ([',', '， ，'] as $budget) {
            $this->store(['budget' => $budget])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('customer_wishes', 0);
    }

    // 「85,000」や全角の「８５，０００」と打っても、85000 として受けとる
    public function test_budget_can_have_commas_and_full_width_digits(): void
    {
        foreach (['85,000', '８５，０００'] as $budget) {
            $this->store(['budget' => $budget])->assertSessionHasNoErrors();
        }

        $this->assertSame([85000, 85000], CustomerWish::query()->pluck('budget')->all());
    }

    // 営業も、自分を外して、ほかの人に任せられる。登録した案件を自分は見られないので、そのことも知らせる
    public function test_sales_can_register_a_case_for_others(): void
    {
        $this->store(['assignee_ids' => [$this->admin->id], 'primary_assignee_id' => $this->admin->id])
            ->assertRedirect(route('dashboard', absolute: false))->assertSessionHasNoErrors()
            ->assertInertiaFlash('success', '田中さんを登録しました。自分は担当ではないので、この案件は見られません。');

        $this->assertSame([$this->admin->id], CustomerCase::query()->sole()->assignees()->pluck('users.id')->all());
    }

    // 管理者は、担当でなくても全部の案件を見られるので、知らせはふつうの文
    public function test_admin_can_register_a_case_for_others(): void
    {
        $response = $this->store([], $this->admin)->assertSessionHasNoErrors()->assertInertiaFlash('success', '田中さんを登録しました');

        $case = CustomerCase::query()->sole();
        $response->assertRedirect(route('cases.show', $case, absolute: false));
        $this->assertSame([$this->sales->id], $case->assignees()->pluck('users.id')->all());
    }

    // 自分を外せても、担当者は必ずだれかがついている
    public function test_nobody_can_register_a_case_without_assignees(): void
    {
        foreach ([$this->sales, $this->admin] as $user) {
            $this->store(['assignee_ids' => [], 'primary_assignee_id' => null], $user)
                ->assertSessionHasErrors(['assignee_ids' => '担当者を1人以上選んでください。']);
        }
        $this->assertDatabaseCount('customer_cases', 0);
    }

    // 画面にない項目を足して送っても、会社やステータスは変えられない
    public function test_extra_fields_from_request_are_ignored(): void
    {
        $this->store(['company_id' => Company::factory()->create()->id, 'status' => 'contract', 'has_new_contact' => true]);

        $case = CustomerCase::query()->sole()->refresh();
        $this->assertSame($this->sales->company_id, $case->company_id);
        $this->assertSame(CaseStatus::Hearing, $case->status);
        $this->assertFalse($case->has_new_contact);
    }

    public function test_guests_and_developers_cannot_register(): void
    {
        $this->post('/cases', [])->assertRedirect(route('login', absolute: false));
        $this->store([], User::factory()->developer()->create())->assertRedirect(route('developer.companies', absolute: false));
        $this->assertDatabaseCount('customer_cases', 0);
    }

    /**
     * 営業の佐藤が、自分1人を担当にして登録する。変えたい項目だけを渡す
     *
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function store(array $input = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->sales)->post('/cases', [
            'nickname' => '田中さん',
            'assignee_ids' => [$this->sales->id],
            'primary_assignee_id' => $this->sales->id,
            ...$input,
        ]);
    }
}
