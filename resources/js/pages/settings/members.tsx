import { Head, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';

import ConfirmActionButton from '@/components/app/confirm-action-button';
import ConfirmDialog from '@/components/app/confirm-dialog';
import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useConfirmedRequest } from '@/hooks/use-confirmed-request';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type UserRole } from '@/types';

interface Applicant {
    id: string;
    name: string;
    email: string;
    applied_at: string;
    is_verified: boolean;
}

interface Member {
    id: string;
    name: string;
    email: string;
    role: UserRole;
    takken_number: string | null;
    is_me: boolean;
}

interface MembersProps {
    applicants: Applicant[];
    members: Member[];
    suspended: Member[];
    joinCode: string;
    // 操作したすぐあとだけ入る
    status: string | null;
}

const roleLabels: Record<UserRole, string> = { sales: '営業', admin: '管理者' };

const messages: Record<string, ResultMessageContent> = {
    'member-approved': { text: '承認しました。本人にメールを送りました。', isError: false },
    'member-approved-mail-failed': {
        text: '承認しましたが、本人へのメールを送れませんでした。もう使えるので、ログインできることを本人に伝えてください。',
        isError: true,
    },
    'member-reported': { text: '報告しました。このメールアドレスは、もう登録できません。', isError: false },
    'member-suspended': { text: '停止しました。', isError: false },
    'member-resumed': { text: '再開しました。', isError: false },
    'member-updated': { text: '保存しました。', isError: false },
    'join-code-regenerated': { text: '会社コードを作り直しました。古いコードはもう使えません。', isError: false },
};

// 「承認する…」のボタンと、「〇〇さんを知っていますか？」のダイアログ。
// 「知らない人として報告」を押すと、同じダイアログの中で、もう一度確かめる
function ApproveButton({ applicant }: { applicant: Applicant }) {
    const { open, changeOpen, processing, error, send } = useConfirmedRequest();
    const [role, setRole] = useState<UserRole>('sales');
    const [isReporting, setIsReporting] = useState(false);

    const start = () => {
        // 開くたびに、はじめの状態（営業）にもどす。前に選んだ「管理者」が残っていると、うっかり渡してしまうため
        setRole('sales');
        setIsReporting(false);
        changeOpen(true);
    };

    return (
        <>
            <Button size="sm" disabled={!applicant.is_verified} onClick={start}>
                承認する…
            </Button>
            {isReporting ? (
                <ConfirmDialog
                    open={open}
                    onOpenChange={changeOpen}
                    title={`${applicant.name}さんを、知らない人として報告しますか？`}
                    body={`報告すると申請は却下され、このメールアドレス（${applicant.email}）は登録できなくなります。`}
                    processing={processing}
                    error={error}
                    buttons={[
                        {
                            label: '報告する',
                            variant: 'destructive',
                            onClick: () => send({ url: route('settings.members.report', applicant.id), method: 'post' }),
                        },
                    ]}
                />
            ) : (
                <ConfirmDialog
                    open={open}
                    onOpenChange={changeOpen}
                    title={`${applicant.name}さんを知っていますか？`}
                    body="承認すると、この人は会社のお客さんや物件の情報が見られるようになります。"
                    processing={processing}
                    error={error}
                    buttons={[
                        { label: '知らない人として報告', variant: 'outline', onClick: () => setIsReporting(true) },
                        {
                            label: '承認する',
                            onClick: () => send({ url: route('settings.members.approve', applicant.id), method: 'post', data: { role } }),
                        },
                    ]}
                >
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <dt className="text-muted-foreground">名前</dt>
                        <dd className="break-all">{applicant.name}</dd>
                        <dt className="text-muted-foreground">メール</dt>
                        <dd className="break-all">{applicant.email}</dd>
                        <dt className="text-muted-foreground">申請日時</dt>
                        <dd>{applicant.applied_at}</dd>
                    </dl>
                    <fieldset className="flex flex-wrap items-center gap-4 text-sm" disabled={processing}>
                        <legend className="mb-2 font-medium">役割</legend>
                        {(['sales', 'admin'] as const).map((value) => (
                            <label key={value} className="flex items-center gap-2 py-1">
                                <input
                                    type="radio"
                                    name="role"
                                    value={value}
                                    checked={role === value}
                                    onChange={() => setRole(value)}
                                    className="accent-primary size-4"
                                />
                                {roleLabels[value]}
                            </label>
                        ))}
                    </fieldset>
                    {role === 'admin' && <p className="text-sm">管理者は、社員の承認・停止や、会社コードの作り直しもできます。</p>}
                </ConfirmDialog>
            )}
        </>
    );
}

