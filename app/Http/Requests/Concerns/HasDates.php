<?php

namespace App\Http\Requests\Concerns;

// 日付の欄（内見日・やることの期限）を受けとる FormRequest の部品
trait HasDates
{
    /** @return list<string> */
    protected function dateRules(): array
    {
        // bail：形がちがったら、残りのチェックはしない。年の範囲は、20026年や 0026年のような打ちまちがいを止めるため
        return ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'];
    }

    /** @return array<string, string> */
    protected function dateMessages(string $field, string $label): array
    {
        return [
            "{$field}.date_format" => "{$label}は、正しい日付を選んでください。",
            "{$field}.after_or_equal" => "{$label}の年を確かめてください。",
            "{$field}.before_or_equal" => "{$label}の年を確かめてください。",
        ];
    }
}
