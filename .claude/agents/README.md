# Claude Code のサブエージェント定義

このディレクトリは、`.agent/agents/` の役割を Claude Code のサブエージェントとして動かすための入口である。

- 役割の責務と書き込み範囲の正本は `.agent/agents/*.md`。ここの本文は「それを読んで従う」薄い入口にとどめ、内容を写さない。
- モデルと effort の割り当ては、各ファイルの frontmatter を正本とする。`.agent/agents/` と `assets/docs/ai-runtime-governance.md` には、モデル名を書かない。
- 割り当ての理由と出典は `.agent/plans/archive/2026-10-16-orchestration-runner.md` の Decision Log を参照。

| 名前 | 役割の正本 | model | effort |
|---|---|---|---|
| `evo-explorer` | `explorer.md` | `haiku` | `medium` |
| `evo-planner` | `planner.md` | `opus` | `high` |
| `evo-worker` | `worker.md` | `sonnet` | `medium` |
| `evo-tester` | `tester.md` | `sonnet` | `medium` |
| `evo-reviewer` | `reviewer.md` | `opus` | `high` |

`exec-plan-runner` と兄弟スキルの `advisory-runner` の役割（explorer・planner・worker・tester・reviewer）は、表のそれぞれのエージェントに任せる。メイン（まとめ役）は、人と対話しているセッション自身が務める。

格上げ（`exec-plan-runner` の「修正」の手順）: 自己レビューで 2 往復しても高・中の指摘が残ったら、同じ作業を `evo-worker` に呼び出し時の `model: opus` を指定して 1 回だけやり直させる。呼び出しごとの `model` 指定は frontmatter より優先される。effort は frontmatter の `medium` のまま。

## 確かめ方（2026-10-15 に確認）

定義を変えたら、次の方法で効き方を確かめる。

- 認識されているか: 実行中のセッションの一覧は起動時に固定されるので、新しいセッションで確かめる。対話なら `/agents`。非対話なら、ワークツリーで `claude -p` を起動し、`evo-` で始まる subagent_type を列挙させる。`claude agents --json` はセッションの一覧で、定義の一覧ではない。
- 使われたモデルと effort: `claude -p --output-format stream-json --verbose` で起動し、サブエージェントを呼ばせる。記録 `~/.claude/projects/<プロジェクト>/<セッションID>/subagents/` の `agent-*.meta.json` の `agentType` と、対応する `agent-*.jsonl` の `"model"`・`"effort"` を照らし合わせる。最終行の `modelUsage` はモデルごとの合計なので、メインと同じモデルの役（opus）は見分けられない。サブエージェントに自分のモデル名を答えさせても、それは本人の申告で、裏付けにならない。
- 許可設定: 入れ子のセッションに `git push --dry-run …` を 1 つずつ実行させ、結果の `permission_denials` を見る。`--dry-run` なので、通っても送られない。auto モードのままだと、拒否したのが deny のルールか auto モードの判定かを見分けられない（メッセージは同じ）。deny だけの効果を確かめるときは、`--permission-mode default --settings '{"permissions":{"allow":["Bash(git push --dry-run *)","Bash(git -C * push --dry-run *)"]}}'` で起動する。allow に入っていても拒否されたものが、deny で止まったものである。`--permission-mode bypassPermissions` での入れ子起動は、auto モードの判定に断られる。
- tester 役の自走: main の detached ワークツリーを本体のルートを起点に作る。入れ子のセッションの evo-tester に、作業ディレクトリ・作業用ディレクトリ（リポジトリの外）・`EVO_VALIDATE_NAME`・`EVO_BIND_IP` を渡し、adaptive-validation-runner の手順で起動・`setup-site.js`・`smoke.js`・後片付けまでを任せる（2026-10-16 に 6/6 PASS、許可確認 0 件で完走）。片付けの結果は報告を鵜呑みにせず、メインがコンテナ・ボリューム・イメージの残りと `git worktree remove` が通ることで確かめる。
- `/next-task` の挙動: `--run` を付けずに入れ子のセッションで動かせば、ファイルを書き換えずに選定結果だけを確かめられる。
- deny のパターンは、`git push …` と `git -C <パス> push …` の両方の形で書く。片方だけだと、もう片方の書き方で抜ける。
- origin への `advisory/` ブランチの push の deny（2026-10-16 に確認）: 上の deny だけを確かめる起動で、`git push origin advisory/x:advisory/x`・`git push -u origin advisory/x`・`git push --set-upstream origin …`・`git -C <パス> push origin …`・`git -C <パス> push -u origin …` の 5 つ（いずれも `--dry-run` を最後に置く）が拒否され、通常のブランチへの push と、フォークの URL を指定した push は拒否されないことを確かめた。`-u` などのフラグを origin の前に置いた形は、`Bash(git push * origin *advisory/*)` の側で止まる。公開リポジトリの URL を直接書いた形（`…/evolution-jp.git` と `.git` なし）も拒否され、一時フォークの URL（`…/evolution-jp-ghsa-…`）は拒否されないことを確かめた。
- `*` は空にも当たるが、`Bash(git push * -f *)` の前後の空白は文字どおりに照合される。このため `git push -f origin x` には当たらない（`Bash(git push -f*)` が別に要る）。試験で `--dry-run` を `-f` の前に置くと、`--dry-run` が `*` に当たって抜けが隠れるので、`--dry-run` は最後に置く。

