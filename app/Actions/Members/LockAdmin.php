<?php

namespace App\Actions\Members;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * 管理者が会社の設定や社員を変える前に、会社の行をロックして、その人が今も使える管理者かを確かめる。
 *
 * ロックするのが社員の行ではなく会社の行なのは、同じ会社の操作を1つずつ順番に進めるため。
 * 社員の行だけだと、管理者2人が同時にお互いを停止したとき、両方が通って、管理者が1人もいなくなる。
 * ロックはトランザクションが終わるまで続くので、必ず DB::transaction の中で呼ぶ
 */
final class LockAdmin
{
    /**
     * @return Company ロックした会社
     *
     * @throws AuthorizationException 待っている間に、停止されたり、管理者でなくなったりしたとき（403）
     */
    public static function check(User $admin): Company
    {
        $company = Company::query()->lockForUpdate()->findOrFail($admin->company_id);

        // 手元の $admin は、待っている間に古くなっているかもしれないので、DB から読み直す
        $current = User::query()->lockForUpdate()->findOrFail($admin->id);
        $current->setRelation('company', $company);

        if (! $current->canUseApp() || ! $current->isAdmin()) {
            throw new AuthorizationException('この操作は管理者だけができます');
        }

        return $company;
    }
}
