<?php

namespace App\Actions\Cases;

use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 削除した案件を元に戻す。やること・希望条件・担当者などは、削除しても残っているので、そのまま使える。
 * お客さんに対応したわけではないので、最後に対応した日時は変えない
 */
final class RestoreCustomerCase
{
    /** @return bool 戻したら true。もう戻っていたら、何もせずに false */
    public function handle(CustomerCase $case, User $by): bool
    {
        return DB::transaction(function () use ($case, $by): bool {
            // ロックして読み直す理由は、DeleteCustomerCase と同じ。withTrashed：削除したものも探す
            $locked = CustomerCase::withTrashed()->lockForUpdate()->findOrFail($case->id);

            if (! $locked->trashed()) {
                return false;
            }

            // restore() は deleted_at を空にして保存する。削除した人も、いっしょに空にする
            $locked->deleted_by = null;
            $locked->restore();
            Audit::record('case.restored', $locked, $by);

            return true;
        });
    }
}
