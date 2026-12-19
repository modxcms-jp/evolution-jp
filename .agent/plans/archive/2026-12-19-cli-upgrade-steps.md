# ExecPlan: CLI の migrate でも、アップデーターの残りの手順まで行う

## Purpose / Big Picture

古い版（1.3 系など）のサイトでファイルを差し替えたあと、`php evo.php migrate` を流すと、マイグレーションだけが適用されてアップデート待ち（公開側の 503）が解ける。アップデーター（`install/`）だけが行う残りの手順（`create_tables.sql`・イベント名の同期・utf8mb4 への変換・`config.inc.php` の書き直し・同梱の要素の入れ直し・`settings_version` の更新・後片付け）は行われず、足りない表（`manager_login_log` など）が残ったまま動き続ける（#2277）。

この計画では、アップデーターの手順を画面とセッションから切り離したクラス（`EvoSetup`）に移し、Web のアップデーターと CLI の `migrate` が同じ処理を呼ぶようにする。終わったとき、1.3.0J のサイトをファイルの差し替えと `php evo.php migrate` だけで上げても、Web のアップデーターで上げたときと同じ DB になる（表・イベント名・同梱の要素の版・`settings_version`・マイグレーションの記録）。

## Progress

- [x] (2026-12-17) 調査と計画（アップデーターの手順と Web への依存の棚卸し、CLI の `migrate` の止める条件、#485・#668・#586 との重なり）
- [x] (2026-12-17) 本人の決定を反映（`migrate` を広げる、utf8mb4 は対象があれば選ばせる、1.3.x には入れない、暫定の M0 を保険として用意）
- [x] (2026-12-17) M1: アップデーターの手順を `EvoSetup` に移した（e767dd9ab）。新規インストールと 1.3.0J からの Web のアップデートで main と同じ結果（差は要素の本体を読めないときの PHP の警告の位置だけ。Surprises）
- [x] (2026-12-17) M2: 判定にバージョンの違いを足し（0d6bf4825）、CLI の `migrate` が `EvoSetup::upgrade()` でアップデーターと同じ手順を行う（1905d0063）。時差の既定を黙って当てない直し（8cfba002f）。1.3.0J から CLI で上げた結果が Web と同じ
- [x] (2026-12-17) M3: ドキュメント（823c768f5・02911e9a3）。M1〜M3 を 1 本の PR にした
- M0 は作らない（M1〜M3 が今日中に入るため不要になった。2026-12-17）

## Surprises & Discoveries

- 2026-12-17: アップデーターの実行の段（`install/instprocessor.php`）は、アップグレードのとき次の順に処理する。InnoDB でない本体の表の確かめ（残っていれば何も変えずに中断）→ 時差の直し方の適用（オプション画面で選んだもの）→ マイグレーション（`EvoMigrator::run(false)`。記録しない）→ `create_tables.sql` → `system_eventnames.sql` → utf8mb4 への変換（既定は行う）→ ここまでに SQL の失敗があれば中断 → `config.inc.php` の書き直し → 同梱の要素の入れ直し → 全文書の非公開の印の計算し直し → エラーが無ければ、メールの文面の設定の補い・`settings_version` の更新・マイグレーションの記録（`recordApplied()`）→ エラーが無ければ `.htaccess` の確かめ（`EvoHtaccess::ensure()`）→ キャッシュの後片付け（`*.idx.php` の削除・`clearCache(['reflectDueSchedules' => true])`・`active_users` を空に・`installProc.inc.php` と `assets/cache/` の削除）。`migrations.md` の「アップデーターで上げるときの順序」は 7 段で、`config.inc.php` の書き直しより後の手順（非公開の印・メールの文面・`.htaccess`・後片付け）を書いていない。
- 2026-12-17: 入れる要素の見立て（`install/setup.info.php` の `EvoElementInstaller::plan()`）は、マイグレーションより前の DB で作る。版の列が空の古い行は説明文の先頭から版を読むため（`migrations.md` の「同梱の要素の manifest.json」）。共通の処理でも、見立てはマイグレーションの前に作る。
- 2026-12-17: Web への依存は次のとおり。DB の接続値と文字セット・照合順序はセッション（モードの段の `isUpGradeable()` が `config.inc.php` と `site_content.content` の照合順序から入れる）。utf8mb4 への変換・時差の直し方・入れる要素はオプション画面の選択（セッション）。結果は `echo` で HTML に出し、言語は `lang()`。ログは `log_install_event()`（`temp/logs/install/`。パスをセッションに覚える）。`convert2utf8mb4()`（`install/functions.php`）と `convert2utf8mb4::convertTablesWithPrefix()`（`install/convert2utf8mb4.php`）は、処理の中で直接 `echo` する。`.htaccess` の確かめは `MODX_BASE_URL`（サイトの設置場所）と `SERVER_SOFTWARE`（IIS の判定）を使う。
- 2026-12-17: 要素の入れ直し（`EvoElementInstaller`）・マイグレーション（`EvoMigrator`）・時差（`EvoOffsetTimezone`）・`.htaccess`（`EvoHtaccess`）・設定ファイルの読み込み（`EvoConfigFile`）は、すでに画面とセッションに依存しないクラスになっている。切り離しが要るのは、`instprocessor.php` の並べ方と、`install/functions.php` の `getCurrentCollation()`・`convertDatabaseDefault()`・`convert2utf8mb4()`・`configTemplateEnvNames()`・`buildConfigFile()`、`instprocessor.php` の `seed_mail_text_settings()`。
- 2026-12-17: CLI では `MODX_BASE_URL` が `/` に決め打ちされる（`manager/includes/cli/bootstrap.php` の 53〜55 行目）。システム設定の「サイトのURL」（`fixed_site_url`）もパスを持たない（`assets/docs/site-url.md`）。サブディレクトリに置いたサイトでは、CLI から `.htaccess` を置くと `RewriteBase` を誤る。`SERVER_SOFTWARE` も無いので IIS を見分けられない。システム設定の保存（`save_settings.processor.php` の 128〜139 行目）は、フレンドリー URL がオンなら、リクエストの設置場所で `EvoHtaccess::ensure()` を呼ぶ。
- 2026-12-17: `config.inc.php` は書いたあと 0404 にされる（`instprocessor.php` の 295 行目）。Web では、確認の段（`install/actions/summary.php` の 170 行目）が先に 0666 に戻してから書けるかを見ている。CLI で書き直すには、書く処理の側で 0666 に戻す必要がある。
- 2026-12-17: `create_tables.sql` は `system_cache` を毎回 `DROP` してから作り直す（542 行目）。ほかは `CREATE TABLE IF NOT EXISTS`。置き換えの語は `{PREFIX}` と `{TABLE_OPTION}` だけで、管理者の値などは使わない（`system_eventnames.sql` も `{PREFIX}` だけ）。
- 2026-12-17: 時差を決められないサイトでは、移し替えのマイグレーションが「`php evo.php migrate` をもう一度流す」直し方を含む文で止まる（`EvoOffsetTimezone::failureMessage()`）。CLI はこの文をそのまま出せばよい。
- 2026-12-17: release-1.3.0J から release-1.3.2J までに、`create_tables.sql` の変更は無く、eForm と TopicPath の雛形の版が上がった。1.3.x の CLI の `migrate` でも、要素の入れ直しと `settings_version` の更新が抜ける（表が足りなくなる問題は main だけ）。
- 2026-12-17（M2 の検証）: 自己レビューと検証の担当が、CLI の `migrate` が時差を決められないサイトで、直し方の既定（`EvoOffsetTimezone::choices()` の先頭）を黙って当てる経路を見つけた。計画の時点の `upgrade()` は、Web と同じく `chosen()` で既定に読み替えていたため。検証環境の php.ini が Asia/Tokyo なので、ふだんの検証では通らない経路だった。直し方は Decision Log（8cfba002f）。
- 2026-12-17（M1 の検証）: 要素の本体を読めないとき（manifest.json の `file` が無いなど）の PHP の警告が、main では結果の画面の該当の行の近くに出ていたが、出来事をまとめてから出す形にしたので画面の先頭にまとまる。M1 で main と違った点はこれだけで、文言と件数は同じなので許容した。
- 2026-12-17（M2 の検証）: `temp/` が書けないとき、CLI は `define-path.php` の `die()` で止まり、終了コードが 0 になる（`die` に文字列を渡すと終了コードは 0）。この計画の前からの動きで、`migrate` に限らずすべてのコマンドに当たるので、別の Issue にする。
- 2026-12-17: 夜間の CI の古い版からのアップグレード（`.github/validation/ci-upgrade.sh`）は、検証の道具の `migrate`（CLI のガードを通さず `EvoMigrator::run()` を直接呼ぶ）と `create-tables` を使い、CLI の `migrate` を通らない。この計画で変わらない。

## Decision Log

