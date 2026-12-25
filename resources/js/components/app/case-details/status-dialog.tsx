import { type Page } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import EditDialog from '@/components/app/edit-dialog';
import FormField from '@/components/app/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useEditDialog } from '@/hooks/use-edit-dialog';
import { type CaseBasics, type StatusOption } from '@/types/case';

interface StatusDialogProps {
    customerCase: CaseBasics;
    // 手で選べるステータス
    targets: StatusOption[];
}

// 「内見」に進めるときに使う、2つの内見日。片方だけ新しくすると、ほかの人が入れた日付を上書きできてしまうので、必ずいっしょに入れる。
// 過ぎた内見日は、前の内見のものなので、欄には入れない（viewing_date_input が空で届く）
const viewingDatesOf = (customerCase: CaseBasics) => ({
    viewing_date: customerCase.viewing_date_input ?? '',
    viewing_date_seen: customerCase.viewing_date_seen ?? '',
});

// 「ステータスを変える」のボタンとダイアログ
export default function StatusDialog({ customerCase, targets }: StatusDialogProps) {
    // 選択肢は、開いたときのものを使い続ける。送ったあとにほかの人の変更が届いて、選んだものが消えないように
    const [options, setOptions] = useState<StatusOption[]>([]);
    const form = useForm({ to: '', note: '', status_seen: customerCase.status, ...viewingDatesOf(customerCase) });
    const edit = useEditDialog({
        onOpen: () => {
            setOptions(targets.filter((target) => target.value !== customerCase.status));
            form.clearErrors();
            // status_seen（開いたときのステータス）は、開いている間は変えない。ほかの人の変更に、サーバーが気づけるように
            form.setData({ to: '', note: '', status_seen: customerCase.status, ...viewingDatesOf(customerCase) });
        },
        // ほかの人が内見日を変えていたときは、過ぎた日付でも欄に入れる。
        // 空のままだと、何が入ったのか見えず、もう一度押しただけで、その日付を消してしまう
        onValueChanged: (page: Page) => {
            const viewingDate = (page.props.case as CaseBasics).viewing_date_seen ?? '';
            form.setData((data) => ({ ...data, viewing_date: viewingDate, viewing_date_seen: viewingDate }));
        },
    });

    return (
        <>
            <Button size="sm" onClick={() => edit.changeOpen(true)}>
                ステータスを変える
            </Button>
            <EditDialog
                open={edit.open}
                onOpenChange={edit.changeOpen}
                title="ステータスを変える"
                submitLabel="変える"
                onSubmit={(e) => edit.save(e, (visit) => form.put(route('cases.status', customerCase.id), visit))}
                processing={form.processing}
                notice={edit.notice}
                isStale={edit.isStale}
            >
                <fieldset aria-describedby={form.errors.to ? 'to-error' : undefined}>
                    <legend className="mb-2 text-[15px] font-bold">変えたあとのステータス（必須）</legend>
                    <div className="bg-card divide-y rounded-md border">
                        {options.map((option) => (
                            <label key={option.value} className="flex min-h-12 cursor-pointer items-center gap-3 px-4 py-2 text-[15px]">
                                <input
                                    type="radio"
                                    name="to"
                                    required
                                    value={option.value}
                                    checked={form.data.to === option.value}
                                    onChange={() => form.setData('to', option.value)}
                                    className="accent-primary focus-visible:ring-ring size-5 shrink-0 outline-hidden focus-visible:ring-[3px]"
                                />
                                {option.label}
                            </label>
                        ))}
                    </div>
                    <p className="text-muted-foreground mt-2 text-sm">申込み・審査・契約には、申込みを進めると自動で変わります。</p>
                    <InputError id="to-error" role="alert" className="mt-2" message={form.errors.to} />
                </fieldset>
                {form.data.to === 'viewing' && (
                    <FormField
                        id="viewing_date"
                        label="内見日（決まっていなければ空のまま）"
                        type="date"
                        min="2000-01-01"
                        max="2099-12-31"
                        value={form.data.viewing_date}
                        onChange={(e) => form.setData('viewing_date', e.target.value)}
                        error={form.errors.viewing_date}
                    />
                )}
                <FormField
                    id="note"
                    label="理由"
                    maxLength={255}
                    autoComplete="off"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    error={form.errors.note}
                />
            </EditDialog>
        </>
    );
}
