# ExecPlan: エレメントの作成日時・更新日時を記録し、一覧と編集画面で確かめられるようにする

## Purpose / Big Picture

テンプレート・テンプレート変数（TV）・チャンク・スニペット・プラグインの 5 種類に、作成日時と更新日時を記録する。一覧（a=138〜142）に「更新日時」の列を足して並べ替えられるようにし、編集画面には作成日時と更新日時を出す。最近さわったものを探す・長く使っていないものを整理する、ができるようになる。今あるエレメントの日時は分からないので補わず、「-」と出して、並べ替えではいつも最後に回す。

用語:

- 作成日時・更新日時: DB の列 `createdon`・`editedon`。値は Unix 時刻（1970-01-01 00:00:00 UTC からの秒）。0 は「記録が無い」。画面の文言は「作成日時」「更新日時」（Decision Log の本人の判断 3）。
- 「記録する」: 行を書く処理が、DB の行の `createdon`・`editedon` に今の時刻を入れること。
- 利用者の操作: 管理画面で人が行った保存・複製・一覧からの操作。インストーラー・アップデーター・予約の反映などの、人が直接その行を選んでいない書き込みと分けて扱う。

## Progress

- [x] (2026-12-20) 計画の作成（スキーマ・書き込みの経路・表示の部品の調査と設計）
- [x] (2026-12-20) 本人の判断（Decision Log の「本人に聞く」3 つ）を計画に反映。3 つとも推奨の案
- [x] (2026-12-20) M0: 検証環境・利用者・データの用意と、main の動きの記録
- [x] (2026-12-20) M1: 列の追加と、書き込みの経路での記録
- [x] (2026-12-20) M2: 一覧の列・並べ替えと、編集画面の行・docs・smoke.js
- [x] (2026-12-20) M3: 通しの検証（アップグレード・新規インストール・PHP 7.4・MySQL 5.7・テーマ・時間帯）・お試し環境・PR

## Surprises & Discoveries

- 5 種類の表には日時の列が無い。モジュール（`site_modules`）だけが `createdon`・`editedon`（`int(11) NOT NULL DEFAULT '0'`）を持ち、文書（`site_content`）も `int(20) NOT NULL DEFAULT '0'`。どちらも 0 を「記録が無い」に使う（`install/sql/create_tables.sql`）。
- モジュールの日時の扱いは揃っていない。保存（`manager/processors/module/save_module.processor.php`）は `time()`、複製（`EvoElementTypes` の module の `copy_fields`）は元の行の `createdon`・`editedon` をそのまま写し、インストーラー（`EvoElementInstaller::installModule()`）は日時を入れない（0 のまま）。Issue の対象外なので変えず、`assets/docs/core-issues.md` に書いた。
- 文書の日時の前例: 保存（`ex_docapi.php` 470 行）と手での公開・非公開（`DocAPI::publish()`・`unpublish()`）は `editedon` を `request_time()` にする。移動（`move_document.processor.php` の `update_parentid()`）は `editedby` だけを変え `editedon` は変えない。複製（`duplicate_content.processor.php` 115 行）は `editedon` を 0 にする。一覧（`resources_list.static.php` の `getEditedon()`）は 0 を「-」と出す。
- 日時の表示の部品は `evo()->toDateFormat($timestamp)`（`document.parser.class.inc.php` 5309 行）。0 と空は空文字を返す。PHP の時間帯（グローバル設定 `site_timezone`。#1852 で `server_offset_time` の足し引きは無くなった）と書式（`datetime_format`）で出す。SQL の時刻関数（`NOW()`・`UNIX_TIMESTAMP()`）は本体で使っていないので、DB の時間帯は値に効かない（`.agent/plans/archive/2026-11-30-site-timezone-setting.md` の Surprises）。
- 編集画面の 5 種類とモジュールは、要素そのものの情報（識別子・バージョン・manifest.json の場所・生成のボタン）を `EvoElementPropertiesForm::render($type, $storedRow)` の 1 か所で出している（`mutate_templates.dynamic.php` 186 行ほか 5 つ）。渡す行は DB から読んだ行（`openElementForm()` の `SELECT *`）で、差し戻した入力を重ねる前のもの。ここに行を足せば、画面のファイルを触らずに 5 種類に出る。
- 一覧の並べ替えの式（`EvoElementList::sortColumns()`）は「先頭の式だけが `orderdir` に従い、残りは `ASC` を書いて順を決め切る」作り。「記録が無いものを昇順でも降順でも最後に」は、向きに従わない式（`e.editedon=0 ASC`）を先頭に置く必要があり、今の決まりのままでは書けない。
- 新規インストールのテンプレート「Minimal Template」（id 1）だけは、`EvoElementInstaller` でなく `install/sql/default_settings.sql`（と、あれば `default_settings_custom.sql` の `REPLACE INTO`）の SQL で入る。列を名前で並べた `INSERT` なので、列を足しても壊れないが、日時を入れるならここにも書く。
- アップデーターの順（`EvoSetup::upgrade()`）は「マイグレーション → `create_tables.sql` → … → 同梱の要素の入れ直し」なので、入れ直しが日時の列に書くときは、列はもうある。マイグレーションの中から `EvoElementInstaller::install()` を呼ぶ過去のマイグレーションは無い（`grep -rn EvoElementInstaller manager/includes/migrations` が 0 件）。今後そうするマイグレーションは、この計画のマイグレーションより後の ID でなければならない。
- エレメントの名前を変えると、ほかのテンプレート・チャンクの本文のタグが書き換わる（`ManagerAPI::renameElementTags()`。WHERE の無い `REPLACE()` の UPDATE）。ここで `editedon` を書くと全部の行の日時が変わる。
- 日時の列は 4 バイトの符号付き整数で、2038-01-19 を超えられない。文書・モジュール・ログなど本体の日時の列すべてに共通の制約で、この計画では同じ型に揃える（局所的に `unsigned` などへ変えない）。
- (M0) main の記録は 74 経路・127 回（`<work>/capture.js`）。2 回流して差は 0。main でエラーになる経路は無い。差し戻し（名前の重複・プロパティのエラー）は 302 でなく 200 のアラート画面。
- (M0) チャンクの予約の公開は、公開日を過去にして公開側を開くだけでは動かない。予約の時刻を持つキャッシュ（`cacheRefreshTime`）が無いと `updatePublishStatus()` が何もしない。公開日を数秒後にしてキャッシュを消し、時刻を過ぎてから公開側を開く。
- (M0) `php evo.php migrate` だけでは、同梱のテンプレート・TV・チャンクの `install()` は通らない（`plan()` が対象から外す）。新しく同梱された要素・上書きしないチャンクの別の行は `EvoElementInstaller::install()` を直接呼んで確かめ、M3 で実際のアップデーターの画面からも確かめる。
- (M1) インストーラーの新しい行は `insertElement($type, $fields)`（表の名前は `EvoElementTypes`）で入れる。モジュールとカテゴリーも使う `insert()` は残す。記録の比べは main と差 0（日時の列を除く）。
- (M1) `setup-site.js --reinstall` は DB を入れ直さない（フィクスチャが残る）。新規インストールの日時は、M3 で空の DB から確かめる。
- (M2) 並べ替えは「向きを書いていない最初の式が orderdir に従う」にし、更新日時は `e.editedon=0 ASC` を先頭に置いて「-」をどちらの向きでも最後に回す。今あるキーの結果は変わらない。記録する種類かの判定は `EvoElementTypes::hasTimestamps()` の 1 か所。
- (M3) 空の DB からの新規インストール（PHP 8.4・MariaDB、PHP 7.4・MySQL 5.7）で、同梱の行は作成日時がインストールした時刻、更新日時が 0。1.3.0J・1.3.2J（CLI と Web のアップデーター）・1.2.6J からの上げで、表の形は新規インストールと同じ、既存の行は 0 のまま、2 回目は何もしない。同梱の要素の上書き・無効化で日時は変わらない。
- (M3) 幅 1024 では説明の列が狭くなる（最も狭い RubberWhite で 321px → 183px、長い説明の行が高くなる）。日時の列は折り返さない。
- (M3) 配布 zip は約 2KB 増える（1.77 MiB）。

