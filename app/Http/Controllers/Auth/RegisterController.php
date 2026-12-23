<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Company\JoinCompany;
use App\Actions\Company\RegisterCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\JoinCompanyRequest;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

// 会員登録（会社を登録する・会社コードで参加する）。業務の処理は Action に書く
class RegisterController extends Controller
{
    // 会員登録の画面
    public function create(): Response
    {
        return Inertia::render('auth/register');
    }

    // 会社を登録して、そのままログインし、確認メールの画面へ
    public function storeCompany(RegisterCompanyRequest $request, RegisterCompany $registerCompany): RedirectResponse
    {
        $admin = $registerCompany->handle($request->validated());

        Auth::login($admin);
        // ログインしたらセッションの ID を作り直す（前の ID を盗まれていても使えないように）
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }

    // 会社コードで参加して、そのままログインし、確認メールの画面へ
    public function storeJoin(JoinCompanyRequest $request, JoinCompany $joinCompany): RedirectResponse
    {
        $member = $joinCompany->handle($request->validated());

        Auth::login($member);
        // ログインしたらセッションの ID を作り直す（前の ID を盗まれていても使えないように）
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
