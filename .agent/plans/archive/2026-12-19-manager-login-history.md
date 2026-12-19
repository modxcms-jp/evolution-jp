# ExecPlan: 管理画面へのログインを、IP アドレスつきで 1 回ごとに記録する（ログイン履歴）

## Purpose / Big Picture

管理画面へのログインを、成功も失敗も 1 回ごとに 1 行ずつ、IP アドレス・ブラウザの情報（User-Agent）・結果・理由と一緒に DB に残す。`logs` の権限を持つ人は、新しい画面「ログイン履歴」で全員の記録を、ユーザー編集画面の新しいタブで、そのユーザーが「よく使う場所」（IP アドレスごとの初回・最終・回数）を見られる。CLI（`php evo.php login:history` / `login:places`）でも同じ記録を読める。これで「このユーザーはふだんどこから入っているか」「知らない場所から入られていないか」「失敗が続いている IP はどこか」が分かるようになる。

## Progress

- [x] (2026-12-14) 段階 1: 表・設定・マイグレーション・記録のクラス
- [x] (2026-12-14) 段階 2: ログインの処理から記録する（フォームのログインと URL のトークン）
- [x] (2026-12-14) 段階 3: 表示（「ログイン履歴」の画面・ユーザー編集画面のタブ・メニュー）と CLI
- [x] (2026-12-14) 段階 4: 古い行の削除・スナップショット・docs
- [x] (2026-12-14) 段階 5 のうち Docker での通しの確認（新規インストール・既存サイトの更新・PHP 7.4・MySQL 5.7）
- [x] (2026-12-14) 段階 5 のうち PR（#2242）

## Surprises & Discoveries

- 管理画面へのログインの入口は 2 つある。フォーム（`manager/processors/login.processor.php`）と、URL の `auth_token` を照合する `DocumentParser::token_auth()`（`getSettings()` の先頭で、公開側を含むすべての要求で動く）。後者はブロック・`allowed_ip`・`allowed_days` を確かめない。この計画では記録だけを足し、確かめの不足は `assets/docs/core-issues.md` の「URL のトークン（auth_token）によるログインが、ログインの処理の確かめを通らない」に書いた（別の Issue の候補）。
- アップデート待ち（未適用のマイグレーションがある）のあいだも、ログインの処理は動く（アップデーターに入るのにログインが要るため。`assets/docs/migrations.md` の「アップデート待ちの判定」）。ファイルを差し替えてからアップデーターを通すまで、新しい表は無い。記録の処理は、表が無くてもログインを止めてはいけない。DBAPI の `insert()` は失敗すると `messageQuit()` で処理ごと止まる（`manager/includes/extenders/dbapi/mysqli.inc.php` の `exec()`）ので、表があるかを先に確かめる。
- 新しい表は `create_tables.sql` だけで作る決まり（migrations.md の「表を作るのは `create_tables.sql` だけ」）。ただし、アップデーターへ送られるのは未適用のマイグレーションがあるときだけ。この計画ではメニューの既定値を直すマイグレーションを 1 本置くので、既存のサイトはそれでアップデーターへ送られ、`create_tables.sql` が表を作る。
- 上部メニューの「レポート」の並びは設定 `topmenu_reports`（既定値 `site_schedule,eventlog_viewer,view_logging,view_sysinfo`）。グローバル設定を一度でも保存したサイトは DB に行があるので、`default.config.php` を変えるだけでは新しい項目が出ない。前例は `20261118_180538_retire_html_import.php`（旧既定値のままの行だけを書き換える）。
- 既存のログの表の扱い: 管理操作ログ（`manager_log`）は `logHandler`（`manager/includes/log.class.inc.php`）が列の長さに切り詰めてから書く（`fitColumn()`。厳格な SQL モードで長い値が SQL のエラーになるため）。スナップショットは `EvoBackupManager::logTables()` の表を構造だけ書く（戻した先の履歴を消さない）。
- システムログの自動の片付けは、設定 `system_log_keep_days`（既定 90、0 で消さない）と、日付が変わって最初の記録のときに 1 日 1 回（目印のファイル）という作り（`manager/includes/logger.class.php`、CLI の README）。
- (2026-12-14, worker) 検証中、admin のパスワードを間違え続けると一時ロック（失敗 5 回で `blockeduntil`）され、後の検証がすべて失敗に見えた。ケースの間に `user_attributes` を戻す。
- (2026-12-14, worker) 検証環境を 2 つ同じ作業ツリーにマウントすると `config.inc.php` が共有されて衝突する。別の環境は `git worktree add --detach` で別の作業ツリーにした。
- (2026-12-14, worker) mailpit のポート 8025 は既存の `docker-mail-1` が 0.0.0.0 で使っているため、`EVO_MAILPIT_PORT` を変える。`smoke.js` にも同じ値を渡さないと、メールの項目だけ FAIL する。
- (2026-12-14, worker) アップデーター（`/install/`）を Playwright で通すとき、`lib.js` の `login()` は `#mainPane` を待つので使えない（ログイン後は `/install/` へ送られる）。フォームに入力して URL を待つ。
- (2026-12-14, worker) `git archive` の出力には `composer.json` と `tests` がない。PHPUnit は `git ls-files` で作業ツリーをコピーして `composer install` した。コンテナの composer が作る `vendor/` は root 所有で、片付けも docker 経由になる。ホストに `php`・`zip` がないので、`php -l`・lint・zip も docker で行った。
- (2026-12-14, worker) `user()` の行の読み込みを `loginUserRow()` にキャッシュした。元の `user()` は、値が null のキーを引くたびに `getUserFromName()` を読み直していた。通常のログインの応答は同じだった。
- (2026-12-14, worker) `/manager/?auth_token=abc` のあとに同じ cookie で `a=2` を開くと 302 になる。main でも同じで、この変更による差ではない。

## Decision Log

本人が朝まで答えられないため、依頼の既定で決めた。「本人に確かめる（朝）」の項は、実装は既定で進め、朝に確かめて変える。

本人の答え（2026-12-14 夜）: IP は `REMOTE_ADDR` だけ、`username` は入力そのまま、見られるのは `logs` の権限、保存日数は 365 日でよい。そのほかの「本人に確かめる（朝）」の項は、まだ確かめていない。

