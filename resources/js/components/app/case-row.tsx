import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';

import { EmptyNote } from '@/components/app/case-details/panel';
import CaseMark from '@/components/app/case-mark';
import ContactButtons from '@/components/app/contact-buttons';
import TodoList from '@/components/app/todo-list';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { type HomeCase, type TodoDrafts } from '@/types/home';

// 左に大きく出す、一番急ぐやることの期限
function DueColumn({ todo }: { todo: HomeCase['next_todo'] }) {
    return (
        <span
            className={cn(
                'block',
                todo?.urgency === 'overdue' && 'text-destructive',
                todo?.urgency === 'today' && 'text-warning',
                !todo?.urgency && 'text-muted-foreground',
            )}
        >
            {todo?.due_on && <span className="block text-[23px] leading-tight font-extrabold tabular-nums md:text-[27px]">{todo.due_on}</span>}
            <span className="block text-sm font-bold">{todo ? (todo.due_in ?? '期限なし') : 'やることなし'}</span>
        </span>
    );
}

function Marks({ customerCase }: { customerCase: HomeCase }) {
    const { reasons, idle_days: idleDays } = customerCase;

    return (
        <>
            {reasons.includes('new_contact') && <CaseMark color="contact">連絡あり</CaseMark>}
            {reasons.includes('stale') && <CaseMark color="gray">{idleDays}日動きなし</CaseMark>}
            {reasons.includes('no_assignee') && <CaseMark color="alert">担当者がいません</CaseMark>}
        </>
    );
}

// 行を開いたときの中身。やることと連絡の部品は、案件詳細と同じもの
function RowDetails({ customerCase, drafts }: { customerCase: HomeCase; drafts: TodoDrafts }) {
    return (
        <div className="space-y-6">
            <section className="space-y-2">
                <h3 className="font-extrabold">やること</h3>
                <TodoList caseId={customerCase.id} open={customerCase.todos} completed={[]} canUpdate drafts={drafts} />
            </section>
            <section className="space-y-2">
                <h3 className="font-extrabold">最近の連絡</h3>
                {customerCase.messages.length === 0 ? (
                    <EmptyNote>連絡の記録はありません。</EmptyNote>
                ) : (
                    <ul className="divide-y">
                        {customerCase.messages.map((message) => (
                            <li key={message.id} className="py-2">
                                <p className="text-muted-foreground text-sm">
                                    {message.occurred_at} {message.counterpart} {message.direction}
                                </p>
                                <p className="line-clamp-2 [overflow-wrap:anywhere]">{message.body}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <div className="flex flex-wrap gap-2">
                <ContactButtons caseId={customerCase.id} />
                <Button variant="outline" asChild>
                    <Link href={route('cases.show', customerCase.id)}>詳細を開く</Link>
                </Button>
            </div>
        </div>
    );
}

interface CaseRowProps {
    customerCase: HomeCase;
    isOpen: boolean;
    onToggle: () => void;
    // 打ちかけの「やることを追加」。行は一覧から消えることがあるので、ホームが持つ
    drafts: TodoDrafts;
}

// ホームの一覧の1行。押すと、すぐ下に中身が開く
export default function CaseRow({ customerCase, isOpen, onToggle, drafts }: CaseRowProps) {
    const detailsId = useId();
    // 一度開いた中身は、閉じてもかくすだけにする。消すと、「追加」の答えを待つ間に閉じて開き直したとき、
    // 追加できたことが新しい欄に届かず、足し終わった文字が残って、もう一度足せてしまう
    const [hasOpened, setHasOpened] = useState(isOpen);
    if (isOpen && !hasOpened) {
        setHasOpened(true);
    }

    return (
        // 白くするのは、開いている行だけ
        <li className={cn(isOpen && 'bg-card')}>
            <h2>
                {/* aria-expanded：読み上げソフトに、開いているかどうかを伝える */}
                <button
                    type="button"
                    aria-expanded={isOpen}
                    aria-controls={isOpen ? detailsId : undefined}
                    onClick={onToggle}
                    className="focus-visible:ring-ring grid w-full cursor-pointer grid-cols-[5.5rem_1fr_auto] items-start gap-3 rounded-md px-3 py-4 text-left outline-hidden focus-visible:ring-[3px] md:grid-cols-[7rem_1fr_auto]"
                >
                    <DueColumn todo={customerCase.next_todo} />
                    <span className="min-w-0 space-y-1">
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span className="text-lg font-bold [overflow-wrap:anywhere]">{customerCase.nickname}</span>
                            <span className="text-muted-foreground text-sm">{customerCase.status}</span>
                            <Marks customerCase={customerCase} />
                        </span>
                        {customerCase.next_todo && <span className="block [overflow-wrap:anywhere]">{customerCase.next_todo.title}</span>}
                    </span>
                    <ChevronDown aria-hidden className={cn('mt-1 size-5 transition-transform', isOpen && 'rotate-180')} />
                </button>
            </h2>
            {hasOpened && (
                <div id={detailsId} hidden={!isOpen} className="px-3 pt-2 pb-6 md:pl-[8.5rem]">
                    <RowDetails customerCase={customerCase} drafts={drafts} />
                </div>
            )}
        </li>
    );
}
