<?php

namespace App\Enums;

// 連絡の相手
enum Counterpart: string
{
    case Customer = 'customer';
    case ManagementCompany = 'management_company';
    case Landlord = 'landlord';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Customer => 'お客さん',
            self::ManagementCompany => '管理会社',
            self::Landlord => '大家さん',
        };
    }
}
