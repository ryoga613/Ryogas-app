import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { EmptyNote, Fold } from '@/components/app/case-details/panel';
import TodoAddForm from '@/components/app/todo-add-form';
import TodoDialogs from '@/components/app/todo-dialogs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTodoEditing } from '@/hooks/use-todo-editing';
import { useIsSending } from '@/lib/requests';
import { cn } from '@/lib/utils';
import { type CompletedTodo, type OpenTodo } from '@/types/case';

interface TodoListProps {
    caseId: string;
    open: OpenTodo[];
    completed: CompletedTodo[];
    // false なら、見るだけ
    canUpdate: boolean;
}

// 色だけにたよらないように、言葉もそえる
const urgencyLabels = { overdue: '期限切れ', today: '今日' };

function DueDate({ todo }: { todo: OpenTodo }) {
    return (
        <span
            className={cn(
                'shrink-0 text-sm',
                todo.urgency === null && 'text-muted-foreground',
                todo.urgency === 'overdue' && 'text-destructive font-bold',
                todo.urgency === 'today' && 'text-warning font-bold',
            )}
        >
            {todo.urgency && `${urgencyLabels[todo.urgency]} `}
            {todo.due_on ?? '期限なし'}
        </span>
    );
}

interface TodoCheckProps {
    title: string;
    checked: boolean;
    disabled: boolean;
    onChange: () => void;
}

// チェックと内容。label で囲んで、文字を押してもチェックできるようにする
function TodoCheck({ title, checked, disabled, onChange }: TodoCheckProps) {
    return (
        <label className="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-3 py-2">
            <Checkbox checked={checked} disabled={disabled} onCheckedChange={onChange} />
            <span className={cn('min-w-0 [overflow-wrap:anywhere]', checked && 'text-muted-foreground line-through')}>{title}</span>
        </label>
    );
}

// キーボードの位置がなくなったか。トーストの［元に戻す］を押したときも、トーストがこのあとすぐ消えるので、なくなったとみなす
function isFocusLost(): boolean {
    const focused = document.activeElement;

    return focused === null || focused === document.body || focused.closest('[data-sonner-toaster]') !== null;
}

// 1つの案件のやること。完了にする・足す・直す・消す
export default function TodoList({ caseId, open, completed, canUpdate }: TodoListProps) {
    const list = useRef<HTMLDivElement>(null);
    // 完了（未完了）にしている途中のやること。答えが返る前に、見た目だけ先に変える
    const [savingId, setSavingId] = useState<string | null>(null);
    const editing = useTodoEditing();
    const isSending = useIsSending();

    // 押したチェックは、別の一覧へ移ってなくなる。キーボードで操作する人が、画面の一番上からやり直しにならないように、一覧に戻す。
    // ほかの欄に打ち始めていたら動かさない。はじめに開いたときも動かさない
    const openIds = open.map((todo) => todo.id).join();
    const handled = useRef({ openIds, savingId });
    useEffect(() => {
        const isChanged = handled.current.openIds !== openIds || handled.current.savingId !== savingId;
        handled.current = { openIds, savingId };
        if (isChanged && savingId === null && isFocusLost()) {
            list.current?.focus({ preventScroll: true });
        }
    }, [openIds, savingId]);

    // 知らせは、サーバーの結果を見て lib/toasts.ts が出す。答えが返っただけでは、できたとは限らない（ログイン画面へ移されたときなど）
    const setCompleted = (id: string, isCompleted: boolean) => {
        router.put(
            route('todos.completion', id),
            { completed: isCompleted },
            { preserveScroll: true, onStart: () => setSavingId(id), onFinish: () => setSavingId(null) },
        );
    };

    return (
        <div ref={list} tabIndex={-1} className="space-y-3 outline-hidden">
            {open.length === 0 ? (
                <EmptyNote>やることはありません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {open.map((todo) => (
                        <li key={todo.id} className="flex items-center gap-3">
                            {canUpdate ? (
                                <TodoCheck
                                    title={todo.title}
                                    checked={savingId === todo.id}
                                    disabled={isSending}
                                    onChange={() => setCompleted(todo.id, true)}
                                />
                            ) : (
                                <span className="min-w-0 flex-1 py-2 [overflow-wrap:anywhere]">{todo.title}</span>
                            )}
                            <DueDate todo={todo} />
                            {canUpdate && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="-ml-2"
                                    disabled={isSending}
                                    aria-label={`「${todo.title}」を直す`}
                                    onClick={() => editing.start(todo)}
                                >
                                    <Pencil />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canUpdate && <TodoAddForm caseId={caseId} disabled={isSending} />}

            {completed.length > 0 && (
                <Fold label={`完了したもの（${completed.length}）`}>
                    <ul className="divide-y">
                        {completed.map((todo) => (
                            <li key={todo.id} className="text-muted-foreground flex items-center gap-3">
                                {canUpdate ? (
                                    <TodoCheck
                                        title={todo.title}
                                        checked={savingId !== todo.id}
                                        disabled={isSending}
                                        onChange={() => setCompleted(todo.id, false)}
                                    />
                                ) : (
                                    <span className="min-w-0 flex-1 py-2 [overflow-wrap:anywhere] line-through">{todo.title}</span>
                                )}
                                <span className="shrink-0 text-sm">{todo.completed_on}に完了</span>
                            </li>
                        ))}
                    </ul>
                </Fold>
            )}

            <TodoDialogs editing={editing} returnFocusTo={list} />
        </div>
    );
}
