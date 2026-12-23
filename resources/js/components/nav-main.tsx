import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { isCurrentItem } from '@/lib/menu';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [] }: { items: NavItem[] }) {
    const { url } = usePage();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>メニュー</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const isCurrent = isCurrentItem(item, url);

                    return (
                        <SidebarMenuItem key={item.title}>
                            {/* tooltip：サイドバーをたたんでアイコンだけにしたとき、マウスをのせると名前が出る */}
                            <SidebarMenuButton asChild isActive={isCurrent} tooltip={item.title}>
                                {/* aria-current：色が見えない人にも、読み上げソフトで「今の画面」と伝える */}
                                <Link href={item.url} aria-current={isCurrent ? 'page' : undefined}>
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
