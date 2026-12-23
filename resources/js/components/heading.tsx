// 画面の見出し（画面モックの1章：PC は 34px、スマホは 27px）。右に、しぼり込みなどを置ける
export default function Heading({ title, children }: { title: string; children?: React.ReactNode }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-[27px] leading-snug font-extrabold md:text-[34px]">{title}</h1>
            {children}
        </div>
    );
}
