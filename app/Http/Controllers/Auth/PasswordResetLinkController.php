<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the password reset link request page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
            // 開発者用のログイン画面から来たか。「ログインに戻る」の行き先を選ぶためだけに使う（だれでも URL に書けるので、権限には使わない）
            'fromDeveloper' => $request->query('from') === 'developer',
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        Password::sendResetLink(
            $request->only('email')
        );

        // 登録があるかどうかを教えないため、送っても送らなくても同じ文を出す
        return back()->with('status', '登録のあるメールアドレスなら、再設定のメールを送りました。');
    }
}
