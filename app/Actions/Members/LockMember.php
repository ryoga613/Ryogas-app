<?php

namespace App\Actions\Members;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * 社員の状態を変える前に、ロックして、操作する管理者と相手の今の状態を確かめる。
 * 必ず DB::transaction の中で呼ぶ（くわしくは LockAdmin と LockCompany のコメント）
 */
final class LockMember
{
    /**
     * @throws AuthorizationException 操作する人が、もう管理者として使えないとき（403）
     * @throws ValidationException 相手が $expected の状態でないとき（JSON なら 422、画面からなら、もとの画面にエラーを出す）
     */
    public static function in(UserStatus $expected, User $admin, User $member): User
    {
        LockAdmin::check($admin);

        $locked = User::query()->lockForUpdate()->findOrFail($member->id);

        if ($locked->status !== $expected) {
            throw ValidationException::withMessages([
                'member' => "この人は{$expected->label()}ではありません。画面を開き直して、今の状態を確かめてください",
            ]);
        }

        return $locked;
    }

    /**
     * 参加を申し込んだ人を、承認・報告する前に使う。承認待ちで、メール認証が済んでいる人だけを通す。
     *
     * 認証の前は、入れたメールアドレスが本人のものかわからない。
     * 他人のアドレスで申し込んだ人を報告すると、関係のない本人が、どの会社にも登録できなくなってしまう
     */
    public static function applicant(User $admin, User $member): User
    {
        $locked = self::in(UserStatus::Pending, $admin, $member);

        if (! $locked->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'member' => 'この人はメールアドレスの確認がまだ済んでいません。本人が確認を済ませるまで、承認も報告もできません',
            ]);
        }

        return $locked;
    }
}
