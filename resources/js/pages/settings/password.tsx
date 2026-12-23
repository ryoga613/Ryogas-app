import { useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import SettingsLayout from '@/layouts/settings/layout';

export default function Password() {
    const passwordRef = useRef<HTMLInputElement>(null);
    const currentPasswordRef = useRef<HTMLInputElement>(null);
    const { data, setData, errors, put, reset, processing } = useForm({ current_password: '', password: '', password_confirmation: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('password.update'), {
            onSuccess: () => reset(),
            // まちがっていた欄を空にして、すぐ打ち直せるように、そこへ移る
            onError: (errors) => {
                if (errors.password) {
                    reset('password', 'password_confirmation');
                    passwordRef.current?.focus();
                }
                if (errors.current_password) {
                    reset('current_password');
                    currentPasswordRef.current?.focus();
                }
            },
        });
    };

    return (
        <SettingsLayout title="パスワード">
            <form className="grid gap-5" onSubmit={submit}>
                <p className="text-muted-foreground text-[15px]">変えると、ログイン中のほかの端末は、ログアウトになります。</p>
                <FormField
                    ref={currentPasswordRef}
                    id="current_password"
                    label="今のパスワード"
                    type="password"
                    required
                    autoComplete="current-password"
                    value={data.current_password}
                    onChange={(e) => setData('current_password', e.target.value)}
                    error={errors.current_password}
                />
                <FormField
                    ref={passwordRef}
                    id="password"
                    label="新しいパスワード（8文字以上）"
                    type="password"
                    required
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
        </SettingsLayout>
    );
}
