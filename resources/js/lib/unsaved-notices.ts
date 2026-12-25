interface UnsavedNotice {
    // 保存できなかった理由
    text: string;
    // ダイアログを閉じて開き直さないと、直せないときに、text のうしろに足す文
    whenStale?: string;
    // true なら、もうこのダイアログからは保存できない。「保存する」を出さず、閉じるだけにする
    isStale: boolean;
}

/**
 * 保存しなかったときに、サーバーが status で返す理由の一覧。キーは app/Exceptions と CaseStatusController にある。
 * ダイアログ（use-edit-dialog.ts）と、ページごと読みこみ直されたあとのトースト（toasts.ts）の両方で使う
 */
const unsavedNotices: Record<string, UnsavedNotice> = {
    'case-changed': {
        text: 'ほかの人が先に変えたので、保存していません。',
        whenStale: '閉じて今の内容を確かめてから、もう一度直してください。',
        isStale: true,
    },
    'note-not-saved': { text: '先に同じステータスに変わっていたので、理由は保存していません。', isStale: true },
    // 下の2つは、欄を今の値で入れ直すので、そのまま続けられる
    'viewing-date-changed': { text: 'ほかの人が内見日を変えています。今の内見日を確かめて、もう一度変えてください。', isStale: false },
    'takken-number-changed': { text: 'ほかの管理者が登録番号を変えています。今の番号を確かめて、もう一度変えてください。', isStale: false },
};

// props の status は、ほかの画面では別の意味でも使う。保存しなかった理由でなければ undefined
export const findUnsavedNotice = (status: unknown): UnsavedNotice | undefined => (typeof status === 'string' ? unsavedNotices[status] : undefined);
