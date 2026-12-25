import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import AssigneePicker, { keepSelectable, type Member } from '@/components/app/case-fields/assignee-picker';
import BasicsFields from '@/components/app/case-fields/basics-fields';
import WishFields from '@/components/app/case-fields/wish-fields';
import SubmitButton from '@/components/app/submit-button';
import TextareaField from '@/components/app/textarea-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { focusFirstError } from '@/lib/form-errors';
import { type SharedData } from '@/types';

export default function CreateCase({ members, canSeeAllCases }: { members: Member[]; canSeeAllCases: boolean }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, post, transform, processing, errors, clearErrors } = useForm({
        nickname: '',
        referral_source: '',
        memo: '',
        // はじめは自分が主担当
        assignee_ids: [auth.user.id],
        primary_assignee_id: auth.user.id,
        budget: '',
        area: '',
        layout: '',
        move_in_timing: '',
        must_haves: '',
    });

    const assignees = keepSelectable(data, members);

    const submit: FormEventHandler<HTMLFormElement> = (e) => {
        e.preventDefault();
        const form = e.currentTarget;
        clearErrors();
        transform((values) => ({ ...values, ...assignees }));
        post(route('cases.store'), {
            onError: (newErrors) => focusFirstError(form, newErrors),
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'ホーム', href: route('dashboard', undefined, false) },
                { title: 'お客さんを登録', href: '' },
            ]}
        >
            <Head title="お客さんを登録" />

            <div className="w-full max-w-[960px] space-y-6 px-4 py-6">
                <Heading title="お客さんを登録" />

                <form className="grid max-w-xl gap-6" onSubmit={submit}>
                    <BasicsFields values={data} errors={errors} onChange={(name, value) => setData(name, value)} />

                    <AssigneePicker
                        members={members}
                        values={assignees}
                        errors={errors}
                        onChange={(next) => setData((values) => ({ ...values, ...next }))}
                        note={
                            !canSeeAllCases && !assignees.assignee_ids.includes(auth.user.id)
                                ? '自分を外すと、登録したあと、この案件は見られません。'
                                : null
                        }
                    />

                    <fieldset className="grid gap-5">
                        <legend className="mb-3 text-lg font-extrabold">希望条件（あとからでも入れられます）</legend>
                        <WishFields values={data} errors={errors} onChange={(name, value) => setData(name, value)} />
                    </fieldset>

                    <TextareaField
                        id="memo"
                        label="メモ"
                        maxLength={2000}
                        value={data.memo}
                        onChange={(e) => setData('memo', e.target.value)}
                        error={errors.memo}
                    />

                    <div className="grid grid-cols-2 gap-3">
                        <Button variant="outline" size="lg" asChild>
                            <Link href={route('dashboard')}>キャンセル</Link>
                        </Button>
                        <SubmitButton processing={processing}>登録する</SubmitButton>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
