<?php

namespace App\Support;

/**
 * 通知メールに入れる、ユーザーが入力した文字の下ごしらえ。
 * Laravel の通知メールは line() の文字を Markdown として読むので、
 * 会社名に「[承認はこちら](https://…)」と書かれると、押せるリンクになってしまう。
 *
 * 英数字以外の ASCII の記号を、HTML の番号の形（[ → &#91;）にする。
 * 番号の形は Markdown では「ただの文字」として読まれ、HTML 版でも文字だけの版でも、もとの記号で表示される。
 * 使うときは、行を new HtmlString(...) で包んで line() に渡す（包まないと & がもう一度書きかえられて化ける）。
 * 包んだ行に入れてよいのは、この関数を通した値と、自分で書いた文字だけ
 */
final class MailText
{
    public static function escape(string $text): string
    {
        // 英数字以外の ASCII の記号（!〜/、:〜@、[〜`、{〜~）を &#番号; にする
        return (string) preg_replace_callback(
            '/[!-\/:-@\[-`{-~]/',
            fn (array $m): string => '&#'.ord($m[0]).';',
            $text,
        );
    }
}
