<?php

namespace App\Http\Requests;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// お客さんを登録するときの入力チェック。必須なのは、呼び名と担当者だけ
class StoreCustomerCaseRequest extends FormRequest
{
    // 予算は「85,000」や全角の数字でも打てるように、チェックの前に、半角の数字だけにそろえる
    protected function prepareForValidation(): void
    {
        $budget = $this->input('budget');

        if (is_string($budget)) {
            // mb_convert_kana の 'a'：全角の英数字と記号（「，」も）を半角にする。's'：全角の空白を半角にする
            $budget = trim(str_replace(',', '', mb_convert_kana($budget, 'as')));
            // カンマだけだったら空にする。空の文字を null にする Laravel の処理は、ここより先に終わっているので自分でする
            $this->merge(['budget' => $budget === '' ? null : $budget]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(#[CurrentUser] User $user): array
    {
        return [
            'nickname' => ['required', 'string', 'max:50'],
            'referral_source' => ['nullable', 'string', 'max:50'],
            'memo' => ['nullable', 'string', 'max:2000'],

            'assignee_ids' => ['required', 'array'],
            // 同じ会社の、今使える人だけ。bail：1つでもダメなら、その人の残りのチェックはしない。
            // 先に id の形（小文字の ULID）を確かめるのは、DB が大文字や全角の id も同じ人とみなし、distinct（重複のチェック）をすり抜けるため
            'assignee_ids.*' => [
                'bail', 'string', 'ulid', 'lowercase', 'distinct:strict',
                Rule::exists('users', 'id')->where('company_id', $user->company_id)->where('status', UserStatus::Active->value),
            ],
            // in_array：上の担当者の中にいるか
            'primary_assignee_id' => ['required', 'string', 'in_array:assignee_ids.*'],

            'budget' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'area' => ['nullable', 'string', 'max:255'],
            'layout' => ['nullable', 'string', 'max:255'],
            'move_in_timing' => ['nullable', 'string', 'max:255'],
            'must_haves' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * 上のチェックのあとに動く。営業は、自分の担当の案件しか見られないので、自分を外して登録させない
     *
     * @return list<callable(Validator): void>
     */
    public function after(#[CurrentUser] User $user): array
    {
        return [
            function (Validator $validator) use ($user): void {
                if ($validator->errors()->hasAny(['assignee_ids', 'assignee_ids.*']) || $user->isAdmin()) {
                    return;
                }

                if (! in_array($user->id, $this->array('assignee_ids'), true)) {
                    $validator->errors()->add('assignee_ids', '自分を担当から外すことはできません。');
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'assignee_ids.required' => '担当者を1人以上選んでください。',
            'assignee_ids.*.exists' => '選べなくなった人がいたので、担当者から外しました。確かめてから、もう一度登録してください。',
            'budget.integer' => '予算は、85,000 のように数字だけで入れてください。',
            'primary_assignee_id.required' => '主担当を1人選んでください。',
            'primary_assignee_id.in_array' => '主担当は、担当者の中から選んでください。',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nickname' => '呼び名',
            'referral_source' => '紹介元',
            'memo' => 'メモ',
            'assignee_ids' => '担当者',
            'assignee_ids.*' => '担当者',
            'primary_assignee_id' => '主担当',
            'budget' => '予算',
            'area' => 'エリア',
            'layout' => '間取り',
            'move_in_timing' => '入居したい時期',
            'must_haves' => 'ゆずれない条件',
        ];
    }
}
