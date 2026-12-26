import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import { useConfirmedRequest } from '@/hooks/use-confirmed-request';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type OpenTodo } from '@/types/case';

/**
 * やることを直す・消すダイアログの中身。TodoDialogs といっしょに使う。
 * 行ごとではなく、一覧に1つだけ持つ。直している間に、ほかの人がそのやることを完了にすると、行がなくなって、
 * 行の中のダイアログも、理由の文を出す前に消えてしまうため
 */
export function useTodoEditing() {
    const [todo, setTodo] = useState<OpenTodo | null>(null);
    const form = useForm({ title: '', due_date: '', version: '' });
    const edit = useEditDialog({ onOpen: () => form.clearErrors() });
    const remove = useConfirmedRequest();

    const start = (target: OpenTodo) => {
        setTodo(target);
        form.setData({ title: target.title, due_date: target.due_date ?? '', version: target.version });
        edit.changeOpen(true);
    };

    // 直すダイアログを閉じて、消してよいかを確かめるダイアログに替える
    const askToRemove = () => {
        edit.changeOpen(false);
        remove.changeOpen(true);
    };

    return { todo, form, edit, remove, start, askToRemove };
}
