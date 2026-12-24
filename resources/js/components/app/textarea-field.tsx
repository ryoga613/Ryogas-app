import { ComponentProps } from 'react';

import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

interface TextareaFieldProps extends ComponentProps<'textarea'> {
    // 入力欄の id。エラーの文の id は「id-error」になる
    id: string;
    label: string;
    error?: string;
}

// 何行も書ける入力欄。形は FormField にそろえる
export default function TextareaField({ id, label, error, ...props }: TextareaFieldProps) {
    const errorId = `${id}-error`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id} className="text-[15px] font-bold">
                {label}
            </Label>
            <textarea
                id={id}
                rows={3}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
                className="border-input bg-card placeholder:text-muted-foreground focus-visible:ring-ring aria-invalid:border-destructive w-full rounded-md border px-3 py-2 text-base outline-hidden focus-visible:ring-[3px] focus-visible:ring-offset-2"
                {...props}
            />
            <InputError id={errorId} role="alert" message={error} />
        </div>
    );
}
