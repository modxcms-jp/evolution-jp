# ExecPlan: リソースの変更履歴（リビジョン）

## Purpose / Big Picture

公開側のリソースの内容が「いつ・誰の操作で・どう変わったか」を管理画面で見られるようにし、過去の内容へ、全体でも項目ごとでも戻せるようにする。間違えて上書きしても戻せるので、非エンジニアの担当者が安心して更新できる。

## Progress

- [x] (2026-12-30) 調査と設計の合意（Decision Log の「本人」の行）
- [x] M1: 文書の中身の読み書き（`EvoDocumentContent`）を、下書きの採用から抜き出す（#2573）
- [x] M2 の前: バックアップの書き出しが、表を丸ごとメモリに読まないようにする（#2568。PR #2574）
- [x] M2: 表 `site_revisions` を作り、保存・名前の変更・採用で記録する。世代の削除と設定、完全な削除も（PR #2580）
- [x] M3: 一覧と比較の画面（PR #2581）
- [x] M4: 復元（全体・項目ごと）、履歴の削除、CLI（PR #2587）

## Surprises & Discoveries

- 新しい表は `create_tables.sql` に書くだけで、既存のサイトにもアップデートで作られる（`EvoSetup::upgrade()` が毎回 `CREATE TABLE IF NOT EXISTS` を流す。`assets/docs/migrations.md`）。マイグレーションは要らない
- 文書を書く処理は 1 か所ではない。編集画面・名前の変更・下書きの採用のほか、QuickManager・DocManager・`DocAPI::update()`・`content:extract-datauri`・プラグインが、直接 `site_content` と `site_tmplvar_contentvalues` を書く
- TV（テンプレート変数）の値が既定値と同じか空なら、`site_tmplvar_contentvalues` に行が無い（`DocAPI::tmplvarValueForSave()` が false を返す）。「行が無い」ことも内容の一部として残さないと、復元で前の値が消えない
- 文書の `editedby`・`editedon` は、中身を変えた人と日時とは限らない。文書の移動（`DocAPI::move()`）は `editedby` だけを変え、公開・非公開は両方を変える。DB を直接書く処理は、どちらも変えないことがある
- 管理画面のバックアップ（`EvoSqlDump`）は、1 つの表の全行をメモリに読んでから書く。`memory_limit` 128MB で、ダンプ 49MB の表は最大 116MB を使って成功し、約 210MB の表はメモリ不足で止まった。スナップショットは圧縮せず 10 世代残す（`EvoSnapshotStore::KEEP`）
- 文書の行を `SELECT … FOR UPDATE` で取り、`DocAPI::update()` と `saveTmplvars()` を 1 つのトランザクションに入れて、TV の書き込みを失敗させると、文書も TV も元のまま残った（`error_reporting` が 1 でも 0 でも）。そのあいだに来た編集の UPDATE は、終わるまで待った。本体の表はすべて InnoDB で、アップデートが InnoDB でない表を残さない
- jsdiff 10.0.1 を測った結果: 配布 zip の増加は約 13KB（`diff.min.js` 43,506 バイトとライセンス文）。日本語の短い例文では、変わった数字と語だけが示された。約 2 万字の比較は Node.js で約 0.07 秒。ライセンスは BSD-3-Clause

## Decision Log

