<?php

namespace App\Support;

use App\Models\CaseAssignee;
use App\Models\CustomerCase;
use App\Models\Todo;

/**
 * 案件の「合い札」。今の内容から作る短い文字で、内容が変わると、合い札も変わる。
 * 画面を開いたときに渡し、保存のときに返してもらう。今の合い札とちがえば、開いたあとにほかの人が変えたとわかる。
 * 直す欄ごとに分けるのは、希望条件が変わっただけで、メモの保存まで止めないため
 */
final class CaseVersion
{
    public static function basics(CustomerCase $case): string
    {
        return self::hash([$case->nickname, $case->referral_source, $case->memo]);
    }

    // 希望条件は変えるたびに行が増えるので、いちばん新しい行の id だけでわかる
    public static function wish(CustomerCase $case): string
    {
        return self::hash([$case->currentWish()->first()?->id]);
    }

    public static function assignees(CustomerCase $case): string
    {
        return self::hash(self::assigneeMap($case));
    }

    /** @return array<string, bool> 担当者の id => 主担当か。比べられるように id の順に並べる */
    public static function assigneeMap(CustomerCase $case): array
    {
        return CaseAssignee::query()->where('customer_case_id', $case->id)
            ->orderBy('user_id')->get()
            ->mapWithKeys(fn (CaseAssignee $assignee): array => [$assignee->user_id => $assignee->is_primary])
            ->all();
    }

    // 完了にしたかどうかも入れる。ほかの人が終えたやることを、知らずに直さないように
    public static function todo(Todo $todo): string
    {
        return self::hash([$todo->title, $todo->due_date?->toDateString(), $todo->completed_at !== null]);
    }

    /** @param  array<mixed>  $values */
    private static function hash(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
