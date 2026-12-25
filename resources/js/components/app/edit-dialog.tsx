import { type FormEventHandler, type RefObject } from 'react';

import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { useReturnFocus } from '@/hooks/use-return-focus';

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

    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
                // 説明の文は置かないので、「説明がない」という Radix の注意を止める
                aria-describedby={undefined}
                // 外側やトーストを押しただけで閉じて、入力した内容が消えないようにする
                onInteractOutside={(event) => event.preventDefault()}
                // 日本語の変換を取り消す Esc では閉じない。閉じると、書いた文章が全部消えてしまう。
                // 229 は「日本語入力が使っているキー」の番号。Safari は isComposing だけだと見のがすことがある
                onEscapeKeyDown={(event) => {
                    if (event.isComposing || event.keyCode === 229) {
                        event.preventDefault();
                    }
                }}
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
                        {!isStale && <SubmitButton processing={processing}>{submitLabel}</SubmitButton>}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
