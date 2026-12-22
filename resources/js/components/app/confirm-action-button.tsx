import { router } from '@inertiajs/react';
import { useState } from 'react';

import ConfirmDialog from '@/components/app/confirm-dialog';
import { Button, type ButtonProps } from '@/components/ui/button';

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
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const send = () => {
        router.visit(url, {
            method,
            preserveScroll: true,
            onStart: () => setProcessing(true),
            // うまくいっても、エラーでも閉じる（結果の文は、一覧の上に出る）
            onFinish: () => {
                setProcessing(false);
                setOpen(false);
            },
        });
    };

    return (
        <>
            <Button size="sm" variant={variant} disabled={disabled} onClick={() => setOpen(true)}>
                {label}
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title={title}
                body={body}
                processing={processing}
                buttons={[{ label, variant, onClick: send }]}
            />
        </>
    );
}
