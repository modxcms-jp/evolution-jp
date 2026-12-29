# 開発ガイドライン

## 基本原則

SOLID / KISS / YAGNI / DRY / PIE（Program Intently and Expressively：意図を表現する実装） / SSOT（真実の単一情報源） / Fail Fast を遵守する。原則への形式的な適合ではなく、変更のしやすさ・理解のしやすさ・安全性・検証可能性を高めることを目的とする。

* **SOLID**: 変更理由の異なる責務を分離し、ある変更が無関係な処理へ波及しないようにする。
* **KISS**: 必要な振る舞いを、理解・追跡しやすい最も単純な構造で実現する。
* **YAGNI**: 現在の要件や具体的に確認された課題のために実装し、根拠のない将来の拡張に備えた仕組みは作らない。
* **DRY**: 同じ知識・判断・業務ルールを複数箇所で独立して管理しない。見た目が似ていても変更理由が異なる処理は安易に共通化しない。
* **PIE**: 命名・型・構造によってコードの意図を明確に表現し、人間も AI も実装の目的を容易に理解できるようにする。背景や制約など、コードだけでは伝わらない理由はコメントで補う。
* **SSOT**: 仕様・設定・状態・判断の正本を明確にし、複数の情報源が互いに矛盾する状態を作らない。
* **Fail Fast**: 想定外の異常を正常な結果に見せかけない。回復処理が必要な場合も、異常を検知・追跡できるようにする。

---

## 判断優先順位（迷ったらこれを守る）

以下は、必要な機能・安全性・データ整合性を満たすことを前提とした設計上の判断優先順位である。

1. **設計の健全性を最優先**（解決したい問題と変更理由を明確にし、既存実装が不適切なら是正する）
2. **SSOTを壊さない**（同じ判断や状態の管理を複数箇所に分散させない）
3. **セキュリティとエスケープは実行直前で担保**（出力・DB 操作などの境界に適した安全な処理を行う）
4. **キャッシュ整合性を維持**（正本の変更が派生データに正しく反映されるようにする）
5. 局所最適よりも「システム全体の進化」を優先

設計や実装の判断に迷う場合は、次の方針に従う。

* **目的の妥当性**: 指示された手段を目的と混同しない。何を解決したいのかを把握し、調査によって重要な前提や目標が不適切だと判明した場合は、根拠と代替案を示して相談する。
* 抽象化やクラス分割は、それによって解決する具体的な問題がある場合に行う。単に SOLID や DRY に従うための分割・共通化は行わない。
* **既存パターンの評価と改善**: 新機能追加時は既存パターンを必ず調査する。不適切・冗長・設計的に弱い場合は模倣せず改善する。局所的な新方式導入は禁止し、横断適用を前提に設計する。
* 設計改善は変更の目的と影響範囲に見合うものとし、今回の変更範囲を超える課題は別 Issue として扱う。既存の Issue と一緒に解決するものは、その Issue に書き足す。
* 既存の互換性は尊重するが、過去の互換性を守るために、モダンな構造への移行や、設計の健全性・セキュリティを犠牲にしない。互換性を損なう変更が必要な場合は、理由・影響範囲・移行方法を示してメンテナーの判断を仰ぎ、決まった変更はリリースノートなどで利用者に説明して理解を求める。
* **完了条件と検証**: 実装方法ではなく、実現すべき振る舞いと維持すべき条件によって完了を定義する。機械的に検証できる条件は自動テストや lint などで担保する。検証を通すために要件や期待値を安易に変更しない。

非公開で扱うセキュリティ修正（GitHub の非公開アドバイザリ）は、ほかの Issue より先に直す。公開の Issue・マイルストーン・計画には載せず、着手は本人の指示があったときだけにする（進め方は advisory-runner スキル）。

---

## 補助ルール

