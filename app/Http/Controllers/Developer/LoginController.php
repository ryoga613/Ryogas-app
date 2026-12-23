<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 開発者用のログイン（/developer/login）。開発者はここだけから入れる。
 * それ以外の人のログインと、全員のログアウトは AuthenticatedSessionController
 */
class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        // 履歴に残っている画面の中身を読めなくする。理由は AuthenticatedSessionController::create と同じ
        Inertia::clearHistory();

        return Inertia::render('developer/login', [
            'status' => $request->session()->get('status'),
            // 使っている途中で止められて、ログアウトさせられたときの理由（EnsureUserCanUseApp が入れる）
            'accountError' => $request->session()->get('account_error'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate(asDeveloper: true);

        $request->session()->regenerate();

        return redirect()->intended(route('developer.companies', absolute: false));
    }
}
