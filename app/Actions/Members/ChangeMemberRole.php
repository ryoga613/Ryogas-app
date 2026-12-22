<?php

namespace App\Actions\Members;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、利用中の社員の役割（営業・管理者）を変える
 */
final class ChangeMemberRole
{
    public function handle(User $admin, User $member, UserRole $role): void
    {
        DB::transaction(function () use ($admin, $member, $role): void {
            $locked = LockMember::in(UserStatus::Active, $admin, $member);
            $locked->role = $role;
            $locked->save();

            Audit::record('member.role_changed', $locked, $admin);
        });
    }
}
