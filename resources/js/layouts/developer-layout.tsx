import { Head } from '@inertiajs/react';

import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import AppLayout from '@/layouts/app-layout';

interface DeveloperLayoutProps {
    title: string;
    // 操作できなかった理由など、画面に残す文。ないときは null
    message: ResultMessageContent | null;
    // 見出しの右に置くもの（しぼり込みなど）
    actions?: React.ReactNode;
    children: React.ReactNode;
}

// 開発者の画面（/developer/…）の共通の形（見出し・操作の結果・中身）。
// 外側の枠（サイドバーとヘッダー）は、会社の画面と同じ AppLayout を使う。メニューの中身は app-sidebar.tsx で選ぶ
export default function DeveloperLayout({ title, message, actions, children }: DeveloperLayoutProps) {
    return (
        // ヘッダーに出す画面の名前。最後の項目（今の画面）はリンクにならないので、href は使われない
        <AppLayout breadcrumbs={[{ title, href: '' }]}>
            <Head title={title} />

            <div className="w-full max-w-5xl space-y-4 px-4 py-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{title}</h1>
                    {actions}
                </div>

                <ResultMessage message={message} />

                {children}
            </div>
        </AppLayout>
    );
}
