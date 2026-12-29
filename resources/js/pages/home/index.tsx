import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import CaseRow from '@/components/app/case-row';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFreshPage } from '@/hooks/use-fresh-page';
import { useHomeFilter } from '@/hooks/use-home-filter';
import { useRescueFocus } from '@/hooks/use-rescue-focus';
import AppLayout from '@/layouts/app-layout';
import { showFailureToast } from '@/lib/toasts';
import { findUnsavedNotice } from '@/lib/unsaved-notices';
import { cn } from '@/lib/utils';
import { type EmptyReason, type HomeCase, type HomeCounts, type HomeScope, type TodoDrafts } from '@/types/home';

interface HomeProps {
    today: string;
    scope: HomeScope;
    q: string;
    canSeeAll: boolean;
    // 検索中は null
    counts: HomeCounts | null;
    // 今使える担当者がいないお客さんの人数。管理者が検索していないときだけ（ほかは0）
    unassignedCount: number;
    // 急ぐ順に並んで届く
    cases: HomeCase[];
    emptyReason: EmptyReason | null;
    loadId: string;
    // やることを保存しなかった理由（ほかの人が先に変えていたなど）。ふつうは、直すダイアログが受けとって出す
    status: string | null;
}

// 見出しの下の1行。「期限切れ 2人、今日が期限 1人、連絡あり 1人」
function Summary({ counts, hasUnassigned }: { counts: HomeCounts; hasUnassigned: boolean }) {
    if (counts.overdue + counts.due_today + counts.new_contact === 0) {
        // 担当者がいないお客さんの知らせと並ぶと、放っておいてよいように読めるので、そのときは出さない
        return hasUnassigned ? null : <p>今日やることはありません。</p>;
    }

    return (
        <p>
            <span className={cn(counts.overdue > 0 && 'text-destructive font-bold')}>期限切れ {counts.overdue}人</span>、今日が期限 {counts.due_today}
            人、連絡あり {counts.new_contact}人
        </p>
    );
}

