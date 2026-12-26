import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';

import { Toaster } from '@/components/ui/sonner';
import { protectHistory } from '@/lib/protect-history';
import { setUpRequestCount } from '@/lib/requests';
import { keepUnsavedNotice, setUpToasts } from '@/lib/toasts';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        protectHistory(props.initialPage);
        setUpRequestCount();
        setUpToasts();
        keepUnsavedNotice(props.initialPage.props);

        const root = createRoot(el);

        root.render(
            <>
                <App {...props} />
                {/* App の外に置くので、画面が変わってもトーストは消えない */}
                <Toaster />
            </>,
        );
    },
    progress: {
        // 緑のメニューの上でも、明るい背景の上でも見える色（--ring と同じ）
        color: '#508C63',
    },
});
