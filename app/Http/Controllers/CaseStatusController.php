<?php

namespace App\Http\Controllers;

use App\Actions\Cases\ChangeCaseStatus;
use App\Actions\Cases\SetViewingDate;
use App\Enums\CaseStatus;
use App\Http\Requests\ChangeCaseStatusRequest;
use App\Http\Requests\SetViewingDateRequest;
use App\Models\CustomerCase;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

// 案件のステータスと内見日を変える。だれが変えてよいかは、ルートの ->can(...) と CustomerCasePolicy で確かめる
class CaseStatusController extends Controller
{
    public function update(
        ChangeCaseStatusRequest $request,
        CustomerCase $case,
        #[CurrentUser] User $user,
        ChangeCaseStatus $changeStatus,
    ): RedirectResponse {
        $to = CaseStatus::from($request->validated('to'));

        $changed = $changeStatus->handle(
            $case,
            $to,
            $user,
            note: $request->validated('note'),
            viewingDate: $request->viewingDate(),
        );

        // もうそのステータスだったとき（2回押したなど）は、何も変えていないので知らせない
        if ($changed) {
            Inertia::flash('success', "ステータスを「{$to->label()}」に変えました。");
        }

        return back();
    }

    public function updateViewingDate(
        SetViewingDateRequest $request,
        CustomerCase $case,
        #[CurrentUser] User $user,
        SetViewingDate $setViewingDate,
    ): RedirectResponse {
        $setViewingDate->handle($case, $user, $request->viewingDate());

        Inertia::flash('success', '内見日を保存しました。');

        return back();
    }
}
