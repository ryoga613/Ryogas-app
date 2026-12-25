<?php

namespace App\Actions\Cases;

use App\Enums\WishSource;
use App\Exceptions\CaseChangedException;
use App\Models\CustomerCase;
use App\Models\CustomerWish;
use App\Models\User;
use App\Support\Audit;
use App\Support\CaseVersion;
use Illuminate\Support\Facades\DB;

/**
 * 希望条件を変える。上書きせずに新しい行を足すので、前の条件は履歴として残る。
 * お客さんと話して決まるものなので、最後に対応した日時も今にする
 */
final class AddCustomerWish
{
    private const EMPTY = ['budget' => null, 'area' => null, 'layout' => null, 'move_in_timing' => null, 'must_haves' => null];

    /**
     * @param  array<string, mixed>  $data  AddCustomerWishRequest のチェックを通ったもの
     * @param  string  $version  画面を開いたときの CaseVersion::wish()
     * @return bool 足したら true。今と同じ条件なら、何もせずに false
     *
     * @throws CaseChangedException 画面を開いたあとに、ほかの人が変えていた
     */
    public function handle(CustomerCase $case, User $by, array $data, string $version): bool
    {
        return DB::transaction(function () use ($case, $by, $data, $version): bool {
            // ロックして読み直す理由と、「今と同じか」を先に見る理由は、UpdateCaseBasics と同じ
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);
            $fields = array_keys(self::EMPTY);
            // 一度モデルに入れて、予算の "90000"（文字）を 90000（数）にそろえてから比べる
            $new = (new CustomerWish([...self::EMPTY, ...$data]))->only($fields);

            if ($new === ($locked->currentWish()->first()?->only($fields) ?? self::EMPTY)) {
                return false;
            }

            if (CaseVersion::wish($locked) !== $version) {
                throw new CaseChangedException;
            }

            $locked->wishes()->create([...$new, 'source' => WishSource::Manual, 'created_by' => $by->id]);
            $locked->touchLastAction();
            Audit::record('case.updated', $locked, $by);

            return true;
        });
    }
}
