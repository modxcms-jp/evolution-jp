# ExecPlan: DB の表を InnoDB にそろえ、MyISAM の考慮をやめる

## Purpose / Big Picture

本体の表のエンジンを InnoDB にそろえる（#2020。1.4 で進め、1.3 系には入れない）。新規インストールは必ず InnoDB で表を作り、MyISAM の表が残っている古いサイトは、アップデーターが InnoDB に変換する。変換が済んだサイトでは、マイグレーションがトランザクションを使える前提になり、「MyISAM の表の変更は途中で戻せない」ことを考えた書き方（#1852 の進み具合の印など）を、これからのマイグレーションで続けなくてよくなる。

変換は状態確認と実行のあいだの専用の段で 1 表ずつ進め、プログレスバーで進み具合を見せる。時間がかかっても止まっていないことが分かり、ブラウザを閉じても開き直せば残りの表から続く。

変換に失敗したときは、MyISAM のまま黙って続けない。アップデーターを止め、どの表で何が起きたかと直し方を示す。直してアップデーターをやり直すと、残りの表から続きを変換する。

用語:

- エンジン: MySQL・MariaDB が表のデータを持つ方式。MyISAM はトランザクションが無く、InnoDB はある。`INFORMATION_SCHEMA.TABLES.ENGINE` で表ごとに分かる。
- 本体の表: `EvoMigrator::coreTables()`（`convert2utf8mb4::getTargetTables()` はこれを返す）に並ぶ、接頭辞つきの表（`site_content`・`migrations` など 36 個）。拡張が自分で作った表は含まない。
- アップデーター: `install/` の画面で、既存のサイトを上げる経路（`sessionv('is_upgradeable')` が真）。流れは「モード → オプション → 状態確認（summary） → 実行（`install/instprocessor.php`）」。この計画で、状態確認と実行のあいだに変換の段（`action=convert`）を足す。

## Progress

- [x] (2026-12-02) ExecPlan を作る（このファイル）
- [x] (2026-12-06) M1: 新規インストールと記録の表を InnoDB で作る
- [x] (2026-12-06) M2: 変換の処理と JSON の入口（1 表ずつの変換・進みの読み取り）を足す。失敗したら止め、原因ごとの直し方を返す（PR #2092）
- [x] (2026-12-06) M3: 状態確認と実行のあいだに変換の画面（プログレスバー）を足す。実行（instprocessor）は MyISAM の本体の表が残っていたらマイグレーションの前で止める
- [x] (2026-12-06) M4: オプションの画面に変換する表と大きさ・時間の目安を出す。InnoDB が使えない DB では状態確認で止める
- [x] (2026-12-06) M5: 文書（`migrations.md`・`deprecations.md`・`README.md`）
- [x] (2026-12-06) M6: Docker（MariaDB 11・MySQL 5.7 × PHP 8.4・7.4）で、MyISAM の古いサイトを上げて確かめる
- [x] (2026-12-07) 完了処理: archive へ移した

## Surprises & Discoveries

