# ExecPlan: 下書き管理を整理する（site_drafts への移行と REVISION の廃止）

## Purpose / Big Picture

下書きの表とコードを「1 つの文書に、公開前の変更を 1 件だけ持つ」という実際の用途に合わせ、読めば意図が分かる形にする。利用者の下書きの操作は、「利用者から見て変わる点」を除いて変えない。保存済みの下書き・予約・失敗の情報は、アップデートで引き継ぐ。

このあとリビジョン管理（保存した版の履歴）を独立した機能として作る予定があるが、この計画では実装せず、そのための抽象化もしない。

## Progress

- [x] (2026-12-30) 今の構造・使われていないもの・影響範囲の調査
- [x] (2026-12-30) 表を変える SQL を 6 つの版の DB で試す
- [x] (2026-12-30) 着手の前の確認（競合・表が両方あるとき・中断と流し直し・`save()` の形・Issue との差）を計画に反映
- [x] (2026-12-30) M1: 今の動きを回帰テストで固定する
- [x] (2026-12-30) M2: 表を変えずに、下書きの処理を 2 つのクラスへ集める。競合の結果は `.github/validation/draft-regression.php`、画面からの動きは `smoke-drafts.js` で確かめる
- [x] (2026-12-30) M3: 表を `site_drafts` に切り替え、マイグレーションと文書を入れる。マイグレーションは `.github/validation/draft-migration.php` で確かめる

## Surprises & Discoveries

- 予定の一覧（a=70）の「プレビュー」は `?revision=<version>` を付けて公開側を開くが、`version` は常に 0 で、`getDocumentObject()` は `get_strvar('revision')` の真偽で見る。`"0"` は偽なので、下書きの内容にならない。検証環境で、`?revision=0` は公開中の内容、`?revision=1` は下書きの内容が出ることを確かめた。2015 年の実装は `isset()` で見ていた
- コアが `REVISION::save()` に渡したステータスは、今のコードでは `draft` と `standby` だけ。既定値の `inherit` で呼ぶ所は無い。`submittedby` は 2015 年ごろの開発中に書くコードがあり、すぐ消えた。値の残るサイトが無いとは言い切れない
- 予約中の下書きの画面から「下書採用日時を再指定」（`save_standby`）を送る前に、予約の採用が済んで行が消えていると、今は日時の無い予約（`standby` で `pub_date=0`）ができる。この行は採用されず、予定の一覧にも出ない
- 復元（`EvoBackupManager::restoreFile()`）は、ダンプに無い表を消さない。`site_drafts` のあるサイトに 1.3 系のスナップショットを戻すと、`site_revision` と、戻す前の `site_drafts` が並ぶ
- 予約した日時の近さを調べる `EvoOffsetTimezone::earliestSchedule()` と、InnoDB でない表を探す `EvoSetup::checkInnodb()` は、マイグレーションより前に動く。どちらも改名前の表を見る必要がある
- 表を変える SQL（追加の列 2 つ、値の変換、列の整理・主キーの変更・改名をまとめた 1 文の `ALTER TABLE`）は、MySQL 5.7・8.4・9.7、MariaDB 10.4・11.4・11.8 で通り、行の内容も 6 つで同じだった
- 今の `REVISION::save()` は、行を読んでから UPDATE か INSERT を選ぶ。その間に採用が行を消すと、UPDATE が 0 行に当たり、保存したはずの下書きが残らない。採用の途中に保存し直した内容も、採用の最後の DELETE で消える。どちらも今からある問題
- マイグレーションの手順を 1 文ごとに止めて最初から流し直す試験で、止めた場所のすべてで、止めなかったときと全部の表の内容が一致した。戻す前の `site_drafts` と、主キーの重なる前の退避の表がある DB でも同じ。確かめた DB は Artifacts and Notes に書く。`ALTER TABLE` の実行中にサーバーが落ちる場合は試していない
- 公開側の要求が同時に来てそれぞれがサイトのキャッシュを作り直すと、まれに書き込みに失敗した要求がそこで終わり、採用した下書きの `OnDocPublished` が出ない（30 回に 1 回。下書きに限らない前からあった不具合で、#2541 に分けて直した）。二重の採用は起きなかった。`claimForAdoption()` の排他を外すと、毎回二重に採用された。1 件だけの予約では 4 回に 1 回しか見つからないので、検査は 5 件を同時に予約する
- MySQL 9.7 には SQL の関数 `MD5()` が無い（エラー 1305）。中身の比較には `SHA2()` を使う
- `SHA2()` の結果と PHP から渡した文字列を `=` で比べると、MariaDB 11 では照合順序の混在のエラー（1267）になる（`UTF8MB4_UCA1400_AI_CI` と `utf8mb4_general_ci`）。両方を `UNHEX()` でバイト列にして比べる
- ファイルだけ新しくしてマイグレーションの前の状態（`site_drafts` が無い）でも、公開側は 503、管理画面とインストーラーは開き、`php evo.php migrate` は通った。1.3.4J の DB で、キャッシュを消した状態から確かめた

