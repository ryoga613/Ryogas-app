<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\CustomerCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 会社（不動産会社）ごとにデータを分けるための部品。company_id の列を持つモデルに付ける。
 *
 * - 読むとき：ログイン中の人に会社があれば、その会社の行だけにしぼる（グローバルスコープ）。
 *   画面ごとに where を書くと、1か所の書き忘れでほかの会社のお客さんの情報が見えてしまうため、モデルで必ずしぼる
 * - 保存するとき：company_id が空なら自動で入れる
 *
 * ログインしていないとき（シーダー・コマンド・お客さん用フォーム）と、会社に属さない開発者は、しぼらない。
 */
trait BelongsToCompany
{
    // Laravel は「boot + トレイト名」のメソッドを、モデルが使われるときに自動で1回呼ぶ
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $companyId = auth()->user()?->company_id;
            if ($companyId !== null) {
                // qualifyColumn で「テーブル名.company_id」にする（JOIN したときに、どのテーブルの列かあいまいにならないように）
                $query->where($query->qualifyColumn('company_id'), $companyId);
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('company_id') !== null) {
                return;
            }

            // 案件にひもづくもの（やること・連絡・申込み・見積もり）は、案件の会社にそろえる
            $caseId = $model->getAttribute('customer_case_id');
            $companyId = $caseId !== null
                // グローバルスコープを外して読む。削除済みの案件や、ログインしていないときでも会社がわかるように
                ? CustomerCase::withoutGlobalScopes()->whereKey($caseId)->value('company_id')
                : auth()->user()?->company_id;

            $model->setAttribute('company_id', $companyId);
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
