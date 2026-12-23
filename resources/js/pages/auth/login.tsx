import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import ResultMessage from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface LoginProps {
    // うまくいった知らせ（「パスワードを再設定しました」など）
    status: string | null;
    // 使えないアカウントでログアウトさせられたときの理由
    accountError: string | null;
    canResetPassword: boolean;
}

export default function Login({ status, accountError, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ email: '', password: '', remember: false as boolean });
    const passwordRef = useRef<HTMLInputElement>(null);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // 前のエラーを消してから送る。残したままだと、同じ失敗が続いたときに文が変わらず、読み上げソフトに伝わらない
        clearErrors();
        post(route('login'), {
            onFinish: () => reset('password'),
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => passwordRef.current?.focus(),
        });
    };

    return (
        <AuthLayout title="ログイン">
            <Head title="ログイン" />

            <ResultMessage message={status ? { text: status, isError: false } : null} />
            <ResultMessage message={accountError ? { text: accountError, isError: true } : null} />

            <form className="grid gap-5" onSubmit={submit}>
                <FormField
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
                <FormField
                    ref={passwordRef}
                    id="password"
                    label="パスワード"
                    type="password"
                    required
                    autoComplete="current-password"
                    // 失敗するとこの欄に戻るので、メールアドレスの下に出るエラー（ログインの失敗）も、ここから読めるようにする
                    aria-describedby={errors.email ? 'email-error' : undefined}
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                />

                <div className="flex min-h-11 items-center gap-3">
                    {/* onCheckedChange：チェックが変わるたびに data へ入れる。これがないと、チェックしてもサーバーに送られない */}
                    <Checkbox id="remember" checked={data.remember} onCheckedChange={(checked) => setData('remember', checked === true)} />
                    <Label htmlFor="remember" className="py-3 text-[15px] font-normal">
                        ログインしたままにする
                    </Label>
                </div>

                <SubmitButton processing={processing}>ログインする</SubmitButton>
            </form>

            <div className="grid gap-1 border-t pt-4 text-[15px]">
                {canResetPassword && (
                    <TextLink href={route('password.request')} className="w-fit py-2.5">
                        パスワードを忘れた方
                    </TextLink>
                )}
                <p>
                    はじめての方は{' '}
                    <TextLink href={route('register')} className="inline-block py-2.5">
                        会員登録
                    </TextLink>
                </p>
            </div>
        </AuthLayout>
    );
}
