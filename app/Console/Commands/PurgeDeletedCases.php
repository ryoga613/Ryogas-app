<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PurgesOneByOne;
use App\Models\CustomerCase;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * 削除してから30日たった案件を、完全に消す（毎日1回。routes/console.php）。元には戻せない。
 * やること・連絡・希望条件・履歴・見積もり・申込みは、DB の外部キー（cascade）で、いっしょに消える。
 * 操作ログ（audit_logs）は残る
 */
class PurgeDeletedCases extends Command
{
    use PurgesOneByOne;

    /** @var string */
    protected $signature = 'cases:purge';

    /** @var string */
    protected $description = '削除してから30日たった案件を、ひもづくものごと完全に消す';

    public function handle(): int
    {
        $limit = CustomerCase::purgeLimit();

        [$deleted, $failed] = $this->purgeEach($this->expired($limit)->pluck('id'), fn (string $id): int => $this->purge($id, $limit));

        $this->info("案件を完全に消しました：{$deleted} 件");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return Builder<CustomerCase> */
    private function expired(CarbonImmutable $limit): Builder
    {
        return CustomerCase::onlyTrashed()->where('deleted_at', '<=', $limit);
    }

    private function purge(string $id, CarbonImmutable $limit): int
    {
        // 探してからここまでの間に、だれかが元に戻しているかもしれないので、ロックして同じ条件で確かめ直す
        $case = $this->expired($limit)->lockForUpdate()->find($id);

        if ($case === null) {
            return 0;
        }

        Audit::record('case.purged', $case);
        $case->forceDelete();

        return 1;
    }
}
