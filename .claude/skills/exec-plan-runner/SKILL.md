---
name: exec-plan-runner
description: GitHub の Issue から次のタスクを選び（`/next-task`）、Issue または ExecPlan を、人の確認を待たずに「準備 → 実装 → 範囲の照合 → 検証 → 自己レビュー → push → PR」まで役割を分けて進めるスキル。`/next-task`・`/run-issue <番号>`・`/run-plan <ExecPlan のパス>`・`/finish-task` を提供する。ユーザーが「次のタスク」「/next-task」「/run-issue」「/run-plan」「Issue を自走で直して」「ExecPlan を最後まで進めて」と依頼したときに使う。ExecPlan を作るだけなら exec-plan を使う。
---

# Exec Plan Runner

`exec-plan` が ExecPlan を「作る」スキルで、このスキルは Issue と ExecPlan を「回す」スキルである。
人が見るのは、マージの判断（指示）と、途中で止まったときの判断だけにする。
実装規約は `AGENTS.md`、役割の責務は `.agent/agents/*.md`、完了処理は `.agent/PLANS.md` を正本とする。

## 参照順

1. `AGENTS.md`
2. 対象の Issue、または ExecPlan
3. `.agent/agents/` の各役割（下の表）
4. `.github/codex-pr-rules.md`（PR のタイトル・本文・ラベル）
5. `.claude/skills/adaptive-validation-runner/SKILL.md`（画面や DB が絡む検証）

## 役割

| 役割 | 責務の正本 | この runner での書き込み |
|---|---|---|
| メイン（まとめ役） | `.agent/agents/orchestrator.md` | ワークツリーの用意、ExecPlan の記録とそのコミット、`/finish-task` の完了処理、push、PR の作成と本文の更新、GitHub への書き込みのすべて |
| explorer | `.agent/agents/explorer.md` | なし |
| planner | `.agent/agents/planner.md` | `.agent/plans/` と `assets/docs/core-issues.md` だけ |
| worker | `.agent/agents/worker.md` | 割り当てたファイルだけ。コミットまで行い、push はしない |
| tester | `.agent/agents/tester.md` | 渡されたときのテスト追加と `.agent/runs/` だけ。本体のコードは変えない。コミットはしない（足したテストはメインがコミットする） |
| reviewer | `.agent/agents/reviewer.md` | なし。ファイルにも GitHub にも書かない |

役割を別のエージェントに分けられるランタイムでは、各役割をそれぞれのエージェントに任せる。Claude Code での割り当て（モデル・effort・格上げのしかた）は `.claude/agents/README.md` を正本とする。
分けられないランタイムでは、1 つのセッションで同じ手順を順に行う。その場合も、不変条件・止まる条件・自己レビューは省かない。

この runner は、直列で進めるときも役割を分ける。役割ごとに求める推論の強さと観点が違い、自己レビューを実装した役から独立させるためである（`.agent/agents/orchestrator.md` の判断基準 1・8 に対する、この runner での例外）。

## 不変条件

どの段階でも守る。指示されても破らない。

1. push してよいのは、`gh issue develop` で作ったその Issue のブランチだけ。例外は `/finish-task` の完了処理用のブランチ（`/finish-task` を参照）と、ExecPlan が段階ごとに PR を分けるときの段階ごとのブランチ（「1 件ごとの繰り返し」の手順 9 を参照）。main・ほかのブランチ・タグへの push、強制 push、`gh release` はしない。PR のマージ（`gh pr merge <PR番号> --merge`）は、本人がその PR のマージをはっきり指示したときだけ、メインが行う。指示が無ければマージしない（過去の指示は、別の PR には及ばない）。例外として、次の版のまとめ用ブランチ（「次の版のまとめ用ブランチ」を参照）へのマージは、その節の条件を満たせば指示を待たずに行ってよい。
2. 非公開アドバイザリに関わる修正は扱わない。指示されたとき、またはログイン不要で外部から狙える深刻なアドバイザリ（`advisory-runner` の対象）と重なると分かったときは、止まって本人に返す。ログインが要るものと重なるときは止まらず、公開の Issue に中立的に書いて main で直す。公開の場（PR・Issue・コミット）に、アドバイザリの存在も内容も書かない。非公開アドバイザリの修正は、兄弟スキル `advisory-runner` で進める。
3. `security` ラベル付きの Issue では、PR 本文・コミット・自己レビューの要約に悪用の手順を書かない。「エスケープをそろえる」「権限を確かめる」のような中立的な書き方にする。
4. 顧客名・社名・個人名を書かない。

複数の Issue を同時に進めるかは、不変条件ではなく判断に任せる（「並走するとき」を参照）。

## 作業場所

Issue ごとに、メインが次の順でワークツリーを用意する。最初に、Project の Status を「対応中」にする（手順は `assets/docs/release-process.md` の「Project の Status」。すでに「対応中」なら何もしない）。`/run-plan` では、ExecPlan の Artifacts and Notes に挙がった対象の Issue すべてを「対応中」にする（`gh issue develop` で紐づけるのは先頭の 1 件だけのため）。次に、既にあるブランチは後から Issue に紐づけられないので、`gh issue develop` をブランチを作るより前に行う。

