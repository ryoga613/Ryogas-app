import { type FormEventHandler, type RefObject } from 'react';

import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { useReturnFocus } from '@/hooks/use-return-focus';
import { useIsSending } from '@/lib/requests';

interface EditDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    onSubmit: FormEventHandler<HTMLFormElement>;
    processing: boolean;
    // 保存できなかった理由
    notice: string | null;
    // true なら、もうここからは保存できない（ほかの人が先に変えていた）。「保存する」を出さず、閉じるだけにする
    isStale?: boolean;
    submitLabel?: string;
    // 渡すと、左のボタンが「戻る」になる。ダイアログは閉じずに、1つ前の画面に戻すときに使う
    onBack?: () => void;
    // 閉じたときに、押したボタンがもう画面になければ、ここに戻す
    returnFocusTo?: RefObject<HTMLElement | null>;
    children: React.ReactNode;
}

// 入力欄のあるダイアログ。開け閉めと保存は useEditDialog
export default function EditDialog({
    open,
    onOpenChange,
    title,
    onSubmit,
    processing,
    notice,
    isStale = false,
    submitLabel = '保存する',
    onBack,
    returnFocusTo,
    children,
}: EditDialogProps) {
    const returnFocus = useReturnFocus(returnFocusTo);
    // ダイアログの外で始めた送信（やることの追加など）の途中でも、終わるまで保存させない。理由は lib/requests.ts
    const isSending = useIsSending();

    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
                // 説明の文は置かないので、「説明がない」という Radix の注意を止める
                aria-describedby={undefined}
                // 外側やトーストを押しただけで閉じて、入力した内容が消えないようにする
                onInteractOutside={(event) => event.preventDefault()}
                {...returnFocus}
            >
                <DialogTitle className="pr-6 leading-normal [overflow-wrap:anywhere]">{title}</DialogTitle>
                <form className="grid min-w-0 gap-5" onSubmit={onSubmit}>
                    {children}
                    {notice && (
                        <p role="alert" className="text-destructive text-[15px] font-medium">
                            {notice}
                        </p>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        {onBack ? (
                            <Button type="button" variant="outline" size="lg" disabled={processing} onClick={onBack}>
                                戻る
                            </Button>
                        ) : (
                            <DialogClose asChild>
                                <Button variant="outline" size="lg" disabled={processing}>
                                    {isStale ? '閉じる' : 'キャンセル'}
                                </Button>
                            </DialogClose>
                        )}
                        {/* !open：保存できたあと、閉じる動きの間（0.2秒くらい）にもう一度押すと、同じものが2つできてしまう */}
                        {!isStale && <SubmitButton processing={processing || isSending || !open}>{submitLabel}</SubmitButton>}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
