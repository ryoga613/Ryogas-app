<?php

use App\Http\Controllers\CaseStatusController;
use App\Http\Controllers\CustomerCaseController;
use App\Http\Controllers\DeletedCaseController;
use App\Http\Controllers\Developer\BlockedEmailController;
use App\Http\Controllers\Developer\CompanyController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PendingController;
use App\Http\Controllers\ResendJoinRequestController;
use App\Http\Controllers\Settings\JoinCodeController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\TodoController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// 「/」には画面を置かない。/dashboard の門番が、ログインしていない人はログイン画面へ、開発者は開発者の画面へ送る
Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

// 会社の画面。これから足す会社の画面（案件・お客さんなど）は、すべてこのグループの中に書く
// （グループの外に書くと、tests/Feature/RouteProtectionTest.php が落ちる）。
// 上から順に、ふるいにかける：
// - auth：ログインしていない人は、ログイン画面へ
// - verified：メールアドレスを確かめていない人は、確認の画面へ
// - can-use-app：承認待ち・会社が止まっている人は「承認を待っています」の画面へ、本人が停止中などの人はログアウト
// - company-member：開発者は、開発者の画面へ
Route::middleware(['auth', 'verified', 'can-use-app', 'company-member'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    // 案件（お客さん）。登録は、会社の人ならだれでもできる
    Route::get('cases/create', [CustomerCaseController::class, 'create'])->name('cases.create');
    Route::post('cases', [CustomerCaseController::class, 'store'])->name('cases.store');

    // 案件を変える。だれが変えてよいか（管理者と担当者）は、can で app/Policies/CustomerCasePolicy.php に聞く
    Route::put('cases/{case}/status', [CaseStatusController::class, 'update'])->can('update', 'case')->name('cases.status');
    Route::put('cases/{case}/viewing-date', [CaseStatusController::class, 'updateViewingDate'])->can('update', 'case')->name('cases.viewing-date');
    Route::put('cases/{case}', [CustomerCaseController::class, 'update'])->can('update', 'case')->name('cases.update');
    Route::post('cases/{case}/wishes', [CustomerCaseController::class, 'storeWish'])->can('update', 'case')->name('cases.wishes');
    Route::put('cases/{case}/assignees', [CustomerCaseController::class, 'updateAssignees'])->can('update', 'case')->name('cases.assignees');
    Route::delete('cases/{case}', [CustomerCaseController::class, 'destroy'])->can('delete', 'case')->name('cases.destroy');

    // 案件のやること。todos/... の can は app/Policies/TodoPolicy.php に聞く
    Route::post('cases/{case}/todos', [TodoController::class, 'store'])->can('update', 'case')->name('cases.todos.store');
    Route::patch('todos/{todo}', [TodoController::class, 'update'])->can('update', 'todo')->name('todos.update');
    Route::put('todos/{todo}/completion', [TodoController::class, 'setCompleted'])->can('update', 'todo')->name('todos.completion');
    Route::delete('todos/{todo}', [TodoController::class, 'destroy'])->can('delete', 'todo')->name('todos.destroy');

    // 案件の連絡の記録。messages/... の can は app/Policies/MessagePolicy.php に聞く
    Route::post('cases/{case}/messages', [MessageController::class, 'store'])->can('update', 'case')->name('cases.messages.store');
    Route::patch('messages/{message}', [MessageController::class, 'update'])->can('update', 'message')->name('messages.update');
    Route::delete('messages/{message}', [MessageController::class, 'destroy'])->can('delete', 'message')->name('messages.destroy');
    Route::delete('messages/{message}/reply', [MessageController::class, 'undoReply'])->can('delete', 'message')->name('messages.undo-reply');

    // 削除したお客さん。一覧に出す案件は、見てよいものだけにしぼる（CustomerCase::visibleTo）
    Route::get('cases/deleted', [DeletedCaseController::class, 'index'])->name('cases.deleted');
    // withTrashed：ふつうは削除した案件が 404 になるので、このルートだけ、削除した案件も探す
    Route::post('cases/{case}/restore', [DeletedCaseController::class, 'restore'])->withTrashed()->can('restore', 'case')->name('cases.restore');

    // 案件詳細。cases/create や cases/deleted より下に書く（上に書くと、「create」などが案件の id として探されて 404 になる）
    Route::get('cases/{case}', [CustomerCaseController::class, 'show'])->can('view', 'case')->name('cases.show');

    // 会社の設定（管理者だけ）。だれが何をしてよいかは、can で app/Policies/UserPolicy.php に聞く
    Route::get('settings/members', [MemberController::class, 'index'])->can('viewAny', User::class)->name('settings.members');
    Route::post('settings/join-code', JoinCodeController::class)->can('viewAny', User::class)->name('settings.join-code');

    Route::prefix('settings/members/{user}')
        ->name('settings.members.')
        // いない人の 404 を、ほかの会社の人の 404（UserPolicy）と同じ文にする。
        // そのままだと文がちがい、ID を試した人に、その人がいるかどうかがわかってしまう
        ->missing(fn () => abort(404, 'Not Found'))
        ->group(function () {
            Route::put('/', [MemberController::class, 'update'])->can('update', 'user')->name('update');
            Route::post('approve', [MemberController::class, 'approve'])->can('manage', 'user')->name('approve');
            Route::post('report', [MemberController::class, 'report'])->can('manage', 'user')->name('report');
            Route::post('suspend', [MemberController::class, 'suspend'])->can('manage', 'user')->name('suspend');
            Route::post('resume', [MemberController::class, 'resume'])->can('manage', 'user')->name('resume');
        });
});

