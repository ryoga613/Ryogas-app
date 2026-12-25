<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\DeleteCustomerCase;
use App\Actions\Cases\RestoreCustomerCase;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * 案件の削除・元に戻す・30日後の完全削除。営業の佐藤が担当している、田中さんの案件で確かめる
 */
class DeleteCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $suzuki;

    private User $admin;

    private User $outsider;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00');
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->suzuki = User::factory()->active()->create(['name' => '鈴木', 'company_id' => $this->sales->company_id]);
        $this->admin = User::factory()->admin()->create(['name' => '渡辺', 'company_id' => $this->sales->company_id]);
        $this->outsider = User::factory()->admin()->create(['name' => '別の会社の管理者']);
        $this->case = CustomerCase::factory()->assignedTo($this->sales)->create(['nickname' => '田中さん', 'last_action_at' => '2027-12-01 10:00']);
    }

    // ---- だれができるか ----

    // 見る・直す・削除する・戻すの決まりは同じ。案件を開く画面は Task 16 で作るので、「見る」はここで決まりだけを確かめる
    public function test_who_can_touch_the_case(): void
    {
        foreach (['view', 'update', 'delete', 'restore'] as $ability) {
            $this->assertTrue(Gate::forUser($this->admin)->allows($ability, $this->case), $ability);
            $this->assertTrue(Gate::forUser($this->sales)->allows($ability, $this->case), $ability);
            $this->assertSame([false, null], $this->answer($this->suzuki, $ability), $ability);
            $this->assertSame([false, 404], $this->answer($this->outsider, $ability), $ability);
            $this->assertSame([false, 404], $this->answer(User::factory()->developer()->create(), $ability), $ability);
        }
    }

    /** @return array{bool, int|null} 通すかと、決められた HTTP の番号（なければ 403 になる） */
    private function answer(User $user, string $ability): array
    {
        $response = Gate::forUser($user)->inspect($ability, $this->case);

        return [$response->allowed(), $response->status()];
    }

    public function test_people_who_cannot_delete(): void
    {
        $this->actingAs($this->suzuki)->delete($this->url())->assertForbidden();
        $this->actingAs($this->outsider)->delete($this->url())->assertNotFound();
        Auth::logout();
        $this->delete($this->url())->assertRedirect(route('login', absolute: false));

        $this->assertNotSoftDeleted($this->case);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_people_who_cannot_restore(): void
    {
        $this->trash($this->case);

        $this->actingAs($this->suzuki)->post($this->url('/restore'))->assertForbidden();
        $this->actingAs($this->outsider)->post($this->url('/restore'))->assertNotFound();
        Auth::logout();
        $this->post($this->url('/restore'))->assertRedirect(route('login', absolute: false));

        $this->assertSoftDeleted($this->case);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // ほかの会社の案件と、ない案件で、返すものを同じにする（ID を試した人に、案件があることを教えない）
    #[DataProvider('requests')]
    public function test_case_of_another_company_looks_the_same_as_a_missing_one(string $method, string $path): void
    {
        $this->trash($this->case, by: $this->sales);
        $this->actingAs($this->outsider);

        $bodies = [];
        foreach ([$this->case->id, strtolower((string) Str::ulid())] as $id) {
            $body = $this->json($method, "/cases/{$id}{$path}")->assertNotFound()->json('message');
            // 送った ID がそのまま文に入るので、そこだけそろえてから比べる
            $bodies[] = str_replace($id, 'ID', $body);
        }

        $this->assertSame($bodies[1], $bodies[0]);
    }

    /** @return array<string, array{string, string}> */
    public static function requests(): array
    {
        return ['削除' => ['DELETE', ''], '元に戻す' => ['POST', '/restore']];
    }

    // ---- 削除する ----

    public function test_assignee_can_delete(): void
    {
        $this->actingAs($this->sales)->delete($this->url())
            ->assertRedirect(route('dashboard', absolute: false))
            ->assertInertiaFlash('success', '田中さんを削除しました');

        $this->assertSoftDeleted($this->case);
        $deleted = CustomerCase::withTrashed()->findOrFail($this->case->id);
        $this->assertSame($this->sales->id, $deleted->deleted_by);
        $this->assertSame('2027-12-10 15:00:00', $deleted->deleted_at?->toDateTimeString());
        $this->assertSame([['case.deleted', $this->sales->id]], $this->logs());
    }

    public function test_admin_can_delete(): void
    {
        $this->actingAs($this->admin)->delete($this->url())->assertRedirect(route('dashboard', absolute: false));

        $this->assertSoftDeleted($this->case);
    }

    // 削除した案件は、ないものとして扱う
    public function test_deleted_case_cannot_be_touched(): void
    {
        $this->trash($this->case);
        $this->actingAs($this->sales);

        $this->delete($this->url())->assertNotFound();
        $this->put($this->url())->assertNotFound();
        $this->post($this->url('/wishes'))->assertNotFound();
        $this->put($this->url('/assignees'))->assertNotFound();
        $this->put($this->url('/status'))->assertNotFound();
        $this->put($this->url('/viewing-date'))->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // 2人が同時に削除したとき：手元の案件が「削除の前」のままでも、DB の今の状態を見て止まる。削除した人も変わらない
    public function test_delete_checks_latest_state_in_database(): void
    {
        $stale = CustomerCase::query()->findOrFail($this->case->id);
        $this->trash($this->case, by: $this->sales);

        try {
            app(DeleteCustomerCase::class)->handle($stale, $this->admin);
            $this->fail('もう削除した案件を、もう一度削除できてしまった');
        } catch (ModelNotFoundException) {
            $this->assertSame($this->sales->id, CustomerCase::withTrashed()->findOrFail($this->case->id)->deleted_by);
            $this->assertDatabaseCount('audit_logs', 0);
        }
    }

    // ---- 削除したお客さんの一覧 ----

    public function test_list_shows_deleted_cases_newest_first(): void
    {
        $this->trash($this->case, '2027-11-20 09:00', $this->sales);
        $yamada = CustomerCase::factory()->assignedTo($this->suzuki)->create(['nickname' => '山田さん']);
        $this->trash($yamada, '2027-12-10 14:00', $this->admin);
        CustomerCase::factory()->assignedTo($this->sales)->create(['nickname' => '削除していない']);

        $this->actingAs($this->admin)->get('/cases/deleted')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('cases/deleted')
            ->where('cases', [
                ['id' => $yamada->id, 'nickname' => '山田さん', 'deleted_on' => '12月10日', 'deleter_name' => '渡辺', 'days_left' => 30],
                ['id' => $this->case->id, 'nickname' => '田中さん', 'deleted_on' => '11月20日', 'deleter_name' => '佐藤', 'days_left' => 10],
            ]));
    }

    // 営業には、自分が担当だった案件だけ。ほかの会社の人には何も出ない
    public function test_list_hides_cases_people_may_not_see(): void
    {
        $this->trash($this->case);

        foreach ([[$this->admin, 1], [$this->sales, 1], [$this->suzuki, 0], [$this->outsider, 0]] as [$user, $count]) {
            $this->actingAs($user)->get('/cases/deleted')->assertInertia(fn (Assert $page) => $page->has('cases', $count));
        }
    }

    // 30日たったものは、自動処理を待つ間も出さない。残り1日を切ったら 1
    public function test_list_hides_expired_cases(): void
    {
        $this->trash($this->case, now()->subDays(30)->addMinute()->toDateTimeString());
        $this->trash(CustomerCase::factory()->assignedTo($this->sales)->create(), now()->subDays(30)->toDateTimeString());

        $this->actingAs($this->admin)->get('/cases/deleted')
            ->assertInertia(fn (Assert $page) => $page->has('cases', 1)->where('cases.0.id', $this->case->id)->where('cases.0.days_left', 1));
    }

    // ---- 元に戻す ----

    // 中身はそのまま。やること・希望条件・担当者も元のまま使える
    public function test_assignee_can_restore_with_everything(): void
    {
        $todo = Todo::factory()->create(['customer_case_id' => $this->case->id]);
        $wish = $this->case->wishes()->create(['area' => '梅田周辺', 'source' => 'manual']);
        $this->actingAs($this->sales)->delete($this->url());
        $this->flushSession();

        $this->actingAs($this->sales)->post($this->url('/restore'))
            ->assertRedirect(route('cases.deleted', absolute: false))
            ->assertInertiaFlash('success', '田中さんを元に戻しました');

        $case = CustomerCase::query()->findOrFail($this->case->id);
        $this->assertNull($case->deleted_by);
        $this->assertSame('2027-12-01 10:00:00', $case->last_action_at->toDateTimeString());
        $this->assertSame([$todo->id], $case->todos()->pluck('id')->all());
        $this->assertSame($wish->id, $case->currentWish()->first()?->id);
        $this->assertSame($this->sales->id, $case->primaryAssignee()?->id);
        $this->assertSame([['case.deleted', $this->sales->id], ['case.restored', $this->sales->id]], $this->logs());
    }

    public function test_admin_can_restore(): void
    {
        $this->trash($this->case);

        $this->actingAs($this->admin)->post($this->url('/restore'))->assertRedirect(route('cases.deleted', absolute: false));

        $this->assertNotSoftDeleted($this->case);
    }

    // 2人が続けて「元に戻す」を押しても、エラーにしない。記録は1回分
    public function test_restoring_twice_is_harmless(): void
    {
        $this->trash($this->case);
        $stale = CustomerCase::onlyTrashed()->findOrFail($this->case->id);

        foreach ([$this->sales, $this->admin] as $user) {
            $this->actingAs($user)->post($this->url('/restore'))->assertInertiaFlash('success', '田中さんを元に戻しました');
            $this->flushSession();
        }
        // 同時のとき：手元の案件が「削除中」のままでも、DB の今の状態を見る
        $this->assertFalse(app(RestoreCustomerCase::class)->handle($stale, $this->admin));

        $this->assertSame([['case.restored', $this->sales->id]], $this->logs());
    }

    // ---- 途中で失敗したとき ----

    public function test_failure_halfway_changes_nothing(): void
    {
        $other = CustomerCase::factory()->assignedTo($this->sales)->create();
        $this->trash($other, by: $this->sales);
        AuditLog::creating(fn () => throw new RuntimeException('途中で失敗'));

        foreach ([[DeleteCustomerCase::class, $this->case], [RestoreCustomerCase::class, $other]] as [$action, $case]) {
            try {
                app($action)->handle($case, $this->sales);
                $this->fail('失敗しなかった');
            } catch (RuntimeException $e) {
                $this->assertSame('途中で失敗', $e->getMessage());
            }
        }

        $this->assertNull(CustomerCase::query()->findOrFail($this->case->id)->deleted_by);
        $this->assertSoftDeleted($other);
    }

    // ---- 30日後の完全削除 ----

    // 30日たったものだけを、ひもづくものごと消す。操作ログは残る
    public function test_purge_removes_only_expired_cases(): void
    {
        $this->trash($this->case, now()->subDays(30)->toDateTimeString());
        $todo = Todo::factory()->create(['customer_case_id' => $this->case->id]);
        $application = Application::factory()->create(['customer_case_id' => $this->case->id]);
        $recent = CustomerCase::factory()->create();
        $this->trash($recent, now()->subDays(30)->addMinute()->toDateTimeString());
        // 古くても、削除していないものは残る
        $alive = CustomerCase::factory()->create(['created_at' => '2025-01-01', 'updated_at' => '2025-01-01']);

        $this->artisan('cases:purge')->expectsOutputToContain('1 件')->assertSuccessful();

        foreach ([$this->case, $todo, $application] as $gone) {
            $this->assertModelMissing($gone);
        }
        $this->assertDatabaseMissing('case_assignees', ['customer_case_id' => $this->case->id]);
        $this->assertSoftDeleted($recent);
        $this->assertModelExists($alive);
        $this->assertSame([['case.purged', null]], $this->logs());
        $this->assertSame($this->sales->company_id, AuditLog::query()->sole()->company_id);
    }

    // 1件が消せなくても、ほかは消し、失敗したことを伝える。消せなかったものの記録は残さない
    public function test_one_failure_does_not_stop_the_others(): void
    {
        $other = CustomerCase::factory()->create();
        foreach ([$this->case, $other] as $case) {
            $this->trash($case, '2027-01-01 00:00');
        }
        CustomerCase::forceDeleting(function (CustomerCase $case): void {
            if ($case->id === $this->case->id) {
                throw new RuntimeException('消せない');
            }
        });

        $this->artisan('cases:purge')->assertFailed();

        $this->assertSoftDeleted($this->case);
        $this->assertModelMissing($other);
        $this->assertSame([], $this->logs());
    }

    // 消す案件を探してから消すまでの間に、だれかが元に戻したら、消さない
    public function test_case_restored_in_the_meantime_is_kept(): void
    {
        $this->trash($this->case, '2027-01-01 00:00');
        $isFirst = true;
        DB::listen(function () use (&$isFirst): void {
            if ($isFirst) {
                $isFirst = false;
                DB::table('customer_cases')->where('id', $this->case->id)->update(['deleted_at' => null]);
            }
        });

        $this->artisan('cases:purge')->assertSuccessful();

        $this->assertNotSoftDeleted($this->case);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // 毎日、自動で動く
    public function test_purge_is_scheduled_daily(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'cases:purge'));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
    }

    private function url(string $path = ''): string
    {
        return "/cases/{$this->case->id}{$path}";
    }

    // 削除した状態にする（操作ログは書かない）
    private function trash(CustomerCase $case, ?string $at = null, ?User $by = null): void
    {
        DB::table('customer_cases')->where('id', $case->id)->update(['deleted_at' => $at ?? now(), 'deleted_by' => $by?->id]);
    }

    /** @return list<array{string, string|null}> この案件の操作ログ（何を・だれが） */
    private function logs(): array
    {
        return AuditLog::query()->where('subject_id', $this->case->id)->oldest('id')->get()
            ->map(fn (AuditLog $log): array => [$log->action, $log->user_id])->values()->all();
    }
}
