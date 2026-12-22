import ConfirmActionButton from '@/components/app/confirm-action-button';
import { type ResultMessageContent } from '@/components/app/result-message';
import DeveloperLayout from '@/layouts/developer-layout';

interface BlockedEmailRow {
    id: string;
    email: string;
    company_name: string | null;
    reporter_name: string | null;
    reported_at: string;
}

interface BlockedEmailsProps {
    blockedEmails: BlockedEmailRow[];
    // 解除したすぐあとだけ入る
    status: string | null;
}

const messages: Record<string, ResultMessageContent> = {
    'email-unblocked': { text: '解除しました。このメールアドレスで、また登録できます。', isError: false },
    'email-already-unblocked': { text: 'このメールアドレスは、もう解除されています。', isError: true },
};

// 開発者の画面：「知らない人」と報告されて止めたメールアドレスの一覧（画面モックの15章）
export default function DeveloperBlockedEmails({ blockedEmails, status }: BlockedEmailsProps) {
    const message = status ? (messages[status] ?? null) : null;

    return (
        <DeveloperLayout title="止めたメールアドレス" message={message}>
            {blockedEmails.length === 0 ? (
                <p className="text-muted-foreground py-10 text-center text-sm">止めたメールアドレスはありません。</p>
            ) : (
                <ul className="space-y-3 md:space-y-0 md:rounded-lg md:border">
                    {blockedEmails.map((blocked) => (
                        <li
                            key={blocked.id}
                            className="grid gap-3 rounded-lg border p-4 text-sm md:grid-cols-[2fr_2fr_1fr_auto] md:items-center md:rounded-none md:border-x-0 md:border-t-0 md:last:border-b-0"
                        >
                            <span className="font-medium break-all">{blocked.email}</span>
                            <span className="break-all">
                                {blocked.company_name ?? '（会社なし）'} {blocked.reporter_name && `${blocked.reporter_name}が報告`}
                            </span>
                            <span className="text-muted-foreground">{blocked.reported_at}</span>
                            <div className="md:text-right">
                                <ConfirmActionButton
                                    label="解除する"
                                    title={`${blocked.email}を解除しますか？`}
                                    body="このメールアドレスで、また登録・参加の申請ができるようになります。報告された人の、前の申請は消えます。"
                                    url={route('developer.blocked-emails.destroy', blocked.id)}
                                    method="delete"
                                    variant="outline"
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </DeveloperLayout>
    );
}