// 開発者の画面（全部の会社が見える）。developer：開発者でなければ 403。
// {company} などを DB から探すのは、門番のあと（bootstrap/app.php の prependToPriorityList）
Route::middleware(['auth', 'verified', 'can-use-app', 'developer'])
    ->prefix('developer')
    ->name('developer.')
    ->group(function () {
        Route::get('companies', [CompanyController::class, 'index'])->name('companies');
        Route::post('companies/{company}/approve', [CompanyController::class, 'approve'])->name('companies.approve');
        Route::post('companies/{company}/suspend', [CompanyController::class, 'suspend'])->name('companies.suspend');
        Route::post('companies/{company}/resume', [CompanyController::class, 'resume'])->name('companies.resume');

        Route::get('blocked-emails', [BlockedEmailController::class, 'index'])->name('blocked-emails');
        Route::delete('blocked-emails/{blockedEmail}', [BlockedEmailController::class, 'destroy'])
            // ほかのタブや、ほかの開発者がもう解除していたとき。404 の画面ではなく、一覧に戻して知らせる
            ->missing(fn () => redirect()->route('developer.blocked-emails')->with('status', 'email-already-unblocked'))
            ->name('blocked-emails.destroy');
    });

// 「承認を待っています」の画面。使えない人が来るところなので、can-use-app はつけない（つけると、ここにも入れなくなる）。
// verified：参加の申請はメール認証のあとで送るので、認証の前に開くと「申請を送りました」がうそになる。先に確認の画面へ
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('pending', PendingController::class)->name('pending');

    // 「管理者にもう一度知らせる」。回数の制限（1人1時間に3回）は、コントローラーの中でかける
    Route::post('pending/join-request', ResendJoinRequestController::class)
        ->name('pending.join-request');
});

// どのルートにも合わない URL の受け皿。書かなくてもエラーになるが、そのときは web のミドルウェア（セッションなど）が動かず、
// だれがログインしているかがわからない。すると、ブラウザが「人が変わった」と思って、履歴の鍵を捨ててしまう（protect-history.ts）。
// Route::fallback() は GET だけなので、同じものを自分で書く。送信も受けないと、404 ではなく 405（送り方がちがう）になり、
// 「相手のデータがもうない」という知らせ（lib/toasts.ts）を出せない。
// 最後の fallback() は「ほかのルートに合わなかったときだけ使う」という印
Route::match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], '{fallbackPlaceholder}', fn () => abort(404))
    ->where('fallbackPlaceholder', '.*')
    ->fallback();

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
