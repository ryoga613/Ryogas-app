<?php

namespace App\Actions\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CompanyRegistered;
use App\Support\JoinCode;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * はじめて使う会社を登録する。会社（承認待ち）・管理者・会社の設定を作り、
 * 本人に確認メール、開発者全員に「新しい会社の登録」を知らせる
 */
final class RegisterCompany
{
    public function __construct(private readonly CreateCompanyDefaults $createCompanyDefaults) {}

    /** @param array<string, mixed> $input 入力チェックを通った値（company_name・license_number・name・email・password） */
    public function handle(array $input): User
    {
        // 会社・管理者・設定は、どれか1つでも失敗したら全部なかったことにする
        try {
            [$company, $admin] = $this->create($input);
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

        // 知らせは、登録が確定してから出す（途中で失敗したのに、メールだけ届くことがないように）。
        // メールの送信に失敗しても、登録は確定しているので、ログインと確認画面への移動までは必ず済ませる。
        // 失敗はログに残す（report）。確認メールは画面から送り直せ、承認待ちの会社は開発者用画面に出る
        try {
            event(new Registered($admin)); // 確認メールを送る
        } catch (Throwable $e) {
            report($e);
        }

        try {
            Notification::send(
                User::query()->where('is_developer', true)->get(),
                new CompanyRegistered($company, $admin),
            );
        } catch (Throwable $e) {
            report($e);
        }

        return $admin;
    }

    /**
     * 会社・管理者・設定を、1つのトランザクションで作る
     *
     * @param  array<string, mixed>  $input
     * @return array{Company, User}
     */
    private function create(array $input): array
    {
        return DB::transaction(function () use ($input): array {
            $company = Company::query()->create([
                'name' => $input['company_name'],
                'license_number' => $input['license_number'],
                'join_code' => JoinCode::generate(),
                'status' => CompanyStatus::Pending,
            ]);

            $admin = new User([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            // 所属・役割・状態は $fillable にないので、1つずつ代入する
            $admin->company_id = $company->id;
            $admin->role = UserRole::Admin;
            $admin->status = UserStatus::Active;
            $admin->save();

            $this->createCompanyDefaults->handle($company);

            return [$company, $admin];
        });
    }
}
