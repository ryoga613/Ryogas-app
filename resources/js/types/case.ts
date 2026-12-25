// 案件詳細の画面に届くデータの形。作っているのは app/Support/CaseDetails.php

export interface CaseBasics {
    id: string;
    nickname: string;
    referral_source: string | null;
    memo: string | null;
    status: string;
    viewing_date: string | null;
    has_new_contact: boolean;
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
}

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
