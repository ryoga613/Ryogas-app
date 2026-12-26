<?php

namespace App\Policies;

use App\Enums\TodoSource;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

// やることにさわってよいか。やることは案件にぶら下がるので、案件を変えてよい人（CustomerCasePolicy の update）と同じにする
class TodoPolicy
{
    // 内容・期限を直す、完了にする
    public function update(User $user, Todo $todo): Response
    {
        // 削除した案件は、ここでは見つからない（null になる）
        $case = $todo->customerCase()->first();

        return $case === null ? Response::denyAsNotFound() : Gate::forUser($user)->inspect('update', $case);
    }

    public function delete(User $user, Todo $todo): Response
    {
        $canUpdate = $this->update($user, $todo);

        if ($canUpdate->denied() || $todo->source === TodoSource::Manual) {
            return $canUpdate;
        }

        return Response::deny('自動のやることは消せません');
    }
}
