import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useRef } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { cn } from '@/lib/utils';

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

            {status && (
                <p role="status" className="text-center text-sm font-medium text-green-600 dark:text-green-400">
                    {status}
                </p>
            )}
            {accountError && (
                <p role="alert" className="text-center text-sm font-medium text-red-600 dark:text-red-400">
                    {accountError}
                </p>
            )}

            <form className="grid gap-6" onSubmit={submit}>
                <div className="grid gap-2">
                    <Label htmlFor="email">メールアドレス</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autoFocus
                        autoComplete="email"
                        aria-invalid={errors.email ? true : undefined}
                        aria-describedby={errors.email ? 'email-error' : undefined}
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                    <InputError id="email-error" role="alert" message={errors.email} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="password">パスワード</Label>
                    <Input
                        id="password"
                        ref={passwordRef}
                        type="password"
                        required
                        autoComplete="current-password"
                        aria-invalid={errors.password ? true : undefined}
                        // 失敗するとこの欄に戻るので、メールアドレスの下に出るエラー（ログインの失敗）も、ここから読めるようにする
                        aria-describedby={cn(errors.email && 'email-error', errors.password && 'password-error') || undefined}
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError id="password-error" role="alert" message={errors.password} />
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    ログインする
                </Button>

                <TextLink href={route('password.request')} className="mx-auto text-sm">
                    パスワードを忘れた方
                </TextLink>
            </form>
        </AuthLayout>
    );
}
