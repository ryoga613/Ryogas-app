<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Members\ChangeEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CorrectEmailRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

// 確認メールの画面で、打ちまちがえたメールアドレスを直す。
// 会社を登録したばかりの社長や、参加を申し込んだばかりの社員は、プロフィールを開けないので、ここで直す
class CorrectEmailController extends Controller
{
    public function __invoke(CorrectEmailRequest $request, #[CurrentUser] User $user, ChangeEmail $changeEmail): RedirectResponse
    {
        $email = $request->validated('email');
        $sentStatus = $email === $user->email ? 'verification-link-sent' : 'verification-email-changed';

        $mailSent = $changeEmail->handle($user, $email, onlyIfUnverified: true);

        // 確認が済んだ人は、ここでは変えられない（プロフィールから変える）。
        // ほぼ同時に別のタブで確認が終わることもあるので、ChangeEmail が読み直した、最新の状態で見る
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        // 文は pages/auth/verify-email.tsx にある
        return redirect()->route('verification.notice')->with('status', $mailSent ? $sentStatus : 'verification-mail-failed');
    }
}
