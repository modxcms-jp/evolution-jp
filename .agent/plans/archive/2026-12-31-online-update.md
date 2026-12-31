# ExecPlan: オンラインアップデートを作る（知らせる・検証・差し替え）

## Purpose / Big Picture

SSH が使えないレンタルサーバーの利用者が、新しいバージョンに気づき、管理画面から安全にアップデートできるようにする。途中で失敗しても、元に戻せるか、続きから進められる状態を保つ。

設計の正本は `assets/docs/online-update.md`。検証の項目・段の並び・巻き戻しは写さず、そこを参照する。設計と違う形にするところだけを、この計画の「Decision Log」と「Surprises & Discoveries」に書き、該当する段階の PR で設計の文書を直す。

用語:

- 系列: バージョンの先頭の 2 つの数（1.4.1 なら 1.4）。
- 配布 zip: GitHub のリリースに付く `evo-<タグ>.zip`。
- アップデート待ち: ファイルは新しいが DB が古い状態。公開側は 503 を返す。`EvoMigrator::updatePending()` が判定する。
- ジャーナル: 差し替えで行った操作の記録。逆順にたどって元に戻す。
- 実行係: 差し替えと巻き戻しを行う、`manager/` の外に置く単独の PHP。初めの設計の用語で、作らないと決めた。
- 同梱要素: 配布 zip の `assets/` に入るスニペット・プラグインなどのファイル。

段階の番号は Issue #2532 と同じ。**行う順は 1 → 2 → 5 → 3 → 4**（理由は Decision Log）。

## Progress

- [x] (2026-12-30) 本人の返事: 別の系列も 1 行で知らせる。知らせはいちばん上に出し、× で次のバージョンまで消せる
- [x] (2026-12-30) 段階 1: ブランチと Issue の紐づけを外し、`EvoReleaseSource`・`EvoUpdateCheck`・`update:check`・ダッシュボードの知らせを作った。文書と検証（PHP 7.4・8.4）も済み
- [x] (2026-12-30) 段階 1: PR #2563 を main にマージした
- [x] (2026-12-30) 段階 2: 比較のスクリプトを作り、移す前の結果を PHP 8.4・7.4 で記録した（2 回流して差なし。fetch を除く 24 場面で約 5 分）
- [x] (2026-12-30) 段階 2: ファイルの操作 → 手順の順にクラスへ移し、26 場面の結果が PHP 8.4・7.4 とも移す前と同じことを確かめた。文書も書いた
- [x] (2026-12-30) 段階 2: PR #2575 を main にマージした
- [x] (2026-12-30) 段階 5: 実験をして、本人の返事（規模・直した同梱ファイル・置き場所）を得た
- [x] (2026-12-30) 段階 5: 一覧への追加（103 件）・マイグレーション・書き忘れの検査を作り、1.2.0J・1.2.6J・1.3.4J から上げて確かめた
- [x] (2026-12-30) 段階 5: PR #2583 を main にマージした
- [x] (2026-12-30) 段階 3: 実験（時間・中断・同時実行・レンタルサーバー 1 台）と手順の具体化
- [x] (2026-12-31) 段階 3: 実装・検証・自己レビュー（高・中の指摘は残っていない）
- [x] (2026-12-31) 段階 3: PR #2594 を main にマージした
- [x] (2026-12-30) 段階 4: 実験（復元の分割・OPcache・実行係）
- [x] (2026-12-31) 段階 4: #2591（PR #2596）を main に入れ、単純な形に設計し直した
- [x] (2026-12-31) 段階 4: 段階 3 の理由の整理（4-0。PR #2597。27 → 9 種類）
- [x] (2026-12-31) 段階 4: 差し替えの試作で実験（4-1）。単純な形で成り立つ
- [x] (2026-12-31) 段階 4: 実装・検証・自己レビュー（4-2）
- [x] (2026-12-31) 段階 4: レンタルサーバーの試験用のサイトで、本実装を 1 回通した
- [x] (2026-12-31) 段階 4: 第三者レビューを受けた改善（名前の変更・`RECOVERY.txt` に実際の値・OPcache の条件）と、その検証・自己レビュー
- [x] (2026-12-31) 段階 4: PR #2611 を main にマージした（Closes #2532）
- [x] (2026-12-31) 全体の完了を告げ、本人の確認後に完了処理

## Surprises & Discoveries

計画を書くための調査（2026-12-30、`2fe7eb7e4`）で分かったこと。

- 2026-12-31 / 段階 4 のレンタルサーバーでの確認（FreeBSD・PHP 8.3。1 台だけ）: `install/` の無い試験用のサイトで、診断 1.4 秒、差し替え 0.7 秒、アップデーターの完了まで、ログインし直さずに進んだ。差し替えたファイルの持ち主は FTP のユーザーと同じ。取得元は同じサーバーに置いた代わりの zip。
- 2026-12-31 / 段階 4 の検証: `settings_version` は DB のアップデートが全部済んだときだけ変わる。途中で失敗した DB は、ファイルを戻すと公開側がふだんどおり表示されるので、表示では DB を戻すかを決められない。手順は「実行したかどうか」で分ける。
- 2026-12-31 / 段階 4 の検証: DB のアップデートのあとに `pre-upgrade-` をリストアすると、成功しても「保存できませんでした」と出る。手順書で案内し、画面の直しは #2610 で行う。
- 2026-12-31 / 段階 4 の実験 4-1（Apache のモジュール・PHP-FPM × PHP 8.4・7.4）: 成功は 80/80（`install/` あり・なし）で、差し替えの開始後に読んだ本体のファイルは 0。例外・時間切れ・メモリ不足は、`manager_log_shutdown_fatal` を飛ばしたあとは全件戻った（飛ばさないと 38 件中 4 件しか戻らない）。`kill -9` は手順 A・B で全件直る。OPcache は `opcache_reset` の有無と、`opcache.restrict_api` が `SCRIPT_FILENAME` の先頭に一致するかだけで判定できる。
- 設計は設定を `.env` か `config.inc.php` に置くとしているが、アップデーターは `config.inc.php` を決まった 8 つの値で書き直すので、手で足した行は消える（`EvoSetup::upgradeConfigValues()`・`assets/docs/migrations.md`）。
- アップデート待ちの間、`manager/index.php` は `manager()->isUpdatePending()` で、ログアウト以外の画面をすべて `install/` へ送るか案内に替える。設計の段 7（DB のアップデート）と「続きから行う」「元に戻す」は、このままでは開けない。
- 設計は復元だけを分けるとしているが、`EvoSetup::upgrade()`・`EvoBackupManager::createSnapshot()` も 1 回の呼び出しで最後まで進む。`upgrade()` は `set_time_limit(0)` を呼ぶが、サーバー側（FPM・プロキシ）の上限は越えられない。
- CLI は始めるときに、`temp/upgrade/` の中の `backup/` が無い作業用ディレクトリを消す（`upgrade_stale_workdirs()`）。画面の段階 3 が途中で置いているものも消える。また CLI の排他は `flock` で、リクエストをまたいで持てない。
- 配布 zip の JS・CSS は、`.github/scripts/build-release-zip.sh` がコメントと空白を落とすので、タグのソースとハッシュが違う。この処理は 2026-12-17 に入った。
- リリースは、プレリリース・下書きとも 0 件。zip と SHA-256（`digest`）は 1.2.0J 以降にあり、1.1.0J 以前には zip の添付が無い。
- リリースの一覧（`releases?per_page=100`）は約 208 KB。認証なしの API は IP アドレスごとに 1 時間 60 回まで。共有サーバーでは、ほかのサイトと同じ IP アドレスになることがある。
- `system:upgrade --tag=` の正規表現は `/^release-[0-9A-Za-z.]+$/` で、`release-1.4.0-beta.2` のようなハイフンつきのタグを受けない。今の公開済みのリリースには無いので、この計画では直さない。
- ブランチ `feat/2532-online-update` は Issue に紐づいている（`gh issue develop --list 2532`）。紐づいたままだと、本文が `Refs` でも、マージで Issue が閉じる。
- 同梱要素のファイルの一覧を、タグ 88 個のソース（git の blob）から試しに数えると、395 のパスに 1,524 通りの中身があった。ハッシュの桁数ごとの、一覧だけを deflate で縮めた大きさは、64 桁で約 60 KB、32 桁で約 33 KB、16 桁で約 19 KB。配布 zip の JS・CSS の分は含まない。
- 配布をやめたファイルを、DB に残っている手直しした本体が読んでいることがある。例: 1.2 系の WebLogin の本体は `assets/snippets/weblogin/crypt.class.inc.php` を `require_once` する。1.3 以降の配布には無い。手直しした本体は #586 の決まりで上書きしないので、このファイルを消すと、その WebLogin が止まる（今は古いファイルが残るので動く。#2553 の担当からの指摘を、1.2.6J のタグで確かめた）。
- PHP 7.4 のストリームは既定が HTTP/1.0 で、GitHub の応答に `Content-Length` が無いと本文が途中で切れる（7.4 で 5 回中 3 回失敗）。HTTP/1.1 と `Connection: close` で直した（6 回中 6 回成功）。main の `system:upgrade` にも同じ弱点があり、同じ関数なので一緒に直った。
- 段階 2 の場面 `fetch` は「確認で止まる」を期待しているが、今の 1.3.4J の zip には `modx_php_min` が無く、その手前で止まる（main も同じ）。段階 2 で場面を作るときに、期待を実際に合わせる。
- 差し替えの途中で Fatal や信号で終わると、終了コードは PHP 8.4 で 1、7.4 で 255 になる（巻き戻しは両方とも成功する）。原因は特定していない。どちらも 0 でないので、`system:upgrade` の失敗は呼び出し側に伝わる。段階 2 では変えず、比較のスクリプトの期待を版ごとに分ける。
- 比較のスクリプトの `fetch` は `--driver=php` を付けて流す。検証環境に `mysqldump` が無く、付けないと取得の前に止まるため。
- 段階 3 への注意（段階 2 の自己レビュー）: `EvoSystemUpgrade::lock()` は `backup/` の無い作業用ディレクトリを消し、今のバージョンの設定も兼ねる。段ごとに別のリクエストで呼ぶと自分の作業用ディレクトリを消すので、消す条件を分け、段の間で状態を読み戻す入口を作る。クラスは、呼ぶ側が警告を例外に変えている前提なので、画面からも同じ処理を入れてから呼ぶ。SHA-256 の不一致・欠落の単体テストは、画面が使う前に足す。
- 段階 4 への注意（同）: 差し替えの順・`.htaccess` を除く決まり・`backup/` の置き方は `EvoSystemUpgrade::swap()` にあり、このファイルは `manager/` のほかのクラスを読む。`EvoUpgradeFiles` だけを写した実行係から呼ぶには、`swap()` の中身を `EvoUpgradeFiles` へ移す。
- 段階 5 の実験（2026-12-30。過去のタグ 88 個と公開済みの zip 12 個で照合）:
  - 1.3.4J から上げるときに残る同梱要素の古いファイルは、すべて `EvoRetiredFiles::groups()` に載っている。載っていないのは、1.2 系以前から上げるときの 40 件ほど（1.2.0J のソースで 39 件）。
  - 1.2 系・1.3 系に `system:upgrade` は無く、1.4 へは FTP と `install/`（または `migrate`）で上がる。`swap()` で消す形では、古いファイルがいちばん多い移行に効かない。マイグレーションなら、どの経路でも効く。
  - 配布したままのファイルでも、使われていることがある。`mm_rules.inc.php`（1.0.22J まで配布）、名前で呼ぶ Ditto・Wayfinder の `configs/`・`extenders/`、1.2 系までの WebLogin の本体（DB に残る）が読む `weblogin/crypt.class.inc.php`、旧 `weblogin/webchangepwd.inc.php`・`websignup.inc.php`。
