<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

// verified：メールアドレスを確かめていない人は、確認の画面へ戻す。
// can-use-app：承認待ち・停止中の人や、会社が止まっている人は開けない（Task 8 で /pending へ移す形にする）
Route::middleware(['auth', 'verified', 'can-use-app'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