```bash
gh issue develop <番号> -R modxcms-jp/evolution-jp --name <種別>/<番号>-<短い名前> --base main
git fetch origin
ROOT=$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")
git worktree add "$ROOT/.claude/worktrees/issue-<番号>" <種別>/<番号>-<短い名前>
```

- `<種別>` は Conventional Commits の type（不具合は `fix`）。
- ワークツリーの中から相対パスで `git worktree add` すると入れ子になるので、必ず `$ROOT` を起点にする。シェルの変数はコマンドの呼び出しをまたいで残らないので、`$ROOT` は使うコマンドと同じ呼び出しの中で求めるか、先に絶対パスに解決してから使う。
- 各役割には、作業ディレクトリの絶対パスを必ず渡す。
- 役割のエージェントは、セッションの worktree の隔離を引き継ぐ。段階を積んでワークツリーが複数あるときは、役割を起こす前に、メインが `EnterWorktree` でそのワークツリーに入る（入っていないワークツリーには、役割も書き込めない）。
- tester が main と比べるときは、`git worktree add --detach <一時パス> origin/main` で別のワークツリーを使い、worker のワークツリーの checkout は切り替えない。
- セッションが今のワークツリーの外の git 操作を許さない（Claude Code の worktree に隔離されている）ときは、`git worktree add` を使えない。今のワークツリーを `gh issue develop` で作ったブランチに切り替えて使う（切り替える前に、未コミットの変更が無く、前の作業が push 済みであることを確かめる）。tester が main と比べるときは、`git archive origin/main` を作業用ディレクトリ（リポジトリの外）へ展開して代わりにする（`.claude/` と `compose.yml` は export-ignore で入らないので、`compose.yml` と `manager/docker/` を写し、スキルのスクリプトはワークツリー側のパスを使う）。
- 片付けは `/finish-task` で行う。

## 次の版のまとめ用ブランチ

今のまとめ用ブランチは無い（2026-11-29 から。1.3.0J の公開後に `develop/1.4` を main に入れ、main で 1.4 を開発している）。Issue はマイルストーンによらず main に向ける。公開した版の修正版は保守ブランチ（`release/1.3.x` など）から出し、持っていく範囲と手順は `assets/docs/release-process.md` の「保守ブランチ」を正とする。この節は、リリースの前に main を保つため、次の版のまとめ用ブランチをまた作るときの決まりとして残す。作るかと対象の版は本人が決め、作ったらここに書く。

まとめ用ブランチがあるときは、次の版に入れると決めた Issue（マイルストーンが今の開発中の版より後のもの）を、main ではなく、まとめ用のブランチ `develop/<版>`（例: 2026-11-11〜11-29 の `develop/1.4`）に向ける。main を今の版のリリースに向けて保ち、次の版の PR どうしを積み重ねずに済ませるため。

この節の対象の Issue と ExecPlan では、このスキルの手順に出てくる main（ブランチと PR の base、修正前と比べる基準、段階ごとのブランチの作り元と切り替え先、衝突を確かめる相手と取り込む元）を、すべて `develop/<版>`（`origin/develop/<版>`）と読み替える。

- ブランチと PR の base: `gh issue develop` の `--base` と PR の base を `develop/<版>` にする。修正前と比べるときの基準も `develop/<版>` にする。
- マージ: ドラフトを解除して Codex のレビューを受け、指摘を `/resolve-review` の仕分けで片付け、検証・自己レビューで高・中が残らず、CI が通ったら、メインが `develop/<版>` にマージしてよい（main へのマージは不変条件 1 のとおり本人の指示で行う）。
- Issue: main 以外へのマージでは `Closes` で Issue が閉じないので、マージしたらコメントを付けて手で閉じる。
- main に入った変更は、`develop/<版>` に main をマージして取り込む（強制 push しない。衝突はこの取り込みで解く）。
- 今の版のリリースの後に、`develop/<版>` → main の PR を 1 本作る（そのマージは本人の指示で行う）。その前に `develop/<版>` に main を取り込み、次の版の作りで書き直した判定を、main で増えた画面や処理にも当てる。main に入れたら、`develop/<版>` を消すかを本人に確かめ、この節の冒頭の「今のまとめ用ブランチ」を直す。

## 並走するとき

複数の Issue（または ExecPlan）を同時に進めるかは、メインが判断する。頼まれたときも、頼まれていないときも、並べても互いを崩さないと見極められれば並走してよい。並べないほうがよければ、理由を添えて順番を決める。次を判断の材料にする。

