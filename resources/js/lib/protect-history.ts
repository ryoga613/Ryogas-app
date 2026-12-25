import { keepFailureToast, showFailureToast } from '@/lib/toasts';
import { type SharedData } from '@/types';
import { router } from '@inertiajs/react';

// Inertia が画面に渡すデータのうち、ここで使うもの
interface PageData {
    component: string;
    url: string;
    clearHistory: boolean;
    props: object;
}

// 履歴がだれのものかを覚えておく名前。履歴の鍵と同じで、タブごとに保存する
const ownerKey = 'history-owner';

// このタブを使っていたのが開発者なら 'true'
const usedByDeveloperKey = 'used-by-developer';

const loginExpiredMessage =
    'ログインが切れたため、操作できませんでした。入力した内容は保存されていません。ログインしてから、もう一度操作してください。';

const userOf = (page: PageData) => (page.props as Partial<SharedData>).auth?.user ?? null;

/**
 * ログアウトしたあとや、別の人がログインしたあとに、「戻る」で前の人の画面が見えないようにする。
 * 画面の履歴は暗号化してある（config/inertia.php）ので、鍵を捨てれば読めなくなり、「戻る」のときはサーバーに聞き直す。
 *
 * 1. ログイン画面が出たら、ほかのタブにも合図を送り、鍵を捨ててログイン画面へ移らせる（鍵はタブごとにあるため）
 * 2. 合図が届かなかったタブ（ほかのサイトを見ていたなど）のために、人が変わっていたら鍵を捨てる
 * 3. 開発者が使っていたタブにふつうのログイン画面が届いたら、開発者用のログイン画面へ移す
 *
 * 画面を描く前に呼ぶこと。あとから呼ぶと、Inertia が先に履歴を読んで、前の人の画面を出してしまう
 */
export function protectHistory(initialPage: PageData): void {
    // 同じアプリのタブどうしで合図を送れる、ブラウザの機能。自分が送った合図は、自分には届かない
    const channel = new BroadcastChannel('logout');
    let isLoggedIn = false;
    // 419 のあとに、今の画面を取り直している間は true
    let isCheckingLogin = false;

    const wasUsedByDeveloper = () => sessionStorage.getItem(usedByDeveloperKey) === 'true';

    // サーバーから届いた画面。「戻る」で履歴から出した画面では呼ばない
    // （前の人の画面を今の人とまちがえたり、ログイン画面へ戻っただけで合図を送ったりしてしまうため）
    const receiveFromServer = (page: PageData) => {
        const user = userOf(page);
        const userId = user?.id ?? null;

        // 時間切れのあとは、サーバーにはだれだったかがわからず、行き先が URL だけで決まる（bootstrap/app.php の redirectGuestsTo）。
        // 設定の画面は会社の人と同じ URL なので、開発者が、入れない /login に着いてしまう。
        // 記録は移る前に消す。残すと、そのあと自分で /login を開いた人まで、毎回移してしまう。
        // 鍵を捨てるのと、ほかのタブへの合図は、移った先のログイン画面でする
        if (page.component === 'auth/login' && wasUsedByDeveloper()) {
            sessionStorage.removeItem(usedByDeveloperKey);
            // ページごと読みこみ直すので、ここで出したトーストは消える。文を残して、移った先で出す
            if (isCheckingLogin) {
                keepFailureToast(loginExpiredMessage);
            }
            window.location.replace(route('developer.login'));
            return;
        }

        const ownerId = sessionStorage.getItem(ownerKey);

        // DB の不調などで、ログインを確かめる前にエラーになったときは、だれかがわからず null になる。
        // そのときも鍵を捨てる。残すと、もし人が変わっていたら、前の人の画面が「戻る」で見えてしまうため
        if (ownerId !== null && ownerId !== userId) {
            router.clearHistory();
        }
        if (user === null) {
            sessionStorage.removeItem(ownerKey);
            // エラーの画面では残す。時間切れの開発者が、そこから「ホームへ戻る」を押したときに、開発者用のログイン画面へ移すため
            if (page.component !== 'errors/error') {
                sessionStorage.removeItem(usedByDeveloperKey);
            }
        } else {
            sessionStorage.setItem(ownerKey, user.id);
            sessionStorage.setItem(usedByDeveloperKey, String(user.is_developer));
        }

        isLoggedIn = user !== null;

        // clearHistory は、サーバーがログイン画面を出すときに true になる
        // （AuthenticatedSessionController・Developer\LoginController の create）
        if (page.clearHistory) {
            channel.postMessage('logged-out');
        }
    };

    receiveFromServer(initialPage);
    router.on('success', (event) => receiveFromServer(event.detail.page));
    router.on('navigate', (event) => {
        isLoggedIn = userOf(event.detail.page) !== null;
    });

    channel.onmessage = () => {
        router.clearHistory();
        // 読みこみ直し（reload）にすると、このタブの URL が「ログインしたあとの行き先」として記録され、
        // 次にログインした人が、その人には開けない画面へ送られることがある。そこで、ログイン画面へ移る。
        // どちらのログイン画面かは、このタブを使っていた人で決める（合図を送ったタブは、ちがう種類の人が使っていることもある）
        if (isLoggedIn) {
            window.location.replace(route(wasUsedByDeveloper() ? 'developer.login' : 'login'));
        }
    };

    // 419：時間切れなどで、フォームの合言葉（CSRF トークン）が合わなかったとき。そのままだと、エラーの下に前の画面が残る。
    // 今の画面のデータだけを取り直すと、ログインが切れていればログイン画面へ移り、
    // 切れていなければ、入力した文字を残したまま、新しい合言葉でもう一度送れる
    // （ログインと会員登録のパスワードだけは、それぞれの画面が空にするので、打ち直しになる）
    router.on('invalid', (event) => {
        if (event.detail.response.status === 419) {
            event.preventDefault();

            // ログアウトを押した人には、「操作できませんでした」と出さない（ログインは切れていて、思ったとおりになっている）
            const wasLoggingOut =
                new URL(event.detail.response.config.url ?? '', window.location.origin).pathname === route('logout', undefined, false);
            const pathBefore = window.location.pathname;
            let movedToLogin = false;
            isCheckingLogin = !wasLoggingOut;
            router.reload({
                onSuccess: (page) => {
                    // ログインしたまま別の画面へ移ることもある（承認待ちの画面を開いている間に承認されたときなど）
                    movedToLogin = userOf(page) === null && new URL(page.url, window.location.origin).pathname !== pathBefore;
                },
                // どちらのときも、操作できたように見えるので、できなかったことを伝える（通信が切れて取り直せなかったときも）
                onFinish: () => {
                    isCheckingLogin = false;
                    if (movedToLogin && !wasLoggingOut) {
                        showFailureToast(loginExpiredMessage);
                    } else if (!movedToLogin) {
                        showFailureToast('時間がたったため、操作できませんでした。もう一度操作してください。');
                    }
                },
            });
        }
    });
}
