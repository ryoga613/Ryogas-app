<?php

namespace App\Enums;

// 申込みの状態
enum ApplicationStatus: string
{
    case Preparing = 'preparing';
    case AwaitingForm = 'awaiting_form';
    case FormSubmitted = 'form_submitted';
    case Sent = 'sent';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Canceled = 'canceled';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Preparing => '準備中',
            self::AwaitingForm => '入力待ち',
            self::FormSubmitted => '入力済み',
            self::Sent => '送付済み',
            self::Approved => '審査OK',
            self::Rejected => '審査NG',
            self::Canceled => '取り消し',
        };
    }

    // 申込みフォームの URL を出せるか（管理会社に送る前だけ）
    public function canIssueLink(): bool
    {
        return $this->isBeforeSending();
    }

    // 申込みを取り消せるか（管理会社に送る前だけ）
    public function canCancel(): bool
    {
        return $this->isBeforeSending();
    }

    // 管理会社にまだ送っていない段階か
    private function isBeforeSending(): bool
    {
        return in_array($this, [self::Preparing, self::AwaitingForm, self::FormSubmitted], true);
    }
}