## Decision Log

### 決まったこと（2026-12-19、本人の判断。Issue #2091 の本文から写す）

- 作成日時も一緒に記録する。DB の変更と、直す保存処理（新規・複製・取り込みなど）が同じ場所なので、1 回で済ませる。
- 一覧には更新日時の列だけを出し、並べ替えられるようにする。作成日時は一覧に出さない（説明の列の幅を狭くしすぎないため）。
- 編集画面には、作成日時と更新日時の両方を出す。
- 既存のエレメントの日時は補わない。作成日時は不明のまま、更新日時は次に保存するまで不明とする。管理操作ログは既定で約 2,000 件しか残らず、拾えるのはごく一部になる。アップデートした日を入れると、間違った日時が本当の記録に見える。
- 一覧の更新日時は、記録が無いものを「-」にする。並べ替えでは、昇順でも降順でも最後に回す。
- 編集画面の作成日時は、記録が無いときは行ごと出さない。
- アップデーターによる同梱の要素の入れ直し（#668・#2075）は、利用者の編集として記録しない。読み取りだけで日時を更新しない。
- 対象外: 最終利用日時・使用箇所（#1911）、エレメントの正本をファイルへ移す改修（#586）、モジュールの日時管理の変更。

### 本人の判断（2026-12-20。3 つとも推奨の案に決まった。下の「推奨」の案が決まった形）

1. **一覧からの状態・カテゴリーの変更で、更新日時を変えるか**（#2319 の計画が「入ったあとはこちらで決める」とした点）。一覧のまとめての操作（a=144）と、設定の確認の画面の「プラグインを無効にする」（a=118）が対象。
    - (a) 状態もカテゴリーも変える。例: 古いチャンク 30 件をまとめて「アーカイブ」カテゴリーへ移すと、30 件とも今日の日時になり、「更新日時の古い順」で整理の候補を探せなくなる。
    - **(b) 状態（プラグインの有効・無効、チャンクの公開・非公開）だけ変え、カテゴリーの変更では変えない（推奨）**。例: プラグインを一覧で無効にすると、そのプラグインの更新日時は今日になる（サイトの動きが変わったので、最近さわったものとして見つかる）。カテゴリーを移しただけでは変わらない。文書と同じ（手での公開・非公開は更新日時を変え、移動は変えない）。
    - (c) どちらも変えない（編集画面の保存だけで変える）。例: 一覧でプラグインを無効にしても更新日時は前のまま。
2. **利用者の保存によらずに新しくできた行の、更新日時**。作成日時は、どの場合も行を入れた時刻にする（本当の作成日時なので）。対象は、複製（a=96・97・98・105・304。編集画面からと一覧の行のメニューから）、新規インストールで入る同梱の要素、アップデーターが新しく足す行（プラグインの入れ直しで足す行、その版で新しく同梱された要素、上書きしないチャンクの別の行）。
    - (a) どれも入れた時刻。例: 新規インストール直後の一覧は、同梱のものがすべてインストールした日時。アップデートでプラグインが入れ直されると、そのプラグインがアップデートした日の日時になり、「最近さわったもの」の先頭に並ぶ。
    - **(b) 複製は入れた時刻、インストーラーとアップデーターが入れた行は「-」（推奨）**。例: 複製したものは「更新日時の新しい順」の先頭に来る。新規インストール直後の同梱のものは「-」で、編集画面に作成日時（インストールした日時）と更新日時「-」が出る（利用者はまだ変えていない）。アップデートでプラグインが入れ直されても更新日時は「-」のままで、アップデーターの入れ直しを利用者の編集として記録しない決まりと揃う。
    - (c) どれも「-」（文書の複製と同じ）。例: 一覧の行のメニューで複製すると、できたものは「更新日時の新しい順」の最後に並ぶ。
3. **編集画面の作成日時の見出し**。
    - **(a) 「作成日時」（推奨）**。文書の情報の画面・ツリーの並べ替えと同じ言葉で、今の言語キー `createdon`（作成日時 / Creation date）を使う。言語キーは足さない。
    - (b) 「登録日時」（Issue の言葉）。言語キーを 1 つ足す（英語は Created など）。文書の画面とは言葉が分かれる。

    更新日時の見出しは、どちらでも今のキー `editedon`（更新日時 / Edit date）を使う。

### 内部の判断（2026-12-20 / Claude（planner））

