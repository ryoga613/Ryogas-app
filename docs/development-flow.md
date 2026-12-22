# 開発フローと品質チェック

エラーや質の悪いコードが `develop` に入らないように、「どこで・どの道具が・何をチェックしているか」をまとめた文書。
道具の設定を変えたときは、この文書も直す。

## 1. 全体の流れ

```
書く
 ↓
git commit ── 【コミット前フック】Pint・Larastan・PHP_CodeSniffer・Prettier・ESLint
 ↓              1つでもダメならコミットが止まる（約10〜15秒）
git push ──── 【push 前フック】テスト全部（sail artisan test）
 ↓              1つでも落ちたら push が止まる
PR を作る
 ↓
GitHub ────── 【CI】フックと同じチェック ＋ テスト。失敗したら PR に ❌ が出る
 ↓
レビュー ──── 【新しいチャット】/code-review <PR番号> で、道具では見つからない問題を見直す（2回まで）
 ↓
マージ（人が自分で行う）
```

チェックを3回（コミット前・push 前・CI）通るので、どこかですり抜けても、次で止まる。

## 2. 道具の一覧

| 道具 | 何を見つけるか | 設定ファイル | 動くところ |
| --- | --- | --- | --- |
| **Pint** | PHP のインデント・スペース・改行のずれ | なし（Laravel の標準ルール） | コミット前・CI |
| **Larastan**（PHPStan） | ない関数・メソッドの呼び出し、型のまちがい、null かもしれない値の使い方 | `phpstan.neon` | コミット前・CI |
| **phpstan-strict-rules** | `==`（ゆるい比較）、ゆるい `in_array()` など、まちがいやすい書き方 | `phpstan.neon` | コミット前・CI |
| **PHP_CodeSniffer** ＋ **Slevomat** | 空の catch（エラーの握りつぶし）、複雑すぎる・入れ子が深すぎる・長すぎるメソッド、使っていない変数や use 文 | `phpcs.xml` | コミット前・CI |
| **Prettier** | フロント（React）のインデント・改行のずれ、import の並び | `.prettierrc` | コミット前・CI |
| **ESLint** | フロントのまちがい。空の catch、変えない変数を `let` にする、引数の書きかえ、`Link` の `prefetch`、React のルール | `eslint.config.js` | コミット前・CI |
| **PHPUnit** | テスト。決めた動きのとおりになっているか | `phpunit.xml` | push 前・CI |
| **Eloquent の厳しいモード**（`Model::shouldBeStrict()`） | N+1 問題（`with()` の書き忘れ）、`$fillable` にない列への代入、読みこんでいない列の読み取り | `app/Providers/AppServiceProvider.php` | テストを動かしたとき・開発中に画面を開いたとき（本番では止めない） |
| **/code-review**（Claude Code） | 意味の読みにくさ、設計のまずさ、考え漏れ、エラー処理の考え方など、ルールでは決められないもの | なし | PR を出したあと（新しいチャットで、2回まで） |
| **laravel-best-practices**（Claude Code のプラグイン） | Laravel らしい書き方かどうか。Claude が書くときとレビューするときのガイド | なし | Claude が書く・見直すとき |

## 3. 何がどこで止まるか

| 問題 | 止める道具 | 止まるところ |
| --- | --- | --- |
| インデント・スペース・改行 | Pint / Prettier | コミット前・CI |
| ない関数・型のまちがい・`==` | Larastan ＋ strict-rules | コミット前・CI |
| 空の catch・複雑すぎる・長すぎる・未使用 | PHP_CodeSniffer / ESLint | コミット前・CI |
| 引数や変数のうっかり上書き | ESLint（`no-param-reassign`・`prefer-const`） | コミット前・CI |
| N+1・ない列への代入・読みこみ忘れ | Eloquent の厳しいモード | テスト（push 前・CI） |
| 仕様とちがう動き | PHPUnit | push 前・CI |
| わかりにくい名前・設計・考え漏れ | /code-review | PR を出したあと |

**道具で100%は防げない。** チェックが全部通っても、仕様とちがう動きや考え漏れは残る。テストと /code-review は省かない。ただし /code-review は2回まで（7章）。

## 4. 道具ごとの決まり

