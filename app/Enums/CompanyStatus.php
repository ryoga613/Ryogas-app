<?php

namespace App\Enums;

// 会社の状態
enum CompanyStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Pending => '承認待ち',
            self::Active => '利用中',
            self::Suspended => '停止',
        };
    }
}
