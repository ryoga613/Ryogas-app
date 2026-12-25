import FormField from '@/components/app/form-field';

const referralSources = ['SUUMO', "HOME'S", '紹介', '来店', 'その他'];

interface BasicsFieldsProps {
    values: { nickname: string; referral_source: string };
    errors: { nickname?: string; referral_source?: string };
    onChange: (name: 'nickname' | 'referral_source', value: string) => void;
}

// 呼び名と紹介元。お客さんの登録と、基本情報の編集で使う
export default function BasicsFields({ values, errors, onChange }: BasicsFieldsProps) {
    return (
        <>
            <FormField
                id="nickname"
                label="呼び名（必須）"
                required
                maxLength={50}
                autoComplete="off"
                placeholder="田中さん"
                value={values.nickname}
                onChange={(e) => onChange('nickname', e.target.value)}
                error={errors.nickname}
            />
            {/* datalist：候補を出しつつ、自由にも書ける入力欄にする、ブラウザの部品 */}
            <FormField
                id="referral_source"
                label="紹介元"
                list="referral-sources"
                maxLength={50}
                autoComplete="off"
                placeholder="SUUMO"
                value={values.referral_source}
                onChange={(e) => onChange('referral_source', e.target.value)}
                error={errors.referral_source}
            />
            <datalist id="referral-sources">
                {referralSources.map((source) => (
                    <option key={source} value={source} />
                ))}
            </datalist>
        </>
    );
}
