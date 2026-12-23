import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import AuthLayout from '@/layouts/auth-layout';

interface ResetPasswordProps {
    token: string;
    // メールのリンクについているメールアドレス。リンクがこわれていると null
    email: string | null;
}

export default function ResetPassword({ token, email }: ResetPasswordProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        clearErrors();
        post(route('password.store'), {
            onFinish: () => reset('password', 'password_confirmation'),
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
        </AuthLayout>
    );
}
