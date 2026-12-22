# ExecPlan: 1.2 系以前の DB も CLI の migrate で上げられるようにする

## Purpose / Big Picture

ブラウザのアップデーター（`install/`）を開かずに、`php evo.php migrate` だけでアップデートを終えられるようにする。今は、マイグレーションの起点（baseline）を通していない DB、つまり 1.2 系以前から上げるサイトだけが、CLI で止まって Web のアップデーターへ案内される。ここを外し、Web で選ぶもの（時差の直し方）も CLI のオプションで選べるようにする。

CLI は対話を出さない。選ぶ必要があるのにオプションが無ければ、何も変えずに、何を選ぶかと次に打つコマンドを出して止まる（utf8mb4 の `--convert-utf8mb4`／`--skip-utf8mb4`、InnoDB の `--convert-innodb` と同じ形）。

2 段階に分け、1 段階を 1 PR とする。

| 段階 | すること | 利用者から見た違い |
| --- | --- | --- |
| 1 | `migrate` に時差の直し方のオプション `--offset-timezone=<直し方>` を足す。止まるときの文を、`db:query` の SQL の案内から、このオプションの案内に替える | 時差から時間帯を決められないサイト（1.3.0J からの更新でも起きる）が、SQL を手で流さずに CLI だけで上げられる |
| 2 | baseline を通していない DB で止める確かめ（`requiresInstaller()`）を消し、1.0.0J より古い DB を止める確かめを CLI にも置く。夜間の検証の 1.2 系以前の脚を、本体の `migrate` で上げる形に替える。管理画面の「データベースの更新が必要です」の文に `php evo.php migrate` を添える | 1.0.0J〜1.2.6J のサイトも、ファイルを差し替えたあと `php evo.php migrate` で上げられる。`install/` の無いサイトの管理者に CLI の道が示される |

## Progress

- [x] (2026-12-21) 今の作り（`requiresInstaller()`・baseline・Web のアップデーターの各段・CLI の確かめ・検証の道具）の調査、計画の作成
- [x] (2026-12-21) 本人の決定: Q1 は (a) `--offset-timezone=keep|shift|tokyo|php`、Q2 は (b) 管理画面の文に CLI を書き足す（Artifacts and Notes の「本人が決めたこと」）
- [x] (2026-12-21) 段階 1: `--offset-timezone`（PR 1。紐づけないブランチ `feat/2362-offset-timezone-option`）。実装・docs・O1〜O14 の検証まで。PHPUnit（7.4・8.5）445 件が通る。配布 zip は main より 1,382 バイト大きい（1,884,873 → 1,886,255）
- [x] (2026-12-21) 段階 2 の実装・docs・検証（V1〜V13・K・M）。PHPUnit（7.4・8.5）446 件が通る。配布 zip は main より 1,401 バイト大きい（1,884,873 → 1,886,274。段階 1 のブランチより 185 バイト小さい）
- [x] (2026-12-21) 段階 2: V7 の扱いは #2368 に分けた（Decision Log）。自己レビューの指摘で、1.0.0J〜1.0.6J の DB をキャッシュの索引なしで上げると起動処理が止まる不具合（`reloadChunks()` の `published`）を直した（Surprises）
- [x] (2026-12-21) 段階 2: PR 2 を出す（#2369。マージ済み。段階 1 は #2367）

## Surprises & Discoveries

行番号は aa5da4988（main。#2352 の PR #2366 のマージ）のもの。

- **Web と CLI のアップデートの手順は、すでに同じ `EvoSetup::upgrade()` を通っている**（`manager/includes/setup.class.inc.php:547-649`。#2277・#2352）。baseline も、Web と同じく `upgrade()` の中のランナーが流す。1.2 系以前の DB で Web だけが行っていることは、`upgrade()` の外の次の 4 つだけだった。
  1. 時差の直し方の選択（オプションの画面 `install/actions/options.php:69-78`、保存 `summary.php:12-19`、渡す `instprocessor.php:127`）。CLI は渡さず、選ぶ必要のあるサイトでは止まって `php evo.php db:query "INSERT ..."` の 1 行を案内する（`migrate.php:50-66`、`offset_timezone.class.inc.php:221-251`）。
  2. 1.0.0J より古い DB を止める確かめ（`install/index.php:86-89`、`install/functions.php:216-219` の `isUnsupportedOldDb()`。`site_plugin_events.priority` の列の有無）。CLI には無い。
  3. 管理画面へのログインと `settings` の権限（`guardUpgradeAccess()`）。CLI はシェルに入れる人が使うので要らない。
  4. 状態確認の画面のディレクトリの確かめ（`summary.php:34-176`。`assets/cache/`・`temp/export/`・バックアップの置き場所を作って書けるか）。1.3 以降の CLI の更新でも行っていないので、1.2 系以前に固有の差ではない（この計画では扱わない）。