- 段階 5 の一覧は、1.0 系・1.1 系のタグも含めたので 103 件になった（1.2.0J・1.2.6J から上げたサイトで消えるのは、このうち 25 件）。
- Wayfinder の `examples/` の CSS と画像は、実験では消す側だったが残した。残す `configs/` とサイトのテンプレートが URL で読むため。
- 旧形式の Wayfinder の設定（`configs/cssplay-dropdown.config.php` など）は、1.4 の Wayfinder ではもう読めない。利用者が書き換えるときの元になるので残した。
- レンタルサーバー 1 台での確認（2026-12-30。`staging.modx.jp`。FreeBSD 11.2、PHP 8.3.38 の Apache のモジュール、前段に nginx）:
  - PHP はファイルの持ち主と同じユーザーで動き、サイトの直下も `manager/` も書ける。`manager/` と同じ階層での `rename()` は 1 ms 未満。
  - GitHub へはストリームと curl の両方でつながり、1.3.4J の zip（1.8 MB）の取得と SHA-256 の照合は 0.6 秒以内、展開（924 項目）は 0.23 秒。
  - `max_execution_time` は 30 秒、`memory_limit` は 128M。CPU を使う処理は約 31 秒で 500 になる。`set_time_limit()` は効き、45 秒の処理が終わった。待つだけの処理は 103 秒でも切られなかった。
  - 接続を切っても、`ignore_user_abort(true)` なら処理は最後まで続く。
  - OPcache は `revalidate_freq=2`。フォルダーを入れ替えたあと、古いコードが約 1.1〜1.8 秒の時点まで動き、遅くとも 2.5 秒で新しいコードになった（3 回）。
- 段階 3 の実験（検証環境。Apache のモジュール、PHP 7.4.33・8.4.27、2026-12-30）:
  - 通常のサイトで、リリースの選択・取得・展開・準備の合計は 1〜3 秒、PHP の最大のメモリは 2 MB。`assets/` のファイルの数は効かない。`manager/media/style/` に 5 万ファイルの独自テーマがあると、引き継ぐファイルを写す `prepare()` が 8〜12 秒かかる。
  - ディスクを遅くした模擬（ファイルの呼び出しごとに 1 ms・5 ms）では、展開に 24 秒・84 秒かかった。Linux の `max_execution_time` は CPU の時間なので PHP は止めないが、プロキシや FPM の上限に当たる可能性がある。
  - 時間切れの Fatal でも、終了時の関数から `cleanup()` を呼べば作業用のファイルは消える。何もしなければ zip と `package/` が残る。
  - `.htaccess` が効かないサーバーでは、`prepare()` のあとの `package/manager/` を開くと、本番の DB につながる管理画面のログインが出る。展開しただけで `config.inc.php` が無ければ動かない。作業用ディレクトリの名前は推測できない。段階 4 では、写すのを差し替えのリクエストの中で行う。
  - 1.3.4J の zip には `modx_php_min` が無く `extract()` で止まる。公開された 1.4 の zip が無いので、GitHub から取って最後まで通す確かめは、1.4 の公開までできない。
- 段階 4 の実験 4-0（2026-12-30。検証環境、MariaDB 11.8.10、PHP 8.4.27・7.4.33。リソース 1 万件・管理ログ 10 万件、ダンプ約 51 MB）:
  - 復元の続き: 文の番号の続きから流すと、mariadb-dump のファイルで行が黙って欠けた（212 か所中 37）。`INSERT` が `AUTOCOMMIT=0` … `COMMIT` で包まれ、終了で巻き戻るため。中断した表の `DROP TABLE` からやり直し、`SET` 文を流し直す形では、試した全箇所で中断なしと同じになった。1 つの表が時間の上限で終わらないと、この形では進まない（約 48 MB の表で 1.4 秒）。
  - 続きから呼ぶには、残す設定（`getKeptSettings()`）・復元の前の控え・下読みした表の一覧も状態に残す。半分戻った DB では管理画面の認証が使えないので、復元の続きは DB の認証に頼らず、実行係の鍵で確かめる。
  - 時間: スナップショット 0.9〜1.5 秒、復元 5.5 秒、`migrate`（13 本）1.6 秒。スナップショットと `upgrade()` は分けなくてよい。
  - `upgrade()` を SQL 96 文それぞれの直後で終了して流し直すと、94 回は中断なしと同じ。違ったのは権限の列を足す 2 本のマイグレーション（別の Issue に起票。段階 4 より先に直す）。
  - OPcache: 古いコードが残るのは `revalidate_freq=2` で最長 2.3 秒、60 で約 54 秒。`validate_timestamps=0` と、新旧のファイルの時刻が同じときは更新されない。`opcache_reset()` か全ファイルの `opcache_invalidate(…, true)` で、次の要求から新しくなる。差し替えた要求の中では新しいコードを読まない。
  - ジャーナル: `rename()` のあとに記録する今の `EvoUpgradeFiles::moveDir()` では、強制終了 149 か所のうち 8 か所で戻らず、うち 4 か所は `manager/` が無いまま失敗を報告しなかった。すべて操作の前に書けば、全箇所で戻った。`dir_moved` の戻しは、すでに戻っている場合を見分ける必要がある。
  - アップデート待ちの間もログインのセッションは続き、`manager/index.php` の待ちの判定より前に分岐を置けば、権限と CSRF を確かめたまま専用の処理を開ける。`migrate` のあとの GET でログアウトするので、`install/functions.php` の `keepManagerLoginAfterUpgrade()` と同じ時刻の更新が要る。
  - アップデート → 復元 → もう一度アップデートは最後まで通った。`removeRetiredFiles()` が消したファイルは、「元に戻す」では戻らない（コードを読んだ判断）。
  - 確かめていない: Web の要求での復元の続き、同時の実行、復元の途中の公開側の表示、ディスクの空き不足、レンタルサーバーでの差し替え。

## Decision Log