### Larastan（`phpstan.neon`）
- 厳しさはレベル **6**（0〜10）。
- チェックするのは `app`・`bootstrap/app.php`・`database`・`routes`・`tests`。**`config/` は見ない**（Laravel が用意したファイルで、直すと Laravel を上げるときに比べにくくなるため）。
- strict-rules のうち、**`dynamicCallOnStaticMethod`（静的メソッドを `->` で呼ぶのを禁止）だけ切っている**。`$request->validate()` や `$this->assertTrue()` のような、Laravel と PHPUnit のふつうの書き方まで止めてしまうため。
- **`parseModelCastsMethod: true`** で、モデルの `casts()` の中身まで読ませている（初期値は「読まない」）。読まないと、`'role' => UserRole::class` のような変換を知らずに Enum の列を文字だと思いこみ、正しい比較をエラーにしたり、Enum と文字をくらべるまちがいを見のがしたりするため。
- モデルには、列ごとの型を `@property` で書く（エディタの補完のため、と、Larastan がまちがえたときにすぐ気づけるように）。**列や casts を変えたら、`@property` も直す**。
- 結果を覚えておく（キャッシュ）ので、2回目からは速い。ファイルを消したあとに「ないファイル」のエラーが出たら、`./vendor/bin/sail exec laravel.test rm -rf /tmp/phpstan` でキャッシュを消す。

### PHP_CodeSniffer（`phpcs.xml`）
- **書き方のルールは使わない**（Pint とけんかするため）。まちがい・読みにくさのルールだけを選んでいる。
- 決めた数字：分かれ道（if・for など）は 10 で警告・15 でエラー、入れ子は 4 で警告・5 でエラー、メソッドは 40 行まで。
- `==` の禁止は Larastan が見るので、ここには入れていない（同じエラーが2回出ないように）。
- Slevomat は composer のプラグインを使わずに入れている（`composer.json` の `allow-plugins` で `dealerdirect/phpcodesniffer-composer-installer` を `false`）。ルールの場所は `phpcs.xml` に直接書いている。

### Eloquent の厳しいモード（`AppServiceProvider`）
- `Model::shouldBeStrict(! $this->app->isProduction())`。本番以外で有効。
- 本番では止めないので、**本番でだけ起きる N+1 には気づけない**。一覧を出す画面は、テストで必ず開いておく。

### ESLint（`eslint.config.js`）
- もとからのルール（JavaScript・TypeScript・React の推奨）に、`no-empty`・`prefer-const`・`no-param-reassign` を足している。
- `no-restricted-syntax` で、`Link` の `prefetch`（マウスを乗せただけで、裏で画面を読みこむ）を禁止している。使っている途中で止められた人が、裏の読みこみでログアウトされ、1回しか出ない理由の文を見られなくなるため。
- Prettier とけんかするルールは `eslint-config-prettier` で切っている。

### テストの DB（`phpunit.xml`・`.github/workflows/tests.yml`）
- テストは、手元（Sail）でも CI でも **MySQL 8.4** で動かす（本番と同じ）。CI は services で MySQL のコンテナを横で動かし、つなぎ先を環境変数で渡している。
- SQLite は使わない。CHECK 制約などは書き方が DB ごとにちがうので、**MySQL のときだけ足している**（`DB::getDriverName() === 'mysql'`）。SQLite でテストすると、制約がないまま ✅ になってしまうため。
- 制約のテストは `tests/Feature/DatabaseConstraintTest.php` と `tests/Feature/ModelTest.php`。MySQL でないときはスキップする。

### マイグレーション（本番が動きだしたあと）
- **データの入ったテーブルに制約を足すマイグレーションは、1ファイルに1つの命令だけにする。足す前に、制約を破っている行がないかを確かめる。**
- **なぜ**：MySQL では、テーブルの形を変える命令（DDL）は失敗しても巻き戻らない。1ファイルに命令が2つ以上あり、あとの命令が失敗すると、前の命令だけが DB に残る。Laravel はそのマイグレーションを「終わっていない」と記録するので、もう一度流すと「もうある」と止まり、手で消さないと進めなくなる。
- 本番がまだないうちは、マイグレーションは空のテーブルに流れるので、この問題は起きない（例：`2026_12_20_000001_add_constraints_to_management_and_guarantee_companies.php` は命令が2つあるが、本番を作るときは空のテーブルに流れる）。

## 5. ルールを外すときの決まり

