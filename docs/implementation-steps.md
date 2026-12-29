# 不動産仲介業務支援アプリ v1.0 実装手順

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 仲介会社の営業担当が、お客さんの管理・次にやること・初期費用の計算・申込みまでを1つのアプリで回せる v1.0 を作り、本番に出す。

**Architecture:** Laravel（Sail）で中の処理を作り、React を Inertia でつないで画面を作る。ボタンが呼ぶ処理は `app/Actions` に1つずつクラスで置き、コントローラーは入力チェックと Action の呼び出しと画面を返すだけにする。会社ごとのデータは company\_id とグローバルスコープで分け、権限は Policy で確かめる。

**Tech Stack:** PHP 8.4以上 / Laravel 最新の安定版（公式 React スターターキット）/ Inertia / React + TypeScript / shadcn/ui / MySQL 8 / PHPUnit / Mailpit / barryvdh/laravel-dompdf（Noto Sans JP）/ spatie/laravel-backup

**Spec:**（この4つでアプリのすべて。食い違ったら 01 → 02 → 03 の順に優先）

- `docs/01-functional-design.md`（機能設計：何をするか、決まりごと）
- `docs/02-table-design.md`（テーブル設計：列の名前・型・null・Enum・シーダー）
- `docs/03-screen-mock.md`（画面モック：画面ごとの図・URL・ボタンの言葉）
- `docs/04-implementation-plan.md`（この文書）

## Global Constraints

- 画面の文字はすべて日本語。`APP_LOCALE=ja`、`APP_FAKER_LOCALE=ja_JP`、タイムゾーン `Asia/Tokyo`
- お金は円の整数（int）。float は使わない。率（decimal）を掛けるときは文字列のまま `bcmul` で計算し、`Rounding::apply()` で整数にする
- 会社のデータには company\_id を付け、`BelongsToCompany` で絞る。ほかの会社のデータは 404、同じ会社で権限がなければ 403
  - company\_id は `$fillable` に入れない（User の company\_id・role・status も）。親からの作り方（`$case->todos()->create()` など）か、1つずつの代入で入れる
  - 画面から来た ID（案件・物件・管理会社・保証会社など）は、同じ会社のものか必ず確かめる。`Rule::exists('customer_cases', 'id')` だけでは足りない。`Rule::exists` はモデルを通らずに DB を直接見るので、会社ごとのスコープが効かないため。`->where('company_id', $user->company_id)` を足すか、モデルで探す
  - company\_id の列がないモデル（customer\_wishes・cost\_estimate\_items・case\_status\_histories・case\_assignees）は、必ず親（案件・見積もり）から読む（`$case->wishes()` など）。URL で直接 ID を受けない
- 番号が URL や画面に出るテーブルの id は ULID（table-design の「共通のルール」の13個）
  - 画面から来た ID は `string` で受ける（`integer` のルールや `int` の型は使わない）。形は `'lowercase'` と `'ulid'` のルールで確かめる。大文字のままだと、MySQL は同じ番号とみなして通すが、`with()` は文字のちがいで相手を見つけられず、リレーションが空になるため
  - 連番のままのテーブル（customer\_wishes・cost\_estimate\_items など）の id は、URL にも props にも出さない。例外は disclosure\_templates（全社共通のひな形で、番号が見えても困らない。会社設定で選ぶときに使う）
  - 新しいテーブルの番号が URL や画面に出るなら、`HasUlids` をつけ、`tests/Feature/UlidTest.php` の一覧に足す。リレーションを足したら `tests/Feature/RelationTest.php` にも足す
  - ULID でも、会社ごとの絞り込みと Policy は必ずつける
- 保証会社・固定費用・管理会社は消さずに is\_active で止める
- applications.answers と disclosure\_documents.content は `encrypted:array`
- 使えるのは、status が active の社員で、会社の status が active のとき。開発者（is\_developer）は開発者用画面だけ
- 画面のボタンが呼ぶ処理は Action クラス（`handle()` 1つ）に書く。コントローラーに業務の処理を書かない
- ステータス変更・履歴・自動のやることは1つのトランザクション。`lockForUpdate()` で今の状態を読み直してから変える
- 画面の見た目・URL・ボタンの言葉は `03-screen-mock.md` に合わせる。全画面スマホで使える
- 1つの作業は「テストを書く → 失敗を見る → 作る → 通るのを見る → コミット」。テストは PHPUnit のクラス形式（`sail test`。1つのテストは `test_` で始まるメソッド）。日時は `$this->travelTo()` で止める
- コミットメッセージは日本語で1行

## 決めた値（コードで使う）

| 項目 | 値 |
| --- | --- |
| 会社コード | `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` から4文字-4文字。入力は大文字にして前後の空白を取ってから比べる |
| 申込み URL の鍵 | `Str::random(40)`。期限は発行時刻 ＋ form\_link\_expire\_days 日 |
| フォームの回数制限 | throttle:30,1 |
| 急ぎ順の点数 | 期限切れ +50、連絡あり +40、今日 +30、applying・screening・contract +20、明日 +10、last\_action\_at から3日（72時間）以上 +10（入居済みはつけない）。`app/Support/UrgencyScore.php` の定数 |
| 完全削除 | 削除から30日たったもの。毎日 3:00 に `cases:purge` |
| 未確認の登録 | メール認証が済まないまま、最後に確認メールを送ってから7日たった社員・会社。毎日 3:30 に `registrations:purge-unverified` |
| バックアップ | 毎日 2:00、14日分 |
| 初期値の入居日 | 来月の1日 |
| 申込みの PDF | A4 縦、Noto Sans JP、`storage/fonts/` |

## Review Focus

- URL の ID を書き換えて、ほかの会社や担当外の案件・物件・申込み・見積もり・やること・連絡を開く → ほかの会社は 404、同じ会社の担当外は 403（Task 4・15・17・18・26・28 にテスト）
- ボタンを2回続けて押す・2人が同時に押す → 履歴も自動のやることも連絡の記録も1つだけ（Task 13・26・29・31 にテスト）
- 夜遅く（23時台）に開く → 「今日」「期限切れ」は日本時間で決まる（Task 19 にテスト）
- 期限切れ・作り直し前・送信済み・取り消しの申込み URL を開く → 入力できず「この URL は使えません…」（Task 29 にテスト）
- 停止された社員や会社が、ログインしたままの画面で操作する → 次のリクエストで止まる（Task 8 にテスト）

## ファイルの地図

| 場所 | 中身 |
| --- | --- |
| app/Enums/ | 16個の Enum（02 の 9章） |
| app/Models/ | 22個のモデル、`Concerns/BelongsToCompany.php` |
| app/Actions/Company/ | 会社の登録・参加・承認・停止、会社コードの作り直し |
| app/Actions/Members/ | 社員の承認・報告・権限・停止 |
| app/Actions/Cases/ | 案件・ステータス・内見日・希望条件・担当者・削除・自動のやること・やること・連絡・定型文 |
| app/Actions/Costs/ | 見積もりの保存・送った記録 |
| app/Actions/Applications/ | 申込みまわり |
| app/Support/ | `JoinCode`、`Audit`、`UrgencyScore`、`HomeQuery`、`HomeCase`、`InitialCostCalculator`、`CostLine`、`CostMessage`、`TemplateMessage`、`ApplicationText` |
| app/Policies/ | `UserPolicy`、`CustomerCasePolicy`、`MessagePolicy`、`ApplicationPolicy`、`CostEstimatePolicy` |
| app/Http/Middleware/ | `EnsureUserCanUseApp`、`EnsureDeveloper` |
| app/Notifications/ | 6つのメール通知 |
| config/status\_todos.php | 自動のやることの文言と期限の日数（全社共通） |
| resources/js/pages/ | `auth/`、`home/`、`cases/`、`properties/`、`estimates/`、`applications/`、`settings/`、`developer/`、`apply/`、`errors/` |
| resources/js/components/app/ | 画面で使い回す部品 |

## ① 土台

### Task 1: プロジェクトを作る

**Files:** プロジェクト一式、`.env.example`、`config/app.php`

**Interfaces:**

- Produces: `sail up -d` で動き、`sail test` が通る状態

前提：Docker が動くこと。動かなければここで止めてユーザーに伝える。

- [ ] **Step 1:** `laravel new fudosan-app`（スターターキット React、テスト PHPUnit）。この `docs/` をプロジェクトの `docs/` に置く
- [ ] **Step 2:** `php artisan sail:install --with=mysql,mailpit`
- [ ] **Step 3:** `.env` と `.env.example` に `APP_LOCALE=ja`、`APP_FAKER_LOCALE=ja_JP`。`config/app.php` の timezone を `Asia/Tokyo`。`lang/ja` を入れ（`laravel-lang/lang` など）、バリデーションの文言を日本語にする
- [ ] **Step 4:** `sail up -d && sail npm install && sail npm run build`。http://localhost にログイン画面が出る
- [ ] **Step 5:** `sail test` が全部 PASS → `git init`、コミット「プロジェクトを作成」

### Task 2: マイグレーション（22テーブル）

**Files:** `database/migrations/`、Test: `tests/Feature/SchemaTest.php`

**Interfaces:**

- Produces: `02-table-design.md` のとおりの22テーブル（そのうち todo\_deadline\_rules は Task 5 でやめたので、今は21）

作る順番：companies → users に列を足す → blocked\_emails → disclosure\_templates → company\_settings・todo\_deadline\_rules・guarantee\_companies・fixed\_fees・management\_companies → properties → property\_disclosures → customer\_cases → customer\_wishes・case\_assignees・case\_status\_histories → messages → todos → applications → cost\_estimates・cost\_estimate\_items → disclosure\_documents → audit\_logs。消えたときの動き（cascade・null にする・restrict）とユニーク・インデックスは 02 の各表のとおり。書いていない外部キーは restrict。

- [ ] **Step 1: テストを書く**

```php
// tests/Feature/SchemaTest.php
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    // v1の22テーブルが全部ある
    public function test_all_v1_tables_exist()
    {
        foreach (['companies','users','blocked_emails','customer_cases','customer_wishes','case_assignees',
            'case_status_histories','todos','messages','applications','company_settings','todo_deadline_rules',
            'guarantee_companies','fixed_fees','management_companies','properties','cost_estimates',
            'cost_estimate_items','disclosure_templates','property_disclosures','disclosure_documents','audit_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "{$t} がない");
        }
    }

    // users に足した列がある
    public function test_users_has_added_columns()
    {
        $this->assertTrue(Schema::hasColumns('users', ['company_id','role','status','is_developer','takken_number',
            'approved_at','reported_at','reported_by']));
    }
}
```

- [ ] **Step 2:** `sail test --filter=SchemaTest` → FAIL
- [ ] **Step 3:** マイグレーションを書く
- [ ] **Step 4:** `sail artisan migrate:fresh` と `migrate:rollback` がエラーなし → `sail test` PASS → コミット「v1のテーブル22個を作成」

### Task 3: Enum

**Files:** `app/Enums/*.php`（17個。9章の16個に、自動のやることの種類（todos.auto\_key）用の TodoKey を足した）、Test: `tests/Unit/EnumTest.php`

**Interfaces:**

- Produces: すべて `enum X: string` で `label(): string` を持つ（値と表示名は 02 の 9章）。追加で：
  - `CaseStatus::manualTargets(): array` → hearing・proposal・viewing・moved\_in
  - `CaseStatus::isActiveStage(): bool` → applying・screening・contract で true
  - `Rounding::apply(string|int $value): int`（`$value` は小数の文字列も受ける）
  - `ApplicationStatus::canIssueLink(): bool`（preparing・awaiting\_form・form\_submitted）、`canCancel(): bool`（同じ3つ）

* [ ] **Step 1:** テスト：`CaseStatus::Screening->label() === '審査'`、`manualTargets()` に applying・screening・contract が入っていない、`Rounding` の3つが `'42666.5'` をそれぞれ 42666・42667・42667 に、`'-10.5'`（値引き）を floor で -11 にする
* [ ] **Step 2:** FAIL → 作る → PASS → コミット「Enumを作成」

### Task 4: モデル・リレーション・会社ごとのスコープ・操作ログ

**Files:** `app/Models/*.php`（22個）、`app/Models/Concerns/BelongsToCompany.php`、`app/Support/Audit.php`、Factory、Test: `tests/Feature/CompanyScopeTest.php`、`tests/Unit/AuditTest.php`

