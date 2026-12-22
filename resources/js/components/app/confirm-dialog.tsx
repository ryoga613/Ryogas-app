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
    // 送っている間は true。ボタンを押せなくして、2回送られるのを防ぐ
    processing?: boolean;
}

// 「本当に〇〇しますか？」と確かめるダイアログ。取り消しにくい操作の前に出す
export default function ConfirmDialog({ open, onOpenChange, title, body, buttons, processing = false }: ConfirmDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{body}</DialogDescription>
                <DialogFooter className="gap-2 sm:space-x-0">
                    <DialogClose asChild>
                        <Button variant="secondary">キャンセル</Button>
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
