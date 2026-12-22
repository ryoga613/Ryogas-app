<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、利用中の社員を停止する（辞めた人も、消さずに停止にする）。
 * その人は、次に画面を開いたときにログアウトする（EnsureUserCanUseApp）
 */
final class SuspendMember
{
    public function handle(User $admin, User $member): void
    {
        DB::transaction(function () use ($admin, $member): void {
            $locked = LockMember::in(UserStatus::Active, $admin, $member);
            $locked->status = UserStatus::Suspended;
            $locked->save();

            Audit::record('member.suspended', $locked, $admin);
        });
    }
}