- 2026-12-30 / planner: 段階ごとに 1 つの PR にし、前の PR がマージされてから、origin/main を元に次のブランチを作る。最後の PR（段階 4）だけ本文を `Closes #2532`、それまでは `Refs #2532` にする。段階 1 は今のブランチを使い、段階 4 のブランチだけを `gh issue develop` で作る（紐づけたブランチは、マージで Issue を閉じるため）。
- 2026-12-30 / planner: 順を 1 → 2 → 5 → 3 → 4 にする。段階 5 は「ファイルを消す」操作を差し替えと巻き戻しに足すので、段階 4 の実行係より前に決めれば、実行係を作り直さずに済む。段階 3 の確認の画面にも「消すファイル」を最初から出せる。CLI だけでも役に立つ。
- 2026-12-30 / planner: リリースの選び方（`upgrade_series()`・`upgrade_pick_release()`）と通信（`upgrade_http_get()` と状態の行の 2 つ）は、段階 1 で `EvoReleaseSource` へ移し、CLI もそれを呼ぶ。段階 1 で写しを作ると、段階 2 まで決まりが 2 つになるため。残りの `upgrade_*` は段階 2 で移す。関数の古い名前は残さない（使うのは CLI とテストだけ）。
- 2026-12-30 / planner: 確認の結果は `temp/update_check.json` に置く（一時ファイルから `rename()`）。DB に置かないのは、設定の値ではなく消えてもよい派生データだから。`temp/cache/` に置かないのは、サイトのリフレッシュで消えて 1 日 1 回を守れなくなるため。入るのは時刻・公開済みのタグ・成否だけにする。失敗の理由の文は、GitHub の応答の本文にサーバーの IP アドレスが入ることがあり、`temp/` を Web から読めるサーバーがあるので、記録に書かない。
- 2026-12-30 / planner: 「1 日 1 回まで」は、取りに行く前に時刻を書くことで守る。失敗も 1 回に数え、次は 24 時間後。短い間隔の再試行は、つながらないサーバーで通信を繰り返すだけなので行わない。急ぐときは `php evo.php update:check` で確かめる。時刻を書けないときは通信しない（書けないまま進むと、表示のたびに通信する）。
- 2026-12-30 / planner: 同時の要求は `temp/update_check.lock` の `flock(LOCK_EX | LOCK_NB)` で 1 つにする。取れなければ何もしない。取ったあとに、間隔をもう一度確かめる。
- 2026-12-30 / planner: ダッシュボードは記録を読むだけで描き、通信しない。間隔が過ぎているときだけ、表示のあとに JS が a=310 を呼ぶ。a=310 はセッションを閉じてから通信するので、ほかの画面の操作も待たせない。
- 2026-12-30 / planner: 記録には公開済みのタグをすべて残し、知らせるものは表示のたびに今のバージョンから選ぶ。アップデートした直後に古い知らせが残らない。
- 2026-12-30 / planner: 知らせるのは `settings` の権限がある人だけ。アップデートを始められる人と同じにする。
- 2026-12-30 / planner: GitHub から届く値で使うのはタグだけ。`/\Arelease-[0-9]+(?:\.[0-9]+){1,2}J?\z/` に合うものだけを残し、リンクはタグから自分で組み立てる。`html_url`・`name`・`body` は使わないので、URL の検証は要らない。出力の直前で `hsc()` する。
- 2026-12-30 / planner: プレリリースと下書きは知らせない（CLI と同じ）。1.4.0-beta.2 のサイトには 1.4.0 を知らせる（PHP 7.4 の `version_compare('1.4.0', '1.4.0-beta.2')` が 1 になることを確かめた）。
- 2026-12-30 / planner: User-Agent は固定の `Evolution CMS JP` にし、バージョンもサイトの URL も入れない。通信である以上サーバーの IP アドレスは GitHub に届くので、そのことを文書に書く。
- 2026-12-30 / planner: 通信は、`allow_url_fopen` と https のストリームが使えればそれで、使えなければ curl で行う。どちらも無ければ、理由を記録して失敗にする。CLI の `system:upgrade` は、始める前の確かめで `allow_url_fopen` を求める今の動きを変えない（段階 3 で、curl でも進めるようにするかを決める）。
- 2026-12-30 / planner: 設定は 1 つのキー `ONLINE_UPDATE`。値は `off`（使わない）・`check`（知らせと診断まで。書かなければこれ）で、段階 4 で `apply`（差し替えまで）を足す。`.env` に書くか、`manager/includes/extra.config.php` に `putenv('ONLINE_UPDATE=off');` と書き、`env()` で読む。`config.inc.php` は書き直しで消えるので案内しない。知らない値は `check` と読み替えず、確認を止めて、値の誤りをダッシュボードと CLI に出す。
- 2026-12-30 / planner: 失敗はダッシュボードに出さない（Issue の到達条件）。隠しはせず、システムログへ残す。毎日同じ警告を積まないよう、前回が成功（または初めて）のときだけ書く。CLI はいつも理由を出す。
- 2026-12-30 / planner: 段階 2 のクラスは 3 つにする。差し替えのあとは古い `manager/` のクラスを読めないので、差し替えと巻き戻しは、組み込み関数と自分のファイルだけで動く 1 クラスに閉じる。手順のクラスと zip のクラスは、変更の理由が違うので分ける。画面用の理由コード・日本語の文・ジャーナルのファイル化は、使う段階まで作らない。
- 2026-12-30 / planner: 段階 2 の比較のスクリプトは `.github/validation/` に置いて残す。`system:upgrade` を最後まで流す検証は今は無く、段階 5・4 でも同じ場面を確かめるため。CI の定期実行に入れるかは、所要時間を測ってから決める。
- 2026-12-30 / 本人（未決 1）: 同じ系列に新しいものがあればそれを出し、別の系列に今より新しいものがあれば、別の 1 行で「新しい系列の 1.5.0 が公開されています。手順と変更点を確かめてからアップデートしてください」と出す。画面からの差し替えは、設計どおり同じ系列だけ。出さないと、1.4 の修正が終わったあと「知らせが無い＝最新」と誤解されるため。
- 2026-12-30 / 本人（未決 2）: 知らせはダッシュボードのいちばん上に 1 行で出し、行ごとに × を付ける。押した人には、次のバージョンが出るまでその行を出さない。
- 2026-12-30 / メイン: × の記録は、利用者ごとの設定 `dashboard_update_closed`（`user_settings`。閉じたタグを `,` 区切り）に `save_own_setting()` で保存する。閉じたタグと同じタグの行だけを隠すので、次のタグが出れば何もしなくても出る。保存のときに、今の知らせに無い古いタグは落とす（2 つより増えない）。カードを丸ごと隠す `closable`・`dashboard_hidden` は、次のバージョンでも出なくなるので使わない。設定の値の誤りの知らせには × を付けない。
- 2026-12-30 / メイン: 記録を書けないサイトで、開くたびに警告が増えないよう、確かめた時刻をセッションにも残し、同じログインでは 24 時間呼ばない（自己レビューの指摘）。
- 2026-12-30 / メイン: 段階 2 の使い捨てのサイトは、ワークツリーではなく一時ディレクトリへのクローンにする。並走するセッションのワークツリーに影響させないため。
- 2026-12-30 / 本人（段階 5 の規模）: ハッシュの一覧は作らず、今の `EvoRetiredFiles` とマイグレーションを使う。1.2 系の残りのうち使われていないと言えるものだけを足し、書き忘れたら CI が失敗する検査を足す。Issue の案（ハッシュで 4 通りに分ける）はとらない。
- 2026-12-30 / 本人（未決 3）: 利用者が直した同梱ファイルは、今の `system:upgrade` と同じく新しいものに替え、元のファイルを控えに残して場所を知らせる。どれが直してあったかは知らせない。
- 2026-12-30 / 本人（レンタルサーバーの確認）: `staging.modx.jp` に、こちらから SSH で確認用の PHP を置いてよい（試験用のフォルダーだけを使い、終わったら消す）。差し替えまで行う確認は、段階 4 の前にあらためて聞く。
- 2026-12-30 / 本人（段階 3 の進め方）: 段に分けず、取得から結果の表示まで 1 回の処理で行う。極端に遅いサーバーで時間切れになったら、FTP の手順を案内する。
- 2026-12-30 / 本人（段階 3 の入口）: ダッシュボードの知らせと、システムのメニューの「アップデート診断」の両方に置く。
- 2026-12-31 / 本人（段階 4 の改善）: 画面の名前を「アップデート診断」から「システムアップデート」に、「診断する」を「アップデートを確認」に改め、内部の名前も `system_update` にそろえる（設定名 `ONLINE_UPDATE` と `system:upgrade` は変えない）。この計画の古い記録にある「アップデート診断」「Online update」は、今の「システムアップデート」「System update」を指す。`RECOVERY.txt` には、そのアップデートの実際の値（スナップショット・追加したファイルなど）を書く。前のバージョンに戻すとき、マイグレーションが消したファイルは、前のバージョンの配布ファイルで補う。
- 2026-12-31 / メイン（段階 4 の改善）: 配布ファイルは上書きせず、無いものだけを足す（上書きすると、控えに入らなかった利用者の変更を消すため）。前の控えを消す時期は、差し替えのあとのままにする（失敗したときに戻すのは今回の控えのため）。`opcache_reset()` の戻り値は見ない。`opcache.file_cache` があり `validate_timestamps=0` のときは、true が返っても古いコードが残る（7.4・8.4 で確認）ので、先に `checkWebServer()` で対象外にする。
- 2026-12-31 / 本人（段階 4 の細部）: パスワードの再確認はしない（ログイン・`settings` の権限・CSRF・`ONLINE_UPDATE=apply` で始める）。OPcache が有効で `opcache_reset()` が使えないサーバーは、ファイルの変更を見る設定でも対象外にする。控えは自動で消し、`pre-upgrade-` のスナップショットは 3 世代（CLI で取ったものも含む）、`temp/upgrade/` のファイルの控えは 1 世代だけ残す。
- 2026-12-31 / 本人（段階 4 の作り）: 穴をふさぐ仕組みが重なって複雑になっているという指摘を受け、画面で行うのは DB の控えとファイルの差し替えまでにし、DB のアップデートは `install/` に引き継ぐ。画面の「元に戻す」は作らない。これで、下の「大きな DB」の除外は要らなくなった（復元を画面で行わないため）。
- 2026-12-31 / 本人（段階 3）: 止まる理由を、次にすることでまとめて減らす。
- 2026-12-31 / 本人（段階 4、大きな DB）: 1 つの表が時間の上限で復元できない大きさのサイトでは、差し替えのボタンを出さず、FTP か CLI の手順を案内する。どの大きさでも続けられる復元は作らない。境目の大きさは、実際のサーバーで測って決める。
- 2026-12-31 / 本人（段階 4、OPcache）: ファイルの変更を見ない設定で、更新の命令も使えないサーバーでは、差し替えのボタンを出さない。理由と、FTP で上書きしたあとに PHP の再起動が要ることを案内する。
- 2026-12-30 / 本人（未決 4）: 利用者が足すファイルの置き場所は変えない。

## Outcomes & Retrospective

