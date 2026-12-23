<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 本番以外（開発・テスト）では、Eloquent を厳しいモードにする。
        // - with() の書き忘れ（N+1 問題）をエラーにする
        // - $fillable にない列への代入を、黙って捨てずにエラーにする
        // - 読みこんでいない列を読もうとしたら、null を返さずにエラーにする
        // 本番では、お客さんの画面が止まらないように、ゆるいままにしておく。
        Model::shouldBeStrict(! $this->app->isProduction());

        // 操作ログの subject_type などに、クラス名ではなく短い名前を入れる（morph map）。
        // クラス名（App\Models\CustomerCase）で保存すると、あとでクラス名を変えたときに古い記録が読めなくなるため。
        // enforce なので、ここにないモデルを入れようとするとエラーになる（書き忘れに気づける）
        Relation::enforceMorphMap([
            'customer_case' => CustomerCase::class,
            'application' => Application::class,
            'company' => Company::class,
            'user' => User::class,
            'blocked_email' => BlockedEmail::class,
        ]);

        // パスワードの再設定メールのリンク。開発者に送るときだけ、開発者用の画面へ戻るための印（from=developer）をつける。
        // 印がつくのは本人に届くメールの中だけなので、ほかの人に開発者だとは伝わらない。
        // 開発者でない人の from は null。null の項目は URL に出ない
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
            'from' => $user->is_developer ? 'developer' : null,
        ]));
    }
}
