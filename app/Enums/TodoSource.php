<?php

namespace App\Enums;

// やることがどこから入ったか
enum TodoSource: string
{
    case Manual = 'manual';
    case Auto = 'auto';
    case Form = 'form';
    case Ai = 'ai';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Manual => '手で追加',
            self::Auto => '自動',
            self::Form => '申込みフォーム',
            self::Ai => 'AI の候補',
        };
    }
}
