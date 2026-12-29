<?php

namespace App\Support;

use App\Enums\CaseStatus;
use App\Models\CustomerCase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * ホームの一覧：見てよい案件を集めて、急ぐ順に並べる。
 *
 * 点数は SQL ではなく PHP で計算する。条件が6つあり、SQL で書くと読みにくく、調整もしにくいため。
 * 1つの会社で動いている案件は、多くても数百件ほどと考えている
 */
final class HomeQuery
{
    /**
     * @param  string  $scope  mine：自分の担当だけ / all：会社の全部（管理者だけ。ほかの人が送っても mine と同じ）
     * @param  string|null  $q  呼び名の一部。空なら検索しない
     * @return Collection<int, HomeCase>
     */
    public static function for(User $user, string $scope = 'mine', ?string $q = null): Collection
    {
        $q = Str::trim($q ?? '');
        $now = CarbonImmutable::now();

        return CustomerCase::query()
            // 営業は、ここで必ず自分の担当だけになる。$scope は画面から来る値なので、広げるためには使わない
            ->visibleTo($user)
            // 管理者は会社の全部が見えるので、「自分の担当」のときだけ、さらにしぼる
            ->when($scope !== 'all', fn (Builder $query) => $query
                ->whereHas('assignees', fn (Builder $assignees) => $assignees->whereKey($user->id)))
            ->when(
                $q === '',
                // 入居済みは終わった案件なので、ふだんは出さない。探したときだけ出す
                fn (Builder $query) => $query->where('status', '!=', CaseStatus::MovedIn),
                // % と _ は「何でもよい」という記号なので、前に \ をつけて、ただの文字として探す
                fn (Builder $query) => $query->where('nickname', 'like', '%'.addcslashes($q, '%_\\').'%'),
            )
            ->with(['openTodos', 'assignees'])
            ->get()
            // toBase：モデルではないもの（HomeCase）を入れるので、ふつうの Collection にする
            ->toBase()
            ->map(fn (CustomerCase $case): HomeCase => HomeCase::from($case, $now))
            ->sortBy(fn (HomeCase $row): array => $row->sortKey())
            ->values();
    }
}
