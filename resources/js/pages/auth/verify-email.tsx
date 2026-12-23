import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import ResultMessage from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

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
            <ResultMessage
                message={!processing && status === 'verification-link-sent' ? { text: '確認メールをもう一度送りました。', isError: false } : null}
            />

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