- 2026-12-02: 表の定義は `install/sql/create_tables.sql` の各 `CREATE TABLE` の末尾の `{TABLE_OPTION}` を、`install/sqlParser.class.php` の `intoDB()` が `CHARSET=… COLLATE …` に置き換えている。ここに `ENGINE=InnoDB` を足せば、全部の表に 1 か所で効く。
- 2026-12-02: アップデーターでは、マイグレーションが `create_tables.sql` と utf8mb4 への変換より前に流れる（`install/instprocessor.php` の `is_upgradeable` の分岐）。utf8mb4 への変換と同じ場所（マイグレーションのあと）で InnoDB に変換すると、1.4 で足すマイグレーションは、最初の更新のときに MyISAM の上で流れる。MyISAM ではトランザクションの開始も巻き戻しもエラーにならず、何も戻らないので、「変換のあとはトランザクションを使ってよい」が成り立たない。
- 2026-12-02: `EvoMigrationHelper` に、表のエンジンと行の形式を読む `tableInfo()`（protected）と、索引の長さの上限をエンジンごとに見る `fullIndexFits()` がある。baseline は `alias` の索引を全体で作れるかを、この判定で決めている。先に InnoDB（`ROW_FORMAT=DYNAMIC`）にしておけば、baseline は上限 3072 バイトの側で判定する。
- 2026-12-02: `site_tmplvar_contentvalues.value_ft_idx`・`site_content.content_ft_idx` の FULLTEXT 索引が古いサイトに残っていることがある（baseline は `content_ft_idx` を消し、`value_ft_idx` は消さない）。InnoDB の FULLTEXT は MySQL 5.6・MariaDB 10.0.5 から使え、動作要件（MySQL 5.7 以上）の範囲では、FULLTEXT を持ったまま変換できる。
- 2026-12-02: アップデーターは更新の前に DB のスナップショットを自動では取らない（状態確認は置き場所の有無と書き込みを見るだけ）。`ALTER TABLE … ENGINE=InnoDB` は新しい表へ写してから入れ替えるので、1 つの表の変換が失敗しても、その表は元の MyISAM のまま残る。
- 2026-12-02: 実行の画面（`install/actions/install.php`）は、`instprocessor.php` の出力を `ob_start()` でためてから、`install/index.php` がさらにためて `tpl/template.tpl` に埋め込んで返す。出力を流しながら進める形にするには、この 2 重のバッファを崩す必要がある。インストーラには、`guardInstallerRequest()` を通る JSON の入口の前例がある（`install/connection.databasetest.php`）。
- 2026-12-02: 管理画面の部品の一覧（`assets/docs/manager-components.md`）はインストーラを対象にしておらず、プログレスの部品も無い。インストーラは独自の `install/tpl/*.tpl` と `install/style.css` で画面を作っている。
- 2026-12-02: `sql_mode` に `NO_ENGINE_SUBSTITUTION` が無いサーバーでは、使えないエンジンを指定しても警告だけで元のエンジンのまま進む。ALTER の成否だけでは変換できたか分からない。
- 2026-12-06（着手前の下調べ。読み取りのみ）:
  - `install/index.php:55` の `action` の許可リスト（`request_choicevar('action', ['mode', 'connection', 'options', 'summary', 'install'], 'mode')`）に `convert` が無い。足さないと、変換の段が `mode` に落ちて開けない。
  - インストールのログの関数 `install_log_path()`・`install_rotate_log_if_needed()`・`log_install_event()` は `install/instprocessor.php` の中（4・53・77 行）で定義されている。`install/convert.innodb.php`（JSON の入口）はこのファイルを読まないので使えない。`install/functions.php` へ移す必要がある。
  - JSON の入口の認証の失敗は HTML で返る。`guardInstallerRequest()` → 未ログインは `renderUpgradeAuthRequired()`（200 の HTML）、権限なしは `renderUpgradePermissionRequired()`（403 の HTML）。ブラウザ側が `response.json()` で読むと例外になるだけで、原因が分からない。
  - #2037 は 2026-12-02 に閉じた（PR #2040・#2045）。`migration_helper.class.inc.php` は今は誰も直していない。変換の処理をインストーラ側に置くので、触らない方針は変わらない。
  - `convert2utf8mb4::getTablesToConvert()` は `TABLE_NAME LIKE 'prefix%'`（`_` が未エスケープで任意の 1 文字に当たる）で取り、`str_replace` で接頭辞を外して `getTargetTables()` と照らして本体の表かを決めている。同じ「本体の表か」の判定を InnoDB の側にも別に作ると 2 つになる。
  - `php evo.php migrate`（`manager/includes/cli/commands/migrate.php`）は `requiresInstaller()` の確かめだけで、表のエンジンを見ない。MyISAM の本体の表が残るサイトでも、そのままマイグレーションが流れる。

- 2026-12-06（M6 の検証で分かったこと。資材は検証用の作業ディレクトリに残した）:
  - crashed の表の `INFORMATION_SCHEMA.TABLES.ENGINE` の出方は、壊れ方で違う。エラー 130（`.MYI` のヘッダーが壊れた「Incorrect file format」）は MySQL 5.7 で ENGINE が NULL になる。144 型（壊れた印が付いた表）は MyISAM のまま残る。そのため、取り出しは `ENGINE IS NULL OR ENGINE <> 'InnoDB'` とし、`classifyError()` は 130 を含む壊れ方の番号を crashed にする。
  - MySQL 5.7 の既定では、`performance_schema` の段階の記録（`stage/sql/copy to tmp table`・`events_stages_current`）が有効でなく、表の中の進みは出ず、理由の 1 行が出る。読める権限と有効な設定があれば出る。
  - MariaDB の表の中の進みは、段階が変わると 0% に戻ることがある。

## Decision Log

