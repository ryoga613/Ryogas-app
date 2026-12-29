<?php

namespace App\Support;

use App\Enums\CaseStatus;
use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Enums\TodoSource;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\CaseStatusHistory;
use App\Models\CostEstimate;
use App\Models\CustomerCase;
use App\Models\CustomerWish;
use App\Models\Message;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 案件詳細の画面に渡すデータを作る。
 * 画面に送ったものは、出していなくてもブラウザの中身を見れば読めるので、モデルをそのまま渡さず、使う項目だけを書く
 */
final class CaseDetails
{
    /** @return array<string, mixed> */
    public static function props(CustomerCase $case, User $user): array
    {
        // 合い札は、必ずほかのデータより先に作る。あとに作ると、その間にほかの人が変えたとき、
        // 「古い内容と新しい合い札」の組になり、古い内容で上書きしても気づけない
        $versions = [
            'basics' => CaseVersion::basics($case),
            'wish' => CaseVersion::wish($case),
            'assignees' => CaseVersion::assignees($case),
        ];
        self::load($case);

        return [
            'versions' => $versions,
            'case' => [
                'id' => $case->id,
                'nickname' => $case->nickname,
                'referral_source' => $case->referral_source,
                'memo' => $case->memo,
                'status' => $case->status->value,
                'viewing_date' => DisplayDate::date($case->viewing_date),
                // 画面を開いたときの内見日。「内見」に進めるときに送り返してもらい、ほかの人が変えていないかを確かめる
                'viewing_date_seen' => $case->viewing_date?->toDateString(),
                // 「内見」に進めるときに、欄に入れておく日付。過ぎた日付は入れない
                'viewing_date_input' => $case->viewing_date?->lt(today()) ? null : $case->viewing_date?->toDateString(),
                'has_new_contact' => $case->has_new_contact,
            ],
            'statuses' => self::options(CaseStatus::cases()),
            'assignees' => self::assignees($case),
            'wishes' => $case->wishes->map(fn (CustomerWish $wish): array => [
                ...$wish->only(['id', 'budget', 'area', 'layout', 'move_in_timing', 'must_haves']),
                'created_on' => DisplayDate::date($wish->created_at),
                'creator_name' => $wish->creator?->name,
            ]),
            'statusHistories' => $case->statusHistories->map(self::statusHistory(...)),
            ...self::todos($case),
            'messages' => $case->messages->map(fn (Message $message): array => self::message($message, $user)),
            'applications' => $case->applications->map(self::application(...)),
            'costEstimates' => $case->costEstimates->map(self::costEstimate(...)),
        ];
    }

    /** @return array<string, mixed> 直すときに使うもの */
    public static function editOptions(CustomerCase $case, User $user): array
    {
        return [
            'members' => AssignableMembers::for($user),
            'manualTargets' => CaseStatus::manualTargets(),
            'messageOptions' => [
                'counterpart' => self::options(Counterpart::cases()),
                'direction' => self::options(MessageDirection::cases()),
                'channel' => self::options(MessageChannel::handwritten()),
            ],
            // ボタンを出すかどうかにだけ使う。本当に守っているのは、ルートの ->can(...)
            'can' => ['update' => $user->can('update', $case), 'delete' => $user->can('delete', $case)],
            // 担当でなくても見られるか。営業が自分を担当から外すとき、先に「見られなくなる」と確かめるために使う
            'canSeeAllCases' => $user->isAdmin(),
        ];
    }

    /**
     * @param  list<CaseStatus|Counterpart|MessageDirection|MessageChannel>  $cases
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $cases): array
    {
        return array_map(fn (CaseStatus|Counterpart|MessageDirection|MessageChannel $case): array => [
            'value' => $case->value, 'label' => $case->label(),
        ], $cases);
    }

    // 名前などを1件ずつ DB に聞かないように、まとめて読んでおく
    private static function load(CustomerCase $case): void
    {
        $case->load([
            'assignees',
            'wishes' => fn (HasMany $wishes) => $wishes->with('creator')->latest('id'), // いちばん上が、今の条件
            'statusHistories.changer',
            'todos',
            'messages.creator',
            // お客さんの個人情報（answers）とフォームの鍵（form_token）は、DB からも読まない
            'applications' => fn (HasMany $applications) => $applications
                ->select(['id', 'customer_case_id', 'property_id', 'status', 'method', 'sent_at', 'result_at'])
                ->with('property')->latest('id'),
            'costEstimates' => fn (HasMany $estimates) => $estimates->latest('id'),
        ]);
    }

    /** @return array<string, mixed> */
    private static function statusHistory(CaseStatusHistory $history): array
    {
        return [
            'id' => $history->id,
            'from' => $history->from_status?->label(),
            'to' => $history->to_status->label(),
            'note' => $history->note,
            'changed_at' => $history->created_at === null ? null : DisplayDate::dateTime($history->created_at),
            'changer_name' => $history->changer?->name,
        ];
    }

