<?php

namespace App\Http\Controllers;

use App\Actions\Cases\AddCustomerWish;
use App\Actions\Cases\CreateCustomerCase;
use App\Actions\Cases\DeleteCustomerCase;
use App\Actions\Cases\SyncAssignees;
use App\Actions\Cases\UpdateCaseBasics;
use App\Enums\UserStatus;
use App\Http\Requests\AddCustomerWishRequest;
use App\Http\Requests\StoreCustomerCaseRequest;
use App\Http\Requests\SyncAssigneesRequest;
use App\Http\Requests\UpdateCaseBasicsRequest;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseDetails;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

// 案件（お客さん）
class CustomerCaseController extends Controller
{
    public function create(#[CurrentUser] User $user): Response
    {
        return Inertia::render('cases/create', [
            // 担当者に選べる人（同じ会社の、今使える人）。自分を一番上にする
            'members' => User::query()
                ->where('company_id', $user->company_id)
                ->where('status', UserStatus::Active)
                ->oldest('id')
                ->get(['id', 'name'])
                ->sortByDesc(fn (User $member): bool => $member->is($user))
                ->map(fn (User $member): array => ['id' => $member->id, 'name' => $member->name])
                ->values(),
            // 担当でなくても見られるか。営業が自分を担当から外したとき、画面で「見られなくなる」と伝えるために使う
            'canSeeAllCases' => $user->isAdmin(),
        ]);
    }

    public function store(StoreCustomerCaseRequest $request, #[CurrentUser] User $user, CreateCustomerCase $createCase): RedirectResponse
    {
        $case = $createCase->handle($user, $request->validated());

        // 営業が、自分を担当に入れずに登録したら、この案件は見られない
        $canSee = $user->isAdmin() || in_array($user->id, $request->validated('assignee_ids'), true);
        Inertia::flash('success', "{$case->nickname}を登録しました".($canSee ? '' : '。自分は担当ではないので、この案件は見られません。'));

        // 見られない人を案件詳細へ移すと 403 になるので、ホームへ移す
        return $canSee ? redirect()->route('cases.show', $case) : redirect()->route('dashboard');
    }

    public function show(CustomerCase $case, #[CurrentUser] User $user): Response
    {
        // お客さんの情報を、だれがいつ見たかを残す
        Audit::record('case.viewed', $case, $user);

        return Inertia::render('cases/show', CaseDetails::props($case));
    }

    // 下の3つは、登録したあとに直す。だれが直してよいかは、ルートの ->can(...) と CustomerCasePolicy で確かめる。
    // ほかの人が先に変えていたら、CaseChangedException が「case-changed」を持って元の画面に戻す

    public function update(UpdateCaseBasicsRequest $request, CustomerCase $case, #[CurrentUser] User $user, UpdateCaseBasics $updateBasics): RedirectResponse
    {
        /** @var array{nickname: string, referral_source: string|null, memo: string|null} $data */
        $data = $request->safe()->only(['nickname', 'referral_source', 'memo']);
        $updateBasics->handle($case, $user, $data, $request->validated('version'));

        Inertia::flash('success', '基本情報を保存しました。');

        return back();
    }

    public function storeWish(AddCustomerWishRequest $request, CustomerCase $case, #[CurrentUser] User $user, AddCustomerWish $addWish): RedirectResponse
    {
        $addWish->handle($case, $user, $request->safe()->except('version'), $request->validated('version'));

        Inertia::flash('success', '希望条件を保存しました。');

        return back();
    }

    public function updateAssignees(SyncAssigneesRequest $request, CustomerCase $case, #[CurrentUser] User $user, SyncAssignees $syncAssignees): RedirectResponse
    {
        /** @var list<string> $userIds */
        $userIds = array_values($request->validated('assignee_ids'));
        $syncAssignees->handle($case, $user, $userIds, $request->validated('primary_assignee_id'), $request->validated('version'));

        // 営業が自分を外したら、もうこの案件を見られない。案件の画面に戻すと 403 になるので、ホームへ移す
        if (! $user->isAdmin() && ! in_array($user->id, $userIds, true)) {
            Inertia::flash('success', '担当者を保存しました。担当から外れたので、この案件は見られなくなりました。');

            return redirect()->route('dashboard');
        }

        Inertia::flash('success', '担当者を保存しました。');

        return back();
    }

    // 元に戻すのは DeletedCaseController
    public function destroy(CustomerCase $case, #[CurrentUser] User $user, DeleteCustomerCase $deleteCase): RedirectResponse
    {
        $deleteCase->handle($case, $user);

        Inertia::flash('success', "{$case->nickname}を削除しました");

        return redirect()->route('dashboard');
    }
}
