<?php

namespace App\Actions\Cases;

use App\Enums\TodoSource;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

// やることを手で足す。自動のやることは CreateAutoTodos が作る
final class AddTodo
{
    // $dueDate は「2027-12-20」の形。期限なしなら null
    public function handle(CustomerCase $case, User $by, string $title, ?string $dueDate): Todo
    {
        return DB::transaction(function () use ($case, $by, $title, $dueDate): Todo {
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            $todo = $locked->todos()->create([
                'title' => $title, 'due_date' => $dueDate, 'source' => TodoSource::Manual, 'created_by' => $by->id,
            ]);
            $locked->touchLastAction();
            Audit::record('case.updated', $locked, $by);

            return $todo;
        });
    }
}
