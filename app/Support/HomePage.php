<?php

namespace App\Support;

use App\Models\CustomerCase;
use App\Models\Message;
use App\Models\Todo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * ホームの画面に渡すデータを作る。
 * 画面に送ったものは、出していなくてもブラウザの中身を見れば読めるので、モデルをそのまま渡さず、使う項目だけを書く
 */
final class HomePage
{
    // 一覧に出す、連絡の文面の長さ。全文は案件詳細で読める
    private const MESSAGE_LENGTH = 100;

    /**
     * @param  string  $scope  mine：自分の担当だけ / all：会社の全部（管理者だけ）
     * @param  string  $q  呼び名の一部。空なら検索しない
     * @return array<string, mixed>
     */
    public static function props(User $user, string $scope, string $q): array
    {
        $scope = $scope === 'all' && $user->isAdmin() ? 'all' : 'mine';
        $q = Str::trim($q);
        $rows = HomeQuery::for($user, $scope, $q);
        $today = CarbonImmutable::today();

        return [
            'today' => $today->isoFormat('M月D日（ddd）'),
            'scope' => $scope,
            'q' => $q,
            // 「自分の担当／全員」の切り替えを出すか。出さなくても、守っているのは HomeQuery
            'canSeeAll' => $user->isAdmin(),
            // 検索中は出さない。探した人だけの数になり、まぎらわしいため
            'counts' => $q === '' ? self::counts($rows) : null,
            // 検索中は出さない（counts と同じ）
            'unassignedCount' => $q === '' ? HomeQuery::unassignedCount($user) : 0,
            'cases' => $rows->map(fn (HomeCase $row): array => self::row($row, $today)),
            'emptyReason' => $rows->isEmpty() ? self::emptyReason($user, $q) : null,
            // 開くたびにちがう印。「戻る」で前の内容が出たことに、画面が気づくために使う（use-fresh-page.ts）
            'loadId' => Str::random(8),
        ];
    }

    /**
     * それぞれの印がついたお客さんの人数
     *
     * @param  Collection<int, HomeCase>  $rows
     * @return array{overdue: int, due_today: int, new_contact: int}
     */
    private static function counts(Collection $rows): array
    {
        $count = fn (string $reason): int => $rows->filter(fn (HomeCase $row): bool => in_array($reason, $row->reasons, true))->count();

        return ['overdue' => $count('overdue'), 'due_today' => $count('due_today'), 'new_contact' => $count('new_contact')];
    }

    // 一覧が空の理由
    private static function emptyReason(User $user, string $q): string
    {
        return match (true) {
            // 検索を先に見る。担当が0人の営業が探したときに、「お客さんがいない」と出すと、
            // ほかの人が担当しているお客さんを、もう1件登録してしまう
            $q !== '' => 'no_match',
            ! CustomerCase::query()->visibleTo($user)->exists() => 'no_cases',
            // 入居済みの人だけ、または（管理者が）自分の担当が1人もいない
            default => 'nothing_to_do',
        };
    }

    /** @return array<string, mixed> */
    private static function row(HomeCase $row, CarbonImmutable $today): array
    {
        return [
            'id' => $row->case->id,
            'nickname' => $row->case->nickname,
            'status' => $row->case->status->label(),
            'reasons' => $row->reasons,
            'idle_days' => $row->idleDays,
            'next_todo' => $row->nextTodo === null ? null : self::nextTodo($row->nextTodo, $today),
            'todos' => $row->openTodos->map(CaseDetails::openTodo(...)),
            'messages' => $row->case->messages->map(self::message(...)),
        ];
    }

    /** @return array<string, string|null> 行の左に大きく出す期限と、その内容 */
    private static function nextTodo(Todo $todo, CarbonImmutable $today): array
    {
        // 今日から期限までの日数。過ぎていればマイナス
        $days = $todo->due_date === null ? null : (int) $today->diffInDays($todo->due_date);

        return [
            'title' => $todo->title,
            'due_on' => $todo->due_date?->format('n/j'),
            'due_in' => match (true) {
                $days === null => null,
                $days < 0 => abs($days).'日すぎ',
                $days === 0 => '今日',
                default => "あと{$days}日",
            },
            'urgency' => CaseDetails::todoUrgency($todo),
        ];
    }

    /** @return array<string, string> */
    private static function message(Message $message): array
    {
        return [
            'id' => $message->id,
            'occurred_at' => DisplayDate::dateTime($message->occurred_at),
            // 相手。向きだけだと、管理会社への送信を、お客さんに返信ずみと見まちがえる
            'counterpart' => $message->counterpart->label(),
            'direction' => $message->direction->label(),
            'body' => mb_strlen($message->body) > self::MESSAGE_LENGTH
                ? mb_substr($message->body, 0, self::MESSAGE_LENGTH).'...'
                : $message->body,
        ];
    }
}
