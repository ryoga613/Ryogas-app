<?php

namespace App\Enums;

// 初期費用の見積もりの種類
enum EstimateType: string
{
    case Estimate = 'estimate';
    case Final = 'final';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Estimate => '概算',
            self::Final => '確定',
        };
    }
}
