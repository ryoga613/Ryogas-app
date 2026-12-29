// 案件詳細の画面に届くデータの形。作っているのは app/Support/CaseDetails.php

export interface CaseBasics {
    id: string;
    nickname: string;
    referral_source: string | null;
    memo: string | null;
    status: string;
    // 画面に出す形（12/12（日））
    viewing_date: string | null;
    // 画面を開いたときの内見日（2027-12-12）
    viewing_date_seen: string | null;
    // 「内見」に進めるときに、欄に入れておく日付。過ぎた日付なら null
    viewing_date_input: string | null;
    has_new_contact: boolean;
}

export interface CasePermissions {
    update: boolean;
    delete: boolean;
}

// 直すところごとの合い札。保存のときに送り返し、開いたあとにほかの人が変えていないかを確かめる
export interface CaseVersions {
    basics: string;
    wish: string;
    assignees: string;
}

export interface StatusOption {
    value: string;
    label: string;
}

export interface CaseAssignee {
    id: string;
    name: string;
    is_primary: boolean;
    // 停止などで、今は使えない人なら false
    is_usable: boolean;
}

export interface Wish {
    id: number;
    budget: number | null;
    area: string | null;
    layout: string | null;
    move_in_timing: string | null;
    must_haves: string | null;
    created_on: string;
    creator_name: string | null;
}

export interface StatusHistory {
    id: number;
    from: string | null;
    to: string;
    note: string | null;
    changed_at: string;
    changer_name: string | null;
}

export interface OpenTodo {
    id: string;
    title: string;
    due_on: string | null;
    urgency: 'overdue' | 'today' | null;
    // 期限の欄に入れる形（2027-12-12）
    due_date: string | null;
    // 手で足したものか。自動のやることは、期限だけを直せて、消せない
    is_manual: boolean;
    version: string;
}

export interface CompletedTodo {
    id: string;
    title: string;
    completed_on: string;
}

export interface CaseMessage {
    id: string;
    occurred_at: string;
    direction: string;
    channel: string;
    counterpart: string;
    body: string;
    creator_name: string | null;
    // 直すときに欄に入れる値。直せない記録（ほかの人のもの・自動のもの）なら null
    edit: MessageValues | null;
}

// type：useForm に渡すため（interface だと、型が合わない）
export type MessageValues = {
    counterpart: string;
    direction: string;
    channel: string;
    // 日時の欄に入れる形（2027-12-10T15:00）
    occurred_at: string;
    body: string;
};

// メモを書くときの選択肢
export type MessageOptions = Record<'counterpart' | 'direction' | 'channel', StatusOption[]>;

export interface CaseApplication {
    id: string;
    property_name: string;
    status: string;
    method: string;
    sent_on: string | null;
    result_on: string | null;
}

export interface CaseCostEstimate {
    id: string;
    property_name: string;
    type: string;
    total: number;
    move_in_on: string;
    sent_on: string | null;
}

// 「やることを追加」の欄の内容
export interface TodoDraft {
    title: string;
    due_date: string;
}