- **列**: 5 つの表に `createdon`・`editedon` を `int(11) NOT NULL DEFAULT '0'` で足す。名前と型はモジュールと同じ。0 が「記録が無い」（文書・モジュールと同じ）。NULL にしない理由: 本体の日時の列はどれも 0 で表していて、表示（`toDateFormat()` が 0 を空にする）と CLI の SQL の書き方がそのまま使える。並べ替えで最後に回す式は、0 でも NULL でも 1 つ（`e.editedon=0 ASC` か `e.editedon IS NULL ASC`）で変わらない。索引は付けない（エレメントの表は小さく、並べ替えは式なので索引が効かない）。
- **時刻**: `request_time()`（`manager/includes/helpers.php` 1413 行。同じ要求の中では同じ値。文書の保存と同じ）。CLI とインストーラーでも `$_SERVER['REQUEST_TIME']` がある。SQL の時刻関数は使わない。表示は `evo()->toDateFormat()`（サイトの時間帯と日付の書式）で、文書の更新日時と同じ見え方になる。
- **保存は、中身が同じでも更新日時を変える**: 編集画面で何も変えずに保存しても、更新日時は今になる（文書・モジュールと同じ。何が変わったかを比べる処理は、プロパティ・関連の表まで含めると大きくなるので持たない）。
- **1 か所にまとめる**: 種類の定義（`EvoElementTypes::all()`）に `timestamps => true` を 5 種類だけ足し、`EvoElementTypes::stampFields(string $type, bool $created): array` が、記録する種類なら `['editedon' => 時刻]`（`$created` が真なら `createdon` も）を、記録しない種類（モジュール）なら空の配列を返す。書き込みの経路はどれもこれを行の配列に足すだけにする。時刻の取り方・列の名前・記録する種類を 1 か所に置き、モジュールを後でそろえるときは定義に 1 行足すだけにする。
- **記録する経路と記録しない経路**（本人の判断 1・2 が推奨のときの形。下の表の「判断」の行は、判断で変わる）。

    | 経路 | 入口 | 作成日時 | 更新日時 |
    | --- | --- | --- | --- |
    | 編集画面の新規保存 | a=20・302・79・24・103（`mode=new`） | 今 | 今 |
    | 編集画面の更新保存 | 同上（`mode=upd`） | 変えない | 今 |
    | 保存の差し戻し（名前の重複・プロパティの値の誤り） | 同上 | 変えない | 変えない |
    | 複製 | a=96・304・97・98・105（`duplicate_element.processor.php` → `ManagerAPI::duplicateElement()`） | 今 | 今（判断 2） |
    | 一覧の状態の切り替え | a=144 の `enable`・`disable`・`publish`・`unpublish`（`EvoElementOperation::run()`） | 変えない | 今（判断 1） |
    | 一覧のカテゴリーの変更 | a=144 の `category` | 変えない | 変えない（判断 1） |
    | 設定の確認の「無効にする」 | a=118 の `disableplugin`（`mutate_settings.ajax.php`） | 変えない | 今（判断 1。状態の切り替えと同じ） |
    | manifest.json の生成・つなぐ | a=137（`EvoElementManifestWriter::generate()`） | 変えない | 今（利用者がその要素に行う操作で、`manifest_path`・`properties` が変わる） |
    | 新規インストールの同梱の要素 | `EvoElementInstaller::install()`、`default_settings.sql`・`default_settings_custom.sql` の id 1 のテンプレート | 今 | 「-」（判断 2） |
    | アップデーターが足す行 | `install()` のプラグインの新しい行・新しく同梱された要素・上書きしないチャンクの別の行 | 今 | 「-」（判断 2） |
    | アップデーターの上書き・無効化 | `install()` の同名の行の書き換え、プラグインの前の行と `legacyNames` の無効化、TV のテンプレートの紐付けの作り直し | 変えない | 変えない（Issue の決まり） |
    | チャンクの予約の公開・非公開 | `DocumentParser::updatePublishStatus()` | 変えない | 変えない（人の操作でない。文書の予約の反映も変えない） |
    | カテゴリーの削除 | a=501（`ManagerAPI::deleteCategory()` が `category` を 0 に） | 変えない | 変えない（カテゴリーの操作で、要素を選んで変えていない） |
    | 名前の変更に伴うタグの書き換え | `ManagerAPI::renameElementTags()`（ほかのテンプレート・チャンクの本文） | 変えない | 変えない（書き換えは WHERE の無い UPDATE で、全部の行の日時が変わってしまう） |
    | モジュールの依存を外す | a=113 の `op=del`（`mutate_module_resources.dynamic.php`。プラグイン・スニペットの `moduleguid` を空にする） | 変えない | 変えない（モジュール側の操作。カテゴリーの削除と同じ扱い） |
    | プラグインの実行順 | a=100（`site_plugin_events` だけ） | 変えない | 変えない（関連の表だけ。1 回で多数のプラグインに及ぶ） |
    | テンプレートの TV の並べ替え | a=117（`site_tmplvar_templates` だけ） | 変えない | 変えない（関連の表だけ） |
    | TV・テンプレートの保存で、相手の紐付けが変わる | a=302・20（`site_tmplvar_templates`） | 相手の行は変えない | 相手の行は変えない（保存した側だけ今） |
    | 開く・一覧・確認の画面・断られた a=144 | a=16・301・78・22・102、a=138〜142、a=144 の確認の画面 | 変えない | 変えない（読み取りだけ） |
    | モジュール | a=109・111・110、インストーラー | main と同じ | main と同じ（対象外。`stampFields()` は空を返す） |

    `grep` の根拠: `grep -rnE "site_(templates|tmplvars|htmlsnippets|snippets|plugins)" --include=*.php manager install assets evo.php`（`tinymce/` を除く）で出たファイルのうち、行を書くものを全部読んだ（2026-12-20）。`evo.php` の CLI に要素を書くコマンドは無い（`manager/includes/cli/commands/` に element 系が無い。`db-query`・`db-import` は汎用で対象外）。同梱のプラグイン・モジュール（Doc Manager・QM・ManagerManager・TinyMCE7）は 5 つの表を読むだけ。
- **a=144 で記録する場所**: `EvoElementOperation::run()` の UPDATE の配列に足す（`statusFields()` は変えない。単体テストが返す配列を確かめているため）。同じ要求の中なので、まとめて切り替えた件は同じ時刻になる。
- **インストーラー**: `EvoElementInstaller` に、種類を受けて `stampFields()` を足して入れる private のメソッドを置き、テンプレート・TV・チャンク（2 か所）・スニペット・プラグインの新しい行の `insert()` をそれに替える（モジュールは今のまま）。判断 2 が (b) なら、足すのは `createdon` だけ（`stampFields()` の結果から `editedon` を外すのではなく、インストーラー用に「作成日時だけ」を返す引数を持たせる。下の Interfaces）。`default_settings.sql`・`default_settings_custom.sql` の id 1 のテンプレートは、列の並びに `createdon` を足して `{DATE_NOW}`（`install/sqlParser.class.php` が `time()` に置き換える）を入れる。
- **一覧の列**: 種類ごとの列（TV の並べ替え順、プラグインとチャンクの状態）のあと、表の右端に「更新日時」を置く。キーと並べ替えのキーは `editedon`、見出しを最初に押したときは新しい順（`sortFirst` が `desc`。子リソースの一覧の更新日時と同じ）。値は `evo()->toDateFormat()` を `<span class="nowrap">` で包む（子リソースの一覧と同じ。`.grid .nowrap` は `common/tables.css` にある）。0 は「-」。行の取得（`EvoElementList::rows()`）に `e.editedon` を足す。既定の並び（並べ替えの指定なし）は今のまま。
- **並べ替えの式**: `sortColumns()` の `editedon` を `['e.editedon=0 ASC', 'e.editedon', 'name ASC', 'e.id ASC']` にし、`orderBy()` の決まりを「向き（ASC・DESC）を書いていない最初の式が `orderdir` に従う」に変える。今の式はどれも、先頭だけが向きを書いていない形なので、ほかのキーの結果は変わらない（単体テストで確かめる）。代替案: 「記録が無いものを最後に回すキー」の表を別に持つ。式が 2 か所に分かれるので採らない。
- **編集画面の行**: `EvoElementPropertiesForm::render()` に、作成日時と更新日時の行を足す（`EvoFieldRow`。`data-field` は `createdon`・`editedon`）。識別子・バージョン・manifest.json の場所の行のあと、生成のボタンの行の前。出すのは `timestamps` のある種類で、行の id が 1 以上のとき（新規の画面には出さない）。作成日時は 0 なら行ごと出さない。更新日時は 0 なら「-」。読み取り専用で開いた画面にも出す。値は `hsc()` して入れる。
- **キャッシュ**: 公開側は日時の列を読まない（`cache_sync.class.php` と `DocumentParser` は列を名前で選ぶか、`SELECT *` でも本体と設定値しか使わない）。キャッシュを消す条件は変えない。a=144 のカテゴリーの変更は今どおりキャッシュを消さない。
- **DocumentParser**: `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` のどれにも影響しない（管理画面とインストーラーと DB の列だけ）。
- **イベント**: 足さない。保存・削除のイベントの引数も変えない。
- **マイグレーション**: ID は `20261220_100000_add_element_timestamps`（今ある最後は `20261219_100000_retire_topmenu_settings`。開いている PR #2303 はマイグレーションを足していない。2026-12-20 に確かめた）。5 つの表に `EvoMigrationHelper::addColumn()` で 2 列ずつ足し（列があれば何もしない）、足した表と列を `log()` に残す。既存の行は 0 のまま（補わない）。表・列は消さない。モジュールの表は触らない。`create_tables.sql` には同じ定義を、5 つの表の `version` の列の後ろに足す（マイグレーションも末尾に足すので、列の並びも同じになる）。
- **PR は 1 本**: 記録（DB とその書き込み）と表示は、片方だけでは確かめられない（記録だけでは画面に出ず、表示だけでは全部「-」）。差分も中くらい（PHP 15 ファイルほど・SQL 3 つ・docs）。Issue に紐づけたブランチ `feat/2091-element-timestamps` から出し、本文は `Closes #2091`。コミットは下の「想定するコミットの単位」で分ける。
- **マイルストーン**: 付けない（#2090・#2319 と同じ）。

