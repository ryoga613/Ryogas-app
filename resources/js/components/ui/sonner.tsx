import { useEffect } from 'react';
import { Toaster as Sonner } from 'sonner';

import { showKeptFailureToast } from '@/lib/toasts';

// トースト（画面の下に短く出る知らせ）を出す場所。app.tsx に1つだけ置き、toast.success('…') などで出す
export function Toaster() {
    // 前のページで残した知らせを出す。ここより早いと、出す場所がまだなくて、消えてしまう
    useEffect(showKeptFailureToast, []);

    return (
        <Sonner
            position="bottom-center"
            theme="light"
            // スマホでは、下のタブの上に出す（値は app.css）。600px より狭いと mobileOffset、広いと offset が使われる
            offset={{ bottom: 'var(--toast-bottom)' }}
            mobileOffset={{ bottom: 'var(--toast-bottom)' }}
            // 読み上げソフト用の名前
            containerAriaLabel="お知らせ"
            toastOptions={{
                closeButtonAriaLabel: '閉じる',
                classNames: {
                    success: '[&_[data-icon]]:text-success',
                    error: '[&_[data-icon]]:text-destructive',
                    // 「×」は見た目が小さい（20px）ので、押せる範囲だけを 44px に広げる
                    closeButton: 'after:absolute after:-inset-3',
                    // ［元に戻す］など。見た目は 32px で、押せる範囲を 44px にする
                    actionButton: 'relative h-8! px-3! text-sm! after:absolute after:-inset-1.5',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                    '--border-radius': 'var(--radius)',
                    fontFamily: 'inherit',
                    // ダイアログが開いている間、Radix は、ダイアログの外を全部押せなくする。
                    // 知らせはダイアログのボタンに重なることがあるので、「×」で閉じられるように、ここだけは押せるままにする
                    pointerEvents: 'auto',
                } as React.CSSProperties
            }
        />
    );
}
