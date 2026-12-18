<?php

namespace App\Enums;

// 連絡の向き
enum MessageDirection: string
{
    case In = 'in';
    case Out = 'out';
    case Note = 'note';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::In => '受信',
            self::Out => '送信',
            self::Note => 'メモ',
        };
    }
}
