<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCaseFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 希望条件を変えるときの入力チェック。どの項目も空にできる
class AddCustomerWishRequest extends FormRequest
{
    use HasCaseFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeBudget();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [...$this->allPresent($this->wishRules()), ...$this->versionRules()];
    }
}