- 2026-12-17 / 本人: 案 B（CLI でもアップデーターの残りの手順を行う）で直す。`create_tables.sql`・イベント名の同期・同梱の要素の入れ直し・`settings_version` の更新を、Web のアップデーターと CLI で同じ処理として呼べるようにする。#485・#668 の共通化と重なる部分は、この Issue で先に作る（Issue のコメント）。
- 2026-12-17 / 本人（Issue の 2 つ目のコメント、コーディネーター経由の意向）: (1) 共通化の前の暫定の対応として、CLI の `migrate` は DB の `settings_version` が本体のバージョンと違えば、アップデーターで上げるよう案内して何も流さずに止める。アップデート待ちの判定にもバージョンの違いを足し、すでに CLI で上げたサイトもアップデーターへ送る。共通化が入ったら CLI で止める部分は外す。(2) CLI のコマンドは `migrate` を広げる（別のコマンドは足さない）。(3) utf8mb4 への変換は、対象の表があるサイトでは `--convert-utf8mb4` か `--skip-utf8mb4` を付けないと止める。対象が無ければ何も付けずに進む。(4) release/1.3.x には入れない（main だけ）。(5) なるべく早く、できれば今日中に、CLI でもブラウザのアップデートと同じ結果にしたい。暫定の対応は、M1・M2 が今日中に入るなら無駄になるので、遅れるときだけ出す保険にし、先に M1 → M2 を進める。
- 2026-12-17 / planner（内部の判断）: 暫定の対応は M0 として計画に残すが、着手は M1〜M3 の PR が今日中にマージできないと分かったときだけにする。M0 と M2 は同じ `migrate.php` を書き換え、M2 は M0 の「止める」部分を外すことになるため。
- 2026-12-17 / planner（内部の判断）: アップデート待ちの判定へのバージョンの違いの追加は、M0 を出すかどうかによらず M2 で入れ、そのあとも残す。理由: すでに CLI で上げたサイト（modx.jp の staging など）を、管理画面からアップデーターへ送れる（本人の (1) の目的）。M2 の `migrate` は「アップデート待ち」のとき（未適用がある、またはバージョンが違う）に `EvoSetup::upgrade()` を行うので、こうしたサイトは CLI でも直せる。バージョンの違いは「このコードのバージョンでアップデーターの手順が済んでいない」印になる（`settings_version` を上げるのはアップデーターと設定の保存だけで、設定の保存はアップデート待ちのあいだ管理画面がアップデーターへ送るので届かない）。この結果、マイグレーションが無いリリースでも、バージョンが上がればアップデーターを通すまで公開側は 503 になる（今はマイグレーションのあるリリースだけ）。本人の (1) が求めた動きなので、そのまま受け入れ、`migrations.md` の「アップデート待ちの判定」に書く。
- 2026-12-17 / planner（内部の判断）: バージョンの違いの比べ方。DB の `settings_version` と本体の `getVersionData('version')` を、どちらも `EvoVersionRequirement::withoutJ()` を通した文字列で比べ、違えば待ちありにする（大小は比べない。保守ブランチとの行き来でも、違えばアップデーターを通す）。`settings_version` が `'0'` か空（新規インストールのあと設定を保存していない、または行が無い）は、違いとして扱わない（新規インストールのサイトを閉じ込めない。行の無い古いサイトは、未適用のマイグレーションで送られる）。比べる処理は DB を見ない静的メソッド（例: `EvoMigrator::settingsVersionDiffers(string $settingsVersion, string $codeVersion): bool`）にして単体テストを書く。開発中の main は本体が `1.4.0` で、アップデーターのあとの DB も `1.4.0` なので止まらない。1.3 系の DB は `1.3.0J` などなので待ちありになる。
- 2026-12-17 / planner（内部の判断）: 判定の正本は `EvoMigrator` の 1 か所に置く。新しいメソッド（例: `updatePending(): bool` = 未適用がある、またはバージョンが違う。例外を投げず、読めなければ待ちあり）を足し、`update_guard.php` の `evo_has_pending_migrations()`、`ManagerAPI::isUpdatePending()`、`health:check` の表示、CLI の `migrate` がこれを使う。`hasPending()` は未適用のマイグレーションだけの判定として残す。公開側のリクエストごとの負担は、未適用が無いときだけ `system_settings` の 1 行を主キーで読む SELECT が 1 回増える（未適用があればそこで決まるので読まない）。設定はこの時点でまだ読まれていない（`index.php` の 168〜171 行目。`getSettings()` は `executeParser()` の中）ので、`evo()->config()` は使えない。読むファイルは、本体のバージョン（`manager/includes/version.inc.php`）と `EvoVersionRequirement`（`manager/includes/version_requirement.class.inc.php`）の 2 つが増えうる。公開側でこの時点までに読まれているかを `get_included_files()` で確かめ、増えるなら「判定の正しさに要る小さなファイル」と PR に書く（J を外す所を 1 か所に保つため、ガードの中で正規表現を書き写さない）。
- 2026-12-17 / planner（内部の判断）: M1〜M3 は 1 本の PR にまとめ、コミットを段ごとに分ける（`Closes #2277`）。理由: 今日中に入れたい意向に対し、2 本に積むとレビュー待ちが 2 回になり、base の付け替えも要る。M1 だけでは利用者に見える価値が無い。安全さは、M1 のコミットの時点で main との比べ（M1 の 7）を通してから M2 に進むことで保つ（PR の本文に、M1 のコミットは動きを変えないことと、その確かめの結果を書く）。
- 2026-12-17 / 本人の決定 (2)（元は planner の案）: 新しいコマンドは足さず、`php evo.php migrate` が、未適用のマイグレーションがあるときにアップデーターと同じ手順をすべて行う。理由: 「アップデートが済んでいないか」の判定は未適用のマイグレーションがあるかの 1 つだけで（`update_guard.php`）、`migrate` がマイグレーションだけを流すと、どんな場合でも残りの手順を飛ばしたまま判定が解ける。マイグレーションだけを流す `migrate` を残すと、止める条件（版の違いなど）が要るが、`settings_version` はシステム設定の保存でも上がるので確かな印にならない。決まりの「版の条件を書かない」（`migrations.md`）にも合う。時差のマイグレーションの文（`failureMessage()`）や検証の手引きが `migrate` の名前で案内している点も、名前を変えない理由になる。代替案の「`upgrade` を足し、`migrate` は案内して止める」は、名前が増えるだけで処理は同じになる。
- 2026-12-17 / planner（内部の判断）: アップデート待ちでなければ（未適用が無く、バージョンも同じ）、今までどおり `Nothing to migrate.` だけを出し、残りの手順も行わない。Web でも、待ちでないサイトはアップデーターへ送られないので、同じ条件になる。この Issue の前に CLI で上げてしまったサイト（modx.jp の staging など）は、バージョンが違うので待ちありになり、Web のアップデーターでも `migrate` でも直せる。直すための専用の選択肢は足さない。
- 2026-12-17 / planner（内部の判断）: 共通の処理は、新しいクラス `EvoSetup`（`manager/includes/setup.class.inc.php`）に置く。名前は、新規インストールとアップグレードの両方の手順を持つため「setup」にする（#485 が新規インストールの並べ方 `install()` を足す先）。`EvoSetup` は、手順ごとのメソッド（新規インストールと共有）と、アップグレードの並べ方 `upgrade()` を持つ。Web のアップグレードは `upgrade()` を呼び、CLI も同じ `upgrade()` を呼ぶ。手順の順序を書くのは `upgrade()` の 1 か所だけにする。
- 2026-12-17 / planner（内部の判断）: Web の新規インストールの経路も、共有する手順（`create_tables.sql`・イベント名・`config.inc.php`・要素・非公開の印・メールの文面・`.htaccess`・後片付け）は `EvoSetup` のメソッドを呼ぶ形にする。同じ手順を 2 か所に書かないため。新規インストールだけの処理（DB の既定の文字セット・`default_settings*.sql`・`site_id`・`fixed_site_url`・サンプル・失敗したときの表の片付け・`markAllApplied()`）と、その並べ方は `instprocessor.php` に残す。`install()` の並べ方を `EvoSetup` へ移すのは #485 の範囲にする（この Issue の目的に要らず、差分を大きくするため）。
- 2026-12-17 / planner（内部の判断）: 手順のメソッドは画面に何も出さず、出来事の配列（`['step' => 手順の名前, 'status' => 'ok'|'failed'|'skipped'|'warning', 'data' => [...]]`）を返す。`upgrade()` は出来事を順に集めて `['aborted' => bool, 'errors' => int, 'events' => [...]]` を返す。文言は呼ぶ側が決める。Web は今の言語キーと HTML で出し、CLI は英語の 1 行で出す（既存のコマンドは表示が英語）。代替案の「出す係のオブジェクトを渡す」は、受け口の型が 1 つ増えるだけで、配列で足りる。
- 2026-12-17 / planner（内部の判断）: ログは、呼ぶ側が渡す関数（`callable(string $message, array $context)`）に書く。Web は今の `log_install_event()`（インストールのログ）を渡し、CLI はシステムログ（`evo()->logEvent()`、出どころ `Upgrade`）に書く関数を渡す。CLI のコマンドのログはシステムログにある（マイグレーションの失敗もそこに残る）ため。インストールのログの書き方（パスをセッションに覚える）を共通に移すのは、得るものが少ない。
- 2026-12-17 / planner（内部の判断）: CLI でも `config.inc.php` を書き直す（Web と同じ値の作り方: `EvoConfigFile::load()` の値に、ファイルに書かれた値 `EvoConfigFile::defaults()` を重ね、文字セットは照合順序から決めた値）。古い形式の設定ファイルを今の形にするのと、`$lastInstallTime` の更新はアップデーターの役で（#2130 の本人の答え 4）、CLI だけ残すと結果が違う。書く前に 0666 に戻し、書いたあと 0404 にする処理を `EvoSetup` の書く手順に置く。書けないときは Web と同じくエラーに数え、マイグレーションを記録しない。CLI では設定ファイルの中身（DB のパスワードを含む）を出さない。
- 2026-12-17 / planner（内部の判断）: `install/functions.php` の `configTemplateEnvNames()`・`buildConfigFile()` は設定ファイルの書き方なので、`EvoConfigFile` の静的メソッド（`templateEnvNames()`・`build()`）へ移す。`getCurrentCollation()` は `EvoSetup::currentCollation()` へ移す。呼び出し元（`isUpGradeable()` など）を書き換え、元の関数は残さない（インストーラーの中だけの関数で、外から呼ばれる前提が無い）。
- 2026-12-17 / planner（内部の判断）: CLI では `.htaccess` を書き換えない。サイトの設置場所（`MODX_BASE_URL`）を CLI で知る手段が無く、サブディレクトリのサイトで `RewriteBase` を誤るため。`.htaccess` が無い・書き換えの規則が無いときは、警告を 1 行出す（「管理画面でフレンドリー URL をオンにしてシステム設定を保存するか、アップデーターを通す」）。終了コードは 0 のまま（Web でも置けないときは警告だけで、処理は成功）。見分けには、`EvoHtaccess::ensure()` と同じ判定（`RewriteEngine` の有無）を使うメソッドを `EvoHtaccess` に足す。
- 2026-12-17 / planner（内部の判断）: CLI の `migrate` は、未適用があるのに `install/` の要るファイル（`sql/create_tables.sql`・`sql/system_eventnames.sql`・`sqlParser.class.php`・`convert2utf8mb4.php`・`tpl/config.inc.tpl`）が無ければ、何も変えずに止まる（終了コード 1。配布物の `install/` を置いてからやり直す案内）。表の定義が `install/sql/` にあるため。表の定義などを `manager/` へ移すのは、Web と CLI のインストールの置き場所を決める #485 に回す（`assets/docs/core-issues.md` に記録した）。
- 2026-12-17 / planner（内部の判断）: baseline を通していない DB（`requiresInstaller()`）では、今までどおり CLI は止まる。1.2 系以前の DB は InnoDB への変換が要ることが多く、`system_cache` の無い DB（1.0.20J より前）では後片付けが止まり、確かめた範囲も 1.3.0J からだけになるため。外すかは #668（1.2 系からの更新はやらないと決めている）とあわせて後で決める。`requiresInstaller()` の説明の理由は書き直す。
- 2026-12-17 / planner（内部の判断）: InnoDB でない本体の表の確かめは `upgrade()` の最初に置き（Web と CLI で 1 か所）、CLI は中断の出来事を受けて今と同じ文（`These core tables are not InnoDB: ...`）を出す。CLI の `migrate.php` にある同じ確かめは消す。
- 2026-12-17 / planner（内部の判断）: CLI は、マイグレーションを流して記録しない（`run(false)`）。あとの手順がすべて済んでから `recordApplied()` でまとめて記録する（Web と同じ）。途中で失敗したら何も記録されず、公開側は止まったままで、もう一度 `migrate` を流すと最初からやり直す（マイグレーションは冪等に書く決まり）。今の CLI の「1 本ずつ記録し、続きから流す」動きは変わる。
- 2026-12-17 / planner（内部の判断）: 入れ直す要素は、Web のオプション画面の既定と同じにする（見立てが `new`・`update` のもの。利用者が無効にしたプラグイン `user_disabled` は入れない）。既定の判定を `EvoSetup::selectedByDefault()` に置き、オプション画面のチェックの既定もこれを使う。CLI に要素を選ぶ選択肢は足さない（必要になったら足す）。
- 2026-12-17 / planner（内部の判断）: 時差の直し方を選ぶ選択肢は CLI に足さない。決められないサイトでは、直し方の SQL を含む文（`EvoOffsetTimezone::failureMessage()`）で止まり、それに従ってから `migrate` を流し直せる（Surprises）。
- 2026-12-17 / 本人（選択肢で確認）: アップデート待ちの判定に足したバージョンの違いは、ずっと残す。毎リリース、アップデーターか `migrate` を通すまで公開側は 503 になる。
- 2026-12-17 / 実装（計画から外れた点）: 本体のバージョンは `EvoMigrator::codeVersion()` が `manager/includes/version.inc.php` から読む。`getVersionData()` は `config('newversiontext')` を読むので、設定を読む前に動くガードで使うと設定の読み込みを起こすため。`EvoSetup::updateSettingsVersion()` も同じ `codeVersion()` を使い、書く値と比べる値を 1 か所にした。
- 2026-12-17 / 実装（計画から外れた点）: `EvoSetup` のログの関数に第 3 引数（種別）を足した。CLI がシステムログの種別（失敗は 3、ほかは 1）を決めるため。Web の `log_install_event()` は受け取って使わない。
- 2026-12-17 / 実装（計画から外れた点）: `EvoSetup::configWritable()` は、0666 にして書けるかを確かめたあと、元の権限に戻す。事前の確かめだけで設定ファイルを書ける状態に残さないため（書くときは `writeConfig()` が改めて 0666 にする）。
- 2026-12-17 / 実装（計画から外れた点）: セッションの `config_defaults` をやめ、実行の段で設定ファイルから値を作る（`EvoSetup::upgradeConfigValues()`）。Web と CLI で同じ作り方にするため。
- 2026-12-17 / 実装（計画から外れた点）: `upgrade()` の戻り値に `finished`（最後の手順まで進んだか）を足した。中断・途中で終えた・最後まで進んだ（エラーあり）を呼ぶ側が見分けるため。記録するものが無いとき `Recorded 0 migrations` は出さない（バージョンの違いだけで動いたときに紛らわしいため）。
- 2026-12-17 / 実装（計画から外れた点）: `upgrade()` は、`offset_timezone_choice` が渡されたときだけ時差の直し方を当てる（Web はオプション画面の選択を渡す）。CLI の `migrate` は、移し替えのマイグレーション（`EvoOffsetTimezone::MIGRATION_ID`）が未適用で `pendingChoice()` があるとき、事前の確かめで `failureMessage()` の文を出して止める。理由: 何も変えずに止められる（マイグレーションを流す前）。`upgrade()` を呼ぶほかの呼び出し元（#668 の `system:upgrade` など）でも、既定が黙って当たらない。
- 2026-12-17 / 実装（計画から外れた点）: InnoDB でない本体の表の確かめは `EvoSetup::nonInnodbTables()` に置き、`upgrade()` の最初と CLI の事前の確かめの両方が呼ぶ。CLI の事前の確かめの順は、`install/` のファイル → InnoDB → 時差 → utf8mb4 → `config.inc.php` を書けるか。
- 2026-12-17 / 本人の決定 (3)（元は planner の案）: utf8mb4 への変換は、変換の対象の表があるときは選択肢（`--convert-utf8mb4` か `--skip-utf8mb4`）が無ければ、何も変えずに止まる（対象の表の一覧と選択肢を出す）。対象の表が無いときは、Web の既定（変換する）と同じに行う（DB の既定の文字セットをそろえる処理を含む）。Web は画面で選ばせている（既定は「変換する」）。変換は時間がかかり、text 系の列の型が広がって戻せない（`migrations.md` の「既知の差」）ので、CLI で黙って行わない。
- 2026-12-17 / planner（内部の判断）: CLI を Web サーバーと別のユーザーで動かしたときの持ち主のずれは、確かめて止める仕組みを足さず、CLI の README の既存の書き方（「ウェブサーバーと同じユーザーで実行してください」）を `migrate` にも書く。#668 の計画にある持ち主の確かめ（`posix_geteuid()`）は、ファイルを差し替える `system:upgrade` の範囲に残す。
- 2026-12-17 / planner（取り消し）: 「PR を 2 本に分ける」案は、上の「M1〜M3 は 1 本の PR」の判断に置き換えた。
- 2026-12-17 / planner（内部の判断）: DocumentParser の `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には影響しない。公開側で変わるのは、`executeParser()` より前のアップデート待ちの判定（`update_guard.php`）にバージョンの違いが加わることだけ。キャッシュは、Web と同じ後片付け（`clearCache(['reflectDueSchedules' => true])` ほか）を CLI でも行う。

## Outcomes & Retrospective

- 2026-12-17: M1〜M3 を 1 本の PR にした。1.3.0J のサイトをファイルの差し替えと `php evo.php migrate` だけで上げても、Web のアップデーターで上げたときと同じ DB になる（`manager_login_log`・`settings_version`・同梱の要素の版・イベント名・マイグレーションの記録）。すでに CLI で上げたサイトは、バージョンの違いでアップデート待ちになり、アップデーターか `migrate` で直る。暫定の M0 は作らなかった。
- 残ったもの: `EvoSetup::upgrade()` を通る自動の検証（夜間の CI の古い版からのアップグレードは、道具の `migrate` と `create-tables` で、`upgrade()` を通らない）は別の Issue にする。`temp/` が書けないときに CLI の終了コードが 0 になる件も別の Issue にする（Surprises）。
- 教訓: 検証環境の設定（php.ini の時間帯）でふだん通らない経路（時差の既定）は、計画の段階で「どの値の組み合わせで通るか」を表にしておくと、レビューより前に気づける。

## Context and Orientation

用語:

- **アップデーター**: `install/` のインストーラーを、既存のサイトに対して動かすこと。設定の権限のある管理者がログインして `/install/?action=mode` から進める。画面は モード → オプション → 確認（summary）→ 実行（install）の順で、選んだ値はセッション（`$_SESSION`）に持つ。実行の段の処理は `install/actions/install.php` が `install/instprocessor.php` を読み込んで行う。
- **マイグレーション**: DB を 1 段階新しい形にする PHP ファイル（`manager/includes/migrations/`）。ランナー `EvoMigrator`（`manager/includes/migrator.class.inc.php`）が未適用のものを名前順に流し、記録の表 `{prefix}migrations` に残す。
- **アップデート待ち**: 未適用のマイグレーションがある状態（`EvoMigrator::hasPending()`）。公開側は 503（`manager/includes/update_guard.php`）、管理画面はアップデーターへ送る。
- **baseline**: ランナーを入れる前の DB を今の形にそろえる最初のマイグレーション（`00000000_baseline`）。1.3.0J 以降のサイトは記録済み。
- **同梱の要素**: `assets/<種類>/<名前>/manifest.json` から DB に入るスニペット・プラグインなど。`EvoElementInstaller`（`manager/includes/element_installer.class.inc.php`）が見立て（`plan()`: `new`・`update`・`same`・`user_disabled`）と登録（`install()`）を行う。
- **`settings_version`**: システム設定の 1 行。「システム設定を保存した版、またはアップデーターで上げた版」。アップデートの判定には使わず、新規インストールのあと設定画面へ案内するかの判定にだけ使う（`migrations.md` の「アップデート待ちの判定」）。

今の CLI の `migrate`（`manager/includes/cli/commands/migrate.php`）:

1. `requiresInstaller()`（baseline のファイルがあり、記録が無い）なら、アップデーターで上げる案内を出して終了コード 1。
2. InnoDB でない本体の表があれば、表名と案内を出して終了コード 1（`EvoMigrator::nonInnodbCoreTables()`）。
3. `run()`（1 本ずつ記録）で流し、`Applied <ID>` を出す。適用か失敗があれば `clearCache(['reflectDueSchedules' => true])`。失敗は標準エラーと終了コード 1。未適用が無ければ `Nothing to migrate.`。

1.3 系の DB は baseline が記録済みで、InnoDB に変換すれば 1・2 を通るので、3 だけが行われる。これが #2277 の原因。

関係する Issue:

- #485（CLI インストーラー、開いている。ExecPlan なし）: `php evo.php install` と、インストールの処理を画面とセッションから切り離す共通化。この計画は、そのうちアップグレードと共有する手順を先に作る。新規インストールの並べ方の移動・CLI の `install` コマンド・インストール状態の判定は #485 に残る。
- #668（`system:upgrade`、開いている。ExecPlan `.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`）: リリースの取得・バックアップ・ファイルの差し替えを CLI で行う。今の計画は最後にブラウザのアップデーターを案内するが、2026-10-18 の本人の決定で「DB の更新まで CLI で終える」に改める予定。この計画のあとは、差し替えのあとに `migrate` と同じ `EvoSetup::upgrade()` を呼べばよい（#668 の着手時に計画を直す）。
- #586（要素の正本をファイルへ、開いている）: 要素の本体がファイルの正本になれば、要素の入れ直しの手順は要らなくなる。`EvoSetup` では要素の手順を 1 つのメソッドに閉じ込めておき、そのとき外す。表とイベント名の手順は残る。
- #2075（閉じた）: `EvoElementInstaller` と manifest.json。この計画はそのまま使う。
- #1750（閉じた）: ログイン履歴の表 `manager_login_log`。#2277 の再現で表が無かったもの。

主なファイル:

- `install/instprocessor.php`（実行の段。592 行）、`install/setup.info.php`（要素の見立て）、`install/actions/options.php`（オプション画面。要素のチェックの既定は `is_check()` と `user_disabled`）、`install/actions/summary.php`（確認の段。160〜183 行目で `config.inc.php` を 0666 にして書けるか見る）、`install/functions.php`（`isUpGradeable()`・`getCurrentCollation()`・`convertDatabaseDefault()`・`prepareDatabaseDefaultForInstall()`・`convert2utf8mb4()`・`configTemplateEnvNames()`・`buildConfigFile()`・`log_install_event()`）、`install/sqlParser.class.php`（`intoDB()`）、`install/convert2utf8mb4.php`、`install/sql/`、`install/tpl/config.inc.tpl`
- `manager/includes/migrator.class.inc.php`、`manager/includes/element_installer.class.inc.php`、`manager/includes/offset_timezone.class.inc.php`、`manager/includes/htaccess.class.inc.php`、`manager/includes/config_file.class.inc.php`、`manager/includes/filesystem.class.inc.php`
- `manager/includes/cli/commands/migrate.php`、`manager/includes/cli/bootstrap.php`、`manager/includes/cli/cli-helpers.php`（`cli_out()`・`cli_err()`・`cli_usage()`）、`manager/includes/cli/README.md`
- `assets/docs/migrations.md`、`assets/docs/login-history.md`、`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md`

## Plan of Work

M1 では、`instprocessor.php` の手順を `EvoSetup` へ移す。手順のメソッドは、今の処理を画面とセッションから切り離して写す（中身は変えない）。`upgrade()` は、Surprises の 1 つ目の順序をそのまま並べる。Web のアップグレードは、セッションの選択から `upgrade()` の引数を作って呼び、返った出来事を今の言語キーと HTML で出す。新規インストールは、今の並べ方のまま、共有する手順のところで `EvoSetup` のメソッドを呼ぶ。動きは変えないので、main と比べて同じ結果になることを確かめてから M2 に進む。

M2 では、まずアップデート待ちの判定にバージョンの違いを足す（`EvoMigrator` に判定の正本を置き、公開側・管理画面・`health:check` がそれを使う）。続けて、CLI の `migrate` を `EvoSetup::upgrade()` を呼ぶ形に書き換える。アップデート待ちでなければ今までどおり終える。流す前に、何も変えずに止める条件（baseline・`install/` のファイル・utf8mb4 の選択・設定ファイルを書けるか）を確かめる。出来事を英語の 1 行ずつで出し、中断かエラーがあれば終了コード 1 にする。1.3.0J のサイトを Web と CLI で上げ、結果を突き合わせる。

M3 では、ドキュメントの「CLI はアップデーターの残りの手順を行わない」という記述をすべて改め、検証の手引きを直し、M1〜M3 を 1 本の PR にする。

M0 は保険で（M1〜M3 が今日中に入るので作らなかった。2026-12-17）、M1〜M3 の PR が今日中にマージできないと分かったときだけ、main から別のブランチで作る。CLI の `migrate` をバージョンの違いで止め、判定にバージョンの違いを足す（M2 の判定の部分と同じ変更）。M0 を出したあとに M2 を入れるときは、M2 で `migrate.php` の止める部分を外し、判定の部分は M0 のものをそのまま使う。

PR がマージされ #2277 が閉じたら、「ExecPlan の実装と検証が完了した」ことを告げ、ユーザーの確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」に従って片付ける。

## Concrete Steps

作業ディレクトリは `/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/issue-2277`（ブランチ `fix/2277-cli-upgrade-steps`）。検証環境の立ち上げと名前の付け方は `adaptive-validation-runner` スキル（`references/environment.md`）に従い、下では `<名前>`（`EVO_VALIDATE_NAME`）、`<uf>`（`upgrade-fixtures.md` の道具の呼び方）、`<work>`（リポジトリの外の作業用ディレクトリ）と書く。CLI はアプリのコンテナで `docker exec -w /var/www/html <名前>-app php evo.php ...` として動かす。

### M1: アップデーターの手順を EvoSetup に移す

1. main の結果を控える（比べる元）。
   - 新規インストール: main（`origin/main`）の作業ツリーで検証環境を立ち上げ、`setup-site.js --sample --editor` で入れる。`<uf> snapshot <work>/fresh-main.tsv`。次の問い合わせの結果を `<work>/fresh-main-q.txt` に控える（同じ問い合わせを以下 Q と呼ぶ）。

         docker exec <名前>-db mariadb -uuser -ppassword evodb -e "
           SELECT setting_name, setting_value FROM modx_system_settings WHERE setting_name NOT IN ('site_id','fixed_site_url') ORDER BY setting_name;
           SELECT 'snippet', name, version, 0 FROM modx_site_snippets UNION ALL SELECT 'plugin', name, version, disabled FROM modx_site_plugins UNION ALL SELECT 'module', name, version, disabled FROM modx_site_modules UNION ALL SELECT 'chunk', name, version, 0 FROM modx_site_htmlsnippets ORDER BY 1, 2, 4;
           SELECT COUNT(*), MAX(id) FROM modx_system_eventnames;          （要素の version の列は上げたあとにだけある。上げる前の DB では要素の行を外す）
           SELECT COUNT(*) FROM modx_migrations;
           SELECT COUNT(*) FROM modx_site_content WHERE privateweb=1 OR privatemgr=1;"

   - 1.3.0J からのアップデート: `upgrade-fixtures.md` の「古い版のコードから上げる」のとおり、`release-1.3.0J` の作業ツリーで環境を作り `setup-site.js --sample --editor` で入れる。イベント名の同期を確かめるため、1 行消しておく（`DELETE FROM modx_system_eventnames WHERE name='OnManagerLoginFormPrerender'`。名前は `install/sql/system_eventnames.sql` にあるものなら何でもよい）。`docker exec <名前>-db mariadb-dump -uuser -ppassword evodb > <work>/before-1.3.0J.sql`、`manager/includes/config.inc.php` と `.htaccess` を `<work>/` に控える。`<uf> overlay origin/main` のあと、Playwright でアップデーターを既定の選択のまま最後まで進める（スクリプトは `<work>/run-updater.js` に置く。管理者でログイン → `/install/?action=mode` → 「次へ」を押していく）。結果の画面の本文（`#content` などの textContent）を `<work>/web-main.txt`、`<uf> snapshot <work>/web-main.tsv`、Q を `<work>/web-main-q.txt`、インストールのログ（`temp/logs/install/`）の今回の分から時刻を除いた行を `<work>/web-main-log.txt` に控える。

