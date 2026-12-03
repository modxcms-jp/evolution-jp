# ExecPlan: ロードマップをやめ、GitHub の Issue で管理する

## Purpose / Big Picture

タスクの状態・優先度・時期・依存を、GitHub の Issue（とマイルストーン・sub-issue・依存）だけで表し、`.agent/roadmap.md` をなくす。今は状態（NEXT・WIP・DONE・BLOCKED）を Issue とロードマップの両方に持つ二重管理で、同期の手間がかかるのに正本になっていない（2026-11-29〜12-03 に閉じた 43 件はどれもロードマップに載っていなかった）。終わったあとは、次のタスクの選び方（`/next-task`）も完了処理（`/finish-task`）も GitHub を見て決まり、ロードマップを書き換える手順がどこにも残らない。

## Progress

- [x] (2026-12-03) ExecPlan を作る（このファイル）
- [x] (2026-12-03) M0: 順番・まとまり・マイルストーン・アーカイブ・時期の 5 点を決めてもらい、Decision Log に書いた
- [x] (2026-12-03) M1: 9 件の Issue に項目にしか無かった記録をコメントで足し、#2059（DocumentParser の分割）と親 #2060（ルーティング計画。sub-issue 6 件）を起票、依存 7 本を付けた。`1.3.x` に期日 2026-12-07 を付けて #2056 を入れ、`1.3` を閉じ、#2020 を `1.4` に入れた
- [x] (2026-12-03) M2: マイルストーンの使い方を release-process.md へ、ExecPlan の目安を exec-plan スキルへ、セキュリティ修正の優先を AGENTS.md へ移し、core-issues.md を「関連 Issue」にした
- [x] (2026-12-03) M3: `/next-task` を exec-plan-runner へ移し、`/finish-task`・完了処理プロトコル・release スキルほかを Issue を見る形に書き換えた
- [x] (2026-12-03) M4: ロードマップのファイル・roadmap-manager・roadmap-curator・`assets/docs/roadmap.md` を消した。`git grep` で残る参照はこの ExecPlan だけ
- [x] (2026-12-03) 完了処理: `/finish-task 2052` で Outcomes を書き、アーカイブとスキル成長ループを行った

## Surprises & Discoveries

- 2026-12-03: 本体のコードにも参照がある。`manager/includes/cli/skill-lib.php` の `SKILL_TRACE_AGENTS` に `roadmap-curator` が入っている（スキル成長ループの trace の担当名の一覧）。過去の `.agent/runs/` の trace に、この名前が残っているかを M3 で確かめる。
- 2026-12-03: GitHub のマイルストーンはすでに使われている（`1.4` 開 8・閉 47、`1.3` 開 0・閉 80、`1.3.x` 閉 2）。sub-issue（`/issues/{n}/sub_issues`）と依存（`/issues/{n}/dependencies/blocked_by`）の API は、このリポジトリで使える（どちらも今は 0 件）。Issue の種類（Task・Bug・Feature）も使える。
- 2026-12-03: `assets/docs/roadmap.md` は「正本は `.agent/roadmap.md` に移した」という案内だけのファイル。
- 2026-12-03: 過去の `.agent/runs/` の trace に `roadmap-curator` を使ったものは 0 件だったので、`SKILL_TRACE_AGENTS` から外しても既存の記録の検証は崩れない。
- 2026-12-03: 進行中の ExecPlan のうち 5 件（ルーティング計画の Phase 0・1・2・3 と DocumentParser の分割）は、Artifacts に `Issue:` が無く、Issue とのつながりはロードマップにしか無かった。`/finish-task` が `Issue:` で ExecPlan を引くので、5 件に書き足した。
- 2026-12-03: Issue の REST API は、開いた依存先の数（`issue_dependencies_summary.blocked_by`）と子の数（`sub_issues_summary.total`）を返す。`/next-task` の候補の条件は、Issue の一覧 1 回と、候補ごとの `gh issue develop --list` で判定できる。
- 2026-12-03: 自己レビューで、ルーティング計画の `Issue:` に親と依存先まで書いたため、`/run-plan` が親まで閉じ、`/finish-task` が計画を一意に引けない形になっていると分かった。`Issue:` はその計画で閉じる Issue だけにし（親は別の行、依存は GitHub）、書式を `.agent/PLANS.md` に足した。#2020・#677・#670 の計画にも `Issue:` を書いた。
- 2026-12-03: 依存先が Issue でない理由で止まっている Issue は、コメントの `止まっている理由:` で始まる行で表すことにした（#670 に付けた）。`/next-task` の条件を読み取りだけで試すと、親 #2060 と依存先が開いた #668・#669・#672〜#676 が除かれ、`1.4` の #2020・#1844・#1810・#1809 が候補に出た（#668 は前から #485 に依存している）。
- 2026-12-03: 完了処理プロトコルの手順は 8 から 4 に減った。番号で参照していた runner・exec-plan・project-worker と Codex の写しを合わせた。

