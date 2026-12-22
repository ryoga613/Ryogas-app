<?php

namespace App\Actions\Members;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\MemberApproved;
use App\Support\Audit;
use App\Support\NotifyEach;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、参加を申し込んだ人を承認する。役割（営業か管理者）は、承認の画面で選ぶ
 */
final class ApproveMember
{
    /** @return bool 本人にメールを送れたら true（送れなくても、承認は残る） */
    public function handle(User $admin, User $member, UserRole $role): bool
    {
        $approved = DB::transaction(function () use ($admin, $member, $role): User {
            $locked = LockMember::applicant($admin, $member);

            // 権限にかかわる列は $fillable にないので、1つずつ代入する
            $locked->role = $role;
            $locked->status = UserStatus::Active;
            $locked->approved_at = CarbonImmutable::now();
            $locked->save();

            Audit::record('member.approved', $locked, $admin);

            return $locked;
        });

        // メールは、承認が DB で確定してから送る（途中で失敗したのに、メールだけ届くことがないように）
        return NotifyEach::send(fn (): array => [$approved], new MemberApproved) > 0;
    }
}
