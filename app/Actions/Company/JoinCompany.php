<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 社員が会社コードで会社に参加する。営業・承認待ちの社員を作り、本人に確認メールを送る。
 * 管理者への「参加の申請」は、本人がメール認証を済ませたときに SendJoinRequest で送る（VerifyEmailController から呼ぶ）
 */
final class JoinCompany
{
    /** @param array<string, mixed> $input 入力チェックを通った値（join_code・name・email・password） */
    public function handle(array $input): User
    {
        try {
            $member = DB::transaction(fn (): User => $this->create($input));
        } catch (UniqueConstraintViolationException $e) {
            // 同時に2回送られると、どちらも入力チェック（同じメールの人がいないか）を通り、
            // 2回目の保存が DB のユニーク制約で止まる。メールアドレスが原因なら、入力のエラーとして返す
            if (User::query()->where('email', $input['email'])->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('validation.unique', ['attribute' => 'メールアドレス']),
                ]);
            }

            throw $e;
        }

        // 確認メールは、参加が確定してから出す。送信に失敗しても、ログインと確認画面への移動までは済ませる
        // （確認画面から送り直せる）
        try {
            event(new Registered($member));
        } catch (Throwable $e) {
            report($e);
        }

        return $member;
    }

    /** @param array<string, mixed> $input */
    private function create(array $input): User
    {
        // 会社は、保存の直前に探す。入力チェックのときに探すと、保存までの間に
        // 会社コードの作り直しや会社の停止があったとき、通りぬけてしまうため
        $company = Company::query()
            ->where('join_code', $input['join_code'])
            ->where('status', CompanyStatus::Active)
            ->first();

        // 承認待ち・停止中の会社のコードも、見つからないときと同じ文にする（会社の状態を外に知らせないため）
        if ($company === null) {
            throw ValidationException::withMessages([
                'join_code' => 'この会社コードは見つかりません。管理者に確かめてください',
            ]);
        }

        $member = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        // 所属・役割・状態は $fillable にないので、1つずつ代入する
        $member->company_id = $company->id;
        $member->role = UserRole::Sales;
        $member->status = UserStatus::Pending;
        $member->save();

        return $member;
    }
}
