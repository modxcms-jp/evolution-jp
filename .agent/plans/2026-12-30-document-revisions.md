# ExecPlan: リソースの変更履歴（リビジョン）

## Purpose / Big Picture

公開側のリソースの内容が「いつ・誰の操作で・どう変わったか」を管理画面で見られるようにし、過去の内容へ、全体でも項目ごとでも戻せるようにする。間違えて上書きしても戻せるので、非エンジニアの担当者が安心して更新できる。

## Progress

- [x] (2026-12-30) 調査と設計の合意（Decision Log の「本人」の行）
- [ ] M1: 文書の中身の読み書き（`EvoDocumentContent`）を、下書きの採用から抜き出す
- [ ] M2: 表 `revisions` を作り、保存・名前の変更・採用で記録する。世代の削除と設定、完全な削除も
- [ ] M3: 一覧と比較の画面
- [ ] M4: 復元（全体・項目ごと）、1 件の削除、CLI

## Surprises & Discoveries

- 新しい表は `create_tables.sql` に書くだけで、既存のサイトにもアップデートで作られる（`EvoSetup::upgrade()` が毎回 `CREATE TABLE IF NOT EXISTS` を流す。`assets/docs/migrations.md`）。マイグレーションは要らない
- 文書を書く処理は 1 か所ではない。編集画面・名前の変更・下書きの採用のほか、QuickManager・DocManager・`DocAPI::update()`・`content:extract-datauri`・プラグインが、直接 `site_content` と `site_tmplvar_contentvalues` を書く
- TV（テンプレート変数）の値が既定値と同じか空なら、`site_tmplvar_contentvalues` に行が無い（`DocAPI::tmplvarValueForSave()` が false を返す）。「行が無い」ことも内容の一部として残さないと、復元で前の値が消えない
- jsdiff 10.0.1 を測った結果: 配布 zip の増加は約 13KB（`diff.min.js` 43,506 バイトとライセンス文）。日本語の短い例文では、変わった数字と語だけが示された。約 2 万字の比較は Node.js で約 0.07 秒。ライセンスは BSD-3-Clause

## Decision Log

- 2026-12-30 / 本人: 記録する項目は下書きと同じ範囲（7 項目と TV）。全項目を記録する案は、並べ替えや一括公開でも件数が増え、見えるのに戻せない項目ができるので採らない
- 2026-12-30 / 本人: 保存の前後に同じ記録の処理を呼び、最新の記録と違うときだけ残す。保存後だけの案は、導入後の最初の編集で元の内容が残らない。保存前だけの案は、変更者と日時が 1 つずれる
- 2026-12-30 / 本人: 1 件ごとに全体を保存する。差分だけの保存は、途中の行が消えると復元できない。文書ごとに最新 30 件まで残し、期間では消さない（年に 1 回しか更新しないページの、唯一の前の内容が消えるため）
- 2026-12-30 / 本人: 復元は公開中の文書へすぐ反映する。下書きへの復元は、承認ワークフローを作るときに足す
- 2026-12-30 / 本人: 差分の計算は jsdiff を使う。左右に並べず 1 列で示す
- 2026-12-30 / 本人: 変更理由の入力欄は作らない。きっかけ（`source`）だけを自動で残す
- 2026-12-30 / 本人: 閲覧と復元の権限は編集画面と同じにし、新しい権限を作らない。1 件の削除を初めから入れる
- 2026-12-30 / 本人: 表は種類の列を持つ共通の `revisions` にする。将来エレメントを足すときに、表とクラスの改名や移行が要らない。種類の登録の仕組みや interface は作らない
- 2026-12-30 / Claude: 表の名前を `site_revisions` にしない。古いバックアップを戻すと現れる旧表 `site_revision` と 1 字違いで紛らわしい
- 2026-12-30 / Claude: 導入後の最初の記録は `initial` にし、履歴の外での変更（`external`）と分ける。どちらも「保存の直前に、最新の記録と違う内容があった」場合だが、同じ表示では、何もしていない人が変更したように読める
- 2026-12-30 / Claude: DB のスナップショットに中身ごと含める（`EvoBackupManager::structureOnlyTables()` に足さない）。外すと、サーバーの移転や障害からの復旧で履歴を失う
- 2026-12-30 / Claude: 履歴を書けないときも文書の保存は止めない。履歴のために更新ができなくなるほうが困る。書けなかったことは画面とシステムログに出す。復元だけは、戻す前の内容を記録できなければ行わない