- (2026-12-31) 5 つの段階を PR 5 本（#2563・#2575・#2583・#2594・#2611）で入れた。ダッシュボードで新しいバージョンを知らせ、`ONLINE_UPDATE=apply` のサイトでは、管理画面の「システムアップデート」から、控えの保存とファイルの差し替えまで行える。DB のアップデートは `install/` が行う。使い方と決まりは `assets/docs/online-update.md`。
- 段階 4 は、はじめの設計（段の状態・鍵・実行係・画面の「元に戻す」）をやめ、1 回の要求で差し替えて `install/` に引き継ぐ形にした。失敗を 1 つずつふさぐ仕組みが重なり、理解しにくくなっていたため。この形でも、実験した失敗は、自動か `RECOVERY.txt` の手順で元に戻った。
- 確かめたこと: 差し替えの成功と失敗の巻き戻し、手順 A〜D での復旧、CLI の 26 場面が変わらないこと（検証環境、PHP 7.4・8.4）。レンタルサーバーは 1 台で 1 回。
- 確かめていないこと: 実際の GitHub のリリースからの差し替え（1.4 のリリースがまだ無い）、大きな DB、実際の FTP ソフトと phpMyAdmin での操作、プロキシの時間制限。1.4 の公開のあとに、GitHub からの差し替えを確かめる。
- 残した課題: アップデート前のスナップショットをリストアしたときの表示（#2610）。modx.jp のアップデートの手順のページに、この方法の追記が要る。

## Context and Orientation

パスはリポジトリのルートから。行番号は `2fe7eb7e4` のもの。

CLI のアップデート:

- `manager/includes/cli/commands/system-upgrade.php`: `system:upgrade`。引数 → 事前の確かめ → 取得 → 展開と検証 → 引き継ぎの準備 → 確認 → 控え → 差し替え → `migrate`（別のプロセス）→ 結果。状態は `$upgradeState`（`prepare`・`swapping`・`swapped`・`rolledback`）などのグローバル変数で持ち、`upgrade_on_shutdown()` が終了時に片付けか巻き戻しをする。
- `manager/includes/cli/cli-helpers.php`: `upgrade_*` の関数（1098 行以降）と、`cli_upgrade_preflight()`（373 行。`migrate` が止まる条件を英語の文で返す）。
- エラーの出し方は 2 通り。サイト側の条件は `cli_usage('<文>')` でそのままの文、例外は `Error: <文>`。どちらも標準エラー、終了コード 1。
- `tests/Unit/UpgradeHelpersTest.php`: `upgrade_*` の単体テスト。

段階 3・4 で使うもの:

- `manager/includes/setup.class.inc.php` の `EvoSetup::upgrade()`: DB を今のコードに合わせる。
- `manager/includes/backup_manager.class.inc.php` の `EvoBackupManager`: スナップショットの作成（`createSnapshot()`）と復元（`restoreFile()`）。復元は `manager/includes/sql_dump.class.inc.php` の `EvoSqlDump::statements()` が返す文を順に実行する。返り値のキーは文の番号。
- `manager/includes/retired_files.class.inc.php` の `EvoRetiredFiles`: 廃止したファイルを決まった一覧で消す。

ダッシュボードと管理画面の入口:

- `manager/actions/main/welcome.static.php`: ダッシュボード（a=2）。159 行で `ManagerDashboardCards::register()` を呼ぶ。
- `manager/includes/controls/dashboard_cards.class.php` の `register()`: カードの並び・場所・権限の表。`manager/includes/controls/dashboard.class.php` の `ManagerDashboard::mergeInto('[+dashboard.<名前>+]')` で、1 枚の HTML を得られる。
- `manager/index.php`: `a` の値で振り分ける。632・635 行に a=308・309 があり、310 は空き。700 行台に、操作ログに書かない番号の一覧がある。
- `manager/includes/csrf_token.php` の `csrfProtectedActions()`: CSRF の確認をする番号の表。
- `manager/includes/actionlist.inc.php`: 番号と名前の表。
- `manager/processors/export_site.processor.php`（a=308）: JSON の窓口の手本。
- `manager/includes/site_export_job.class.inc.php`: 状態ファイルを `rename()` で書き、別の鍵ファイルを `flock` する手本。

並走する作業との重なり:

- #2540（ブランチ `refactor/2540-draft-classes`、PR #2554）は、下書きのクラスと `assets/docs/method-index.md`・`tests/bootstrap.php` を変える。どちらも段階 1・2 で行を足すので、同じ場所なら両方の行を残す。
- #674（API のトークン、手元のブランチ `feat/674-api-tokens`）は、`manager/includes/lang/ja.php`・`en.php` と `tests/bootstrap.php` を変え、段階 1 と重なる（どちらも行を足すだけ）。段階 4 で使う `backup_manager.class.inc.php` も変えるので、段階 4 はその変更を読んでから始める。画面を足す段では `manager/index.php`・`csrf_token.php`・`actionlist.inc.php` も重なりうる。番号 310 は、どのブランチの `manager/index.php` にも無い（2026-12-30）。段階 1 の実装の直前にもう一度確かめる。
- #586・#2553（同梱要素の本体をファイルから実行する、手元のブランチ `feat/2553-element-body-m1`）は、`cli-helpers.php`・`manager/includes/lang/`・`manager/includes/setup.class.inc.php`・`tests/bootstrap.php` を変える。また、過去に配った本体のハッシュの一覧 `manager/includes/setup/bundled_element_bodies.php` を足す。段階 5 の一覧と目的が近いので、段階 5 の実験で読み、同じ知識を 2 か所に持たない形を決める。

## Plan of Work

### 段階 1: 知らせる

`manager/includes/release_source.class.inc.php` の `EvoReleaseSource` に、リリースの一覧の取得と選び方を集める。`manager/includes/update_check.class.inc.php` の `EvoUpdateCheck` に、設定・間隔・記録・排他を集める。ダッシュボード・a=310・CLI は、どれも `EvoUpdateCheck` を呼ぶだけにする。

記録の形:

    {"checked_at": 1798600000, "failed": false, "releases": [{"tag_name": "release-1.4.1"}, ...]}

`releases` を GitHub の応答と同じキーの配列にするのは、`EvoReleaseSource::pick()` に同じ形で渡すため。確認の流れは次のとおり。

1. 設定が `check` でなければ、何もせず `off` か `invalid` を返す。
2. 鍵を取る。取れなければ `busy`。
3. 間隔（24 時間）が過ぎていなければ `fresh`。記録の時刻が未来なら、過ぎたものとして扱う。CLI からの実行では間隔を見ない。
4. `checked_at` を今の時刻にして書く。書けなければ `failed`（通信しない）。
5. 取得する（時間切れ 10 秒）。成功なら `releases` を入れ替え、`failed` を偽にする。失敗なら前の `releases` を残し、`failed` を真にする。理由は戻り値とシステムログにだけ残す。

読めない記録・壊れた記録は、記録が無いものとして扱う。

### 段階 2: 処理をクラスへ移す

動きを変えない。クラスは、出力・入力・プロセスの終了・シグナル・グローバル変数を使わず、値を返すか例外を投げる。

- `manager/includes/upgrade_files.class.inc.php` の `EvoUpgradeFiles`: zip の項目の検査、ファイルの一覧・権限・リンクの検査、移動・上書き・巻き戻し。組み込み関数だけで書く。
- `manager/includes/upgrade_backup_zip.class.inc.php` の `EvoUpgradeBackupZip`: `--backup-zip` の、入れないものの一覧・下調べ・作成。
- `manager/includes/system_upgrade.class.inc.php` の `EvoSystemUpgrade`: 手順。1 回のアップデートの状態（作業用ディレクトリ・ジャーナル・新旧のバージョンなど）を持つ。`EvoUpgradeStop`（`RuntimeException` の子）も同じファイルに置く。

CLI に残すもの: 引数、`cli_owner_problem()`、`passthru` の有無の確かめ、`cli_upgrade_preflight()`、確認の問い合わせ、すべての出力と終了コード、`register_shutdown_function()`、`pcntl` のシグナル、警告を例外に変える `set_error_handler()`、`migrate` の起動、`upgrade_migrate_command()`・`upgrade_migrate_options()`・`cli_migrate_rerun()`。

エラーの 2 通りの出し方は、例外の型で分ける。`EvoUpgradeStop` は文をそのまま、ほかの例外は `Error: ` を付けて出す。`EvoUpgradeStop` は、文の前に並べる行（書けないファイルの一覧など）を `details()` で持つ。

### 段階 5: 同梱要素の古いファイル

配布をやめたファイルは、今の `EvoRetiredFiles` の一覧とマイグレーションで消す。`swap()` は変えない。1.2 系から残るファイルを一覧に足し、今後の書き忘れは CI の検査で見つける。

### 段階 3: 取得と検証まで

段階 2 のクラスを、ブラウザーが 1 段ずつ呼ぶ。進み具合は作業用ディレクトリの状態ファイルに書く。画面には、検証の結果・上書きするもの・引き継ぐもの・引き継がないもの・消すものを出し、差し替えのボタンは置かない。

### 段階 4: 差し替えと DB のアップデート

DB の控えとファイルの差し替えを画面から行い、DB のアップデートは `install/` に引き継ぐ。初めは無効で、`ONLINE_UPDATE=apply` のサイトだけが使える。

## Concrete Steps

以下の `<W>` は作業するワークツリーの絶対パス、`<名前>` は検証環境の名前（段階 1 は `evo-validate-2532`）。PHP はすべて Docker の中で動かす。検証環境の起動は `adaptive-validation-runner` スキルの `references/environment.md` に従い、`EVO_VALIDATE_NAME` と `EVO_BIND_IP` をほかのセッションと重ならない値にする。

単体テスト（どの段階でも同じ。`<W>` で実行する）:

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit

期待: 最後の行が `OK (…)`。`php:8.6-cli` でも同じ。

### 段階 1

**1-1. 紐づけを外す（メインのセッションが、PR を出す前に行う）**

    gh api graphql -f query='{repository(owner:"modxcms-jp",name:"evolution-jp"){issue(number:2532){linkedBranches(first:10){nodes{id ref{name}}}}}}'
    gh api graphql -f query='mutation($id:ID!){deleteLinkedBranch(input:{linkedBranchId:$id}){clientMutationId}}' -f id=<上の id>
    gh issue develop --list 2532

期待: 最後のコマンドが何も出さない。外れなければ、Issue の Development の欄から外す。それもできなければ、マージのあとに Issue を開き直す。

