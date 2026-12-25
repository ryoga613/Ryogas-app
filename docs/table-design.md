# テーブル設計

不動産仲介業務支援アプリ。2026-12-17 版。画面と動きは「機能設計」、作る順番は「実装手順」を見る。

## 1. テーブル一覧

v1.0 で作るテーブルは 21（自動のやることの期限の日数を会社ごとに持つ todo\_deadline\_rules は、Task 5 でやめた）。重説（D）の画面は v1.25 だが、テーブルは最初にまとめて作る。Laravel に最初からある password\_reset\_tokens・sessions・jobs・cache などは省く。

| グループ | テーブル | 1行の単位 | 役割 |
| --- | --- | --- | --- |
| 会社と社員 | companies | 仲介会社1社 | アプリを使う会社と状態 |
| 会社と社員 | users | 社員1人（開発者も） | 社員と権限・状態・宅建士の登録番号 |
| 会社と社員 | blocked\_emails | 止めたメールアドレス1つ | 「知らない人」と報告されたメールアドレス |
| 案件 | customer\_cases | お客さん1人 | お客さんの今の状態 |
| 案件 | customer\_wishes | 希望条件を決めた・変えた1回 | 希望条件とその変化 |
| 案件 | case\_assignees | 担当者1人 | 案件と担当者のつながり |
| 案件 | case\_status\_histories | ステータス変更1回 | ステータスを変えた記録 |
| 案件 | todos | やること1つ | やることと期限 |
| 案件 | messages | 連絡1回 | お客さん・管理会社・大家さんとの連絡 |
| 案件 | applications | 申込み1回 | 申込みの状態とフォームの入力内容 |
| A 会社のルール | company\_settings | 会社1社 | 計算ルール、URL の期限、重説のひな形 |
| A 会社のルール | guarantee\_companies | 保証会社1社 | 保証料の計算方法 |
| A 会社のルール | fixed\_fees | 費用1項目 | 火災保険・鍵交換などの決まった費用 |
| B 物件 | management\_companies | 管理会社1社 | 申込みの送り先と受け付け方 |
| B 物件 | properties | 部屋1つ | 家賃・敷金・礼金など |
| C 計算の結果 | cost\_estimates | 見積もり1回 | 誰に・どの物件で・合計いくら |
| C 計算の結果 | cost\_estimate\_items | 費用1項目 | 見積もりの明細 |
| D 重説（v1.25） | disclosure\_templates | ひな形1つ | 重説の書式と項目の一覧 |
| D 重説（v1.25） | property\_disclosures | 部屋1つ | 物件で決まる重説の項目 |
| D 重説（v1.25） | disclosure\_documents | 作った重説1通 | 下書き・確定と、そのときの中身 |
| 記録 | audit\_logs | 操作1回 | だれが何を見た・変えたか |

### 共通のルール

- 会社のデータには必ず company\_id を付け、BelongsToCompany トレイト（グローバルスコープ）でログイン中の人の会社に絞る。作るときは company\_id を自動で入れる
- URL や画面に番号が出るテーブルの id は ULID（26文字の、当てにくい番号。companies・users・blocked\_emails・customer\_cases・todos・messages・applications・guarantee\_companies・fixed\_fees・management\_companies・properties・cost\_estimates・disclosure\_documents の13個）。連番だと、番号を変えて試したり、件数を読んだりできるため。モデルに `HasUlids` をつけ、マイグレーションは `$table->ulid('id')->primary()`、指す側は `foreignUlid()` にする
- ほかのテーブル（案件や見積もりの中だけで使うもの・会社の設定・ひな形・操作ログ）は、番号を外に出さないので連番の bigint（ひな形だけは、会社設定で選ぶときに番号を出す。全社共通なので見えても困らない）
- ULID は当てにくくするだけで、守りではない。知られても開けないように、会社ごとの絞り込みと Policy は必ずつける
- お金は円の整数（integer）。float は使わない
- 過去の記録に使われるもの（保証会社・固定費用・管理会社）は消さずに is\_active で止める
- 状態や種類は string で持ち、PHP の Enum（app/Enums）にする
- 日付は Asia/Tokyo
- 外部キーの消え方は各表の「消えたとき」に書く

### 言葉の区別

companies はこのアプリを使う仲介会社。物件を管理していて申込みを送る先の会社は「管理会社」と呼び、management\_companies に入れる。

### つながり

