# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 技術スタック

Laravel 12 + Inertia.js v2 + React 19 + TypeScript + Tailwind CSS v4。公式の `laravel/react-starter-kit` がもとになっている。UI コンポーネントは shadcn/ui の書き方に合わせる（Radix UI と `class-variance-authority` を使い、アイコンは `lucide-react`）。

## コマンド

ローカル開発は Laravel Sail（Docker）と MySQL 8.4 で動かす（`compose.yaml`）。**ホストの Mac には PHP が入っていない**ので、PHP・artisan・composer・pint は必ず `./vendor/bin/sail` を通して実行する（`php ...` や `./vendor/bin/pint` をそのまま打つと `php: command not found` になる）。npm・npx も `./vendor/bin/sail npm ...` / `./vendor/bin/sail npx ...` で動かす。`node_modules` はコンテナ（Linux）の中で入れているので、Mac でそのまま `npm run build` や `npm run dev` を打つと `@rollup/rollup-darwin-arm64` が見つからずに失敗する。

- コンテナを起動: `./vendor/bin/sail up -d`
- ブラウザで見る画面: アプリ http://localhost 、メール（Mailpit）http://localhost:8025 、DB（phpMyAdmin）http://localhost:8080 。phpMyAdmin は `127.0.0.1` だけで開いている
- 開発サーバー: `./vendor/bin/sail up -d` のあと `./vendor/bin/sail npm run dev`（vite。ポート 5173）
- フロントのビルド: `./vendor/bin/sail npm run build`（SSR 用は `./vendor/bin/sail npm run build:ssr`）
- テスト: `./vendor/bin/sail artisan test`
  - 1ファイルだけ: `./vendor/bin/sail artisan test tests/Feature/DashboardTest.php`
  - 1テストだけ: `./vendor/bin/sail artisan test --filter=test_guests_are_redirected_to_the_login_page`
  - テストは `testing` データベースを使う（`phpunit.xml` で設定。Sail の MySQL が起動するときに作る）
- PHP のフォーマット: `./vendor/bin/sail bin pint`（チェックだけなら `./vendor/bin/sail bin pint --test`）
- artisan・composer: `./vendor/bin/sail artisan ...` / `./vendor/bin/sail composer ...`
- フロントのフォーマット: `./vendor/bin/sail npm run format` / `./vendor/bin/sail npm run format:check`（Prettier。対象は `resources/` だけ）
- フロントの lint: `./vendor/bin/sail npm run lint`（ESLint。自動で直す。チェックだけなら `./vendor/bin/sail npx eslint .`）

- 静的解析: `./vendor/bin/sail bin phpstan analyse --memory-limit=1G`（Larastan。設定は `phpstan.neon`）
- まちがい・読みにくさのチェック: `./vendor/bin/sail bin phpcs`（PHP_CodeSniffer ＋ Slevomat。設定は `phpcs.xml`）
- コミット前と同じチェックを全部: `.githooks/pre-commit`

CI（`.github/workflows/`）は、`develop` と `main` への push と PR で phpunit・pint・Larastan・phpcs・prettier・eslint を走らせる（どれも「直す」ではなく「チェックだけ」）。

## 品質チェック

**どの道具が、どこで、何をチェックしているかは `docs/development-flow.md` にまとめている。** 道具の設定を変えたら、その文書も直す。

- Git フックは `.githooks/` にある。clone したら最初に1回だけ `git config core.hooksPath .githooks` を動かす。コミット前に Pint・Larastan・phpcs・Prettier・ESLint、push 前にテストが動き、ダメなら止まる。Sail が起動していないと止まる
- 本番以外では `Model::shouldBeStrict()` が有効（`AppServiceProvider`）。`with()` の書き忘れ（N+1）や `$fillable` にない列への代入はエラーになるので、Eager Loading と `$fillable` を必ず書く
- ルールを外すのは、その1か所だけ・理由を日本語のコメントで書く。まずはコードを直せないか考える
- レビューは、PR を出したあとに、新しいチャット（コードを書いた会話の中身を知らないもの）で `/code-review <PR番号>` を動かす。1つの PR で2回まで（1回目：問題を見つける、2回目：直し方が正しいかを確かめる）
- レビューしたチャットはコードを直さない。指摘はもとのチャットに貼り、そこで計画を出して OK をもらってから直す
- 指摘を直すときは、チェックやコードを足す前に「なぜそれが起きるのか」を突き止めて、根本を直す。実際には起きない指摘は直さず、PR の説明に理由を書いて見送る

## アーキテクチャ

- **日本時間・日本語は固定**: `config/app.php` の `timezone`（`Asia/Tokyo`）・`locale`（`ja`）・`faker_locale`（`ja_JP`）は `env()` を使わずに固定している。CI は `.env.example` を `.env` として使うため、`.env` に頼ると環境ごとに結果が変わる。翻訳は `lang/ja`（`laravel-lang/common` で作成）。

- **Inertia のつながり**: Laravel のルートが `Inertia::render('<name>')` を返すと、`resources/js/pages/<name>.tsx` が表示される（`resources/js/app.tsx` を参照）。JSON の API は別に作らず、ページの props はコントローラーから渡す。
- **全ページ共通の props**: `app/Http/Middleware/HandleInertiaRequests.php` が `name`・`quote`・`auth.user` をすべてのページに渡す。型は `resources/js/types/index.ts` にある。
- **ルーティング**: `routes/web.php` が `routes/auth.php`（認証のコントローラーは `app/Http/Controllers/Auth`）と `routes/settings.php`（プロフィールとパスワードは `app/Http/Controllers/Settings`）を読み込む。ミドルウェアは `bootstrap/app.php` で登録する（Laravel 11 以降の書き方で、`Kernel.php` はない）。
- **React でのルート名**: Ziggy がグローバルな `route()` を使えるようにしている（宣言は `app.tsx`）。フロントでは URL を直接書かず、ルート名を使う。
- **フロントの構成**: `@/` は `resources/js/` を指す。各ページは `resources/js/layouts/` のレイアウトで自分を包む（app はサイドバー版とヘッダー版、ほかに auth・developer・settings）。基本の部品は `components/ui/`（shadcn 風）に、このアプリ用の部品は `components/` の直下に置く。色はライトモードだけ（ダークモードは作らないので、`dark:` は書かない）。色の決まりは `docs/screen-mockups.md` の1章、値は `resources/css/app.css` にあり、画面では `bg-primary`・`text-destructive` のような名前で使う。

## テストの注意

テストは PHPUnit のクラス形式で書く（`class XTest extends TestCase` と `use RefreshDatabase`）。テストは PHPUnit を使うと決めている（Pest は使わない）。Pest 形式（`it()`・`expect()`）のテストは書かない。テストのメソッドには `: void` を書く（Larastan のレベル6で必要）。

## Git

- ベースブランチは `develop`。作業は `develop` から新しいブランチを切り、PR も `develop` に向ける。
