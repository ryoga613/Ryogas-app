<?php

namespace App\Http\Controllers;

use App\Actions\Cases\AddTodo;
use App\Actions\Cases\DeleteTodo;
use App\Actions\Cases\SetTodoCompleted;
use App\Actions\Cases\UpdateTodo;
use App\Http\Requests\AddTodoRequest;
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

    // 「完了にしました」の知らせは、［元に戻す］のボタンがいるので、画面（todo-list.tsx）が出す
    public function setCompleted(SetTodoCompletedRequest $request, Todo $todo, #[CurrentUser] User $user, SetTodoCompleted $setCompleted): RedirectResponse
    {
        $setCompleted->handle($todo, $user, $request->boolean('completed'));

        return back();
    }

    public function destroy(Todo $todo, #[CurrentUser] User $user, DeleteTodo $deleteTodo): RedirectResponse
    {
        $deleteTodo->handle($todo, $user);

        Inertia::flash('success', 'やることを削除しました。');

        return back();
    }
}
