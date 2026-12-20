<?php

/*
 * 自動で作るやることの決まり（文言と期限の日数）。
 * 全社共通で、会社ごとには変えない。日付は作ったときに todos.due_date に入れ、ずれたら1件ずつ直す。
 * 自動のやることの文言は、ここにだけ書く。
 *
 * 'キー（どの場面か）' => [
 *     'auto_key' => todos.auto_key に入る種類（Enum TodoKey の値）,
 *     'titles'   => 作るやることの文言（1つの場面で2件作ることもある）,
 *     'days'     => 期限まで何日（unit が months なら何か月）,
 *     'unit'     => 'days' か 'months',
 *     'from'     => 'today'（今日から数える）か 'viewing_date'（内見日から数える）,
 * ]
 */
return [
    'hearing' => [
        'auto_key' => 'hearing',
        'titles' => ['希望条件を聞く'],
        'days' => 1, 'unit' => 'days', 'from' => 'today',
    ],
    'proposal' => [
        'auto_key' => 'proposal',
        'titles' => ['物件を提案して初期費用の概算を送る'],
        'days' => 2, 'unit' => 'days', 'from' => 'today',
    ],
    'viewing_schedule' => [
        'auto_key' => 'viewing_schedule',
        'titles' => ['内見の日程を決める'],
        'days' => 1, 'unit' => 'days', 'from' => 'today',
    ],
    'viewing_followup' => [
        'auto_key' => 'viewing_followup',
        'titles' => ['内見の感想を聞く'],
        'days' => 1, 'unit' => 'days', 'from' => 'viewing_date',
    ],
    // 申込みフォームの URL を送る（管理会社がメール・FAX で受け付けるとき）
    'apply_form_email_fax' => [
        'auto_key' => 'apply_form',
        'titles' => ['申込みフォームのURLを送る'],
        'days' => 0, 'unit' => 'days', 'from' => 'today',
    ],
    // 管理会社の申込み URL を送る（管理会社が Web で受け付けるとき）
    'apply_form_web' => [
        'auto_key' => 'apply_form',
        'titles' => ['管理会社の申込みURLを送る'],
        'days' => 0, 'unit' => 'days', 'from' => 'today',
    ],
    'form_submitted' => [
        'auto_key' => 'form_submitted',
        'titles' => ['申込み内容を確認して管理会社に送る'],
        'days' => 0, 'unit' => 'days', 'from' => 'today',
    ],
    'screening' => [
        'auto_key' => 'screening',
        'titles' => ['審査結果を確認する'],
        'days' => 3, 'unit' => 'days', 'from' => 'today',
    ],
    'contract' => [
        'auto_key' => 'contract',
        'titles' => ['初期費用を確定して送る', '重要事項説明の日程を決める'],
        'days' => 1, 'unit' => 'days', 'from' => 'today',
    ],
    'rejected' => [
        'auto_key' => 'rejected',
        'titles' => ['別の物件を提案する'],
        'days' => 1, 'unit' => 'days', 'from' => 'today',
    ],
    'moved_in' => [
        'auto_key' => 'moved_in',
        'titles' => ['入居後の様子を聞く'],
        'days' => 1, 'unit' => 'months', 'from' => 'today',
    ],
];
