<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\CorrectEmailController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Developer\LoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // スターターキットの新規登録（register）は消した。会社に入っていない社員ができて、会社ごとのしぼりこみをすり抜けるため。
    // 登録の画面は1つで、「会社を登録する」か「会社コードで参加する」かを選ぶと、下のどちらかへ送る
    Route::get('register', [RegisterController::class, 'create'])
        ->name('register');

    // 会社の登録と、会社コードでの参加。
    // 機械で大量に送られて、メールがあふれたり、会社コードを当てずっぽうで試されたりしないように、1分に6回までにする
    Route::post('register/company', [RegisterController::class, 'storeCompany'])
        ->middleware('throttle:6,1')
        ->name('register.company');

    Route::post('register/join', [RegisterController::class, 'storeJoin'])
        ->middleware('throttle:6,1')
        ->name('register.join');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // 開発者用のログイン。開発者は上の login からは入れず、開発者でない人はここからは入れない（LoginRequest で確かめる）
    Route::get('developer/login', [LoginController::class, 'create'])
        ->name('developer.login');

    Route::post('developer/login', [LoginController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    // 登録のあるメールアドレスを機械で大量に調べたり、メールを送らせたりできないように、下の reset-password と合わせて1分に6回まで。
    // 3つ目の password-reset は数える場所の名前。つけないと、会員登録の回数と混ざる
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1,password-reset')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1,password-reset')
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    // 打ちまちがえたメールアドレスを直す。
    // 知らない人にメールを送り続けられないように、確認メールを送る操作（ここ・下の送り直し・プロフィールの保存）を合わせて、1分に6回まで。
    // 3つ目の verification-mail は数える場所の名前。つけないと、届いたリンクを開く回数と混ざり、直しすぎた人がリンクを開けなくなる
    Route::patch('verify-email', CorrectEmailController::class)
        ->middleware('throttle:6,1,verification-mail')
        ->name('verification.correct-email');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1,verification-mail')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