- 2026-12-30 / 本人: 記録する項目は下書きと同じ範囲（7 項目と TV）。全項目を記録する案は、並べ替えや一括公開でも件数が増え、見えるのに戻せない項目ができるので採らない
- 2026-12-30 / 本人: 保存の前後に同じ記録の処理を呼び、最新の記録と違うときだけ残す。保存後だけの案は、導入後の最初の編集で元の内容が残らない。保存前だけの案は、変更者と日時が 1 つずれる
- 2026-12-30 / 本人: 1 件ごとに全体を保存する。差分だけの保存は、途中の行が消えると復元できない。件数で上限を設け、期間では消さない（年に 1 回しか更新しないページの、唯一の前の内容が消えるため）
- 2026-12-30 / 本人: 復元は公開中の文書へすぐ反映する。下書きへの復元は、承認ワークフローを作るときに足す
- 2026-12-30 / 本人: 差分の計算は jsdiff を使う。左右に並べず 1 列で示す
- 2026-12-30 / 本人: 変更理由の入力欄は作らない。きっかけ（`source`）だけを自動で残す
- 2026-12-30 / 本人: 閲覧と復元の権限は編集画面と同じにし、新しい権限を作らない。履歴の削除を初めから入れる
- 2026-12-30 / 本人: 表は種類の列を持つ共通の `site_revisions` にする。将来エレメントを足すときに、表とクラスの改名や移行が要らない。種類の登録の仕組みや interface は作らない
- 2026-12-30 / 本人: 表の名前は `site_revisions`。初めの案の `revisions` は旧表 `site_revision` との混同を避けるためだったが、一時的な事情で恒久の名前に例外を作らない。`site_drafts` などと同じく、集合を表す表は複数形、1 件を扱うクラスは単数形（`EvoRevisionStore`）にそろえる。旧表は、マイグレーションが正確な名前 `site_revision` だけを扱うので区別できる
- 2026-12-30 / Claude: 設定の件数は「今の内容のほかに残す、過去の内容の数」にする。行の総数と数えると、1 のときに過去の内容が残らず、復元も取り消しもできない
- 2026-12-30 / Claude: 既定は 20 件。根拠は Artifacts and Notes の計測。上限に届くページは一部なので、ふつうのサイトでは 10 件でも 20 件でも表の大きさはほとんど変わらない（200 文書の想定で 7MB と 8MB）。10 件だと、「続けて編集」で 11 回保存しただけで、作業を始める前の内容が消える。30 件だと、すべてのページが上限に届いたときに、`memory_limit` 128MB で書き出せる限界（約 50MB）に当たる
- 2026-12-30 / Claude: TV の「既定値のまま（行が無い）」は null で残し、「そのとき割り当てが無かった」はキーを書かない。前者は復元で行を消し、後者は触らない。区別しないと、あとから割り当てた TV の値を復元が消す
- 2026-12-30 / Claude: `external`・`initial` の変更者は不明（0）、日時は記録した時刻にする。文書の `editedby`・`editedon` を写すと、移動や公開をしただけの人を、内容を変えた人として示すことがある。監査に使われうる記録なので、分からないものは分からないと書く
- 2026-12-30 / Claude: 列の名前は `createdon`・`createdby`。リビジョンは書き換えないので、`editedon` は意味に合わない
- 2026-12-30 / Claude: 復元の照合・記録・書き込みは 1 つのトランザクションに入れる。通常の保存と採用は今の書き方のまま変えない（この計画の範囲を超える。途中で失敗しても、保存の前の内容が履歴に残る）
- 2026-12-30 / Claude: バックアップを復元したとき、ダンプに `site_content` があって `site_revisions` が無ければ、履歴を空にする。残すと、ID が使い直された文書や、別のサイトから移した文書に、無関係な履歴が付く。消した履歴は、復元の前の控えに残っている
- 2026-12-30 / Claude: 消せない履歴は「今の内容と同じ、最新の 1 件」だけにする。記録を止めたサイトでは、ページから個人情報を消しても最新の記録に残るので、最新というだけで断ると消せなくなる
- 2026-12-30 / Claude: 導入後の最初の記録は `initial` にし、履歴の外での変更（`external`）と分ける。どちらも「保存の直前に、最新の記録と違う内容があった」場合だが、同じ表示では、何もしていない人が変更したように読める
- 2026-12-30 / Claude: DB のスナップショットに中身ごと含める（`EvoBackupManager::structureOnlyTables()` に足さない）。外すと、サーバーの移転や障害からの復旧で履歴を失う
- 2026-12-30 / Claude: 履歴を書けないときも文書の保存は止めない。履歴のために更新ができなくなるほうが困る。書けなかったことは画面とシステムログに出す。復元だけは、戻す前の内容を記録できなければ行わない

