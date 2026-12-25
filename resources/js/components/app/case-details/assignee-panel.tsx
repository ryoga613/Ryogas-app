import { type CaseAssignee } from '@/types/case';
import { EmptyNote, Panel } from './panel';

export default function AssigneePanel({ assignees, action }: { assignees: CaseAssignee[]; action?: React.ReactNode }) {
    return (
        <Panel title="担当者" action={action}>
            {assignees.length === 0 ? (
                <EmptyNote>担当者がいません。</EmptyNote>
            ) : (
                <ul className="divide-y">
                    {assignees.map((assignee) => (
                        <li key={assignee.id} className="py-2 [overflow-wrap:anywhere]">
                            {assignee.name}
                            {assignee.is_primary && <span className="font-bold">（主担当）</span>}
                            {!assignee.is_usable && <span className="text-destructive">（停止中）</span>}
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
