<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Exceptions\TakkenNumberChangedException;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、利用中の社員（自分もふくむ）の宅建士の登録番号を変える。null なら番号を消す
 */
final class ChangeTakkenNumber
{
    /**
     * @param  string|null  $seen  画面を開いたときの番号
     *
     * @throws TakkenNumberChangedException 画面を開いたあとに、ほかの管理者が番号を変えていた
     */
    public function handle(User $admin, User $member, ?string $takkenNumber, ?string $seen): void
    {
        DB::transaction(function () use ($admin, $member, $takkenNumber, $seen): void {
            $locked = LockMember::in(UserStatus::Active, $admin, $member);

            // 入れたい番号がもう入っているなら、食いちがいはない（2回押したときなど）。変わらないので、記録もしない
            if ($locked->takken_number === $takkenNumber) {
                return;
            }
            if ($locked->takken_number !== $seen) {
                throw new TakkenNumberChangedException;
            }

            $locked->update(['takken_number' => $takkenNumber]);

            Audit::record('member.takken_number_changed', $locked, $admin);
        });
    }
}
