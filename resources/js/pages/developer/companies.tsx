import { Head, Link } from '@inertiajs/react';

import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

// 開発者の画面（/developer/companies）。今は、ログインした開発者の行き先として置いた仮の画面。
// 会社の一覧・承認・停止は Task 9 で作る
export default function DeveloperCompanies() {
    return (
        <AuthLayout title="開発者の画面" description="会社の一覧は、これから作ります。">
            <Head title="開発者の画面" />

            <TextLink href={route('profile.edit')} className="mx-auto block text-sm">
                自分の設定
            </TextLink>

            <Button variant="secondary" className="w-full" asChild>
                <Link href={route('logout')} method="post" as="button">
                    ログアウト
                </Link>
            </Button>
        </AuthLayout>
    );
}
