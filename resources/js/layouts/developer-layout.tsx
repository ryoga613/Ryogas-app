import { Head, Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

export interface DeveloperMessage {
    text: string;
    isError: boolean;
}

interface DeveloperLayoutProps {
    title: string;
    // 操作の結果（「承認しました」など）。ないときは null
    message: DeveloperMessage | null;
    // 見出しの右に置くもの（しぼり込みなど）
    actions?: React.ReactNode;
    children: React.ReactNode;
}

const navItems = [
    { title: '会社', routeName: 'developer.companies' },
    { title: '止めたメールアドレス', routeName: 'developer.blocked-emails' },
    { title: '自分の設定', routeName: 'profile.edit' },
];

// 開発者の画面（/developer/…）の共通の枠。会社の画面とは別なので、サイドバーは使わない
export default function DeveloperLayout({ title, message, actions, children }: DeveloperLayoutProps) {
    return (
        <div className="bg-background min-h-svh">
            <Head title={title} />

            <header className="border-b">
                <nav className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-5 gap-y-2 px-4 py-3 text-sm">
                    {navItems.map((item) => {
                        const isCurrent = route().current(item.routeName);

                        return (
                            <Link
                                key={item.routeName}
                                href={route(item.routeName)}
                                aria-current={isCurrent ? 'page' : undefined}
                                className={cn('text-muted-foreground hover:text-foreground py-1', isCurrent && 'text-foreground font-semibold')}
                            >
                                {item.title}
                            </Link>
                        );
                    })}
                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        className="text-muted-foreground hover:text-foreground cursor-pointer py-1 sm:ml-auto"
                    >
                        ログアウト
                    </Link>
                </nav>
            </header>

            <main className="mx-auto max-w-5xl space-y-4 px-4 py-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{title}</h1>
                    {actions}
                </div>

                {message && (
                    <p
                        role={message.isError ? 'alert' : 'status'}
                        className={cn(
                            'text-sm font-medium',
                            message.isError ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400',
                        )}
                    >
                        {message.text}
                    </p>
                )}

                {children}
            </main>
        </div>
    );
}