## Decision Log

- 2026-12-03 / ユーザー: ロードマップを廃止し、GitHub の Issue で管理する。直す範囲が広いので、計画を確かめてから進める（Issue #2052）。
- 2026-12-03 / Claude: 状態は Issue の開閉と、紐づいたブランチ・PR で表す。「進行中」は今の `/next-task` と同じく「開いている Issue に、紐づくブランチ（`gh issue develop --list`）か PR がある」で判定する。状態のラベル（`status:wip` など）は足さない。ラベルは人が付け外しを忘れると、また二重管理になるため。
- 2026-12-03 / Claude: 「止まっている（BLOCKED）」は GitHub の依存（blocked by）で表す。依存先の Issue が閉じれば自動で外れるので、今の「依存関係の行を書き換える」手順が要らなくなる。依存先が Issue でない理由で止まっているもの（今は #670 だけ）は、Issue のコメントに理由を書き、ラベル等は足さない。
- 2026-12-03 / Claude: ExecPlan とのつながりは、ExecPlan の Artifacts and Notes の `Issue:` を正本にし、Issue には ExecPlan のパスをコメントで 1 回だけ残す（Issue の本文は書き換えない）。ExecPlan が要るかの目安は、ロードマップの「記述フォーマット」から exec-plan スキルへ移す（判断の材料として書く）。
- 2026-12-03 / Claude: `/next-task` は roadmap-manager から exec-plan-runner へ移し、roadmap-manager は消す。runner はもう Issue を起点に動いており、「選ぶ」と「進める」が同じスキルにあるほうが、渡す情報が少なくて済む。選び方は「開いている Issue のうち、進行中でなく、依存先がすべて閉じているもの」を候補にし、マイルストーンの期日の早い順に並べて、選択肢で示す（同じマイルストーンの中の順は、下のユーザーの決定 1 のとおり決めない）。
- 2026-12-03 / Claude: `/finish-task` の完了処理は、「Issue がすべて閉じた」ことを確かめたら、ExecPlan のアーカイブとスキル成長ループだけを行う形にする。ロードマップの同期（Status・完了日・アーカイブへの移動・依存の書き換え）は無くなる。ExecPlan を作らなかったタスクは、Issue が閉じれば完了処理は無い（片付けだけ）。
- 2026-12-03 / Claude: ロードマップの「現在地」は、内容ごとに移す。ブランチの形とサポート期間は `assets/docs/release-process.md`（すでに保守ブランチの節がある）、リリースの予定日はマイルストーンの期日、非公開のセキュリティ修正を先に直す決まりは AGENTS.md の判断優先順位と advisory-runner へ。「節は版でなく性質で分ける」は、マイルストーンを使うので要らなくなる。
- 2026-12-03 / Claude: release スキルの「WIP・BLOCKED のタスクが残っていればリリースを保留」は、「そのリリースのマイルストーンに開いた Issue が残っていれば保留」に置き換える。リリース後の「ロードマップの整理」は、「系列のマイルストーンの期日を、次のリリースの予定日へ動かす（予定が決まっていなければ期日を外す）」に置き換える。マイルストーンを閉じるのは、その系列の保守を終えるとき（例: 1.2 系のサポート終了）だけにする（下のユーザーの決定 3）。
- 2026-12-03 / Claude: `assets/docs/core-issues.md` の「関連ロードマップ」の欄は「関連 Issue」に改名し、優先度は Issue 側で決めると書く。既存の値（項目名）は、対応する Issue 番号があれば番号に直し、無ければ「なし」にする。
- 2026-12-03 / Claude: 進行中の ExecPlan（`.agent/plans/` 直下）にある「ロードマップ」への言及は、Issue への言及に直す。アーカイブ済みの ExecPlan（`.agent/plans/archive/`、23 件）と `.agent/runs/` は過去の記録なので触らない。