- **InnoDB への変換は #2352 で CLI に入った**（`--convert-innodb`）。1.0.0J〜1.1.0J の新規インストールは MyISAM なので、これらのサイトは `--convert-innodb` が要る。Web も変換の段で `upgrade()` の前に変換するので、順序は同じ。
- **時差の直し方は、1.3.0J からの CLI の更新でも要る。** 移し替えのマイグレーション（`20261129_212445_move_server_offset_to_site_timezone`）は 1.3.1J から入った（`git ls-tree release-1.3.0J` に無く、`release-1.3.1J` にある）。1.3.0J のサイトを今 CLI で上げると、時差を決められないときは SQL を手で流すしかない。段階 1 はこのサイトにも効くので、段階 2 と分けた。
- **PHP の時間帯は、Web と CLI で同じになる。** 時差の判定（`EvoOffsetTimezone::phpTimezone()`）は PHP の時間帯で変わるが、1.0.6J〜1.2.6J の `config.inc.php` の雛形はどれも `date_default_timezone_set('Asia/Tokyo')` を書いている（`git show release-<tag>:install/tpl/config.inc.tpl`。1.0.6J は `install/config.inc.tpl`）。Web のアップデーターも CLI も、マイグレーションを流す時点では古い `config.inc.php` を読んでいる（Web は `managerConfigInstalled()` → `EvoConfigFile::load()` が include する。CLI は起動処理）。今の雛形（`manager/includes/setup/config.inc.tpl`）は時間帯を書かないので、`config.inc.php` を書き直したあとは php.ini の値になる。書き直しはマイグレーションのあと（`upgrade()` の並び）なので、移し替えの判定には効かない。利用者が `config.inc.php` から時間帯の行を消したサイトだけ、CLI の php.ini と Web の php.ini が違えば結果が変わりうる。CLI の止まる文に、判定に使った PHP の時間帯を出して気づけるようにする。
- **夜間の検証は、1.2 系以前の DB を `EvoSetup::upgrade()` で通していない。** `ci-upgrade.sh:76-90` の `upgrade_with_runner` は、検証の道具のランナー（`upgrade-fixture.js migrate`）と `create-tables` だけを流す。イベント名の同期・同梱の要素の入れ直し・`settings_version` の更新などは通らず、`verify-upgrade` もしていない。段階 2 で本体の `migrate` に替えると、1.3.x の脚と同じ確かめになる。
- **検証の道具のランナーは、CLI の起動処理（`manager/includes/cli/bootstrap.php`）を 1.0.0J の DB の上で読み込んで動いている**（`upgrade-fixture.js:390-397`、夜間に全タグ）。起動処理の `getSettings()` が古い DB で止まらないことは確かめられている。ただし、フィクスチャは DB だけを古くし、`config.inc.php` と `assets/cache/siteCache.idx.php` は今の版のもの。古い版の `config.inc.php`（`include_once __DIR__ . '/initialize.inc.php'` を含む）と古いキャッシュのファイルで CLI が起動できるかは、1.2.6J を実際に入れて上書きする検証（V6）で確かめる。
- **1.0.0J より古い DB では、CLI の起動処理が先に止まるかもしれない。** 起動処理の `getSettings()` は、`siteCache.idx.php` が無ければ作り直し（`document.parser.class.inc.php:1460-1466`）、そこでプラグインのイベントの表を読む。`priority` の列が無い DB では、`migrate` の確かめに届く前に SQL のエラーで止まる可能性がある（要確認。V7 で確かめる）。
- **`system:upgrade` の `cli_baseline_problem()` は働いていない。** `system-upgrade.php:113` が先に `updatePending()` で止める（baseline が未適用なら必ずアップデート待ち）。`system:upgrade` は 1.4 以降のサイトだけが使うので、`--offset-timezone` を渡す必要も無い（1.4 のコードは移し替えのマイグレーションを含み、`system:upgrade` はアップデート待ちのサイトでは動かない）。
- **CLI はメールの文面の言語の代わり（`manager_language`）を渡していない**（`migrate.php:81-89`。Web は `instprocessor.php:131` でインストーラーの言語を渡す）。`system_settings` に `manager_language` の行が無いサイトだけの差で、CLI は英語の文面を入れる（`seedMailTexts('')` → `getLexicon('en')`）。行が無いサイトの管理画面は既定の `ja`（`default.config.php:39`）で動くので、CLI は既定の値を渡すほうが合う。
- **段階 1 の検証で分かったこと**（mariadb:11 + PHP 8.4。1.3.0J・1.3.3J のフィクスチャ、utf8mb3 なので `--skip-utf8mb4` を付けた）
  - `docker exec <app> php -d date.timezone=UTC evo.php migrate` で、判定に使う PHP の時間帯を変えられる（O2 の文に `UTC` が出る）。今の `config.inc.php` は時間帯を書かないので、`-d` が起動処理より先に効く。
  - 選んだ直し方の表示の時間帯は、もとは判定に使った PHP の時間帯で、入れた `site_timezone` ではなかった（`tokyo` で `(tokyo, UTC)`）。自己レビューで `Applied the fix for server_offset_time (<直し方>, site_timezone: <名前>)` に直し、出来事の data とログの文脈に `site_timezone` を足した。
  - 1.3.3J のフィクスチャのように、移し替えが済んだのに `server_offset_time` の行が残り `site_timezone` の行が無い DB では、`pendingChoice()` が値を返す。`upgrade()` に値を渡すと移し替えの外で直し方を当ててしまうので、`migrate` は移し替えが未適用のときだけ値を渡す。
  - 1.3.3J のフィクスチャは、移し替えを記録済みにしたまま `server_offset_time` の行（0）が残り、`site_timezone` の行が無い（データが 1 つで、移し替えを流していないため）。`--offset-timezone` は無視され、付けないときと出力・表の形が同じ（O12）。
  - Web のアップデーターで `shift` を選んだ結果（O13）は、CLI の `--offset-timezone=shift`（O8）と同じ（`pub_date` が 32400 減る、`site_timezone` が `Asia/Tokyo`、`server_offset_time` の行が無い）。オプションの画面のいちばん近い予約の日時も、CLI の止まる文の `Nearest scheduled publishing ...` と同じ値になる。
- **段階 2 の検証で分かったこと**（mariadb:11 + PHP 8.4。K は PHP 7.4.33 + MySQL 5.7.44）
  - **V7: 1.0.0J より古い DB では、キャッシュの索引（`temp/cache/siteCache.idx.php`）が無いと、`migrate` の確かめに届く前に起動処理が止まる。** 起動処理の `getSettings()` がキャッシュを作り直し、`cache_sync.class.php:644` の `ORDER BY sysevt.name,pe.priority` が `Unknown column 'pe.priority'` で失敗する。標準出力に `Error` とだけ出て（改行なし）、**終了コードは 0**。DB は変わらない（表の形・全表の CHECKSUM・記録の表とも同じ）。システムログには SQL のエラーが残る。キャッシュの索引があれば（同じ DB で先に `health:check` を流して作った状態）、`migrate` の確かめに届き、`This database is from a version older than 1.0.0J ...` で終了コード 1、DB は変わらない。本物の 1.0.0J より前のサイトはキャッシュを `assets/cache/` に置いていたので、ファイルを差し替えた直後は索引が無く、前者になる。終了コード 0 は、起動処理の SQL のエラー全般（`messageQuit()`）の作りで、`migrate` に固有ではない。起動処理（`manager/includes/cli/bootstrap.php`）・`messageQuit()` はこの計画の範囲の外なので、扱いは未決（Progress）
  - **1.0.0J〜1.0.6J の DB は、キャッシュの索引が無いと `migrate` の確かめに届く前に止まっていた**（自己レビューの指摘、再現した）。起動処理がキャッシュを作り直すとき、`cache_sync.class.php` の `reloadChunks()` が `site_htmlsnippets` を `published='1'` で絞り、この列の無い DB で `Unknown column 'published'`（`Error`、終了コード 0）。1.0.7J 以降は列があるので通る。V3・V4 はフィクスチャを入れる前の今の版の索引が残っていたので、この道を通っていなかった。`reloadChunks()` を `_get_plugins()`・`setSnippetCache()` と同じく列を指定せずに読み、PHP で `published` が無ければ公開として扱う形に直した。直したあと、1.0.0J・1.0.5J・1.0.6J の DB で索引を消してから `migrate --convert-innodb --skip-utf8mb4` が通り（標準エラー・システムログの error なし。verify-upgrade と ref との差 0 件）、オプションなしでは InnoDB の文で止まる。今の DB では、非公開のチャンクは今までどおり読まない。作り直しのほかの読み出し（`_get_settings()`・`_legacy_cache()`・`_get_plugins()`・`_get_events()`・`setSnippetCache()`）は、1.0.0J の表にある列だけか列を指定しない読み方で、索引なしの 1.0.0J で止まらないことを実際に確かめた（`_get_events()` の `priority` は 1.0.0J からある）。`ci-upgrade.sh` の 1.2 系以前の脚も、索引を消してから上げる形にした
  - V8: V7 の DB（索引なし）で `/install/?action=mode` と `/install/` を開くと、今と同じ「このバージョンからはアップデートできません」の画面（`upgrade_old_db_not_supported` の文）。`EvoMigrator::isUnsupportedOldDb()` を通る。DB は変わらない
  - V6: 1.2.6J を mariadb:11 に新規に入れると、表はすでに InnoDB・utf8mb4_general_ci なので、`overlay` のあとの `migrate` はオプションなしで終わる（baseline を含む 47 本、終了コード 0）。古い `config.inc.php`（`date_default_timezone_set('Asia/Tokyo')` と `include_once __DIR__ . '/initialize.inc.php'` を含む）と古い `temp/cache/siteCache.idx.php` のまま起動できた。2 回目は `Nothing to migrate.`、管理画面にログインできる、PHP のエラーログに警告なし、システムログ（出どころ `Upgrade`）に error なし
  - V4: `ci-upgrade.sh` の全タグが `すべてのタグで成功`。1.0.0J〜1.2.6J の 36 本（utf8mb3・utf8mb4）が `-- 本体の php evo.php migrate --convert-innodb で上げる` を通り、`verify-upgrade` も通る。`--convert-innodb` は InnoDB の表だけのタグ（1.2.0J 以降）では何もしない
  - V5: 1.0.0J・1.0.20J・1.2.6J（utf8mb3）で、Web のアップデーター（既定の選択。InnoDB への変換の段・utf8mb4 への変換）と `migrate --convert-innodb --convert-utf8mb4` の結果が同じ（`snapshot` の差 0 件、「データの比べ方」の 9 本と表のエンジン・照合順序が同じ）。`system_settings` の `recent_update`（時刻）も外して比べる
  - V9・V11・M は、段階 1 のコード（`overlay` した 2 つ目の環境）と並べた。V9（1.3.0J・1.3.3J）は出力・標準エラー・設定の値が同じ。V11 は、同じ版の zip では版の確かめ（`not newer than the installed version`）で止まり、差し替えの前の確かめ（`cli_upgrade_preflight()`）に届かない。段階 2 の配布 zip の `version.inc.php` だけを 1.4.1 に書き換えた zip を `--driver=php` で渡し、確認の問い合わせ（`Refusing to continue without confirmation`）まで進むこと、出力が段階 1 と同じことを確かめた（1.3.0J を上げたサイト）。1.2.6J を上げたサイトでも同じところまで進む（段階 1 では 1.2.6J を上げられないので比べていない）
  - M: `manager_language` の行が無いサイトで、段階 2 は `ja` の言語ファイルの文面（`system_email_websignup`・`system_email_webreminder` と MD5 が同じ）を入れる。段階 1 は英語の文面を入れていた（1.3.0J のフィクスチャで並べた）
  - `smoke.js` は、ツリーのドラッグの「元の親を開いたまま、最後の子を外へ出す」の手前（47 件 PASS のあと）で `locator('#node99917 > .tree-row')` の待ち時間切れになることがある。同じ環境・同じファイルの組み合わせ（段階 1 のファイルに段階 2 の `migrator.class.inc.php` だけを重ねたもの）で、通る回（103 件 PASS）と止まる回があり、この変更とは関係のない揺れと判断した（段階 1 のコードで 2 回通り、段階 2 のコードと混ぜた組み合わせで 6 回止まり 1 回通った。止まるまでの 47 件の出力は、通る回と同じ）。段階 2 の変更はツリーに触れない
  - V12・V13: `install/` を退避すると、settings の権限のある管理者には 503 で足した文が出る（`manager_language` が `japanese-utf8` なら日本語、`english` なら英語）。権限の無いロールと公開側は今と同じ文で、`evo.php` を含まない。`install/` を戻すと `/install/` へ 302

