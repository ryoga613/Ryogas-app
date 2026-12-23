import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { ComponentProps, forwardRef } from 'react';

interface FormFieldProps extends ComponentProps<typeof Input> {
    // 入力欄の id。エラーの文の id は「id-error」になる
    id: string;
    label: string;
    error?: string;
}

// 名前・入力欄・エラーの文を1組にしたもの。
// エラーのときは、入力欄とエラーの文を aria でつなぐ（読み上げソフトが、欄といっしょにエラーを読めるように）
const FormField = forwardRef<HTMLInputElement, FormFieldProps>(({ id, label, error, 'aria-describedby': describedBy, ...props }, ref) => {
    const errorId = `${id}-error`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id} className="text-[15px] font-bold">
                {label}
            </Label>
            <Input
                ref={ref}
                id={id}
                aria-invalid={error ? true : undefined}
                aria-describedby={cn(describedBy, error && errorId) || undefined}
                {...props}
            />
            <InputError id={errorId} role="alert" message={error} />
        </div>
    );
});
FormField.displayName = 'FormField';

export default FormField;
