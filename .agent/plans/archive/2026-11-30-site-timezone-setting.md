# ExecPlan: 時差の設定をサイトのタイムゾーンの設定に移し、保存のたびに日付がずれる不具合を直す（#1852）

## Purpose / Big Picture

グローバル設定の「サーバーオフセットタイム」（`server_offset_time`。秒で持つ時差）を 0 以外にしたサイトでは、文書・チャンク・ユーザーを何も変えずに保存するだけで、公開日時などが時差の分ずつずれていく。時差の足し引きをコードからなくし、代わりに「サイトのタイムゾーン」（例: `Asia/Tokyo`）を PHP の時間帯として使う。DB の日時はすべて Unix の本当の時刻にそろえ、表示と入力は PHP が時間帯に合わせて変換する。時差が 0 のサイト（ほぼすべての既存サイト）は、表示も予約公開も何も変わらない。

## Progress

- [x] (2026-11-29) M0: 再現（時差 32400・サーバー UTC で文書もチャンクも保存ごとに pub_date が +32400）と時差 0 の基準の取得（検証の成果物はジョブの一時領域の 1852/。capture.js で再取得できる）
- [x] (2026-11-29) M1: site_timezone の設定・getSettings() での時間帯の設定・config.inc.tpl の固定行の削除（42c4caca3、説明の書式の直し 6db4095da）
- [x] (2026-11-29) M2: 時差の足し引きをすべて削除（ed45d0307）
- [x] (2026-11-29) M3: マイグレーション 20261129_212445（39d76e4c5）。CLI とアップデーターの両方で移し替えを確認
- [x] (2026-11-29) M4: 文書（4d85064b6）と通しの検証は V1〜V7 成功。自己レビューの指摘（互換の時間帯名）を 06b570e34 で直し、追加の検証（Etc/GMT・UTC・範囲の外・不正な名前・下書きの予約）も成功。行の無いサイトの扱いは見直しで元に戻した
- [x] (2026-11-30) M5: release/1.3.x への反映（Decision Log の D5・D6 の結論のとおり。PR #1949。main の #1951 と同じ、途中で止まってもやり直せるようにする直しを含む）

## Surprises & Discoveries

- 2026-11-29 / 計画時の調査: インストーラーが作る `manager/includes/config.inc.php` に、2012 年から `date_default_timezone_set('Asia/Tokyo')` が固定で入っている（`install/tpl/config.inc.tpl` 17〜19 行。コミット 177625170）。アップデーターも毎回このテンプレートから `config.inc.php` を書き直す（`install/instprocessor.php` 341〜357 行）。そのため、ほぼすべてのサイトで PHP の時間帯は php.ini に関係なく JST で、`server_offset_time` は「JST からの差」として効いている。時差の設定を使っているのは、海外向けのサイトか、サーバーの時計がずれていた頃の名残と見られる。
- 2026-11-29 / 計画時の調査: SQL の時刻関数（`NOW()`・`UNIX_TIMESTAMP()` など）は本体と同梱物に無い。時刻はすべて PHP で作って SQL に埋めているので、MySQL のセッションの時間帯は考えなくてよい。
- 2026-11-29 / 計画時の調査: `[*pub_date*]`（修飾子なし。`getReadableValue()` → `toDateFormat()`）は時差を足すが、`[*pub_date:date*]`（`ex_modifiers.php` 1100〜1110 → `datetime_format()`）と日付の TV の出力（`docvars/outputfilter/date.inc.php`）は足さない。今は同じ列でも書き方で時差が違う。
- 2026-11-29 / 計画時の調査: `site_content.publishedon` は、予約公開（`document.parser.class.inc.php` 1802 行の `publishedon=pub_date`）だけがサイトの時刻を写し、ほかの書き込み元（保存・公開の切り替え・DocAPI・docmanager・設定の `fix_pulishedon`）は本当の時刻。行ごとにどちらか見分けられない。
- 2026-11-29 / 計画時の調査: `index.php` 92 行の早い返し（ページのキャッシュ）は `time()` と比べ、`updatePublishStatus()` は `REQUEST_TIME + 時差` と比べている。時差のあるサイトでは、キャッシュの作り直しの時刻の判断も食い違っている。
- 2026-11-29 / 計画時の調査: Ditto の Atom（`assets/snippets/ditto/formats/atom.format.inc.php` 30・36 行）は、時間帯の時刻のまま末尾に `Z`（UTC の意味）を付けている。時差 0 の JST のサイトでも 9 時間ずれた値を出す別の不具合。直すと時差 0 のサイトの出力が変わるので、この計画では時差の足し算を消すだけにし、別の Issue（#1947）にする。

- 2026-11-29 / M0: `[*pub_date:date=%Y/%m/%d %H:%M*]` は `:` が修飾子の区切りになり、「時」までしか出ない（既存の動き。この計画では扱わない）。予約の一覧（a=70）にチャンクの予約は出ない。`php evo.php db:backup` は mysqldump の無い検証のコンテナでは `--driver=php` が要る。

