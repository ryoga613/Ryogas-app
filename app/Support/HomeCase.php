<?php

namespace App\Support;

use App\Models\CustomerCase;
use App\Models\Todo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ホームの一覧の1行分。案件と、案件から計算した値（点数など）をまとめる入れ物。
 *
 * 計算した値を案件（モデル）に直接足さないのは、モデルが DB の行を表すものだから。
 * DB にない列を足すと、あとで save() したときに「そんな列はない」というエラーになる。
 * readonly をつけると、作ったあとに中身を変えられない
 */
final readonly class HomeCase
{
    /**
     * @param  list<string>  $reasons  画面に出す印（UrgencyScore::reasons）
     * @param  Collection<int, Todo>  $openTodos  終わっていないやること。期限の早い順（期限なしは後ろ）
     */
    private function __construct(
        public CustomerCase $case,
        public int $urgency,
        public array $reasons,
        public Collection $openTodos,
        // 一番急ぐやること（openTodos の先頭）
        public ?Todo $nextTodo,
        public int $idleDays,
    ) {}

    public static function from(CustomerCase $case, CarbonImmutable $now): self
    {
        // 同じ期限なら、先に作ったものが先
        $openTodos = $case->openTodos->sortBy(fn (Todo $todo): string => self::dueKey($todo).$todo->id)->values()->toBase();

        return new self(
            case: $case,
            urgency: UrgencyScore::for($case, $now),
            reasons: UrgencyScore::reasons($case, $now),
            openTodos: $openTodos,
            nextTodo: $openTodos->first(),
            idleDays: UrgencyScore::idleDays($case, $now),
        );
    }

    /**
     * 並べるときに比べる値。前から順に比べ、同じなら次の値で比べる
     *
     * @return array{int, string, string}
     */
    public function sortKey(): array
    {
        return [
            // 点数は高い順にしたいので、マイナスにする（ほかの2つは小さい順）
            -$this->urgency,
            self::dueKey($this->nextTodo),
            // 点数も期限も同じなら、登録した順（id は ULID で、作った順に大きくなる）。開くたびに並びが変わらないように
            $this->case->id,
        ];
    }

    // 期限なし（やることがないときも）は、どの日付よりも後ろにする
    private static function dueKey(?Todo $todo): string
    {
        return $todo?->due_date?->toDateString() ?? '9999-12-31';
    }
}
