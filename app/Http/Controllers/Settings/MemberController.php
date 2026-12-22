<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Members\ApproveMember;
use App\Actions\Members\ChangeMemberRole;
use App\Actions\Members\ChangeTakkenNumber;
use App\Actions\Members\ReportMember;
use App\Actions\Members\ResumeMember;
use App\Actions\Members\SuspendMember;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ApproveMemberRequest;
use App\Http\Requests\Settings\UpdateMemberRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// 会社設定の社員タブ（管理者だけ）。だれが何をしてよいかは、ルートの ->can(...) と UserPolicy で確かめる
class MemberController extends Controller
{
    public function index(Request $request, #[CurrentUser] User $admin): Response
    {
        $company = Company::query()->findOrFail($admin->company_id);

        // 却下・報告された人は出さない（社員ではなく、ここでできる操作もないため）
        $users = $company->users()
            ->whereIn('status', [UserStatus::Pending, UserStatus::Active, UserStatus::Suspended])
            ->oldest('id')
            ->get();
        $rowsIn = fn (UserStatus $status) => $users
            ->filter(fn (User $user): bool => $user->status === $status)
            // 自分を一番上にする
            ->sortByDesc(fn (User $user): bool => $user->is($admin))
            ->map(fn (User $user): array => $this->toRow($user, $admin))
            ->values();

        return Inertia::render('settings/members', [
            'applicants' => $users
                ->filter(fn (User $user): bool => $user->status === UserStatus::Pending)
                // 承認できる人（メール認証が済んだ人）を上にする
                ->sortByDesc(fn (User $user): bool => $user->hasVerifiedEmail())
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    // 年は、今年でないときだけ出す（画面モックの1章）
                    'applied_at' => $user->created_at?->format($user->created_at->isCurrentYear() ? 'n/j H:i' : 'Y/n/j H:i'),
                    'is_verified' => $user->hasVerifiedEmail(),
                ])
                ->values(),
            'members' => $rowsIn(UserStatus::Active),
            'suspended' => $rowsIn(UserStatus::Suspended),
            // 会社コードは、会社情報の画面（Task 21）ができたら、そちらへ移す
            'joinCode' => $company->join_code,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function approve(ApproveMemberRequest $request, User $user, #[CurrentUser] User $admin, ApproveMember $approveMember): RedirectResponse
    {
        $sent = $approveMember->handle($admin, $user, $request->role());

        return $this->backToList($sent ? 'member-approved' : 'member-approved-mail-failed');
    }

    public function report(User $user, #[CurrentUser] User $admin, ReportMember $reportMember): RedirectResponse
    {
        $reportMember->handle($admin, $user);

        return $this->backToList('member-reported');
    }

    public function suspend(User $user, #[CurrentUser] User $admin, SuspendMember $suspendMember): RedirectResponse
    {
        $suspendMember->handle($admin, $user);

        return $this->backToList('member-suspended');
    }

    public function resume(User $user, #[CurrentUser] User $admin, ResumeMember $resumeMember): RedirectResponse
    {
        $resumeMember->handle($admin, $user);

        return $this->backToList('member-resumed');
    }

    public function update(
        UpdateMemberRequest $request,
        User $user,
        #[CurrentUser] User $admin,
        ChangeMemberRole $changeRole,
        ChangeTakkenNumber $changeTakkenNumber,
    ): RedirectResponse {
        // 送られてきた項目だけを変える
        $role = $request->enum('role', UserRole::class);
        if ($role !== null) {
            $changeRole->handle($admin, $user, $role);
        }
        if ($request->has('takken_number')) {
            $changeTakkenNumber->handle($admin, $user, $request->validated('takken_number'));
        }

        return $this->backToList('member-updated');
    }

    /** @return array<string, mixed> */
    private function toRow(User $user, User $admin): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'takken_number' => $user->takken_number,
            'is_me' => $user->is($admin),
        ];
    }

    private function backToList(string $status): RedirectResponse
    {
        return redirect()->route('settings.members')->with('status', $status);
    }
}
