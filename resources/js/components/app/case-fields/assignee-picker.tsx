import { usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { fieldNameOf } from '@/lib/form-errors';
import { type SharedData } from '@/types';

export interface Member {
    id: string;
    name: string;
}

export interface AssigneeValues {
    assignee_ids: string[];
    primary_assignee_id: string;
}

/**
 * 選んだ人のうち、今選べる人だけを残す。
 * 開いている間に停止された人は、エラーで戻ったときに members からいなくなる。
 * 選んだままだと、画面に出ないので外せず、ずっと保存できないため。
 * 主担当がいなくなったら、残った人の1人目を主担当にする。だれも残らなければ空
 */
export function keepSelectable({ assignee_ids, primary_assignee_id }: AssigneeValues, members: Member[]): AssigneeValues {
    const ids = assignee_ids.filter((id) => members.some((member) => member.id === id));

    return { assignee_ids: ids, primary_assignee_id: ids.includes(primary_assignee_id) ? primary_assignee_id : (ids[0] ?? '') };
}

interface AssigneePickerProps {
    members: Member[];
    // keepSelectable を通した値
    values: AssigneeValues;
    errors: Record<string, string | undefined>;
    onChange: (values: AssigneeValues) => void;
    // 一覧の下に出す知らせ
    note?: string | null;
}

// 担当者と主担当を選ぶ一覧。お客さんの登録と、担当者の変更で使う
export default function AssigneePicker({ members, values, errors, onChange, note }: AssigneePickerProps) {
    const { auth } = usePage<SharedData>().props;
    const { assignee_ids: assigneeIds, primary_assignee_id: primaryId } = values;
    const error = Object.entries(errors).find(([key]) => ['assignee_ids', 'primary_assignee_id'].includes(fieldNameOf(key)))?.[1];

    const toggle = (id: string, checked: boolean) => {
        onChange(
            keepSelectable(
                // 今画面に出ている主担当を渡す（1人足しただけで、主担当が変わらないように）
                { assignee_ids: checked ? [...assigneeIds, id] : assigneeIds.filter((other) => other !== id), primary_assignee_id: primaryId },
                members,
            ),
        );
    };

    return (
        <fieldset className="min-w-0" aria-describedby={error ? 'assignees-error' : undefined}>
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
                                    onChange={(e) => toggle(member.id, e.target.checked)}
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
                                        onChange={() => onChange({ ...values, primary_assignee_id: member.id })}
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
            <div role="status">{note && <p className="mt-2 text-[15px]">{note}</p>}</div>
            <InputError id="assignees-error" role="alert" className="mt-2" message={error} />
        </fieldset>
    );
}
