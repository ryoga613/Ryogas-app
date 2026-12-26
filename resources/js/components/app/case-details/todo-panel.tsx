import TodoList from '@/components/app/todo-list';
import { type CompletedTodo, type OpenTodo } from '@/types/case';
import { Panel } from './panel';

interface TodoPanelProps {
    caseId: string;
    open: OpenTodo[];
    completed: CompletedTodo[];
    canUpdate: boolean;
}

export default function TodoPanel(props: TodoPanelProps) {
    return (
        <Panel title="やること">
            <TodoList {...props} />
        </Panel>
    );
}