- 2026-12-30 / 本人: 設計に合意。実装のときの確認事項（件数 0 での新規作成、履歴だけの復元、イベントの位置、大きい本文）を足し、M1 から進める
- 2026-12-30 / 本人: 履歴は独立した画面にせず、編集画面とリソース情報のタブに一覧を置き、比較と復元はダイアログで行う。画面を移ると、入力中の内容と編集中の印が失われるため。復元と削除は編集画面からだけ
- 2026-12-30 / 本人: 保存していない編集内容があるときの復元は、失われることを知らせたうえで続けられる
- 2026-12-30 / 本人: 一覧に本文の文字数の増減、比較に 2 件の日時と変更者（氏名の登録があれば氏名も）を出す。HTML の差分は、行ごとに色を敷いて示す
- 2026-12-30 / Claude: ウェブリンクに変えた文書では、HTML の本文を戻せない項目にする。戻すとリンク先に HTML が入り、転送とリンクの URL が壊れる
- 2026-12-30 / Claude: 操作番号は、一覧・比較を 154、復元・削除を 155 にする。初めの 153・154 は、先に main に入った同梱の要素の切り替え（#2571）の 153 と重なった

## Outcomes & Retrospective

M1〜M4 と、先に直した #2568 を main に取り込んだ（#2573・#2574・#2580・#2581・#2587）。

- 編集画面とリソース情報の「変更履歴」のタブで、日時・変更者・きっかけ・変わった項目を見て、今の内容と比べられる。編集画面からは、項目を選んだ復元と、履歴の削除もできる。CLI は `revision:list`・`revision:show`・`revision:restore`
- 画面は、初めの独立した画面から、編集画面のタブとダイアログに作り直した。画面を移ると入力中の内容と編集中の印が失われることは、動く画面を本人が見て分かった
- 検証: `smoke-revisions.js` 63/63 PASS。main を合わせた #2587 の CI は、PHP 7.4 と MySQL 5.7・PHP 8.6・MySQL 9.7 を含めて通過した
- エレメントの履歴・承認ワークフロー・下書きへの復元は作っていない。決まりの正本は `assets/docs/revisions.md`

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

    CREATE TABLE IF NOT EXISTS `{PREFIX}site_revisions`
    (
        `id`            int(10)     NOT NULL AUTO_INCREMENT,
        `type`          varchar(20) NOT NULL COMMENT 'document',
        `target_id`     int(10)     NOT NULL,
        `content`       mediumtext  NOT NULL,
        `source`        varchar(20) NOT NULL,
        `restored_from` int(10)     NOT NULL DEFAULT '0',
        `createdon`     int(20)     NOT NULL DEFAULT '0',
        `createdby`     int(10)     NOT NULL DEFAULT '0' COMMENT '0: unknown',
        PRIMARY KEY (`id`),
        KEY `idx_target` (`type`, `target_id`, `id`)
    ) {TABLE_OPTION} COMMENT ='Contains revisions of site contents.';

`content` は JSON。文書では次の形にする。`tmplvars` は TV の ID をキーにし、今のテンプレートに割り当てた TV をすべて入れる。値の行が無い（既定値のまま）TV は null にする。キーの順は、項目は `FIELDS` の順、TV は ID の順に固定する（同じ内容なら同じ文字列になり、比べるのに使える）。

    {"template":3,"fields":{"pagetitle":"…","content":"…"},"tmplvars":{"12":"…","13":null}}

TV の割り当てを変えると、中身を変えていない文書でも、次の保存の直前に `external` が 1 件増える。割り当てが変わった時点の内容として要るので、同じとみなす特別な判定は入れない。