## Outcomes & Retrospective

2026-12-20 に PR #2329 で main に入った。テンプレート・TV・チャンク・スニペット・プラグインに作成日時と更新日時を記録し、一覧で更新日時を見て並べ替え、編集画面で 2 つの日時を確かめられる。既存の行は「記録が無い」のままで、一覧では「-」と出て、昇順でも降順でも最後に並ぶ。お試し環境で本人が確かめてからマージした。

- 残り:
  - モジュールの作成日時・更新日時の扱いは揃っていない（`assets/docs/core-issues.md`）。
  - 幅 1024 の一覧では、更新日時の列のぶん説明の列が狭くなる。
- 振り返り:
  - 書き込みの経路を表にしてから main の動きを 74 経路で記録したので、実装のあとの突き合わせは同じスクリプトを流すだけで済んだ。表から漏れていた経路（モジュールの依存を外す a=113）は、自己レビューの grep で見つかった。記録しない経路だったので、動きの直しは無かった。
  - お試し環境のポートを、別のセッションの環境が先に使っていた。入れ替えのあとの確認は応答の 200 だけでは気づけず、コンテナのコマンドが失敗して分かった。
  - worker が、ほかのワークツリーと共有の stash を使った。影響は無かったが、ほかのセッションの変更を取り出すおそれがあった。

## Context and Orientation

### 対象の表（`install/sql/create_tables.sql`）

| 種類 | 表 | 名前の列 | 一覧 | 編集 | 保存 | 複製 | 今ある日時の列 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| テンプレート | `site_templates` | `templatename` | 138 | 16（新規 19） | 20 | 96 | なし |
| TV | `site_tmplvars` | `name` | 139 | 301（新規 300） | 302 | 304 | なし |
| チャンク | `site_htmlsnippets` | `name` | 140 | 78（新規 77） | 79 | 97 | なし（`pub_date`・`unpub_date` は公開の予約） |
| スニペット | `site_snippets` | `name` | 141 | 22（新規 23） | 24 | 98 | なし |
| プラグイン | `site_plugins` | `name` | 142 | 102（新規 101） | 103 | 105 | なし |
| （対象外）モジュール | `site_modules` | `name` | 106 | 108（新規 107） | 109 | 111 | `createdon`・`editedon` |

### 変えるファイル

| 何 | 場所 |
| --- | --- |
| 表の定義（新規インストール） | `install/sql/create_tables.sql` |
| 新規インストールのテンプレート id 1 | `install/sql/default_settings.sql`・`install/sql/default_settings_custom.sql` |
| マイグレーション（既存のサイト） | `manager/includes/migrations/20261220_100000_add_element_timestamps.php`（新規） |
| 種類の定義と記録の値 | `manager/includes/element_types.class.inc.php`（`timestamps`・`stampFields()`） |
| 保存 | `manager/processors/template/save_template.processor.php`・`tmplvars/save_tmplvars.processor.php`・`chunk/save_htmlsnippet.processor.php`・`snippet/save_snippet.processor.php`・`plugin/save_plugin.processor.php` |
| 複製 | `manager/includes/extenders/ex_managerapi.php` の `duplicateElement()` |
| 一覧の操作 | `manager/includes/element_operation.class.inc.php` の `run()` |
| 設定の確認の「無効にする」 | `manager/includes/mutate_settings.ajax.php` の `disableplugin` |
| manifest.json の生成 | `manager/includes/element_manifest_writer.class.inc.php`（361 行の UPDATE） |
| インストーラー | `manager/includes/element_installer.class.inc.php` |
| 一覧の列と並べ替え | `manager/includes/element_list.class.inc.php`（`sortColumns()`・`orderBy()`・`rows()`・`columns()`） |
| 編集画面の行 | `manager/includes/element_properties_form.class.inc.php`（`render()`） |
| 単体テスト | `tests/Unit/ElementTypesTest.php`・`tests/Unit/ElementListTest.php` |
| スモークテスト | `.github/validation/smoke.js`（2-2e の後ろに 2-2f） |
| docs | `assets/docs/method-index.md`・`data-table.md`・`element-manifest.md`・`migrations.md`、`assets/docs/core-issues.md`（計画で追記済み） |

### 関連する決まり

- マイグレーションは冪等に、`create_tables.sql` と同じ変更を両方に、版の条件を書かない、利用者のデータを消さない（`assets/docs/migrations.md` の「決まり」）。
- 表の列・並べ替えのキー・`sortFirst` は `assets/docs/data-table.md` の「列の定義」「URL の引数」。
- DB へ渡す値は直前に `db()->escape()` か `(int)`（日時は `request_time()` の整数だが、保存の処理はもともと配列ごと `db()->escape()` を通しているので、その配列に足す）。出力は直前に `hsc()`。
- PHP 7.4 で動く書き方（`match`・名前付き引数・`str_contains()`・nullsafe を使わない）。`rank` は MySQL 8 の予約語なので `e.rank` と書く（既存の式のまま）。
- 文言を足すときは日本語と英語の両方（`assets/docs/ui-wording.md`、CI の `.github/scripts/lang-key-lint.php`）。判断 3 が (a) なら足さない。