- 書き込むファイルが重ならないか。同じファイルや、同じ処理を別の形で触る Issue どうしは、片方の PR のマージ後に main を取り込んでから始めるほうが、衝突も検証のやり直しも少ない。
- 検証が互いを崩さないか。検証環境は Issue ごとに `EVO_VALIDATE_NAME`・`EVO_BIND_IP` を分ければ並べられる（`.claude/skills/adaptive-validation-runner/references/environment.md` の「並走するとき」）。比べるコードを `git archive` で展開するときは、展開先のフォルダーの名前にも `EVO_VALIDATE_NAME` を入れる（`a`・`b` のような名前だと、別の検証と同じ場所に書き込む）。
- ワークツリーの隔離（Claude Code）。1 つのセッションは一度に 1 つのワークツリーにしか入れず、役割のエージェントは、起こしたときのセッションの隔離を引き継ぐ（ほかのワークツリーでは Bash が動かない）。同じセッションで並べるときは、役割を起こす前にその Issue のワークツリーへ `EnterWorktree` で入る。役割が動いている間にセッションを別のワークツリーへ切り替えたときの影響は確かめていないので、切り替えは役割が終わってからにする。実装と検証を本格的に並べるなら、Issue ごとにセッションを分けるほうが確実。
- 計画づくり（planner）や下調べ（explorer）は、実装と書き込み先が重ならないので並べやすい。

並走しても、「1 件ごとの繰り返し」（範囲の照合・検証・自己レビュー・PR）は Issue ごとに行う。並走したかどうかと、その判断の理由は報告に書く。

## 1 件ごとの繰り返し

`/run-issue` では Issue 1 件、`/run-plan` ではマイルストーン 1 つを、この順で進める。

1. **事前確認**: Issue が開いていること、自分以外の担当者がいないこと、Issue に紐づくブランチと PR が無いことを確かめる。例外として、`/run-plan` で ExecPlan の Artifacts and Notes にブランチ（と PR）が記録されている場合は、それがあるのは正しい（そのブランチと PR を使う）。もう 1 つの例外は、本人が中断した run の続き。紐づくブランチがあっても、リモートに main にない変更が無く（PR も無い）、ローカルのワークツリーにだけ未 push のコミットがあるなら、引き継いでよい（止まらず、報告に書く）。引き継ぐ前に、そのコミットの後で main に同じ役割の正本（処理・文書）が入っていないかを確かめ、入っていればそちらにそろえて作り直す。
   - 非公開アドバイザリとの重なり（不変条件 2）: 次のどちらかに当たる Issue だけを確かめる。`security` ラベルが付いている。または、認証・権限の確かめ、出力のエスケープ、リクエストの値の受け取り方（DB に渡す前の安全化を含む）を変える。当たらない Issue は確かめずに進める（重なっても起きるのはマージ時の衝突だけで、非公開側が合わせる）。確かめるときは、メイン自身が、アドバイザリの一覧（`gh api repos/modxcms-jp/evolution-jp/security-advisories` の下書き・審査中の題名）と各非公開フォークの PR の変更ファイルを調べ、Issue の対象と突き合わせる。人には聞かず、題名以外の中身は読まない。ログイン不要で外部から狙える深刻なものと重なるときだけ、その番号を飛ばして止まる（照らした結果も公開の場に書かない）。ログインが要るものと重なるときは、そのまま進める。一覧を調べられないときは止まる。照合済みの番号は、照合したときから増えた分だけ確かめればよい。
2. **準備**: 「作業場所」の手順でワークツリーを用意し（既にあれば使う）、Issue の初期設定をそろえる。続けて、このあとの範囲の照合のために、開始時の HEAD を `git -C <パス> rev-parse HEAD` で控える。
   - アサイニー: `gh issue edit <番号> --add-assignee @me`
   - Issue タイプ: `gh issue edit <番号> --type <Bug・Feature・Task>`
   - ラベル: 不具合なら `fix`、必要なら `security`
   - 必要なら explorer に下調べを任せる。explorer の結果は手がかりとして使い、原因の根拠は worker と reviewer が自分で裏を取る。
   - Issue の原因が「未確認」「候補」と書かれているときは、実装の前に tester に main で再現させ、原因をファイルと行で確かめる。再現しない・原因が違うときは、直し方が Issue と違うので止まる。
