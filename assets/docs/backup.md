# データベースのバックアップ（ダウンロード・スナップショット・復元）

データベースの控えを作る・戻す処理の受け持ちと、ダンプの約束をまとめる。
管理画面のバックアップ管理（a=93）、CLI の `db:snapshot`・`db:export`・`db:import`、公開の API の `$modx->snapshot()` がここに書いた部品を使う。

## 言葉

- バックアップ: DB の控え全体の呼び名。手元へ持ち帰るもの（ダウンロード）と、サーバーに置くもの（スナップショット）がある。画面や CLI では、どちらかを指すときに「バックアップ」と書かず、ダウンロード・スナップショットと書く
- ダンプ: DB の表の構造（`CREATE TABLE`）と中身（`INSERT INTO`）を SQL の文として並べたテキストファイル（`.sql`）
- ダウンロード: 管理画面の「ダウンロード」タブで、選んだ表のダンプを手元へ持ち帰ること
- スナップショット: サーバーの保存先に置いたダンプ。管理画面の「スナップショット」タブ、CLI の `db:snapshot`、`$modx->snapshot()` が作る。一覧に表示する名前（`.sql` で終わる）と、保存先のファイルの名前は別（「スナップショットのファイルの形」）
- 復元: ダンプの文を順に実行して、DB をダンプの状態に戻すこと。管理画面のアップロードとスナップショットの一覧、CLI の `db:import` が行う
- 復元の前の控え: 復元で書き換える前に、今の DB を `pre-restore-<自動の名前>.sql` の名前で保存したスナップショット

## 受け持ち

| 受け持ち | クラス（ファイル） | 持つもの |
| --- | --- | --- |
| 表の一覧 | `EvoDbTables`（`manager/includes/db_tables.class.inc.php`） | このサイトの表（接頭辞の付いた表）の一覧・状態・名前の付け方・有無、選んだ名前をこのサイトの表に絞る（`own()`）、空にしてよい表、最適化してよい表 |
| ダンプの形 | `EvoSqlDump`（`manager/includes/sql_dump.class.inc.php`） | ダンプを書く（PHP の書き手）、ダンプを 1 文ずつ読む |
| 保存先と世代 | `EvoSnapshotStore`（`manager/includes/snapshot_store.class.inc.php`） | 保存先の決め方と使えるかの判定、保護の `.htaccess`、名前、ファイルの形（名前とファイルの対応。先頭の行の付け外しは、ログと共通の `EvoGuardedFile`（`manager/includes/guarded_file.class.inc.php`）を呼ぶ）、一覧、世代の削除、読ませない置き場所 |
| 作成と復元の手順 | `EvoBackupManager`（`manager/includes/backup_manager.class.inc.php`） | スナップショットの作成（`createSnapshot()`）、管理画面のダウンロード用のダンプ（`writeDownload()`・`downloadName()`）、ダンプのファイルからの復元（`restoreFile()`）、復元の前の控え、環境ごとの設定の保持、キャッシュの作り直し |
| 入口 | 画面 `manager/actions/tool/bkmanager.static.php`（a=93）、`manager/processors/backup/` のダウンロード（a=306。スナップショットの一覧からのダウンロードも受ける）・復元（a=305）・スナップショットの作成（a=307）、`manager/includes/cli/commands/db-*.php`、`$modx->snapshot()` | 入力を受けて手順を呼び、結果を知らせる。画面は表示だけで、操作は processor が受ける（POST と CSRF のトークンが要る） |

表の一覧・状態とダンプの読み書きの問い合わせは、`EvoDbTables` と `EvoSqlDump` に置く。復元の文の実行と、環境ごとの設定の読み書きは、まだ `EvoBackupManager` が直接 `db()` を呼ぶ（PDO 移行のときは、この 3 つのクラスを見る）。

## ダンプの約束

書く側（`EvoSqlDump::write()`）と読む側（`EvoSqlDump::statements()`）は、次の約束を共有する。

