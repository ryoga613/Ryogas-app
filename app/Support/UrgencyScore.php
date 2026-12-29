<?php

namespace App\Support;

use App\Enums\CaseStatus;
use App\Enums\UserStatus;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * 案件の「急ぎ順」の点数と、画面に出す印を決める（決まりは docs/detailed-design.md の6章）。
 * 点数は、当てはまる条件の分を全部足す。並びを調整したいときは、下の数字だけを変える。
 *
 * 案件の openTodos と assignees は、with() で先に読み込んでおく（1件ずつ DB に聞くと遅くなるため）。
 * 「今」は引数でもらう。計算の途中で日付が変わっても、全部の案件を同じ時刻で比べられるように
 */
final class UrgencyScore
{
    // 期限が過ぎたやることがある
    private const OVERDUE = 50;

    // 「連絡あり」の印がある
    private const NEW_CONTACT = 40;

    // 今日が期限のやることがある
    private const DUE_TODAY = 30;

    // 申込み・審査・契約の段階にいる
    private const ACTIVE_STAGE = 20;

    // 明日が期限のやることがある
    private const DUE_TOMORROW = 10;

    // 最後の対応から、STALE_DAYS 日以上たっている
    private const STALE = 10;

    private const STALE_DAYS = 3;

    public static function for(CustomerCase $case, CarbonImmutable $now): int
    {
        return (self::isOverdue($case, $now) ? self::OVERDUE : 0)
            + ($case->has_new_contact ? self::NEW_CONTACT : 0)
            + (self::isDueOn($case, $now) ? self::DUE_TODAY : 0)
            + ($case->status->isActiveStage() ? self::ACTIVE_STAGE : 0)
            + (self::isDueOn($case, $now->addDay()) ? self::DUE_TOMORROW : 0)
            + (self::isStale($case, $now) ? self::STALE : 0);
    }

    /**
     * 画面に出す印。no_assignee（今使える担当者がいない）は、点数には入れない
     *
     * @return list<string>
     */
    public static function reasons(CustomerCase $case, CarbonImmutable $now): array
    {
        // array_filter は、値が true のものだけを残す。残ったキー（印の名前）を返す
        return array_keys(array_filter([
            'overdue' => self::isOverdue($case, $now),
            'new_contact' => $case->has_new_contact,
            'due_today' => self::isDueOn($case, $now),
            'stale' => self::isStale($case, $now),
            'no_assignee' => $case->assignees->doesntContain(fn (User $user): bool => $user->status === UserStatus::Active),
        ]));
    }

    // 最後の対応からたった日数。24時間で1日と数え、端数は切り捨てる
    public static function idleDays(CustomerCase $case, CarbonImmutable $now): int
    {
        return (int) $case->last_action_at->diffInDays($now);
    }

    private static function isStale(CustomerCase $case, CarbonImmutable $now): bool
    {
        // 入居済みは部屋さがしが終わっていて、動きがないのがふつうなので、数えない
        return $case->status !== CaseStatus::MovedIn && self::idleDays($case, $now) >= self::STALE_DAYS;
    }

    // 期限は日付だけなので、時刻をつけずに「年-月-日」の文字で比べる（夜の11時半でも、今日が期限なら期限切れにしない）
    private static function isOverdue(CustomerCase $case, CarbonImmutable $now): bool
    {
        return $case->openTodos->contains(
            fn (Todo $todo): bool => $todo->due_date !== null && $todo->due_date->toDateString() < $now->toDateString(),
        );
    }

    private static function isDueOn(CustomerCase $case, CarbonImmutable $day): bool
    {
        return $case->openTodos->contains(
            fn (Todo $todo): bool => $todo->due_date?->toDateString() === $day->toDateString(),
        );
    }
}
