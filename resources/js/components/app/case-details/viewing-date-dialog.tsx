import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';

import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type CaseBasics } from '@/types/case';

// 内見日のとなりの鉛筆。ここは今の内見日を直すところなので、過ぎた日付でもそのまま欄に入れる
export default function ViewingDateDialog({ customerCase }: { customerCase: CaseBasics }) {
    const current = { viewing_date: customerCase.viewing_date_seen ?? '' };
    const form = useForm(current);
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(current);
        },
    });

    return (
        <>
            <Button variant="ghost" size="icon" aria-label="内見日を変える" onClick={() => edit.changeOpen(true)}>
                <Pencil />
            </Button>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="内見日を変える"
                onSubmit={(e) => edit.save(e, (options) => form.put(route('cases.viewing-date', customerCase.id), options))}
                processing={form.processing}
                notice={edit.notice}
            >
                <FormField
                    id="viewing_date"
                    label="内見日（空にすると「未定」に戻ります）"
                    type="date"
                    min="2000-01-01"
                    max="2099-12-31"
                    value={form.data.viewing_date}
                    onChange={(e) => form.setData('viewing_date', e.target.value)}
                    error={form.errors.viewing_date}
                />
            </EditDialog>
        </>
    );
}
