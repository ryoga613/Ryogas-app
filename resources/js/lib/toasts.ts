import { router } from '@inertiajs/react';
import { toast } from 'sonner';

// 今出ている「できませんでした」の番号。
// 決まった番号（id）を使い回さないのは、消した直後に同じ番号で出すと、新しいほうまで消えてしまうため（sonner は少し遅れて消す）
let failureToast: string | number | null = null;

function dismissFailureToast(): void {
    if (failureToast !== null) {
        toast.dismiss(failureToast);
        failureToast = null;
    }
}

// 操作できなかったことを知らせる。見落とさないように、閉じるか、次の操作をするまで消さない
export function showFailureToast(message: string): void {
    dismissFailureToast();
    failureToast = toast.error(message, { duration: Infinity, closeButton: true });
}

/**
 * どの画面でも使う、トースト（画面の下に出る知らせ）の準備。
 *
 * うまくいった知らせは、サーバーが Inertia::flash('success', '停止しました。') で送る。
 * flash は1回だけ届き、履歴に残らない。ふつうの props で送ると、「戻る」のたびにまた出てしまう。
 * 操作できなかった理由をサーバーが送るときは、消えると見落とすので、トーストではなく画面の中に出す（ResultMessage）
 */
export function setUpToasts(): void {
    router.on('flash', (event) => {
        const { success } = event.detail.flash;

        if (typeof success === 'string') {
            toast.success(success);
        }
    });

    // 次の操作が始まったら、前の「できませんでした」は消す。残すと、やり直してうまくいったあとや、次にログインした人にも見えてしまう
    router.on('start', dismissFailureToast);

    // 429：短い間に何度も送信したとき。エラーの画面に替えると入力した文字が消えるので、もとの画面のまま知らせる
    router.on('invalid', (event) => {
        if (event.detail.response.status === 429) {
            event.preventDefault();
            showFailureToast('短い間に何度も操作があったため、操作できませんでした。1分ほど待ってから、もう一度操作してください。');
        }
    });
}
