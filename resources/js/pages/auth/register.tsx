import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import FormField from '@/components/app/form-field';
import SubmitButton from '@/components/app/submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';

// company：会社を登録する（登録した人が管理者になる）、join：会社コードで、もうある会社に参加する
type Mode = 'company' | 'join';

const modes: { value: Mode; title: string; body: string }[] = [
    { value: 'company', title: '会社を登録する', body: 'はじめて使う会社' },
    { value: 'join', title: '会社コードで参加する', body: '会社がもう使っている' },
];

export default function Register() {
    const { data, setData, post, transform, processing, errors, reset, clearErrors } = useForm({
        mode: 'company' as Mode,
        company_name: '',
        license_number: '',
        join_code: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });
    const isCompany = data.mode === 'company';

    const changeMode = (mode: Mode) => {
        // 選び直したら、前のエラーは消す（入れた名前やメールアドレスは残す）
        clearErrors();
        setData('mode', mode);
    };

    const submit: FormEventHandler<HTMLFormElement> = (e) => {
        e.preventDefault();
        const form = e.currentTarget;
        clearErrors();
        // 画面に出ている欄だけを送る
        transform(({ mode, company_name, license_number, join_code, ...person }) =>
            mode === 'company' ? { company_name, license_number, ...person } : { join_code, ...person },
        );
        post(route(isCompany ? 'register.company' : 'register.join'), {
            onFinish: () => reset('password', 'password_confirmation'),
            // エラーの出た、いちばん上の欄にキーボードの位置を移す。
            // このときはまだ画面にエラーが出ていないので、届いたエラーの名前（欄の id と同じ）で探す
            onError: (newErrors) => [...form.querySelectorAll('input')].find((input) => input.id in newErrors)?.focus(),
        });
    };

    return (
        <AuthLayout title="会員登録">
            <Head title="会員登録" />

            <form className="grid gap-5" onSubmit={submit}>
                <fieldset className="grid gap-2.5">
                    <legend className="mb-2 text-[15px] font-bold">どちらですか？</legend>
                    {modes.map((mode) => (
                        <label
                            key={mode.value}
                            className="border-input bg-card has-checked:border-primary has-checked:bg-sidebar-accent has-focus-visible:ring-ring flex cursor-pointer items-center gap-3 rounded-md border px-4 py-3 has-focus-visible:ring-[3px]"
                        >
                            <input
                                type="radio"
                                name="mode"
                                value={mode.value}
                                checked={data.mode === mode.value}
                                onChange={() => changeMode(mode.value)}
                                className="accent-primary size-5 outline-hidden"
                            />
                            <span>
                                <span className="block text-[15px] font-bold">{mode.title}</span>
                                <span className="text-muted-foreground block text-sm">{mode.body}</span>
                            </span>
                        </label>
                    ))}
                </fieldset>

                {isCompany ? (
                    <>
                        <FormField
                            id="company_name"
                            label="会社名"
                            required
                            maxLength={255}
                            autoComplete="organization"
                            value={data.company_name}
                            onChange={(e) => setData('company_name', e.target.value)}
                            error={errors.company_name}
                        />
                        <FormField
                            id="license_number"
                            label="宅建業の免許番号"
                            required
                            maxLength={50}
                            placeholder="大阪府知事(1)第12345号"
                            value={data.license_number}
                            onChange={(e) => setData('license_number', e.target.value)}
                            error={errors.license_number}
                        />
                    </>
                ) : (
                    <FormField
                        id="join_code"
                        label="会社コード"
                        required
                        maxLength={20}
                        autoComplete="off"
                        autoCapitalize="characters"
                        placeholder="K7P2-QX9M"
                        value={data.join_code}
                        onChange={(e) => setData('join_code', e.target.value)}
                        error={errors.join_code}
                    />
                )}

                <FormField
                    id="name"
                    label="あなたの名前"
                    required
                    maxLength={255}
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
                    maxLength={255}
                    autoComplete="email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                />
                <FormField
                    id="password"
                    label="パスワード（8文字以上）"
                    type="password"
                    required
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                />
                <FormField
                    id="password_confirmation"
                    label="パスワード（確認）"
                    type="password"
                    required
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(e) => setData('password_confirmation', e.target.value)}
                    error={errors.password_confirmation}
                />

                <SubmitButton processing={processing}>登録する</SubmitButton>
            </form>

            <p className="border-t pt-4 text-[15px]">
                アカウントをお持ちの方は{' '}
                <TextLink href={route('login')} className="inline-block py-2.5">
                    ログイン
                </TextLink>
            </p>
        </AuthLayout>
    );
}