- (2026-12-14, planner) **記録する IP は `serverv('REMOTE_ADDR')` だけ**。`real_ip()` は `Client-IP`・`X-Forwarded-For` を先に見て、クライアントが値を変えられるため使わない。`filter_var(FILTER_VALIDATE_IP)` を通らない値（CLI など）は空文字で残す。信頼する中継を指定する設定は足さない（後の Issue）。中継（プロキシ・WAF・CDN）を通るサイトでは全員が中継の IP になり、場所の見分けに使えないことを docs と画面の説明に書く。**本人に確かめる（朝）**。代替案: `real_ip()` を使う（偽装できるので採らない）、信頼する中継の設定を同時に入れる（範囲が広がるので後の Issue）。
- (2026-12-14, planner) **表の名前は `manager_login_log`**。列は `id`・`internalKey`（存在しないユーザーは 0）・`username`（入力された名前。255 文字に切る）・`logged_at`（UNIX 時間）・`ip`（45 文字。IPv6 の最長の表記）・`user_agent`（255 文字に切る）・`result`（`success` / `failure`）・`reason`（固定の短い文字列）。**本人に確かめる（朝）**。時刻の列を `timestamp`（`manager_log` の名前）にしないのは、MySQL の型名と同じで紛らわしいため。
- (2026-12-14, planner) **`reason` の値**（正は `EvoLoginLog::REASONS`。表示名は言語ファイル）。成功は「どう入ったか」、失敗は「どこで止まったか」を入れる。
  - 成功: `password`（パスワードを照合した）、`plugin`（`OnManagerAuthentication` のプラグインが認めた）、`reset_link`（パスワード再設定のリンク）、`auth_token`（URL のトークン）
  - 失敗: `wrong_password`、`unknown_user`、`blocked`（管理者のブロック・期限の過ぎたアカウント）、`locked`（失敗回数による一時ロック）、`captcha`、`ip_denied`（`allowed_ip`）、`day_denied`（`allowed_days`）、`reset_link_invalid`、`invalid_token`
  - 記録しないもの: 不正な URI（`checkSafedUri()`）と空の入力（`validateLoginInput()`）。ログインの試みとして形になっていないため。**本人に確かめる（朝）**
- (2026-12-14, planner) **`username` には入力された値をそのまま（切り詰めて）残す**。成功・失敗とも同じ意味の列にする（メールアドレスでのログインはメールアドレスが入る）。URL のトークンのログインは入力が無いので、ユーザーの今の名前を入れる。失敗の行には、名前の欄にパスワードを打ち間違えた値なども残る。見られる人を `logs` の権限に絞り、残す日数で消えることで扱う。**本人に確かめる（朝）**
- (2026-12-14, planner) **残す日数はグローバル設定 `login_log_keep_days`（既定 `365`、`0` で消さない）**。置き場は「セキュリティ」タブの小見出し「ログイン」の末尾（ログインに関わる設定の並び。`system_log_keep_days` は「エラー」の小見出しにあるが、こちらはログインの設定として探されるため）。値は `max(0, (int))` で読む（`system_log_keep_days` と同じ）。**本人に確かめる（朝）**
- (2026-12-14, planner) **古い行の削除は、ログインの処理で 1 行記録するたびに、索引で一番古い時刻だけを見て、期限を過ぎた行があるときだけ消す**（1 回に 1000 行まで）。目印のファイルや設定の行で「今日は消したか」を持たない（状態を増やさない）。一番古い行が期限を過ぎるのは 1 日に 1 回程度なので、実際に `DELETE` が走るのもそのくらいになる。既存の定期の処理（cron の仕組み）は本体に無い。1000 行の上限は、日数を短くしたときに 1 回のログインが重くならないため（残りは次のログインで消える）。URL のトークンのログインの記録（`getSettings()` の途中で、設定を読む前に動く）では消さない。**本人に確かめる（朝）**。代替案: システムログと同じ目印のファイル（作りが重い）、管理操作ログと同じ「ID が 100 の倍数のとき」（ログインの少ないサイトでは何か月も消えない）。
- (2026-12-14, planner) **見られるのは `logs` の権限の人だけ**。画面「ログイン履歴」（新しい画面 `a=136`。上部メニューの「レポート」の「管理操作ログ」の後ろ）と、ユーザー編集画面（`a=12`）の新しいタブ「ログイン履歴」（中に「よく使う場所」）。管理操作ログの画面（`a=13`）に足さないのは、#670 で作り直す予定の画面で、表も列も違うため。本人がプロフィールで自分の分を見る形は範囲外。**本人に確かめる（朝）**
- (2026-12-14, planner) **「よく使う場所」はログインに成功した行だけから作る**（IP ごとに初回・最終・回数。最終の新しい順に 20 か所まで。それより多いときは件数と、画面「ログイン履歴」への案内を出す）。失敗の行は、画面「ログイン履歴」でユーザーと結果で絞って見る。
- (2026-12-14, planner) **`active_users.ip` はそのまま残す**（`real_ip()` のまま。ログイン中の人の一覧の表示用で、この記録とは別のもの）。**本人に確かめる（朝）**
- (2026-12-14, planner) **上部メニューの既定値を、旧既定値のままのサイトだけマイグレーションで書き換える**（`view_logging` の後ろに `view_login_history`）。変えた値のサイトは書き換えない（グローバル設定の「メニュー」で足せる。docs に書く）。このマイグレーションが、既存のサイトをアップデーターへ送る役も持つ（上の「Surprises」）。**本人に確かめる（朝）**
- (2026-12-14, planner) **URL のトークン（`auth_token`）のログインも記録する**（成功は `auth_token`、合うユーザーがいないトークンは失敗 `invalid_token`）。トークンのログインもログインなので、記録から漏らさない。トークンが合わない失敗は公開側のページへの要求からも起きうる。**本人に確かめる（朝）**
- (2026-12-14, planner) **スナップショットでは、この表を構造だけ書く**（`EvoBackupManager::logTables()` に足す。`manager_log` と同じ。戻した先の履歴を消さず、個人に結びつく値をスナップショットのファイルに入れない）。画面から表を空にする入口（`EvoDbTables::truncatable()`）には足さない（監査に使う記録を画面から消せないようにする。消すのは残す日数で）。
- (2026-12-14, planner) **ユーザーを削除しても、そのユーザーの行は消さない**（監査の記録として残し、残す日数で消える）。
- (2026-12-14, planner) **#1893（ログイン状態を維持するトークン）との共通の作り（cookie に識別子、DB にはハッシュだけ）は、この計画では決めない**。この計画は登録済みブラウザを作らないため。登録済みブラウザの Issue と #1893 のうち、先に着手するほうの ExecPlan で決める。登録済みブラウザを作るときは、この表に `browser_id` の列をマイグレーションで足す（`create_tables.sql` にも同じ変更）。**本人に確かめる（朝）**
- (2026-12-14, planner) **記録のクラスを 1 つ置く**（`EvoLoginLog`、`manager/includes/login_log.class.inc.php`）。書く・消す・数える・絞る・場所をまとめる処理を、ログインの処理・画面・CLI が共有する（条件を画面と CLI に書き写さない）。イベント（`OnManagerLogin` など）は足さない（AGENTS.md の「既存フック位置を無視して新イベントを追加する」）。
- (2026-12-14, planner) **列の長さに切る処理は 1 か所にする**。`logHandler::fitColumn()` と同じ規則（`mb_scrub()` のあと、超えたら末尾を省いて `…`）を `manager/includes/helpers.php` の関数 `fit_text($value, $max)` に移し、`logHandler` と `EvoLoginLog` の両方が呼ぶ。`logHandler` の動きは変えない。
- (2026-12-14, planner) **表がない（アップデーターを通す前）ときは、書かずにログインを続ける**。システムログに警告（種別 2）を 1 件残す（黙って捨てない）。表があって INSERT・DELETE が失敗する DB の障害のときは、ほかの書き込みと同じく DBAPI の `messageQuit()` で処理ごと止まる（この動きは変えない。`record()` の docblock と `login-history.md` にも書いた）。
- (2026-12-14, planner) 確かめ済み: `EvoMigrationHelper::setting($name)` は行が無いと `null` を返す（`manager/includes/migration_helper.class.inc.php`）。旧既定値との比較は文字列の完全一致なので、行が無いサイトは書き換えない（そのサイトのメニューは `default.config.php` の新しい既定値で出る）。

