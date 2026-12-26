<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// やることを完了にする・未完了に戻すときの入力チェック
class SetTodoCompletedRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['completed' => ['required', 'boolean']];
    }
}