- 2026-12-03 / ユーザーの決定（計画で挙げた 5 点。どれも挙げた案のうちのおすすめ）:
  1. 同じマイルストーンの中の順番は表さない。`/next-task` は候補を 3〜4 件まで選択肢で出し、その場で選んでもらう。採らなかった案: 優先度のラベル（付け外しの手間）、GitHub Projects のボード（Issue と別の手入れが要る）
  2. 長期の計画のまとまり（例: ルーティング計画の Phase 0〜3、#671〜#676）は、親の Issue を作って各 Phase を sub-issue にし、順は依存（blocked by）で表す。採らなかった案: ラベルでまとめるだけ（順が表せない）
  3. マイルストーンは系列ごと（`1.3.x`・`1.4`。次は `1.5`）。期日は次のリリースの予定日にし（`1.3.x` は 2026-12-07）、出したら次の版の予定日へ動かす。使われていない `1.3` は閉じる。採らなかった案: 版ごと（版の決まらない Issue の置き場が要る）
  4. `.agent/roadmap-archive.md` は消す。中身は git の履歴と、各 Issue・PR・アーカイブ済みの ExecPlan に残っている
  5. 時期の決まっていない Issue には、マイルストーンを付けない。マイルストーンの無い開いた Issue を「いつか」とみなし、`/next-task` は時期の付いたものを先に出す

## Outcomes & Retrospective

- 2026-12-03: M1〜M4 を終えた。タスクの状態は Issue の開閉と紐づくブランチ・PR、時期はマイルストーン、順は依存で表し、リポジトリにタスクの一覧は無い。`/next-task` は GitHub から候補を出す。リリースノートの絞り込みから `(roadmap)` のスコープを外したが、ロードマップのコミットは `.agent/` だけを変えるので、パスの絞り込みで引き続き除かれる。
- 2026-12-03: PR #2055（計画）と #2061（実装）が main にマージされ、#2052 を閉じた。完了処理はこの計画自身で新しい `/finish-task` を通した（ロードマップを書き換えず、アーカイブとスキル成長ループだけ）。アーカイブ後、`git grep -n -e roadmap -e ロードマップ` の残りは `.agent/plans/archive/` と `.agent/runs/` だけになる。
- 振り返り: 状態を Issue とファイルの両方に持つと、ファイル側は同期されずに正本でなくなる（閉じた 43 件が載っていなかった）。正本は、人が日々触る道具（GitHub）の側に 1 つだけ置く。
- 振り返り: 自動の手順が読む欄（ExecPlan の `Issue:`）を、書く側の書式と読む側の判定で別々に決めていたため、親や依存先まで書かれて `/finish-task` が計画を一意に引けない形になっていた。自己レビューで見つけ、書式を `.agent/PLANS.md` に足した。手順が読む欄を足すときは、書式を正本に書くのを同じ変更で行う。
- 振り返り: 完了処理プロトコルの手順を番号で参照していたスキル・写しが 4 か所あり、手順の数が変わると全部を直すことになった。

## Context and Orientation

