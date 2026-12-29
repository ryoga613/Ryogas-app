import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

// もう画面に出した内容の印を、タブに残しておく場所。変数だと、途中でページごと読みこみ直したときに忘れてしまう
const storageKey = 'shown-page-ids';
// 残しておく数。これより前の画面まで「戻る」人は、ほとんどいない
const KEEP = 50;

/**
 * ブラウザの「戻る」で開いたとき、最新の内容を読み直す。
 * Inertia は、「戻る」ではサーバーに聞かず、前に出した内容をそのまま出す。案件詳細でやることを完了にしてホームへ戻ると、
 * 終わったはずのやることがまだ残って見えてしまう
 *
 * @param loadId サーバーが、開くたびに変える印。前と同じなら、前の内容が出ている
 * @returns 読み直している途中か（今出ている内容が、もうすぐ入れ替わるか）
 */
export function useFreshPage(loadId: string): boolean {
    const [isReloading, setIsReloading] = useState(false);

    useEffect(() => {
        const shownIds = (sessionStorage.getItem(storageKey) ?? '').split(',');
        if (shownIds.includes(loadId)) {
            router.reload({ onStart: () => setIsReloading(true), onFinish: () => setIsReloading(false) });
        } else {
            sessionStorage.setItem(storageKey, [...shownIds, loadId].slice(-KEEP).join());
        }
    }, [loadId]);

    return isReloading;
}
