<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 開発者が、止めたメールアドレスを解除する。
 *
 * 報告された人の行（users）も消す。残すと、登録のときに「すでに登録されています」で止まり、
 * 解除しても登録し直せないため。報告されるのは承認前の人だけなので、案件などのデータは持っていない
 */
final class UnblockEmail
{
    public function handle(BlockedEmail $blockedEmail, User $developer): void
    {
        DB::transaction(function () use ($blockedEmail, $developer): void {
            // 同時に2回押されたとき、2回目はここで null になり、何もしない（記録も1回だけ）
            $locked = BlockedEmail::query()->lockForUpdate()->find($blockedEmail->id);
            if ($locked === null) {
                return;
            }

            Audit::record('blocked_email.unblocked', $locked, $developer);
            $locked->delete();

            // 「報告された」状態の人だけを消す（使っている人を、まちがって消さないため）
            $reported = User::query()
                ->where('email', $locked->email)
                ->where('status', UserStatus::Reported)
                ->first();
            if ($reported !== null) {
                Audit::record('member.deleted', $reported, $developer);
                $reported->delete();
            }
        });
    }
}
