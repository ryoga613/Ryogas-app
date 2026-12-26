<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasMessageFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 連絡の記録を直すときの入力チェック
class UpdateMessageRequest extends FormRequest
{
    use HasMessageFields;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return $this->messageRules();
    }
}
