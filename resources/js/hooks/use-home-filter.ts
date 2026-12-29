import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import { runWhenIdle } from '@/lib/requests';
import { type HomeScope } from '@/types/home';

// 打つのが止まってから、探すまでの時間（ミリ秒）。1文字ごとに送らないため
const WAIT = 300;

/**
 * ホームのしぼり込み（呼び名で探す・自分の担当／全員）。
 * 送るときは、覚えておいた条件ではなく、そのときの最新の条件（wanted）を使う。
 * 答えを待つ間に打ち直したり、切り替えたりしても、最後の操作のとおりの一覧になるように
 *
 * @param scope 今出ている一覧の条件（サーバーから届いたもの）
 * @param q 今出ている一覧の条件（サーバーから届いたもの）
 * @param onChange しぼり込みを変えるときに呼ぶ（開いている行を閉じるため）
 */
export function useHomeFilter(scope: HomeScope, q: string, onChange: () => void) {
    const [text, setText] = useState(q);
    // 今出ている一覧が、もうすぐ入れ替わるか。画面は、この間だけ一覧を押せなくする
    const [isPending, setIsPending] = useState(false);
    const timer = useRef<number | undefined>(undefined);
    const isMounted = useRef(true);
    // 送る順番を待っているか。待つのは1つだけでよい（送るときに、最新の条件を見るため）
    const isWaiting = useRef(false);
    // 送って、答えを待っているか
    const isLoading = useRef(false);
    const wanted = useRef({ scope, q });
    const shown = useRef({ scope, q });

    useEffect(() => {
        shown.current = { scope, q };
    }, [scope, q]);

    // ほかの画面へ移ったら、待っていた検索はやめる（やめないと、移った先からホームに引き戻される）
    useEffect(() => {
        isMounted.current = true;

        return () => {
            isMounted.current = false;
            window.clearTimeout(timer.current);
        };
    }, []);

    const stopTimer = () => {
        window.clearTimeout(timer.current);
        timer.current = undefined;
    };

    // 打つのが止まるのを待つ・送る順番を待つ・答えを待つ、のどれかなら「もうすぐ入れ替わる」
    const updatePending = () => setIsPending(timer.current !== undefined || isWaiting.current || isLoading.current);

    const send = () => {
        isWaiting.current = false;
        const next = { ...wanted.current };
        // もう出ている一覧と同じ条件なら、送らない。前に失敗した条件は「出ている一覧」とちがうので、同じ言葉でも、もう一度送れる
        if (!isMounted.current || (next.scope === shown.current.scope && next.q === shown.current.q)) {
            updatePending();
            return;
        }

        let isDone = false;
        isLoading.current = true;
        onChange();
        router.get(
            route('home'),
            { ...(next.scope === 'all' && { scope: next.scope }), ...(next.q && { q: next.q }) },
            {
                preserveState: true,
                preserveScroll: true,
                // replace：1回探すたびに「戻る」の行き先が増えないように
                replace: true,
                onSuccess: () => {
                    isDone = true;
                },
                // 通信が切れたときも呼ばれるので、押せないままにはならない
                onFinish: () => {
                    isLoading.current = false;
                    updatePending();
                    // 切り替えに失敗したら、押す前に戻す（戻さないと、次に探したときに、いっしょに切り替わる）
                    if (!isDone && wanted.current.scope === next.scope) {
                        wanted.current.scope = shown.current.scope;
                    }
                },
            },
        );
    };

    const refresh = () => {
        stopTimer();
        if (!isWaiting.current) {
            isWaiting.current = true;
            updatePending();
            // 「返信した」などを送っている途中なら、終わってから探す（途中で始めると、送った結果がわからなくなる）
            runWhenIdle(send);
        }
    };

    const searchSoon = (value: string) => {
        wanted.current.q = value.trim();
        stopTimer();
        timer.current = window.setTimeout(refresh, WAIT);
        updatePending();
    };

    return {
        text,
        isPending,
        // isComposing：日本語に変換している途中なら true。決まるまで探さない（「たなk」のような途中の文字で探さないように）
        changeText: (value: string, isComposing: boolean) => {
            setText(value);
            if (isComposing) {
                stopTimer();
                updatePending();
            } else {
                searchSoon(value);
            }
        },
        searchSoon,
        // Enter を押したとき。待たずに探す
        searchNow: refresh,
        changeScope: (next: HomeScope) => {
            wanted.current.scope = next;
            refresh();
        },
    };
}
