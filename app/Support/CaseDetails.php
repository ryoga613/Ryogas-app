<?php

namespace App\Support;

use App\Enums\CaseStatus;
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
    public static function props(CustomerCase $case): array
    {
        self::load($case);

        return [
            'case' => [
                'id' => $case->id,
                'nickname' => $case->nickname,
                'referral_source' => $case->referral_source,
                'memo' => $case->memo,
                'status' => $case->status->value,
                'viewing_date' => DisplayDate::date($case->viewing_date),
                'has_new_contact' => $case->has_new_contact,
            ],
            'statuses' => array_map(fn (CaseStatus $status): array => ['value' => $status->value, 'label' => $status->label()], CaseStatus::cases()),
            'assignees' => self::assignees($case),
            'wishes' => $case->wishes->map(fn (CustomerWish $wish): array => [
                ...$wish->only(['id', 'budget', 'area', 'layout', 'move_in_timing', 'must_haves']),
                'created_on' => DisplayDate::date($wish->created_at),
                'creator_name' => $wish->creator?->name,
            ]),
            'statusHistories' => $case->statusHistories->map(self::statusHistory(...)),
            ...self::todos($case),
            'messages' => $case->messages->map(self::message(...)),
            'applications' => $case->applications->map(self::application(...)),
            'costEstimates' => $case->costEstimates->map(self::costEstimate(...)),
        ];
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
    private static function message(Message $message): array
    {
        return [
            'id' => $message->id,
            'occurred_at' => DisplayDate::dateTime($message->occurred_at),
            'direction' => $message->direction->label(),
            'channel' => $message->channel->label(),
            'counterpart' => $message->counterpart->label(),
            'body' => $message->body,
            'creator_name' => $message->creator?->name,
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

    /** @return array<string, list<array<string, mixed>>> */
    private static function todos(CustomerCase $case): array
    {
        [$completed, $open] = $case->todos->partition(fn (Todo $todo): bool => $todo->completed_at !== null);

        return [
            // 期限の早い順。期限なしは最後
            'openTodos' => $open
                ->sortBy(fn (Todo $todo): string => ($todo->due_date?->toDateString() ?? '9999-12-31').$todo->id)
                ->map(fn (Todo $todo): array => [
                    'id' => $todo->id,
                    'title' => $todo->title,
                    'due_on' => DisplayDate::date($todo->due_date),
                    'urgency' => match (true) {
                        $todo->due_date?->isToday() => 'today',
                        $todo->due_date?->isPast() => 'overdue',
                        default => null,
                    },
                ])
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
