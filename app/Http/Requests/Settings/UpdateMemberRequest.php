<?php

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

// 社員の役割・宅建士の番号を変えるときの入力チェック。画面からは、変える項目だけが送られてくる
class UpdateMemberRequest extends FormRequest
{
    // 番号だけなら自分も変えられる（ルートの can:update）。役割も送られてきたら、自分ではないことも確かめる
    public function authorize(): Response
    {
        return $this->has('role') ? Gate::inspect('manage', $this->route('user')) : Response::allow();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', 'required', Rule::enum(UserRole::class)],
            'takken_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            // 画面を開いたときの番号。まだなかったときは空で届くので、present（空でもよいが、項目は必ずある）で確かめる
            'takken_number_seen' => ['present_with:takken_number', 'nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['role' => '役割', 'takken_number' => '宅建士の登録番号'];
    }
}
