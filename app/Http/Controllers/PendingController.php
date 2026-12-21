<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// 「承認を待っています」の画面（/pending）。承認待ちの社員・会社が承認待ちの社長・会社が止められた人が見る
class PendingController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 使える人がこの画面を開いたら、ふつうの画面へ
        if ($user->canUseApp()) {
            return redirect()->route('dashboard');
        }

        $reason = $user->pendingReason();

        // 本人が停止・却下・報告された人は、待っても使えるようにならないので、この画面は出さない。
        // dashboard へ移すと、その入口の can-use-app がログアウトさせて、理由を出す（ログアウトの処理を2か所に書かないため）
        if ($reason === null) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/pending', [
            'state' => $reason,
            'companyName' => $user->company?->name,
            // 「お問い合わせ：〇〇」に出すアドレス。設定がなければ null で、その行は出さない
            'contactEmail' => config('app.contact_email'),
            // 参加の申請を送れたか（join-request-sent / join-request-failed）。送ったすぐあとだけ入っている
            'status' => $request->session()->get('status'),
        ]);
    }
}
