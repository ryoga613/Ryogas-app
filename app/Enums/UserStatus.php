<?php

namespace App\Enums;

// 社員の状態
enum UserStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Rejected = 'rejected';
    case Reported = 'reported';
    case Suspended = 'suspended';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Pending => '承認待ち',
            self::Active => '利用中',
            self::Rejected => '却下',
            self::Reported => '報告済み',
            self::Suspended => '停止',
        };
    }
}
