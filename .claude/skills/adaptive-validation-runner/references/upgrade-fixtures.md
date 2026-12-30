# 古い版の DB（アップグレードのフィクスチャ）

アップグレード（`install/` のアップデーターと `manager/includes/migrations/`）を、古い版の DB から確かめるための道具。
`.github/validation/upgrade-fixture.js` が、リリースタグの CREATE TABLE と最小のデータから古い版の DB を作り、アップグレード後のスキーマを今の新規インストールと比べる。
検証環境（`environment.md`）は先に立ち上げ、`setup-site.js` で今の版を入れておく。

## 使い方

リポジトリ（作業ツリー）のルートで実行する。`environment.md` の「並走するとき」のとおり、毎回の先頭に `EVO_VALIDATE_NAME` と `EVO_BIND_IP` を付ける。`playwright` は使わないので `NODE_PATH` は要らない。

```bash
# <uf> = EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> EVO_WORK_DIR=<work> node .github/validation/upgrade-fixture.js
<uf> snapshot <work>/ref.tsv          # 1. 今の版の新規インストール直後の形（比べる元）
<uf> build 1.0.0J                      # 2. <work>/fixture-1.0.0J.sql を作る
<uf> load <work>/fixture-1.0.0J.sql    # 3. 検証用 DB を古い版の DB に置き換える
<uf> migrate                           # 4. （M3 以降）ランナーを流す
<uf> create-tables                     #    manager/includes/setup/create_tables.sql を流す
<uf> snapshot <work>/after.tsv         # 5. 上げた後の形
<uf> diff <work>/ref.tsv <work>/after.tsv
```

道具（`snapshot` の書き方）を更新したら、比べる基準の `ref.tsv` も同じ版の道具で取り直す（書き方を変えると、それより前に取った TSV とは比べられない）。