* **ヘルパー利用**: `manager/includes/helpers.php` の `evo()` / `db()` / `manager()` を経由してグローバルオブジェクトへアクセスする。
* **グローバル関数に `function_exists()` のガードを付けない**: 利用者のコードやライブラリと名前がぶつかったら、Fatal error で気付けるようにする（どちらの定義が動いているか分からない状態を作らない）。ガードを付けるのは、PHP の関数の補い（`str_contains()` など）と、同じファイルが 1 回のリクエストで 2 度読まれうるところ（`index.php`・`update_guard.php`、画面やスニペットの部品の PHP）だけ。
* **スーパーグローバル変数の禁止**（ヘルパーを読み込む前に動く公開側の入口だけは例外。`assets/docs/request-input.md` の「ヘルパーを読み込む前の処理」）:

  * `$_GET` → `getv($key, $default)` / `$_POST` → `postv($key, $default)` / `$_REQUEST` → `anyv($key, $default)`（GET と POST の両方から届く値だけ。多くは `getv()` / `postv()` を選ぶ。cookie は含まない）
  * `$_SERVER` → `serverv($key, $default)` / `$_COOKIE` → `cookiev($key, $default)`
  * `$_SESSION` → `sessionv($key, $default)`（読み取り） / `sessionv('*key', $value)`（書き込み）
  * リクエストメソッド判定 → `is_post()` / `is_get()`
  * 型が決まっている値（id・0 以上の整数・文字列・加工しない文字列・真偽値・選択肢・id の配列）は、型つきヘルパー（`get_intvar()` / `post_strvar()` / `any_boolvar()` など）で取り出す。受け取り元は値の置き場所（URL のクエリは `get_`、本文は `post_`）で選ぶ。選び方と使い分けは `assets/docs/request-input.md`
* **DB操作のセキュリティ**: 新しく書くコードは、値を SQL と分けて渡す `db()->table()`・`db()->run()` を使う（エスケープは要らない。`assets/docs/database.md`）。以前からある `select()`・`insert()` などは値をエスケープしない。使うときは、呼び出し側で、DB操作の直前に `db()->escape()` か `(int)` で安全化してから渡す。

  * `db()->insert(db()->escape($data), $table)` / `db()->update(db()->escape($data), $table, $where)`
  * 条件も同じ: `where('id', '=', (int) $id)` / `where('name', '=', db()->escape($name))`。`$field`・`$op` にリクエストの値を渡さない
  * 注意: `where_in()` / `and_where_in()` は取り決めから外れて、各値を内部でエスケープしている（実装時の揃え漏れ。外部のコードが前提にしている可能性があるので残す）。エスケープ済みの値を渡さない（二重エスケープになる）。同じ作りのヘルパーを増やさない
  * 以前からある API に、値を内部で無害化する処理は足さない（二重エスケープになるため）
  * ❌ 変数宣言時の個別エスケープ / ❌ `compact()` 関数
* **出力のエスケープ**: 出力する文脈に合ったヘルパーを、出力の直前で使う。

  * HTML → `hsc()` / あとで `parseText()` などのタグ解析を通す HTML（管理画面の tpl に差し込む値など）→ `hsc_for_tpl()`（`assets/docs/template-system.md`）/ `<script>` 内の JS の値 → `js_literal()`（引用符付きの文字列リテラルを返す）/ 配列やオブジェクト → `js_value()`
  * ❌ JS への埋め込みに `addslashes()` や `db()->escape()` を使う（`</script>` などを防げない）
* **コーディングスタイル**:

  * 配列は `[]`（`array()` 非推奨）/ デフォルト値は `??`（空文字や `0` も既定値に置き換えたいときだけ `?:`） / 早期リターン
  * 文字列補間 `"{$var}"` / インデント: スペース4つ / `?>` 不要
