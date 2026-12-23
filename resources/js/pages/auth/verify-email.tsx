import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';

const statusMessages: Record<string, ResultMessageContent> = {
    'verification-link-sent': { text: '確認メールをもう一度送りました。', isError: false },
    'verification-link-expired': { text: 'リンクの期限が切れています。下のボタンで、メールをもう一度送ってください。', isError: true },
};

interface VerifyEmailProps {
    status: string | null;
    // プロフィールを開いて、メールアドレスを直せる人か
    canEditEmail: boolean;
}

export default function VerifyEmail({ status, canEditEmail }: VerifyEmailProps) {
    const { auth } = usePage<SharedData>().props;
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('verification.send'));
    };

    return (
        // 「送りました」とは書かない。メールを送れなかったときにも、この画面に来るため
        <AuthLayout title="メールアドレスを確認してください" description={`${auth.user.email} に届いた確認メールの、リンクを押してください。`}>
            <Head title="メールアドレスの確認" />

            {/* 送っている間は消す。同じ文のままだと、2回目に送ったことが読み上げソフトに伝わらない */}
            <ResultMessage message={!processing && status ? (statusMessages[status] ?? null) : null} />

            <form onSubmit={submit}>
                <SubmitButton processing={processing}>メールをもう一度送る</SubmitButton>
            </form>

            {canEditEmail && (
                <p className="text-center text-[15px]">
                    <TextLink href={route('profile.edit')}>メールアドレスを直す</TextLink>
                </p>
            )}

            <Button variant="outline" size="lg" className="w-full" asChild>
                <Link href={route('logout')} method="post" as="button">
                    ログアウト
                </Link>
            </Button>
        </AuthLayout>
    );
}
