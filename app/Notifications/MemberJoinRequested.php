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
            // 件名は Markdown として読まれないので、そのまま入れてよい
            ->subject("参加の申請：{$this->member->name}さん")
            ->line('会社コードで参加の申請がありました。知っている人かどうか確かめて、承認してください。')
            // 入力された文字は MailText::escape を通し、行を HtmlString で包む（くわしくは MailText のコメント）
            ->line(new HtmlString('名前：'.MailText::escape($this->member->name)))
            ->line(new HtmlString('メールアドレス：'.MailText::escape($this->member->email)))
            // 社員の承認画面（会社設定の社員タブ）は Task 10 で作る
            ->action('社員の承認画面を開く', url('/settings/members'))
            ->line('このメールは送信専用です');
    }
}
