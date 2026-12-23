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

const submitErrorMessages: Record<number, string> = {
    403: 'この操作をする権限がないため、操作できませんでした。',
    404: '相手のデータがもうないため、操作できませんでした。画面を読みこみ直して、確かめてください。',
    429: '短い間に何度も操作があったため、操作できませんでした。1分ほど待ってから、もう一度操作してください。',
    500: 'アプリの中で問題が起きたため、操作できませんでした。時間をおいて、もう一度操作してください。',
};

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

    // 送信がエラーになったとき。サーバー（bootstrap/app.php）が印をつけて返すので、もとの画面のまま知らせる。
    // 印がないとき（開発中の 500 など）は何もしない。Inertia が、エラーの中身を上に重ねて出す
    router.on('invalid', (event) => {
        const { status, headers } = event.detail.response;

        if (headers['x-show-as-toast'] === 'true') {
            event.preventDefault();
            showFailureToast(submitErrorMessages[status] ?? submitErrorMessages[500]);
        }
    });
}
