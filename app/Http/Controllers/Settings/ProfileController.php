<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $emailChanged = $request->user()->isDirty('email');
        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        // メールアドレスを変えたら、新しいアドレスに確認メールを送る（確かめるまで、会社の画面には入れないため）。
        // 送るのに失敗しても保存は済ませ、ログに残す。プロフィールの画面から送り直せる
        if ($emailChanged) {
            try {
                $request->user()->sendEmailVerificationNotification();
            } catch (Throwable $e) {
                report($e);

                // 消えるトーストでは見落とすので、画面の中に出す（文は settings/profile.tsx にある）
                return to_route('profile.edit')->with('status', 'verification-mail-failed');
            }
        }

        Inertia::flash('success', $emailChanged ? '保存しました。新しいメールアドレスに、確認メールを送りました。' : '保存しました。');

        return to_route('profile.edit');
    }
}
