<?php

namespace App\Http\Requests\Concerns;

use Carbon\CarbonImmutable;

// 内見日を受けとる FormRequest の部品（ステータスを変えるときと、内見日だけを変えるとき）
trait HasViewingDate
{
    use HasDates;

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

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->dateMessages('viewing_date', '内見日');
    }
}
