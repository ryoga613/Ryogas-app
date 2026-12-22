<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Validation\ValidationException;

/**
 * 会社の状態を変える前に、その会社の行をロックして、今の状態を確かめる（承認・停止・再開で使う）。
 *
 * ロック（lockForUpdate）は、先に来た処理が終わるまで、あとから来た処理を待たせること。
 * ボタンが同時に2回押されても、2回目は1回目が終わったあとの状態を読むので、ここで止まる。
 * ロックはトランザクションが終わるまで続くので、必ず DB::transaction の中で呼ぶ
 */
final class LockCompany
{
    /** @throws ValidationException 会社が $expected の状態でないとき（JSON なら 422、画面からなら、もとの画面にエラーを出す） */
    public static function in(CompanyStatus $expected, Company $company): Company
    {
        $locked = Company::query()->lockForUpdate()->findOrFail($company->id);

        if ($locked->status !== $expected) {
            throw ValidationException::withMessages([
                'company' => "この会社は{$expected->label()}ではありません。画面を開き直して、今の状態を確かめてください",
            ]);
        }

        return $locked;
    }
}
