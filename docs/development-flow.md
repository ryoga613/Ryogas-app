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
PR を作る ─── 【PR を出す前】Claude Code の /code-review で、道具では見つからない問題を見直す
 ↓
GitHub ────── 【CI】フックと同じチェック ＋ テスト。失敗したら PR に ❌ が出る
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
| **ESLint** | フロントのまちがい。空の catch、変えない変数を `let` にする、引数の書きかえ、React のルール | `eslint.config.js` | コミット前・CI |
| **PHPUnit** | テスト。決めた動きのとおりになっているか | `phpunit.xml` | push 前・CI |
| **Eloquent の厳しいモード**（`Model::shouldBeStrict()`） | N+1 問題（`with()` の書き忘れ）、`$fillable` にない列への代入、読みこんでいない列の読み取り | `app/Providers/AppServiceProvider.php` | テストを動かしたとき・開発中に画面を開いたとき（本番では止めない） |
| **/code-review**（Claude Code） | 意味の読みにくさ、設計のまずさ、考え漏れ、エラー処理の考え方など、ルールでは決められないもの | なし | PR を出す前 |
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
| わかりにくい名前・設計・考え漏れ | /code-review | PR を出す前 |

**道具で100%は防げない。** チェックが全部通っても、仕様とちがう動きや考え漏れは残る。テストと /code-review は省かない。

## 4. 道具ごとの決まり

### Larastan（`phpstan.neon`）
- 厳しさはレベル **6**（0〜10）。
- チェックするのは `app`・`bootstrap/app.php`・`database`・`routes`・`tests`。**`config/` は見ない**（Laravel が用意したファイルで、直すと Laravel を上げるときに比べにくくなるため）。
- strict-rules のうち、**`dynamicCallOnStaticMethod`（静的メソッドを `->` で呼ぶのを禁止）だけ切っている**。`$request->validate()` や `$this->assertTrue()` のような、Laravel と PHPUnit のふつうの書き方まで止めてしまうため。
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
- Prettier とけんかするルールは `eslint-config-prettier` で切っている。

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
5. PR を出す前に `/code-review` で見直し、見つかったものを直す
6. push（フックがテストを動かす）→ `develop` 向けの PR を作る
7. CI が通ったのを確かめて、人がマージする

## 8. まだ入れていないもの・あとで決めること

- **TypeScript の型チェック（`tsc --noEmit`）**：スターターキットにもとからある型エラーが4件あるため、まだフックと CI に入れていない。直してから入れる。
- **`develop` の保護**：GitHub の設定（Settings → Branches）で、「CI が通らないとマージできない」にする。リポジトリの持ち主が自分で設定する。
- **道具のバージョンアップ**：Laravel 13・PHPUnit 13・ESLint 10 などが出ているが、影響が大きいので今は上げていない。