```
companies ─┬─ users ─────────────── case_assignees ── customer_cases
           ├─ company_settings (1対1)                    │
           │                                              ├─ customer_wishes
           ├─ guarantee_companies                         ├─ case_status_histories
           ├─ fixed_fees                                  ├─ todos
           ├─ management_companies ── properties ─┐       ├─ messages
           │                              │       ├────── applications ── disclosure_documents (v1.25)
           │                              │       └────── cost_estimates ── cost_estimate_items
           │                              └─ property_disclosures (v1.25)
           └─ audit_logs
blocked_emails（会社に属さない） disclosure_templates（全社共通）
```

## 2. 会社と社員

### companies

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| name | string |  | 会社名 | A不動産株式会社 |
| license\_number | string |  | 宅建業の免許番号。会社の登録のときに必ず入れる（50文字まで。書き方は決めない）。更新で番号が変わるので、会社設定で直せる | 大阪府知事(1)第12345号 |
| address | string | 可 | 住所 | 大阪市北区… |
| phone | string | 可 | 電話番号 | 06-0000-0000 |
| join\_code | string(9)・ユニーク |  | 社員が参加するときの会社コード。会社を登録したときに作る。管理者が作り直せる | K7P2-QX9M |
| status | string（Enum CompanyStatus） |  | pending＝承認待ち／active＝利用中／suspended＝停止 | active |
| approved\_at | timestamp | 可 | 開発者が承認した日時 |  |
| created\_at / updated\_at | timestamp |  |  |  |

会社コード：文字は `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`（0・O・1・I を除く）から4文字-4文字。作るときに重なったら作り直す。

### users

Laravel の users に足す。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| name・email（ユニーク）・email\_verified\_at・password・remember\_token |  |  | Laravel にあるもの。name は表示名 | 渡辺 |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies | 可 | どの会社の社員か。開発者は null | 01jfq8z3k7… |
| role | string（Enum UserRole） | 可 | admin＝管理者／sales＝営業。開発者は null | sales |
| status | string（Enum UserStatus） |  | pending＝承認待ち／active＝利用中／rejected＝却下／reported＝報告された／suspended＝停止 | active |
| is\_developer | boolean |  | 開発者か。初期値 false。画面からは変えられない（コマンドで作る） | false |
| takken\_number | string | 可 | 宅建士の登録番号（v1.25 で使う） | 大阪 第012345号 |
| approved\_at | timestamp | 可 | 管理者が承認した日時（会社の最初の管理者は会社の承認と同時） |  |
| reported\_at | timestamp | 可 | 知らない人として報告された日時 |  |
| reported\_by | FK users | 可 | 報告した管理者 |  |
| created\_at / updated\_at | timestamp |  |  |  |

- ログインして使えるのは status が active で、会社が active の人（開発者は会社なしで active）
- 辞めた人は消さずに suspended にする。履歴などに名前が残る
- 例外は「報告された」人で、開発者がメールアドレスの止めを解除したときに消す（承認前の人なので、履歴などはない）
- 消えたとき：会社を消すことはない（停止だけ）

### blocked\_emails

会社に属さないので company\_id は付けない。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| email | string・ユニーク |  | 止めたメールアドレス（小文字にして保存） | <someone@example.com> |
| reported\_company\_id | FK companies | 可 | 報告した会社 | 01jfq8z3k7… |
| reported\_by | FK users | 可 | 報告した管理者 | 渡辺 |
| created\_at / updated\_at | timestamp |  | 報告された日時 |  |

会員登録（会社の登録・会社コードで参加）のとき、メールアドレスを小文字にして照らし合わせ、あれば「このメールアドレスは登録できません」で止める。開発者が「解除」すると行を消す。同じメールアドレスの「報告された」人の users の行も消す（残すと、登録し直せないため）。

## 3. 案件まわり

### customer\_cases

お客さん1人に1行。モデル名は CustomerCase（Case は PHP の予約語）。SoftDeletes を使う。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社のお客さんか | 01jfq8z3k7… |
| nickname | string(50) |  | 呼び名（暗号化しない。検索に使う） | 田中さん |
| referral\_source | string | 可 | 紹介元 | SUUMO |
| memo | text | 可 | メモ |  |
| status | string（Enum CaseStatus） |  | 今の段階 | proposal |
| viewing\_date | date | 可 | 内見日 | 2026-12-20 |
| has\_new\_contact | boolean |  | 「連絡あり」。初期値 false | true |
| last\_action\_at | datetime |  | 最後に対応した日時（急ぎ順に使う） | 2026-12-15 14:00 |
| deleted\_at | timestamp | 可 | 削除した日時 |  |
| deleted\_by | FK users | 可 | 削除した人 |  |
| created\_at / updated\_at | timestamp |  |  |  |