3. **実装**: worker に、Issue（またはマイルストーン）、作業ディレクトリ、書き込んでよいファイル、確認のしかたを渡す。不具合の修正では、回帰テストを同じ PR に含めるよう伝える（書き込んでよいファイルにテストの置き場所を入れる。決まりは `assets/docs/testing.md` の「不具合の修正とテスト」）。worker はコミットまで行う。
4. **範囲の照合**: メインが `git -C <パス> diff --name-only <開始時の HEAD>..HEAD` で、この 1 件の変更が割り当てたファイルに収まっていることを確かめる（`/run-plan` では、前のマイルストーンの変更を含めないため）。PHP を変えた場合は、変えたファイルに `php -l` が通ることを確かめる。
5. **検証**: tester が、Issue に書かれた症状が直ったこと（`/run-plan` では、そのマイルストーンの Concrete Steps の期待どおりであること）を確かめる。画面や DB が絡む場合は adaptive-validation-runner を使う。
   - 検証の前に、変えた関数がどの入口（画面・テンプレート・TV・スニペットなど）から呼ばれるかを確かめ（必要なら explorer に任せる）、主な入口ごとに確かめる。Issue の書き方（「TV で」など）と実際の呼び出し経路が違うことがある。
   - CSS の規則やセレクタを足した・広げた変更では、計画の表の画面だけでなく、その規則が当たる画面も検証に入れる。`manager/actions/` と同梱のモジュール・プラグインのテンプレートを grep して洗い出す。
   - 修正前と修正後を比べる。修正前は main の detached ワークツリーと別の検証環境で確かめる。
   - 不具合の修正では、worker が足した回帰テストが、修正前のコードで失敗し、修正後に通ることを確かめ、結果に書く。テストが無いときは、その理由が `assets/docs/testing.md` の「不具合の修正とテスト」に合うかを確かめて書く。
   - 既存の処理を別の場所へ写したり、いくつかを 1 つにまとめたりした変更では、その処理に入力を渡すそれぞれの入口の実際の出力で、修正前後を比べる（例: 復元の処理なら、mysqldump で作ったファイルと PHP のダンパーで作ったファイルの両方）。「今の動きと同じ」だけで済ませると、写した元にあった不具合を見落とす。
   - 画面を計測して見た目を確かめる変更では、画面の数ではなく、ブロックの組み合わせ（同じ入れ物が続く、ページ送りが出る、2 枚目以降のタブ、権限で部品が消える など）を網羅するように、画面と状態を選ぶ。
   - 画面ごとにばらばらな見た目をそろえる整理では、main との比較は「計画外の違いが無い」ことしか確かめない。元から画面ごとに違う形（見出しの無いチェックボックスの行、欄の下の説明の字の大きさ など）は、比べても違いとして出ない。実装の前に、同じ役割の部品が画面ごとにどう違うかの一覧を tester に作らせ、そろえ方を本人に選択肢で聞く。
   - 管理画面の JS（画面の `<script>` と、画面が読む共通の JS）を足した・変えた変更では、一覧からリンクで画面を行き来する（シェルの画面遷移）検証と、画面を全体の読み込み（F5・URL の直打ち）で開く検証の両方を入れる。シェルの遷移では同じ window で JS が読み直され（`assets/docs/jquery-migration.md`）、全体の読み込みでは表より前の `<script>` の時点で表がまだ無いなど、片方でだけ動かないことがあるため。
   - 保存した値が変わらないかを確かめるときは、何も変えずに保存するだけでなく、1 項目だけ変えて保存する確認と、入力エラーで差し戻した画面の確認も入れる。変えた項目だけを送る画面や、送信した値を重ねて戻す画面があるため。
   - リクエストの値の読み方（型・既定値・許可する値）を変えた変更では、比べる入力に、画面のフォームとリンクが実際に送る値と、空文字を必ず入れる。修正前に空文字がそのまま使われていたなら、修正後も同じ結果になることを確かめる。型を絞ると、画面が送る特別な形（ゼロで詰めた数、空文字で表す「なし」など）が既定値に変わることがあるため。
   - 動きを変えない段階を含む ExecPlan や、名前・値を広く置き換える整理では、着手の前に修正前の動き（保存後の戻り先、差し戻しの URL、画面の項目など）を記録用のスクリプトで記録し、段階ごとに同じスクリプトで突き合わせる。違いを行ごとに「計画どおりの変化」と「不具合」に分ける。
     - 段階ごとの突き合わせは、その段階のシナリオだけでなく、全シナリオを全型（値を移した形なども含む）で流す。ある段階で絞った値の影響が、ほかの段階のシナリオに出ることがあるため（例: 後の段階で絞った値の影響が先の段階のシナリオに出て、最後の横断で初めて見える）。
   - 権限やグループで出し分ける変更では、検証の利用者に、インストール直後の既定のロールと、どのグループにも所属しない利用者を必ず入れる。全員をグループに所属させると、画面が部品ごと隠す場合の退行を見逃すため。
   - tester が作業ディレクトリ（またはそれをマウントした検証環境）で確かめている間は、worker にその作業ディレクトリを編集させない。直しが要るときは、tester の結果を受け取ってから worker に渡す。確かめている途中でファイルが変わると、修正前後の比較が成り立たないため。
   - tester がテストを足したとき（tester はコミットしない）は、メインがそのファイルを範囲の照合（手順 4 と同じ）にかけてからコミットする。
6. **自己レビュー**: メインが、未コミットの変更が残っていない（`git -C <パス> status --porcelain` が空）ことを確かめてから、レビュー前の `git -C <パス> status --porcelain` と `git -C <パス> rev-parse HEAD` を控える。残っていたら、手順 5 のとおりコミットするか、出どころを確かめる。reviewer には main との差分全体、Issue（または ExecPlan）、検証結果を渡す。reviewer は指摘を重大度（高・中・低）順に返し、無ければ「問題なし」と明記する。レビュー後に同じ 2 つを取り、変わっていないことを確かめる。変わっていたら止まる。
7. **修正**: 高・中の指摘があれば、worker が直し、tester が確かめ直し、reviewer が見直す。往復は 2 回まで。残れば worker を 1 回だけ格上げしてやり直し、それでも残れば止まる。低の指摘は直すか、PR 本文の「備考」に残す。
   - 直す前に、指摘を実際の運用で起きうるかで仕分ける。起きないもの（ありえない長さの値、ありえない名前への備えなど）は直さず、理由を PR 本文の「備考」に書く。そういう状態が起きたら別の異常で、そこで守る話ではない。外から入る値の安全化と権限の穴は、起きにくくても直す。