* **ログ**: `evo()->logEvent()` を使用
* **レビュー**: 日本語
* **コミットメッセージ**: 日本語で生成（Conventional Commits 準拠）
* **Pull Request**: タイトルと本文は日本語で作成し、詳細は `.github/codex-pr-rules.md` に従う
* **検証環境**: 動作確認はできるだけ Docker 環境（`compose.yml` / `manager/docker/Dockerfile`）で行う。この CMS の動作を保証する標準の環境は Docker 側であり、ホスト（開発者の WSL など）固有の事情で動く・動かないは判断材料にしない。

  * 関数単体の確認も、ホストの PHP ではなく検証用イメージの `php` で動かす（ホストには zip などの拡張が無いことがある）
  * 「ホストで動かせないので未確認」で済ませない。Docker で確かめられないときだけ、その理由を書く
  * 画面や DB を含む確認は `adaptive-validation-runner` スキルに従う
  * 標準の環境は 1 つの版（PHP・DB）に固定されている。`README.md` の動作要件にある版との互換性に関わる変更（新しい PHP でしか使えない構文や関数、特定の DB に固有の SQL など）は、対象の版の公式イメージ（例: `php:7.4-cli`、`mysql:5.7`）を使い、これも Docker で確かめる

---

## Conventional Commits

### フォーマット

```
<type>(optional scope): <subject>
```

* type は英語固定
* subject は日本語・簡潔に・現在形・句点なし

### type 一覧

| type     | 用途     |
| -------- | ------ |
| feat     | 新機能    |
| fix      | 不具合修正  |
| refactor | 内部改善   |
| perf     | 性能改善   |
| docs     | ドキュメント |
| style    | 形式修正   |
| test     | テスト    |
| chore    | 雑務     |
| ci       | CI変更   |

### 例

```
feat(parser): キャッシュ生成前にフックを追加
```

```
fix(db): 実行直前でエスケープ処理を統一
```

---

## AIが誤りやすいポイント

* 直接 `$modx` やスーパーグローバルへ触れる
* エスケープを代入時に行う
* 既存フック位置を無視して新イベントを追加する
* キャッシュ無効化条件を考慮しない
* 小規模修正で新アーキテクチャを導入する
* 対象のファイル・関数・行が実在するかを確かめずに、推測で直す
* 管理画面で自前のダイアログ・モーダルを作る（`EvoDialog` を使う。`assets/docs/manager-dialog.md`）
* 管理画面の部品を、共通の部品の一覧（`assets/docs/manager-components.md`）を見ずに画面の中で作る
* 管理画面の body 直下に要素を足す（シェルの CSS で幅が 0 になる。`assets/docs/manager-shell.md`）
* `assets/` など Web から開ける場所へ、サイトの設定値など秘密になりうる値を書き、`.htaccess` で守る前提にする（レンタルサーバーでは効かないことがある。`assets/docs/file-storage.md` の決まり 5）

---

## 移行ルール（v1.3.0+）

### フロントエンド

* jQuery 禁止 → Vanilla JS (ES6+)
* frame/frameset 禁止（HTML で廃止された要素。iframe は対象外）

### データベース

* `db()` ヘルパー厳守
* 生SQL自粛

### CLI / ログ

* 管理機能は CLI 実行可能
* ログはコンテキスト配列形式
* `php evo.php` はホストから `docker compose exec <app-service> php evo.php ...` で実行する（補助ルールの「検証環境」を参照）

---

## DocumentParser

中心: `manager/includes/document.parser.class.inc.php`（プロパティと起動）と、責務ごとのトレイト `manager/includes/traits/document.parser.*.trait.php`（一覧は `assets/docs/architecture.md` の「DocumentParser のファイル」）
実装時は `executeParser()` / `prepareResponse()` / `parseDocumentSource()` / `postProcess()` のどこに影響するかを必ず明示する。

---

## ドキュメントマップ

変更に関わる主題の文書（`assets/docs/` 配下）を、着手の前に読む。