| 副コマンド | 役割 |
| --- | --- |
| `build <tag> [--out <file>] [--charset utf8mb3\|utf8mb4]` | `git show release-<tag>:<path>` で CREATE TABLE を取り出し、`upgrade-fixture-data.sql` を足して SQL を作る。出力先は `$EVO_WORK_DIR/fixture-<tag>.sql`（`--charset utf8mb4` は `fixture-<tag>-utf8mb4.sql`。作業用ディレクトリはリポジトリの外に置く）。元の文にある CREATE TABLE を 1 つでも取り出せなければ止まる。データの列は、そのタグの CREATE TABLE に合わせて外す（「フィクスチャのデータ」）。文字セットは「タグと CREATE TABLE の元」を見る |
| `load <file>` | 接頭辞（`EVO_TABLE_PREFIX`、既定 `modx_`）の表をすべて消してから、ファイルを流し込む。`EVO_VALIDATE_NAME`（か `EVO_DB_CONTAINER`）が無いと止まる（既定のコンテナ名で別のセッションの表を消さないため）。消す前に、対象のコンテナ名と表の数を出す。管理者（ID 1）のパスワードは、流し込む前の DB の値を引き継ぐので、`admin` / `Passw0rd!2026` でログインできる |
| `migrate` | 作業ツリーのランナーだけを流す（CLI の `php evo.php migrate` の確かめと、`EvoSetup::upgrade()` のほかの手順は通さない）。アプリのコンテナで `manager/includes/cli/bootstrap.php` を読み込んでから `(new EvoMigrator())->run()` を呼ぶ。適用した ID を `Applied <ID>` で 1 行ずつ出し、失敗は ID とエラーを出して終了コード 1。キャッシュは消さない |
| `record-migrations <tag>` | `release-<tag>` の `manager/includes/migrations/` のファイルを、マイグレーションの記録の表に「適用済み」として入れる（表は `EvoMigrator::ensureTable()` で作る）。1.3.0J 以降のサイト（baseline を通して記録した DB）の再現に使う（記録が無いと、`php evo.php migrate` は 1.2 系以前の DB と同じく baseline から流す）。そのタグにランナー（`migrator.class.inc.php`）が無ければ（1.2 系以前）、何も記録せず終了コード 2。ランナーがあるのにファイルが 0 本なら失敗 |
| `verify-utf8mb4 <label>` | `php evo.php migrate --convert-utf8mb4` のあとを確かめる。接頭辞つきの表と文字列の列に `utf8mb4_general_ci` 以外が 0 件、`config.inc.php` の `database_connection_charset` が `utf8mb4`。落ちた確認は `::error::<label>: ...`、1 つでも落ちれば終了コード 1 |
| `verify-upgrade <label>` | `php evo.php migrate` のあとを確かめる。`settings_version` が `version.inc.php` の版、`manager_login_log` の表がある、同梱のプラグイン（無効でない行）・スニペット・モジュールの版が `assets/` の `manifest.json` と同じ（本体を手直しした `TopicPath` は元のまま）、同梱の要素と WebLogin の複製は `body_source` が `file`（`TopicPath` は `db`）、WebLogin の空だった文字が未設定で、変えた値が残っている、同梱の `ManagerManager` は同じ ID の行が更新されて行が増えず、設定値・実行順・無効な控えが残る、`system_eventnames` が `manager/includes/setup/system_eventnames.sql` と同じ、公開側のトップが 200。落ちた確認は `::error::<label>: <確認の名前>` で出し、1 つでも落ちれば終了コード 1 |
| `overlay <ref>` | app コンテナがマウントしている作業ツリー（古い版を入れたもの）に、`<ref>` を配布 zip と同じ形（`git archive`）で上書きする。新しい版に無いファイルは消さない（利用者が zip を上書きで展開するのと同じ）。今いる作業ツリーがマウントされていれば止まる（作業中の変更を消さないため）。上書きしたあと、OPcache が読み直すのを待つ。古い版のコードから上げるとき（「古い版のコードから上げる」）に使う |
| `create-tables` | `manager/includes/setup/create_tables.sql` を、インストーラ（`EvoSqlParser`）と同じ置き換え（`{PREFIX}`、`{TABLE_OPTION}` を `CHARSET=utf8mb4 COLLATE utf8mb4_general_ci`）で流す。アップデーターの順（ランナー → `create_tables.sql`）を手で再現するときに使う |
| `snapshot <out>` | 列と索引の定義を、1 行 1 項目の TSV に書く |
| `data-snapshot <out> [--since <UNIX 秒>]`（`--since=<UNIX 秒>` も可） | 接頭辞つきの表の行の中身を、1 行 1 行の TSV（`<表>\t<列>=<値>\t...`）に書く。表は名前順、行は主キーの順（無ければ全列の順）、列は名前順。値のタブ・改行は `\t`・`\n`、NULL は `<null>`。インストールのたびに変わる値は伏せる: 整数・DATETIME・TIMESTAMP の列と数字だけの文字列の値で、`--since` から書き出す時刻までのもの（`<time>`）、`manager_users.password`（方式とコストだけを残して `<hash:$2y$10>` のようにする。照合はスモークのログインで確かめる）、`system_settings` の `site_id` の行の値（`uniqid()` の形の 13 桁の 16 進のときだけ `<id>`。空や別の形は伏せずに出す）。新規インストールの結果を版どうしで比べるときに、`setup-site.js --no-settings` のあとで使い、`diff -u` で比べる。伏せる値を足すときは、同じコードで 2 回入れて差が 0 になるかで確かめる（`upgrade-fixture.js` の `MASK_COLUMNS`・`MASK_ROWS`）。サイトの URL（`fixed_site_url`）は伏せないので、比べる 2 つは同じアドレスで入れる |
| `diff <ref> <target>` | 2 つの `snapshot` を比べる。違いがあれば終了コード 1、無ければ 0。`<ref>` に無い表は「残す表」として別に数え、違いには入れない |

アップデーターを実際に通すとき（M5 以降）は、`load` のあと Playwright で `install/` を進める。`migrate`・`create-tables` は、アップデーターに組み込まれる前の段階と、ランナー単体の確認のための手順。

