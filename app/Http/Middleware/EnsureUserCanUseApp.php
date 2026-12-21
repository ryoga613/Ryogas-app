<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * アプリを使える人だけを通す（ルートで使う名前は can-use-app）。
 * 使えるのは、status が active で、開発者か、会社が active の人（User::canUseApp）。
 * 承認待ち・停止中の人や、会社が止まっている人は、コントローラーに届く前に止める。
 *
 * 今は 403 を返すだけ。Task 8 で、承認待ちは /pending へ、停止中などはログアウトさせる形に変える
 */
class EnsureUserCanUseApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canUseApp()) {
            abort(403);
        }

        return $next($request);
    }
}
