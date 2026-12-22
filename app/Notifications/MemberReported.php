<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * 参加を申し込んだ人が「知らない人」と報告されたことを、開発者に知らせるメール（画面モックの16章）。
 * キューにはせず、その場で送る（本番の準備の Task 33 で見直す）
 */
class MemberReported extends Notification
{
    public function __construct(
        private readonly User $member,
        private readonly Company $company,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            // 件名には、入力された名前を入れない（MemberJoinRequested と同じ理由）
            ->subject('知らない人の報告がありました')
            ->line('参加を申し込んだ人が、会社の管理者に「知らない人」と報告されました。このメールアドレスは、登録できないようにしてあります。')
            // 入力された文字は MailText::escape を通し、行を HtmlString で包む（くわしくは MailText のコメント）
            ->line(new HtmlString('会社名：'.MailText::escape($this->company->name)))
            ->line('申請日時：'.$this->member->created_at?->format('Y/n/j H:i'))
            ->line(new HtmlString('名前：'.MailText::escape($this->member->name)))
            ->line(new HtmlString('メールアドレス：'.MailText::escape($this->member->email)))
            ->action('止めたメールアドレスを開く', route('developer.blocked-emails'))
            ->line('このメールは送信専用です');
    }
}
