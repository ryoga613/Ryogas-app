import { Building2, LayoutGrid, MailX, UserRound, Users } from 'lucide-react';

import { type NavItem, type User } from '@/types';

// ログインしている人に合わせて、メニューを選ぶ。左のメニュー（PC）と、下のタブ（スマホ）の両方で使う。
// 画面を足すときは、ここに1回書けば両方に出る。いちばん上の項目が、左のメニューのロゴを押したときの行き先になる。
// ここで変わるのは見た目だけ。画面を開いてよいかは、Laravel の門番（company-member・developer）と UserPolicy が決める
export function menuFor(user: User): NavItem[] {
    if (user.is_developer) {
        return [
            { title: '会社', url: route('developer.companies', undefined, false), icon: Building2 },
            { title: '止めたメールアドレス', shortTitle: '止めたアドレス', url: route('developer.blocked-emails', undefined, false), icon: MailX },
        ];
    }

    const home = { title: 'ホーム', url: route('dashboard', undefined, false), icon: LayoutGrid };

    if (user.role === 'admin') {
        return [home, { title: '社員', url: route('settings.members', undefined, false), icon: Users }];
    }

    return [home];
}

// 管理者は、会社の画面が多く、タブに「自分」を置く場所がなくなるので、右上の名前から開く（画面モックの1章）
export function hasUserMenuInHeader(user: User): boolean {
    return user.role === 'admin' && !user.is_developer;
}

// スマホの下のタブ
export function tabsFor(user: User): NavItem[] {
    if (hasUserMenuInHeader(user)) {
        return menuFor(user);
    }

    // 「自分」は、プロフィールとパスワードの2つの画面をまとめた名前
    const me = {
        title: '自分',
        url: route('profile.edit', undefined, false),
        otherUrls: [route('password.edit', undefined, false)],
        icon: UserRound,
    };

    return [...menuFor(user), me];
}

// 今の画面の項目か。「?status=pending」のような、しぼり込みの部分は取って比べる
// （つけたままだと、しぼり込んだときに今の画面の色が消える）
export function isCurrentItem(item: NavItem, pageUrl: string): boolean {
    const path = pageUrl.split('?')[0];

    return item.url === path || (item.otherUrls ?? []).includes(path);
}
