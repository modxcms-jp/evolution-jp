# 開発ガイドライン

## 基本原則

SOLID / KISS / YAGNI / DRY / PIE（Program Intently and Expressively：意図を表現する実装） / SSOT（真実の単一情報源） / Fail Fast を遵守する。原則への形式的な適合ではなく、変更のしやすさ・理解のしやすさ・安全性・検証可能性を高めることを目的とする。

* **SOLID**: 変更理由の異なる責務を分離し、ある変更が無関係な処理へ波及しないようにする。
* **KISS**: 必要な振る舞いを、理解・追跡しやすい最も単純な構造で実現する。
* **YAGNI**: 現在の要件や具体的に確認された課題のために実装し、根拠のない将来の拡張に備えた仕組みは作らない。
* **DRY**: 同じ知識・判断・業務ルールを複数箇所で独立して管理しない。見た目が似ていても変更理由が異なる処理は安易に共通化しない。
* **PIE**: 命名・型・構造によってコードの意図を明確に表現し、人間も AI も実装の目的を容易に理解できるようにする。背景や制約など、コードだけでは伝わらない理由はコメントで補う。
* **SSOT**: 仕様・設定・状態・判断の正本を明確にする。同じ判断や状態の管理を複数箇所に分散させず、複数の情報源が互いに矛盾する状態を作らない。
* **Fail Fast**: 想定外の異常を正常な結果に見せかけない。回復処理が必要な場合も、異常を検知・追跡できるようにする。

---

## 判断優先順位（迷ったらこれを守る）

以下は、必要な機能・安全性・データ整合性を満たすことを前提とした設計上の判断優先順位である。

1. **設計の健全性を最優先**（解決したい問題と変更理由を明確にし、既存実装が不適切なら是正する）
2. **SSOTを壊さない**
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

* **ヘルパー利用**: グローバルオブジェクトには、`manager/includes/helpers.php` の `evo()` / `db()` / `manager()` でアクセスする（`$modx` に直接触れない）。
* **スーパーグローバル変数の禁止**: 次のヘルパーで読む。選び方・型つきヘルパー・例外（ヘルパーを読み込む前に動く公開側の入口）は `assets/docs/request-input.md`。

  * `$_GET` → `getv()` / `$_POST` → `postv()` / `$_REQUEST` → `anyv()`（GET と POST の両方から届く値だけ）
  * `$_SERVER` → `serverv()` / `$_COOKIE` → `cookiev()` / `$_SESSION` → `sessionv()` / メソッドの判定 → `is_post()`・`is_get()`
  * 型が決まっている値は、型つきヘルパー（`get_intvar()` / `post_strvar()` など）で読む。`get_` か `post_` かは、値の置き場所（URL のクエリか本文か）で選ぶ
* **DB操作のセキュリティ**: `db()` ヘルパー厳守。生 SQL は控える。新しく書くコードは、値を SQL と分けて渡す `db()->table()`・`db()->run()` を使う（エスケープは要らない）。以前からある `select()`・`insert()` などは値をエスケープしないので、呼び出し側で、操作の直前に `db()->escape()` か `(int)` で安全化する。変数宣言時の個別エスケープと `compact()` は使わない。書き方と例外は `assets/docs/database.md`。
* **出力のエスケープ**: 出力する文脈に合ったヘルパーを、出力の直前で使う。

  * HTML → `hsc()` / あとで `parseText()` などのタグ解析を通す HTML（管理画面の tpl に差し込む値など）→ `hsc_for_tpl()`
  * `<script>` 内の JS の値 → `js_literal()`（引用符付きの文字列リテラルを返す）/ 配列やオブジェクト → `js_value()`
  * タグ解析を通すところに値を出すときは（HTML も `<script>` も）、先に `assets/docs/template-system.md` の「差し込む値の中のタグ」を読む
  * ❌ JS への埋め込みに `addslashes()` や `db()->escape()` を使う（`</script>` などを防げない）