## Outcomes & Retrospective

## Context and Orientation

用語:

- 文書（リソース）: サイトの 1 ページ。`site_content` の 1 行
- TV: テンプレートごとに足せる文書の入力欄。値は `site_tmplvar_contentvalues`
- リビジョン: 公開側の文書に入った内容の、ある時点の記録。書いたあとは中身を変えない。画面では「変更履歴」と呼ぶ
- 採用: 下書きの内容を文書へ書くこと。今すぐと、予約した時刻の 2 つがある
- `a`: 管理画面の画面・操作の番号。`manager/index.php` の `switch` が振り分ける

先に読む文書: `assets/docs/drafts.md`・`assets/docs/database.md`・`assets/docs/permissions.md`・`assets/docs/template-system.md`・`assets/docs/manager-components.md`・`assets/docs/manager-narrow.md`・`assets/docs/ui-wording.md`・`assets/docs/testing.md`。

記録の処理を足す場所:

- `manager/processors/document/save_resource.processor.php`（a=5。新規と更新）
- `manager/includes/extenders/ex_docapi.php` の `rename()`（a=147。ツリーでの名前の変更）
- `manager/includes/draft_adoption.class.inc.php` の `adoptNow()`（a=129）と `adoptClaimed()`（予約の採用。公開側の要求で動く）

ほかに関わる場所:

- `manager/includes/draft_store.class.inc.php`: 中身の 7 項目の定義 `FIELDS`
- `manager/includes/extenders/ex_docapi.php`: `update()`・`saveTmplvars()`・`templateTmplvars()`・`purge()`
- `manager/includes/extenders/ex_managerapi.php`: `documentEditorDenial()`・`canOpenDocumentEditor()`・`editLocks()`・`can()`
- `manager/actions/document/mutate_content/action_buttons.php`・`manager/actions/document/document_data.static.php`・`manager/includes/controls/document_menu.class.php`: 画面の入口
- `manager/includes/settings_form.definition.inc.php`・`manager/includes/default.config.php`・`manager/includes/lang/`: 設定と文言

## Plan of Work

### 責務の分け方

- 下書き（`EvoDraftStore`・`EvoDraftAdoption`）: これから公開する内容
- リビジョン（`EvoRevisionStore`・`EvoDocumentRevision`）: 公開側の文書に入った内容の記録と復元。公開してよいかは判断しない
- 承認（作らない）: 将来、下書きと採用の間に入る。自分の表を持ち、対象の下書きは `content_hash` で見分け、公開は既存の採用を呼ぶ

承認とエレメントのために先回りした列や処理は作らない。妨げないために守るのは、次の 3 つだけ。リビジョンは作ったあとに変えず ID で指せる。比較の画面の部品は「前の値・後の値」の組を受け取り、リビジョンの行に依存しない。復元は「戻す値を作る」と「文書へ書く」を分ける。

### 表

`manager/includes/setup/create_tables.sql` に足す:

    CREATE TABLE IF NOT EXISTS `{PREFIX}revisions`
    (
        `id`            int(10)     NOT NULL AUTO_INCREMENT,
        `type`          varchar(20) NOT NULL COMMENT 'document',
        `target_id`     int(10)     NOT NULL,
        `content`       mediumtext  NOT NULL,
        `source`        varchar(20) NOT NULL,
        `restored_from` int(10)     NOT NULL DEFAULT '0',
        `editedon`      int(20)     NOT NULL DEFAULT '0',
        `editedby`      int(10)     NOT NULL DEFAULT '0',
        PRIMARY KEY (`id`),
        KEY `idx_target` (`type`, `target_id`, `id`)
    ) {TABLE_OPTION} COMMENT ='Contains revisions of site contents.';

