<?php

namespace App\Actions\Cases;

use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Models\CustomerCase;
use App\Models\Message;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * 押しまちがえた「返信した」を取り消す。記録を消して、「連絡あり」の印を戻す。
 * 印が消えたままだと、返信していないお客さんに気づけなくなるため
 */
final class UndoReply
{
    /** @return bool 「連絡あり」の印がついているか（ほかに返信の記録があって、つけなかったら false） */
    public function handle(Message $message, User $by): bool
    {
        return DB::transaction(function () use ($message, $by): bool {
            [$case, $locked] = LockMessage::in($message);
            // 「返信した」でなければ 404
            $this->replies($case)->findOrFail($locked->id);

            $locked->delete();

            // あとからだれかが返信していたら、もう返信ずみなので、印はつけない。id は書いた順に大きくなる（ULID）。
            // 連絡の日時も見るのは、「きのう LINE を送った」のように、前のことをあとから書いたメモを、返信と数えないため
            $isRepliedLater = $this->replies($case)->where('id', '>', $locked->id)->where('occurred_at', '>=', $locked->occurred_at)->exists();
            if (! $isRepliedLater) {
                $case->update(['has_new_contact' => true]);
            }
            Audit::record('case.updated', $case, $by);

            return $case->has_new_contact;
        });
    }

    /** @return Builder<Message> */
    private function replies(CustomerCase $case): Builder
    {
        return Message::query()->whereBelongsTo($case)->where([
            'channel' => MessageChannel::Line, 'direction' => MessageDirection::Out, 'counterpart' => Counterpart::Customer,
        ]);
    }
}
