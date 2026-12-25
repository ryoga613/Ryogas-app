<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
use App\Rules\NotBlockedEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    // 登録・参加とそろえて、チェックの前にメールアドレスを小文字にして前後の空白を取る
    use NormalizesEmail;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            // sometimes：届いたときだけ確かめる。画面は、メールアドレスを変えたときだけ送ってくる
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
                // 止めたメールアドレスは、登録だけでなく、あとからの変更でも入れられないようにする
                new NotBlockedEmail,
            ],
        ];
    }
}
