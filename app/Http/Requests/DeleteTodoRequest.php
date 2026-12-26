<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// やることを消すときの入力チェック。確認のダイアログを開いたときの合い札（CaseVersion::todo）を受けとる
class DeleteTodoRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['version' => ['required', 'string']];
    }
}