用語:
- ロードマップ: `.agent/roadmap.md`。未完了の項目を、固定のフォーマット（Status・Issue・日付・目的・依存・ExecPlan など）で並べたもの。完了した項目は `.agent/roadmap-archive.md` へ移す。今は 18 項目（節は「1. 基盤整備」6 件、「2. ルーティング先行計画」6 件、「3. 大規模改修」5 件ほか）で、Issue が無いのは「DocumentParser 責務別トレイト分割」（ExecPlan `.agent/plans/2026-07-14-document-parser-trait-split.md`）の 1 件、BLOCKED は「管理操作ログ機構の改修」（#670）の 1 件
- roadmap-manager: ロードマップを書き換えるスキル（`/next-task`・`/roadmap-add`・`/roadmap-update`・`/roadmap-remove`・`/roadmap-sync`・`/roadmap-normalize`）。正本は `.claude/skills/roadmap-manager/SKILL.md`、Codex の入口は `.codex/skills/roadmap-manager/`
- exec-plan-runner: Issue または ExecPlan を PR まで進めるスキル。`/finish-task` で、マージ後に完了処理（ロードマップの同期・ExecPlan のアーカイブ・スキル成長ループ）を行う
- 完了処理プロトコル: `.agent/PLANS.md` の節。ロードマップの Status・完了日・アーカイブを書き換える手順が入っている
- sub-issue・依存（blocked by）: GitHub の Issue どうしの親子と、「この Issue は別の Issue が閉じるまで進められない」の関係。`gh api repos/modxcms-jp/evolution-jp/issues/<n>/sub_issues`・`.../dependencies/blocked_by` で読み書きする

ロードマップを参照しているファイル（`git grep -l -e roadmap -e ロードマップ`。アーカイブ済みの ExecPlan と `.agent/runs/` を除く）:

- 指針: `AGENTS.md`、`.agent/PLANS.md`、`.github/codex-pr-rules.md`
- エージェント定義: `.agent/agents/README.md`・`explorer.md`・`orchestrator.md`・`planner.md`・`reviewer.md`・`roadmap-curator.md`、`.claude/agents/evo-planner.md`
- スキル（正本）: `.claude/skills/roadmap-manager/SKILL.md`・`exec-plan-runner/SKILL.md`・`exec-plan/SKILL.md`・`exec-plan/references/quality-checklist.md`・`project-worker/SKILL.md`・`release/SKILL.md`・`doc-maintainer/SKILL.md`・`agent-orchestrator/SKILL.md`・`advisory-runner/SKILL.md`
- スキル（Codex の入口）: `.codex/skills/roadmap-manager/SKILL.md`・`roadmap-manager/agents/openai.yaml`・`exec-plan-runner/SKILL.md`・`exec-plan/agents/openai.yaml`・`project-worker/agents/openai.yaml`・`agent-orchestrator/agents/openai.yaml`
- ドキュメント: `assets/docs/release-process.md`・`core-issues.md`・`roadmap.md`（移設の案内だけ）
- コード: `manager/includes/cli/skill-lib.php`（`SKILL_TRACE_AGENTS` の `roadmap-curator`）
- 進行中の ExecPlan: `.agent/plans/2026-02-07-manager-log-refactor.md`・`2026-02-14-manager-public-endpoint-retirement.md`・`2026-02-14-manager-url-routing-migration.md`・`2026-05-06-evo-system-upgrade-command.md`・`2026-07-08-pdo-migration-dbapi-refactor.md`・`2026-11-10-request-source-narrowing.md`
- 消すファイル: `.agent/roadmap.md`、`.agent/roadmap-archive.md`

## Plan of Work

M1 では、ロードマップを消す前に、そこにしか無い情報を GitHub へ移す。各項目の「非対象」「依存関係」「メモ/判断ログ」のうち、Issue の本文・コメントに無いものを、Issue にコメントで足す（本文は書き換えない）。Issue の無い 1 項目は起票する。ルーティング計画（#671〜#676）は親の Issue を作って sub-issue にし、Phase の順を依存（blocked by）で付ける。ほかの項目の依存も blocked by にする。マイルストーンは時期の決まったものにだけ付け（今は `1.4` に入れると決まっているもの）、時期の決まらないものには付けない。`1.3.x` に期日 2026-12-07 を付け、`1.3` を閉じる。

