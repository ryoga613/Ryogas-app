import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    [key: string]: unknown;
}

export type UserRole = 'admin' | 'sales';

// サーバーから届くのは、HandleInertiaRequests の auth.user に書いた列だけ（avatar はまだ列がなく、いつも空）
export interface User {
    id: string; // ULID（26文字の番号）
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    role: UserRole | null; // 開発者は null
    // role と is_developer で分けてよいのは、メニューなどの見た目だけ（ブラウザの値は書きかえられる。守るのは Laravel）
    is_developer: boolean;
}