2. `manager/includes/config_file.class.inc.php` に `templateEnvNames(string $templatePath): array` と `build(string $template, array $values): string` を足す（中身は `install/functions.php` の `configTemplateEnvNames()`・`buildConfigFile()` を写す。前者は `MODX_SETUP_PATH` ではなく引数のパスを読む）。`install/functions.php` の 2 つの関数を消し、呼び出し元（`isUpGradeable()`、`instprocessor.php`）を書き換える。`tests/Unit/ConfigFileTest.php` に、2 つのメソッドのテスト（env() の名前の抜き出し、引用符・`\`・`$` を含む値が読み戻しで変わらないこと）を足す。

       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install     （vendor/ が無いときだけ）
       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit --filter ConfigFileTest
       期待: OK（テストの数が増えている）

   実行のしかたの正本は `assets/docs/testing.md` の「実行」。

3. `manager/includes/setup.class.inc.php` を作る（`final class EvoSetup`。形は「Interfaces and Dependencies」）。手順のメソッドの中身は、次の今の処理を写す。
   - `currentCollation()`: `install/functions.php` の `getCurrentCollation()`。
   - `sqlParser()`: `install/sqlParser.class.php` を `MODX_BASE_PATH . 'install/'` から読み、接頭辞（`db()->table_prefix`）と文字セット・照合順序を入れた `SqlParser` を返す。
   - `createTables()`・`syncEventNames()`: `intoDB('create_tables.sql')`・`intoDB('system_eventnames.sql')`。失敗は `SqlParser` の `mysqlErrors` を出来事の `data` に入れる。
   - `changeDatabaseDefault()`・`convertToUtf8mb4()`: `convertDatabaseDefault()`・`convert2utf8mb4()`。`echo` を出来事に置き換える。`install/convert2utf8mb4.php` の `convertTablesWithPrefix()` は、`echo` をやめて変換した表の名前の配列を返す（呼び出し元は数を `count()` で出す）。変換のあと、文字セットと照合順序を `utf8mb4`・`utf8mb4_general_ci` として返す（`config.inc.php` に書く値になる）。
   - `writeConfig(array $values)`: `instprocessor.php` の 277〜314 行目。書く前に `@chmod($path, 0666)`、書いたあと `@chmod($path, 0404)`。失敗の出来事の `data` に、Web が出す中身（`content`）を入れる（CLI は出さない）。
   - `upgradeConfigValues(string $charset)`: アップグレードで書く値。`EvoConfigFile::load()` の値に、`EvoConfigFile::defaults(EvoConfigFile::path(), templateEnvNames から database_connection_charset を除いたもの)` を重ねる（今の `isUpGradeable()` とセッション `config_defaults` の組み合わせと同じ結果にする）。
   - `elementPlan(EvoElementInstaller $installer, bool $isUpgrade)`: `install/setup.info.php` の見立て（`same` を除く）。`selectedByDefault(array $item)`: `$item['status'] !== 'user_disabled'`。
   - `installElements(EvoElementInstaller $installer, array $plan, callable $isSelected)`: `instprocessor.php` の 334〜391 行目（外した要素の知らせ、種類ごとの登録、本体が無ければその要素だけ飛ばす、DB の失敗でその種類の残りをやめる）。要素ごとの結果を出来事の `data` に入れる。
   - `recalcPrivateFlags()`: `manager()->setWebDocsAsPrivate()`・`setMgrDocsAsPrivate()`。
   - `seedMailTexts(string $fallbackLanguage)`: `instprocessor.php` の `seed_mail_text_settings()`（`sessionv('managerlanguage')` を引数に置き換える）。
   - `updateSettingsVersion()`・`recordMigrations(array $ids)`: 468〜496 行目のアップグレードの側。
   - `ensureHtaccess(string $baseUrl, string $serverSoftware)`: 501〜516 行目。`htaccessState()` は、`.htaccess` が無い・書き換えの規則が無い・ある、を書き換えずに返す（判定は `EvoHtaccess` に足すメソッド。下の 5）。
   - `cleanupCaches()`: 521〜552 行目。
   - `upgrade(array $options)`: Surprises の 1 つ目の順序で、上のメソッドと `EvoMigrator`・`EvoOffsetTimezone` を呼ぶ。中断・エラーの数え方と、途中で終える条件は `instprocessor.php` と同じにする（InnoDB でない表が残る → 中断、マイグレーションの失敗 → エラーで終える、SQL の失敗 → エラーで終える、設定ファイルを書けない → エラーに数えて続ける、要素の DB の失敗 → エラーに数えて続ける、記録の失敗 → エラーで終える。後片付けは、途中で終えたとき以外は必ず行う）。

4. `install/instprocessor.php` を書き換える。アップグレードの経路は、セッションから `upgrade()` の引数（`convert_utf8mb4`・`offset_timezone_choice`・種類ごとに選んだ名前・`htaccess` に `MODX_BASE_URL` と `SERVER_SOFTWARE`）を作って呼び、返った出来事を今と同じ文言（言語キー）・同じ順で出す。`$install_aborted`・`$errors` は結果から入れる（`install/actions/install.php` が見出しと後始末に使う）。新規インストールの経路は、今の並べ方のまま、共有する手順を `EvoSetup` のメソッドに置き換え、同じ出す関数で出来事を出す。出来事を HTML にする関数（例: `render_setup_event()`）は `instprocessor.php` の末尾（今の `ok()`・`ng()` の隣）に置く。`install/setup.info.php` は `EvoSetup::elementPlan()` を、`install/actions/options.php` のチェックの既定は `EvoSetup::selectedByDefault()` を使う。`install/functions.php` の `isUpGradeable()`・`prepareDatabaseDefaultForInstall()` は `EvoSetup::currentCollation()`・`changeDatabaseDefault()` を使う。`install/actions/summary.php` の 170〜171 行目（0666 にして書けるか見る）は `EvoSetup::configWritable()` に置き換える（M2 の CLI と同じ判定にする）。新規インストールに欠かせないファイルになるので、`.github/scripts/release-required-files.txt` に `manager/includes/setup.class.inc.php` を足す（`config_file.class.inc.php` と同じ扱い）。

5. `manager/includes/htaccess.class.inc.php` に、`.htaccess` の今の状態を書き換えずに返すメソッドを足す（例: `state($base_path)` が `'missing'`・`'no_rewrite'`・`'exists'` を返す。`ensure()` の `is_file()` と `strpos($body, 'RewriteEngine')` の判定をこのメソッドに寄せ、`ensure()` もこれを使う）。`tests/Unit/HtaccessTest.php` にテストを足す。

6. 書いたファイルを確かめる。

       docker run --rm -v "$PWD":/app -w /app php:7.4-cli sh -c 'for f in manager/includes/setup.class.inc.php manager/includes/config_file.class.inc.php manager/includes/htaccess.class.inc.php install/instprocessor.php install/functions.php install/convert2utf8mb4.php install/setup.info.php install/actions/options.php install/actions/summary.php; do php -l "$f"; done'
       期待: すべて No syntax errors detected
       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit
       期待: どちらも OK（CI の `.github/workflows/phpunit.yml` と同じ下限と上限）

7. 手順 1 と同じ流れを、このブランチのコードで行う（新規インストール: 作業ツリーをこのブランチにして入れ直す。アップデート: `<uf> load <work>/before-1.3.0J.sql`、控えた `config.inc.php`・`.htaccess` を戻し、`<uf> overlay fix/2277-cli-upgrade-steps`（コミットしたもの）→ Web のアップデーター）。控えたファイルと比べる。

       <uf> diff <work>/fresh-main.tsv <work>/fresh-branch.tsv      期待: 違い 0 件
       <uf> diff <work>/web-main.tsv <work>/web-branch.tsv          期待: 違い 0 件
       diff <work>/fresh-main-q.txt <work>/fresh-branch-q.txt       期待: 差なし
       diff <work>/web-main-q.txt <work>/web-branch-q.txt           期待: 差なし
       diff <work>/web-main.txt <work>/web-branch.txt               期待: 差なし（HTML の入れ子の違いは問わないので、本文で比べる）
       diff <work>/web-main-log.txt <work>/web-branch-log.txt       期待: 差なし（ログの文の順と中身が同じ）

   どちらでも、Q の `settings_version` は新規インストールで `0`、アップデートでコードの版、イベント名の件数は手順 1 で消した行が戻った数になっている。

8. コミットする（PR は M3 でまとめて作る）。コミットの案は「Artifacts and Notes」。

### M2: 判定にバージョンの違いを足し、CLI の migrate がアップデーターと同じ手順を行う

0. アップデート待ちの判定にバージョンの違いを足す（M0 を出していれば、この手順は済んでいるので飛ばす）。
   - `manager/includes/migrator.class.inc.php`: DB を見ない静的メソッド `settingsVersionDiffers(string $settingsVersion, string $codeVersion): bool`（`'0'`・空は false、ほかは `EvoVersionRequirement::withoutJ()` どうしが違えば true）と、`updatePending(): bool`（`hasPending()` が true ならそこで true。そうでなければ `system_settings` の `settings_version` を 1 行読んで比べる。例外は外に出さず、読めなければ true）を足す。クラスの先頭の説明の「アップデート待ちの判定の正本（hasPending）」を `updatePending()` に改める。
   - `manager/includes/update_guard.php`（`evo_has_pending_migrations()` が `updatePending()` を呼ぶ。関数の名前は変えない。説明を改める）、`manager/includes/extenders/ex_managerapi.php`（`isUpdatePending()`）、`manager/includes/cli/commands/health-check.php`（待ちの表示。未適用の件数に加えて、バージョンが違えば `settings_version` と本体のバージョンを出す）。
   - `tests/Unit/` に `settingsVersionDiffers()` のテストを足す（`'1.3.0J'` と `'1.4.0'` → true、`'1.4.0'` と `'1.4.0'` → false、`'1.4.0J'` と `'1.4.0'` → false、`'release-1.4.0'` と `'1.4.0'` → false、`'0'`・`''` と `'1.4.0'` → false、`'1.4.1'` と `'1.4.0'` → true）。テストの bootstrap が `migrator.class.inc.php` を読めない（DB の部品に依存する）ときは、このメソッドを `EvoVersionRequirement` に置く。
   - 読むファイルが増えるかを確かめる。公開側の `index.php` で `evo_guard_update_pending()` を呼ぶ直前に、一時的に `get_included_files()` を出して、`version.inc.php`・`version_requirement.class.inc.php` が入っているかを見る（確かめたら消す）。増えるなら、その理由（判定の正しさに要る、J を外す所を 1 か所に保つ）を PR の本文に書く。
   - 確かめ: 1.3.0J から CLI で上げてしまった状態（M2 の 4 の手前で、今の main の `migrate.php` で流した DB。または `before-1.3.0J.sql` を入れて Web のアップデーターを通したあと `UPDATE modx_system_settings SET setting_value='1.3.0J' WHERE setting_name='settings_version'`）で、公開側が 503、管理画面へのログインでアップデーターへ送られる。アップデーターを通すと `settings_version` が `1.4.0` になり、公開側が 200 に戻る。新規インストール直後（`settings_version` が `0`）では、公開側が 200 のまま。

1. `manager/includes/cli/commands/migrate.php` を書き換える。流れ:
   1. 引数を読む（`foreach ($args as $arg)`。`manager/includes/cli/commands/login-history.php` の形）。`--convert-utf8mb4` と `--skip-utf8mb4`（同時に付けたら使い方のエラー）。知らない引数は使い方のエラー（終了コード 1）。
   2. `requiresInstaller()`（今のまま）。
   3. `updatePending()` が false（未適用が無く、バージョンも同じ）なら `Nothing to migrate.` を出して終了コード 0（今のまま。未適用の一覧を読めなければ `Error: ...` で 1）。
   4. 何も変えずに止める確かめ: `EvoSetup::installerFilesMissing()` が空でない（`install/` を置く案内）、utf8mb4 の対象の表があって選択肢が無い（対象の表の一覧と 2 つの選択肢を出す）、`EvoSetup::configWritable()` が偽（設定ファイルの権限を直す案内）。どれも標準エラーと終了コード 1。
   5. `(new EvoSetup($logger))->upgrade([...])` を呼ぶ。`$logger` は `evo()->logEvent(0, $type, $message, 'Upgrade', $context)` に書く関数（失敗の出来事は種別 3、ほかは 1）。`htaccess` は渡さない（書き換えない）。
   6. 出来事を順に出す。表示は英語の 1 行で、例えば次のとおり（文は実装で決めてよいが、README に書いたものと合わせる）。

          Applied 20261214_120000_add_login_history_menu
          Created missing tables (install/sql/create_tables.sql)
          Synchronized event names
          Rewrote manager/includes/config.inc.php
          Element snippet eForm: upgraded (1.5.1)
          Recalculated private flags of documents
          Updated settings_version to 1.4.0
          Recorded 24 migrations
          Warning: .htaccess has no rewrite rules. Save the system settings with friendly URLs on in the manager, or run the updater (install/).
          Cleared cache

      失敗・中断は標準エラーに出し、終了コード 1。InnoDB でない表の中断は、今の文（`These core tables are not InnoDB: ... Convert them to InnoDB with the installer (install/) before running php evo.php migrate.`）を保つ。
   7. ファイルの先頭の `Description:`（`php evo.php help` の一覧に出る）を「未適用のマイグレーションを適用し、アップデーターと同じ残りの手順を行う」に変える。

2. `manager/includes/migrator.class.inc.php` の `requiresInstaller()` の説明を書き直す（CLI が止める理由は、1.2 系以前の DB の InnoDB への変換と、確かめた範囲。Decision Log）。

3. 書いたファイルを `php:7.4-cli` で `php -l` する（M1 の 6 と同じ形）。

4. 1.3.0J から CLI で上げて、Web の結果と突き合わせる。M1 の 7 で、このブランチで Web から上げた結果（`web-branch*`）を比べる元にする。

       <uf> load <work>/before-1.3.0J.sql        （控えた config.inc.php・.htaccess も戻す。コードは overlay 済みのこのブランチ）
       curl -s -o /dev/null -w '%{http_code}\n' http://<アドレス>/
       期待: 503（未適用のマイグレーションがある）
       docker exec -w /var/www/html <名前>-app php evo.php migrate
       期待: Applied の行が並び、続けて上の例の手順の行。終了コード 0（1.3.0J の新規インストールは utf8mb4 なので選択肢は要らない。要ると止まったら、フィクスチャが utf8mb3 になっていないか確かめる）
       <uf> snapshot <work>/cli.tsv && <uf> diff <work>/web-branch.tsv <work>/cli.tsv
       期待: 違い 0 件（manager_login_log がある）
       Q を <work>/cli-q.txt に控え、diff <work>/web-branch-q.txt <work>/cli-q.txt
       期待: 差なし（settings_version がコードの版、eForm 1.5.1・TopicPath 2.3.1 の行、消したイベント名が戻っている、記録の数が同じ）
       curl -s -o /dev/null -w '%{http_code}\n' http://<アドレス>/
       期待: 200
       docker exec -w /var/www/html <名前>-app php evo.php migrate
       期待: Nothing to migrate.

   管理画面にログインし（`upgrade-fixtures.md` の curl の 2 回）、`/manager/` が 200 でアップデーターへ送られないこと、`php evo.php log:search "login history table is missing"` が 0 件であることを見る。`config.inc.php` は、Web と同じく値の行だけの形に書き直される（1.3.0J の古い形式の `$https_port` や末尾の `setlocale()` などは消える。Web でも同じ）。Web で上げたものとの差は `$lastInstallTime` だけ。

5. 止まる条件を確かめる（どれも、終了コード 1、`SELECT COUNT(*) FROM modx_migrations` と Q が実行の前と同じ、公開側は 503 のまま）。
   - baseline: `<uf> build 1.2.6J && <uf> load <work>/fixture-1.2.6J.sql` のあと `migrate` → `This database has not been upgraded with the installer yet.` で始まる文。
   - InnoDB: `before-1.3.0J.sql` を入れ、`ALTER TABLE modx_site_htmlsnippets ENGINE=MyISAM` のあと `migrate` → `These core tables are not InnoDB: modx_site_htmlsnippets.` で始まる文。
   - `install/` が無い: コンテナがマウントしている作業ツリーで `install/` を `install.off/` に名前を変えて `migrate` → `install/` を置く案内。確かめたら名前を戻す。
   - utf8mb4: `<uf> build 1.3.0J --charset utf8mb3` のフィクスチャは baseline が記録されていないので `requiresInstaller()` で止まり、使えない。代わりに `before-1.3.0J.sql` を入れたあと、本体の表のいくつか（`site_content` など）を `ALTER TABLE <表> CONVERT TO CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci` で utf8mb3 にする。そのうえで選択肢なしで `migrate` → 対象の表の一覧と `--convert-utf8mb4` / `--skip-utf8mb4` の案内。続けて `migrate --skip-utf8mb4` → 終了コード 0、表の照合順序は `utf8mb3_general_ci` のまま。もう一度入れ直して `migrate --convert-utf8mb4` → 本体の表が `utf8mb4_general_ci` になる（`SELECT TABLE_NAME, TABLE_COLLATION FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='evodb'`）。

6. 途中で失敗したときを確かめる。`before-1.3.0J.sql` を入れ、マウントしている作業ツリーに失敗するマイグレーション `manager/includes/migrations/29991231_000000_fail_for_test.php`（`throw new EvoMigrationException('fail for test');` だけの関数を返す）を置いて `migrate` → 標準エラーに `Migration 29991231_000000_fail_for_test failed: fail for test`、終了コード 1、`modx_migrations` の件数は実行の前と同じ、公開側は 503。ファイルを消して `migrate` → 終了コード 0、手順 4 と同じ結果。ファイルは必ず消す（コミットしない）。

7. 開発中のサイトで、足したマイグレーションを流すとき。このブランチで新規インストールしたサイトで `docker exec -w /var/www/html <名前>-app php evo.php make:migration noop_for_test` を流す（マウントしている作業ツリーの `manager/includes/migrations/` に、中身が空の関数の雛形ができる）。そのまま `migrate` → `Applied <ID>` と手順の行、終了コード 0。もう一度流すと `Nothing to migrate.`。ファイルと記録の行（`DELETE FROM modx_migrations WHERE id='<ID>'`）を消す（コミットしない）。

8. コミットする（判定の追加と CLI の書き換えは、別のコミットに分けてよい）。

### M3: ドキュメントと仕上げ

1. 「CLI はアップデーターの残りの手順を行わない」「古い版はアップデーターで」という記述を探して直す。

       grep -rn "アップデーターだけ\|php evo.php migrate\|evo.php migrate" assets/docs manager/includes/cli/README.md .claude/skills/adaptive-validation-runner/references AGENTS.md

   - `manager/includes/cli/README.md` の `migrate`: 未適用があるときにアップデーターと同じ手順を行うこと、表示の行、止まる条件（baseline・InnoDB・`install/` が無い・utf8mb4 の選択・設定ファイルを書けない）と終了コード、途中で失敗したら何も記録されず最初からやり直すこと、`.htaccess` は書き換えず警告すること、ウェブサーバーと同じユーザーで実行すること。
   - `assets/docs/migrations.md`: 「仕組みの全体」の順序を、`EvoSetup::upgrade()` の今の順（Surprises の 1 つ目）に書き直し、Web と CLI が同じ処理を呼ぶことを書く。表の「CLI」の行。「利用者がアップデートするとき」の CLI の段落（1.3 系以降は `php evo.php migrate` でも上げられる。baseline の前の DB と、InnoDB でない表が残る DB はアップデーターで）。「止まったとき」の「途中の失敗」（CLI でもやり直せる）。「決まり」の「冪等に書く」の CLI の説明（1 本ずつ記録して続きから、ではなくなった）。「アップデート待ちの判定」（判定が `EvoMigrator::updatePending()` の 1 つになり、未適用のマイグレーションに加えて `settings_version` と本体のバージョンの違いも見ること。マイグレーションの無いリリースでもバージョンが上がれば 503 になること。`settings_version` の説明「アップデートの判定には使わず」を改める。上げる場所は `instprocessor.php` → `EvoSetup`）。
   - `assets/docs/login-history.md` の「表がないとき」: 既存のサイトがアップデーター（または CLI の `migrate`）を通るのは未適用のマイグレーションがあるため、と改める。
   - `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の「`migrate`（道具）と `php evo.php migrate`（CLI）の違い」の表: CLI はアップデーターと同じ手順を行う（キャッシュも消す）。道具の `migrate` は今のまま、ランナー単体の確認に使う。
   - `assets/docs/element-manifest.md` の「インストーラー」に、呼ぶ側として CLI の `migrate` を足す（書いてあれば）。
