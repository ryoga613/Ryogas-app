import { useForm } from '@inertiajs/react';
import { type FormEvent, useId, useRef } from 'react';

import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { focusFirstError } from '@/lib/form-errors';

interface TodoAddFormProps {
    caseId: string;
    disabled: boolean;
    onProcessingChange: (isProcessing: boolean) => void;
}

// やることを足す欄。続けて足せるように、足したあとは内容の欄に戻る
export default function TodoAddForm({ caseId, disabled, onProcessingChange }: TodoAddFormProps) {
    const id = useId();
    const titleInput = useRef<HTMLInputElement>(null);
    const form = useForm({ title: '', due_date: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        // ボタンが押せないときも、欄で Enter を押すと届くことがある
        if (disabled || form.processing) {
            return;
        }
        const element = event.currentTarget;

        form.post(route('cases.todos.store', caseId), {
            preserveScroll: true,
            onStart: () => onProcessingChange(true),
            onSuccess: () => {
                form.reset();
                titleInput.current?.focus();
            },
            onError: (errors) => focusFirstError(element, errors),
            onFinish: () => onProcessingChange(false),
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
                <Button type="submit" variant="outline" className="mt-[31px]" disabled={disabled || form.processing}>
                    追加
                </Button>
            </div>
        </form>
    );
}
