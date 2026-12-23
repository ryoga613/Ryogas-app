import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import FormField from '@/components/app/form-field';
import ResultMessage from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';

interface DeveloperLoginProps {
    // うまくいった知らせ（「パスワードを再設定しました」など）
    status: string | null;
    // 使えないアカウントでログアウトさせられたときの理由
    accountError: string | null;
}

// 開発者用のログイン。全部の会社が見える人なので、「ログインしたままにする」は置かない
export default function DeveloperLogin({ status, accountError }: DeveloperLoginProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ email: '', password: '' });
    const passwordRef = useRef<HTMLInputElement>(null);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // 前のエラーを消してから送る。残したままだと、同じ失敗が続いたときに文が変わらず、読み上げソフトに伝わらない
        clearErrors();
        post(route('developer.login'), {
            onFinish: () => reset('password'),
            // 送信中はボタンが押せなくなり、キーボードの位置（フォーカス）が消えるので、打ち直す欄に戻す
            onError: () => passwordRef.current?.focus(),
        });
    };

    return (
        <AuthLayout title="開発者用ログイン" description="会社の方は、ふつうのログイン画面へ">
            <Head title="開発者用ログイン" />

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

                <SubmitButton processing={processing}>ログインする</SubmitButton>
            </form>

            <div className="border-t pt-4 text-[15px]">
                {/* from=developer：再設定の画面の「ログインに戻る」で、この画面に戻れるようにする印 */}
                <TextLink href={route('password.request', { from: 'developer' })} className="inline-block py-2.5">
                    パスワードを忘れた方
                </TextLink>
            </div>
        </AuthLayout>
    );
}
