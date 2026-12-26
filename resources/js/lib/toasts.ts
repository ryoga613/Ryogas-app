import { router } from '@inertiajs/react';
import { toast } from 'sonner';

import { runWhenIdle } from '@/lib/requests';
import { findUnsavedNotice } from '@/lib/unsaved-notices';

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

const keptMessageKey = 'kept-failure-toast';

// ページごと読みこみ直す前に呼ぶ。トーストは読みこみ直すと消えるので、文をタブに残しておき、移った先で出す
export function keepFailureToast(message: string): void {
    sessionStorage.setItem(keptMessageKey, message);
}

// 残しておいた文があれば出す。トーストを出す場所（components/ui/sonner.tsx）の準備ができたときに呼ばれる
export function showKeptFailureToast(): void {
    const message = sessionStorage.getItem(keptMessageKey);

    if (message !== null) {
        sessionStorage.removeItem(keptMessageKey);
        showFailureToast(message);
    }
}

interface PageResult {
    status?: unknown;
    errors?: Record<string, string>;
}

/**
 * 保存しなかった理由が、ページの最初の表示といっしょに届いたときに知らせる。
 * アプリを新しくした（デプロイした）直後は、保存したあとに Inertia がページごと読みこみ直す。
 * 理由を出すはずのダイアログは、入力した内容といっしょに消えているので、ここで知らせないと、保存できたように見えてしまう
 */
export function keepUnsavedNotice({ status, errors = {} }: PageResult): void {
    const [firstError] = Object.values(errors);
    const message = findUnsavedNotice(status)?.text ?? (firstError && `操作できませんでした。${firstError}`);

    if (message) {
        keepFailureToast(message);
    }
}

// 答えがもらえなかったときの理由を、自分の中に出すダイアログの数（送っている間だけ数える）
let requestsWithOwnNotice = 0;

/**
 * 「結果を確かめられませんでした」を自分の中に出すダイアログが、送る前に呼ぶ。同じことを、トーストでも出さないため。
 * 返ってきた関数を、送り終わったら（onFinish で）呼ぶ
 */
export function startOwnNotice(): () => void {
    requestsWithOwnNotice++;

    return () => {
        requestsWithOwnNotice--;
    };
}

interface ErrorResponse {
    status: number;
    headers: Record<string, unknown>;
}

// サーバー（bootstrap/app.php）が印をつけた、理由のわかっているエラーか
const hasKnownReason = ({ headers }: ErrorResponse) => headers['x-show-as-toast'] === 'true';

/**
 * 操作できたかどうかが、わからない答えか（メンテナンス中の 503 など）。
 * 419 は lib/protect-history.ts が知らせる。印のない 500 は開発中だけで、原因を調べられるように Inertia がエラー画面を出す
 */
export const isUnknownResult = (response: ErrorResponse) => !hasKnownReason(response) && ![419, 500].includes(response.status);

// 通信が切れたときや、わからない答えが返ったときの知らせ。画面を開くだけ（GET）なら、確かめてもらうことはない
function showUnknownResult(method?: string): void {
    if (requestsWithOwnNotice === 0) {
        showFailureToast(
            method?.toLowerCase() === 'get'
                ? '画面を開けませんでした。通信を確かめてから、もう一度操作してください。'
                : '結果を確かめられませんでした。できているかどうかを確かめてから、もう一度操作してください。',
        );
    }
}

// ［元に戻す］つきの知らせ。押しまちがいに気づいてから押せるように、ふつうの知らせ（4秒）より長く出す
function showUndoable(message: string, undo: () => void): void {
    toast.success(message, { duration: 8000, action: { label: '元に戻す', onClick: () => runWhenIdle(undo) } });
}

// やることを完了にした知らせ。サーバーが本当に変えたときだけ届く（TodoController::setCompleted）
const showTodoCompleted = (todoId: string) =>
    showUndoable('完了にしました', () => router.put(route('todos.completion', todoId), { completed: false }, { preserveScroll: true }));

// 「返信した」で「連絡あり」の印を外した知らせ（MessageController::reply）
const showReplied = (messageId: string) =>
    showUndoable('「返信した」を記録しました', () => router.delete(route('messages.undo-reply', messageId), { preserveScroll: true }));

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
 * 何も変えなかったときは 'info' で送る。
 * flash は1回だけ届き、履歴に残らない。ふつうの props で送ると、「戻る」のたびにまた出てしまう。
 * 操作できなかった理由をサーバーが送るときは、消えると見落とすので、トーストではなく画面の中に出す（ResultMessage）
 */
export function setUpToasts(): void {
    router.on('flash', (event) => {
        const { success, info, completedTodo, repliedMessage } = event.detail.flash;

        if (typeof success === 'string') {
            toast.success(success);
        }
        if (typeof info === 'string') {
            toast.info(info);
        }
        if (typeof completedTodo === 'string') {
            showTodoCompleted(completedTodo);
        }
        if (typeof repliedMessage === 'string') {
            showReplied(repliedMessage);
        }
    });

    // 次の操作が始まったら、前の「できませんでした」は消す。残すと、やり直してうまくいったあとや、次にログインした人にも見えてしまう
    router.on('start', dismissFailureToast);

    // 送信がエラーになったとき。サーバー（bootstrap/app.php）が印をつけて返すので、もとの画面のまま知らせる。
    // 印がなくても、メンテナンス中の 503 などは、サーバーの英語の画面を重ねずに知らせる（preventDefault で重ねるのを止める）
    router.on('invalid', (event) => {
        const { response } = event.detail;

        if (hasKnownReason(response)) {
            event.preventDefault();
            showFailureToast(submitErrorMessages[response.status] ?? submitErrorMessages[500]);
        } else if (isUnknownResult(response)) {
            event.preventDefault();
            showUnknownResult(response.config.method);
        }
    });

    // 通信が切れて、答えが届かなかったとき。サーバーでは済んでいるかもしれないので、もう一度押す前に確かめてもらう
    // （何も出ないと、押し直して、同じお客さんを2回登録してしまう）
    router.on('exception', (event) => {
        const { config } = event.detail.exception as { config?: { method?: string } };
        showUnknownResult(config?.method);
    });
}
