import { type Wish } from '@/types/case';
import { EmptyNote, Fold, Panel } from './panel';

// 入っている項目だけを、見出しと値の組にする
const rowsOf = (wish: Wish) =>
    [
        { label: '予算', value: wish.budget === null ? null : `${wish.budget.toLocaleString('ja-JP')}円` },
        { label: 'エリア', value: wish.area },
        { label: '間取り', value: wish.layout },
        { label: '入居したい時期', value: wish.move_in_timing },
        { label: 'ゆずれない条件', value: wish.must_haves },
    ].filter((row) => row.value !== null);

function WishRows({ wish }: { wish: Wish }) {
    const rows = rowsOf(wish);

    // 前の条件を全部消して保存したとき
    if (rows.length === 0) {
        return <EmptyNote>条件なし</EmptyNote>;
    }

    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            {rows.map((row) => (
                <div key={row.label} className="contents">
                    <dt className="text-muted-foreground">{row.label}</dt>
                    <dd className="[overflow-wrap:anywhere] whitespace-pre-wrap">{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}

// 希望条件。wishes は新しい順で、いちばん上が今の条件
export default function WishPanel({ wishes, action }: { wishes: Wish[]; action?: React.ReactNode }) {
    const [current, ...past] = wishes;

    return (
        <Panel title="希望条件" note={current && current.created_on} action={action}>
            {current ? <WishRows wish={current} /> : <EmptyNote>まだ聞いていません。</EmptyNote>}
            {past.length > 0 && (
                <Fold label={`変更の履歴（${past.length}）`}>
                    <ul className="divide-y">
                        {past.map((wish) => (
                            <li key={wish.id} className="space-y-1 py-2">
                                <p className="text-muted-foreground text-sm [overflow-wrap:anywhere]">
                                    {wish.created_on} {wish.creator_name}
                                </p>
                                <WishRows wish={wish} />
                            </li>
                        ))}
                    </ul>
                </Fold>
            )}
        </Panel>
    );
}
