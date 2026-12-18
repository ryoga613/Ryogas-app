<?php

namespace App\Enums;

// 連絡の経路
enum MessageChannel: string
{
    case Line = 'line';
    case Phone = 'phone';
    case Email = 'email';
    case Form = 'form';
    case Memo = 'memo';
    case App = 'app';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Line => 'LINE',
            self::Phone => '電話',
            self::Email => 'メール',
            self::Form => '申込みフォーム',
            self::Memo => 'メモ',
            self::App => 'アプリ',
        };
    }
}