**Interfaces:**

- Produces:
  - `BelongsToCompany`：ログイン中で company\_id がある人なら `where company_id = その人の company_id` のグローバルスコープ。保存時に company\_id が空なら、`customer_case_id` があればその案件の company\_id、なければログイン中の人の company\_id。ログインしていないとき（シーダー・コマンド・お客さん用フォーム）は絞らない
  - 付けるモデル：CustomerCase、Todo、Message、Application、CostEstimate、Property、PropertyDisclosure、ManagementCompany、GuaranteeCompany、FixedFee、CompanySetting、TodoDeadlineRule、DisclosureDocument、AuditLog（User・Company・BlockedEmail・DisclosureTemplate には付けない）。TodoDeadlineRule は Task 5 で表ごとやめた
  - `CustomerCase`（SoftDeletes）：`wishes()`、`currentWish()`（latestOfMany）、`assignees()`（belongsToMany User、pivot is\_primary、withTimestamps）、`primaryAssignee(): ?User`、`statusHistories()`（新しい順）、`todos()`、`openTodos()`、`messages()`（occurred\_at の新しい順）、`applications()`、`costEstimates()`、`touchLastAction(): void`（last\_action\_at を今にして保存）
  - `User`：`company()`、`assignedCases()`、`isAdmin(): bool`、`canUseApp(): bool`（status active かつ（開発者 か 会社が active））
  - `Company`：`users()`、`admins()`、`setting()`（hasOne）、`deadlineRules()`（Task 5 で消した）、`guaranteeCompanies()`、`fixedFees()`、`managementCompanies()`、`properties()`、`customerCases()`
  - そのほか 02 の外部キーどおりの belongsTo / hasMany。`CostEstimate::items()` は sort\_order 順
  - casts：Enum の列は Enum、answers・content は `encrypted:array`、items・fields は `array`、decimal は `decimal:2`、date は `immutable_date`、datetime/timestamp は `immutable_datetime`
  - `Audit::record(string $action, Model $subject, ?User $by = null): void`（company\_id は subject の company\_id か `$by` の company\_id、ip は `request()->ip()`。$by を省くと `auth()->user()`）
- あわせて（Factory で会社を作れるようになるので）：CI のテスト（`.github/workflows/tests.yml`）を SQLite から MySQL に変え、データベースの CHECK 制約を足すマイグレーションを作る。MySQL のときだけ足す（`DB::getDriverName() === 'mysql'`）。**→ PR #13（users）と Task 4-2（CI・管理会社・保証会社）で済み**
  - users：開発者でなければ company\_id が必須（`is_developer = 1 OR company_id IS NOT NULL`）。`UserFactory` は会社を作って入れる
  - management\_companies：apply\_method に合う送り先が必須（web なら apply\_url、email なら email、fax なら fax）
  - guarantee\_companies：is\_default が true の行は会社に1つだけ（生成列 `default_company_id` ＋ ユニーク）

* [ ] **Step 1: テストを書く**

```php
// tests/Feature/ModelTest.php
class ModelTest extends TestCase
{
    use RefreshDatabase;

    // ほかの会社の案件は見えない
    public function test_cases_of_other_companies_are_hidden()
    {
        $me = User::factory()->active()->create();
        CustomerCase::factory()->for($me->company)->count(2)->create();
        CustomerCase::factory()->count(3)->create();
        $this->actingAs($me);
        $this->assertSame(2, CustomerCase::count());
    }

    // やることには案件の会社IDが自動で入る
    public function test_todo_gets_company_id_from_case()
    {
        $case = CustomerCase::factory()->create();
        $todo = $case->todos()->create(['title' => '審査結果を確認する', 'source' => TodoSource::Manual]);
        $this->assertSame($case->company_id, $todo->company_id);
    }

    // 今の希望条件は一番新しい行
    public function test_current_wish_is_latest_row()
    {
        $case = CustomerCase::factory()->create();
        $case->wishes()->create(['budget' => 80000, 'source' => WishSource::Manual, 'created_at' => now()->subDay()]);
        $case->wishes()->create(['budget' => 85000, 'source' => WishSource::Manual]);
        $this->assertSame(85000, $case->fresh()->currentWish->budget);
    }

    // 申込みの入力内容はDBに平文で残らない
    public function test_application_answers_are_encrypted_in_db()
    {
        $app = Application::factory()->create(['answers' => ['name' => '田中一郎']]);
        $this->assertStringNotContainsString('田中一郎', DB::table('applications')->where('id', $app->id)->value('answers'));
    }
}
```

あわせて：`primaryAssignee()` が is\_primary の人、`Audit::record('case.viewed', $case, $user)` で audit\_logs に1行（company\_id・user\_id・subject\_type `customer_case`・subject\_id）。subject\_type は morph map（`Relation::enforceMorphMap`）で `customer_case`・`application`・`company`・`user` にする。

- [ ] **Step 2:** FAIL → 作る → PASS → コミット「モデル、会社ごとのスコープ、操作ログ」

### Task 5: Factory とシーダー

**Files:** `database/factories/*`、`database/seeders/{DisclosureTemplateSeeder,DemoSeeder,DatabaseSeeder}.php`、`config/status_todos.php`、`app/Actions/Company/CreateCompanyDefaults.php`、Test: `tests/Feature/{SeederTest,CreateCompanyDefaultsTest,StatusTodosConfigTest,FactoryTest}.php`

**Interfaces:**

- Produces（後のテストが使う）：`User::factory()->active()`・`->admin()`・`->pending()`・`->suspended()`・`->developer()`、`Company::factory()->active()`・`->pending()`（Company の factory は active を初期値にし、`CreateCompanyDefaults` を呼んで設定も作る）、`CustomerCase::factory()->status(CaseStatus $s)`・`->assignedTo(User $u, bool $primary = true)`、`Todo::factory()->due(string $date)`・`->done()`・`->auto(TodoKey $key)`、`Property::factory()->withManagementCompany(ApplyMethod $m)`、`GuaranteeCompany::factory()->rate(string $rate, ?int $min)`・`->fixed(int $amount)`
- Produces: `CreateCompanyDefaults::handle(Company $c): CompanySetting`：company\_settings を初期値（02 の 4章）で1行
- `config/status_todos.php` の形（自動のやることの文言と期限の日数はここだけに書く。全社共通で、会社ごとには変えない）：

```
return [
    // 'キー' => ['auto_key' => todos.auto_key（Enum TodoKey）, 'titles' => [...], 'days' => 日数, 'unit' => 'days'|'months', 'from' => 'today'|'viewing_date']
    'hearing'              => ['auto_key' => 'hearing', 'titles' => ['希望条件を聞く'], 'days' => 1],
    'proposal'             => ['auto_key' => 'proposal', 'titles' => ['物件を提案して初期費用の概算を送る'], 'days' => 2],
    'viewing_schedule'     => ['auto_key' => 'viewing_schedule', 'titles' => ['内見の日程を決める'], 'days' => 1],
    'viewing_followup'     => ['auto_key' => 'viewing_followup', 'titles' => ['内見の感想を聞く'], 'days' => 1, 'from' => 'viewing_date'],
    'apply_form_email_fax' => ['auto_key' => 'apply_form', 'titles' => ['申込みフォームのURLを送る'], 'days' => 0],
    'apply_form_web'       => ['auto_key' => 'apply_form', 'titles' => ['管理会社の申込みURLを送る'], 'days' => 0],
    'form_submitted'       => ['auto_key' => 'form_submitted', 'titles' => ['申込み内容を確認して管理会社に送る'], 'days' => 0],
    'screening'            => ['auto_key' => 'screening', 'titles' => ['審査結果を確認する'], 'days' => 3],
    'contract'             => ['auto_key' => 'contract', 'titles' => ['初期費用を確定して送る', '重要事項説明の日程を決める'], 'days' => 1],
    'rejected'             => ['auto_key' => 'rejected', 'titles' => ['別の物件を提案する'], 'days' => 1],
    'moved_in'             => ['auto_key' => 'moved_in', 'titles' => ['入居後の様子を聞く'], 'days' => 1, 'unit' => 'months'],
];
```

（auto\_key は10種類。apply\_form\_email\_fax と apply\_form\_web は、どちらも auto\_key が apply\_form。期限の日数を会社ごとに変える表 todo\_deadline\_rules は、作ったが Task 5 でやめた。日付は作ったときに todos.due\_date に入れ、ずれたら1件ずつ直す。）

シーダーの中身は `02-table-design.md` の10章のとおり。DisclosureTemplateSeeder は本番でも流す（「標準の賃貸重説」1行）。

- [x] **Step 1:** テスト：`$this->seed()` のあと、Company が3（active 2・pending 1）、A不動産の案件が14、田中さんが screening で has\_new\_contact true、どの会社にも company\_settings が1行、開発者はいない。環境が local・testing 以外ならデモデータは入らない
- [x] **Step 2:** FAIL → 作る → PASS → `sail artisan migrate:fresh --seed` がエラーなし → コミット「テストデータ」

## ② 会社と社員

### Task 6: 会社を登録する

**Files:** `app/Actions/Company/RegisterCompany.php`、`app/Support/JoinCode.php`、`app/Rules/NotBlockedEmail.php`、`app/Http/Requests/Auth/RegisterCompanyRequest.php`、`app/Http/Controllers/Auth/RegisterController.php`、`app/Notifications/CompanyRegistered.php`、Test: `tests/Feature/Auth/RegisterCompanyTest.php`、`tests/Feature/JoinCodeTest.php`

**Interfaces:**

- Consumes: `CreateCompanyDefaults`
- Produces: `RegisterCompany::handle(array $input): User`、`JoinCode::generate(): string`（重ならないまで作り直す）、`JoinCode::normalize(string $s): string`、ルール `NotBlockedEmail`
- ルート：`POST /register/company`（スターターキットの登録を置き換える。`throttle:6,1`）。登録の画面 `GET /register` は Task 11 で作る

1つのトランザクションで：companies（status pending、join\_code）、users（admin・active・メール未認証）、`CreateCompanyDefaults`。そのあとログインさせ、確認メールと、開発者全員（is\_developer）に CompanyRegistered。知らせはトランザクションが確定してから出す。確認メールを送るため、User は `MustVerifyEmail` を実装する。

- [x] **Step 1: テストを書く**

```php
// tests/Feature/Auth/RegisterCompanyTest.php
class RegisterCompanyTest extends TestCase
{
    use RefreshDatabase;

    // 会社を登録すると、会社・管理者・設定ができて開発者に知らせる
    public function test_registering_company_creates_company_admin_and_settings_and_notifies_developers()
    {
        Notification::fake();
        $dev = User::factory()->developer()->create();
        $this->post('/register/company', [
            'company_name' => 'A不動産株式会社', 'license_number' => '大阪府知事(1)第12345号', 'name' => '渡辺', 'email' => 'Watanabe@A.test',
            'password' => 'password1234', 'password_confirmation' => 'password1234',
        ])->assertRedirect(route('verification.notice', absolute: false)); // /verify-email

        $user = User::firstWhere('email', 'watanabe@a.test');
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertSame(CompanyStatus::Pending, $user->company->status);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $user->company->join_code);
        $this->assertSame('10.00', $user->company->setting->tax_rate);
        Notification::assertSentTo($dev, CompanyRegistered::class);
    }
}
```

あわせて：会社名と宅建業の免許番号は必須（免許番号は50文字まで。書き方は決めない）。メールアドレスは小文字で保存する。blocked\_emails にあるメールアドレス（大文字小文字を問わない）は `email` に「このメールアドレスは登録できません」。同じメールアドレスの2回目はエラー。

- [x] **Step 2:** FAIL → 作る → PASS → コミット「会社の登録」

### Task 7: 会社コードで参加する

**Files:** `app/Actions/Company/JoinCompany.php`、`app/Http/Requests/Auth/JoinCompanyRequest.php`、`app/Http/Requests/Concerns/NormalizesEmail.php`、`app/Support/NotifyEach.php`、`app/Notifications/MemberJoinRequested.php`、Test: `tests/Feature/Auth/JoinCompanyTest.php`

**Interfaces:**