`createdon` は記録した時刻、`createdby` はその内容にした利用者。予約の採用では、下書きを最後に保存した利用者。`initial`・`external` と CLI からの復元では 0。

`source` の値:

- `initial`: 記録を始めたときの内容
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
- `read(int $docid): ?array`: 今の `template`・`fields`・`tmplvars`。文書が無ければ null（M2 で足す。M4 で、行を `FOR UPDATE` で読む引数を足す）
- `writeFields(int $docid, array $fields, array $extra = []): bool`: 中身の項目を書く。TV は、このあとに呼び出し側が `DocAPI::saveTmplvars()` で書く（採用では、`@@EVAL` の既定値が、書いたあとの文書を読む）。失敗したら false

`EvoRevisionStore`（`manager/includes/revision_store.class.inc.php`。M2）は、行の読み書きを受け持つ。中身の意味は知らない。

- `latest(string $type, int $targetId): ?array`・`find(int $id): ?array`・`all(string $type, int $targetId): array`（新しい順。`content` は含めない）
- `add(string $type, int $targetId, array $content, string $source, int $createdby, int $restoredFrom = 0): int`: 足して、件数の上限を超えた古い行を消す。戻り値は ID
- `delete(int $id): void`・`deleteAll(string $type, int $targetId): void`
- 行の追加と削除はここだけで行う。行の中身を変えるメソッドは作らない

`EvoDocumentRevision`（`manager/includes/document_revision.class.inc.php`。M2・M4）は、文書の記録と復元の規則を受け持つ。

- `before(int $docid): bool`: 書く直前に呼ぶ。今の内容が最新の記録と違えば、記録が無ければ `initial`、あれば `external` で残す
- `after(int $docid, string $source, int $userId, int $restoredFrom = 0): bool`: 書いた直後に呼ぶ。最新の記録と違えば残す。`create` のときは、同じ ID の古い記録を先に消す（古いバックアップを戻したあとなどに、ID が使い直されることがある）
- `changes(array $before, array $after): array`: 違う項目のキー
- `restore(int $revisionId, array $keys, string $baseHash): array`: M4 で書く。採用と同じく、理由を返す（無ければ `[]`）

`before()`・`after()` は、設定が 0 なら記録せずに true を返す。`create` の古い記録の削除だけは、0 でも行う（あとで記録を始めたり、画面を開いたりしたときに、無関係な履歴が出ないように）。`EvoDbException` と JSON の例外を受け止め、システムログに残して false を返す。知らせを画面に出すのは、管理画面の呼び出し側（予約の採用は公開側で動くので、ログだけ）。

### 記録する位置

- 新規の保存: `OnDocFormSave` のあとに `after($id, 'create')`
- 更新の保存: `OnBeforeDocFormSave` の前に `before()`、`OnDocFormSave` のあとに `after($id, 'edit')`。プラグインが変えた値も同じ 1 件に入る
- 名前の変更: 変わる項目があると決まったあと、書く前に `before()`、`OnDocFormSave` のあとに `after($id, 'rename')`。エイリアスだけの変更では、内容が同じなので増えない
- 採用: 文書を書く直前に `before()`、書けたあと、下書きの行を片付ける前に `after()`

新規・更新の保存は途中で止まる（差し戻しの）経路が多い。`before()` だけが動いても、記録されるのは今の内容なので害は無い。

### 件数

システム設定 `revision_keep`（既定 20、範囲は 0〜100）は、今の内容のほかに残す、過去の内容の数。行は最大で「設定 + 1」件になる。

- 1 でも、直前の内容へ戻し、その復元を取り消せる（復元すると、戻す前の内容が過去の 1 件になる）
- 0 は記録しない。すでにある記録は消さず、見ることと消すことだけができる。戻す前の内容を残せないので、復元はできない。画面にその理由を出す
- 減らしたときは、その文書を次に保存したときに減る
- 「下書き機能」の設定の隣に置く。説明に「多いほどバックアップが大きくなる」と書く

### バックアップと復元

