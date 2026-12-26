<?php

namespace App\Http\Requests\Concerns;

use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use Illuminate\Validation\Rule;

// 連絡の記録（メモ）の入力チェックの部品。書くときと直すときで、同じ決まりを使う
trait HasMessageFields
{
    /** @return array<string, list<mixed>> */
    protected function messageRules(): array
    {
        return [
            'counterpart' => ['required', Rule::enum(Counterpart::class)],
            'direction' => ['required', Rule::enum(MessageDirection::class)],
            'channel' => ['required', Rule::enum(MessageChannel::class)->only(MessageChannel::handwritten())],
            'occurred_at' => [
                'bail', 'required', 'string', 'date_format:Y-m-d\TH:i', 'after_or_equal:2000-01-01T00:00',
                // スマホの時計が少し進んでいると、はじめに入る「今」が未来になる。それで記録できなくならないように、5分だけ許す
                'before_or_equal:'.now()->addMinutes(5)->format('Y-m-d\TH:i'),
            ],
            'body' => ['required', ...$this->bodyRules()],
        ];
    }

    /** @return list<string> 長い LINE の文面も貼れる長さ */
    protected function bodyRules(): array
    {
        return ['string', 'max:5000'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'occurred_at.date_format' => '日時は、正しい日時を選んでください。',
            'occurred_at.after_or_equal' => '日時の年を確かめてください。',
            'occurred_at.before_or_equal' => '日時に、これから先の日時は選べません。',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['counterpart' => '相手', 'direction' => '向き', 'channel' => '経路', 'occurred_at' => '日時', 'body' => '内容'];
    }
}
