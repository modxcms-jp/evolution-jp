# ExecPlan: DB の表を InnoDB にそろえ、MyISAM の考慮をやめる

## Purpose / Big Picture

本体の表のエンジンを InnoDB にそろえる（#2020。1.4 で進め、1.3 系には入れない）。新規インストールは必ず InnoDB で表を作り、MyISAM の表が残っている古いサイトは、アップデーターが InnoDB に変換する。変換が済んだサイトでは、マイグレーションがトランザクションを使える前提になり、「MyISAM の表の変更は途中で戻せない」ことを考えた書き方（#1852 の進み具合の印など）を、これからのマイグレーションで続けなくてよくなる。

変換に失敗したときは、MyISAM のまま黙って続けない。アップデーターを止め、どの表で何が起きたかと直し方を示す。直してアップデーターをやり直すと、残りの表から続きを変換する。

用語:

- エンジン: MySQL・MariaDB が表のデータを持つ方式。MyISAM はトランザクションが無く、InnoDB はある。`INFORMATION_SCHEMA.TABLES.ENGINE` で表ごとに分かる。
- 本体の表: `install/convert2utf8mb4.php` の `convert2utf8mb4::getTargetTables()` に並ぶ、接頭辞つきの表（`site_content`・`migrations` など 36 個）。拡張が自分で作った表は含まない。
- アップデーター: `install/` の画面で、既存のサイトを上げる経路（`sessionv('is_upgradeable')` が真）。流れは「モード → オプション → 状態確認（summary） → 実行（`install/instprocessor.php`）」。

## Progress

- [ ] (2026-12-02) ExecPlan を作る（このファイル）
- [ ] M1: 新規インストールと記録の表を InnoDB で作る
- [ ] M2: アップデーターで本体の MyISAM の表を InnoDB に変換する（マイグレーションの前。失敗したら止める）
- [ ] M3: オプションの画面と状態確認に、変換する表と大きさを出す。InnoDB が使えない DB では状態確認で止める
- [ ] M4: 文書（`migrations.md`・`deprecations.md`・`README.md`）
- [ ] M5: Docker（MariaDB 11・MySQL 5.7 × PHP 8.4・7.4）で、MyISAM の古いサイトを上げて確かめる

## Surprises & Discoveries

- 2026-12-02: 表の定義は `install/sql/create_tables.sql` の各 `CREATE TABLE` の末尾の `{TABLE_OPTION}` を、`install/sqlParser.class.php` の `intoDB()` が `CHARSET=… COLLATE …` に置き換えている。ここに `ENGINE=InnoDB` を足せば、全部の表に 1 か所で効く。
- 2026-12-02: アップデーターでは、マイグレーションが `create_tables.sql` と utf8mb4 への変換より前に流れる（`install/instprocessor.php` の `is_upgradeable` の分岐）。utf8mb4 への変換と同じ場所（マイグレーションのあと）で InnoDB に変換すると、1.4 で足すマイグレーションは、最初の更新のときに MyISAM の上で流れる。MyISAM ではトランザクションの開始も巻き戻しもエラーにならず、何も戻らないので、「変換のあとはトランザクションを使ってよい」が成り立たない。
- 2026-12-02: `EvoMigrationHelper` に、表のエンジンと行の形式を読む `tableInfo()`（protected）と、索引の長さの上限をエンジンごとに見る `fullIndexFits()` がある。baseline は `alias` の索引を全体で作れるかを、この判定で決めている。先に InnoDB（`ROW_FORMAT=DYNAMIC`）にしておけば、baseline は上限 3072 バイトの側で判定する。
- 2026-12-02: `site_tmplvar_contentvalues.value_ft_idx`・`site_content.content_ft_idx` の FULLTEXT 索引が古いサイトに残っていることがある（baseline は `content_ft_idx` を消し、`value_ft_idx` は消さない）。InnoDB の FULLTEXT は MySQL 5.6・MariaDB 10.0.5 から使え、動作要件（MySQL 5.7 以上）の範囲では、FULLTEXT を持ったまま変換できる。
- 2026-12-02: アップデーターは更新の前に DB のスナップショットを自動では取らない（状態確認は置き場所の有無と書き込みを見るだけ）。`ALTER TABLE … ENGINE=InnoDB` は新しい表へ写してから入れ替えるので、1 つの表の変換が失敗しても、その表は元の MyISAM のまま残る。
- 2026-12-02: `sql_mode` に `NO_ENGINE_SUBSTITUTION` が無いサーバーでは、使えないエンジンを指定しても警告だけで元のエンジンのまま進む。ALTER の成否だけでは変換できたか分からない。