**1-2. `EvoReleaseSource` を作り、CLI から使う**

編集: `manager/includes/release_source.class.inc.php`（新）、`manager/includes/cli/cli-helpers.php`、`manager/includes/cli/commands/system-upgrade.php`、`tests/Unit/ReleaseSourceTest.php`（新）、`tests/Unit/UpgradeHelpersTest.php`、`tests/bootstrap.php`。

- `upgrade_series()` → `EvoReleaseSource::series()`、`upgrade_pick_release()` → `pick()`、`upgrade_http_status()`・`upgrade_http_status_line()`・`upgrade_http_get()` → `status()`・`statusLine()`・`get()`。元の関数は消す。
- `get()` に時間切れの秒数を渡せるようにする（既定は今と同じ 60）。User-Agent を固定の文字列にする。ストリームが使えないときの curl を足す。curl は https だけに限り（`site_exporter.class.inc.php` の `curlHandle()` が PHP のバージョンごとの書き方の手本）、リダイレクトはたどる（zip の取得が別のホストへ移るため）。
- `releases()`（一覧の URL と、応答が配列かの確かめ）を足し、`system-upgrade.php` の同じ処理を置き換える。例外の文は `Unexpected response from GitHub (releases).` のまま。
- `newestOfOtherSeries()`（今より新しく、系列が違う最新のもの）を足す。
- `testSeries`・`testPickRelease…` の 4 件・`testHttpStatusUsesTheLastStatusLine`・`testStatusLineIsTheHttpLineNotTheLastHeader` を `ReleaseSourceTest` へ移す。期待値は変えない。User-Agent に数字と URL が入らないことのテストを足す。

確認:

    grep -rnE 'upgrade_(series|pick_release|http_)' <W>/manager <W>/tests
    docker exec -w /var/www/html <名前>-app php evo.php system:upgrade < /dev/null

期待: 1 つ目は何も出ない。2 つ目は `Already up to date: 1.4.0-beta.2 is the latest release in the 1.4 series.` と終了コード 0（1.4 の正式版が公開されたあとは、確認できずに止まる文と終了コード 1）。

コミット: `refactor(cli): リリースの選び方と通信をクラスに移す`

**1-3. `EvoUpdateCheck` と CLI を作る**

編集: `manager/includes/update_check.class.inc.php`（新）、`manager/includes/cli/commands/update-check.php`（新）、`tests/Unit/UpdateCheckTest.php`（新）、`tests/bootstrap.php`。

- クラスの形は「Interfaces and Dependencies」。流れは「Plan of Work」。
- CLI は `cli_owner_problem($base, 'update:check')` を先に確かめる（別のユーザーで作った鍵ファイルを、ウェブサーバーが開けなくなるため）。
- 出力は、新しいものがあれば `New version: 1.4.1 (now 1.4.0)` と URL の行、無ければ `Already up to date: <今のバージョン> is the latest release in the <系列> series.`。別の系列があるとき `Newer series: 1.5.0` と URL の行を足す。ここまで終了コード 0。
- `off` は `The update check is turned off (ONLINE_UPDATE=off).`、知らない値は `Unknown value of ONLINE_UPDATE: … (use off or check).`、ほかの処理が確認中・失敗は理由を、標準エラーに出して終了コード 1。
- 単体テストは、取得の処理を引数で渡して、間隔・未来の時刻・壊れた記録・失敗で前の一覧が残ること・鍵が取れないとき・タグの絞り込み・知らない設定の値を確かめる。

確認（検証環境）:

    docker exec -w /var/www/html <名前>-app php evo.php update:check; echo $?
    docker exec -w /var/www/html <名前>-app php -d allow_url_fopen=0 evo.php update:check; echo $?
    docker exec -w /var/www/html -e ONLINE_UPDATE=off <名前>-app php evo.php update:check; echo $?
    docker exec -w /var/www/html <名前>-app cat temp/update_check.json

期待: 1 つ目と 2 つ目は同じ結果で 0。3 つ目は `turned off` の文で 1。記録に、公開済みのタグだけが並ぶ。

コミット: `feat(cli): 新しいバージョンを確かめる update:check を追加する`

**1-4. ダッシュボードに出す**

編集: `manager/includes/controls/dashboard_cards.class.php`、`manager/actions/main/welcome.static.php`、`manager/processors/check_update.processor.php`（新）、`manager/media/script/update-check.js`（新）、`manager/index.php`、`manager/includes/csrf_token.php`、`manager/includes/actionlist.inc.php`、`manager/includes/lang/ja.php`・`en.php`、`.github/validation/smoke.js`。

- カード `update` を `attention` の前に足す。`place` は `top`、題名なし（題名が無いカードは隠せない）、`allowed` は `hasPermission('settings')`。中身は `dashboard-alert` の段落。出すものが無ければ空を返す。
- 文言は、同じ系列が「MODX Evolution 1.4.1 が公開されています（このサイトは 1.4.0）」、別の系列が Decision Log の文。どちらの行にも × のボタンを付ける。× は、`frame=dashboard` の保存と同じ窓口（`manager/frames/dashboard.php`）か a=310 と並ぶ操作のどちらか、既存の作りに素直に載るほうで受ける。受け取ったタグは、今の知らせにあるものだけを `dashboard_update_closed` に保存する。`settings` の権限も確かめる。リンクは、リリースノートと、アップデートの手順 `https://modx.jp/docs/update.html`（2026-12-30 に 200 を確認）。どちらも新しいタブで開く。
- 設定の値が誤っているときは、同じカードに「ONLINE_UPDATE の値「…」は使えません。off か check を指定してください」と出す。
- `welcome.static.php` は、`settings` の権限があり、`due()` が真のときだけ、`regClientScript()` で JS を足す。
- a=310 は、POST でなければ 405、`settings` の権限が無ければ 403。`session_write_close()` のあとに `run()` を呼び、`{"state": "...", "html": "..."}` を返す。`html` は `ManagerDashboard::mergeInto('[+dashboard.update+]')` で作る。
- JS は `Evo.post('index.php', {a: '310'})` を呼び、`html` があれば `.dashboard__bar` の直後に置く。すでに `[data-dashboard-card="update"]` があれば入れ替える。どちらも無い画面（テンプレートを差し替えたサイト）や、応答の前にほかの画面へ移ったときは、何もしない。
- a=310 は操作ログに書かない（`manager/index.php` の 700 行台の一覧に足す）。人の操作ではないため。
- スモークテストは、始めに `temp/update_check.json` を今の時刻で置き、GitHub へ通信しないようにする。そのうえで、`release-1.4.99` を入れた記録でカードが出ること、投稿担当者（`editor`）には出ないこと、a=310 が権限なしで 403 になることを足す。

確認（検証環境。ブラウザーで `http://<アドレス>/manager/`）:

0. × を押す。期待: その行だけが消え、開き直しても出ない。ほかの管理者には出る。記録に `release-1.4.100` を足すと、また出る。
1. `temp/update_check.json` を消してダッシュボードを開く。期待: 画面はすぐ出て、そのあと a=310 が 1 回だけ呼ばれ、記録ができる。もう一度開くと、呼ばれない。
2. 記録の `releases` に `{"tag_name":"release-1.4.99"}` を足して開く。期待: 1.4.99 の知らせとリンクが出る。`editor` でログインすると出ない。
3. つながらない状態にして、記録を消して開く。期待: 画面の出る速さは 1 と変わらず、エラーも出ない。10 秒ほどで a=310 が `failed` を返し、システムログに警告が 1 件残る。もう一度開いても、呼ばれない。

       docker exec -u root <名前>-app sh -c 'echo "192.0.2.1 api.github.com" >> /etc/hosts'

4. 3 の応答を待つ間に、別のタブで一覧の画面を開く。期待: 待たされない。
5. 記録を消し、2 つのタブで同時に開く。期待: 片方が `checked`、もう片方が `busy` か `fresh`。
6. `.env` に `ONLINE_UPDATE=off` を書いて開く。期待: 知らせも通信も無い。`ONLINE_UPDATE=of` では、値の誤りが出る。
7. 記録を消し、公開側のページを開く。期待: 記録ができない。

コミット: `feat(manager): 新しいバージョンをダッシュボードで知らせる`

**1-5. 文書と PR**

編集: `assets/docs/online-update.md`（段階 1 が実装済みであること、`ONLINE_UPDATE`、送るもの・送らないもの、記録の場所、行う順、`config.inc.php` を外す）、`assets/docs/dashboard.md`（カードと、隠せないカードの説明）、`assets/docs/method-index.md`（「サイトを上げる」に 2 つのクラス）、`manager/includes/cli/README.md`（`update:check`）、`assets/docs/file-storage.md` の種類の表（`temp/` の記録の扱いが今の行に当てはまらない場合だけ）。

`doc-maintainer` の `/doc-audit` を行い、`Refs #2532` で PR を出す。配布 zip の大きさの差（`.github/scripts/build-release-zip.sh` で前後を作って比べる）を本文に書く。

コミット: `docs: 新しいバージョンの知らせと ONLINE_UPDATE を説明する`

### 段階 2

ブランチ: 段階 1 のマージ後に origin/main から `refactor/2532-system-upgrade-class`（`gh issue develop` は使わない）。

**2-1. 比較のスクリプトを作り、移す前の結果を記録する**

編集: `.github/validation/system-upgrade-scenarios.sh`（新）。このコミットではほかのコードを変えない。

引数は `<サイトのディレクトリ> <検証環境の名前> <結果のディレクトリ>`。サイトは使い捨てのクローンで、検証環境にインストール済みのもの。スクリプトは次を行う。