8. **記録**: ExecPlan があれば、メインが Progress（このマイルストーンを完了に）と Surprises & Discoveries を更新してコミットする。Issue へのコメントは、PR で足りるので行わない。
9. **push と PR**: メインがブランチを push し、PR を作る。
   - タイトル・本文・ラベルは `.github/codex-pr-rules.md` に従う。「確認手順」に検証の結果、「備考」に自己レビューの結果（指摘と対応、または問題なし）を書く。
   - `/run-issue` では `Closes #<番号>` を入れ、下書きにしない（自己レビューを通したものだけを出すため）。
   - `/run-plan` では、PR がまだ無ければ最初のマイルストーンで下書きの PR を作り、対象の Issue すべてを `Refs #<番号>` で挙げる。作ったブランチと PR は、次の push の前に ExecPlan の Artifacts and Notes に記録する。2 つめ以降は同じ PR に push し、本文を更新する。最後のマイルストーンで、対象の Issue すべてを `Closes #<番号>` に改める。ただし ExecPlan が段階ごとの PR の分け方を決めているとき（Decision Log や Artifacts and Notes に「1 段階を 1 PR」などとあるとき）は、それに従い、分ける段階ごとに前の PR のマージを待ってから main から新しいブランチと PR を作る（その PR は下書きにしない）。最後の PR で `Closes #<番号>` にし、それまでは `Refs #<番号>` にする。段階ごとのブランチは `gh issue develop` で Issue に紐づけず、`git switch -c`（または `git worktree add -b`）で `origin/main` から作る。紐づいたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため。
   - push のあと `gh pr checks <PR番号> --watch` で CI を待つ。PR を作った直後で「no checks reported」と出たときは失敗とみなさず、少しおいてやり直す。やり直しても変わらないときは、`gh pr view <PR番号> --json mergeable` が `CONFLICTING` でないかを確かめる（main と衝突していると、pull_request のワークフローが動かない。衝突は止まる条件）。

PR に付くほかのレビュー（Codex など）への対応は、この繰り返しに含めない。次の `/run-issue` に入る前に、runner が前の PR について review-agent の `/resolve-review <PR番号>` を行う（このときは runner の実行中として、下の「確認を省く範囲」に従う）。仕分けは reviewer、修正は worker、push と GitHub への書き込みはメインが行う。review-agent が「ユーザー判断を仰ぐ」に分類した指摘があれば、止まって人に返す。人が runner とは別に `/resolve-review` を頼んだときは、review-agent の通常の確認に従う。

Codex のレビューは、PR を開いたときと「@codex review」のコメントで動き、push しただけでは見直されない。指摘に対応したあと見直しを頼むのは、必要と判断できるとき（対応で手順や判定のしかたを変えた、影響の広い変更をした など）だけにする。文言の手直しや小さな修正では頼まない。完了したかは、Codex のサマリーコメントに埋め込まれた `codex-review-state` の JSON で、`code_review.commit_sha` が今の head と同じで `status` が `completed` かを見る（サマリーの本文に出る文字では判定しない）。

## 止まる条件

次のどれかに当たったら、先へ進まずに止まる。

- 「要相談」に当たる判断が出た（DB スキーマの変更、互換性を損なう変更、Issue で決まっていない挙動の選択、Issue の「直し方の案」と違う直し方が要る など）。互換性に関わるのは、外から使われうるもの（public の API、tpl、イベント、設定キー、DB の列）を変える・消すときだけ。1 つのファイルの中だけで使う定数や private の関数を消すのは内部の判断なので、止まらずに決め、`breaking change` のラベルも付けない
- Issue が閉じている。自分以外の担当者、紐づくブランチ、PR のどれかが既にある（`/run-plan` で ExecPlan に記録されたブランチと PR、および手順 1 の本人が中断した run の引き継ぎは除く）
- 対象の ExecPlan が一意に決まらない（`/finish-task`）
- 割り当てた範囲の外を直す必要が出た。または差分が想定より大きい（目安: 変更ファイルが Issue の「場所」に挙がったファイル数の 2 倍を超える）
- Issue 1 件のつもりが、ExecPlan を作るべき規模だと分かった（`.claude/skills/exec-plan/SKILL.md` の「Issue との関係」の判断の材料による）
- `php -l` などの静的な確認が通らない。または検証できない（環境が立たない、再現しない）
- 自己レビューで、格上げのあとも高・中の指摘が残る
- reviewer の前後で、作業ディレクトリの状態か HEAD が変わった
- push 後に CI が失敗した。または main との衝突で rebase が要る
- ExecPlan に「本人の確認を得てから行う」と書かれた手順に来た
- ログイン不要で外部から狙える深刻な非公開アドバイザリと重なると分かった
- 許可確認が出て、先に進めない

止まったときの Project の Status は「対応中」のまま残す（本人が続きを決める）。本人がやめると決めたときだけ「未対応」に戻す。止まる理由に「Status が対応中」は含めない（紐づくブランチ・PR の確認は、重複作業を防ぐためのもの）。

止まったら、次の 4 つを 1 か所にまとめて人に返す。

```text
止まった理由: <止まる条件のどれに当たったか>
決めてほしいこと: <選択肢があれば並べる>
ここまでの状態: <ブランチ、ワークツリーのパス、最後のコミット、PR>
再開のしかた: <決まったあとに実行するコマンドや手順>
```

