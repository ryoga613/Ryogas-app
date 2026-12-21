<?php

namespace App\Http\Controllers;

use App\Actions\Company\SendJoinRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

// 「承認を待っています」の画面の「管理者にもう一度知らせる」。メール認証のときに送れなかった人が使う
class ResendJoinRequestController extends Controller
{
    public function __invoke(Request $request, SendJoinRequest $sendJoinRequest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 送れるのは、承認待ちの社員だけ（会社が止められていたら、管理者は承認できないので送らない）
        if ($user->pendingReason() !== 'member_pending') {
            abort(403);
        }

        // 管理者にメールを送りつけられないよう、1人1時間に3回まで。
        // throttle ミドルウェアだと 429 のエラー画面になるので、ここで数えて、画面の文で知らせる。
        // 「数を確かめてから足す」だと、同時にたくさん送られたとき、全部が確かめるところを通ってしまう。
        // 先に足して（hit は1回で数を足して返す）、その数で決める
        if (RateLimiter::hit('join-request:'.$user->id, 60 * 60) > 3) {
            return redirect()->route('pending')->with('status', 'join-request-throttled');
        }

        $status = $sendJoinRequest->handle($user) ? 'join-request-sent' : 'join-request-failed';

        return redirect()->route('pending')->with('status', $status);
    }
}
