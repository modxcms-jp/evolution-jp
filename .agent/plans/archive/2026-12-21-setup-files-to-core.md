# ExecPlan: アップデートが読む定義と変換の処理を install/ からコアへ移す

## Purpose / Big Picture

`install/` を消したサイトでも、`php evo.php migrate`（と `system:upgrade`）だけでアップデートを終えられるようにする。あわせて、MyISAM の表が残るサイトも、CLI で `--convert-innodb` を付ければ InnoDB へ変換して上げられるようにする。ブラウザのアップデーターを開かずに、CLI だけで上げるための土台になる。

2 段階に分け、1 段階を 1 PR とする。

| 段階 | すること | 利用者から見た違い |
| --- | --- | --- |
| 1 | 表の定義・イベント名・`config.inc.php` の雛形・SQL を流すクラス・utf8mb4 と InnoDB の変換のクラスを `manager/includes/` へ移す。Web のインストーラー・アップデーターと CLI が同じ場所を読む。`install/` の確かめと `system:upgrade` の回り道を消す。古い場所に残ったファイルをアップデートで消す | `install/` が無くても `php evo.php migrate` が止まらない。`system:upgrade` は、`install/` の無いサイトに `install/` を置かなくなる |
| 2 | CLI の `--convert-innodb`（`migrate`・`system:upgrade`）。変換の 1 表ずつの処理（ロックと確かめ直し）をコアのクラスへ寄せ、Web の変換の段と CLI が同じものを使う | MyISAM の表があるサイトも CLI で上げられる |

次の #2353（サイトの設置場所を `config.inc.php` に持たせる）は、この計画で決める雛形の置き場所（`manager/includes/setup/config.inc.tpl`）と、その持ち主（`EvoConfigFile::templatePath()`）の上に足す。

## Progress

- [x] (2026-12-21) 今の作り・外から使われうるもの・過去の版の配布物の調査、計画の作成
- [x] (2026-12-21) 本人の答え: Q1 は消す、1.2 系以前の DB の CLI 対応は別の Issue（起票済み。#2352 の次、#2353 の前）
- [x] (2026-12-21) 段階 1: 定義とクラスをコアへ移す（PR 1。ブランチ `refactor/2352-move-setup-files`）。検証の表の A〜K、PHPUnit（7.4・8.5）、lint、配布 zip（main 比 +401 バイト、`release-archive-check.sh` 0 件）を通した。結果は下の「段階 1 の検証で分かったこと」
- [x] (2026-12-21) 段階 2: CLI の `--convert-innodb`（PR 2。#2352 を閉じる）。手順 1〜8 を実装し、検証の表の A〜I、PHPUnit（7.4・8.5。427 件）、`php -l`（7.4・8.5）、lint、配布 zip（段階 1 比 +2,486 バイト、`release-archive-check.sh` 0 件）を通した。結果は下の「段階 2 の検証で分かったこと」
- [x] (2026-12-21) PR 2 を出す（#2366。マージ済み。段階 1 は #2365）

## Surprises & Discoveries

行番号は 7e90cba49（main。#2351 の PR #2361 のマージ）のもの。

- **`system:upgrade` は、どのリリースにもまだ入っていない。** `release-1.3.0J`〜`release-1.3.3J`・`release/1.3.x` に `manager/includes/cli/commands/system-upgrade.php` は無い（`git show <tag>:<path>` で確かめた）。そのため、古いコードの `system:upgrade` が新しい配布物を確かめる（`EvoSetup::INSTALLER_FILES` を配布物に求める。`system-upgrade.php:280-283`）ことで起きる食い違いは、今は起きない。ただし、古いコードが新しい配布物のファイルの並びを決め打ちすると、次に置き場所を変えたときに同じ問題になる。段階 1 で、配布物に求めるファイルから `install/` の定義の 5 つを外し、決め打ちを増やさない。
- **`convert2innodb.php` と `convert.innodb.php` は、どのリリースにも入っていない**（#2020 で main に足した）。古い場所に残るサイトは無いので、消す一覧（retired_files）に入れない。過去のリリースが配布したのは次の 5 つ（タグを 1 つずつ確かめた）。
  - `install/sqlParser.class.php`: 1.0.0J〜1.3.3J
  - `install/convert2utf8mb4.php`: 1.1.0J〜1.3.3J
  - `install/sql/create_tables.sql`: 1.0.17J〜1.3.3J
  - `install/sql/system_eventnames.sql`: 1.3.0J〜1.3.3J
  - `install/tpl/config.inc.tpl`: 1.0.6J-r7〜1.3.3J
- **`SqlParser::intoDB()` は、ファイル名に `/` が無ければ `install/sql/` から読む**（`install/sqlParser.class.php:22-35`）。新規インストールだけが使う `default_settings.sql`・`default_settings_custom.sql`・`sample_data.sql` も、この決め打ちで読んでいる。クラスを移すと決め打ちの先が合わなくなるので、絶対パスを受け取る形にする。
- **`convert2innodb` の表の中の進みは、インストーラーの言語ファイルのキーを `lang()` で引いている**（`install/convert2innodb.php:196-254` の `innodb_progress_unavailable_*`）。コアの `lang()`（`helpers.php:66`）は、インストーラーでは `$_lang` がインストーラーのものなので動くが、コアへ移すと、コアのクラスがインストーラーの文言に頼る形になる。段階 1 で、理由のコード（`privilege`・`disabled`・`stages`）を返す形にし、文言にするのは `install/convert.innodb.php` にする。
- **`convert2utf8mb4::getPlan()`・`getTargetTables()`、`convert2innodb::getTablesToConvert()` は、`EvoMigrator` のメソッドをそのまま返すだけ**（`install/convert2utf8mb4.php:79-91`、`install/convert2innodb.php:37-40`）。呼ぶ側は `EvoSetup::utf8mb4Plan()`（すでにある）と `EvoMigrator::nonInnodbCoreTables()`・`coreTables()` を直に呼べる。
- **`system:upgrade` は、`install/` の無いサイトにも、差し替えのあいだ配布物の `install/` を置き、`migrate` のあとで消している**（`system-upgrade.php:525-534, 572-574`）。`migrate` が `install/` を読まなくなれば、置く必要が無い。
- **`EvoMigrator::requiresInstaller()` のコメント（`migrator.class.inc.php:172-179`）は、CLI が baseline を通していない DB を断る理由に、InnoDB への変換が画面だけにあることを挙げている。** もう 1 つの理由は「CLI で上げて確かめた範囲が 1.3.0J からだけ」で、段階 2 のあとも残る。1.2 系以前の DB は、時差の直し方（`EvoOffsetTimezone`）を CLI で選ぶ手段も無い（止まって `db:query` の 1 行を案内するだけ。`offset_timezone.class.inc.php:221-251`）。
- **GitHub の公開コードを `sqlParser.class.php`・`convert2utf8mb4`・`config.inc.tpl` で検索した（2026-12-21）。** この本体の `install/` のファイルを読む外の拡張は見つからなかった。当たったのは、ほかの CMS（TestLink・Etomite・本家 Evolution の派生）自身のインストーラーと、この本体を丸ごと持つサイトのリポジトリ（modx.jp のサイト）だけ。後者は、新しい配布物で上げると、古い場所のファイルが消える（Decision Log の Q1）。
- **nightly の `ci-upgrade.sh` は、1.2 系以前のタグを、検証の道具の `migrate` と `create-tables` で上げている**（`.github/validation/ci-upgrade.sh:76-90`）。`create-tables` は作業ツリーの `install/sql/create_tables.sql` を読む（`upgrade-fixture.js:677-688`）。`verify-upgrade` も `install/sql/system_eventnames.sql` を読む（同 `:565`）。段階 1 で読む先を変える。古いタグから表の定義を取り出す `ddlPath()`（同 `:42-56`）は、タグの中のパスなので、1.3.x までは今のまま `install/sql/create_tables.sql`。
- 配布 zip の中身を確かめる一覧（`.github/scripts/release-required-files.txt`）に `install/sql/create_tables.sql` がある。`.gitattributes` には `install/` も `manager/includes/` も `export-ignore` が無いので、移した先はそのまま配布 zip に入る（変える行は無い）。
- `manager/includes/.htaccess` は `deny from all`。`.htaccess` を読まないサーバーでは、移した SQL と雛形はテキストとして読めるが、どちらも公開しているソースと同じで、サイトの値を含まない（`assets/docs/file-storage.md` の決まり 5 に当たらない）。今の `install/` に置いてあるのと同じ。

