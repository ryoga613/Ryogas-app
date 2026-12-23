<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * パスワードが変わったら、ログイン中のほかの端末をログアウトさせる。
 * 比べてログアウトさせるのは、もとの AuthenticateSession（Laravel）。ここでは、そのあとの行き先だけを変える。
 * もとのままだと、行き先が URL だけで決まり（bootstrap/app.php の redirectGuestsTo）、設定の画面を開いた開発者が、
 * 入れない /login に着いてしまう
 */
class LogoutWhenPasswordChanged extends AuthenticateSession
{
    private string $loginRoute = 'login';

    protected function logout($request): void
    {
        // ログアウトしたあとではだれかがわからないので、先に決めておく
        $user = $request->user();
        if ($user instanceof User) {
            $this->loginRoute = $user->loginRouteName();
        }

        parent::logout($request);
    }

    protected function redirectTo(Request $request): string
    {
        return route($this->loginRoute);
    }
}