- status の値：hearing（条件ヒアリング）・proposal（物件提案）・viewing（内見）・applying（申込み）・screening（審査）・contract（契約）・moved\_in（入居済み）
- インデックス：(company\_id, status)、(company\_id, nickname)
- 消えたとき：完全削除で、customer\_wishes・case\_assignees・case\_status\_histories・todos・messages・applications・cost\_estimates（と明細）もいっしょに消える（cascade）

### customer\_wishes

希望条件を決めた・変えたごとに1行足す。一番新しい行が今の条件。updated\_at は持たない。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| customer\_case\_id | FK customer\_cases（cascade） |  | どのお客さんか | 田中さん |
| budget | unsigned integer | 可 | 予算（円） | 85000 |
| area | string | 可 | 希望エリア | 梅田周辺 |
| layout | string | 可 | 希望の間取り | 1LDK |
| move\_in\_timing | string | 可 | 入居したい時期 | 2〜3か月以内 |
| must\_haves | text | 可 | ゆずれない条件 | 2階以上、バストイレ別 |
| source | string（Enum WishSource） |  | manual＝担当者が入力／form＝お客さんのフォーム（v2） | manual |
| created\_by | FK users（null にする） | 可 | 入力した人 | 渡辺 |
| created\_at | timestamp |  | この条件になった日時 |  |

条件がまだないときに、全部の項目が空なら、行を作らない。前の条件を全部消したときは、空の行を足す（「今は条件なし」とわかるように）。

### case\_assignees

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| customer\_case\_id | FK customer\_cases（cascade） |  | どのお客さんか | 田中さん |
| user\_id | FK users |  | 担当者（同じ会社の active な社員だけ） | 渡辺 |
| is\_primary | boolean |  | 主担当か（案件ごとに1人だけ true） | true |
| created\_at / updated\_at | timestamp |  |  |  |

(customer\_case\_id, user\_id) をユニークにする。主担当が1人だけなのは保存する Action で守る。

### case\_status\_histories

変えるたびに1行足す。上書きも削除もしない。updated\_at は持たない。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| customer\_case\_id | FK customer\_cases（cascade） |  | どのお客さんか | 田中さん |
| from\_status | string | 可 | 変える前（登録のときは null） | screening |
| to\_status | string |  | 変えた後 | proposal |
| changed\_by | FK users（null にする） | 可 | 変えた人（フォーム送信など自動のときは null） | 渡辺 |
| note | string | 可 | 理由 | 審査NG |
| created\_at | timestamp |  | 変えた日時 |  |

### todos

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社か（案件から自動で入れる） | 01jfq8z3k7… |
| customer\_case\_id | FK customer\_cases（cascade） |  | どのお客さんのやることか | 田中さん |
| title | string(100) |  | やることの中身 | 審査結果を確認する |
| due\_date | date | 可 | 期限（なければ null） | 2026-12-14 |
| completed\_at | timestamp | 可 | 完了した日時（未完了は null） |  |
| source | string（Enum TodoSource） |  | manual＝手で追加／auto＝ステータス変更などで自動／form＝申込みフォームの送信で自動／ai＝AI の候補（v1.5） | auto |
| auto\_key | string（Enum TodoKey） | 可 | 自動のときの種類（下の表） | screening |
| message\_id | FK messages（null にする） | 可 | AI が連絡から作ったときの元の連絡（v1.5） |  |
| created\_by | FK users（null にする） | 可 | 作った人（自動は null） |  |
| created\_at / updated\_at | timestamp |  |  |  |

インデックス：(customer\_case\_id, completed\_at, due\_date)。

### 自動のやることの期限

ステータスが変わったときなどに、自動でやることを作る。期限の日数は全社共通で、config/status\_todos.php に固定で書く（会社ごとには変えない）。作ったときに計算した日付を due\_date に入れ、予定がずれたら営業がやること1件ずつの期限を直す。日数をあとで変えても、もう作ったやることの期限は変わらない。

