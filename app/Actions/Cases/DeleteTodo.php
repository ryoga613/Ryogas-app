<?php

namespace App\Actions\Cases;

use App\Models\Todo;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

// 手で足したやることを消す。自動のやることを消せないようにしているのは TodoPolicy
final class DeleteTodo
{
    public function handle(Todo $todo, User $by): void
    {
        DB::transaction(function () use ($todo, $by): void {
            [$case, $locked] = LockTodo::in($todo);

            $locked->delete();
            Audit::record('case.updated', $case, $by);
        });
    }
}
