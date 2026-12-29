// ホームの画面に届くデータの形。作っているのは app/Support/HomePage.php
import { type OpenTodo, type TodoDraft } from '@/types/case';

export type HomeScope = 'mine' | 'all';

export interface HomeCounts {
    overdue: number;
    due_today: number;
    new_contact: number;
}

export interface HomeMessage {
    id: string;
    occurred_at: string;
    // 相手（お客さん・管理会社・大家さん）
    counterpart: string;
    direction: string;
    // 長い文面は、頭だけ
    body: string;
}

export interface HomeCase {
    id: string;
    nickname: string;
    status: string;
    reasons: ('overdue' | 'new_contact' | 'due_today' | 'stale' | 'no_assignee')[];
    // 最後の対応からたった日数
    idle_days: number;
    // 一番急ぐやること。due_on は「12/13」、due_in は「2日すぎ」（期限がなければ、どちらも null）
    next_todo: { title: string; due_on: string | null; due_in: string | null; urgency: OpenTodo['urgency'] } | null;
    todos: OpenTodo[];
    messages: HomeMessage[];
}

// 一覧が空の理由
export type EmptyReason = 'no_cases' | 'no_match' | 'nothing_to_do';

// 「やることを追加」に打ちかけた内容。キーは案件の id
export type TodoDrafts = Map<string, TodoDraft>;