段階 1 の検証で分かったこと（2026-12-21。mariadb:11 + PHP 8.4、K は mysql:5.7 + PHP 7.4）:

- **`system:upgrade` の文が、`install/` を置かないサイトでも `install/` を前提にしていた。** 確認の `Will replace: manager/ and install/ ...`・`Carried over to the new manager/ and install/` と、`migrate` が失敗したときの「`install/?action=mode` を開いてアップデーターで進める」案内。計画の手順 8 に挙がった文に加えて、この 2 つも `$hadInstall` で出し分けた（`install/` の無いサイトには「`php evo.php migrate` をやり直す」だけを出す）。CLI の README の同じ文も合わせた。
- **`deprecations.md` の新しい節は古い場所のパスを書くので、doc-ref-lint の allow が要った。** 計画は「`upgrade-fixtures.md` のほかは allow を増やさない」としていたが、古い場所を書く節（`db-backup.php` と同じ扱い）として、`deprecations.md` に 6 件を足した。
- **`upgrade-fixtures.md` の道具と CLI の違いの表にも「`install/` の要るファイルが無い」が残っていた**（計画の一覧に無かった）。消した。
- **`make:migration` は使わず、`20261221_100000_remove_install_setup_files.php` を手で置いた**（中身は計画どおり。名前の形は `make:migration` と同じ）。
- **F（消せない）**: `install/sql` を 0555 にすると、`install/sql/` の 2 つだけが残り、ほかの 3 つは消えた（`count: 3` の情報と、残った 2 つを挙げた警告の 2 行がシステムログに出る）。`migrate` は終了コード 0 で、標準出力には何も出ない（知らせはログと設定の確認だけ。Q1 のとおり）。グローバル設定の確認（ホーム）に `install/sql/create_tables.sql` が出た。
- **G（リンク）**: `install/` を作業ツリーの中の別の場所へのシンボリックリンクにした（コンテナの中で解決できる相対のリンク）。5 つともリンク先に残り、ログも出なかった。
- **K の A（新規インストール）は、MariaDB の基準と比べると 125 件の違いが出る**（既定値の表し方など、DB の違い）。同じ PHP 7.4 + MySQL 5.7 で main を新規インストールした形と比べ、違い 0 を確かめた。
- **MySQL 5.7 で、Web の変換の段の `op=status` が表の中の進みを読めない理由の文を返すことを、段階 1 でも確かめた。** 1.3.3J のフィクスチャの 3 表を MyISAM にしてアップデーターを通したとき、変換中の `op=status` が `unavailable_reason` に「performance_schema を読む権限がありません」の文（`innodb_progress_unavailable_privilege`）を返した。理由のコードを入口で文言にする形が動いている。3 表とも InnoDB になり、`verify-upgrade` が通った。
- `element-version-lint.php` は、検証用のイメージに git が無く動かせなかった。この段階は同梱の要素（`assets/`）に触れていない。

段階 2 の検証で分かったこと（2026-12-21。A〜H は mariadb:11 + PHP 8.4、I と H の `system:upgrade` は mysql:5.7 + PHP 7.4）:

