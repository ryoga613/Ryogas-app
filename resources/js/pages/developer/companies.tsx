import { router, usePage } from '@inertiajs/react';

import ConfirmActionButton from '@/components/app/confirm-action-button';
import { type ResultMessageContent } from '@/components/app/result-message';
import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import DeveloperLayout from '@/layouts/developer-layout';

type CompanyStatus = 'pending' | 'active' | 'suspended';

interface CompanyRow {
    id: string;
    name: string;
    license_number: string;
    status: CompanyStatus;
    status_label: string;
    registered_on: string;
    admins: { id: string; name: string; email: string; is_verified: boolean }[];
    members_count: number;
    // 承認待ちで、管理者のメール認証が済んでいれば true
    can_approve: boolean;
}

interface CompaniesProps {
    companies: CompanyRow[];
    // 今しぼり込んでいる状態。null なら全部
    filter: CompanyStatus | null;
    // 操作したすぐあとだけ入る
    status: string | null;
}

const messages: Record<string, ResultMessageContent> = {
    'company-approved': { text: '承認しました。管理者に、会社コード入りのメールを送りました。', isError: false },
    'company-approved-mail-failed': {
        text: '承認しましたが、管理者へのメールを送れませんでした。会社はもう使えるので、ログインできることを管理者に伝えてください。',
        isError: true,
    },
    'company-suspended': { text: '停止しました。', isError: false },
    'company-resumed': { text: '再開しました。', isError: false },
};

const badgeVariants: Record<CompanyStatus, BadgeProps['variant']> = { pending: 'default', active: 'secondary', suspended: 'destructive' };

// 状態ごとのボタン。承認待ち → 承認、利用中 → 停止、停止 → 再開
function CompanyAction({ company }: { company: CompanyRow }) {
    switch (company.status) {
        case 'pending':
            return (
                <ConfirmActionButton
                    label="承認する"
                    title={`${company.name}を承認しますか？`}
                    body={`免許番号「${company.license_number}」を確かめましたか？ 承認すると、会社が使えるようになり、管理者に会社コード入りのメールが届きます。`}
                    url={route('developer.companies.approve', company.id)}
                    method="post"
                    disabled={!company.can_approve}
                />
            );
        case 'active':
            return (
                <ConfirmActionButton
                    label="停止する"
                    title={`${company.name}を停止しますか？`}
                    body="この会社の人は全員、アプリを使えなくなります。データは消えません。あとで再開できます。"
                    url={route('developer.companies.suspend', company.id)}
                    method="post"
                    variant="destructive"
                />
            );
        case 'suspended':
            return (
                <ConfirmActionButton
                    label="再開する"
                    title={`${company.name}を再開しますか？`}
                    body="この会社の人が、またアプリを使えるようになります。"
                    url={route('developer.companies.resume', company.id)}
                    method="post"
                    variant="outline"
                />
            );
    }
}

// 開発者の画面：会社の一覧（画面モックの15章）。せまい画面では縦に並ぶカード、広い画面（lg＝1024px から）では横1列になる
export default function DeveloperCompanies({ companies, filter, status }: CompaniesProps) {
    // 「この会社は承認待ちではありません」など、操作できなかったときの文
    const error = usePage().props.errors.company;
    const message = error ? { text: error, isError: true } : status ? (messages[status] ?? null) : null;

    const changeFilter = (value: string) => {
        router.get(route('developer.companies'), value === 'all' ? {} : { status: value }, { preserveScroll: true });
    };

    return (
        <DeveloperLayout
            title="会社"
            message={message}
            actions={
                <Select value={filter ?? 'all'} onValueChange={changeFilter}>
                    <SelectTrigger className="w-36" aria-label="状態でしぼる">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">全部</SelectItem>
                        <SelectItem value="pending">承認待ち</SelectItem>
                        <SelectItem value="active">利用中</SelectItem>
                        <SelectItem value="suspended">停止</SelectItem>
                    </SelectContent>
                </Select>
            }
        >
            {companies.length === 0 ? (
                <p className="text-muted-foreground py-10 text-center text-sm">会社はありません。</p>
            ) : (
                <ul className="space-y-3 lg:space-y-0 lg:rounded-lg lg:border">
                    {companies.map((company) => (
                        <li
                            key={company.id}
                            className="grid gap-3 rounded-lg border p-4 text-sm lg:grid-cols-[2fr_1fr_2fr_auto] lg:items-center lg:rounded-none lg:border-x-0 lg:border-t-0 lg:last:border-b-0"
                        >
                            <div className="min-w-0 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium break-all">{company.name}</span>
                                    <Badge variant={badgeVariants[company.status]}>{company.status_label}</Badge>
                                </div>
                                <p className="text-muted-foreground break-all">{company.license_number}</p>
                            </div>

                            <p className="text-muted-foreground">
                                {company.registered_on} 登録・{company.members_count}人
                            </p>

                            <ul className="min-w-0 space-y-1">
                                {company.admins.map((admin) => (
                                    <li key={admin.id} className="break-all">
                                        {admin.name} <span className="text-muted-foreground">{admin.email}</span>
                                        {!admin.is_verified && <span className="text-red-600 dark:text-red-400">（メール未確認）</span>}
                                    </li>
                                ))}
                            </ul>

                            <div className="lg:text-right">
                                <CompanyAction company={company} />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </DeveloperLayout>
    );
}