- 2026-12-02 / Claude: 変換はアップデーターで、マイグレーションの前に行う（utf8mb4 への変換はマイグレーションのあとのまま）。理由: 1.4 以降のマイグレーションが、どの版から上げても InnoDB の上で流れるようにするため。baseline の索引の判定も InnoDB の側にそろう。代替案: utf8mb4 への変換の隣（マイグレーションのあと）。古い形の表に触る回数は 1 回減るが、上の理由で採らない。
- 2026-12-02 / Claude: マイグレーションのファイルにはしない。理由: `php evo.php migrate` は baseline が記録済みのサイト向けで、版を上げるときは必ずアップデーターを通す決まり（`migrations.md`）。マイグレーションの中で変換すると、それより前に並ぶマイグレーションは MyISAM の上で流れる。
- 2026-12-02 / Claude: 変換は選べるオプションにしない（utf8mb4 への変換と違い、チェックボックスを付けない）。理由: MyISAM の考慮をやめるので、変換しないまま 1.4 を使う道を残さない。オプションの画面には、変換する表と大きさを知らせとして出す。
- 2026-12-02 / Claude: 変換の文は `ALTER TABLE <表> ENGINE=InnoDB ROW_FORMAT=DYNAMIC`。理由: MyISAM で作れていた長い索引（`alias` 245 文字 × 4 バイト = 980 バイト）は、InnoDB の COMPACT（上限 767 バイト）では作れず、変換が止まる。DYNAMIC なら上限は 3072 バイト。ALTER のあとに `INFORMATION_SCHEMA.TABLES.ENGINE` を読み直し、InnoDB になっていなければ失敗とする（`NO_ENGINE_SUBSTITUTION` が無いサーバーで黙って残るのを防ぐ）。
- 2026-12-02 / Claude: 対象の表は `convert2utf8mb4::getTargetTables()` を正本として使う（正本の置き場所は 2026-12-06 の決定で `EvoMigrator::coreTables()` に移る）（同じ一覧を写さない）。拡張の表は変換しない（下の「ユーザーの決定」）。
- 2026-12-06 / Claude: 対象の表の取り出しは、`LIKE 'prefix%'` と `str_replace` で本体の表を判定せず、`getTargetTables()` の各名前に接頭辞を付けた完全一致（`TABLE_NAME IN ('prefix' . 名前 …)`、値は `db()->escape()`）で取る。`convert2innodb::getTablesToConvert()` はこの形で書く。`convert2utf8mb4::getTablesToConvert()` も、結果の表の集合が変わらない（`_` が任意の 1 文字に当たるのをやめるだけ）ので、M2 で同じ形にそろえる。「本体の表か」の判定を `getTargetTables()` だけに寄せるため。
- 2026-12-02 / Claude: 失敗したら、その場でアップデーターを止める（マイグレーションに進まない。どの段で止めるかは、下のプログレスバーの判断を参照）。画面には、失敗した表・DB のエラー・変換済みの表・残りの表と、原因ごとの直し方（空き容量・権限・行の大きさ。`migrations.md` の「止まったとき」へ足す節と同じ中身）を出し、インストールのログにも残す。直してアップデーターをやり直すと、MyISAM のまま残っている表だけを変換する。表を飛ばして続ける道は作らない。
- 2026-12-02 / Claude: 新規インストールは `sqlParser` の `$tableOption` に `ENGINE=InnoDB` を足して、全部の表に効かせる（`create_tables.sql` の 35 か所に書かない）。マイグレーションの記録の表（`EvoMigrator::ensureTable()`）にも `ENGINE=InnoDB` を付ける。
- 2026-12-02 / Claude: プログレスバーは「1 表ずつ非同期に呼んで、ブラウザから進める」形にする。「出力を流しながら進める」形は採らない。比べた点:
  - ブラウザを閉じたとき: 非同期の形は、どの表も 1 本の ALTER で閉じているので、開き直すと MyISAM のまま残る表から続く（「直してやり直すと残りの表だけを変換」と同じ動き）。流す形は 1 回のリクエストの中で全部を回すので、閉じたあとの進みを画面で追えない（処理は `ignore_user_abort(true)` で続くが、開き直した画面からは見えない）。
  - 共有サーバーの時間切れ: 非同期の形は、1 回のリクエストが 1 表で済む。流す形は全部の表の合計の時間を 1 回のリクエストで持ちこたえる必要がある。また、プロキシ・FastCGI・gzip が出力をためると、流れずに最後にまとめて届く（共有サーバーでは自分で外せないことが多い）。
  - 表の中の進み: 流す形では、ALTER の実行中は PHP がその問い合わせで止まっているので、同じリクエストから進みを読めない。非同期の形なら、変換のリクエストとは別に、進みを読むリクエストを送れる。
  - 作りの影響: 流す形は、実行の画面の 2 重のバッファ（`install/actions/install.php`・`install/index.php`）を崩す必要がある。非同期の形は、`install/connection.databasetest.php` と同じ作りの入口を 1 つ足すだけで済む。
- 2026-12-02 / Claude: 変換は、状態確認（summary）と実行（install）のあいだに足す専用の段で行う。MyISAM の本体の表が無ければ、この段は飛ばす。全部の表が済んだら、実行の段へ自動で進む。実行の段（`instprocessor.php`）では変換せず、マイグレーションの前に「MyISAM の本体の表が残っていないか」だけを確かめ、残っていたら止める（変換の段を通らずに実行へ来ても、MyISAM のまま進まない）。
- 2026-12-02 / Claude: 変換の入口は `install/convert.innodb.php`（JSON を返す。`guardInstallerRequest()` を通す）。
  - `op=convert`（POST）: 指定した 1 つの表を変換し、秒数をインストールのログに残す。
    - ALTER の前に `session_write_close()` でセッションを放す。放さないと、同じセッションの進みの読み取りが、変換が終わるまで待たされる。
    - `GET_LOCK()` で変換を 1 本に限る。取れなければ `busy` を返す（ほかのタブや、時間切れのあとのやり直しで ALTER を重ねない）。
  - `op=status`（GET）: 残りの表の一覧と大きさ、変換中の表と、その表の中の進みを返す。
  - ブラウザの側: `convert` の応答が時間切れ（プロキシの 504 など）で返らなかったら、`status` を読み続ける。その表が InnoDB になったら次の表へ進む。
