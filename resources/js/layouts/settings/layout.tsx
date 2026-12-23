import { Head, Link, usePage } from '@inertiajs/react';

import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

// 自分の設定（プロフィール・パスワード）の共通の形。会社の人も、開発者も使う
export default function SettingsLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const currentPath = usePage().url.split('?')[0];
    const tabs = [
        { title: 'プロフィール', url: route('profile.edit', undefined, false) },
        { title: 'パスワード', url: route('password.edit', undefined, false) },
    ];

    return (
        <AppLayout breadcrumbs={[{ title: '自分の設定', href: '' }]}>
            <Head title={title} />

            <div className="w-full max-w-[960px] space-y-6 px-4 py-6">
                <Heading title="自分の設定" />

                <nav aria-label="自分の設定" className="flex border-b">
                    {tabs.map((tab) => {
                        const isCurrent = tab.url === currentPath;

                        return (
                            <Link
                                key={tab.url}
                                href={tab.url}
                                aria-current={isCurrent ? 'page' : undefined}
                                className={cn(
                                    'focus-visible:ring-ring -mb-px flex h-11 items-center border-b-2 px-4 text-[15px] font-bold outline-hidden focus-visible:ring-[3px]',
                                    isCurrent ? 'border-primary text-primary' : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                {tab.title}
                            </Link>
                        );
                    })}
                </nav>

                <div className="max-w-xl">{children}</div>

                {/* スマホでは左のメニューが出ないので、ここからログアウトする */}
                <div className="max-w-xl border-t pt-6 md:hidden">
                    <Button variant="outline" size="lg" className="w-full" asChild>
                        <Link href={route('logout')} method="post" as="button">
                            ログアウト
                        </Link>
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