- 検証用の zip を作る。サイトの HEAD を `git archive` で展開し、`version.inc.php` を 1.4.99 に、`manager/includes/migrations/20991231_000000_upgrade_probe.php`（何もしない）・`assets/snippets/upgrade_probe.txt`・ルートの `upgrade_probe.txt` を足した `ok.zip`。そこから、マイグレーションが例外を投げる `fail.zip`、`../escape.txt` を含む `evil.zip`、`modx_php_min` を `99.0.0` にした `php.zip`、`assets/` に小さいファイルを 5,000 個足した `slow.zip` を作る。
- 最初に、サイトのファイル（tar）と DB（ダンプ）の初めの状態を取り、場面ごとに戻してから流す。
- 場面ごとに、標準出力・標準エラー・終了コード・サイトのファイルの一覧（パス・権限・SHA-256。`temp/logs/`・`temp/cache/` を除く）・`temp/upgrade/` に残ったもの・`migrations` の ID と `settings_version`・公開側の HTTP の状態を書く。
- 日時・32 桁の乱数・バイト数・所要時間・絶対パスを、決まった文字に置き換える。

| 場面 | 起こし方 | 期待 |
| --- | --- | --- |
| success | `ok.zip`、`--yes --driver=php`。利用者のファイル（`assets/snippets/my_snippet.txt`・`manager/.htaccess`・テーマの `config.php`・独自のテーマ）を置いておく | 0。すべて残る |
| success-options | success に `--backup-zip --base-url=/` | 0。zip の中身の一覧も比べる |
| no-install | `install/` を消してから `ok.zip` | 0。`install/` は作られない |
| same-version | success のあとに、もう一度 `ok.zip` | 1。何も変わらない |
| rollback-assets | `assets/snippets/upgrade_probe.txt` という名前のディレクトリを置く | 1。`Rolled back.`。ファイルは元どおり |
| rollback-root | サイトのルートに `upgrade_probe.txt` という名前のディレクトリを置く（`manager/`・`install/` の入れ替えの直後に失敗する） | 1。`Rolled back.`。ファイルは元どおり |
| rollback-incomplete | `slow.zip`。`backup/manager` ができたら、別のプロセスがそれを別名に移し、下の USR1 で終わらせる | 1。`Rollback incomplete.` と、戻せなかったパス |
| migrate-fail | `fail.zip` | 1。公開側は 503、`backup/` が残る |
| not-interactive | `--yes` なし、`< /dev/null` | 1。`Refusing to continue` |
| answer-no | `script` で端末を作り、`n` と答える | 1。`Aborted.`、作業用ディレクトリは消える |
| stop-zip | `evil.zip`・`php.zip`・壊れた zip・無いパス | どれも 1。何も変わらない |
| stop-site | アップデート待ち・`site_htmlsnippets` を MyISAM に・書けないファイル・リンクのファイル・`manager/` がリンク・`manager/` の持ち主と違うユーザーでの実行・`backup/` の無い古い作業用ディレクトリ | 最後だけ 0 で、古いディレクトリが消える。ほかは 1 |
| locked | `temp/upgrade/.lock` を別のプロセスが `flock` | 1。`Another php evo.php system:upgrade is running.` |
| sigint | `pcntl` のある PHP で `slow.zip`。`backup/manager` ができたら SIGINT を送る | 0。無視される |
| shutdown | sigint と同じで、`auto_prepend_file` に「SIGUSR1 を受けたら `exit(255)`」の処理を入れ、USR1 を送る | 1。`The process ended during the replacement.` と巻き戻し |
| fetch | 使い捨てのサイトのバージョンを 1.3.1J と見せ、引数なし・`--tag=release-1.3.0J`。`< /dev/null` | GitHub から取得し `SHA-256 verified.` のあと確認で止まる。古いタグは断る |

検証環境の PHP に `pcntl` は無いので、sigint・shutdown・rollback-incomplete は、同じイメージに `docker-php-ext-install pcntl` を足した使い捨てのイメージで流す。信号が差し替えの間に当たったかは出力で判定し、外れたら合格にせず「当たらなかった」と出す。`fetch` は外へ通信するので、オプションを付けたときだけ流す。`fetch` でアップデート待ちの判定に当たる場合は、DB の `settings_version` も同じ値にする。

期待と違う今の動きが見つかったら、段階 2 では直さず、そのまま記録し、Issue に回すかを報告する。

    git clone <ルート> <一時ディレクトリ>/site && git -C <一時ディレクトリ>/site checkout --detach <段階 2 の開始コミット>
    bash .github/validation/system-upgrade-scenarios.sh <一時ディレクトリ>/site <名前> <結果>/before
    bash .github/validation/system-upgrade-scenarios.sh <一時ディレクトリ>/site <名前> <結果>/before2
    diff -r <結果>/before <結果>/before2

期待: 同じコードで 2 回流した差が無い（置き換えの漏れが無いことの確かめ）。結果は PHP 8.4 と 7.4 の両方で取る。結果のディレクトリはリポジトリに入れない。

コミット: `test(cli): system:upgrade の成功・失敗・巻き戻しを流すスクリプトを追加する`

**2-2. ファイルの操作を移す**

編集: `manager/includes/upgrade_files.class.inc.php`（新）、`manager/includes/upgrade_backup_zip.class.inc.php`（新）、`cli-helpers.php`、`system-upgrade.php`、`tests/Unit/UpgradeFilesTest.php`・`UpgradeBackupZipTest.php`（`UpgradeHelpersTest.php` から分ける）、`tests/bootstrap.php`。

- `EvoUpgradeFiles` へ移す関数: `upgrade_read_version`・`upgrade_check_zip_entries`・`upgrade_check_zip_layout`・`upgrade_site_files`・`upgrade_unwritable`・`upgrade_link_conflicts`・`upgrade_normalize_modes`・`upgrade_inherit_group`・`upgrade_stale_workdirs`・`upgrade_list_files`・`upgrade_rmdir`・`upgrade_move_dir`・`upgrade_make_parents`・`upgrade_put_file`・`upgrade_overlay_dir`・`upgrade_rollback`・`upgrade_dir_not_empty`。
- `EvoUpgradeBackupZip` へ移すもの: `UPGRADE_BACKUP_SECRET_FILES`（定数 `SECRET_FILES`）と `upgrade_backup_*` の 4 つ。`manager/includes/cli/README.md` と `assets/docs/file-storage.md` の決まり 5 の名前も直す。
- 中身は変えずに移す。テストの期待値も変えない。

期待: 単体テストが通り、2-1 のスクリプトの結果が `before` と同じ。

コミット: `refactor(cli): system:upgrade のファイルの操作をクラスに移す`

**2-3. 手順を移す**

編集: `manager/includes/system_upgrade.class.inc.php`（新）、`system-upgrade.php`、`cli-helpers.php`。

`EvoSystemUpgrade` のメソッドと、CLI が間に行うこと:

| 順 | メソッド | CLI が行うこと |
| --- | --- | --- |
| 1 | `checkSite()`（zip 拡張・リンク・書き込み・`temp/upgrade/` の用意・同じファイルシステム） | 前に、インストール済みか・アップデート待ち・`passthru`・`allow_url_fopen`・持ち主。順は今と同じにし、間に入るものは CLI から `checkSite()` の前後で呼ぶ |
| 2 | `lock()`（`flock` と古い作業用ディレクトリの片付け） | |
| 3 | `chooseRelease($tag)`、または `useZip($path)` | 無ければ `Already up to date`。`mysqldump` の有無 |
| 4 | `fetch()` | 戻り値の SHA-256 の結果を表示 |
| 5 | `extract()`（展開・検証・権限・バージョン） | 警告の表示。`cli_upgrade_preflight()` |
| 6 | `prepare()`（引き継ぎ・差分・リンク・書き込み） | `--backup-zip` の下調べ。確認の表示と問い合わせ |
| 7 | `openBackup()`（`backup/` と `not-carried-over.txt`） | 前に、zip とスナップショット |
| 8 | `swap(callable $progress)` | 前後にシグナル。`$progress` で `Replaced manager/` などを表示 |
| 9 | `rollback()`（戻せなかったものの一覧を返す） | 失敗の表示とログ |
| 10 | `cleanup()`・`removePackage()` | `migrate` と結果の表示 |

- `upgrade_on_shutdown()`・`upgrade_abort()`・`upgrade_restore_signals()`・`upgrade_run_migrate()` は CLI に残す。状態（`prepare`・`swapping`・`swapped`・`rolledback`）はクラスが持ち、CLI は `state()` で読む。
- `swap()` と `rollback()` は `EvoUpgradeFiles` だけを使う。差し替えの前に、3 つのクラスと `EvoUpgradeStop` が読み込み済みになるようにする。
- 表の順が今の確かめの順と違って見えるところは、今の順（どの文が先に出るか）を優先する。

期待: PHP 8.4 と 7.4 の両方で、次の差が無い。

    diff -r <結果>/before <結果>/after

さらに、クラスのファイルに、出力・終了・入力・グローバル変数が無い。

    grep -nE '\b(echo|print|exit|die|cli_[a-z_]+|global|STDIN|STDERR|pcntl_[a-z_]+|passthru)\b' manager/includes/system_upgrade.class.inc.php manager/includes/upgrade_files.class.inc.php manager/includes/upgrade_backup_zip.class.inc.php

期待: コメント以外に何も出ない。

コミット: `refactor(cli): system:upgrade の手順をクラスに移す`

**2-4. 文書と PR**

編集: `assets/docs/online-update.md`（段階 2 が済んだこと）、`assets/docs/method-index.md`、`assets/docs/testing.md`（スクリプトの使い方と所要時間）、`cli-helpers.php` に残ったコメント。片付け: 検証環境を `down -v --rmi local`、使い捨てのクローンを消す。

コミット: `docs: system:upgrade のクラスと検証のスクリプトを説明する`

### 段階 5

ブランチ: `feat/2532-retired-element-files`。

**5-1. 一覧とマイグレーション**

