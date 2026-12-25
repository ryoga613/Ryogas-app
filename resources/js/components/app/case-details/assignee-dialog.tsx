import { useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useRef, useState } from 'react';

import AssigneePicker, { keepSelectable, type Member } from '@/components/app/case-fields/assignee-picker';
import EditDialog from '@/components/app/edit-dialog';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type SharedData } from '@/types';
import { type CaseAssignee } from '@/types/case';

interface AssigneeDialogProps {
    caseId: string;
    assignees: CaseAssignee[];
    members: Member[];
    // 担当でなくても見られる人（管理者）か
    canSeeAllCases: boolean;
    version: string;
}

// 担当者の「変える」。営業が自分を外すときは、保存する前にもう一度確かめる
export default function AssigneeDialog({ caseId, assignees, members, canSeeAllCases, version }: AssigneeDialogProps) {
    const { auth } = usePage<SharedData>().props;
    const [isConfirming, setIsConfirming] = useState(false);
    // 確認の文を出した時刻。「保存する」をすばやく2回押した人が、確認を読まないまま保存しないように使う
    const confirmingSince = useRef(0);
    const current = {
        assignee_ids: assignees.map((assignee) => assignee.id),
        primary_assignee_id: assignees.find((assignee) => assignee.is_primary)?.id ?? '',
        version,
    };
    const form = useForm(current);
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(current);
            setIsConfirming(false);
        },
        // エラーの文は選ぶ画面に出るので、そちらに戻す
        onError: () => setIsConfirming(false),
    });

    // ほかの人の変更とぶつかったら、確認の文ではなく、選んだ内容を見せる
    const showsConfirm = isConfirming && !edit.isStale;
    const values = keepSelectable(form.data, members);
    const losesAccess = !canSeeAllCases && !values.assignee_ids.includes(auth.user.id);
    const unusable = assignees.filter((assignee) => !assignee.is_usable).map((assignee) => assignee.name);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        // 0人のときは、確かめずに送って「1人以上選んでください」を出す
        if (losesAccess && values.assignee_ids.length > 0 && !isConfirming) {
            event.preventDefault();
            confirmingSince.current = Date.now();
            setIsConfirming(true);

            return;
        }

        if (isConfirming && Date.now() - confirmingSince.current < 500) {
            event.preventDefault();

            return;
        }

        form.transform((data) => ({ ...data, ...values }));
        edit.save(event, (options) => form.put(route('cases.assignees', caseId), options));
    };

    return (
        <>
            <Button variant="outline" size="sm" aria-label="担当者を変える" onClick={() => edit.changeOpen(true)}>
                変える
            </Button>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="担当者を変える"
                submitLabel={showsConfirm ? '外して保存する' : undefined}
                onBack={showsConfirm ? () => setIsConfirming(false) : undefined}
                onSubmit={submit}
                processing={form.processing}
                notice={edit.notice}
                isStale={edit.isStale}
            >
                {showsConfirm ? (
                    <p role="alert" className="text-[15px]">
                        自分を担当から外すと、この案件は見られなくなります。よろしいですか？
                    </p>
                ) : (
                    <AssigneePicker
                        members={members}
                        values={values}
                        errors={form.errors}
                        onChange={(next) => form.setData((data) => ({ ...data, ...next }))}
                        note={unusable.length > 0 ? `${unusable.join('、')}は停止中なので、保存すると担当から外れます。` : null}
                    />
                )}
            </EditDialog>
        </>
    );
}