- 値には生の改行を入れない（改行・CR は `db()->escape()` で `\n`・`\r` になる）
- 1 つの `INSERT` が複数の行のデータを持ち、データ 1 行ごとに改行する（``INSERT INTO `t` VALUES`` の行のあと、途中の行は `(...),`、最後の行だけ `(...);`）。1 つの文の大きさは、`mysqldump` の既定の `net_buffer_length`（1,046,528 バイト）と、書いたときの DB の `max_allowed_packet` − 1KB の小さいほうで区切る（1 行だけで超える行は、その行だけの文になる）。書いたときより `max_allowed_packet` が小さい DB へ戻すと、1 つの文が入らないことがある
- 文は「;」で行を終える。読む側は「;」の後に空白とタブだけを挟んで改行が来たところで文を分ける
- 読む側は CRLF と単独の CR を LF にそろえてから分け、文の先頭のコメント（`--`・`#`・`/* */`。`/*! */` は残す）を除く
- 書く側は、初めの文で今の `sql_mode` を `@OLD_SQL_MODE` に控えて `NO_AUTO_VALUE_ON_ZERO` を足し（ほかの指定は残す）、最後の文で戻す。指定が無いと、AUTO_INCREMENT の列の 0 の行に新しい番号が付く。ダンプに書くので、`mysql` コマンドに流しても効く
- 書く側は、続けて接続の文字コードを `@OLD_CHARACTER_SET_CLIENT` などに控え、`SET NAMES` で書いたときの文字コード（`@@character_set_results`）にし、最後に戻す。指定が無いと、latin1 でつながる `mysql` コマンドに流したときに、日本語が文字化けする
- 復元（`EvoBackupManager::restoreFile()`）も、文を実行するあいだは接続の `sql_mode` に同じ指定を足し、失敗したときも元に戻す。指定を持たないダンプも、0 の行を変えずに戻すため。接続の文字コードも、ダンプの `SET NAMES` が残らないよう、失敗したときも元に戻す

`mysqldump` の出力（`--skip-triggers` を付けた、`DELIMITER` を含まないもの）も、この約束で読める。
書き手は 2 つある。管理画面はいつも PHP の書き手を使う。CLI の `db:snapshot`・`db:export` は既定で `mysqldump`、`--driver=php` で PHP の書き手を使い、`db:import` の復元の前の控えはいつも `mysqldump` で書く。復元はどちらの出力も読む。
`db:snapshot` は、管理画面のスナップショットと同じ中身にする（ログの表と、ログインを保つトークン・API トークンの表は構造だけ。どの表かは `EvoBackupManager::structureOnlyTables()` を正とする。ログイン履歴の表も含み、戻した先の履歴を消さず、個人に結びつく値をスナップショットのファイルに入れない）。`mysqldump` では、ログの表を外した 1 回目と、ログの表だけを `--no-data --skip-add-drop-table` で書く 2 回目を続け、2 回目の `CREATE TABLE` を `CREATE TABLE IF NOT EXISTS` にする（`--ignore-table-data` は MariaDB と新しい MySQL にしか無いので使わない）。

PHP の書き手は、表の行を `db()->stream()` で 1 行ずつ読んで書く（表の大きさはメモリの使用量に影響しない）。途中で DB の接続が切れたら、書きかけのファイルを残さずに失敗にし、システムログに残す。復元はダンプのファイルを 1 行ずつ読み、文ごとに実行する（ファイル全体をメモリに読まない）。

## スナップショットのファイルの形

保存先は Web から開ける場所（サイトのフォルダの中）なので、`.htaccess` やサーバーの設定が効かなくても内容が表示されない形式で置く（`assets/docs/file-storage.md` の決まり 5）。

