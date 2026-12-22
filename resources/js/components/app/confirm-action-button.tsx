import ConfirmDialog from '@/components/app/confirm-dialog';
import { Button, type ButtonProps } from '@/components/ui/button';
import { useConfirmedRequest } from '@/hooks/use-confirmed-request';

interface ConfirmActionButtonProps {
    label: string;
    title: string;
    body: string;
    url: string;
    method: 'post' | 'delete';
    variant?: ButtonProps['variant'];
    disabled?: boolean;
}

// 押すと確認のダイアログを出し、もう一度押すとサーバーに送るボタン（承認・停止・再開・解除）
export default function ConfirmActionButton({ label, title, body, url, method, variant, disabled }: ConfirmActionButtonProps) {
    const { open, changeOpen, processing, error, send } = useConfirmedRequest();

    return (
        <>
            <Button size="sm" variant={variant} disabled={disabled} onClick={() => changeOpen(true)}>
                {label}
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={changeOpen}
                title={title}
                body={body}
                processing={processing}
                error={error}
                buttons={[{ label, variant, onClick: () => send({ url, method }) }]}
            />
        </>
    );
}
