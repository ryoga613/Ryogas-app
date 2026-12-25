<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Members\ChangeEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
    public function update(ProfileUpdateRequest $request, #[CurrentUser] User $user, ChangeEmail $changeEmail): RedirectResponse
    {
        // メールアドレスは、変えたときだけ届く。いつも送ると、古い画面で名前だけを直したときに、前のアドレスに戻ってしまう
        $email = $request->validated('email', $user->email);

        // メールアドレスを先に変える。ほかの人とかぶって止まったときに、名前だけが変わらないように
        $emailChanged = $email !== $user->email;
        $mailSent = $emailChanged && $changeEmail->handle($user, $email);

        $user->update(['name' => $request->validated('name')]);

        if ($emailChanged && ! $mailSent) {
            // 消えるトーストでは見落とすので、画面の中に出す（文は settings/profile.tsx にある）
            return to_route('profile.edit')->with('status', 'verification-mail-failed');
        }

        Inertia::flash('success', $emailChanged ? '保存しました。新しいメールアドレスに、確認メールを送りました。' : '保存しました。');

        return to_route('profile.edit');
    }
}
