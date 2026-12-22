<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use App\Rules\NotBlockedEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * 開発者を作る。開発者は全部の会社が見えるので、画面からは作れず、サーバーに入れる人だけが、このコマンドで作る。
 *
 * パスワードは引数にせず、あとから聞く。引数にすると、ターミナルの履歴に残ってしまうため
 */
class MakeDeveloper extends Command
{
    /** @var string */
    protected $signature = 'user:make-developer {email : メールアドレス} {name : 名前}';

    /** @var string */
    protected $description = '開発者のアカウントを作る（パスワードはあとから聞く）';

    public function handle(): int
    {
        $input = [
            'email' => strtolower(trim($this->argument('email'))),
            'name' => trim($this->argument('name')),
            // secret：打った文字を画面に出さない
            'password' => $this->secret('パスワード'),
            'password_confirmation' => $this->secret('パスワード（もう一度）'),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class), new NotBlockedEmail],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], attributes: ['email' => 'メールアドレス', 'name' => '名前', 'password' => 'パスワード']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $developer = new User($validator->safe(['email', 'name', 'password']));
        // 権限にかかわる列は $fillable にないので、1つずつ代入する。
        // status の初期値は「承認待ち」なので、active を必ず入れる（入れないと、どの画面も使えない）
        $developer->is_developer = true;
        $developer->status = UserStatus::Active;
        // コマンドを使えるのはサーバーに入れる人だけなので、メール認証は済んだことにする
        $developer->email_verified_at = now();
        $developer->save();

        $this->info("開発者を作りました：{$developer->email}");

        return self::SUCCESS;
    }
}