編集: `manager/includes/retired_files.class.inc.php`、`manager/includes/migrations/` の新しい 1 ファイル、単体テスト。

- 対象は、今も同梱している要素のフォルダー（`assets/plugins/`・`assets/snippets/`・`assets/modules/` の下）で、過去の `release-*` タグのどれかにあり、今の main と `groups()` に無いファイル。
- 1 件ずつ、次のどれにも当たらないことを確かめたものだけを足す。当たるものは残す。
  - 利用者が名前で呼べる（`configs/`・`extenders/`・`formats/`・`lang/`・`widgets/` の設定など）
  - 利用者のファイルと同じ名前（`mm_rules.inc.php`）
  - 過去の同梱の本体が読む（DB に古い本体が残るサイトで動かなくなる）
  - 利用者のコードが使っていそうなクラス・関数（`modx.ddtools.class.php`）
- 既存のグループの一覧は変えず、新しいグループを足す（適用済みのマイグレーションの結果を変えないため）。

**5-2. 書き忘れの検査**

編集: `.github/scripts/` の新しい lint、そのワークフロー、`lint-selftest`（既存の lint と同じ形）。

- 同じ対象の範囲で、過去の `release-*` タグにあって今の作業ツリーに無いファイルは、`groups()` か、lint の中の「残す」の一覧（理由つき）のどちらかに載っていなければ失敗させる。
- 「残す」の一覧が古くなったもの（使われない項目）も失敗させる。タグを読めないときは、成功にせず失敗させる。

**5-3. 確かめと文書**

- 1.2.0J・1.2.6J・1.3.4J の配布物のファイルに、利用者のファイル（`mm_rules.inc.php`、自作の widget・extender・config）を足したサイトで、マイグレーションを流す。期待: 足した一覧のファイルだけが消え、残すものと利用者のファイルは残る。2 回流しても同じ。
- 1.2.6J の本体が DB に残る WebLogin・Ditto・Wayfinder・ManagerManager・QuickManager が、消したあとも動く。
- 文書: `assets/docs/online-update.md`（段階 5 の決定）と、配布をやめるときの手順がある文書。

コミット案: `feat(setup): 1.2 系から残る同梱要素の古いファイルを片付ける`、`ci: 配布をやめた同梱要素のファイルの書き忘れを検査する`

### 段階 3

ブランチ: 段階 5 のマージ後に `feat/2532-online-update-check`。

**3-0. 先に確かめる（実験）**

検証環境で行うもの:

1. `EvoSystemUpgrade` の `fetch()`・`extract()`・`prepare()` の時間と使うメモリを、PHP 7.4 と 8.4、`max_execution_time=30`・`memory_limit=128M` で測る。
2. 作業を途中でやめたとき・ブラウザーを閉じたとき・CLI を同時に始めたときに、何が残るかを確かめる。

**本人の確認を得てから行うもの**: 契約しているレンタルサーバーに確かめる PHP を置き、PHP の動くユーザーとファイルの持ち主、`manager/` と同じ階層での `rename()`、GitHub への https の接続、`allow_url_fopen` と curl、時間の上限、OPcache の設定を見る。置くファイル・置き場所・消す手順を先に示し、どのサーバーで行ってよいかの返事を待つ。既存のサイトのファイルは動かさず、試験用のディレクトリだけで行う。環境が無ければ、確かめていないことを文書に書き、段階 4 を無効のまま出す条件にする。

**3-1. 決まった形（2026-12-30 の実験のあと）**

取得・検証・調べ・片付けを 1 回の POST で行い、結果を返す。リクエストをまたぐ状態ファイル・期限・読み戻しは作らない。

**3-2. クラスの変更（CLI の出力と動きは変えない）**

1. `EvoSystemUpgrade::prepare()` を、調べるだけの `inspect()`（書かない。今の戻り値から `carry_warnings` を除いたもの）と、写す処理に分ける。`prepare()` は両方を順に呼び、戻り値は今と同じ。画面は `inspect()` だけを呼ぶ。`package/` に `config.inc.php` などを写すと、`.htaccess` が効かないサーバーで、本番の DB につながる管理画面が `package/manager/` で動くため。
2. `EvoUpgradeStop` に理由の種類（`reason()`）と差し込む値を持たせる。画面が案内を出し分ける `RuntimeException`（取得の失敗・空き容量・zip の中身）にも種類を持たせる。英語の文と、CLI での扱い（終了コード・詳細の行）は変えない。
3. `cli_upgrade_preflight()` の判定を、文を持たないクラスのメソッドへ移し、CLI は結果から今の英語の文を作る。見る順と、最初の 1 つで止まることも変えない。画面は、当たったものをすべて受け取れる形にする。時差の選択は画面では見ない（未適用のサイトはアップデート待ちで、この画面に届かないため）。
4. SHA-256 の不一致・欠落、`inspect()` が何も書かないこと、判定の結果から出る英語の文の単体テストを足す。通信はしない。

**3-3. 画面**

- a=311 が画面、a=312 が実行（POST だけ、JSON）。どちらも `settings` の権限が要る。a=312 は CSRF を確かめる。登録する場所は a=310 と同じ（`manager/index.php` の 2 か所・`csrf_token.php`・`actionlist.inc.php`）。a=312 は管理操作ログに残す（人の操作なので、a=310 のような除外はしない）。
- 画面の名前は「アップデート診断」。入口は、ダッシュボードの知らせのうち今と同じ系列の行と、システムのメニュー。
- a=312 の順: `ONLINE_UPDATE` を見る（`off` と誤った値なら理由を返して止まる）→ セッションを閉じる → `ignore_user_abort(true)`・`set_time_limit()` → 終了時の片付けを登録 → 警告を例外に変える → `checkZipExtension` → `checkSite` → `lock` → `chooseRelease(null)` → `fetch` → `verified` が偽なら止める → `extract` → DB の判定 → `inspect` → 作業用ディレクトリを消す → JSON。どこで止まっても、時間切れの Fatal でも片付ける。
- 結果は 3 つ: アップデートできる・確認することがある・最新を使っている。1 つ目と 2 つ目では、上書きするルートのファイル、`assets/` に書くファイルの数、引き継ぐファイル、引き継がないファイルを見せる（zip を調べられたときだけ）。
- 直すことには、理由と、次にすること（待つ・サーバーを直す・FTP・CLI）を言語ファイルの文で出す。GitHub の応答の本文・サーバーのパスの全体・作業用ディレクトリの名前は画面に出さない。想定していない例外は、詳細をシステムログに残し、画面にはログを見る案内を出す。
- a=312 が JSON を返さなかったとき（時間切れ・プロキシの 504）は、サイトのファイルは変わっていないことと、FTP・CLI の手順を JS が出す。
- 差し替えのボタンは置かない。結果の下に、公式ドキュメントのアップデートの手順へのリンクを出す。
- DB のバージョンの下限は、コードのどこにも宣言が無いので判定しない。設計の「検証」の項目を実際に合わせて直す。

**3-4. 触るファイルの見込み**

`manager/includes/system_upgrade.class.inc.php`・`release_source.class.inc.php`・`upgrade_files.class.inc.php`、判定のクラス（新規）、`cli/cli-helpers.php`・`cli/commands/system-upgrade.php`、`manager/index.php`・`csrf_token.php`・`actionlist.inc.php`、`manager/actions/` と `manager/processors/` に 1 つずつ、`manager/media/script/` に 1 つ、`controls/dashboard_cards.class.php`・`controls/manager_system_menu.class.php`、`lang/ja.php`・`lang/en.php`、`tests/`、`.github/validation/smoke.js`、`assets/docs/online-update.md`。

期待: 新しいバージョンのあるサイトで、始めてから結果の一覧まで進む。どこで止めても（検証の失敗・例外・時間切れ・切断）、作業用のファイルが残らず、サイトのファイルの SHA-256 の一覧が前後で同じ。検証の項目を 1 つずつ失敗させると、それぞれの理由と次にすることが出る。`.github/validation/system-upgrade-scenarios.sh` の 26 場面で、CLI の出力が前後で同じ。

コミット案: `feat(manager): アップデートできるかを画面で確かめられるようにする`

### 段階 4

ブランチ: `feat/2532-online-update-apply`（最後の PR。`Closes #2532`）。先に #2591 と、段階 3 の理由の整理（4-0）を main に入れる。

**流れ**: 1 つの POST（a=313）で「診断と同じ前半 → DB のスナップショット → 引き継ぎ → 差し替え → 応答 → `exit`」を行い、ブラウザーを `install/` へ送る。DB のアップデートは今の `install/` が行う。実行係・鍵・状態ファイル・ファイルのジャーナル・画面の「元に戻す」は作らない。

**4-0. 段階 3 の理由の整理（別の PR。`Refs #2532`）**

- 理由の種類を「次にすること」で分け、27 → 9 にする: `setting`・`busy`・`download`・`php_version`・`disk_space`・`permission`・`link`・`unsupported`・`unexpected`。
- `download` は、取得から展開までの失敗をすべて含む。例外の中身でなく、どの段で起きたかで決める（理由を持たない例外が取得〜展開で出たら `download`、ほかは `unexpected`）。詳細はシステムログ。
- InnoDB・utf8mb4・`config.inc.php` の書き込みは画面で止めない（`install/` が受け持つ）。`EvoUpgradeDbCheck` は CLI が使うので残す。
- 消す: `EvoReleaseWriteFailure`、`'write of'` で見分ける処理、`fromGitHub()`、理由を付けるためだけの例外と包み。例外のクラスは `EvoUpgradeFailure`・`EvoUpgradeStop` の 2 つ。
- CLI の文は変えない（26 場面の比較で確かめる）。

**4-1. 実験（実装の前）**

検証環境（Apache のモジュールと FPM、OPcache 有効、PHP 7.4・8.4）で a=313 の試作を作り、`install/` があるサイトと無いサイトで、ボタンから `install/` の完了まで通す。

