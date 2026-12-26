<?php

namespace App\Actions\Cases;

use App\Exceptions\CaseChangedException;
use App\Models\Todo;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseVersion;
use Illuminate\Support\Facades\DB;

/**
 * やることの内容と期限を直す。
 * 期限を先に延ばしただけで「3日動きなし」の印が消えないように、最後に対応した日時は変えない
 */
final class UpdateTodo
{
    /**
     * @param  array{title?: string, due_date: string|null}  $data  自動のやることは due_date だけ（UpdateTodoRequest）
     * @param  string  $version  画面を開いたときの CaseVersion::todo()
     * @return bool 変えたら true。今と同じ内容なら、何もせずに false
     *
     * @throws CaseChangedException 画面を開いたあとに、ほかの人が直すか、完了にしていた
     */
    public function handle(Todo $todo, User $by, array $data, string $version): bool
    {
        return DB::transaction(function () use ($todo, $by, $data, $version): bool {
            [$case, $locked] = LockTodo::in($todo);
            $now = CaseVersion::todo($locked);
            $locked->fill($data);

            // 先に「今と同じか」を見る理由は、UpdateCaseBasics と同じ
            if (! $locked->isDirty()) {
                return false;
            }

            if ($now !== $version) {
                throw new CaseChangedException;
            }

            $locked->save();
            Audit::record('case.updated', $case, $by);

            return true;
        });
    }
}