- 全体のスナップショットと、「コンテンツデータのみ」（`EvoBackupManager::contentTables()`）の両方に含める。文書と履歴を必ず組で戻すため
- `EvoBackupManager::restoreFile()` が、文を流し終えたあと、ダンプに `site_content` があって `site_revisions` が無ければ、`site_revisions` を空にし、システムログに残す。`forgetStaleMigrations()` と同じ場所と形にする。判定は名前の完全一致で、旧表 `site_revision` のあるダンプを取り違えない
- 逆に、ダンプに `site_revisions` があって `site_content` が無ければ、戻した履歴は残し、文書の行が無い履歴だけを消す。履歴だけを戻す操作は「履歴を取り戻したい」ときのものなので、空にはしない。今の内容との違いは、次の保存の直前に `external` で残る。ID が使い直された文書は見分けられないので、別の時点の履歴だけを戻すときの注意として `assets/docs/backup.md` に書く
- 履歴の導入前のバックアップを戻すと、履歴は空から始まる。元の履歴が要るときは、復元の前の控えを戻す
- phpMyAdmin など本体を通らない復元は検知できない。新規作成のときに同じ ID の古い記録を消すことで、ID の使い直しだけは防ぐ。それ以外の手順は `assets/docs/backup.md` に書く

### 画面（M3）

編集画面とリソース情報に「変更履歴」のタブを足し、一覧はタブが初めて見えたときに読み込む。比較は `EvoDialog` で開く。a=154（GET）が一覧の HTML と比較の JSON を返す。開けるのは、その文書の編集画面を開ける人（`canOpenDocumentEditor()`）。実装した決まりは、`assets/docs/revisions.md`（#2580・#2581 で足す）の「画面」を正とする。

- 一覧: 日時・変更者・きっかけ・変わった項目の名前。変更者が 0 の `external` は「変更者は不明。この日時までに、履歴の外で変わった」と示す。最新の記録が今の内容と同じなら「今の内容」と示し、違えば（履歴の外で変わったとき）先頭に、まだ記録していない今の内容があることを示す。画面を開いただけでは何も書かない。変更者のユーザーが消えていれば、その旨を出す
- 一覧は、行の情報（`content` 以外）を先に読み、変わった項目は `content` を 1 件ずつ読んで、隣の 1 件とだけ比べて求める。すべての `content` を同時にメモリに置かない
- 比較: 行を選ぶと、今の内容との違いを項目ごとに出す。「このとき変わった所」に切り替えると、1 つ前の記録との違いになる
- 本文など HTML の入る項目は、タグを除いた文章の差分を既定にし、HTML の差分に切り替えられる。文章が同じで HTML だけが違うときは「書式だけの変更」と出す
- 追加と削除は、色に加えて記号と `ins`・`del` 要素で示す。色だけに頼らない
- 今の利用者が変えられない TV は、値も、名前も、変わったことも出さない（判定は `ManagerAPI::tmplvarAccessCondition()`。今のテンプレートに無い TV にも同じ判定をする）。削除された TV は、名前も値も出さず、そういう項目があることだけを示す。記録にあって今のテンプレートに無い TV は「今のテンプレートに無い」、今あって記録に無い TV は「記録したときは無かった」と示し、どちらも戻せない
- 値が null の TV は「既定値」と、今の既定値を示す。既定値そのものの過去の値は残らない
- テンプレートが変わっていれば「テンプレート」も違う項目として出すが、戻せない

差分の計算と表示は `manager/media/script/revision-diff.js`、jsdiff は `manager/media/script/jsdiff/diff.min.js` とライセンス文。jsdiff は初めて比べるときに読み込む。サーバーは項目名と前後の値を JSON で渡す。差分は `textContent` で組み立て、過去の本文の HTML を実行しない。

### 復元（M4）

比較の画面で、今の内容と違う項目にチェックが付いた状態から選び、「選んだ項目を戻す」を押す。確認は `EvoDialog`。処理は POST の別の番号で受ける。

