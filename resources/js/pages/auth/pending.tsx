import { Head, Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

// どの「待ち」か（PendingController が User::pendingReason() で決めて渡す）
type PendingState = 'member_pending' | 'company_pending' | 'company_suspended';

interface PendingProps {
    state: PendingState;
    companyName: string | null;
}

// 状態ごとの見出しと文（画面モックの5章）
function messageFor(state: PendingState, companyName: string): { title: string; body: string[] } {
    switch (state) {
        case 'company_pending':
            return {
                title: '会社の承認を待っています',
                body: [`${companyName}の登録を受け付けました。`, '承認されるとメールでお知らせします。', 'ふつうは1営業日以内です。'],
            };
        case 'member_pending':
            return {
                title: '管理者の承認を待っています',
                body: [`${companyName}の管理者に参加の申請を送りました。`, '承認されるとメールでお知らせします。'],
            };
        case 'company_suspended':
            return {
                title: 'この会社は利用を停止しています',
                body: ['くわしくはお問い合わせください。'],
            };
    }
}

// 「承認を待っています」の画面（/pending）。ほかの画面には行けないので、ログアウトだけ置く
export default function Pending({ state, companyName }: PendingProps) {
    const { title, body } = messageFor(state, companyName ?? '会社');

    return (
        <AuthLayout title={title} description="">
            <Head title={title} />

            <div className="text-muted-foreground space-y-1 text-center text-sm">
                {body.map((line) => (
                    <p key={line}>{line}</p>
                ))}
            </div>

            <Button variant="secondary" className="w-full" asChild>
                <Link href={route('logout')} method="post" as="button">
                    ログアウト
                </Link>
            </Button>
        </AuthLayout>
    );
}