## 確認を省く範囲

この runner の実行中は、ほかのスキルやエージェント定義にある次の確認を省いて先へ進む。runner を呼んだこと自体（`/next-task --run` から渡された場合を含む）を、その Issue または ExecPlan についての実装・ブランチ作成・コミット・push・PR 作成の明示指示とみなす。`--run` の無い `/next-task` は、明示指示にならない。

各スキルにある「`exec-plan-runner` から呼ばれたとき」と「`exec-plan-runner` の実行中」は同じ意味で、同じセッションで `/run-issue`・`/run-plan`・`/finish-task`（`/next-task --run` から渡されたものを含む）、または兄弟スキル `advisory-runner` の `/run-advisory` を実行している間に限る。人が runner とは別に頼んだ作業（単独の `/resolve-review`・`/handoff`・`/create-plan` など）は、各スキルの確認に従う。「スキップ禁止」などと書かれた確認も、下の表にあれば省く。

| 場所 | 省く確認 | runner での扱い |
|---|---|---|
| `.claude/skills/project-worker/SKILL.md` の `/handoff` | 「コミットして push しますか？」 | worker がコミットし、メインが push する |
| `.claude/skills/project-worker/SKILL.md` の `/work` 手順 2 | 初回着手時の `skill:init` | 行わない。スキル成長ループは `/finish-task` で `.agent/PLANS.md` に従って行う |
| `.claude/skills/issue-resolver/SKILL.md` の規則 4・14 と `implement-fix` の手順 1 | 調査報告へのエンジニア承認 | 承認を待たずに実装へ進む。調査の結果は PR 本文に書く。直し方が Issue の案と違えば止まる |
| `.claude/skills/exec-plan/SKILL.md` の `/create-plan` 手順 7 と「明示指示が必要」の規則 | 実装・ブランチ作成・コミット・PR 作成の前の明示指示 | runner の呼び出しを明示指示とみなす。ExecPlan を新しく作る必要が出たら止まる |
| `.claude/skills/review-agent/SKILL.md` の規則 11・12 と `/resolve-review` のステップ 2・5・6 | 対応方針、push、GitHub への返信と resolved 化の確認 | 確認せずに進める。push と GitHub への書き込みはメインが行う |
| `.agent/agents/reviewer.md` の「書き込み権限」 | GitHub への返信と resolved 化の前の確認 | reviewer は書かない。メインが確認せずに行う |
| `AGENTS.md` の「レビュー時」手順 1 の resolved 化 | push 後の resolved 化のユーザー確認 | 確認せずに進める（review-agent の行と同じ） |
| `AGENTS.md` の「レビュー時」手順 2・3 と `.claude/skills/doc-maintainer/SKILL.md` の `/pr-sync` 手順 1・5 | 追加コミット後の `/pr-sync` 実行と、乖離の一覧への確認 | メインが確認せずに PR 本文を更新する |
| `AGENTS.md` の「コミット前（ドキュメント変更時）」と `.claude/skills/doc-maintainer/SKILL.md` の `/doc-audit` 手順 4・`/doc-fix` 手順 4 | ドキュメントの問題の修正方針とコミットの確認 | worker が確認せずに直してコミットする。直せない問題は、自己レビューの指摘として扱う |

省かないもの:

- `.agent/PLANS.md` の完了処理プロトコルの、完了処理の前のユーザー確認と、スキル成長ループの中の学びをスキルへ反映するかの確認
- 不変条件
- 止まる条件

## コマンド

ここに挙げたコマンドは、このスキルの中の手順の名前で、Claude Code の入力欄からは直接呼べない（`Unknown command` になる）。入力欄では `/exec-plan-runner finish-task 667` のようにスキル名に続けて書くか、「#667 の完了処理をして」と言葉で頼む。ほかのスキルの手順も同じ。人に案内するときも、この呼び方で書く。

### /next-task [--run]

GitHub の開いた Issue から、次に着手する候補を出す。候補の条件は、ここを正本とする（ほかのスキルからは参照するだけにし、写さない）。タスクの管理の決まりは `assets/docs/release-process.md` の「マイルストーン」。

1. 先に片付けるものを示す（完了処理はユーザー確認のあとにだけ行う）。
   - `.agent/plans/` 直下の ExecPlan のうち、Artifacts and Notes の `Issue:` がすべて閉じたもの: `/finish-task` を提案する
   - 子がすべて閉じた親の Issue（`sub_issues_summary.completed` が `total` と同じで 0 でない）: 閉じてよいことを示す
2. 開いた Issue を集め（`gh api --paginate "repos/modxcms-jp/evolution-jp/issues?state=open&per_page=100"`。`pull_request` を持つものは PR なので除く）、一覧の値だけで決まる次の条件で絞る。
   - 依存先がすべて閉じている（`issue_dependencies_summary.blocked_by` が 0）
   - 子を持つ親の Issue ではない（`sub_issues_summary.total` が 0。親は、子を候補にする）
   - 自分以外の担当者がいない