1. 権限を確かめる: ツリーでの名前の変更と同じ条件（`manager()->can('document.rename')` と `renameTarget()` の範囲・未公開・下書きの確かめ）。条件を 2 か所に書かず、`ManagerAPI` のメソッドに出して共有する
2. ほかの人が編集中なら断る（`editLocks()`）。ゴミ箱の文書も断る
3. 選んだ項目の値を作る。戻すのは中身の 7 項目と、記録にも今のテンプレートにもある TV のうち、今の利用者が変えられるもの。null は行を消す（既定値に戻る）。`DocAPI::tooLongReason()` で長さを確かめる
4. 今の内容のハッシュ（`content` の JSON の SHA-256）を、画面を開いたときのハッシュ（`$baseHash`）と比べる。違えば「開いたあとに変わった」と知らせ、画面を開き直させる。ここで断るときは、プラグインを動かさない。同じなら `OnBeforeDocFormSave` を出す。プラグインが変えた値は、中身の項目と TV だけを使う
5. トランザクションを始め、文書と TV の行を `FOR UPDATE` で読み、もう一度ハッシュを比べる。違えば取り消して、4 と同じに知らせる。4 から 5 までのあいだに変わったときは、イベントが出たあとで断ることになる。通常の保存も、イベントのあとで書けないことがあるので、同じ扱いにする
6. 同じトランザクションの中で、`before()`、`EvoDocumentContent::writeFields()`、`DocAPI::saveTmplvars()`、`after($docid, 'restore', $userId, $revisionId)` を順に呼ぶ。どれかが false なら取り消し、文書も TV も履歴も変えない。取り消すと中で書いたログも消えるので、システムログは取り消したあとに書く。SQL のエラーで処理が止まる設定（`error_reporting` が 0 以外）でも、接続が切れて取り消される
7. 確定したあとに `OnDocFormSave` を出し、キャッシュを消す（消し方は `rename()` と同じ）。管理操作ログに残し、`manager()->notice()` で知らせる

イベントをトランザクションの外に置くのは、プラグインが表を作るなどして途中で確定するのを防ぐため。`OnDocFormSave` のプラグインが中身を変えたときは、次の保存の直前に `external` で残る。

エイリアス・親・テンプレート・公開の状態・ある下書きは変えない。画像などのファイルは戻らないことを、画面の説明に 1 文で書く。

履歴の削除は、`document.delete` の権限も持つ人だけ。選んだ 1 件の削除と、「過去の履歴をすべて消す」の 2 つを置く（同じ個人情報は、続く何件もの記録に残るため）。今の内容と同じ最新の 1 件だけは消せない。ページにまだ載っている内容なので、先にページを直すよう案内する。管理操作ログには、文書の ID と消した件数だけを残す。

画面の説明に、作成済みのスナップショットと手元のバックアップ、下書きには残ることを書く。

### CLI（M4）

- `php evo.php revision:list <文書の ID> [--json]`
- `php evo.php revision:show <リビジョンの ID> [--json]`
- `php evo.php revision:restore <リビジョンの ID> [--fields=pagetitle,content,tv12]`。省くと、違う項目のすべて。利用者の権限では絞らない

## Concrete Steps

各段階を 1 つの PR にし、前の段階が main に入ってから次を切る。ブランチは `refactor/2566-document-content`・`feat/2566-revision-store`・`feat/2566-revision-view`・`feat/2566-revision-restore`。

検証環境は `adaptive-validation-runner` スキルの `references/environment.md` で立てる。以下の `<名前>` は `EVO_VALIDATE_NAME`。

### M1

