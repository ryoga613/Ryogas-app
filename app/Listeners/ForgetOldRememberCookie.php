<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * 「ログインしたままにする」を頼まずにログインしたら、前に残っていたそのクッキーを消す。
 * 残しておくと、パスワードを変えたとき（Settings\PasswordController の logoutOtherDevices）に「使っている人」とまちがえられ、
 * 頼んでいない人にも有効なクッキーができてしまう。
 * Login は、ログインしたときに Laravel が出す知らせ（イベント）。ログインの画面からでも、会員登録からでも出るので、
 * 入口ごとに書かなくてすむ。このクラスは app/Listeners に置くだけで、handle の引数の型を見て、Laravel が自動でつなぐ
 */
class ForgetOldRememberCookie
{
    public function __construct(private readonly Request $request) {}

    public function handle(Login $event): void
    {
        $cookieName = Auth::guard('web')->getRecallerName();

        if (! $event->remember && $this->request->hasCookie($cookieName)) {
            Cookie::queue(Cookie::forget($cookieName));
        }
    }
}
