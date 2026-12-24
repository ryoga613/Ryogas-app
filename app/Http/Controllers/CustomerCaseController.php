<?php

namespace App\Http\Controllers;

use App\Actions\Cases\CreateCustomerCase;
use App\Enums\UserStatus;
use App\Http\Requests\StoreCustomerCaseRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

// 案件（お客さん）
class CustomerCaseController extends Controller
{
    public function create(#[CurrentUser] User $user): Response
    {
        return Inertia::render('cases/create', [
            // 担当者に選べる人（同じ会社の、今使える人）。自分を一番上にする
            'members' => User::query()
                ->where('company_id', $user->company_id)
                ->where('status', UserStatus::Active)
                ->oldest('id')
                ->get(['id', 'name'])
                ->sortByDesc(fn (User $member): bool => $member->is($user))
                ->map(fn (User $member): array => ['id' => $member->id, 'name' => $member->name])
                ->values(),
            // 営業は自分を担当から外せない（StoreCustomerCaseRequest でも止める）
            'canRemoveSelf' => $user->isAdmin(),
        ]);
    }

    public function store(StoreCustomerCaseRequest $request, #[CurrentUser] User $user, CreateCustomerCase $createCase): RedirectResponse
    {
        $case = $createCase->handle($user, $request->validated());

        Inertia::flash('success', "{$case->nickname}を登録しました");

        // 案件詳細の画面（Task 16）ができたら、そちらへ移す
        return redirect()->route('dashboard');
    }
}
