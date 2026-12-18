<?php

namespace App\Enums;

// 重要事項説明書の状態（v1.25 で使う）
enum DisclosureStatus: string
{
    case Draft = 'draft';
    case Final = 'final';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Draft => '下書き',
            self::Final => '確定',
        };
    }
}
