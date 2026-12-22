<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 開発者の画面（/developer/*）は、開発者だけが開ける（ルートで使う名前は developer）。
 * 全部の会社が見える画面なので、「開発者なら通す、それ以外は全部 403」と書く
 * （「営業なら止める」と書くと、あとで役割が増えたとき、新しい役割が通ってしまうため）。
 * can-use-app のあとにつける（止められた開発者は、先に can-use-app でログアウトされる）
 */
class EnsureDeveloper
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_developer) {
            abort(403);
        }

        return $next($request);
    }
}
