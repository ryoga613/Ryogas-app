import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import { useConfirmedRequest } from '@/hooks/use-confirmed-request';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type CaseMessage, type MessageValues } from '@/types/case';

// 日時の欄に入れる「今」（2027-12-10T15:00）。sv-SE（スウェーデン）の書き方が「2027-12-10 15:00:30」なので、形を直しやすい
const now = () => new Date().toLocaleString('sv-SE', { timeZone: 'Asia/Tokyo' }).slice(0, 16).replace(' ', 'T');

const newMemo = (): MessageValues => ({ counterpart: 'customer', direction: 'note', channel: 'memo', occurred_at: now(), body: '' });

// 確認の文や読み上げで、どの記録かがわかる名前。「12/26（土）13:21 受信「審査どうなりましたか？」」。
// 同じ分に2つ記録すると、日時だけでは見分けられないので、内容のはじめも入れる
export function nameOf({ occurred_at, direction, body }: CaseMessage): string {
    // [...文字列]：絵文字の途中で切らないように、1文字ずつに分ける
    const letters = [...body.replace(/\s+/g, ' ')];
    const start = letters.slice(0, 20).join('');

    return `${occurred_at} ${direction}「${start}${letters.length > 20 ? '…' : ''}」`;
}

/**
 * 連絡の記録を書く・直す・消すダイアログの中身。MessageDialogs といっしょに使う。
 * 行ごとではなく、一覧に1つだけ持つ
 */
export function useMessageEditing() {
    // 直している記録。新しいメモを書くときは null
    const [message, setMessage] = useState<CaseMessage | null>(null);
    const form = useForm<{ kind: string } & MessageValues>({ kind: 'memo', ...newMemo() });
    const edit = useEditDialog({ onOpen: () => form.clearErrors() });
    const remove = useConfirmedRequest();

    const startMemo = () => {
        setMessage(null);
        form.setData({ kind: 'memo', ...newMemo() });
        edit.changeOpen(true);
    };

    const startEdit = (target: CaseMessage, values: MessageValues) => {
        setMessage(target);
        form.setData({ kind: 'memo', ...values });
        edit.changeOpen(true);
    };

    const askToRemove = (target: CaseMessage) => {
        setMessage(target);
        remove.changeOpen(true);
    };

    return { message, form, edit, remove, startMemo, startEdit, askToRemove };
}
