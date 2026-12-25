import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { type CaseMessage } from '@/types/case';
import { EmptyNote, Panel } from './panel';

// はじめに出す件数。残りは「もっと見る」で出す
const FIRST_COUNT = 5;

// 連絡の記録の一覧。記録する操作は Task 18 でつなぐ
export default function MessagePanel({ messages }: { messages: CaseMessage[] }) {
    const [showsAll, setShowsAll] = useState(false);
    // 「もっと見る」で新しく出たうちの、いちばん上
    const firstAdded = useRef<HTMLLIElement>(null);

    // 押したボタンは消えるので、続きの1件目を選んだ状態にする（キーボードや読み上げの人が、続きから読めるように）
    useEffect(() => {
        if (showsAll) {
            firstAdded.current?.focus();
        }
    }, [showsAll]);

    const shown = showsAll ? messages : messages.slice(0, FIRST_COUNT);

    return (
        <Panel title="連絡">
            {messages.length === 0 ? (
                <EmptyNote>連絡の記録はありません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {shown.map((message, index) => (
                        <li
                            key={message.id}
                            ref={index === FIRST_COUNT ? firstAdded : undefined}
                            tabIndex={index === FIRST_COUNT ? -1 : undefined}
                            className="focus-visible:ring-ring space-y-1 rounded-md py-2 outline-hidden focus-visible:ring-[3px]"
                        >
                            <p className="text-muted-foreground text-sm [overflow-wrap:anywhere]">
                                {message.occurred_at} {message.counterpart} {message.direction}
                                {/* 向きも経路も「メモ」のとき、「メモ メモ」と並べない */}
                                {message.channel !== message.direction && ` ${message.channel}`} {message.creator_name}
                            </p>
                            {/* whitespace-pre-wrap：打った改行を、そのまま出す */}
                            <p className="[overflow-wrap:anywhere] whitespace-pre-wrap">{message.body}</p>
                        </li>
                    ))}
                </ul>
            )}
            {shown.length < messages.length && (
                <Button variant="outline" size="sm" onClick={() => setShowsAll(true)}>
                    もっと見る（あと{messages.length - shown.length}件）
                </Button>
            )}
        </Panel>
    );
}