| auto\_key | 入るやること | 期限の数え方 | 日数 |
| --- | --- | --- | --- |
| hearing | 希望条件を聞く | 今日 ＋ days 日 | 1 |
| proposal | 物件を提案して初期費用の概算を送る | 今日 ＋ days 日 | 2 |
| viewing\_schedule | 内見の日程を決める | 今日 ＋ days 日 | 1 |
| viewing\_followup | 内見の感想を聞く | 内見日 ＋ days 日 | 1 |
| apply\_form | 申込みフォームの URL を送る（メール・FAX）／管理会社の申込み URL を送る（Web） | 今日 ＋ days 日 | 0 |
| form\_submitted | 申込み内容を確認して管理会社に送る | 今日 ＋ days 日 | 0 |
| screening | 審査結果を確認する | 今日 ＋ days 日 | 3 |
| contract | 初期費用を確定して送る／重要事項説明の日程を決める（2件） | 今日 ＋ days 日 | 1 |
| rejected | 別の物件を提案する | 今日 ＋ days 日 | 1 |
| moved\_in | 入居後の様子を聞く | 今日 ＋ days か月 | 1 |

### messages

連絡1回に1行。経路がちがっても同じテーブル。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社か | 01jfq8z3k7… |
| customer\_case\_id | FK customer\_cases（cascade） | 可 | どのお客さんか。v1.0 では必ず入れる。v2 でだれかわからない連絡は null | 田中さん |
| channel | string（Enum MessageChannel） |  | line＝個人 LINE／phone／email／form＝申込みフォーム／memo／app＝アプリから送った。v2 で line\_official・instagram を足す | line |
| direction | string（Enum MessageDirection） |  | in＝受信／out＝送信／note＝メモ | in |
| counterpart | string（Enum Counterpart） |  | customer＝お客さん／management\_company＝管理会社／landlord＝大家さん | customer |
| body | text |  | 内容 | 審査どうなりましたか？ |
| is\_auto | boolean |  | アプリが自動で記録したか（自動は直せない） | false |
| occurred\_at | datetime |  | 連絡があった日時（記録した日時と別。初期値は今） | 2026-12-15 18:20 |
| created\_by | FK users（null にする） | 可 | 記録した人（自動は null） | 渡辺 |
| external\_id | string・ユニーク | 可 | v2 用。公式 LINE などのメッセージ ID |  |
| created\_at / updated\_at | timestamp |  |  |  |

いつ、どんな行ができるか：

| きっかけ | channel | direction | counterpart | body | is\_auto |
| --- | --- | --- | --- | --- | --- |
| 「連絡あり」 | line | in | customer | 貼った文面、空なら「連絡あり」 | false |
| 「返信した」 | line | out | customer | 返信した | false |
| ＋メモを追加 | 選んだもの | 選んだもの | 選んだもの | 入れた内容 | false |
| 初期費用の文面を送った | app | out | customer | 初期費用（概算／確定）を送りました：合計 457,332円 | true |
| 定型文をコピーした | app | out | management\_company か landlord | 定型文の本文 | true |
| 申込みフォームが送信された | form | in | customer | 申込みフォームが送信されました | true |
| 審査OK／NG | app | in | management\_company | 審査OK でした／審査NG でした | true |

### applications

申込み1回に1行。お客さん1人に何行あってもいい。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社か | 01jfq8z3k7… |
| customer\_case\_id | FK customer\_cases（cascade） |  | だれの申込みか | 田中さん |
| property\_id | FK properties（restrict） |  | どの物件か。申込みがある物件は消せない | 〇〇マンション 302 |
| method | string（Enum ApplyMethod） |  | web／email／fax。作った時点の管理会社の受け付け方を写す | email |
| status | string（Enum ApplicationStatus） |  | preparing＝準備中／awaiting\_form＝入力待ち／form\_submitted＝入力済み／sent＝送付済み／approved＝審査OK／rejected＝審査NG／canceled＝取り消し | sent |
| form\_token | string(40)・ユニーク | 可 | フォーム URL の鍵（メール・FAX のときだけ）。出し直すと新しくする |  |
| form\_expires\_at | datetime | 可 | URL の期限（出した日時 ＋ company\_settings.form\_link\_expire\_days） | 2026-12-16 23:59 |
| answers | text（encrypted:array） | 可 | お客さんが入力した内容。下の形 |  |
| form\_submitted\_at | timestamp | 可 | フォームが送信された日時 |  |
| sent\_at | timestamp | 可 | 管理会社に送った（Web 申込み済み）日時 |  |
| result\_at | timestamp | 可 | 審査結果を記録した日時 |  |
| memo | text | 可 | メモ | 収入証明を追加で提出 |
| created\_by | FK users（null にする） | 可 | 作った担当者 | 渡辺 |
| created\_at / updated\_at | timestamp |  |  |  |

