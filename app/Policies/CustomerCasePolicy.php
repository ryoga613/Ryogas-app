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
    public function view(User $user, CustomerCase $case): Response
    {
        return $this->adminOrAssignee($user, $case);
    }

    // 案件と、案件にぶら下がるもの（ステータス・内見日など）を変える
    public function update(User $user, CustomerCase $case): Response
    {
        return $this->adminOrAssignee($user, $case);
    }

    public function delete(User $user, CustomerCase $case): Response
    {
        return $this->adminOrAssignee($user, $case);
    }

    // 削除した案件を元に戻す
    public function restore(User $user, CustomerCase $case): Response
    {
        return $this->adminOrAssignee($user, $case);
    }

    // 管理者は会社の全部の案件、営業は自分が担当の案件だけ。一覧をしぼる CustomerCase::visibleTo() と同じ決まり
    private function adminOrAssignee(User $user, CustomerCase $case): Response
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
