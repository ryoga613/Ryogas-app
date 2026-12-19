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
 * - company_id は $fillable に入れない。画面から来た値に company_id がまざっても、ほかの会社のデータを作れないように。
 *   入れるのは、このしくみか、親からの作り方（$company->properties()->create() など）か、1つずつの代入だけ
 *
 * ログインしていないとき（シーダー・コマンド・お客さん用フォーム）と、会社に属さない開発者は、しぼらない。
 * 会社に属さないのに開発者でもない人は、何も見えないようにする（入口をすり抜けても、ほかの会社が見えないように）。
 */
trait BelongsToCompany
{
    // Laravel は「boot + トレイト名」のメソッドを、モデルが使われるときに自動で1回呼ぶ
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $user = auth()->user();

            // ログインしていない（シーダー・コマンド・お客さん用フォーム）は、しぼらない
            if ($user === null) {
                return;
            }

            // 会社に入っている人は、その会社の行だけ
            if ($user->company_id !== null) {
                // qualifyColumn で「テーブル名.company_id」にする（JOIN したときに、どのテーブルの列かあいまいにならないように）
                $query->where($query->qualifyColumn('company_id'), $user->company_id);

                return;
            }

            // 会社がなくても見られるのは開発者だけ。それ以外は、決して成り立たない条件（1 = 0）で0行にする
            if (! $user->is_developer) {
                $query->whereRaw('1 = 0');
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