* **グローバル関数に `function_exists()` のガードを付けない**: 利用者のコードやライブラリと名前がぶつかったら、Fatal error で気付けるようにする（どちらの定義が動いているか分からない状態を作らない）。ガードを付けるのは、PHP の関数の補い（`str_contains()` など）と、同じファイルが 1 回のリクエストで 2 度読まれうるところ（`index.php`・`update_guard.php`、画面やスニペットの部品の PHP）だけ。
* **コーディングスタイル**: 配列は `[]`（`array()` 非推奨）/ デフォルト値は `??`（空文字や `0` も既定値に置き換えたいときだけ `?:`）/ 早期リターン / 文字列補間 `"{$var}"` / インデントはスペース 4 つ / `?>` 不要
* **ログ**: `evo()->logEvent()` を使用し、コンテキスト配列形式で残す。調べ方は `issue-resolver` スキルの「evo CLI」、ファイルの場所と形は `assets/docs/file-storage.md`。
* **レビュー・コミットメッセージ・Pull Request は日本語**: コミットは Conventional Commits の `<type>(optional scope): <subject>`（type は英語、subject は簡潔に・現在形・句点なし）。type の一覧と例は `.claude/skills/project-worker/SKILL.md` の「コミットメッセージ」、PR は `.github/codex-pr-rules.md`。
* **検証環境**: 動作確認はできるだけ Docker 環境（`compose.yml` / `manager/docker/Dockerfile`）で行う。動作を保証する標準の環境は Docker 側で、ホスト固有の事情で動く・動かないは判断材料にしない。関数単体の確認も `php evo.php` も Docker の中で動かし、「ホストで動かせないので未確認」で済ませない。PHP・DB の版との互換性に関わる変更は、対象の版の公式イメージで確かめる。詳細は `assets/docs/testing.md` の「検証環境」、画面や DB を含む確認は `adaptive-validation-runner` スキル。

### 移行ルール（v1.3.0+）

* jQuery 禁止 → Vanilla JS (ES6+)
* frame/frameset 禁止（HTML で廃止された要素。iframe は対象外）
* 管理機能は CLI でも実行可能にする

---

## AIが誤りやすいポイント

* 既存フック位置を無視して新イベントを追加する
* キャッシュ無効化条件を考慮しない
* 小規模修正で新アーキテクチャを導入する
* 対象のファイル・関数・行が実在するかを確かめずに、推測で直す
* 管理画面で自前のダイアログ・モーダルを作る（`EvoDialog` を使う。`assets/docs/manager-dialog.md`）
* 管理画面の部品を、共通の部品の一覧（`assets/docs/manager-components.md`）を見ずに画面の中で作る
* 管理画面の body 直下に要素を足す（シェルの CSS で幅が 0 になる。`assets/docs/manager-shell.md`）
* `assets/` など Web から開ける場所へ、秘密になりうる値（サイトの設定値など）を書き、`.htaccess` で守る前提にする（効かないサーバーがある。`assets/docs/file-storage.md` の決まり 5）
* DocumentParser を変えるとき、`executeParser()` / `prepareResponse()` / `parseDocumentSource()` / `postProcess()` のどこに影響するかを明示しない（必ず明示する。ファイルの分け方は `assets/docs/architecture.md`）

---

## 実装の進め方とドキュメントマップ

1. 既存実装を grep 検索し、`assets/docs/method-index.md` で使える既存のメソッドを確認する（似た処理を新しく書かない）。`assets/plugins/*/tinymce/` 以下は参照不要
2. 変更に関わる主題の文書を、下の表（`assets/docs/` 配下）から選んで着手の前に読む。影響範囲は `assets/docs/architecture.md` で整理する
3. キャッシュ影響を確認する
4. ヘルパー経由で実装する