`load` は、読めた管理者のパスワードを `$EVO_WORK_DIR/admin-password.hex` に控える。`load` が途中で失敗するとテーブルにはフィクスチャの仮の値 `x` が残るが、次の `load` はこの控えを使って続けられる。控えが無い（`EVO_WORK_DIR` を付けていなかったなど）ときは止まって知らせるので、`setup-site.js --reinstall` で今の版を入れ直す（DB の表が残っているとインストール済みと見なされるので、先に表を消すか `down -v` する）。環境を入れ直したら、古い控えを消す（`load` は読めた値で控えを上書きする）。

`load` のあとは、アプリのコンテナで `rm -f temp/cache/*.idx.php` を行い、キャッシュの索引を消してから始める（`ci-upgrade.sh` の `drop_cache_index()` と同じ）。前の版の索引が残っていると、起動処理が古い DB を読む道を通らず、そこで止まる不具合を見落とす。

### 環境変数をまとめるラッパー

コマンドごとにシェルを引き継がない実行環境では、環境変数を毎回付ける代わりに、作業用ディレクトリ（リポジトリの外）に短いスクリプトを置く。

```bash
#!/bin/bash
# <work>/uf.sh（chmod +x する）。リポジトリのルートへ移ってから道具を呼ぶ
cd <リポジトリ（作業ツリー）のルート> || exit 1
EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> EVO_WORK_DIR=<work> \
  exec node .github/validation/upgrade-fixture.js "$@"
```

`<work>/uf.sh load <work>/fixture-1.0.0J.sql` のように使う。

### `migrate`（道具）と `php evo.php migrate`（CLI）の違い

| | 道具の `migrate` | CLI の `php evo.php migrate` |
| --- | --- | --- |
| 行うこと | ランナー（`EvoMigrator::run()`）だけ。1 本ずつ記録する | アップデート待ちのとき、アップデーターと同じ手順（`EvoSetup::upgrade()`）を最後まで行う。マイグレーションの記録は、すべての手順のあとでまとめて行う |
| ガード | 通さない | 通る。1.0.0J より古い DB・InnoDB でない本体の表が残るのに `--convert-innodb` が無い DB・utf8mb4 の対象の表があるのに選択肢が無い・`config.inc.php` を書けない、のどれかで、何も変えずに終了コード 1 |
| キャッシュ | 消さない | 最後の後片付けで消す |

夜間の確認（`.github/validation/ci-upgrade.sh`）は、どのタグも本体の `php evo.php migrate`（`EvoSetup::upgrade()`）で上げて `verify-upgrade` で確かめる。utf8mb3 のフィクスチャは `--skip-utf8mb4` で上げる（変換は text 系の列を広げ、新規インストールと列の型が変わるため、`diff` と両立しない）。タグによって付けるオプションが変わる。

- 1.3.0J 以降: `record-migrations` で記録を入れてから上げる
- 1.2 系以前: 記録の無い DB のまま、`--convert-innodb` を付けて上げる（1.0.0J〜1.1.0J は MyISAM で作られる。InnoDB の表だけのタグでは何もしない）。baseline は `upgrade()` の中のランナーが流す
- どちらも、上げたあとに `diff` で新規インストールと比べ、2 回目の `migrate` が `Nothing to migrate.` だけを出すことを確かめる
- 変換: 1.3.0J の utf8mb3 だけは、続けて `--convert-utf8mb4` で上げる脚も通し、`verify-utf8mb4` で確かめる（表の差は取らない）
- 1.3.x の脚のデータ: 記録の表に baseline を入れてあるが、データは baseline より前の形のまま（baseline は流さない）。`manager_language` を `ja` に移すことの確認は、baseline を流す 1.2 系以前の経路だけで行う
- タグの選び方: ランナーが入った最初の 1.3.0J と、最新のリリース。最新は毎週のリリースで差し替える（`upgrade-tags.txt` の冒頭）

