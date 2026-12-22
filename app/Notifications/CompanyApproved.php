<?php

namespace App\Notifications;

use App\Models\Company;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * 会社が承認されて使えるようになったことを、その会社の管理者に知らせるメール（画面モックの16章）。
 * キューにはせず、その場で送る（本番の準備の Task 33 で見直す）
 */
class CompanyApproved extends Notification
{
    public function __construct(private readonly Company $company) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            // 件名には、入力された会社名を入れない（MemberJoinRequested と同じ理由）
            ->subject('ご利用の準備ができました')
            ->line('会社の登録が承認されました。ログインして、お使いいただけます。')
            // 入力された文字は MailText::escape を通し、行を HtmlString で包む（くわしくは MailText のコメント）
            ->line(new HtmlString('会社名：'.MailText::escape($this->company->name)))
            ->line(new HtmlString('会社コード：'.MailText::escape($this->company->join_code)))
            ->line('社員の方は、会員登録の画面でこの会社コードを入れると、参加を申請できます。社外の人には教えないでください。')
            ->action('ログインする', route('login'))
            ->line('このメールは送信専用です');
    }
}
