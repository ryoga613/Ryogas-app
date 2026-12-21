<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * アプリを使える人だけを通す（ルートで使う名前は can-use-app）。
 * 使えるのは、status が active で、開発者か、会社が active の人（User::canUseApp）。
 * 使えない人は、コントローラーに届く前に止める。
 *
 * - 承認待ち・会社の停止（待てば使える）：「承認を待っています」の画面（/pending）へ移す
 * - 本人が停止・却下・報告された人：今は 403。Task 8 でログアウトさせる形に変える
 */
class EnsureUserCanUseApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->canUseApp()) {
            return $next($request);
        }

        if ($user instanceof User && $user->pendingReason() !== null) {
            return redirect()->route('pending');
        }

        abort(403);
    }
}