- 2026-12-02 / Claude: 進みの割合は、変換の段を開いたときの MyISAM の本体の表の大きさ（`DATA_LENGTH + INDEX_LENGTH`）の合計に対する、済んだ表の大きさの割合にする。済んだ表と残りの表を一覧で出す。
- 2026-12-02 / Claude: 表の中の進みは、読める DB でだけ足す。
  - MariaDB: `INFORMATION_SCHEMA.PROCESSLIST` の `PROGRESS`。
  - MySQL: `performance_schema.events_stages_current` の `WORK_COMPLETED` / `WORK_ESTIMATED`（`stage/innodb/alter%`・`stage/sql/copy to tmp table`）。
  - 読めないとき（MySQL で `performance_schema` が無効、段階の記録が有効でない、読む権限が無い）は、表ごとの進みだけを出し、表の中の進みが出ない理由を 1 行で出す（例: 「この DB では表の中の進みを読めないため、表ごとの進みだけを表示します（performance_schema の段階の記録が無効）」）。サーバーの設定（`setup_consumers` など）は変えない。
- 2026-12-02 / Claude: 画面はインストーラの作り（`install/tpl/*.tpl`・`install/style.css`・素の JS。jQuery は使わない）に合わせる。
  - バーには HTML の `<progress>` を使い、割合の数字と、今の表の名前を文字でも出す。
  - 管理画面の部品の一覧（`manager-components.md`）はインストーラを対象にしていないので、部品は足さない。インストーラの中で 1 か所だけ使う。
- 2026-12-02 / Claude: 変換の段で失敗したら、その表で止める。失敗した表・DB のエラー・原因ごとの直し方を出し、実行の段へは進まない（次の表にも進まない）。「やり直す」のボタンは、変換の段を開き直すだけ（MyISAM のまま残っている表から続く）。
- 2026-12-06 / Claude: CLI の `php evo.php migrate` にも、アップデーターと同じ「MyISAM の本体の表が残っていないか」の確かめを入れる。残っていたらマイグレーションの前に止め、アップデーター（`install/`）で変換する案内を出す。確かめの関数は 1 つにして、アップデーター（`instprocessor.php`）と CLI で同じものを使う（置き場所は下の 2026-12-06 の決定のとおり `EvoMigrator`）。理由: MyISAM のまま CLI からマイグレーションが流れると、「変換のあとはトランザクションを使ってよい」が成り立たない。「CLI は足さない」（下の「ユーザーの決定」）は、変換を CLI で行う道を作らないという意味で、変換を促して止める確かめとはぶつからない。
- 2026-12-06 / Claude: 本体の表の一覧と `hasMyisamCoreTables(string $prefix)` は `manager/includes/migrator.class.inc.php` の `EvoMigrator` に置く（`EvoMigrator::coreTables()`・`EvoMigrator::hasMyisamCoreTables()`。静的）。`convert2utf8mb4::getTargetTables()` は `EvoMigrator::coreTables()` を返すだけにして、正本を 1 つに保つ。理由: `install/` は管理画面から消せる（`manager/processors/remove_installer.processor.php`）。一覧が `install/` にあると、インストーラを消したサイトの `php evo.php migrate` で確かめが動かない。CLI・アップデーターの両方が `manager/includes/` の同じ関数を呼ぶ。
- 2026-12-06 / Claude: 新規インストールの表も `ROW_FORMAT=DYNAMIC` で作る（`sqlParser` の `$tableOption` と `EvoMigrator::ensureTable()`）。理由: 変換の文（`ENGINE=InnoDB ROW_FORMAT=DYNAMIC`）と行の形式をそろえる。`innodb_default_row_format=compact` のサーバーでは、`alias` の索引（980 バイト）が COMPACT の上限 767 バイトを超えて、新規インストールが止まる。
- 2026-12-06 / Claude（M2 の実装で計画と違えた 2 点）:
  - 本体の表の一覧は、M1 では動かしておらず、M2 で `convert2utf8mb4::getTargetTables()` から `EvoMigrator::coreTables()` へ移した。InnoDB でない本体の表の取り出しは `EvoMigrator::nonInnodbCoreTables()` 1 つにして、`hasMyisamCoreTables()` と `convert2innodb::getTablesToConvert()` が呼ぶ。`IN (…)` の列は `EvoMigrator::coreTableNamesIn()` で組み立て、utf8mb4 の側と共有する。
  - `convertTable()`・`tableProgress()` は `EvoMigrator` でなく、インストーラだけで使う `convert2innodb` に置いた（Plan of Work のとおり）。
- 2026-12-06 / Claude: 開けない（crashed など）MyISAM の表は、`INFORMATION_SCHEMA.TABLES.ENGINE` が NULL になる。`ENGINE IS NULL OR ENGINE <> 'InnoDB'` で変換の対象に含め、ALTER が 145・1194・1195・126 で失敗したら原因を `crashed`（REPAIR TABLE の案内）にする。MySQL 5.7 での出方は M6 で確かめる。
- 2026-12-06 / Claude: MySQL の表の中の進みは、MyISAM から InnoDB への変換で出る `stage/sql/copy to tmp table` を読む。`setup_instruments`・`setup_consumers` を読めないときは、権限の理由を返す。`findRunning()` は PROCESSLIST を `DB` で絞り、同じサーバーの別の DB の ALTER を拾わない。
- 2026-12-06 / Claude（M3 の実装で計画と違えた点）:
  - 実行の段（`instprocessor.php`）で MyISAM の本体の表が残っていたときは、マイグレーション失敗と同じ形ではなく、`$install_aborted = true` の「中断」で止める。理由: 実行の段の失敗ではセッションが消えて変換の段へ戻れず、「最初からやり直す」のリンクが使えるため。確かめは、時差の直し（`applyChoice()`）より前に置く（何も変更せずに止めるため）。
  - 変換の段の CSS は、tpl の `<style>` でなく `install/style.css` に置く（`.buttonlinks a[hidden]` は汎用の規則）。
  - 未ログインの見分けは、`upgrade_auth.tpl` の `data-installer-auth` 属性で行う。200 で JSON でない応答に目印が無ければ想定外の応答として数え、10 回続いたら止める。
