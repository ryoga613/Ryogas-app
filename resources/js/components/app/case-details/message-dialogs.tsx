import { type RefObject } from 'react';

import ConfirmDialog from '@/components/app/confirm-dialog';
import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import RadioRow from '@/components/app/radio-row';
import TextareaField from '@/components/app/textarea-field';
import { nameOf, type useMessageEditing } from '@/hooks/use-message-editing';
import { type MessageOptions } from '@/types/case';

interface MessageDialogsProps {
    caseId: string;
    options: MessageOptions;
    editing: ReturnType<typeof useMessageEditing>;
    // 消したあとや、日時を直して行が「もっと見る」に入ったあとは、押したボタンがなくなるので、ここに戻す
    returnFocusTo: RefObject<HTMLElement | null>;
}

// 連絡の記録を書く・直すダイアログと、消してよいかを確かめるダイアログ
export default function MessageDialogs({ caseId, options, editing: { message, form, edit, remove }, returnFocusTo }: MessageDialogsProps) {
    return (
        <>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title={message ? '連絡の記録を直す' : 'メモを書く'}
                submitLabel={message ? '保存する' : '記録する'}
                onSubmit={(e) =>
                    edit.save(e, (visit) =>
                        message ? form.patch(route('messages.update', message.id), visit) : form.post(route('cases.messages.store', caseId), visit),
                    )
                }
                processing={form.processing}
                notice={edit.notice}
                returnFocusTo={returnFocusTo}
            >
                {/* maxLength をつけない理由は、contact-buttons.tsx */}
                <TextareaField
                    id="body"
                    label="内容（必須）"
                    rows={4}
                    required
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    error={form.errors.body}
                />
                <RadioRow
                    name="counterpart"
                    label="相手"
                    options={options.counterpart}
                    value={form.data.counterpart}
                    onChange={(value) => form.setData('counterpart', value)}
                    error={form.errors.counterpart}
                />
                <RadioRow
                    name="direction"
                    label="向き"
                    options={options.direction}
                    value={form.data.direction}
                    onChange={(value) => form.setData('direction', value)}
                    error={form.errors.direction}
                />
                <RadioRow
                    name="channel"
                    label="経路"
                    options={options.channel}
                    value={form.data.channel}
                    onChange={(value) => form.setData('channel', value)}
                    error={form.errors.channel}
                />
                <FormField
                    id="occurred_at"
                    label="日時（必須）"
                    type="datetime-local"
                    required
                    min="2000-01-01T00:00"
                    max="2099-12-31T23:59"
                    value={form.data.occurred_at}
                    onChange={(e) => form.setData('occurred_at', e.target.value)}
                    error={form.errors.occurred_at}
                />
            </EditDialog>

            {message && (
                <ConfirmDialog
                    open={remove.open}
                    onOpenChange={remove.changeOpen}
                    title="この連絡の記録を削除しますか？"
                    body={`${nameOf(message)}の記録です。削除すると、元に戻せません。「連絡あり」の印は変わりません。`}
                    processing={remove.processing}
                    error={remove.error}
                    returnFocusTo={returnFocusTo}
                    buttons={[
                        {
                            label: '削除する',
                            variant: 'destructive',
                            onClick: () => remove.send({ url: route('messages.destroy', message.id), method: 'delete', keepPage: true }),
                        },
                    ]}
                />
            )}
        </>
    );
}
