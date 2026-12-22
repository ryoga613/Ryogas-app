<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 開発者が、利用中の会社を停止する。
 * その会社の人は、次に画面を開いたときに「この会社は利用を停止しています」の画面へ移る（EnsureUserCanUseApp）
 */
final class SuspendCompany
{
    public function handle(Company $company, User $developer): void
    {
        DB::transaction(function () use ($company, $developer): void {
            $locked = LockCompany::in(CompanyStatus::Active, $company);
            $locked->update(['status' => CompanyStatus::Suspended]);

            Audit::record('company.suspended', $locked, $developer);
        });
    }
}
