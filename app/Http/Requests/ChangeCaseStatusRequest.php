<?php

namespace App\Http\Requests;

use App\Enums\CaseStatus;
use App\Http\Requests\Concerns\HasViewingDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// ステータスを変えるときの入力チェック
class ChangeCaseStatusRequest extends FormRequest
{
    use HasViewingDate;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // 申込み・審査・契約は、申込みの操作に合わせてアプリが変えるので、手では選ばせない
            'to' => ['required', Rule::enum(CaseStatus::class)->only(CaseStatus::manualTargets())],
            'note' => ['nullable', 'string', 'max:255'],
            // exclude_unless：「内見」に進めるときだけ受けとり、ほかのときは送られてきても捨てる
            'viewing_date' => ['exclude_unless:to,'.CaseStatus::Viewing->value, ...$this->viewingDateRules()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['to' => 'ステータス', 'note' => '理由', 'viewing_date' => '内見日'];
    }
}
