import { useRef } from 'react';

import { Button, type ButtonProps } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';

export interface ConfirmDialogButton {
    label: string;
    onClick: () => void;
    variant?: ButtonProps['variant'];
}

interface ConfirmDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    body: string;
    // 「キャンセル」の右に並べるボタン（キャンセルはいつも出るので、書かなくてよい）
    buttons: ConfirmDialogButton[];
    // 送っている間は true。2回送られるのを防ぎ、閉じることもできなくする
    // （送ったあとに「キャンセル」を押せると、やめたつもりでも、操作は実行されてしまうため）
    processing?: boolean;
    // 送れなかったときに、ダイアログの中に出す文
    error?: string | null;
    // 文とボタンの間に置くもの（役割を選ぶラジオボタンや、入力欄など）
    children?: React.ReactNode;
    // 閉じたあとに選ばれるもの。省くと、開く前に選ばれていたもの（押したボタン）にもどす。
    // 選択肢を選んで開くときは、その選択肢がもう画面にないので、ここで渡す
    returnFocusTo?: React.RefObject<HTMLElement | null>;
}

// 「本当に〇〇しますか？」と確かめるダイアログ。取り消しにくい操作の前に出す
export default function ConfirmDialog({
    open,
    onOpenChange,
    title,
    body,
    buttons,
    processing = false,
    error = null,
    children,
    returnFocusTo,
}: ConfirmDialogProps) {
    // ダイアログを開く前に選ばれていたもの（押したボタンなど）
    const openedFrom = useRef<Element | null>(null);

    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent
                // 名前がとても長いときや、スマホを横にしたときも、ボタンまでスクロールできるようにする
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
                // 閉じたら、もとのボタンに戻す（キーボードで操作する人が、続きから進めるように）。
                // Radix は DialogTrigger にしか戻さないので、使っていないここでは自分で戻す
                onOpenAutoFocus={() => {
                    openedFrom.current = document.activeElement;
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    const target = returnFocusTo?.current ?? openedFrom.current;
                    if (target instanceof HTMLElement) {
                        target.focus();
                    }
                }}
            >
                {/* overflow-wrap:anywhere：長いメールアドレスなどを途中で折り返す（スマホで右にはみ出さないように） */}
                <DialogTitle className="pr-6 leading-normal [overflow-wrap:anywhere]">{title}</DialogTitle>
                <DialogDescription className="[overflow-wrap:anywhere]">{body}</DialogDescription>
                {children}
                {error && (
                    <p role="alert" className="text-sm font-medium text-red-600 dark:text-red-400">
                        {error}
                    </p>
                )}
                <DialogFooter className="gap-2 sm:space-x-0">
                    <DialogClose asChild>
                        <Button variant="secondary" disabled={processing}>
                            キャンセル
                        </Button>
                    </DialogClose>
                    {buttons.map((button) => (
                        <Button key={button.label} variant={button.variant} disabled={processing} onClick={button.onClick}>
                            {button.label}
                        </Button>
                    ))}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