- **`convertExclusive()` に、ALTER の直前に呼ぶ関数（`$beforeConvert`）を足した。** 計画の引数は `($prefix, $table)` だけだったが、Web のインストールのログの `Converting table to InnoDB` と、CLI の `Converting <表> to InnoDB (<大きさ>) ...` は、ロックが取れて変換を始めるときだけ出したい（busy や済んでいたときに出さない）。呼ぶ側が文とログを持つ形は変えていない。
- **Web の入口の応答は、表の一覧を読めないときだけ HTTP 500 から 200 に変わった。** 応答の JSON の形（`status`・`table`・`error`・`cause`・`hint`）は同じで、画面の JS は HTTP の番号を見ずに JSON の `status` で分けている（`convert.tpl` の `request()`）。`invalid` は今までどおり 400。あわせて、ロックの取得の失敗と一覧の読み込みの失敗も、`Failed to convert table to InnoDB` としてインストールのログに残り、`hint` が付くようになった（今までは ALTER の失敗だけ）。
- **D（ロック中）**: ALTER の動いていない接続がロックだけを持つと、変換中の表が分からないので `Another conversion to InnoDB is running.` と表名なしで出る。G（Web の変換の段の ALTER 中）では `(table modx_site_content)` が付いた。
- **E（壊れた表）**: `.MYI` を書き換えるだけでは、MariaDB が開いたままの表を使い続けて変換が通ってしまう。root で `FLUSH TABLES` してから書き換え、もう一度 `FLUSH TABLES` すると、`Incorrect file format 'modx_system_cache'`（原因は `crashed`）で止まった。大きさは `0 B` と出る（壊れた表は INFORMATION_SCHEMA が大きさを読めない）。`REPAIR TABLE modx_system_cache USE_FRM` のあと、残りの 1 表から続いて最後まで進んだ。
- **終了コードの見え方**: 検証のシェルで `docker exec ... php evo.php migrate ...; echo $?` と出力をそのまま流すと、止まる場面でも `0` と出ることがあった。コンテナの中の `sh -c '...; echo $?'`、出力をファイルへ向けたとき、`docker compose exec -T` では、いつも `1`。コマンドの側の終了コードは `1` で、検証の道具の側の見え方の違い。終了コードは `bash -c` の中で `${PIPESTATUS[0]}` を見て確かめた。
- **F（Web の変換の段）**: MariaDB で `site_content`（256 MB）の変換中に、表の中の進み（`このテーブルの中の進み: 0%`）が出て、表ごとの記録がインストールのログに残り、実行の段まで進んだ（`verify-upgrade` が通る）。MySQL 5.7（512 MB）では、`op=status` が段階 1 と同じく `performance_schema を読む権限がありません` の文を返した。
- **H（`system:upgrade`）**: オプションなしは差し替えの前に止まり（`version.inc.php` の中身が変わらない）、案内は `Run php evo.php system:upgrade again with --convert-innodb`。`--convert-innodb --skip-utf8mb4 --yes --driver=php` は、差し替えのあとの `migrate` の出力に 3 表の `Converting ...` が出て、`Upgrade finished: 1.4.0 -> 1.4.1.`。`install/` の無いサイトで行った。
- `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の道具と CLI の違いの表の「ガード」の行は、「InnoDB でない本体の表が残る DB」で止まると書いている。`--convert-innodb` が無ければ止まるので誤りではないが、オプションには触れていない（計画の書き換えの一覧に無く、変えていない）。

## Decision Log

### 本人が決めたこと（2026-12-21）

**Q1. 古い場所に残ったファイルは、アップデートで消す**（段階 1）

例: 1.3.3J のサイトに、1.4 の zip を FTP で上書きする。新しい版の `install/` にはもう無いので、次の 5 つが 1.3.3J の中身のまま残る。新しい版はどれも読まない。

    install/sqlParser.class.php
    install/convert2utf8mb4.php
    install/sql/create_tables.sql
    install/sql/system_eventnames.sql
    install/tpl/config.inc.tpl

アップデートのマイグレーションが消す（言語ファイルの古い名前を消した #2144 と同じ仕組み。`EvoRetiredFiles`）。`install/` を消していないサイトだけが対象で、`install/` のほかのファイルには触らない。消せないとき（持ち主が違うなど）は、アップデートは止めずにシステムログに警告を残し、グローバル設定の確認の「残っているファイル」に出す。`install/tpl/config.inc.tpl` を手で書き換えていたサイトでも消える（その書き換えは、今も zip の上書きで消えていて、効いていない）。採らなかった案: 残す（読まれないファイルが残り、古い定義を見て「この表の形が正しい」と誤解する余地が残る）。

**Q2. baseline を通していない DB（1.2 系以前）を CLI で上げる件は、別の Issue（起票済み）にする。** #2352 の次、#2353 の前に行う。理由は下の「計画の担当が決めたこと」の該当の項。

### 計画の担当が決めたこと（2026-12-21）

- **置き場所**: SQL と雛形（PHP でない定義のファイル）は `manager/includes/setup/`、クラスは `manager/includes/` の直下（ほかのコアのクラスと同じ `*.class.inc.php`）。

| 今 | 移す先 | クラス名 |
| --- | --- | --- |
| `install/sql/create_tables.sql` | `manager/includes/setup/create_tables.sql` | — |
| `install/sql/system_eventnames.sql` | `manager/includes/setup/system_eventnames.sql` | — |
| `install/tpl/config.inc.tpl` | `manager/includes/setup/config.inc.tpl` | — |
| `install/sqlParser.class.php` | `manager/includes/sql_parser.class.inc.php` | `SqlParser` → `EvoSqlParser` |
| `install/convert2utf8mb4.php` | `manager/includes/utf8mb4_converter.class.inc.php` | `convert2utf8mb4` → `EvoUtf8mb4Converter` |
| `install/convert2innodb.php` | `manager/includes/innodb_converter.class.inc.php` | `convert2innodb` → `EvoInnodbConverter` |

  理由: `manager/includes/` の下のフォルダーは種類ごと（`migrations/`・`extenders/`・`controls/` など）で、クラスは直下に置くのが今の作り（`setup.class.inc.php`・`migrator.class.inc.php`・`sql_dump.class.inc.php`）。`setup/` は「インストールとアップデートが流す定義」の置き場所にし、#485（CLI のインストーラー）で `default_settings.sql` などを移すときも同じ所に足せる。`manager/includes/schemas/` は要素の manifest.json の JSON Schema の置き場所で、表の定義と雛形を混ぜると名前と中身が合わない。採らなかった案: クラスも `setup/` に入れる（`EvoSetup` だけが直下に残り、ほかのクラスの置き方とずれる）。
- **クラス名は Evo の接頭辞にそろえる。** 新しいコアのクラスの名前の付け方（`EvoSetup`・`EvoMigrator`・`EvoConfigFile`・`EvoSqlDump`）に合わせる。古い名前は `install/` の中からしか読まれず、ファイルの場所が変わる時点で、外から読んでいたコードは名前に関係なく読めなくなる。古い名前の別名・古い場所に新しいファイルを読むだけのファイルは置かない（互換の層を重ねない）。
- **雛形の持ち主は `EvoConfigFile`。** `EvoConfigFile::templatePath()`（`__DIR__ . '/setup/config.inc.tpl'`）を足し、`EvoSetup::configTemplatePath()` は消して、これを呼ぶ。雛形の変数（`KEYS`）・置き換え（`build()`）・`env()` の名前（`templateEnvNames()`）と同じクラスに置く。#2353 は雛形に `$base_url` の行を足し、`KEYS` に足すだけで済む。
- **`EvoSqlParser::intoDB()` は絶対パスを受け取る。** `install/sql/` の決め打ちを消す。`EvoSetup` は `manager/includes/setup/` のファイルを、インストーラーは `MODX_SETUP_PATH . 'sql/default_settings.sql'` などを渡す。`default_settings.sql`・`default_settings_custom.sql`・`sample_data.sql` は新規インストールの画面だけが使うので `install/sql/` に残す（#485 で扱う）。
- **薄い包みのメソッドは消す。** `getPlan()`・`getTargetTables()`・`getTablesToConvert()` を消し、呼ぶ側は `EvoSetup::utf8mb4Plan()`・`EvoMigrator::coreTables()`・`EvoMigrator::nonInnodbCoreTables()` を呼ぶ。`EvoSetup::utf8mb4Plan()` は `EvoMigrator::utf8mb4CorePlan()` を直に呼ぶ。見立ての正本は `EvoMigrator` のまま 1 か所。
- **`EvoInnodbConverter` は文言を持たない。** `tableProgress()` の `unavailable_reason` は理由のコード（`privilege`・`disabled`・`stages`、無ければ空文字）を返す。`install/convert.innodb.php` が `lang('innodb_progress_unavailable_' . $code)` にしてから JSON にする。JSON の形と画面の JS は変えない。
- **`EvoSetup::INSTALLER_FILES`・`installerFilesMissing()` と、`migrate` の「These files of the installer are missing」の確かめは消す**（Issue の案のとおり）。代わりのコアのファイルの確かめは足さない。`manager/` の中のファイルが欠けるのは `manager/` の上書きの失敗で、そのときは `create_tables.sql` を流す手順が `File '…' not found` で失敗の出来事になり、マイグレーションは記録されずに残る（流し直せる）。止める確かめを増やすほどの場面ではない。
- **`system:upgrade` は、`install/` の無いサイトに `install/` を置かない。** あるサイトは今までどおり丸ごと入れ替える。配布物に求めるファイル（`$required`）からは `EvoSetup::INSTALLER_FILES` を外し、`manager/includes/version.inc.php`・`index.php`・`evo.php`・`install/index.php` だけにする（`install/index.php` は、`install/` のあるサイトの入れ替えに要る）。展開した配布物の `install/convert2utf8mb4.php` を先に読む回り道（`system-upgrade.php:351-356`）は消す。
- **古い場所のファイルを消すのは、マイグレーション 1 本**（Q1）。`EvoRetiredFiles::groups()` に `setup_files_2352_install`（`dir` は `install/`、`files` は上の 5 つ）を足し、`make:migration remove_install_setup_files` で作ったマイグレーションが `$m->removeRetiredFiles('setup_files_2352_install')` を呼ぶ。`install/` が無い・リンクのサイトでは何もしない（`EvoRetiredFiles::existing()`）。`install/sql/`・`install/tpl/` は、ほかのファイルが残るので消えない（`kept` が真になるだけ）。
- **InnoDB への変換の CLI のオプションは `--convert-innodb` の 1 つだけ**（段階 2）。名前は `--convert-utf8mb4` にそろえる。`--skip-innodb` は作らない。utf8mb4 は変換しなくても上げられるが、InnoDB は変換しないと `EvoSetup::upgrade()` が中断する（変換は省けない。Web の変換の段も省けない）。止まり方は utf8mb4 にそろえる: 変換が要るのにオプションが無ければ、何も変えずに止まり、対象の表と次に打つコマンドを出す。要らないサイトで付けても何もしない（エラーにしない）。
- **CLI の変換は `EvoSetup::upgrade()` の外、その前で行う**（段階 2）。Web も、変換の段（`action=convert`）で `upgrade()` の前に済ませている。CLI では 1 表ずつ経過を出したいが、`upgrade()` は出来事を最後にまとめて返すので、中に入れると大きな表の変換のあいだ何も出ない。`upgrade()` の並びと、InnoDB でない表が残れば中断する確かめは変えない。
- **1 表の変換（ロック・確かめ直し・ALTER）は `EvoInnodbConverter::convertExclusive($prefix, $table)` の 1 つにする**（段階 2）。今は `install/convert.innodb.php:52-125` の `convertInnodbConvert()` にあり、CLI でも同じロック（`GET_LOCK()` の名前 `lockName()`）を使って、Web の変換の段と重ならないようにする。戻り値は `['status' => converted|busy|failed|invalid, 'table', 'seconds', 'error', 'cause', 'already' => bool, 'converting' => 表名|null]`。ログと文言（`hint`）は呼ぶ側（Web はインストールのログと `lang('innodb_cause_*')`、CLI はシステムログと英語の文）。Web の入口は、ロックを取る前に `session_write_close()` する（今はロックのあと。セッションに書くものは無いので、早めても同じ）。
- **`system:upgrade` の `--convert-innodb` は、`migrate` へ渡すだけ**（段階 2）。差し替えの前の確かめ（今のコード）では、オプションがあれば InnoDB でない表で止めず、InnoDB が使えるかだけを見る。変換は差し替えのあとの `migrate`（新しいコード）が行う。utf8mb4 と同じ渡し方で、変換の処理を 2 か所に持たない。採らなかった案: 差し替えの前に `system:upgrade` が変換する（失敗しても古いファイルのまま残る利点はあるが、変換の入口が増える。InnoDB の表は古いコードでも動くので、差し替えのあとに失敗しても、原因を直して `migrate --convert-innodb` をやり直せば進む）。差し替えのあとに変換するので、変換のあいだ公開側がアップデート待ち（503）で止まる時間が延びるが、`system:upgrade` を使える 1.4 以降のサイトは本体の表がすでに InnoDB なので、実質起きない。
- **baseline を通していない DB（1.2 系以前）を CLI で上げる見直しは、この Issue に入れない。** 別の Issue（起票済み。#2352 の次、#2353 の前。本人が決めた Q2）にする。段階 2 で InnoDB の理由は無くなるが、残る理由（CLI で確かめた範囲が 1.3.0J から、時差の直し方を CLI で選べない）を片付けるには、`ci-upgrade.sh` の 1.2 系以前の脚を本体の `migrate` に替えて全タグで通すことと、時差の直し方のオプション（`--offset-timezone=<直し方>` のようなもの）が要り、この Issue の「置き場所」とは別の作業になる。`requiresInstaller()` のコメントは、段階 2 で残る理由だけに直す。
- **1 段階 1 PR。** 段階 1 は、ファイルを移して読む先を替えるだけで、利用者の手順は増えない（`install/` が要らなくなるだけ）。段階 2 は新しいオプションで、確かめる場面（MyISAM・ロック・失敗）が別。分けると、段階 1 の差分が「移しただけ」と読める。段階 1 の PR は Issue に紐づけないブランチ（`refactor/2352-move-setup-files`）から、段階 2 の PR は `gh issue develop` で紐づけたブランチ（`refactor/2352-setup-files-to-core`）から出す（紐づいたブランチの PR は、マージで Issue を閉じるため）。段階 1 がマージされる前に段階 2 を出すときは、段階 2 の PR の base を段階 1 のブランチにする。
- **CLI の文は英語**（ほかの CLI の文と同じ）。Web の文言（`install/langs/`）は変えない。
- **コメントに移した経緯を書かない。** 「install/ から移した」のような文は、コミットと PR に書く。docs には今の置き場所だけを書く。

## Outcomes & Retrospective

2026-12-21 に完了した。PR は 2 本（#2365・#2366）で、Issue #2352 は閉じた。

- できたこと: アップデートで読む表の定義・雛形・変換のクラスをコアへ移し、`install/` が無いサイトでも CLI の `migrate` が動くようにした。`migrate`・`system:upgrade` に `--convert-innodb` を足した。
- 計画から変わったこと: 無し。baseline を通していない DB を CLI で上げる件は、計画のとおり別の Issue（#2362）で行った。
- 学び: インストーラーが読むファイルを移すと、配布物の必須ファイルの一覧（`.github/scripts/release-required-files.txt`）も変わる。この計画に続く #485 でも同じ漏れが出た。

## Context and Orientation

用語:

- **アップデートの手順**: 既存のサイトの DB を今のコードに合わせる処理の並び。`EvoSetup::upgrade()`（`manager/includes/setup.class.inc.php:566-668`）の 1 か所にあり、Web のアップデーター（`install/instprocessor.php:121-155`）と CLI の `php evo.php migrate`（`manager/includes/cli/commands/migrate.php`）が呼ぶ。`php evo.php system:upgrade` は、ファイルを差し替えたあとで、新しいコードの `migrate` を別のプロセスで動かす。
- **マイグレーション**: DB を 1 段階だけ新しい形にする PHP ファイル（`manager/includes/migrations/`）。流したものは記録の表に残り、2 回は流れない（`assets/docs/migrations.md`）。
- **baseline**: マイグレーションの仕組みを入れる前の DB を今の形にそろえる最初のマイグレーション（`00000000_baseline.php`）。これを記録していない DB は 1.2 系以前で、CLI の `migrate` は Web のアップデーターへ案内して止まる（`EvoMigrator::requiresInstaller()`、`cli_baseline_problem()`）。
- **InnoDB・MyISAM**: MySQL の表の保存の方式（エンジン）。本体の表は InnoDB にそろえる。1.0.x〜1.1.0J の新規インストールは MyISAM で作っていたので、古いサイトには残りうる。`EvoSetup::upgrade()` は InnoDB でない本体の表が残っていると、何も変えずに中断する（`checkInnodb()`、`setup.class.inc.php:670-678`）。
- **retired_files**: 配布から外したファイルの一覧と、それを消す処理（`EvoRetiredFiles`、`manager/includes/retired_files.class.inc.php`）。マイグレーションから `$m->removeRetiredFiles('<グループ>')` で呼ぶ（例 `migrations/20261214_110000_remove_old_language_files.php`）。グローバル設定の確認（`config_check.inc.php:336`）も同じ一覧で「残っているファイル」を出す。

今の読み込み（これを変える）:

| 読む側 | 読むもの |
| --- | --- |
| `EvoSetup::sqlParser()`（`setup.class.inc.php:153-162`） | `install/sqlParser.class.php` |
| `EvoSetup::intoDb()`（同 `:761-767`） | `install/sql/<名前>`（`SqlParser` の決め打ち）。出来事の `file` に `install/sql/<名前>` |
| `EvoSetup::utf8mb4Converter()`（同 `:769-776`） | `install/convert2utf8mb4.php`（読み込み済みなら読まない） |
| `EvoSetup::configTemplatePath()`（同 `:778-781`） | `install/tpl/config.inc.tpl` |
| `migrate.php:43-50` | `EvoSetup::installerFilesMissing()` で止まる |
| `system-upgrade.php:280-283, 351-356, 525-534, 572-574` | 配布物に `INSTALLER_FILES` を求める・配布物の `convert2utf8mb4.php` を先に読む・`install/` を置いて消す |
| `install/instprocessor.php:160-184, 248` | `EvoSetup::sqlParser()`、`intoDB('default_settings.sql')` などの名前だけの指定 |
| `install/functions.php:552-553` | `convert2utf8mb4` |
| `install/actions/options.php:149-157, 186-187` | `convert2utf8mb4`（`getPlan()`・`getTargetTables()`）、`convert2innodb::getTablesToConvert()` |
| `install/actions/summary.php:197-198` | `convert2innodb::isAvailable()` |
| `install/actions/convert.php:3-6` | `convert2innodb::getTablesToConvert()` |
| `install/convert.innodb.php:18, 41-150` | `convert2innodb`（変換・ロック・進み） |

クラスを読み込む入口: インストーラーの画面と `install/convert.innodb.php` は `install/functions.php` を読み、その 6 行目が `setup.class.inc.php` を `require_once` する。CLI の `migrate`・`system:upgrade` は `setup.class.inc.php` を `require_once` する。新しい 3 つのクラスは `setup.class.inc.php` の先頭で `require_once __DIR__ . '/…'` する（`EvoSetup` を読む入口がすべてそろう）。公開側・管理画面は `setup.class.inc.php` を読まないので、読み込みの順は変わらない。

パスの書き換えが要る docs とコメント（`git grep` の結果。`.agent/plans/archive/`・`.agent/runs/` は過去の記録なので変えない）:

- docs: `assets/docs/migrations.md`（構成の表・手順の 1・4・5・「表の定義などは install/ にあるので」の文・InnoDB の節・DB の既定の文字セットの節の `convert2utf8mb4::convertDb()`）、`architecture.md:20`、`login-history.md:9, 75`、`remember-login.md:60`、`permissions.md:24`、`password-policy.md:51`、`release-process.md:454`、`user-management-integrity.md:18`、`deprecations.md:109, 113-124`、`core-issues.md:91, 153, 170-175`、`manager/includes/cli/README.md:92-113, 129-139`、`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md:17, 31, 33, 118-122`
- コメント: `config_file.class.inc.php:14`、`log.class.inc.php:5`、`login_log.class.inc.php:18`、`extenders/ex_docapi.php:14`、`extenders/ex_managerapi.php:1823, 2703`、`migrations/00000000_baseline.php:5`、`migrations/20261214_120000_add_login_history_menu.php:8`
- 検証の道具: `.github/validation/upgrade-fixture.js:9-15, 55, 218, 498-500, 565, 677-688`、`.github/validation/ci-upgrade.sh:76`、`.github/scripts/release-required-files.txt:9`、`.github/scripts/doc-ref-lint.php`（`$allow`）、`tests/Unit/ConfigFileTest.php:228, 245`

## Plan of Work

段階 1 では、ファイルを `git mv` で移し、クラス名と読む先を替える。動きは変えない（出来事の `file` の文字列と、`system:upgrade` が `install/` を置かないことだけが変わる）。読む先を 1 か所ずつ替えるので、「`install/` のパスを読むコードが `install/` の外に残っていない」ことを `git grep` で確かめられる。古い場所のファイルは、Q1 のとおりマイグレーションで消す。docs と検証の道具のパスも同じ PR で直す（doc-ref-lint が参照切れを落とすため）。

段階 2 では、CLI の確かめ（`cli_upgrade_preflight()`）に InnoDB の選択を足し、すべての確かめが通ってから、`migrate` が 1 表ずつ変換して、そのあと `upgrade()` を呼ぶ。1 表の変換は Web の入口から `EvoInnodbConverter::convertExclusive()` へ移し、Web と CLI が同じロックと確かめ直しを使う。

どちらの段階も、DocumentParser の `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には影響しない（公開側の処理を通らない。キャッシュは今までどおり `EvoSetup::cleanupCaches()` が最後に消す）。

