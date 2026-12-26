<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasTodoFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// やることを足すときの入力チェック
class AddTodoRequest extends FormRequest
{
    use HasTodoFields;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return $this->todoRules();
    }
}
