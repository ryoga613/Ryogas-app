import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title: string;
    description?: string;
}

// 左の緑の面に出す、ホームの一覧の例（作りものの名前）。中身は本物のデータではない
const samples = [
    { date: '12/13', when: '2日すぎ', name: '田中さん', todo: '審査結果を確認する', className: 'text-[#ffb58f]' },
    { date: '12/15', when: '今日', name: '山田さん', todo: '初期費用の概算を送る', className: 'text-[#f1d48d]' },
    { date: '12/17', when: 'あと2日', name: '佐々木さん', todo: '希望条件を聞く', className: 'text-[#c9d9cf]' },
];

function Logo({ className }: { className?: string }) {
    return (
        <Link
            href={route('home')}
            className={cn(
                'focus-visible:ring-sidebar-ring flex w-fit items-center gap-3 rounded-md outline-hidden focus-visible:ring-[3px]',
                className,
            )}
        >
            <AppLogoIcon className="text-sidebar-primary size-6 fill-current" />
            <span className="text-xl font-extrabold">リョウガズ</span>
        </Link>
    );
}

// ログインの前後の画面（ログイン・会員登録・パスワードの再設定・メール認証・承認待ち）の枠。
// PC は左右に分け、スマホは上に帯を出す（docs/screen-mockups.md の2章）
export default function AuthLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col md:flex-row">
            <div className="bg-sidebar flex flex-col px-5 py-6 text-white md:sticky md:top-0 md:h-svh md:w-1/2 md:px-10 md:py-11 lg:px-14">
                <Logo />
                <div className="my-auto hidden max-w-[460px] md:block">
                    <p className="mb-8 text-[26px] leading-normal font-extrabold lg:text-[34px]">
                        今日、だれに何をするか。
                        <br />
                        上から順に見るだけ。
                    </p>
                    {/* 見た目の例なので、読み上げソフトには読ませない */}
                    <ul aria-hidden="true" className="divide-sidebar-border border-sidebar-border divide-y border-y">
                        {samples.map((sample) => (
                            <li key={sample.name} className="grid grid-cols-[92px_1fr] items-center gap-4 py-4">
                                <div className={cn('font-extrabold tabular-nums', sample.className)}>
                                    <p className="text-[27px] leading-tight">{sample.date}</p>
                                    <p className="text-[13px]">{sample.when}</p>
                                </div>
                                <div>
                                    <p className="text-[17px] font-bold">{sample.name}</p>
                                    <p className="text-[15px] text-[#c9d9cf]">{sample.todo}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            <main className="flex flex-1 justify-center px-5 py-9 md:items-center md:px-10">
                <div className="w-full max-w-[380px]">
                    <h1 className="text-[27px] leading-snug font-extrabold">{title}</h1>
                    {description && <p className="text-muted-foreground mt-2 text-[15px]">{description}</p>}
                    <div className="mt-6 grid gap-6">{children}</div>
                </div>
            </main>
        </div>
    );
}