3. 残りを、マイルストーンの期日の早い順に並べる。期日の無いマイルストーンはその後、マイルストーンの無い Issue（時期の決まっていないもの）は最後にする。同じマイルストーンの中の順は決めない。
4. 並べた順に 1 件ずつ次を確かめ、当てはまるものを候補にする。3〜4 件そろったら打ち切る。
   - 進行中でない: Project の Status が「対応中」でない（`gh project item-list 7 --owner modxcms-jp --format json --limit 200 --query 'status:対応中' --jq '[.items[].content.number]'` を 1 回だけ取り、その番号に含まれない。対応中の項目だけを取るので、項目が増えても漏れない。`assets/docs/release-process.md` の「Project の Status」を参照）。加えて、開いた PR の本文（`gh pr list --state open --json number,body` を 1 回だけ取る）に `#<番号>` が無い（Status の付け忘れの保険。`Refs` は GitHub の紐づけにならないので、本文で探す）
   - 止まっていない: コメントに `止まっている理由:` で始まる行が無い（依存先が Issue でない理由で止まっているときは、Issue のコメントにこの書き出しで理由を書き、止まる理由が無くなったらそのコメントを消す）
5. 候補を選択肢で示し、選んでもらう。各候補には、マイルストーン、ExecPlan の有無（Issue のコメントか `.agent/plans/` にあるか）、無ければ作るべきかの見立て（`.claude/skills/exec-plan/SKILL.md` の「Issue との関係」の判断の材料による）を添える。この時点ではファイルも GitHub も書き換えない。
6. `--run` が無ければ、選ばれた Issue と次に実行するコマンドを示して止まる。
7. `--run` があれば、選ばれた Issue を次のように進める。`--run` は、下の「作ると決めた」場合の `/create-plan` によるブランチ作成とコミットの明示指示も兼ねる（`exec-plan` の「明示指示が必要」の規則）。
   - ExecPlan がある: `/run-plan <ExecPlan のパス>`
   - 作らない: `/run-issue <番号>`
   - 作ると決めた: 「作業場所」の手順でその Issue のブランチとワークツリーを作り、`exec-plan` スキルの `/create-plan` を行う。ブランチを ExecPlan の Artifacts and Notes に記録してコミットし、push せずに作成を告げて止まる（本人が計画を確かめてから `/run-plan` で進める）

非公開で扱うセキュリティ修正は公開の Issue にならないので、候補に出ない（着手は本人の指示で、advisory-runner で行う）。

### /run-issue <番号>

ExecPlan の無い Issue を 1 件直す。

1. 「1 件ごとの繰り返し」を手順 1 から 9 まで行う。ExecPlan が無いので、手順 8 の記録は無い。
2. CI が通ったら、PR の URL、自己レビューの結果、検証の結果を短く報告して終える。マージは、本人が指示したときだけ行う（不変条件 1）。

### /run-plan <ExecPlan のパス>

ExecPlan をマイルストーンごとに進める。

1. ExecPlan を読み、Progress の最初の未完了のマイルストーンを特定する。対象の Issue は、ExecPlan の Artifacts and Notes に挙がった Issue のすべてとする（無ければ止まる）。事前確認は、対象の Issue すべてに対して行う。
2. ExecPlan の Artifacts and Notes にブランチ（と PR）が記録されていれば、それとそのワークツリーを使う（ワークツリーが無ければ、そのブランチで `git worktree add` する）。`/next-task --run` で作った ExecPlan は、この形でブランチが記録されている。記録があるときも、対象の Issue すべての Status を「対応中」にそろえる（計画を作ったあとで対象に足した Issue があるため。手順は「作業場所」と同じ）。記録が無ければ、「作業場所」の手順で新しく用意する。`gh issue develop` で紐づけるのは、対象の Issue のうち先頭に書かれたもの 1 件にする。
3. マイルストーンごとに「1 件ごとの繰り返し」を行う。worker に渡す書き込み範囲は、そのマイルストーンの Plan of Work と Concrete Steps に挙がったファイルにする（ExecPlan の記録はメインが行う）。
4. マイルストーンが終わるたびに同じ PR へ push し、次のマイルストーンへ進む。ExecPlan が段階ごとの PR の分け方を決めているときは、「1 件ごとの繰り返し」の手順 9 のとおり段階ごとに PR を分け、前の PR のマージを人に任せて止まる（マージ後に `/run-plan` を呼び直すと、次の段階から続ける）。本人に続けるよう頼まれていて止まれないときは、前の段階のブランチから次の段階のブランチを作って検証と自己レビューまで進め、push して、前の段階のブランチを base にした PR を作ってよい（手元のコミットだけで残すと、進み具合が PR の一覧から見えない）。作ったブランチと PR は ExecPlan の Artifacts and Notes に記録する。積んだ PR は base が main でないので、main との衝突が CI にも mergeable にも出ない。PR を作る前と、前の段階の PR をマージする前に、`git merge-tree --write-tree <段階のブランチ> origin/main` で main との衝突を確かめ、衝突したら前の段階のブランチに `origin/main` を取り込んでから次の段階に取り込んで解く。前の PR がマージされたら、次の PR の base を main（次の版のまとめ用ブランチに向けた ExecPlan では `develop/<版>`）に切り替える。切り替える前にそのブランチへ `origin/main`（同じく `origin/develop/<版>`）を取り込み、その段階で消した・移したファイルに main 側で入った変更が、新しい実装にも要るかを確かめる。
   - 画面の使い勝手が変わる段階では、PR を出したら、本人が触れるお試し環境を渡して、マージの前に使ってもらう。計画の段階では出なかった問題（決めた動きが実際には使いにくい など）が、上の段階を積む前に見つかる。環境は作業ツリーとは別の場所に、その段階のブランチを `git archive` で取り出し（`compose.yml` と `manager/docker/` は写す）、`EVO_BIND_IP=127.0.0.1` で立てる（Windows 側のブラウザから開けるように）。立て方は `.claude/skills/adaptive-validation-runner/references/environment.md` に従い、片付けは本人に聞いてから行う。