古い版の DB にランナーだけを流す確認（baseline を直すときなど）は、道具の `migrate` を使う。CLI は、1.0.0J 以降のサイトを Web のアップデーターの代わりに上げるときと、開発中に足したマイグレーションを流すときに使う（CLI の README の `migrate`）。

### load した直後は管理画面に入れないことがある

古い版の DB は、アップデーターを通すまで今のコードの管理画面が動かない。

- 1.0.0J・1.0.6J: `/manager/` が HTTP 500（`site_htmlsnippets.published` などの列が無い）
- 1.0.14J.r9 以降: ログインすると、アップデーター（`/install/`）へ飛ぶ

`lib.js` の `login()` は `#mainPane` を待つので、古い DB では失敗に見える。ログインの成否と、その先の行き先は、画面を開かずに curl の 2 回で見る（cookie を `-c` / `-b` で持ち回る）。ログインの POST に CSRF トークンは要らない。

```bash
# 1 回目: ログイン。302 で Location が /manager/ なら成功。200 なら失敗（本文に <script>alert(...) が出る）
rm -f <work>/cj.txt
curl -s -c <work>/cj.txt -b <work>/cj.txt -o /dev/null -D - -H 'Accept-Language: ja' \
  --data-urlencode 'username=admin' --data-urlencode 'password=Passw0rd!2026' \
  http://<アドレス>/manager/processors/login.processor.php | grep -i -E '^(HTTP|location)'
# 2 回目: 同じ cookie で入口を開く。アップデーターへ送るのはここ（login.processor.php ではない）。
# 302 で Location が /install/ なら送られている。500 なら DB が古すぎて入口が動かない
curl -s -c <work>/cj.txt -b <work>/cj.txt -o /dev/null -D - -H 'Accept-Language: ja' \
  http://<アドレス>/manager/ | grep -i -E '^(HTTP|location)'
```

確かめた結果（mariadb:11、この作業ツリー）:

| load したフィクスチャ | 1 回目（ログイン） | 2 回目（`GET /manager/`） |
| --- | --- | --- |
| 1.0.0J | 302 → `/manager/`（成功） | 500 |
| 1.0.20J | 302 → `/manager/`（成功） | 302 → `/install/` |
| 1.2.3J | 302 → `/manager/`（成功） | 302 → `/install/` |
| 1.2.3J で誤ったパスワード | 200（本文に `alert('Incorrect username or password entered!')`） | — |

アップデーターを通したあとは、通常どおり `login()` が使える。

### ログの検証の前に `temp/logs/system/` を消す

`down -v` で消えるのは DB だけで、`temp/logs/system/` は作業ツリーに残る。`log:search` で件数を数える検証（重複行の件数、長さの確認のログなど）は、前の実行のログが混ざらないよう、先に消してから行う。

```bash
rm -rf temp/logs/system/*
```

## タグと CREATE TABLE の元

| タグ | ファイル |
| --- | --- |
| 1.0.0J〜1.0.6J | `install/setup.sql`（CREATE TABLE のあとの `upgrade-able[[` の ALTER の塊は使わない） |
| 1.0.7J〜1.0.16J | `install/sql/both_createtables.sql` |
| 1.0.17J〜1.3.x | `install/sql/create_tables.sql` |
| 1.4.0 以降 | `manager/includes/setup/create_tables.sql`（タグにこのファイルがあれば、こちらを読む） |

`build` は CREATE TABLE の文だけを使い、同じ表が 2 回出てきたら最初のものを使う。次の置き換えをする。