- 2026-11-29 / 自己レビュー: `DateTimeZone::listIdentifiers()` の既定の一覧には `Etc/GMT-9`・`Etc/UTC`・`Japan` などの互換の名前が入っていない（`ALL_WITH_BC` には入る。PHP 8.4 と 7.4 で確認）。マイグレーションが保存しうる名前なので、判定を `DocumentParser::isTimezoneName()`（`ALL_WITH_BC`）の 1 か所にした。正しくない名前のログは、毎回のエラーメールを避けて警告（type 2）にした。
- 2026-11-29 / 検証: アップデーターの中でも、既存の `config.inc.php` の固定の Asia/Tokyo が移し替えより先に効いている（php.ini を UTC にしても元の時間帯は Asia/Tokyo と記録された）。

- 2026-11-29 / Codex のレビュー（PR #1948）: 下書きの公開日時は `site_revision.pub_date` の列だけでなく `site_revision.content`（`REVISION::save()` がシリアライズした配列）の `pub_date`・`unpub_date` にも入り、採用で `site_content` に書き戻される。マイグレーションで、全行の中身の日時から時差を引き、チェックサム（crc32b）を計算し直すようにした（3aeeecb3e）。画面の即時採用・予約採用・保存し直し・時差 0 で確認。

## Decision Log

