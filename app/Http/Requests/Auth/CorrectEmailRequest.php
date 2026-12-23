<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
use App\Rules\NotBlockedEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// 確認メールの画面で、メールアドレスを直すときの入力チェック
class CorrectEmailRequest extends FormRequest
{
    use NormalizesEmail;

    // 停止中などの人は、ログインの印が残っていても直せない（承認待ちの人は直せる）
    public function authorize(): bool
    {
        return $this->user()->canLogIn();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
                new NotBlockedEmail,
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'メールアドレス'];
    }
}
