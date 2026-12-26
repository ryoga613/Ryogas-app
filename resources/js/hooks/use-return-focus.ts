import { type RefObject, useRef } from 'react';

/**
 * ダイアログを閉じたら、もとのボタンに戻す（キーボードで操作する人が、続きから進めるように）。返した2つを DialogContent に渡す。
 * Radix は DialogTrigger にしか戻さないので、使っていないところでは自分で戻す。
 * 選択肢を選んで開くときや、一覧の行を消したときは、押したものがもう画面にないので、そのときに戻る先を target で渡す
 */
export function useReturnFocus(target?: RefObject<HTMLElement | null>) {
    // ダイアログを開く前に選ばれていたもの（押したボタンなど）
    const openedFrom = useRef<Element | null>(null);

    return {
        onOpenAutoFocus: () => {
            openedFrom.current = document.activeElement;
        },
        onCloseAutoFocus: (event: Event) => {
            event.preventDefault();
            const from = openedFrom.current;
            // isConnected：まだ画面にあるか。body は、何も選ばれていなかったという意味
            const isFromLeft = from instanceof HTMLElement && from.isConnected && from !== document.body;
            const element = isFromLeft ? from : target?.current;
            element?.focus();
        },
    };
}