`content` は JSON。文書では次の形にする。`tmplvars` は TV の ID をキーにし、今のテンプレートの TV のうち、行のあるものだけを入れる。キーの順は、項目は `FIELDS` の順、TV は ID の順に固定する（同じ内容なら同じ文字列になり、比べるのに使える）。

    {"template":3,"fields":{"pagetitle":"…","content":"…"},"tmplvars":{"12":"…"}}

`source` の値:

- `initial`: 履歴を始めたときの内容
- `create`: 新規作成
- `edit`: 編集画面での保存
- `rename`: ツリーでの名前の変更
- `draft`・`scheduled`: 下書きの採用（今すぐ・予約）
- `restore`: 復元。`restored_from` に元のリビジョンの ID を入れる
- `external`: 履歴の処理を通らない変更（プラグイン・CLI など）

### クラス

どれも状態を持たない `final` の静的クラスにし、使う所で `require_once` する。値を伴う SQL は `db()->table()`・`db()->run()` で書く。

`EvoDocumentContent`（`manager/includes/document_content.class.inc.php`。M1）は、文書の中身の範囲と読み書きを受け持つ。下書きの採用と復元が共有する。

- `FIELDS`: `EvoDraftStore::FIELDS` を移す
- `read(int $docid): ?array`: 今の `template`・`fields`・`tmplvars`・`editedon`・`editedby`。文書が無ければ null（M2 で足す）
- `write(int $docid, array $fields, array $tmplvars, array $extra = []): bool`: `EvoDraftAdoption::write()` の、文書と TV を書く部分。TV は `saveTmplvars()` に渡す形（false は行を消す）で受ける。失敗したら false

`EvoRevisionStore`（`manager/includes/revision_store.class.inc.php`。M2）は、行の読み書きを受け持つ。中身の意味は知らない。

- `latest(string $type, int $targetId): ?array`・`find(int $id): ?array`・`all(string $type, int $targetId): array`（新しい順）
- `add(string $type, int $targetId, array $content, string $source, int $editedon, int $editedby, int $restoredFrom = 0): int`: 足して、件数の上限を超えた古い行を消す。戻り値は ID
- `delete(int $id): void`・`deleteAll(string $type, int $targetId): void`
- 行の追加と削除はここだけで行う。行の中身を変えるメソッドは作らない

`EvoDocumentRevision`（`manager/includes/document_revision.class.inc.php`。M2・M4）は、文書の記録と復元の規則を受け持つ。

- `before(int $docid): bool`: 書く直前に呼ぶ。今の内容が最新の記録と違えば、記録が無ければ `initial`、あれば `external` で残す。変更者と日時は文書の `editedby`・`editedon`
- `after(int $docid, string $source, int $restoredFrom = 0): bool`: 書いた直後に呼ぶ。最新の記録と違えば残す。`create` のときは、同じ ID の古い記録を先に消す（古いバックアップを戻したあとなどに、ID が使い直されることがある）
- `changes(array $before, array $after): array`: 違う項目のキー
- `restore(int $revisionId, array $keys, string $baseHash): array`: M4 で書く。採用と同じく、理由を返す（無ければ `[]`）

`before()`・`after()` は、設定が 0 なら何もせずに true を返す。`EvoDbException` と JSON の例外を受け止め、システムログに残して false を返す。知らせを画面に出すのは、管理画面の呼び出し側（予約の採用は公開側で動くので、ログだけ）。

### 記録する位置