- 2026-11-29 / Issue #1852 の 2 つ目のコメント（本人）: 時差の足し引きをやめ、グローバル設定「サイトのタイムゾーン」を PHP の時間帯として使う。DB の日時はすべて本当の時刻。予約の公開・終了日時（`site_content.pub_date`・`unpub_date`、`site_revision.pub_date`、`site_htmlsnippets.pub_date`・`unpub_date`）も本当の時刻に移す。修正は main（1.4）で行う。
- 2026-11-29 / 計画（内部の判断）: 設定のキーは `site_timezone`。値は PHP の時間帯の名前（`DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)` の 1 つ。画面の選択肢は互換の名前を除いた既定の一覧）。設定の画面は「サイト」タブの「文字コードと時刻」の小見出しにある `server_offset_time` の行と入れ替え、地域ごとの optgroup の select にする（`EvoSettingsForm` の select の書き方）。説明に今の時刻を、サーバーの時刻と並べず 1 つだけ出す。
- 2026-11-29 / 計画（内部の判断）: 時間帯を設定するのは `DocumentParser::getSettings()` の、`$this->config` を作った直後の 1 か所だけにする。管理画面・公開側・CLI（`manager/includes/cli/bootstrap.php`）・ファイルピッカー（`browser.php`・`api.php`）・ログインの処理など、設定を使う入口はすべてここを通る（調査で確認）。通らないのは `index.php` の早い返し（`time()` と比べるだけで、時刻を表示しない）とインストーラーで、どちらも時間帯は要らない。名前が正しくない値（手で DB を書き換えたなど）は、`date_default_timezone_set()` を呼ばずに `evo()->logEvent()` でエラーを残し、PHP の今の時間帯のまま動かす（黙って別の時間帯にしない。設定の画面は select なので画面からは入らない）。上書きする前の PHP の時間帯（php.ini・`config.inc.php`・`extra.config.php` で決まったもの）は、最初の 1 回だけ `DocumentParser` の公開プロパティ `serverTimezone` に控える。システム情報に「サーバーの時間帯」として出し、M3 の移し替えが元の時間帯を知るのにも使う（CLI の `php evo.php migrate` は `getSettings()` のあとにマイグレーションを流すので、控えが無いと元の時間帯が読めない）。
- 2026-11-29 / 計画（内部の判断）: 時刻の扱いの規則は「DB と比較は本当の時刻（`request_time()`・`time()`）、表示は `toDateFormat()`・`mb_strftime()`・`date()`、入力は `parseDateInput()`・`toTimeStamp()`」の 1 つにする。時間帯は PHP が持つので、どの関数も時差を知らない。新しい関数は足さない。
- 2026-11-29 / 計画（内部の判断）: 予約公開の `publishedon=pub_date` の写しはそのまま残す（移し替えのあとは `pub_date` が本当の時刻なので、写した値も本当の時刻になる）。既存の `publishedon` は、行ごとに時刻の種類を見分けられないので移し替えない。時差のあるサイトでは、過去に予約公開した文書の公開日時が時差の分ずれたまま残る（告知に書く）。
- 2026-11-29 / 計画（内部の判断）: 時差を足し引きしていた所を消すだけで、ほかの時刻の不具合（Ditto の Atom の `Z`）は直さない。別の Issue を作って記録する。
- 2026-11-29 / 本人の決定（連絡役 release-1.3.0-prep 経由、推奨のとおり） D1 既定値: `default.config.php` の既定は `Asia/Tokyo`。`install/tpl/config.inc.tpl` の `date_default_timezone_set('Asia/Tokyo')`（と同じ場所の `setlocale`。後者は残す）の固定行は消し、時間帯の正本を設定の 1 か所にする。今のサイトは `config.inc.php` で JST に固定されているので、既定を JST にすれば何も変わらない。代わりの案は「既定は空（php.ini に従う）」だが、更新で `config.inc.php` の固定行が消えると、php.ini が UTC のサーバーのサイトは表示が 9 時間ずれるので採らない。
- 2026-11-29 / 本人の決定（推奨のとおり） D2 既存サイトの移し替え: マイグレーションで、移し替えの時点の PHP の時間帯（`config.inc.php` の Asia/Tokyo、`extra.config.php` で変えていればその値）と `server_offset_time` から、今のサイトの時刻と同じになる時間帯を決めて `site_timezone` に保存する。時差 0 で PHP の時間帯が `Asia/Tokyo` のサイトは何もしない（行を足さない）。`server_offset_time` の行が無いサイト（設定を一度も保存していない古いサイト）は移し替えない。行の有無で「移し替えが済んだか」を見分けるため（1 回目で行を消す）。行が無いのに時差 0 として扱うと、アップデーターが `config.inc.php` を書き直したあと記録の前に失敗して流し直したとき、固定の Asia/Tokyo が無く php.ini の時間帯（UTC など）が保存されてしまう（2026-11-29 の見直しのレビュー。いったん入れた扱いを戻した）。該当するサイトは、`extra.config.php` で Asia/Tokyo 以外にしていたときだけ、グローバル設定で選び直す（deprecations.md に書く）。`Etc/GMT` の形は -14〜+12 時間の範囲だけで、外はアップデートを止める。時差 0 で PHP の時間帯が別のサイトは、その名前を保存する（今の表示を保つ）。時差が 0 以外のサイトは、「今の時間帯のずれ＋時差」が +9 時間なら `Asia/Tokyo`、0 なら `UTC`、それ以外は `Etc/GMT-9` の形（夏時間なし。名前の符号は逆になる PHP の決まり）を保存し、地域の名前に選び直すよう `log()` に残す。あわせて予約の日時の 5 列（`site_content.pub_date`・`unpub_date`、`site_revision.pub_date`、`site_htmlsnippets.pub_date`・`unpub_date`）の 0 でない値から時差を引く。保存のたびにずれてしまった値は、元の値が分からないので戻せない（告知に書く）。
- 2026-11-29 / 本人の決定（推奨のとおり） D3 古い設定 `server_offset_time`: 1.4 で消す。設定の画面の行・既定値・言語キー（`serveroffset*`）を消し、マイグレーションが移し替えたあとに `system_settings` の行も消す。警告の期間は置かない（設定の値を読むだけの使い方には警告を出す場所が無い）。行が無くなると `config('server_offset_time')` は `null` になり、外部の拡張が `time() + config('server_offset_time')` と書いていても 0 を足すことになる。時間帯の側で時刻がすでにサイトの時刻になるので、拡張はそのままで正しい時刻を出す（行を残すと二重に足してずれる）。`[(server_offset_time)]` は空になる。`assets/docs/deprecations.md` に「1.4 で消した・変えたもの」として書く。
- 2026-11-29 / 本人の決定（推奨のとおり） D4 公開側の表示: 時差 0 のサイトは変わらない。時差のあるサイトは、`[*pub_date:date*]` などの修飾子・日付の TV・Ditto の RSS（`date("r")` の `+0900` の部分）が、これまで時差を入れずに出していたものも正しいサイトの時刻になる。`[*createdon*]` など修飾子なしの表示と Ditto の一覧の日付は今と同じ。これは告知に書くだけで、選択肢は無い（互換の手当ては入れない）。
- 2026-11-29 / 本人の決定（推奨のとおり） D5 release/1.3.x: 「main と同じ変更（設定の追加・マイグレーション込み）を、main のマージのあとに本人の判断の例外として持っていく」。理由は、1.3 系にもマイグレーションの仕組みがあり cherry-pick で当たること、別の直し方を 1.3 系に作ると時刻の規則が 2 つになり、1.4 へ上げるときの移し替えも 2 通りになること。代わりの案は (b) 持っていかず、1.3 系の告知で「時差は 0 にして使う」と案内する（不具合は 2012 年からで、時差 0 のサイトには関係ない）。(c) 時差の設定を残したまま、保存のたびにずれる所だけを 1.3 系向けに書き直す案は、直し方が main と大きく変わるので採らない（`assets/docs/release-process.md` の「保守ブランチ」の決まり）。
- 2026-11-29 / 本人の決定（連絡役経由、推奨のとおり） D6 1.3.x での `server_offset_time` の行: (a) main と同じに消す。1.3.x の告知にも `[(server_offset_time)]` が空になることを書く。cherry-pick するマイグレーションは同じ ID なので、1.3.x で適用したサイトは 1.4 へ上げても流れない。(b) 1.3.x だけ行を `0` にして残すと、1.4 側に残った行を消すマイグレーションを別に足す必要がある。どちらでも画面の行は消す（残すと時差を入れ直せて二重にずれる）。互換の差は、1.3.x の修正版で `[(server_offset_time)]` が `0` から空に、`config('server_offset_time')` が `'0'` から `null` に変わることだけで、時刻の計算に足す使い方の結果は同じ（どちらも 0 を足す）。M5 に入る前に決める。