## Concrete Steps

作業ディレクトリはリポジトリ（作業ツリー）のルート。Docker の検証環境の立て方は `.claude/skills/adaptive-validation-runner/references/environment.md`、古い版の DB は同じフォルダーの `upgrade-fixtures.md` に従う。以下の `<evo>` は `EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> docker compose -f compose.yml -f .github/validation/compose.validation.yml exec -T app php evo.php`、`<uf>` は `upgrade-fixtures.md` の `uf.sh` を指す。

### 段階 1: 定義とクラスをコアへ移す

ブランチ: 計画のコミットのある `refactor/2352-setup-files-to-core` から、紐づけないブランチを切る。

    git switch -c refactor/2352-move-setup-files refactor/2352-setup-files-to-core

1. ファイルを移す。

        mkdir -p manager/includes/setup
        git mv install/sql/create_tables.sql manager/includes/setup/create_tables.sql
        git mv install/sql/system_eventnames.sql manager/includes/setup/system_eventnames.sql
        git mv install/tpl/config.inc.tpl manager/includes/setup/config.inc.tpl
        git mv install/sqlParser.class.php manager/includes/sql_parser.class.inc.php
        git mv install/convert2utf8mb4.php manager/includes/utf8mb4_converter.class.inc.php
        git mv install/convert2innodb.php manager/includes/innodb_converter.class.inc.php