- 新規の保存: `OnDocFormSave` のあとに `after($id, 'create')`
- 更新の保存: `OnBeforeDocFormSave` の前に `before()`、`OnDocFormSave` のあとに `after($id, 'edit')`。プラグインが変えた値も同じ 1 件に入る
- 名前の変更: 変わる項目があると決まったあと、書く前に `before()`、`OnDocFormSave` のあとに `after($id, 'rename')`。エイリアスだけの変更では、内容が同じなので増えない
- 採用: 文書を書く直前に `before()`、書けたあと、下書きの行を片付ける前に `after()`

新規・更新の保存は途中で止まる（差し戻しの）経路が多い。`before()` だけが動いても、記録されるのは今の内容なので害は無い。

### 上限

システム設定 `revision_keep`（既定 30、0 で記録しない）。「下書き機能」の設定の隣に置く。0 にしても、すでにある記録は消さず、画面では見られるままにする。減らしたときは、その文書を次に保存したときに減る。

### 画面（M3）

「変更履歴」の画面（GET）を 1 つ作る。番号は、着手のときに `manager/index.php` の空きを確かめて決める（2026-12-30 の時点では a=153 が空いている）。入口は、編集画面とリソース情報のボタン。開けるのは、その文書の編集画面を開ける人（`canOpenDocumentEditor()`）。

- 一覧: 日時・変更者・きっかけ・変わった項目の名前。最新の記録が今の内容と同じなら「今の内容」と示し、違えば（履歴の外で変わったとき）先頭に、まだ記録していない今の内容があることを示す。画面を開いただけでは何も書かない。変更者のユーザーが消えていれば、その旨を出す
- 比較: 行を選ぶと、今の内容との違いを項目ごとに出す。「このとき変わった所」に切り替えると、1 つ前の記録との違いになる
- 本文など HTML の入る項目は、タグを除いた文章の差分を既定にし、HTML の差分に切り替えられる。文章が同じで HTML だけが違うときは「書式だけの変更」と出す
- 追加と削除は、色に加えて記号と `ins`・`del` 要素で示す。色だけに頼らない
- 今の利用者が変えられない TV は、値も、変わったことも出さない（`templateTmplvars($template)` にある TV だけを扱う）。記録したときのテンプレートの、今は無い TV は「今のテンプレートに無い」と示す
- TV の行が無いときは、既定値を使っていることを示す

差分の計算と表示は `manager/media/script/revision-diff.js`、jsdiff は `manager/media/script/jsdiff/diff.min.js` とライセンス文。この画面だけで読み込む。サーバーは項目名と前後の値を JSON で渡し、`<script>` に入れる値は `js_value()` を通す。差分は `textContent` で組み立て、過去の本文の HTML を実行しない。

### 復元（M4）

比較の画面で、今の内容と違う項目にチェックが付いた状態から選び、「選んだ項目を戻す」を押す。確認は `EvoDialog`。処理は POST の別の番号で受ける。

1. 権限を確かめる: ツリーでの名前の変更と同じ条件（`manager()->can('document.rename')` と `renameTarget()` の範囲・未公開・下書きの確かめ）。条件を 2 か所に書かず、`ManagerAPI` のメソッドに出して共有する
2. ほかの人が編集中なら断る（`editLocks()`）。ゴミ箱の文書も断る
3. 画面を開いたときの今の内容のハッシュ（`$baseHash`。`content` の JSON の SHA-256）と、今の内容のハッシュを比べる。違えば書かずに「開いたあとに変わった」と知らせ、画面を開き直させる。同じなら `before()` を呼び、戻す前の内容が記録に残っていることを確かめる。false なら復元しない。設定が 0 のサイトでは、戻す前の内容を残せないので復元を出さない
4. 選んだ項目の値を作る。今の利用者が変えられる TV だけを通す。記録に TV の値が無ければ、行を消す（既定値に戻る）
5. `DocAPI::tooLongReason()` で長さを確かめ、`OnBeforeDocFormSave` を出し、`EvoDocumentContent::write()` で書き、`OnDocFormSave` を出し、`after($docid, 'restore', $revisionId)` を呼び、キャッシュを消す。イベントとキャッシュの消し方は `rename()` と同じ
6. 管理操作ログに残し、`manager()->notice()` で知らせる