## Plan of Work

### 定義と記録の値（`EvoElementTypes`）

`all()` の 5 種類に `'timestamps' => true` を足し、docblock の項目の説明に「timestamps: 作成日時・更新日時（createdon・editedon）を記録する種類か。記録する経路と時刻は stampFields()」を足す。`stampFields(string $type, bool $created, bool $edited = true): array` を足す。`timestamps` が無い種類は `[]`。ある種類は、`$created` なら `createdon`、`$edited` なら `editedon` に `(int) request_time()` を入れた配列。docblock に、Decision Log の「記録する経路と記録しない経路」の要点（新しい行・利用者の保存と状態の切り替え・記録しない経路）を書き、詳細は `assets/docs/method-index.md` から引けるようにする。

### 書き込みの経路（M1）

- 保存の 5 つ: 新規の `insert()` の配列に `EvoElementTypes::stampFields(<種類>, true)`、更新の `update()` の配列に `stampFields(<種類>, false)` を足す。差し戻し（`redirectToElementForm()`）より後、DB に書く直前で足す。
- 複製: `duplicateElement()` の `$row` に `stampFields($type, true, <判断 2 の値>)` を足す（`copy_fields` には日時を入れない）。
- a=144: `run()` の状態の切り替えの UPDATE に `stampFields($type, false)`。カテゴリーの変更は判断 1 に従う（推奨の (b) なら足さない）。
- a=118: `disableplugin` の UPDATE に `stampFields('plugin', false)`（判断 1 が (c) なら足さない）。
- a=137: `EvoElementManifestWriter::generate()` の `$fields` に `stampFields($type, false)`。
- インストーラー: Decision Log の「インストーラー」。

### 表示（M2）

- 一覧: Decision Log の「一覧の列」「並べ替えの式」。`sortColumns()` の 5 種類すべてに `editedon` を足す。`columns()` の最後に列を足す。
- 編集画面: Decision Log の「編集画面の行」。
- 文言: 判断 3 の (a) なら今のキー `createdon`・`editedon`。(b) なら `element_createdon`（日本語「登録日時」、英語「Created」）を `ja.php`・`en.php` に足す。

### PR

1 本（Decision Log）。タイトルと本文は `.github/codex-pr-rules.md` に従う。利用者から見える変化（一覧の列、編集画面の行、既存のエレメントは「-」、記録する経路と記録しない経路の表）を本文の概要に、互換に関わること（5 つの表に列が増える。拡張が `SELECT *` で読んでも列が増えるだけ）を備考に書く。

## Concrete Steps

`<work>` はリポジトリの外の作業用ディレクトリ。検証環境の名前は `evo-validate-2091`。`docker compose` と同梱スクリプトの先頭に毎回 `EVO_VALIDATE_NAME=evo-validate-2091`（と、`.claude/skills/adaptive-validation-runner/references/environment.md` の「並走するとき」で決めた `EVO_BIND_IP` とポート）を付ける。起動・Playwright・後片付けは `.claude/skills/adaptive-validation-runner/SKILL.md` と `environment.md` に従う。DB の確かめは `docker exec -w /var/www/html evo-validate-2091-app php evo.php db:query "<SQL>"`（以下 `<q> "<SQL>"`）。

### M0: 検証環境と main の記録

1. 実行: `environment.md` の「起動からスモークテストまで」の 1〜4（`setup-site.js --sample --editor`）。期待: `.github/validation/smoke.js` が全部通る（作業ブランチは計画のコミットだけで、コードは main と同じ）。
2. 利用者を作る（`.agent/plans/archive/2026-12-19-element-list-table.md` の M0 の 2 と同じ手順）。`u_chunk_ro`（`edit_chunk` だけ）、`u_plugin`（プラグインの `edit`・`new`・`save`・`delete`）。期待: 2 人ともログインできる。
3. データを SQL で入れ、`<work>/fixture.sql` に残す: カテゴリー A・B、チャンク 45 件（うち 1 件は名前に `<b>&"'`、1 件は未来の公開日つきの非公開）、プラグイン 2 件（有効 1・無効 1）、TV 2 件、テンプレート 2 件（使っていないもの）、スニペット 2 件。
4. main の書き込みの経路の記録: `<work>/capture.js`（`.github/validation/lib.js` の `login()` を使う）で、Decision Log の表の「入口」の行を 1 つずつ動かし、応答の番号・`Location`・本文のエラーの有無と、動かしたあとの対象の行（`SELECT * FROM <表> WHERE id=<id>`）を JSON にする（`<work>/main.json`）。行は、比べるときに `createdon`・`editedon` を除く。対象: 5 種類の新規保存・更新保存・名前の重複の差し戻し・複製（編集画面と `return=list`）、a=144 の 5 つの操作、a=118 の `disableplugin`、a=137、チャンクの予約の公開（公開日を過去にした非公開のチャンクで公開側を 1 回開く）、a=501、チャンクの名前の変更（本文に `{{旧名}}` を持つテンプレート）、a=100・a=117、モジュールの保存と複製。
    - 実行: `EVO_VALIDATE_NAME=evo-validate-2091 NODE_PATH=<work>/pw/node_modules node <work>/capture.js main > <work>/main.json`
5. DB を控える: DB コンテナの `mariadb-dump`（app コンテナに `mysqldump` が無く、`db:export` は既定では失敗する。`db:export --driver=php` なら動く）。

### M1: 列の追加と記録

1. 編集: `install/sql/create_tables.sql`。5 つの表の `version` の行の後ろに次の 2 行を足す（モジュールの表は触らない）。

        `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
        `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',

2. 編集（新規）: `manager/includes/migrations/20261220_100000_add_element_timestamps.php`。`php evo.php make:migration add_element_timestamps` で雛形を作り、ファイル名の時刻を `100000` に直す。中身: 表の一覧を当時の名前で固定（`site_templates`・`site_tmplvars`・`site_htmlsnippets`・`site_snippets`・`site_plugins`）し、各表で `addColumn($table, 'createdon', <上と同じ定義>)`・`addColumn($table, 'editedon', …)`。足したら `log('Added the column', ['table' => …, 'column' => …])`。docblock に、既存の行を補わない理由（Issue の決まり）と、0 が「記録が無い」ことを書く。
    - 実行: `docker exec -w /var/www/html evo-validate-2091-app php evo.php migrate:status` → `20261220_100000_add_element_timestamps` が未適用。`… php evo.php migrate` → 適用。もう一度 `migrate` → `Nothing to migrate.`。`<q> "SHOW COLUMNS FROM modx_site_htmlsnippets LIKE '%edon'"` → 2 列。`<q> "SELECT COUNT(*) FROM modx_site_htmlsnippets WHERE createdon<>0 OR editedon<>0"` → 0。
