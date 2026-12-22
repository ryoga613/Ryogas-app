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
}

// 「本当に〇〇しますか？」と確かめるダイアログ。取り消しにくい操作の前に出す
export default function ConfirmDialog({ open, onOpenChange, title, body, buttons, processing = false, error = null }: ConfirmDialogProps) {
    return (
        <Dialog open={open} onOpenChange={(next) => !processing && onOpenChange(next)}>
            <DialogContent>
                {/* overflow-wrap:anywhere：長いメールアドレスなどを途中で折り返す（スマホで右にはみ出さないように） */}
                <DialogTitle className="pr-6 leading-normal [overflow-wrap:anywhere]">{title}</DialogTitle>
                <DialogDescription className="[overflow-wrap:anywhere]">{body}</DialogDescription>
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
