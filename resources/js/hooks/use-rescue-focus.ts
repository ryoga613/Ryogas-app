import { type RefObject, useEffect, useRef } from 'react';

// キーボードの位置がなくなったか。トーストの［元に戻す］を押したときも、トーストがこのあとすぐ消えるので、なくなったとみなす
function isFocusLost(): boolean {
    const focused = document.activeElement;

    return focused === null || focused === document.body || focused.closest('[data-sonner-toaster]') !== null;
}

/**
 * 一覧の中身が変わって、押したものがなくなったときに、キーボードの位置を一覧に戻す（target には tabIndex={-1} をつける）。
 * 戻さないと、キーボードで操作する人が、画面の一番上からやり直しになる。
 * ほかの欄に打ち始めていたら動かさない。はじめに開いたときも動かさない
 *
 * @param watched 一覧の中身を表す文字（id を並べたものなど）。これが変わったときに確かめる
 */
export function useRescueFocus(target: RefObject<HTMLElement | null>, watched: string): void {
    const handled = useRef(watched);

    useEffect(() => {
        const isChanged = handled.current !== watched;
        handled.current = watched;
        if (isChanged && isFocusLost()) {
            target.current?.focus({ preventScroll: true });
        }
    }, [target, watched]);
}