2. `manager/includes/sql_parser.class.inc.php`: クラス名を `EvoSqlParser` に。`file_get_sql_contents()` は受け取った絶対パスをそのまま読む（`install/sql/` と `MODX_BASE_PATH` の組み立てを消す。見つからないときの `File '%s' not found` はそのまま）。`intoDB($path)` の引数名を `$path` に。ほかは変えない。
3. `manager/includes/utf8mb4_converter.class.inc.php`: クラス名を `EvoUtf8mb4Converter` に。先頭の `require_once MODX_CORE_PATH . 'migrator.class.inc.php'` を `require_once __DIR__ . '/migrator.class.inc.php'` に。`getTargetTables()`・`getPlan()` を消し、`convertTablesWithPrefix()` は `EvoMigrator::utf8mb4CorePlan((string) $prefix)` を読む。
4. `manager/includes/innodb_converter.class.inc.php`: クラス名を `EvoInnodbConverter` に。`require_once` を `__DIR__` に。`getTablesToConvert()` を消す（`findRunning()` などの中の呼び出しは無い。`isCoreTable()` は残す）。`mysqlStageProgress()` の `$unavailable` は `lang()` を呼ばず、`['percent' => null, 'unavailable_reason' => '<コード>']`（`privilege`・`disabled`・`stages`）を返す。docblock の「アップデーターの変換の段が、1 表ずつ convert.innodb.php 経由で呼ぶ」は「Web の変換の段と CLI が呼ぶ」に。
5. `manager/includes/config_file.class.inc.php`: `public static function templatePath(): string { return __DIR__ . '/setup/config.inc.tpl'; }` を足し、クラスの docblock の `install/tpl/config.inc.tpl` を `templatePath()` に。
6. `manager/includes/setup.class.inc.php`:
   - 先頭に `require_once __DIR__ . '/sql_parser.class.inc.php';`・`'/utf8mb4_converter.class.inc.php'`・`'/innodb_converter.class.inc.php'`
   - `INSTALLER_FILES` と `installerFilesMissing()` を消す。docblock の 21 行目を「表の定義・イベント名は manager/includes/setup/、config.inc.php の雛形は EvoConfigFile::templatePath()」に
   - `utf8mb4Plan()` は `EvoMigrator::utf8mb4CorePlan($prefix)` を返す
   - `sqlParser()` は `EvoSqlParser` を返す（`include_once` を消す）。引数・戻り値の型の `SqlParser` をすべて `EvoSqlParser` に
   - `intoDb()` は `__DIR__ . '/setup/' . $file` を渡し、出来事の `file` は `"manager/includes/setup/{$file}"`
   - `utf8mb4Converter()` は `new EvoUtf8mb4Converter()` だけにする（`class_exists` の分岐とコメントを消す）。戻り値の型も
   - `configTemplatePath()` を消し、`upgradeConfigValues()`・`writeConfig()` は `EvoConfigFile::templatePath()` を使う。`writeConfig()` の docblock の雛形のパスも
7. `install/` の呼ぶ側:
   - `install/instprocessor.php`: `intoDB('default_settings.sql')` → `intoDB(MODX_SETUP_PATH . 'sql/default_settings.sql')`。`default_settings_custom.sql`・`sample_data.sql` も同じ
   - `install/functions.php:552-553`: `include_once` を消し、`new EvoUtf8mb4Converter()`
   - `install/actions/options.php:149-157`: `include_once` を消し、`$plan = $prefix !== '' ? EvoSetup::utf8mb4Plan($prefix) : null;`、読めないときの一覧は `EvoMigrator::coreTables()`。`:186-187`: `require_once` を消し、`EvoMigrator::nonInnodbCoreTables(...)`
   - `install/actions/summary.php:197-198`: `require_once` を消し、`(new EvoInnodbConverter())->isAvailable()`
   - `install/actions/convert.php:3-6`: `require_once` を消し、`EvoMigrator::nonInnodbCoreTables((string) db()->table_prefix)`
   - `install/convert.innodb.php`: `require_once(MODX_BASE_PATH . 'install/convert2innodb.php')` を消す（`functions.php` が読む）。型と `new` を `EvoInnodbConverter` に、`getTablesToConvert()` を `EvoMigrator::nonInnodbCoreTables()` に。`convertInnodbStatus()` は `$progress['unavailable_reason']` が空でなければ `lang('innodb_progress_unavailable_' . $progress['unavailable_reason'])` に置き換えてから返す
8. CLI:
   - `manager/includes/cli/commands/migrate.php:43-50` を消す
   - `manager/includes/cli/commands/system-upgrade.php`: `$required` から `EvoSetup::INSTALLER_FILES` を外す。`:351-356` の読み込みを消す（`:357` の確かめは残す）。`$hadInstall = is_dir($base . 'install');` を手順 3（`:134` の前）へ移し、`install/` の入れ替え・`upgrade_list_files($packageDir . '/install')`・確認の文（`Will replace:`・`Carried over to the new manager/ and install/`）・`Replaced install/`・最後の `upgrade_rmdir($base . 'install')` を、`$hadInstall` のときだけにする。`$usage` の「install/ is removed again after the update if the site had none before.」を「install/ is replaced only when the site has it.」に
9. retired_files（Q1）: `manager/includes/retired_files.class.inc.php` の `groups()` の末尾に、上の Decision Log のグループを足す（コメントは「#2352 で manager/includes/ へ移した、1.0.0J〜1.3.3J が配布した定義とクラス」の 1 行）。

        <evo> make:migration remove_install_setup_files

   できたファイルを `return static function (EvoMigrationHelper $m) { $m->removeRetiredFiles('setup_files_2352_install'); };` にし、docblock に、消すものと、`install/` が無いサイトでは何もしないことを書く（`20261214_110000_remove_old_language_files.php` と同じ書き方）。
