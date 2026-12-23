import { Head } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';

// bootstrap/app.php の withExceptions が送る番号と同じ
type ErrorStatus = 403 | 404 | 429 | 500;

const messages: Record<ErrorStatus, { title: string; description: string }> = {
    403: { title: 'このページは見られません', description: '見る権限がないページです。必要なときは、会社の管理者に確かめてください。' },
    404: { title: 'ページが見つかりません', description: 'URL がまちがっているか、ページがなくなっています。' },
    429: { title: '少し待ってから、もう一度操作してください', description: '短い間に、同じ操作が何度もありました。1分ほど待ってください。' },
    500: { title: 'うまく動きませんでした', description: 'アプリの中で問題が起きました。時間をおいて、もう一度試してください。' },
};

// エラーの画面。ログインしていない人にも出るので、メニューや名前は出さない
export default function ErrorPage({ status }: { status: ErrorStatus }) {
    const { title, description } = messages[status];

    return (
        <div className="flex min-h-svh flex-col">
            <Head title={title} />

            <div className="bg-sidebar flex items-center gap-3 px-5 py-6 text-white">
                <AppLogoIcon className="text-sidebar-primary size-6 fill-current" />
                <span className="text-xl font-extrabold">リョウガズ</span>
            </div>

            <main className="flex flex-1 items-center justify-center px-5 py-9">
                <div className="w-full max-w-[480px]">
                    <h1 className="text-[27px] leading-snug font-extrabold">{title}</h1>
                    <p className="text-muted-foreground mt-2 text-[15px]">{description}</p>
                    {/* Link ではなく a：エラーのあとなので、画面を丸ごと読みこみ直して、まっさらな状態から始める。
                        「/」は、その人のホーム（ログインしていなければ、ログイン画面）へ送るルート */}
                    <Button asChild className="mt-6">
                        <a href={route('home')}>ホームへ戻る</a>
                    </Button>
                </div>
            </main>
        </div>
    );
}
