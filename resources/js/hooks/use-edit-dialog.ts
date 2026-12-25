import { type Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { flushSync } from 'react-dom';

import { focusFirstError } from '@/lib/form-errors';

interface SaveOptions {
    preserveScroll: boolean;
    onSuccess: (page: Page) => void;
    onError: (errors: Record<string, unknown>) => void;
    onFinish: () => void;
}

interface UseEditDialogOptions {
    // 開くたびに呼ばれる。欄と合い札を、今の内容で入れ直す
    onOpen: () => void;
    // 内見日がほかの人に変えられていたとき。新しい画面のデータが届く
    onViewingDateChanged?: (page: Page) => void;
    onError?: () => void;
}

/**
 * 案件を直すダイアログの、開け閉めと保存。EditDialog といっしょに使う。
 * 入力した内容は、保存できるまで消さない。うまくいったときだけ閉じる
 */
export function useEditDialog({ onOpen, onViewingDateChanged, onError }: UseEditDialogOptions) {
    const [open, setOpen] = useState(false);
    // 保存できなかった理由
    const [notice, setNotice] = useState<string | null>(null);
    // ほかの人が先に変えていて、もうこのダイアログからは保存できない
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
            const { status, headers } = event.detail.response;

            if (headers['x-show-as-toast'] === 'true' || status === 419) {
                // 理由は lib/toasts.ts と lib/protect-history.ts が、トーストで知らせる
                answered = true;
            } else if (status === 500) {
                // 開発中の 500 は、原因を調べられるように、Inertia がエラー画面を上に重ねて出す。
                // ダイアログが開いたままだと、そのエラー画面を押せないので閉じる
                answered = true;
                setOpen(false);
            } else {
                // メンテナンス中の 503 など。エラー画面は出さない。answered が false のままなので、onFinish が理由を出す
                event.preventDefault();
            }
        });
        setNotice(null);

        submit({
            preserveScroll: true,
            onSuccess: (page) => {
                answered = true;

                if (page.props.status === 'case-changed') {
                    // 欄も合い札も新しくしない。片方だけ新しくすると、古い内容で上書きできてしまう
                    setNotice('ほかの人が先に変えたので、保存していません。閉じて今の内容を確かめてから、もう一度直してください。');
                    setIsStale(true);
                } else if (page.props.status === 'viewing-date-changed') {
                    setNotice('ほかの人が内見日を変えています。今の内見日を確かめて、もう一度変えてください。');
                    onViewingDateChanged?.(page);
                } else {
                    setOpen(false);
                }
            },
            onError: (errors) => {
                answered = true;
                // flushSync：画面の書きかえを、ここで終わらせる。onError で出し直した欄に、下の行でキーボードの位置を移せるように
                flushSync(() => onError?.());
                focusFirstError(form, errors);
            },
            onFinish: () => {
                stopListening();
                if (!answered) {
                    setNotice('結果を確かめられませんでした。画面を開き直して、今の内容を確かめてください。');
                }
            },
        });
    };

    return { open, changeOpen, notice, isStale, save };
}