- Consumes: `JoinCode::normalize`、`NotBlockedEmail`
- Produces: `JoinCompany::handle(array $input): User`（role sales、status pending）、`NormalizesEmail`（メールアドレスを小文字にして空白を取る trait。登録・参加・プロフィール・確認メールの画面で使う）、`NotifyEach::send(callable $findUsers, Notification $n): int`（宛先の探し方を受け取り、探すところから1人ずつ送るところまで try の中で動かす。失敗は report して次へ。送れた人数を返す）、`SendJoinRequest::handle(User $member): bool`（管理者の1人にでも届いたら true）
- ルート：`POST /register/join`（`throttle:6,1`）
- 会社は入力チェックではなく、保存の直前に JoinCompany で探す（コードの作り直し・会社の停止とのすきまをなくすため）。
- 件名には名前を入れない（「参加の申請がありました」）。宛先は、会社が active の、active な管理者だけ
- 管理者への MemberJoinRequested は、参加の直後ではなく、**本人がメール認証を済ませたとき**に `VerifyEmailController` から `SendJoinRequest` で送る。送れなかったら（1人にも届かなかったら）、`/pending` へ移して「管理者へのお知らせを送れませんでした」を出す。認証は済んでいてリンクからは送り直せないので、`/pending` に「管理者にもう一度知らせる」（`POST /pending/join-request`。承認待ちの社員だけ、1人1時間に3回まで）を置く。送れたかは DB に残さず、その場の結果で決める。リスナー（`Verified` イベント）にしないのは、送れたかどうかを画面に返せないため。他人のメールアドレスで申請されても、管理者に届かないようにするため（detailed-design 4章の手順4→5）。宛先は active な管理者だけで、NotifyEach で送る。同時の2回目でメールアドレスがユニーク制約に止まったら、`email` の入力エラーにする
- あわせて Task 6 の残り：開発者への CompanyRegistered も NotifyEach で、active な開発者だけに送る

* [x] **Step 1:** テスト：`k7p2-qx9m` でも参加でき、pending の営業ができ、その会社の管理者全員に MemberJoinRequested。違うコードは `join_code` に「この会社コードは見つかりません。管理者に確かめてください」。会社が pending・suspended のコードも同じエラー。blocked\_emails は弾く
* [x] **Step 2:** FAIL → 作る → PASS → コミット「会社コードで参加」

### Task 8: 使える人をしぼる

**Files:** `app/Http/Middleware/{EnsureUserCanUseApp,EnsureCompanyMember,EnsureDeveloper}.php`、`app/Http/Controllers/PendingController.php`、`app/Http/Controllers/Auth/AuthenticatedSessionController.php`、`bootstrap/app.php`、`routes/web.php`、`config/app.php`（`contact_email`）、`resources/js/pages/developer/companies.tsx`（仮の画面）、Test: `tests/Feature/Auth/AccessTest.php`、`tests/Feature/RouteProtectionTest.php`

**Interfaces:**

- Produces: ミドルウェア3つ。画面を開くたびに、上から順にふるいにかける
  - `can-use-app`（本人と会社の状態）：待てば使える人（承認待ち・会社の承認待ち・会社の停止）は `/pending` へ。待っても使えない人（本人が停止・却下・報告、pending・停止の開発者）はログアウトさせて `/login` に「このアカウントは使えません。会社の管理者に連絡してください。」（開発者は `/developer/login` に「このアカウントは使えません。」）（セッションの `account_error` で渡し、ログイン画面が props の `accountError` で受けて赤い文字で出す。入力エラーにしないのは、ログイン画面の `useForm` が、ほかの画面から移ってきたときのエラーを見ないため）
  - `company-member`（会社の画面か）：開発者は `/developer/companies` へ移す。設定の画面にはつけない（開発者も自分の設定は変える）
  - `developer`（開発者の画面か）：開発者でなければ 403。「開発者なら通す」と書く（許可リスト）
- ルートのグループ
  - 会社の画面：`['auth','verified','can-use-app','company-member']`。**これから足す会社の画面は、すべてこのグループに書く**
  - 開発者の画面（`/developer/*`）：`['auth','verified','can-use-app','developer']`。`GET /developer/companies` は仮の画面で、中身は Task 9
  - 自分の設定の画面（プロフィール・パスワード・見た目）：`['auth','can-use-app']`。**会社の設定（Task 10 の社員・会社コード、Task 21〜23 の会社情報・計算ルール・費用・管理会社）は、URL が `settings/…` でも会社の画面のグループに書く**（開発者は会社を持たず、会社の設定を開いても使うものがないため）。verified をつけないのは、使える人がメールアドレスを変えて、まだ確かめていない間も直せるようにするため（承認待ちの社員は can-use-app で /pending へ移るので来ない。打ちまちがえたら参加し直してもらう）
  - `RouteProtectionTest` が全部のルートを見て、許可リスト（ログイン前・ログアウト・メール認証・/pending など）以外に守りのミドルウェアがついているかを確かめる
- ログインの入口は2つ（このアプリは Fortify を使っていない）。開発者は `/developer/login`（`Developer\LoginController`）だけ、それ以外の人は `/login`（`AuthenticatedSessionController`）だけから入れる。`LoginRequest::authenticate` が、開発者かどうかと `User::canLogIn()`（利用中か承認待ち）を確かめる
- ログイン後の行き先：開発者 → `/developer/companies`、それ以外 → `/`（ホーム）
- `/pending` に「お問い合わせ：（アドレス）」を出す。アドレスは `config('app.contact_email')`（`.env` の `CONTACT_EMAIL`）。空ならその行は出さない
- Task 7 で先に作ったもの：`EnsureUserCanUseApp`、`GET /pending`（`auth`・`verified`）、`POST /pending/join-request`、`User::pendingReason()`（`company_suspended` → `member_pending` → `company_pending` の順に見る）

| ログインした人が会社の画面（`/`）を開く | 結果 |
| --- | --- |
| メール認証がまだ | 確認メールの画面へ |
| 本人が rejected・reported・suspended（開発者の pending・suspended も） | ログアウトして `/login`、「このアカウントは使えません。会社の管理者に連絡してください。」（開発者は `/developer/login`、「このアカウントは使えません。」） |
| 会社が pending・suspended、または本人が pending | `/pending` へ（画面の文は 03 の 5章の表） |
| 開発者 | `/developer/companies` へ |
| どちらも active | 開ける |

- [x] **Step 1:** 上の表をテストにする。あわせて：営業・管理者が `/developer/companies` を開くと 403。ログイン中に管理者が停止したら、次のリクエストでログアウトされる。使える人が `/pending` を開くとホームへ。開発者は設定の画面を開ける。全部のルートの守りを確かめる
- [x] **Step 2:** FAIL → 作る → PASS → コミット「使える人をしぼる」

### Task 9: 開発者用画面

**Files:** `app/Actions/Company/{ApproveCompany,SuspendCompany,ResumeCompany,LockCompany}.php`、`app/Actions/Members/UnblockEmail.php`、`app/Http/Controllers/Developer/{CompanyController,BlockedEmailController}.php`、`app/Console/Commands/MakeDeveloper.php`、`app/Notifications/CompanyApproved.php`、`resources/js/pages/developer/{companies,blocked-emails}.tsx`、`resources/js/layouts/developer-layout.tsx`、`resources/js/components/app/{confirm-dialog,confirm-action-button}.tsx`、Test: `tests/Feature/Developer/{CompanyTest,BlockedEmailTest,MakeDeveloperTest,PermissionTest}.php`

**Interfaces:**

- Produces: `ApproveCompany::handle(Company $c, User $dev): bool`（メールを1人にでも送れたら true。送れなくても承認は残し、画面に知らせる。status active、approved\_at、最初の管理者の approved\_at も今、メール認証が済んだ管理者に CompanyApproved（会社コード入り）、Audit `company.approved`）、`SuspendCompany` / `ResumeCompany`（void。Audit `company.suspended`・`company.resumed`）、`UnblockEmail::handle(BlockedEmail $b, User $dev): void`（blocked\_emails の行と、同じメールアドレスの「報告された」人の users の行を消す。Audit `blocked_email.unblocked`・`member.deleted`）、コマンド `user:make-developer {email} {name}`（パスワードを聞いて作る。`is_developer = true`・`status = active`・`role = null`・`company_id = null`・メール認証済みで作る。users.status の初期値は pending なので、active を必ず入れる。開発者は tinker などで手で作らず、必ずこのコマンドで作る）
- ルート：`GET /developer/companies`（`?status=`）、`POST /developer/companies/{company}/approve|suspend|resume`、`GET /developer/blocked-emails`、`DELETE /developer/blocked-emails/{blockedEmail}`
- `{company}`・`{blockedEmail}` のように URL にモデルが入るルートの注意（Task 8 のレビューより）：URL のモデルを DB から読む `SubstituteBindings` は、そのままだと `developer` などより先に動く。開発者でない人が `/developer/companies/{company}/approve` を試すと、「ある ID は 403・ない ID は 404」の差で、その ID の会社があるかがわかる。`bootstrap/app.php` の `$middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: …)` で、`EnsureEmailIsVerified`・`EnsureUserCanUseApp`・`EnsureCompanyMember`・`EnsureDeveloper` を先に動かす（呼んだ順に `SubstituteBindings` のすぐ前へ入るので、この順で呼ぶ）。さらに `HandleInertiaRequests` を、ログインの確認（`AuthenticatesRequests`）より前に入れる。DELETE などのあとの移動を 302 から 303 に直す係で、門番の外側にいないと、門番が返す移動を直せず、ブラウザが移動先にも DELETE を送ってしまうため。`Authenticate` は足さない（Laravel の一覧にもう入っていて、足すと回数の制限（throttle）よりあとに動くため）。テストで、開発者でない人には、ある ID もない ID も同じ 403 になることを確かめる
- 状態を変える3つは、`LockCompany::in` で会社の行をロックしてから、今の状態を確かめる（同時に2回押されても1回だけ）。ちがう状態なら `ValidationException`（JSON なら 422、画面からなら、もとの画面にエラーの文）
- 管理者のメール認証が済んでいない会社は承認できない（打ちまちがえたアドレスの他人に、会社コードを送らないため）。画面には「メール未確認」と出し、ボタンを押せなくする
- 解除で users の行も消すのは、残すと「すでに登録されています」で止まり、登録し直せないため。もう解除されていたら（ない ID）、404 の画面ではなく一覧に戻して「もう解除されています」と出す
- 画面に渡すのは会社名・宅建業の免許番号・状態・登録日・管理者の名前とメール（認証済みかも）・社員数（却下・報告された人は数えない）だけ（会社コードや案件などは渡さない）

* [x] **Step 1:** テスト：`user:make-developer` で作った開発者は active で、会社が登録されると CompanyRegistered が届く。承認で active になり CompanyApproved が届く。pending でない会社・管理者のメール認証が済んでいない会社の承認は 422。停止・再開。解除で blocked\_emails の行が消え、そのメールアドレスで登録できる。props に案件の数などが入っていない
* [x] **Step 2:** FAIL → 作る（03 の 15章）→ PASS → コミット「開発者用画面」

### Task 10: 社員の承認・報告・権限・停止、会社コードの作り直し

**Files:** `app/Actions/Members/{ApproveMember,ReportMember,ChangeMemberRole,ChangeTakkenNumber,SuspendMember,ResumeMember,LockAdmin,LockMember}.php`、`app/Actions/Company/RegenerateJoinCode.php`、`app/Policies/UserPolicy.php`、`app/Http/Controllers/Settings/{MemberController,JoinCodeController}.php`、`app/Http/Requests/Settings/{ApproveMemberRequest,UpdateMemberRequest}.php`、`app/Notifications/{MemberApproved,MemberReported}.php`、`resources/js/pages/settings/members.tsx`、`resources/js/hooks/use-confirmed-request.ts`、`resources/js/components/app/result-message.tsx`、Test: `tests/Feature/Settings/{MemberTest,JoinCodeRegenerationTest}.php`

**Interfaces:**

