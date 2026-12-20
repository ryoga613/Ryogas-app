<?php

namespace App\Actions\Company;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\MemberJoinRequested;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 社員が会社コードで会社に参加する。承認待ちの営業として作り、
 * 本人に確認メール、その会社の管理者全員に「参加の申請」を知らせる
 */
final class JoinCompany
{
    /** @param array<string, mixed> $input 入力チェックを通った値（join_code・name・email・password）。join_code は大文字にしてある */
    public function handle(array $input): User
    {
        $company = $this->findActiveCompany($input['join_code']);

        $member = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        // 所属・役割・状態は $fillable にないので、1つずつ代入する
        $member->company_id = $company->id;
        $member->role = UserRole::Sales;
        $member->status = UserStatus::Pending;

        try {
            // 作るのは users の1行だけなので、トランザクションはいらない
            $member->save();
        } catch (UniqueConstraintViolationException $e) {
            // 同時に2回送られて、2回目が入力チェックをすり抜けたとき（RegisterCompany と同じ）
            if (User::query()->where('email', $input['email'])->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('validation.unique', ['attribute' => 'メールアドレス']),
                ]);
            }

            throw $e;
        }

        // メールの送信に失敗しても、参加は確定しているので、ログインと確認画面への移動までは必ず済ませる。
        // 失敗はログに残す（report）。確認メールは画面から送り直せ、承認待ちの社員は社員タブに出る
        try {
            event(new Registered($member)); // 確認メールを送る
        } catch (Throwable $e) {
            report($e);
        }

        try {
            Notification::send(
                User::query()
                    ->where('company_id', $company->id)
                    ->where('role', UserRole::Admin)
                    ->where('status', UserStatus::Active)
                    ->get(),
                new MemberJoinRequested($member),
            );
        } catch (Throwable $e) {
            report($e);
        }

        return $member;
    }

    /**
     * 会社コードから、参加できる会社をさがす。見つからなければ join_code の入力エラーにする
     *
     * @throws ValidationException
     */
    private function findActiveCompany(string $joinCode): Company
    {
        // TODO(あなたが書く): 会社コードが $joinCode で、利用中（CompanyStatus::Active）の会社を1つさがす。
        // 見つからないときは、join_code の入力エラーとして
        // 「この会社コードは見つかりません。管理者に確かめてください」を出す。
        // ・承認待ち（Pending）・停止中（Suspended）の会社も「見つからない」と同じあつかいにする
        //   （「停止中です」と出すと、そのコードが本物だと外の人にわかってしまうため）
        // ・エラーの出し方は、上の handle() の ValidationException::withMessages([...]) が参考になる
        throw new \LogicException('まだ書いていません');
    }
}
