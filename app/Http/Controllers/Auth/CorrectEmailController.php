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
        // 確認が済んだ人は、プロフィールから変える（使える人だけが開ける）
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        $email = $request->validated('email');
        $sentStatus = $email === $user->email ? 'verification-link-sent' : 'verification-email-changed';

        // 文は pages/auth/verify-email.tsx にある
        return redirect()->route('verification.notice')
            ->with('status', $changeEmail->handle($user, $email) ? $sentStatus : 'verification-mail-failed');
    }
}
