<?php

namespace App\Actions\Cases;

use App\Exceptions\CaseChangedException;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseVersion;
use Illuminate\Support\Facades\DB;

/**
 * 案件の基本情報（呼び名・紹介元・メモ）を直す。
 * お客さんに対応したわけではないので、最後に対応した日時は変えない（「3日動きなし」の印を消さないため）
 */
final class UpdateCaseBasics
{
    /**
     * @param  array{nickname: string, referral_source: string|null, memo: string|null}  $data
     * @param  string  $version  画面を開いたときの CaseVersion::basics()
     * @return bool 変えたら true。今と同じ内容なら、何もせずに false
     *
     * @throws CaseChangedException 画面を開いたあとに、ほかの人が変えていた
     */
    public function handle(CustomerCase $case, User $by, array $data, string $version): bool
    {
        return DB::transaction(function () use ($case, $by, $data, $version): bool {
            // ほかの人が同時に変えていたら、終わるまで待ってから、今の内容を読み直す
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);
            $now = CaseVersion::basics($locked);
            $locked->fill($data);

            // 先に「今と同じか」を見る。2回続けて押したとき、2回目の合い札は古いが、止めなくてよいため
            if (! $locked->isDirty()) {
                return false;
            }

            if ($now !== $version) {
                throw new CaseChangedException;
            }

            $locked->save();
            Audit::record('case.updated', $locked, $by);

            return true;
        });
    }
}