answers の形（キーは固定。値はすべて文字列、空は null）：

```
{
  "name": "田中 一郎", "name_kana": "タナカ イチロウ", "birth_date": "1995-04-01",
  "address": "大阪市…", "phone": "090-0000-0000", "email": "tanaka@example.com",
  "employer": { "name": "〇〇株式会社", "address": "…", "phone": "…", "years": "3", "annual_income": "4200000" },
  "cohabitants": [ { "name": "…", "relation": "妻", "birth_date": "…" } ],
  "emergency_contact": { "name": "田中 花子", "relation": "母", "phone": "…", "address": "…" }
}
```

- フォームが使えるのは、status が awaiting\_form で、form\_expires\_at が今より後のときだけ
- インデックス：(customer\_case\_id, status)

## 4. A 会社のルール

### company\_settings

会社ごとに1行。会社を登録したときに初期値で作る。

| カラム | 型 | null | 説明 | 初期値 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  |  |
| company\_id | FK companies・ユニーク |  | どの会社の設定か |  |
| brokerage\_fee\_months | decimal(3,2) |  | 仲介手数料は家賃の何か月分か（0〜2） | 1.00 |
| tax\_rate | decimal(4,2) |  | 消費税率（%） | 10.00 |
| proration\_method | string（Enum ProrationMethod） |  | days\_in\_month＝その月の日数で割る／fixed\_30＝30で割る | days\_in\_month |
| prorate\_common\_fee | boolean |  | 共益費も日割りするか | true |
| rounding | string（Enum Rounding） |  | floor＝切り捨て／round＝四捨五入／ceil＝切り上げ | floor |
| next\_next\_month\_from\_day | tinyint | 可 | この日以降の入居なら翌々月分も取る（null＝取らない） | null |
| form\_link\_expire\_days | smallint |  | 申込み URL の期限（1〜30日） | 7 |
| disclosure\_template\_id | FK disclosure\_templates | 可 | 使う重説のひな形（v1.25） | 1 |
| created\_at / updated\_at | timestamp |  |  |  |

### guarantee\_companies

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社の一覧か | 01jfq8z3k7… |
| name | string |  | 保証会社の名前 | 〇〇保証 |
| initial\_rate | decimal(5,2) | 可 | 初回保証料の率（%） | 50.00 |
| base | string（Enum GuaranteeBase） |  | rent＝家賃／rent\_and\_common\_fee＝家賃＋共益費 | rent\_and\_common\_fee |
| min\_amount | unsigned integer | 可 | 最低金額（円） | 20000 |
| fixed\_amount | unsigned integer | 可 | 定額のとき（円） |  |
| is\_default | boolean |  | 計算画面で最初に選んでおくか（会社で1つだけ） | true |
| is\_active | boolean |  | 今も使っているか | true |
| created\_at / updated\_at | timestamp |  |  |  |

(company\_id, name) をユニークにする（同じ会社に同じ名前の保証会社を2つ作れない）。initial\_rate と fixed\_amount はどちらか一方だけ入れる（FormRequest でチェック）。

### fixed\_fees

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社の一覧か | 01jfq8z3k7… |
| code | string | 可 | 項目の種類（プログラム用） | fire\_insurance |
| name | string |  | 項目名 | 火災保険（2年） |
| amount | unsigned integer |  | 金額（円） | 20000 |
| default\_on | boolean |  | 最初からチェックしておくか | true |
| is\_active | boolean |  | 今も使っているか | true |
| sort\_order | unsigned smallint |  | 表示の順番 | 1 |
| created\_at / updated\_at | timestamp |  |  |  |

## 5. B 物件

### management\_companies

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの仲介会社が登録したか | 01jfq8z3k7… |
| name | string |  | 管理会社の名前 | 〇〇管理 |
| apply\_method | string（Enum ApplyMethod） |  | web／email／fax | email |
| apply\_url | string | 可 | Web 申込みの URL（web なら必須） | https://… |
| email | string | 可 | 申込みの送り先メール（email なら必須） |  |
| fax | string | 可 | 申込みの送り先 FAX（fax なら必須） |  |
| phone | string | 可 | 電話番号 | 06-0000-0000 |
| memo | text | 可 | 担当者名や決まりごと | 申込みは物件ごとに1件ずつ |
| is\_active | boolean |  | 今も使っているか | true |
| created\_at / updated\_at | timestamp |  |  |  |

