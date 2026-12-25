import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import TextareaField from '@/components/app/textarea-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Member {
    id: string;
    name: string;
}

const referralSources = ['SUUMO', "HOME'S", '紹介', '来店', 'その他'];

// 「assignee_ids.0」のような、何番目かのついたエラーの名前から、欄の名前だけを取り出す
const fieldNameOf = (errorKey: string) => errorKey.split('.')[0];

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

    // 開いている間に停止された人は、エラーで戻ったときに members からいなくなる。
    // 選んだままだと、画面に出ないので外せず、ずっと登録できない。そこで、今選べる人だけを使う
    const assigneeIds = data.assignee_ids.filter((id) => members.some((member) => member.id === id));
    // 主担当がいなくなったら（外した・停止された）、残った人の1人目を主担当にする。だれも残らなければ空
    const primaryId = assigneeIds.includes(data.primary_assignee_id) ? data.primary_assignee_id : (assigneeIds[0] ?? '');

    const assigneeError = Object.entries(errors).find(([key]) => ['assignee_ids', 'primary_assignee_id'].includes(fieldNameOf(key)))?.[1];

    const toggleAssignee = (id: string, checked: boolean) => {
        setData({
            ...data,
            assignee_ids: checked ? [...assigneeIds, id] : assigneeIds.filter((other) => other !== id),
            // 今画面に出ている主担当を覚える（1人足しただけで、主担当が変わらないように）
            primary_assignee_id: primaryId,
        });
    };

    const submit: FormEventHandler<HTMLFormElement> = (e) => {
        e.preventDefault();
        const form = e.currentTarget;
        clearErrors();
        transform((values) => ({ ...values, assignee_ids: assigneeIds, primary_assignee_id: primaryId }));
        post(route('cases.store'), {
            // エラーの出た、いちばん上の欄にキーボードの位置を移す
            onError: (newErrors) => {
                const names = Object.keys(newErrors).map(fieldNameOf);
                [...form.querySelectorAll<HTMLElement & { name: string }>('input:enabled, textarea')]
                    .find((field) => names.includes(field.name || field.id))
                    ?.focus();
            },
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
                    <FormField
                        id="nickname"
                        label="呼び名（必須）"
                        required
                        maxLength={50}
                        autoComplete="off"
                        placeholder="田中さん"
                        value={data.nickname}
                        onChange={(e) => setData('nickname', e.target.value)}
                        error={errors.nickname}
                    />

                    {/* datalist：候補を出しつつ、自由にも書ける入力欄にする、ブラウザの部品 */}
                    <FormField
                        id="referral_source"
                        label="紹介元"
                        list="referral-sources"
                        maxLength={50}
                        autoComplete="off"
                        placeholder="SUUMO"
                        value={data.referral_source}
                        onChange={(e) => setData('referral_source', e.target.value)}
                        error={errors.referral_source}
                    />
                    <datalist id="referral-sources">
                        {referralSources.map((source) => (
                            <option key={source} value={source} />
                        ))}
                    </datalist>

                    <fieldset aria-describedby={assigneeError ? 'assignees-error' : undefined}>
                        <legend className="mb-2 text-[15px] font-bold">担当者（1人以上、必須）</legend>
                        <ul className="bg-card divide-y rounded-md border">
                            {members.map((member) => {
                                const isAssigned = assigneeIds.includes(member.id);

                                return (
                                    <li key={member.id} className="flex items-center">
                                        <label className="flex min-h-12 min-w-0 flex-1 cursor-pointer items-center gap-3 px-4 py-2">
                                            <input
                                                type="checkbox"
                                                name="assignee_ids"
                                                checked={isAssigned}
                                                onChange={(e) => toggleAssignee(member.id, e.target.checked)}
                                                className="accent-primary focus-visible:ring-ring size-5 shrink-0 outline-hidden focus-visible:ring-[3px]"
                                            />
                                            <span className="min-w-0 text-[15px] break-all">
                                                {member.name}
                                                {member.id === auth.user.id && <span className="text-muted-foreground">（自分）</span>}
                                            </span>
                                        </label>
                                        {isAssigned && (
                                            <label className="flex min-h-12 shrink-0 cursor-pointer items-center gap-2 px-4 py-2 text-[15px]">
                                                <input
                                                    type="radio"
                                                    name="primary_assignee_id"
                                                    aria-label={`${member.name}を主担当にする`}
                                                    checked={primaryId === member.id}
                                                    onChange={() => setData('primary_assignee_id', member.id)}
                                                    className="accent-primary focus-visible:ring-ring size-5 outline-hidden focus-visible:ring-[3px]"
                                                />
                                                主担当
                                            </label>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                        {/* role="status"：中の文が変わると、読み上げソフトが読んでくれる。そのために、文がないときも枠は置いておく */}
                        <div role="status">
                            {!canSeeAllCases && !assigneeIds.includes(auth.user.id) && (
                                <p className="mt-2 text-[15px]">自分を外すと、登録したあと、この案件は見られません。</p>
                            )}
                        </div>
                        <InputError id="assignees-error" role="alert" className="mt-2" message={assigneeError} />
                    </fieldset>

                    <fieldset className="grid gap-5">
                        <legend className="mb-3 text-lg font-extrabold">希望条件（あとからでも入れられます）</legend>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <FormField
                                id="budget"
                                label="予算（円）"
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder="85,000"
                                value={data.budget}
                                onChange={(e) => setData('budget', e.target.value)}
                                error={errors.budget}
                            />
                            <FormField
                                id="area"
                                label="エリア"
                                maxLength={255}
                                autoComplete="off"
                                placeholder="梅田周辺"
                                value={data.area}
                                onChange={(e) => setData('area', e.target.value)}
                                error={errors.area}
                            />
                            <FormField
                                id="layout"
                                label="間取り"
                                maxLength={255}
                                autoComplete="off"
                                placeholder="1LDK"
                                value={data.layout}
                                onChange={(e) => setData('layout', e.target.value)}
                                error={errors.layout}
                            />
                            <FormField
                                id="move_in_timing"
                                label="入居したい時期"
                                maxLength={255}
                                autoComplete="off"
                                placeholder="2〜3か月以内"
                                value={data.move_in_timing}
                                onChange={(e) => setData('move_in_timing', e.target.value)}
                                error={errors.move_in_timing}
                            />
                        </div>
                        <TextareaField
                            id="must_haves"
                            label="ゆずれない条件"
                            maxLength={2000}
                            placeholder="2階以上、バストイレ別"
                            value={data.must_haves}
                            onChange={(e) => setData('must_haves', e.target.value)}
                            error={errors.must_haves}
                        />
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