## Outcomes & Retrospective

- (2026-12-14) 段階 1〜5 を PR #2242 で入れ、#1750 はそのマージで閉じた。管理画面へのログインを、IP アドレスつきで 1 回ごとに記録し、「ログイン履歴」の画面・ユーザー編集画面のタブ・CLI で見られるようにした。
- この表と記録のクラスは、#1893（ログイン状態の維持）が自動のログインと盗用の判定の記録に使った（`login-history.md`）。

## Context and Orientation

用語:

- **管理画面へのログイン**: 管理ユーザー（`manager_users`・`user_attributes`）が管理画面に入ること。公開側の Web ユーザーのログイン（WebLogin）は対象外。
- **ログイン履歴**: この計画で足す記録（表 `{prefix}manager_login_log`）と、それを見る画面の名前。
- **REMOTE_ADDR**: Web サーバーが受けた TCP の接続元の IP アドレス。クライアントが書き換えられない。中継を通ると中継の IP になる。
- **よく使う場所**: あるユーザーの成功したログインを IP アドレスごとにまとめたもの（初回・最終・回数）。
- **アップデート待ち**: 未適用のマイグレーションがある状態。公開側はメンテナンスの表示、管理画面はアップデーター（`install/`）へ送る。

対象のコード（パスはリポジトリのルートから）:

- ログインの処理: `manager/processors/login.processor.php`（順番）、`manager/processors/login.processor.functions.php`（各段の関数）。順番は、`checkSafedUri()` → `validateLoginInput()` → `OnBeforeManagerLogin()` → `checkCaptcha()`（再設定のリンクでは見ない）→ ブロックの判定（`isBlockedUser()`、止めるのは `rejectBlockedUser()`）→ `checkAllowedIp()`・`checkAllowedDays()` → `OnManagerAuthentication()` → 通らなければ再設定のリンクは `rejectInvalidResetLink()`、それ以外は `validPassword()` が偽なら `failedLogin()` → 認証後のブロックの読み直し（`isStillBlockedInDb()`）→ `managerLogin()` → `OnManagerLogin()` → `redirectAfterLogin()`。ユーザーは `user()`（静的にキャッシュ。見つからないと `jsAlert(errors[900])` で `exit`、再設定のリンクなら `rejectInvalidResetLink()` で `exit`）が読む。
- URL のトークンのログイン: `manager/includes/document.parser.class.inc.php` の `token_auth()`（`getSettings()` の先頭で呼ぶ。`settingsLoadStarted` が立ったあとなので、ここで `config()` を呼ぶと既定値が返る）。
- ブロックの判定: `manager/includes/helpers.php` の `isUserBlocked()`・`isTemporaryLoginLock()`・`isUserBlockedByAdmin()`。
- 既存のログの画面: `manager/actions/report/logging.static.php`（`a=13`、`DataTable`・`DataTablePager`・`DataTableLinks` の使い方の見本）、`manager/actions/report/site_schedule.static.php`（短い画面の見本）。
- ユーザー編集画面: `manager/actions/permission/mutate_user.dynamic.php` → `mutate_user/tpl/form.php`（タブを並べる）→ `mutate_user/tpl/form/tab_*.php`。
- メニュー: `manager/frames/menu.php`（`$item[...] = item(...)`、並びは `buildMenu()` が `topmenu_*` の設定で決める）。
- 画面の番号: `manager/index.php`（`switch` と、ヘッダー・フッターを付ける 2 つの番号の配列）、`manager/includes/actionlist.inc.php`（番号と名前。管理操作ログが使う）、`manager/includes/extenders/ex_managerapi.php` の `setView()`（戻り先を覚える番号の一覧）。空いている次の番号は 136（使用中の最大は 135 の親リソースの選択）。番号を足した前例はコミット `1a58ce914`（a=135）。
- マイグレーション: `manager/includes/migrations/`、補助は `EvoMigrationHelper`（`setting()`・`saveSetting()`・`log()`）。本体の表の一覧 `EvoMigrator::coreTables()`（`manager/includes/migrator.class.inc.php`。InnoDB・utf8mb4 への変換の対象を決める。今は 36 個）。
- 設定: `manager/includes/default.config.php`、`manager/includes/settings_form.definition.inc.php`（「セキュリティ」タブの `settings_section_login`）、言語ファイル `manager/includes/lang/japanese-utf8.inc.php`・`english.inc.php`。
- スナップショット: `manager/includes/backup_manager.class.inc.php` の `logTables()`。
- CLI: `manager/includes/cli/commands/<group>-<name>.php` が `php evo.php <group>:<name>` になる（`help.php` がファイル名から一覧を作る）。出力は `cli_out()`、使い方の誤りは `cli_usage()`（`manager/includes/cli/cli-helpers.php`）。説明は `manager/includes/cli/README.md`。

