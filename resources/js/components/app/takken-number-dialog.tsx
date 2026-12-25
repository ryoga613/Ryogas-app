import { type Page } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';

import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { showFailureToast } from '@/lib/toasts';

interface TakkenMember {
    id: string;
    name: string;
    takken_number: string | null;
}

// 欄の番号と、開いたときの番号（ほかの管理者が変えたことに、サーバーが気づくため）
const numbersOf = (member?: TakkenMember) => ({
    takken_number: member?.takken_number ?? '',
    takken_number_seen: member?.takken_number ?? '',
});

// 社員の行の「編集」。宅建士の登録番号を変える
export default function TakkenNumberDialog({ member }: { member: TakkenMember }) {
    const form = useForm(numbersOf(member));
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(numbersOf(member));
        },
        // 2つとも新しくする。片方だけだと、ほかの管理者が入れた番号を上書きできてしまう
        onValueChanged: (page: Page) => form.setData(numbersOf((page.props.members as TakkenMember[]).find(({ id }) => id === member.id))),
        // この人が先に停止されていたとき。行が「停止中の社員」へ移ってこのダイアログもなくなるので、トーストで知らせる
        onError: (errors) => {
            if (typeof errors.member === 'string') {
                showFailureToast(errors.member);
            }
        },
    });

    return (
        <>
            <Button size="sm" variant="ghost" onClick={() => edit.changeOpen(true)}>
                編集
            </Button>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title={`${member.name}さんの宅建士の登録番号`}
                onSubmit={(e) => edit.save(e, (options) => form.put(route('settings.members.update', member.id), options))}
                processing={form.processing}
                notice={edit.notice}
            >
                <FormField
                    id="takken_number"
                    label="登録番号（空にすると、番号を消します）"
                    maxLength={255}
                    placeholder="大阪 第012345号"
                    value={form.data.takken_number}
                    onChange={(e) => form.setData('takken_number', e.target.value)}
                    error={form.errors.takken_number}
                />
            </EditDialog>
        </>
    );
}