- `{PREFIX}` を接頭辞に、`TYPE=MyISAM` を `ENGINE=MyISAM` に（今の MariaDB は `TYPE=` を受け付けない）
- `{TABLE_OPTION}` を文字セットの指定に。1.0.16J までは文字セットを書かないので、`ENGINE=` のあとに同じものを足す。`--charset` で選ぶ。
  - `utf8mb3`（既定）: `DEFAULT CHARSET=utf8mb3 COLLATE utf8mb3_general_ci`。インストーラの utf8mb4 への変換より前の、古いサイトの状態を再現する。照合順序は、古いサイトを作った MySQL 5.x の utf8 の既定。書かないと DB の既定になり、MariaDB 11 では古いサイトに無い `utf8mb3_uca1400_ai_ci` になる（1.3 系のアップデーターはこの名前の表の照合順序を読めず、マイグレーションの記録の表を作れずに止まる）
  - `utf8mb4`: `DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_general_ci`。1.1.0J 以降のサイトの多くは、アップデーターの utf8mb4 への変換（`EvoSetup::convertToUtf8mb4()`。照合順序は `utf8mb4_general_ci`）で変換済みなので、その状態を再現する

  1.0.0J を utf8mb4 のまま作ると、MyISAM の索引の長さの上限（1000 バイト）で `aliasidx` が `alias(250)` に切られ、`name` の長い UNIQUE が内部で HASH になって、本物の古いサイトと違う形になる（`snapshot` は前置き長を比べるので `aliasidx` の違いとして出る。HASH は種類を FULLTEXT かどうかだけで比べるので出ない）。1.1.0J と 1.2.3J は列がすでに 245・191 なので、utf8mb3 と utf8mb4 のフィクスチャの `snapshot` に違いは無い（`diff` で 0 件。確かめた）
- エンジンは定義のとおり。1.0.0J〜1.1.0J は MyISAM、1.2.0J 以降は `ENGINE=` が無いので DB の既定（InnoDB）

### 動作確認済みのタグ

`build` と `load` は、`.github/validation/upgrade-tags.txt` のタグのすべてで、`--charset` の両方ともエラー無しで終わる（Docker の mariadb:11）。一覧はそのファイルが正本で、夜間の CI（`nightly-validation.yml`）もこれを使う。

1.3.0J は、release/1.3.x へ `overlay` してアップデーターで 1.3.1J まで上がることも確かめた（PHP 8.4）

1.0.0J のフィクスチャと今の新規インストールの差は、ExecPlan `.agent/plans/archive/2026-10-30-migration-mechanism-modernization.md` の Context「1.0.0J と今の最終形の差」の表と同じ項目になる。

## フィクスチャのデータ

`.github/validation/upgrade-fixture-data.sql`。アップグレードの処理が読む古い値を入れる。データは 1 つで、版ごとの写しは作らない。
`build` は、INSERT の列をそのタグの CREATE TABLE と照らし、その表に無い列（例: 1.3.0J で消えた `user_roles.messages`）を値ごと外して、外した列を表示する。表そのものが無いときは止まる。
値は数・`NULL`・`'…'` だけで書く（`build` が値を列ごとに分けるときに読む形）。

