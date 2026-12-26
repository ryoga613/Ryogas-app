<?php

namespace App\Actions\Cases;

use App\Models\Message;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 連絡の記録を直す。直せるのは書いた本人だけ（MessagePolicy）で、ほかの人の変更を上書きしないので、合い札は使わない。
 * 記録を直しても、返信がいるかどうかは変わらないので、「連絡あり」の印と最後に対応した日時は変えない
 */
final class UpdateMessage
{
    /** @param  array{channel: string, direction: string, counterpart: string, occurred_at: string, body: string}  $data */
    public function handle(Message $message, User $by, array $data): void
    {
        DB::transaction(function () use ($message, $by, $data): void {
            [$case, $locked] = LockMessage::in($message);
            $locked->fill($data);

            // 同じ内容でもう一度押しただけなら、操作の記録を増やさない
            if ($locked->isDirty()) {
                $locked->save();
                Audit::record('case.updated', $case, $by);
            }
        });
    }
}