    /** @return array<string, mixed> */
    private static function message(Message $message, User $user): array
    {
        return [
            'id' => $message->id,
            'occurred_at' => DisplayDate::dateTime($message->occurred_at),
            'direction' => $message->direction->label(),
            'channel' => $message->channel->label(),
            'counterpart' => $message->counterpart->label(),
            'body' => $message->body,
            'creator_name' => $message->creator?->name,
            // 直すときに欄に入れる値。直せない記録（ほかの人のもの・自動のもの）なら null
            'edit' => $message->isWrittenBy($user) ? [
                'counterpart' => $message->counterpart->value,
                'direction' => $message->direction->value,
                'channel' => $message->channel->value,
                'occurred_at' => $message->occurred_at->format('Y-m-d\TH:i'),
                'body' => $message->body,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function application(Application $application): array
    {
        return [
            'id' => $application->id,
            'property_name' => trim("{$application->property?->name} {$application->property?->room_number}"),
            'status' => $application->status->label(),
            'method' => $application->method->label(),
            'sent_on' => DisplayDate::date($application->sent_at),
            'result_on' => DisplayDate::date($application->result_at),
        ];
    }

    /** @return array<string, mixed> */
    private static function costEstimate(CostEstimate $estimate): array
    {
        return [
            'id' => $estimate->id,
            'property_name' => $estimate->property_name,
            'type' => $estimate->type->label(),
            'total' => $estimate->total,
            'move_in_on' => DisplayDate::date($estimate->move_in_date),
            'sent_on' => DisplayDate::date($estimate->sent_at),
        ];
    }

    /** @return list<array<string, mixed>> 主担当が先 */
    private static function assignees(CustomerCase $case): array
    {
        return $case->assignees
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'is_primary' => (bool) $user->getRelationValue('pivot')?->is_primary,
                'is_usable' => $user->status === UserStatus::Active,
            ])
            ->sortByDesc('is_primary')
            ->values()->all();
    }

    /** @return array<string, mixed> 終わっていないやること1つ。ホームの一覧（HomePage）でも、同じ形で渡す */
    public static function openTodo(Todo $todo): array
    {
        return [
            'id' => $todo->id,
            'title' => $todo->title,
            'due_on' => DisplayDate::date($todo->due_date),
            'urgency' => self::todoUrgency($todo),
            // ここから下は、直すときに使う
            'due_date' => $todo->due_date?->toDateString(),
            'is_manual' => $todo->source === TodoSource::Manual,
            'version' => CaseVersion::todo($todo),
        ];
    }

    /** @return 'overdue'|'today'|null 期限の色分け */
    public static function todoUrgency(Todo $todo): ?string
    {
        return match (true) {
            $todo->due_date?->isToday() => 'today',
            $todo->due_date?->isPast() => 'overdue',
            default => null,
        };
    }

    /** @return array<string, list<array<string, mixed>>> */
    private static function todos(CustomerCase $case): array
    {
        [$completed, $open] = $case->todos->partition(fn (Todo $todo): bool => $todo->completed_at !== null);

        return [
            // 期限の早い順。期限なしは最後
            'openTodos' => $open
                ->sortBy(fn (Todo $todo): string => ($todo->due_date?->toDateString() ?? '9999-12-31').$todo->id)
                ->map(self::openTodo(...))
                ->values()->all(),
            'completedTodos' => $completed
                ->sortByDesc('completed_at')
                ->map(fn (Todo $todo): array => [
                    'id' => $todo->id,
                    'title' => $todo->title,
                    'completed_on' => DisplayDate::date($todo->completed_at),
                ])
                ->values()->all(),
        ];
    }
}
