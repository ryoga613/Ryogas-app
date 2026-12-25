<?php

namespace App\Actions\Cases;

use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 案件を削除する。行は残し、削除した日時と人だけを入れるので、30日以内なら RestoreCustomerCase で元に戻せる。
 * 30日たつと、cases:purge が、ひもづくもの（やること・連絡・申込みなど）ごと完全に消す
 */
final class DeleteCustomerCase
{
    public function handle(CustomerCase $case, User $by): void
    {
        DB::transaction(function () use ($case, $by): void {
            // ほかの人が同時に変えていたら、終わるまで待ってから読み直す。もう削除されていたら、見つからないので 404 になる
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            // delete() が書くのは deleted_at と updated_at だけなので、削除した人は先に保存する
            $locked->update(['deleted_by' => $by->id]);
            $locked->delete();
            Audit::record('case.deleted', $locked, $by);
        });
    }
}
