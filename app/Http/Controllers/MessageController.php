<?php

namespace App\Http\Controllers;

use App\Actions\Cases\DeleteMessage;
use App\Actions\Cases\RecordMessage;
use App\Actions\Cases\UndoReply;
use App\Actions\Cases\UpdateMessage;
use App\Http\Requests\RecordMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Models\CustomerCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

// 案件の連絡の記録。だれがさわってよいかは、ルートの ->can(...) と、CustomerCasePolicy・MessagePolicy で確かめる
class MessageController extends Controller
{
    public function store(RecordMessageRequest $request, CustomerCase $case, #[CurrentUser] User $user, RecordMessage $record): RedirectResponse
    {
        if ($request->validated('kind') === 'replied') {
            return $this->reply($case, $user, $record);
        }

        if ($request->validated('kind') === 'contact') {
            $record->contact($case, $user, $request->validated('body'));
            Inertia::flash('success', '「連絡あり」を記録しました。');
        } else {
            /** @var array{channel: string, direction: string, counterpart: string, occurred_at: string, body: string} $data */
            $data = $request->safe()->except('kind');
            $record->memo($case, $user, $data);
            Inertia::flash('success', 'メモを記録しました。');
        }

        return back();
    }

    public function update(UpdateMessageRequest $request, Message $message, #[CurrentUser] User $user, UpdateMessage $updateMessage): RedirectResponse
    {
        /** @var array{channel: string, direction: string, counterpart: string, occurred_at: string, body: string} $data */
        $data = $request->validated();
        $updateMessage->handle($message, $user, $data);

        Inertia::flash('success', '連絡の記録を保存しました。');

        return back();
    }

    public function destroy(Message $message, #[CurrentUser] User $user, DeleteMessage $deleteMessage): RedirectResponse
    {
        $deleteMessage->handle($message, $user);

        Inertia::flash('success', '連絡の記録を削除しました。');

        return back();
    }

    // 「返信した」の［元に戻す］
    public function undoReply(Message $message, #[CurrentUser] User $user, UndoReply $undoReply): RedirectResponse
    {
        $hasNewContact = $undoReply->handle($message, $user);

        Inertia::flash('success', '「返信した」を取り消しました。'.($hasNewContact ? '' : 'ほかに返信の記録があるので、「連絡あり」の印はつけていません。'));

        return back();
    }

    private function reply(CustomerCase $case, User $user, RecordMessage $record): RedirectResponse
    {
        [$message, $isMarkCleared] = $record->reply($case, $user);

        // repliedMessage が届くと、画面（lib/toasts.ts）が［元に戻す］つきの知らせを出す。
        // 印がついていなかったときは送らない（元に戻すと、なかった印がついてしまう）
        $isMarkCleared
            ? Inertia::flash('repliedMessage', $message->id)
            : Inertia::flash('success', '「返信した」を記録しました。');

        return back();
    }
}