10. コメントと docs、検証の道具のパスを書き換える（「Context and Orientation」の一覧）。
    - `migrations.md`: 構成の表の「最終形の定義」を `manager/includes/setup/create_tables.sql`・`system_eventnames.sql` に。「表の定義などは `install/` にあるので、CLI で上げるときも `install/` が要る」を消し、「`install/` を消したサイトも CLI で上げられる」に。`convert2utf8mb4::convertDb()` を `EvoUtf8mb4Converter::convertDb()` に
    - `deprecations.md`: 「1.4 で消した・変えたもの」に「インストーラーの表の定義・雛形・クラスの場所」の節を足し、上の移す先の表（クラス名を含む）と、古い場所のファイルをアップデートで消すこと（Q1）を書く。`:109` の `install/tpl/config.inc.tpl` は「設定ファイルの雛形」に言い換える
    - `core-issues.md:170-175`（表の定義が install/ にある）: 見出しに `[解決済] 2026-12-xx（#2352）` を付け、ファイルの行を新しい場所に。`:91` は新しいパスに
    - `cli/README.md:112` の行を消し、`:92`・`:95`・`:99`・`:139` を新しい動きに
    - `upgrade-fixtures.md`: `create-tables`・`verify-upgrade` の説明を新しいパスに。「タグと CREATE TABLE の元」の表は「1.0.17J〜1.3.x: `install/sql/create_tables.sql`」「1.4.0 以降: `manager/includes/setup/create_tables.sql`」
    - `doc-ref-lint.php` の `$allow`: `upgrade-fixtures.md` に `'install/sql/create_tables.sql' => '1.0.17J〜1.3.x にあったファイル（タグから読む）'`。ほかの docs は新しいパスへ書き換え、allow を増やさない
    - `upgrade-fixture.js`: `cmdCreateTables()` と `verify-upgrade` の読む先を `manager/includes/setup/…` に。`ddlPath()` は 1.0.17J 以降で、タグに `manager/includes/setup/create_tables.sql` があればそれ、無ければ `install/sql/create_tables.sql`（`git cat-file -e <ref>:<path>` で見る。1.4 のタグができたときに道具を直さずに済む）
    - `release-required-files.txt`: `install/sql/create_tables.sql` を `manager/includes/setup/create_tables.sql` に替え、`manager/includes/setup/system_eventnames.sql`・`manager/includes/setup/config.inc.tpl` を足す
    - `tests/Unit/ConfigFileTest.php`: 雛形のパスを `EvoConfigFile::templatePath()` に
11. 残りが無いかを確かめる。

        git grep -nE "install/sql/(create_tables|system_eventnames)|install/tpl/config\.inc\.tpl|sqlParser\.class|convert2utf8mb4|convert2innodb|\bSqlParser\b|INSTALLER_FILES|installerFilesMissing" -- . ':!.agent/plans' ':!.agent/runs'

    期待: 出るのは、`upgrade-fixture.js` の `ddlPath()`、`upgrade-fixtures.md` のタグの表、`doc-ref-lint.php` の allow、`retired_files.class.inc.php` とそのマイグレーション、`deprecations.md` の新しい節（古い場所を書く所）だけ。

推奨コミット:

- `refactor(setup): 表の定義・雛形・SQL を流すクラス・変換のクラスを manager/includes へ移す`（手順 1〜7、`migrate.php`）
- `refactor(cli): system:upgrade が install/ の無いサイトに install/ を置かないようにする`（手順 8 の `system-upgrade.php`）
- `chore(migration): 古い場所に残った install/ の定義とクラスを消す`（手順 9）
- `docs: 表の定義と雛形の置き場所を書き換える`（手順 10 の docs）
- `test: 検証の道具と単体テストの読む先を新しい場所にする`（手順 10 の検証の道具・テスト）

PR: タイトル `refactor(setup): アップデートが読む定義と変換のクラスを install/ からコアへ移す`、本文の先頭に `Refs #2352`（閉じない）。

### 段階 2: CLI の --convert-innodb

ブランチ: 紐づいたブランチを main（段階 1 のマージ後）か段階 1 のブランチに合わせる。

    git switch refactor/2352-setup-files-to-core
    git rebase origin/main        # 段階 1 がまだなら refactor/2352-move-setup-files

1. `manager/includes/innodb_converter.class.inc.php` に `convertExclusive(string $prefix, string $table): array` を足す。中身は `install/convert.innodb.php` の `convertInnodbConvert()` の 54-103 行（本体の表か・済んでいるか → `GET_LOCK('<lockName()>', 0)` → 取れなければ `findRunning()` で busy、NULL なら failed（cause は other）→ 取れたら済んでいるかを読み直す → `convertTable()` → `RELEASE_LOCK`）を、`convertInnodbRespond()` の代わりに戻り値で返す形にする。`ignore_user_abort(true)`・`@set_time_limit(0)` もここで呼ぶ。ログと `hint` は持たない。
2. `install/convert.innodb.php`: `convertInnodbConvert()` は、`session_write_close()` のあと `convertExclusive()` を呼び、`status` ごとに今と同じ JSON（`failed` と `cause` のときは `hint` に `lang('innodb_cause_' . $cause)`、ログは `log_install_event()` の今の 3 つ）を返すだけにする。`op=status` は変えない。
3. `manager/includes/cli/cli-helpers.php`:
   - `cli_upgrade_preflight(?bool $convertUtf8mb4, bool $convertInnodb, $command = 'migrate', ?callable $afterInnodb = null)` にする。InnoDB の確かめ: `EvoMigrator::nonInnodbCoreTables($prefix)` が空でない表を返し、`$convertInnodb` が偽なら `cli_innodb_message($tables, $command)` を返す。真なら、`(new EvoInnodbConverter())->isAvailable()` が偽のときだけ「InnoDB is not available on this database server. …」を返す（読めないとき null は、今と同じく止めない）
   - `cli_innodb_message(array $tables, $command)`: `$tables` は `['name', 'bytes']` の配列にし、次の形にする（大きさは `evo()->nicesize()`）

            These core tables are not InnoDB: modx_site_content (1.2 MB), modx_manager_log (80.0 MB). Total: 81.2 MB.
            Run php evo.php migrate again with --convert-innodb to convert them to InnoDB (ALTER TABLE ... ENGINE=InnoDB ROW_FORMAT=DYNAMIC).
            It takes time on large tables, and converting a table needs free disk space for a full copy of it. Take a backup first (php evo.php db:snapshot).

     `migrate_print_event()` の `innodb` の出来事（`upgrade()` の中断）は表の名前しか持たないので、そこでは名前だけの 1 行目と 2 行目を出す（大きさの無い形を同じ関数で出せるようにする）
   - `cli_innodb_failure_hint(string $cause): string` を足す。`install/langs/en.php:224-228` の `innodb_cause_*` と同じ趣旨を、CLI の言い方（「run php evo.php migrate --convert-innodb again」、ログは `php evo.php log:search`）で
   - `upgrade_migrate_command($php, $evo, $convertUtf8mb4, bool $convertInnodb = false)`: 真なら ` --convert-innodb` を足す
4. `manager/includes/cli/commands/migrate.php`:
   - 引数に `--convert-innodb` を足す。`$usage` は `Usage: php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb]`
   - `cli_upgrade_preflight($convertUtf8mb4, $convertInnodb, 'migrate', …)` にする
   - 確かめのあと、`upgrade()` の前に、`$convertInnodb` で InnoDB でない表があれば 1 表ずつ変換する関数 `migrate_convert_innodb(string $prefix): void` を呼ぶ。表ごとに `Converting <表> to InnoDB (<大きさ>) ...` → `Converted <表> (<秒> s)` を出し、システムログ（`evo()->logEvent(0, 1, 'Converted table to InnoDB', 'Upgrade', [...])`）に残す。`busy` は `cli_usage("Another conversion to InnoDB is running (table <表>). Wait until it finishes and run php evo.php migrate --convert-innodb again.")`、`failed` は `cli_err("Failed to convert <表> to InnoDB: <error>")` と `cli_usage(cli_innodb_failure_hint($cause))`（ログは type 3）。`invalid` は起きない（一覧から渡す）が、来たら `failed` と同じに扱う