## Decision Log

- 2026-12-21 / planner: **ExecPlan を作る。** アップグレードの処理と CLI のオプション（利用者が打つコマンド）を変え、夜間の検証の上げ方も変わる。`exec-plan` スキルの「作る側に寄せる」（インストーラ・アップグレードの処理を変える、互換に影響する）に当たる。
- 2026-12-21 / planner: **2 段階・2 PR。** 段階 1（時差のオプション）は 1.3.0J からの更新にも効き、baseline の止めと関係なく確かめられる。段階 2 は夜間の検証の形を変え、確かめる場面（古いタグ・本物の 1.2.6J・古い PHP と DB）が別。段階 1 の PR は Issue に紐づけないブランチ `feat/2362-offset-timezone-option` から、段階 2 の PR は `gh issue develop` で紐づけたブランチ `feat/2362-cli-upgrade-old-db` から出す（紐づいたブランチの PR は、マージで Issue を閉じるため）。段階 1 がマージされる前に段階 2 を出すときは、段階 2 の PR の base を段階 1 のブランチにする。
- 2026-12-21 / planner: **オプションの値は Web の選択肢の値（`EvoOffsetTimezone::choices()`）をそのまま使う**（本人が Q1 で (a) に決めた）。`keep`・`shift`（時差があるとき）、`tokyo`・`php`（時差 0 で PHP の時間帯が Asia/Tokyo でないとき）。選べる値の正本は `choiceTable()` の 1 か所で、CLI に別の名前の表を持たない。
- 2026-12-21 / planner: **そのサイトに当てはまらない値は止める。** たとえば時差 0 のサイトに `--offset-timezone=keep` を付けたときは、何も変えずに「このサイトでは `tokyo` か `php`」と出して終了コード 1。Web の `EvoOffsetTimezone::chosen()` は当てはまらない値を既定に読み替えるが、CLI でそれをすると利用者の打った値と違う直し方を黙って当てることになる。4 つのどれでもない値（打ち間違い）は、使い方を出して終了コード 1。
- 2026-12-21 / planner: **要らないサイトで付けても何もしない**（エラーにしない）。`--convert-innodb` と同じ。時差の移し替えが済んだサイト、時差から時間帯を決められるサイトでは無視する。
- 2026-12-21 / planner: **止まる文から `db:query` の SQL を消す**（互換を重ねない）。オプションで同じことができるので、手で SQL を流す道を残さない。`EvoOffsetTimezone::failureMessage()` は、移し替えのマイグレーションが止まるときにも使う（Web では、選ぶ必要のあるサイトでは必ず選ばせているので、実際に出るのは CLI だけ）。文は英語（ほかの CLI の文と同じ）。
- 2026-12-21 / planner: **CLI の止まる文にも、Web のオプションの画面と同じ材料を出す。** 時差・PHP の時間帯・足した結果のずれ、直し方ごとに「いちばん近い予約がアップデートのあとに動く日時」（`EvoOffsetTimezone::nearestSchedules()`）。Web と CLI で判断の材料をそろえる。
- 2026-12-21 / planner: **`system:upgrade` には `--offset-timezone` を足さない**（上の Surprises）。
- 2026-12-21 / planner: **`requiresInstaller()` と `cli_baseline_problem()` は消す**（段階 2）。代わりの「Web で上げる」案内は残さない。1.0.0J 以降のどの DB も、Web と同じ `upgrade()` を CLI で通せるため。Web が対象にする範囲（1.0.0J 以降）と CLI の範囲をそろえ、1.2 系だけに絞らない。
- 2026-12-21 / planner: **1.0.0J より古い DB の判定はコアに置く**（段階 2）。`install/functions.php:216` の `isUnsupportedOldDb()` の中身を `EvoMigrator::isUnsupportedOldDb(): bool`（static）へ移し、インストーラーの入口（`install/index.php:87`）と `migrate` が同じこれを呼ぶ。`install/functions.php` の関数は消す（呼ぶ側は 1 か所）。
- 2026-12-21 / planner: **CLI はメールの文面の言語の代わりに、設定の既定値を渡す**（段階 2）。`'manager_language' => (string) evo()->config('manager_language', '')`。行が無いサイトでは `default.config.php` の `ja` が届く（要確認: 起動処理の `getSettings()` のあとの `evo()->config()` が既定値を含むこと。`document.parser.class.inc.php:1393-1401`）。
- 2026-12-21 / planner: **夜間の検証の 1.2 系以前の脚は、本体の `migrate` で上げる**（段階 2）。`record-migrations` が終了コード 2（ランナーの無い版）を返したタグは、`upgrade_with_cli` に `--convert-innodb` を足して呼ぶ（MyISAM のタグ 1.0.0J〜1.1.0J で要る。要らないタグでは何もしない）。`upgrade_with_runner` は消す。検証の道具の `migrate`・`create-tables` は、ランナーだけを流す手作業の確かめ（baseline を直すとき）のために残す。
- 2026-12-21 / planner: **管理画面の「データベースの更新が必要です」の文に CLI を書き足すのは段階 2**（本人が Q2 で (b) に決めた）。どの版から上げるサイトにも CLI が当てはまるのは、baseline の止めを外したあとなので、段階 1 で足すと 1.2 系以前のサイトに誤った案内になる。文言は `manager/includes/lang/ja.php`・`en.php` の `update_upload_installer_message` の後ろに足すだけで、キーは増やさない（出す場所は `manager/index.php:120` の 1 か所。`hsc()` を通るので、文の中のコマンドはバッククォートで囲まない）。公開側のメンテナンスの表示（`update_in_progress_site_message`）と、権限の無い人への文（`update_in_progress_message`）は変えない。
- 2026-12-21 / planner: **`migrate` が終わったあと `install/` が残ることは、この計画で扱わない。** 1.3 以降の CLI の更新と同じで、`php evo.php health-check` が知らせる（`health-check.php:70`）。
- 2026-12-21 / planner: **状態確認の画面のディレクトリの確かめ（Surprises の 4）は扱わない。** 1.2 系以前に固有の差ではない。要るなら別の Issue にする。
- 2026-12-21 / worker（段階 1）: **CLI が受け取れる値の一覧は `EvoOffsetTimezone::ALL_CHOICES` に置く。** 引数を読む時点（`cli_migrate_args()`）では DB を見ないので、組み合わせごとの `choices()` は使えない。CLI に別の名前の表を持たず、クラスの定数を使い、使い方の文もこれから作る。直し方ごとの説明は `choiceTable()` の `description` の列に置き、DB の変更と同じ 1 か所で持つ。
- 2026-12-21 / coordinator（段階 2）: **V7（1.0.0J より古い DB で、キャッシュの索引が無いと起動処理のエラーで `Error`・終了コード 0 になる）は #2368 に分ける。** 直す場所は起動処理と `messageQuit()` で、この計画の範囲の外。今までも同じ止まり方で、回帰ではない。CLI の README に、#2368 で直すことを 1 行添える
- 2026-12-21 / worker（段階 2）: **`assets/docs/migrations.md` の「ファイルだけを差し替えて `install/` を置かないと」の段落の、管理画面の案内の説明にも `php evo.php migrate` を足す。** 足した文（`update_upload_installer_message`）の説明で、Concrete Steps の 9 の行（`:203-205`）の外だが、同じ節の同じ事実の説明なので合わせた。`upgrade-fixtures.md` の `record-migrations` の行の「`migrate` が止まらないために要る」も、記録が無いと baseline から流す、に直した
- 2026-12-21 / worker（段階 1）: **そのサイトで選べない値の文は、`does not apply to this site.` の 1 行に、付けなかったときと同じ文（`failureMessage()` と `scheduleHint()`）を続ける。** 選べる値だけを出す別の形を作らない。

