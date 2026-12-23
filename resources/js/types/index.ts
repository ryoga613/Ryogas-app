import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    // 下のタブに出す、短い名前。なければ title
    shortTitle?: string;
    // この項目に入る、ほかの画面の URL
    otherUrls?: string[];
}

export interface SharedData {
    name: string;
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