5. `manager/includes/cli/commands/system-upgrade.php`: 引数に `--convert-innodb` を足し（`$usage` の Options にも「Passed to php evo.php migrate」）、`cli_upgrade_preflight($convertUtf8mb4, $convertInnodb, 'system:upgrade')` と `upgrade_run_migrate()`・`upgrade_migrate_command()` に渡す。
6. `manager/includes/migrator.class.inc.php:172-179` の `requiresInstaller()` のコメントから InnoDB の理由を消し、残る理由（CLI で確かめた範囲が 1.3.0J から・時差の直し方を CLI で選べない）だけにする。
7. docs: `migrations.md` の手順 1 と「テーブルのエンジン（InnoDB）」に CLI の `--convert-innodb`（止まる条件・1 表ずつの表示・Web の変換の段と同じロック）を足す。`deprecations.md:113-124` の `php evo.php migrate` の行を「`--convert-innodb` で変換してから上げる」に。`cli/README.md` の `migrate`・`system:upgrade` の節にオプションと止まる条件を足す。
8. `tests/Unit/UpgradeHelpersTest.php`: `upgrade_migrate_command()` の `--convert-innodb` の組み合わせ（utf8mb4 の 3 通り × InnoDB の 2 通りのうち、`--convert-utf8mb4 --convert-innodb` と `--convert-innodb` だけ）を足す。`EvoInnodbConverter::classifyError()` の単体テストが無ければ、原因の 5 つを 1 つずつ確かめるものを足す（DB を使わない静的メソッド）。

推奨コミット:

- `refactor(setup): InnoDB への 1 表の変換をコアのクラスへ寄せる`（手順 1・2）
- `feat(cli): migrate と system:upgrade に --convert-innodb を足す`（手順 3〜6）
- `docs: CLI の InnoDB への変換を書く`（手順 7）
- `test: --convert-innodb のコマンドと変換の失敗の原因を確かめる`（手順 8）

PR: タイトル `feat(cli): MyISAM の表を CLI で InnoDB へ変換して上げられるようにする`、本文に `Closes #2352`。

### 配布 zip の大きさ（両方の段階）

段階ごとに、main の先端と PR の先端で `build-release-zip.sh` の zip を作って比べる。ホストに zip が無くてもよいように、node のイメージの中で作る（`<親>` はリポジトリの親のフォルダー、`<repo>` はリポジトリ、`<out>` は作業用のフォルダー）。

    docker run --rm -v <親>:<親>:ro -v <out>:/out node:22-bookworm bash -c "apt-get update -qq >/dev/null && apt-get install -y -qq zip unzip >/dev/null 2>&1; git config --global --add safe.directory '*'; git clone -q --no-hardlinks <repo> /tmp/r && cd /tmp/r && git fetch -q <repo> <コミット> && git checkout -q <コミット> && bash .github/scripts/build-release-zip.sh <コミット> /out/<名前>.zip"
    ls -l <out>/main.zip <out>/stage1.zip
    unzip -l <out>/stage1.zip | grep -E "manager/includes/(setup/|sql_parser|utf8mb4_converter|innodb_converter)"

ワークツリーのコミットはもとのリポジトリと同じ保存先にあるので、`<repo>` はもとのリポジトリでよい。期待: 段階 1 は移すだけなので差は ±1 KiB（パスが少し長くなる分と、消す一覧・マイグレーション 1 本）。段階 2 は CLI の文と関数で +2 KiB 前後。+5 KiB を超えたら理由を PR に書く。zip の一覧に移した 6 つがあり、`install/sql/create_tables.sql` などが無い。

## Validation and Acceptance

検証は Docker（標準は mariadb:11 と `manager/docker/Dockerfile` の PHP）。PHP 7.4 と MySQL 5.7 は `environment.md` の「DB の版を変える」「ほかの PHP の版で検証するとき」で立てる。どの場面でも、終わったら `docker compose logs app` に新しい PHP の警告が無いこと、`<evo> log:search "" --level=warning --limit=20` に想定外の警告が無いことを見る。

### 段階 1

サイトの状態ごとの期待:

| 場面 | 準備 | 操作 | 期待 |
| --- | --- | --- | --- |
| A 新規インストール（Web） | `down -v` のあと `setup-site.js --sample --editor` | インストーラーを最後まで | 成功の文が出る。`<evo> migrate:status` が全部適用済み。`<uf> snapshot` を main の新規インストールのものと `diff` して違い 0 |
| B Web のアップデーター | `<uf> build 1.3.3J` → `load` → `record-migrations 1.3.3J` | Playwright でアップデーター（mode で「アップデート」）を最後まで | 成功。`<uf> verify-upgrade "1.3.3J web"` が通る。結果の画面に「テーブルの作成 … OK」 |
| C CLI（`install/` あり） | B と同じ DB | `<evo> migrate --skip-utf8mb4` | `Created missing tables (manager/includes/setup/create_tables.sql)` を含んで終了コード 0。`verify-upgrade` が通り、`ref.tsv` との `diff` が 0。2 回目は `Nothing to migrate.` |
| D CLI（`install/` なし） | B と同じ DB。app コンテナで `mv install /tmp/install.keep` | C と同じ | C と同じ結果（main では `These files of the installer are missing: ...` で止まる）。終わったら `mv /tmp/install.keep install` |
| E 古い場所のファイルが残る（FTP の上書き） | B と同じ DB。`git show release-1.3.3J:<path>` で 5 つを古い場所に書く | `<evo> migrate --skip-utf8mb4` | 5 つが消え、`install/sql/`・`install/tpl/` とほかのファイルは残る。システムログに `Removed files that are no longer distributed`（`group: setup_files_2352_install`、`count: 5`） |
| F 古い場所のファイルを消せない | E の準備のあと、`install/sql` を `chmod 0555` | E と同じ | アップデートは終了コード 0。システムログに警告（type 2）`Could not remove files ...`。グローバル設定の確認に `install/sql/create_tables.sql` などが出る。終わったら `chmod 0755` |
| G `install/` がリンク | E の準備のあと、`install/` を別の場所へ移してリンクを張る | E と同じ | リンクの先のファイルは消えない（`EvoRetiredFiles` はリンクをたどらない）。終わったら元に戻す |
| H `system:upgrade`（`install/` なし） | 使い捨てのワークツリーで、`system:upgrade` の計画（`.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md` の「検証用の配布 zip」）と同じく 1.4.1 の zip を作り、サイトの `install/` を消す | `<evo> system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip --yes` | `Upgrade finished: 1.4.0 -> 1.4.1.`。差し替えのあいだも後も `install/` が無い。出力に `Replaced install/` が無い |
| I `system:upgrade`（`install/` あり） | H の zip、`install/` あり | H と同じ | `Replaced install/` が出て、`install/` は新しい版の中身。`backup/install/` に控え |
| J 夜間の上げ方の検証 | `ci-upgrade.sh` を、`upgrade-tags.txt` から 1.0.0J・1.2.6J・1.3.0J・1.3.3J だけを書いた一覧で流す | `bash .github/validation/ci-upgrade.sh <一覧>` | すべて通る（1.2.6J と 1.0.0J は `create-tables` の新しいパス、1.3.0J は変換ありの脚も） |
| K PHP 7.4 + MySQL 5.7 | 両方を 7.4 と 5.7 で立てる | A・C・D | 同じ結果 |

ほかの確かめ:

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit
    php .github/scripts/doc-ref-lint.php        # 0 violations
    php .github/scripts/security-lint.php
    php .github/scripts/lang-key-lint.php
    bash .github/scripts/release-archive-check.sh <out>/stage1.zip   # 0 violations（上の「配布 zip の大きさ」で作った zip）

（lint は検証用イメージの `php` で動かす。`docker compose ... exec -T app php .github/scripts/doc-ref-lint.php`。`release-archive-check.sh` は `unzip` が要るので、ホストに無ければ zip を作った node のイメージの中で動かす）

Web の変換の段（`install/convert.innodb.php`）の `op=status` は、MySQL 5.7 で表の中の進みが読めない理由の文（`innodb_progress_unavailable_stages` の文言）を、今と同じに返す（段階 2 の F で通しで見る）。

