import FormField from '@/components/app/form-field';
import TextareaField from '@/components/app/textarea-field';

const textFields = [
    { name: 'budget', label: '予算（円）', placeholder: '85,000' },
    { name: 'area', label: 'エリア', placeholder: '梅田周辺' },
    { name: 'layout', label: '間取り', placeholder: '1LDK' },
    { name: 'move_in_timing', label: '入居したい時期', placeholder: '2〜3か月以内' },
] as const;

type WishFieldName = (typeof textFields)[number]['name'] | 'must_haves';

interface WishFieldsProps {
    values: Record<WishFieldName, string>;
    errors: Partial<Record<WishFieldName, string>>;
    onChange: (name: WishFieldName, value: string) => void;
}

// 希望条件の5つの欄。お客さんの登録と、希望条件の変更で使う
export default function WishFields({ values, errors, onChange }: WishFieldsProps) {
    return (
        <>
            <div className="grid gap-5 sm:grid-cols-2">
                {textFields.map(({ name, label, placeholder }) => (
                    <FormField
                        key={name}
                        id={name}
                        label={label}
                        // 予算は、スマホで数字のキーボードを出す。「85,000」とも打てるので、文字数は決めない
                        inputMode={name === 'budget' ? 'numeric' : undefined}
                        maxLength={name === 'budget' ? undefined : 255}
                        autoComplete="off"
                        placeholder={placeholder}
                        value={values[name]}
                        onChange={(e) => onChange(name, e.target.value)}
                        error={errors[name]}
                    />
                ))}
            </div>
            <TextareaField
                id="must_haves"
                label="ゆずれない条件"
                maxLength={2000}
                placeholder="2階以上、バストイレ別"
                value={values.must_haves}
                onChange={(e) => onChange('must_haves', e.target.value)}
                error={errors.must_haves}
            />
        </>
    );
}
