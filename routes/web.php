<?php

use App\Http\Controllers\PendingController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

// verified：メールアドレスを確かめていない人は、確認の画面へ戻す。
// can-use-app：承認待ち・会社が止まっている人は「承認を待っています」の画面へ、本人が停止中などの人は 403
Route::middleware(['auth', 'verified', 'can-use-app'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

// 「承認を待っています」の画面。使えない人が来るところなので、can-use-app はつけない（つけると、ここにも入れなくなる）
Route::get('pending', PendingController::class)
    ->middleware('auth')
    ->name('pending');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
