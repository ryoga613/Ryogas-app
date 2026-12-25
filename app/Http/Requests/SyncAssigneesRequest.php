<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCaseFields;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// 担当者を替えるときの入力チェック。登録のときとちがい、営業も自分を外せる（ほかの人に引き継ぐため）
class SyncAssigneesRequest extends FormRequest
{
    // messages() は下で書き直すので、部品のほうは caseMessages という名前で使う
    use HasCaseFields {
        messages as caseMessages;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(#[CurrentUser] User $user): array
    {
        return [...$this->assigneeRules($user), ...$this->versionRules()];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->caseMessages(),
            'assignee_ids.*.exists' => '選べなくなった人がいたので、担当者から外しました。確かめてから、もう一度保存してください。',
        ];
    }
}
