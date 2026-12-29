---
name: project-worker
description: Evolution CMS JP Editionの開発タスクを実行するためのワークフロー、コマンド(/work, /start-session等)、タスクの進め方（着手前の確認・ブランチ・コミット前・レビュー時）、コミットメッセージの type。開発作業を開始する際に使用します。
---

# Project Worker

Evolution CMS JP Edition の開発ワークフロー。
コーディング規約・ドキュメントマップは `AGENTS.md` を参照。タスクの進め方とコミットメッセージは、このスキルを正本とする。

`exec-plan-runner` から呼ばれたときは、このスキルの確認より、`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」を優先する（「スキップ禁止」と書かれた確認も、表にあれば省く。runner の「省かないもの」は省かない）。

## コマンド

### /start-session
1. `AGENTS.md`（開発ルール）を読み込む
2. 現在のブランチと、その Issue（ブランチ名の番号）を確認する
3. 取り組むタスクを特定し、ユーザーに確認する。決まっていなければ、`exec-plan-runner` スキルの `/next-task` で候補を出す

### /work
1. `AGENTS.md` のドキュメントマップから関連ファイルを特定
2. 複雑なタスクはステップごとの計画を提示
3. `AGENTS.md` の規約を厳守して実装
4. 規約チェック: No jQuery / No Frames / Helpers First / Secure SQL

### /validate
1. 構文チェック: 変えた PHP ファイルに、検証用イメージの `php` で 1 ファイルずつ `php -l` を通す（`AGENTS.md` の「検証環境」）
2. エラー時は最大3回まで自律修正・再チェック
3. ブラウザ確認が必要な項目をリストアップし、`adaptive-validation-runner` スキル（`/verify-live`）で実環境を立てて確認する

### /handoff
作業完了報告を以下の形式で出力:
- 実施タスク / 変更内容 / 検証結果 / 次のアクション

ExecPlan を伴うタスクの完了時は、`.agent/PLANS.md` の「完了処理プロトコル」に従う。
コミットや push が妥当な区切りに達している場合は、最後に「コミットして push しますか？ はい・いいえ」と1問だけ確認し、`はい` の場合のみ実行する。

## タスクの進め方

### 実行前の確認

1. **Issue を確認**: 着手する Issue の本文・コメント・マイルストーン・依存（blocked by）を確かめる。依存先が開いていれば着手しない
2. **ExecPlan の確認**: Issue のコメントか `.agent/plans/` に ExecPlan があれば読む
3. **AGENTS.md の遵守**: コーディング規約と判断基準に従う

### 新タスク着手時

`exec-plan-runner` スキルを使うと、選ぶところから PR までを続けて進められる（`/next-task`・`/run-plan`・`/run-issue`。`/next-task --run` は、選んだタスクをそのまま実行に渡す）。PR のマージ後は `/finish-task` で完了処理を行う。これらはスキルの中の手順の名前で、入力欄からの呼び方と引数は `.claude/skills/exec-plan-runner/SKILL.md` の「コマンド」を参照する。

自分で順に進めるとき:

1. **次のタスクを選ぶ**: `exec-plan-runner` スキルの `/next-task` で、GitHub の開いた Issue から候補を出す
2. **ExecPlan の有無で分ける**:
   - あり → 内容を読んで `/work` で実装開始
   - なし → `exec-plan` スキルの「Issue との関係」の判断の材料で要否を決める。要るなら `/create-plan <タスク概要>` で計画作成（`exec-plan` スキル）、要らないなら Issue を正に実装（`issue-resolver` スキル）
3. **着手の宣言とブランチ**: 着手すると決めたら Project の Status を「対応中」にする（手順は `assets/docs/release-process.md` の「Project の Status」。進行中かどうかの正本）。そのうえで `gh issue develop` で Issue に紐づけたブランチを切る
4. **実装**: `AGENTS.md` の規約に従って実装
5. **完了処理**: `exec-plan-runner` スキルの `/finish-task <Issue 番号 | ExecPlan のパス>` で完了宣言・ユーザー確認・アーカイブを行う

### コミット前（ドキュメント変更時）

1. `doc-maintainer` スキルの `/doc-audit` で、変更対象ファイルのドキュメント問題（パス表記ゆれ・構造問題・無効参照・SSOT 違反）を確認・修正する。ドキュメントを変えたときは必ず行う
2. 問題が見つかった場合は `/doc-fix <問題番号|説明>` で修正してからコミットする

`exec-plan-runner` の実行中は、worker が確認せずに直してコミットする（`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」）。

### レビュー時

1. `review-agent` スキルを使ってレビューを実行
   - ローカル差分: `/review-diff`
   - PR: `/review-pr`
   - PR のレビュー指摘対応: `/resolve-review <PR番号>`（**必ずこのコマンドを使う**。直接修正した場合も、push 後にスレッドの resolved 化とユーザー確認を忘れず行う）
2. PR 作成後に追加コミットをしたときは、`doc-maintainer` スキルの `/pr-sync <PR番号>` で概要との乖離を確認・更新する。実行の前に「`/pr-sync <PR番号>` を実行するか？ はい・いいえ」で確認し、`はい` の場合のみ実行する

`exec-plan-runner` の実行中は、上の確認を省く（`.claude/skills/exec-plan-runner/SKILL.md` の「確認を省く範囲」）。

### 不具合対応時

1. `issue-resolver` スキルを使って調査・再現・修正を実行（`analyze-issue <URL|テキスト>` から開始）
2. 別の課題が見つかったら Issue を起票し、時期が決まっていればマイルストーンを付ける

### マルチエージェント分担時

1. `agent-orchestrator` スキルの `/orchestrate <タスク>` で担当と書き込み範囲を宣言してから開始する

## コミットメッセージ

Conventional Commits に準拠し、日本語で書く。

```
<type>(optional scope): <subject>
```

- type は英語固定
- subject は日本語・簡潔に・現在形・句点なし

| type | 用途 |
| --- | --- |
| feat | 新機能 |
| fix | 不具合修正 |
| refactor | 内部改善 |
| perf | 性能改善 |
| docs | ドキュメント |
| style | 形式修正 |
| test | テスト |
| chore | 雑務 |
| ci | CI 変更 |

例: `feat(parser): キャッシュ生成前にフックを追加` / `fix(db): 実行直前でエスケープ処理を統一`

## 意思決定の閾値

**自律判断可能**: 規約準拠、リファクタリング、構文エラー修正、ヘルパー関数への置き換え

**要相談**: DBスキーマ変更、互換性を損なう変更、Issue のマイルストーンの変更、大きな設計変更
