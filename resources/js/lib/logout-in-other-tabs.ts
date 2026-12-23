import { type SharedData } from '@/types';
import { router } from '@inertiajs/react';

// Inertia が画面に渡すデータのうち、ここで使うもの
interface PageData {
    clearHistory: boolean;
    props: object;
}

/**
 * ログアウトしたら、同じブラウザのほかのタブも、ログイン画面にする。
 * 履歴の鍵はタブごとにあるので、ログアウトしたタブが鍵を捨てても、ほかのタブでは「戻る」で前の画面が見えてしまうため。
 *
 * 合図を送るのは、サーバーから「鍵を捨てて」（clearHistory）と届いたとき。ログイン画面が出たときに届く
 * （AuthenticatedSessionController・Developer\LoginController の create）
 */
export function syncLogoutAcrossTabs(initialPage: PageData): void {
    // 同じアプリのタブどうしで合図を送れる、ブラウザの機能。自分が送った合図は、自分には届かない
    const channel = new BroadcastChannel('logout');
    let isLoggedIn = false;

    const lookAt = (page: PageData) => {
        isLoggedIn = Boolean((page.props as Partial<SharedData>).auth?.user);
    };
    const receiveFromServer = (page: PageData) => {
        lookAt(page);
        if (page.clearHistory) {
            channel.postMessage('logged-out');
        }
    };

    receiveFromServer(initialPage);
    router.on('success', (event) => receiveFromServer(event.detail.page));
    // 「戻る」「進む」で出した画面。サーバーから届いたものではないので、合図は送らない
    // （ログインしたあとに「戻る」でログイン画面へ戻っただけで、ほかのタブを読みこみ直してしまうため）
    router.on('navigate', (event) => lookAt(event.detail.page));

    channel.onmessage = () => {
        router.clearHistory();
        // 読みこみ直すと、もうログアウトしているので、サーバーがログイン画面へ送る
        if (isLoggedIn) {
            window.location.reload();
        }
    };
}