| ドキュメント | 読むとき（主題） |
| --- | --- |
| `architecture.md` | 処理フロー・DocumentParser のファイル・起動の順 |
| `method-index.md` | やりたいことから PHP のメソッドを探す |
| `request-input.md` | リクエスト値を読む |
| `database.md` | DB を読み書きする（`db()->table()`・`db()->run()`）・以前からある API のエスケープ |
| `template-system.md` | タグ解析・tpl への差し込み |
| `tag-syntax.md` | タグの構文と評価の順の決まり |
| `modifiers.md` | 修飾子・PHP から使う `evo()->filter()` |
| `events-and-plugins.md` | イベント・プラグイン |
| `element-manifest.md` | 要素の manifest.json・プロパティ |
| `cache-mechanism.md` | キャッシュ |
| `file-storage.md` | ファイルの置き場所・シンボリックリンク・`.env`・ログのファイル |
| `site-url.md` | サイトの URL |
| `api.md` | API の入口（`api.php`）・ルート・応答の形 |
| `drafts.md` | 下書き・予約の採用 |
| `revisions.md` | 変更履歴・文書の中身を書く処理での記録 |
| `permissions.md` | 権限・文書グループ |
| `login-history.md` | ログイン履歴 |
| `remember-login.md` | ログイン状態の維持 |
| `password-policy.md` | パスワードの決まり・保存と照合 |
| `global-settings.md` | 設定を追加する |
| `migrations.md` | マイグレーション・アップグレード |
| `online-update.md` | 新しいバージョンの知らせ・画面からのシステムアップデート |
| `backup.md` | DB のバックアップ・スナップショット・復元 |
| `deprecations.md` | 互換性を損なう変更・非推奨の機能・警告の残し方 |
| `testing.md` | テスト・検証環境・表示の速さの計測 |
| `core-issues.md` | 既知のコア課題 |
| `release-process.md` | リリース・保守ブランチ・マイルストーン |
| `ai-runtime-governance.md` | AI ランタイムの分担・文書の役割分担 |

管理画面を変えるとき:

| ドキュメント | 読むとき（主題） |
| --- | --- |
| `manager-components.md` | 共通の部品の一覧・新しい部品を足す |
| `manager-dialog.md` | ダイアログ（EvoDialog） |
| `manager-notice.md` | 知らせ（トースト。EvoNotice・`manager()->notice()`） |
| `manager-form-row.md` | フォームの行（EvoFieldRow）・直書きの style |
| `data-table.md` | 表の部品 |
| `manager-shell.md` | シェル・frameset 互換の名前 |
| `manager-narrow.md` | 狭い幅の決まり |
| `dashboard.md` | ダッシュボードのカード・画面の差し替え |
| `jquery-migration.md` | jQuery の置き換え・編集画面の行の data-field 属性 |
| `theme-variables.md` | テーマの色の変数 |
| `theme-spacing.md` | テーマの縦の余白 |
| `ui-wording.md` | 文言（言語ファイルの書き方・表記） |

---

## タスク管理ワークフロー

次のタスク選びと、Issue・ExecPlan を PR まで進める自走は `exec-plan-runner` スキル。手順の正本は `.claude/skills/project-worker/SKILL.md` の「タスクの進め方」。次の場面では、始める前に該当する項目を読む。runner の実行中に省ける確認は、`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」に従う。

| 場面 | 要点 |
| --- | --- |
| 実行前の確認・新タスク着手時 | Issue の依存先が開いていれば着手しない。着手を決めたら Project の Status を「対応中」にする |
| 不具合対応時 | `issue-resolver` スキル。別の課題が見つかったら Issue を起票する |
| コミット前（ドキュメント変更時） | `doc-maintainer` スキルの `/doc-audit` を必ず実行する |
| レビュー時 | `review-agent` スキル。PR の指摘には必ず `/resolve-review` を使う。PR への追加コミットの後は `/pr-sync` の要否を確認する |
| マルチエージェント分担時 | `agent-orchestrator` スキル |

---

## ドキュメント運用

* AGENTS.md には **毎回必要な原則・判断基準と、詳細への入口だけ**を書く。詳細仕様は `assets/docs/` へ、スキルの用途・手順は各 `.claude/skills/<name>/SKILL.md` へ分け、ここに複製しない（Codex の入口は `.codex/skills/`）
* ExecPlan は `.agent/plans/` に格納し、書き方と完了処理は `.agent/PLANS.md` を正本とする
* タスクの状態・時期・依存は GitHub の Issue とマイルストーンで表し、リポジトリに一覧を置かない（`assets/docs/release-process.md` の「マイルストーン」）
* AI ランタイムと文書の役割分担は `assets/docs/ai-runtime-governance.md` を正本とする