3. 編集: `install/sql/default_settings.sql`・`default_settings_custom.sql` の id 1 のテンプレートの列の並びに `createdon`（判断 2 が (a) なら `editedon` も）を足し、値は `{DATE_NOW}`。
4. 編集: `manager/includes/element_types.class.inc.php`（Plan of Work の「定義と記録の値」）。
5. 編集: 書き込みの経路（Plan of Work の「書き込みの経路」の 6 か所と、保存の 5 ファイル）。インストーラーは、テンプレート・TV・チャンク（新しい行と上書きしないチャンクの別の行）・スニペット・プラグインの `insert()` を、種類を受けるメソッドに替える。
6. 確かめ: `grep -rnE "NOW\(\)|UNIX_TIMESTAMP|CURRENT_TIMESTAMP" <触ったファイル>` → 0 件。`grep -rn "stampFields" manager` → 保存 5・複製 1・a=144 1・a=118 1・a=137 1・インストーラー 1 と定義。
7. 編集: `tests/Unit/ElementTypesTest.php`。`timestamps` が 5 種類にあり、モジュールに無い。`stampFields()` が、モジュールで `[]`、`snippet` の `(…, true)` で `createdon`・`editedon` の 2 つ（値は同じ整数、`time()` との差が 5 秒以内）、`(…, false)` で `editedon` だけ、`(…, true, false)` で `createdon` だけ。
8. 実行: 触った PHP を `docker run --rm -v "$PWD":/w -w /w php:7.4-cli php -l <file>` で → すべて `No syntax errors detected`。PHPUnit を `assets/docs/testing.md` の「実行」のとおり `php:7.4-cli` と標準のイメージで → 全部通る。
9. 確かめ: Validation の「記録の経路」を `capture.js branch` で流し、`main.json` と比べる。

推奨コミット: `feat(element): エレメントの表に作成日時と更新日時の列を足す`（`create_tables.sql`・マイグレーション・`default_settings*.sql`）／`feat(element): 保存・複製・一覧の操作・インストーラーで作成日時と更新日時を記録する`（定義・経路・テスト）

### M2: 一覧と編集画面

1. 編集: `manager/includes/element_list.class.inc.php`。`sortColumns()` に `editedon`、`orderBy()` の向きの決まり（Decision Log）と docblock、`rows()` に `e.editedon`、`columns()` に「更新日時」の列。
2. 編集: `manager/includes/element_properties_form.class.inc.php` の `render()` と docblock（Decision Log の「編集画面の行」）。
3. 編集（判断 3 が (b) のときだけ）: `manager/includes/lang/ja.php`・`en.php`。実行: `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/lang-key-lint.php` → 違反なし。
4. 編集: `tests/Unit/ElementListTest.php`。`sortColumns()` の 5 種類が `editedon` を持つ。`orderBy('chunk', 'editedon', 'desc')` が `e.editedon=0 ASC, e.editedon DESC, name ASC, e.id ASC`、`asc` が `e.editedon=0 ASC, e.editedon ASC, name ASC, e.id ASC`。既存の期待値（`name`・`id`・`status`・`rank`・既定の並び・検索語の先頭）が変わらない。どのキーでも最後が `e.id`。
5. 編集: `.github/validation/smoke.js` に 2-2f を足す。チャンク `smoke_ts_a`（`editedon` 0）・`smoke_ts_b`（`editedon` 1700000000）を SQL で入れ、`index.php?a=140&q=smoke_ts_&orderby=editedon&orderdir=desc` と `orderdir=asc` を、シェルの移動と全体の読み込みで開く。期待: どちらも `smoke_ts_b` が先、`smoke_ts_a` の更新日時のセルが `-`。`smoke_ts_b` の編集画面（a=78）に `[data-field="editedon"]` があり、`[data-field="createdon"]` が無い。2-2e のまとめての非公開のあと、`editedon` が 0 でないこと（判断 1 が (c) なら 0 のまま）も見る。最後に消す。main のコードで流すと FAIL になることを確かめる。
6. 編集: docs。
    - `assets/docs/method-index.md`: 「エレメントの行に書く作成日時・更新日時（記録する経路と記録しない経路）」→ `EvoElementTypes::stampFields($type, $created, $edited = true)`。
    - `assets/docs/data-table.md` の「戻り先で状態を引き継ぐ」のエレメントの一覧の段（または「URL の引数」）に、`editedon` の並べ替えで 0（記録が無い）をどちらの向きでも最後に回すこと、`sortColumns()` の式は向きを書いていない最初の式が `orderdir` に従うこと。
    - `assets/docs/element-manifest.md` の「管理画面」（`render()` が作成日時・更新日時の行も出す）と「インストーラー」（新しい行の作成日時、上書き・無効化では日時を変えないこと）。
    - `assets/docs/migrations.md` の「DB にある同梱物の入れ替えが要る版」に、`EvoElementInstaller::install()` を呼ぶマイグレーションは `20261220_100000` より後の ID にすること（日時の列が要る）。
    - 実行: `/doc-audit` と `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/doc-ref-lint.php` → `0 violations`。

推奨コミット: `feat(element): エレメントの一覧に更新日時の列を足し、並べ替えられるようにする`／`feat(element): エレメントの編集画面に作成日時と更新日時を出す`／`test(validation): スモークテストにエレメントの更新日時を足す`／`docs: エレメントの作成日時・更新日時の記録と表示を資料に足す`

### M3: 通しの検証・お試し環境・PR

1. Validation and Acceptance の全部を流す。
2. 配布 zip の大きさを main と比べる（`.github/scripts/build-release-zip.sh`）。差を PR の本文に書く。
3. お試し環境（`evo-try-2091`。本人のブラウザから開くので `EVO_BIND_IP` は `127.0.0.1`、ポートは空きを使う）を立て、`setup-site.js --sample --editor` と M0 の 3 のデータを入れる。数件のチャンクの `editedon` を過去の日時にし、一部を 0 にしておく。渡す前に curl でログインし、応答の `Location` がそのポートのままかを確かめる（`environment.md` の「既知の落とし穴」）。本人に伝えること: URL、利用者とパスワード、見てほしい所（5 つの一覧の更新日時の列と並べ替え、「-」の並び、編集画面の 2 つの行、保存・複製・一覧の操作のあとの日時）。
4. PR を出す（`feat/2091-element-timestamps`、`Closes #2091`）。本人の確認が済むまでお試し環境を残す。
5. Issue の完了条件の 4 つを 1 つずつ確かめ、「ExecPlan の実装と検証が完了した」ことを告げて本人の確認を待つ（完了処理はそのあと）。

## Validation and Acceptance

特に書かないかぎり `admin`。画面を開く確かめは、シェルの移動（`EvoShell.navigate()`）と全体の読み込み（`page.goto()`）の 2 通り。どの行も、応答に `Fatal error`・`Warning`・`SQL syntax` が無く、システムログ（`php evo.php log:search "SQL" --level=error --limit=5`）に新しいエラーが無い。

