import { router, usePage } from '@inertiajs/react';

import ConfirmActionButton from '@/components/app/confirm-action-button';
import { type ResultMessageContent } from '@/components/app/result-message';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import DeveloperLayout from '@/layouts/developer-layout';
import { cn } from '@/lib/utils';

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
    // 承認待ちの会社の数。しぼり込んでいても、全体の数
    pendingCount: number;
    // 今しぼり込んでいる状態。null なら全部
    filter: CompanyStatus | null;
    // 知らせておくことがあるときだけ、操作したすぐあとに入る（うまくいったときの文は、トーストで出す）
    status: string | null;
}

const messages: Record<string, ResultMessageContent> = {
    'company-approved-mail-failed': {
        text: '承認しましたが、管理者へのメールを送れませんでした。会社はもう使えるので、ログインできることを管理者に伝えてください。',
        isError: true,
    },
};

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

// 開発者の画面：会社の一覧（画面モックの15章）。せまい画面では各行の中身を縦に並べ、
// 広い画面（lg＝1024px から）では横1列にする
export default function DeveloperCompanies({ companies, pendingCount, filter, status }: CompaniesProps) {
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
            {pendingCount > 0 && <p className="text-[15px]">承認待ちが {pendingCount}件あります</p>}

            {companies.length === 0 ? (
                <p className="text-muted-foreground py-10 text-center text-[15px]">会社はありません。</p>
            ) : (
                <ul className="border-foreground border-b-border divide-y border-t-2 border-b text-[15px]">
                    {companies.map((company) => {
                        const isPending = company.status === 'pending';

                        return (
                            <li
                                key={company.id}
                                className={cn(
                                    'grid gap-3 px-3 py-4 lg:grid-cols-[8.5rem_2fr_2fr_auto] lg:items-center lg:gap-4',
                                    // 白くするのは、対応が必要な行だけ
                                    isPending && 'bg-white',
                                )}
                            >
                                <div className={isPending ? 'text-warning' : 'text-muted-foreground'}>
                                    <p className="text-2xl leading-tight font-extrabold tabular-nums">
                                        <span className="sr-only">登録日 </span>
                                        {company.registered_on}
                                    </p>
                                    <p className="text-sm font-bold">{company.status_label}</p>
                                </div>

                                <div className="min-w-0">
                                    <p className="text-lg font-bold break-all">{company.name}</p>
                                    <p className="text-muted-foreground text-sm break-all">
                                        {company.license_number} <span className="ml-2 whitespace-nowrap">{company.members_count}人</span>
                                    </p>
                                </div>

                                <ul className="min-w-0 space-y-1">
                                    {company.admins.map((admin) => (
                                        <li key={admin.id} className="break-all">
                                            <p>
                                                {admin.name}
                                                {!admin.is_verified && <span className="text-destructive">（メール未確認）</span>}
                                            </p>
                                            <p className="text-muted-foreground text-sm">{admin.email}</p>
                                        </li>
                                    ))}
                                </ul>

                                <div className="lg:text-right">
                                    <CompanyAction company={company} />
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </DeveloperLayout>
    );
}
