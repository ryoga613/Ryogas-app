import { router, useForm } from '@inertiajs/react';
import { useRef } from 'react';

import EditDialog from '@/components/app/edit-dialog';
import TextareaField from '@/components/app/textarea-field';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { useIsSending } from '@/lib/requests';

// 「連絡あり」と「返信した」。お客さんとの LINE を、手早く記録する
export default function ContactButtons({ caseId }: { caseId: string }) {
    const isSending = useIsSending();
    const form = useForm({ kind: 'contact', body: '' });
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            // reset() は、前に送った文面に戻ることがあるので使わない（送れたあと、Inertia がその内容を「はじめの値」にする）
            form.setData('body', '');
        },
    });

    // 前の「返信した」を送り終えた時刻
    const repliedAt = useRef(0);

    const recordReply = () => {
        // すばやく2回押した人の記録が2つにならないように、送り終えてから1秒も何もしない（isSending は、送り終えたとたんに false になる）
        if (isSending || Date.now() - repliedAt.current < 1000) {
            return;
        }

        router.post(
            route('cases.messages.store', caseId),
            { kind: 'replied' },
            {
                preserveScroll: true,
                onFinish: () => {
                    repliedAt.current = Date.now();
                },
            },
        );
    };

    return (
        <>
            {/* 送っている間は開けない。答えが届いてホームの一覧からこのお客さんが外れると、書きかけの文面ごと消えるため */}
            {/* disabled ではなく aria-disabled：disabled にすると、押したとたんにキーボードの位置がなくなる */}
            <Button
                variant="outline"
                aria-disabled={isSending}
                className="aria-disabled:opacity-50"
                onClick={() => !isSending && edit.changeOpen(true)}
            >
                連絡あり
            </Button>
            <Button variant="outline" aria-disabled={isSending} className="aria-disabled:opacity-50" onClick={recordReply}>
                返信した
            </Button>

            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="お客さんから連絡あり"
                submitLabel="記録する"
                onSubmit={(e) => edit.save(e, (options) => form.post(route('cases.messages.store', caseId), options))}
                processing={form.processing}
                notice={edit.notice}
            >
                {/* maxLength はつけない。長い文面を貼ったときに、ブラウザが何も知らせずに後ろを切ってしまう。長さはサーバーが確かめる */}
                <TextareaField
                    id="body"
                    label="LINE の文面を貼る（なくてもよい）"
                    rows={5}
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    error={form.errors.body}
                />
            </EditDialog>
        </>
    );
}