## Outcomes & Retrospective

- 2026-11-30 / 完了: 時差の足し引きをコードからなくし、グローバル設定「サイトのタイムゾーン」（`site_timezone`。既定 `Asia/Tokyo`）を PHP の時間帯として `getSettings()` の 1 か所で設定する形にした。DB の日時と比較は本当の時刻、表示と入力は時間帯、の 1 つの規則になり、保存のたびに日付がずれる不具合（#1852）は止まった。main は PR #1948（2026-11-29）と #1951（移し替えのやり直し、2026-11-30）、release/1.3.x は PR #1949（2026-11-30。D5・D6 のとおり、設定の追加・マイグレーション・`server_offset_time` の削除まで同じ）。到達条件の V1〜V7 は M4 で満たした。
- 計画からの変更: Idempotence に書いた「予約の列の書き換えと行の削除を 1 つのトランザクションにする」は、MyISAM の表では戻らないことが Codex のレビュー（#1948・#1949）で問題になり、トランザクションに頼らない形に変えた。直した段階を `system_settings` の `server_offset_time_progress` にすぐ残し、流し直したときは残った段階を飛ばす。`server_offset_time` の行を先に消し、そのあとで印を消す（逆の順だと、印を消したあとに止まると二重に引く）。下書きの中身（`site_revision.content` のシリアライズ）の日時も直す段階として加えた（Surprises の Codex のレビューの項）。
- 分けたもの: Ditto の Atom の `Z`（時差 0 の JST のサイトでも 9 時間ずれる別の不具合）は #1947 にし、main の PR #1953・release/1.3.x の PR #1955 で `date(DATE_ATOM)` に直した（2026-11-30。Atom の日時の書き方が `+09:00` 付きに変わる）。
- 振り返り: 時差は、スクリプトごとに時間帯を決められなかった頃の手当てを表示・入力・比較に散らしたもので、対にならない所と二重に足す所を生んでいた。時間帯を PHP に任せて 1 か所で決めると、時刻を扱う側は時差を知らなくてよくなった。移し替えのマイグレーションは、DB のエンジン（MyISAM）を前提にしないやり直しの作りが要った。表のエンジンを `create_tables.sql` で決めていない以上、ほかのマイグレーションでも同じ前提で書く。

## Context and Orientation

用語:

- **本当の時刻**: Unix の時刻（1970-01-01 00:00 UTC からの秒数）。時間帯に関係なく一つに決まる。`time()`・`request_time()` の値。
- **サイトの時刻**: 今のコードで「本当の時刻 + `server_offset_time`」として作っている値。この計画でなくす。
- **時間帯**: PHP の既定の時間帯（`date_default_timezone_set()`）。`date()`・`mktime()`・`strtotime()`・`new DateTime()` がこれに従う。夏時間も扱う。
- **予約公開**: 文書・チャンク・下書きに公開日時・公開終了日時を入れておき、その時刻のあとのアクセスで公開・非公開を切り替える仕組み（`updatePublishStatus()`・`updateDraft()`）。
- **マイグレーション**: アップデートのときに DB を新しい形にそろえる処理（`assets/docs/migrations.md`）。

変換の中心（`manager/includes/document.parser.class.inc.php`）:

- 表示: `toDateFormat()`（4786〜。4819 行で時差を足す）→ `mb_strftime()`（4919〜。`new DateTime()` と `setTimestamp()` なので時間帯に従う）
- 入力: `toTimeStamp()`（4830〜。`mktime()` なので時間帯に従う。時差は引かない）、`parseDateInput()`（4884〜。保存の前の確かめはすべてこれ）
- 設定の読み込み: `getSettings()`（1327〜1345）。公開側はキャッシュ（`temp/cache/config.siteCache.idx.php`）、それ以外は `system_settings` を読み、`defaultSettings()`（`manager/includes/default.config.php`）と合わせる

時差を読んでいる所（M2 で消す）。行は 2026-11-29 の main:

