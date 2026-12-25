<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\AddCustomerWish;
use App\Actions\Cases\SyncAssignees;
use App\Actions\Cases\UpdateCaseBasics;
use App\Models\AuditLog;
use App\Models\CustomerCase;
use App\Models\CustomerWish;
use App\Models\User;
use App\Support\CaseVersion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 案件の基本情報・希望条件・担当者を直す。営業の佐藤が、1人で担当している田中さんの案件を直す形で確かめる
 */
class EditCaseTest extends TestCase
{
    use RefreshDatabase;

    private const EMPTY_WISH = ['budget' => null, 'area' => null, 'layout' => null, 'move_in_timing' => null, 'must_haves' => null];

    private User $sales;

    private User $suzuki;

    private User $admin;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00');
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->suzuki = User::factory()->active()->create(['name' => '鈴木', 'company_id' => $this->sales->company_id]);
        $this->admin = User::factory()->admin()->create(['name' => '渡辺', 'company_id' => $this->sales->company_id]);
        $this->case = CustomerCase::factory()->assignedTo($this->sales)
            ->create(['nickname' => '田中さん', 'memo' => '猫がいる', 'last_action_at' => '2027-12-01 10:00']);
    }

    // ---- だれが直してよいか ----

    #[DataProvider('forms')]
    public function test_people_who_cannot_edit_the_case(string $form): void
    {
        $this->send($form, [], $this->suzuki)->assertForbidden();
        $this->send($form, [], User::factory()->admin()->create())->assertNotFound();
        $this->send($form, [], User::factory()->developer()->create())->assertRedirect(route('developer.companies', absolute: false));

        $this->assertNothingChanged();
    }

    // 権限のない人には、入力まちがいより先に断る（エラーの文から、案件のことを知られないように）
    #[DataProvider('forms')]
    public function test_permission_is_checked_before_input(string $form): void
    {
        [$method, $url] = $this->urlOf($form);

        $this->actingAs($this->suzuki)->call($method, $url)->assertForbidden();
    }

    // ほかの会社の案件と、ない案件で、返すものを同じにする（ID を試した人に、案件があることを教えない）
    #[DataProvider('forms')]
    public function test_case_of_another_company_looks_the_same_as_a_missing_one(string $form): void
    {
        [$method, $url] = $this->urlOf($form);
        $missing = strtolower((string) Str::ulid());
        $this->actingAs(User::factory()->admin()->create());

        $bodies = [];
        foreach ([$this->case->id, $missing] as $id) {
            $body = $this->json($method, str_replace($this->case->id, $id, $url))->assertNotFound()->json('message');
            // 送った ID がそのまま文に入るので、そこだけそろえてから比べる
            $bodies[] = str_replace($id, 'ID', $body);
        }

        $this->assertSame($bodies[1], $bodies[0]);
    }

    #[DataProvider('forms')]
    public function test_guests_cannot_edit_the_case(string $form): void
    {
        [$method, $url] = $this->urlOf($form);

        $this->call($method, $url)->assertRedirect(route('login', absolute: false));
    }

    /** @return array<string, array{string}> */
    public static function forms(): array
    {
        return ['基本情報' => ['basics'], '希望条件' => ['wish'], '担当者' => ['assignees']];
    }

    // ---- 基本情報 ----

    public function test_basics_are_saved(): void
    {
        $this->send('basics', ['nickname' => '田中（弟）さん', 'referral_source' => '友だち', 'memo' => ''])
            ->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('success', '基本情報を保存しました。');

        $this->case->refresh();
        $this->assertSame(['田中（弟）さん', '友だち', null], [$this->case->nickname, $this->case->referral_source, $this->case->memo]);
        $this->assertUpdateIsLogged();
        // お客さんに対応したわけではないので、最後に対応した日時は変えない（「3日動きなし」の印を消さないため）
        $this->assertLastActionIs('2027-12-01 10:00:00');
    }

    // 画面にない項目を足して送っても、会社やステータスは変えられない
    public function test_extra_fields_are_ignored(): void
    {
        $this->send('basics', ['nickname' => '山田さん', 'status' => 'contract', 'company_id' => User::factory()->create()->company_id, 'has_new_contact' => true])
            ->assertSessionHasNoErrors();

        $before = $this->case;
        $after = $before->fresh();
        $this->assertSame('山田さん', $after?->nickname);
        $this->assertSame([$before->status, $before->company_id, false], [$after->status, $after->company_id, $after->has_new_contact]);
    }

    // ---- 希望条件 ----

    public function test_saving_a_wish_adds_a_row_and_keeps_the_old_one(): void
    {
        $this->send('wish', ['budget' => '８０，０００', 'area' => '渋谷']);
        $this->flushSession();
        $this->send('wish', ['budget' => '90,000', 'area' => '渋谷'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('success', '希望条件を保存しました。');

        $this->assertSame([80000, 90000], $this->case->wishes()->orderBy('id')->pluck('budget')->all());
        $wish = $this->case->currentWish()->sole();
        $this->assertSame(['渋谷', 'manual', $this->sales->id], [$wish->area, $wish->source->value, $wish->created_by]);
        $this->assertSame(2, AuditLog::query()->where('action', 'case.updated')->count());
        // お客さんと話して決まるものなので、対応したことにする
        $this->assertLastActionIs('2027-12-10 15:00:00');
    }

    // 前に決めた条件を、全部なしにもできる。何もないところに空を足すことはしない
    public function test_wish_can_be_emptied_but_an_empty_one_is_not_added_first(): void
    {
        $this->send('wish', self::EMPTY_WISH)->assertSessionHasNoErrors();
        $this->assertNothingChanged();

        $this->send('wish', ['area' => '渋谷']);
        $this->send('wish', self::EMPTY_WISH);

        $this->assertDatabaseCount('customer_wishes', 2);
        $this->assertNull($this->case->currentWish()->sole()->area);
    }

    // ---- 担当者 ----

    public function test_assignees_can_be_replaced(): void
    {
        $this->send('assignees', ['assignee_ids' => [$this->sales->id, $this->suzuki->id], 'primary_assignee_id' => $this->suzuki->id])
            ->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('success', '担当者を保存しました。');

        $this->assertAssignees([$this->sales->id => false, $this->suzuki->id => true]);
        $this->assertUpdateIsLogged();
        $this->assertLastActionIs('2027-12-01 10:00:00');
    }

    // 主担当だけを替えても、ちょうど1人のまま
    public function test_primary_assignee_can_be_switched(): void
    {
        $this->case->assignees()->attach($this->suzuki->id, ['is_primary' => false]);

        $this->send('assignees', ['assignee_ids' => [$this->suzuki->id, $this->sales->id], 'primary_assignee_id' => $this->suzuki->id]);

        $this->assertAssignees([$this->sales->id => false, $this->suzuki->id => true]);
    }

    // 営業も、ほかの人に引き継いで自分を外せる。もう見られないので、案件の画面には戻さず、ホームに移す
    public function test_sales_can_hand_over_the_case_and_leave(): void
    {
        $this->from("/cases/{$this->case->id}");
        $this->send('assignees', ['assignee_ids' => [$this->suzuki->id], 'primary_assignee_id' => $this->suzuki->id])
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('success', '担当者を保存しました。担当から外れたので、この案件は見られなくなりました。');

        $this->assertAssignees([$this->suzuki->id => true]);
        $this->send('basics', ['nickname' => '山田さん'])->assertForbidden();
    }

    // 管理者は、外れても全部の案件を見られるので、もとの画面のまま
    public function test_admin_stays_on_the_page_after_leaving(): void
    {
        $this->case->assignees()->attach($this->admin->id, ['is_primary' => false]);

        $this->from("/cases/{$this->case->id}");
        $this->send('assignees', [], $this->admin)
            ->assertRedirect("/cases/{$this->case->id}")->assertInertiaFlash('success', '担当者を保存しました。');

        $this->assertAssignees([$this->sales->id => true]);
    }

    // 停止された人は、担当者を保存し直すと外れる。その人を選んだままでは保存できない
    public function test_suspended_assignee_is_dropped(): void
    {
        $suspended = User::factory()->suspended()->create(['company_id' => $this->sales->company_id]);
        $this->case->assignees()->attach($suspended->id, ['is_primary' => false]);

        $this->send('assignees', ['assignee_ids' => [$this->sales->id, $suspended->id]])
            ->assertSessionHasErrors(['assignee_ids.1' => '選べなくなった人がいたので、担当者から外しました。確かめてから、もう一度保存してください。']);
        $this->send('assignees')->assertSessionHasNoErrors();

        $this->assertAssignees([$this->sales->id => true]);
    }

    public function test_only_usable_members_of_own_company_can_be_assigned(): void
    {
        $companyId = $this->sales->company_id;
        $others = [
            'ほかの会社の人' => User::factory()->active()->create()->id,
            '承認待ちの人' => User::factory()->pending()->create(['company_id' => $companyId])->id,
            '開発者' => User::factory()->developer()->create()->id,
            'いない人' => strtolower((string) Str::ulid()),
            '同じ人（大文字）' => strtoupper($this->sales->id),
        ];

        foreach ($others as $who => $id) {
            $this->send('assignees', ['assignee_ids' => [$this->sales->id, $id]]);
            $this->assertSame(['assignee_ids.1'], array_keys(session('errors')?->toArray() ?? []), $who);
        }
        $this->assertNothingChanged();
    }

    // 担当者は、必ずだれかがついている。入力チェックを通らない所（ほかの処理）から呼ばれても止める
    public function test_case_always_keeps_exactly_one_primary_assignee(): void
    {
        foreach ([[[], $this->sales->id], [[$this->suzuki->id], $this->sales->id]] as [$ids, $primary]) {
            try {
                app(SyncAssignees::class)->handle($this->case, $this->admin, $ids, $primary, CaseVersion::assignees($this->case));
                $this->fail('止まらなかった');
            } catch (InvalidArgumentException) {
                $this->assertNothingChanged();
            }
        }
    }

    // ---- 入力まちがい ----

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(string $form, array $input, string $field): void
    {
        $this->send($form, $input)->assertRedirect()->assertSessionHasErrors($field);
        $this->assertNothingChanged();
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function invalidInputs(): array
    {
        return [
            '呼び名が空' => ['basics', ['nickname' => ''], 'nickname'],
            '呼び名が51文字' => ['basics', ['nickname' => str_repeat('あ', 51)], 'nickname'],
            '紹介元が51文字' => ['basics', ['referral_source' => str_repeat('あ', 51)], 'referral_source'],
            'メモが2001文字' => ['basics', ['memo' => str_repeat('あ', 2001)], 'memo'],
            '予算が数字でない' => ['wish', ['budget' => '8万'], 'budget'],
            '予算が1,000万円をこえる' => ['wish', ['budget' => '10000001'], 'budget'],
            'エリアが256文字' => ['wish', ['area' => str_repeat('あ', 256)], 'area'],
            '間取りが256文字' => ['wish', ['layout' => str_repeat('あ', 256)], 'layout'],
            '入居したい時期が256文字' => ['wish', ['move_in_timing' => str_repeat('あ', 256)], 'move_in_timing'],
            'ゆずれない条件が2001文字' => ['wish', ['must_haves' => str_repeat('あ', 2001)], 'must_haves'],
            '担当者が0人' => ['assignees', ['assignee_ids' => []], 'assignee_ids'],
            '主担当がない' => ['assignees', ['primary_assignee_id' => null], 'primary_assignee_id'],
            '主担当が担当者の中にいない' => ['assignees', ['primary_assignee_id' => 'x'], 'primary_assignee_id'],
            '合い札が文字でない' => ['basics', ['nickname' => '山田さん', 'version' => ['x']], 'version'],
        ];
    }

    // 項目がないのを「空にする」と受けとって、メモや条件を消してしまわないように
    public function test_every_field_must_be_sent(): void
    {
        $fields = [
            'basics' => ['nickname', 'referral_source', 'memo', 'version'],
            'wish' => ['budget', 'area', 'layout', 'move_in_timing', 'must_haves', 'version'],
            'assignees' => ['assignee_ids', 'primary_assignee_id', 'version'],
        ];

        foreach ($fields as $form => $names) {
            [$method, $url] = $this->urlOf($form);
            $this->actingAs($this->sales)->call($method, $url)->assertSessionHasErrors($names);
        }
        $this->assertNothingChanged();
    }

    // ---- 古い画面・連打・途中の失敗 ----

    // 画面を開いたあとに、ほかの人が変えていたら、何も変えずに知らせる
    public function test_old_screen_does_not_overwrite_basics(): void
    {
        $old = CaseVersion::basics($this->case);
        $this->send('basics', ['memo' => '猫が2匹いる'], $this->admin);
        $this->flushSession();

        $this->send('basics', ['nickname' => '田中（弟）さん', 'version' => $old])
            ->assertRedirect()->assertSessionHas('status', 'case-changed')->assertInertiaFlashMissing('success');

        $this->case->refresh();
        $this->assertSame(['田中さん', '猫が2匹いる'], [$this->case->nickname, $this->case->memo]);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_old_screen_does_not_overwrite_the_wish(): void
    {
        $old = CaseVersion::wish($this->case);
        $this->send('wish', ['area' => '渋谷'], $this->admin);

        $this->send('wish', ['area' => '新宿', 'version' => $old])->assertSessionHas('status', 'case-changed');

        $this->assertSame('渋谷', $this->case->wishes()->sole()->area);
    }

    // 管理者が鈴木を足したあと、佐藤が古い画面から保存しても、鈴木は外れない
    public function test_old_screen_does_not_overwrite_assignees(): void
    {
        $old = CaseVersion::assignees($this->case);
        $this->send('assignees', ['assignee_ids' => [$this->sales->id, $this->suzuki->id]], $this->admin);

        $this->send('assignees', ['assignee_ids' => [$this->sales->id, $this->admin->id], 'version' => $old])
            ->assertSessionHas('status', 'case-changed');

        $this->assertAssignees([$this->sales->id => true, $this->suzuki->id => false]);
    }

    // ほかの種類の変更（ここでは希望条件）は、じゃまにならない
    public function test_changes_in_other_forms_do_not_block_saving(): void
    {
        $version = CaseVersion::basics($this->case);
        $this->send('wish', ['area' => '渋谷'], $this->admin);

        $this->send('basics', ['nickname' => '山田さん', 'version' => $version])->assertSessionMissing('status');

        $this->assertSame('山田さん', $this->case->refresh()->nickname);
    }

    // 2回続けて押すと、2回目は合い札が古くなっている。でも内容は今と同じなので、止めもせず、二重にも残さない
    /** @param  array<string, mixed>  $input */
    #[DataProvider('doubleSends')]
    public function test_sending_twice_saves_only_once(string $form, array $input): void
    {
        $input += ['version' => $this->versionOf($form)];
        if ($form === 'assignees') {
            $input += ['assignee_ids' => [$this->suzuki->id, $this->sales->id], 'primary_assignee_id' => $this->suzuki->id];
        }

        $this->send($form, $input);
        $this->send($form, $input)->assertSessionHasNoErrors()->assertSessionMissing('status');

        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertLessThanOrEqual(1, CustomerWish::query()->count());
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function doubleSends(): array
    {
        return [
            '基本情報' => ['basics', ['nickname' => '山田さん']],
            '希望条件' => ['wish', ['budget' => '90,000', 'area' => '渋谷']],
            '担当者' => ['assignees', []],
        ];
    }

    // 渡された案件（古いかもしれない）を信じず、ロックして今の状態を読み直していることを SQL で確かめる
    public function test_case_is_locked_while_saving(): void
    {
        $locks = 0;
        DB::listen(function (QueryExecuted $query) use (&$locks): void {
            if (str_contains($query->sql, 'from `customer_cases`') && str_ends_with($query->sql, 'for update')) {
                $locks++;
            }
        });

        app(UpdateCaseBasics::class)->handle($this->case, $this->sales, ['nickname' => '山田さん', 'referral_source' => null, 'memo' => null], CaseVersion::basics($this->case));
        app(AddCustomerWish::class)->handle($this->case, $this->sales, [...self::EMPTY_WISH, 'area' => '渋谷'], CaseVersion::wish($this->case));
        app(SyncAssignees::class)->handle($this->case, $this->sales, [$this->suzuki->id], $this->suzuki->id, CaseVersion::assignees($this->case));

        $this->assertSame(3, $locks);
    }

    // 最後の操作ログで失敗したら、その前に書いたものも全部なかったことにする
    #[DataProvider('forms')]
    public function test_nothing_is_saved_if_something_fails_on_the_way(string $form): void
    {
        AuditLog::creating(fn () => throw new RuntimeException('わざと失敗'));

        $input = [
            'basics' => ['nickname' => '山田さん'],
            'wish' => ['area' => '渋谷'],
            'assignees' => ['assignee_ids' => [$this->suzuki->id], 'primary_assignee_id' => $this->suzuki->id],
        ][$form];
        $this->send($form, $input)->assertServerError();

        $this->assertNothingChanged();
    }

    // ---- 部品 ----

    /**
     * 開いたばかりの画面から、変えたい項目だけを書きかえて送る。古い画面から送るときは version を渡す
     *
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function send(string $form, array $input = [], ?User $by = null): TestResponse
    {
        [$method, $url] = $this->urlOf($form);
        $case = $this->case->fresh() ?? $this->case;
        $now = match ($form) {
            'basics' => $case->only(['nickname', 'referral_source', 'memo']),
            'wish' => $case->currentWish()->first()?->only(array_keys(self::EMPTY_WISH)) ?? self::EMPTY_WISH,
            default => ['assignee_ids' => [$this->sales->id], 'primary_assignee_id' => $this->sales->id],
        };

        return $this->actingAs($by ?? $this->sales)->call($method, $url, [...$now, 'version' => $this->versionOf($form), ...$input]);
    }

    private function versionOf(string $form): string
    {
        $case = $this->case->fresh() ?? $this->case;

        return match ($form) {
            'basics' => CaseVersion::basics($case),
            'wish' => CaseVersion::wish($case),
            default => CaseVersion::assignees($case),
        };
    }

    /** @return array{string, string} */
    private function urlOf(string $form): array
    {
        return match ($form) {
            'basics' => ['PUT', "/cases/{$this->case->id}"],
            'wish' => ['POST', "/cases/{$this->case->id}/wishes"],
            default => ['PUT', "/cases/{$this->case->id}/assignees"],
        };
    }

    /** @param  array<string, bool>  $expected  担当者の id => 主担当か */
    private function assertAssignees(array $expected): void
    {
        $actual = DB::table('case_assignees')->where('customer_case_id', $this->case->id)
            ->pluck('is_primary', 'user_id')->map(fn (mixed $primary): bool => (bool) $primary)->all();

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function assertUpdateIsLogged(): void
    {
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.updated', 'subject_id' => $this->case->id, 'user_id' => $this->sales->id]);
    }

    private function assertLastActionIs(string $expected): void
    {
        $this->assertSame($expected, $this->case->refresh()->last_action_at->toDateTimeString());
    }

    private function assertNothingChanged(): void
    {
        $this->assertLastActionIs('2027-12-01 10:00:00');
        $this->assertSame(['田中さん', null, '猫がいる'], [$this->case->nickname, $this->case->referral_source, $this->case->memo]);
        $this->assertAssignees([$this->sales->id => true]);
        $this->assertDatabaseCount('customer_wishes', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