2. `/doc-audit` で変えたファイルを確かめ、見つかった問題を `/doc-fix` で直す（AGENTS.md の「コミット前（ドキュメント変更時）」）。
3. コミットして PR を作る（M1〜M3 を 1 本。本文に `Closes #2277`、M1 のコミットは動きを変えないことと main との比べの結果、マイグレーションの無いリリースでもバージョンが上がればアップデーターを通すまで 503 になること、この Issue の前に CLI で上げたサイトはアップデーターか `migrate` で直ること）。

### M0（保険。作らなかった。M1〜M3 が今日中に入らないときだけの手順として残す）

main（`origin/main`）から別のブランチを切って行う（`gh issue develop 2277 -R modxcms-jp/evolution-jp --base main --name fix/2277-cli-migrate-version-guard`）。

1. 判定にバージョンの違いを足す。M2 の 0 と同じ変更（`EvoMigrator::settingsVersionDiffers()`・`updatePending()`、`update_guard.php`・`ex_managerapi.php`・`health-check.php`、単体テスト、読むファイルの確かめ）。
2. `manager/includes/cli/commands/migrate.php`: `requiresInstaller()` の確かめの直後に、`settings_version` が本体のバージョンと違えば（`settingsVersionDiffers()`）、何も流さずに止める（標準エラーに `This database is version <settings_version> and the files are <本体のバージョン>. Upgrade it with the installer (install/) instead of php evo.php migrate.`、終了コード 1）。`settings_version` は `db()->getValue(db()->select(...))` で 1 行読む（`update_guard` と同じ読み方を `EvoMigrator` のメソッドにして共有する）。
3. `assets/docs/migrations.md`（「アップデート待ちの判定」と「利用者がアップデートするとき」の CLI の段落）、`manager/includes/cli/README.md`（`migrate` の止まる条件）、`assets/docs/login-history.md`（「表がないとき」）を合わせる。
4. 確かめ: 「Validation and Acceptance」の M0 の表。環境は M1 の 1 と同じ 1.3.0J の作り方で、overlay するのは M0 のブランチ。
5. コミット（「Artifacts and Notes」の M0 の案）と PR（`Refs #2277`）。

