import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData, type User } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { BookOpen, Building2, Folder, LayoutGrid, MailX, Users } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        url: 'https://github.com/laravel/react-starter-kit',
        icon: Folder,
    },
    {
        title: 'Documentation',
        url: 'https://laravel.com/docs/starter-kits',
        icon: BookOpen,
    },
];

// ログインしている人に合わせて、メニューを選ぶ。いちばん上の項目が、ロゴを押したときの行き先になる。
// ここで変わるのは見た目だけ。画面を開いてよいかは、Laravel の門番（company-member・developer）と UserPolicy が決める
function menuFor(user: User): NavItem[] {
    if (user.is_developer) {
        return [
            { title: '会社', url: route('developer.companies', undefined, false), icon: Building2 },
            { title: '止めたメールアドレス', url: route('developer.blocked-emails', undefined, false), icon: MailX },
        ];
    }

    if (user.role === 'admin') {
        return [...mainNavItems, { title: '社員', url: route('settings.members', undefined, false), icon: Users }];
    }

    return mainNavItems;
}

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const items = menuFor(auth.user);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={items[0].url}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
