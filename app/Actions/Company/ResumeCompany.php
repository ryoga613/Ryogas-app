<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 開発者が、停止中の会社を再開する。approved_at（はじめて承認した日時）は変えない
 */
final class ResumeCompany
{
    public function handle(Company $company, User $developer): void
    {
        DB::transaction(function () use ($company, $developer): void {
            $locked = LockCompany::in(CompanyStatus::Suspended, $company);
            $locked->update(['status' => CompanyStatus::Active]);

            Audit::record('company.resumed', $locked, $developer);
        });
    }
}
