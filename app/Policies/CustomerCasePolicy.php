<?php

namespace App\Policies;

use App\Models\CustomerCase;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * 案件にさわってよいか。routes/web.php の ->can(...) から呼ばれる。
 * ほかの会社の案件は 404（あるかどうかも教えない）、同じ会社でも担当でない営業は 403
 */
class CustomerCasePolicy
{
    // 案件と、案件にぶら下がるもの（ステータス・内見日など）を変える。管理者は全部の案件、営業は自分が担当の案件だけ
    public function update(User $user, CustomerCase $case): Response
    {
        // ふつうは BelongsToCompany が先に 404 にする。しぼらずに読んだ案件を渡されても通さないよう、ここでも確かめる
        if ($user->company_id === null || $user->company_id !== $case->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->isAdmin() || $case->assignees()->whereKey($user->id)->exists()
            ? Response::allow()
            : Response::deny('この案件の担当者と管理者だけができます');
    }
}