## Decision Log

- 2026-12-30 / 本人・Claude: リビジョンの前に下書きを整理し、対象は 1.4 にする。1.4 は beta なので、正式版の前に表の形を決められる
- 2026-12-30 / 本人: 外部プラグインとの互換のための入口（`evo()->revision`・`REVISION`・古いメソッド名）は残さない
- 2026-12-30 / Claude: 主キーを `docid` にし、行の番号（`internalKey`）を持たない。「1 つの文書に 1 件」を主キーで表せる。番号が守っていたのは、採用の途中に消して作り直した下書きを、別の行と見分けること。これは番号の代わりに、採用の条件（取った状態と、読んだ中身）で守る（下の「採用と編集の競合」）
- 2026-12-30 / Claude: 失敗を `status='failed'` にする。今は `status='draft'` と `description` の接頭辞の組で表すため、一覧の問い合わせに EXISTS の副問い合わせが要る。独立した状態にすれば、`status` の列を読むだけになる
- 2026-12-30 / Claude: `content` は PHP の `serialize()` の形のままにする。JSON に変えると、壊れた行や文字コードの不正な行の移行で情報を失うおそれがあり、変えて得るものが今は無い
- 2026-12-30 / Claude: `checksum` は持たない。`content` から求められる値で、保存の「変化なし」は `content` を直接比べれば分かる。`content:extract-datauri` の書き戻しと採用の後の削除は、読んだときに DB が返した `SHA2(content, 256)` を条件にする。照合順序にも、接続と列の文字セットの違いにも左右されない
- 2026-12-30 / Claude: クラスは 2 つに分ける。行の持ち方が変わる理由と、採用の規則が変わる理由は別なため。`DocAPI` は文書と TV の保存だけを受け持つ
- 2026-12-30 / Claude: 今の値に当てはまらない行は `site_revision_old` に元の形で移す。`site_revision` に残すと、流し直しや復元のときに「まだ移していない表」と見分けられない
- 2026-12-30 / Claude: `site_revision` と `site_drafts` が両方あっても、古いダンプの復元とは言い切れない（表を選んだダンプの取り込み、`create_tables.sql` を先に流した DB などでもなる）。`site_revision` を正とし、`site_drafts` は、空なら消し、行があれば `site_drafts_old` に改名して残す。どの場合もデータは消えず、残った予約が採用されることもない。初めの案（件数をログに書いて消す）は、判定を誤るとデータを失うのでやめた。`migrations.md` の決まりの例外も要らなくなる
- 2026-12-30 / Claude: `save()` は中身の保存だけにし、予約を外すのは `cancelSchedule()` を呼ぶ側で明示する。真偽の引数で状態の変化を切り替える形（`$keepSchedule`）は、呼び出しを読んでも何が起きるか分からない
- 2026-12-30 / Claude: 採用の競合は、条件つきの UPDATE・DELETE で守り、トランザクションや行の番号・版の番号は足さない。採用中の文書の更新はプラグインや既存の保存の処理を含むので、長いロックを持たせない
- 2026-12-30 / Claude: `Document` クラスが予約中の下書きを読まない動きは変えない。本体から使われていない非推奨のクラスで、広げる要望も無い
- 2026-12-30 / Claude: プレビューの URL は、既にある引数を使う `?mgr_preview=draft` にする。公開側の引数を増やさず、`revision` の名前も空く

## Outcomes & Retrospective

