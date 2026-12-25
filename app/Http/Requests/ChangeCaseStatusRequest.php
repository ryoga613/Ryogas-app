<?php

namespace App\Http\Requests;

use App\Enums\CaseStatus;
use App\Http\Requests\Concerns\HasViewingDate;
use Carbon\CarbonImmutable;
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
            // 画面を開いたときのステータス。開いたあとに、ほかの人が変えていないかを確かめる（申込みなど、手で選べないものも届く）
            'status_seen' => ['required', Rule::enum(CaseStatus::class)],
            'note' => ['nullable', 'string', 'max:255'],
            // exclude_unless：「内見」に進めるときだけ受けとり、ほかのときは送られてきても捨てる
            // present：空でもよいが、項目そのものがないときはエラー
            'viewing_date' => ['exclude_unless:to,'.CaseStatus::Viewing->value, 'present', ...$this->viewingDateRules()],
            // 画面を開いたときの内見日（空なら空のまま送る）。開いたあとに、ほかの人が変えていないかを確かめる
            'viewing_date_seen' => ['exclude_unless:to,'.CaseStatus::Viewing->value, 'present', ...$this->viewingDateRules()],
        ];
    }

    // 画面を開いたときの内見日。空だったら null
    public function viewingDateSeen(): ?CarbonImmutable
    {
        return $this->validatedDate('viewing_date_seen');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'to' => 'ステータス', 'status_seen' => '画面を開いたときのステータス', 'note' => '理由',
            'viewing_date' => '内見日', 'viewing_date_seen' => '画面を開いたときの内見日',
        ];
    }
}
