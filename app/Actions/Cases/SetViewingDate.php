<?php

namespace App\Actions\Cases;

use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 内見日だけを変える（ステータスはそのまま）。null なら空にする。
 * 日付が入ったら「内見の感想を聞く」も入れる。今と同じ日付なら何もしない
 */
final class SetViewingDate
{
    public function __construct(private readonly CreateAutoTodos $createAutoTodos) {}

    public function handle(CustomerCase $case, User $by, ?CarbonImmutable $date): void
    {
        DB::transaction(function () use ($case, $by, $date): void {
            // ロックして読み直す理由は、ChangeCaseStatus と同じ
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            if ($locked->viewing_date?->toDateString() === $date?->toDateString()) {
                return;
            }

            $locked->viewing_date = $date;
            $locked->touchLastAction();

            if ($date !== null) {
                $this->createAutoTodos->viewingFollowup($locked);
            }
            Audit::record('case.updated', $locked, $by);
        });
    }
}