1. `manager/includes/document_content.class.inc.php` を作り、`FIELDS` と、項目の書き込み（`writeFields()`）を移す。`EvoDraftStore::FIELDS` と、`EvoDraftAdoption::write()` の中の項目の書き込みを置き換える。TV の値を整える部分（`tmplvarValueForSave()`）と保存は採用の規則なので `EvoDraftAdoption` に残す
2. `git grep -n "EvoDraftStore::FIELDS"` が 0 件になることを確かめ、`assets/docs/drafts.md` と `assets/docs/method-index.md` を直す
3. `node .github/validation/smoke-drafts.js` を流す。変える前と同じ件数が、すべて PASS になる

コミット: `refactor(document): 文書の中身の読み書きを EvoDocumentContent に分ける`

### M2

1. 表・`EvoRevisionStore`・`EvoDocumentContent::read()`・`EvoDocumentRevision` の `before()`・`after()`・設定・文言（ja・en）を足す
2. 「記録する位置」の 4 か所に呼び出しを足し、`DocAPI::purge()` の `$related` の削除と同じ所で履歴を消し、`EvoBackupManager` の 2 か所を直す（`purge()` では、この表は `type` も条件に要るので、`$related` には足せない）
3. `.github/validation/revision-regression.php` を作る。`draft-regression.php` と同じ形で、`.github/validation/smoke-revisions.js` から呼ぶ。`smoke.js` から `smoke-revisions.js` を呼ぶ
4. 次を流し、すべて PASS を確かめる:

        node .github/validation/smoke-revisions.js
        node .github/validation/smoke-drafts.js
        docker exec -w /var/www/html <名前>-app php .github/validation/draft-migration.php

5. `ci-upgrade` の 1.0.0J・1.2.6J・1.3.4J で、`site_revisions` が新規インストールと同じ形になることを確かめる
6. 履歴のある・無いダンプの復元の検査を `.github/validation/restore-migrations.php` に足す
7. `assets/docs/revisions.md` を作り、`AGENTS.md` のドキュメントマップに足す

コミット: `feat(revision): リソースの内容が変わるたびに履歴を残す`

### M3

1. 画面・入口・`revision-diff.js`・jsdiff を足す
2. `smoke-revisions.js` に画面の項目を足し、幅 375px の画面写真と、Chromium・Firefox での表示を確かめる
3. `bash .github/scripts/build-release-zip.sh HEAD <出力先>` で zip を作り、main との差を PR に書く

コミット: `feat(revision): 変更履歴の一覧と比較の画面を足す`

### M4

1. `restore()`・履歴の削除・CLI を足す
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
- 移動や公開だけをした人が、内容を変えた人として履歴に出ない
- 設定を 3 にして 6 回保存すると、今の内容と過去の 3 件が残る。ほかの文書の記録は減らない
- 設定を 0 にすると増えず、すでにある記録は残る。0 のまま、古い記録の残る ID で新しい文書を作ると、その古い記録は消える
- 履歴の導入前のダンプ（旧表 `site_revision` のある 1.2.6J のものを含む）を戻すと、履歴が空になり、文書は戻る。履歴のあるダンプを戻すと、履歴もダンプのものになる。どちらの表も含まないダンプでは、履歴は変わらない。`site_revisions` だけのダンプでは、履歴が戻り、文書の無い履歴だけが消える
- 履歴の書き込みを DB のトリガーで失敗させても、文書の保存は成功し、次の画面とシステムログに失敗が出る。`error_reporting` が 0 でも同じ
- 完全に削除すると、その文書の履歴だけが消える

画面（M3）:

- 編集画面から 1 回の操作で一覧が開き、行を選ぶと、変わった語だけに印が付く
- `<script>` や `</script>` を含む過去の本文を開いても、実行されず文字として出る。`[[スニペット]]` などのタグも展開されない
- 変えられない TV は、その名前も値も、応答の HTML に含まれない
- 編集画面を開けない利用者が URL を直接開くと断られる
- 幅 375px で横にスクロールせずに読める
- 本文 1MB と、500KB の TV を持つ文書の履歴 21 件で、一覧と比較が `memory_limit` 128MB で開く。応答の時間、最大のメモリ、Chromium での差分の計算の時間を測って PR に書く。差分の計算が画面を長く止めるときは、jsdiff の `timeout` で打ち切り、打ち切ったことを示して前後の全文を出す

