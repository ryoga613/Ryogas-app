<?php

namespace App\Actions\Cases;

use App\Exceptions\CaseChangedException;
use App\Models\Todo;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseVersion;
use Illuminate\Support\Facades\DB;

// 手で足したやることを消す。自動のやることを消せないようにしているのは TodoPolicy
final class DeleteTodo
{
    /**
     * @param  string  $version  画面を開いたときの CaseVersion::todo()
     *
     * @throws CaseChangedException 確かめている間に、ほかの人が直すか、完了にしていた。消すと元に戻せないので、消さずに止める
     */
    public function handle(Todo $todo, User $by, string $version): void
    {
        DB::transaction(function () use ($todo, $by, $version): void {
            [$case, $locked] = LockTodo::in($todo);

            if (CaseVersion::todo($locked) !== $version) {
                throw new CaseChangedException;
            }

            $locked->delete();
            Audit::record('case.updated', $case, $by);
        });
    }
}
