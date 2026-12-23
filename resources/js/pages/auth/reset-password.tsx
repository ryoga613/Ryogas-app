import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';

interface ResetPasswordProps {
    token: string;
    // メールのリンクについているメールアドレス。リンクがこわれていると null
    email: string | null;
    // 開発者に送ったメールのリンクから来たか
    fromDeveloper: boolean;
}

export default function ResetPassword({ token, email, fromDeveloper }: ResetPasswordProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });
    const passwordRef = useRef<HTMLInputElement>(null);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        clearErrors();
        post(route('password.store'), {
            onFinish: () => reset('password', 'password_confirmation'),
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => passwordRef.current?.focus(),
        });
    };

    return (
        <AuthLayout title="パスワードの再設定" description="新しいパスワードを決めてください。">
            <Head title="パスワードの再設定" />

            <form className="grid gap-5" onSubmit={submit}>
                <FormField
                    id="email"
                    label="メールアドレス"
                    type="email"
                    readOnly
                    autoComplete="email"
                    className="bg-muted"
                    value={data.email}
                    error={errors.email}
                />
                <FormField
                    ref={passwordRef}
                    id="password"
                    label="新しいパスワード（8文字以上）"
                    type="password"
                    required
                    autoFocus
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                />
                <FormField
                    id="password_confirmation"
                    label="新しいパスワード（確認）"
                    type="password"
                    required
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(e) => setData('password_confirmation', e.target.value)}
                    error={errors.password_confirmation}
                />
                <SubmitButton processing={processing}>パスワードを変える</SubmitButton>
            </form>

            {/* リンクの期限が切れていた人の出口。開いてすぐ気づいた人も押せるように、いつも出す */}
            <div className="border-t pt-4 text-[15px]">
                <TextLink href={route('password.request', fromDeveloper ? { from: 'developer' } : {})} className="inline-block py-2.5">
                    パスワードの再設定をやり直す
                </TextLink>
            </div>
        </AuthLayout>
    );
}
