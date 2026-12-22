<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * 社員を操作してよいか（会社設定の社員タブ）。routes/web.php の ->can(...) から呼ばれる。
 * ほかの会社の人は 404（いるかどうかも教えない）、同じ会社で権限がなければ 403
 */
class UserPolicy
{
    // 社員の画面を開く
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    // 承認・報告・停止・再開・役割の変更。自分にはできない（管理者が1人もいなくなるのを防ぐため）
    public function manage(User $admin, User $member): Response
    {
        $response = $this->update($admin, $member);

        if ($response->allowed() && $admin->is($member)) {
            return Response::deny('自分自身には、この操作はできません');
        }

        return $response;
    }

    // 宅建士の登録番号を入れる。権限にはかかわらないので、自分の番号も入れられる
    public function update(User $admin, User $member): Response
    {
        // company_id が null の人（開発者）どうしを「同じ会社」と見ないよう、null も止める
        if ($admin->company_id === null || $admin->company_id !== $member->company_id) {
            return Response::denyAsNotFound();
        }

        return $admin->isAdmin() ? Response::allow() : Response::deny('この操作は管理者だけができます');
    }
}