復元（M4）:

- 全部を選ぶと 7 項目と TV が過去の値になり、エイリアス・親・テンプレート・公開の状態・下書きは変わらない
- 題名だけを選ぶと、題名だけが戻る
- 復元したあと、復元の前の記録を選んで、もう一度戻せる
- 過去に既定値だった TV は、復元すると行が無くなり、公開側に既定値が出る。記録したあとに割り当てた TV の値は、復元しても変わらない
- テンプレートを変えたあとに前の記録を戻すと、両方のテンプレートにある TV だけが戻る
- TV の書き込みを DB のトリガーで失敗させると、文書も TV も履歴も復元の前のまま。`error_reporting` が 0 でも同じ
- 設定が 1 でも、復元して、その復元を取り消せる。0 では復元が押せず、理由が出る
- 画面を開いたあとに別の利用者が保存すると、復元は断られ、文書は変わらず、`OnBeforeDocFormSave` も出ない
- 戻す前の内容を記録できないときは、復元しない
- 途中の 1 件を消しても、ほかの記録の比較と復元が動く。今の内容と同じ最新の 1 件は消せない
- 設定を 0 にしてから個人情報をページから消すと、最新の記録も含めて履歴をすべて消せる

## Idempotence and Recovery

M1 は動きを変えないので、PR を戻せば元に戻る。M2 の表は `CREATE TABLE IF NOT EXISTS` なので、何度流しても同じ。M2 のあとで前の版のファイルに戻しても、`site_revisions` を読む処理が無いだけで、文書には影響しない。そのあいだの変更は、新しい版に戻したあとの最初の保存で `external` の 1 件になる。

復元の書き込みが途中で失敗したときは、トランザクションが取り消され、文書も履歴も変わらない。やり直せばよい。

## Artifacts and Notes

- Issue: #2566
- 先に直すもの: #2568（バックアップの書き出しのメモリ）
- 計測（2026-12-30。検証環境の MariaDB 11、PHP の書き手。すべての文書が上限まで記録を持つ、いちばん大きい場合）。「過去」は設定の件数で、行は 1 件多い:
  - 200 文書・1 件 8KB: 過去 10 件で表 36MB・ダンプ 18MB、20 件で 68MB・35MB、30 件で 98MB・52MB。書き出しは 1 秒以内、復元は 2 秒以内
  - 500 文書・1 件 20KB: 過去 10 件で表 173MB・ダンプ 113MB、20 件で 330MB・217MB。書き出しは 5〜12 秒、復元は 4〜7 秒
  - 計算上のふつうの場合（200 文書・8KB。1 割のページが上限まで、残りは 4 件）: 過去 10 件で 7MB、20 件で 8MB、30 件で 10MB
  - 最新の 1 件を読む時間は 1〜3 ミリ秒
- 前の段階: 下書きの整理 #2540（`.agent/plans/archive/2026-12-30-document-drafts.md`）

## Interfaces and Dependencies

- 同梱のライブラリ: jsdiff（npm の `diff`）10.0.1、BSD-3-Clause。UMD の `dist/diff.min.js` をそのまま置く
- イベント: 新しく足さない。復元は `OnBeforeDocFormSave`・`OnDocFormSave`（`mode` は `upd`）を出す
- 書き込みの API（`.agent/plans/archive/2026-12-31-manager-write-api.md`）を作るときは、文書を書く前後で `EvoDocumentRevision::before()`・`after()` を呼ぶ
- エレメントを足すとき: `type` に `EvoElementTypes` のキーを使い、エレメントの行と `relations` の行を JSON に入れる。記録と復元の規則は、エレメント用のクラスを別に作る。`EvoRevisionStore`・上限の設定・比較の部品は、そのまま使える