- 比較（予約公開・キャッシュ）: `document.parser.class.inc.php` 1778（`updatePublishStatus()`）、`manager/includes/traits/document.parser.subparser.trait.php` 3109（`updateDraft()`）、`manager/includes/cache_sync.class.php` 28（`current_time`。335〜345・356 の条件と、188・202 の `recent_update` → `conditional_get.inc.php` の `Last-Modified` に効く）
- 表示（時差を二重に足している 9 か所を含む）: `manager/actions/document/document_data.static.php` 258・268、`manager/actions/permission/mutate_user/user_form_rows.php` 350、`manager/actions/report/logging.static.php` 287（`manager_log.timestamp`。本当の時刻）、`manager/actions/report/site_schedule.static.php` 64・108・155、`manager/actions/report/sysinfo.static.php` 59（時差の表示の行）・223・317・363、`manager/media/style/common/welcome.php` 131・235・240
- 保存の時刻・ファイル名: `manager/actions/document/mutate_content/functions.php` 926 と `manager/media/browser/evo/api.php` 477（貼り付けた画像の `images/年/月/`。`lib/FileStore.php` 281 のコメントも）、`manager/includes/snapshot_store.class.inc.php` 239（スナップショットの名前）
- 設定の画面: `manager/includes/settings_form.definition.inc.php` 204〜222、`manager/includes/default.config.php` 57、`install/sql/default_settings.sql` 7、言語ファイルの `serveroffset`・`serveroffset_message`・`serveroffset_title`（`manager/includes/lang/*.inc.php`。日本語 855〜857）
- Ditto: `assets/snippets/ditto/classes/ditto.class.inc.php` 995、`formats/rss.format.inc.php` 104、`formats/atom.format.inc.php` 30・36
- 文書: `assets/docs/file-storage.md` 18 行（「サイトの時刻（`server_offset_time` を足した今の時刻）」）
- 検証の道具: `.claude/skills/adaptive-validation-runner/scripts/upgrade-fixture-data.sql` 76（古い版の DB の設定の行。古い版の再現なので残す）

本当の時刻と比べている所（変えない。移し替えのあとは予約の列と食い違わなくなる）: `ex_docapi.php` 160・162・173（`setPubStatus()`）、`save_resource.processor.php` 603・604・615・624、`ex_docapi.php` の `publish()`・`unpublish()`、`publish_draft_content.processor.php` 66、`site_schedule.static.php` 39・83・131、`refresh_site.dynamic.php` 12〜16、`index.php` 92。

時間帯に従うが時差を足していない所（変えない。時間帯が今と同じなら結果も同じ）: ログのファイル名とフォルダー（`logger.class.php` 162・381〜402 と、それを照合する `eventlog.dynamic.php` 109）、バックアップの名前（`backup_manager.class.inc.php` 110 は `toDateFormat()` 経由なので、時差の足し算が消える分だけ時差のあるサイトで変わる）、`datetime_format()`（`helpers.php` 1213〜1228）、日付の TV（文字列で保存し、表示も同じ時間帯で読み直す）、Ditto の `dateFilter`、eForm、ログイン（`getdate()`）、CLI の `make:migration` の ID。

## Plan of Work

M1 で設定を足し、時間帯を `getSettings()` の 1 か所で設定する。この時点で時差のあるサイトは「時間帯 + 時差」の二重になるが、M2・M3 と同じ PR に入れるので途中の状態は出荷しない。M2 で時差の足し引きを全部消し、規則を「DB と比較は本当の時刻、表示と入力は時間帯」の 1 つにする。表示と入力が同じ時間帯で変換するので、表示した値をそのまま保存しても値は変わらない（保存のたびのずれが止まる）。M3 で、時差のある既存サイトの時間帯を決め、サイトの時刻で入っていた予約の 5 列を本当の時刻に直し、古い設定を消す。

既存の作法を見直した点: 時差は「スクリプトごとに時間帯を指定できなかった頃」の手当てで、表示・入力・比較の各所に足し算を散らした結果、対にならない所と二重に足す所ができた。時間帯を PHP に任せれば、時刻を扱う側は時差を知らなくてよくなる（SSOT）。`config.inc.php` に固定していた時間帯も同じ理由で設定の 1 か所に寄せる。

DocumentParser への影響: `executeParser()` の前の設定の読み込み（`getSettings()`）で時間帯が決まる。`prepareResponse()` の前に呼ばれる `updatePublishStatus()`（予約公開）の比較が本当の時刻になる。`parseDocumentSource()` の中の `[*field*]`・修飾子・Ditto の日付の表示は、時間帯で変換する。`postProcess()` は変わらない。キャッシュ: `site_timezone` を保存するとグローバル設定の保存の処理がキャッシュを消す（`save_settings.processor.php` 32 行）ので、公開側の `config.siteCache.idx.php` も作り直される。`cache_sync.class.php` の「次にキャッシュを作り直す時刻」（`cacheRefreshTime`）も本当の時刻で計算するようになり、`index.php` の早い返しの比較とそろう。

## Concrete Steps

作業ブランチは、実装の指示を受けてから `gh issue develop 1852 --base main --name fix/1852-site-timezone` で作る。検証の環境は `EVO_VALIDATE_NAME=evo-1852`・`EVO_BIND_IP=127.0.0.18`（adaptive-validation-runner の手順。ほかの環境は止めない）。以下の `<app>` は `evo-1852-app`。

M0 再現と基準