- ルートは `routes/web.php` の会社の画面のグループ（`['auth','verified','can-use-app','company-member']`）に書く。URL が `settings/…` でも、`routes/settings.php`（自分の設定）には書かない（Task 8。`RouteProtectionTest` が確かめる）
- `{user}` のように URL にモデルが入るルートの注意（Task 8 のレビューより）：URL のモデルを DB から読む `SubstituteBindings` が can-use-app などより先に動くと、承認待ち・停止中の人や開発者が ID を試したとき、「ない ID は 404・ある ID は /pending などへ」の差で、その ID の人がいるかがわかる。Task 9 で `bootstrap/app.php` に書いた順番の設定（`EnsureEmailIsVerified`・`EnsureUserCanUseApp`・`EnsureCompanyMember`・`EnsureDeveloper` を先に動かす）が、`{user}` のルートにも効く。テストで、ある ID もない ID も、承認待ちの人は同じ /pending、開発者は同じ開発者の画面へ移ることを確かめる
- Produces: `ApproveMember::handle(User $admin, User $member, UserRole $role): bool`（メールを送れたら true。送れなくても承認は残し、画面に知らせる。role は承認の画面で選ぶ。営業か管理者。active、approved\_at、MemberApproved、Audit `member.approved`）、`ReportMember::handle(User $admin, User $member): void`（status reported・reported\_at・reported\_by、blocked\_emails に1行、開発者全員に MemberReported（会社名・申請日時・名前・メール）、Audit `member.reported`）、`ChangeMemberRole::handle(User $admin, User $member, UserRole $role)`（Audit `member.role_changed`）、`ChangeTakkenNumber`（Audit `member.takken_number_changed`）、`SuspendMember` / `ResumeMember`（Audit `member.suspended`・`member.resumed`）、`RegenerateJoinCode::handle(User $admin): string`（Audit `company.join_code_regenerated`）。`UserPolicy`：`viewAny`（admin。画面を開く・会社コードを作り直す）、`manage`（admin で同じ会社で本人以外）、`update`（admin で同じ会社。宅建士の番号だけは自分のも変えられる）。ほかの会社の人は `Response::denyAsNotFound()` で 404 にし、いない ID の 404 と文までそろえる
- 承認も報告も、メール認証が済んだ人だけ。他人のアドレスで申し込んだ人を報告すると、関係のない本人が、どの会社にも登録できなくなるため。画面には「メール未確認」と出し、ボタンを押せなくする
- 状態を変える処理は、`LockAdmin::check` で会社の行をロックし、操作する人が今も使える管理者かを確かめ直す（管理者2人が同時にお互いを停止して、管理者が0人になるのを防ぐ）。そのあと `LockMember::in` で、相手の今の状態を確かめる
- 社員の画面（`settings/members.tsx`）もここで作る（申請メールのボタンの行き先なので）。会社コードも、会社情報の画面（Task 21）ができるまでは、この画面に出す
- 自分のアカウントを消す機能（Laravel のひな形にあったもの）はなくす。辞めた人は消さずに停止にする
- ルート：`GET /settings/members`、`POST /settings/members/{user}/approve|report|suspend|resume`（approve は `role` を受け取る。送られなければ sales）、`PUT /settings/members/{user}`（role・takken\_number。番号を送るときは、画面を開いたときの番号 takken\_number\_seen も必ず送る。今とちがえば `TakkenNumberChangedException` で止める）、`POST /settings/join-code`

* [x] **Step 1:** テスト：上の動きそれぞれ。管理者として承認できる。role を送らなければ営業になる。role に sales・admin 以外は入れられない。メール認証していない人は承認も報告もできない（422）。承認・報告は pending の人だけ（ほかは 422。Task 9 の解除は、報告された人の行を消すので、使ったことのある人を報告できてはいけない）。自分自身の停止・権限変更は 403。営業が操作すると 403。ほかの会社の社員は 404。作り直した後、古いコードで参加できない
* [x] **Step 2:** FAIL → 作る（03 の 14章の社員タブ）→ PASS → コミット「社員の承認と報告」

### Task 11: ログインまわりの画面と共通の枠

**Files:** `resources/js/layouts/app/app-sidebar-layout.tsx`、`resources/js/lib/menu.ts`、`resources/js/components/app/bottom-tabs.tsx`、`resources/js/pages/auth/{login,register,verify-email,forgot-password,reset-password,pending}.tsx`、`resources/js/components/app/empty-state.tsx`、`resources/js/components/ui/sonner.tsx`、`resources/js/pages/errors/error.tsx`、`resources/css/app.css`、`app/Http/Middleware/HandleInertiaRequests.php`、Test: `tests/Feature/Auth/PagesTest.php`

**Interfaces:**

- Produces: `AppShell`（`title`、`back?`、`actions?`。PC は左メニュー、スマホは下のタブ）、`EmptyState`（`message`、`action?`）、社員の画面（Task 10 で作った）も `AppShell` にのせかえる。共有 props `auth.user`（id・name・role・is\_developer・company\_name。role は Task 10 で足した）。うまくいった知らせは `Inertia::flash('success', …)`
- 確認のダイアログは、Task 9 で作った `ConfirmDialog`（`open`、`onOpenChange`、`title`、`body`、`buttons`、`processing?`、`error?`。「キャンセル」はいつも出る）を使う
- 色・文字・部品は 03 の 1章

* PR は4つに分ける。**11-1**：色と文字の土台、ログインまわりの画面（会員登録・ログイン・パスワードの再設定・メール認証・承認待ち）。**11-2**：「戻る」の問題2つと、パスワードを変えたらほかの端末もログアウトさせること（下に書いた）。**11-3**：エラーの画面とトースト（下に書いた）。**11-4**：残りの枠（スマホの下のタブ、自分の設定の日本語化、使わなくなった部品の片づけ）と、開発者の「会社」を 03 の 15章の並べ方にする
* Task 11 の前に、共通の枠のうち次のものは済ませた：アプリを使える人の全部の画面（開発者の画面も。メール認証と承認待ちの画面はのぞく）に、同じサイドバーとヘッダーを出す（`DeveloperLayout` の中で `AppLayout` を使う）。メニューの中身は `lib/menu.ts` の `menuFor()` が、共有 props の `role` と `is_developer` を見て選ぶ。サイドバーのメニュー・名前のメニュー・ロゴの名前は日本語にした
* 11-2 で直したもの：
  * ログアウトしたあとに「戻る」を押すと前の画面の中身が見える問題：Inertia の履歴をいつも暗号化し（`config/inertia.php` の `history.encrypt`）、2つのログイン画面を出すときに鍵を捨てさせる（`Inertia::clearHistory()`）。https か localhost でないと暗号化できず、ログインもリンクも、押しても画面が変わらない（スマホの実機で `http://192.168.…` を開いて試すこともできない。実機で見るときは https にする）
  * URL から直接開いた画面は、ブラウザ自身も保存していて「戻る」で見えるので、どの画面にも `Cache-Control: no-store` をつける（`bootstrap/app.php` の `cache.headers:no_store`）
  * 履歴の鍵はタブごとにあるので、ログアウトをほかのタブにも知らせて、鍵を捨ててログイン画面へ移らせる。合図が届かなかったタブ（ほかのサイトを見ていたなど）は、次に開いたときに人が変わっていたら鍵を捨てる（どちらも `resources/js/lib/protect-history.ts`）
  * 時間切れのあとに「ログアウト」などを押すと 419 になり、画面が残っていた。今の画面のデータだけを取り直し、ログインが切れていればログイン画面へ移る（同じファイル）。移ったことと、保存されていないことは、トーストで知らせる。切れていない人（「ログインしたままにする」の人や、会員登録の途中の人）は、入力が残ったまま（ログインと会員登録のパスワードだけは打ち直し）、もう一度押すことになるので、「もう一度操作してください」とトーストで知らせる
  * 時間切れの開発者が設定の画面（会社の人と同じ URL）を触ると、サーバーにはだれだったかがわからず、入れない `/login` に着く。開発者が使っていたタブなら `/developer/login` へ移す（同じファイル）。新しいタブで直接開いたときは、記録がないので `/login` に着く
  * `no-store` がつくのは、うまくいった返事（200 番台）だけ。エラーの画面にも、名前とメールアドレスが props に入るので、`bootstrap/app.php` の `withExceptions` でつける
  * ログアウトしたあとに「戻る」を押すと、その画面が「ログインしたあとの行き先」として記録され、次にログインした人が開けない画面（403）へ送られることがある。403 の画面に「ホームへ戻る」を置いた
  * 「戻る」で真っ白になる問題（`scrollRegions` のエラー）：Inertia 2.0.3 の不具合だったので、`@inertiajs/react` を 2.3.29 に上げた
  * パスワードを変えたら、ログイン中のほかの端末もログアウトさせる（`bootstrap/app.php` の `authenticateSessions()` と、`LogoutWhenPasswordChanged`）
* 11-3 で作ったもの：
  * エラーの画面（`pages/errors/error.tsx`）：403・404・429・500 で使う。`bootstrap/app.php` の `withExceptions` が、エラーの返事を差しかえる。開発中（`APP_DEBUG=true`）の 500 は、Laravel のくわしい画面のまま。419 は差しかえない（Inertia の画面にすると `protect-history.ts` が気づけない）。ボタンで送信したときのエラーも差しかえず、もとの画面のまま、`lib/toasts.ts` がトーストで知らせる（画面を替えると、入力した文字が消え、URL も送信専用のものに変わって読みこみ直せなくなる）。サーバーは、返事にヘッダー `X-Show-As-Toast` をつけて伝える
  * 確認メールのリンクの期限が切れていたら、403 の画面ではなく、メールを送り直せる画面へ移す（同じ `withExceptions`）
  * トースト（`components/ui/sonner.tsx`。部品は `sonner`）：うまくいった知らせは、コントローラーで `Inertia::flash('success', '停止しました。')` と書くと出る（`lib/toasts.ts`）。サーバーから送る失敗の理由や、気をつけてほしいことは、消えると見落とすので、トーストにせず画面の中に出す（`ResultMessage`）
* 11-4 で作ったもの：
  * メニューの中身は `lib/menu.ts` にまとめ、左のメニュー（PC）と下のタブ（スマホ。`components/app/bottom-tabs.tsx`）の両方で使う。**画面を足すときは、`menuFor()` に1回書けば両方に出る**。タブに出すのは、もうある画面だけ（営業：ホーム・自分、管理者：ホーム・社員、開発者：会社・止めたアドレス・自分）。管理者の「自分の設定」とログアウトは、右上の名前から開く
  * 会社設定の画面（Task 21〜23）を作ったら、管理者のタブの「社員」を「設定」に替える（画面モックの1章）
  * 自分の設定（プロフィール・パスワード）を日本語にした。メールアドレスは、変えたときだけ送る（いつも送ると、古い画面で名前だけを直したときに、前のアドレスに戻る）。確認メールを送れなかったときは、画面の中に出す
  * 開発者の「会社」を、画面モックの15章の並べ方にした。画面の見出しは `components/heading.tsx`
  * トーストは、スマホでは下のタブの上に出す（高さは `app.css` の `--toast-bottom`）
* 開発者用のログイン画面（`pages/developer/login.tsx`）はもう作ってある。「ログインしたままにする」が効かない問題と、パスワードの再設定の画面から開発者用のログイン画面へ戻れない問題は、11-1 で直した
* [ ] **Step 1:** テスト：各画面が正しい Inertia コンポーネントを返す。存在しない URL で `errors/error`（`bootstrap/app.php` の例外処理で Inertia の画面を返す）
* [ ] **Step 2:** FAIL → 画面を作る（03 の 2〜5章）→ PASS、`sail npm run build` が通る。Mailpit（http://localhost:8025）で確認メールが日本語で届くのを目で見る → コミット「ログインまわりの画面」

## ③ 案件

### Task 12: お客さんの登録と自動のやること

**Files:** `app/Actions/Cases/{CreateAutoTodos,CreateCustomerCase}.php`、`app/Http/Requests/StoreCustomerCaseRequest.php`、`app/Http/Controllers/CustomerCaseController.php`、`resources/js/pages/cases/create.tsx`、Test: `tests/Feature/Cases/{CreateCaseTest,CreateAutoTodosTest}.php`

**Interfaces:**

- Produces:
  - `CreateAutoTodos::handle(CustomerCase $case, string $key): Collection<Todo>`：`config("status_todos.$key")` の titles ごとに1件。日数は config の days（全社共通）。期限は from が viewing\_date なら内見日 ＋ days、それ以外は今日 ＋ days（unit が months なら addMonthsNoOverflow）。source は key が form\_submitted なら form、ほかは auto。auto\_key は config の auto\_key
  - `CreateCustomerCase::handle(User $by, array $data): CustomerCase`
- ルート：`GET /cases/create`、`POST /cases`

