<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Members\UnblockEmail;
use App\Http\Controllers\Controller;
use App\Models\BlockedEmail;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// 開発者の画面：「知らない人」と報告されて止めたメールアドレスの一覧と、解除
class BlockedEmailController extends Controller
{
    public function index(Request $request): Response
    {
        $blockedEmails = BlockedEmail::query()
            ->with(['reportedCompany', 'reporter'])
            ->latest()
            ->latest('id')
            ->get();

        return Inertia::render('developer/blocked-emails', [
            'blockedEmails' => $blockedEmails->map(fn (BlockedEmail $blocked): array => [
                'id' => $blocked->id,
                'email' => $blocked->email,
                'company_name' => $blocked->reportedCompany?->name,
                'reporter_name' => $blocked->reporter?->name,
                'reported_at' => $blocked->created_at?->format('Y/n/j H:i'),
            ]),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function destroy(BlockedEmail $blockedEmail, #[CurrentUser] User $developer, UnblockEmail $unblockEmail): RedirectResponse
    {
        $unblockEmail->handle($blockedEmail, $developer);

        Inertia::flash('success', '解除しました。このメールアドレスで、また登録できます。');

        return redirect()->route('developer.blocked-emails');
    }
}
