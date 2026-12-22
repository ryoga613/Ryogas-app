<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * アプリを使える人だけを通す（ルートで使う名前は can-use-app）。
 * 使えるのは、status が active で、開発者か、会社が active の人（User::canUseApp）。
 * 使えない人は、コントローラーに届く前に止める。画面を開くたびに DB の最新の状態で見るので、
 * ログイン中に止められた人も、次に画面を開いたときに止まる。
 *
 * - 承認待ち・会社の承認待ち・会社の停止（待てば使える）：「承認を待っています」の画面（/pending）へ移す
 * - 本人が停止・却下・報告された人、pending・停止の開発者（待っても使えない）：ログアウトさせて、ログイン画面で理由を出す
 */
class EnsureUserCanUseApp
{
    public const UNUSABLE_MESSAGE = 'このアカウントは使えません。会社の管理者に連絡してください。';

    // 開発者は会社に入っていないので、「会社の管理者に」は出さない
    public const DEVELOPER_UNUSABLE_MESSAGE = 'このアカウントは使えません。';

    // ログインのとき（LoginRequest）も、同じ文を出す
    public static function unusableMessage(bool $isDeveloper): string
    {
        return $isDeveloper ? self::DEVELOPER_UNUSABLE_MESSAGE : self::UNUSABLE_MESSAGE;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->canUseApp()) {
            return $next($request);
        }

        if ($user instanceof User && $user->pendingReason() !== null) {
            return redirect()->route('pending');
        }

        // どのログイン画面へ移すかは、ログアウトの前に決める（ルートに auth がついているので、$user はいつもいる）
        $loginRoute = $user instanceof User ? $user->loginRouteName() : 'login';
        $message = self::unusableMessage($user instanceof User && $user->is_developer);

        // 待っても使えない人：ログアウトの画面（AuthenticatedSessionController::destroy）と同じ3つで、
        // ログインの印（セッション）を消して作り直す。消したあとの新しいセッションに、理由の文を入れる。
        // 理由は account_error という名前で渡し、ログイン画面が props で受け取って赤い文字で出す。
        // - status で渡すと、「パスワードを再設定しました」などと同じ緑の文字になり、うまくいったように見える
        // - 入力エラー（withErrors）で渡すと、ログイン画面の useForm は自分のフォームを送ったときのエラーしか見ないので、
        //   ほかの画面から移ってきたとき（いちばん多い「使っている途中で止められた」場面）に文が出ない
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($loginRoute)->with('account_error', $message);
    }
}
