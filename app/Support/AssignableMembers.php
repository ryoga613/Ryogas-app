<?php

namespace App\Support;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 担当者に選べる人（同じ会社の、今使える人）。お客さんの登録と案件詳細で、同じものを出す。
 * 入力チェックの決まり（HasCaseFields::assigneeRules）と、そろえておく
 */
final class AssignableMembers
{
    /** @return Collection<int, array{id: string, name: string}> 自分が一番上 */
    public static function for(User $user): Collection
    {
        return User::query()
            ->where('company_id', $user->company_id)
            ->where('status', UserStatus::Active)
            ->oldest('id')
            ->get(['id', 'name'])
            ->sortByDesc(fn (User $member): bool => $member->is($user))
            ->map(fn (User $member): array => ['id' => $member->id, 'name' => $member->name])
            ->values();
    }
}