## Outcomes & Retrospective

2026-12-21 に完了した。PR は 2 本（#2367・#2369）で、Issue #2362 は閉じた。

- できたこと: 1.0.0J 以降の DB を `php evo.php migrate` だけで上げられるようにした。時差の直し方は `--offset-timezone` で選べる。
- 残したこと: 1.0.0J より古い DB で、キャッシュの索引が無いと起動処理で止まる件は #2368。
- 学び: 前の版のキャッシュの索引が残ったまま確かめていて、1.0.0J〜1.0.6J の DB が起動処理で止まることを、自己レビューまで見つけられなかった。

## Context and Orientation

用語:

- **baseline**: マイグレーションの仕組みを入れる前の DB（1.0.0J 以降のどの版でも）を、今の形にそろえる最初のマイグレーション（`manager/includes/migrations/00000000_baseline.php`）。前半は表の形（長さの確かめ・古い表と列の片付け・列の追加と変更・重複行の除去・索引）、後半はデータ（ロール 1・設定でない行の削除・使えなくなった選択の既定への戻し・メールの送信元・親テンプレートの継承・文字列 `'NULL'` の片付け・古いファイルの削除）。版の条件は置かず、DB の状態だけで決める。これを記録していない DB が 1.2 系以前。
- **アップデートの手順**: `EvoSetup::upgrade()`（`manager/includes/setup.class.inc.php:547-649`）。InnoDB の確かめ → 時差の直し方の適用 → マイグレーション（記録しない）→ `create_tables.sql` → イベント名の同期 → utf8mb4 への変換 → SQL の確かめ → `config.inc.php` の書き直し → 同梱の要素 → 非公開の印 → メールの文面・テーマの切り替え・`settings_version`・マイグレーションの記録 → `.htaccess` → 後片付け。Web（`install/instprocessor.php:121-155`）と CLI（`manager/includes/cli/commands/migrate.php`）が呼ぶ。手順の正本の説明は `assets/docs/migrations.md` の「仕組みの全体」。
- **時差の直し方**: 古い版の設定 `server_offset_time`（秒）を、今の `site_timezone`（時間帯の名前）へ移すマイグレーション（`20261129_212445_move_server_offset_to_site_timezone.php`）が、時差と PHP の時間帯から名前を決められないときに選ぶもの。判定と選択肢は `EvoOffsetTimezone`（`manager/includes/offset_timezone.class.inc.php`）。
  - 時差があって、PHP の時間帯と足すと時間帯として表せない（例: PHP が Asia/Tokyo で時差 +9 → UTC+18）: `keep`（予約の日時を動かさない。時差は二重に足されていたとみなし 0 にする）・`shift`（予約の日時から時差を引く）。どちらも `site_timezone` は PHP の時間帯。
  - 時差 0 で、PHP の時間帯が Asia/Tokyo でない: `tokyo`（`site_timezone` を Asia/Tokyo）・`php`（PHP の時間帯）。
  - 選ぶ必要があるかは `pendingChoice()`（`server_offset_time` の行があり、`site_timezone` の行が無く、`resolve()` が決められない）。当てるのは `upgrade()` の `applyOffsetChoice()`（`setup.class.inc.php:664-677`）で、マイグレーションの前に DB の行を変える。
- **CLI の確かめ**: `migrate` が `upgrade()` の前に行う、何も変えない確かめ。`cli_baseline_problem()`（`cli-helpers.php:368-380`）と `cli_upgrade_preflight()`（同 `:390-437`。InnoDB → 時差（`migrate.php` が渡す関数）→ utf8mb4 の選択 → `config.inc.php` を書けるか）。最初に当たった問題の文を出して終了コード 1。
- **フィクスチャ**: 古い版の DB を、そのタグの CREATE TABLE と最小のデータから作ったもの。道具は `.github/validation/upgrade-fixture.js`、使い方は `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md`。夜間の検証は `.github/validation/ci-upgrade.sh` が `.github/validation/upgrade-tags.txt` の全タグ（1.0.0J〜1.3.2J）を utf8mb3・utf8mb4 の両方で上げ、今の新規インストールと表の形を比べる。データ（`upgrade-fixture-data.sql:78`）の `server_offset_time` は 0。

