<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

// 連絡の記録にさわってよいか。案件を変えてよい人のうち、その記録を手で書いた本人だけ
class MessagePolicy
{
    public function update(User $user, Message $message): Response
    {
        return $this->author($user, $message);
    }

    // 消す・「返信した」を元に戻す
    public function delete(User $user, Message $message): Response
    {
        return $this->author($user, $message);
    }

    private function author(User $user, Message $message): Response
    {
        // 削除した案件は、ここでは見つからない（null になる）
        $case = $message->customerCase()->first();
        if ($case === null) {
            return Response::denyAsNotFound();
        }

        // 書いたあとに担当を外れた人は、案件そのものを見られないので、ここで止まる
        $canUpdateCase = Gate::forUser($user)->inspect('update', $case);
        if ($canUpdateCase->denied() || $message->isWrittenBy($user)) {
            return $canUpdateCase;
        }

        return Response::deny('自分が手で書いた記録だけを、直したり消したりできます');
    }
}
