<?php

namespace App\Enums;

// 社員の権限。開発者は null
enum UserRole: string
{
    case Admin = 'admin';
    case Sales = 'sales';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Admin => '管理者',
            self::Sales => '営業',
        };
    }
}
