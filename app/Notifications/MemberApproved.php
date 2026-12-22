<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 参加が承認されて使えるようになったことを、本人に知らせるメール（画面モックの16章）。
 * キューにはせず、その場で送る（本番の準備の Task 33 で見直す）
 */
class MemberApproved extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('参加が承認されました')
            ->line('会社への参加が承認されました。ログインして、お使いいただけます。')
            ->action('ログインする', route('login'))
            ->line('このメールは送信専用です');
    }
}