- 目的どおり、下書きは「1 つの文書に 1 行」の表 `site_drafts` になり、処理は `EvoDraftStore` と `EvoDraftAdoption` の 2 つにまとまった。`REVISION` は廃止した。PR は #2546（M1）・#2554（M2）・#2560（M3）
- 画面での動きは本人が検証環境で確かめた。マイグレーションの検査は MariaDB 10.4・11 と MySQL 5.7・9.7 で通った
- M2 で、`DocAPI::update()` の失敗を見る判定が抜けた。エラー報告（`error_reporting`）が 0 のサイトでは、文書が変わらないまま下書きが消える。追加のレビューで見つかり、マージの前に直した。処理を移すときは、前のコードが戻り値を見ていた所を、1 つずつ照らし合わせる
- M3 の確認の途中で、1.2 系以前のバックアップを戻すとアップデートできない不具合（#2559）が見つかり、#2562・#2564 に分けて直した
- リビジョン管理は、この計画では作っていない

## Context and Orientation

用語:

- 文書（リソース）: サイトの 1 ページ。`site_content` の 1 行。編集画面は a=27（`a` は管理画面の画面・操作の番号）
- TV（テンプレート変数）: テンプレートごとに足せる文書の入力欄。下書きの中では `tv<ID>` のキーで持つ
- 採用: 下書きの内容を文書へ書き、下書きの行を消すこと。今すぐ採用と、予約した時刻の採用がある
- マイグレーション: アップデートで DB を新しい形にする PHP ファイル。`create_tables.sql` より前に動き、あとの手順が失敗すると、次の実行で最初から流し直される

今の仕様は `assets/docs/drafts.md`、マイグレーションの決まりは `assets/docs/migrations.md` を先に読む。

今の処理の場所:

| 場所 | 今の役割 |
| --- | --- |
| `manager/includes/extenders/ex_revision.php` | `REVISION`。行の読み書き・状態の切り替え・失敗の理由・フォームの値の整形 |
| `manager/includes/extenders/ex_docapi.php` | `draftFieldsForSave()`・`draftForAdoption()`・`updateFromDraft()`・`limitDraftTmplvars()`、完全な削除（`purge()`）での下書きの行の削除 |
| `manager/includes/traits/document.parser.document-tree.trait.php` | `updateDraft()`（予約の採用）、`getDocumentObject()` の下書きのプレビュー |
| `manager/includes/traits/document.parser.request-response.trait.php` | `isPreviewRequest()`（プレビューの判定） |
| `manager/includes/traits/document.parser.cache-config.trait.php` | `updatePublishStatus()`（時刻の来た予約の反映と、イベント） |
| `manager/includes/publish_schedule.class.inc.php` | 予約の条件（`draftWhere()`・`columns()`） |
| `manager/processors/document/` の `save_draft_content`・`publish_draft_content`・`delete_draft_content`・`unpublish_draft_content` | a=128・129・130・134 |
| `manager/actions/document/mutate_draft.dynamic.php`・`publish_draft.dynamic.php` | 下書きの画面（a=131・132）・採用の画面（a=133） |
| `manager/actions/document/mutate_content.dynamic.php` と `mutate_content/` の `functions.php`・`action_buttons.php` | 編集画面のボタン、失敗の知らせ |
| `manager/actions/document/resources_list.static.php`・`manager/includes/controls/` の `resource_tree_view`・`resource_icon`・`dashboard_site_cards` | 一覧・ツリー・アイコン・ダッシュボード |
| `manager/actions/report/site_schedule.static.php` | 予定の一覧（a=70） |
| `manager/processors/document/rename_document.processor.php` | 名前の変更（a=147）。下書きの有無を見る |
| `manager/includes/extenders/ex_documentapi.php` | `Document` クラスの下書きの読み込み |
| `manager/includes/cli/commands/content-extract-datauri.php` | 下書きの中の Data URI の画像をファイルにする |
| `manager/includes/form_flow.class.inc.php` | 保存のあとの動きの値（`save_draft`・`save_standby`）の説明 |

使われていないので消すもの: `getRevision()`・`getFormFromDraft()`・`convertTvid2Tvname()`、プロパティの `hasInherit`・`hasPending`・`hasAutoDraft`・`hasPrivate`。どれも、リポジトリに呼び出しが無い。

変えないもの: `DocAPI` の `mode`（編集画面が通常か下書きか）、`content` の形式、イベント `OnDocPublished` の `type`（`draftManual`・`draftScheduled`）、権限の条件、予約中の下書きをふつうに保存すると予約が外れる動き、失敗した下書きを保存し直しても理由が残る動き。

