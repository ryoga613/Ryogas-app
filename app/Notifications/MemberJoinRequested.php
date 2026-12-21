<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * 社員が会社コードで参加を申し込んだことを、その会社の管理者に知らせるメール（画面モックの16章）。
 * キューにはせず、その場で送る（本番の準備の Task 33 で見直す）
 */
class MemberJoinRequested extends Notification
{
    public function __construct(private readonly User $member) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            // 件名には、申請した人が入力した名前を入れない。件名はアプリの言葉に見えるので、
            // 名前に「至急：下記URLからログイン」のような文を書かれると、だましに使えてしまうため
            ->subject('参加の申請がありました')
            ->line('会社コードで、参加の申請がありました。知っている人か確かめて、承認してください。')
            // 入力された文字は MailText::escape を通し、行を HtmlString で包む（くわしくは MailText のコメント）
            ->line(new HtmlString('名前：'.MailText::escape($this->member->name)))
            ->line(new HtmlString('メールアドレス：'.MailText::escape($this->member->email)))
            // 社員タブは Task 10 で作る
            ->action('社員タブを開く', url('/settings/members'))
            ->line('このメールは送信専用です');
    }
}