入力チェック：nickname 必須・50文字まで、referral\_source 50文字まで、assignee\_ids 必須で1人以上・同じ会社の active な社員、primary\_assignee\_id 必須で assignee\_ids の中、budget 0〜10,000,000 の整数、area・layout・move\_in\_timing 255文字まで、must\_haves・memo 2,000文字まで。営業も自分を外せる（0人にはできない）。

登録したあとは案件詳細へ移す（行き先は Task 16-1 でつなぐ）。自分を担当に入れずに登録した営業は、案件詳細を見られず 403 になるので、Task 16 のあともホームへ移す。

1つのトランザクションで：案件（hearing、last\_action\_at 今）、担当者、希望条件（どれか入っていれば）、履歴（from null → hearing）、自動のやること `hearing`、Audit `case.created`。

- [x] **Step 1:** テスト：
  - 登録で上のものが全部でき、やること「希望条件を聞く」の期限が翌日
  - 希望条件が空なら customer\_wishes は0行
  - ほかの会社の社員は担当にできない（`assignee_ids.0`）、primary\_assignee\_id が assignee\_ids にないとエラー
  - `moved_in` は1か月後（1/31 → 2/28）、`contract` で2件、`viewing_followup` は内見日の翌日、`form_submitted` は source form
- [x] **Step 2:** FAIL → 作る → PASS。画面（03 の 7章）→ コミット「お客さんの登録と自動のやること」

### Task 13: ステータスと内見日を変える

**Files:** `app/Actions/Cases/{ChangeCaseStatus,SetViewingDate}.php`、`app/Exceptions/ViewingDateChangedException.php`、`app/Policies/CustomerCasePolicy.php`（`update` だけ）、`app/Http/Controllers/CaseStatusController.php`、FormRequest 2つ、Test: `tests/Feature/Cases/ChangeStatusTest.php`

**Interfaces:**

- Consumes: `CreateAutoTodos`
- Produces:
  - `ChangeCaseStatus::handle(CustomerCase $case, CaseStatus $to, ?User $by, ?string $note = null, ?string $todoKey = null, ?CarbonImmutable $viewingDate = null, ?CarbonImmutable $viewingDateSeen = null, ?CaseStatus $statusSeen = null): bool`：変えたら true、今と同じなら何もせず false。履歴を1行、last\_action\_at 今、Audit `case.status_changed`。自動のやることは `$todoKey` があればそのキー、なければ to に合わせて：hearing→hearing、proposal→proposal、viewing→（内見日があれば viewing\_followup、なければ viewing\_schedule）、screening→screening、contract→contract、moved\_in→moved\_in、applying→なし。viewing のとき `$viewingDate` を viewing\_date に入れる（空なら、前の内見日も空にし、`removeViewingFollowup()` を呼ぶ。画面では、今の内見日が今日以降なら、最初から入れておく）。viewing のとき、画面を開いたときの内見日（`$viewingDateSeen`）が、ロックして読み直した今の内見日とちがえば、何も変えずに `ViewingDateChangedException`（入れる日付が今と同じなら進める）。Task 28・31 も使う。同時に押されたとき、申込みなど案件にひもづく行を先に足すと、お互いを待ち合って片方がエラーになる（デッドロック）。使う側は、同じトランザクションの最初に案件を `lockForUpdate()` する
  - `SetViewingDate::handle(CustomerCase $case, User $by, ?CarbonImmutable $date, ?CarbonImmutable $seen): bool`：内見日を変えたら true、同じ日付なら何もせず false。`$seen`（画面を開いたときの内見日）が今とちがえば `ViewingDateChangedException`。新しい日付が入ったら `viewingFollowup()`（下）を呼ぶ。空になったら `removeViewingFollowup()`（下）を呼び、「内見」の案件なら `createMissing()`（下）を呼ぶ。Audit `case.updated` と `touchLastAction()`
  - `CreateAutoTodos::viewingFollowup(CustomerCase $case, ?CarbonImmutable $dateBefore): void`：変える前の内見日（`$dateBefore`）が今日以降なら、終わっていない viewing\_followup の期限を動かす。過ぎているか、なければ作る（内見が延びたり、内見日を先に入れてから「内見」に進めたりしても2件にならないように）。同じ日付のままなら、過ぎていても同じ内見として扱い、完了済みなら作らない。上の2つが使う
  - `CreateAutoTodos::createMissing(CustomerCase $case, string $key): void`：そのキーのやることのうち、終わっていない同じ文言のものがなければ作る（ステータスを行き来しても増えないように）。上の2つが使う。いつも足す `handle()` は、案件の登録（Task 12）と、申込みごとに要るやること（Task 28〜30）で使う
  - `CreateAutoTodos::removeOpen(CustomerCase $case, string $key): void`：そのキーの自動のやることのうち、終わっていないものを消す（「入居済み」から戻したときに使う）
  - `CreateAutoTodos::removeViewingFollowup(CustomerCase $case, ?CarbonImmutable $dateBefore): void`：内見日が空になったとき、終わっていない viewing\_followup を消す。変える前の内見日が過ぎていたら（もう終わった内見）、残す。上の2つが使う
  - `CustomerCasePolicy::update(User $user, CustomerCase $case): Response`：管理者か担当者。担当でない営業は 403、ほかの会社は 404（このルートで要るので、Task 15 から先に持ってきた）
- ルート：`PUT /cases/{case}/status`（to は manualTargets だけ、status\_seen（画面を開いたときのステータス。今とちがえば `CaseChangedException`。選んだものがもう今のステータスなら止めない）、note、viewing\_date、viewing\_date\_seen。もう「内見」だったときは、内見日だけを `SetViewingDate` で保存する（空なら何もしない）。`ViewingDateChangedException` なら、例外が自分で `status` に `viewing-date-changed` を入れて元の画面に戻す）、`PUT /cases/{case}/viewing-date`（viewing\_date、viewing\_date\_seen。どちらも必ず送る。空でもよい）

* [x] **Step 1:** テスト：
  - proposal → viewing（内見日なし）で「内見の日程を決める」、内見日 12/20 ありなら「内見の感想を聞く」期限 12/21
  - 今と同じステータスでは false で、履歴もやることも増えない（2回続けて送っても1件）
  - 画面のルートで `to=screening`・`to=applying` はエラー（もとの画面に戻る）
  - 前の段階（screening → proposal）にも `$todoKey` 付きで戻せ、note が履歴に残る
  - これからの内見日を入れ直すと、終わっていない感想のやることの期限が動く（終わっていれば、もう1件できる）。同じ日付なら何もしない
  - もう「内見」の案件に内見日つきで送ると、内見日だけが保存される。空で送っても、入っている内見日は消えない
  - 画面を開いたあとに、ほかの人が内見日を変えていたら、ステータスも内見日も変えずに知らせる
  - 内見日を空にすると、終わっていない「内見の感想を聞く」が消える。もう終わった内見の分は消えず、次の内見日を入れても動かない
* [x] **Step 2:** FAIL → 作る（`DB::transaction` の中で `lockForUpdate()` して読み直す）→ PASS → コミット「ステータスと内見日」

### Task 14: 基本情報・希望条件・担当者を直す

**Files:** `app/Actions/Cases/{UpdateCaseBasics,AddCustomerWish,SyncAssignees}.php`、`app/Support/CaseVersion.php`、`app/Exceptions/CaseChangedException.php`、FormRequest 3つと部品 `HasCaseFields`（登録と同じ決まりを使う）、Test: `tests/Feature/Cases/EditCaseTest.php`

**Interfaces:**

- Produces: `UpdateCaseBasics::handle(CustomerCase $case, User $by, array $data, string $version): bool`（nickname・referral\_source・memo）、`AddCustomerWish::handle(CustomerCase $case, User $by, array $data, string $version): bool`、`SyncAssignees::handle(CustomerCase $case, User $by, array $userIds, string $primaryId, string $version): bool`。変えたら true、今と同じなら何もせず false。どれも Audit `case.updated`。`touchLastAction()` は希望条件だけ（01 の「最後の対応」）
- `CaseVersion::basics/wish/assignees(CustomerCase $case): string`：画面を開いたときの合い札。今とちがえば `CaseChangedException`（元の画面に戻し、`status` に `case-changed`）
- ルート：`PUT /cases/{case}`、`POST /cases/{case}/wishes`、`PUT /cases/{case}/assignees`。営業が自分を外したら、ホームへ移す

* [x] **Step 1:** テスト：希望条件を保存すると行が増え古い行は残る。担当を付け替えても主担当はちょうど1人。0人・主担当が選んだ人の中にない、はエラー。営業も自分を外せて、外れたあとは 403。古い画面からの保存では何も変わらない。2回続けて送っても1回分
* [x] **Step 2:** FAIL → 作る → PASS → コミット「案件の編集」

### Task 15: 見られる人と削除

**Files:** `app/Policies/CustomerCasePolicy.php`、`app/Models/CustomerCase.php`、`app/Actions/Cases/{DeleteCustomerCase,RestoreCustomerCase}.php`、`app/Http/Controllers/DeletedCaseController.php`、`app/Console/Commands/PurgeDeletedCases.php`、`app/Console/Commands/Concerns/PurgesOneByOne.php`、`resources/js/pages/cases/deleted.tsx`、`routes/{web,console}.php`、Test: `tests/Feature/Cases/DeleteCaseTest.php`

**Interfaces:**

- Produces: `CustomerCasePolicy::view/delete/restore(User $u, CustomerCase $c): Response`（admin か担当者。`update` は Task 13 で作った）。案件にぶら下がる操作（やること・連絡・見積もり・申込み）はすべて案件の `update` で確かめる
- `CustomerCase::visibleTo(User $user)`：見てよい案件だけにしぼる検索の部品（Policy と同じ決まり。Task 19 の一覧でも使う）
- `DeleteCustomerCase::handle(CustomerCase $case, User $by): void`（deleted\_by と SoftDelete、Audit `case.deleted`）、`RestoreCustomerCase::handle(CustomerCase $case, User $by): bool`（Audit `case.restored`。もう戻っていたら何もせず false）
- コマンド `cases:purge`（30日たったものを forceDelete、1件ごとに Audit `case.purged`（user null））。毎日 3:00
- ルート：`DELETE /cases/{case}`、`GET /cases/deleted`、`POST /cases/{case}/restore`

* [x] **Step 1:** テスト：担当でない営業は 403、管理者は開ける、ほかの会社は 404。削除すると URL で開いても 404。一覧には見てよい案件だけが出る。戻すと、やることなども元のまま。30日たったものは purge で消え、やること・申込みも消え、audit\_logs は残る。30日たっていないものは残る
* [x] **Step 2:** FAIL → 作る → PASS → コミット「見られる人と削除」

### Task 16: 案件詳細の画面

大きいので、見る画面（16-1）と、直す操作（16-2）の2つの PR に分ける。

#### Task 16-1: 見る画面

**Files:** `app/Support/{CaseDetails,DisplayDate}.php`、`CustomerCaseController@show`、`resources/js/pages/cases/show.tsx`、`resources/js/components/app/case-details/`（欄ごとの部品）、`resources/js/types/case.ts`、Test: `tests/Feature/Cases/ShowCaseTest.php`

**Interfaces:**

- Produces: `CaseDetails::props(CustomerCase $case): array`。モデルをそのまま渡さず、画面で使う項目だけを書く（申込みの `answers` と `form_token` は DB からも読まない）
  - props：`case`（呼び名・紹介元・メモ・status・viewing\_date・has\_new\_contact）、`statuses`（7つの value と label）、`assignees`（主担当が先）、`wishes`（新しい順。いちばん上が今の条件）、`statusHistories`（新しい順）、`openTodos`（期限の早い順、期限なしは最後）、`completedTodos`、`messages`、`applications`、`costEstimates`
- `DisplayDate::date` / `dateTime`：画面に出す日付の形（03 の 1章）
- 開くたびに Audit `case.viewed`
- ルート：`GET /cases/{case}`（`->can('view', 'case')`）。`GET /cases/deleted` より下に書く（上に書くと、`deleted` が案件の id として探されて 404 になる）
- お客さんを登録したあとの行き先を、案件詳細に変える。自分を担当から外した営業は、ホームのまま

* [x] **Step 1:** テスト：見てよい人、`cases/show` を返す、statusHistories が新しい順、audit\_logs に case.viewed が1行、申込みの個人情報を送らない、件数が増えても DB に聞く回数が増えない
* [x] **Step 2:** 画面（03 の 8章）。どの欄も見るだけ。操作のボタンは、つなぐ Task で足す（押しても何も起きないボタンは出さない）→ PASS、build → コミット「案件詳細の見る画面」

