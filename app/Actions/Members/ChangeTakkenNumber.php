<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、利用中の社員（自分もふくむ）の宅建士の登録番号を変える。null なら番号を消す
 */
final class ChangeTakkenNumber
{
    public function handle(User $admin, User $member, ?string $takkenNumber): void
    {
        DB::transaction(function () use ($admin, $member, $takkenNumber): void {
            $locked = LockMember::in(UserStatus::Active, $admin, $member);
            $locked->update(['takken_number' => $takkenNumber]);

            Audit::record('member.takken_number_changed', $locked, $admin);
        });
    }
}