// 「営業 ▾」。選んだら、変える前に確かめる
function RoleSelect({ member }: { member: Member }) {
    const { open, changeOpen, processing, error, send } = useConfirmedRequest();
    const [next, setNext] = useState<UserRole>(member.role);
    const trigger = useRef<HTMLButtonElement>(null);

    const choose = (value: string) => {
        setNext(value === 'admin' ? 'admin' : 'sales');
        changeOpen(true);
    };

    return (
        <>
            {/* value はいつもサーバーの値。キャンセルしたら、表示はもとのまま */}
            <Select value={member.role} onValueChange={choose}>
                <SelectTrigger ref={trigger} className="w-28" aria-label={`${member.name}さんの役割`}>
                    <SelectValue />
                </SelectTrigger>
                {/* Enter で選ぶと、すぐ確認のダイアログが開いて「キャンセル」が選ばれる。
                    そのままだと、同じ Enter で「キャンセル」まで押されて閉じてしまうので、ここで止める */}
                <SelectContent onKeyDown={(event) => event.key === 'Enter' && event.preventDefault()}>
                    <SelectItem value="sales">{roleLabels.sales}</SelectItem>
                    <SelectItem value="admin">{roleLabels.admin}</SelectItem>
                </SelectContent>
            </Select>
            <ConfirmDialog
                open={open}
                onOpenChange={changeOpen}
                returnFocusTo={trigger}
                title={`${member.name}さんを${roleLabels[next]}に変えますか？`}
                body={
                    next === 'admin'
                        ? '管理者は、社員の承認・停止や、会社コードの作り直しができるようになります。'
                        : '社員の承認・停止や、会社コードの作り直しができなくなります。'
                }
                processing={processing}
                error={error}
                buttons={[
                    {
                        label: '変える',
                        onClick: () => send({ url: route('settings.members.update', member.id), method: 'put', data: { role: next } }),
                    },
                ]}
            />
        </>
    );
}

// 宅建士の登録番号の「編集」
function TakkenNumberButton({ member }: { member: Member }) {
    const { open, changeOpen, processing, error, send } = useConfirmedRequest();
    const [number, setNumber] = useState('');
    const inputId = `takken-${member.id}`;

    const start = () => {
        setNumber(member.takken_number ?? '');
        changeOpen(true);
    };
    const save = () => send({ url: route('settings.members.update', member.id), method: 'put', data: { takken_number: number } });

    return (
        <>
            <Button size="sm" variant="ghost" onClick={start}>
                編集
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={changeOpen}
                title={`${member.name}さんの宅建士の登録番号`}
                body="空にして保存すると、番号を消します。"
                processing={processing}
                error={error}
                buttons={[{ label: '保存する', onClick: save }]}
            >
                <div className="grid gap-2">
                    <Label htmlFor={inputId}>登録番号</Label>
                    <Input
                        id={inputId}
                        value={number}
                        maxLength={255}
                        disabled={processing}
                        placeholder="大阪 第012345号"
                        onChange={(e) => setNumber(e.target.value)}
                    />
                </div>
            </ConfirmDialog>
        </>
    );
}

function MemberName({ member }: { member: Member }) {
    return (
        <div className="min-w-0">
            <p className="font-medium break-all">
                {member.name}
                {member.is_me && '（あなた）'}
            </p>
            <p className="text-muted-foreground break-all">{member.email}</p>
            {member.takken_number && <p className="text-muted-foreground break-all">宅建士 {member.takken_number}</p>}
        </div>
    );
}