## 分かっている限界

- `model: opus` がどのモデルになるかは Claude Code が決め、リリースで変わる。今の値は「確かめ方」の手順で確かめる。メインのセッションが `opus[1m]` でも、サブエージェントは引き継がない。
- `evo-reviewer` は Write・Edit を持たないが、Bash を持つので、リダイレクトで書くことは仕組みとしては止まっていない。試験ではファイルの作成を頼んでも断ったが、それは指示に従った結果である。レビューの前後に、メインのセッションが `git status --porcelain` と `git rev-parse HEAD` を照合する。
- `.claude/settings.json` の deny は、コマンドの文字列で判定する。`main` をチェックアウトして追跡先がある状態で `git push`・`git push origin` と refspec を省くと、文字列に `main` が出ないので止まらない。この形は、GitHub のルールセット（main は PR 経由でだけ更新でき、強制 push と削除を禁止。2026-10-16 に設定）がサーバー側で拒否する。
- `.claude/settings.json` の deny は、リポジトリでのすべての Claude Code のセッションに効き、runner の実行中だけに絞れない。そのため、止めるのは main への push、強制 push、origin への `advisory/` ブランチの push（`advisory-runner` の修正ブランチ。公開リポジトリに出さないため）だけにしている。`advisory/` の deny は、`git push`・`git -C <パス> push` のそれぞれで、`origin <refspec>`・`<フラグ> origin <refspec>`・公開リポジトリの URL を直接書いた形に当たる。コマンドに `advisory/` が出てこない形（引数なしの `git push`、`--all`、`--mirror`、`advisory/` のブランチにいるときの `git push origin HEAD`）には当たらない。`advisory-runner` は、修正ブランチを `--no-track` で作って追跡先を持たせず、push はフォークの URL とブランチ名を明示して行う決まりで補う。この deny は `git push origin --delete advisory/…` のような削除の push も止めるので、誤って origin に出た `advisory/` のブランチは本人が消す。`-uf` のように `-f` をほかのフラグとまとめて書いた形は止まらない（当てようとすると、通常の push まで止まるパターンになる）。`gh pr merge`・`gh release`・タグの push は、本人の作業やリリース手順でも使うので止めない。
- 自動モードでは、役割（Agent の呼び出し）を 2 つ同じ応答で起こすと、片方の判定が済んだあとにもう片方が「判定なし」で断られることがある（2026-11-09 に tester と reviewer で何度も起きた）。役割は 1 つの応答に 1 つずつ起こす。並べて動かしたいときも、1 つ目を起こした応答のあとで 2 つ目を起こせば、どちらも裏で同時に動く。SendMessage で役割に続きを頼むときも同じ。
- ワークツリーの中で `git worktree add .claude/worktrees/<名前>` を相対パスで実行すると、そのワークツリーの中に入れ子で作られる。本体のルート `$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")` を起点にする。
- `evo-*` の定義は、セッションを始めたときの本体のチェックアウト（作業を始めたディレクトリ）の `.claude/agents/` から読まれる。本体の `main` が古く、定義が入る前のままだと、ワークツリーを最新にしても `evo-*` を呼べない（2026-10-24 の `/run-plan` で起きた）。`/run-plan` や `/run-issue` の前に本体のチェックアウトを最新にしてから、セッションを始める。始めたあとで気づいたときは、汎用のサブエージェントに `.agent/agents/<役割>.md` を読ませ、上の表のモデルを呼び出し時に `model` で指定して代わりにする。