DocumentParser への影響: `getSettings()` から呼ぶ `token_auth()` の中に記録の 1 行を足すだけ。`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には触れない。

キャッシュへの影響: ページのキャッシュには影響しない（記録は管理画面へのログインのときだけ書く）。新しい設定 `login_log_keep_days` は `default.config.php` の既定値で補われ、DB に行を足さない。マイグレーションで `topmenu_reports` を書き換えたあとは、アップデーターが最後にキャッシュを消す（`migrations.md`）。

## Plan of Work

段階ごとに、意味の閉じた差分にする。PR は 1 本。

段階 1（表・設定・マイグレーション・記録のクラス）: 表を `create_tables.sql` に足し、`coreTables()` に加える。設定の既定値と画面の行、言語ファイルを足す。メニューの既定値を書き換えるマイグレーションを置く。記録のクラス `EvoLoginLog` を作り、書く・消す・絞る・数える・場所をまとめる処理をここに置く。列の長さに切る処理を `fit_text()` に移す。この段階では、まだどこからも記録しない。

段階 2（記録）: ログインの処理の各出口から、決まった理由で 1 行書く。出口ごとに 1 か所だけで書き、同じ試みを 2 回書かない。`user()` が見つからずに `exit` する経路は、`exit` の前に書く。ユーザーの ID を引く処理が `exit` しないよう、`user()` の読み込みを「読むだけの関数」と「見つからなければ止める関数」に分ける（キャッシュは共有する）。URL のトークンのログインにも書く。

段階 3（表示と CLI）: 画面「ログイン履歴」（`a=136`）を作り、メニューと番号の一覧に足す。ユーザー編集画面にタブを足す。CLI の 2 つのコマンドを作る。画面と CLI は `EvoLoginLog` の同じ絞り込みを使う。

段階 4（古い行の削除・スナップショット・docs）: ログインの処理の記録のあとで `EvoLoginLog::prune()` を呼ぶ。スナップショットの構造だけの表に加える。docs を書く。

段階 5（確認）: Docker で新規インストール・既存サイトの更新・各理由・権限・下限の版を確かめ、PR を作る。

## Concrete Steps

コマンドはすべて作業ツリーのルート（`/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/issue-1750`）で実行する。検証環境は `adaptive-validation-runner` スキルの `references/environment.md` の「並走するとき」に従い、名前とアドレスを決めて毎回先頭に付ける（例: `EVO_VALIDATE_NAME=evo-validate-1750 EVO_BIND_IP=127.0.0.5`。以下 `<env>` と書く。アプリのコンテナは `evo-validate-1750-app`）。

### 段階 1: 表・設定・マイグレーション・記録のクラス

1. `install/sql/create_tables.sql` の `manager_log` の後ろに足す。

        CREATE TABLE IF NOT EXISTS `{PREFIX}manager_login_log`
        (
            `id`          int(10)      NOT NULL AUTO_INCREMENT,
            `internalKey` int(10)      NOT NULL DEFAULT '0',
            `username`    varchar(255) NOT NULL DEFAULT '',
            `logged_at`   int(20)      NOT NULL DEFAULT '0',
            `ip`          varchar(45)  NOT NULL DEFAULT '',
            `user_agent`  varchar(255) NOT NULL DEFAULT '',
            `result`      varchar(10)  NOT NULL DEFAULT '',
            `reason`      varchar(32)  NOT NULL DEFAULT '',
            PRIMARY KEY (`id`),
            KEY `logged_at` (`logged_at`),
            KEY `user_ip` (`internalKey`, `ip`),
            KEY `ip` (`ip`)
        ) {TABLE_OPTION} COMMENT ='Contains a record of each manager login attempt.';

   索引の役: `logged_at` は削除と新しい順の一覧、`user_ip` はユーザーの絞り込みと「よく使う場所」、`ip` は IP の絞り込み。utf8mb4 でも 45 文字 × 4 = 180 バイトで、767 バイトの上限（古い InnoDB）に収まる。

2. `manager/includes/migrator.class.inc.php` の `coreTables()` に `'manager_login_log'` を足す（`manager_log` の次。アルファベット順）。`assets/docs/migrations.md` の「`EvoMigrator::coreTables()` の 36 個」を 37 個にする。

3. `manager/includes/helpers.php` に `fit_text($value, int $max): string` を足す（`logHandler::fitColumn()` の中身をそのまま移す: `mb_scrub((string)$value, 'UTF-8')`、超えたら `mb_substr(…, 0, $max - 1) . '…'`）。`logHandler::fitColumn()` は `fit_text()` を呼ぶだけにする（呼び出し側は変えない）。PHP 7.4 で動く書き方にする（`match`・nullsafe・名前つき引数・`str_contains()` を使わない）。

4. 新しいファイル `manager/includes/login_log.class.inc.php` にクラス `EvoLoginLog` を作る。外から使うものは次のとおり（docblock を使い方の正本にする）。
   - 定数 `TABLE = '[+prefix+]manager_login_log'`、`RESULT_SUCCESS = 'success'`、`RESULT_FAILURE = 'failure'`、`USERNAME_MAX = 255`、`USER_AGENT_MAX = 255`、`PRUNE_LIMIT = 1000`、`PLACES_LIMIT = 20`。
   - 定数 `REASONS`: `[理由 => 結果]`（Decision Log の 13 個。成功の理由は `success`、失敗の理由は `failure`）。表示名は言語キー `login_history_reason_<理由>`。
   - `static record(string $reason, int $internalKey, string $username): bool` — 結果は `REASONS` から引く（知らない理由は `InvalidArgumentException`。呼ぶ側の書き間違いを早く見つけるため）。IP は `serverv('REMOTE_ADDR', '')` を `filter_var($ip, FILTER_VALIDATE_IP)` で確かめ、通らなければ `''`。User-Agent は `user_agent()`。時刻は `request_time()`。`username`・`user_agent` は `fit_text()` で切ってから、挿入の直前に `db()->escape()` を通して `db()->insert()` で書く。先に `static tableReady()`（`db()->tableExists(self::TABLE)` を 1 要求で 1 回だけ見る）を確かめ、無ければ書かずに `evo()->logEvent(0, 2, 'Could not record the login attempt because the login history table is missing. Run the updater.', 'Login', ['reason' => $reason])` を残して `false` を返す。
   - `static prune(?int $now = null): int` — `$days = max(0, (int) config('login_log_keep_days'))`。0 なら何もしない。表が無ければ何もしない。`SELECT MIN(logged_at)` で一番古い時刻を見て、期限（`$now - $days * 86400`）より新しければ何もしない。古ければ `db()->delete(self::TABLE, sprintf('logged_at < %d', $cutoff), 'logged_at', (string) self::PRUNE_LIMIT)` で消し、消した件数（`db()->getAffectedRows()`）が 1 以上ならシステムログに `Removed old login history`（種別 1、`['deleted' => n, 'keep_days' => $days]`）を残す。
   - `static where(array $filters): string` — 受ける鍵は `user`（`int`、`internalKey`）、`username`（文字列、完全一致）、`ip`（文字列、完全一致）、`result`（`success` / `failure`）。値は条件を組む直前に `(int)` か `db()->escape()` を通す。空の鍵は条件にしない。画面と CLI はこれだけを使う。
   - `static count(array $filters): int`、`static rows(array $filters, string $orderBy, int $offset, int $limit): array` — `$orderBy` は呼ぶ側が自分の表（ホワイトリスト）から作った式だけを渡す（docblock に書く）。
   - `static places(int $internalKey, int $limit = self::PLACES_LIMIT): array` — `internalKey=%d AND result='success' GROUP BY ip`（GROUP BY を条件に付ける作りは `manager/frames/nodes.php` と同じ）で、`ip`・`MIN(logged_at) AS first_at`・`MAX(logged_at) AS last_at`・`COUNT(*) AS total` を `last_at DESC` で `$limit` 件。`static placeCount(int $internalKey): int` は `COUNT(DISTINCT ip)`。
   - `static reasonLabel(string $reason): string` — `lang('login_history_reason_' . $reason)`。知らない値（後の版で増えた値を古い版で見たときなど）はそのまま返す。

5. `manager/includes/default.config.php` に `'login_log_keep_days' => '365',` を足す（`system_log_keep_days` の近く）。`topmenu_reports` の既定値を `'site_schedule,eventlog_viewer,view_logging,view_login_history,view_sysinfo'` にする。

6. `manager/includes/settings_form.definition.inc.php` の「セキュリティ」タブの `settings_section_login` の `rows` の末尾（`captcha_words` の後ろ）に、`system_log_keep_days` と同じ形の行を足す（`key` `login_log_keep_days`、`type` `text`、`size` 5、`label`・`desc`・`after` は下の言語キー）。

7. 言語ファイル（`japanese-utf8.inc.php` と `english.inc.php` の両方。文言は `assets/docs/ui-wording.md` に従う）に足す。日本語の例:
   - `login_history` 「ログイン履歴」 / `Login history`（メニュー・画面の見出し・タブ名）
   - `login_history_places` 「よく使う場所」 / `Frequent locations`
   - `login_history_places_message` 「ログインに成功した IP アドレスごとの、初回・最終のログインと回数です。プロキシや WAF などの中継を通るサイトでは、すべて中継の IP アドレスになります。」
   - `login_history_places_more` 「ほかに [+count+] か所あります。」、`login_history_view_user` 「このユーザーのログイン履歴を表示」
   - 列: `login_history_time` 「日時」、`login_history_username` 「ユーザー名」、`login_history_result` 「結果」、`login_history_reason` 「理由」、`login_history_ip` 「IP アドレス」、`login_history_user_agent` 「ブラウザー」、`login_history_first` 「初回」、`login_history_last` 「最終」、`login_history_count` 「回数」
   - 結果: `login_history_result_success` 「成功」、`login_history_result_failure` 「失敗」
   - 理由（13 個）: `login_history_reason_password` 「パスワード」、`_plugin` 「プラグインによる認証」、`_reset_link` 「パスワード再設定のリンク」、`_auth_token` 「URL のトークン」、`_wrong_password` 「パスワードが違う」、`_unknown_user` 「存在しないユーザー」、`_blocked` 「ブロック中」、`_locked` 「一時ロック中（ログインの失敗回数）」、`_captcha` 「確認コードが違う」、`_ip_denied` 「IP アドレスの制限」、`_day_denied` 「曜日の制限」、`_reset_link_invalid` 「無効な再設定のリンク」、`_invalid_token` 「無効なトークン」
   - 画面: `login_history_empty` 「記録はありません。」、`login_history_filter_user` 「ユーザー: [+username+]」（絞り込み中の表示）、`login_history_filter_clear` 「絞り込みを解除」、`login_history_proxy_note` 「IP アドレスは、Web サーバーが受けた接続元です。プロキシや WAF などの中継を通るサイトでは、すべて中継の IP アドレスになり、場所の見分けには使えません。」
   - 設定: `login_log_keep_days_title` 「ログイン履歴の保存日数」、`login_log_keep_days_unit` 「日」、`login_log_keep_days_message` 「この日数より前のログイン履歴を自動で削除します（ログインの記録のときに、期限を過ぎた行があれば削除します）。0 にすると削除せずに残します。IP アドレスとブラウザーの情報は個人に結びつく情報です。必要な日数だけ残してください。」
   - 確かめ: `php .github/scripts/lang-key-lint.php`（CI と同じ）が通ること。

8. マイグレーションを作る。

        docker compose ... exec app php evo.php make:migration add_login_history_menu

   （環境がまだ無ければ、`manager/includes/migrations/20261214_120000_add_login_history_menu.php` を手で作る。ID の形は `migrations.md` の「作り方」。）中身は `20261118_180538_retire_html_import.php` と同じ形: `system_settings` が無ければ何もしない。`topmenu_reports` が旧既定値 `site_schedule,eventlog_viewer,view_logging,view_sysinfo` と完全に同じときだけ新しい既定値に書き換え、`log('Updated the setting', [...])`。docblock に「このマイグレーションがあることで、既存のサイトがアップデーターへ送られ、`create_tables.sql` が `manager_login_log` を作る」ことを書く。表は作らない。

9. 確かめ（段階 1 の終わり）:

        docker run --rm -v "$PWD":/app -w /app php:7.4-cli php -l manager/includes/login_log.class.inc.php
        （同じく helpers.php・log.class.inc.php・migrator.class.inc.php・settings_form.definition.inc.php・新しいマイグレーション・言語ファイル）

   期待: すべて `No syntax errors detected`。

   推奨コミット: `feat(login): ログイン履歴の表・設定・記録のクラスを追加` （`Refs #1750`）