エイリアス・親・テンプレート・公開の状態・ある下書きは変えない。画像などのファイルは戻らないことを、画面の説明に 1 文で書く。

1 件の削除は、`document.delete` の権限も持つ人だけ。最新の記録は消せない（ふつうは今の内容そのもので、消しても次の保存で `external` として戻るため）。管理操作ログに残す。

### CLI（M4）

- `php evo.php revision:list <文書の ID> [--json]`
- `php evo.php revision:show <リビジョンの ID> [--json]`
- `php evo.php revision:restore <リビジョンの ID> [--fields=pagetitle,content,tv12]`。省くと、違う項目のすべて。利用者の権限では絞らない

## Concrete Steps

各段階を 1 つの PR にし、前の段階が main に入ってから次を切る。ブランチは `refactor/2566-document-content`・`feat/2566-revision-store`・`feat/2566-revision-view`・`feat/2566-revision-restore`。

検証環境は `adaptive-validation-runner` スキルの `references/environment.md` で立てる。以下の `<名前>` は `EVO_VALIDATE_NAME`。

### M1

1. `manager/includes/document_content.class.inc.php` を作り、`FIELDS` と `write()` を移す。`EvoDraftStore::FIELDS`・`EvoDraftAdoption::write()` の呼び出しを置き換える。TV の値を整える部分（`tmplvarValueForSave()`）は採用の規則なので `EvoDraftAdoption` に残す
2. `git grep -n "EvoDraftStore::FIELDS"` が 0 件になることを確かめ、`assets/docs/drafts.md` と `assets/docs/method-index.md` を直す
3. `node .github/validation/smoke-drafts.js` を流す。変える前と同じ件数が、すべて PASS になる

コミット: `refactor(document): 文書の中身の読み書きを EvoDocumentContent に分ける`

### M2

1. 表・`EvoRevisionStore`・`EvoDocumentContent::read()`・`EvoDocumentRevision` の `before()`・`after()`・設定・文言（ja・en）を足す
2. 「記録する位置」の 4 か所に呼び出しを足し、`DocAPI::purge()` の `$related` の削除と同じ所で履歴を消す（この表は `type` も条件に要るので、`$related` には足せない）
3. `.github/validation/revision-regression.php` を作る。`draft-regression.php` と同じ形で、`.github/validation/smoke-revisions.js` から呼ぶ。`smoke.js` から `smoke-revisions.js` を呼ぶ
4. 次を流し、すべて PASS を確かめる:

        node .github/validation/smoke-revisions.js
        node .github/validation/smoke-drafts.js
        docker exec -w /var/www/html <名前>-app php .github/validation/draft-migration.php

5. `ci-upgrade` の 1.0.0J・1.2.6J・1.3.4J で、`revisions` が新規インストールと同じ形になることを確かめる
6. 実サイトの写しに近いデータ（本文 20KB、500 文書、各 30 件）を作り、表の大きさ、保存にかかる時間の増え方、スナップショットの作成と復元の時間を測って Artifacts and Notes に書く
7. `assets/docs/revisions.md` を作り、`AGENTS.md` のドキュメントマップに足す

コミット: `feat(revision): リソースの内容が変わるたびに履歴を残す`

### M3

1. 画面・入口・`revision-diff.js`・jsdiff を足す
2. `smoke-revisions.js` に画面の項目を足し、幅 375px の画面写真と、Chromium・Firefox での表示を確かめる
3. `bash .github/scripts/build-release-zip.sh HEAD <出力先>` で zip を作り、main との差を PR に書く

コミット: `feat(revision): 変更履歴の一覧と比較の画面を足す`

### M4

1. `restore()`・1 件の削除・CLI を足す
2. `revision-regression.php` と `smoke-revisions.js` に、下の受け入れ条件の復元と削除の項目を足す
3. `assets/docs/revisions.md` と `manager/includes/cli/README.md` を直す