1. main のままで環境を立て、`setup-site.js --sample` と `smoke.js` を通す。
2. 基準の取得（時差 0）: テンプレートに `[*createdon*]`・`[*pub_date*]`・`[*pub_date:date*]`・`[*editedon:date=%Y/%m/%d %H:%M*]` と、Ditto の一覧（`[[Ditto? &parents=0 &tpl=@CODE:[+date+]|]]`）と RSS（`&format=rss`）を置いた確認用の文書を作り、`curl` の出力を `$CLAUDE_JOB_DIR/tmp/1852/base-zero.html` に保存する。管理画面の「文書の情報」（`a=3`）、「予約の一覧」（`a=70`）、システム情報（`a=53`）、管理操作ログ（`a=13`）の日時の部分も保存する（Accept-Language を付ける）。
3. 再現（時差 +9 時間・サーバー UTC）: `manager/includes/extra.config.php` に `date_default_timezone_set('UTC');` を書き、`server_offset_time` を `32400` にする（`php evo.php db:query` で `system_settings` を書き換え、`php evo.php cache:clear`）。文書に公開日時を入れて保存し、何も変えずに 2 回保存し直す。期待: `site_content.pub_date` が保存のたびに 32400 ずつ増える（Issue の症状）。この DB を `php evo.php db:backup` で残す（M3 の移し替えの元にする）。

M1 サイトのタイムゾーンの設定

- 編集: `manager/includes/default.config.php`（`'site_timezone' => 'Asia/Tokyo'`）、`manager/includes/settings_form.definition.inc.php`（`server_offset_time` の行を `site_timezone` の select に置き換え。選択肢は `DateTimeZone::listIdentifiers()` を `/` の前の地域で optgroup にし、`UTC` も入れる。説明は関数で「この時間帯の今の時刻」を `hsc()` して出す）、言語ファイル（`setting_site_timezone`・`setting_site_timezone_desc` を日本語・英語に。文言は `assets/docs/ui-wording.md` に従う）、`document.parser.class.inc.php` の `getSettings()`（`$this->config` を作った直後に時間帯を設定。正しくない名前はログを残して設定しない）、`install/tpl/config.inc.tpl`（`date_default_timezone_set` の 3 行を消す）、`manager/actions/report/sysinfo.static.php` 59（時差の行を「サイトのタイムゾーン」と「サーバーの時間帯」（`serverTimezone`）の 2 行に）。
- 実行: `docker compose ... exec <app> php -l <編集したファイル>`、`php evo.php config:show site_timezone`
- 期待: `config:show` が `Asia/Tokyo`。設定の画面（`a=17`）の「サイト」タブに「サイトのタイムゾーン」の select が出て、`America/New_York` に保存すると、ダッシュボードの最終ログインの時刻が New York の時刻になる。

M2 時差の足し引きを消す

- 編集: Context の「時差を読んでいる所」の一覧のうち、設定の画面と Ditto を含むコード全部。足し算は消すだけにする（`request_time() + (int)config('server_offset_time')` は `request_time()`、`toDateFormat($v + config(...))` は `toDateFormat($v)`、`toDateFormat()` 4819 行は `(int)$timestamp` だけ）。`welcome.php` 217 行の時差のコメントも消す。`lib/FileStore.php` 281 のコメントを「今の時刻」にする。
- 実行: `grep -rn "server_offset_time" --include=*.php . | grep -v tinymce | grep -v migrations/`
- 期待: 出力が無い（マイグレーションと検証の道具の SQL だけに残る）。M0 の手順 2 と同じ取得を時差 0 のままで行い、`diff` が日付の部分で差を出さない（時刻が進むもの、`editedon` など、取得の時刻で変わる値は同じ文書を使ってそろえる）。

M3 移し替え（マイグレーション）

- 作成: `docker compose ... exec <app> php evo.php make:migration move_server_offset_to_site_timezone` で `manager/includes/migrations/<日時>_move_server_offset_to_site_timezone.php` を作る。
- 中身（D2・D3 の決定のとおり）:
  1. `$m->hasSetting('server_offset_time')` が偽なら何もしない（2 回目以降と新規インストール）
  2. 時差 `$offset = (int)$m->setting('server_offset_time')`。元の PHP の時間帯 `$tz` は、`getSettings()` を通った入口（CLI）では `evo()->serverTimezone`、通らない入口（アップデーター）では `date_default_timezone_get()`。アップデーターで流すとき、同じリクエストの中で既存の `config.inc.php`（固定の Asia/Tokyo と `extra.config.php`）が先に実行されているか（`install/functions.php` の `managerConfigInstalled()` が `include` する）を、M3 の検証で `log()` の `$tz` を見て確かめる。実行されていなければ、`$tz` が php.ini の値になり時差 0 のサイトに `UTC` などを保存してしまうので、マイグレーションを流す前に `config.inc.php` を読む形に直す
  3. `site_timezone` の行がすでにあれば時間帯は決めない（利用者が選んだ値を上書きしない）。無ければ、`$offset === 0` のとき `$tz !== 'Asia/Tokyo'` なら `$tz` を保存。`$offset !== 0` のときは `(new DateTime('now', new DateTimeZone($tz)))->getOffset() + $offset` を求め、`32400` なら `Asia/Tokyo`、`0` なら `UTC`、それ以外は `Etc/GMT` に符号を逆にした時間（`-32400` → `Etc/GMT+9`）。1 時間の倍数でなければ（画面からは入らない）例外で止める
  4. `$offset !== 0` なら、5 列の `col != 0` の行を `col = col - $offset` にする。`site_content` と `site_htmlsnippets` は `pub_date`・`unpub_date` を 1 つの UPDATE で、`site_revision` は `pub_date`。値は `(int)` で埋める。3 つの UPDATE と手順 5 の削除は `START TRANSACTION`〜`COMMIT` で囲み、途中で失敗したら `ROLLBACK` して例外にする（2 回引くことを防ぐ）。表のエンジンは `create_tables.sql` で指定しておらず DB の既定に任されているので、古いサイトの MyISAM の表は戻らない。そのため、各 UPDATE のあとに済んだ表を `log()` に残し、例外の文にも時差と済んだ表を入れて、手で直せるようにする（まれな失敗にそれ以上の仕組みは足さない）
  5. `server_offset_time` の行を消す（`$m->deleteSetting()`）
  6. `log()` に、時差・決めた時間帯・直した行の数を残す。`Etc/GMT` の形にしたときと、時差が 0 以外のときは「保存のたびにずれた値は戻らない」「地域の名前に選び直す」ことも書く
