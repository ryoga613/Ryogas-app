import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import AuthLayout from '@/layouts/auth-layout';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ password: '' });
    const passwordRef = useRef<HTMLInputElement>(null);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        clearErrors();
        post(route('password.confirm'), {
            onFinish: () => reset('password'),
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => passwordRef.current?.focus(),
        });
    };

    return (
        <AuthLayout title="パスワードの確認" description="大事な操作の前に、もう一度パスワードを入れてください。">
            <Head title="パスワードの確認" />

            <form className="grid gap-5" onSubmit={submit}>
                <FormField
                    ref={passwordRef}
                    id="password"
                    label="パスワード"
                    type="password"
                    required
                    autoFocus
                    autoComplete="current-password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                />
                <SubmitButton processing={processing}>確認する</SubmitButton>
            </form>
        </AuthLayout>
    );
}
