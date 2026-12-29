<?php

namespace App\Support;

use App\Enums\CaseStatus;
use App\Enums\UserStatus;
use App\Models\CustomerCase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    // 行を開いたときに出す、最近の連絡の数
    private const MESSAGES = 3;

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
                fn (Builder $query) => $query->where(fn (Builder $query) => self::needsAttention($query, $now)),
                // % と _ は「何でもよい」という記号なので、前に \ をつけて、ただの文字として探す
                fn (Builder $query) => $query->where('nickname', 'like', '%'.addcslashes($q, '%_\\').'%'),
            )
            // 連絡は、案件ごとに新しい3件だけを読む
            ->with(['openTodos', 'assignees', 'messages' => fn (HasMany $messages) => $messages->limit(self::MESSAGES)])
            ->get()
            // toBase：モデルではないもの（HomeCase）を入れるので、ふつうの Collection にする
            ->toBase()
            ->map(fn (CustomerCase $case): HomeCase => HomeCase::from($case, $now))
            ->sortBy(fn (HomeCase $row): array => $row->sortKey())
            ->values();
    }

    /**
     * 管理者に知らせる、今使える担当者がいないお客さんの人数。だれの「自分の担当」にも出ず、放っておかれるため。
     * 検索していない「全員」の一覧で見つかる人だけを数える（知らせたのに、開いても見つからないことがないように）
     */
    public static function unassignedCount(User $user): int
    {
        // 営業は自分の担当しか見られず、自分という担当者が必ずいる
        if (! $user->isAdmin()) {
            return 0;
        }

        return CustomerCase::query()
            ->visibleTo($user)
            ->where(fn (Builder $query) => self::needsAttention($query, CarbonImmutable::now()))
            ->whereDoesntHave('assignees', fn (Builder $assignees) => $assignees->where('status', UserStatus::Active))
            ->count();
    }

    /**
     * 検索していないときに出す案件。入居済みは終わった案件なので、ふだんは出さない。
     * ただし、やることの期限が来たか（「入居後の様子を聞く」など）、「連絡あり」のときは、忘れないように出す
     *
     * @param  Builder<CustomerCase>  $query
     */
    private static function needsAttention(Builder $query, CarbonImmutable $now): void
    {
        $query
            ->where('status', '!=', CaseStatus::MovedIn)
            ->orWhere('has_new_contact', true)
            ->orWhereHas('openTodos', fn (Builder $todos) => $todos->where('due_date', '<=', $now->toDateString()));
    }
}