今の止まり方（main）:

- `php evo.php migrate` を 1.2 系以前の DB で流すと、`This database has not been upgraded with the installer yet. Upgrade it with the installer (install/) instead of php evo.php migrate.` で終了コード 1（`cli_baseline_problem()`）。
- 時差を決められないサイト（1.3.0J の DB など）では、`Cannot decide site_timezone ... (a) ... php evo.php db:query "INSERT INTO ..." (b) ...` で終了コード 1。

## Plan of Work

段階 1 で、Web のオプションの画面にある最後の選択（時差の直し方）を CLI のオプションにする。値の正本は `EvoOffsetTimezone::choices()` のまま、CLI は受け取った値を確かめて `upgrade()` の `offset_timezone_choice` に渡すだけにする。止まる文は `EvoOffsetTimezone` の 1 か所で作る。

段階 2 で、baseline の止めを外す。Web と CLI の差はもう `upgrade()` の外の確かめだけなので、1.0.0J より古い DB の確かめをコアへ移して両方から呼ぶ。夜間の検証の 1.2 系以前の脚を本体の `migrate` に替え、Web と CLI で結果が同じことを、古いタグのフィクスチャと、実際に入れた 1.2.6J で確かめる。

採らなかった案:

- `--site-timezone=<名前>` のように時間帯の名前を直接受け取る: 時差があるサイトの 2 つの直し方は、どちらも `site_timezone` が PHP の時間帯で、違いは予約の日時を動かすかどうか。名前だけでは選べない。
- 選ばなかったときに既定の直し方（`choices()` の先頭）を当てて進む: 予約の日時が利用者の知らないうちに 9 時間ずれうる。Web も既定を選んだ状態で見せたうえで押させている。
- baseline の止めを 1.2 系だけ外し、1.0.x は Web に残す: Web は 1.0.0J から上げられ、CLI も同じ `upgrade()` を通る。分ける理由が無く、分けると判定（版の見分け方）が増える。

## Concrete Steps

作業ディレクトリはリポジトリ（作業ツリー）のルート。検証は Docker（`adaptive-validation-runner` スキル）で行う。

### 段階 1: `--offset-timezone`

ブランチ: `git switch -c feat/2362-offset-timezone-option feat/2362-cli-upgrade-old-db`（この計画のコミットを含む。Issue に紐づけない）。

1. `manager/includes/offset_timezone.class.inc.php`
   - `failureMessage(int $offset, string $tz, string $settingsTable)` を `failureMessage(int $offset, string $tz): string` にし、`db:query` の SQL を消して、オプションの案内にする。中身（英語。改行で区切る）:
     - 1 行目: 決められない理由。時差 0 なら `Cannot decide site_timezone: the time offset is 0 and the PHP timezone is <tz>, which may only be the PHP default (date.timezone is not set).`、時差があれば `Cannot decide site_timezone: the time offset <+9> added to the PHP timezone <tz> (UTC<+9>) gives UTC<+18>, which is not a timezone.`（今の文の前半と同じ材料）
     - 2 行目: `Run php evo.php migrate again with one of these options (in the updater, choose it on the options screen):`
     - 3 行目から: `choices()` の順に 1 行ずつ `  --offset-timezone=<値>  <説明>`。説明は、`keep`: `keep the schedule dates as they are and set the time offset to 0 (site_timezone: <tz>)`、`shift`: `subtract the offset from the schedule dates (site_timezone: <tz>)`、`tokyo`: `use Asia/Tokyo as site_timezone`、`php`: `use <tz> as site_timezone`。値の一覧は `choices()` から取り、文の表を別に持たない（説明だけを値ごとに持つ）
   - 直し方ごとの「いちばん近い予約が動く日時」を足すメソッド `scheduleHint(array $pending): string` を足す（時差 0 なら空文字。`nearestSchedules()` を使い、Web の `offset_timezone_example` と同じ材料を `Nearest scheduled publishing after the update: keep <日時|none|right after the update>, shift <…>` の 1 行にする。日時は PHP の時間帯で `Y/m/d H:i`）。DB を読むので、マイグレーションの例外の文には入れず、CLI の止まる文だけに足す
   - クラスの説明（冒頭の DocBlock）と `failureMessage()` の説明を、今の作りに合わせて書き直す（経緯は書かない）
2. `manager/includes/migrations/20261129_212445_move_server_offset_to_site_timezone.php:37-41`: `failureMessage($offset, $tz)` に合わせる（第 3 引数を消す）。マイグレーションの中身はほかに変えない。
3. `manager/includes/cli/cli-helpers.php`
   - `upgrade_migrate_options($convertUtf8mb4, bool $convertInnodb, ?string $offsetTimezone = null)` と `cli_migrate_rerun(…, ?string $offsetTimezone = null)` に足し、値があれば `--offset-timezone=<値>` を最後に付ける。`upgrade_migrate_command()` は `system:upgrade` 用なので渡さない（変えない）
   - 時差の確かめを関数にする: `cli_offset_timezone_problem(?string $choice, array $pendingMigrations): ?string`。移し替えのマイグレーションが未適用（`EvoOffsetTimezone::MIGRATION_ID` が `$pendingMigrations` にある）で、`pendingChoice()` が null でないときだけ見る。`$choice` が null なら `failureMessage()` に `scheduleHint()` の行を足した文。`$choice` が `choices($pending)` に無ければ `--offset-timezone=<値> does not apply to this site.` に続けて選べる値を `failureMessage()` と同じ形で出す。どちらでもなければ null
4. `manager/includes/cli/commands/migrate.php`
   - 引数の読み方を `cli_migrate_args(array $args): array`（`cli-helpers.php` に置く）へ移し、単体テストで確かめられるようにする。返す形は `['convert_utf8mb4' => ?bool, 'convert_innodb' => bool, 'offset_timezone' => ?string]`。知らない引数・重ねた指定・2 つの utf8mb4 の選択を同時に付けたとき・`--offset-timezone=` の値が `keep`・`shift`・`tokyo`・`php` のどれでもないときは `InvalidArgumentException`。`migrate.php` は受けて `cli_usage($usage)` にする
   - `$usage` を `Usage: php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb] [--offset-timezone=keep|shift|tokyo|php]` にする
   - `cli_upgrade_preflight()` に渡している関数（`:50-66`）を `cli_offset_timezone_problem($offsetTimezone, $pendingMigrations)` を呼ぶ形にする
   - `upgrade()` に `'offset_timezone_choice' => $offsetTimezone` を渡す（null なら `upgrade()` の `isset` が飛ばす）。`:81` の「時差の直し方は渡さない」のコメントを消す
   - `migrate_convert_innodb()` に渡す `cli_migrate_rerun()` にも `$offsetTimezone` を渡す（InnoDB の変換で止まったときのやり直しのコマンドに、時差の選択も残す）
   - `offset_timezone` の出来事の表示（`:173-177`）は今のまま（`Applied the fix for server_offset_time (shift, Asia/Tokyo)`）