## Decision Log

- 2026-12-02 / Claude: 変換はアップデーターで、マイグレーションの前に行う（utf8mb4 への変換はマイグレーションのあとのまま）。理由: 1.4 以降のマイグレーションが、どの版から上げても InnoDB の上で流れるようにするため。baseline の索引の判定も InnoDB の側にそろう。代替案: utf8mb4 への変換の隣（マイグレーションのあと）。古い形の表に触る回数は 1 回減るが、上の理由で採らない。
- 2026-12-02 / Claude: マイグレーションのファイルにはしない。理由: `php evo.php migrate` は baseline が記録済みのサイト向けで、版を上げるときは必ずアップデーターを通す決まり（`migrations.md`）。マイグレーションの中で変換すると、それより前に並ぶマイグレーションは MyISAM の上で流れる。
- 2026-12-02 / Claude: 変換は選べるオプションにしない（utf8mb4 への変換と違い、チェックボックスを付けない）。理由: MyISAM の考慮をやめるので、変換しないまま 1.4 を使う道を残さない。オプションの画面には、変換する表と大きさを知らせとして出す。
- 2026-12-02 / Claude: 変換の文は `ALTER TABLE <表> ENGINE=InnoDB ROW_FORMAT=DYNAMIC`。理由: MyISAM で作れていた長い索引（`alias` 245 文字 × 4 バイト = 980 バイト）は、InnoDB の COMPACT（上限 767 バイト）では作れず、変換が止まる。DYNAMIC なら上限は 3072 バイト。ALTER のあとに `INFORMATION_SCHEMA.TABLES.ENGINE` を読み直し、InnoDB になっていなければ失敗とする（`NO_ENGINE_SUBSTITUTION` が無いサーバーで黙って残るのを防ぐ）。
- 2026-12-02 / Claude: 対象の表は `convert2utf8mb4::getTargetTables()` を正本として使う（同じ一覧を写さない）。拡張の表は変換しない（下の「利用者に聞く点」の Q1 で確かめる）。
- 2026-12-02 / Claude: 失敗したら、その場でアップデーターを止める（マイグレーションに進まない）。画面には、失敗した表・DB のエラー・変換済みの表・残りの表と、よくある原因ごとの直し方（`migrations.md` の「止まったとき」へ足す節）を出し、インストールのログにも残す。直してアップデーターをやり直すと、MyISAM のまま残っている表だけを変換する。表を飛ばして続ける道は作らない。
- 2026-12-02 / Claude: 新規インストールは `sqlParser` の `$tableOption` に `ENGINE=InnoDB` を足して、全部の表に効かせる（`create_tables.sql` の 35 か所に書かない）。マイグレーションの記録の表（`EvoMigrator::ensureTable()`）にも `ENGINE=InnoDB` を付ける。
- 2026-12-02 / Claude: InnoDB が使えない DB（`INFORMATION_SCHEMA.ENGINES` で InnoDB の `SUPPORT` が `YES`・`DEFAULT` でない）は、状態確認で止める（新規インストールもアップデートも）。

利用者に聞く点（実装の前に決める。ExecPlan の報告で選択肢として出す）:

- Q1 拡張が作った MyISAM の表（接頭辞つきだが本体の一覧に無い表）をどうするか。推す案: 本体の表だけ変換し、拡張の表は `migrations.md` に手で変換する SQL を載せる。ほか: 接頭辞つきの表を全部変換する／オプションの画面で選ばせる。
- Q2 大きな表で変換に時間がかかるとき。推す案: オプションの画面に表ごとの大きさと合計を出し、「数 GB の表では数分〜数十分かかる。止まって見えても閉じない」と書く（処理は `ignore_user_abort(true)`・`set_time_limit(0)` の下で最後まで進む）。ほか: 事前に変換する CLI（`php evo.php db:convert-innodb`）も足す／ある大きさを超えたら CLI での変換を求める。
- Q3 変換に失敗したサイトへの案内。推す案: 画面とログに原因ごとの直し方を出し、`migrations.md` に節を足す。ほか: 失敗した表を手で変換する SQL も画面に出す。

## Outcomes & Retrospective

## Context and Orientation

