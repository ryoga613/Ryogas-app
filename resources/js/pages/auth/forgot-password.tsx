import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import ResultMessage from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';

interface ForgotPasswordProps {
    status: string | null;
    // 開発者用のログイン画面から来たか（戻るリンクの行き先を選ぶだけ）
    fromDeveloper: boolean;
}

export default function ForgotPassword({ status, fromDeveloper }: ForgotPasswordProps) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({ email: '' });
    const emailRef = useRef<HTMLInputElement>(null);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        clearErrors();
        post(route('password.email'), {
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => emailRef.current?.focus(),
        });
    };

    return (
        <AuthLayout title="パスワードを忘れた方" description="登録したメールアドレスに、パスワードを決め直すためのリンクを送ります。">
            <Head title="パスワードを忘れた方" />

            {/* 送っている間は消す。同じ文のままだと、2回目に送ったことが読み上げソフトに伝わらない */}
            <ResultMessage message={status && !processing ? { text: status, isError: false } : null} />

            <form className="grid gap-5" onSubmit={submit}>
                <FormField
                    ref={emailRef}
                    id="email"
                    label="メールアドレス"
                    type="email"
                    required
                    autoFocus
                    autoComplete="email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                />
                <SubmitButton processing={processing}>再設定のメールを送る</SubmitButton>
            </form>

            <div className="border-t pt-4 text-[15px]">
                <TextLink href={route(fromDeveloper ? 'developer.login' : 'login')} className="inline-block py-2.5">
                    ログインに戻る
                </TextLink>
            </div>
        </AuthLayout>
    );
}
