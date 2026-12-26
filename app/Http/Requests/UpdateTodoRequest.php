<?php

namespace App\Http\Requests;

use App\Enums\TodoSource;
use App\Http\Requests\Concerns\HasTodoFields;
use App\Models\Todo;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// やることを直すときの入力チェック
class UpdateTodoRequest extends FormRequest
{
    use HasTodoFields;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(#[RouteParameter('todo')] Todo $todo): array
    {
        $rules = [...$this->todoRules(), 'version' => ['required', 'string']];

        // 自動のやることの内容は、同じものがもうあるかを見分けるのに使う（CreateAutoTodos::createMissing）。
        // 書きかえられると、同じやることが2つできるので、送られてきても捨てる
        if ($todo->source !== TodoSource::Manual) {
            $rules['title'] = ['exclude'];
        }

        return $rules;
    }
}
