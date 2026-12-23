<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Company\ApproveCompany;
use App\Actions\Company\ResumeCompany;
use App\Actions\Company\SuspendCompany;
use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// 開発者の画面：会社の一覧と、承認・停止・再開
class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        // ?status= で状態をしぼる。知らない値や、文字でない値（status[]=…）は「全部」と同じにする
        $value = $request->query('status');
        $status = is_string($value) ? CompanyStatus::tryFrom($value) : null;

        $companies = Company::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with(['admins' => fn ($query) => $query->where('status', UserStatus::Active)->oldest('id')])
            // 却下・報告された人は、社員ではないので数えない
            ->withCount(['users as members_count' => fn ($query) => $query
                ->whereNotIn('status', [UserStatus::Rejected, UserStatus::Reported])])
            // 承認待ちを上にして、その中では新しい順
            ->orderByRaw('status = ? desc', [CompanyStatus::Pending->value])
            ->latest()
            ->latest('id')
            ->get();

        return Inertia::render('developer/companies', [
            'companies' => $companies->map(fn (Company $company): array => $this->toRow($company)),
            // しぼり込んでいても、全体の数を渡す（しぼっている間に、承認待ちを見落とさないように）
            'pendingCount' => Company::query()->where('status', CompanyStatus::Pending)->count(),
            'filter' => $status?->value,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function approve(Company $company, #[CurrentUser] User $developer, ApproveCompany $approveCompany): RedirectResponse
    {
        $sent = $approveCompany->handle($company, $developer);

        if ($sent) {
            Inertia::flash('success', '承認しました。管理者に、会社コード入りのメールを送りました。');

            return $this->backToList();
        }

        // 消えるトーストでは見落とすので、画面の中に出す（文は developer/companies.tsx にある）
        return $this->backToList()->with('status', 'company-approved-mail-failed');
    }

    public function suspend(Company $company, #[CurrentUser] User $developer, SuspendCompany $suspendCompany): RedirectResponse
    {
        $suspendCompany->handle($company, $developer);

        Inertia::flash('success', '停止しました。');

        return $this->backToList();
    }

    public function resume(Company $company, #[CurrentUser] User $developer, ResumeCompany $resumeCompany): RedirectResponse
    {
        $resumeCompany->handle($company, $developer);

        Inertia::flash('success', '再開しました。');

        return $this->backToList();
    }

    /**
     * 画面に渡す1行。使う項目だけを選ぶ（会社をそのまま渡すと、会社コードなどもブラウザに届いてしまう）
     *
     * @return array<string, mixed>
     */
    private function toRow(Company $company): array
    {
        $admins = $company->admins->map(fn (User $admin): array => [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_verified' => $admin->email_verified_at !== null,
        ]);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'license_number' => $company->license_number,
            'status' => $company->status->value,
            'status_label' => $company->status->label(),
            // 年は、今年でないときだけ出す（画面モックの1章）
            'registered_on' => $company->created_at?->format($company->created_at->isCurrentYear() ? 'n/j' : 'Y/n/j'),
            'admins' => $admins,
            'members_count' => $company->getAttribute('members_count'),
            // ボタンを押せるかの目安。本当に承認してよいかは、ApproveCompany がもう一度確かめる
            'can_approve' => $company->status === CompanyStatus::Pending && $admins->contains('is_verified', true),
        ];
    }

    // もとの一覧へ戻る（しぼり込みの ?status= も残る）
    private function backToList(): RedirectResponse
    {
        return back(fallback: route('developer.companies'));
    }
}