- 2026-12-02 / Claude: InnoDB が使えない DB（`INFORMATION_SCHEMA.ENGINES` で InnoDB の `SUPPORT` が `YES`・`DEFAULT` でない）は、状態確認で止める（新規インストールもアップデートも）。

2026-12-02 ユーザーの決定:

- 拡張が作った MyISAM の表（接頭辞つきだが本体の一覧に無い表）は変換しない。変換するのは本体の表だけ。拡張の表を手で変換する SQL（`ALTER TABLE <表> ENGINE=InnoDB ROW_FORMAT=DYNAMIC;`）を `migrations.md` に載せる。採らなかった案: 接頭辞つきの表を全部変換する（MyISAM でしか作れない形の表で止まるおそれ）／オプションの画面で選ばせる。
- 大きな表で時間がかかることへの備えとして、オプションの画面に、表ごとの大きさと合計、かかる時間の目安（例: 「数 GB の表では数分〜数十分かかる」）を出す。処理は `ignore_user_abort(true)`・`set_time_limit(0)` の下で最後まで進める。CLI は足さない。採らなかった案: 事前に変換する CLI／ある大きさを超えたら CLI での変換を求める。
- （追加の要望）変換に時間がかかっても不安にならないよう、変換の進み具合をプログレスバーで出す。作りは下の Claude の判断のとおり。
- 変換に失敗したサイトへの案内は、画面とインストールのログに、原因ごとの直し方（空き容量・権限・行の大きさ）を出す。`migrations.md` の「止まったとき」に節を足す。手で変換する SQL は画面に出さない。

## Outcomes & Retrospective

- M1〜M6 を実装し、検証した（2026-12-06）。MariaDB 11.8・MySQL 5.7.44 × PHP 8.4・7.4 の 4 つの組み合わせで、1.3 系の MyISAM のサイトと、1.0.20J のフィクスチャのサイトから上げ、Validation and Acceptance の条件は全部通った。本体の表は全部 InnoDB になり、行数・中身のチェックサム・索引の一覧は変換の前後で同じ。
- 確認できなかったこと:
  - MariaDB での crashed の表（MySQL 5.7 で 130 型と 144 型を確かめた。MariaDB は壊し方によらず ENGINE が MyISAM のまま出ることを、M2 の確認で見ただけ）。
  - 行や索引の大きさ（row_size）の実際の失敗。errno と原因の対応は単体で確かめたのみ。
  - InnoDB が使えない DB。MariaDB 11・MySQL 5.7 とも InnoDB を外すと起動しないため、判定の関数を単体で確かめたのみ。
  - 数十分かかる実運用の時間（数 GB の表）。検証した最大は約 1GB。

## Context and Orientation

関わるファイル:

- `install/sql/create_tables.sql`: 本体の表の定義。末尾の `{TABLE_OPTION}` を `install/sqlParser.class.php` の `intoDB()` が置き換える。
- `install/instprocessor.php`: アップデーターの実行。`is_upgradeable` の分岐で、時差の直し → `EvoMigrator::run(false)` → `create_tables.sql` → イベント名の同期 → `convert2utf8mb4()` の順。マイグレーションが失敗したときの止め方（画面に出して `return`）が、この中にある。
- `install/index.php`・`install/actions/*.php`・`install/tpl/*.tpl`・`install/style.css`: インストーラの段（`action=mode` など）と画面。`index.php` は `actions/<action>.php` があればその段として読み込む。実行の段（`actions/install.php`）は出力をためてから返す。
- `install/index.php`: `action` の許可リスト（55 行）。`convert` を足す。
- `install/connection.databasetest.php`: `guardInstallerRequest()` を通す JSON の入口の前例。変換の入口 `install/convert.innodb.php` を同じ作りにする。
- `install/convert2utf8mb4.php`・`install/functions.php` の `convert2utf8mb4()`: utf8mb4 への変換。対象の表の一覧 `getTargetTables()` を持つ。
- `install/actions/options.php`・`install/actions/summary.php`: オプションの画面と状態確認。utf8mb4 への変換の知らせと、時差の直し方の選択が、ここにある。
- `install/langs/english.inc.php`・`install/langs/japanese-utf8.inc.php`: インストーラの文言。
- `manager/includes/migrator.class.inc.php`: `EvoMigrator::ensureTable()` が記録の表を作る。
- `manager/includes/migration_helper.class.inc.php`: `tableInfo()`・`fullIndexFits()`・`useDynamicRowFormat()`。#2037 は閉じた（2026-12-02）。変換の処理はインストーラ側に置くので、このファイルは触らない。
- `assets/docs/migrations.md`: マイグレーションの書き方と、止まったときの案内。
- `assets/docs/deprecations.md`: 「1.4 で消した・変えたもの」の節。
- `README.md`: 動作要件（「MySQL 互換データベース (MySQL 5.7 以上 / MariaDB など)」）。