## Validation and Acceptance

M0 の完了条件（作らなかった。出すときだけ。main から作り、main と比べる）。

| 経路 | 確かめること | 期待 |
| --- | --- | --- |
| 1.3.0J のサイトにこの版を上書きして `php evo.php migrate` | 表示・DB | アップデーター（`install/`）で上げる案内を出して終了コード 1。何も流さない（`modx_migrations` の件数が同じ） |
| 開発中の main のサイト（`settings_version` が `1.4.0`）に足したマイグレーションを `migrate` | 表示 | 今までどおり `Applied <ID>`、終了コード 0 |
| 新規インストール直後（`settings_version` が `0`）で `migrate` | 表示 | `Nothing to migrate.`（止まらない） |
| すでに CLI で上げたサイト（未適用なし、`settings_version` が `1.3.0J`） | 公開側・管理画面 | 公開側 503、管理画面はアップデーターへ送る。アップデーターを通すと `settings_version` が `1.4.0` になり、公開側 200 |
| 新規インストール直後・アップデーターを通したサイト | 公開側 | 200（main と同じ） |
| 単体テスト・PHP 7.4 | `settingsVersionDiffers()` のテスト、`php -l` | 通る |

M1 の完了条件（動きを変えないこと）。比べる元は main（`origin/main`）で、同じ手順を流した結果。

