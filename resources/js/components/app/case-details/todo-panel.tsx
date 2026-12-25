import { cn } from '@/lib/utils';
import { type CompletedTodo, type OpenTodo } from '@/types/case';
import { EmptyNote, Fold, Panel } from './panel';

// 色だけにたよらないように、言葉もそえる
const urgencyLabels = { overdue: '期限切れ', today: '今日' };

// やることの一覧。足す・完了にする操作は Task 17 でつなぐ
export default function TodoPanel({ open, completed }: { open: OpenTodo[]; completed: CompletedTodo[] }) {
    return (
        <Panel title="やること">
            {open.length === 0 ? (
                <EmptyNote>やることはありません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {open.map((todo) => (
                        <li key={todo.id} className="flex items-baseline justify-between gap-3 py-2">
                            <span className="min-w-0 [overflow-wrap:anywhere]">{todo.title}</span>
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
                        </li>
                    ))}
                </ul>
            )}
            {completed.length > 0 && (
                <Fold label={`完了したもの（${completed.length}）`}>
                    <ul className="text-muted-foreground divide-y">
                        {completed.map((todo) => (
                            <li key={todo.id} className="flex items-baseline justify-between gap-3 py-2">
                                <span className="min-w-0 [overflow-wrap:anywhere] line-through">{todo.title}</span>
                                <span className="shrink-0 text-sm">{todo.completed_on}に完了</span>
                            </li>
                        ))}
                    </ul>
                </Fold>
            )}
        </Panel>
    );
}
