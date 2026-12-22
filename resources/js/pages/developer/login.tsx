import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface DeveloperLoginProps {
    // うまくいった知らせ（「パスワードを再設定しました」など）
    status: string | null;
    // 使えないアカウントでログアウトさせられたときの理由
    accountError: string | null;
}

// 開発者用のログイン。全部の会社が見える人なので、「ログインしたままにする」は置かない
export default function DeveloperLogin({ status, accountError }: DeveloperLoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({ email: '', password: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('developer.login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="開発者用ログイン" description="会社の方は、ふつうのログイン画面を使ってください">
            <Head title="開発者用ログイン" />

            {status && (
                <p role="status" className="text-center text-sm font-medium text-green-600">
                    {status}
                </p>
            )}
            {accountError && (
                <p role="alert" className="text-center text-sm font-medium text-red-600">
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
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                    <InputError message={errors.email} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="password">パスワード</Label>
                    <Input
                        id="password"
                        type="password"
                        required
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError message={errors.password} />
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
