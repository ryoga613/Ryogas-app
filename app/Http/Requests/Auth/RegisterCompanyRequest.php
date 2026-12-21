<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
use App\Rules\NotBlockedEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// 会社を登録するときの入力チェック
class RegisterCompanyRequest extends FormRequest
{
    // チェックの前に、メールアドレスを小文字にして前後の空白を取る
    use NormalizesEmail;

    // 登録する人はまだログインしていないので、だれでも送れる（ログイン中の人は guest ミドルウェアで止める）
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            // 免許番号の書き方は決めない（都道府県知事・国土交通大臣で形が違うため）
            'license_number' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class), new NotBlockedEmail],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'company_name' => '会社名',
            'license_number' => '宅建業の免許番号',
            'name' => 'あなたの名前',
            'email' => 'メールアドレス',
            'password' => 'パスワード',
        ];
    }
}