コミット: `feat(revision): 過去の内容へ戻せるようにする`

どの段階も、コミットの前に PHPUnit と `php .github/scripts/doc-ref-lint.php` を PHP 7.4 で流し、文書を変えたら `/doc-audit` を行う。DB の版は、M2 と M4 で MySQL 5.7・9.7 と MariaDB 10.4・11 を確かめる。

## Validation and Acceptance

記録（M2）:

- 導入前からある文書を編集して保存すると、保存の前の内容（`initial`）と保存した内容（`edit`）の 2 件になる
- 何も変えずに保存しても増えない。公開の切り替えと並べ替えでも増えない
- 名前の変更・今すぐの採用・予約の採用で、それぞれのきっかけの 1 件が増える。予約の採用の変更者は、下書きを最後に保存した人になる
- DB を直接変えてから編集画面で保存すると、直接変えた内容が `external` で残り、続けて `edit` が残る
- 上限を 3 にして 5 回保存すると、新しい 3 件が残る。ほかの文書の記録は減らない
- 上限を 0 にすると増えない
- 履歴の書き込みを DB のトリガーで失敗させても、文書の保存は成功し、次の画面とシステムログに失敗が出る。`error_reporting` が 0 でも同じ
- 完全に削除すると、その文書の履歴だけが消える

画面（M3）:

- 編集画面から 1 回の操作で一覧が開き、行を選ぶと、変わった語だけに印が付く
- `<script>` や `</script>` を含む過去の本文を開いても、実行されず文字として出る。`[[スニペット]]` などのタグも展開されない
- 変えられない TV は、その名前も値も、応答の HTML に含まれない
- 編集画面を開けない利用者が URL を直接開くと断られる
- 幅 375px で横にスクロールせずに読める

復元（M4）:

- 全部を選ぶと 7 項目と TV が過去の値になり、エイリアス・親・テンプレート・公開の状態・下書きは変わらない
- 題名だけを選ぶと、題名だけが戻る
- 復元したあと、復元の前の記録を選んで、もう一度戻せる
- 過去に既定値だった TV は、復元すると行が無くなり、公開側に既定値が出る
- 画面を開いたあとに別の利用者が保存すると、復元は断られ、文書は変わらない
- 戻す前の内容を記録できないときは、復元しない
- 途中の 1 件を消しても、ほかの記録の比較と復元が動く。最新の 1 件は消せない

## Idempotence and Recovery

M1 は動きを変えないので、PR を戻せば元に戻る。M2 の表は `CREATE TABLE IF NOT EXISTS` なので、何度流しても同じ。M2 のあとで前の版のファイルに戻しても、`revisions` を読む処理が無いだけで、文書には影響しない。そのあいだの変更は、新しい版に戻したあとの最初の保存で `external` の 1 件になる。

復元の書き込みが途中で失敗したときは、戻す前の内容が記録に残っているので、それを選んで戻せる。

## Artifacts and Notes

- Issue: #2566
- 前の段階: 下書きの整理 #2540（`.agent/plans/archive/2026-12-30-document-drafts.md`）

## Interfaces and Dependencies

- 同梱のライブラリ: jsdiff（npm の `diff`）10.0.1、BSD-3-Clause。UMD の `dist/diff.min.js` をそのまま置く
- イベント: 新しく足さない。復元は `OnBeforeDocFormSave`・`OnDocFormSave`（`mode` は `upd`）を出す
- 書き込みの API（`.agent/plans/2026-02-14-manager-write-api.md`）を作るときは、文書を書く前後で `EvoDocumentRevision::before()`・`after()` を呼ぶ
- エレメントを足すとき: `type` に `EvoElementTypes` のキーを使い、エレメントの行と `relations` の行を JSON に入れる。記録と復元の規則は、エレメント用のクラスを別に作る。`EvoRevisionStore`・上限の設定・比較の部品は、そのまま使える
