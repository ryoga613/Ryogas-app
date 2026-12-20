<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Rules\NotBlockedEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    // 登録（RegisterCompanyRequest）とそろえて、チェックの前にメールアドレスを小文字にして前後の空白を取る
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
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
