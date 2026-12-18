<?php

namespace App\Enums;

// 管理会社が申込みを受けつける方法
enum ApplyMethod: string
{
    case Web = 'web';
    case Email = 'email';
    case Fax = 'fax';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Email => 'メール',
            self::Fax => 'FAX',
        };
    }
}
