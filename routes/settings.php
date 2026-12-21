<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// can-use-app：承認待ち・停止中の人や、会社が止まっている人は、設定の画面（プロフィールなど）を開けない。
// verified はつけない。使える人がメールアドレスを変えて、まだ新しいアドレスを確かめていない間も、ここから直せるように。
// （承認待ちの社員は can-use-app で /pending へ移るので、ここには来ない。アドレスを打ちまちがえたら、登録し直す）
// ここに置くのは、自分の設定（開発者も使う）だけ。会社の設定（社員・会社情報・計算ルールなど。Task 10・21〜23）は、
// URL が settings/… でも、routes/web.php の会社の画面のグループ（verified・company-member つき）に書く
Route::middleware(['auth', 'can-use-app'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance');
});