関わるファイル:

- `install/sql/create_tables.sql`: 本体の表の定義。末尾の `{TABLE_OPTION}` を `install/sqlParser.class.php` の `intoDB()` が置き換える。
- `install/instprocessor.php`: アップデーターの実行。`is_upgradeable` の分岐で、時差の直し → `EvoMigrator::run(false)` → `create_tables.sql` → イベント名の同期 → `convert2utf8mb4()` の順。マイグレーションが失敗したときの止め方（画面に出して `return`）が、この中にある。
- `install/convert2utf8mb4.php`・`install/functions.php` の `convert2utf8mb4()`: utf8mb4 への変換。対象の表の一覧 `getTargetTables()` を持つ。
- `install/actions/options.php`・`install/actions/summary.php`: オプションの画面と状態確認。utf8mb4 への変換の知らせと、時差の直し方の選択が、ここにある。
- `install/langs/english.inc.php`・`install/langs/japanese-utf8.inc.php`: インストーラの文言。
- `manager/includes/migrator.class.inc.php`: `EvoMigrator::ensureTable()` が記録の表を作る。
- `manager/includes/migration_helper.class.inc.php`: `tableInfo()`・`fullIndexFits()`・`useDynamicRowFormat()`。#2037 で同じファイルの `tableCollation()` を別の作業が直しているので、このファイルは触らない（変換の処理はインストーラ側に置く）。
- `assets/docs/migrations.md`: マイグレーションの書き方と、止まったときの案内。
- `assets/docs/deprecations.md`: 「1.4 で消した・変えたもの」の節。
- `README.md`: 動作要件（「MySQL 互換データベース (MySQL 5.7 以上 / MariaDB など)」）。

DocumentParser の `executeParser()` / `prepareResponse()` / `parseDocumentSource()` / `postProcess()` には影響しない（インストーラだけの変更）。キャッシュにも影響しない。

## Plan of Work

M1 で新規インストールの表を InnoDB にする。`sqlParser::intoDB()` の `$tableOption` を `ENGINE=InnoDB CHARSET=%s COLLATE %s` にし、`EvoMigrator::ensureTable()` の `CREATE TABLE` にも `ENGINE=InnoDB` を足す。

M2 で変換の処理を足す。新しいファイル `install/convert2innodb.php` に `convert2innodb` クラスを置き、`convert2utf8mb4.php` と同じ作りにする。本体の表のうち MyISAM のものを一覧にする処理、InnoDB が使えるかの判定、1 つの表を変換して読み直す処理を持つ。`install/functions.php` に `convert2innodb()` を足し、表ごとに変換して秒数をログに残す。失敗したら、その時点の結果（失敗した表・エラー・済んだ表・残りの表）を返す。`instprocessor.php` の `is_upgradeable` の分岐で、時差の直しのあと・マイグレーションの前に呼び、失敗したらマイグレーションの失敗と同じ形で画面に出して止める。

M3 でオプションの画面に、変換する表の数・表ごとの大きさ（`DATA_LENGTH + INDEX_LENGTH`）・時間の目安の知らせを出す（Q2 で決めた形）。状態確認に「InnoDB が使えるか」の点検を足し、使えなければ `$errors` を増やして止める。

M4 で文書を直す。`migrations.md` に、1.4 からアップデーターがマイグレーションの前に本体の表を InnoDB にそろえること、マイグレーションは DML をトランザクションでまとめてよいこと（DDL は暗黙のコミットで戻せない）、変換で止まったときの直し方を書き、「ただし MyISAM の表の変更は、途中で戻せない」を消す。`deprecations.md` の「1.4 で消した・変えたもの」に MyISAM の節を足す。`README.md` の動作要件に「表は InnoDB（アップデーターが変換する）」を足す。

M5 で Docker で確かめる。

## Concrete Steps

1. M1
   - 編集: `install/sqlParser.class.php`（`$tableOption`）、`manager/includes/migrator.class.inc.php`（`ensureTable()`）
   - 実行: 新規インストールのあと `SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE()`
   - 期待: 全部の表が `InnoDB`
2. M2
   - 編集: `install/convert2innodb.php`（新規）、`install/functions.php`、`install/instprocessor.php`、`install/langs/*.inc.php`
   - 実行: MyISAM にした古いサイトでアップデーターを通す。インストールのログ（`temp/logs/install/YYYY/MM/`）を読む
   - 期待: 本体の表が全部 InnoDB。表ごとの秒数と合計がログに残る。もう一度アップデーターを通すと変換は 0 件
