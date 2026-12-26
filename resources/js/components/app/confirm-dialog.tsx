import { useEffect, useRef } from 'react';

import { Button, type ButtonProps } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useReturnFocus } from '@/hooks/use-return-focus';
import { useIsSending } from '@/lib/requests';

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
    // 文とボタンの間に置くもの（役割を選ぶラジオボタンなど）。文字の入力欄があるときは、EditDialog を使う
    children?: React.ReactNode;
    // 閉じたあとは、開く前に選ばれていたもの（押したボタン）にもどす。それがもう画面にないときは、ここにもどす。
    // 選択肢を選んで開くときや、押したボタンが消えるときに渡す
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
    const returnFocus = useReturnFocus(returnFocusTo);
    const openedAt = useRef(0);
    // ダイアログの外で始めた送信（やることの追加など）の途中でも、終わるまで実行させない。理由は lib/requests.ts
    const isSending = useIsSending();

    // title も見るのは、開いたまま、次の確認に中身が替わることがあるため（承認の画面の「知らない人として報告」）
    useEffect(() => {
        if (open) {
            openedAt.current = Date.now();
        }
    }, [open, title]);

    // スマホでは、開くときに押したボタンと同じ場所に、実行するボタンが出ることがある。
    // すばやく2回押した人が、読まないまま実行しないように、開いてから（中身が替わってから）0.5秒は何もしない
    const runIfRead = (action: () => void) => {
        if (Date.now() - openedAt.current >= 500) {
            action();
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent
                // 名前がとても長いときや、スマホを横にしたときも、ボタンまでスクロールできるようにする
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
                // 外側を押すと閉じる。ただし、ボタンに重なった知らせ（トースト）の「×」を押したときは閉じない。
                // トーストはダイアログの外側にあるので、そのままだと、いっしょに閉じて、入力した内容が消えてしまう
                onInteractOutside={(event) => {
                    const pressed = event.detail.originalEvent.target;
                    if (pressed instanceof Element && pressed.closest('[data-sonner-toaster]')) {
                        event.preventDefault();
                    }
                }}
                {...returnFocus}
            >
                {/* overflow-wrap:anywhere：長いメールアドレスなどを途中で折り返す（スマホで右にはみ出さないように） */}
                <DialogTitle className="pr-6 leading-normal [overflow-wrap:anywhere]">{title}</DialogTitle>
                <DialogDescription className="[overflow-wrap:anywhere]">{body}</DialogDescription>
                {children}
                {error && (
                    <p role="alert" className="text-destructive text-sm font-medium">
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
                        <Button
                            key={button.label}
                            variant={button.variant}
                            disabled={processing || isSending}
                            onClick={() => runIfRead(button.onClick)}
                        >
                            {button.label}
                        </Button>
                    ))}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