- 見るもの: 応答が JSON のまま届く、差し替え後の警告・Fatal が無い、次の要求が新しいコード、ログインし直さずに終わる。
- 失敗: `swap()` の中の例外、時間切れの Fatal、`kill -9`（2 つの `rename()` の間、`assets/` の上書きの途中）。巻き戻しのあとファイルの SHA-256 が前と同じか、kill のあと手順 A・B だけで直るか。
- 判断: 差し替え後に本体のファイルを読む経路が残り、processor の中で止められなければ、実行係の方式を見直す。Fatal のとき、先に動く `manager_log_shutdown_fatal` のせいで巻き戻しが呼ばれなければ、`manager/index.php` でその処理を飛ばす。手順 B で直らない状態があれば、途中の差し替えを見分ける判定を足す。
- そのあと、本人の確認を得てから、レンタルサーバーの試験用のサイトで成功の流れを 1 回通す（`opcache_reset()`、持ち主、FTP で `manager/` を消せるか）。

**4-2. 作るもの**

- 差し替えの開始後は、読み込み済みのコードだけを動かす。管理操作ログと「started」のログ、応答の JSON は差し替えの前に用意し、成功後は `opcache_reset()`・`echo`・`exit` だけにする（`manager/index.php` に戻ると、新しい `log.class.inc.php` を読むため）。警告を例外に変える処理は外さない。
- `install/` が無いサイトには、配布物の `install/` を置く（画面だけ。CLI は今のまま）。インストーラーは完了時に既定で自分を消すので、無いサイトが多い。
- 対象外に足す条件: PHP の実行ユーザーが `manager/` の持ち主でない（作業用ディレクトリと `manager/` の持ち主を比べる。差し替えると FTP で直せなくなるため）。OPcache が有効で `opcache_reset()` が使えない。
- 控え: `pre-upgrade-` のスナップショットは 3 世代（`EvoSnapshotStore::prune()`。CLI にも効く）。差し替えが済んだあとに、前の `backup/` つきの作業用ディレクトリを消して 1 世代にする。
- パスワードの再確認はしない。
- `EvoUpgradeFiles::moveDir()` は、記録を `rename()` の前に書く。
- 引き継ぎ（`config.inc.php` を `package/manager/` へ写す）は、スナップショットのあと、差し替えの直前に行う。
- 診断で見せたバージョンを受け取り、取得したものと違えば止める。
- `ONLINE_UPDATE` に `apply` を足す。初めの状態は `check` のまま。ボタンは `apply` のときだけ出し、押す前に、DB のアップデートが終わるまで公開側がメンテナンス表示になることを知らせる。

- `manager_log_shutdown_fatal` は、差し替えの処理では動かさない。入れ替わっている途中のファイルを読み、応答に HTML を混ぜるため。戻したあとの記録は、差し替えの側で行う。
- 差し替えの失敗と、結果を受け取れなかったときの文は、診断と分ける（診断の「サイトのファイルは変わっていません」は当てはまらない）。戻せたときは「元に戻した」、戻しきれない・受け取れないときは手順 B を案内する。

**4-3. 自動で戻るものと、手順書に任せるもの**

- 自動: 差し替えの前の失敗（何も変わらない）、差し替え中の例外と Fatal（同じリクエストで戻す）、応答が届かない成功（管理画面を開くと `install/` へ送られる）。
- 手順 A（`manager` フォルダーが無い）: FTP で `temp/upgrade/` の日時の名前のフォルダーを開き、`backup/manager` をサイトの直下へ移す。`install/` は開かず、新しいファイルも上げない（`config.inc.php` が無く、新規インストールの扱いになるため）。
- 手順 B（それ以外で途中で止まった、結果を受け取れなかった、表示がおかしい）: 先にアップデーターを進めず、新しいバージョンを `install/` も含めてすべて上書きで上げ直し、そのあとアップデーターを最後まで進める。
- どちらも、終わったら日時の名前のフォルダーを消す。
- 前のバージョンに戻す（新しい管理画面に入れる）: 先にバックアップ管理で `pre-upgrade-` を復元し、そのあと FTP で `backup/` を戻す。その間はメンテナンス表示になる。
- 前のバージョンに戻す（入れない）: FTP で `backup/` を戻し、phpMyAdmin などで `pre-upgrade-` を戻す（`assets/docs/backup.md`）。ファイルだけ戻しても、DB が新しいと「アップデート待ち」になり、バックアップ管理は開けない。

残る危険: 差し替えの瞬間に処理中だったほかの要求が、新旧のファイルを混ぜて読むことがある（FTP の上書きより短い。実験では 26 回の差し替えでエラー 0）。ルートか `assets/` の上書きの途中で強制終了され、手順 B をせずに `install/` を進めると、一部のファイルが古いまま残る。`index.php` の途中なら、公開側が白いページのままになる。どれも手順 B で直る。

期待: `install/` の有無のどちらでも、ボタンから DB のアップデートの完了まで進む。差し替え中の例外・Fatal で、サイトのファイルが前と同じに戻る。権限の無い人・`apply` でないサイトでは始められない。CLI の 26 場面の結果が変わらない。

## Validation and Acceptance

段階ごとの受け入れは Issue #2532 の到達条件。観察のしかたは上の各段階の「期待」にある。すべての段階で、次も満たす。

- PHP 7.4 と 8.6 で単体テストが通り、`.github/validation/smoke.js` が失敗 0 で終わる。
- `php evo.php system:upgrade` の、変えると書いていない出力・終了コード・残るファイルが変わらない（段階 2 以降は `system-upgrade-scenarios.sh`）。
- `install/` と `php evo.php migrate` で、今までどおりアップデートできる。
- 配布 zip が約 1.9 MiB の目安に収まり、増えた分が PR に書いてある。
- 公開側のリクエストから、GitHub への通信が起きない。

全体の完了は、4 つの PR（段階 1・2・5・3）と最後の PR（段階 4）がマージされ、`ONLINE_UPDATE=apply` のサイトで、画面から次のバージョンへ上がり、差し替えの途中の失敗では自動で、そのほかは文書の手順で元に戻せることを確かめたとき。

## Idempotence and Recovery

- 段階 1: `temp/update_check.json` と `temp/update_check.lock` は消してよい。次にダッシュボードを開いたときに作り直す。DB は変えない。戻すときは PR を revert する。
- 段階 2: 比較のスクリプトは、場面ごとに初めの状態へ戻すので、何度でも流せる。途中で止まったら、検証環境を `down -v` し、使い捨てのクローンを消して作り直す。`before` の結果を失くしたら、段階 2 の開始コミットから取り直す。スクリプトは、使い捨てのクローン以外のサイトには使わない。
- 段階 5・3・4: 試すサイトは、いつも使い捨てのもの。アップデートの途中で止まったサイトは、`manager/includes/cli/README.md` の「途中で強制終了したとき」の手順で戻せる。
- 作業を中断したら、Progress の最後の未完了の行から再開する。origin/main が進んでいたら、行番号でなく関数名で場所を探す。

実装と検証が終わったら、「ExecPlan の実装と検証が完了した」ことを告げ、本人の確認を取ってから、`.agent/PLANS.md` の「完了処理プロトコル」に従ってアーカイブする。段階の途中では行わない。

## Artifacts and Notes

- Issue: #2532
- 親の Issue: #669
- 設計: `assets/docs/online-update.md`
- 前の計画: `.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`（`system:upgrade`）
- 関係する計画: `.agent/plans/archive/2026-12-30-element-file-source.md`（#586）
- 段階 1: ブランチ `feat/2532-online-update`、PR #2563（マージ済み）
- 段階 2: ブランチ `refactor/2532-system-upgrade-class`、PR #2575（マージ済み）
- 段階 5: ブランチ `feat/2532-retired-element-files`、PR #2583（マージ済み）
- 段階 3: ブランチ `feat/2532-online-update-check`、PR #2594（マージ済み）
- 段階 4: ブランチ `feat/2532-online-update-apply`、PR #2611（マージ済み）。先に #2591（PR #2596）と、段階 3 の理由の整理（PR #2597）を入れた

## Interfaces and Dependencies

外部: GitHub の API `https://api.github.com/repos/modxcms-jp/evolution-jp/releases`（認証なし）と、リリースの添付ファイル。新しいライブラリは足さない。

段階 1 で作るもの:

    final class EvoReleaseSource
        public static function series(string $version): string
        public static function pick(array $releases, string $current): ?array
        public static function newestOfOtherSeries(array $releases, string $current): ?array
        public static function status(array $headers): int
        public static function statusLine(array $headers): string
        public static function get(string $url, ?string $saveTo = null, int $timeout = 60): string   // 失敗は RuntimeException
        public static function releases(int $timeout = 60): array
        public static function notesUrl(string $tag): string

    final class EvoUpdateCheck
        public const SETTING = 'ONLINE_UPDATE'
        public function __construct(?string $dir = null)            // 省くと MODX_BASE_PATH . 'temp/'
        public static function mode(): string                       // off・check・invalid
        public function due(int $now): bool                         // mode が check で、間隔が過ぎている
        public function run(int $now, bool $force = false, ?callable $fetch = null): array
                                                                    // ['state' => checked|fresh|busy|failed|off|invalid, 'error' => string]
        public function notice(string $current): array              // ['same' => ?string, 'other' => ?string]（タグ）

設定: `ONLINE_UPDATE`（`.env` か `extra.config.php`）。a=310: POST・CSRF・`settings` の権限。CLI: `php evo.php update:check`。

段階 2 で作るもの: `EvoUpgradeFiles`・`EvoUpgradeBackupZip`・`EvoSystemUpgrade`・`EvoUpgradeStop`（メソッドは「Concrete Steps」の 2-2・2-3）。段階 5・3・4 は、これらを呼ぶ側として作る。
