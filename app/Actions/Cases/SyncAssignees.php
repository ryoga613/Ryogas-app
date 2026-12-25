<?php

namespace App\Actions\Cases;

use App\Exceptions\CaseChangedException;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseVersion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 担当者を入れ替える。担当者は必ず1人以上、主担当はちょうど1人にする。
 * お客さんに対応したわけではないので、最後に対応した日時は変えない
 */
final class SyncAssignees
{
    /**
     * @param  list<string>  $userIds  担当者にする人の id。入れなかった人は外れる
     * @param  string  $primaryId  主担当の id。$userIds の中の1人
     * @param  string  $version  画面を開いたときの CaseVersion::assignees()
     * @return bool 変えたら true。今と同じなら、何もせずに false
     *
     * @throws CaseChangedException 画面を開いたあとに、ほかの人が変えていた
     */
    public function handle(CustomerCase $case, User $by, array $userIds, string $primaryId, string $version): bool
    {
        // 担当者が0人の案件や、主担当のいない案件を作らないための、最後の守り。
        // 画面からは SyncAssigneesRequest が先に止めるので、ここに来るのは、呼び出し方をまちがえたとき。
        // 0人なら、主担当も「中にいない」ことになるので、この1つで両方止まる
        if (! in_array($primaryId, $userIds, true)) {
            throw new InvalidArgumentException('主担当は、担当者の中から選ぶ');
        }

        return DB::transaction(function () use ($case, $by, $userIds, $primaryId, $version): bool {
            // ロックして読み直す理由と、「今と同じか」を先に見る理由は、UpdateCaseBasics と同じ
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            $new = [];
            foreach ($userIds as $userId) {
                $new[$userId] = $userId === $primaryId;
            }
            ksort($new);

            if ($new === CaseVersion::assigneeMap($locked)) {
                return false;
            }

            if (CaseVersion::assignees($locked) !== $version) {
                throw new CaseChangedException;
            }

            // sync：中間テーブル（case_assignees）を、渡した人だけにそろえる（足りない人は足し、いらない人は外す）
            $locked->assignees()->sync(array_map(fn (bool $isPrimary): array => ['is_primary' => $isPrimary], $new));
            Audit::record('case.updated', $locked, $by);

            return true;
        });
    }
}