## Plan of Work

### 表

`site_drafts` の最終形（列の順も `create_tables.sql` と同じにする）:

    CREATE TABLE IF NOT EXISTS `{PREFIX}site_drafts`
    (
        `docid`         int(10)     NOT NULL,
        `status`        varchar(20) NOT NULL DEFAULT 'draft' COMMENT 'draft,scheduled,failed',
        `content`       mediumtext  NOT NULL,
        `pub_date`      int(20)     NOT NULL DEFAULT '0',
        `failure_code`  varchar(20) NOT NULL DEFAULT '',
        `failure_field` varchar(50) NOT NULL DEFAULT '',
        `editedon`      int(20)     NOT NULL DEFAULT '0',
        `editedby`      int(10)     NOT NULL DEFAULT '0',
        PRIMARY KEY (`docid`),
        KEY `status` (`status`)
    ) {TABLE_OPTION} COMMENT ='Contains document drafts.';

| 状態 | 意味 | `pub_date` | `failure_code`・`failure_field` |
| --- | --- | --- | --- |
| `draft` | ふつうの下書き | 0 か、前に指定した日時（採用の画面の初期値に使う） | 空 |
| `scheduled` | 採用の予約中 | 採用する日時 | 空 |
| `failed` | 予約の採用に失敗した | 予約していた日時 | 理由のコードと、長さを超えた項目名（`too_long` のとき） |

状態と理由の列は、`EvoDraftStore` のメソッドだけが書く。

### クラス

どちらも状態を持たない `final` の静的クラスにし、使う所で `require_once` する（`EvoPublishSchedule` と同じ形）。値を伴う SQL は `db()->table()`・`db()->run()` で書く。

`EvoDraftStore`（`manager/includes/draft_store.class.inc.php`）は下書きの行を受け持つ。

| メソッド | 振る舞い |
| --- | --- |
| `FIELDS`・`DRAFT`・`SCHEDULED`・`FAILED` | 下書きが持つ文書の項目と、状態の定数 |
| `find(int $docid): ?array` | 行と、DB が計算した `content_hash`（`SHA2(content, 256)`）。無ければ null |
| `content(int $docid): array` | 中身。無い・壊れているときは `[]` |
| `decode(array $row)` | 行の中身を配列にする。壊れていれば false。クラスのオブジェクトは復元しない |
| `save(int $docid, array $values): void` | 中身を保存する。行が無ければ `draft` で作り、あれば状態・日時・理由を変えない。中身が同じなら書かない。失敗は `EvoDbException`。書くときは 1 文の `INSERT … ON DUPLICATE KEY UPDATE` にする |
| `delete(int $docid): void` | 状態を問わず消す |
| `schedule(int $docid, int $pubDate): void` | `scheduled` にし、理由を消す |
| `cancelSchedule(int $docid): void` | `scheduled` を `draft` に戻す。`pub_date` は残す |
| `dueIds(int $now): array` | 時刻の来た予約の文書の ID |
| `claimDue(int $docid, int $now): ?array` | 時刻の来た予約だけを `failed`（`interrupted`）にし、取れたら読み直した行を返す。変わった行が 1 でないか、読み直した行が `interrupted` でなければ null |
| `markFailed(int $docid, string $code, string $field = ''): void` | `interrupted` の行だけに、失敗の理由を書く |
| `finishClaim(array $row): void` | 予約の採用が済んだ行を片付ける。`interrupted` のままで中身が `$row` と同じなら消す。中身が変わっていれば、採用中に保存されたものなので `draft` にして残す |
| `deleteUnchanged(array $row): void` | 今すぐ採用が済んだ行を、状態・`pub_date`・中身（`content_hash`）が `$row` と同じときだけ消す |

`EvoDraftAdoption`（`manager/includes/draft_adoption.class.inc.php`）は値の規則と採用を受け持つ。