### 段階 2: ログインの処理から記録する

10. `manager/processors/login.processor.functions.php`:
    - 読み込み: `require_once MODX_CORE_PATH . 'login_log.class.inc.php';`（ファイルの先頭のガードの後ろ）。
    - `user()` を分ける。`loginUserRow()`（`evo()->getUserFromName(input('username'))` を静的に 1 回だけ読み、見つからなければ `false`。期限の過ぎた一時ロックの数え直しもここ）と、今の `user($key, $default)`（`loginUserRow()` が `false` なら今と同じ応答で止める）。応答と `exit` の順は今と同じにする。
    - `recordLoginAttempt(string $reason)`: `$row = loginUserRow()`、`EvoLoginLog::record($reason, $row ? (int) $row['internalKey'] : 0, (string) input('username'))` のあと `EvoLoginLog::prune()`。`user()` を呼ばない（止まる経路に入らないため）。
    - 記録する場所（各出口で 1 回）:

      | 出口 | 理由 | 書く場所 |
      | --- | --- | --- |
      | `checkCaptcha()` が偽（2 つの分岐とも） | `captcha` | `login.processor.php` の `if (!isPasswordResetLinkRequest() && !checkCaptcha())` の中、`return` の前 |
      | `user()` で見つからない（普通のログイン） | `unknown_user` | `user()` の `jsAlert($e->errors[900])` の前 |
      | `user()` で見つからない（再設定のリンク）・`OnManagerAuthentication` が通らない再設定のリンク | `reset_link_invalid` | `rejectInvalidResetLink()` の中（両方がここを通る） |
      | ブロック中（認証の前・後とも） | `blocked` か `locked` | `rejectBlockedUser()` の中。`userBlockStateInDb()` の行が `isUserBlockedByAdmin()` なら `blocked`、そうでなければ `locked` |
      | `checkAllowedIp()` が偽（名前の不一致・一覧に無い） | `ip_denied` | 2 つの `jsAlert()` の前 |
      | `checkAllowedDays()` が偽 | `day_denied` | `jsAlert()` の前 |
      | パスワードが違う | `wrong_password` | `login.processor.php` の `failedLogin();` の後ろ |
      | 成功 | `password`・`plugin`・`reset_link` | `login.processor.php` の `managerLogin();` と `OnManagerLogin();` のあいだ。`$authenticated = OnManagerAuthentication();` を変数に受け、偽なら `password`、真で `isPasswordResetLinkRequest()` なら `reset_link`、それ以外は `plugin` |

      記録はしない: `checkSafedUri()`・`validateLoginInput()` の失敗（Decision Log）。
    - 成功のときの `username` は、入力の値（`input('username')`）のまま（Decision Log）。

11. `manager/includes/document.parser.class.inc.php` の `token_auth()`:
    - 合うユーザーがいない（`!$userid` と `!$user` の 2 か所）: `EvoLoginLog::record('invalid_token', 0, '')`。
    - `$_SESSION['mgrValidated'] = 1` を入れたあと（`remove_locks()` の前）: `EvoLoginLog::record('auth_token', (int) $userid, (string) $user['username'])`。
    - `prune()` は呼ばない（設定を読む前に動くため）。クラスは `require_once MODX_CORE_PATH . 'login_log.class.inc.php'` で、使う直前に読む（トークンが無い要求では読まない）。