### properties

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの仲介会社が登録したか | 01jfq8z3k7… |
| management\_company\_id | FK management\_companies（null にする） | 可 | 管理会社 | 〇〇管理 |
| name | string |  | 物件名 | 〇〇マンション |
| room\_number | string | 可 | 部屋番号 | 302 |
| address | string | 可 | 住所 | 大阪市北区… |
| layout | string | 可 | 間取り | 1LDK |
| area\_sqm | decimal(6,2) | 可 | 面積（㎡） | 32.50 |
| rent | unsigned integer |  | 家賃（円） | 80000 |
| common\_fee | unsigned integer |  | 共益費（円）。初期値 0 | 5000 |
| deposit | unsigned integer |  | 敷金（円）。初期値 0。画面で「か月」を選んだら家賃×か月で保存 | 80000 |
| key\_money | unsigned integer |  | 礼金（円）。同じ | 80000 |
| available\_from | date | 可 | 入居可能日 | 2027-04-01 |
| equipment | text | 可 | 設備 | エアコン、オートロック |
| memo | text | 可 | メモ |  |
| created\_at / updated\_at | timestamp |  |  |  |

インデックス：(company\_id, name)。保証会社は物件にひもづけず、計算のときに選ぶ。

## 6. C 計算の結果

「保存」を押すと cost\_estimates に1行、明細の数だけ cost\_estimate\_items に行が入る。そのときの金額を残すので、あとで物件やルールが変わっても変わらない。

### cost\_estimates

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社か | 01jfq8z3k7… |
| customer\_case\_id | FK customer\_cases（cascade） |  | どのお客さんか | 田中さん |
| property\_id | FK properties（null にする） | 可 | どの物件か | 〇〇マンション 302 |
| property\_name | string |  | 計算したときの物件名と部屋番号 | 〇〇マンション 302 |
| move\_in\_date | date |  | 入居日 | 2027-04-15 |
| type | string（Enum EstimateType） |  | estimate＝概算／final＝確定 | estimate |
| guarantee\_company\_id | FK guarantee\_companies（null にする） | 可 | 選んだ保証会社 | 〇〇保証 |
| total | unsigned integer |  | 合計（円）＝明細の合計 | 457332 |
| created\_by | FK users（null にする） | 可 | 計算した人 | 渡辺 |
| sent\_at | timestamp | 可 | お客さんに送った日時 |  |
| created\_at / updated\_at | timestamp |  |  |  |

### cost\_estimate\_items

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| cost\_estimate\_id | FK cost\_estimates（cascade） |  | どの見積もりの明細か | 01jfq8z3k7… |
| code | string | 可 | 項目の種類（手で足した項目は null） | prorated\_rent |
| name | string |  | 項目名 | 日割り家賃（4/15〜4/30） |
| amount | integer |  | 金額（円。値引きはマイナス） | 42666 |
| calc\_note | string | 可 | 計算のメモ | 80,000 × 16/30 |
| is\_manual | boolean |  | 手で直した・足したか | false |
| sort\_order | unsigned smallint |  | 表示の順番 | 1 |
| created\_at / updated\_at | timestamp |  |  |  |

code の値と順番：prorated\_rent（日割り家賃）・prorated\_common\_fee（日割り共益費）・next\_rent（翌月分家賃）・next\_common\_fee（翌月分共益費）・next\_next\_rent（翌々月分家賃）・next\_next\_common\_fee（翌々月分共益費）・deposit（敷金）・key\_money（礼金）・brokerage\_fee（仲介手数料）・guarantee\_fee（保証料）・fixed\_fees.code（固定費用）。金額が0円の行は作らない（手で足した行は除く）。

## 7. D 重説（v1.25 で使う）

### disclosure\_templates

全社共通なので company\_id は付けない。v1.0 のシーダーで1行入れる。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| name | string |  | ひな形の名前 | 標準の賃貸重説 |
| view\_name | string |  | PDF を作るビュー | disclosures.standard |
| fields | json |  | 入れる項目の一覧（key・label・from） | \[{"key":"rent","label":"賃料","from":"property.rent"}\] |
| is\_active | boolean |  | 選べるか | true |
| created\_at / updated\_at | timestamp |  |  |  |

