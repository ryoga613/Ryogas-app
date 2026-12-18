<?php

namespace App\Enums;

// 保証料を何にかけるか
enum GuaranteeBase: string
{
    case Rent = 'rent';
    case RentAndCommonFee = 'rent_and_common_fee';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Rent => '家賃',
            self::RentAndCommonFee => '家賃＋共益費',
        };
    }
}
