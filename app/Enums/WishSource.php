<?php

namespace App\Enums;

// 希望条件をだれが入れたか
enum WishSource: string
{
    case Manual = 'manual';
    case Form = 'form';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Manual => '担当者が入力',
            self::Form => 'お客さんのフォーム',
        };
    }
}