| メソッド | 移す元・振る舞い |
| --- | --- |
| `normalize(array $doc, array $fields): array` | `DocAPI::draftFieldsForSave()`。`[値, 理由]` |
| `valuesForSave(array $doc, array $fields, array $existing): array` | `DocAPI::limitDraftTmplvars()` と `REVISION::convertData()`。`EvoDraftStore::save()` に渡す最終の値 |
| `tmplvarDisplayValue($value, $defaultText)` | `REVISION` の同名のメソッド |
| `prepare(int $docid, array $draft): array`（private） | `DocAPI::draftForAdoption()` |
| `schedule(int $docid, int $pubDate): array` | 採用できる下書きかを確かめてから予約する。理由を返す（無ければ `[]`） |
| `adoptNow(int $docid): array` | 今すぐ採用。文書へ書き、行を消し、キャッシュを消し、`OnDocPublished` を出す。理由を返す |
| `adoptDue(int $now): array` | `DocumentParser::updateDraft()`。採用した文書の ID を返す。キャッシュとイベントは、今と同じく `updatePublishStatus()` が受け持つ |
| `failureMessage(array $row): string` | `REVISION::adoptFailureMessage()` |

文書への書き込み（`updateFromDraft()`）は、このクラスの private メソッドにする。権限・リダイレクト・警告の表示は processor に残す。公開側でも動くので、管理画面だけの関数を呼ばず、壊れた行で 500 にしない。

一覧・ツリー・予定の一覧・ダッシュボードの JOIN は、それぞれの問い合わせに残す。`evo()->revisionObject` の代わりに、画面の関数へ下書きの行を引数で渡す。`enable_draft` がオフのときは、今と同じく行を読まない。

### 予約を外す・残すの書き方

下書きの保存（a=128）は、次の 2 つの操作を順に書く。`$reschedule` は「下書採用日時を再指定」を選んだとき。

    if (!$reschedule) {
        EvoDraftStore::cancelSchedule($id);
    }
    EvoDraftStore::save($id, $values);

先に予約を外すのは、保存との間に時刻が来て採用されるのを防ぐため。`failed` の行は、どちらの操作でも状態と理由が変わらない。

2 つは別の SQL なので、保存だけが失敗すると、予約は外れ、前の中身がふつうの下書きで残る。古い中身が予約どおりに公開されるより安全なので、元に戻す処理は入れない。保存の失敗は今と同じく画面に出す。

### 採用と編集の競合

採用が行を取ってから片付けるまでの間に、ほかの利用者が同じ下書きを触ったときの結果を次のように決める。

| 採用中の操作 | 結果 |
| --- | --- |
| 保存し直す | 取ったときの中身を採用し、新しい中身は `draft` で残る |
| 消して作り直す（取った行を読む前） | 読み直した行が `interrupted` でないので、採用しない |
| 消して作り直す（取った行を読んだ後） | 取ったときの中身を採用し、作り直した下書きは残る。中身が同じでも、状態が違うので残る |
| 予約し直す | 取ったときの中身を採用し、新しい予約は残る |
| 消す | 読む前なら採用しない。読んだ後なら採用は止められない（今と同じ） |

今すぐ採用は行を取らないので、状態・予約の日時・中身が読んだときと同じ行だけを消す。採用中に予約された下書きは、中身が同じでも残る。3 つとも同じ形で作り直した下書きは消えるが、その内容は文書に入っている。

### 利用者から見て変わる点

予定の一覧の「プレビュー」は `?mgr_preview=draft` で開き、下書きの内容を表示する。`manager()->canOpenDocumentEditor()` を満たさない利用者には表示しない。ログインしていなければ、今の `revision` と同じくログイン画面へ送る。

採用の画面（a=133）は、`draft` だけでなく `scheduled` の下書きでも、保存してある日時を初期表示する。

採用の画面から、選べない「承認を申請する」を外す。

日時の無い予約を作らない。予約中の下書きを開いている間に採用が済んだり失敗したりしたあとで「再指定」で保存すると、今は、採用されない予約や、過ぎた日時の予約ができる。これからは、ふつうの下書きか失敗した下書きとして保存し、続く採用の画面で日時を選ぶ。

採用の途中に保存した下書きを残す（上の「採用と編集の競合」）。

アップデートの前からある日時の無い予約は、ふつうの下書きになる。採用されない行なので、変わるのはアイコンの表示だけ。

### マイグレーション

ファイルは `php evo.php make:migration convert_site_revision_to_site_drafts` で作る。順は次のとおり。

