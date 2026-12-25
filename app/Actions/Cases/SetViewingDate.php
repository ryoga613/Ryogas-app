<?php

namespace App\Actions\Cases;

use App\Enums\CaseStatus;
use App\Exceptions\ViewingDateChangedException;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 内見日だけを変える（ステータスはそのまま）。null なら空にする。
 * 日付が入ったら「内見の感想を聞く」を入れ、空になったら片付ける。今と同じ日付なら何もしない
 */
final class SetViewingDate
{
    public function __construct(private readonly CreateAutoTodos $createAutoTodos) {}

    /**
     * @param  CarbonImmutable|null  $seen  画面を開いたときの内見日（空だったら null）
     * @return bool 変えたら true。今と同じ日付なら、何もせずに false
     *
     * @throws ViewingDateChangedException 画面を開いたあとに、ほかの人が内見日を変えていた
     */
    public function handle(CustomerCase $case, User $by, ?CarbonImmutable $date, ?CarbonImmutable $seen): bool
    {
        return DB::transaction(function () use ($case, $by, $date, $seen): bool {
            // ロックして読み直す理由は、ChangeCaseStatus と同じ
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            $before = $locked->viewing_date;

            if ($before?->toDateString() === $date?->toDateString()) {
                return false;
            }
            // 開いたときと今がちがえば、ほかの人が変えている。古い画面の日付で上書きしないように止める
            if ($before?->toDateString() !== $seen?->toDateString()) {
                throw new ViewingDateChangedException;
            }

            $locked->viewing_date = $date;
            $locked->touchLastAction();

            if ($date !== null) {
                $this->createAutoTodos->viewingFollowup($locked, $before);
            } else {
                $this->createAutoTodos->removeViewingFollowup($locked, $before);
                $this->askToScheduleAgain($locked);
            }
            Audit::record('case.updated', $locked, $by);

            return true;
        });
    }

    // 「内見」のまま日付がなくなったら、「内見の日程を決める」に戻す（やることが0件になって忘れないように）
    private function askToScheduleAgain(CustomerCase $case): void
    {
        if ($case->status === CaseStatus::Viewing) {
            $this->createAutoTodos->createMissing($case, 'viewing_schedule');
        }
    }
}
