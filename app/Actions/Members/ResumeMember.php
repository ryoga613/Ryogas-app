<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、停止中の社員を、また使えるようにする。役割と、はじめに承認した日時（approved_at）は変えない
 */
final class ResumeMember
{
    public function handle(User $admin, User $member): void
    {
        DB::transaction(function () use ($admin, $member): void {
            $locked = LockMember::in(UserStatus::Suspended, $admin, $member);
            $locked->status = UserStatus::Active;
            $locked->save();

            Audit::record('member.resumed', $locked, $admin);
        });
    }
}