3. M2（失敗）
   - 実行: 1 つの表だけ変換できない状態を作る（例: `innodb_page_size` に収まらない行を持つ試しの列を一時的に足す、または DB ユーザーから ALTER の権限を外す）
   - 期待: アップデーターが変換の段で止まり、マイグレーションは流れない。画面に表・エラー・残りの表・直し方が出る。直してやり直すと残りだけ変換して最後まで進む
4. M3
   - 編集: `install/actions/options.php`、`install/actions/summary.php`、`install/langs/*.inc.php`
   - 期待: MyISAM の表があるときだけ知らせが出る。InnoDB を外した DB（`--skip-innodb` は MySQL 5.7 で使えないので、`sql_mode` と `ENGINES` の判定を関数単体で確かめる）では状態確認が止まる
5. M4
   - 編集: `assets/docs/migrations.md`、`assets/docs/deprecations.md`、`README.md`
   - 実行: `/doc-audit`
6. M5（下の Validation）

## Validation and Acceptance

`adaptive-validation-runner` スキルに従い、`EVO_VALIDATE_NAME=evo-2020` で、ほかの作業と重ならない IP と mailpit のポートを使う。DB は `EVO_DB_IMAGE` で `mariadb:11` と `mysql:5.7` の両方、PHP は 8.4 と 7.4。

- 古いサイト: `upgrade-fixture.js`（#2036）で 1.0.x のフィクスチャを流し、本体の表を `ALTER TABLE … ENGINE=MyISAM` にし、`value_ft_idx`（FULLTEXT）を足した状態から上げる。
- 受け入れの条件:
  - 本体の表が全部 InnoDB になる（`INFORMATION_SCHEMA.TABLES.ENGINE`）
  - 表ごとの行数と、`site_content`・`site_tmplvar_contentvalues` の中身のチェックサム（`CHECKSUM TABLE` ではなく、列を連結した `MD5` の集計。エンジンで値が変わらない形）が、変換の前後で同じ
  - 索引の一覧（`INFORMATION_SCHEMA.STATISTICS` の表・索引・列・種類）が変換の前後で同じ。FULLTEXT も残る
  - 2 回目のアップデーターでは変換が 0 件
  - 新規インストールで全部の表が InnoDB
  - 失敗の再現（Concrete Steps の 3）で止まり、直したあとに続きから進む
  - smoke（管理画面のログイン・文書の保存・公開側の表示）が通る

## Idempotence and Recovery

変換は、その時点で MyISAM の本体の表だけを対象にするので、何度流しても同じ結果になる。ALTER は表を写してから入れ替えるので、途中で止まっても、その表は元のまま残る。止まったときは、原因（空き容量・権限・行の大きさなど）を直してアップデーターをやり直す。新規インストールの変更は、既存のサイトの表に触らない。

## Artifacts and Notes

- ブランチ（実装の指示のあと）: `gh issue develop 2020` で Issue に紐づけて作る
- 想定のコミット:
  - `feat(install): 新規インストールの表を InnoDB で作る`（M1）
  - `feat(install): アップデーターで本体の MyISAM の表を InnoDB に変換する`（M2・M3）
  - `docs: InnoDB への統一とトランザクションの扱いを書く`（M4）
- 1.3 系（`release/1.3.x`）には持っていかない。

## Interfaces and Dependencies

- `convert2innodb`（`install/convert2innodb.php`。インストーラだけで使う）
  - `isAvailable(): bool` — InnoDB が使えるか
  - `getTablesToConvert(string $prefix): array` — 本体の表のうち MyISAM のもの。`[['name' => 接頭辞つきの表名, 'bytes' => DATA_LENGTH + INDEX_LENGTH], ...]`。対象の一覧は `convert2utf8mb4::getTargetTables()`
  - `convertTable(string $table): array` — `['ok' => bool, 'seconds' => float, 'error' => string]`。ALTER のあとにエンジンを読み直して判定する
- `convert2innodb(): array`（`install/functions.php`）— `['converted' => [...], 'failed' => 表名|null, 'error' => string, 'remaining' => [...]]`
- 依存: #2036（フィクスチャ。マージ済み）。#2037 と `migration_helper.class.inc.php` が重ならないよう、そのファイルは変えない。