| 経路 | 確かめること | 期待 |
| --- | --- | --- |
| Web の新規インストール（サンプルあり） | スキーマ・Q | main と同じ（`site_id` などの値を除く） |
| Web のアップデート（1.3.0J → このブランチ） | スキーマ・Q・結果の画面の本文・インストールのログの文 | main と同じ |
| Web のアップデートで InnoDB でない表が残る（実行の段へ直接来たとき） | 結果の画面 | main と同じく、何も変えずに中断し、表名を出す |
| オプション画面 | 要素のチェックの既定、utf8mb4 と時差の選択 | main と同じ |
| 単体テスト | `ConfigFileTest`・`HtaccessTest` | 通る |
| PHP 7.4 | `php -l` | 構文エラーなし |

M2 の完了条件（CLI でアップデーターと同じになること）。

| 経路 | 確かめること | 期待 |
| --- | --- | --- |
| 1.3.0J のサイトにこの版を上書きして `php evo.php migrate` | スキーマ・Q を Web で上げた結果と比べる | 同じ。`manager_login_log` がある、`settings_version` がコードの版、eForm・TopicPath の行が新しい版、消したイベント名が戻る、マイグレーションの記録の数が同じ |
| 同上 | 公開側・管理画面・システムログ | 公開側 200、管理画面はアップデーターへ送られない、ログイン履歴の表が無い警告が出ない |
| 同上でもう一度 `migrate` | 表示 | `Nothing to migrate.`、終了コード 0 |
| 未適用が無くバージョンも同じサイトで `migrate`（今の main の動き） | 表示・DB | `Nothing to migrate.`、何も変わらない（main と同じ） |
| すでに CLI で上げたサイト（未適用なし、`settings_version` が `1.3.0J`）で `migrate` | 表示・DB・公開側 | 手順の行が出て（`Applied` の行は無い）、`manager_login_log` ができ、`settings_version` が `1.4.0`、公開側 200 |
| 判定（M2 の 0） | 公開側・管理画面 | バージョンが違えば 503 とアップデーターへの案内、新規インストール直後は 200 |
| 開発中に足したマイグレーションを流す | 表示 | `Applied <ID>` と手順の行、終了コード 0 |
| baseline の前の DB（1.2.6J） | 表示・DB | 今と同じ文で止まる、終了コード 1、何も変わらない |
| InnoDB でない本体の表が残る | 表示・DB | 今と同じ文で止まる、終了コード 1、何も変わらない |
| `install/` が無い | 表示・DB | 案内を出して止まる、終了コード 1、何も変わらない |
| utf8mb4 の対象の表があり選択肢なし | 表示・DB | 一覧と選択肢を出して止まる、終了コード 1、何も変わらない |
| `--skip-utf8mb4` / `--convert-utf8mb4` | 表の照合順序 | 変えない / `utf8mb4_general_ci` にそろう |
| マイグレーションが途中で失敗する | 表示・記録・公開側 | ID とエラー、終了コード 1、記録は増えない、503 のまま。直して流し直すと成功する |
| `.htaccess` が無いサイト | 表示・ファイル | 警告を 1 行出し、`.htaccess` は作らない。終了コード 0 |

