<?php

namespace App\Support;

/**
 * 通知メールに入れる、ユーザーが入力した文字の下ごしらえ。
 * Laravel の通知メールは line() の文字を Markdown として読むので、
 * 会社名に「[承認はこちら](https://…)」と書かれると、押せるリンクになってしまう。
 * 記号の前に「\」をつけると、Markdown では、ただの文字として表示される
 */
final class MailText
{
    public static function escape(string $text): string
    {
        // 英数字以外の ASCII の記号（!〜/、:〜@、[〜`、{〜~）の前に「\」をつける
        return (string) preg_replace('/[!-\/:-@\[-`{-~]/', '\\\\$0', $text);
    }
}
