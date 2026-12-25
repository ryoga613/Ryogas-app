<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * 画面に出す日付の形をそろえる（画面モックの1章）。「12/15（月）」。年がちがうときだけ「2027/4/15」
 */
final class DisplayDate
{
    /** @return ($date is null ? null : string) */
    public static function date(?CarbonInterface $date): ?string
    {
        // isoFormat の ddd は、日本語だと「月」「火」になる
        return $date?->isoFormat($date->isCurrentYear() ? 'M/D（ddd）' : 'YYYY/M/D');
    }

    // 「12/15（月）18:20」「2027/4/15 9:05」
    public static function dateTime(CarbonInterface $date): string
    {
        return self::date($date).($date->isCurrentYear() ? '' : ' ').$date->format('G:i');
    }
}
