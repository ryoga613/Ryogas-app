import { ChevronDown } from 'lucide-react';

// 案件詳細の1つの欄（やること・連絡など）。箱で囲まず、上の太い線で区切る（画面モックの1章）。
// tabular-nums：日付や金額がたてにそろうように、数字の幅を同じにする
interface PanelProps {
    title: string;
    note?: string;
    // 見出しの右に置く「変える」などのボタン
    action?: React.ReactNode;
    children: React.ReactNode;
}

export function Panel({ title, note, action, children }: PanelProps) {
    return (
        <section className="border-foreground space-y-3 border-t-2 pt-3 text-[15px] tabular-nums">
            <div className="flex min-h-11 items-center gap-3">
                <h2 className="mr-auto text-lg font-extrabold">{title}</h2>
                {note && <span className="text-muted-foreground text-sm">{note}</span>}
                {action}
            </div>
            {children}
        </section>
    );
}

export function EmptyNote({ children }: { children: React.ReactNode }) {
    return <p className="text-muted-foreground">{children}</p>;
}

// 押すと開く、折りたたみ。details・summary は、開け閉めを自分でしてくれるブラウザの部品
export function Fold({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <details className="group">
            <summary className="focus-visible:ring-ring flex min-h-11 w-fit cursor-pointer list-none items-center gap-1 rounded-md font-bold outline-hidden focus-visible:ring-[3px] [&::-webkit-details-marker]:hidden">
                {label}
                <ChevronDown aria-hidden className="size-4 transition-transform group-open:rotate-180" />
            </summary>
            {children}
        </details>
    );
}
