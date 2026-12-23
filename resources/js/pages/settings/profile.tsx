import { Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import FormField from '@/components/app/form-field';
import ResultMessage, { type ResultMessageContent } from '@/components/app/result-message';
import SubmitButton from '@/components/app/submit-button';
import { Button } from '@/components/ui/button';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

const statusMessages: Record<string, ResultMessageContent> = {
    'verification-link-sent': { text: '確認メールをもう一度送りました。', isError: false },
    'verification-mail-failed': {
        text: '保存しましたが、確認メールを送れませんでした。少し待ってから、下のボタンでもう一度送ってください。',
        isError: true,
    },
};

export default function Profile({ status }: { status: string | null }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, patch, errors, processing } = useForm({ name: auth.user.name, email: auth.user.email });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('profile.update'));
    };

    return (
        <SettingsLayout title="プロフィール">
            <div className="space-y-6">
                {/* 送っている間は消す。同じ文のままだと、2回目に送ったことが読み上げソフトに伝わらない */}
                <ResultMessage message={!processing && status ? (statusMessages[status] ?? null) : null} />

                {auth.user.email_verified_at === null && (
                    <div className="space-y-3 rounded-lg border bg-white p-4">
                        <p className="text-[15px]">
                            <span className="font-bold break-all">{auth.user.email}</span>{' '}
                            は、まだ確認できていません。届いたメールのリンクを押すまで、ほかの画面は開けません。
                        </p>
                        <Button variant="outline" asChild>
                            <Link href={route('verification.send')} method="post" as="button">
                                確認メールをもう一度送る
                            </Link>
                        </Button>
                    </div>
                )}

                <form className="grid gap-5" onSubmit={submit}>
                    <FormField
                        id="name"
                        label="名前"
                        required
                        autoComplete="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        error={errors.name}
                    />
                    <FormField
                        id="email"
                        label="メールアドレス"
                        type="email"
                        required
                        autoComplete="username"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        error={errors.email}
                    />
                    <SubmitButton processing={processing}>保存する</SubmitButton>
                </form>
            </div>
        </SettingsLayout>
    );
}
