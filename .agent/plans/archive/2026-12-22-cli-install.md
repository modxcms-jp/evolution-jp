# ExecPlan: CLI のインストーラー（php evo.php install）を足し、新規インストールの処理をコアへ寄せる

## Purpose / Big Picture

ブラウザを開かずに、`php evo.php install` だけで新規インストールを終えられるようにする。アップデートは `php evo.php migrate`・`system:upgrade` で既に CLI だけで終えられるので、これでインストールからアップデートまで CLI で済む。値はオプションと環境変数で渡し、足りない値があれば、足りない値の名前を並べて何も変えずに止まる。対話の入力は作らない（本人の決定。2026-12-22 に Issue へコメント済み）。

あわせて、Web のインストーラー（`install/`）が新規インストールで行う処理を、画面とセッションに頼らない形で `manager/includes/` に寄せる。Web と CLI は同じ処理を通り、違いは「値をどこから受け取るか」と「結果をどう出すか」だけにする。アップデートの並び（`EvoSetup::upgrade()`）で済ませた整理を、新規インストールにも広げる形。

この計画の言葉:

- **新規インストール**: 空の DB に表を作り、初期データ・管理者・`manager/includes/config.inc.php`（DB の接続先を書いた設定ファイル）を作ること。既存のサイトを新しいコードに合わせる「アップデート」とは別
- **Web のインストーラー**: `install/` の画面。言語（mode）→ 接続（connection）→ オプション（options）→ 事前の確かめ（summary）→ 実行の段（install）の順に進む。値は画面から画面へ PHP のセッションで渡す
- **実行の段**: Web のインストーラーで実際に DB と設定ファイルを変える処理（`install/instprocessor.php`）
- **事前の確かめ**: 書き込めるか・InnoDB が使えるかなどを見る段（`install/actions/summary.php`）。いくつかのディレクトリはここで作る
- **接頭辞**: 表の名前の頭に付ける文字（既定 `modx_`）
- **照合順序（collation）**: 文字の並べ方と比べ方の決まり（既定 `utf8mb4_general_ci`）。頭の部分が文字セット（`utf8mb4`）
- **同梱の要素**: 本体と一緒に配るスニペット・プラグイン・モジュール・チャンク・テンプレート・TV（`assets/<種類>/<名前>/manifest.json`）
- **サンプルサイト**: 新規インストールで選べる見本の文書とテンプレート（`sample_data.sql` と、manifest.json の `installSet` に `sample` を持つ要素）
- **アップデート待ち**: 未適用のマイグレーションがあるか、DB の `settings_version` が本体の版と違う状態。公開側は 503 になる（`assets/docs/migrations.md` の「アップデート待ちの判定」）
- **インストールのログ**: `temp/logs/install/YYYY/MM/` のファイル（`assets/docs/file-storage.md` の「ログのファイルの形」）

段階は 4 つ。1 段階を 1 PR にし、前の段階の上に積む。段階 1〜3 は Web のインストールの結果（DB の中身・`config.inc.php`・作られるファイル・画面の文）を変えない整理で、段階 4 で CLI のコマンドを足す。

| 段階 | すること | 利用者から見た違い |
| --- | --- | --- |
| 1 | 新規インストールだけが読む SQL（`default_settings.sql`・`default_settings_custom.sql`・`sample_data.sql`）を `install/sql/` から `manager/includes/setup/` へ移す。上書きで更新したサイトに残る古い場所のファイルを、マイグレーションで消す。比べるための道具（DB の中身の書き出し・設定を保存しないインストール）を足す | なし（`install/sql/` が無くなる） |
| 2 | 実行の段の新規インストールの並びを `EvoSetup::install()` へ寄せ、インストールのログを `EvoInstallLog` へ移す。Web の実行の段は、セッションの値を渡して出来事を画面に出すだけになる | なし |
| 3 | DB への接続・照合順序の一覧・DB 名と接頭辞の確かめ・DB の作成・接頭辞の重複の確かめ・事前の確かめとディレクトリの用意・管理者の値の確かめを、新しいクラス `EvoInstallPreflight` へ移す。Web の接続と事前の確かめの画面は、これを呼ぶ | 接頭辞に英数字と `_` 以外を入れると、接続の画面で止まる（今は通ってしまい、表の一覧などの処理が使えないサイトになる） |
| 4 | `php evo.php install` を足す。インストール前のサイトで、ほかのコマンドが何も出さずに終了コード 0 で終わる不具合も直す。検証環境の `setup-site.js` の既定を CLI のインストールにする | CLI だけで新規インストールできる |

段階 4 のあとの例（Docker の開発環境。DB の値は `compose.yml` の環境変数 `DB_HOST` などから入る）:

    read -rs EVO_ADMIN_PASSWORD; export EVO_ADMIN_PASSWORD
    docker compose exec -e EVO_ADMIN_PASSWORD app php evo.php install --admin-user=admin --admin-email=admin@example.com --site-url=http://localhost/ --base-url=/

## Progress

- [x] (2026-12-22) 調査（Web のインストールで行う処理の洗い出し、CLI の起動の道筋、検証の道具）、計画の作成。入口の決まりは推奨の案で書き、Decision Log の「本人に聞くこと」に並べた
- [x] (2026-12-22) 本人の答え（Q1〜Q6）は記録が無い。推奨の案で作り、PR 4（#2375）の「備考」に確認待ちと書いてマージされた。推奨と違う答えがあれば、段階 4 の Concrete Steps と Validation の該当の行だけを書き換える（段階 1〜3 は答えに依らないので、答えを待たずに進めてよい）
- [x] (2026-12-22) 段階 1: 初期データの SQL を移す（PR 1。ブランチ `refactor/485-install-sql-to-core`）。SQL の移動・古い場所を消すマイグレーション（`20261222_100000_remove_install_sql_files`）・比べる道具（`data-snapshot`・`--no-settings`）。基準は main（adf4306fd）で取り、検証の表の A〜H を通した（A・B・H は基準との差が新しいマイグレーションの記録の 1 行だけ。Surprises）。PHPUnit（7.4・8.5）474 件、`.github/scripts/*.php` 0 件、PHP の警告 0、配布 zip +1,020 バイト、`release-archive-check.sh` 0 件
- [x] (2026-12-22) 段階 2: 新規インストールの並びとインストールのログをコアへ（PR 2。ブランチ `refactor/485-install-steps-to-core`）。`EvoInstallLog`・`EvoSetup::install()` と新規インストールだけの手順 7 つ・`EvoDbTables::listNames()`。Web の実行の段は、アップデートと新規の出来事の出し方を 1 つにまとめた。検証の表の A〜G を通した（A・B・G は基準との差が段階 1 のマイグレーションの記録の 1 行だけ（段階 2 はマイグレーションを足していない）。結果の画面の HTML（CSRF の値を除く）とインストールのログの文の並びが main と同じ。C は画面・残る表（`modx_site_content` だけ）・`config.inc.php` が無いこと・ログが main と同じ。E・F は `verify-upgrade` が通り、main との差が段階 1 のマイグレーションの 1 本だけ。G は PHP 7.4 + MySQL 5.7 で取り直した main と A・C が同じ）。表に無い場面として、サンプルの SQL の失敗（`sample_data.sql` に無い表への INSERT を足す）も 7.4 + 5.7 で main と画面・ログ・DB が同じ。PHPUnit（7.4・8.5）474 件、`.github/scripts/*.php` 0 件、PHP の警告 0、配布 zip は段階 1 から +1,561 バイト（main から +2,581）、`release-archive-check.sh` 0 件
- [x] (2026-12-22) 段階 3: 事前の確かめと DB の準備をコアへ（PR 3。ブランチ `refactor/485-install-preflight`）。`EvoInstallPreflight`（計画のメソッドと `passwordProblem()`。Surprises）。自己レビューで、`createDatabase()`・`databaseState()` が頭で名前を確かめる（通らなければ `InvalidArgumentException`）、`createDatabase()` の文字セットを照合順序から作る、`connect()` が DB 名を空にする、を直し、`databaseState()`・`createDatabase()` の単体テストを仮の `db()` で足した。`release-required-files.txt` に `install_log.class.inc.php`・`install_preflight.class.inc.php` を足した。Web の接続のテスト 2 つ・事前の確かめ・`isUpGradeable()`・`installerAdminPasswordError()` はこれを呼ぶ。検証の表の A〜M を通した（A・B は基準との差が段階 1 のマイグレーションの記録の 1 行だけ。C・D・E・F・G・I・J・K・L は main（adf4306fd）の画面と並べて同じ。H は DB 名の誤りが main と同じ文、接頭辞 `my-site_` が新しい文で DB は変わらない、空の接頭辞は main と同じく通る（本人の決定。D14）。J は作られたディレクトリと権限も main と同じ。L はアップデートの画面と事前の確かめの行が main と同じで、Web のアップデーターを最後まで通して `verify-upgrade` が通る。M は PHP 7.4 + MySQL 5.7 で A・D・I が main と同じ）。PHPUnit（7.4・8.5）532 件、`.github/scripts/*.php` 0 件（`element-version-lint.php` は release のタグを読む検査で、検証のコンテナからは作業ツリーの git のタグを読めず動かしていない。段階 3 は要素の版に触れていない）、PHP の警告 0、配布 zip は段階 2 から +2,305 バイト（main から +4,983。自己レビューの直しのあと。計画の目安の +2 KiB を 257 バイト超えるのは、名前の確かめを足したクラスの増え）、`release-archive-check.sh` 0 件（22 パス）。直しのあと E・F・G・H を main と並べ直し、A・B の基準との差も変わらないことを確かめた
- [x] (2026-12-22) 段階 4: `php evo.php install`（PR 4。ブランチ `feat/485-cli-install`。#485 を閉じる）。Q1〜Q6 は本人の答えがまだ無いので推奨の案で作った。答えで変わる決まり（オプションの名前・環境変数・既定値・必須か）は `cli-helpers.php` の `cli_install_values()` の 1 か所にあり、読み取り・足りない値・環境変数との違いの警告・使い方の文はここから作る（状態ごとの終了コードは `install.php` の `install_report_installed()`、フラグは `cli_install_flags()`）。入口（`EVO_CLI_INSTALL`・`init::in_installer()`。D7 の grep で印の場所はほかに増えていなかった）、`gotoSetup()`・`ex_dbapi.php` の CLI の分かれ道、出来事の出し方の移動（`cli_print_setup_event()`・`cli_print_htaccess()`・`cli_print_sql_errors()`）、`commands/install.php`、`InstallArgsTest`（26 件）、`setup-site.js` の既定の CLI と `--web`、夜間の検証の配布 zip の脚に `--web`、ドキュメント。検証の表の A〜AC を通した（Surprises の段階 4 の項）。PHPUnit（7.4・8.5）558 件、`php -l`（7.4・8.5）、`.github/scripts/*.php` 0 件（`element-version-lint.php` は git のある `composer:2` のコンテナで流した）、PHP の警告 0（app の 3 つのコンテナのログとインストールのログ）、配布 zip は段階 3 から +11,123 バイト（main から +16,106。計画の目安の +12 KiB 前後）、`release-archive-check.sh` 0 件（22 パス）
- [x] (2026-12-23) PR 4 のマージのあと、「ExecPlan の実装と検証が完了した」ことを告げ、本人の確認のあとで `.agent/PLANS.md` の「完了処理プロトコル」に従う

## Surprises & Discoveries

行番号は adf4306fd（main。#2353 の PR #2370 のマージ）のもの。