- 作るファイルの名前は `<名前から .sql を除いたもの>.<乱数>.php`（乱数は `random_bytes(16)` の 16 進 32 桁）。例: 名前 `2026-12-16-101500-1.4.0J.sql` のファイルは `2026-12-16-101500-1.4.0J.0f3a…（32 桁）.php`。名前を付けたスナップショットと復元の前の控えも同じ
- ファイルの先頭の行は `<?php __halt_compiler(); ?>`（`EvoSnapshotStore::GUARD`）で、2 行目からがダンプ。URL で開かれると、PHP として何も出力せずに終わる（ダンプが `memory_limit` より大きいと、PHP がファイルを読む段階でメモリ不足のエラーになるが、中身は出ない）。`exit` ではなく `__halt_compiler()` を使うのは、PHP に 2 行目から先を読ませないため（`exit` だけだとファイルの全部を字句解析するので、ダンプに `<?xml` や壊れた `<?php` があると構文エラーになり、500 と、`display_errors` が On ならサーバーのパスが表示される）。PHP として動かないサーバーでも、名前を推測できない
- 保存先には、空の `index.html` も置く（`EvoSnapshotStore::protect()`。`.htaccess` が効かないサーバーで、ファイルの一覧を表示させない）
- 管理画面・CLI・`$modx->snapshot()` が扱うのは名前（`.sql` で終わる）。一覧の表示、復元で選ぶ値、世代の削除の判定（自動の名前か）、知らせの文に表示する控えの名前は、どれも名前を使う。名前からファイルを引くのは `EvoSnapshotStore::path()`、一覧は `files()`（`name` が名前、`file` がファイルの名前）
- 作ったファイルは、作った処理の結果から得る（`EvoBackupManager::createdPath()`、`restoreFile()` の結果の `pre_restore_file`）。名前から引き直さない
- CLI の出力は、手で扱えるよう、どれも保存先のファイルを指す（`Backup written:` は絶対パス、`Removed old backup:`・`Pre-restore snapshot:`・失敗したときの `Restore the previous state from` はファイルの名前）。`EvoSnapshotStore::prune()`・`EvoBackupManager::pruned()` が返すのも、消したファイルの名前
- 書くときは、書き手（PHP の書き手・`mysqldump`）が一時ファイルに書いたダンプを `EvoSnapshotStore::save()` が受け、先頭の行を足して置く（`seal()`）。読むときは `EvoSnapshotStore::open()` で開く（先頭の行があれば飛ばし、無ければ先頭から読む。行末が CRLF になっていても飛ばす）。先頭の行の付け外しは、この 2 か所だけで行う
- 復元（`EvoBackupManager::restoreFile()`）は、どのファイルも `open()` で読む。スナップショットのファイルを FTP で取り出し、そのままアップロードや `db:import` に渡しても戻せる
- 管理画面の一覧の「ダウンロード」（a=306 に `mode=snapshot`）は、先頭の行を除いたダンプを、名前（`.sql`）で渡す。`mysql` コマンドに流すファイルが必要なときは、これを使う（FTP で取り出したファイルは、1 行目を消してから流す）
- 以前の形（名前のとおりの `.sql`。先頭の行なし）のスナップショットも、一覧・復元・ダウンロード・世代の削除の対象にする
- アップデートのマイグレーション（`20261216_100000_convert_legacy_snapshots`）が、保存先（`snapshot_path` と既定の `temp/backup/`）と、1.0 系の置き場所（`assets/backup/`。保存先にはしないので一覧には表示されないが、残った控えを URL から読めないようにする）に残る以前の形のファイルを、今の形に置き換える（`EvoSnapshotStore::convertLegacyFile()`。ストリームで写し、名前・時刻（mtime）・権限は元のまま。一覧の表示と並びは変わらない）。どの場所も、使えない（サイトの外・スナップショット専用でないフォルダ）ときは触らない。専用でないフォルダに `.sql` があるときは、件数だけの警告をシステムログに書く。判定は DB の設定値（`snapshot_path`・`rb_base_dir`）で行い、アップデーターでも CLI の `migrate` でも同じになる。置き換えられなかったファイル（書き込めない保存先、消せない `.sql` など）は `.sql` のまま残し、システムログに件数だけの警告を書く（ログも推測できる場所にあるので、保存先とファイルの名前は書かない。残っているあいだは、`.htaccess` とサーバーの設定だけが守る）。アップデートのあとに FTP などで置いた `.sql` は、置き換えない
- 同じ名前で作ると、前のスナップショットを消す（以前の形のものも。上書きになる）。消すのは、書く前から在ったファイルだけで、新しいファイルを書けたあとに消す
- ファイルの名前が上の形かは `EvoSnapshotStore::isStoredName()`（`STORED_NAME_PATTERN`）だけで判定する（乱数は小文字の 16 進、拡張子は小文字の `.php`）。スナップショット専用のフォルダかの判定も、`.php` のうちこの形のものだけを、スナップショットのものとみなす

## 保存先

- システム設定の「ファイル」タブの「スナップショットの保存先」（`snapshot_path`）。既定は `[(base_path)]temp/backup/`
- 保存先には保護の `.htaccess` も置くが、守りはファイルの形が受け持つ（`.htaccess` は重ねての守り）
- 値の解き方は `EvoSnapshotStore::normalizeValue()` 1 つ（相対パスはサイトのフォルダから。CLI と管理画面で同じ場所になる）
- 使えない値（サイトの外、作れない・書き込めない、スナップショット専用でないフォルダ、管理画面などサイトの置き場所の中や親）のときは、別の場所に切り替えずに作成も復元も止め、システムログに残す
- 以前の置き場所 `assets/backup/` は保存先にしない。残った控えを読ませないよう、守る場所の一覧（`EvoSnapshotStore::guardedDirs()`）には入れる

## 世代

スナップショットを作るたびに、自動の名前のものを次の数だけ残し、古いものを消す（`EvoSnapshotStore::prune()`。管理画面・CLI・画面からのアップデートで同じ）。利用者が付けた名前のものは消さない。

| 名前 | 残す数 |
| --- | --- |
| 自動の名前（`<日時>-<バージョン>.sql`） | 10（`EvoSnapshotStore::KEEP`） |
| 復元の前の控え（`pre-restore-<自動の名前>`） | 3 |
| アップデートの前の控え（`pre-upgrade-<自動の名前>`） | 3 |

## 復元の前に断るもの

