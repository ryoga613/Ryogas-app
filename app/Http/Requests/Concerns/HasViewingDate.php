<?php

namespace App\Http\Requests\Concerns;

use Carbon\CarbonImmutable;

// 内見日を受けとる FormRequest の部品（ステータスを変えるときと、内見日だけを変えるとき）
trait HasViewingDate
{
    // チェックを通った内見日。空なら null
    public function viewingDate(): ?CarbonImmutable
    {
        return $this->validatedDate('viewing_date');
    }

    // 画面を開いたときの内見日。空だったら null
    public function viewingDateSeen(): ?CarbonImmutable
    {
        return $this->validatedDate('viewing_date_seen');
    }

    protected function validatedDate(string $key): ?CarbonImmutable
    {
        $date = $this->validated($key);

        return $date === null ? null : CarbonImmutable::parse($date);
    }

    /** @return list<string> */
    protected function viewingDateRules(): array
    {
        // bail：形がちがったら、残りのチェックはしない。年の範囲は、20026年や 0026年のような打ちまちがいを止めるため
        return ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'viewing_date.date_format' => '内見日は、正しい日付を選んでください。',
            'viewing_date.after_or_equal' => '内見日の年を確かめてください。',
            'viewing_date.before_or_equal' => '内見日の年を確かめてください。',
        ];
    }
}