- システム設定: `settings_version`（そのタグの版）・`install_version`（main を入れたサイトにある行の再現。どのリリースのタグのインストーラも書かず、main の d98d88609 から。値は便宜上そのタグの版）・`manager_theme`（`MODxCarbon`）・`which_editor`（`TinyMCE7`）・`site_id`（配布の既定値）・`site_url`・`emailsender`（`you@example.com`）・`custom_contenttype`・`topmenu_site`（古い既定。マイグレーションが行を消すことを確かめる。#2287）・`validate_referer`・`upload_maxsize`（`1048576`）・`use_udperms`・`csrf_token`・`manager_language`（`japanese-utf8`）・`fe_editor_lang`（`english`）。この 2 つは古い版が入れる名前のまま入れ、マイグレーションが `manager_language` を `ja` に移すこと、`fe_editor_lang` の行を消すことを確かめる（#2144・#2241）
- 管理者（ID 1）と、ロール 1（`empty_trash=0`。利用者が外した権限）、ロール 2（`save_role=1` で一部の権限が 0）。このフィクスチャをアップデーターで上げると、権限の依存のマイグレーションがロール 2 から `save_document`・`new_document`・`save_role` を外し、システムログの警告とダッシュボードの設定の確認に出る（不具合ではない）
- 文書: `type=''` の 5 件（`http://example.com/` の中身、`feed.xml`・`site.js`・`site.css`・どれにも当たらないもの）、alias が文字列 `NULL` の 1 件
- テンプレート: `content` が NULL の 1 件
- スニペット: プロパティに `&NULL=undefined;;` を含む 1 件
- プラグイン: 有効な `Inherit Parent Template`（`&inheritTemplate=...From First Sibling`、`auto_template_logic` の行は無い）と `Bottom Button Bar`、ふつうの 1 件
- スニペット `Ditto`（説明文の先頭に `<strong>1.0.0</strong>`。同梱の要素の更新の再現。`php evo.php migrate` が manifest の版へ上げる。本体は同梱のものにする。違うと手直しとみなされ、上がらない）
- スニペット `WebLogin`・`WebLoginCopy`（1.3 系までの雛形の、既定値の無い `logintext`・`logouttext`。空は未設定に戻り、変えた値は残る。`WebLogin` は版が古いので、マイグレーションのあとに入れ直される）
- スニペット `TopicPath`（本体を手直ししたもの。アップデートで上書きされない）
- プラグイン `ManagerManager`（古いバージョンの有効な行に、設定値と実行順を変えてある。ID の小さい無効な控えが 1 行。アップデートが同じ行を更新し、控えに触れない）
- イベント名: `system_eventnames` の ID 1 を旧い名前 `OnDocPublishedOld` にした 1 行（アップデーターが同梱の一覧の名前にそろえる）
- ユーザー設定: `user_settings` の `csrf_token`、管理者（ID 1）の `manager_language`（`japanese-utf8`。マイグレーションが `ja` に移す）

重複行（キーを持たない古い表にだけ入る。消すべき件数）:

| 表 | 入れる行 | 1.0.0J | 1.0.5J | 1.0.6J 以降 |
| --- | --- | --- | --- | --- |
| `site_plugin_events` | `(pluginid=1, evtid=1)` が 2 行（`priority` 5 と 2。小さい 2 を残す） | 1 | 1 | 0 |
| `member_groups` | `(user_group=1, member=1)` が 3 行（`id` の小さい行を残す） | 2 | 0 | 0 |
| `web_groups` | `(webgroup=1, webuser=1)` が 2 行 | 1 | 0 | 0 |
| `user_settings` | `(user=1, tinymce_editor_theme)` が 2 行（`simple` のあと `advanced`。後の行が残る） | 1 | 1 | 0 |
| `web_user_settings` | `(webuser=1, lang)` が 2 行（`en` のあと `ja`。後の行が残る） | 1 | 1 | 0 |

1.0.5J の `member_groups`・`web_groups` は、定義に UNIQUE が既にあるので重複が入らない。1.0.6J 以降は主キー・UNIQUE が既にあり、重複は入らない（1.0.6J の `user_settings` / `web_user_settings` は主キーが `setting_name` だけなので、同じ名前の行は 1 行しか入らない）。重複を消す処理を確かめるのは、1.0.0J と 1.0.5J。

### タグごとに欠けている `user_roles` の列

今の `user_roles`（72 列）に対して、フィクスチャの `user_roles` に無い列（全タグを `load` して `INFORMATION_SCHEMA` で確かめた）。baseline が列を足し、足したときだけロール ID 1 を 1 にする処理（M3・M4）の確認に使う。

| タグ | 欠けている列 |
| --- | --- |
| 1.0.0J | `move_document`・`remove_locks`・`view_schedule` |
| 1.0.5J・1.0.6J | `move_document`・`view_schedule` |
| 1.0.7J・1.0.10J・1.0.14J.r9・1.0.16J・1.0.17J | `move_document` |
| 1.0.20J 以降（1.0.26J・1.1.0J・1.2.0J〜1.2.3J） | なし |

`empty_trash`・`edit_chunk` などの権限の列は、1.0.0J のフィクスチャにすでにある。

## 比べる項目と比べない項目

`snapshot` / `diff` が比べるのは次のとおり。

