<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;

// can-use-app：承認待ち・停止中の人や、会社が止まっている人は、設定の画面（プロフィールなど）を開けない。
// verified はつけない。使える人がメールアドレスを変えて、まだ新しいアドレスを確かめていない間も、ここから直せるように。
// （承認待ちの人は can-use-app で /pending へ移るので、ここには来ない。アドレスの打ちまちがいは、確認メールの画面で直す）
// ここに置くのは、自分の設定（開発者も使う）だけ。会社の設定（社員・会社情報・計算ルールなど。Task 10・21〜23）は、
// URL が settings/… でも、routes/web.php の会社の画面のグループ（verified・company-member つき）に書く
Route::middleware(['auth', 'can-use-app'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // アドレスを変えると確認メールを送るので、routes/auth.php の確認メールを送る操作と合わせて、1分に6回まで
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:6,1,verification-mail')
        ->name('profile.update');
    // アカウントを消すルートは作らない。辞めた人は消さずに、管理者が「停止」にする

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');
});
