<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use App\Notifications\MemberReported;
use App\Support\Audit;
use App\Support\NotifyEach;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 管理者が、参加を申し込んだ人を「知らない人」として報告する。
 * 申請は却下になり、そのメールアドレスは、開発者が解除するまで、どの会社にも登録・参加できなくなる
 */
final class ReportMember
{
    public function handle(User $admin, User $member): void
    {
        $reported = DB::transaction(function () use ($admin, $member): User {
            $locked = LockMember::applicant($admin, $member);

            $locked->status = UserStatus::Reported;
            $locked->reported_at = CarbonImmutable::now();
            $locked->reported_by = $admin->id;
            $locked->save();

            BlockedEmail::query()->firstOrCreate(
                ['email' => $locked->email],
                ['reported_company_id' => $locked->company_id, 'reported_by' => $admin->id],
            );

            Audit::record('member.reported', $locked, $admin);

            return $locked;
        });

        // 送れなくても、報告は残り、開発者用画面の「止めたメールアドレス」に出る
        NotifyEach::send(
            fn () => User::query()->where('is_developer', true)->where('status', UserStatus::Active)->get(),
            new MemberReported($reported, Company::query()->findOrFail($reported->company_id)),
        );
    }
}
