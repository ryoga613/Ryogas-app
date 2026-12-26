<?php

namespace App\Actions\Cases;

use App\Models\Todo;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * やることを完了にする・未完了に戻す。
 * 「今と反対にする」ではなく、どちらにするかを受けとる。反対にする作りだと、2人が続けて「完了」を押したときに、未完了に戻ってしまう
 */
final class SetTodoCompleted
{
    // 変えたら true。もうその状態なら、何もせずに false（はじめに完了にした日時のまま）
    public function handle(Todo $todo, User $by, bool $completed): bool
    {
        return DB::transaction(function () use ($todo, $by, $completed): bool {
            [$case, $locked] = LockTodo::in($todo);

            if (($locked->completed_at !== null) === $completed) {
                return false;
            }

            $locked->update(['completed_at' => $completed ? now() : null]);
            // 未完了に戻すのは押しまちがいを直すときなので、最後に対応した日時は変えない
            if ($completed) {
                $case->touchLastAction();
            }
            Audit::record('case.updated', $case, $by);

            return true;
        });
    }
}
