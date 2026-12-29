import { cn } from '@/lib/utils';

const colors = {
    contact: 'bg-[#f7e7c6] text-[#68430a]',
    gray: 'bg-[#e5eae2] text-[#3d4c45]',
    alert: 'bg-destructive text-destructive-foreground',
};

// 案件につける印（連絡あり・3日動きなし・担当者がいません）。色は画面モックの1章
export default function CaseMark({ color, children }: { color: keyof typeof colors; children: React.ReactNode }) {
    return <span className={cn('rounded-[5px] px-2 py-1 text-sm font-bold whitespace-nowrap', colors[color])}>{children}</span>;
}
