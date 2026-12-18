<?php

namespace App\Enums;

// 日割りの割り方
enum ProrationMethod: string
{
    case DaysInMonth = 'days_in_month';
    case Fixed30 = 'fixed_30';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::DaysInMonth => 'その月の日数',
            self::Fixed30 => '30日',
        };
    }
}