- 列: 型（`COLUMN_TYPE`）・NULL 可否・既定値・`EXTRA`（`auto_increment` など）。空の既定値は `<empty>`、既定値なしは `<none>`、空の `EXTRA` は `-` と書く（行末の空が落ちないように）
- 索引: 名前・一意かどうか・種類・列の並び（前置き長を含む）。種類は FULLTEXT かそれ以外かだけ（MariaDB は長い UNIQUE を HASH と報告するなど、サーバーの事情で変わるため）

比べない項目と理由:

- 列のコメント・表のコメント: 動作に関係しない
- 列の順: ALTER で足した列の位置は AFTER で決まるが、読む側は列名で読む
- 文字セットと照合順序: 利用者がアップデーターで選ぶ utf8mb4 への変換（`EvoSetup::convertToUtf8mb4()`）の役
- ストレージエンジン: 古いサイトの MyISAM を変える処理がもともと無く、この計画の非対象

`diff` の出力は、`なし`（`<ref>` にあって `<target>` に無い列・索引）、`余分`（`<ref>` に無い列・索引）、`相違`（定義が違う）、`表なし`（`<ref>` にあって `<target>` に無い表）の 4 種類。`<ref>` に無い表は「残す表」（消えた表 `event_log`・`keyword_xref`・`site_content_metatags`・`site_keywords`・`site_metatags` のうち行が入っているもの（空なら `20261118_130000_drop_empty_retired_tables` が消す）や、サンプルの `jot_*`。利用者のデータが入っているので消さない）として別に出す。新規インストールでは作らないが、0 以外の値が入っていれば上げたサイトに残す列（`upgrade-fixture.js` の `KEEP_COLUMNS`。文書の `haskeywords`・`hasmetatags`。0 だけなら `20261207_120000_drop_retired_metatag_columns` が消す）も、「残す列」として別に出し、違いには数えない。

## 古い版のコードから上げる

1.3.0J 以降のように今の検証環境（PHP 8.4）で動く版は、DB だけでなくコードも古い版にして、新しい版を上書きしてからアップデーターで上げられる。

```bash
git worktree add --detach <work>/old release-1.3.0J      # 古い版の作業ツリー（今の作業ツリーとは別に作る）
docker compose -f <work>/old/compose.yml -f .github/validation/compose.validation.yml up -d --build
NODE_PATH=<work>/pw/node_modules node .github/validation/setup-site.js --sample --editor
<uf> build 1.3.0J && <uf> load <work>/fixture-1.3.0J.sql   # 要るときだけ。入れた直後の DB で足りるなら省く
<uf> overlay origin/release/1.3.x                         # 新しい版を上書きする
# このあと /install/ のアップデーターを最後まで進める
```

- **版の差し替えは `overlay` で行い、`rsync -a` や `cp -u` で作業ツリーどうしを写さない**: 大きさと更新時刻が同じファイルを飛ばすため、作業ツリーを同じ秒に作ると `version.inc.php` のような大きさの変わらないファイルが古いまま残る。`overlay` は `git archive` を展開するので、必ず書き、更新時刻はその版のコミットの時刻になる（前のファイルと時刻が変わるので、OPcache（`revalidate_freq=2`）は数秒で読み直す。`overlay` はその分を待つ）

## 古い版のコードを動かさない理由

1.0.0J〜1.0.15J は `mysql_*` 関数を使い（mysqli は 1.0.16J から）、PHP 7.0 以降には無い。標準の検証環境（php:8.4）では動かせないので、そのタグのコードを入れるのではなく、DB だけをフィクスチャで再現する。
1.0.16J〜1.1.0J を PHP 7.x のイメージで実際に入れるのは、手間に比べて得るものが少ない（スキーマはフィクスチャで同じに作れる）ので行わない。
1.2.0J〜1.2.3J は、今の検証環境で実際に入れて上げる手順（`environment.md` の「1.2 系で検証するとき」）も使える。

## DB の版

標準は mariadb:11。古い DB の版（`mariadb:10.4` など）や MySQL 5.7 で試すときは、`EVO_DB_IMAGE` で変えて環境を作り直す。手順は `environment.md` の「DB の版を変える」。
