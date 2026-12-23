import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';

import AppLogoIcon from '@/components/app-logo-icon';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserMenuContent } from '@/components/user-menu-content';
import { hasUserMenuInHeader, menuFor } from '@/lib/menu';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            {/* スマホの上の帯。画面の名前は、すぐ下の見出しと下のタブでわかるので、アプリの名前を出す */}
            <header className="bg-sidebar text-sidebar-foreground flex h-14 shrink-0 items-center justify-between gap-3 px-4 md:hidden">
                <Link
                    href={menuFor(auth.user)[0].url}
                    className="focus-visible:ring-sidebar-ring flex h-11 items-center gap-2 rounded-md text-white outline-hidden focus-visible:ring-[3px]"
                >
                    <AppLogoIcon className="text-sidebar-primary size-5 fill-current" />
                    <span className="text-lg font-extrabold">リョウガズ</span>
                </Link>

                {hasUserMenuInHeader(auth.user) && (
                    <DropdownMenu>
                        <DropdownMenuTrigger className="focus-visible:ring-sidebar-ring flex h-11 min-w-0 items-center gap-1 rounded-md px-2 text-[15px] font-bold outline-hidden focus-visible:ring-[3px]">
                            <span className="truncate">{auth.user.name}</span>
                            <ChevronDown className="size-4 shrink-0" />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent className="min-w-56 rounded-lg" align="end">
                            <UserMenuContent user={auth.user} />
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </header>

            <header className="hidden h-16 shrink-0 items-center gap-2 border-b px-4 md:flex">
                <SidebarTrigger className="-ml-2" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </header>
        </>
    );
}