M2 では、ロードマップの「現在地」と「記述フォーマット」にある決まりを、Decision Log の移し先へ移す。ExecPlan が要るかの目安は exec-plan スキルに「判断の材料」として書き、一律の規則にしない。

M3 では、スキル・エージェント定義・AGENTS.md を書き換える。`/next-task` は exec-plan-runner へ移し、GitHub から候補を出す。候補の条件は 1 か所（runner の `/next-task` の節）に書き、ほかのスキルからは参照するだけにする（写さない）。`/finish-task` と完了処理プロトコルから、ロードマップの手順を消す。種類ごとの違いを分岐で書かず、「Issue が閉じたら終わり、ExecPlan があればアーカイブとスキル成長ループ」の 1 本の流れにする。Codex の入口（`.codex/skills/`）は正本への案内だけなので、名前とパスを合わせる。`skill-lib.php` の `roadmap-curator` は、過去の trace を読む処理が名前の一覧で弾くかどうかを確かめてから扱いを決める。

`/next-task` は、マイルストーンの期日の早い順（マイルストーンの無いものは最後）に候補を 3〜4 件まで出し、選択肢で選んでもらう。同じマイルストーンの中の順は決めない。

M4 で、ロードマップのファイル（`.agent/roadmap.md`・`.agent/roadmap-archive.md`）と roadmap-manager・roadmap-curator を消し、参照が残っていないことを `git grep` で確かめる。

## Concrete Steps

M1（GitHub へ移す）:
- 実行: 項目ごとに `gh issue view <n> --comments` と `.agent/roadmap.md` の項目を見比べ、Issue に無い情報だけを `gh issue comment <n> --body-file <file>` で足す
- 実行: Issue の無い項目を `gh issue create` で起票し、ExecPlan のパスをコメントに書く
- 実行: ルーティング計画の親の Issue を `gh issue create` で作り、#671〜#676 を `gh api -X POST repos/modxcms-jp/evolution-jp/issues/<親>/sub_issues -F sub_issue_id=<Issue の id>` で sub-issue にする（id は `gh api repos/modxcms-jp/evolution-jp/issues/<n> -q .id`）
- 実行: 依存を `gh api -X POST repos/modxcms-jp/evolution-jp/issues/<n>/dependencies/blocked_by -F issue_id=<依存先の Issue の id>` で付ける
- 実行: `gh api -X PATCH repos/modxcms-jp/evolution-jp/milestones/3 -f due_on=2026-12-07T00:00:00Z`（`1.3.x`）、`gh api -X PATCH repos/modxcms-jp/evolution-jp/milestones/2 -f state=closed`（`1.3`）。マイルストーンは時期の決まった Issue にだけ `gh issue edit <n> --milestone <名前>` で付ける
- 観測: ロードマップの 18 項目のすべてに Issue があり、ルーティング計画の親の Issue に sub-issue が 6 件並び、依存（Phase 0.5 → Phase 0 など 6 本）が Issue の画面に出る。`1.3` のマイルストーンが閉じている

M2（決まりを移す）:
- 編集対象: `assets/docs/release-process.md`（ブランチの形・サポート期間・マイルストーンの使い方・リリースの前後のマイルストーンの扱い）、`.claude/skills/exec-plan/SKILL.md`（ExecPlan が要るかの目安）、`AGENTS.md`（非公開のセキュリティ修正を先に）、`assets/docs/core-issues.md`（欄の改名と値）
- 観測: ロードマップの「現在地」「記述フォーマット」の各行に、移し先がある（または不要の理由が Decision Log にある）

