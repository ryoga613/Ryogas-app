<?php

namespace App\Http\Controllers;

use App\Actions\Cases\ChangeCaseStatus;
use App\Actions\Cases\SetViewingDate;
use App\Enums\CaseStatus;
use App\Exceptions\ViewingDateChangedException;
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
        // ほかの人が先にステータスを変えていたら、CaseChangedException が「case-changed」を持って元の画面に戻す
        try {
            $message = $this->change($request, $case, $user, $changeStatus, $setViewingDate);
        } catch (ViewingDateChangedException) {
            // 何も変えていない。画面には、今の内見日を確かめてもらう文を出す
            return back()->with('status', 'viewing-date-changed');
        }

        if ($message !== null) {
            Inertia::flash('success', $message);
        }

        return back();
    }

    public function updateViewingDate(
        SetViewingDateRequest $request,
        CustomerCase $case,
        #[CurrentUser] User $user,
        SetViewingDate $setViewingDate,
    ): RedirectResponse {
        $setViewingDate->handle($case, $user, $request->viewingDate());

        Inertia::flash('success', '内見日を保存しました。');

        return back();
    }

    // 変えたことを知らせる文を返す。もうその状態だったとき（2回押したなど）は、何も変えていないので null
    private function change(
        ChangeCaseStatusRequest $request,
        CustomerCase $case,
        User $user,
        ChangeCaseStatus $changeStatus,
        SetViewingDate $setViewingDate,
    ): ?string {
        $to = CaseStatus::from($request->validated('to'));
        $viewingDate = $request->viewingDate();

        // 2つの処理の間に、ほかの人が内見日を変えられないように、まとめて1つのトランザクションにする
        return DB::transaction(function () use ($request, $case, $user, $changeStatus, $setViewingDate, $to, $viewingDate): ?string {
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
                return "ステータスを「{$to->label()}」に変えました。";
            }

            // ほかの人が先に「内見」にしていても、入れてもらった内見日は捨てずに保存する。
            // 空なら何もしない（過ぎた内見日は欄に最初から入らないので、消すつもりがなくても空で届くため）
            $dateSaved = $viewingDate !== null && $setViewingDate->handle($case, $user, $viewingDate);

            return $dateSaved ? '内見日を保存しました。' : null;
        });
    }
}
