import { useForm } from '@inertiajs/react';
import { Ellipsis, Pencil, Trash2 } from 'lucide-react';
import { useRef } from 'react';

import BasicsFields from '@/components/app/case-fields/basics-fields';
import ConfirmDialog from '@/components/app/confirm-dialog';
import EditDialog from '@/components/app/edit-dialog';
import TextareaField from '@/components/app/textarea-field';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useConfirmedRequest } from '@/hooks/use-confirmed-request';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type CaseBasics, type CasePermissions } from '@/types/case';

interface CaseMenuProps {
    customerCase: CaseBasics;
    version: string;
    can: CasePermissions;
}

// 名前の右の「⋯」。基本情報（呼び名・紹介元・メモ）の編集と、案件の削除
export default function CaseMenu({ customerCase, version, can }: CaseMenuProps) {
    const trigger = useRef<HTMLButtonElement>(null);
    const current = {
        nickname: customerCase.nickname,
        referral_source: customerCase.referral_source ?? '',
        memo: customerCase.memo ?? '',
        version,
    };
    const form = useForm(current);
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(current);
        },
    });
    const remove = useConfirmedRequest();

    if (!can.update && !can.delete) {
        return null;
    }

    return (
        <>
            {/* modal={false}：メニューが閉じるのとダイアログが開くのが重なっても、画面が押せないままにならないように */}
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button ref={trigger} variant="outline" size="icon" aria-label="編集・削除のメニュー">
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {can.update && (
                        <DropdownMenuItem className="min-h-11 px-3 text-[15px]" onSelect={() => edit.changeOpen(true)}>
                            <Pencil aria-hidden />
                            基本情報を直す
                        </DropdownMenuItem>
                    )}
                    {can.delete && (
                        <DropdownMenuItem
                            className="text-destructive focus:text-destructive min-h-11 px-3 text-[15px]"
                            onSelect={() => remove.changeOpen(true)}
                        >
                            <Trash2 aria-hidden />
                            削除する
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="基本情報を直す"
                onSubmit={(e) => edit.save(e, (options) => form.put(route('cases.update', customerCase.id), options))}
                processing={form.processing}
                notice={edit.notice}
                isStale={edit.isStale}
                returnFocusTo={trigger}
            >
                <BasicsFields values={form.data} errors={form.errors} onChange={(name, value) => form.setData(name, value)} />
                <TextareaField
                    id="memo"
                    label="メモ"
                    maxLength={2000}
                    value={form.data.memo}
                    onChange={(e) => form.setData('memo', e.target.value)}
                    error={form.errors.memo}
                />
            </EditDialog>

            <ConfirmDialog
                open={remove.open}
                onOpenChange={remove.changeOpen}
                title={`${customerCase.nickname}を削除しますか？`}
                body="30日たつと完全に消えます。それまでは「削除したお客さん」から戻せます。"
                processing={remove.processing}
                error={remove.error}
                returnFocusTo={trigger}
                buttons={[
                    {
                        label: '削除する',
                        variant: 'destructive',
                        onClick: () => remove.send({ url: route('cases.destroy', customerCase.id), method: 'delete' }),
                    },
                ]}
            />
        </>
    );
}