| ドキュメント                  | 主題     |
| ----------------------- | ------ |
| `architecture.md`       | 処理フロー  |
| `template-system.md`    | タグ解析   |
| `modifiers.md`          | 修飾子の実装の分け方・PHP から使う `evo()->filter()`・組み込みの修飾子の足し方 |
| `events-and-plugins.md` | イベント   |
| `cache-mechanism.md`    | キャッシュ  |
| `database.md`           | DB の読み書き（`db()->table()`・`db()->run()`） |
| `ai-runtime-governance.md` | AIランタイム運用 |
| `jquery-migration.md`   | jQuery 置き換え・編集画面の行の data-field 属性 |
| `release-process.md`    | リリース・保守ブランチ・マイルストーン |
| `global-settings.md`    | 設定追加   |
| `site-url.md`           | サイトのURL |
| `api.md`                | API の入口（`api.php`）・ルートの足し方・応答の形 |
| `theme-variables.md`    | テーマの色の変数 |
| `theme-spacing.md`      | テーマの縦の余白 |
| `core-issues.md`        | コア課題   |
| `data-table.md`         | 表の部品   |
| `migrations.md`         | マイグレーション・アップグレード |
| `online-update.md`      | 管理画面からのオンラインアップデートの設計（未実装） |
| `element-manifest.md`   | 要素の manifest.json・プロパティの定義と設定値 |
| `request-input.md`      | リクエスト値 |
| `deprecations.md`       | 非推奨の機能・警告の残し方 |
| `file-storage.md`       | ファイルの置き場所・シンボリックリンクの決まり・`.env` の守り方・ログのファイルの形 |
| `manager-shell.md`      | 管理画面のシェル・frameset 互換の名前 |
| `manager-narrow.md`     | 管理画面の狭い幅の決まり（境目・表のカード表示・フォームの縦積み） |
| `manager-components.md` | 管理画面の共通の部品の一覧・新しい部品を足すときの決まり |
| `manager-dialog.md`     | 管理画面のダイアログ（EvoDialog） |
| `dashboard.md`          | ダッシュボードのカード・画面の差し替え |
| `permissions.md`        | 権限・文書グループ |
| `manager-notice.md`     | 管理画面の知らせ（トースト。EvoNotice・manager()->notice()） |
| `manager-form-row.md`   | 管理画面のフォームの行（EvoFieldRow）・直書きの style の振り分け |
| `ui-wording.md`         | 管理画面の文言（言語ファイルの書き方・表記） |
| `backup.md`             | DB のバックアップ・スナップショット・復元 |
| `password-policy.md`    | パスワードの決まり・設定の画面・保存と照合 |
| `testing.md`            | 単体テスト（PHPUnit）と、タグの展開・`db()` の戻り値の回帰テスト（HTTP と DB）の置き場所・書き方・実行、表示の速さの計測 |
| `method-index.md`       | やりたいことから探す PHP のメソッド（文書の木・権限・文書の状態） |
| `drafts.md`             | 下書きの項目・状態・採用の流れ・予約の採用の失敗 |
| `login-history.md`      | ログイン履歴（管理画面へのログインの記録・画面・CLI・保存日数） |
| `remember-login.md`     | ログイン状態の維持（トークンの発行・自動のログイン・取り消し・cookie） |

---

## 推奨ワークフロー

1. 既存実装を grep 検索し、`method-index.md` で使える既存のメソッドを確認（似た処理を新しく書かない）
2. `architecture.md` で影響範囲整理
3. キャッシュ影響を確認
4. ヘルパー経由で実装

---

## ファイル管理

* メディア: `{rb_base_dir}` 配下
* テンプレート: `assets/templates/`
* 一時領域: `temp/`

除外: `assets/plugins/*/tinymce/` 以下は参照不要

---

## ドキュメント運用

* AGENTS.md は **判断基準・ワークフローを記載（詳細手順は docs へ、スキルの詳細は各 SKILL.md へ分離）**
* ExecPlan は `.agent/plans/` に格納
* タスクの状態・時期・依存は GitHub の Issue とマイルストーンで表す（`assets/docs/release-process.md` の「マイルストーン」）。リポジトリにタスクの一覧を置かない
* ExecPlan 完了処理プロトコルは `.agent/PLANS.md` を正本とする
* AIランタイム分担と共有スキル本文の位置づけは `assets/docs/ai-runtime-governance.md` を正本とする

---

## スキル

スキルの用途・起動タイミング・コマンドは、各 `.claude/skills/<name>/SKILL.md` を正本とする（Codex の入口は `.codex/skills/`）。ここには一覧を複製しない。ドキュメント変更時に必ず実行する doc-maintainer は「コミット前（ドキュメント変更時）」を参照。