- **インストール前のサイトで `php evo.php <コマンド>` を動かすと、何も出さずに終了コード 0 で終わる。** `config.inc.php` が無いと、`DocumentParser` の読み込み（`ex_dbapi.php:9-16`）が `gotoSetup()`（`document.parser.class.inc.php:6703-6721`）を呼ぶ。CLI の `SCRIPT_NAME` は `/evo.php` なので、`install/index.php` があれば `header('Location: ...')`（CLI では何もしない）のあと `exit()`、無ければ `exit('Not installed.')` で、どちらも終了コード 0。検証用のイメージで作業ツリーを `config.inc.php` 無しでマウントし、`php evo.php help` と `php evo.php db:tables` がどちらも出力なしの `exit=0` になることを確かめた。`php evo.php install` を足すには、この道を通らないようにする必要がある（段階 4、D6）。同じ形で、DB に接続できないときの `exit('Cannot access db ...')`（`ex_dbapi.php:28-31`）も CLI では終了コード 0 になる（コードを読んで確かめた。D8）。`assets/docs/core-issues.md` に書いた。
- **`evo()->config()` は、`MODX_SETUP_PATH` が無いと DB の設定を読みに行く**（`document.parser.class.inc.php:7048-7056`）。Web のインストーラーは `install/index.php:15` で `MODX_SETUP_PATH` を決めているので、表が無い間も読まない。CLI のインストールはこの定数を持たないので、表を作る前に設定を読もうとして、無い表への問い合わせになる。同じ印は `DocumentParser` の作り（`:242`、エラーの受け手を付けるか）とシステムログの片付け（`logger.class.php:127`）にもある（D7）。
- **CLI では、PHP の警告が捨てられる。** `DocumentParser::phpError()` は CLI なら何もせずに `true` を返す（`document.parser.class.inc.php:6371-6374`）。Web の実行の段は、独自のエラーの受け手でインストールのログに書く（`install/instprocessor.php:27-91`）。CLI のインストールでも同じ受け手を付けないと、警告が残らない（D5）。
- **システムログ（`evo()->logEvent()`）は、設定が空で DB につながっていると、設定を読みに行く**（`traits/document.parser.subparser.trait.php:136-145`）。表を作る前の CLI のインストールでは使えない。Web と同じインストールのログに書く（D5）。
- **Web の新規インストールは、リクエストのホストからサイトの URL（`fixed_site_url`）を入れる**（`install/instprocessor.php:233-241`）。CLI の起動（`manager/includes/cli/bootstrap.php:29-31`）は `HTTP_HOST` を `localhost` に決め打ちするので、同じ処理を通すと `http://localhost/` が入ってしまう。CLI は `--site-url` を渡したときだけ入れる（D9）。
- **Web の新規インストールは、既定で同梱の要素をすべて入れる。サンプルサイトを選ばなくても、サンプルだけの要素（`installSet` が `["sample"]` のテンプレート `bootstrap`・TV `documentTags`）も入る。** オプション画面のチェックの初めの値は `EvoSetup::selectedByDefault()`（新規では常に真。`install/actions/options.php:363, 376-382`）で、画面の JS はサンプルを選んだときにサンプルの要素を選んだまま動かせなくするだけ（`install/tpl/options.tpl:121-133`）。CLI の既定もこれに合わせる（Q6）。
- **接続の画面の初めの値は、環境変数 `DB_HOST`・`DB_USERNAME`・`DB_DATABASE`・`TABLE_PREFIX` から入る**（`install/actions/connection.php:9-23`）。`config.inc.php` の雛形（`manager/includes/setup/config.inc.tpl`）も、実行のたびに同じ名前（と `DB_PASSWORD`・`DB_CHARSET`）を `env()` で読み、ファイルに書いた値より優先する。CLI もこの名前を使う（Q1）。`.env` は CLI の起動でも読まれる（`initialize.inc.php:17-22`）。
- **Web は接頭辞の文字を確かめていない。** `connection.databasetest.php:158-161` は末尾の `_` をそろえるだけで、`-` や `$` も通る。空の接頭辞は、実行の段の `validateSessionValues()`（`install/functions.php:588-620`）が「セッションが無い」として止める。表の一覧の部品 `EvoDbTables` は `[0-9A-Za-z_]` の名前しか扱わない（`db_tables.class.inc.php:10`）ので、ほかの文字の接頭辞で入れたサイトは、バックアップなどの画面が表を見つけられない（D14）。
- **`config.inc.php` があって DB が空のサイトは、Web のインストーラーで先へ進めない。** `managerConfigInstalled()` が真なので入口がログインを求め（`install/functions.php:198-205, 419-427`）、DB が空なのでログインできない。検証の `setup-site.js` も、この状態なら止まる（`.github/validation/setup-site.js:66-82`）。CLI では「途中まで入ったサイト」として、何も変えずに止める（Q4）。
- **新規インストールだけが読む SQL の 3 つは、1.0.17J〜1.3.3J の全リリースに入っている**（`git cat-file -e <tag>:install/sql/<名前>` で全タグを確かめた。1.0.16J 以前は別の名前）。上書きで更新したサイトには、古い場所に残る（段階 1 で消す）。
- **`install/installProc.inc.php` というファイルは無い。** `installProc.inc.php` は、事前の確かめ（`summary.php:221-224`）が `temp/cache/` に書く印で、管理画面のログインを 5 分止める（`accesscontrol.inc.php:176-205`）。実行の段の後片付け（`EvoSetup::cleanupCaches()`）が消す。CLI のインストールは 1 つのプロセスで終わるので書かない（D19）。
- **システム設定の保存に、インストールに要る副作用は残っていない。** 保存（`manager/processors/save_settings.processor.php`）がするのは、ファイルの置き場所（`content/images`・`files`・`media`）・エクスポート先・スナップショットの置き場所のディレクトリを作ること（`:38-66`。どれも事前の確かめが同じ既定の場所に作る）、`config.inc.php` を 0444 にすること（実行の段が 0404 にする）、`.htaccess`（実行の段が置く）、`settings_version` を本体の版にすること。`settings_version` が `'0'` のままでも公開側は 200 で、管理画面が初めのログインでシステム設定へ案内するだけ（`manager/actions/main/welcome.static.php:15-20`）。「設定を一度保存する」はインストールの完了の条件ではない。CLI も Web と同じく `'0'` のまま残す。
- **今の比べる道具（`upgrade-fixture.js snapshot`）は、表の列と索引だけを比べ、行の中身を比べない。** 「Web のインストールの結果が変わらない」を確かめるには、行の中身を書き出す道具が要る（段階 1、D17）。`setup-site.js` はインストールのあとシステム設定を保存する（`settings_version` などが変わる）ので、保存しないで止める指定も要る。
- **（段階 1）新規インストールの結果は、基準（main）とマイグレーションの記録の行だけが違う。** 新規インストールは本体のマイグレーションをすべて適用済みとして記録する（`markAllApplied()`）ので、段階 1 で足した `20261222_100000_remove_install_sql_files` の行（`migrations	applied_at=<time>	id=20261222_100000_remove_install_sql_files`）が増える。段階 2 以降も、基準との `diff` はこの 1 行（とその段階で足したマイグレーションの行）を除いて 0 を期待する。サンプルあり・PHP 7.4 + MySQL 5.7 でも同じ
- **（段階 1）`data-snapshot` で伏せる値は、計画の 3 つのほかに「数字だけの文字列で、`--since` からの時刻」が要った。** `system_settings` の `recent_update` が UNIX 秒を文字列で持つ。足したあと、同じ main のコードで 2 回入れて差 0 を確かめた（サンプルなし・ありとも）。`site_modules.guid` などは毎回同じで、伏せなくてよかった。サイトの URL（`fixed_site_url`）は伏せないので、比べる 2 つは同じアドレスで入れるか、アドレスを置き換えて比べる（段階 1 では並走のためアドレスを分け、`sed` で置き換えて比べた）
- **（段階 1）1.0.20J〜1.2.6J から上げたサイトでは、`install/sql/` が消えずに残る。** これらの版は `install/sql/fix_settings.php` も配布していて、どの `EvoRetiredFiles` の組にも入っていない。1.2.6J のフィクスチャに古い `install/sql/` の 5 つを置いて `migrate` で上げ、`create_tables.sql`（組 `setup_files_2352_install`）と 3 つ（`install_sql_485`）が消え、`fix_settings.php` だけが残って、どちらのログも `folder_kept: true` になることを確かめた。設定の確認の「残っているファイル」にも出ない。この計画では扱わない
- **（段階 1）基準のファイルは、作業用の場所（リポジトリの外）の `refs/` に置いた**（`ref-base.*`・`ref-sample.*` は mariadb:11 + PHP 8.4、`h-ref-base.*`・`h-ref-sample.*` は MySQL 5.7 + PHP 7.4。`.tsv`・`.config`・`.files`・`.installlog`）。作業用の場所なので消えていたら、「基準の取り方」で取り直す
- **（段階 2）`EvoDbTables::names()` は、問い合わせに失敗すると `messageQuit()` で止まる**（`db()->query()` の第 2 引数が既定の真）。計画の「`names()` は `listNames()` の `?? []`」にすると、バックアップの画面などで失敗が空の一覧に化けて黙るので、`names()` の動きは変えず、内部の `query()` に止めるかどうかの引数を足して、`listNames()` だけが止めずに null を返す形にした
- **（段階 2）D23 の要確認（`SHOW TABLE STATUS` の重さ）は、差が見えなかった。** 場面 C（失敗のあと表を片付ける。一覧を 2 回読む）の、インストーラーを通す時間（ブラウザーの操作を含む）は main 5.9 秒・段階 2 5.7〜5.8 秒
- **（段階 2）計画のファイルの一覧に無い 3 か所が、新規インストールの並びを `install/instprocessor.php` と書いていた。** `assets/docs/element-manifest.md`（要素の入れ方の段落）、`install/setup.info.php` の冒頭のコメント（実行の段が `$elementPlan` を読むと書いていた。もう読まない）、`manager/includes/log_file.class.inc.php` の冒頭のコメント（インストールのログの書き手）。古いままにしないよう、同じコミットで直した。`assets/docs/migrations.md` の「DB の既定の文字セット」の節も、移した関数の名前（`prepareDatabaseDefaultForInstall()` → `EvoSetup::prepareDatabaseDefault()`）を直した
- **（段階 2）サンプルの SQL の失敗の文は、main ではエラーと SQL を `hsc()` を通さずに出していた**（テーブルの作成の失敗の文は通していた）。同じ関数（`render_sql_errors()`）で出すようにしたので、どちらも通る。画面に見える文は同じ（`<b>&x</b>` を含む INSERT で確かめた。`strip_tags()` のあとの `&` が `&amp;` になるだけ）
- **（段階 3）事前の確かめの `mkd()` は、空の `index.html` を書いた戻り値（0）を失敗と読んでいた。** `file_put_contents($path . '/index.html', '')` は 0 を返すので、`temp/cache/` が無いときは作れたのに「`checking_if_cache_exist`」の失敗の行が出て、`index.html` の `chmod 0666` も一度も通っていなかった（作られる `index.html` は umask のまま 644。基準の `.files` も 644）。`temp/cache/` は画面を開く前に `DocumentParser` が作るので、ふつうは当たらない。`prepareDirectories()` は作ったかをディレクトリの有無で見て、`index.html` は今と同じく `chmod` しない（権限を変えないため）。ディレクトリを作れなかったときは、PHP の警告の代わりに `failed` に入れて画面に出す
- **（段階 3）Web は管理者のログイン名をサーバー側で確かめていない**（空の名前は実行の段の `validateSessionValues()` で止まる）。`adminProblem()` はログイン名 → メール → パスワードの順に見るので、Web の `installerAdminPasswordError()` がこれを呼ぶと、名前が空のときにパスワードの文が出なくなる。パスワードだけを見る `passwordProblem()`（`EvoPasswordPolicy::check()` の理由をそのまま返す）を分けて Web はこちらを呼び、`adminProblem()` も中でこれを使って `password_` を付ける
- **（段階 3）照合順序の一覧に入るかの決まりは、`_general_c`・`_unicode_c`・`_bin` を含む名前で、`utf8mb4_unicode_520_ci`・`utf8mb4_0900_ai_ci` は入らない**（main と同じ。単体テストに書いた）。`isInstallableCollation()` は CLI の `--collation` にも使うので、`utf8` で始まり英数字と `_` だけの名前、も条件に足した（`SHOW COLLATION LIKE 'utf8%'` の結果には影響しない）。画面に渡す JS は、文字列をつないだオブジェクトから `js_value()` の配列にした（選択肢の値と並びは main と同じ）
- **（段階 3）`prepareDirectories()` を先にまとめたので、ディレクトリを作れなかったときのパスの表示（`echo_failed($path)`）は、確かめの行の間でなく行の前に出る。** 行の並びと文は main と同じ
- **（段階 3）main の画面と並べるための main の作業ツリーを `git archive` で作ると、`content/.gitignore`（export-ignore）が入らない。** `.files` を並べると、この 1 行だけが違う（基準の `refs/` は `git worktree` で取ったので入っている）。インストールのログのファイルの名前は PHP の時刻（Asia/Tokyo）、コンテナの `date` は UTC なので、ログは名前の日付でなく `temp/logs/install/*/*/install-*.php` で読む
- **（段階 3）画面を並べる道具は、作業用の場所の `tools/` に置いた**（`installer-probe.js`: 接続・DB のテスト・次へ・事前の確かめの画面の文を JSON で出す。`compare.sh`: 2 つの環境に同じ引数で流して diff。`capture.sh`: `setup-site.js --no-settings` で入れて基準と同じ形で書き出して比べる。`reset-env.sh`: DB と検証で作られた `config.inc.php`・`.htaccess` を消して立て直す。`web-upgrade.js`: Web のアップデーターを最後まで通す）。段階 4 の Y・AA でも使う
- **（段階 3）`.github/scripts/release-required-files.txt` に、段階 2・3 のクラス（`install_log.class.inc.php`・`install_preflight.class.inc.php`）が無かった。** どちらも `install/functions.php` が読み、無いと Web のインストーラーが動かない。本人の決定で段階 3 で足した
- **（段階 4）A・B は基準（`ref-base.*`・`ref-sample.*`）と DB の行・`config.inc.php`・ファイルと権限・`.htaccess` が同じ。** インストールのログの文の並びも、EvoSetup が書く行は同じで、違うのは前後の行（Web の `Installation processor invoked`・`Session validation succeeded`・`Database setup started`・`Installation processor finished` に対し、CLI は `Installation started (CLI)`・`Installation finished (CLI)`）だけ。Y（`--web`）は 4 つとも基準と同じ
- **（段階 4）AB の PHP 7.4 + MySQL 5.7 の基準（`h-ref-*`）は作業用の場所から消えていた。** 取り直す代わりに、同じ環境（7.4 + 5.7、段階 4 のコードの別の作業ツリー）で `setup-site.js --web --no-settings` の結果を基準にして CLI と比べ、A・B とも DB の行・`config.inc.php`・ファイルが同じ（Web が main と同じことは段階 3 の M で確かめている）。D・V も 7.4 + 5.7 で通った
- **（段階 4）C のスモークは、システム設定を保存していないサイトでは、ツリーの開閉の 3 件が落ちる。** main の Web のインストール（`--web --no-settings --sample`）でも同じ 3 件が落ちるので、CLI の違いではない（スモークは設定を保存したサイトを前提にしている）。設定まで保存する Z（`setup-site.js --sample --editor` → `ci-verify.sh`）はスモークを含めて通る。C のほかの確かめ（公開側 200、`health:check`、`0 pending`、`Nothing to migrate.`）は B のあとで通った
- **（段階 4）計画の L の準備（段階 2 の C の DB。中身の無い `modx_site_content (id int)` が残る）は、CLI でも Web でも入らない**（初期設定の INSERT が列の数の違いで失敗する。P と同じ）。「途中で止まった残り」が入ることは、入れたあとの表をすべて空にし（`TRUNCATE`）、`config.inc.php` を退避して確かめた（`--check` は `has only empty tables ... They are used as they are`、入れると終了コード 0）
- **（段階 4）`docker exec` の外で見る終了コードは、やはり揺れる。** 同じ呼び出しで、中の `bash` では 1、外の `$?` では 0 になった。終了コードはすべて、コンテナの中の `bash -c '...; echo "exit=$?"'` で見た（作業用の場所の `s4/evo.sh`）
- **（段階 4）`--check` は何も作らないので、`EvoInstallPreflight::checks()` の「〜があるか」の行は、まだ入れていない作業ツリーでは落ちる**（`temp/export/` などは、事前の確かめの画面を開くまで無い）。CLI の行にするところ（`cli_install_check_rows()`）で、`prepareDirectories()` が作るものに限り、いちばん近いある親に書き込めるなら `will be created` の行で通す。`--check` を付けないときも、確かめ（何も作らない）→ DB の作成 → `prepareDirectories()` → 作れるとみなさずに `checks()` を確かめ直す、の順で、Web の「用意 → 確かめ」と同じ結果になる
- **（段階 4）DB を作る N・M は、Docker の検証環境では D12 の警告も出る**（環境変数 `DB_DATABASE=evodb` と `--db-name` が違う）。M で入れたサイトは、`config.inc.php` が実行のたびに `DB_DATABASE` を優先して空の `evodb` を見るので、続けて `install` を流すと「`config.inc.php` はあるが必須の表が欠ける」で止まる。警告のとおりの動き
- **（段階 4）`gotoSetup()` と `ex_dbapi.php` の接続の失敗の CLI の分かれ道は、単体テストにしていない。** どちらも `exit(1)` でプロセスを終えるので、PHPUnit の中で呼ぶとテストの実行ごと終わる（`tests/bootstrap.php` の決まり）。どちらも `DocumentParser` を作る途中（`ex_dbapi.php` の読み込み）で通り、DB と設定ファイルの状態に頼るので、`@runInSeparateProcess` でも組み立てられない。検証の表の V（設定ファイルが無い）と W（DB を止める）で、標準エラーの文と終了コード 1 を確かめた
- **（段階 4）表の無い DB で `php evo.php db:tables` などを動かすと、`Error` とだけ出て終了コード 0 になる**（`messageQuit()` の CLI の扱い。J の確かめの途中で見た）。この計画の前からの動きで、触っていない
- **（段階 4）実行するユーザーの確かめ（D11）は、`system-upgrade.php` の中の確かめと同じ中身を `cli_owner_problem()` として `cli-helpers.php` に置き、`install` だけが呼ぶ。** `system-upgrade.php` は段階 4 のファイルの一覧に無いので替えていない（同じ確かめが 2 か所にある）。R（`-u root`）で止まり、root の持ち物のファイル・ディレクトリが 1 つもできないこと（AC）、X（`-u $(id -u)`）で入ることを確かめた
- **`EvoSqlParser::intoDB()` は、DB の版が 5.0 より古いと `exit()` で終わる**（`sql_parser.class.inc.php:41-43`。CLI では終了コード 0）。動作要件（MySQL 5.7 以上）より古い DB では接続の確かめを通らないので、この計画では触らない。

