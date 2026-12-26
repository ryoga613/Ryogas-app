import { Head } from '@inertiajs/react';

import AssigneeDialog from '@/components/app/case-details/assignee-dialog';
import AssigneePanel from '@/components/app/case-details/assignee-panel';
import CaseMenu from '@/components/app/case-details/case-menu';
import { ApplicationPanel, EstimatePanel } from '@/components/app/case-details/deal-panels';
import MessagePanel from '@/components/app/case-details/message-panel';
import StatusPanel from '@/components/app/case-details/status-panel';
import TodoPanel from '@/components/app/case-details/todo-panel';
import WishDialog from '@/components/app/case-details/wish-dialog';
import WishPanel from '@/components/app/case-details/wish-panel';
import { type Member } from '@/components/app/case-fields/assignee-picker';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import {
    type CaseApplication,
    type CaseAssignee,
    type CaseBasics,
    type CaseCostEstimate,
    type CaseMessage,
    type CasePermissions,
    type CaseVersions,
    type CompletedTodo,
    type MessageOptions,
    type OpenTodo,
    type StatusHistory,
    type StatusOption,
    type Wish,
} from '@/types/case';

interface ShowCaseProps {
    case: CaseBasics;
    statuses: StatusOption[];
    assignees: CaseAssignee[];
    wishes: Wish[];
    statusHistories: StatusHistory[];
    openTodos: OpenTodo[];
    completedTodos: CompletedTodo[];
    messages: CaseMessage[];
    applications: CaseApplication[];
    costEstimates: CaseCostEstimate[];
    // ここから下は、直すときに使う。保存できなかった理由（status）は、useEditDialog が受けとる
    versions: CaseVersions;
    members: Member[];
    manualTargets: string[];
    messageOptions: MessageOptions;
    can: CasePermissions;
    canSeeAllCases: boolean;
}

// 案件詳細（画面モックの8章）。case は JavaScript の決まった言葉で変数名に使えないので、customerCase という名前で受けとる
export default function ShowCase({
    case: customerCase,
    statuses,
    assignees,
    wishes,
    statusHistories,
    openTodos,
    completedTodos,
    messages,
    applications,
    costEstimates,
    versions,
    members,
    manualTargets,
    messageOptions,
    can,
    canSeeAllCases,
}: ShowCaseProps) {
    // 主担当が先に届く。「担当：渡辺（＋佐藤、鈴木）」の形にする
    const [firstAssignee, ...otherAssignees] = assignees.map((assignee) => assignee.name);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'ホーム', href: route('dashboard', undefined, false) },
                { title: customerCase.nickname, href: '' },
            ]}
        >
            <Head title={customerCase.nickname} />

            <div className="w-full max-w-[960px] space-y-8 px-4 py-6">
                <div className="space-y-2 text-[15px] [overflow-wrap:anywhere]">
                    <Heading title={customerCase.nickname}>
                        <div className="flex items-center gap-3">
                            {customerCase.has_new_contact && (
                                <span className="rounded-[5px] bg-[#f7e7c6] px-2 py-1 text-sm font-bold text-[#68430a]">連絡あり</span>
                            )}
                            <CaseMenu customerCase={customerCase} version={versions.basics} can={can} />
                        </div>
                    </Heading>
                    {firstAssignee && (
                        <p>
                            担当：{firstAssignee}
                            {otherAssignees.length > 0 && `（＋${otherAssignees.join('、')}）`}
                        </p>
                    )}
                    {customerCase.referral_source && <p className="text-muted-foreground">紹介元：{customerCase.referral_source}</p>}
                    {customerCase.memo && <p className="whitespace-pre-wrap">メモ：{customerCase.memo}</p>}
                </div>

                {/* スマホは縦1列（左の列が先）、広い画面では左右2列。min-w-0：長い文字で列が広がらないように */}
                <div className="grid gap-8 lg:grid-cols-2">
                    <div className="min-w-0 space-y-8">
                        <StatusPanel
                            customerCase={customerCase}
                            statuses={statuses}
                            histories={statusHistories}
                            manualTargets={manualTargets}
                            canUpdate={can.update}
                        />
                        <TodoPanel caseId={customerCase.id} open={openTodos} completed={completedTodos} canUpdate={can.update} />
                        <MessagePanel caseId={customerCase.id} messages={messages} options={messageOptions} canUpdate={can.update} />
                    </div>
                    <div className="min-w-0 space-y-8">
                        <WishPanel
                            wishes={wishes}
                            action={can.update && <WishDialog caseId={customerCase.id} wish={wishes[0]} version={versions.wish} />}
                        />
                        <EstimatePanel estimates={costEstimates} />
                        <ApplicationPanel applications={applications} />
                        <AssigneePanel
                            assignees={assignees}
                            action={
                                can.update && (
                                    <AssigneeDialog
                                        caseId={customerCase.id}
                                        assignees={assignees}
                                        members={members}
                                        canSeeAllCases={canSeeAllCases}
                                        version={versions.assignees}
                                    />
                                )
                            }
                        />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
