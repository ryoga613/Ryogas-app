<?php

namespace App\Console\Commands\Concerns;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// 古いデータを消すコマンドの部品
trait PurgesOneByOne
{
    /**
     * 1件ずつ消す。1件が消せなくても、ほかは消す
     *
     * @param  Collection<int, string>  $ids
     * @param  Closure(string): int  $purge  消した数を返す
     * @return array{int, int} 消した数と、失敗した数
     */
    private function purgeEach(Collection $ids, Closure $purge): array
    {
        $deleted = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $deleted += DB::transaction(fn (): int => $purge($id));
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return [$deleted, $failed];
    }
}
