<?php

namespace App\Enums;

use InvalidArgumentException;
use RoundingMode;

// 金額の端数の処理（会社設定の計算ルール）
enum Rounding: string
{
    case Floor = 'floor';
    case Round = 'round';
    case Ceil = 'ceil';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Floor => '切り捨て',
            self::Round => '四捨五入',
            self::Ceil => '切り上げ',
        };
    }

    /**
     * 小数の金額を、円（整数）にする。
     * お金の計算で1円ずれないよう、float は使わず bcmath（小数を文字のまま正確に計算する）を使う。
     * マイナス（値引き）は、切り捨て＝小さいほうへ、四捨五入＝0 から遠いほうへ、切り上げ＝大きいほうへ。
     *
     * @param  string|int  $value  例：'42666.5'、'-10.5'、80000
     */
    public function apply(string|int $value): int
    {
        $value = (string) $value;
        // bcmath が読める「-123.45」の形だけを通す（'abc'・'1e3'・'1.0E+20' などは止める）。
        // 終わりは $ でなく \z にする。$ は最後の改行の手前にもマッチして '100\n' を通してしまうため
        if (preg_match('/^-?\d+(\.\d+)?\z/', $value) !== 1) {
            throw new InvalidArgumentException("金額として読めません：{$value}");
        }

        // bcfloor・bcceil・bcround は PHP 8.4 から使える
        $yen = match ($this) {
            self::Floor => bcfloor($value), // 小さいほうへ（-10.5 → -11）
            self::Ceil => bcceil($value),   // 大きいほうへ（-10.5 → -10）
            self::Round => bcround($value, 0, RoundingMode::HalfAwayFromZero), // 0 から遠いほうへ（-10.5 → -11）
        };

        return self::toInt($yen);
    }

    // 整数の文字列を int にする。(int) は int の範囲を超えると黙って上限値にするので、先に範囲を調べる
    private static function toInt(string $integer): int
    {
        if (bccomp($integer, (string) PHP_INT_MAX, 0) > 0 || bccomp($integer, (string) PHP_INT_MIN, 0) < 0) {
            throw new InvalidArgumentException("金額が大きすぎます：{$integer}");
        }

        return (int) $integer;
    }
}