5. `manager/includes/setup.class.inc.php:534-536` の `offset_timezone_choice` の説明: 「CLI は `--offset-timezone` の値を渡す」ことを足す。`chosen()` の読み替えは Web のため残す
6. テスト `tests/Unit/UpgradeHelpersTest.php`: `cli_migrate_args()`（正常な組み合わせ・4 つの値・知らない値・重ねた指定）と `cli_migrate_rerun()`（`--offset-timezone` の付け方）。`EvoOffsetTimezone::failureMessage()` は DB を読まないので、`tests/Unit/` に `OffsetTimezoneTest.php` を足し、時差 0 と時差ありの 2 通りで、選べる値の行が `choices()` の順に並ぶことを確かめる
7. docs
   - `manager/includes/cli/README.md:93`（使い方）・`:114`（時差で止まる）・`:121`（「時差の直し方は選べません」）・`:124`（`--convert-innodb` の確かめの順の説明）を、オプションの説明にする
   - `assets/docs/migrations.md:32`（手順 2。CLI は `--offset-timezone` の値を渡す）・`:207`・`:213`
   - `/doc-audit` を流す
8. 実行: `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit`（8.5 も。`assets/docs/testing.md`）。下の「検証」の段階 1 の表を通す

推奨コミット: `feat(cli): migrate で時差の直し方を --offset-timezone で選べるようにする`（1〜6）、`docs(cli): --offset-timezone の使い方を書く`（7）。

### 段階 2: baseline の止めを外す

ブランチ: `feat/2362-cli-upgrade-old-db`（段階 1 のブランチをマージしてから。段階 1 が main に入っていれば main を取り込む）。

1. `manager/includes/migrator.class.inc.php`
   - `requiresInstaller()`（`:172-187`。説明の DocBlock を含む）を消す
   - `public static function isUnsupportedOldDb(): bool` を足す。`!db()->fieldExists('priority', '[+prefix+]site_plugin_events')`。説明: 1.0.0J より古い DB は、今のコードの起動時のクエリが止まるので上げない。1.0.0J からある列で見分ける
2. `install/functions.php:214-219`（コメント 2 行と関数）: `isUnsupportedOldDb()` を消し、`install/index.php:87` は `EvoMigrator::isUnsupportedOldDb()` を呼ぶ（`migrator.class.inc.php` を読んでいるかを確かめ、無ければ `require_once MODX_CORE_PATH . 'migrator.class.inc.php'`）
3. `manager/includes/cli/cli-helpers.php`: `cli_baseline_problem()`（`:364-380`）を消す。`cli_upgrade_preflight()` の説明の「baseline の確かめは cli_baseline_problem()」を消す
4. `manager/includes/cli/commands/migrate.php`
   - `:31-35` を、1.0.0J より古い DB の確かめに替える: `EvoMigrator::isUnsupportedOldDb()` が真なら `This database is from a version older than 1.0.0J and cannot be upgraded to this version. The database has not been changed. Restore the previous site files.`（インストーラーの `upgrade_old_db_not_supported` と同じ趣旨）で終了コード 1。読めない例外は `Error: ...`
   - `upgrade()` に `'manager_language' => (string) evo()->config('manager_language', '')` を足す（Decision Log）
5. `manager/includes/cli/commands/system-upgrade.php:356`: `cli_baseline_problem('system:upgrade') ?? ` を消す
6. `.github/validation/ci-upgrade.sh`
   - `upgrade_with_cli` が追加のオプションを受け取れるようにする（3 つ目以降の引数を `evo migrate` に足す）
   - `:108-110` の終了コード 2 の枝を `upgrade_with_cli "$tag" "$charset" --convert-innodb` にし、`upgrade_with_runner` を消す。冒頭のコメントの「1.2 系以前」の説明を、本体の `migrate`（`--convert-innodb` を付ける。MyISAM の 1.0.0J〜1.1.0J で要る）に書き直す
7. `.github/validation/upgrade-fixture.js`: `migrate` の副コマンドの説明（`:390` 付近のコメント）から「CLI のガードを通さずに」の理由を、「ランナーだけを流す（`upgrade()` のほかの手順を通さない）」に直す
8. 管理画面の文言（Q2）
   - `manager/includes/lang/ja.php:1528` の `update_upload_installer_message` を `データベースの更新が必要です。アップデーター（install/ フォルダー）をサイトに置いて実行してください。サーバーにログインできる場合は、php evo.php migrate でも更新できます。` にする
   - `manager/includes/lang/en.php:1526` の同じキーを `The database needs to be updated. Upload the updater (the install/ folder) to the site and run it. If you can log in to the server, you can also update it with php evo.php migrate.` にする
   - 表記は `assets/docs/ui-wording.md` に合わせる。`lang-key-lint.php` を流す
9. docs
   - `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md`: `migrate` の行（`:28`）、「道具と CLI の違い」の表のガードの行、夜間の確認の「1.2 系以前」の箇条、「古い版の DB にランナーだけを流す確認は…」の段落
   - `manager/includes/cli/README.md:92`（「1.3.0J 以降のサイトは」→ 1.0.0J 以降）・`:111`（baseline で止まる箇条を、1.0.0J より古い DB で止まる箇条に）・`:133`（`system:upgrade` が止まる条件から baseline を消す）
   - `assets/docs/migrations.md:203-205`（対象を 1.0.0J 以降にし、baseline の箇条を 1.0.0J より古い DB に替える）
   - コメント: `migrate.php:31`、`migrator.class.inc.php` の `requiresInstaller()` を参照している箇所（`grep -rn requiresInstaller` で 0 件になること。`.agent/plans/archive/` は除く）
   - `/doc-audit` を流す
10. 実行: PHPUnit（7.4・8.5）、`php -l`（7.4・8.5）、下の「検証」の段階 2 の表

推奨コミット: `feat(cli): 1.2 系以前の DB も migrate で上げられるようにする`（1〜5）、`ci(validation): 1.2 系以前のタグも本体の migrate で上げる`（6〜7）、`feat(manager): データベースの更新の案内に php evo.php migrate を添える`（8）、`docs: 1.0.0J 以降の DB を CLI で上げる手順に直す`（9）。

## Validation and Acceptance

検証の環境は `adaptive-validation-runner` スキル（mariadb:11 + PHP 8.4）。K は php:7.4 + mysql:5.7（`EVO_DB_IMAGE`、`environment.md` の「DB の版を変える」）。フィクスチャの作り方は `upgrade-fixtures.md`（`<uf>` はそこのラッパー）。「DB は変わらない」は、実行の前と後の `<uf> snapshot` の `diff` が 0 件で、`SELECT COUNT(*) FROM modx_migrations` がエラー（表が無い）か同じ件数であること。

時差の値は、フィクスチャを `load` したあと `php evo.php db:query "UPDATE modx_system_settings SET setting_value='32400' WHERE setting_name='server_offset_time'"` で変える。予約は `UPDATE modx_site_content SET pub_date=<今 + 2 日の UNIX 時間> WHERE id=1`。PHP の時間帯は、今の `config.inc.php`（時間帯を書かない）のまま `docker exec <app> php -d date.timezone=UTC evo.php migrate …` で変える（要確認: `-d` が起動処理の前に効くこと）。

