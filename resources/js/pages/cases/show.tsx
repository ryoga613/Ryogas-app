import { Head } from '@inertiajs/react';

import AssigneePanel from '@/components/app/case-details/assignee-panel';
import { ApplicationPanel, EstimatePanel } from '@/components/app/case-details/deal-panels';
import MessagePanel from '@/components/app/case-details/message-panel';
import StatusPanel from '@/components/app/case-details/status-panel';
import TodoPanel from '@/components/app/case-details/todo-panel';
import WishPanel from '@/components/app/case-details/wish-panel';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import {
    type CaseApplication,
    type CaseAssignee,
    type CaseBasics,
    type CaseCostEstimate,
    type CaseMessage,
    type CompletedTodo,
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
                        {customerCase.has_new_contact && (
                            <span className="rounded-[5px] bg-[#f7e7c6] px-2 py-1 text-sm font-bold text-[#68430a]">連絡あり</span>
                        )}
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
                        <StatusPanel customerCase={customerCase} statuses={statuses} histories={statusHistories} />
                        <TodoPanel open={openTodos} completed={completedTodos} />
                        <MessagePanel messages={messages} />
                    </div>
                    <div className="min-w-0 space-y-8">
                        <WishPanel wishes={wishes} />
                        <EstimatePanel estimates={costEstimates} />
                        <ApplicationPanel applications={applications} />
                        <AssigneePanel assignees={assignees} />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