復元は、書き換える前にダンプを最後まで下読みし（`EvoSqlDump::inspect()`）、次のダンプは復元の前の控えも作らず、何も書き換えずに断る。管理画面（アップロード・スナップショットの一覧）と CLI の `db:import` は同じ判定で、同じことを知らせる。

- このサイトの表でない表を含むダンプ（別のサイトのダンプなど）。このサイトの接頭辞で始まらない表と、本体の表の名前（`system_settings` など）で終わるのに「このサイトの接頭辞 + 本体の表の名前」でない表（`modx_` のサイトへの `modx_old_` のダンプなど）を見る。ダンプの接頭辞とこのサイトの接頭辞を示す。接頭辞を置き換えて取り込む機能は無い
- 同じ DB に、接頭辞が重なる 2 つのサイト（`modx_` と `modx_old_` など）があると、`modx_` のサイトの書き出しには `modx_old_` の表も入るので、そのサイトは自分のスナップショットも戻せない（断る）。接頭辞は大文字小文字を問わず比べる
- 表の名前を拾う文は `INSERT`・`REPLACE`・`CREATE TABLE`・`DROP TABLE`・`TRUNCATE`・`LOCK TABLES`・`ALTER TABLE`（`EvoSqlDump::tableOf()`）。ビューやルーチンの定義の中の表は見ない
- このサイトの DB 以外の DB を指すダンプ（`USE`・`CREATE DATABASE`・`` `db`.`table` `` の形の表。`EvoSqlDump::databaseOf()`）。`DROP DATABASE`・`ALTER DATABASE` は DB 名にかかわらず断る。このサイトの DB 名と同じ名前（`mysqldump --databases` でこのサイトの DB だけを書き出したダンプ）は、別の DB へ向かわないので許す。DB 名は大文字小文字を区別して比べる。見るのは、文の先頭が `USE`・`CREATE`/`DROP`/`ALTER` `DATABASE`（`SCHEMA`）・表を対象にする文（上の一覧）の DB 名で、文字列やコメントの中は見ない（`/*!NNNNN ... */` の形は見る）。DB 名の違うサーバーへ移すときは、`USE` などを含まない書き出し（`db:export`・スナップショット）を使う
- `DELIMITER` を含むダンプ（トリガー・ストアドプロシージャー。`db:export` の既定の出力など）。`mysql` コマンドで戻すよう知らせる

## 復元で残すもの

- 環境ごとの設定（`site_url`・`base_url`・`filemanager_path`・`rb_base_dir`・`fixed_site_url`・`manager_url_name`）は、取り込み先の値を残す（`assets/docs/site-url.md`）
- 適用済みのマイグレーションの記録（`migrations` の表）は、ダンプにあればダンプのものになる。ダンプに無いときは、次のように決まる
  - サイト全体のダンプ（設定・コンテンツ・要素・管理ユーザーの表をすべて含む。`EvoBackupManager::WHOLE_DUMP_TABLES`）で、戻したあとの `settings_version` が本体のバージョンと違う（1.2 系以前のダンプ）: 記録を空にする。次のアップデート（`php evo.php migrate` か管理画面）で、すべてのマイグレーションを最初から流す
  - それ以外（「コンテンツのみ」や、表を選んだダンプなど）: 今の記録を残す。戻していない表は変換が済んでいて、流し直すと二重に変わるため。戻した表は、別のバージョンのものでも新しい形にならないので、古いバージョンからはサイト全体のダンプを戻す
- 変更履歴（`site_revisions`）は、文書（`site_content`）と両方がダンプにあれば、ダンプのものになる。片方だけのときは、文書と合わない履歴を消す（文書の ID は、別の文書に使い直されることがある）。消した件数はシステムログに残す
  - 文書だけのダンプ（履歴の導入前のものなど）: 履歴を空にする。元の履歴は、復元の前の控えに入っている
  - 履歴だけのダンプ: 履歴を戻し、文書の無い履歴だけを消す。ダンプのあとに ID が使い直された文書は見分けられないので、文書と履歴は一緒に戻すほうがよい
  - phpMyAdmin や `mysql` コマンドで戻すと、この処理は動かない。履歴の導入前のダンプを戻したときは、`site_revisions` を自分で空にする
- ほかの、ダンプに無い表は、そのまま残る
- 最後にキャッシュを作り直す
- 途中の文で失敗したときは、`UNLOCK TABLES` を送ってから（`mysqldump` 形式の `LOCK TABLES` が残ると、ほかの表を更新できない）設定だけ戻し、復元の前の控えの名前を知らせる。接続が切れて失敗したとき（1 つの文が `max_allowed_packet` を超えたときなど）は、つなぎ直してから同じことをする
