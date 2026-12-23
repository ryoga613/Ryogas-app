import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';

import { syncLogoutAcrossTabs } from '@/lib/logout-in-other-tabs';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        syncLogoutAcrossTabs(props.initialPage);

        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        // 緑のメニューの上でも、明るい背景の上でも見える色（--ring と同じ）
        color: '#508C63',
    },
});
