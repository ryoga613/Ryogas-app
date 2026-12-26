import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';

import { EmptyNote, Fold } from '@/components/app/case-details/panel';
import TodoAddForm from '@/components/app/todo-add-form';
import TodoDialogs from '@/components/app/todo-dialogs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTodoEditing } from '@/hooks/use-todo-editing';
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

// 1つの案件のやること。完了にする・足す・直す・消す
export default function TodoList({ caseId, open, completed, canUpdate }: TodoListProps) {
    const list = useRef<HTMLDivElement>(null);
    // 完了（未完了）にしている途中のやること。答えが返る前に、見た目だけ先に変える
    const [savingId, setSavingId] = useState<string | null>(null);
    const [isAdding, setIsAdding] = useState(false);
    const editing = useTodoEditing();
    // 送っている間は、ほかの操作を止める。Inertia は、次を送ると前の答えを待たなくなり、できたかどうかを知らせられないため
    const isBusy = savingId !== null || isAdding;

    const setCompleted = (id: string, isCompleted: boolean) => {
        router.put(
            route('todos.completion', id),
            { completed: isCompleted },
            {
                preserveScroll: true,
                onStart: () => setSavingId(id),
                onSuccess: () => {
                    if (isCompleted) {
                        // 押しまちがいに気づいてから押せるように、ふつうの知らせ（4秒）より長く出す
                        toast.success('完了にしました', { duration: 8000, action: { label: '元に戻す', onClick: () => setCompleted(id, false) } });
                    } else {
                        toast.success('未完了に戻しました');
                    }
                },
                onFinish: () => {
                    setSavingId(null);
                    // 押したチェックは別の一覧へ移ってなくなる。キーボードで操作する人が、画面の一番上からやり直しにならないように
                    list.current?.focus({ preventScroll: true });
                },
            },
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
                                    disabled={isBusy}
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
                                    disabled={isBusy}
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

            {canUpdate && <TodoAddForm caseId={caseId} disabled={savingId !== null} onProcessingChange={setIsAdding} />}

            {completed.length > 0 && (
                <Fold label={`完了したもの（${completed.length}）`}>
                    <ul className="divide-y">
                        {completed.map((todo) => (
                            <li key={todo.id} className="text-muted-foreground flex items-center gap-3">
                                {canUpdate ? (
                                    <TodoCheck
                                        title={todo.title}
                                        checked={savingId !== todo.id}
                                        disabled={isBusy}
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
