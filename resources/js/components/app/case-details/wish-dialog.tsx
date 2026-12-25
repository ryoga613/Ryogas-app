import { useForm } from '@inertiajs/react';

import WishFields from '@/components/app/case-fields/wish-fields';
import EditDialog from '@/components/app/edit-dialog';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type Wish } from '@/types/case';

interface WishDialogProps {
    caseId: string;
    // 今の条件。まだ1回も入れていなければ undefined
    wish: Wish | undefined;
    version: string;
}

// 希望条件の「変える」。保存すると新しい条件が増え、前の条件は「変更の履歴」に残る
export default function WishDialog({ caseId, wish, version }: WishDialogProps) {
    const current = {
        budget: wish?.budget?.toLocaleString('ja-JP') ?? '',
        area: wish?.area ?? '',
        layout: wish?.layout ?? '',
        move_in_timing: wish?.move_in_timing ?? '',
        must_haves: wish?.must_haves ?? '',
        version,
    };
    const form = useForm(current);
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(current);
        },
    });

    return (
        <>
            <Button variant="outline" size="sm" aria-label="希望条件を変える" onClick={() => edit.changeOpen(true)}>
                変える
            </Button>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="希望条件を変える"
                onSubmit={(e) => edit.save(e, (options) => form.post(route('cases.wishes', caseId), options))}
                processing={form.processing}
                notice={edit.notice}
                isStale={edit.isStale}
            >
                <WishFields values={form.data} errors={form.errors} onChange={(name, value) => form.setData(name, value)} />
            </EditDialog>
        </>
    );
}
