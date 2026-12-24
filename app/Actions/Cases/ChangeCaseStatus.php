<?php

namespace App\Actions\Cases;

use App\Enums\CaseStatus;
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
     * @return bool 変えたら true。もうそのステータスなら、何もせずに false
     */
    public function handle(
        CustomerCase $case,
        CaseStatus $to,
        ?User $by,
        ?string $note = null,
        ?string $todoKey = null,
        ?CarbonImmutable $viewingDate = null,
    ): bool {
        return DB::transaction(function () use ($case, $to, $by, $note, $todoKey, $viewingDate): bool {
            // ほかの人が同時に変えていたら、終わるまで待ってから、今の状態を読み直す（履歴ややることが2つできないように）
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);
            $from = $locked->status;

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
                $this->createAutoTodos->removeViewingFollowup($locked);
            }
            $this->addNextTodo($locked, $todoKey ?? $this->todoKeyFor($locked));
            Audit::record('case.status_changed', $locked, $by);

            return true;
        });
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

    private function addNextTodo(CustomerCase $case, ?string $key): void
    {
        if ($key === 'viewing_followup') {
            $this->createAutoTodos->viewingFollowup($case);
        } elseif ($key !== null) {
            $this->createAutoTodos->handle($case, $key);
        }
    }
}
