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
        $rule = $this->rule($key);
        $dueDate = $this->dueDate($case, $rule);

        return collect($rule['titles'])->map(fn (string $title): Todo => $case->todos()->create([
            'title' => $title,
            'due_date' => $dueDate,
            'source' => $key === 'form_submitted' ? TodoSource::Form : TodoSource::Auto,
            'auto_key' => $rule['auto_key'],
        ]));
    }

    /**
     * 内見日が入ったときの「内見の感想を聞く」。まだ終わっていないものがあれば、増やさずに期限だけ動かす。
     * 1件ずつ足すと、内見が延びるたびに、前の日付のやることが残ってしまうため
     */
    public function viewingFollowup(CustomerCase $case): void
    {
        $open = $case->openTodos()->where('auto_key', TodoKey::ViewingFollowup)->latest('id')->first();

        if ($open === null) {
            $this->handle($case, 'viewing_followup');

            return;
        }

        $open->update(['due_date' => $this->dueDate($case, $this->rule('viewing_followup'))]);
    }

    /** 内見日が空になったときに、終わっていない「内見の感想を聞く」を消す（なくなった内見の感想は聞けないため） */
    public function removeViewingFollowup(CustomerCase $case): void
    {
        $case->openTodos()->where('auto_key', TodoKey::ViewingFollowup)->delete();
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
