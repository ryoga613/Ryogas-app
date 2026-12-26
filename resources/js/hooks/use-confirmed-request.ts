import { router } from '@inertiajs/react';
import { useState } from 'react';

import { isUnknownResult, showFailureToast, startOwnNotice } from '@/lib/toasts';

interface ConfirmedRequest {
    url: string;
    method: 'post' | 'put' | 'delete';
    data?: Record<string, string>;
    // true なら、画面の位置と、ほかの欄に書きかけの内容を残す。失敗の理由を画面の一番上に出す操作では使わない（見えなくなるため）
    keepPage?: boolean;
}

// 確認のダイアログの開け閉めと、サーバーへの送信。ConfirmDialog といっしょに使う
export function useConfirmedRequest() {
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const changeOpen = (next: boolean) => {
        setError(null);
        setOpen(next);
    };

    const send = ({ url, method, data, keepPage = false }: ConfirmedRequest) => {
        // サーバーから答えが返ったか。通信が切れたときは、false のまま onFinish が呼ばれる
        let answered = false;
        // 答えが返ったら閉じる（操作できなかったときも、理由の文が一覧の上に出る）
        const close = () => {
            answered = true;
            setOpen(false);
        };
        // invalid：Inertia の画面ではない答えが返ったとき。419（時間切れ）は lib/protect-history.ts、
        // 403・404・429・500 は lib/toasts.ts が理由を知らせる。
        // 開発中の 500 などは、Inertia がエラー画面を上に重ねて出す。どちらも、ダイアログは閉じる
        // （開いたままだと、エラー画面の下にかくれたボタンを、見えないまま押せてしまうため）。
        // メンテナンス中の 503 などは、閉じずに、onFinish で理由を出す
        const stopListening = router.on('invalid', (event) => {
            if (!isUnknownResult(event.detail.response)) {
                close();
            }
        });
        const endOwnNotice = startOwnNotice();

        router.visit(url, {
            method,
            data,
            // ふつうは位置を残さない。失敗したときの文は画面の一番上に出るので、下のほうで押しても見えるよう、上に戻す
            preserveScroll: keepPage,
            preserveState: keepPage,
            onStart: () => {
                setProcessing(true);
                setError(null);
            },
            onSuccess: (page) => {
                close();
                // 確かめている間に、ほかの人が変えていた（app/Exceptions/CaseChangedException.php）
                if (page.props.status === 'case-changed') {
                    showFailureToast('ほかの人が先に変えたので、実行していません。今の内容を確かめてください。');
                }
            },
            onError: close,
            onFinish: () => {
                stopListening();
                endOwnNotice();
                setProcessing(false);
                if (!answered) {
                    setError('結果を確かめられませんでした。画面を開き直して、今の状態を確かめてください。');
                }
            },
        });
    };

    return { open, changeOpen, processing, error, send };
}