### 記録の経路（M1。main との比べ）

Decision Log の「記録する経路と記録しない経路」の表の各行を `capture.js branch` で動かし、次を確かめる。

| 見るもの | 期待 |
| --- | --- |
| 応答の番号・`Location`・本文のエラー | `main.json` と同じ |
| 行の `createdon`・`editedon` 以外の列 | `main.json` と同じ（名前・本文・カテゴリー・状態・`manifest_path`・`properties`・関連の表） |
| `createdon`・`editedon` | 表の「作成日時」「更新日時」のとおり。「今」は、動かす直前と直後の `time()` のあいだ。「変えない」は、動かす前の値（0 と、前もって入れた 1700000000 の両方で確かめる）のまま |
| まとめての切り替え（チャンク 3 件を非公開） | 3 件の `editedon` が同じ値 |
| モジュールの保存・複製・インストーラー | `createdon`・`editedon` が main と同じ動き（保存は今の時刻、複製は元の値を写す） |

### 一覧（M2。5 種類それぞれ）

| 操作 | 期待 |
| --- | --- |
| 一覧を開く | 表の右端に「更新日時」。記録のある行は `YYYY/mm/dd HH:MM:SS`（グローバル設定の日付の書式）、0 の行は `-` |
| 見出し「更新日時」を押す | 新しい順（最初の 1 回は `desc`）。もう一度で古い順。どちらでも `-` の行は最後。同じ日時の中は名前の順 |
| チャンク 45 件（記録あり 25・記録なし 20）を「結果の件数」20 で、新しい順・古い順の 1〜3 ページ | 記録のある 25 件が 1 ページ目と 2 ページ目の先頭 5 件、`-` が 2 ページ目の残りと 3 ページ目。ページをまたいで重複・欠けが無い（行の id を全部集めて 45 件） |
| `orderby=editedon` に `q`・`category` を付ける | 絞り込みのまま並ぶ。ページ送りと「既定の並び順に戻す」に `orderby=editedon` が引き継がれる・外れる（今の決まりどおり） |
| 0 件（`q=zzz-not-found&orderby=editedon`） | 「条件に合う…」の文言。エラーにならない。帯・選択の欄が残らない |
| 1 件も無い種類（スニペットを全部消した DB）を `orderby=editedon` で | 「何もありません」 |
| 不正な値（`orderby=editedon;DROP`・`orderdir=sideways`） | 既定の並び・昇順（今の決まりどおり） |
| 並べ替えの指定なし | 今の既定の並び（カテゴリー名・TV は並べ替え順・名前・id）のまま |
| 一覧で状態を切り替えたあと | その行の更新日時が今（判断 1）。新しい順の先頭に来る |
| 名前が `<b>&"'` の行 | 列の値に生のタグが出ない |

### 編集画面（M2。5 種類それぞれ）

| 行の状態 | 期待 |
| --- | --- |
| 作成日時・更新日時とも記録あり | 「設定」タブ（テンプレート・TV・チャンクは今 `render()` の行が出る場所）に、作成日時と更新日時の 2 行 |
| 作成日時 0・更新日時あり（今あるエレメントを保存したあと） | 作成日時の行が無く、更新日時の行だけ |
| どちらも 0（アップグレード直後の今あるエレメント） | 作成日時の行が無く、更新日時は `-` |
| 新規の画面 | どちらの行も無い |
| 保存して続ける | 更新日時が今に変わって出る。作成日時は変わらない |
| 読み取り専用で開く（`u_chunk_ro` の a=78） | 2 行とも出る。開いただけでは `editedon` が変わらない（DB で確かめる） |
| 名前の重複で差し戻し | 日時の行は DB の値のまま（差し戻した入力で変わらない） |
| モジュールの編集画面（a=108） | 日時の行が無い（main と同じ） |

### 時間帯（M3）

PHP の時間帯と DB の時間帯が違う組み合わせで、保存した値と表示を確かめる（`environment.md` の「設定を変えて確かめる」）。

| `site_timezone` | DB のセッションの時間帯 | 期待 |
| --- | --- | --- |
| `Asia/Tokyo` | 既定（`SYSTEM`。コンテナは UTC） | 保存した `editedon` は保存した時刻の Unix 時刻。一覧と編集画面は日本の時刻で出る |
| `UTC` | 同上 | 同じ行の DB の値は変わらず、表示だけが 9 時間前になる |
| `America/New_York` | `SET GLOBAL time_zone='+09:00'` | DB の値は Unix 時刻のまま（DB の時間帯は効かない）。表示はニューヨークの時刻 |

終わったら `site_timezone` と `time_zone` を戻し、`php evo.php cache:clear`。

### 新規インストールとアップグレード（M3）

| 確かめ | 手順 | 期待 |
| --- | --- | --- |
| 新規インストール | `setup-site.js --reinstall --sample` のあと `<q> "SELECT 'tpl',MIN(createdon),MAX(editedon) FROM modx_site_templates UNION ALL …"`（5 つの表） | 作成日時はどの行もインストールした時刻（0 の行が無い）。更新日時は判断 2 のとおり（推奨の (b) ならどの行も 0）。id 1 のテンプレートも同じ |
| 形の比べの基準 | `upgrade-fixtures.md` の `snapshot <work>/ref.tsv`（このブランチの新規インストール直後） | 5 つの表に `createdon`・`editedon` があり、`site_modules` は今と同じ |
| 1.3.0J の DB から CLI で上げる | `upgrade-fixtures.md` の「1.3.0J 以降」: `build 1.3.0J` → `load` → `record-migrations 1.3.0J` → `php evo.php migrate --skip-utf8mb4` → `verify-upgrade` → `snapshot` → `diff` | `verify-upgrade` が通る。`diff` が 0 件。2 回目の `migrate` が `Nothing to migrate.` だけ。システムログに `Added the column` が 10 行 |
| 最新のリリース（`upgrade-tags.txt` の最後の行）から同じく | 同上 | 同上 |
| 1.2 系（`upgrade-tags.txt` の 1.2.6J）から | 道具の `migrate` と `create-tables` → `snapshot` → `diff` | `diff` が 0 件 |
| 上げたあとの今ある行 | 上の 3 つのそれぞれで `<q> "SELECT COUNT(*) FROM <表> WHERE createdon<>0 OR editedon<>0"` を、入れ直しの対象外の行で | 0（補っていない） |
| アップデーターの入れ直し | 上げる前に、同梱のスニペット 1 つの `version` を `0.0.1` に、`editedon` を 1700000000 にし、同梱のプラグイン 1 つの `version` を `0.0.1` にしてから上げる | スニペットは上書きされ、`createdon`・`editedon` は 0・1700000000 のまま。プラグインは前の行が無効になり日時はそのまま、新しい行の `createdon` が上げた時刻、`editedon` は判断 2 のとおり |
| Web のアップデーター | 最新のリリース（今は 1.3.2J）のフィクスチャを `load` して `record-migrations 1.3.2J` のあと、このブランチのコードのまま Playwright で `install/` を最後まで進める（`upgrade-fixtures.md` の「使い方」の「アップデーターを実際に通すとき」） | CLI と同じ結果。画面にエラーが無い |
| MySQL 5.7 | `environment.md` の「DB の版を変える」で `EVO_DB_IMAGE=mysql:5.7` の環境を立て、新規インストール・1.3.0J からの CLI の上げ・`smoke.js`・「一覧」の並べ替えの 3 行を流す | すべて上と同じ。`ALTER` と `ORDER BY e.editedon=0` が通る |
| PHP 7.4 | `environment.md` の「ほかの PHP の版で検証するとき」の環境で、`smoke.js` と「記録の経路」の 5 種類の新規・更新保存・a=144 | すべて上と同じ。PHP の警告が無い |

