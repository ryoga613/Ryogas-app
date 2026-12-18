<?php

namespace App\Enums;

use InvalidArgumentException;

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
        // is_numeric は '1e3'・' 100'・'.5' も通すが、bcmath はそれらを読めずに ValueError になる。
        // bcmath が読める「-123.45」の形だけを通す（float から来た '1.0E+20' もここで止まる）
        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
            throw new InvalidArgumentException("金額として読めません：{$value}");
        }

        // bcadd で小数点以下 0 桁にすると、0 に近いほうへ切れる（10.5 → 10、-10.5 → -10）
        $truncated = bcadd($value, '0', 0);
        if (bccomp($value, $truncated, 20) === 0) {
            return (int) $truncated; // 端数がない
        }

        $isNegative = bccomp($value, '0', 20) < 0;

        return (int) match ($this) {
            self::Floor => $isNegative ? bcsub($truncated, '1', 0) : $truncated,
            self::Ceil => $isNegative ? $truncated : bcadd($truncated, '1', 0),
            // 0.5 を 0 から遠いほうへ足してから切る（10.5 → 11.0 → 11、-10.5 → -11.0 → -11）
            self::Round => bcadd($value, $isNegative ? '-0.5' : '0.5', 0),
        };
    }
}