## Idempotence and Recovery

`EvoSetup::upgrade()` は、Web のアップデーターと同じく何度流してもよい。マイグレーションは冪等に書く決まりで、`create_tables.sql` は無い表だけを作り（`system_cache` は作り直す）、イベント名は `REPLACE`、要素は版が同じなら入れ直さない。記録はすべての手順のあとでまとめて行うので、途中で止まっても未適用のまま残り、もう一度流せば最初からやり直す。

検証で DB を戻すときは `<uf> load <work>/before-1.3.0J.sql`（接頭辞の表を消してから入れる）を使い、控えた `config.inc.php`・`.htaccess` も戻す。`overlay` で上書きした古い版の作業ツリーは、新しい版に無いファイルが残るので、作り直すときは `git worktree remove` してから `git worktree add --detach` し直す。検証のために置いたマイグレーションのファイル（`29991231_000000_fail_for_test.php`・`noop_for_test`）と、名前を変えた `install/` は、確かめたらすぐ戻す。

実装の途中で中断したときは、Progress の最後の項目から続ける。M1 は動きを変えない段なので、main との比べ（M1 の 7）が通らないうちは M2 に進まない。

## Artifacts and Notes

- Issue: #2277
- ブランチ: `fix/2277-cli-upgrade-steps`（origin/main 6fd5ce3e6 から）
- PR の分け方:
  - 本線: M1・M2・M3 を 1 本の PR にする（ブランチ `fix/2277-cli-upgrade-steps`、`Closes #2277`）。M1 → M2 → M3 の順に進め、コミットは段ごとに分ける
  - 保険の M0（作らなかった）: M1〜M3 の PR が今日中にマージできないと分かったときだけ、main から別のブランチ（例: `fix/2277-cli-migrate-version-guard`。`gh issue develop` で Issue に紐づける）で小さい PR を作る（`Refs #2277`）。先にマージされたら、本線のブランチを main に合わせ、M2 で `migrate.php` の止める部分を外す（判定の部分は M0 のものを使う）