### 権限（M2）

日時の表示に新しい権限は無い。一覧を開ける人は列を見られ、編集画面を開ける人は行を見られる。`u_chunk_ro` は a=140 で列を見られ、a=144・保存は今どおりエラー 3（日時は変わらない）。`u_plugin` は a=142 の列と a=102 の行を見られ、a=138〜141 は今どおりエラー 3。

### テーマ（M3）

7 つのテーマ（`AromaHop`・`AuroraFlow`・`RevoClassic`・`RevoStyle`・`RubberWhite`・`SakuraFlow`・`SoftSlate`）で、a=140 の更新日時の列（幅 1280px と 1024px。説明の列が狭くなりすぎない・日時が折り返さない）と、a=78 の「設定」タブの 2 行を撮る。RevoStyle は凍結のテーマなので、崩れて使えなくないことだけを見る。

### Issue の完了条件との対応

- 各種類の日時列・書き込み経路の調査結果と仕様が明確になっている → この計画の Decision Log と Context。PR の本文に表を写す。
- 新規・更新等で仕様どおりに記録され、一覧の表示・ソートと編集画面に反映される → 「記録の経路」「一覧」「編集画面」「時間帯」。
- アップグレードでデータを損なわず、不明な日時を偽って表示しない → 「新規インストールとアップグレード」の「上げたあとの今ある行」「アップデーターの入れ直し」と `diff`。
- 新規インストール・アップグレード・保存・複製・インポート等を検証する → 「新規インストールとアップグレード」（インポートはインストーラーの入れ直し）と「記録の経路」。

## Idempotence and Recovery

- マイグレーションは列が無いときだけ足すので、何度流しても同じ。途中で止まっても、次の `migrate` が残りを足す。戻すときは、列を手で消す（`ALTER TABLE modx_<表> DROP COLUMN createdon, DROP COLUMN editedon`）と記録の行（`DELETE FROM modx_migrations WHERE id='20261220_100000_add_element_timestamps'`）を消す。検証環境だけで行う。
- 検証の DB は `<work>/db-main.sql` を流し込めば M0 の直後に戻る（`docker exec -i evo-validate-2091-db mariadb -uuser -ppassword evodb < <work>/db-main.sql`）。フィクスチャの確かめのあとは `setup-site.js --reinstall --sample --editor` で入れ直す。
- `site_timezone`・DB の `time_zone`・「結果の件数」を変えたら、確かめのあとに戻して `php evo.php cache:clear`。
- ブランチを切り替えたあとは数秒待つ（OPcache が古いコードを返すことがある）。
- 途中で止めるときは、Progress と Decision Log に、済んだ手順と未決の点を書く。
- 実装と検証が済んだら、完了を告げて本人の確認を待つ。アーカイブなどの完了処理は、`.agent/PLANS.md` の「完了処理プロトコル」に従い、Issue が閉じて本人の確認が取れてから行う。

## Artifacts and Notes

- Issue: #2091
- ブランチ: `feat/2091-element-timestamps`（`gh issue develop` で Issue に紐づけ済み。main 7e584e892 から。計画と PR に使う）
- 先行: #2090（一覧の表。計画は `.agent/plans/archive/2026-12-19-element-list-table.md`）、#2319（一覧の操作と a=144。計画は `.agent/plans/archive/2026-12-19-element-list-actions.md`）。どちらも閉じている。
- PR: #2329（2026-12-20 に main へ）
- 関連: #1852（時差と日時の保存。閉じている）、#668・#2075（アップデーターの入れ直し）、#1911（最終利用日時）、#1513（エレメントの検索。結果に更新日時を出すのはこの Issue のあと）、#586（エレメントの正本をファイルへ）。
- マイルストーン: 付けない。
- core-issues: 「モジュールの作成日時・更新日時の扱いが、ほかのエレメントと違う」を追記した（2026-12-20）。
- 想定するコミットの単位: M1 の 2 つ、M2 の 4 つ（Concrete Steps の「推奨コミット」）。判断 3 が (b) のときは、言語ファイルを M2 の 1 つ目のコミットに入れる。

## Interfaces and Dependencies

- 足すもの: 5 つの表の列 `createdon`・`editedon`（`int(11) NOT NULL DEFAULT '0'`）、マイグレーション `20261220_100000_add_element_timestamps`、定義のキー `timestamps`、`EvoElementTypes::stampFields(string $type, bool $created, bool $edited = true): array`、一覧の並べ替えのキー `editedon`（a=138〜142 の URL の `orderby`）、一覧の列 `editedon`、編集画面の行 `data-field="createdon"`・`data-field="editedon"`。判断 3 が (b) なら言語キー `element_createdon`。
- 変わるもの: `EvoElementList::orderBy()` の向きの決まり（向きを書いていない最初の式に従う。今のキーの結果は同じ）、`EvoElementList::rows()` の列、`EvoElementPropertiesForm::render()` の行、`EvoElementInstaller` の新しい行（作成日時）、`default_settings.sql`・`default_settings_custom.sql` の id 1 のテンプレート。
- 変えないもの: 画面の番号・権限・イベントと引数・キャッシュを消す条件、一覧の既定の並び、モジュールの日時の扱い、`EvoElementOperation::statusFields()`、`ManagerAPI::deleteCategory()`・`renameElementTags()`、予約の反映、アップデーターが上書きする行の日時。
- 外部への影響: 5 つの表を `SELECT *` で読む拡張には列が 2 つ増えて届く。`INSERT INTO … VALUES (…)` を列名なしで書く拡張・SQL は、列の数が合わずに失敗する（本体・同梱物・検証の道具には無い。`grep -rniE "(INSERT|REPLACE) INTO[^(]*site_(templates|tmplvars|htmlsnippets|snippets|plugins)" manager assets install .github tests` で、出たのは列名つきの `default_settings.sql`・`default_settings_custom.sql`・`.github/validation/upgrade-fixture-data.sql` だけ。2026-12-20）。PR の備考に書く。
- DocumentParser の `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には影響しない。
