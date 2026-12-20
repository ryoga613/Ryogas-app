<?php

namespace App\Support;

use App\Models\Company;

/**
 * 会社コード（社員が会社に参加するときに入れるコード）。形は「K7P2-QX9M」のような4文字-4文字
 */
final class JoinCode
{
    // 見まちがえやすい I・O・0・1 を除いた32文字
    private const CHARACTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    // ほかの会社と重ならないコードを作る。重なったら作り直す
    public static function generate(): string
    {
        do {
            $code = self::randomPart().'-'.self::randomPart();
        } while (Company::query()->where('join_code', $code)->exists());

        return $code;
    }

    // 入力されたコードを、比べられる形にする（大文字にして、前後の空白を取る）
    public static function normalize(string $input): string
    {
        return strtoupper(trim($input));
    }

    private static function randomPart(): string
    {
        $part = '';
        for ($i = 0; $i < 4; $i++) {
            // random_int は推測されにくい乱数（会社コードは、知らない人に当てられると困るため）
            $part .= self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)];
        }

        return $part;
    }
}