## Decision Log

### 本人に聞くこと（2026-12-22。推奨の案で計画を書き、答えを待たずに段階 1〜3 を進める）

段階 4 の入口の決まり。どれも、あとから変えると、CLI を使うスクリプト（CI・Docker の手順・AI のエージェント）を書き直すことになる。

**Q1. 値の渡し方（オプションと環境変数の名前）**

推奨 (a): DB のパスワードと管理者のパスワードは、オプションでは受けない（シェルの履歴とプロセスの一覧に残るため）。DB の値は、`config.inc.php` が実行のたびに読む環境変数と同じ名前で受ける。

    php evo.php install \
      --db-host=db --db-name=evodb --db-user=user \
      --admin-user=admin --admin-email=admin@example.com \
      [--table-prefix=modx_] [--collation=utf8mb4_general_ci] [--language=ja] \
      [--sample-data] [--site-url=https://example.com/] [--base-url=/] [--check]

| 値 | オプション | 環境変数（オプションが無いとき） |
| --- | --- | --- |
| DB のホスト | `--db-host` | `DB_HOST` |
| DB の名前 | `--db-name` | `DB_DATABASE` |
| DB のユーザー | `--db-user` | `DB_USERNAME` |
| DB のパスワード | 受けない | `DB_PASSWORD`（空のパスワードは、空の値で置く） |
| 接頭辞 | `--table-prefix` | `TABLE_PREFIX` |
| 管理者のパスワード | 受けない | `EVO_ADMIN_PASSWORD`（読んだら消し、子のプロセスへ渡さない） |

順は「オプション > 環境変数（`.env` を含む）> 既定値」。Docker では `compose.yml` が `DB_HOST` などを決めているので、管理者の 3 つだけで動く（上の Purpose の例）。

- (b) Issue の例の名前（`MODX_DB_PASSWORD`・`MODX_ADMIN_PASSWORD`・`--db-prefix`）。`config.inc.php` が読む `DB_PASSWORD` と別の名前が増え、インストールのときと動かすときで名前が 2 つになる
- (c) パスワードもオプションで受ける（`--db-password=...`）。手軽だが、履歴とプロセスの一覧に残る

**Q2. 設定ファイル（`--config=<ファイル>`）を作るか**

推奨 (a) 作らない。DB の値は、`.env`（サイトの直下。CLI の起動でも読まれる）か環境変数に書ける。管理者の値は 3 つだけなので、オプションと環境変数で足りる。設定ファイルを足すと、読む順（オプション・環境変数・ファイル）と、ファイルの形の決まりが増える。

- (b) JSON のファイル（Issue の例の形。`"password_env": "EVO_ADMIN_PASSWORD"` のようにパスワードは環境変数の名前を書く）
- (c) PHP の配列を返すファイル

注意（推奨の案でも書く）: 管理者のパスワードは `.env` に書かない。`.env` はサイトの直下にあり、Web から開けないことを `.htaccess` に頼る（`assets/docs/file-storage.md` の決まり 5）。

**Q3. 必須の値と既定値**

推奨 (a):

- 必須（オプションか環境変数のどちらかで）: DB の名前・DB のユーザー・DB のパスワード・管理者のログイン名・メール・パスワード
- 既定値: DB のホスト `localhost`、接頭辞 `modx_`、照合順序 `utf8mb4_general_ci`、管理画面の言語 `ja`、サンプルサイトなし

DB のホスト・接頭辞・照合順序・サンプルなしは、Web の画面の初めの値と同じ。管理者のログイン名は、Web の初めの値（`admin`）を既定にしない（推し量られやすい名前を、画面で見せずに使わないため）。言語は、Web はブラウザーの言語で決まるが CLI には無いので、この版の利用者の多くに合う `ja` を既定にする（英語は `--language=en`）。

足りないときの例（何も変えずに終了コード 1）:

    Missing values: --db-name (or DB_DATABASE), --admin-user, EVO_ADMIN_PASSWORD
    Nothing was changed. See php evo.php install --help.

- (b) 言語の既定を `en`（Web がブラウザーの言語を読めないときと同じ）
- (c) 管理者のログイン名の既定を `admin`（Web の初めの値と同じ）

**Q4. サイトの状態ごとの扱い**

推奨の表（「設定ファイル」は `manager/includes/config.inc.php`、「インストール済みの印」はその中の `$lastInstallTime`）:

| サイトの状態 | CLI の扱い | 終了コード |
| --- | --- | --- |
| 設定ファイルが無い（または印が無い仮の中身）、DB が無い | DB を作ってから入れる（Web と同じ。`Created database evodb (utf8mb4_general_ci)`） | 0 |
| 設定ファイルが無い、DB はあるが接頭辞の表が無い | 入れる | 0 |
| 設定ファイルが無い、接頭辞の表があり、どれも空（前のインストールが途中で止まった残り） | 入れる（Web と同じ。表は `CREATE TABLE IF NOT EXISTS` でそのまま使う） | 0 |
| 設定ファイルが無い、接頭辞の表に行がある | 止める（`Table prefix modx_ is already used in database evodb. ...`）。何も変えない | 1 |
| 設定ファイルに印があり、DB に必須の表がそろい、アップデート待ちでない | `Already installed (database evodb, table prefix modx_). Nothing was changed.` | 0 |
| 設定ファイルに印があり、必須の表がそろうが、アップデート待ち | `Already installed, but the update has not been completed. Run php evo.php migrate.`。何も変えない | 1 |
| 設定ファイルに印があるが、DB につながらない・必須の表が欠ける | 途中まで入ったサイトとして止める（`manager/includes/config.inc.php exists, but ... Remove it to install again, or restore the database.`）。何も変えない | 1 |

聞きたいのは 2 点:

- DB が無いときに作るか。推奨は作る（Web と同じ。DB のユーザーに作る権限が無ければ `Could not create database evodb: <エラー>` で止まる）。(b) 作らずに止める（打ち間違えた名前で DB が増えない）
- インストール済みで正常なときの終了コード。推奨は 0（同じコマンドを 2 回流しても失敗にならない。CI や `setup-site.js` の「入っていれば飛ばす」が書きやすい）。(b) 1（入れたつもりで別のサイトに向けていたことに気づける）。(c) 専用の 2

`--force`（既存の表を消して入れ直す）は作らない（Issue の「初版から DB を壊す動きにしない」）。

**Q5. 出力と終了コード**

推奨 (a): `php evo.php migrate` と同じく、手順ごとに英語の 1 行を標準出力へ、警告とエラーは標準エラーへ。終了コードは 0（入れた・入っていた・`--check` が通った）と 1（それ以外すべて）だけ。`--check` は作る（入れる前の確かめだけを行い、DB もファイルも変えない）。JSON の出力（`--format=json`）は今回作らない（`migrate` にも無い。作るなら `migrate` と一緒に形を決める）。

    $ php evo.php install --check --admin-user=admin --admin-email=admin@example.com
    [OK] PHP 8.4.27 (mysqli, mbstring)
    [OK] temp/, temp/cache/, temp/export/, temp/backup/ are writable
    [OK] content/ is writable
    [OK] manager/includes/config.inc.php can be written
    [OK] Database server db (MariaDB 11.4.4)
    [OK] InnoDB is available
    [OK] Database evodb exists (table prefix modx_ is free)
    [OK] Collation utf8mb4_general_ci
    [OK] Administrator password
    Ready to install.

    $ php evo.php install --admin-user=admin --admin-email=admin@example.com --base-url=/
    Created tables (manager/includes/setup/create_tables.sql)
    Installed default settings
    Synchronized event names
    Wrote manager/includes/config.inc.php
    Element snippet Ditto: installed (3.2.0)
    ...
    Recalculated private flags of documents
    Added mail text settings: ...
    Recorded 31 migrations
    Placed .htaccess from sample.htaccess (RewriteBase /)
    Cleared cache
    Installed MODX 1.4.0 (database evodb, table prefix modx_). Log in to manager/ as admin.

- (b) `--format=json` も足す（`{"status": "installed", ...}`。`migrate` に足すかも同時に決める）
- (c) 終了コードを分ける（2 は入力の誤り、3 はサイトの状態、4 は途中の失敗など）。今の CLI はどのコマンドも 0 と 1 だけ

**Q6. 同梱の要素の選び方と、ライセンスの同意**

推奨 (a): 要素は Web の初めの選択と同じ（すべて。サンプルだけの要素も入る。Surprises）で、選ぶオプションは作らない。ライセンスの同意のオプションも作らない（GPL は使うことに同意を求めない。Web の同意の欄は画面の慣習で、CLI のコマンドを打つことと変わらない）。

- (b) 外す要素を選べるようにする（`--skip-element=plugin:QuickManager` を何度でも）
- (c) ライセンスの同意を必須のオプションにする（`--accept-license`）

### 内部の判断（2026-12-22、計画の作成時。Claude）

- **D1. 段階の分け方と順。** 先に Web だけが使う形で処理をコアへ移し（段階 1〜3）、それぞれで Web のインストールの結果が変わらないことを確かめてから、CLI を足す（段階 4）。CLI を先に作ると、Web とコアの両方に同じ処理が並ぶ期間ができ、どちらが正しいかを比べる手段も無い。段階 2（実行の段）と段階 3（その前の画面）は、触る画面のファイルが別で、確かめる場面も別なので分ける。代わりの案: 1 つの PR にまとめる（差分が 2,000 行を超え、Web の結果が変わったときにどの移動が原因か分からない）。
- **D2. 初期データの SQL の置き場所は `manager/includes/setup/`**（#2352 で表の定義を移した場所。`.agent/plans/archive/2026-12-21-setup-files-to-core.md` の判断で「#485 で同じ所に足す」とした）。`install/` を置かずに配るサイト（Web のインストーラーを最初から公開しない運用）でも、CLI でインストールできるようにする。古い場所に残るファイルは、#2352 と同じく `EvoRetiredFiles` の一覧とマイグレーション 1 本で消す（利用者が手を入れた `default_settings_custom.sql` が消えることは、`deprecations.md` に書く）。名前と中身は変えない。
- **D3. 新規インストールの並びは `EvoSetup::install(array $options)` の 1 か所に置く**（アップデートの `upgrade()` と対）。Web と CLI の違いは、渡すオプション（管理者・言語・要素の選択・サンプル・サイトの URL・`.htaccess`）と、出来事の出し方だけにする。今の並び（`install/instprocessor.php:156-312`）と、失敗したときの止め方（SQL の失敗はこの実行で作った表だけを消して止める、設定ファイルを書けなくても先へ進めて記録はしない、サンプルの失敗はそこで止める）を、そのまま移す。止め方を変えるのはこの計画の外。
- **D4. 事前の確かめと DB の準備は、新しいクラス `EvoInstallPreflight`（`manager/includes/install_preflight.class.inc.php`）に置く。** `EvoSetup` は手順（DB とファイルを変えるもの）と並びを持ち、もう 768 行ある。確かめ（読むだけ）と準備（ディレクトリと DB を作る）は、Web の 3 つの画面と CLI の `--check` が使う別の役割なので、別のクラスにする。代わりの案: `EvoSetup` に足す（1,100 行を超え、読むだけのメソッドと変えるメソッドが混ざる）。
- **D5. CLI のインストールも、インストールのログ（`temp/logs/install/`）に書く。** システムログは、設定が空で DB につながっていると設定を読みに行く（Surprises）。書き手は `EvoInstallLog`（`manager/includes/install_log.class.inc.php`）に移し、Web の `log_install_event()` はこれを呼ぶだけにする（`install/convert.innodb.php` などの呼び出しは変えない）。PHP のエラーをログに書く受け手（`instprocessor.php:27-91`）も同じクラスへ移し、CLI のインストールでも付ける。
- **D6. CLI の入口: `install` のときだけ、起動で DB につながない。** `evo.php` がコマンドの名前を読んだ時点で `EVO_CLI_INSTALL` を決め、`ex_dbapi.php` は設定ファイルがあっても接続せず、`bootstrap.php` は `getSettings()` を呼ばない。`install` のコマンドが、設定ファイルの値（Q4 の判定）かオプションの値で自分でつなぐ。理由: 設定ファイルがあるのに DB につながらないサイト（Q4 の途中まで入ったサイト）でも、`install` が状態を説明して止まれるようにするため（起動でつなぐと `exit('Cannot access db')` で止まる）。代わりの案: `MODX_SETUP_PATH` を CLI でも決める（`install/` の場所を指す定数で、`install/` の無いサイトでは嘘の値になる）。
- **D7. 「インストールの中か」の印を `init::in_installer()` の 1 つにする。** 中身は `defined('MODX_SETUP_PATH') || defined('EVO_CLI_INSTALL')`。`MODX_SETUP_PATH` を印として見ている 3 か所（`document.parser.class.inc.php:242, 7052`、`logger.class.php:127`）と、`init::is_installing()`（`initialize.functions.inc.php:271-275`）の 1 つ目の条件を、これに替える。要確認: 段階 4 の着手時に `grep -rn "MODX_SETUP_PATH" --include=*.php manager index.php` で、印として使う場所がほかに増えていないかを見る（ファイルの場所として使う `install/` の中は対象外）。
- **D8. インストール前のサイトでほかのコマンドを動かしたら、標準エラーに `This site is not installed. Run php evo.php install (see php evo.php install --help).` を出して終了コード 1 にする**（`gotoSetup()` の CLI の分かれ道）。DB に接続できないときの `exit('Cannot access db ...')` も、CLI では標準エラーと終了コード 1 にする（同じ起動の道の、同じ種類の不具合。正常に動くサイトの動きは変わらない）。Web の動き（リダイレクト・文）は変えない。
- **D9. CLI はサイトの URL（`fixed_site_url`）を `--site-url` を渡したときだけ入れる。** 値は `init::normalize_site_url()` でそろえ、形の誤りは使い方の誤り（終了コード 1）にする。`.env` に `SITE_URL` があるときは、Web と同じく入れない（`init::env_site_url()`）。
- **D10. `.htaccess` は `--base-url` を渡したときだけ置く**（`migrate` と同じ。値の決まりは `cli_base_url_value()` を使う）。渡さなければ書き換えず、無い・規則が無いときに `migrate` と同じ警告を出す。警告の文は、あとから `php evo.php migrate --base-url=<path>` で置けることを案内する（アップデート待ちでなくても `.htaccess` の手順だけを行う。#2353）。
- **D11. 実行するユーザーが `manager/` の持ち主と違えば止める**（`system:upgrade` と同じ確かめ。`system-upgrade.php:138-148`）。CLI のユーザーで作った設定ファイル・キャッシュ・`content/` のディレクトリを、Web のユーザーが書けなくなるため。要確認: レンタルサーバー（suEXEC などで、FTP のユーザーと PHP のユーザーが同じ）では通ることを、段階 4 の検証の X の行で確かめる。
- **D12. オプションの値が、同じ値の環境変数と違うときは警告する**（例: `Warning: DB_HOST is set to db in the environment. The site will use it instead of --db-host=127.0.0.1 when it runs.`）。`config.inc.php` は実行のたびに環境変数を優先する（Surprises）ので、インストールだけが別の DB に向くことを知らせる。止めはしない。
- **D13. `EVO_ADMIN_PASSWORD` は読んだらすぐ `putenv('EVO_ADMIN_PASSWORD')` で消す**（`export:site` の `EVO_EXPORT_BASIC_AUTH` と同じ）。DB のパスワードは、同じプロセスの中で `config.inc.php` を読むときに要るので消さない。
- **D14. 接頭辞は英数字と `_` だけにする（Web も CLI も）。** 末尾の `_` のそろえ方（無ければ足す）は今の Web と同じ。空の接頭辞は、接続の画面では今の Web と同じく通す（2026-12-22 本人の決定。Web は今までどおり実行の段の `validateSessionValues()` で止まる。CLI での扱いは段階 4 で決める）。Web の接続の画面には、DB 名の誤りと分けた文（新しい言語のキー `status_failed_invalid_table_prefix`。`install/langs/en.php`・`ja.php`）を出す。既存のサイトの接頭辞には触れない（新規インストールの入力だけ）。
- **D15. `install/` が残っていても消さない。** 入れたあと、標準出力に `Note: install/ is still there. Remove it if you do not use the web installer.` を 1 行出す（`health:check` の `[INFO] Install directory` と同じ考え）。インストール済みのサイトの `install/` は管理画面のログインを求めるので、残っても入れ直しには使えない。
- **D16. `setup-site.js` の既定を CLI のインストールにし、`--web` で Web のインストーラーを通す。** CLI のコマンドが無い版（古い版を比べるために入れるとき）では、黙って Web に切り替えず、`--web` を付けるよう案内して止める。夜間の検証（`.github/workflows/nightly-validation.yml`）は、install-smoke の 2 つの脚（standard・lower-bound）を CLI、配布 zip の脚を `--web` にする（利用者に近い配布物で Web のインストーラーを通し、CLI も 2 つの PHP と DB の版で通す）。システム設定の保存は、どちらの道でも今までどおり行う（`--no-settings` で省く）。
- **D17. Web の結果を比べる道具を段階 1 で足す。** `upgrade-fixture.js` に `data-snapshot <out> [--since=<UNIX 秒>]`（接頭辞の表の行の中身を、1 行 1 行の TSV に、毎回変わる値を伏せて書く）、`setup-site.js` に `--no-settings`（インストールのあと、システム設定を保存しない）。基準は main（adf4306fd）で取り、各段階で `diff` する。
- **D18. ブランチと PR。** 段階 1〜3 は Issue に紐づけないブランチから出し、本文は `Refs #485`。段階 4 だけ、`gh issue develop` で紐づけ済みのブランチ `feat/485-cli-install`（この計画のコミットもここ）から出し、`Closes #485`。紐づいたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため。前の段階がマージされる前は、その段階のブランチを base にする。
- **D19. CLI は `installProc.inc.php` を書かない**（Surprises。1 つのプロセスで終わり、途中で管理画面にログインされる間が無い）。`EvoSetup::cleanupCaches()` は、あれば今までどおり消す。
- **D20. CLI の `--language` は、管理画面の言語ファイル（`manager/includes/lang/<コード>.php`。`evo()->languageFile()`）がある言語だけを受ける。** Web は `install/langs/` の言語（`en`・`ja`）から選び、その値を管理画面の言語にしている。どちらも今は `en`・`ja` で同じ。
- **D21. 「Web のインストールの結果が変わらない」の範囲**: DB の行の中身、`config.inc.php`、作られるディレクトリとファイル（名前と権限）、`.htaccess`、画面に出る文（結果の画面と事前の確かめの画面の行）。インストールのログは、書く文の並びが同じことを見る（時刻は比べない）。
- **D22. `migrate.php` の出来事の出し方（`migrate_print_event()`・`migrate_print_htaccess()`）は、段階 4 で `cli-helpers.php` の `cli_print_setup_event()`・`cli_print_htaccess()` へ移し、`install` と共有する。** 新規インストールだけの出来事（`default_settings`・`site_url`・`sample_data`・`cleanup_tables` など）は同じ関数に足す。`migrate` の出力は変えない。
- **D23. 表の一覧は `EvoDbTables` に寄せる。** `install/functions.php` の `prefixedTables()` は `EvoDbTables::names()` と同じ問い合わせの重複なので、読めないときに null を返す `listNames()` を `EvoDbTables` に足して使う。`EvoDbTables` は `db()->dbase` と `db()->table_prefix` を使う（`db_tables.class.inc.php:133-150`）。Web のインストーラーが決める `dbname` は `dbase` の参照（`extenders/dbapi/mysqli.inc.php:46-47`）なので、同じ値になる。要確認: `SHOW TABLE STATUS` は `SHOW TABLES` より重い（表ごとの大きさを数える）。インストールの前後で 1 回ずつなので問題ないと見るが、段階 2 の C で時間を見る。

### 内部の判断（2026-12-22、段階 4 の実装時。Claude）

- **D24. 空の接頭辞は、CLI では使えない値として止める**（`The table prefix is empty. Set --table-prefix ...`）。Web は接続の画面で通すが、実行の段（`validateSessionValues()`）で止まり、空の接頭辞で入ったサイトは作れない。CLI もそれに合わせる（D14 の「CLI での扱いは段階 4 で決める」）。`--table-prefix=` は値の無いオプションとして使い方の誤り、環境変数の `TABLE_PREFIX=` は値として読んでから止める（空とキー無しは別）
- **D25. オプションの値と環境変数の値を比べるとき、接頭辞はそろえたあとの値（`modx` → `modx_`）と、環境変数のそのままの値を比べる。** `config.inc.php` は実行のたびに環境変数の値をそのまま使うので、`TABLE_PREFIX=modx` のときは環境変数から読んだ値でも警告する
- **D26. `--site-url` のパスは `--base-url`（無ければ `/`）に合わせる**（`init::normalize_site_url()` の 2 つ目の引数。Web が `MODX_BASE_URL` を渡すのと同じ）。サイトの URL はホストだけが使われる（`site-url.md`）
- **D27. 新規インストールのマイグレーションの記録の行は `Recorded all migrations as applied`。** `markAllApplied()` は数を返さないので、計画の例の `Recorded 31 migrations` にはしない。`create_tables`・`write_config` の行も、`cli_print_setup_event()` の 2 つ目の引数（`install`）で新規の文（`Created tables`・`Wrote`）にし、`migrate` の出力は変えない
- **D28. 入っているサイトかは、値を読んで足りない値を確かめたあとに見る**（Concrete Steps の 2 → 4 の順）。入っているサイトで値を何も渡さずに動かすと、`Already installed` でなく `Missing values` で止まる
- **D30. 夜間の検証でのインストールの道の分担**（段階 4 の自己レビューで決め直した。D16 の夜間の検証の分担を置き換える）: `install_smoke` の standard（mariadb:11 + 標準の PHP）とアップグレード（`upgrade`）は `php evo.php install`、`install_smoke` の lower-bound（PHP 7.4 + MySQL 5.7）と配布 zip（`dist_zip`）は Web のインストーラー（`--web`）。Web は上限と下限の両方、CLI は標準の版とアップグレードの土台で毎晩通る。脚ごとの道は matrix の `install` の値（`EVO_INSTALL_PATH`）で渡す
- **D29. `--check` の行は、`[OK]` を標準出力、`[FAIL]` を標準エラーへ出す**（Q5 の「警告とエラーは標準エラーへ」）。PHP の版の行は、起動（`bootstrap.php`）が mysqli・mbstring を確かめたあとなので、常に `[OK]`

## Outcomes & Retrospective

2026-12-22 に完了した。PR は 4 本（#2372・#2373・#2374・#2375）で、Issue #485 は閉じた。

- できたこと: `php evo.php install` で、Web の画面を開かずに新規インストールできるようにした。初期データの SQL・手順・事前の確かめは、Web のインストーラーと同じコアの処理を通る。
- 残したこと: 入力の決まり（Q1〜Q6）は推奨の案で作ってマージした。本人の答えの記録は無い。変えるときに直す場所は `cli-helpers.php` の `cli_install_values()` の 1 か所。
- 学び: 検証の道具と CI の入口を CLI に替えたとき、それまで通していた確かめ（下限の版での Web のインストーラーなど）が抜けかけた。自己レビューで見つけて戻した。

## Context and Orientation

### Web のインストールで行う処理の洗い出し

「行き先」は、どの段階でどこへ移すか。「Web に残す」は、画面・セッション・Web の入口の守りのためだけにある処理。

| 処理 | 今の場所 | セッション・画面に頼る点 | 行き先 |
| --- | --- | --- | --- |
| 入口の確かめ（mbstring、セッションが使えるか） | `install/index.php:24-49` | セッション | Web に残す（CLI の起動は `bootstrap.php:64-72` で mysqli・mbstring を確かめる） |
| 入口の守り（`install-config.php` の IP・BASIC 認証、インストール済みなら管理画面のログインと settings の権限） | `install/functions.php:198-205, 346-427` | リクエスト | Web に残す（CLI はシェルに入れる人だけが動かせる） |
| 言語の選択 | `install/functions.php:46-59, 286-313, 523-532`、`install/langs/` | セッション（`install_language` → `managerlanguage`） | Web に残す。CLI は `--language`（D20） |
| 新規かアップデートかの判定 | `install/index.php:58-79`、`install/functions.php:79-121, 214-267` | セッションに DB の値を入れる | 必須の表の確かめを `EvoInstallPreflight::requiredTablesExist()` へ（段階 3）。判定とセッションは Web に残す |
| 管理者の値とパスワードの確かめ | `install/actions/mode.php:4-9`、`options.php:3-26`、`install/functions.php:622-665` | セッション（ハッシュだけを持つ） | 決まりの確かめを `EvoInstallPreflight::adminProblem()` へ（段階 3）。ハッシュを持ち回るのは Web に残す |
| DB サーバーへの接続と照合順序の一覧 | `install/connection.servertest.php:24-102` | セッション、HTML と JS | `EvoInstallPreflight::connect()`・`installableCollations()` へ（段階 3） |
| DB 名・照合順序・接頭辞の確かめ、DB の作成、接頭辞の重複 | `install/connection.databasetest.php:116-236`、`install/functions.php:123-166` | セッション、HTML | `EvoInstallPreflight` へ（段階 3） |
| オプション（サンプル・要素の選択） | `install/actions/options.php`、`install/setup.info.php`、`install/functions.php:18-27` | セッション | 選ぶ画面は Web に残す。見立ては既に `EvoSetup::elementPlan()` |
| 事前の確かめとディレクトリの用意 | `install/actions/summary.php:33-202` | HTML（セッションの確かめ・ライセンスの同意・`installProc.inc.php` も同じファイル） | 確かめと用意を `EvoInstallPreflight` へ（段階 3）。セッションの確かめ・同意・`installProc.inc.php` は Web に残す |
| 実行の段の並び（新規） | `install/instprocessor.php:156-312` | セッション、HTML | `EvoSetup::install()` へ（段階 2） |
| 初期データの SQL | `install/sql/default_settings.sql`・`default_settings_custom.sql`・`sample_data.sql` | なし | `manager/includes/setup/` へ（段階 1） |
| DB の既定の文字セットを utf8mb4 にする（新規） | `install/functions.php:534-561` | セッション | `EvoSetup::install()` の中へ（段階 2） |
| サイトの URL（`fixed_site_url`）と `site_id` | `install/instprocessor.php:229-241` | リクエストのホスト | `EvoSetup::install()` の手順へ。値は呼ぶ側が渡す（段階 2。D9） |
| インストールのログ、PHP のエラーの記録 | `install/functions.php:667-724`、`install/instprocessor.php:1-91` | なし | `EvoInstallLog` へ（段階 2） |
| `.htaccess` | `EvoSetup::ensureHtaccess()`（コア済み） | Web は `MODX_BASE_URL` | Web はそのまま、CLI は `--base-url`（D10） |
| 後片付け | `EvoSetup::cleanupCaches()`（コア済み） | なし | そのまま |
| 結果の画面、ログインの保持、`install/` の削除 | `install/actions/install.php`、`manager/processors/remove_installer.processor.php` | セッション、HTML | Web に残す |

アップデートの並びは既に `EvoSetup::upgrade()` にあり、Web のアップデーターと `php evo.php migrate` が同じものを呼ぶ（`assets/docs/migrations.md` の「仕組みの全体」）。この計画はアップデートの並びを変えない。ただし段階 2・3・4 は `EvoSetup`・`install/functions.php`・`migrate.php` を触るので、各段階でアップデートも確かめる。

### CLI の起動の道筋（段階 4 で変える）

`evo.php:18` が `manager/includes/cli/bootstrap.php` を読み、そのあと `:20-27` でコマンドの名前（`$argv[1]`）を読んでコマンドのファイルを読む（コマンドの名前は、起動の処理が終わるまで分からない）。bootstrap は `HTTP_HOST` などを決め打ちし（`:14-37`）、`MODX_BASE_URL` を `/`、`MODX_SITE_URL` を `http://localhost/` にして（`:53-58`）、`new DocumentParser` と `$modx->getSettings()` を呼ぶ（`:74-78`）。`DocumentParser` は作るときに `ex_dbapi.php` を読み、ここで `config.inc.php` を読んで DB につなぐ。`config.inc.php` が無ければ `gotoSetup()` へ行く（Surprises）。

`DocumentParser` の 4 つの段（`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()`）には、どの段階も触れない。触るのは起動（`DocumentParser` の作り、`ex_dbapi.php`、`gotoSetup()`、`config()`）と、CLI・インストーラーだけが通る道。キャッシュは、インストールの最後の後片付け（`EvoSetup::cleanupCaches()`）が今までどおり消す（Web と同じ）。

### 関わる資料

- `assets/docs/migrations.md`（「仕組みの全体」の表「最終形の定義」、「新規インストールでは ... `markAllApplied()`」の段落 `:58`）
- `assets/docs/file-storage.md`（インストールのログの形、決まり 5）
- `assets/docs/password-policy.md`（「正本」の表の、インストーラーの行 `:11-12`）
- `assets/docs/permissions.md:56, 64`（インストール直後のロールを `install/sql/` のパスで書いている）
- `assets/docs/deprecations.md`（#2352 の節 `:654-665` と同じ形の節を足す）
- `assets/docs/site-url.md`（「設定のしかた」の新規インストールの文）
- `manager/includes/cli/README.md`、ルートの `README.md`（「インストール手順」`:45-50`）
- `.claude/skills/adaptive-validation-runner/SKILL.md`・`references/environment.md`・`references/upgrade-fixtures.md`

## Plan of Work

**段階 1** は #2352 の段階 1 と同じ形の移動。3 つの SQL を `git mv` で `manager/includes/setup/` へ移し、`install/instprocessor.php` の 3 か所の読み先を変える。古い場所の 3 つは、`EvoRetiredFiles::groups()` に組 `install_sql_485` を足し、マイグレーション 1 本で消す（`install/` が無い・シンボリックリンクなら何もしない。消せなければ警告のログと設定の確認）。同じ PR で、比べる道具（D17）を足し、main で基準を取る。道具は後の段階すべてで使う。

**段階 2** は実行の段の新規インストールを `EvoSetup::install()` へ寄せる。`upgrade()` と同じく、手順のメソッドは画面に何も出さず、セッションも読まず、出来事（`['step', 'status', 'data']`）を返す。今の並びの中で直に書いている処理（初期設定の SQL、`site_id`、`fixed_site_url`、サンプルの SQL、失敗したときの表の片付け、マイグレーションの記録）を手順のメソッドにする。`install/instprocessor.php` の新規の側は、セッションから `install()` のオプションを作り、返った出来事を `render_setup_event()` で出すだけになる（足す出来事の分だけ `render_setup_event()` に場合を足し、画面の文は今と同じ言語のキーを使う）。インストールのログは `EvoInstallLog` へ移す。

**段階 3** は Web の 3 つの画面（接続のテスト 2 つと事前の確かめ）の中身を `EvoInstallPreflight` へ移す。確かめ（読むだけ）と準備（ディレクトリと DB を作る）を別のメソッドにし、CLI の `--check` が読むだけの側を使えるようにする。画面は、返った結果を今と同じ言語のキーで出す。事前の確かめの画面は、今は「作る → 確かめる」を 1 つずつ交互に行っているが、「用意する（`prepareDirectories()`）→ 確かめる（`checks()`）」の順にまとめる。作るものと確かめる行の並びは今と同じにする。

**段階 4** で CLI のコマンドを足す。入口の作り（D6〜D8）、オプションの読み取り（Q1〜Q3）、状態の判定（Q4）、確かめ（`EvoInstallPreflight`）、実行（`EvoSetup::install()`）、出力（Q5、D22）の順。読み取りと状態の判定は、DB にもファイルにも触れない関数にして PHPUnit で確かめる。検証の `setup-site.js` を CLI へ切り替え、ドキュメントを書く。

## Concrete Steps

コマンドは作業ツリーのルートで動かす。`<evo>` は `docker exec -w /var/www/html <名前>-app php evo.php`、`<uf>` は `node .github/validation/upgrade-fixture.js`、`<名前>` は検証環境の名前（`EVO_VALIDATE_NAME`）。検証環境の立て方は `.claude/skills/adaptive-validation-runner/references/environment.md`。

### 段階 1: 初期データの SQL を移す（PR 1）

ブランチ: `git switch -c refactor/485-install-sql-to-core origin/main`（Issue に紐づけない）。

1. SQL を移す。

       git mv install/sql/default_settings.sql manager/includes/setup/default_settings.sql
       git mv install/sql/default_settings_custom.sql manager/includes/setup/default_settings_custom.sql
       git mv install/sql/sample_data.sql manager/includes/setup/sample_data.sql

   期待: `git ls-files install/sql` が空。

2. `install/instprocessor.php:177-180, 262` の `MODX_SETUP_PATH . 'sql/...'` を `MODX_CORE_PATH . 'setup/...'` にする（`default_settings_custom.sql` の `is_file()` は残す）。`grep -rn "sql/default_settings\|sql/sample_data" --include=*.php .` で、ほかに読む場所が無いことを確かめる（調査の時点では、この 3 か所だけ）。

3. `manager/includes/retired_files.class.inc.php` の `groups()` に組を足す（`setup_files_2352_install` の次）。

       'install_sql_485' => [
           'dir' => 'install/',
           'files' => ['sql/default_settings.sql', 'sql/default_settings_custom.sql', 'sql/sample_data.sql'],
       ],

   `<evo> make:migration remove_install_sql_files` で雛形を作り、中身を `20261221_100000_remove_install_setup_files.php` と同じ形（DocBlock に対象と、利用者が手を入れた `default_settings_custom.sql` も消えること）で `$m->removeRetiredFiles('install_sql_485');` にする。

4. `.github/scripts/release-required-files.txt` に `manager/includes/setup/default_settings.sql`・`manager/includes/setup/sample_data.sql` を足す。

5. 比べる道具（D17）。
   - `.github/validation/upgrade-fixture.js` に `data-snapshot <out> [--since=<UNIX 秒>]` を足す（`snapshot` の隣。冒頭のコメントの一覧と、最後の使い方の文にも足す）。接頭辞の表を名前順に、各表の行を主キーの順（主キーが無ければ全列の順）に、`<表>\t<列>=<値>\t...` の 1 行で書く。伏せる値: 整数の列と DATETIME・TIMESTAMP の列で、`--since` から書き出す時刻までの値（`<time>`）、`manager_users.password`（`<hash>`。照合はスモークのログインで確かめる）、`system_settings` の `site_id` の行の値（`<id>`）。要確認: `site_modules.guid` など、ほかにも毎回変わる値があれば足す（下の「道具の確かめ」で、同じコードを 2 回入れて差が 0 になるまで足す）
   - `.github/validation/setup-site.js` に `--no-settings` を足す（インストールのあと、システム設定の保存と `--editor` を行わずに終える）。冒頭のコメントに書く
   - `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の道具の表に `data-snapshot`、`references/environment.md` に `--no-settings` を書く

6. ドキュメント。
   - `assets/docs/migrations.md` の表「最終形の定義」の次に「新規インストールの初期データ」の行（`manager/includes/setup/default_settings.sql`・`default_settings_custom.sql`・`sample_data.sql`。新規インストールだけが読む）
   - `assets/docs/permissions.md:56, 64` のパスを新しい場所に（`:187` は 1.0.20J〜1.2.6J の配布物の話なので古いパスのまま）
   - `assets/docs/deprecations.md` に、#2352 の節（`:654-665`）と同じ形の節（移した 3 つの表、古い場所のファイルはマイグレーションが消す、利用者が `install/sql/default_settings_custom.sql` に手を入れていたら新しい場所に入れ直す）
   - `.github/scripts/doc-ref-lint.php` の allow に、`deprecations.md` の古いパス 3 つ（`マイグレーション <ID> が消す前の場所`）

7. 基準を取る（「Validation and Acceptance」の「基準の取り方」）。段階 1 の検証の表を通す。

コミット:

- `refactor(setup): 新規インストールの初期データの SQL を manager/includes/setup へ移す`（手順 1〜4、6）
- `test(validation): インストール直後の DB の中身を比べる道具を足す`（手順 5）

PR の題: `refactor(setup): 新規インストールの初期データの SQL を manager/includes/setup へ移す`。本文は `Refs #485`、`.github/codex-pr-rules.md` に従う。

### 段階 2: 新規インストールの並びとインストールのログをコアへ（PR 2）

ブランチ: `git switch -c refactor/485-install-steps-to-core refactor/485-install-sql-to-core`。

1. `manager/includes/install_log.class.inc.php` に `final class EvoInstallLog` を作る。`install/functions.php:667-724` の `install_log_path()`・`install_log_write()`・`install_ensure_logs_htaccess()`・`install_log_max_bytes()`・`log_install_event()` の中身を `path(): string`・`write(string $message, array $context = []): void` などに移す。`install/instprocessor.php:3-91` のエラーの受け手を `registerErrorHandlers(): void`（2 回目は何もしない）へ移す。`install/functions.php` は `log_install_event($message, $context = [])` だけを残し、`EvoInstallLog::write()` を呼ぶ（`install/convert.innodb.php`・`install/setup.info.php` の呼び出しはそのまま）。

2. `manager/includes/setup.class.inc.php` に手順と並びを足す（`require_once` に `install_log.class.inc.php` は要らない。ログは呼ぶ側が渡す）。
   - `prepareDatabaseDefault(string $charset, string $collation): ?array`（`install/functions.php:540-561` の中身。セッションの代わりに引数）
   - `installDefaultSettings(EvoSqlParser $parser): array`（`default_settings.sql` と、あれば `default_settings_custom.sql`。出来事 `default_settings`）
   - `recordSiteId(): array`（`site_id`）、`recordSiteUrl(string $url): array`（`fixed_site_url`。空なら skipped）
   - `installSampleData(EvoSqlParser $parser): array`（出来事 `sample_data`。失敗の `data['errors']` は `database` と同じ形）
   - `removeCreatedTables(?array $before): array`（出来事 `cleanup_tables`。`data` に `left`（消せなかった表）と `skipped`（一覧を読めなかった））。表の一覧は `EvoDbTables` に足す `listNames(): ?array`（読めなければ null。`names()` は今までどおり問い合わせの失敗で止まる。Surprises）を使い、`install/functions.php` の `prefixedTables()` は段階 3 まで残す
   - `recordAllMigrations(): array`（`EvoMigrator::markAllApplied()`。出来事 `record_migrations`）
   - `install(array $options): array`。戻り値は `['finished' => bool, 'errors' => int, 'events' => array]`。オプション: `charset`・`collation`・`admin`（`username`・`email`・`password_hash`）・`manager_language`・`config`（`writeConfig()` に渡す DB の値。`database_type` と `database_connection_charset` は `install()` が足す）・`sample_data`（bool）・`elements`（種類 => 名前の配列。null なら `selectedByDefault()`）・`site_url`（?string）・`htaccess`（`upgrade()` と同じ形。null なら書き換えずに `htaccessState()`）。並びと止め方は今の `instprocessor.php:156-312` と同じ（D3）。DocBlock に並びを書く（`upgrade()` の DocBlock と同じ書き方）
3. `install/instprocessor.php` の新規の側（`:156-312`）を、セッションから `install()` のオプションを作る処理と、出来事を出す処理に置き換える。`elements` はセッションの種類ごとの名前、`site_url` は今の `:233-235` の式（`.env` の `SITE_URL` があれば null）、`htaccess` は `['base_url' => MODX_BASE_URL, 'server_software' => serverv('SERVER_SOFTWARE', '')]`。`render_setup_event()` に `default_settings`（出すものなし）・`sample_data`（今の `:259-284` の文）・`cleanup_tables`（今の `:194-209` の文）を足す。最後の成功の文（`:314-344`）はそのまま。`$errors` と `$install_aborted` の意味も変えない（`install/actions/install.php` が見る）。

4. ドキュメント: `assets/docs/migrations.md:58` の「新規インストールの並べ方は `install/instprocessor.php`」を `EvoSetup::install()` に替え、並びを `upgrade()` と同じ形の番号付きの一覧で書く。`EvoSetup` の DocBlock（`setup.class.inc.php:14-25`）の「新規インストールの並べ方は install/instprocessor.php」も替える。`assets/docs/file-storage.md` の「ログのファイルの形」に、インストールのログの書き手が `EvoInstallLog` であること。

コミット:

- `refactor(setup): インストールのログを EvoInstallLog に移す`（手順 1）
- `refactor(setup): 新規インストールの並びを EvoSetup::install() に寄せる`（手順 2〜4）

PR の題: `refactor(setup): 新規インストールの並びを EvoSetup::install() に寄せる`（`Refs #485`）。

### 段階 3: 事前の確かめと DB の準備をコアへ（PR 3）

ブランチ: `git switch -c refactor/485-install-preflight refactor/485-install-steps-to-core`。

1. `manager/includes/install_preflight.class.inc.php` に `final class EvoInstallPreflight` を作る。どれも画面に何も出さず、セッションも読まない。
   - `requiredTables(): array`・`requiredTablesExist(): bool`（`install/functions.php:79-121`）
   - `connect(string $host, string $user, string $password, int $timeout = 2): bool`（`connection.servertest.php:24-34` と同じく、前の接続を閉じ、空の値は空のまま使う）
   - `installableCollations(): array`・`isInstallableCollation(string $collation): bool`（`connection.servertest.php:74-102`。名前の判定は DB に触れない関数）
   - `normalizePrefix(string $prefix): string`・`inputProblem(string $dbName, string $collation, string $prefix): string`（'' か `db_name`・`collation`・`prefix`。`connection.databasetest.php:153-170, 207-223`。接頭辞は D14）
   - `databaseState(string $dbName, string $prefix): string`（`missing`（選べない）・`free`（接頭辞の `site_content` が無い）・`leftover`（表があり、どれも空）・`in_use`（行がある））。`connection.databasetest.php:172-186, 225-236` と `install/functions.php:150-166`。読むだけ（`select_db()` と `db()` の `dbname`・`table_prefix` を決めるのは変えることに入れない）
   - `createDatabase(string $dbName, string $collation): bool`（`:196-205`。文字セットは照合順序から作る。段階 3 の自己レビューで引数を減らした）
   - `prepareDirectories(): array`（`summary.php` の `mkd()` と `file_put_contents()` の部分。作ったもの・作れなかったものを返す）と、`checks(): array`（読むだけ。`['key' => 言語のキー, 'ok' => bool]` の並び。キーは今の画面と同じ `checking_if_cache_exist` など、並びも今と同じ）。`config.inc.php` の確かめ（`summary.php:164-186`。無ければ仮の中身で作って消す）と InnoDB（`:196-202`）も `checks()` に入れる
   - `adminProblem(string $username, string $email, string $password): string`（'' か `username`・`email`・`password_<EvoPasswordPolicy::check() の理由>`）
2. Web の画面をこれに替える: `install/connection.servertest.php`、`install/connection.databasetest.php`、`install/actions/summary.php`（セッションの確かめ・ライセンスの同意・`installProc.inc.php`・DB の版の表示・時差の選択の表示は残す）、`install/functions.php`（`getRequiredTables()`・`checkAllTablesExist()`・`prefixedTables()`・`prefixedTablesHaveRows()` を消し、`isUpGradeable()`・`installerAdminPasswordError()` は新しいクラスを呼ぶ）、`install/index.php:72-76`。`install/langs/en.php`・`ja.php` に `status_failed_invalid_table_prefix`。`php .github/scripts/lang-key-lint.php` が通ること。
3. `tests/Unit/InstallPreflightTest.php`（`normalizePrefix()`・`inputProblem()`・`isInstallableCollation()`・`adminProblem()`。DB に触れないものだけ）。`tests/bootstrap.php` は DB を使うファイルを読まない決まりなので、テストの側で `require_once` する（`UpgradeHelpersTest.php` と同じ）。
4. ドキュメント: `assets/docs/password-policy.md:11-12` のインストーラーの行（確かめは `EvoInstallPreflight::adminProblem()`、ハッシュは Web の `installerTakeAdminPassword()`）、ルートの `README.md:43`（確かめの中身は変わらないので、場所の言及があれば直す）。

コミット: `refactor(setup): インストール前の確かめと DB の準備を EvoInstallPreflight に移す`、`test(setup): インストール前の確かめの単体テストを足す`。

PR の題: `refactor(setup): インストール前の確かめと DB の準備を EvoInstallPreflight に移す`（`Refs #485`）。

### 段階 4: php evo.php install（PR 4）

ブランチ: `feat/485-cli-install`（Issue に紐づけ済み。この計画のコミットが載っている）を段階 3 のブランチの上に載せ直す: `git rebase --onto refactor/485-install-preflight origin/main feat/485-cli-install`。

1. 入口（D6〜D8）。
   - `evo.php`: `$command` を読んだあと、`require $bootstrap` より前に、`install` なら `define('EVO_CLI_INSTALL', true)`（今は bootstrap のあとで `$command` を読んでいるので、読む位置を前へ）
   - `manager/includes/initialize.functions.inc.php`: `init::in_installer()` を足し、`is_installing()` の 1 つ目の条件をこれに。`document.parser.class.inc.php:242, 7052`、`logger.class.php:127` も（D7 の要確認の grep）
   - `manager/includes/extenders/ex_dbapi.php`: `EVO_CLI_INSTALL` のときは設定ファイルがあってもつながない。CLI で接続に失敗したら、標準エラーと終了コード 1
   - `document.parser.class.inc.php` の `gotoSetup()`: `EVO_CLI_INSTALL` なら false、CLI なら D8 の文と終了コード 1
   - `manager/includes/cli/bootstrap.php`: `EVO_CLI_INSTALL` のときは `getSettings()` を呼ばない
2. `manager/includes/cli/cli-helpers.php` に関数を足す（DB とファイルに触れないものは PHPUnit で確かめる）。
   - `cli_install_args(array $args, array $env): array`（Q1 の読み取り。知らない引数・同じ指定の重ね・`--db-password=` などパスワードのオプション（`Pass passwords in environment variables: DB_PASSWORD, EVO_ADMIN_PASSWORD.`）・値の無いオプションは `InvalidArgumentException`。`--base-url` は `cli_base_url_value()`、`--site-url` は `init::normalize_site_url()`。戻り値に、値ごとの出どころ（option・env・default）も入れる）
   - `cli_install_missing(array $values): array`（Q3 の必須の値のうち無いものの名前）
   - `cli_install_state(array $facts): string`（Q4 の表の判定。`$facts` は「設定ファイルの印があるか」「DB につながるか」「必須の表がそろうか」「アップデート待ちか」「DB の状態（`EvoInstallPreflight::databaseState()`）」）
   - `migrate.php` の `migrate_print_event()`・`migrate_print_htaccess()` を `cli_print_setup_event()`・`cli_print_htaccess()` として移し、`install` の出来事の場合を足す（D22）。`migrate.php` は移した関数を呼ぶ
3. `manager/includes/cli/commands/install.php`。流れ:
   1. `--help` なら使い方（Q1 の表と Q4 の要点）を出して 0
   2. 引数を読む（誤りは使い方を出して 1）。`EVO_ADMIN_PASSWORD` を読んで消す（D13）。足りない値があれば並べて 1（Q3）。環境変数と違う値の警告（D12）
   3. 実行するユーザーの確かめ（D11）
   4. 状態の判定（Q4）。設定ファイルに印があれば、その値でつないで判定し、表のとおりに終える
   5. 確かめ（`EvoInstallPreflight` の `checks()`・`connect()`・`inputProblem()`・`databaseState()`・`isInstallableCollation()`・`adminProblem()`、言語（D20））。`--check` なら Q5 の形で全部を出して、問題が無ければ 0、あれば 1。`--check` でなければ、問題だけを標準エラーに出して 1
   6. ここから変える: DB が無ければ作る（Q4）、`prepareDirectories()`、`EvoInstallLog::registerErrorHandlers()`、`EvoSetup::install()`（ログは `EvoInstallLog::write()`、`elements` は null、`site_url` は `--site-url` か null（D9）、`htaccess` は `--base-url` か null（D10））
   7. 出来事を `cli_print_setup_event()` で出し、`finished` かつ `errors` が 0 なら最後の 1 行（Q5）と `install/` の案内（D15）を出して 0。そうでなければ `Installation did not finish. See the install log: <path>` を出して 1
   8. 段階 2 からの申し送り: `EvoInstallLog::registerErrorHandlers()` の例外の受け手は、ログに書くだけで何も出力しない（Web は結果の画面が出す）。CLI のコマンドは、6・7 を `try` で囲んで `Throwable` を捕まえ、標準エラーに文とログのパスを出して終了コード 1 にする（捕まえないと、何も出さずに終わる）
4. `tests/Unit/InstallArgsTest.php`（`cli_install_args()`・`cli_install_missing()`・`cli_install_state()`）。
5. 検証の道具（D16）: `.github/validation/setup-site.js` の既定を CLI（`docker exec -e EVO_ADMIN_PASSWORD=<lib.js の値> <app> php evo.php install --admin-user=<> --admin-email=<> --table-prefix=<> --language=ja --site-url=<config.base>/ --base-url=/ [--sample-data]`）にし、`--web` で今のインストーラーの道。CLI のコマンドが無い版では `--web` を付けるよう案内して止める。`.github/workflows/nightly-validation.yml` の配布 zip の脚に `--web`。`references/environment.md`・`SKILL.md` の `setup-site.js` の説明（インストールの道、`install-config.php` は `--web` のときだけ置く）。
6. ドキュメント: `manager/includes/cli/README.md`（使い方の一覧と `install` の節。Q1〜Q6 の決まり、状態ごとの扱い、出力の例、終了コード、ウェブサーバーと同じユーザーで動かすこと、インストール前のサイトでほかのコマンドが止まること）、ルートの `README.md` の「インストール手順」に CLI の手順を 1 つ、`assets/docs/migrations.md` の「新規インストール」の段落に CLI、`assets/docs/site-url.md` の「設定のしかた」（CLI は `--site-url` のときだけ入る）、`assets/docs/core-issues.md` のこの計画で書いた項目に `[解決済]` と日付。

コミット:

- `fix(cli): インストール前のサイトや DB につながらないとき、CLI が何も出さずに終わらないようにする`（手順 1 の `gotoSetup()`・`ex_dbapi.php` の CLI の部分）
- `refactor(cli): 出来事の出し方を cli-helpers へ移す`（手順 2 の移動だけ）
- `feat(cli): php evo.php install を足す`（手順 1 の残り、2〜4）
- `test(validation): setup-site.js の既定を CLI のインストールにする`（手順 5）
- `docs(cli): install の使い方を書く`（手順 6）

PR の題: `feat(cli): php evo.php install を足す`（`Closes #485`）。

### 配布 zip の大きさ（各段階）

`.github/scripts/build-release-zip.sh` で配布 zip を作り（ホストに `zip` が無ければ `node:22-bookworm` のコンテナで。コマンドは `.agent/plans/archive/2026-12-21-setup-files-to-core.md` の「配布 zip の大きさ」と同じ）、main と比べる。期待: 段階 1 はほぼ 0（移すだけ。マイグレーション 1 本）、段階 2・3 は +2 KiB 以内（クラスが増え、`install/` から同じだけ減る）、段階 4 は +12 KiB 前後（コマンドと補助の関数）。+20 KiB を超えたら理由を PR に書く。`bash .github/scripts/release-archive-check.sh <zip>` が 0 件。

## Validation and Acceptance

検証は Docker（標準は mariadb:11 と `manager/docker/Dockerfile` の PHP）。PHP 7.4 と MySQL 5.7 は `environment.md` の「DB の版を変える」「ほかの PHP の版で検証するとき」で立てる。どの場面でも、終わったら `docker logs <名前>-app` に新しい PHP の警告が無いこと、インストールのログに `PHP error triggered during installation` が無いことを見る。

### 基準の取り方（段階 1 で 1 回）

1. main の作業ツリーを別に作る: `git worktree add <work>/base adf4306fd`
2. 基準の環境を、その作業ツリーをマウントして立てる（`EVO_SITE_DIR=<work>/base`、名前とアドレスは並走の決まりで分ける）
3. `date +%s > <work>/since` のあと、段階 1 の作業ツリーの `setup-site.js --no-settings` で入れる（スクリプトはマウントされた作業ツリーを相手にするので、段階 1 の側のスクリプトでよい）。入力は `lib.js` の既定（`admin`・`admin@example.com`・`Passw0rd!2026`、接頭辞 `modx_`、ブラウザーの言語 `ja`）
4. 書き出す:

       <uf> data-snapshot <work>/ref-base.tsv --since=$(cat <work>/since)
       docker exec <名前>-app sed -E 's/^(\$lastInstallTime *= *)[0-9]+;/\1<time>;/' manager/includes/config.inc.php > <work>/ref-base.config
       docker exec -w /var/www/html <名前>-app sh -c 'find content temp/export temp/backup temp/cache -printf "%m %P\n" | sort; cat .htaccess; ls sample.htaccess' > <work>/ref-base.files

5. `down -v` して、`--sample` を付けて 3〜4 をやり直し、`ref-sample.*` に書く

道具の確かめ: 同じ main のコードで 2 回入れ、`diff` が 0 であること（伏せる値が足りないと、ここで差が出る。差が出た列を `data-snapshot` の伏せる値に足す）。

各段階の「Web の結果が同じ」は、その段階の作業ツリーで同じ手順を踏み、`diff -u <work>/ref-base.tsv <work>/new-base.tsv`（`.config`・`.files`、`ref-sample.*` も）が 0 であること。

### 段階 1

| 場面 | 準備 | 操作 | 期待 |
| --- | --- | --- | --- |
| A Web の新規インストール | `down -v` | `setup-site.js --no-settings` | 基準（`ref-base.*`）と差 0。結果の画面に成功の文 |
| B Web の新規インストール（サンプルあり） | `down -v` | `setup-site.js --no-settings --sample` | 基準（`ref-sample.*`）と差 0 |
| C 古い場所のファイルが残る（FTP の上書き） | `<uf> build 1.3.3J` → `load` → `record-migrations 1.3.3J`。`git show release-1.3.3J:install/sql/<名前>` で 3 つを古い場所に書く | `<evo> migrate --skip-utf8mb4` | 3 つが消え、ほかの `install/` のファイルは残る。`install/sql/` が空なら消える。システムログに `Removed files that are no longer distributed`（`group: install_sql_485`、`count: 3`）。`<uf> verify-upgrade` が通る |
| D 消せない | C の準備のあと `chmod 0555 install/sql` | C と同じ | 終了コード 0。システムログに消せなかった警告。グローバル設定の確認に残ったパス。終わったら `chmod 0755` |
| E `install/` がリンク | C の準備のあと、`install/` を作業ツリーの中の別の場所へ移してリンクを張る | C と同じ | リンクの先のファイルは消えない |
| F `install/` が無い | C の準備のあと `mv install /tmp/install.keep` | C と同じ | 何もせずに終了コード 0。終わったら戻す |
| G Web のアップデーター | C と同じ DB（古い場所のファイルなし） | Playwright でアップデーターを最後まで | `verify-upgrade` が通る |
| H PHP 7.4 + MySQL 5.7 | 両方を 7.4 と 5.7 で立て、基準もこの組で取り直す（DB の違いで既定値の表し方が変わるため） | A・B | 差 0 |

### 段階 2

| 場面 | 準備 | 操作 | 期待 |
| --- | --- | --- | --- |
| A・B | 段階 1 と同じ | 同じ | 基準と差 0。結果の画面の文が main と同じ（Playwright で本文を取り、`diff`） |
| C SQL の失敗（この実行で作った表だけ消す） | `down -v` のあと、DB に空の `modx_site_content (id int)` だけを作る（接続のテストは「表があり、どれも空」で通る） | Web でインストール | 初期設定の `INSERT` が失敗し、結果の画面に SQL のエラーと「作った表を消した」文（`install_failed_tables_removed`）。DB に残る表は `modx_site_content` だけ。`config.inc.php` は無い。main で同じ操作をしたときと、画面の文と残る表が同じ |
| D インストールのログ | A のあと | `temp/logs/install/` の今日のファイル | 文（時刻とパスを除く）の並びが main と同じ。`Installation processor finished` で終わる |
| E Web のアップデーター | 段階 1 の G と同じ | 同じ | `verify-upgrade` が通る |
| F CLI の `migrate` | 1.3.3J のフィクスチャ | `<evo> migrate --skip-utf8mb4` | 終了コード 0、出力が main と同じ、`verify-upgrade` が通る |
| G PHP 7.4 + MySQL 5.7 | 段階 1 の H | A・C | 同じ結果 |

### 段階 3

接続の画面の確かめは Playwright で行い、画面の文を main と比べる。DB を作る場面では、先に root で権限を足す: `docker exec <名前>-db mariadb -uroot -ppassword -e "GRANT ALL ON \`evo485\\_%\`.* TO 'user'@'%'"`（要確認: `compose.validation.yml` の root のパスワードは `password`）。

| 場面 | 準備 | 操作 | 期待 |
| --- | --- | --- | --- |
| A・B | 段階 1 と同じ | 同じ | 基準と差 0。事前の確かめの画面の行（OK・失敗と文）が main と同じ |
| C 接続の失敗 | なし | 接続のテストでパスワードを誤る | main と同じ失敗の文 |
| D 照合順序の一覧 | なし | 接続のテストを通す | 選択肢の並びが main と同じ（`#collation` の `option` の値を比べる） |
| E DB が無い | 上の GRANT | DB 名 `evo485_new` でテスト | `status_passed_database_created`。作られた DB の既定の照合順序が選んだもの（`SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='evo485_new'`） |
| F 接頭辞が使われている | A のあと `config.inc.php` を退避 | 同じ DB と接頭辞でテスト | `status_failed_table_prefix_already_in_use` |
| G 途中で止まった残り | 段階 2 の C の DB | 同じ DB と接頭辞でテスト | 通る（main と同じ） |
| H DB 名・接頭辞の誤り | なし | DB 名 `evo;db`、接頭辞 `my-site_` でそれぞれテスト | DB 名は今と同じ文、接頭辞は新しい文（D14）。どちらも DB は変わらない |
| I 書き込めない | `chmod 0555 content`（`assets/images` が無いこと）、`chmod 0555 manager/includes`（それぞれ別に） | 事前の確かめの画面 | それぞれの行が失敗になり、先へ進めない（main と同じ行と文）。終わったら戻す |
| J ディレクトリの用意 | `down -v` のあと `rm -rf temp/export temp/backup content/images content/files content/media`（作業ツリーの中で git の管理の外のものだけ） | 事前の確かめの画面まで進む | 作られたディレクトリと `index.html`・`temp/backup` の守りのファイル、その権限が main と同じ（`find ... -printf "%m %P\n"` を比べる） |
| K 管理者のパスワード | なし | 短い・名前と同じ・確かめと違う、を入れる | main と同じ文 |
| L アップグレードの判定 | 1.3.3J のフィクスチャ | インストーラーの mode を開く | アップデートの画面になる（必須の表の確かめ） |
| M PHP 7.4 + MySQL 5.7 | | A・D・I | 同じ結果 |

### 段階 4

`<cli>` は `docker exec -w /var/www/html -e EVO_ADMIN_PASSWORD='Passw0rd!2026' <名前>-app php evo.php install --admin-user=admin --admin-email=admin@example.com`。終了コードは `bash -c '...; echo "exit=$?"'` の中で見る（#2352 の検証で、`docker exec` の出力をそのまま流すと終了コードの見え方が違ったため）。

| 場面 | 準備 | 操作 | 期待 |
| --- | --- | --- | --- |
| A Web と同じ結果 | `down -v` | `<cli> --site-url=<config.base>/ --base-url=/`（言語は既定の ja） | 終了コード 0。`ref-base.*` と差 0（`.htaccess` も） |
| B サンプルあり | `down -v` | A に `--sample-data` | `ref-sample.*` と差 0 |
| C 入れたあとのサイト | B のあと | `curl -H 'Accept-Language: ja' <base>/`、`smoke.js`、`<evo> health:check`、`<evo> migrate:status`、`<evo> migrate` | 公開側 200、スモークが通る（ログインを含む）、`0 pending`、`Nothing to migrate.` |
| D `--check` | `down -v` | `<cli> --check` | Q5 の形で全部 `[OK]`、終了コード 0。DB に表が無い、`config.inc.php` が無い、`temp/export` などが作られていない |
| E 足りない値 | `down -v` | `docker exec ... php evo.php install`（何も渡さない） | 足りない値の名前を並べて終了コード 1。何も変わらない |
| F 使い方の誤り | | `--db-password=x`、知らない引数、同じ指定 2 回、`--base-url=http://x/`、`--site-url=:bad` | それぞれ使い方の文で終了コード 1。パスワードのオプションは環境変数を案内する |
| G 弱い管理者のパスワード | `down -v` | `EVO_ADMIN_PASSWORD=admin` など | `adminProblem()` の理由ごとの英語の文で終了コード 1（`--check` でも同じ） |
| H インストール済み | A のあと | A と同じ操作をもう一度 | `Already installed ...` で終了コード 0。`$lastInstallTime` が変わらない |
| I アップデート待ち | A のあと `DELETE FROM modx_migrations LIMIT 1` | A と同じ | `... Run php evo.php migrate.` で終了コード 1。何も変わらない |
| J 設定ファイルがあり DB が空 | A のあと DB の表を全部消す | A と同じ | 途中まで入ったサイトの文で終了コード 1。`config.inc.php` は残る |
| K 接頭辞が使われている | A のあと `config.inc.php` を退避 | A と同じ | 終了コード 1、何も変わらない |
| L 途中で止まった残り | 段階 2 の C の DB | A と同じ | 入る（終了コード 0） |
| M DB が無い | 段階 3 の GRANT、`down -v` | `--db-name=evo485_cli` | `Created database evo485_cli (utf8mb4_general_ci)` のあと入る |
| N DB を作れない | GRANT なし | `--db-name=evo485_x` | `Could not create database ...` で終了コード 1 |
| O DB につながらない | | `--db-host=nohost` | 接続の失敗の文で終了コード 1 |
| P SQL の失敗 | 段階 2 の C と同じ準備に、`modx_site_content` に行を入れない | A と同じ | 作った表だけを消し、`config.inc.php` は無く、終了コード 1。ログのパスを案内する |
| Q `install/` が無い | `mv install /tmp/install.keep`、`down -v` | A と同じ | 入る。`install/` の案内の行は出ない。終わったら戻す |
| R 別のユーザー | | `docker exec -u root ...` で A | `manager/ is owned by ...` で終了コード 1、何も変わらない |
| S 書き込めない | `chmod 0555 manager/includes` | A と同じ | 確かめで止まり終了コード 1。DB は変わらない。終わったら戻す |
| T 環境変数と違う値 | | `--db-host=db2`（環境変数は `db`） | D12 の警告（接続できなければ続けて O の失敗） |
| U `.htaccess` | `down -v`、`sample.htaccess` あり | `--base-url` なしで A | 警告（`migrate --base-url` の案内）で終了コード 0。続けて `<evo> migrate --base-url=/` で置ける |
| V インストール前のほかのコマンド | `config.inc.php` なし | `<evo> help`、`<evo> db:tables` | `This site is not installed ...` で終了コード 1（main は出力なしの 0） |
| W DB につながらないサイトのほかのコマンド | A のあと DB を止める（`docker stop <名前>-db`） | `<evo> db:tables` | 標準エラーに `Cannot access db ...`、終了コード 1。終わったら `docker start` |
| X レンタルサーバーに近い形 | 作業ツリーの持ち主と同じユーザー（`-u $(id -u)`）で動かす | A | 入る（D11 の確かめに当たらない） |
| Y Web の道 | `down -v` | `setup-site.js --web --no-settings` | `ref-base.*` と差 0（段階 4 の入口の変更が Web に影響しない） |
| Z setup-site.js の既定 | `down -v` | `setup-site.js --sample --editor`、続けて `ci-verify.sh` | 通る。2 回目の `setup-site.js` は「インストール済み」で飛ばす |
| AA アップデート | 1.3.3J のフィクスチャ | Web のアップデーター、`<evo> migrate --skip-utf8mb4` | どちらも `verify-upgrade` が通り、`migrate` の出力が main と同じ |
| AB PHP 7.4 + MySQL 5.7 | | A・B・D・V | 同じ結果 |
| AC root で動かしたときのファイル（段階 3 からの申し送り） | `down -v` | `docker exec -u root ...` で A（R で止まるなら、止める前に作るものが無いことを見る） | 作られるファイルとディレクトリ（`config.inc.php`・`temp/cache/`・`temp/export/`・`temp/backup/`・`content/` の下・`.htaccess`）の持ち主と権限を `find ... -printf '%u %m %P'` で見て、Web のユーザーが書けないものが残らない |

### ほかの確かめ（各段階）

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit
    docker exec -w /var/www/html <名前>-app php .github/scripts/doc-ref-lint.php     # 0 violations
    docker exec -w /var/www/html <名前>-app php .github/scripts/security-lint.php
    docker exec -w /var/www/html <名前>-app php .github/scripts/lang-key-lint.php
    docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in <変えた PHP のファイル>; do php -l "$f"; done'

ドキュメントを変えた段階では、コミットの前に `/doc-audit` を通す（AGENTS.md の「コミット前（ドキュメント変更時）」）。

完了の条件（Issue の「完了条件案」のうち、本人の決定で残るもの）: `--no-interaction` に当たる非対話のインストールができる（対話の入力は作らない）、オプションで入れられる、パスワードを引数以外で渡せる、サンプルの有無を選べる、Web と CLI が DB の表・初期データ・設定ファイルを同じ処理で作る、CLI にセッション・リクエスト・ブラウザーが要らない、入れた直後から公開側が動く、設定の保存を完了の条件にしない、途中まで入ったサイトを見分けて壊さない、入れたサイトでの再実行の動きが決まっている、失敗を終了コードで見分けられる、`--check` がある、Web のインストールとアップデートが壊れていない、CLI と Web の両方に確かめがある（PHPUnit と夜間の検証）。設定ファイルと JSON の出力は Q2・Q5 の答えに従う。

## Idempotence and Recovery

- 各段階は前の段階のブランチの上に積む。前の段階がマージされたら、`git rebase origin/main` して PR の base を main に戻す。段階 4 のブランチ（`feat/485-cli-install`）は、着手のときに段階 3 の上へ載せ直す（Concrete Steps の段階 4 の冒頭）。
- 検証で `install/` のファイルを動かした・権限を変えたときは、その場面の終わりに戻す（表の「終わったら」）。`git status` で作業ツリーに意図しない差が無いことを、場面ごとに見る。
- インストールすると作業ツリーに `manager/includes/config.inc.php` と `.htaccess` ができ、`sample.htaccess` が消える。CLI で置いたときは `setup-site.js` が書き戻さないので、`git restore sample.htaccess` で戻す。`config.inc.php` を消すときは、開発者自身の設定ファイルでないことを確かめる（検証環境の DB を `down -v` で消すと、設定ファイルだけが残る）。
- 基準（`<work>/ref-*`）は main（adf4306fd）のもの。main が進んで新規インストールの結果が変わる変更（初期データ・表の定義・同梱の要素の版）が入ったら、基準を取り直す。
- 段階 1 のマイグレーションは 2 回流しても何もしない（消すものが無い）。段階 4 の `install` は、Q4 の表のとおり、入れ終わったサイトでは何も変えない。途中で失敗したときは、この実行で作った表だけが消える（作った DB は残る）。`config.inc.php` を書いたあとの失敗（要素・サンプル）は、マイグレーションが記録されずアップデート待ちのまま残るので、`php evo.php migrate` で仕上げられる（Web と同じ）。

## Artifacts and Notes

- Issue: #485
- 親: #2076（要素の登録・更新の共通処理は #2075。同梱の要素の投入は `EvoElementInstaller` を通す。この計画では要素の入れ方を変えない）
- 関連: #2352・#2353・#2362・#2351・#2310（CLI のアップデートの一連）、#2277（Web と CLI の共通化）、#668（`system:upgrade`）
- ブランチ: 段階 1 `refactor/485-install-sql-to-core`、段階 2 `refactor/485-install-steps-to-core`、段階 3 `refactor/485-install-preflight`（どれも Issue に紐づけない）、段階 4 `feat/485-cli-install`（`gh issue develop` で紐づけ済み。この計画のコミットもここ）
- 想定のコミットと PR の題は、各段階の Concrete Steps の末尾
- `assets/docs/core-issues.md` に「インストール前のサイトや DB につながらないとき、CLI が何も出さずに終了コード 0 で終わる」を書いた（段階 4 で解決済みにする）
- 実装と検証が済んだら、先に「ExecPlan の実装と検証が完了した」ことを告げ、本人の確認のあとで `.agent/PLANS.md` の「完了処理プロトコル」に従ってアーカイブする

## Interfaces and Dependencies

段階 2 のあと（`manager/includes/setup.class.inc.php`）:

    EvoSetup::install(array $options): array   // ['finished' => bool, 'errors' => int, 'events' => array]
      options: charset, collation, admin[username, email, password_hash], manager_language,
               config[database_server, database_user, database_password, dbase, table_prefix],
               sample_data (bool), elements (?array), site_url (?string), htaccess (?array)
    出来事の step（増えるもの）: default_settings, site_id, site_url, sample_data, cleanup_tables
    既存の step（新規でも出る）: database_default, create_tables, event_names, database, write_config,
               elements, private_flags, mail_texts, record_migrations, htaccess, cleanup
    EvoDbTables::listNames(): ?array
    EvoInstallLog::write(string $message, array $context = []): void
    EvoInstallLog::path(): string
    EvoInstallLog::registerErrorHandlers(): void

段階 3 のあと（`manager/includes/install_preflight.class.inc.php`）:

    EvoInstallPreflight::requiredTablesExist(): bool
    EvoInstallPreflight::connect(string $host, string $user, string $password, int $timeout = 2): bool
    EvoInstallPreflight::installableCollations(): array
    EvoInstallPreflight::isInstallableCollation(string $collation): bool
    EvoInstallPreflight::normalizePrefix(string $prefix): string
    EvoInstallPreflight::inputProblem(string $dbName, string $collation, string $prefix): string
    EvoInstallPreflight::databaseState(string $dbName, string $prefix): string   // missing|free|leftover|in_use
    EvoInstallPreflight::createDatabase(string $dbName, string $collation): bool   // 形の誤りは InvalidArgumentException（databaseState() も）
    EvoInstallPreflight::prepareDirectories(): array
    EvoInstallPreflight::checks(): array   // [['key' => 言語のキー, 'ok' => bool], ...]
    EvoInstallPreflight::adminProblem(string $username, string $email, string $password): string

段階 4 のあと:

    php evo.php install [--db-host=<host>] [--db-name=<name>] [--db-user=<user>] [--table-prefix=<prefix>]
                        [--collation=<collation>] --admin-user=<name> --admin-email=<email> [--language=<code>]
                        [--sample-data] [--site-url=<url>] [--base-url=<path>] [--check] [--help]
      環境変数: DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD, TABLE_PREFIX, EVO_ADMIN_PASSWORD
      終了コード: 0（入れた・入っていた・--check が通った）、1（それ以外）
    定数 EVO_CLI_INSTALL（evo.php が install のときだけ決める）
    init::in_installer(): bool
    cli_install_args(array $args, array $env): array
    cli_install_missing(array $values): array
    cli_install_state(array $facts): string
    cli_print_setup_event(array $event): void   // migrate と install が共有
    cli_print_htaccess(string $result, string $baseUrl): void

Web の画面の入口（`install/index.php` の action、`connection.*test.php` の応答の HTML の id、`convert.innodb.php` の JSON）の形は変えない。外の依存は増やさない。PHP 7.4 で動く書き方にする（`match`・名前付き引数・union 型を使わない）。