### property\_disclosures

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| company\_id | FK companies |  | どの会社か | 01jfq8z3k7… |
| property\_id | FK properties（cascade）・ユニーク |  | どの部屋か（1部屋1行） | 〇〇マンション 302 |
| items | json |  | 重説の項目（建物・法令・設備・災害・契約・管理） | {"structure":"RC造"} |
| updated\_by | FK users（null にする） | 可 | 最後に直した人 |  |
| created\_at / updated\_at | timestamp |  |  |  |

### disclosure\_documents

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | ulid |  | 26文字の番号。保存するときに自動で作る | 01jfq8z3k7… |
| company\_id | FK companies |  | どの会社か | 01jfq8z3k7… |
| application\_id | FK applications（cascade） |  | どの申込みの重説か |  |
| disclosure\_template\_id | FK disclosure\_templates |  | どのひな形か |  |
| status | string（Enum DisclosureStatus） |  | draft＝下書き／final＝確定 | draft |
| content | text（encrypted:array） |  | 流し込んだ値の写し |  |
| takken\_user\_id | FK users（null にする） | 可 | 説明する宅建士 |  |
| finalized\_at | timestamp | 可 | 確定にした日時 |  |
| created\_by | FK users（null にする） | 可 | 作った人 |  |
| approved\_by / approved\_at | FK users／timestamp | 可 | アプリ内の承認（v2） |  |
| created\_at / updated\_at | timestamp |  |  |  |

## 8. 記録

### audit\_logs

上書きも削除もしない。updated\_at は持たない。案件を完全削除しても残す（subject\_id だけが残る）。

| カラム | 型 | null | 説明 | 例 |
| --- | --- | --- | --- | --- |
| id | bigint |  |  | 1 |
| company\_id | FK companies | 可 | どの会社の操作か（開発者が会社を承認したときなどは、その会社） | 01jfq8z3k7… |
| user\_id | FK users（null にする） | 可 | だれが（フォーム送信は null） | 渡辺 |
| action | string |  | 何をしたか（下の表） | case.viewed |
| subject\_type | string |  | 対象の種類 | customer\_case |
| subject\_id | ulid |  | 対象の ID | 01jfq8z3k7… |
| ip\_address | string(45) | 可 | IP アドレス |  |
| created\_at | timestamp |  | 日時 |  |

action の値：case.viewed・case.created・case.updated・case.status\_changed・case.deleted・case.restored・case.purged・application.created・application.viewed・application.pdf\_exported・application.form\_submitted・application.status\_changed・company.approved・company.suspended・company.resumed・blocked\_email.unblocked・member.approved・member.reported・member.suspended・member.deleted。

インデックス：(company\_id, created\_at)、(subject\_type, subject\_id)。

## 9. Enum の一覧

| Enum | 値（表示名） |
| --- | --- |
| CompanyStatus | pending（承認待ち）・active（利用中）・suspended（停止） |
| UserRole | admin（管理者）・sales（営業） |
| UserStatus | pending（承認待ち）・active（利用中）・rejected（却下）・reported（報告済み）・suspended（停止） |
| CaseStatus | hearing（条件ヒアリング）・proposal（物件提案）・viewing（内見）・applying（申込み）・screening（審査）・contract（契約）・moved\_in（入居済み） |
| WishSource | manual（担当者が入力）・form（お客さんのフォーム） |
| TodoSource | manual（手で追加）・auto（自動）・form（申込みフォーム）・ai（AI の候補） |
| TodoKey | hearing（希望条件を聞く）・proposal（物件を提案して初期費用の概算を送る）・viewing\_schedule（内見の日程を決める）・viewing\_followup（内見の感想を聞く）・apply\_form（申込みフォームの URL を送る）・form\_submitted（申込み内容を確認して管理会社に送る）・screening（審査結果を確認する）・contract（初期費用の確定と重要事項説明の日程）・rejected（別の物件を提案する）・moved\_in（入居後の様子を聞く）。todos.auto\_key に使う。やることの文言の全文と期限の日数は config/status\_todos.php に持つ |
| MessageChannel | line（LINE）・phone（電話）・email（メール）・form（申込みフォーム）・memo（メモ）・app（アプリ） |
| MessageDirection | in（受信）・out（送信）・note（メモ） |
| Counterpart | customer（お客さん）・management\_company（管理会社）・landlord（大家さん） |
| ApplyMethod | web（Web）・email（メール）・fax（FAX） |
| ApplicationStatus | preparing（準備中）・awaiting\_form（入力待ち）・form\_submitted（入力済み）・sent（送付済み）・approved（審査OK）・rejected（審査NG）・canceled（取り消し） |
| ProrationMethod | days\_in\_month（その月の日数）・fixed\_30（30日） |
| Rounding | floor（切り捨て）・round（四捨五入）・ceil（切り上げ） |
| GuaranteeBase | rent（家賃）・rent\_and\_common\_fee（家賃＋共益費） |
| EstimateType | estimate（概算）・final（確定） |
| DisclosureStatus | draft（下書き）・final（確定） |

