<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCaseFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 案件の基本情報（呼び名・紹介元・メモ）を直すときの入力チェック
class UpdateCaseBasicsRequest extends FormRequest
{
    use HasCaseFields;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [...$this->allPresent($this->basicsRules()), ...$this->versionRules()];
    }
}