M3（書き換え）:
- 編集対象: Context の「指針」「エージェント定義」「スキル」「コード」「進行中の ExecPlan」のファイル
- 実行: `grep -rn "SKILL_TRACE_AGENTS" manager/includes/cli/` で使う場所を見て、過去の trace の検証に影響するかを確かめる
- 観測: `/next-task` の手順が exec-plan-runner にあり、`/finish-task`・完了処理プロトコルにロードマップの手順が無い

M4（消す）:
- 編集対象: `.agent/roadmap.md`・`.agent/roadmap-archive.md`・`assets/docs/roadmap.md`・`.claude/skills/roadmap-manager/`・`.codex/skills/roadmap-manager/`・`.agent/agents/roadmap-curator.md`
- 実行: `git grep -n -e roadmap -e ロードマップ -- . ':!.agent/plans/archive/*' ':!.agent/runs/*'`
- 観測: 0 件（または、ロードマップをやめた経緯を書いた Decision Log・release-process.md の 1 行など、意図した言及だけ）

想定のコミット（PR は M1 を除いて 1 本、または M2・M3・M4 を 1 本ずつ）:
- `docs(agent): ロードマップの決まりをドキュメントとスキルへ移す`（M2）
- `refactor(skill): 次のタスクの選定と完了処理を GitHub の Issue から行う`（M3）
- `chore(agent): ロードマップと roadmap-manager を消す`（M4）

## Validation and Acceptance

- `/next-task`（exec-plan-runner）を実行すると、GitHub の開いた Issue から、進行中でなく依存先が閉じた候補が、マイルストーンの順で選択肢として出る。依存先が開いている Issue（例: Phase 0.5）は候補に出ない
- `/finish-task <Issue 番号>` を、ExecPlan のある完了済みの Issue で試すと、ロードマップを書き換えずに、ExecPlan のアーカイブとスキル成長ループだけが進む（Docker で `php evo.php skill:complete --strict` が通る）
- release スキルのリリース前の確認が、マイルストーンの開いた Issue を見て保留を判断する
- `git grep` の確認が M4 の観測どおり
- doc-maintainer の `/doc-audit` で、変えたファイルに無効な参照が無い

## Idempotence and Recovery

M1 は GitHub への書き込みで、コメントの追加と依存・マイルストーンの付与だけなので、途中で止めても、次に同じ項目を見比べて足りない分だけ足せばよい（同じコメントを二重に足さないよう、足す前に既存のコメントを確かめる）。M2〜M4 はファイルの変更なので、PR をマージするまでは main に影響しない。M4 だけ先に入れてしまうとスキルが壊れるので、M3 と M4 は同じ PR か、M3 → M4 の順でマージする。

## Artifacts and Notes

- Issue: #2052
- ブランチ: `plan/2052-retire-roadmap`（この ExecPlan だけ。PR #2055 でマージ済み）、実装は `chore/2052-retire-roadmap`（PR の `Closes #2052` で Issue に結ぶ）
- GitHub の変更（M1）: コメント #485・#535・#560・#586・#668・#670・#1070・#1347・#1357、起票 #2059・#2060、sub-issue #671〜#676（親 #2060）、依存 #669←#668・#672←#671・#673←#672・#674←#671・#675←#674・#676←#674・#675、マイルストーン `1.3.x`（期日 2026-12-07、#2056）・`1.4`（#2020 を追加）、`1.3` を閉じた
- 関連して閉じた PR: #2051（ロードマップの同期。廃止が決まったので閉じた）

## Interfaces and Dependencies

- GitHub の sub-issue・依存の API と、`gh issue develop --list`（紐づくブランチ）。API が使えなくなったときは、Issue の本文の「依存: #n」の書き方に戻せるよう、`/next-task` の候補の条件は 1 か所に書く
- `manager/includes/cli/skill-lib.php` の `SKILL_TRACE_AGENTS`（スキル成長ループの trace の検証）
- ユーザーのメモリー（`~/.claude/projects/.../memory/`）にロードマップを前提にした記述があれば、実装のあとで直す（リポジトリの外なので、この計画の差分には入らない）