#### Task 16-2: 直す操作

**Files:** `app/Support/{CaseDetails,AssignableMembers}.php`、`CustomerCaseController@show`、`resources/js/components/app/edit-dialog.tsx`、`resources/js/hooks/{use-edit-dialog,use-return-focus}.ts`、`resources/js/components/app/case-details/{case-menu,status-dialog,viewing-date-dialog,wish-dialog,assignee-dialog}.tsx`、`resources/js/components/app/case-fields/`（お客さんの登録と共通の入力欄）、Test: `tests/Feature/Cases/ShowCaseTest.php`

**Interfaces:**

- props に足す：`members`（`AssignableMembers::for`。担当に選べる社員）、`manualTargets`、`can`（update・delete）、`canSeeAllCases`、`versions`（basics・wish・assignees。`CaseVersion` で作る。**必ずほかのデータを読むより先に作る**）、`status`（session の値。`viewing-date-changed` と `case-changed` のときの文は 03 の 8章）、`case.viewing_date_seen`（今の内見日 `YYYY-MM-DD`）、`case.viewing_date_input`（「内見」に進めるときに欄に入れる日付。過ぎていれば null）
- `useEditDialog` と `EditDialog`：開け閉め・保存・保存できなかったときの決まりを1か所にまとめたもの。Task 17 からの入力のダイアログでも使う

* [x] **Step 1:** テスト：画面に渡した合い札で保存でき、古い合い札では止まる。session の `status` が画面に渡る。読んでいる途中でほかの人が変えても、上書きできない
* [x] **Step 2:** ステータス、内見日の変更、基本情報、希望条件、担当者、削除の確認 → PASS、build → コミット「案件詳細で直す」

### Task 17: やること

**Files:** `app/Actions/Cases/{AddTodo,SetTodoCompleted,UpdateTodo,DeleteTodo,LockTodo}.php`、`app/Policies/TodoPolicy.php`、`app/Http/Controllers/TodoController.php`、FormRequest 4つ、`resources/js/lib/requests.ts`（送っている途中かどうかを数える）、`resources/js/components/app/{todo-list,todo-add-form,todo-dialogs}.tsx`、`resources/js/hooks/use-todo-editing.ts`、Test: `tests/Feature/Cases/TodoTest.php`

**Interfaces:**

- Produces: `AddTodo::handle(CustomerCase $case, User $by, string $title, ?string $dueDate): Todo`、`SetTodoCompleted::handle(Todo $todo, User $by, bool $completed): bool`（変えたら true）、`UpdateTodo::handle(Todo $todo, User $by, array $data, string $version): bool`（自動のやることは期限だけ。予定がずれたときはここで直す。`$version` は `CaseVersion::todo()`）、`DeleteTodo::handle(Todo $todo, User $by, string $version): void`（手で足したものだけ。`TodoPolicy::delete`）。案件の `touchLastAction()` は、足したときと完了にしたときだけ
- ルート：`POST /cases/{case}/todos`、`PATCH /todos/{todo}`、`PUT /todos/{todo}/completion`、`DELETE /todos/{todo}`

* [x] **Step 1:** テスト：追加で source manual・created\_by。完了で completed\_at、2回続けても変わらず、未完了に戻すと null。期限なしでも追加できる。title が空・100文字超はエラー。自動のやることは消せない（403）。担当でない営業は 403、ほかの会社のやることは 404
* [x] **Step 2:** FAIL → 作る → PASS。案件詳細につなぐ（未完了は期限順、完了は「完了したもの」にたたむ）→ コミット「やること」

### Task 18-1: 連絡の記録

定型文は、差し込む物件の画面（Task 25）がまだないので、18-2 として Task 25 のあとに作る。

**Files:** `app/Actions/Cases/{RecordMessage,UpdateMessage,DeleteMessage,UndoReply,LockMessage}.php`、`app/Policies/MessagePolicy.php`、`app/Http/Controllers/MessageController.php`、FormRequest 2つ（決まりは `Concerns/HasMessageFields.php`）、`resources/js/components/app/{contact-buttons,radio-row}.tsx`、`resources/js/components/app/case-details/{message-panel,message-dialogs}.tsx`、`resources/js/hooks/{use-message-editing,use-rescue-focus}.ts`、Test: `tests/Feature/Cases/MessageTest.php`

**Interfaces:**

- Produces:
  - `RecordMessage::contact(CustomerCase $case, User $by, ?string $body): Message`、`reply(CustomerCase $case, User $by): array{Message, bool}`（2つ目は、印を外したら true）、`memo(CustomerCase $case, User $by, array $data): Message`。行の中身は 02 の messages の表。どれも `touchLastAction()`
  - `UpdateMessage::handle(Message $message, User $by, array $data): void`、`DeleteMessage::handle(Message $message, User $by): void`、`UndoReply::handle(Message $message, User $by): bool`（「返信した」を消して印を戻す。あとからだれかが返信していたら、印はつけずに false。前の日時のメモは返信と数えない）。どれも `touchLastAction()` はしない
  - `MessagePolicy::update/delete`（案件を変えてよい人のうち、`Message::isWrittenBy()` の人だけ）
  - `contact-buttons.tsx`：「連絡あり」「返信した」。ホーム（Task 20）でも使う
- ルート：`POST /cases/{case}/messages`（`kind` は `contact`・`replied`・`memo`）、`PATCH /messages/{message}`、`DELETE /messages/{message}`、`DELETE /messages/{message}/reply`（元に戻す）

* [x] **Step 1:** テスト：contact で has\_new\_contact true（文面なしなら body「連絡あり」）、replied で false、memo は body 必須で has\_new\_contact を変えない。ほかの人の記録・自動の記録は直せない（403）。元に戻すと印が戻る。あとからだれかが返信していたら戻らない
* [x] **Step 2:** FAIL → 作る → PASS。案件詳細につなぐ → コミット「連絡の記録」

### Task 19: 急ぎ順の点数とホームの一覧

**Files:** `app/Support/{UrgencyScore,HomeQuery,HomeCase}.php`、Test: `tests/Unit/UrgencyScoreTest.php`、`tests/Feature/HomeQueryTest.php`

**Interfaces:**

- Produces:
  - `UrgencyScore::for(CustomerCase $case, CarbonImmutable $now): int`（`openTodos` を読み込み済みの前提）
  - `UrgencyScore::reasons(CustomerCase $case, CarbonImmutable $now): list<string>`（`overdue`・`new_contact`・`due_today`・`stale`・`no_assignee`。画面の印。`assignees` も読み込み済みの前提）
  - `UrgencyScore::idleDays(CustomerCase $case, CarbonImmutable $now): int`：最後の対応からたった日数（24時間で1日。端数は切り捨て）
  - `HomeQuery::for(User $user, string $scope = 'mine', ?string $q = null): Collection<HomeCase>`：scope は `mine`・`all`（all は admin だけ。営業が送っても mine）。q がなければ moved\_in を出さない（期限が今日か過ぎたやることがあるか、「連絡あり」のときは出す）。点数の高い順、同じなら一番早い期限が早い順、期限なしは後ろ。それも同じなら登録した順。q の `%` と `_` は、ただの文字として探す。`no_assignee` は active な担当者が0人のとき（admin の all に出る）
  - `HomeCase`：一覧の1行分（`case`・`urgency`・`reasons`・`nextTodo`・`idleDays`）。計算した値を案件のモデルに足すと、あとで保存したときに「そんな列はない」というエラーになるので、別の入れ物にする

* [x] **Step 1:** テストを書く（保存しない案件を組み立てる `fakeCase()` を `tests/TestCase.php` のメソッドとして置く）：
  - 期限切れ＋連絡あり＋審査 → 110
  - 完了済みのやることは数えない
  - 12/14 23:30 に期限 12/14 → +30（期限切れではない）
  - last\_action\_at がちょうど72時間前 → +10、71時間59分前 → 0。入居済みは、何日たっても 0
  - 営業は担当の案件だけ、管理者の all は会社全部、moved\_in と削除済みは出ない、q で呼び名の部分一致、シーダーの田中さんが一番上
  - 案件20件でも SQL の回数が変わらない（openTodos・assignees は with で読む）
* [x] **Step 2:** FAIL → 作る → PASS → コミット「急ぎ順の点数」

### Task 20: ホームの画面

**Files:** `app/Http/Controllers/HomeController.php`、`app/Support/HomePage.php`（画面に渡す項目を選ぶ）、`resources/js/pages/home/index.tsx`、`resources/js/components/app/case-row.tsx`、`resources/js/hooks/{use-home-filter,use-fresh-page}.ts`、Test: `tests/Feature/HomePageTest.php`

**Interfaces:**

- Consumes: `HomeQuery`、Task 17・18 のルート
- ルート：`GET /`（名前は `home`。`?scope=all&q=`）。前の `/dashboard` はなくす。行を開いたときの中身（やること・最近の連絡3件）は最初の props に入れる
- 「初期費用を計算」「計算する」のボタンは、行き先の画面ができる Task 27 で足す
- 一覧の下に、今のホームにある「削除したお客さん」のリンクを残す

* [x] **Step 1:** テスト：`home/index` を返し、cases が田中さんから。営業が `scope=all` を送っても自分の分だけ。案件0件の会社では cases が空
* [x] **Step 2:** 画面（03 の 6章）→ PASS。田中さんの期限切れを完了にして並びが変わるのを目で見る。スマホの幅（375px）でも見る → コミット「ホームの画面」

## ④ お金と物件

### Task 21: 会社設定（会社情報・計算ルール）

**Files:** `app/Http/Controllers/Settings/{CompanyController,RuleController}.php`、FormRequest、`resources/js/pages/settings/{layout,company,rules}.tsx`、Test: `tests/Feature/Settings/SettingsTest.php`

**Interfaces:**

- ルートは `routes/web.php` の会社の画面のグループ（`['auth','verified','can-use-app','company-member']`）に書く。URL が `settings/…` でも、`routes/settings.php`（自分の設定）には書かない（Task 8。`RouteProtectionTest` が確かめる）
- ルート（admin だけ）：`GET|PUT /settings/company`、`GET|PUT /settings/rules`、`POST /settings/rules/example`（例の計算を返す。Task 24 の後でつなぐ）
- Produces: 設定の枠 `settings/layout`（5つのタブ。03 の 14章）。社員の画面に仮に置いた会社コードと「作り直す」（Task 10）を、会社情報の画面へ移す

入力チェック：brokerage\_fee\_months 0〜2、tax\_rate 0〜30、next\_next\_month\_from\_day null か 1〜31、form\_link\_expire\_days 1〜30。

- [ ] **Step 1:** テスト：管理者が保存できる、営業は 403、範囲外はエラー
- [ ] **Step 2:** FAIL → 作る → PASS → コミット「会社設定」

### Task 22: 保証会社と固定費用

**Files:** `app/Http/Controllers/Settings/{GuaranteeCompanyController,FixedFeeController}.php`、FormRequest、`resources/js/pages/settings/fees.tsx`、Test: `tests/Feature/Settings/FeeTest.php`

**Interfaces:**

- ルート（admin だけ）：`/settings/guarantee-companies` と `/settings/fixed-fees` に store・update、`POST …/{id}/toggle`（is\_active）、`POST /settings/fixed-fees/reorder`（id（ULID）の並び）。画面は `GET /settings/fees`

入力チェック：金額（min\_amount・fixed\_amount・固定費用の amount）は 0〜10,000,000 の整数、initial\_rate は 0〜999.99。

* [ ] **Step 1:** テスト：保証会社は initial\_rate と fixed\_amount のどちらか一方だけ。is\_default を true にするとほかは false（DB のユニーク制約で、true は会社に1つだけ。トランザクションの中で、先にほかを false にしてから true にする）。止めたものは計算画面の選択肢に出ない。並べ替えで sort\_order が変わる。営業は 403
* [ ] **Step 2:** FAIL → 作る → PASS → コミット「保証会社と固定費用」

### Task 23: 管理会社

**Files:** `app/Http/Controllers/ManagementCompanyController.php`、FormRequest、`resources/js/pages/settings/management-companies.tsx`、`resources/js/components/app/management-company-sheet.tsx`、Test: `tests/Feature/ManagementCompanyTest.php`

