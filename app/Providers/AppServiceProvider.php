<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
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
    }
}