12. 確かめ（段階 2 の終わり。段階 5 の確認の前の早い確かめ）: 検証環境を立てて（段階 5 の手順 23）、curl で成功と失敗を 1 回ずつ送り、`docker exec evo-validate-1750-app php evo.php db:query "SELECT result, reason, ip, username FROM modx_manager_login_log ORDER BY id"` に 2 行（`success password`・`failure wrong_password`）が出ること。

    推奨コミット: `feat(login): 管理画面へのログインの成功と失敗を理由つきで記録する` （`Refs #1750`）

### 段階 3: 表示と CLI

13. 新しいファイル `manager/actions/report/login_history.static.php`（`a=136`）。見本は `logging.static.php`（絞り込みと `DataTable`）と `site_schedule.static.php`（短い画面）。
    - 先頭: `isLoggedin()` が偽なら `exit`、`hasPermission('logs')` が偽なら `alert()->setError(3); alert()->dumpError();`（`logging.static.php` と同じ）。
    - 見出し `<h1>` は `lang('login_history')`、右上の「キャンセル」は `logging.static.php` と同じ形。
    - 絞り込みのフォーム（GET、`a=136`）: ユーザー名（文字、`get_strvar('username')`）、IP アドレス（文字、`get_strvar('ip')`）、結果（`get_choicevar('result', ['', 'success', 'failure'], '')`）、検索ボタン。行は `EvoFieldRow::render()`。`user`（`get_intvar('user')`）はリンクからだけ来る。付いているときは `login_history_filter_user`（`hsc()` した名前）と、外すリンクを出す。
    - 一覧: `EvoLoginLog::count($filters)` → `DataTablePager`（1 ページの件数は `number_of_logs`）→ `EvoLoginLog::rows()`。並べ替えのキーは `logged_at`・`username`・`ip`（式はこの画面の配列から作る。既定は `logged_at DESC, id DESC`）。列: 日時（`evo()->toDateFormat()`）、ユーザー名（`internalKey` が 1 以上なら `a=136&user=<id>` へのリンク。値は `hsc()`）、結果（言語の表示名）、理由（`EvoLoginLog::reasonLabel()`）、IP アドレス（`a=136&ip=<ip>` へのリンク。URL は `urlencode()` のあと `hsc()`）、ブラウザー（`user_agent` を `hsc()`。長い値は CSS で省略せず、そのまま出す）。0 件は `login_history_empty`。
    - 一覧の上に `login_history_proxy_note` を 1 行出す（中継を通るサイトでは場所の見分けに使えない旨）。
14. `manager/index.php`: `case 136:` で `include_once($action_path . 'report/login_history.static.php');`。ヘッダーとフッターを付ける 2 つの番号の配列の両方に `136` を足す。`manager/includes/actionlist.inc.php` に `'136' => 'Viewing login history'`。`ex_managerapi.php` の `setView()` の一覧に `136` を足す（`13`・`114` と同じ扱い）。
15. `manager/frames/menu.php` の「Reports Menu」に `$item['view_login_history'] = item(lang('login_history'), 136, evo()->hasPermission('logs'));` を足す。
16. ユーザー編集画面: 新しいファイル `manager/actions/permission/mutate_user/tpl/form/tab_login_history.php`。`tpl/form.php` で、`tabAccess` の後ろ・`OnUserFormRender` の前に、`$action === 12 && evo()->hasPermission('logs')` のときだけ `<div class="tab-page" id="tabLoginHistory">` で包んで読み込む。中身: `<h2 class="tab">` に `lang('login_history')`、`<h3 class="settings-section">` に `lang('login_history_places')`、説明 `login_history_places_message`、`EvoLoginLog::places($userid)` の `DataTable`（列: IP アドレス（`a=136&ip=` へのリンク）・初回・最終・回数。`DataTableLinks` を渡さない＝並べ替えなし）。`EvoLoginLog::placeCount($userid)` が 20 を超えるときは `login_history_places_more`。最後に `a=136&user=<id>` へのリンク `login_history_view_user`。0 件は `login_history_empty`。入力の欄は置かない（保存の処理は変えない）。
17. CLI: 新しいファイル 2 つ。どちらも引数の読み方は `log-tail.php` と同じ（`--key=value` を順に読み、知らない引数は `cli_usage()`）。
    - `manager/includes/cli/commands/login-history.php`（`php evo.php login:history`）: `--user=<ID>`・`--username=<名前>`・`--ip=<IP>`・`--result=success|failure`・`--limit=N`（既定 20、1〜1000）・`--json`。`EvoLoginLog::where()`・`rows()` で新しい順に出す。1 行の形: `2026-12-14 09:12:03  success  password  203.0.113.10  admin (id 1)  Mozilla/5.0 …`。`--json` は 1 行 1 件の JSON（列そのまま）。名前と User-Agent の制御文字は表示の前に `?` に置き換える（端末を乱さない）。0 件は `(no login history)`。表が無ければ、アップデーターを通す案内を標準エラーに出して終了コード 1。
    - `manager/includes/cli/commands/login-places.php`（`php evo.php login:places --user=<ID>`）: `--user` は必須（無ければ `cli_usage()`）。`--limit=N`（既定 20）。`EvoLoginLog::places()` を `IP  初回  最終  回数` の形で出す。
    - `manager/includes/cli/README.md` の「使い方」の一覧に 2 行足し、説明を 1 段落書く（見られる記録・絞り込み・表が無いときの終了コード）。

18. 確かめ（段階 3 の終わり）: `php -l` を PHP 7.4 で通す。検証環境で `docker exec -w /var/www/html evo-validate-1750-app php evo.php login:history --limit=5` が段階 2 の 2 行を出す。

    推奨コミット: `feat(login): ログイン履歴の画面・ユーザーごとのよく使う場所・CLI を追加` （`Refs #1750`）

### 段階 4: 古い行の削除・スナップショット・docs

19. 古い行の削除は段階 2 の `recordLoginAttempt()` が `EvoLoginLog::prune()` を呼ぶ形で入っている。ここでは動きを確かめる（段階 5 の表）。
20. `manager/includes/backup_manager.class.inc.php` の `logTables()` に `'manager_login_log'` を足す。コメントの説明に合わせて `assets/docs/backup.md` の「ログの表は構造だけ」の箇所に、どの表かが分かるよう `EvoBackupManager::logTables()` を案内する（表の名前を書き写さない）。
21. docs:
    - 新しい `assets/docs/login-history.md`（「ログイン履歴」）: 何を記録するか（列の意味）、理由の値の正は `EvoLoginLog::REASONS`（書き写さない）、記録しないもの、IP は `REMOTE_ADDR` だけで `X-Forwarded-For` などを見ない理由、中継を通るサイトでは見分けに使えないこと、残す日数と削除のタイミング、見られる人（`logs`）、画面（`a=136`・ユーザー編集画面のタブ）と CLI、表が無いとき（アップデーターの前）の動き、スナップショットでは構造だけ、範囲外（通知・登録済みブラウザ・締め出し・信頼する中継）。
    - `AGENTS.md` のドキュメントマップに `login-history.md`（主題「ログイン履歴」）を足す。
    - `assets/docs/permissions.md` の主な権限の表の `logs` の行に「ログイン履歴（画面・ユーザー編集画面のタブ）」を足す。
    - `assets/docs/method-index.md` に節「ログイン履歴を扱う」を足し、`EvoLoginLog::record()`・`where()`・`places()` を 1 行ずつ（「足すときの決まり」に従う）。
    - `assets/docs/migrations.md` の 36 → 37（段階 1 で済み）を確かめる。
    - `/doc-audit` で変更した docs を確かめ、指摘を直す（`exec-plan-runner` の実行中は確かめずに直してよい）。
