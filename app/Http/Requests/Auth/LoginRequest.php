<?php

namespace App\Http\Requests\Auth;

use App\Http\Middleware\EnsureUserCanUseApp;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * 次の3つを上から順に確かめて、全部合っていればログインさせる。
     * 1. その入口を使う人か：メールアドレスが合い、/developer/login（$asDeveloper が true）なら開発者、/login なら開発者でない人
     * 2. パスワード
     * 3. 本人の状態：停止・却下・報告された人は入れない
     *
     * @throws ValidationException
     */
    public function authenticate(bool $asDeveloper = false): void
    {
        $this->ensureIsNotRateLimited();

        // 入口がちがう人は、パスワードちがいと同じ扱いにする（その人が開発者かどうかを教えないため）
        $credentials = [...$this->only('email', 'password'), 'is_developer' => $asDeveloper];
        // 開発者は全部の会社が見えるので、「ログインしたままにする」は使わせない
        $remember = ! $asDeveloper && $this->boolean('remember');
        $isUnusable = false;

        // attemptWhen：パスワードが合ったあとに、2つめの関数で、ログインさせてよいかを決められる。
        // パスワードが合った人にだけ、止められていることを伝えるため、パスワードのあとに見る
        $loggedIn = Auth::attemptWhen($credentials, function (User $user) use (&$isUnusable): bool {
            $isUnusable = ! $user->canLogIn();

            return ! $isUnusable;
        }, $remember);

        if (! $loggedIn) {
            // 失敗の回数は、2つの入口で合わせて数える（throttleKey は入口で変わらない）
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => $isUnusable ? EnsureUserCanUseApp::unusableMessage($asDeveloper) : __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        // チェックなしなら、前に残っていた「ログインしたままにする」のクッキーを消す。残しておくと、
        // パスワードを変えたとき（PasswordController）に「使っている人」とまちがえて、有効なクッキーを渡してしまう
        $recallerName = Auth::guard('web')->getRecallerName();
        if (! $remember && $this->hasCookie($recallerName)) {
            Cookie::queue(Cookie::forget($recallerName));
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
