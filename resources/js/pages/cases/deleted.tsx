import { Head } from '@inertiajs/react';

import ConfirmActionButton from '@/components/app/confirm-action-button';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';

interface DeletedCase {
    id: string;
    nickname: string;
    deleted_on: string;
    deleter_name: string | null;
    days_left: number;
}

// 削除したお客さんの一覧（画面モックの8章）。30日以内なら、ここから元に戻せる
export default function DeletedCases({ cases }: { cases: DeletedCase[] }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'ホーム', href: route('dashboard', undefined, false) },
                { title: '削除したお客さん', href: '' },
            ]}
        >
            <Head title="削除したお客さん" />

            <div className="w-full max-w-[960px] space-y-6 px-4 py-6">
                <div className="space-y-2">
                    <Heading title="削除したお客さん" />
                    <p className="text-[15px]">削除してから30日たつと、完全に消えます。</p>
                </div>

                {cases.length === 0 ? (
                    <p className="text-muted-foreground py-10 text-center text-[15px]">削除したお客さんはいません。</p>
                ) : (
                    <ul className="bg-card divide-y rounded-md border">
                        {cases.map((customerCase) => (
                            <li key={customerCase.id} className="flex items-center gap-4 p-4">
                                <div className="min-w-0 flex-1 text-[15px]">
                                    <p className="font-bold break-all">{customerCase.nickname}</p>
                                    <p className="break-all">
                                        {customerCase.deleted_on}に{customerCase.deleter_name && `${customerCase.deleter_name}が`}削除
                                    </p>
                                    {/* days_left は切り上げた日数。1 は「残り1日を切った」で、数分後のこともあるので、「あと1日」とは書かない */}
                                    <p className="text-muted-foreground">
                                        {customerCase.days_left > 1 ? `あと${customerCase.days_left}日で` : 'まもなく'}完全に消えます
                                    </p>
                                </div>
                                <ConfirmActionButton
                                    label="元に戻す"
                                    title={`${customerCase.nickname}を元に戻しますか？`}
                                    body="やること・希望条件・担当者なども、削除する前のまま戻ります。"
                                    url={route('cases.restore', customerCase.id)}
                                    method="post"
                                    variant="outline"
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