**Interfaces:**

- ルート：`GET /settings/management-companies`（admin）、`POST /management-companies`・`PUT /management-companies/{id}`（営業も可。物件の画面のシートから使う）、`POST /management-companies/{id}/toggle`（admin）

* [ ] **Step 1:** テスト：apply\_method が web なら apply\_url、email なら email、fax なら fax が必須。止めた管理会社は物件の選択肢に出ないが、登録済みの物件には残る。ほかの会社のものは 404
* [ ] **Step 2:** FAIL → 作る → PASS → コミット「管理会社」

### Task 24: 初期費用の計算（中の処理）

**Files:** `app/Support/{InitialCostCalculator,CostLine}.php`、Test: `tests/Unit/InitialCostCalculatorTest.php`

**Interfaces:**

- Produces:
  - `final class CostLine { public function __construct(public ?string $code, public string $name, public int $amount, public ?string $calcNote = null, public bool $isManual = false) }`
  - `InitialCostCalculator::calculate(Property $property, CarbonImmutable $moveIn, CompanySetting $setting, ?GuaranteeCompany $guarantee, iterable $fixedFees): array{lines: list<CostLine>, total: int}`
- 金額の端数は `Rounding::apply()` で円にする。渡すのは、この計算の中で bcmath が作った文字だけにする（画面の入力をそのまま渡さない）。おかしな金額は、入口の FormRequest で先に止める（Task 22・25・26）
- 計算のしかたと並び順は 01 の 8章と 02 の cost\_estimate\_items の code の順。項目名：「日割り家賃（4/15〜4/30）」「日割り共益費（4/15〜4/30）」「翌月分家賃」「翌月分共益費」「翌々月分家賃」「翌々月分共益費」「敷金」「礼金」「仲介手数料（税込）」「保証料（〇〇保証）」と固定費用の name。calc\_note は「80,000 × 16/30」の形（仲介手数料は「80,000 × 1.00か月 × 1.10」、保証料は「85,000 × 50%」、最低金額のときは「最低金額」）

* [ ] **Step 1: テストを書く**

```php
// tests/Unit/InitialCostCalculatorTest.php（app() を使うので Tests\TestCase を継承する）
class InitialCostCalculatorTest extends TestCase
{
    // 田中さんの初期費用は457,332円
    public function test_tanaka_initial_cost_is_457332_yen()
    {
        $property = Property::factory()->make(['rent' => 80000, 'common_fee' => 5000, 'deposit' => 80000, 'key_money' => 80000]);
        $setting = CompanySetting::factory()->make([
            'brokerage_fee_months' => '1.00', 'tax_rate' => '10.00', 'proration_method' => ProrationMethod::DaysInMonth,
            'prorate_common_fee' => true, 'rounding' => Rounding::Floor, 'next_next_month_from_day' => 20,
        ]);
        $guarantee = GuaranteeCompany::factory()->make(['name' => '〇〇保証', 'initial_rate' => '50.00',
            'base' => GuaranteeBase::RentAndCommonFee, 'min_amount' => 20000, 'fixed_amount' => null]);
        $fees = [FixedFee::factory()->make(['code' => 'fire_insurance', 'name' => '火災保険（2年）', 'amount' => 20000, 'sort_order' => 1]),
                 FixedFee::factory()->make(['code' => 'key_exchange', 'name' => '鍵交換', 'amount' => 16500, 'sort_order' => 2])];

        $r = app(InitialCostCalculator::class)->calculate($property, CarbonImmutable::parse('2027-04-15'), $setting, $guarantee, $fees);

        $this->assertSame([
            'prorated_rent' => 42666, 'prorated_common_fee' => 2666, 'next_rent' => 80000,
            'next_common_fee' => 5000, 'deposit' => 80000, 'key_money' => 80000,
            'brokerage_fee' => 88000, 'guarantee_fee' => 42500, 'fire_insurance' => 20000, 'key_exchange' => 16500,
        ], collect($r['lines'])->pluck('amount', 'code')->all());
        $this->assertSame(457332, $r['total']);
    }
}
```

あわせて：4/20 入居なら翌々月分の2行が出る。fixed\_30 で 1/15 入居なら 80,000 × 17/30 → 45,333。days\_in\_month で 1/15 入居なら 80,000 × 17/31 → 43,870。保証料が最低金額を下回ると min\_amount。fixed\_amount の保証会社はその額。保証会社なし（null）なら保証料の行なし。1日入居なら日割り家賃は家賃と同じ。共益費0円なら共益費の行は出ない。round・ceil でもそれぞれ1件。

- [ ] **Step 2:** FAIL → 作る → PASS → コミット「初期費用の計算」。会社設定の例（Task 21）をつなぐ

### Task 25: 物件

**Files:** `app/Actions/Properties/SaveProperty.php`、`app/Http/Controllers/PropertyController.php`、`app/Http/Requests/PropertyRequest.php`、`resources/js/pages/properties/{index,form}.tsx`、Test: `tests/Feature/PropertyTest.php`

**Interfaces:**

- Produces: `SaveProperty::handle(User $by, array $data, ?Property $property = null): Property`（deposit\_unit・key\_money\_unit が `months` なら 家賃 × か月 を `Rounding::Floor` で円に）
- ルート：`/properties` に index（`?q=`、20件ずつ、新しい順）・create・store・edit・update・destroy（申込みがあれば 422「申込みに使われている物件は削除できません」）

入力チェック：name 必須、rent 必須の 0〜10,000,000 の整数、common\_fee・deposit・key\_money は 0〜10,000,000 の整数（か月なら 0〜12 の小数1桁）、area\_sqm 0〜9999.99、management\_company\_id は同じ会社の is\_active なもの。

- [ ] **Step 1:** テスト：登録・更新、敷金「1か月」で 80,000 が保存される、検索・ページ送り、ほかの会社の物件は 404、ほかの会社の管理会社は選べない、申込みのある物件は消せない
- [ ] **Step 2:** FAIL → 作る（03 の 9・10章）→ PASS → コミット「物件」

### Task 18-2: 管理会社への定型文

**Files:** `app/Actions/Cases/RecordTemplateCopy.php`、`app/Support/TemplateMessage.php`、定型文の Controller と画面、Test: `tests/Unit/TemplateMessageTest.php`、`tests/Feature/Cases/TemplateTest.php`

**Interfaces:**

- Produces:
  - `TemplateMessage::build(string $type, CustomerCase $case, Property $property, User $by): string`（type は `vacancy`・`application`・`screening`。文面は 01 の 7章）
  - `RecordTemplateCopy::handle(CustomerCase $case, Property $property, User $by, string $type, Counterpart $to): Message`
- ルート：`GET /cases/{case}/templates/{type}?property=`（文面を返す）、`POST /cases/{case}/templates/{type}/copied`

* [ ] **Step 1:** テスト：TemplateMessage の空室確認の全文が 01 の文面と同じ（会社名・名前・物件名・部屋番号が入る）。コピーで counterpart management\_company の送信の記録が1件
* [ ] **Step 2:** FAIL → 作る → PASS。案件詳細につなぐ → コミット「管理会社への定型文」

### Task 26: 見積もりの保存と送る文面

**Files:** `app/Actions/Costs/{SaveCostEstimate,MarkEstimateSent}.php`、`app/Support/CostMessage.php`、`app/Policies/CostEstimatePolicy.php`、`app/Http/Controllers/CostEstimateController.php`、Test: `tests/Feature/Costs/SaveEstimateTest.php`、`tests/Unit/CostMessageTest.php`

**Interfaces:**

- Consumes: `InitialCostCalculator`
- Produces:
  - `SaveCostEstimate::handle(CustomerCase $case, User $by, array $data): CostEstimate`（$data：property\_id・move\_in\_date・guarantee\_company\_id・type・lines `[{code,name,amount,calc_note,is_manual}]`）。lines は1〜50行（`array|min:1|max:50`）、amount は -10,000,000〜10,000,000 の整数（値引きはマイナス）。total はサーバーで lines の合計にする。合計がマイナスなら FormRequest の `after()` でエラー「合計が0円より少なくなっています」（total の列は unsigned なので、保存の前に止める）。property\_name に「物件名 部屋番号」。`touchLastAction()`
  - `MarkEstimateSent::handle(CostEstimate $e, User $by): void`：sent\_at が空のときだけ入れ、連絡（channel app・out・customer・is\_auto・body「初期費用（概算）を送りました：合計 457,332円」）を1件。2回目は何もしない
  - `CostMessage::build(CostEstimate $e): string`（文面は 01 の 8章。明細は「項目名　金額円」を1行ずつ）
- ルート：`POST /estimates/preview`（計算だけ。JSON で lines と total）、`POST /cases/{case}/estimates`、`POST /estimates/{estimate}/sent`

* [ ] **Step 1:** テスト：保存で見積もり1行と明細10行。画面から違う total を送っても lines の合計。手で直した行は is\_manual。51行・合計がマイナスになる値引きはエラー。担当でない営業は 403、ほかの会社の見積もりは 404。sent を2回呼んでも連絡は1件。CostMessage の全文を田中さんの例で比べる
* [ ] **Step 2:** FAIL → 作る → PASS → コミット「見積もりの保存と文面」

### Task 27: 初期費用の画面

**Files:** `resources/js/pages/estimates/create.tsx`、`resources/js/components/app/{money,cost-lines-editor,send-panel}.tsx`、`CostEstimateController@create`、Test: `tests/Feature/Costs/EstimatePageTest.php`

**Interfaces:**

- ルート：`GET /estimates/create?property=&case=`
- ホーム（Task 20）に、「初期費用を計算」と、開いた行の「計算する」のボタンを足す
- props：is\_active の保証会社（is\_default が先頭）、固定費用（default\_on の印）、見られる案件の一覧、選ばれた物件と案件、初期の入居日（来月1日）、初期の種類（案件が contract なら final）

* [ ] **Step 1:** テスト：`estimates/create` を返し、props が上のとおり。営業の案件一覧は担当の分だけ
* [ ] **Step 2:** 画面（03 の 11章）。入力を変えたら 0.3秒待って preview を呼ぶ。「コピーする」「LINE で開く」「メールで送る」「送ったことにする」で sent を呼ぶ → PASS。田中さんの例で 457,332円 が出るのを目で見る → コミット「初期費用の画面」。**ここで不動産会社にデモを見せ、保証会社・固定費用・計算ルールの実際の値を聞く（ユーザーに伝える）**

## ⑤ 申込みと通知

### Task 28: 申込みへ進める・URL・送付・取り消し

**Files:** `app/Actions/Applications/{StartApplication,IssueFormLink,MarkApplicationSent,CancelApplication}.php`、`app/Policies/ApplicationPolicy.php`、`app/Http/Controllers/ApplicationController.php`、Test: `tests/Feature/Applications/StartApplicationTest.php`

**Interfaces:**

- Consumes: `ChangeCaseStatus`、`CreateAutoTodos`（`StartApplication`・`MarkApplicationSent` は、最初に案件を `lockForUpdate()` する。理由は Task 13）
- Produces:
  - `StartApplication::handle(CustomerCase $case, Property $property, User $by): Application`：物件に管理会社がなければ `ValidationException`（property\_id「物件に管理会社を登録してください」）。method は管理会社の apply\_method を写す。status preparing。email・fax なら `IssueFormLink` も呼ぶ。案件を applying に（`ChangeCaseStatus`、applying では自動のやることを作らない）。自動のやること `apply_form_email_fax` か `apply_form_web`。Audit `application.created`
  - `IssueFormLink::handle(Application $app, User $by): string`：`canIssueLink()` でなければ 422。form\_token を作り直し、form\_expires\_at、status awaiting\_form（answers は残す）、URL `route('apply.show', $token)` を返す
  - `MarkApplicationSent::handle(Application $app, User $by): void`：web は preparing から、email・fax は form\_submitted から。status sent・sent\_at、案件を screening（`ChangeCaseStatus`）。Audit `application.status_changed`
  - `CancelApplication::handle(Application $app, User $by): void`：status canceled、form\_token を null。案件のステータスは変えない
- ルート：`POST /cases/{case}/applications`（property\_id）、`POST /applications/{application}/link`、`POST /applications/{application}/sent`、`POST /applications/{application}/cancel`

