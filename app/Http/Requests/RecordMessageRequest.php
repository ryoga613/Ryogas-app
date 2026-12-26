<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasMessageFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 連絡の記録をつけるときの入力チェック。kind は、contact（連絡あり）・replied（返信した）・memo（メモ）
class RecordMessageRequest extends FormRequest
{
    use HasMessageFields;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'in:contact,replied,memo'],
            ...match ($this->input('kind')) {
                'contact' => ['body' => ['nullable', ...$this->bodyRules()]],
                'memo' => $this->messageRules(),
                default => [],
            },
        ];
    }
}
