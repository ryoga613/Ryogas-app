import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

// どの「待ち」か（PendingController が User::pendingReason() で決めて渡す）
type PendingState = 'member_pending' | 'company_pending' | 'company_suspended';

// 参加の申請を送ったすぐあとだけ入る（送れた・送れなかった・送りすぎ）
type JoinRequestStatus = 'join-request-sent' | 'join-request-failed' | 'join-request-throttled';

interface PendingProps {
    state: PendingState;
    companyName: string | null;
    status: JoinRequestStatus | null;
    // お問い合わせのメールアドレス（config/app.php の contact_email）。null なら、その行は出さない
    contactEmail: string | null;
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
                // 送れたかは DB に残していないので、「申請を送りました」とは書かない
                // （送れなかったあとで画面を開き直すと、うそになるため）
                body: [
                    `${companyName}の管理者が、参加を承認するのを待っています。`,
                    '承認されるとメールでお知らせします。',
                    'しばらくたっても連絡がないときは、「管理者にもう一度知らせる」を押してください。',
                ],
            };
        case 'company_suspended':
            return {
                title: 'この会社は利用を停止しています',
                body: ['くわしくはお問い合わせください。'],
            };
    }
}

// 申請を送ったあとに出す文。送れなかったときは赤、送れたときは緑
const statusMessages: Record<JoinRequestStatus, { text: string; className: string }> = {
    'join-request-sent': { text: '管理者にもう一度お知らせしました。', className: 'text-green-600' },
    'join-request-failed': {
        text: '管理者へのお知らせを送れませんでした。少し時間をおいて「管理者にもう一度知らせる」を押してください。',
        className: 'text-red-600',
    },
    'join-request-throttled': {
        text: 'お知らせを送る回数が多すぎます。1時間ほどたってから、もう一度押してください。',
        className: 'text-red-600',
    },
};

// 「承認を待っています」の画面（/pending）。ほかの画面には行けないので、ログアウトだけ置く。
// 承認待ちの社員には、管理者へのお知らせを送り直すボタンも置く（メール認証のときに送れなかった場合のため）
export default function Pending({ state, companyName, status, contactEmail }: PendingProps) {
    const { title, body } = messageFor(state, companyName ?? '会社');
    // 申請を送ったあとの文は、承認待ちの社員にだけ出す
    const statusMessage = state === 'member_pending' && status ? statusMessages[status] : null;
    const { post, processing } = useForm({});

    const resend: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('pending.join-request'));
    };

    return (
        <AuthLayout title={title} description="">
            <Head title={title} />

            <div className="text-muted-foreground space-y-1 text-center text-sm">
                {body.map((line) => (
                    <p key={line}>{line}</p>
                ))}
            </div>

            {statusMessage && <p className={`text-center text-sm font-medium ${statusMessage.className}`}>{statusMessage.text}</p>}

            {contactEmail && (
                <p className="text-muted-foreground text-center text-sm">
                    お問い合わせ：
                    <a href={`mailto:${contactEmail}`} className="underline underline-offset-4">
                        {contactEmail}
                    </a>
                </p>
            )}

            {state === 'member_pending' && (
                <form onSubmit={resend}>
                    <Button disabled={processing} className="w-full">
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        管理者にもう一度知らせる
                    </Button>
                </form>
            )}

            <Button variant="secondary" className="w-full" asChild>
                <Link href={route('logout')} method="post" as="button">
                    ログアウト
                </Link>
            </Button>
        </AuthLayout>
    );
}
