<?php

namespace App\Actions\Company;

use App\Actions\Members\LockAdmin;
use App\Models\User;
use App\Support\Audit;
use App\Support\JoinCode;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、自分の会社の会社コードを作り直す。古いコードは、すぐ使えなくなる
 */
final class RegenerateJoinCode
{
    /** @return string 新しい会社コード */
    public function handle(User $admin): string
    {
        return DB::transaction(function () use ($admin): string {
            $company = LockAdmin::check($admin);
            $company->update(['join_code' => JoinCode::generate()]);

            Audit::record('company.join_code_regenerated', $company, $admin);

            return $company->join_code;
        });
    }
}
