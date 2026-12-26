<?php

namespace App\Actions\Cases;

use App\Models\CustomerCase;
use App\Models\Message;

// 連絡の記録を変える前に、案件をロックして、記録を読み直す。必ず DB::transaction の中で呼ぶ（LockTodo と同じ形）
final class LockMessage
{
    /** @return array{CustomerCase, Message} 待っている間に案件や記録が消えていたら、404 になる */
    public static function in(Message $message): array
    {
        $case = CustomerCase::query()->lockForUpdate()->findOrFail($message->customer_case_id);

        return [$case, $case->messages()->findOrFail($message->id)];
    }
}
