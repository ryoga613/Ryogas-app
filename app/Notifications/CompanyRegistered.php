<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 新しい会社が登録されたことを、開発者に知らせるメール（画面モックの16章）。
 * キューにはせず、その場で送る（本番の準備の Task 33 で見直す）
 */
class CompanyRegistered extends Notification
{
    public function __construct(
        private readonly Company $company,
        private readonly User $admin,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("新しい会社の登録：{$this->company->name}")
            ->line('新しい会社が登録されました。内容を確かめて、承認してください。')
            // 入力された文字は、Markdown として読まれないように MailText::escape を通す
            ->line('会社名：'.MailText::escape($this->company->name))
            ->line('宅建業の免許番号：'.MailText::escape($this->company->license_number))
            ->line('管理者：'.MailText::escape($this->admin->name).'（'.MailText::escape($this->admin->email).'）')
            // 開発者用画面は Task 9 で作る
            ->action('開発者用画面を開く', url('/developer/companies'))
            ->line('このメールは送信専用です');
    }
}