5. すべてのマイルストーンが終わり CI が通ったら、`gh pr ready <PR番号>` で下書きを解除し、報告して終える。マージは、本人が指示したときだけ行う（不変条件 1）。完了処理は `/finish-task` で行う。

### /finish-task <Issue 番号 | ExecPlan のパス>

PR がマージされたあとの片付けと完了処理を行う。完了処理の中身は `.agent/PLANS.md` の「完了処理プロトコル」を正本とする。タスクの状態は Issue の開閉で表すので、状態を書き換える手順は無い。

1. 対象の ExecPlan を特定する。ExecPlan のパスならそれ。Issue 番号なら、`.agent/plans/` 直下で Artifacts and Notes の `Issue:` にその番号を含む ExecPlan。`Issue:` で見つからなければ、`.agent/plans/` 直下を `#<番号>` で検索し、当たる ExecPlan があれば止まって本人に確かめる（`Issue:` の書き漏れの見込みがあるため）。一意に決まらなければ、推測で進めずに止まる。ExecPlan が無ければ、手順 2 の片付けだけを行い、手順 8 へ進む。
2. 対象の Issue のうち、PR が MERGED のもの（`gh pr view <PR番号> --json state`）について、ワークツリーを片付ける（runner を使わずに進めたなどで、ワークツリーが無ければ飛ばす）。
   `git worktree remove "$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")/.claude/worktrees/issue-<番号>"`
3. ExecPlan の `Issue:` の Issue が、すべて閉じたことを確かめる。まだ開いているものがあれば、ここで終える。Progress と Validation and Acceptance が完了の状態かも確かめる。
4. 実装と検証の完了を告げ、完了処理へ進む前にユーザー確認を取る（省かない）。
5. 確認が取れたら、メインが完了処理用のブランチとワークツリーを main から作る。ブランチ名には ExecPlan の短い名前を入れ、同じ日の完了処理と重ならないようにする。
   ```bash
   git fetch origin
   ROOT=$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)") && git worktree add --no-track -b docs/finish-<YYYY-MM-DD>-<短い名前> "$ROOT/.claude/worktrees/finish-<短い名前>" origin/main
   ```
6. そのワークツリーで、ExecPlan のアーカイブとスキル成長ループを `.agent/PLANS.md` のとおりに行う。スキル成長ループは省かない。次の順に行う。
   - 完了処理用のワークツリーをマウントした検証環境を、ほかと重ならない `EVO_VALIDATE_NAME`・`EVO_BIND_IP` で立てる（`EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> docker compose --project-directory <完了処理用のワークツリー> -f <完了処理用のワークツリー>/compose.yml -f <完了処理用のワークツリー>/.github/validation/compose.validation.yml up -d --build`）。シェルの状態はコマンドをまたいで残らないので、`setup-site.js` と片付け（`down -v --rmi local`）のコマンドにも、同じ値を毎回先頭に付ける。起動の前に、`.claude/skills/adaptive-validation-runner/references/environment.md` の「並走するとき」の確認を行う。
   - その環境に `setup-site.js` でインストールする。インストールしていないと、`php evo.php` のコマンドは `This site is not installed. ...` を出して終了コード 1 で止まる。`setup-site.js` はコンテナがマウントしているワークツリー（完了処理用のワークツリー）の `sample.htaccess` を書き戻すので、カレントやスクリプトの場所は問わない。
   - アプリのコンテナで `php evo.php skill:init` → `skill:status` → `skill:complete --strict` を行う（`docker exec -w /var/www/html <名前>-app php evo.php …`）。`learning.json`・`proposal.json`・`trace.jsonl` は、`skill:complete` の前にメインが書く（書式は `.agent/runs/README.md` とテンプレート）。
   - 前例どおり、次の run の雛形（`skill:complete` が作る）と `.agent/skill-metadata/<スキル名>/` も残す（`skill:sync` で更新する）。
   - 学びをスキルへ反映するかの確認は省かない。反映すると決まったものは、完了処理とは別の PR で入れる。
   - 終わったら検証環境を片付け、追跡外の `manager/includes/config.inc.php` を消す。
7. コミットしてブランチを push し、PR を作る（不変条件 1 の例外。マージは本人の指示で行う）。PR がマージされたら、完了処理用のワークツリーを `git worktree remove` で片付ける。
8. 完了処理まで終えたことを告げ、`/next-task` の候補を挙げて終える。
