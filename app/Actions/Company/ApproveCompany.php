<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyApproved;
use App\Support\Audit;
use App\Support\NotifyEach;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 開発者が、承認待ちの会社を承認する。会社が使えるようになり、管理者に会社コード入りのメールを送る
 */
final class ApproveCompany
{
    /** @return bool 管理者の1人にでもメールを送れたら true（送れなくても、承認は残る） */
    public function handle(Company $company, User $developer): bool
    {
        $approved = DB::transaction(fn (): Company => $this->approve($company, $developer));

        // メールは、承認が DB で確定してから送る（途中で失敗したのに、メールだけ届くことがないように）。
        // メール認証が済んだ管理者だけに送る（会社コードを、他人のアドレスに送らないため）
        $sent = NotifyEach::send(
            fn () => $approved->admins()
                ->where('status', UserStatus::Active)
                ->whereNotNull('email_verified_at')
                ->get(),
            new CompanyApproved($approved),
        );

        return $sent > 0;
    }

    private function approve(Company $company, User $developer): Company
    {
        $locked = LockCompany::in(CompanyStatus::Pending, $company);

        // 承認待ちの会社にいるのは、会社を登録した管理者だけ（承認されるまで、ほかの人は参加できない）
        $admin = $locked->admins()->whereNotNull('email_verified_at')->oldest('id')->first();

        // 登録のときにメールアドレスを打ちまちがえていると、会社コードが他人に届いてしまうので、先に認証してもらう
        if ($admin === null) {
            throw ValidationException::withMessages([
                'company' => '管理者のメール認証がまだ済んでいないので、承認できません',
            ]);
        }

        $locked->update(['status' => CompanyStatus::Active, 'approved_at' => now()]);

        // approved_at は $fillable にないので、1つずつ代入する
        $admin->approved_at = $locked->approved_at;
        $admin->save();

        Audit::record('company.approved', $locked, $developer);

        return $locked;
    }
}