### 段階 1（`--offset-timezone`）

段階 1 では baseline の止めが残るので、1.3.0J のフィクスチャ（`<uf> build 1.3.0J && <uf> load … && <uf> record-migrations 1.3.0J`。移し替えのマイグレーションは未適用）を使う。

| # | 時差 | PHP の時間帯 | オプション | 期待する結果 |
| --- | --- | --- | --- | --- |
| O1 | 0 | Asia/Tokyo | なし | 止まらない。終了コード 0。`site_timezone` が `Asia/Tokyo`、`server_offset_time` の行が無い（main と同じ） |
| O2 | 0 | UTC | なし | 終了コード 1。標準エラーに `--offset-timezone=tokyo` と `--offset-timezone=php` の 2 行（この順）と、判定に使った `UTC`。`db:query` の文は出ない。DB は変わらない |
| O3 | 0 | UTC | `--offset-timezone=php` | 終了コード 0。`Applied the fix for server_offset_time (php, UTC)`。`site_timezone` が `UTC` |
| O4 | 0 | UTC | `--offset-timezone=tokyo` | 終了コード 0。`site_timezone` が `Asia/Tokyo` |
| O5 | 0 | UTC | `--offset-timezone=keep` | 終了コード 1。`--offset-timezone=keep does not apply to this site.` と、`tokyo`・`php` の 2 行。DB は変わらない |
| O6 | 32400 | Asia/Tokyo | なし | 終了コード 1。`keep`・`shift` の 2 行と、予約の日時の 1 行（`keep` は 2 日後の日時、`shift` は その 9 時間前）。DB は変わらない |
| O7 | 32400 | Asia/Tokyo | `--offset-timezone=keep` | 終了コード 0。`pub_date` が変わらない。`site_timezone` が `Asia/Tokyo`、`server_offset_time` の行が無い |
| O8 | 32400 | Asia/Tokyo | `--offset-timezone=shift` | 終了コード 0。`pub_date` が 32400 減る。`site_timezone` が `Asia/Tokyo` |
| O9 | 32400 | UTC | `--offset-timezone=keep` | 選ばせない組み合わせ（UTC+9 → Asia/Tokyo）なので値は無視。終了コード 0。結果は O9 からオプションを外したときと同じ（`pub_date` が 32400 減る） |
| O10 | — | — | `--offset-timezone=foo`・`--offset-timezone=`・2 回指定 | 使い方を出して終了コード 1。DB は変わらない |
| O11 | 32400 | Asia/Tokyo | `--offset-timezone=shift`（MyISAM の表を 1 つ作り、`--convert-innodb` 無し） | InnoDB の文で止まる（InnoDB の確かめが先。今と同じ順） |
| O12 | 1.3.3J のフィクスチャ（移し替えは適用済み） | Asia/Tokyo | `--offset-timezone=keep` | 無視。終了コード 0。出力は main と同じ |
| O13 | 32400 | Asia/Tokyo | Web のアップデーターで `shift` を選ぶ | O8 と `pub_date`・`site_timezone`・`server_offset_time` の行が同じ |
| O14 | 既に上がったサイト | — | `--offset-timezone=shift` | `Nothing to migrate.`、終了コード 0 |

あわせて、PHPUnit（7.4・8.5）が通り、`php evo.php migrate --help` 相当の使い方の文（知らない引数のとき）に `--offset-timezone` が出ること。

### 段階 2（baseline の止めを外す）

| # | 場面 | 手順 | 期待する結果 |
| --- | --- | --- | --- |
| V1 | 1.2.6J・utf8mb3 | `<uf> load fixture-1.2.6J.sql` → `migrate` | 終了コード 1。utf8mb4 の選択の文（baseline の文は出ない）。DB は変わらない |
| V2 | 1.0.0J・utf8mb3（MyISAM） | `migrate` | 終了コード 1。InnoDB の文（表ごとの大きさ）。DB は変わらない |
| V3 | 1.0.0J・utf8mb3 | `migrate --convert-innodb --skip-utf8mb4` | 終了コード 0。`Applied 00000000_baseline` を含む。`<uf> verify-upgrade` が通る。`<uf> diff ref.tsv after.tsv` が 0 件。2 回目の `migrate` が `Nothing to migrate.` だけ |
| V4 | 夜間の検証の全タグ | `EVO_VALIDATE_NAME=… bash .github/validation/ci-upgrade.sh` | `すべてのタグで成功`。1.0.0J〜1.2.6J の脚が「本体の php evo.php migrate で上げる」を通る |
| V5 | Web と CLI の結果が同じ | 1.0.0J・1.0.20J・1.2.6J（utf8mb3）で、Web のアップデーター（既定の選択。utf8mb4 へ変換する）を通した DB と、同じフィクスチャを `migrate --convert-innodb --convert-utf8mb4` で上げた DB を比べる | `<uf> snapshot` の `diff` が 0 件。下の「データの比べ方」の出力が同じ |
| V6 | 本物の 1.2.6J | `upgrade-fixtures.md` の「古い版のコードから上げる」で 1.2.6J を入れ（`setup-site.js --sample --editor`）、`<uf> overlay <段階 2 のブランチ>` → `migrate`（要るオプションを付ける） | 終了コード 0。古い `config.inc.php` と古い `siteCache.idx.php` のまま起動できる。`smoke.js` が通る。管理画面にログインできる。PHP のエラーログ（`docker logs <app>`）に新しい警告が無い。システムログ（出どころ `Upgrade`）に失敗が無い |
| V7 | 1.0.0J より古い DB | 1.0.0J のフィクスチャを入れ、`ALTER TABLE modx_site_plugin_events DROP COLUMN priority` → `rm -f assets/cache/siteCache.idx.php`（作業ツリーの中）→ `migrate` | 終了コード 1。`older than 1.0.0J` の文。DB は変わらない。起動処理が先に SQL のエラーで止まったときは、その出力と終了コードを記録し、Decision Log で扱いを決める（要確認） |
| V8 | 同じ（Web） | V7 の DB で `/install/` を開く | 今と同じ「このバージョンからはアップデートできません」の画面（`EvoMigrator::isUnsupportedOldDb()` を通る） |
| V9 | 1.3.0J・1.3.3J（記録あり） | `<uf> record-migrations <tag>` → `migrate --skip-utf8mb4` | main と同じ出力・同じ結果（`verify-upgrade`・`diff`） |
| V10 | 上がったサイト | `migrate` | `Nothing to migrate.`、終了コード 0 |
| V11 | `system:upgrade` | 上がったサイトで `php evo.php system:upgrade --zip=<段階 2 の配布 zip>`（`.github/scripts/build-release-zip.sh` で作る） | 差し替えの前の確かめが今と同じに通る（baseline の確かめを消しても変わらない） |
| V12 | 管理画面の案内（Q2） | 1.2.6J のフィクスチャを入れ、作業ツリーの `install/` を退避（`mv install <work>/install.bak`、終わったら戻す）。管理者でログインして `GET /manager/`（`upgrade-fixtures.md` の curl の 2 回。`Accept-Language: ja` と `en` の両方。言語は `manager_language` で決まるので、`en` は設定の行を `en` にして見る） | 503 で、本文に足した文（ja は「サーバーにログインできる場合は、php evo.php migrate でも更新できます。」、en は「If you can log in to the server, …」）が出る。`install/` を戻すと、今と同じく `/install/` へ 302 |
| V13 | 管理画面の案内（権限なし・公開側） | V12 の状態で、`settings` の権限が無いユーザーでログインして `GET /manager/`、ログインせずに `GET /` | どちらも今と同じ文（`update_in_progress_message`・`update_in_progress_site_message`）。CLI の文は出ない |
| K | PHP 7.4 + MySQL 5.7 | 1.0.20J・1.2.6J のフィクスチャで V3 と同じ手順 | V3 と同じ |
| M | `manager_language` の行が無いサイト | 1.2.6J のフィクスチャから `DELETE FROM modx_system_settings WHERE setting_name IN ('manager_language','websignupemail_message','webpwdreminder_message')`（メールの文面の行は `EvoSettingsForm::MAIL_TEXT_LANG_KEYS`、`settings_form.class.inc.php:23-26`）→ `migrate --skip-utf8mb4` | `Added mail text settings: websignupemail_message, webpwdreminder_message` が出て、入った文面が `ja` の言語ファイルの文（`system_email_websignup`・`system_email_webreminder`）と同じ |

