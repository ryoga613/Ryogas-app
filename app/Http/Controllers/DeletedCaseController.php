<?php

namespace App\Http\Controllers;

use App\Actions\Cases\RestoreCustomerCase;
use App\Models\CustomerCase;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

// 「削除したお客さん」の画面：一覧と、元に戻す
class DeletedCaseController extends Controller
{
    public function index(#[CurrentUser] User $user): Response
    {
        $cases = CustomerCase::onlyTrashed()
            ->visibleTo($user)
            // 30日たったものは、次の 3:00 の自動処理で消えるので、もう出さない
            ->where('deleted_at', '>', CustomerCase::purgeLimit())
            ->with('deleter')
            ->latest('deleted_at')
            ->latest('id')
            ->get();

        return Inertia::render('cases/deleted', [
            'cases' => $cases->map(fn (CustomerCase $case): array => [
                'id' => $case->id,
                'nickname' => $case->nickname,
                'deleted_on' => $case->deleted_at?->format('n月j日'),
                'deleter_name' => $case->deleter?->name,
                // 残りは切り上げる（1 は、残り1日を切ったとき）
                'days_left' => (int) ceil(CustomerCase::purgeLimit()->diffInDays($case->deleted_at)),
            ]),
        ]);
    }

    public function restore(CustomerCase $case, #[CurrentUser] User $user, RestoreCustomerCase $restoreCase): RedirectResponse
    {
        // ほかの人が先に戻していても、「戻っている」ことに変わりはないので、同じように知らせる
        $restoreCase->handle($case, $user);

        Inertia::flash('success', "{$case->nickname}を元に戻しました");

        return redirect()->route('cases.deleted');
    }
}
