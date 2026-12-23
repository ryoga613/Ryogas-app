<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        // ブラウザの履歴に残っている画面の中身を、読めなくする（履歴の鍵を捨てさせる。config/inertia.php の history）。
        // ログアウトの処理ではなくここに書くのは、停止された人・時間切れの人・ほかの端末でパスワードを変えた人も、必ずここに来るから
        Inertia::clearHistory();

        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            // 使えないアカウントでログアウトさせられたときの理由（EnsureUserCanUseApp が入れる）。赤い文字で出す
            'accountError' => $request->session()->get('account_error'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // ログインの前に開発者の画面を開こうとしていたら、その記録（url.intended）を消す。
        // ここから入るのは開発者でない人だけなので、そのまま進むと 403 の画面になってしまう
        $intended = $request->session()->get('url.intended');
        $intendedPath = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        if (is_string($intendedPath) && Str::is(['/developer', '/developer/*'], $intendedPath)) {
            $request->session()->forget('url.intended');
        }

        // 開発者はここからは入れない（Developer\LoginController）ので、行き先は会社の画面だけ。
        // 承認待ちの人もいったんここへ移り、その画面の入口（can-use-app）で、承認待ちの画面へ移る
        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // 開発者は、もう一度入れる開発者用のログイン画面へ。だれかは、ログアウトの前に見る
        $next = $request->user()?->is_developer ? route('developer.login', absolute: false) : '/';

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($next);
    }
}
