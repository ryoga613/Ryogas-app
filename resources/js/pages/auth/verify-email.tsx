import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

import FormField from '@/components/app/form-field';
import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';

const statusMessages: Record<string, ResultMessageContent> = {
    'verification-link-sent': { text: '確認メールをもう一度送りました。', isError: false },
    'verification-email-changed': { text: 'メールアドレスを直しました。新しいアドレスに、確認メールを送りました。', isError: false },
    'verification-mail-failed': { text: '確認メールを送れませんでした。少し待ってから、もう一度送ってください。', isError: true },
    'verification-link-expired': { text: 'リンクの期限が切れています。下のボタンで、メールをもう一度送ってください。', isError: true },
};

export default function VerifyEmail({ status }: { status: string | null }) {
    const { auth } = usePage<SharedData>().props;
    const resend = useForm({});
    const correction = useForm({ email: auth.user.email });
    const [isCorrecting, setIsCorrecting] = useState(false);
    const emailRef = useRef<HTMLInputElement>(null);
    const openButtonRef = useRef<HTMLButtonElement>(null);
    const wasCorrecting = useRef(false);

    // 欄を閉じると、押したボタンごと消えて、キーボードの位置（フォーカス）がなくなるので、開くボタンに戻す
    useEffect(() => {
        if (wasCorrecting.current && !isCorrecting) {
            openButtonRef.current?.focus();
        }
        wasCorrecting.current = isCorrecting;
    }, [isCorrecting]);

    const submitResend: FormEventHandler = (e) => {
        e.preventDefault();
        resend.post(route('verification.send'));
    };

    const submitCorrection: FormEventHandler = (e) => {
        e.preventDefault();
        correction.clearErrors();
        correction.patch(route('verification.correct-email'), {
            onSuccess: () => setIsCorrecting(false),
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => emailRef.current?.focus(),
        });
    };

    const startCorrecting = () => {
        // 1文字だけ直せばよいことが多いので、今のアドレスを入れておく
        correction.setData('email', auth.user.email);
        correction.clearErrors();
        setIsCorrecting(true);
    };

    const isSending = resend.processing || correction.processing;

    return (
        // 「送りました」とは書かない。メールを送れなかったときにも、この画面に来るため
        <AuthLayout title="メールアドレスを確認してください" description={`${auth.user.email} に届いた確認メールの、リンクを押してください。`}>
            <Head title="メールアドレスの確認" />

            {/* 送っている間は消す。同じ文のままだと、2回目に送ったことが読み上げソフトに伝わらない */}
            <ResultMessage message={!isSending && status ? (statusMessages[status] ?? null) : null} />

            {isCorrecting ? (
                <form className="grid gap-5" onSubmit={submitCorrection}>
                    <FormField
                        ref={emailRef}
                        id="email"
                        label="正しいメールアドレス"
                        type="email"
                        required
                        autoFocus
                        autoComplete="email"
                        value={correction.data.email}
                        onChange={(e) => correction.setData('email', e.target.value)}
                        error={correction.errors.email}
                    />
                    <SubmitButton processing={correction.processing}>直して、確認メールを送る</SubmitButton>
                    {/* 送っている間は押せなくする。押しても送信は止まらず、エラーだけが見えなくなるため */}
                    <Button
                        type="button"
                        variant="outline"
                        size="lg"
                        className="w-full"
                        disabled={correction.processing}
                        onClick={() => setIsCorrecting(false)}
                    >
                        やめる
                    </Button>
                </form>
            ) : (
                <>
                    <form onSubmit={submitResend}>
                        <SubmitButton processing={resend.processing}>メールをもう一度送る</SubmitButton>
                    </form>
                    <Button ref={openButtonRef} type="button" variant="outline" size="lg" className="w-full" onClick={startCorrecting}>
                        メールアドレスを直す
                    </Button>
                </>
            )}

            <div className="border-t pt-4">
                <Button variant="ghost" size="lg" className="w-full" asChild>
                    <Link href={route('logout')} method="post" as="button">
                        ログアウト
                    </Link>
                </Button>
            </div>
        </AuthLayout>
    );
}
