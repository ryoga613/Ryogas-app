<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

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
            // 件名には、入力された会社名を入れない（MemberJoinRequested と同じ理由。名前や会社名は本文だけに出す）
            ->subject('新しい会社の登録がありました')
            ->line('新しい会社が登録されました。内容を確かめて、承認してください。')
            // 入力された文字は MailText::escape を通し、行を HtmlString で包む（くわしくは MailText のコメント）
            ->line(new HtmlString('会社名：'.MailText::escape($this->company->name)))
            ->line(new HtmlString('宅建業の免許番号：'.MailText::escape($this->company->license_number)))
            ->line(new HtmlString('管理者：'.MailText::escape($this->admin->name).'（'.MailText::escape($this->admin->email).'）'))
            // 開発者用画面は Task 9 で作る
            ->action('開発者用画面を開く', url('/developer/companies'))
            ->line('このメールは送信専用です');
    }
}