### 段階 2

準備（共通）: `<uf> build 1.3.3J` → `load` → `record-migrations 1.3.3J` のあと、DB で本体の表のいくつかを MyISAM にする（例 `ALTER TABLE modx_site_content ENGINE=MyISAM; ALTER TABLE modx_manager_log ENGINE=MyISAM; ALTER TABLE modx_system_cache ENGINE=MyISAM;`。1.0.x から Web で 1.3 に上げたサイトの再現。1.0.x のフィクスチャは baseline の確かめで先に止まるので使わない）。

| 場面 | 操作 | 期待 |
| --- | --- | --- |
| A オプションなし | `<evo> migrate --skip-utf8mb4` | 終了コード 1。`These core tables are not InnoDB: ...`（大きさと合計つき）と `--convert-innodb` の案内。エンジンは 3 つとも MyISAM のまま、マイグレーションは未記録（`migrate:status`） |
| B 変換して上げる | `<evo> migrate --skip-utf8mb4 --convert-innodb` | 表ごとに `Converting ...` と `Converted ... (N s)`、そのあと C と同じ手順の行。終了コード 0。本体の表がすべて InnoDB（`INFORMATION_SCHEMA.TABLES`）。`verify-upgrade` が通り、2 回目は `Nothing to migrate.`。システムログに表ごとの `Converted table to InnoDB` |
| C ほかの選択が足りない | utf8mb3 のフィクスチャ（`build 1.3.3J --charset utf8mb3`）を MyISAM にして `<evo> migrate --convert-innodb` | utf8mb4 の選択の文で止まり、エンジンは変わらない（変換は確かめがすべて通ってから） |
| D 変換が動いている | DB のコンテナで別の接続から `SELECT GET_LOCK('<lockName()>', 0); SELECT SLEEP(60);`（名前は `EvoInnodbConverter::lockName()` と同じく `'evo_innodb_convert_' . md5('<DB 名>.<接頭辞>')`。`<evo> db:query "SELECT CONCAT('evo_innodb_convert_', MD5(CONCAT(DATABASE(), '.', 'modx_')))"` で求める）を流しながら B | `Another conversion to InnoDB is running ...` で終了コード 1。エンジンは変わらない |
| E 変換の失敗 | DB のコンテナで、MyISAM にした `modx_system_cache` の `.MYI` を壊す（`docker exec <名前>-db sh -c 'printf x > /var/lib/mysql/evodb/modx_system_cache.MYI'`）。B | `Failed to convert modx_system_cache to InnoDB: ...` と、壊れた表の直し方（REPAIR TABLE）の案内で終了コード 1。先に済んだ表は InnoDB のまま。`REPAIR TABLE modx_system_cache USE_FRM` のあと B をやり直すと最後まで進む。壊し方で再現できないときは、原因の分け方を単体テストで確かめ、記録に理由を書く |
| F Web の変換の段（退行） | 準備のサイトで Playwright のアップデーター。変換を遅らせるため `site_content` に行を増やす | 変換の段のプログレスバーと表ごとの進み、表の中の進み（MySQL 5.7 では出ない理由の文）が今と同じに出て、実行の段まで進む。インストールのログに表ごとの記録 |
| G Web と CLI が重ならない | F の変換の段のあいだに B | D と同じく `Another conversion ...` で止まる |
| H `system:upgrade` | 段階 1 の H の zip。準備の DB | オプションなしは、差し替えの前に A の文で止まる（ファイルは変わらない）。`--convert-innodb --skip-utf8mb4 --yes` は、差し替えのあとの `migrate` の出力に `Converting ...` が出て、`Upgrade finished` |
| I PHP 7.4 + MySQL 5.7 | A・B・F | 同じ結果 |

単体テスト（7.4 と 8.5）と lint は段階 1 と同じコマンド。

完了の条件: 段階 2 の PR がマージされ、#2352 が閉じる。そのとき、`install/` を消したサイトで、MyISAM の表があっても、`php evo.php migrate --convert-innodb`（utf8mb4 の対象があれば `--convert-utf8mb4` か `--skip-utf8mb4` も）だけでアップデートが終わる。

## Idempotence and Recovery

- 段階 1 の `git mv` は、途中で止まったら `git status` で移した・移していないを見て続ける。`git grep`（段階 1 の手順 11）で読み残しが分かる。
- 消すマイグレーションは、2 回目は消すものが無いので何もしない。
- 検証で `install/` を退避・`chmod`・リンクにしたときは、場面の最後に元に戻す（`git status` で `install/` に変更が無いこと）。壊した `.MYI` は `down -v` で DB ごと作り直せば消える。
- `--convert-innodb` の途中で止まっても、済んだ表は InnoDB のまま残り、次の実行は残りの表から続く（一覧はそのたびに `INFORMATION_SCHEMA` から読む）。Web の変換の段と同じ。
- 段階 1 がマージされる前に段階 2 を進めたときは、段階 1 のマージのあとで `git rebase origin/main` し、PR の base を main に戻す。

## Artifacts and Notes

- Issue: #2352
- 関連: #2353（雛形に設置場所を足す。この計画の `EvoConfigFile::templatePath()` の上に）・#2277（Web と CLI の共通化）・#668（`system:upgrade`）・#485（CLI のインストーラー）・#2351（utf8mb4 の判定。PR #2361）・#2020（InnoDB への変換）
- ブランチ: 段階 1 `refactor/2352-move-setup-files`（紐づけない）、段階 2 `refactor/2352-setup-files-to-core`（`gh issue develop` で紐づけ済み。この計画のコミットもここ）
- 別の Issue（起票済み）: 「baseline を通していない DB（1.2 系以前）を CLI の migrate で上げられるようにする」。#2352 の次、#2353 の前。中身は Decision Log の Q2 と該当の項
- 想定のコミットと PR の題は各段階の Concrete Steps の末尾
- 実装と検証が済んだら、先に「ExecPlan の実装と検証が完了した」ことを告げ、本人の確認のあとで `.agent/PLANS.md` の「完了処理プロトコル」に従ってアーカイブする

## Interfaces and Dependencies

段階 1 のあとのコアの入口（呼ぶ側は `install/` と CLI と、#485・#2353）:

- `EvoSqlParser`（`manager/includes/sql_parser.class.inc.php`）: 公開の値は今の `SqlParser` と同じ（`prefix`・`mysqlErrors`・`installFailed`・`adminname`・`adminemail`・`adminpassHash`・`connection_charset`・`connection_collation`・`managerlanguage`）。`intoDB(string $path): bool` は絶対パス
- `EvoUtf8mb4Converter`（`manager/includes/utf8mb4_converter.class.inc.php`）: `isAvailable()`・`updateConfigIncPhp()`・`isUtf8mb4Configured()`・`convertDb($collation)`・`getDefaultCharset()`・`getDefaultCollation()`・`convertTablesWithPrefix($prefix)`
- `EvoInnodbConverter`（`manager/includes/innodb_converter.class.inc.php`）: `lockName()`・`isAvailable()`・`isCoreTable()`・`convertTable()`・`classifyError()`・`findRunning()`・`tableProgress()`（`unavailable_reason` はコード）。段階 2 で `convertExclusive(string $prefix, string $table, ?callable $beforeConvert = null): array`
- `EvoConfigFile::templatePath(): string`
- `EvoSetup`: `INSTALLER_FILES`・`installerFilesMissing()` が無くなる。`sqlParser()` は `EvoSqlParser` を返す。出来事の `create_tables`・`event_names` の `data.file` は `manager/includes/setup/<名前>`
- 表の定義・イベント名: `manager/includes/setup/create_tables.sql`・`system_eventnames.sql`（新規インストールもアップデートもここだけを読む）

CLI（段階 2 のあと）:

    php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb]
    php evo.php system:upgrade [...] [--convert-utf8mb4 | --skip-utf8mb4] [--convert-innodb]

Web の JSON の入口 `install/convert.innodb.php` の応答の形は変えない（画面の JS はそのまま）。

外の依存は増やさない。PHP 7.4 で動く書き方にする（`match`・名前付き引数・union 型を使わない）。
