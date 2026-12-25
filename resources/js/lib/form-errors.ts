// 「assignee_ids.0」のような、何番目かのついたエラーの名前から、欄の名前だけを取り出す
export const fieldNameOf = (errorKey: string) => errorKey.split('.')[0];

// エラーの出た、いちばん上の欄にキーボードの位置を移す
export function focusFirstError(form: HTMLFormElement, errors: Record<string, unknown>): void {
    const names = Object.keys(errors).map(fieldNameOf);

    [...form.querySelectorAll<HTMLElement & { name: string }>('input:enabled, textarea')]
        .find((field) => names.includes(field.name || field.id))
        ?.focus();
}
