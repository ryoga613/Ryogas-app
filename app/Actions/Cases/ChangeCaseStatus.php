<?php

namespace App\Actions\Cases;

use App\Enums\CaseStatus;
use App\Exceptions\CaseChangedException;
use App\Exceptions\ViewingDateChangedException;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 案件のステータスを変える。履歴・自動のやること・最後に対応した日時・操作ログも、まとめて残す。
 * 画面からのほか、申込みや審査の処理（申込み・審査・契約に進める）からも使う
 */
final class ChangeCaseStatus
{
    public function __construct(private readonly CreateAutoTodos $createAutoTodos) {}

    /**
     * 渡した $case は変わらないので、変えたあとの値がいるときは refresh() する
     *
     * @param  User|null  $by  変えた人。お客さんの操作で変わるときは null
     * @param  string|null  $todoKey  いつもとちがう自動のやることを入れるときの、config/status_todos.php のキー
     * @param  CarbonImmutable|null  $viewingDate  「内見」に進めるときの内見日。null なら、前の内見日も空にする
     * @param  CarbonImmutable|null  $viewingDateSeen  「内見」に進めるときの、画面を開いたときの内見日
     * @param  CaseStatus|null  $statusSeen  画面を開いたときのステータス。申込みや審査の処理のように、画面で選んだのではないときは null（くらべない）
     * @return bool 変えたら true。もうそのステータスなら、何もせずに false
     *
     * @throws CaseChangedException 画面を開いたあとに、ほかの人がステータスを変えていた
     * @throws ViewingDateChangedException 「内見」に進めるとき、画面を開いたあとに、ほかの人が内見日を変えていた
     */
    public function handle(
        CustomerCase $case,
        CaseStatus $to,
        ?User $by,
        ?string $note = null,
        ?string $todoKey = null,
        ?CarbonImmutable $viewingDate = null,
        ?CarbonImmutable $viewingDateSeen = null,
        ?CaseStatus $statusSeen = null,
    ): bool {
        return DB::transaction(function () use ($case, $to, $by, $note, $todoKey, $viewingDate, $viewingDateSeen, $statusSeen): bool {
            // ほかの人が同時に変えていたら、終わるまで待ってから、今の状態を読み直す（履歴ややることが2つできないように）
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);
            $from = $locked->status;
            $dateBefore = $locked->viewing_date;

            // 開いたときと今がちがえば、ほかの人が変えている。古い画面から、進んだ案件を前に戻してしまわないように止める。
            // ただし、選んだものがもう今のステータスなら、食いちがいはないので止めない（2回押したときなど）
            if ($statusSeen !== null && $statusSeen !== $from && $to !== $from) {
                throw new CaseChangedException;
            }

            // もう「内見」になっているときも、いっしょに届いた内見日が古いかもしれないので、先に確かめる
            if ($to === CaseStatus::Viewing) {
                $this->ensureDateIsNotStale($dateBefore, $viewingDateSeen, $viewingDate);
            }

            if ($from === $to) {
                return false;
            }

            $locked->status = $to;
            if ($to === CaseStatus::Viewing) {
                $locked->viewing_date = $viewingDate;
            }
            $locked->touchLastAction();

            $locked->statusHistories()->create([
                'from_status' => $from, 'to_status' => $to, 'changed_by' => $by?->id, 'note' => $note,
            ]);
            if ($to === CaseStatus::Viewing && $viewingDate === null) {
                $this->createAutoTodos->removeViewingFollowup($locked, $dateBefore);
            }
            if ($from === CaseStatus::MovedIn) {
                // 入居していないのに「入居後の様子を聞く」が残ると、次に本当に入居したとき、前の早い期限のままになる
                $this->createAutoTodos->removeOpen($locked, 'moved_in');
            }
            $this->addNextTodo($locked, $todoKey ?? $this->todoKeyFor($locked), $dateBefore);
            Audit::record('case.status_changed', $locked, $by);

            return true;
        });
    }

    // 開いたときの内見日と今の内見日がちがえば、ほかの人が変えている。古い画面の日付で上書きしないように止める。
    // ただし、これから入れる日付が今の内見日と同じなら、食いちがいはないので進めてよい（2回押したときなど）
    private function ensureDateIsNotStale(?CarbonImmutable $now, ?CarbonImmutable $seen, ?CarbonImmutable $new): void
    {
        $current = $now?->toDateString();

        if ($seen?->toDateString() !== $current && $new?->toDateString() !== $current) {
            throw new ViewingDateChangedException;
        }
    }

    private function todoKeyFor(CustomerCase $case): ?string
    {
        return match ($case->status) {
            // 申込みのやることは、受け付け方（メール・Web）で文言がちがうので、申込みを作る処理が入れる
            CaseStatus::Applying => null,
            CaseStatus::Viewing => $case->viewing_date === null ? 'viewing_schedule' : 'viewing_followup',
            // 残りは、ステータスの値とキーが同じ名前
            default => $case->status->value,
        };
    }

    private function addNextTodo(CustomerCase $case, ?string $key, ?CarbonImmutable $dateBefore): void
    {
        if ($key === 'viewing_followup') {
            $this->createAutoTodos->viewingFollowup($case, $dateBefore);
        } elseif ($key !== null) {
            $this->createAutoTodos->createMissing($case, $key);
        }
    }
}
