import { type RefObject } from 'react';

import ConfirmDialog from '@/components/app/confirm-dialog';
import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { type useTodoEditing } from '@/hooks/use-todo-editing';

interface TodoDialogsProps {
    editing: ReturnType<typeof useTodoEditing>;
    // 消したあとは、押した鉛筆がなくなるので、ここに戻す
    returnFocusTo: RefObject<HTMLElement | null>;
}

// やることを直すダイアログと、消してよいかを確かめるダイアログ
export default function TodoDialogs({ editing: { todo, form, edit, remove, askToRemove }, returnFocusTo }: TodoDialogsProps) {
    if (todo === null) {
        return null;
    }

    return (
        <>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="やることを直す"
                onSubmit={(e) => edit.save(e, (options) => form.patch(route('todos.update', todo.id), options))}
                processing={form.processing}
                notice={edit.notice}
                isStale={edit.isStale}
            >
                {todo.is_manual ? (
                    <FormField
                        id="title"
                        label="内容（必須）"
                        required
                        maxLength={100}
                        autoComplete="off"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        error={form.errors.title}
                    />
                ) : (
                    <div className="space-y-1 text-[15px]">
                        <p className="font-bold [overflow-wrap:anywhere]">{todo.title}</p>
                        <p className="text-muted-foreground text-sm">自動で入ったやることなので、直せるのは期限だけです。</p>
                    </div>
                )}
                <FormField
                    id="due_date"
                    label="期限（空にすると「期限なし」になります）"
                    type="date"
                    min="2000-01-01"
                    max="2099-12-31"
                    value={form.data.due_date}
                    onChange={(e) => form.setData('due_date', e.target.value)}
                    error={form.errors.due_date}
                />
                {todo.is_manual && !edit.isStale && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="text-destructive hover:text-destructive justify-self-start"
                        disabled={form.processing}
                        onClick={askToRemove}
                    >
                        このやることを削除する
                    </Button>
                )}
            </EditDialog>

            <ConfirmDialog
                open={remove.open}
                onOpenChange={remove.changeOpen}
                title={`「${todo.title}」を削除しますか？`}
                body="削除すると、元に戻せません。終わったやることは、削除せずにチェックを入れると、記録が残ります。"
                processing={remove.processing}
                error={remove.error}
                returnFocusTo={returnFocusTo}
                buttons={[
                    {
                        label: '削除する',
                        variant: 'destructive',
                        onClick: () =>
                            remove.send({ url: route('todos.destroy', todo.id), method: 'delete', data: { version: todo.version }, keepPage: true }),
                    },
                ]}
            />
        </>
    );
}
