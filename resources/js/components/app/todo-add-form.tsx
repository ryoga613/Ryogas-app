import { useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';

import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { focusFirstError } from '@/lib/form-errors';
import { type TodoDraft } from '@/types/case';
import { type TodoDrafts } from '@/types/home';

interface TodoAddFormProps {
    caseId: string;
    disabled: boolean;
    // 打ちかけの内容を残しておく場所。この欄が画面から消えることがあるホームで渡す
    drafts?: TodoDrafts;
}

// やることを足す欄。続けて足せるように、足したあとは内容の欄に戻る
export default function TodoAddForm({ caseId, disabled, drafts }: TodoAddFormProps) {
    const id = useId();
    const titleInput = useRef<HTMLInputElement>(null);
    // useState：はじめに1回だけ読む
    const [initial] = useState<TodoDraft>(() => drafts?.get(caseId) ?? { title: '', due_date: '' });
    const form = useForm({ ...initial });

    // 打つたびに、残しておく
    useEffect(() => {
        drafts?.set(caseId, form.data);
    }, [drafts, caseId, form.data]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        // ボタンが押せないときも、欄で Enter を押すと届くことがある
        if (disabled) {
            return;
        }
        const element = event.currentTarget;
        const sent = form.data;
        const focusedWhenSent = document.activeElement;

        form.post(route('cases.todos.store', caseId), {
            preserveScroll: true,
            onSuccess: () => {
                // 答えを待つ間に、次のやることを打ち始めていることがある。送ったときから変わっていない欄だけを空にする
                const clearSent = (now: TodoDraft): TodoDraft => ({
                    title: now.title === sent.title ? '' : now.title,
                    due_date: now.due_date === sent.due_date ? '' : now.due_date,
                });
                form.setData(clearSent);
                // この欄がもう画面から消えていると、上の setData は効かない。足し終わった文字が、あとでまた出ないように、こちらも空にする
                const draft = drafts?.get(caseId);
                if (draft) {
                    drafts?.set(caseId, clearSent(draft));
                }
                // 期限の欄やダイアログに移っていたら、動かさない。
                // contains：押したボタンは送る間に選べなくなり、位置はこのフォームを囲むもの（body か、やることの一覧）に移っている
                const focused = document.activeElement;
                if (focused === null || focused === focusedWhenSent || focused.contains(element)) {
                    titleInput.current?.focus();
                }
            },
            onError: (errors) => focusFirstError(element, errors),
        });
    };

    return (
        <form className="grid gap-3" onSubmit={submit}>
            <FormField
                ref={titleInput}
                id={`${id}-title`}
                name="title"
                label="やることを追加"
                placeholder="例：14時 内見"
                required
                maxLength={100}
                autoComplete="off"
                value={form.data.title}
                onChange={(e) => form.setData('title', e.target.value)}
                error={form.errors.title}
            />
            <div className="grid grid-cols-[1fr_auto] items-start gap-3">
                <FormField
                    id={`${id}-due-date`}
                    name="due_date"
                    label="期限（なくてもよい）"
                    type="date"
                    min="2000-01-01"
                    max="2099-12-31"
                    value={form.data.due_date}
                    onChange={(e) => form.setData('due_date', e.target.value)}
                    error={form.errors.due_date}
                />
                {/* mt：左の欄の名前の分だけ下げて、欄と高さをそろえる */}
                <Button type="submit" variant="outline" className="mt-[31px]" disabled={disabled}>
                    追加
                </Button>
            </div>
        </form>
    );
}