- まず、**コードを直せないか**考える。
- どうしても外すときは、**その1か所だけ**外し、**理由を日本語のコメントで書く**。
  - Larastan：`/** @phpstan-ignore 識別子 */`（例：`app/Http/Controllers/Auth/VerifyEmailController.php`）
  - PHP_CodeSniffer：`// phpcs:ignore ルール名 -- 理由`
  - ESLint：`// eslint-disable-next-line ルール名 -- 理由`
- 設定ファイルでルールごと外すときは、この文書の「4. 道具ごとの決まり」にも書く。
- 「今あるエラーをまとめて見逃す」ベースラインは、なるべく使わない。

## 6. よく使うコマンド

```bash
# フックを有効にする（clone したあと、最初に1回だけ）
git config core.hooksPath .githooks

# コミット前と同じチェックを、手で全部動かす
.githooks/pre-commit

# 1つずつ動かす
./vendor/bin/sail bin pint --test          # PHP の書き方（チェックだけ）
./vendor/bin/sail bin pint                 # PHP の書き方（自動で直す）
./vendor/bin/sail bin phpstan analyse --memory-limit=1G
./vendor/bin/sail bin phpcs
./vendor/bin/sail npm run format:check     # フロントの書き方（チェックだけ）
./vendor/bin/sail npm run format           # フロントの書き方（自動で直す）
./vendor/bin/sail npx eslint .
./vendor/bin/sail artisan test
```

- フックは **Sail が起動していないと止まる**（PHP のチェックを Sail の中で動かすため）。`./vendor/bin/sail up -d` をしてからコミットする。
- フックは「ステージしたもの」ではなく「今のファイル全部」をチェックする。
- 急ぎで `git commit --no-verify` を使うとフックを飛ばせるが、CI では同じチェックが動くので、そこで止まる。

## 7. Claude（AI）と作業するときの流れ

1. Claude が計画を出し、「OK」をもらってから始める
2. テストを先に書き、失敗するのを確かめる
3. コードを書き、テストが通るのを確かめる
4. コミット（フックが自動でチェックする）
5. push（フックがテストを動かす）→ `develop` 向けの PR を作る
6. 人が**新しいチャット**を作って `/code-review <PR番号>` を動かし、結果をもとのチャットに貼る
7. もとのチャットで、指摘ごとに「直す・見送る」を決め、計画を出して OK をもらってから直す
8. 直したら、もう1回だけ新しいチャットでレビューする（直し方が正しいかを確かめる）
9. CI が通ったのを確かめて、人がマージする

### レビューの決まりと、そう決めた理由

- **コードを書いたのとは別のチャットでレビューする**：書いたチャットは、書いたときの思いこみや会話の流れを知っているので、同じまちがいを見のがしやすい。会話を知らない新しいチャットは、コードと設計書だけを見て判断する
- **レビューしたチャットはコードを直さない**：2つのチャットが同じブランチをさわると、ぶつかったり、決めた直し方とちがう直し方が入ったりする（Task 3 で、レビューしたチャットが直してコミットし、そのままマージされたことがあった）
- **1つの PR で2回まで**：`/code-review` は「見のがさない」ほうに寄せて作られていて、何回動かしても何か見つける。直すために足したコードが次の指摘を生み、指摘はだんだん「理屈では起きるが、実際には起きない」ものになる。1回目で問題を見つけ、2回目で直し方を確かめたら終わりにする
- **コードを足すのではなく、根本を直す**：指摘のたびにチェックを足すと、すり抜ける別の入力がまた見つかる。「なぜその値が来るのか」をたどって、入口（FormRequest など）で止められないかを先に考える
- **直すかどうかは2つで決める**：ふつうの使い方で起きるか／起きたらお金やデータがまちがう・画面が止まるか。どちらでもないものは直さず、PR の説明に理由を書いて見送る

## 8. まだ入れていないもの・あとで決めること

- **TypeScript の型チェック（`tsc --noEmit`）**：スターターキットにもとからある型エラーが4件あるため、まだフックと CI に入れていない。直してから入れる。
- **`develop` の保護**：GitHub の設定（Settings → Branches）で、「CI が通らないとマージできない」にする。リポジトリの持ち主が自分で設定する。
- **道具のバージョンアップ**：Laravel 13・PHPUnit 13・ESLint 10 などが出ているが、影響が大きいので今は上げていない。
