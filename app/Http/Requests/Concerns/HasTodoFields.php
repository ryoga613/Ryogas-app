<?php

namespace App\Http\Requests\Concerns;

// やることの入力チェックの部品。足すときと直すときで、同じ決まりを使う
trait HasTodoFields
{
    use HasDates;

    /** @return array<string, list<string>> */
    protected function todoRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            // present：項目そのものがないのを「期限なしにする」と受けとらないように、空でも必ず送ってもらう
            'due_date' => ['present', ...$this->dateRules()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->dateMessages('due_date', '期限');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => '内容', 'due_date' => '期限'];
    }
}
