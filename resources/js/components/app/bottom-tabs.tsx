import { Link, usePage } from '@inertiajs/react';

import { isCurrentItem, tabsFor } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

// スマホの、画面の下のタブ。PC（768px から）では左のメニューを使うので、出さない。
// sticky：ふだんは画面の下にくっつき、中身の場所はふさがない（fixed だと、一番下の中身がタブにかくれる）
export function BottomTabs() {
    const { props, url } = usePage<SharedData>();

    return (
        <nav aria-label="メニュー" className="bg-background sticky bottom-0 z-20 mt-auto flex border-t pb-[env(safe-area-inset-bottom)] md:hidden">
            {tabsFor(props.auth.user).map((item) => {
                const isCurrent = isCurrentItem(item, url);

                return (
                    <Link
                        key={item.url}
                        href={item.url}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'focus-visible:ring-ring flex h-16 min-w-0 flex-1 flex-col items-center justify-center gap-1 text-xs font-bold outline-hidden focus-visible:ring-[3px] focus-visible:ring-inset',
                            isCurrent ? 'text-sidebar-accent-foreground' : 'text-muted-foreground',
                        )}
                    >
                        <span className={cn('flex h-7 w-12 items-center justify-center rounded-md', isCurrent && 'bg-sidebar-accent')}>
                            {item.icon && <item.icon className="size-5" />}
                        </span>
                        {item.shortTitle ?? item.title}
                    </Link>
                );
            })}
        </nav>
    );
}
