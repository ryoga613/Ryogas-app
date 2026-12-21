<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\MemberJoinRequested;
use App\Support\NotifyEach;

/**
 * 承認待ちの社員の「参加の申請」を、その会社の管理者に知らせる。
 *
 * 呼ぶのは2か所：メール認証が済んだとき（VerifyEmailController）と、
 * 「承認を待っています」の画面の「管理者にもう一度知らせる」（ResendJoinRequestController）。
 * 参加した直後には送らない。入れたメールアドレスが本人のものか、まだわからないため
 * （他人のアドレスで申請されても、その人はメールのリンクを押せないので、管理者には届かない）。
 *
 * 送れたかどうかは DB に残さず、その場で返す。送れなかったら、画面に出して、本人が送り直せるようにする
 */
final class SendJoinRequest
{
    /** @return bool 管理者の1人にでも届いたら true */
    public function handle(User $member): bool
    {
        // その会社の、使える（active な）管理者に1人ずつ送る。
        // 会社が止められていたら、管理者は承認できないので送らない（whereHas で会社の状態も見る）
        $sent = NotifyEach::send(
            fn () => User::query()
                ->where('company_id', $member->company_id)
                ->where('role', UserRole::Admin)
                ->where('status', UserStatus::Active)
                ->whereHas('company', fn ($query) => $query->where('status', CompanyStatus::Active))
                ->get(),
            new MemberJoinRequested($member),
        );

        return $sent > 0;
    }
}