DocumentParser の `executeParser()` / `prepareResponse()` / `parseDocumentSource()` / `postProcess()` には影響しない（インストーラだけの変更）。キャッシュにも影響しない。

## Plan of Work

M1 で新規インストールの表を InnoDB にする。`sqlParser::intoDB()` の `$tableOption` を `ENGINE=InnoDB ROW_FORMAT=DYNAMIC CHARSET=%s COLLATE %s` にし、`EvoMigrator::ensureTable()` の `CREATE TABLE` にも `ENGINE=InnoDB ROW_FORMAT=DYNAMIC` を足す。

M2 で変換の処理と入口を足す。新しいファイル `install/convert2innodb.php` に `convert2innodb` クラスを置き、`convert2utf8mb4.php` と同じ作りにする。本体の表のうち MyISAM のものを大きさつきで一覧にする処理、InnoDB が使えるかの判定、1 つの表を変換して読み直す処理、変換中の表の中の進みを読む処理（読めないときは理由を返す）、失敗の DB のエラーから原因（空き容量・権限・行の大きさ・そのほか）を見分けて直し方の文言のキーを返す処理を持つ。JSON の入口 `install/convert.innodb.php` を足し、`op=convert`（POST・1 表）と `op=status`（GET）を受ける。変換の秒数と失敗はインストールのログに残す。ログの関数（`log_install_event()`・`install_log_path()`・`install_rotate_log_if_needed()`）は `instprocessor.php` の中にあり JSON の入口から使えないので、`install/functions.php` へ移す。対象の表の取り出しは `getTargetTables()` の完全一致にそろえ、`convert2utf8mb4::getTablesToConvert()` も同じ形にする（結果は変わらない）。

M3 で変換の段を足す。`install/actions/convert.php` と `install/tpl/convert.tpl` を足し、`<progress>` のバー・割合・今の表・済んだ表と残りの表・表の中の進み（または出ない理由）を出す。素の JS で、表を 1 つずつ `op=convert` に送り、変換中は `op=status` を一定の間隔で読む。`convert` が時間切れで返らないときは `status` を読み続け、表が InnoDB になったら次へ進む。`install/index.php` の `action` の許可リストに `convert` を足す（足さないと変換の段が開けない）。ブラウザ側は、入口の認証の失敗が HTML で返る（未ログインは 200 の HTML、権限なしは 403）ので、`Content-Type` が JSON でない応答と 403 を見分けて止め、ログインし直す案内を出す。全部済んだら実行の段（`action=install`）へ自動で進む。失敗したら、その表・エラー・原因ごとの直し方を出して止める。状態確認（`install/actions/summary.php`）の「次へ」は、MyISAM の本体の表が残っていれば変換の段へ、無ければ実行の段へ送る。`instprocessor.php` の `is_upgradeable` の分岐では、時差の直しのあと・マイグレーションの前に、MyISAM の本体の表が残っていないかを確かめ、残っていればマイグレーションの失敗と同じ形で画面に出して止める（変換はしない）。同じ確かめを `php evo.php migrate`（`manager/includes/cli/commands/migrate.php`）にも入れ、MyISAM の本体の表が残っていたらマイグレーションの前に止めて、アップデーターで変換する案内を出す。

M4 でオプションの画面に、変換する表の数・表ごとの大きさ（`DATA_LENGTH + INDEX_LENGTH`）と合計・かかる時間の目安の知らせを出す（選ぶ欄は付けない。CLI は足さない）。状態確認に「InnoDB が使えるか」の点検を足し、使えなければ `$errors` を増やして止める。

M5 で文書を直す。`migrations.md` に、1.4 からアップデーターがマイグレーションの前に本体の表を InnoDB にそろえること（変換の段とプログレスバー、表の中の進みが出る DB と出ない DB）、マイグレーションは DML をトランザクションでまとめてよいこと（DDL は暗黙のコミットで戻せない）を書く。「止まったとき」に変換で止まったときの節（原因ごとの直し方: 空き容量・権限・行の大きさ）を足し、拡張の表を手で変換する SQL を載せ、「ただし MyISAM の表の変更は、途中で戻せない」を消す。`deprecations.md` の「1.4 で消した・変えたもの」に MyISAM の節を足す。`README.md` の動作要件に「表は InnoDB（アップデーターが変換する）」を足す。

M6 で Docker で確かめる。

## Concrete Steps

1. M1
   - 編集: `install/sqlParser.class.php`（`$tableOption`）、`manager/includes/migrator.class.inc.php`（`ensureTable()`）
   - 実行: 新規インストールのあと `SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE()`
   - 期待: 全部の表が `InnoDB`
