<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Company\RegenerateJoinCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

// 会社コードを作り直す（管理者だけ）
class JoinCodeController extends Controller
{
    public function __invoke(#[CurrentUser] User $admin, RegenerateJoinCode $regenerateJoinCode): RedirectResponse
    {
        $regenerateJoinCode->handle($admin);

        Inertia::flash('success', '会社コードを作り直しました。古いコードはもう使えません。');

        return redirect()->route('settings.members');
    }
}
