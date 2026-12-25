import { type CaseApplication, type CaseCostEstimate } from '@/types/case';
import { EmptyNote, Panel } from './panel';

// 初期費用の見積もりの一覧。計算する操作は Task 27 でつなぐ
export function EstimatePanel({ estimates }: { estimates: CaseCostEstimate[] }) {
    return (
        <Panel title="初期費用">
            {estimates.length === 0 ? (
                <EmptyNote>見積もりはまだありません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {estimates.map((estimate) => (
                        <li key={estimate.id} className="py-2">
                            <p className="font-bold [overflow-wrap:anywhere]">{estimate.property_name}</p>
                            <p>
                                {estimate.type} {estimate.total.toLocaleString('ja-JP')}円
                            </p>
                            <p className="text-muted-foreground text-sm">
                                {estimate.move_in_on}入居{estimate.sent_on && `、${estimate.sent_on}に送信`}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

// 申込みの一覧。進める操作は Task 28・31 でつなぐ
export function ApplicationPanel({ applications }: { applications: CaseApplication[] }) {
    return (
        <Panel title="申込み">
            {applications.length === 0 ? (
                <EmptyNote>申込みはまだありません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {applications.map((application) => (
                        <li key={application.id} className="py-2">
                            <p className="font-bold [overflow-wrap:anywhere]">{application.property_name}</p>
                            <p>
                                {application.status}（{application.method}申込み）
                            </p>
                            {application.sent_on && <p className="text-muted-foreground text-sm">{application.sent_on}に送付</p>}
                            {application.result_on && <p className="text-muted-foreground text-sm">{application.result_on}に結果</p>}
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