- 新規インストール: `install/sql/default_settings.sql` の `server_offset_time` の行を消す（新規インストールはマイグレーションを流さず適用済みにするので、行があると消えずに残る）。`site_timezone` は既定値で補われるので足さない（`global-settings.md` の「アップデーターは行を足さない」）。
- 実行: M0 の手順 3 の DB を戻し、作業ブランチのコードで `php evo.php migrate:status`、`php evo.php migrate`、`php evo.php log:search "site_timezone" --limit=5`、`php evo.php db:query "SELECT setting_name,setting_value FROM modx_system_settings WHERE setting_name IN ('site_timezone','server_offset_time')"`
- 期待: `site_timezone` が `Asia/Tokyo`（PHP の時間帯 UTC ＋ 9 時間）、`server_offset_time` の行が無い、予約の列が 32400 だけ小さい。もう一度 `migrate` しても何も変わらない。
- アップデーター経由: 同じバックアップを戻し、今度は `install/` のアップデーターで上げる（`setup-site.js` のアップデートの手順か、`references/upgrade-fixtures.md` の道具）。期待は CLI と同じで、`log:search` の `$tz` が `UTC`（`extra.config.php` の値）。`extra.config.php` を置かない時差 0 の DB（M0 の手順 2 の状態）も上げて、`site_timezone` の行が増えないこと（`$tz` が `Asia/Tokyo` と記録されること）を確かめる。`extra.config.php` を消す（移し替えのあとは不要。消さなくても `getSettings()` で上書きされる）。

M4 文書と通しの検証

- 編集: `assets/docs/deprecations.md`（「1.4 で消した・変えたもの」の節を作り、`server_offset_time` の行と、時差のあるサイトで変わる表示（D4）と、戻らない値を書く）、`assets/docs/file-storage.md` 18 行（「サイトのタイムゾーンの今の時刻」に）、`assets/docs/global-settings.md` に変更なし、`assets/docs/core-issues.md` に時刻の項目があれば直す（`grep -n "時差\|offset" assets/docs/*.md` で探す）。Ditto の Atom の `Z` は #1947 で扱う（立てた）。
- 検証は Validation and Acceptance のとおり。ドキュメントを変えたので、コミットの前に `/doc-audit` を通す。

M5 release/1.3.x

- D5 の結論に従う。持っていくときは、main の PR のマージのあとに `assets/docs/release-process.md` の「持っていく手順」で、`origin/release/1.3.x` から `fix/1852-site-timezone-1.3` を作り、`git cherry-pick -x -m 1 <マージコミット>` を当て、PHP 7.4 の環境で V1〜V3 を通して `[1.3] ` 付きの PR を出す。本文に「設定を足す変更で、本来は持っていかない種類を本人の判断で持っていく」ことを書く。

## Validation and Acceptance

すべて Docker の検証環境（`evo-1852`）で、`curl` と `php evo.php` を主に確かめる。画面の操作でしか分からないもの（編集画面の保存）だけ Playwright を使う。

