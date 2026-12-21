<?php

namespace App\Listeners;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\MemberJoinRequested;
use App\Support\NotifyEach;
use Illuminate\Auth\Events\Verified;

/**
 * 会社コードで参加した社員がメール認証を済ませたら、その会社の管理者に「参加の申請」を知らせる。
 *
 * 参加した直後ではなく、メール認証のあとに送る。参加の時点では、入れたメールアドレスが本人のものか
 * わからないため。他人のアドレスで申請されても、その人はメールのリンクを押せないので、管理者には届かない。
 * Laravel は app/Listeners にあるクラスを、handle() の引数の型（Verified）を見て自動でつなぐ
 */
final class NotifyAdminsOfJoinRequest
{
    public function handle(Verified $event): void
    {
        $member = $event->user;

        // 承認待ちの社員だけ。会社を登録した社長（active な管理者）や開発者には、参加の申請はない
        if (! $member instanceof User || $member->status !== UserStatus::Pending || $member->company_id === null) {
            return;
        }

        // その会社の、使える（active な）管理者に1人ずつ送る。
        // 会社が止められていたら、管理者は承認できないので送らない（whereHas で会社の状態も見る）
        NotifyEach::send(
            User::query()
                ->where('company_id', $member->company_id)
                ->where('role', UserRole::Admin)
                ->where('status', UserStatus::Active)
                ->whereHas('company', fn ($query) => $query->where('status', CompanyStatus::Active))
                ->get(),
            new MemberJoinRequested($member),
        );
    }
}
