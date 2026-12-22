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
    const [error, setError] = useState<string | null>(null);

    const changeOpen = (next: boolean) => {
        setError(null);
        setOpen(next);
    };

    const send = () => {
        // サーバーから答えが返ったか。通信が切れたときは、false のまま onFinish が呼ばれる
        let answered = false;
        // 答えが返ったら閉じる（操作できなかったときも、理由の文が一覧の上に出る）
        const close = () => {
            answered = true;
            setOpen(false);
        };
        // invalid：419（ログインの期限切れ）や 500 など、Inertia の画面ではない答えが返ったとき。
        // Inertia がエラー画面を上に重ねて出すので、ダイアログは閉じる
        // （開いたままだと、エラー画面の下にかくれたボタンを、見えないまま押せてしまうため）
        const stopListening = router.on('invalid', close);

        router.visit(url, {
            method,
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setError(null);
            },
            onSuccess: close,
            onError: close,
            onFinish: () => {
                stopListening();
                setProcessing(false);
                if (!answered) {
                    setError('結果を確かめられませんでした。画面を開き直して、今の状態を確かめてください。');
                }
            },
        });
    };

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
                buttons={[{ label, variant, onClick: send }]}
            />
        </>
    );
}