- 関連 Issue: #485・#668・#586（Context and Orientation）。#668 の ExecPlan（`.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`）は、着手するときに「最後にブラウザのアップデーターを案内する」を「`EvoSetup::upgrade()` を呼ぶ」に直す
- 想定するコミットの単位:
  1. `refactor(install): アップデーターの手順を EvoSetup に移す`（M1。`config_file`・`htaccess`・`setup` のクラス、`install/` の書き換え、単体テスト。本文に `Refs #2277`）
  2. `fix(update): アップデート待ちの判定に、DB と本体のバージョンの違いを足す`（M2 の 0）
  3. `fix(cli): migrate でもアップデーターの残りの手順を行う`（M2）
  4. `docs: CLI の migrate がアップデーターと同じ手順を行うことを書く`（M3。PR の本文に `Closes #2277`）
  - M0（出すときだけ、main からのブランチ）: `fix(cli): バージョンの違う DB では migrate を止め、アップデーターへ送る`（本文に `Refs #2277`）
- `assets/docs/core-issues.md` に、表の定義などが `install/` にあり CLI のアップグレードにも `install/` が要る件を記録した（2026-12-17）。

## Interfaces and Dependencies

`manager/includes/setup.class.inc.php` の `EvoSetup`（名前と引数は実装で変えてよいが、Web と CLI が同じ `upgrade()` を呼ぶこと、手順のメソッドが画面に何も出さずセッションを読まないことは守る）:

    final class EvoSetup
    {
        public function __construct(?callable $log = null);            // log(string $message, array $context): void
        // 何も変えない確かめ
        public static function installerFilesMissing(): array;        // install/ の要るファイルのうち無いもの（サイトのルートからの相対パス）
        public static function currentCollation(): ?string;           // site_content.content の照合順序
        public static function utf8mb4Targets(string $prefix): array; // convert2utf8mb4::getTablesToConvert() の結果
        public static function configWritable(): bool;                 // config.inc.php を 0666 にして書けるか
        public static function elementPlan(EvoElementInstaller $installer, bool $isUpgrade): array;
        public static function selectedByDefault(array $item): bool;
        // 手順（新規インストールと共有。それぞれ出来事の配列を返す）
        public function createTables(SqlParser $parser): array;
        public function syncEventNames(SqlParser $parser): array;
        public function changeDatabaseDefault(string $collation): array;
        public function convertToUtf8mb4(): array;
        public function writeConfig(array $values): array;
        public function installElements(EvoElementInstaller $installer, array $plan, callable $isSelected): array;
        public function recalcPrivateFlags(): array;
        public function seedMailTexts(string $fallbackLanguage): array;
        public function updateSettingsVersion(): array;
        public function recordMigrations(EvoMigrator $migrator, array $ids): array;
        public function ensureHtaccess(string $baseUrl, string $serverSoftware): array;
        public function htaccessState(): array;
        public function cleanupCaches(): array;
        // アップグレードの並べ方（Web と CLI が呼ぶ）
        // $options: convert_utf8mb4 (bool), offset_timezone_choice (?string), elements (?array 種類 => 名前の配列。null は既定の選択),
        //           htaccess (?array base_url・server_software。null は書き換えずに状態だけ出す)
        // 戻り値: ['aborted' => bool, 'errors' => int, 'events' => [['step' => string, 'status' => string, 'data' => array], ...]]
        public function upgrade(array $options): array;
    }

`EvoSetup` が読む `install/` のファイル: `sqlParser.class.php`・`convert2utf8mb4.php`・`sql/create_tables.sql`・`sql/system_eventnames.sql`・`tpl/config.inc.tpl`。パスは `MODX_BASE_PATH . 'install/'` で組み立て、`MODX_SETUP_PATH`（Web のインストーラーだけが定義する）は使わない。

アップデート待ちの判定の正本は `EvoMigrator::updatePending()`（未適用がある、または `settingsVersionDiffers(settings_version, getVersionData('version'))`）。`update_guard.php`・`ManagerAPI::isUpdatePending()`・`health:check`・CLI の `migrate` がこれを呼ぶ。

使う既存の部品: `EvoMigrator`（`run(false)`・`recordApplied()`・`nonInnodbCoreTables()`・`requiresInstaller()`・`pending()`）、`EvoElementInstaller`（`catalog()`・`plan()`・`notices()`・`install()`）、`EvoOffsetTimezone`（`pendingChoice()`・`chosen()`・`applyChoice()`）、`EvoHtaccess`（`ensure()` と足す `state()`）、`EvoConfigFile`（`load()`・`defaults()`・`path()` と足す `templateEnvNames()`・`build()`）、`Filesystem::deleteTree()`、`manager()`（ManagerAPI）、`evo()->clearCache()`・`evo()->getVersionData()`・`evo()->getLexicon()`・`evo()->logEvent()`、`db()`。

#485 は、`EvoSetup` に新規インストールの並べ方（`install()`）を足し、`instprocessor.php` の新規インストールの経路と CLI の `install` コマンドがそれを呼ぶ形にできる。#668 の `system:upgrade` は、ファイルを差し替えたあとに `EvoSetup::upgrade()`（または `migrate`）を呼ぶ。#586 で要素の入れ直しが要らなくなったら、`installElements()` と `upgrade()` のその手順を外す。
