<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCaseFields;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// お客さんを登録するときの入力チェック。必須なのは、呼び名と担当者だけ
class StoreCustomerCaseRequest extends FormRequest
{
    use HasCaseFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeBudget();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(#[CurrentUser] User $user): array
    {
        return [...$this->basicsRules(), ...$this->assigneeRules($user), ...$this->wishRules()];
    }

    /**
     * 上のチェックのあとに動く。営業は、自分の担当の案件しか見られないので、自分を外して登録させない
     *
     * @return list<callable(Validator): void>
     */
    public function after(#[CurrentUser] User $user): array
    {
        return [
            function (Validator $validator) use ($user): void {
                if ($validator->errors()->hasAny(['assignee_ids', 'assignee_ids.*']) || $user->isAdmin()) {
                    return;
                }

                if (! in_array($user->id, $this->array('assignee_ids'), true)) {
                    $validator->errors()->add('assignee_ids', '自分を担当から外すことはできません。');
                }
            },
        ];
    }
}
