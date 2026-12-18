<?php

namespace App\Enums;

// 自動で入るやることの種類（todo_deadline_rules.key）。文言の全文は config/status_todos.php に持つ
enum TodoKey: string
{
    case Hearing = 'hearing';
    case Proposal = 'proposal';
    case ViewingSchedule = 'viewing_schedule';
    case ViewingFollowup = 'viewing_followup';
    case ApplyForm = 'apply_form';
    case FormSubmitted = 'form_submitted';
    case Screening = 'screening';
    case Contract = 'contract';
    case Rejected = 'rejected';
    case MovedIn = 'moved_in';

    // 画面に出す表示名
    // phpcs:ignore Generic.Metrics.CyclomaticComplexity -- 値が10個あるので match の分かれ道が多いだけで、処理は複雑ではない
    public function label(): string
    {
        return match ($this) {
            self::Hearing => '希望条件を聞く',
            self::Proposal => '物件を提案して初期費用の概算を送る',
            self::ViewingSchedule => '内見の日程を決める',
            self::ViewingFollowup => '内見の感想を聞く',
            self::ApplyForm => '申込みフォームの URL を送る',
            self::FormSubmitted => '申込み内容を確認して管理会社に送る',
            self::Screening => '審査結果を確認する',
            self::Contract => '初期費用の確定と重要事項説明の日程',
            self::Rejected => '別の物件を提案する',
            self::MovedIn => '入居後の様子を聞く',
        };
    }
}
