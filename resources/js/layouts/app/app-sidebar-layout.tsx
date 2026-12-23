import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { BottomTabs } from '@/components/app/bottom-tabs';
import { SidebarInset } from '@/components/ui/sidebar';
import { type BreadcrumbItem } from '@/types';

// アプリの枠。PC は左のメニューと上のヘッダー、スマホは上の帯と下のタブ
export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <AppShell>
            <AppSidebar />
            {/* min-w-0：長い文字があっても、画面の幅からはみ出さないように */}
            <SidebarInset className="min-w-0">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
                <BottomTabs />
            </SidebarInset>
        </AppShell>
    );
}