// 「自分の担当／全員」の切り替え（管理者だけ）
function ScopeSwitch({ scope, onChange }: { scope: HomeScope; onChange: (scope: HomeScope) => void }) {
    const options: [HomeScope, string][] = [
        ['mine', '自分の担当'],
        ['all', '全員'],
    ];

    return (
        <div role="group" aria-label="だれの担当を出すか" className="border-input bg-card flex rounded-md border">
            {options.map(([value, label]) => (
                <button
                    key={value}
                    type="button"
                    aria-pressed={scope === value}
                    onClick={() => onChange(value)}
                    className="focus-visible:ring-ring aria-pressed:bg-sidebar-accent aria-pressed:text-sidebar-accent-foreground h-11 cursor-pointer rounded-md px-4 font-bold outline-hidden focus-visible:ring-[3px]"
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

// 検索に合う人がいないときの文。営業には、担当外にいるかどうかにかかわらず、同じ文を出す
const noMatchText = (q: string, scope: HomeScope) =>
    scope === 'mine' ? `「${q}」に合うお客さんは、自分の担当にはいません。` : `「${q}」に合うお客さんはいません。`;

interface EmptyListProps {
    reason: EmptyReason;
    q: string;
    scope: HomeScope;
    canSeeAll: boolean;
}

function EmptyList({ reason, q, scope, canSeeAll }: EmptyListProps) {
    if (reason === 'no_cases') {
        return (
            <div className="space-y-4 py-10 text-center">
                {/* 会社にお客さんがいないと言えるのは、全部が見える管理者のときだけ */}
                <p>{canSeeAll ? 'まだお客さんがいません。最初のお客さんを登録しましょう。' : '今、自分が担当のお客さんはいません。'}</p>
                <Button asChild>
                    <Link href={route('cases.create')}>お客さんを登録</Link>
                </Button>
            </div>
        );
    }

    return (
        <p className="text-muted-foreground py-10 text-center [overflow-wrap:anywhere]">
            {reason === 'no_match'
                ? noMatchText(q, scope)
                : canSeeAll && scope === 'mine'
                  ? '自分の担当には、今、対応するお客さんはいません。入居済みの人は、呼び名で探せます。ほかの人の担当は、「全員」で見られます。'
                  : '今、対応するお客さんはいません。入居済みの人は、呼び名で探せます。'}
        </p>
    );
}

// ホーム（画面モックの6章）。急ぐお客さんから順に並べる
export default function Home({ today, scope, q, canSeeAll, counts, unassignedCount, cases, emptyReason, loadId, status }: HomeProps) {
    const list = useRef<HTMLDivElement>(null);
    const [openId, setOpenId] = useState<string | null>(null);
    // 行を開いたときの並び。開いている間は、完了などで順番が変わっても動かさない（押そうとした行が、急に動かないように）
    const [keptOrder, setKeptOrder] = useState<string[] | null>(null);

    // 打ちかけの「やることを追加」。中身が変わっても描き直さなくてよいので、同じ Map をずっと使う
    const [drafts] = useState<TodoDrafts>(() => new Map());

    const close = () => {
        setOpenId(null);
        setKeptOrder(null);
    };
    const filter = useHomeFilter(scope, q, close);

    // 開いたときにいなかった人は、一番後ろ
    const placeOf = (order: string[], id: string) => (order.includes(id) ? order.indexOf(id) : order.length);
    // 開いていた行がなくなったら（入居済みの人のやることを完了にしたときなど）、もう待たずに並べ直す
    const isRowOpen = cases.some((row) => row.id === openId);
    const rows = keptOrder && isRowOpen ? [...cases].sort((a, b) => placeOf(keptOrder, a.id) - placeOf(keptOrder, b.id)) : cases;

    const toggle = (id: string) => {
        if (openId === id) {
            close();
        } else {
            setOpenId(id);
            setKeptOrder(rows.map((row) => row.id));
        }
    };

    // 直している間に、ほかの人がそのやることを完了にして、行ごとなくなったとき。
    // ダイアログもいっしょに消えて理由を出せないので、代わりにここで知らせる
    const isDialogGone = openId !== null && !isRowOpen;
    useEffect(() => {
        const notice = findUnsavedNotice(status);
        if (isDialogGone && notice) {
            showFailureToast(notice.text);
        }
    }, [isDialogGone, status, loadId]);

    const isReloading = useFreshPage(loadId);
    // 並びが変わったり、開いていた行がなくなったりしたとき
    useRescueFocus(list, rows.map((row) => row.id).join());

    // 管理者の「自分の担当」での検索。0人のときだけでなく、だれか出たときも、ほかの人の担当にいるかもしれないと知らせる
    const searchNote = q && canSeeAll && scope === 'mine' ? '自分の担当だけを探しました。「全員」に切り替えると、ほかの人の担当も探せます。' : '';

    return (
        <AppLayout breadcrumbs={[{ title: 'ホーム', href: route('home', undefined, false) }]}>
            <Head title="ホーム" />

            <div className="w-full max-w-[960px] space-y-6 px-4 py-6 text-[15px]">
                <div className="space-y-2">
                    <Heading title={today}>
                        <Button asChild>
                            <Link href={route('cases.create')}>
                                <Plus />
                                お客さんを登録
                            </Link>
                        </Button>
                    </Heading>
                    {counts && cases.length > 0 && <Summary counts={counts} hasUnassigned={unassignedCount > 0} />}
                    {unassignedCount > 0 && (
                        <p className="text-destructive font-bold">
                            担当者がいないお客さんが{unassignedCount}人います。{scope === 'mine' && '「全員」に切り替えると見られます。'}
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <form
                        role="search"
                        className="min-w-48 flex-1"
                        onSubmit={(e) => {
                            e.preventDefault();
                            filter.searchNow();
                        }}
                    >
                        <Input
                            type="search"
                            aria-label="呼び名で探す"
                            placeholder="呼び名で探す"
                            autoComplete="off"
                            value={filter.text}
                            onChange={(e) => filter.changeText(e.target.value, (e.nativeEvent as InputEvent).isComposing)}
                            onCompositionEnd={(e) => filter.searchSoon(e.currentTarget.value)}
                        />
                    </form>
                    {canSeeAll && <ScopeSwitch scope={scope} onChange={filter.changeScope} />}
                </div>

                {/* 目には見えない。探した結果を、読み上げソフトに伝える */}
                <p role="status" className="sr-only">
                    {/* 探した言葉も入れる。前と同じ文だと、読み上げられないため */}
                    {q && (cases.length > 0 ? `「${q}」で${cases.length}人見つかりました。` : noMatchText(q, scope)) + searchNote}
                </p>
                {searchNote && <p>{searchNote}</p>}

                <div ref={list} tabIndex={-1} className="outline-hidden">
                    {/* inert：中を、マウスでもキーボードでも押せなくする。もうすぐ入れ替わる一覧で行やダイアログを開くと、
                        新しい一覧が前の並びのままになったり、行といっしょに、書きかけの文面が消えたりするため。
                        delay：すぐ届いたときにちらつかないように、少し待ってから薄くする */}
                    <div inert={filter.isPending || isReloading} className="transition-opacity inert:opacity-50 inert:delay-300">
                        {emptyReason ? (
                            <EmptyList reason={emptyReason} q={q} scope={scope} canSeeAll={canSeeAll} />
                        ) : (
                            <ul className="border-foreground border-b-border divide-y border-t-2 border-b">
                                {rows.map((row) => (
                                    <CaseRow
                                        key={row.id}
                                        customerCase={row}
                                        isOpen={openId === row.id}
                                        onToggle={() => toggle(row.id)}
                                        drafts={drafts}
                                    />
                                ))}
                            </ul>
                        )}
                    </div>
                </div>

                <Button variant="link" className="px-0" asChild>
                    <Link href={route('cases.deleted')}>削除したお客さん</Link>
                </Button>
            </div>
        </AppLayout>
    );
}