22. 推奨コミット: `docs(login): ログイン履歴の記録・表示・保存日数を文書にする` と `feat(backup): スナップショットでログイン履歴の表を構造だけにする`（まとめてもよい）。いずれも `Refs #1750`。

### 段階 5: Docker での通しの確認と PR

23. 環境を立てる（`references/environment.md` の「起動からスモークテストまで」。`<work>` はリポジトリの外、例 `/tmp/evo-1750`）。段階 2 の手順 12 で立てた環境があれば使う。

        <env> docker compose -f compose.yml -f .github/validation/compose.validation.yml up -d --build
        <env> NODE_PATH=<work>/pw/node_modules node .github/validation/setup-site.js --sample --editor
        <env> NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js

   期待: スモークテストが全 PASS。
24. 確かめの表（下の Validation and Acceptance）を、curl・`php evo.php db:query`・Playwright（画面だけ）で順に確かめる。
25. PHP 7.4 と MySQL 5.7 で、新規インストールと主な経路をもう一度確かめる（Validation の「下限の版」）。
26. 後片付け（`references/environment.md` の「後片付け」）。
27. PR（日本語。`.github/codex-pr-rules.md`）。本文に、確かめの表、朝に確かめる点（Decision Log の「本人に確かめる（朝）」）、範囲外を書く。`Closes #1750`。
28. 実装と検証が終わったら、まず「ExecPlan の実装と検証が完了した」ことを告げ、ユーザーの確認を取ってから、`.agent/PLANS.md` の「完了処理プロトコル」（Issue が閉じたことの確認・アーカイブ）に進む。

## Validation and Acceptance

確かめの前に、システムログを空にする（`rm -rf temp/logs/system/*`。`upgrade-fixtures.md` の「ログの検証の前に」）。ログインは curl で送る（`upgrade-fixtures.md` の「load した直後は管理画面に入れないことがある」の 2 回の curl の形。管理画面には `-H 'Accept-Language: ja'`）。表は `docker exec -w /var/www/html evo-validate-1750-app php evo.php db:query "SELECT internalKey, username, result, reason, ip FROM modx_manager_login_log ORDER BY id DESC LIMIT 1"` で見る。

### 記録（新規インストールのサイト）

| 条件（用意） | 操作 | 期待する最後の行 | 応答（main と同じであること） |
| --- | --- | --- | --- |
| `admin` / 正しいパスワード | ログイン | `1, admin, success, password, <ホストの IP>` | 302 → `/manager/` |
| `admin` / 違うパスワード | ログイン | `1, admin, failure, wrong_password` | 200、`alert(` 付き |
| 存在しない名前 `nobody` | ログイン | `0, nobody, failure, unknown_user` | 200、errors[900] |
| `failed_login_attempts` 回まで違うパスワード → 正しいパスワード | ログイン | 最後が `failure, locked` | 200、errors[902] |
| `user_attributes.blocked=1`（editor） | 正しいパスワード | `failure, blocked` | 200、errors[902] |
| editor の `allowed_ip` に `192.0.2.1` | 正しいパスワード | `failure, ip_denied` | 200、`login_allowed_ip_denied` |
| editor の `allowed_days` に今日以外 | 正しいパスワード | `failure, day_denied` | 200 |
| `use_captcha=1`、コードを付けない | ログイン | `failure, captcha`（`internalKey` は admin の 1） | 200、errors[905] か `login_captcha_missing` |
| `?fmpkey=x` だけ（パスワードなし、FMP の無効なキー） | ログイン | `failure, reset_link_invalid` | 200、`fmp_link_invalid` |
| メールアドレスでのログイン | 正しいパスワード | `username` がメールアドレス、`success, password` | 302 |
| ユーザー設定 `auth_token=abc` を DB に入れ、`/manager/?auth_token=abc` | 開く | `success, auth_token`、`username` はそのユーザーの名前 | ログインした状態になる |
| `/?auth_token=nomatch` | 開く | `0, '', failure, invalid_token` | 公開側のページは main と同じ |
| `X-Forwarded-For: 198.51.100.7` を付けて正しいパスワード | ログイン | `ip` はコンテナから見た接続元で、`198.51.100.7` ではない | 302 |
| `User-Agent` に 300 文字 | ログイン | `CHAR_LENGTH(user_agent)` が 255、末尾が `…` | 302 |
| 名前の欄に 300 文字 | ログイン | `CHAR_LENGTH(username)` が 255、`unknown_user` | 200 |
| 不正な URI（`'` を含む）・空の入力 | ログイン | 行が増えない | main と同じ |

各行のあと、`php evo.php log:search "Could not record" --limit=5` が 0 件であること（新規インストールでは表がある）。

### 古い行の削除

| 条件 | 操作 | 期待 |
| --- | --- | --- |
| `logged_at` を 400 日前にした行を 3 行入れる（`db:query` の INSERT）。設定は既定（365） | ログイン（成功でも失敗でも） | 3 行が消え、システムログに `Removed old login history`（`deleted: 3`） |
| 同じ行を入れ、`login_log_keep_days=0`（`REPLACE INTO modx_system_settings` のあと `php evo.php cache:clear`） | ログイン | 消えない。システムログにも出ない |
| 古い行が無い | ログイン | `DELETE` は走らない（システムログに出ない） |
| 古い行を 1500 行入れる | ログインを 2 回 | 1 回目で 1000 行、2 回目で残りの 500 行が消える |

### 表示と権限

| 条件 | 操作 | 期待 |
| --- | --- | --- |
| admin（`logs` あり） | メニューの「レポート」 | 「管理操作ログ」の次に「ログイン履歴」 |
| admin | `a=136` | 記録の一覧。新しい順。ユーザー名・IP のリンクで絞り込める。結果で絞り込める。ページ送りと並べ替えが動く |
| admin | `a=12&id=1` | タブ「ログイン履歴」。「よく使う場所」に IP・初回・最終・回数（成功の行だけ数える）。リンクで `a=136&user=1` に移る |
| admin | `a=12&id=1` で保存 | 保存の結果が main と同じ（タブに欄が無い） |
| admin | `a=11`（新規） | タブ「ログイン履歴」が無い |
| `edit_user` はあるが `logs` が 0 のロールのユーザー（DB でロールを作る） | メニュー・`a=136`・`a=12&id=1` | メニューに無い。`a=136` は権限のエラー（エラー 3）。`a=12` にタブが無い |
| editor（ロール 3） | `a=136` | 権限のエラー |
| 名前に `<script>` を含む失敗の行 | `a=136` | 文字として表示される（HTML として動かない） |
| ブラウザでシェルの中（`EvoShell`）とモーダルの外から `a=136` を開く | 表示 | 崩れない（body 直下に要素が無い） |

### CLI

