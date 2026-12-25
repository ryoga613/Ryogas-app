<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCaseFields;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
}