1. `site_revision` が無ければ何もしない（流し直しと、新しい形の DB）
2. `site_drafts` もあれば、空なら消し、行があれば `site_drafts_old` に改名して件数をログに書く
3. 今の値に当てはまらない行を `site_revision_old` に移す。条件は、`element` が `resource` でない、`version` が 0 でない、`submittedon`・`submittedby`・`approvedon`・`approvedby` のどれかが 0 でない、`description` が空でも `adopt_failed:` で始まる値でもない、のどれか。該当があるときだけ、`CREATE TABLE … LIKE` で表を作る
4. 1 つのトランザクションで、該当の行を写し、`element` か `version` が違う行は `site_revision` から消し、残る下書きの行は写した列を 0 と空に戻す。済めば該当が無くなるので、流し直しで二重に写さない。件数と、要らなければ消してよいことをログに書く
5. `failure_code`・`failure_field` を足し、`status='draft'` で `description` が `adopt_failed:` で始まる行を `failed` にして理由を分ける
6. `pub_date` が 0 でない `standby` を `scheduled` に、0 のものを `draft` にする（今も採用されない行）。`draft`・`scheduled`・`failed` のほかの値は `draft` にする
7. `content` の NULL を空文字にする
8. 1 文の `ALTER TABLE` で、要らない列と `idx_revision` を消し、`elmid` を `docid` にして主キーにし、列の順・定義・コメントを最終形にそろえ、`site_drafts` に改名する

退避の表の名前は、`…_old` が空いていればそれを使い、行の入った同じ名前の表があれば `…_old2`・`…_old3` と番号を付ける。同じ名前の空の表（作った直後に止まったもの）は作り直す。前の退避の表に足さないので、`internalKey` は衝突しない。

止まった場所ごとの流し直し:

| 止まった場所 | 流し直したときの動き |
| --- | --- |
| 手順 2 の改名の後 | `site_drafts` が無いので手順 3 へ進む |
| 手順 3 の表を作った後 | 空の退避の表を作り直す |
| 手順 4 の途中 / 後 | 途中なら、トランザクションが戻るので写し直す / 後なら、該当が無いので飛ばす |
| 手順 5 の列を足した後 | 列の有無を 1 つずつ見て、足りないものだけを足す |
| 手順 5〜7 の値を変えた後 | 条件が変える前の値だけを選ぶので、変えた行には当たらない |
| 手順 8 の後（アップデートのあとの手順の失敗を含む） | `site_revision` が無いので何もしない |

その回に流したほかのマイグレーションも流し直されるが、`site_revision` を見るものは、表が無ければ何もしないか、済んだ印（`server_offset_time` の行が無い）で飛ばす。手順 4 のトランザクションは InnoDB が前提で、`EvoSetup::upgrade()` が先に確かめている。

`EvoMigrator::coreTables()` には `site_drafts` を足し、`site_revision` も「アップデート前の DB にある表」として残す。外すと、1.3 以前の MyISAM の `site_revision` が InnoDB への変換から漏れる。`EvoOffsetTimezone::earliestSchedule()` は、`EvoPublishSchedule::columns()` の下書きの行を、改名前の表と条件（`status='standby'`・`element='resource'`・`pub_date!=0`）に置き換えて見る。時差の移し替えのマイグレーションは改名より前の ID なので、いつも改名前の表になる。既存のマイグレーションは変えない。

## Concrete Steps

検証環境の立て方は `.claude/skills/adaptive-validation-runner/references/environment.md`、古い版の DB の作り方は同じフォルダーの `upgrade-fixtures.md` に従う。どのコマンドもリポジトリの直下で実行する。

### M1: 今の動きを固定する

編集対象は `.github/validation/smoke-drafts.js`（新規。単独でも動く）と、それを呼ぶ `smoke.js`。本体のコードは変えない。下書きの場面を足し、`smoke-drafts.js` の中で下書きの表の形を知る所は `draftTable` だけにし、M3 ではそこを替える（`smoke.js` にも `site_revision` に行を入れる既存の場面が 1 つある）。a=128〜134 と公開側の要求で次を確かめる。

