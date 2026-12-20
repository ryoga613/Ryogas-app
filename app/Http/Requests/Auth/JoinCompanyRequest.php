<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Rules\NotBlockedEmail;
use App\Support\JoinCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// 会社コードで参加するときの入力チェック。会社コードが本物かどうかは JoinCompany で確かめる
class JoinCompanyRequest extends FormRequest
{
    // 参加する人はまだログインしていないので、だれでも送れる（ログイン中の人は guest ミドルウェアで止める）
    public function authorize(): bool
    {
        return true;
    }

    // チェックの前に、メールアドレスは小文字にし、会社コードは比べられる形（大文字・前後の空白なし）にする
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('join_code'))) {
            $this->merge(['join_code' => JoinCode::normalize($this->input('join_code'))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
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
