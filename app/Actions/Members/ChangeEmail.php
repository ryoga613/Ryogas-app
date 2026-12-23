<?php

namespace App\Actions\Members;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 本人が、自分のメールアドレスを変える。変えたら「未確認」に戻し、新しいアドレスに確認メールを送る。
 * プロフィールの画面と、確認メールの画面（打ちまちがえを直す）から呼ぶ
 */
final class ChangeEmail
{
    /** @return bool 確認メールを送れたら true（送れなくても、アドレスは変わっている） */
    public function handle(User $user, string $email): bool
    {
        try {
            DB::transaction(function () use ($user, $email): void {
                // 手元の $user は、画面を開いたときのもの。そのあとに前のアドレスの確認が終わっていると、
                // 「未確認のまま変わっていない」と思いこんで email だけを保存し、
                // 新しいアドレスが、確かめていないのに確認済みになる。ロックして読み直せば、必ず未確認に戻せる
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                $locked->email = $email;
                $locked->email_verified_at = null;
                $locked->save();
            });
        } catch (UniqueConstraintViolationException) {
            // 入力チェックのあと、保存の前に、ほかの人が同じアドレスで登録したとき
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'メールアドレス']),
            ]);
        }

        $user->refresh();

        // 送るのに失敗しても、変えたことは残し、ログに書く。どちらの画面からも送り直せる
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
