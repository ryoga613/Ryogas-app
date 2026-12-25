import { type Page } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';

import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type CaseBasics } from '@/types/case';

// 欄の日付と、開いたときの日付（ほかの人が変えたことに、サーバーが気づくため）。
// ここは今の内見日を直すところなので、過ぎた日付でもそのまま欄に入れる
const viewingDatesOf = ({ viewing_date_seen }: CaseBasics) => ({
    viewing_date: viewing_date_seen ?? '',
    viewing_date_seen: viewing_date_seen ?? '',
});

// 内見日のとなりの鉛筆
export default function ViewingDateDialog({ customerCase }: { customerCase: CaseBasics }) {
    const form = useForm(viewingDatesOf(customerCase));
    const edit = useEditDialog({
        onOpen: () => {
            form.clearErrors();
            form.setData(viewingDatesOf(customerCase));
        },
        // 2つとも新しくする。片方だけだと、ほかの人が入れた日付を上書きできてしまう
        onViewingDateChanged: (page: Page) => form.setData(viewingDatesOf(page.props.case as CaseBasics)),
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
