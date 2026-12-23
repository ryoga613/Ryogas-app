<?php

namespace App\Actions\Members;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 本人が、自分のメールアドレスを変える。変えたら「未確認」に戻し、新しいアドレスに確認メールを送る。
 * プロフィールの画面と、確認メールの画面（打ちまちがえを直す）から呼ぶ。
 * 終わると、$user は DB の最新の状態になる
 */
final class ChangeEmail
{
    /**
     * @param  bool  $onlyIfUnverified  もう確認済みの人なら、何も変えない（確認メールの画面から呼ぶとき）
     * @return bool 確認メールを送れなかったときだけ false（アドレスは変わっている）
     */
    public function handle(User $user, string $email, bool $onlyIfUnverified = false): bool
    {
        try {
            DB::transaction(fn () => $this->change($user, $email, $onlyIfUnverified));
        } catch (UniqueConstraintViolationException) {
            // 入力チェックのあと、保存の前に、ほかの人が同じアドレスで登録したとき
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'メールアドレス']),
            ]);
        }

        $user->refresh();
        if ($user->hasVerifiedEmail()) {
            return true;
        }

        // 送るのに失敗しても、変えたことは残し、ログに書く。どちらの画面からも送り直せる
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    private function change(User $user, string $email, bool $onlyIfUnverified): void
    {
        // 手元の $user は、画面を開いたときのもの。そのあとに、別のタブで確認が終わったり、アドレスが変わったりしているかも
        // しれないので、ロックして読み直し、最新の状態で決める
        $locked = User::query()->lockForUpdate()->findOrFail($user->id);

        // アドレスが同じなら、確認の状態を変えない（確認できたばかりの人を、未確認に戻さないため）
        if ($locked->email === $email || ($onlyIfUnverified && $locked->hasVerifiedEmail())) {
            return;
        }

        $locked->email = $email;
        $locked->email_verified_at = null;
        $locked->save();
    }
}