2. M2
   - 編集: `install/convert2innodb.php`（新規）、`install/convert.innodb.php`（新規）、`install/functions.php`・`install/instprocessor.php`（ログの関数を移す）、`manager/includes/migrator.class.inc.php`（`coreTables()`・`hasMyisamCoreTables()` を足す）、`install/convert2utf8mb4.php`（`getTargetTables()` を `EvoMigrator::coreTables()` を返すだけにし、表の取り出しを完全一致にそろえる）、`install/langs/*.inc.php`
   - 実行: ログインした状態で `curl` から `op=status` と `op=convert` を呼ぶ。変換中に別の端末から `op=status` を呼ぶ。同時に 2 本の `op=convert` を送る
   - 期待: ログの関数を移したあとも、インストールのログが従来どおり出る。utf8mb4 の対象の表が変わらない。`install/` を消したサイトでも `EvoMigrator::hasMyisamCoreTables()` が動く。`status` が残りの表と大きさを返す。変換中の `status` は待たされずに返り、MariaDB では表の中の進みが増えていく。2 本目の `convert` は `busy`。ログインしていない要求は通らない
3. M3
   - 編集: `install/index.php`（`action` の許可リストに `convert`）、`install/actions/convert.php`（新規）、`install/tpl/convert.tpl`（新規）、`install/style.css`、`install/actions/summary.php`、`install/instprocessor.php`、`manager/includes/cli/commands/migrate.php`、`install/langs/*.inc.php`
   - 実行（CLI）: baseline 適用済み（1.3 相当。新規インストールしたサイトでよい）のサイトの本体の表を `ALTER TABLE … ENGINE=MyISAM` にして `php evo.php migrate` を流す（1.0.x のフィクスチャは `requiresInstaller()` が先に止めるので、この確かめに届かない）。`install/` を消したサイト（管理画面の「インストーラの削除」、または `install/` を退避）でも同じに流す
   - 実行: MyISAM にした古いサイトでアップデーターを通す（Playwright。変換を遅らせるため、`site_content` に行を増やしておく）。途中でタブを閉じ、開き直す。インストールのログ（`temp/logs/install/YYYY/MM/`）を読む
   - 期待: ログインが切れた状態や権限なしの状態では、変換の段が止まって案内が出る（JSON のエラーで固まらない）。`php evo.php migrate` は MyISAM の本体の表が残るサイトで（`install/` が無くても）止まり、変換の案内が出る。全部 InnoDB に戻すと流れる。バーが表の大きさの割合で進み、済んだ表と残りの表が出る。開き直すと残りの表から続く。本体の表が全部 InnoDB になってから実行の段へ進む。表ごとの秒数がログに残る。もう一度アップデーターを通すと変換の段は出ない
4. M3（失敗）
   - 実行: 1 つの表だけ変換できない状態を作る（例: DB ユーザーから ALTER の権限を外す、行の大きさの上限に当たる試しの列を一時的に足す）。変換の段を飛ばして `action=install` を直接開く
   - 期待: 変換の段がその表で止まり、表・エラー・原因ごとの直し方が出る（手で変換する SQL は出ない）。`action=install` を直接開いても、マイグレーションの前で止まる。直してやり直すと残りだけ変換して最後まで進む
5. M4
   - 編集: `install/actions/options.php`、`install/actions/summary.php`、`install/langs/*.inc.php`
   - 期待: MyISAM の表があるときだけ知らせが出る。InnoDB が使えない DB の判定は、MySQL 5.7 では InnoDB を外せないので、判定の関数を単体で確かめる
6. M5
   - 編集: `assets/docs/migrations.md`、`assets/docs/deprecations.md`、`README.md`
   - 実行: `/doc-audit`
7. M6（下の Validation）

## Validation and Acceptance

`adaptive-validation-runner` スキルに従い、`EVO_VALIDATE_NAME=evo-2020` で、ほかの作業と重ならない IP と mailpit のポートを使う。DB は `EVO_DB_IMAGE` で `mariadb:11` と `mysql:5.7` の両方、PHP は 8.4 と 7.4。

- 古いサイト: `upgrade-fixture.js`（#2036）で 1.0.x のフィクスチャを流し、変換の前に `INFORMATION_SCHEMA.TABLES` のエンジン・行の形式の一覧を記録してから、本体の表を `ALTER TABLE … ENGINE=MyISAM` にし、`value_ft_idx`（FULLTEXT）を足した状態から上げる。
- 受け入れの条件:
  - 本体の表が全部 InnoDB になる（`INFORMATION_SCHEMA.TABLES.ENGINE`）
  - 表ごとの行数と、`site_content`・`site_tmplvar_contentvalues` の中身のチェックサム（`CHECKSUM TABLE` ではなく、列を連結した `MD5` の集計。エンジンで値が変わらない形）が、変換の前後で同じ
  - 索引の一覧（`INFORMATION_SCHEMA.STATISTICS` の表・索引・列・種類）が変換の前後で同じ。FULLTEXT も残る
  - 2 回目のアップデーターでは変換の段が出ない
  - 新規インストールで全部の表が InnoDB
  - プログレスバーが表の大きさの割合で進み、済んだ表と残りの表が出る。MariaDB 11 では表の中の進みも出る。MySQL 5.7 では、表の中の進みが出るか、出ない理由の 1 行が出る（黙って消えない）
  - 変換の途中でタブを閉じて開き直すと、残りの表から続く。変換中に開き直したときは、ALTER を重ねずに、その表の進みを追う
  - 失敗の再現（Concrete Steps の 4）で止まり、画面とインストールのログに失敗した表・エラー・原因ごとの直し方が出る（手で変換する SQL は出ない）。直したあとに続きから進む。変換の段を飛ばしても、マイグレーションの前で止まる
  - オプションの画面に、表ごとの大きさと合計、時間の目安が出る（MyISAM の表が無いサイトでは出ない）
  - 接頭辞つきの拡張の表（試しに作った MyISAM の表）は MyISAM のまま残る
  - ブラウザのコンソールに JS のエラーが無い
  - smoke（管理画面のログイン・文書の保存・公開側の表示）が通る