- V1 時差 0 は何も変わらない: M0 の基準と、作業ブランチ（移し替えのあと）の同じ取得を `diff` して、日時の部分に差が無い。`php evo.php migrate` のあとに `site_timezone` の行が増えていない。
- V2 保存のたびにずれない（時差 +9 時間・サーバー UTC から移し替えたサイト）: 編集画面で公開日時に「2027/01/10 10:00:00」を入れて保存し、何も変えずに 3 回保存する。DB の `pub_date` が 3 回とも同じで、`2027-01-10 01:00:00 UTC` の Unix 時刻（`php -r 'echo (new DateTime("2027-01-10 10:00", new DateTimeZone("Asia/Tokyo")))->getTimestamp();'` の値）と一致し、編集画面に「2027/01/10 10:00:00」と出る。チャンクの公開日時、下書きの予約（`publish_draft`）、ユーザーの生年月日・ブロック期限も同じく 3 回保存して変わらない。
- V3 予約公開が正しい時刻に効く: 公開日時を「今 + 2 分」（サイトの時刻）にした非公開の文書を作り、2 分たつ前は公開側が 404、たったあとは 200 になる。`publishedon` が `pub_date` と同じ。チャンクの予約、下書きの予約も同じ。時差 0 のサイトでも同じ確認をする。
- V4 二重に足していた表示が直る: 時差 +9 時間から移し替えたサイトで、文書の情報・予約の一覧・システム情報・管理操作ログ・ダッシュボードの最終ログインの時刻が、`date` コマンドで見た今の JST とそろう（9 時間先にならない）。
- V5 夏時間: `site_timezone` を `America/New_York` にし、公開日時に 7 月と 1 月の同じ「10:00」を入れて保存する。DB の値の差が、日数の差 + 1 時間ぶん（夏時間）になり、編集画面にはどちらも「10:00」と出る。
- V6 PHP 7.4: `references/environment.md` の PHP 7.4 の手順で作ったイメージで、`smoke.js` と V2・V3 を通す。
- V7 新規インストール: 新規インストールの直後に `server_offset_time` の行が無く、`config:show site_timezone` が `Asia/Tokyo`、作った `config.inc.php` に `date_default_timezone_set` が無い。`grep -rn "server_offset_time" --include=*.php . | grep -v tinymce | grep -v migrations/` が何も出さない。

## Idempotence and Recovery

マイグレーションは `server_offset_time` の行の有無で 1 回だけ動く。直した段階を `server_offset_time_progress` に残すので、途中で止まっても流し直すと続きから進む（トランザクションには頼らない。Outcomes & Retrospective の「計画からの変更」）。コードの変更は足し算を消すだけなので、途中で止めたら `git diff` を見て続きから進める。検証の DB は M0 の手順 3 のバックアップ（`php evo.php db:backup`）から何度でも戻せる。検証の環境は `docker compose -p evo-1852 down -v` で片付ける（ほかの名前の環境は触らない）。

## Artifacts and Notes

- Issue: https://github.com/modxcms-jp/evolution-jp/issues/1852 （2026-11-29 の 2 つのコメントが洗い出しと決定）
- ブランチ: `fix/1852-site-timezone`（main。PR #1948）、`fix/1852-site-timezone-1.3`（D5 で持っていくとき）
- PR: 1 本（type は `fix`、ラベル `仕様変更`）。本文に告知の材料（D3・D4、戻らない値、`Etc/GMT` を選び直す案内）を書く
- 想定コミット（1 つの PR の中）:
  1. `feat(settings): サイトのタイムゾーンの設定を足し、PHP の時間帯に使う`（M1。default.config・設定の定義・言語・getSettings・config.inc.tpl・sysinfo）
  2. `fix(date): 時差の足し引きをなくし、日時の表示と入力と比較を本当の時刻にそろえる`（M2。比較・表示・ファイル名・Ditto）
  3. `feat(migration): 時差の設定をサイトのタイムゾーンへ移し、予約の日時を本当の時刻に直す`（M3。マイグレーション・default_settings.sql・設定の行と言語キーの削除）
  4. `docs: 時差の設定の廃止とサイトのタイムゾーンを書く`（M4。deprecations・file-storage）
- 完了処理: 実装と検証が終わったら、まず「ExecPlan の実装と検証が完了した」ことを連絡役に知らせ、ロードマップ（今は #1852 の項目が無い）とアーカイブの扱いは `.agent/PLANS.md` の「完了処理プロトコル」に従い、確認のあとにだけ行う。

## Interfaces and Dependencies

- 新しい設定: `site_timezone`（文字列。PHP の時間帯の名前。既定 `Asia/Tokyo`）。`config('site_timezone')`・`[(site_timezone)]` で読める。
- 消す設定: `server_offset_time`（D3）。外部の拡張が読むと `null`。
- 新しいプロパティ: `DocumentParser::$serverTimezone`（文字列か `null`。`getSettings()` が時間帯を上書きする前の PHP の時間帯）。
- 変わらない関数の形: `toDateFormat()`・`toTimeStamp()`・`parseDateInput()`・`mb_strftime()` の引数と戻り値の形は変えない（中の時差の足し算だけ消す）。
- 依存: PHP の `DateTimeZone::listIdentifiers()`・`date_default_timezone_set()`（PHP 7.4 から使える）。時間帯のデータは PHP に同梱のもの。
- インストーラー: `install/tpl/config.inc.tpl` から時間帯の行を消す。アップデーターが `config.inc.php` を書き直すので、既存サイトからも消える。`extra.config.php` で時間帯を設定しているサイトは、移し替えのときの値が `site_timezone` に入り、以後は設定が優先する。
