import { type Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { flushSync } from 'react-dom';

import { focusFirstError } from '@/lib/form-errors';
import { isUnknownResult, startOwnNotice } from '@/lib/toasts';
import { findUnsavedNotice } from '@/lib/unsaved-notices';

interface SaveOptions {
    preserveScroll: boolean;
    onSuccess: (page: Page) => void;
    onError: (errors: Record<string, unknown>) => void;
    onFinish: () => void;
}

interface UseEditDialogOptions {
    // 開くたびに呼ばれる。欄と合い札を、今の内容で入れ直す
    onOpen: () => void;
    // 1つの欄だけを直すダイアログで、その値がほかの人に変えられていたとき。欄を入れ直せるように、新しい画面のデータが届く
    onValueChanged?: (page: Page) => void;
    onError?: (errors: Record<string, unknown>) => void;
}

/**
 * 入力欄のあるダイアログの、開け閉めと保存。EditDialog といっしょに使う。
 * 入力した内容は、保存できるまで消さない。うまくいったときだけ閉じる
 */
export function useEditDialog({ onOpen, onValueChanged, onError }: UseEditDialogOptions) {
    const [open, setOpen] = useState(false);
    // 保存できなかった理由
    const [notice, setNotice] = useState<string | null>(null);
    // もうこのダイアログからは保存できない（ほかの人が先に変えていたなど）
    const [isStale, setIsStale] = useState(false);

    const changeOpen = (next: boolean) => {
        if (next) {
            onOpen();
            setNotice(null);
            setIsStale(false);
        }
        setOpen(next);
    };

    // submit には、useForm の put や post を呼ぶ関数を渡す
    const save = (event: FormEvent<HTMLFormElement>, submit: (options: SaveOptions) => void) => {
        event.preventDefault();
        const form = event.currentTarget;
        // サーバーから答えが返ったか。通信が切れたときは、false のまま onFinish が呼ばれる
        let answered = false;
        // invalid：Inertia の画面ではない答えが返ったとき。入力した内容が消えないように、できるだけ開いたままにする
        const stopListening = router.on('invalid', (event) => {
            const { response } = event.detail;

            // メンテナンス中の 503 などは、answered を false のままにして、onFinish で理由を出す。
            // ほかは、lib/toasts.ts と lib/protect-history.ts が、トーストで知らせる
            answered = !isUnknownResult(response);

            // 開発中の 500 は、原因を調べられるように、Inertia がエラー画面を上に重ねて出す。
            // ダイアログが開いたままだと、そのエラー画面を押せないので閉じる
            if (response.status === 500 && response.headers['x-show-as-toast'] !== 'true') {
                setOpen(false);
            }
        });
        const endOwnNotice = startOwnNotice();
        setNotice(null);

        submit({
            preserveScroll: true,
            onSuccess: (page) => {
                answered = true;
                const unsaved = findUnsavedNotice(page.props.status);

                if (unsaved === undefined) {
                    setOpen(false);
                    return;
                }

                setNotice(unsaved.text + (unsaved.whenStale ?? ''));
                if (unsaved.isStale) {
                    // 欄も合い札も新しくしない。片方だけ新しくすると、古い内容で上書きできてしまう
                    setIsStale(true);
                } else {
                    onValueChanged?.(page);
                }
            },
            onError: (errors) => {
                answered = true;
                // flushSync：画面の書きかえを、ここで終わらせる。onError で出し直した欄に、下の行でキーボードの位置を移せるように
                flushSync(() => onError?.(errors));
                focusFirstError(form, errors);
            },
            onFinish: () => {
                stopListening();
                endOwnNotice();
                if (!answered) {
                    setNotice('結果を確かめられませんでした。画面を開き直して、今の内容を確かめてください。');
                }
            },
        });
    };

    return { open, changeOpen, notice, isStale, save };
}