データの比べ方（V5）: 両方の DB で次を流し、出力を `diff` する。時刻の列・乱数の値は外す。

    SELECT setting_name, setting_value FROM modx_system_settings WHERE setting_name NOT IN ('site_id') ORDER BY setting_name;
    SELECT * FROM modx_user_roles ORDER BY id;
    SELECT name, description, disabled, version, category FROM modx_site_plugins ORDER BY name;
    SELECT name, description, version, category FROM modx_site_snippets ORDER BY name;
    SELECT name, description, version, category FROM modx_site_modules ORDER BY name;
    SELECT id, name, service, groupname FROM modx_system_eventnames ORDER BY id;
    SELECT pluginid, evtid, priority FROM modx_site_plugin_events ORDER BY pluginid, evtid;
    SELECT id FROM modx_migrations ORDER BY id;
    SELECT id, type, contentType, alias, privateweb, privatemgr FROM modx_site_content ORDER BY id;

列の名前は、そのときの今の形（新規インストール）で確かめてから使う（要確認）。Web のアップデーターは作業ツリーのルートに `.htaccess` を置くことがあるので、Web の脚の前に有無を控え、終わったら元に戻す（CLI は置かないので、ファイルの差は比べない）。Web のアップデーターを進める Playwright の手順は、作業用ディレクトリ（リポジトリの外）に置く使い捨てのスクリプトで行う: ログイン（`upgrade-fixtures.md` の「load した直後は管理画面に入れないことがある」の 1 回目）→ `/install/?action=mode` → 次へ → オプション（既定のまま）→ 状態確認 → 変換の段があれば終わるまで待つ → 実行 → 結果の画面に `installation_successful` の文。

完了の条件: 段階 1 の O1〜O14、段階 2 の V1〜V13・K・M がすべて期待どおり。PHPUnit（7.4・8.5）、`php -l`（7.4・8.5）、lint が通る。配布 zip の大きさを main と比べ、差を PR に書く（`.github/scripts/build-release-zip.sh`）。

## Idempotence and Recovery

- フィクスチャは `<uf> load` で何度でも入れ直せる（接頭辞の表を消してから流す）。O・V の各行の前に入れ直す。
- `migrate` は、途中で失敗してもマイグレーションを記録しないので、原因を直して流し直せる（`assets/docs/migrations.md` の「冪等に書く」）。時差の直しは `site_timezone` の行を入れたら選ぶ必要が無くなるので、2 回目に同じオプションを付けても無視される。
- V6 の作業ツリー（1.2.6J のタグ）は、今の作業ツリーとは別に `git worktree add --detach <work>/old release-1.2.6J` で作り、終わったら `git worktree remove`。
- Web の脚で `.htaccess` を置いたら消す（上）。

## Artifacts and Notes

- Issue: #2362
- 関連: #2352（install/ の定義をコアへ・`--convert-innodb`。閉）、#2351（utf8mb4 の判定。閉）、#2353（設置場所。この計画の次）、#2277（Web と CLI の手順の共通化）、#2025・#2048（時差の移し替え）
- ブランチ: 段階 1 `feat/2362-offset-timezone-option`（紐づけない）、段階 2 `feat/2362-cli-upgrade-old-db`（`gh issue develop` で紐づけ済み）
- 前の計画: `.agent/plans/archive/2026-12-21-setup-files-to-core.md`（Decision Log の「baseline を通していない DB（1.2 系以前）を CLI で上げる見直しは、この Issue に入れない」）

本人が決めたこと（2026-12-21）:

- **Q1. 時差の直し方のオプションの名前と値: (a)。** オプションは 1 つの `--offset-timezone=keep|shift|tokyo|php` で、値は Web の選択肢（`EvoOffsetTimezone::choices()`）と同じ。例: 時差 +9 時間・PHP の時間帯が Asia/Tokyo のサイトは `php evo.php migrate --offset-timezone=shift`、時差 0 のサイトは `--offset-timezone=tokyo`／`--offset-timezone=php`。そのサイトで選べない値は、止まって選べる値を出す。採らなかった案 (b) は、場面ごとに別のオプション（`--schedule-dates=keep|shift` と `--site-timezone=tokyo|php`）
- **Q2. 管理画面の「データベースの更新が必要です」の文に CLI を書き足す: (b)。** `install/` が無いサイトで `settings` の権限がある人に出る文（`update_upload_installer_message`）の後ろに、「サーバーにログインできる場合は、php evo.php migrate でも更新できます。」を足す。段階 2 で入れる（Decision Log）

## Interfaces and Dependencies

- `EvoOffsetTimezone`（`manager/includes/offset_timezone.class.inc.php`）: `pendingChoice()`・`choices()`・`nearestSchedules()`・`formatOffset()`・`phpOffsetSeconds()` を使う。`failureMessage(int $offset, string $tz): string`（引数を 1 つ減らす）、`scheduleHint(array $pending): string`（足す）
- `EvoSetup::upgrade()`: 変えない。CLI は `offset_timezone_choice`（段階 1）と `manager_language`（段階 2）を渡すようになる
- `EvoMigrator`: `requiresInstaller()` を消し、`isUnsupportedOldDb(): bool`（static）を足す
- `manager/includes/cli/cli-helpers.php`: `cli_migrate_args(array $args): array`・`cli_offset_timezone_problem(?string $choice, array $pendingMigrations): ?string` を足す。`upgrade_migrate_options()`・`cli_migrate_rerun()` に `?string $offsetTimezone = null` を足す。`cli_baseline_problem()` を消す
- インストーラー: `install/functions.php` の `isUnsupportedOldDb()` を消し、`install/index.php` が `EvoMigrator::isUnsupportedOldDb()` を呼ぶ。画面と文言は変えない
- 管理画面の言語ファイル: `update_upload_installer_message`（ja・en）の文を足す。キーは増やさない
- 検証: `.github/validation/ci-upgrade.sh`（夜間の `nightly-validation.yml` の upgrade ジョブが使う）、`.github/validation/upgrade-fixture.js`
- release/1.3.x には入れない（`EvoSetup` が無く、`migrate` の作りが違う）