- 保存で行が 1 つでき、保存し直しても 1 つのまま。文書は変わらない
- 今すぐ採用で題名・本文・TV が文書に入り、行が消える
- 予約すると予定の一覧に出て、取り消すとふつうの下書きに戻り、日時は残る
- 予約中の下書きをふつうに保存すると予約が外れ、「再指定」で保存すると残る
- 時刻の来た予約は、公開側の 1 回の要求で採用される。題名が長すぎる・ゴミ箱の文書・壊れた中身は失敗になり、予定の一覧に理由が出る
- 失敗した下書きを保存しても理由が残り、予約し直すと消える
- 文書を完全に削除すると、下書きの行も消える
- ツリーの行・ダッシュボードの予定に下書きが出る。CLI の `content:extract-datauri` が下書きの本文も変える
- 公開側へ同時に 10 本の要求を送っても、1 回ずつ採用され、イベントも 1 回ずつ出る

予定の一覧の「プレビュー」は、下書きの内容にならないことを手で確かめ、Surprises & Discoveries に結果を書く。

    NODE_PATH=<work>/pw/node_modules node .github/validation/smoke-drafts.js   # 下書きだけ
    NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js

期待する結果は、足した場面を含めて全部の確認が通り、終了コード 0。

### M2: 2 つのクラスへ集める

表は `site_revision` のまま。`EvoDraftStore` の中だけが古い列の名前と値（`elmid`・`standby`・`description`）を知る形にする。`site_revision` のあいだの `finishClaim()`・`deleteUnchanged()` も同じ条件で書く。一覧の JOIN に要る失敗の判定（`failedSelectExpr()`）は、M3 で消すまで `EvoDraftStore` に置く。

`draft_store.class.inc.php`・`draft_adoption.class.inc.php` を作り、「今の処理の場所」の表の呼び出しをすべて移す。`ex_revision.php`、`loadExtension()` の `revision` の分岐、`DocumentParser` の `$revisionObject`、`DocAPI` の下書きの 4 メソッド、`updateDraft()` を消す。`Document::load()` は、今と同じく、予約中でない下書きを読む。フォームの値 `save_standby` は `save_scheduled` にする。

「利用者から見て変わる点」も、マイグレーションの分を除いてここで入れ、`smoke.js` に確認を足す。`normalize()` のうち DB と `$modx` に触れない部分があれば、単体テストを `tests/Unit/` に足す。

    git grep -nE "REVISION|->revision\b|revisionObject|updateFromDraft|draftForAdoption|limitDraftTmplvars|save_standby" -- '*.php' '*.js'
    git grep -n "site_revision" -- '*.php'

1 つ目は 0 件（`mm_` などのプラグインの無関係な語を除く）。2 つ目は `EvoDraftStore`、一覧の JOIN、`purge()`、`EvoPublishSchedule`、CLI、`coreTables()`、マイグレーションだけになる。`smoke.js` は M1 の確認も含めて通る。

### M3: 表を切り替える

`create_tables.sql` の `site_revision` を `site_drafts` に替え、マイグレーションを足し、`EvoDraftStore`・一覧の JOIN・`purge()`・`EvoPublishSchedule`・CLI・`coreTables()`・`EvoOffsetTimezone`・`smoke.js` を新しい表に合わせる。`failedSelectExpr()` と行の `adopt_failed` を消し、`ResourceIcon`・`ResourceTreeView`・`resources_list.static.php` は `status` を直接見る。`tests/Unit/ResourceIconTest.php` の行も合わせる。

文書は、`drafts.md` を新しい状態・クラスで書き直し、`method-index.md` の「下書きを扱う」、`datauri-conversion.md`、`manager/includes/cli/README.md`、`migrations.md`（`site_revision` の記述）を直す。`deprecations.md` には、消したクラスとメソッドの置き換え先、表と列の対応、`custom_tpl_dir` に `action_buttons.php` を置いたサイトの直し方、利用者から見て変わる点を書く。

    php evo.php migrate
    php evo.php db:describe site_drafts
    bash .github/validation/ci-upgrade.sh
    php .github/scripts/doc-ref-lint.php

`php` のコマンドは Docker の中で動かす。`db:describe` は最終形の 8 列を示し、`ci-upgrade.sh` は `upgrade-tags.txt` の全部のタグで失敗が無く、2 回目の `migrate` で何も変わらない。

## Validation and Acceptance

M3 のあとに、次を満たせば完了とする。

