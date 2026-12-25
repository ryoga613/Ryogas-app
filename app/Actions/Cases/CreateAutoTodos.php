<?php

namespace App\Actions\Cases;

use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Models\CustomerCase;
use App\Models\Todo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * 自動のやることを作る。文言・期限の日数・種類は config/status_todos.php にある。
 * 案件の登録やステータスの変更といっしょに、同じ DB::transaction の中で呼ぶ
 */
final class CreateAutoTodos
{
    /**
     * @param  string  $key  config/status_todos.php のキー（どの場面か）
     * @return Collection<int, Todo>
     */
    public function handle(CustomerCase $case, string $key): Collection
    {
        return $this->create($case, $key, $this->rule($key)['titles']);
    }

    /**
     * 内見日が入ったときの「内見の感想を聞く」。まだ行っていない内見の日付が変わったなら、増やさずに期限だけ動かす。
     * 1件ずつ足すと、内見が延びるたびに、前の日付のやることが残ってしまうため
     *
     * @param  CarbonImmutable|null  $dateBefore  変える前の内見日
     */
    public function viewingFollowup(CustomerCase $case, ?CarbonImmutable $dateBefore): void
    {
        $latest = $this->latestFollowup($case);

        // 感想を聞き終えたあと、同じ日付のまま「内見」に進め直しただけなら、もう一度は聞かせない
        if ($this->isSameViewing($case, $dateBefore) && $latest?->completed_at !== null) {
            return;
        }

        if ($latest === null || ! $this->isMovable($latest, $case, $dateBefore)) {
            $this->handle($case, 'viewing_followup');

            return;
        }

        $latest->update(['due_date' => $this->dueDate($case, $this->rule('viewing_followup'))]);
    }

    /**
     * 内見日が空になったときに、「内見の感想を聞く」を消す（なくなった内見の感想は聞けないため）。
     * もう終わった内見の分は、まだ聞いていないので残す
     *
     * @param  CarbonImmutable|null  $dateBefore  変える前の内見日
     */
    public function removeViewingFollowup(CustomerCase $case, ?CarbonImmutable $dateBefore): void
    {
        $latest = $this->latestFollowup($case);

        if ($latest !== null && $this->isMovable($latest, $case, $dateBefore)) {
            $latest->delete();
        }
    }

    /**
     * まだ終わっていない同じやることがあれば増やさず、ないものだけを作る。
     * ステータスを行き来したり、内見日を入れたり消したりするたびに、同じやることが並ばないように
     *
     * @param  string  $key  config/status_todos.php のキー
     */
    public function createMissing(CustomerCase $case, string $key): void
    {
        $rule = $this->rule($key);
        $open = $case->openTodos()->where('auto_key', $rule['auto_key'])->pluck('title');

        $this->create($case, $key, array_values(array_diff($rule['titles'], $open->all())));
    }

    /**
     * その場面の自動のやることのうち、終わっていないものを消す。完了したものと、手で足したものは残す
     *
     * @param  string  $key  config/status_todos.php のキー
     */
    public function removeOpen(CustomerCase $case, string $key): void
    {
        $case->openTodos()->where('auto_key', $this->rule($key)['auto_key'])->delete();
    }

    /**
     * @param  list<string>  $titles
     * @return Collection<int, Todo>
     */
    private function create(CustomerCase $case, string $key, array $titles): Collection
    {
        $rule = $this->rule($key);
        $dueDate = $this->dueDate($case, $rule);

        return collect($titles)->map(fn (string $title): Todo => $case->todos()->create([
            'title' => $title,
            'due_date' => $dueDate,
            'source' => $key === 'form_submitted' ? TodoSource::Form : TodoSource::Auto,
            'auto_key' => $rule['auto_key'],
        ]));
    }

    // いちばん新しい1件が、今の内見の分。それより古いものは前の内見の分なので、さわらない
    private function latestFollowup(CustomerCase $case): ?Todo
    {
        return $case->todos()->where('auto_key', TodoKey::ViewingFollowup)->latest('id')->first();
    }

    // 内見日が変わっていなければ、過ぎた日付でも、同じ内見のこと
    private function isSameViewing(CustomerCase $case, ?CarbonImmutable $dateBefore): bool
    {
        return $dateBefore !== null && ($case->viewing_date?->isSameDay($dateBefore) ?? false);
    }

    // 「内見の感想を聞く」を、動かしたり消したりしてよいか。もう終わった内見の分なら、聞くまで残すので false。
    // 変える前の内見日が過ぎていたら終わった、今日以降ならまだ行っていない、と考える
    private function isMovable(Todo $followup, CustomerCase $case, ?CarbonImmutable $dateBefore): bool
    {
        if ($followup->completed_at !== null || $dateBefore === null) {
            return false;
        }

        return $dateBefore->isAfter(CarbonImmutable::yesterday()) || $this->isSameViewing($case, $dateBefore);
    }

    /** @return array{auto_key: string, titles: list<string>, days: int, unit: string, from: string} */
    private function rule(string $key): array
    {
        // config()->array()：設定が配列でなければ（キーの打ちまちがいなど）エラーにする
        /** @var array{auto_key: string, titles: list<string>, days: int, unit: string, from: string} $rule */
        $rule = config()->array("status_todos.{$key}");

        return $rule;
    }

    /** @param  array{days: int, unit: string, from: string, ...}  $rule */
    private function dueDate(CustomerCase $case, array $rule): CarbonImmutable
    {
        $today = CarbonImmutable::today();
        $from = $rule['from'] === 'viewing_date' ? ($case->viewing_date ?? $today) : $today;

        // addMonthsNoOverflow：1/31 の1か月後を、3/3 ではなく 2/28 にする
        return $rule['unit'] === 'months' ? $from->addMonthsNoOverflow($rule['days']) : $from->addDays($rule['days']);
    }
}
