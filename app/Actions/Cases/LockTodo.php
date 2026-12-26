<?php

namespace App\Actions\Cases;

use App\Models\CustomerCase;
use App\Models\Todo;

/**
 * やることを変える前に、案件をロックして、やることを読み直す。必ず DB::transaction の中で呼ぶ。
 * 案件のほうをロックするのは、ステータスの変更でも、同じ案件のやることが増えたり消えたりするため
 */
final class LockTodo
{
    /** @return array{CustomerCase, Todo} 待っている間に案件ややることが消えていたら、404 になる */
    public static function in(Todo $todo): array
    {
        $case = CustomerCase::query()->lockForUpdate()->findOrFail($todo->customer_case_id);

        return [$case, $case->todos()->findOrFail($todo->id)];
    }
}
