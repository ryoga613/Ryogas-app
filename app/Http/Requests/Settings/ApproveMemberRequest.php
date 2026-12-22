<?php

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// 社員を承認するときの入力チェック（だれが承認してよいかは、ルートの can:manage で確かめる）
class ApproveMemberRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['role' => ['sometimes', 'required', Rule::enum(UserRole::class)]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['role' => '役割'];
    }

    // 送られなければ営業にする（強い権限の「管理者」を、うっかり渡さないように）
    public function role(): UserRole
    {
        return $this->enum('role', UserRole::class) ?? UserRole::Sales;
    }
}
