<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
use App\Rules\NotBlockedEmail;
use App\Support\JoinCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// 会社コードで参加するときの入力チェック
class JoinCompanyRequest extends FormRequest
{
    use NormalizesEmail;

    // 参加する人はまだログインしていないので、だれでも送れる（ログイン中の人は guest ミドルウェアで止める）
    public function authorize(): bool
    {
        return true;
    }

    // チェックの前に、メールアドレスと会社コードを、比べられる形にする
    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();

        if (is_string($this->input('join_code'))) {
            $this->merge(['join_code' => JoinCode::normalize($this->input('join_code'))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // その会社コードの会社があるかは、保存の直前に JoinCompany で探す（チェックから保存までのすきまをなくすため）
            'join_code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class), new NotBlockedEmail],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'join_code' => '会社コード',
            'name' => 'あなたの名前',
            'email' => 'メールアドレス',
            'password' => 'パスワード',
        ];
    }
}