---

## タスク管理ワークフロー

### 実行前の確認

1. **Issue を確認**: 着手する Issue の本文・コメント・マイルストーン・依存（blocked by）を確かめる。依存先が開いていれば着手しない
2. **ExecPlan の確認**: Issue のコメントか `.agent/plans/` に ExecPlan があれば読む
3. **AGENTS.mdの遵守**: コーディング規約と判断基準に従う

### コミット前（ドキュメント変更時）

1. `/doc-audit` で変更対象ファイルのドキュメント問題（パス表記ゆれ・構造問題・無効参照・SSOT違反）を確認・修正する
2. 問題が見つかった場合は `/doc-fix <問題番号|説明>` で修正してからコミットする

`exec-plan-runner` の実行中は、worker が確認せずに直してコミットする（`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」）。

### 新タスク着手時

**ショートカット**: `exec-plan-runner` スキルの `/next-task` で次タスクを選び（`--run` を付けると、そのまま実行に渡す）、`/run-plan`・`/run-issue` で実装から PR までを進める。PR のマージ後は `/finish-task <Issue 番号 | ExecPlan のパス>` で完了処理を行う。これらはスキルの中の手順の名前で、入力欄からの呼び方は `.claude/skills/exec-plan-runner/SKILL.md` の「コマンド」を参照する。

**手動手順**:

1. **次のタスクを選ぶ**: `exec-plan-runner` スキルの `/next-task` で、GitHub の開いた Issue から候補を出す
2. **ExecPlan確認**:
   - ExecPlanあり → 内容を読んで `/work` で実装開始（project-worker スキル）
   - ExecPlanなし → exec-plan スキルの「Issue との関係」の判断の材料で要否を決める。要るなら `/create-plan <タスク概要>` で計画作成（exec-plan スキル）、要らないなら Issue を正に実装（issue-resolver スキル）
3. **着手の宣言とブランチ**: 着手すると決めたら Project の Status を「対応中」にする（手順は `assets/docs/release-process.md` の「マイルストーン」の「Project の Status」。進行中かどうかの正本）。そのうえで `gh issue develop` で Issue に紐づけたブランチを切る
4. **実装**: AGENTS.md の規約に従って実装
5. **完了処理**: `exec-plan-runner` スキルの `/finish-task <Issue 番号 | ExecPlan のパス>` で完了宣言・ユーザー確認・アーカイブを行う

### レビュー時

1. review-agent スキルを使ってレビューを実行
   - ローカル差分: `/review-diff`
   - PR: `/review-pr`
   - PR のレビュー指摘対応: `/resolve-review <PR番号>`（**必ずこのコマンドを使う**。直接修正した場合も、push 後にスレッドの resolved 化とユーザー確認を忘れず行う）
2. PR 作成後に追加コミットをしたときは、まず「`/pr-sync <PR番号>` を実行するか？ はい・いいえ」で確認する
3. `はい` の場合のみ `/pr-sync <PR番号>` で概要との乖離を確認・更新する

`exec-plan-runner` の実行中は、手順 1〜3 の確認を省く（`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」）。

### 不具合対応時

1. issue-resolver スキルを使って調査・再現・修正を実行（`analyze-issue <URL|テキスト>` から開始）
2. 別の課題が見つかったら Issue を起票し、時期が決まっていればマイルストーンを付ける

### マルチエージェント分担時

1. agent-orchestrator スキルの `/orchestrate <タスク>` で担当と書き込み範囲を宣言してから開始する

---

## ログ確認

- システムログ: `temp/logs/system/YYYY/MM/`（JSONLines形式。ファイルは `system-日付.<乱数>.php` で、1 行目は記録ではない。`assets/docs/file-storage.md` の「ログのファイルの形」）
- CLI: `php evo.php log:tail --lines=20` / `php evo.php log:search "検索語" --level=error --limit=10`

---

## 肥大化防止ポリシー

AGENTS.md は「原則・判断基準・ワークフロー」を記載し、詳細仕様は必ず `assets/docs/` に分離する。
