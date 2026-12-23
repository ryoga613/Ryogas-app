import { router } from '@inertiajs/react';
import { toast } from 'sonner';

/**
 * サーバーが Inertia::flash('success', '停止しました。') で送った文を、トーストで出す。
 * flash は1回だけ届き、履歴に残らない。ふつうの props で送ると、「戻る」のたびにまた出てしまう。
 * 失敗の文は、消えると見落とすので、ここではなく画面の中に出す（ResultMessage）
 */
export function showFlashToasts(): void {
    router.on('flash', (event) => {
        const { success } = event.detail.flash;

        if (typeof success === 'string') {
            toast.success(success);
        }
    });
}
