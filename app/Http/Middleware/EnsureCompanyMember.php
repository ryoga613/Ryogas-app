<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 会社の画面（ホーム・案件など）に来た開発者を、開発者の画面へ移す（ルートで使う名前は company-member）。
 * 開発者は会社に入っていないので、会社の画面を開いても使うものがない。
 * can-use-app のあとにつける（使えない人は、先に can-use-app で止まる）。
 * 設定の画面（プロフィール・パスワード）にはつけない。開発者も自分の設定は変えたいため
 */
class EnsureCompanyMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_developer) {
            return redirect()->route('developer.companies');
        }

        return $next($request);
    }
}
