import { Pencil, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import ContactButtons from '@/components/app/contact-buttons';
import { Button } from '@/components/ui/button';
import { nameOf, useMessageEditing } from '@/hooks/use-message-editing';
import { useRescueFocus } from '@/hooks/use-rescue-focus';
import { type CaseMessage, type MessageOptions, type MessageValues } from '@/types/case';
import MessageDialogs from './message-dialogs';
import { EmptyNote, Panel } from './panel';

// はじめに出す件数。残りは「もっと見る」で出す
const FIRST_COUNT = 5;

interface MessageActionsProps {
    message: CaseMessage;
    values: MessageValues;
    editing: ReturnType<typeof useMessageEditing>;
}

// 自分が書いた記録の、鉛筆とごみ箱
function MessageActions({ message, values, editing }: MessageActionsProps) {
    return (
        <span className="flex shrink-0">
            <Button variant="ghost" size="icon" aria-label={`${nameOf(message)}の記録を直す`} onClick={() => editing.startEdit(message, values)}>
                <Pencil />
            </Button>
            <Button variant="ghost" size="icon" aria-label={`${nameOf(message)}の記録を削除する`} onClick={() => editing.askToRemove(message)}>
                <Trash2 />
            </Button>
        </span>
    );
}

interface MessagePanelProps {
    caseId: string;
    messages: CaseMessage[];
    options: MessageOptions;
    // false なら、見るだけ
    canUpdate: boolean;
}

// 連絡の記録。つける・直す・消す
export default function MessagePanel({ caseId, messages, options, canUpdate }: MessagePanelProps) {
    const list = useRef<HTMLDivElement>(null);
    const editing = useMessageEditing();
    useRescueFocus(list, messages.map((message) => message.id).join());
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
            {canUpdate && (
                <div className="flex flex-wrap gap-2">
                    <ContactButtons caseId={caseId} />
                    <Button variant="outline" onClick={editing.startMemo}>
                        ＋メモ
                    </Button>
                </div>
            )}
            <div ref={list} tabIndex={-1} className="space-y-3 outline-hidden">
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
                                <div className="flex items-center">
                                    <p className="text-muted-foreground mr-auto min-w-0 text-sm [overflow-wrap:anywhere]">
                                        {message.occurred_at} {message.counterpart} {message.direction}
                                        {/* 向きも経路も「メモ」のとき、「メモ メモ」と並べない */}
                                        {message.channel !== message.direction && ` ${message.channel}`} {message.creator_name}
                                    </p>
                                    {canUpdate && message.edit && <MessageActions message={message} values={message.edit} editing={editing} />}
                                </div>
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
            </div>
            <MessageDialogs caseId={caseId} options={options} editing={editing} returnFocusTo={list} />
        </Panel>
    );
}
