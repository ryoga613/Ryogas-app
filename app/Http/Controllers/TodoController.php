<?php

namespace App\Http\Controllers;

use App\Actions\Cases\AddTodo;
use App\Actions\Cases\DeleteTodo;
use App\Actions\Cases\SetTodoCompleted;
use App\Actions\Cases\UpdateTodo;
use App\Http\Requests\AddTodoRequest;
use App\Http\Requests\DeleteTodoRequest;
use App\Http\Requests\SetTodoCompletedRequest;
use App\Http\Requests\UpdateTodoRequest;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

// 案件のやること。だれがさわってよいかは、ルートの ->can(...) と、CustomerCasePolicy・TodoPolicy で確かめる
class TodoController extends Controller
{
    public function store(AddTodoRequest $request, CustomerCase $case, #[CurrentUser] User $user, AddTodo $addTodo): RedirectResponse
    {
        $addTodo->handle($case, $user, $request->validated('title'), $request->validated('due_date'));

        Inertia::flash('success', 'やることを追加しました。');

        return back();
    }

    public function update(UpdateTodoRequest $request, Todo $todo, #[CurrentUser] User $user, UpdateTodo $updateTodo): RedirectResponse
    {
        /** @var array{title?: string, due_date: string|null} $data */
        $data = $request->safe()->only(['title', 'due_date']);
        $updateTodo->handle($todo, $user, $data, $request->validated('version'));

        Inertia::flash('success', 'やることを保存しました。');

        return back();
    }

    /**
     * 知らせは、本当に変えたかどうかで分ける。
     * completedTodo（完了にしたやることの ID）が届くと、画面（lib/toasts.ts）が「完了にしました［元に戻す］」を出す。
     * ほかの人が先に完了にしていたときに送ると、その人の記録を［元に戻す］で消せてしまう
     */
    public function setCompleted(SetTodoCompletedRequest $request, Todo $todo, #[CurrentUser] User $user, SetTodoCompleted $setCompleted): RedirectResponse
    {
        $completed = $request->boolean('completed');
        $changed = $setCompleted->handle($todo, $user, $completed);

        match (true) {
            ! $changed => Inertia::flash('info', $completed ? 'もう完了になっています。' : 'もう未完了になっています。'),
            $completed => Inertia::flash('completedTodo', $todo->id),
            default => Inertia::flash('success', '未完了に戻しました。'),
        };

        return back();
    }

    public function destroy(DeleteTodoRequest $request, Todo $todo, #[CurrentUser] User $user, DeleteTodo $deleteTodo): RedirectResponse
    {
        $deleteTodo->handle($todo, $user, $request->validated('version'));

        Inertia::flash('success', 'やることを削除しました。');

        return back();
    }
}
