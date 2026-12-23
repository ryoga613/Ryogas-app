<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Company\SendJoinRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request, SendJoinRequest $sendJoinRequest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }

        // 「まだ認証していない」ときだけ、認証済みにする（1回の UPDATE で、確かめるのと書きかえるのを同時に行う）。
        // markEmailAsVerified() は条件なしで保存するので、リンクを同時に2回開くと、両方が上の if を通り、
        // 管理者に参加の申請が2回届いてしまうため。書きかえられた1回だけが、この先へ進む。
        // email も条件に入れるのは、リンクを開いている途中でアドレスが変わったとき、
        // まだ確かめていない新しいアドレスを、確認済みにしないため
        $changed = User::query()
            ->whereKey($user->id)
            ->where('email', $user->email)
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        if ($changed === 1) {
            $user->refresh();
            event(new Verified($user));

            // 承認待ちの社員なら、ここで管理者に「参加の申請」を送る。
            // 送れなかったら「承認を待っています」の画面で知らせて、そこから送り直せるようにする
            // （認証はもう済んだので、リンクを押し直しても、ここには来ないため）
            if ($user->pendingReason() === 'member_pending' && ! $sendJoinRequest->handle($user)) {
                return redirect()->route('pending')->with('status', 'join-request-failed');
            }
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
