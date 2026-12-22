<?php

use App\Http\Controllers\PendingController;
use App\Http\Controllers\ResendJoinRequestController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

// 会社の画面。これから足す会社の画面（案件・お客さんなど）は、すべてこのグループの中に書く
// （グループの外に書くと、tests/Feature/RouteProtectionTest.php が落ちる）。
// 上から順に、ふるいにかける：
// - auth：ログインしていない人は、ログイン画面へ
// - verified：メールアドレスを確かめていない人は、確認の画面へ
// - can-use-app：承認待ち・会社が止まっている人は「承認を待っています」の画面へ、本人が停止中などの人はログアウト
// - company-member：開発者は、開発者の画面へ
Route::middleware(['auth', 'verified', 'can-use-app', 'company-member'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

// 開発者の画面（全部の会社が見える）。developer：開発者でなければ 403。
// 会社の一覧の中身は Task 9 で作る。今は、ログインした開発者の行き先として、仮の画面だけを置く
Route::middleware(['auth', 'verified', 'can-use-app', 'developer'])
    ->prefix('developer')
    ->name('developer.')
    ->group(function () {
        Route::get('companies', function () {
            return Inertia::render('developer/companies');
        })->name('companies');
    });

// 「承認を待っています」の画面。使えない人が来るところなので、can-use-app はつけない（つけると、ここにも入れなくなる）。
// verified：参加の申請はメール認証のあとで送るので、認証の前に開くと「申請を送りました」がうそになる。先に確認の画面へ
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('pending', PendingController::class)->name('pending');

    // 「管理者にもう一度知らせる」。回数の制限（1人1時間に3回）は、コントローラーの中でかける
    Route::post('pending/join-request', ResendJoinRequestController::class)
        ->name('pending.join-request');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
