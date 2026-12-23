<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Show the password reset page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            // 開発者に送ったメールのリンクから来たか。「やり直す」のリンクに引きつぐためだけに使う（だれでも URL に書けるので、権限には使わない）。
            // メールアドレスから開発者かを調べて渡すと、ほかの人にもわかってしまうので、URL の印だけを見る
            'fromDeveloper' => $request->query('from') === 'developer',
        ]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $loginRoute = 'login';

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request, &$loginRoute): void {
                // 開発者は、開発者用のログイン画面からしか入れない
                $loginRoute = $user->loginRouteName();

                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status === Password::PasswordReset) {
            return to_route($loginRoute)->with('status', __($status));
        }

        // 失敗の理由（トークンが無効・その人がいない）は分けずに、同じ文を返す。
        // $status の文をそのまま出すと、でたらめなトークンを送るだけで、そのメールアドレスの登録があるかがわかってしまう
        throw ValidationException::withMessages([
            'email' => [__('passwords.token')],
        ]);
    }
}