* [ ] **Step 1:** テスト：
  - メールの管理会社の物件で進めると method email・status awaiting\_form・token あり・期限7日後・やること「申込みフォームのURLを送る」（当日）・案件 applying
  - Web なら status preparing・token なし・やること「管理会社の申込みURLを送る」
  - 管理会社のない物件ではエラーで、申込みも案件の変化もない
  - URL を出し直すと token が変わる
  - email の申込みは form\_submitted になる前に sent にできない（422）
  - sent にすると案件が screening、やること「審査結果を確認する」。2回送っても履歴は1件
  - 担当でない営業は 403、ほかの会社の申込みは 404
* [ ] **Step 2:** FAIL → 作る → PASS → コミット「申込みへ進める」

### Task 29: お客さん用の申込みフォーム

**Files:** `app/Actions/Applications/{SaveApplicationDraft,SubmitApplicationForm}.php`、`app/Http/Controllers/ApplyFormController.php`、`app/Http/Requests/ApplicationAnswersRequest.php`、`resources/js/pages/apply/{form,done,invalid}.tsx`、Test: `tests/Feature/Applications/ApplyFormTest.php`

**Interfaces:**

- Produces: `SaveApplicationDraft::handle(Application $app, array $answers): void`、`SubmitApplicationForm::handle(Application $app, array $answers): void`
- ルート（ログインなし、`throttle:30,1`）：`GET /apply/{token}`（名前 `apply.show`）、`PUT /apply/{token}`（途中保存）、`POST /apply/{token}`（送信）
- 開けるのは status awaiting\_form で form\_expires\_at が今より後のときだけ。それ以外は `apply/invalid`（理由は書かない）
- answers の形は 02 の applications。送信のときだけ必須：name・name\_kana・birth\_date・address・phone・emergency\_contact.name・emergency\_contact.phone

送信のとき（1つのトランザクション、申込みを `lockForUpdate()`）：answers、status form\_submitted、form\_submitted\_at、連絡（channel form・in・customer・is\_auto・body「申込みフォームが送信されました」）、やること `form_submitted`、has\_new\_contact true、last\_action\_at、Audit `application.form_submitted`（user null）、担当者に通知（Task 32）。

- [ ] **Step 1:** テスト：
  - ログインなしで開け、props に会社名と物件名・部屋番号があり、家賃などはない
  - 途中保存のあと開き直すと入力が残っている（status は awaiting\_form のまま）
  - 送信で上のものが全部でき、同じ token でもう一度開くと invalid
  - 必須が空ならエラー
  - 期限切れ・作り直し前・取り消しの token は invalid
  - 2回続けて送信しても連絡とやることは1件ずつ
- [ ] **Step 2:** FAIL → 作る（03 の 13章。4ページと確認ページ、スマホ前提）→ PASS。スマホの幅で入力して送るのを目で見る → コミット「お客さん用の申込みフォーム」

### Task 30: 申込み内容を見る・コピー・PDF

**Files:** `app/Support/ApplicationText.php`、`app/Http/Controllers/ApplicationViewController.php`、`resources/views/pdf/application.blade.php`、`storage/fonts/NotoSansJP-Regular.ttf`、`config/dompdf.php`、`resources/js/pages/applications/show.tsx`、Test: `tests/Feature/Applications/ApplicationViewTest.php`、`tests/Unit/ApplicationTextTest.php`

**Interfaces:**

- Produces: `ApplicationText::build(Application $app): string`（「項目名：値」を1行ずつ。空の項目は出さない）
- ルート：`GET /applications/{application}`（Audit `application.viewed`）、`GET /applications/{application}/pdf`（Audit `application.pdf_exported`、ファイル名「入居申込書\_〇〇マンション302.pdf」）

* [ ] **Step 1:** テスト：画面に answers が出る、PDF のレスポンスが `application/pdf`、ApplicationText に氏名と緊急連絡先が入る、見るたびに操作ログ、担当でない営業は 403
* [ ] **Step 2:** FAIL → `sail composer require barryvdh/laravel-dompdf`、フォントを置く → 作る（03 の 12章）→ PASS。PDF の日本語が化けていないのを目で見る → コミット「申込み内容とPDF」

### Task 31: 審査OK・審査NG と案件詳細の申込み欄

**Files:** `app/Actions/Applications/RecordScreeningResult.php`、`ApplicationController`、`resources/js/components/app/{application-panel,property-picker-sheet}.tsx`、Test: `tests/Feature/Applications/ScreeningResultTest.php`

**Interfaces:**

- Consumes: `ChangeCaseStatus`（最初に案件を `lockForUpdate()` する。理由は Task 13）。先に手で物件提案に戻されていると false が返り、やること「別の物件を提案する」が入らないので、そのときは `CreateAutoTodos::createMissing($case, 'rejected')` を呼ぶ。作る前に決めること：結果を入れたら、終わっていない「審査結果を確認する」を完了にするか（残したままだと、次の申込みで審査に進んだときに増えず、前の期限のままになる）
- Produces: `RecordScreeningResult::handle(Application $app, bool $approved, User $by, ?string $note = null): void`（sent のときだけ。ほかは 422）
- ルート：`POST /applications/{application}/result`（approved: bool、note）

| 結果 | 申込み | 案件 | 連絡 |
| --- | --- | --- | --- |
| 審査OK | approved・result\_at | contract（やること `contract` の2件） | app・in・management\_company・is\_auto・「審査OKでした」 |
| 審査NG | rejected・result\_at | proposal（`$todoKey = 'rejected'`、note「審査NG」） | 同じ形で「審査NGでした」 |

- [ ] **Step 1:** 上の2行をテストにする。sent でない申込みは 422。2回押しても1回分。先に手で物件提案に戻した案件の審査NGでも「別の物件を提案する」が入る
- [ ] **Step 2:** FAIL → 作る → PASS。案件詳細の申込み欄を 03 の 8章「申込みの欄の中身」のとおりにつなぐ（「代わりに入力する」はフォームの URL を新しいタブで開く）→ コミット「審査結果と申込み欄」

### Task 32: 申込みのメール通知

**Files:** `app/Notifications/ApplicationFormSubmitted.php`、`SubmitApplicationForm`、Test: `tests/Feature/Notifications/ApplicationFormSubmittedTest.php`

**Interfaces:**

- Produces: 案件の担当者のうち active な人全員に ApplicationFormSubmitted（件名「申込みが届きました」。お客さんの呼び名は件名に入れない、本文は呼び名と物件名、申込み内容を見る画面へのボタン）。`ShouldQueue`。ほかの通知（Task 6・7・9・10）も `ShouldQueue` にそろえる

* [ ] **Step 1:** テスト：担当2人に届き、停止中の担当には届かない。本文に answers の氏名・電話などが入っていない
* [ ] **Step 2:** FAIL → 作る → PASS。`sail artisan queue:work` を動かして Mailpit で全部のメール（03 の 16章）を目で見る → コミット「申込みの通知」

## ⑥ v1.0 公開

### Task 33: 本番の準備（サーバーに関係ないところ）

**Files:** `docs/deploy.md`、`config/backup.php`、`routes/console.php`、Test: `tests/Feature/ProductionReadinessTest.php`

- [ ] **Step 1:** テスト：403・404・500 で日本語の画面、`/up` が 200、`schedule:list` に `cases:purge`（3:00）・`registrations:purge-unverified`（3:30。できている）・`backup:run`（2:00）がある
- [ ] **メールをキューで送る：** まだキューになっていないメール（パスワード再設定・メール認証・会社や社員の知らせ）を、全部 `ShouldQueue` にする（設計書の「送信は裏で順番に処理する」のとおり）。今はその場で送るので、パスワード再設定では、登録のあるアドレスだけ返事が遅くなり、登録があるかを当てられるおそれがある（`config/auth.php` の `timebox_duration` は最低の時間を決めるだけで、長くかかる分はそろわない）。パスワード再設定の通知には、`ShouldBeEncrypted`（キューに入れる中身を暗号化する印）もつける。つけないと、パスワードを変えられる本物のトークンが、`jobs` と、送るのに失敗したときの `failed_jobs` に読める形で残り、DB やバックアップを見られる人が、有効な60分の間に他人のパスワードを変えられる。テスト：登録のあるアドレスで再設定を頼むと、メールがキューに入り、`jobs` の中身にトークンが読める形で入っていない。メールサーバーにつながらないときも、登録のあるアドレスとないアドレスで、返事が同じになる（今は、あるアドレスだけ 500 になり、登録があるかがわかる。公開の前に必ず直す）。そのあと `config/auth.php` のコメントも直す。`NotifyEach` は「送れた人数」を返し、画面の「メールを送れませんでした」などに使っている。キューにすると、送る前に返事をするので、送れなかったことがその場ではわからない。画面の文と、失敗したメールに気づく方法（`failed_jobs`）も合わせて見直す
- [ ] **Step 2:** `sail composer require spatie/laravel-backup`。DB を毎日 2:00、14日分残す
- [ ] **Step 3:** `docs/deploy.md` に書く：本番の `.env`（`APP_ENV=production`、`APP_DEBUG=false`、`APP_URL` は https（https でないと、画面の履歴を暗号化できず、ログインもリンクも動かない）、DB、`MAIL_*`、`QUEUE_CONNECTION=database`、`SESSION_SECURE_COOKIE=true`）、キューのワーカーとスケジューラーを動かすこと、最初に流すコマンド（`migrate --force`、`db:seed --class=DisclosureTemplateSeeder --force`、`user:make-developer`）。開発者は必ず `user:make-developer` で作る（tinker で `is_developer` だけを付けると status が pending のままになり、会社の登録の知らせが届かない）。あわせて次も書く：クラスを指定しない `db:seed` は本番で流さない。`.env` を `.env.example` から写したままだと `APP_ENV=local` になり、デモデータ（パスワードがこのリポジトリに書いてある管理者と、会社コード K7P2-QX9M）が入ってしまうため。流す前に `php artisan about` で Environment が production かを確かめる
- [ ] **Step 4:** `sail test` 全部 PASS、`sail npm run build` が通る → コミット「本番の準備」

### Task 34: 本番に出す

**この Task は人の判断が要る。始める前に、ユーザーに本番サーバー（日本国内）とメール送信サービスを聞く。答えが出るまで進まない。**

- [ ] **Step 1:** 決まったサーバーに `docs/deploy.md` の手順で出す（HTTPS、キューのワーカー、スケジューラー、バックアップの保存先）
- [ ] **Step 2:** 最初のコマンドを流す。デモデータは入れない。流す前に `php artisan about` で Environment が production、Debug Mode が OFF になっているかを確かめる
- [ ] **Step 3:** 下の「通しの確認」を本番で1回やる
- [ ] **Step 4:** 導入先の社長が会社を登録 → 開発者用画面で承認 → 社員が会社コードで参加 → 社長が承認

### 通しの確認

1. 会社を登録 → 確認メール → 開発者にメール → 開発者用画面で承認 → 社長にメール → ログインできる
2. 別のメールアドレスで会社コードから参加 → 確認メールのリンクを押す → 承認待ちの画面 → 管理者にメール → 承認 → 社員にメール → 使える
3. 計算ルール・保証会社・固定費用・管理会社（メールのもの）・物件を登録
4. お客さんを登録 → ホームに出る → やることを完了 → 並びが変わる
5. 「連絡あり」→ ホームで上に来る → 「返信した」→ 印が消える
6. 内見に進めて内見日を入れる → 「内見の感想を聞く」が翌日の期限で入る
7. 初期費用を計算 → 保存 → コピーした文面が正しい
8. 申込みへ進める → URL をスマホで開いて入力・送信 → 担当者にメール → 申込み内容を見る・PDF
9. 管理会社に送った → 審査OK → 契約になり、やることが2件入る
10. 別のお客さんで審査NG → 物件提案に戻り「別の物件を提案する」が入る
11. 知らない人の参加申請を報告 → そのメールアドレスで登録できない → 開発者用画面で解除
12. お客さんを削除 → ホームから消える
13. ほかの会社の管理者でログインして、上のデータが1つも見えない

## チェックリスト

- [ ] ① 土台：Task 1〜5
- [ ] ② 会社と社員：Task 6〜11
- [x] ③ 案件：Task 12〜20（Task 18-2 の定型文は、Task 25 のあと）
- [ ] ④ お金と物件：Task 21〜27（終わったら不動産会社にデモ）
- [ ] ⑤ 申込みと通知：Task 28〜32
- [ ] ⑥ v1.0 公開：Task 33〜34
