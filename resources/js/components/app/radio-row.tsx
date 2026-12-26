import InputError from '@/components/input-error';

interface RadioRowProps {
    // 送るときの名前。エラーの文の id は「name-error」になる
    name: string;
    label: string;
    options: { value: string; label: string }[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}

// 2〜4個から1つを選ぶ、横ならびの選択肢。せまい画面では折り返す
export default function RadioRow({ name, label, options, value, onChange, error }: RadioRowProps) {
    return (
        <fieldset aria-describedby={error ? `${name}-error` : undefined}>
            <legend className="text-[15px] font-bold">{label}</legend>
            <div className="flex flex-wrap gap-x-5">
                {options.map((option) => (
                    <label key={option.value} className="flex min-h-11 cursor-pointer items-center gap-2 text-[15px]">
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            className="accent-primary focus-visible:ring-ring size-5 shrink-0 outline-hidden focus-visible:ring-[3px]"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            <InputError id={`${name}-error`} role="alert" message={error} />
        </fieldset>
    );
}
