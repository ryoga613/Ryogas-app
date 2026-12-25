<?php

namespace App\Http\Controllers;

use App\Actions\Cases\ChangeCaseStatus;
use App\Actions\Cases\SetViewingDate;
use App\Enums\CaseStatus;
use App\Http\Requests\ChangeCaseStatusRequest;
use App\Http\Requests\SetViewingDateRequest;
use App\Models\CustomerCase;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

// 案件のステータスと内見日を変える。だれが変えてよいかは、ルートの ->can(...) と CustomerCasePolicy で確かめる
class CaseStatusController extends Controller
{
    public function update(
        ChangeCaseStatusRequest $request,
        CustomerCase $case,
        #[CurrentUser] User $user,
        ChangeCaseStatus $changeStatus,
        SetViewingDate $setViewingDate,
    ): RedirectResponse {
        // ほかの人が先に変えていたら、CaseChangedException（ステータス）か ViewingDateChangedException（内見日）が、
        // 理由を持って元の画面に戻す
        [$message, $isNoteSaved] = $this->change($request, $case, $user, $changeStatus, $setViewingDate);

        if ($message !== null) {
            Inertia::flash('success', $message);
        }

        return $isNoteSaved ? back() : back()->with('status', 'note-not-saved');
    }

    public function updateViewingDate(
        SetViewingDateRequest $request,
        CustomerCase $case,
        #[CurrentUser] User $user,
        SetViewingDate $setViewingDate,
    ): RedirectResponse {
        $setViewingDate->handle($case, $user, $request->viewingDate(), $request->viewingDateSeen());

        Inertia::flash('success', '内見日を保存しました。');

        return back();
    }

    /**
     * @return array{string|null, bool} 変えたことを知らせる文（もうその状態だったときは、何も変えていないので null）と、
     *                                  書いた理由が履歴に残っているか
     */
    private function change(
        ChangeCaseStatusRequest $request,
        CustomerCase $case,
        User $user,
        ChangeCaseStatus $changeStatus,
        SetViewingDate $setViewingDate,
    ): array {
        $to = CaseStatus::from($request->validated('to'));
        $viewingDate = $request->viewingDate();

        // 2つの処理の間に、ほかの人が内見日を変えられないように、まとめて1つのトランザクションにする
        return DB::transaction(function () use ($request, $case, $user, $changeStatus, $setViewingDate, $to, $viewingDate): array {
            $changed = $changeStatus->handle(
                $case,
                $to,
                $user,
                note: $request->validated('note'),
                viewingDate: $viewingDate,
                viewingDateSeen: $request->viewingDateSeen(),
                statusSeen: CaseStatus::from($request->validated('status_seen')),
            );

            if ($changed) {
                return ["ステータスを「{$to->label()}」に変えました。", true];
            }

            // ほかの人が先に「内見」にしていても、入れてもらった内見日は捨てずに保存する。
            // 空なら何もしない（過ぎた内見日は欄に最初から入らないので、消すつもりがなくても空で届くため）
            $dateSaved = $viewingDate !== null && $setViewingDate->handle($case, $user, $viewingDate, $request->viewingDateSeen());

            return [$dateSaved ? '内見日を保存しました。' : null, $this->isNoteSaved($case, $user, $to, $request->validated('note'))];
        });
    }

    // もうそのステータスだったとき、書いた理由が履歴に残っているか。
    // 自分が2回送っただけなら、1回目で残っている。ほかの人が先に変えていたなら、残っていない
    private function isNoteSaved(CustomerCase $case, User $user, CaseStatus $to, ?string $note): bool
    {
        if ($note === null) {
            return true;
        }

        $latest = $case->statusHistories()->first();

        return $latest?->to_status === $to && $latest->changed_by === $user->id && $latest->note === $note;
    }
}