const listClass = 'divide-y rounded-lg border text-sm';
const rowClass = 'flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between';

// 会社設定の社員タブ（画面モックの14章）。管理者だけが開ける
export default function Members({ applicants, members, suspended, joinCode, status }: MembersProps) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: '社員', href: route('settings.members') }];
    const { errors } = usePage().props;
    // 「この人は承認待ちではありません」など、操作できなかったときの文
    const error = errors.member ?? errors.role ?? errors.takken_number;
    const message = error ? { text: error, isError: true } : status ? (messages[status] ?? null) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="社員" />

            <div className="w-full max-w-4xl space-y-8 px-4 py-6">
                <div className="space-y-3">
                    <h1 className="text-xl font-semibold">社員</h1>
                    <ResultMessage message={message} />
                </div>

                <section className="space-y-3">
                    <h2 className="font-semibold">参加の申請（{applicants.length}）</h2>
                    {applicants.length === 0 ? (
                        <p className="text-muted-foreground text-sm">承認を待っている人はいません。</p>
                    ) : (
                        <ul className={listClass}>
                            {applicants.map((applicant) => (
                                <li key={applicant.id} className={rowClass}>
                                    <div className="min-w-0">
                                        <p className="font-medium break-all">{applicant.name}</p>
                                        <p className="text-muted-foreground break-all">{applicant.email}</p>
                                        <p className="text-muted-foreground">{applicant.applied_at} 申請</p>
                                        {!applicant.is_verified && (
                                            <p className="text-red-600 dark:text-red-400">
                                                メール未確認（本人が確認メールのボタンを押すと、承認できるようになります）
                                            </p>
                                        )}
                                    </div>
                                    <div className="shrink-0">
                                        <ApproveButton applicant={applicant} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">利用中の社員（{members.length}）</h2>
                    <ul className={listClass}>
                        {members.map((member) => (
                            <li key={member.id} className={rowClass}>
                                <MemberName member={member} />
                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    {member.is_me ? <span className="px-3">{roleLabels[member.role]}</span> : <RoleSelect member={member} />}
                                    <TakkenNumberButton member={member} />
                                    {!member.is_me && (
                                        <ConfirmActionButton
                                            label="停止する"
                                            title={`${member.name}さんを停止しますか？`}
                                            body="この人は、次に画面を開いたときにログアウトし、アプリを使えなくなります。データは消えません。あとで再開できます。"
                                            url={route('settings.members.suspend', member.id)}
                                            method="post"
                                            variant="destructive"
                                        />
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>

                {suspended.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="font-semibold">停止中の社員（{suspended.length}）</h2>
                        <ul className={listClass}>
                            {suspended.map((member) => (
                                <li key={member.id} className={rowClass}>
                                    <MemberName member={member} />
                                    <div className="flex shrink-0 items-center gap-2">
                                        <span className="px-3">{roleLabels[member.role]}</span>
                                        <ConfirmActionButton
                                            label="再開する"
                                            title={`${member.name}さんを再開しますか？`}
                                            body={`この人が、また${roleLabels[member.role]}としてアプリを使えるようになります。`}
                                            url={route('settings.members.resume', member.id)}
                                            method="post"
                                            variant="outline"
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-3">
                    <h2 className="font-semibold">会社コード</h2>
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="font-mono text-lg font-semibold">{joinCode}</span>
                        <ConfirmActionButton
                            label="作り直す"
                            title="会社コードを作り直しますか？"
                            body="今のコードはすぐ使えなくなります。"
                            url={route('settings.join-code')}
                            method="post"
                            variant="outline"
                        />
                    </div>
                    <p className="text-muted-foreground text-sm">社員が参加するときに入れるコードです。社外の人には教えないでください。</p>
                </section>
            </div>
        </AppLayout>
    );
}