| 操作 | 期待 |
| --- | --- |
| `php evo.php login:history --limit=3` | 新しい順に 3 行 |
| `php evo.php login:history --result=failure --ip=<IP>` | 条件に合う行だけ |
| `php evo.php login:history --json --limit=1` | 1 行の JSON |
| `php evo.php login:places --user=1` | IP ごとの初回・最終・回数（画面のタブと同じ値） |
| `php evo.php login:places` | 使い方を出して終了コード 1 |
| `php evo.php help` | `login:history`・`login:places` が並ぶ |

### 既存のサイトの更新

1. main（`a181bd7b1`）のサイトから上げる: `git worktree add --detach <work>/old a181bd7b1` に検証環境を立てて `setup-site.js` で入れ、この計画のブランチをコミットしてから `<uf> overlay feat/1750-login-log`（`upgrade-fixtures.md` の「古い版のコードから上げる」）。
   - 上書きの直後（アップデーターの前）: `php evo.php migrate:status` に `20261214_…_add_login_history_menu` が未適用で出る。正しいパスワードでのログインが 302 で通る（記録の表が無くても止まらない）。システムログに `Could not record the login attempt …` が 1 件。`GET /manager/` が `/install/` へ送る。
   - アップデーターを最後まで通したあと: `php evo.php db:describe manager_login_log` で表がある。`topmenu_reports` が旧既定値だったサイトは新しい既定値になり、メニューに「ログイン履歴」が出る。`topmenu_reports` を変えていたサイト（アップデーターの前に `REPLACE INTO` で `site_schedule,view_logging` にしておく）は書き換わらない。ログインの記録が始まる。
2. スキーマのそろい: `<env> EVO_WORK_DIR=<work> bash .github/validation/ci-upgrade.sh`（古いタグの DB を上げて、今の新規インストールと比べる）が全タグで違いなし。`manager_login_log` は `create-tables` で作られ、`ref.tsv` と同じになる。2 回目の `migrate` は `Nothing to migrate.`。

### 下限の版（PHP 7.4・MySQL 5.7）

- PHP 7.4: `references/environment.md` の「ほかの PHP の版で検証するとき」の手順で `temp/Dockerfile.7.4`（`FROM php:7.4-apache` と、apt の取得先をアーカイブへ向ける行）を作り、`EVO_DOCKERFILE=temp/Dockerfile.7.4` で立てる。新規インストール、上の「記録」の成功・`wrong_password`・`unknown_user`、`a=136`、`a=12` のタブ、CLI の 2 つが動く。`temp/logs/system/` に PHP の警告・エラーが無い。
- MySQL 5.7: `EVO_DB_IMAGE=mysql:5.7` で立て直し（`references/environment.md` の「DB の版を変える」）、新規インストールで表が作られる（`SHOW CREATE TABLE modx_manager_login_log` で 3 つの索引）。「よく使う場所」の `GROUP BY` が `ONLY_FULL_GROUP_BY` で失敗しない。古い行の削除（`DELETE … ORDER BY … LIMIT`）が動く。MySQL のイメージを取れないときは、取れなかったことと確かめられなかった項目を PR に書く。

### スナップショット

- 管理画面のスナップショット（`a=93`）と `php evo.php db:snapshot`: 作ったファイルに `CREATE TABLE IF NOT EXISTS \`modx_manager_login_log\`` があり、この表の `INSERT` が無い。

完了の条件: 上の表のすべてが期待どおりで、スモークテストが全 PASS、CI（Lint など）が通ること。

## Idempotence and Recovery

- マイグレーションは、旧既定値と完全に同じときだけ書き換えるので、何度流しても 2 回目は何もしない。表は `CREATE TABLE IF NOT EXISTS` なので、アップデーターをやり直しても壊れない。
- 実装の途中で止まったときは、Progress の未チェックの段階から続ける。段階 1 だけが入った状態でも、どこからも記録しないので動きは main と同じ。
- 検証環境で表の中身を作り直したいときは `php evo.php db:query "TRUNCATE modx_manager_login_log"`。設定を戻すときは `DELETE FROM modx_system_settings WHERE setting_name IN ('login_log_keep_days','topmenu_reports')` のあと `cache:clear`。
- 段階 2 の記録で、表が無いときの警告がテストの途中で出続けるときは、アップデーターを通したか（`migrate:status`）を先に確かめる。

## Artifacts and Notes

- Issue: #1750
- ブランチ: `feat/1750-login-log`（main `a181bd7b1` から）
- 関連: #670（管理操作ログ。ログイン履歴はこの Issue が持つ）、#1893（ログイン状態を維持するトークン。登録済みブラウザと共通の作りは後で決める）
- 範囲外（別の Issue）: 新しいブラウザからのログインの通知、登録済みブラウザ（表・cookie・一覧と削除）と `browser_id` の列、IP ごとの締め出し、ログインできる場所の制限、二段階認証との組み合わせ、ダッシュボードの欄、本人への「前回のログイン」の表示、プロフィールで自分の記録を見ること、信頼する中継（`X-Forwarded-For`）の設定、Web ユーザー（公開側）のログインの記録、CSV の出力・日付での絞り込み、`token_auth()` の確かめの不足（`assets/docs/core-issues.md`）、管理操作ログ（`manager_log`）の作り直し（#670）
- 想定コミット（すべて本文の末尾に `Refs #1750`。PR の本文で `Closes #1750`）:
  1. `feat(login): ログイン履歴の表・設定・記録のクラスを追加`
  2. `feat(login): 管理画面へのログインの成功と失敗を理由つきで記録する`
  3. `feat(login): ログイン履歴の画面・ユーザーごとのよく使う場所・CLI を追加`
  4. `feat(backup): スナップショットでログイン履歴の表を構造だけにする`
  5. `docs(login): ログイン履歴の記録・表示・保存日数を文書にする`

## Interfaces and Dependencies

- 新しい表 `{prefix}manager_login_log`（`install/sql/create_tables.sql`、`EvoMigrator::coreTables()`）。
- 新しいクラス `EvoLoginLog`（`manager/includes/login_log.class.inc.php`）: `record()`・`prune()`・`where()`・`count()`・`rows()`・`places()`・`placeCount()`・`reasonLabel()`、定数 `REASONS`。
- 新しい関数 `fit_text()`（`manager/includes/helpers.php`）。`logHandler::fitColumn()` が使う。
- 新しい設定 `login_log_keep_days`（既定 `365`）。`topmenu_reports` の既定値に `view_login_history`。
- 新しい画面 `a=136`（`manager/actions/report/login_history.static.php`）、メニューの項目 `view_login_history`、ユーザー編集画面のタブ `tabLoginHistory`。
- 新しい CLI `login:history`・`login:places`。
- 新しいマイグレーション `manager/includes/migrations/20261214_<時刻>_add_login_history_menu.php`。
- 使う既存の部品: `DataTable`・`DataTablePager`・`DataTableLinks`（`assets/docs/data-table.md`）、`EvoFieldRow`、`EvoMigrationHelper`、`serverv()`・`user_agent()`・`request_time()`・型つきのリクエストのヘルパー（`assets/docs/request-input.md`）、`evo()->logEvent()`。
- 外部の依存: なし。イベントは足さない。
