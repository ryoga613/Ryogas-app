<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasViewingDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 内見日だけを変えるときの入力チェック。空にもできる
class SetViewingDateRequest extends FormRequest
{
    use HasViewingDate;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        // present：項目そのものがないときはエラー（「空にする」と受けとって、内見日を消してしまわないように）
        return [
            'viewing_date' => ['present', ...$this->viewingDateRules()],
            // 画面を開いたときの内見日（空なら空のまま送る）。開いたあとに、ほかの人が変えていないかを確かめる
            'viewing_date_seen' => ['present', ...$this->viewingDateRules()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['viewing_date' => '内見日', 'viewing_date_seen' => '画面を開いたときの内見日'];
    }
}
