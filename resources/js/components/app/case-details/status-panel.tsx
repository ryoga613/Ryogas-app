import { Check } from 'lucide-react';

import { cn } from '@/lib/utils';
import { type CaseBasics, type StatusHistory, type StatusOption } from '@/types/case';
import { Fold, Panel } from './panel';

interface StatusPanelProps {
    customerCase: CaseBasics;
    statuses: StatusOption[];
    histories: StatusHistory[];
}

// 7つの段階のどこにいるかと、内見日、変えた履歴
export default function StatusPanel({ customerCase, statuses, histories }: StatusPanelProps) {
    const currentIndex = statuses.findIndex((status) => status.value === customerCase.status);

    return (
        <Panel title="ステータス">
            <ol className="flex flex-wrap items-center gap-x-4 gap-y-2">
                {statuses.map((status, index) => (
                    <li
                        key={status.value}
                        // 読み上げソフトに「今ここ」と伝える
                        aria-current={index === currentIndex ? 'step' : undefined}
                        className={cn(
                            'flex items-center gap-1',
                            index === currentIndex
                                ? 'bg-sidebar-accent text-sidebar-accent-foreground rounded-[5px] px-2 py-1 font-bold'
                                : 'text-muted-foreground',
                        )}
                    >
                        {index < currentIndex && <Check aria-hidden className="size-4" />}
                        {status.label}
                        {/* チェックの印は読み上げられないので、言葉でも伝える */}
                        {index < currentIndex && <span className="sr-only">（完了）</span>}
                    </li>
                ))}
            </ol>
            <p>内見日：{customerCase.viewing_date ?? '未定'}</p>
            {histories.length > 0 && (
                <Fold label={`ステータスの履歴（${histories.length}）`}>
                    <ul className="divide-y">
                        {histories.map((history) => (
                            <li key={history.id} className="py-2">
                                <p>{history.from ? `${history.from} → ${history.to}` : history.to}</p>
                                {history.note && <p className="[overflow-wrap:anywhere]">理由：{history.note}</p>}
                                <p className="text-muted-foreground text-sm [overflow-wrap:anywhere]">
                                    {history.changed_at} {history.changer_name}
                                </p>
                            </li>
                        ))}
                    </ul>
                </Fold>
            )}
        </Panel>
    );
}
