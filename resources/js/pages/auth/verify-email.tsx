import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

const statusMessages: Record<string, ResultMessageContent> = {
    'verification-link-sent': { text: '確認メールをもう一度送りました。', isError: false },
    'verification-link-expired': { text: 'リンクの期限が切れています。下のボタンで、メールをもう一度送ってください。', isError: true },
};

export default function VerifyEmail({ status }: { status: string | null }) {
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('verification.send'));
    };

    return (
        <AuthLayout title="確認メールを送りました" description="メールのリンクを押してください。">
            <Head title="メールアドレスの確認" />

            {/* 送っている間は消す。同じ文のままだと、2回目に送ったことが読み上げソフトに伝わらない */}
            <ResultMessage message={!processing && status ? (statusMessages[status] ?? null) : null} />

            <form onSubmit={submit}>
                <SubmitButton processing={processing}>メールをもう一度送る</SubmitButton>
            </form>

            <Button variant="outline" size="lg" className="w-full" asChild>
                <Link href={route('logout')} method="post" as="button">
                    ログアウト
                </Link>
            </Button>
        </AuthLayout>
    );
}