各 Enum に `label(): string`（表示名）を持たせ、画面へは値と表示名の両方を渡す。

## 10. テスト用のデータ（シーダー）

開発用の DatabaseSeeder で入れるもの。デモデータ（DemoSeeder）は手元（local）とテスト（testing）でだけ入れ、ほかの環境では入れない。

| 会社 | 中身 |
| --- | --- |
| A不動産（active） | 管理者 渡辺（admin）、営業 佐藤（sales、宅建士番号あり）、営業 鈴木（sales）、承認待ち 山本（pending）。会社コード K7P2-QX9M |
| B不動産（active） | 管理者 高橋。他社のデータが見えないことを確かめる用 |
| C不動産（pending） | 管理者 伊藤。承認待ちの画面を確かめる用 |
| D不動産（suspended） | 管理者 藤田、営業 阿部。会社が停止中の画面を確かめる用 |
| E不動産（pending） | 管理者 岡田（メール未確認）。開発者が承認できないことを確かめる用 |

A不動産には、ほかに2人目の管理者 斎藤、停止中 池田、承認待ち・メール未確認 橋本、報告済み 石川（止めたメールアドレスにも入る）、却下 前田がいる。

A不動産のデータ：保証会社2つ（〇〇保証：家賃＋共益費の50%・最低20,000円・最初に選ぶ／△△保証：定額 30,000円）、固定費用3つ（火災保険 20,000円・鍵交換 16,500円・消毒 11,000円 ※消毒は最初はチェックしない）、管理会社3つ（メール・FAX・Web 各1）、物件6つ（〇〇マンション 302：家賃 80,000・共益費 5,000・敷金 80,000・礼金 80,000 を含む）、案件はステータスごとに2件ずつ計14件（田中さんは審査、期限切れのやることと「連絡あり」つき。ほかにも、期限切れのやることがある案件がいくつかある。現場に近づけ、画面の確かめに使うため、わざとそうしている）。パスワードは全員 `PASSWORD`（大文字）。

ログインに使うメール（database/seeders/DemoSeeder.php と DemoUserSeeder.php）。もう DemoSeeder を流した DB には、`sail artisan db:seed --class=DemoUserSeeder` で、いない人だけを足せる：

| 人 | メール | 使えるか |
| --- | --- | --- |
| 渡辺（A・管理者） | watanabe@a.test | 使える |
| 佐藤（A・営業） | sato@a.test | 使える |
| 鈴木（A・営業） | suzuki@a.test | 使える |
| 山本（A・承認待ち） | yamamoto@a.test | 使えない |
| 高橋（B・管理者） | takahashi@b.test | 使える |
| 伊藤（C・管理者） | ito@c.test | 使えない（会社が承認待ち） |
| 斎藤（A・管理者） | saito@a.test | 使える |
| 池田（A・停止中） | ikeda@a.test | 使えない |
| 橋本（A・承認待ち） | hashimoto@a.test | 使えない（メール未確認） |
| 石川（A・報告済み） | ishikawa@a.test | 使えない |
| 前田（A・却下） | maeda@a.test | 使えない |
| 藤田（D・管理者） | fujita@d.test | 使えない（会社が停止中） |
| 阿部（D・営業） | abe@d.test | 使えない（会社が停止中） |
| 岡田（E・管理者） | okada@e.test | 使えない（会社が承認待ち・メール未確認） |

開発者はデモデータに入れない（全部の会社が見えるので、外に出たときの被害が大きい）。手元で要るときは、Task 9 のコマンド `user:make-developer` で作る（本番の開発者も同じコマンドで作る）。

