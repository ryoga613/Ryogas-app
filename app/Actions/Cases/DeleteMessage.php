<?php

namespace App\Actions\Cases;

use App\Models\Message;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

// 連絡の記録を消す。「連絡あり」の印は変えない（理由は UpdateMessage と同じ）
final class DeleteMessage
{
    public function handle(Message $message, User $by): void
    {
        DB::transaction(function () use ($message, $by): void {
            [$case, $locked] = LockMessage::in($message);

            $locked->delete();
            Audit::record('case.updated', $case, $by);
        });
    }
}