検証の結果（2026-12-06。M6）: 上の受け入れの条件は、MariaDB 11.8・MySQL 5.7.44 × PHP 8.4・7.4 の全部で通った。表の中の進みは、MariaDB では出て、MySQL 5.7（既定の設定）では出ない理由の 1 行が出た。crashed の表は、130 型（MySQL 5.7 で ENGINE が NULL）と 144 型（MyISAM のまま）の両方で止まり、REPAIR TABLE の案内が出た（130 型は、この確認のあとで `classifyError()` に足した）。確認できなかったことは、Outcomes & Retrospective に書いた。

## Idempotence and Recovery

変換は、その時点で MyISAM の本体の表だけを対象にするので、何度流しても同じ結果になる。ALTER は表を写してから入れ替えるので、途中で止まっても、その表は元のまま残る。変換は `GET_LOCK()` で 1 本に限るので、タブを開き直したり、時間切れのあとにやり直したりしても、同じ表に ALTER を重ねない。止まったときは、原因（空き容量・権限・行の大きさなど）を直してアップデーターをやり直す。新規インストールの変更は、既存のサイトの表に触らない。

## Artifacts and Notes

- Issue: #2020
- PR: #2092（M2）
- ブランチ: `feat/2020-innodb-unification`（`gh issue develop` で Issue に紐づけ済み）
- 想定のコミット:
  - `feat(install): 新規インストールの表を InnoDB で作る`（M1）
  - `feat(install): 本体の MyISAM の表を 1 つずつ InnoDB に変換する入口を足す`（M2）
  - `feat(install): アップデーターに InnoDB への変換の段とプログレスバーを足す`（M3・M4）
  - `docs: InnoDB への統一とトランザクションの扱いを書く`（M5）
- 1.3 系（`release/1.3.x`）には持っていかない。

## Interfaces and Dependencies

- `convert2innodb`（`install/convert2innodb.php`。インストーラだけで使う）
  - `isAvailable(): bool` — InnoDB が使えるか
  - `getTablesToConvert(string $prefix): array|null` — 本体の表のうち InnoDB でないもの。`[['name' => 接頭辞つきの表名, 'bytes' => DATA_LENGTH + INDEX_LENGTH], ...]`。`EvoMigrator::nonInnodbCoreTables()` を呼ぶ
  - `isCoreTable(string $prefix, string $table): bool` — 接頭辞つきの本体の表の名前か（変換済みも含む）
  - `convertTable(string $table): array` — `['ok' => bool, 'seconds' => float, 'error' => string, 'cause' => 'disk'|'privilege'|'row_size'|'crashed'|'other']`。ALTER のあとにエンジンを読み直して判定する
  - `classifyError(int $errno, string $message): string` — 失敗の原因を見分ける
  - `findRunning(string $prefix): array|null` — 変換中の ALTER（`['table', 'id', 'progress']`）。同じ DB のものだけ
  - `tableProgress(array|null $running): array` — `['percent' => float|null, 'unavailable_reason' => string]`。MariaDB は `INFORMATION_SCHEMA.PROCESSLIST.PROGRESS`、MySQL は `performance_schema.events_stages_current`（`stage/sql/copy to tmp table`）
- `EvoMigrator`（`manager/includes/migrator.class.inc.php`）
  - `coreTables(): array` — 本体の表の名前（接頭辞なし）の正本。`convert2utf8mb4::getTargetTables()` はこれを返す
  - `coreTableNamesIn(string $prefix): string` — `IN (…)` の中身（接頭辞つき・エスケープ済み）
  - `nonInnodbCoreTables(string $prefix): array|null` — InnoDB でない本体の表（ENGINE が NULL の壊れた表も含む）
  - `hasMyisamCoreTables(string $prefix): bool` — 本体の MyISAM の表が残っているか。アップデーターの実行の段と `php evo.php migrate` が同じ関数を使う（`install/` が無くても動く）
- `install/convert.innodb.php`（JSON。`guardInstallerRequest()` を通す）
  - `op=convert`（POST、`table`）→ `{status: 'converted'|'busy'|'failed'|'invalid', table, seconds, error, cause, hint}`。`table` は一覧にあるものか、変換済みの本体の表（`already: true`）だけ受ける
  - `op=status`（GET）→ `{remaining: [{name, bytes}], converting: 表名|null, table_progress: {percent, unavailable_reason}}`
- 依存: #2036（フィクスチャ。マージ済み）。#2037 は閉じた（2026-12-02）。変換をインストーラ側に置くので、`migration_helper.class.inc.php` は変えない。
