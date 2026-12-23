import { Toaster as Sonner } from 'sonner';

// トースト（画面の下に短く出る知らせ）を出す場所。app.tsx に1つだけ置き、toast.success('…') などで出す
export function Toaster() {
    return (
        <Sonner
            position="bottom-center"
            theme="light"
            // 読み上げソフト用の名前
            containerAriaLabel="お知らせ"
            toastOptions={{
                closeButtonAriaLabel: '閉じる',
                classNames: {
                    success: '[&_[data-icon]]:text-success',
                    error: '[&_[data-icon]]:text-destructive',
                    // 「×」は見た目が小さい（20px）ので、押せる範囲だけを 44px に広げる
                    closeButton: 'after:absolute after:-inset-3',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                    '--border-radius': 'var(--radius)',
                    fontFamily: 'inherit',
                } as React.CSSProperties
            }
        />
    );
}