- M1 の場面が、表とクラスを替えたあとも同じ結果で通る
- 1.4.0-beta.2・1.3.4J・1.2.6J・1.0.0J の DB から上げた `site_drafts` の列・索引が、`upgrade-fixture.js` の `snapshot` と `diff` で新規インストールと一致する
- ふつうの下書き・予約中・日時の無い予約・失敗（項目名あり・なし）・中身が NULL・`version` が 1 の履歴・`submittedby` に値のある行を入れてから上げ、下書きの本文・日時・理由・最後に保存した利用者が変わらず、履歴などが `site_revision_old` に残る
- マイグレーションを、止まった場所の表のそれぞれで止めて流し直しても、結果が同じになる。行の入った `site_revision_old` が前からある DB でも、その行が変わらない
- 「採用と編集の競合」の表のとおりになる。`claimDue()` と `finishClaim()` の間に操作を挟んで、DB の行で確かめる。同じ予約を複数の DB 接続から同時に `claimDue()` し、行を受け取るのが 1 つだけになることも確かめる
- 予約を外したあとに保存が失敗すると、画面に失敗が出て、前の中身がふつうの下書きで残り、予約の時刻が来ても採用されない
- 空の `site_drafts` がある DB では表が増えず、行のある `site_drafts` は `site_drafts_old` に残る
- 1.3 系のスナップショットを、予約中の下書きのあるサイトに復元してから上げると、スナップショットの下書きだけが残り、戻す前の予約は採用されない
- MyISAM の `site_revision` を持つ DB が、InnoDB への変換の対象に挙がる。時差の設定があるサイトのオプションの画面に、下書きの予約を含めた近い予約が出る
- 時刻の来た予約があるときに公開側へ 10 本の要求を同時に送っても、`OnDocPublished`（`draftScheduled`）は文書ごとに 1 回だけ出る
- `view_unpublished` の無い利用者は、開けない文書の下書きを `?mgr_preview=draft` でも見られない
- PHP 7.4 の PHPUnit が通り、画面とアップデートの確認を MySQL 5.7 と MariaDB の両方で行う
- 到達条件の `site_revision` への参照が、マイグレーション・`coreTables()`・`EvoOffsetTimezone` だけになる

## Idempotence and Recovery

M1・M2 は表を変えないので、PR を戻せば元に戻る。M3 のマイグレーションは上の順で、どこで止まっても流し直せる。手順 8 のあとに前の版へ戻すには、アップデートの前に取ったスナップショットを復元する（ロールバックのマイグレーションは作らない決まり）。

作業を中断したら、Progress の終わっていない M から続ける。検証環境は、終わったら `down -v` で消す。

## Artifacts and Notes

- Issue: #2540
- ブランチ: M1 は `refactor/2540-document-drafts`。M2・M3 は、前の M の PR のブランチを base にして積む
- Issue を閉じる PR は M3。M1・M2 の PR には `Refs #2540` と書き、Issue を閉じない
- 競合と流し直しの SQL の試験: MySQL 5.7・9.7、MariaDB 11.4 で通った。接続は 1 本で、操作の順を並べて確かめたもの（複数の接続を同時に動かす確認は M2・M3 で行う）
- 想定するコミット
  - M1: `test(draft): 下書きの保存・採用・予約の動きを回帰テストで固定する`
  - M2: `refactor(draft): 下書きの行の読み書きを EvoDraftStore に集める`
  - M2: `refactor(draft): 下書きの採用を EvoDraftAdoption に集め、REVISION を廃止する`
  - M2: `fix(draft): 予定の一覧のプレビューと、採用日時の初期表示を直す`
  - M3: `refactor(draft)!: 下書きの表を site_drafts にする`
  - M3: `docs(draft): 下書きの表とクラスの説明を新しい形に直す`
- 実装と検証が済んだら完了を伝え、本人の確認を取ってからアーカイブする（`.agent/PLANS.md` の「完了処理プロトコル」）

## Interfaces and Dependencies

新しい外部のライブラリは使わない。`EvoDraftAdoption` は、`DocAPI` の `update()`・`saveTmplvars()`・`templateTmplvars()`・`tmplvarValueForSave()`・`referenceContentForSave()`・`tooLongReason()` を呼ぶ。`DocAPI` から下書きのクラスは呼ばない（`purge()` は、ほかの関連の表と同じく `site_drafts` の行を直接消す）。

プラグインやスニペットへの影響は、`evo()->revision`・`REVISION`・`site_revision` を直接使うものが動かなくなること。ツリーのイベントに渡す `hasdraft`・`draftDisplay`・`badges` と、`OnDocPublished` は変わらない。
