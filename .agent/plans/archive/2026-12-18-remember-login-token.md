# ExecPlan: 「ログイン状態を維持」をトークンで行い、セッションの寿命をサーバーの既定に戻す

## Purpose / Big Picture

管理画面のログイン画面でチェックを付けた人は、セッションが切れても、そのブラウザーではパスワードを入れ直さずに管理画面へ戻れる（既定 30 日）。チェックを付けない人と公開側の訪問者のセッションは、サーバーの既定の寿命（多くのサーバーで 24 分ほど使わないと消える）に戻り、セッションのファイルが 30 日たまり続けることがなくなる（#1892 の根の原因）。セッションが切れても、編集中の画面はそのまま残り、ログインし直したあと同じ画面から保存できる。

## Progress

- [x] (2026-12-17) 計画の作成（今の作りの調査・設計・本人に聞くことの整理）
- [x] (2026-12-17) 本人の判断（9 項。すべて計画の案のとおり）を Decision Log の「決まったこと」に反映。手順は変えていない
- [x] (2026-12-18) 段階 1: ログインを成立させる処理を 1 か所に寄せる（動きは変えない）— PR 1
- [x] (2026-12-18) 段階 2: トークンの土台（表・設定・クラス・単体テスト）— PR 2
- [x] (2026-12-18) 段階 3: 発行・自動ログイン・取り消しをつなぐ、docs — PR 2
- [x] (2026-12-18) 段階 4: セッションが切れても、編集中の画面から保存を続けられるようにする — PR 3
- [x] (2026-12-18) 段階 5: セッションの寿命をサーバーの既定に戻す、docs — PR 4

## Surprises & Discoveries

行番号は main の e1f22beff の時点。

- **サーバー側のセッションを 30 日残す動きは、1.3.0J（2026-11-28）から**。`ini_set('session.gc_maxlifetime', …)` は e6c6fb2a6（#482、2026-09-29）で入った。`release-1.2.6J` の `manager/includes/initialize.functions.inc.php` は、cookie の寿命（30 日）だけを決め、`gc_maxlifetime` は書き換えていない（`git show release-1.2.6J:manager/includes/initialize.functions.inc.php | grep -n gc_maxlifetime` が 0 件）。1.2 までは、サーバーの既定（24 分ほど）で消え、開いている管理画面は 60 秒ごとの keepalive（`manager/frames/menu.php` の `keepMeAlive()`）で延びていた。寿命を戻すと、チェックを付けない人とウェブユーザーは 1.2 までと同じ動きに戻る。
- **`init::cookieExpiration()` は 1.2.6J の時点で、すでにどこからも呼ばれていない**（`git grep -n cookieExpiration release-1.2.6J -- '*.php'` は定義の 1 件だけ）。`$_SESSION['modx.mgr.session.cookie.lifetime']`・`['modx.web.session.cookie.lifetime']` は書くだけで、読む処理がない。設定 `session.cookie.lifetime` は設定の画面にも出ない（`manager/includes/settings_form.definition.inc.php` に行がない）。
- **「ログイン名を記憶する」のチェックは、いまログイン名の cookie（`modx_remember_manager`、1 か月）だけを決めている**。セッションの cookie の寿命は、チェックに関係なく 30 日。
- **WebLogin の `rememberme` は働いていない**。`assets/snippets/weblogin/weblogin.inc.php:49-51` は `$cookieSet` があるかでチェックの状態を決めるが、`$cookieSet` を作る処理がどこにもない（`grep -rn cookieSet assets/snippets/weblogin` は読む 2 行だけ）。`snippet.weblogin.php:75` の `$cookieKey` も使われていない。`assets/docs/core-issues.md` に書いた。
- **ログインを成立させる処理（セッションの組み立て）が 2 か所に書き写されている**。`managerLogin()`（`manager/processors/login.processor.functions.php:559-638`）と `DocumentParser::token_auth()`（`manager/includes/document.parser.class.inc.php:1345-1403`）。`core-issues.md` の「URL のトークン（auth_token）によるログインが、ログインの処理の確かめを通らない」の残りの課題。自動のログインを足すと 3 か所目になるので、段階 1 で先に 1 か所へ寄せる。
- **セッションが切れたあとの保存は、入力を残して知らせる作りがすでにある**。`manager/media/script/shell.js:783-787`（`X-Evo-Login: required` を受けた POST）と `:855-858`（CSRF トークンが合わない 403）が、画面を変えずに `shell_session_expired`・`shell_save_rejected`（`manager/includes/lang/ja.php:933-934`）を出す。ただし案内は「コピーしてログインし直し、画面を開き直して貼り付ける」で、その画面からはもう保存できない。keepalive が失敗したときは `EvoShell.refresh('page')`（`manager/frames/menu.php:104`）で管理画面を開き直すので、未保存の画面から離れることになる。
- **管理画面の CSRF トークンはセッションに入っている**（`manager/includes/csrf_token.php` の `generateCsrfToken()`）。ログインし直すとセッションが新しくなり、開いていた画面のトークン（`<meta name="csrf-token">` と各フォームの hidden）は合わなくなる。自動でログインし直しても、画面のトークンを差し替えないと保存できない。
- **管理画面の入口は、毎回ユーザーの行を読み直している**（`ManagerAPI::refreshMgrPermissions()`、`manager/includes/extenders/ex_managerapi.php:1452-1479`。`accesscontrol.inc.php:35` から）。削除・ブロックされたユーザーのセッションはここで破棄される。パスワードの変更では破棄されない（ほかの端末のセッションは残る）。
- **使うたびにトークンを作り直す作りは、同時の要求で「盗まれた」と誤って判定しやすい**。同じ古い cookie を持った要求が 2 つ続けて届くと（スリープ明けに keepalive とクリックが重なる、タブを 2 つ復元する など）、2 つ目は作り直す前の値を持ってくる。直前の値を短い時間だけ受ける作りにしないと、本人が全端末からログアウトされる。
- **新しい表だけでは、開発中の main のサイトはアップデーターへ送られない**（`assets/docs/migrations.md` の「アップデート待ちの判定」。未適用のマイグレーションがあるか、バージョンが違うとき）。この計画は設定 `session.cookie.lifetime` の行を消すマイグレーションを 1 本置くので、それでアップデーターへ送られ、`create_tables.sql` が表を作る。表がない間（ファイルを差し替えてからアップデーターを通すまで）も、ログインは止めない。
- (2026-12-18、段階 2・3) パスワードのハッシュが作り直されると（`updateNewHash()`。古い形式のハッシュのユーザーが初めてパスワードでログインしたとき、PHP 8.4 で bcrypt の既定のコストが 10 から 12 に上がったあと）、指紋が変わるので、作り直しより前に始まったそのユーザーのほかのセッションが 1 回切れる（トークンがあれば GET で戻る）。ユーザーごとに 1 回で安全側なので受け入れ、`remember-login.md` に書いた。
- (2026-12-18、段階 3) ログイン中のブラウザーで別のユーザーとして入り直す（別ユーザーの `auth_token` の URL、開いたままのログイン画面）と、前のユーザーの `mgrPasswordStamp`・`mgrLoginTokenId` が残って直後に破棄されていた。`EvoManagerLogin::establish()` が `session_regenerate_id(true)` の直後に 2 つを外す。
- (2026-12-18、段階 2・3) アップデート待ちの間は、XHR の `GET /manager/` にも `X-Evo-Login: required` が返る（`manager/index.php` のアップデート待ちの分岐）。アップデートの前後の判定には、XHR でない要求の `/install/` への 302 を使う。
- 参考（この計画では確かめていない）: Debian・Ubuntu のパッケージの PHP は、セッションの掃除を cron が php.ini の `session.gc_maxlifetime` で行い、実行時の `ini_set()` を見ない。こうしたサーバーでは、#482 の書き換えはもともと効いていない。
- (2026-12-18、段階 1) `setcookie()` は空の値を `deleted` として送る。`auth_token` で `rememberme` なしのときの `modx_remember_manager` は、main の「ユーザー名・過去の期限」から「`deleted`・過去の期限」（フォームのログインと同じ）に変わる。段階 1 の表の「空の値」は、送られる形では `deleted`。
- (2026-12-18、段階 1) 寄せるときに、`token_auth()` の `remove_locks` が `recordLoginAttempt()` の前に動くようになった（消すのは `active_users` の古い行だけで、履歴・cookie と関係しない）。`managerLogin()` の `user_attributes` の条件に `(int)` が付いた。どちらも main との比較で差は出ていない。
- (2026-12-18) 比較の表の原文を確かめた（WordPress 7.2.0、Joomla 4.4.14・5.4.112、OWASP CheatSheetSeries 6cd8604、ASVS v4.0.3・v5.0.0）。表の直し: WordPress はチェックなしの cookie がブラウザーを閉じるまで（サーバー側 2 日）、7.2.0 は `SameSite` を付けない、パスワードの変更は署名が合わなくなるだけで行は残る。Joomla は series を平文、トークンをパスワード用のハッシュ（`UserHelper::hashPassword()`）で置き、作り直しに猶予がなく、cookie は使うたびに 60 日延びるが DB 側は作成から 60 日の絶対期限、`SameSite` を付けない。OWASP（Session Management Cheat Sheet）はセレクターとバリデーターの分離と SHA-256 の保存（速いハッシュで足りる）・定数時間の比較・作り直しの猶予を名指しで勧め、この計画と合う。盗用とみなした全取り消しは OWASP に直接の記述がない（Jaspan・Joomla の方式）。合わない点: (1) Cheat Sheet と ASVS 4.0.3 の 3.4.1・5.0 の 3.3.1（どれも L1）は `Secure` を必須とし、5.0 は `__Secure-` か `__Host-` の接頭辞も求める（この計画は https のときだけ `Secure`）。(2) 30 日は ASVS 4.0.3 の 3.3.2 の L1 の値（L2 は 12 時間）。5.0 は数字を持たず、根拠を文書にすることを求める（NIST SP 800-63B-4 の AAL1 の上限が 30 日）。告知は「準拠」と書かず「推奨を参考に」とする。

## Decision Log

著者は、下の「決まったこと」を除いて planner（Claude）。本人が決めた 9 項は「決まったこと（2026-12-17、本人の判断）」にまとめてある。

- (2026-12-17) **cookie の値は `セレクター.バリデーター`**。セレクターは DB の行を引くための値（`random_bytes(12)` を 16 進にした 24 文字）、バリデーターは本人であることを確かめる値（`random_bytes(32)` を 16 進にした 64 文字、256 ビット）。DB にはセレクターと、バリデーターの SHA-256（`hash('sha256', …)`）だけを置く。比べるのは `hash_equals()`。根拠: 秘密の値を SQL の条件にしない（比べる時間の差から値を探れないようにする）、DB やバックアップが外に出ても cookie を作れない。バリデーターは乱数なので、パスワード用の遅いハッシュ（bcrypt）は要らない。区切りを `.` にするのは、`setcookie()` が値を URL エンコードしても形が変わらないため。代替案: 値 1 つをそのまま DB に置く（DB を読めればログインできる）、ユーザー ID と署名を cookie に入れる（WordPress の形。サイトごとの秘密鍵の置き場所が今の本体にない）。
- (2026-12-17) **使うたびにバリデーターを作り直す**（セレクターと行はそのまま）。書き換えは `UPDATE … WHERE id=… AND validator_hash='<読んだ値>'` の形にし、影響した行が 1 のときだけ新しい cookie を送る（同時に 2 つの要求が作り直しても、勝つのは 1 つ）。負けた要求と、直前のバリデーターを持ってきた要求は、作り直しから 60 秒以内なら受け入れてログインさせ、cookie は送らない（`prev_validator_hash`・`rotated_at`）。60 秒は、同時の要求が届き終わるのに足りて、古い値が使える時間としては短い値。代替案: 作り直さない（盗まれたことに気づけない）、猶予なし（同時の要求で本人が全端末からログアウトされる）。
- (2026-12-17) **セレクターはあるのにバリデーターが合わない（猶予の外）ときは、盗まれたものとして扱う**。そのユーザーのトークンをすべて削除し、要求の cookie を消し、ログイン履歴に失敗（理由 `remember_token_reused`）を 1 行、システムログに警告を残す。トークンから始まったセッションは、次の要求で切れる（次の項）。本人へのメールの知らせは、この計画に含めない（#1750 のコメントの「新しいブラウザからのログインを知らせる」の Issue で扱う）。
- (2026-12-17) **セッションとトークンを結びつける**。トークンを発行した・トークンで入り直したセッションは、行の ID を `$_SESSION['mgrLoginTokenId']` に持つ。`ManagerAPI::refreshMgrPermissions()`（管理画面の要求ごと）が、行がなくなっているか期限（`expires_at`）が来ていればセッションを破棄する（期限は 2026-12-18 の自己レビューで足した。期限切れの行はほかの人の発行の `prune()` で消えるので、行の有無だけだと切れる時点が決まらないため。「パスワードの日から数える」の決まったことの 2 に合わせ、期限で必ず切る）。根拠: 「全部取り消す」と決めても、盗んだ側の開いているセッションが keepalive で延び続けると意味がない。表がないとき（古いダンプを戻した など）は、行がないものとして扱う（`messageQuit()` で管理画面に入れなくならないように）。
- (2026-12-17、2026-12-18 に決まったことの 10 で改めた) **cookie の属性**: 名前は `__Secure-<セッション名>_remember`（`session_name()` に付ける。設置パスごとに違う名前になり、同じホストの別のサイトと重ならない。`__Secure-` の接頭辞は、ブラウザーが `Secure` のない cookie と http からの上書きを拒む）。`HttpOnly`、`Secure` は常に付ける、`SameSite=Lax`、`path` は管理画面のディレクトリ（`MODX_BASE_URL . 'manager/'`）、期限は行の `expires_at`。`SameSite=Strict` にしないのは、メールやチャットのリンクから管理画面を開いたときに cookie が送られず、ログイン画面が出てしまうため。状態を変える操作は POST と CSRF トークンで守られている（`csrfProtectedActions()`）ので、`Lax` で足りる。`path` を管理画面に限るのは、決まったことの 8。
- (2026-12-17) **自動のログインは GET の要求だけで行い、`DocumentParser::getSettings()` の `token_auth()` の次で動かす**（未ログイン・GET・cookie あり、のときだけクラスを読む）。管理画面のどの入口（`manager/index.php`・`session_keepalive.php`・ファイルの部品など）でも、設定を読んだ時点でログインが戻る。POST ではログインの状態を変えない（保存の途中でセッションを作り替えない。CSRF トークンが合わずに断られるだけなので、先に段階 4 の流れで戻す）。
- (2026-12-17) **自動のログインでは、プラグインのイベント（`OnBeforeManagerLogin`・`OnManagerAuthentication`・`OnManagerLogin`）を呼ばない**。`token_auth()` と同じ。パスワードが空のままイベントを呼ぶと、パスワードを前提にしたプラグインが誤って動くおそれがある。2 段階認証などをログインのたびに求めたいサイトは、設定を 0 にして機能を止める（docs に書く）。トークンは、プラグインの確かめを含むログインに成功したブラウザーにだけ発行される。
- (2026-12-17) **自動のログインも、フォームのログインと同じ確かめを通す**（`managerLoginDenialReason()`。ブロック・一時ロック・IP・曜日）。通らなければ、その理由をログイン履歴に残し、行を削除して cookie を消す（毎回の要求で失敗の行が増えないように）。
- (2026-12-17) **ログイン履歴の理由を 2 つ足す**: 成功 `remember_token`、失敗 `remember_token_reused`。記録しないもの: 形の違う cookie、DB にないセレクター、期限切れ（ログインの試みとして数えるほどの情報がなく、cookie を消すので 1 回で終わる）。`username` の列は、`auth_token` と同じくユーザーの今の名前。
- (2026-12-17) **#1750 の登録済みブラウザとは、表を分け、列の形とクラスを共通にする**。「ログインできる値」と「見分けるだけの値」を同じ表に置くと、条件の書き漏れ 1 つで、見分けるだけの値でログインできてしまう。共通にするのは、`EvoCookieToken`（表の名前・cookie の名前・path を受けるクラス）と、それが読む列（`id`・`internalKey`・`selector`・`validator_hash`・`prev_validator_hash`・`rotated_at`・`created_at`・`last_used_at`・`expires_at`・`ip`・`user_agent`）。登録済みブラウザを作るときは、同じ列に `first_ip`・`notified_at` を足した表（#1750 のコメントの `manager_known_browsers`）を `create_tables.sql` に足し、cookie は `<セッション名>_browser`、`manager_login_log` に `browser_id` を足す。この計画では作らない。
- (2026-12-17) **ログインを成立させる処理を `EvoManagerLogin::establish()` の 1 か所に寄せる**（段階 1）。フォームのログイン・`auth_token`・自動のログインが同じ処理を呼ぶ。`auth_token` の仕組み（URL の値とユーザー設定の照合）は変えない。`auth_token` の URL の `rememberme` は、今と同じくログイン名の cookie だけを決め、トークンは発行しない（URL そのものが何度でも使える値なので、足す意味がない）。
- (2026-12-17) **表がないとき（アップデーターを通す前）は、発行も自動のログインもせず、ログインは続ける**。発行を飛ばしたときはシステムログに警告を 1 件残す（`EvoLoginLog::record()` と同じ扱い）。
- (2026-12-17) **スナップショットでは、この表を構造だけ書き、画面から空にする入口には足さない**（`manager_login_log` と同じ）。戻した先のトークンを消さず、取り消したトークンを戻さず、ハッシュをファイルに入れない。構造だけの表の一覧の名前 `EvoBackupManager::logTables()` は、ログでない表が入るので `structureOnlyTables()` に変える。
- (2026-12-17) **ユーザーを削除したら、そのユーザーのトークンも削除する**（ログイン履歴は監査の記録なので残すが、トークンは残す理由がない）。
- (2026-12-17) **期限切れの行は、発行のとき（チェックを付けたログイン）にまとめて削除する**（`expires_at` の索引で `DELETE`）。ユーザーごとの上限は持たない（期限で消える）。
- (2026-12-17) **段階 4 は、保存をやり直さない**。ログインが戻ったら画面のトークンを差し替えて「もう一度保存してください」と知らせ、利用者が押し直す。断られた保存はサーバーで処理されていないが、自動で送り直すと、どの保存が通ったかが利用者に見えなくなる。
- (2026-12-17) **トークンの一覧・個別の取り消しの画面と CLI は作らない**（範囲外）。取り消したいときは、そのユーザーのパスワードを変えるかブロックする。
- (2026-12-17) 確かめ済み: `db()->getAffectedRows()`（`login.processor.functions.php:375` が使う）、`db()->tableExists()`（`EvoLoginLog::tableReady()`）、`EvoMigrationHelper::hasSetting()`・`deleteSetting()`（`20261214_200000_remove_fe_editor_lang_setting.php`）、`getSettings()` の `token_auth()` の位置では `config()` が保存した設定を返す（`document.parser.class.inc.php:1480-1484`。設定を `$this->config` に入れたあと）。
- (2026-12-17) 要確認（実装の前に確かめる）: 下の比較の表の WordPress・Joomla・OWASP の欄は、計画の作成時に原文を開き直していない。docs に書く前に原文で確かめ、違っていれば表と docs を直す（設計は、原文に頼らず上の根拠で決めてある）。
- (2026-12-17) **リリースの告知に「ログイン状態の維持を、OWASP の推奨に沿った作りにした」と一言添える**（本人の希望）。言い切れるよう、上の要確認で OWASP の原文（Session Management Cheat Sheet・ASVS のセッション管理の章）と、この作り（セレクターとバリデーターの分離、ハッシュだけの保存、使うたびの作り直しと盗まれたときの全取り消し、cookie の属性、30 日の絶対期限、パスワードの変更での取り消し）を 1 項ずつ突き合わせ、結果を最後の PR の本文に表で書く。合わない点があれば、作りを直すか、告知の言い方を「推奨を参考にした」などに改める。対象はログイン状態の維持だけで、ログイン全体が準拠しているとは書かない。

### 決まったこと（2026-12-17、本人の判断）

本人に聞いた 9 項。すべて計画の案のとおりに決まった（Issue #1893 の 2026-12-17 のコメントにも同じ内容がある）。手順（Concrete Steps）はこの内容で書いてある。

1. **トークンは新しい表 `manager_login_tokens` に控える**。1 人が複数のブラウザーで使え、ブラウザーごとに期限・最後に使った時刻・IP を持てる。DB の表が 1 つ増え、アップデーターを通すまでは機能が動かない。採らなかった案: ユーザー設定（`user_settings`）の行に置く（1 行に複数のブラウザー分を詰めることになり、同時の書き換えで壊れやすい）。
2. **期限は 30 日。パスワードでログインした日から数える**。今のセッションの cookie（30 日）と同じ長さで、毎日使っていても 30 日に 1 回はパスワードを入れる。自動のログインでは `expires_at` を延ばさない。採らなかった案: 最後に使った日から数える（盗まれたトークンも、使われ続ける限り切れない）、14 日・7 日。
3. **新しい設定 `remember_login_days` を足し、`session.cookie.lifetime` は消す**。置き場は「セキュリティ」タブの「ログイン」、既定 30、0 で機能を止める。`session.cookie.lifetime` は画面になく、値を読む処理もないので、消しても動きは変わらない（マイグレーションが行を消す）。採らなかった案: `session.cookie.lifetime`（秒）を期限に使う（名前が意味と合わない）、設定を持たず固定する（止めたいサイトが止められない）。
4. **ウェブユーザー（公開側のログイン）には広げない**。ウェブユーザーのセッションは 1.2 までと同じ（サーバーの既定で切れる）に戻る。WebLogin の「記憶」は今も働いていない（上の Surprises、`core-issues.md`）。会員サイトでセッションを長くしたいときは、サーバーの PHP の設定（`session.gc_maxlifetime`）で決める、と docs に書く。あとで要るときは別の Issue にして、`EvoCookieToken` の上に作る。
5. **ログイン画面のチェックボックスは 1 つのまま、文言を「ログイン状態を維持する」に変える**。ログイン名の記憶（`modx_remember_manager`）も今までどおり兼ねる。前にチェックした人は、次のログインでチェックが付いた状態で出る。設定が 0 のサイトでは、今の文言「ログイン名を記憶する」のまま、名前だけを覚える。採らなかった案: 2 つに分ける（同梱の 8 つのテーマの `login.tpl` と、サイトが作ったログイン画面の両方に手を入れることになる）、ログイン名の記憶をやめる。
6. **チェックの既定はオフのまま**。寿命を戻すと（段階 5）、チェックを付けない人は、ブラウザーを閉じるか、管理画面を開いていない時間が続く（サーバーの既定で 24 分ほど。パソコンのスリープを含む）と、ログアウトされる。今は誰でも 30 日ログインしたままなので、1.2 までの動きに戻ることになる。アップデートの直後は、使っていなかったセッションが消えるので、多くの人が 1 回ログインし直す。告知に「チェックを付けると 30 日維持される」と書く。採らなかった案: 既定をオンにする（共有のパソコンでログインが残る）。
7. **取り消す範囲**
   - ログアウトは、そのブラウザーのトークンだけを取り消す（自宅でログアウトしても職場のパソコンは残る）。Issue の本文の「ログアウトで、ほかの端末の分も取り消す」とは違う。本文よりこちらを正とする。
   - パスワードの変更・管理者によるブロック・ユーザーの削除は、その人の全端末のトークンを取り消す。
   - パスワードを変えたら、ほかの端末で開いている管理画面（セッション）も切る。ほかの端末は次の操作でログイン画面になる。セッションにパスワードのハッシュの指紋を持たせ、要求ごとに比べる（段階 3 の手順 7）。変えた本人のその画面は続く。
8. **自動でログインし直すのは、管理画面の URL を開いたときだけ**。cookie は `manager/` にだけ送られる。公開側のページ（QuickManager のツールバー・下書きのプレビュー）は、セッションが切れていたら、管理画面を 1 回開くと戻る。公開側の早い返し（フルページキャッシュ・条件付き GET）に手を入れない。採らなかった案: 公開側でも行う（cookie がサイト全体に送られ、早い返しの 2 か所に判定を足すことになる）。
9. **入れる先は main（1.4）だけ**。表と設定が増える機能で、1.3.x は #1892 の応急の直しで、ファイルがあふれる問題は止まっている。release/1.3.x には、段階 5（寿命を戻す）も入れない（トークンがないと、チェックを付けても 24 分ほどで切れるため）。

### 決まったこと（2026-12-18、本人の判断）

10. **https のサイトでだけ使う**。比較の表の原文を確かめたところ（Surprises の 2026-12-18 の項）、OWASP の Session Management Cheat Sheet と ASVS（4.0.3 の 3.4.1、5.0 の 3.3.1。どれもレベル 1）は、ログインを保つ cookie の `Secure` を必須とし、5.0 は `__Secure-` か `__Host-` の接頭辞も求めていた。そこで、`init::is_ssl()` が偽の要求では発行も自動のログインもしない（`EvoRememberLogin::enabled()` を「`remember_login_days` が 1 以上、かつ `init::is_ssl()`」にする）。cookie には常に `Secure` を付け、名前を `__Secure-` で始める（`__Host-` は `path=/` が条件なので、`path` を管理画面に限る決まったことの 8 と両立しない）。http のサイトでは、ログイン画面の項目は今の「ログイン名を記憶する」のまま（ログイン名の cookie だけ）。設定の説明に https のときだけ働くことを書く。告知では「OWASP の推奨に沿った作り」と書ける（30 日は ASVS 4.0.3 の 3.3.2 のレベル 1 の値。準拠とは書かない）。採らなかった案: 計画どおり http でも発行する（cookie が暗号化されずに流れる。告知は「推奨を参考に」になる）。
    - https の判定は、`init::fix_ssl()`（`X-Forwarded-Proto: https` などを `HTTPS=on` に直す）を通したあとの `init::is_ssl()`。セッションの cookie の `Secure` と同じ条件で、詳細は `assets/docs/cache-mechanism.md`。
    - 検証環境は http なので、`HTTPS=on` を渡す（検証用の Apache の設定・`.htaccess` の `SetEnv`）か、TLS の中継を置いて確かめる。`__Secure-` の cookie は、curl の cookie のファイルからは http の URL に送られないので、`Cookie:` のヘッダーで渡す。

## Outcomes & Retrospective

- (2026-12-18) 5 段階を PR 4 本で入れた: #2291（段階 1）、#2302（段階 2・3）、#2304（段階 4）、#2305（段階 5、`Closes #1893`）。前の PR のマージを待たず、前の段階のブランチを base にして積み、マージのたびに次の PR の base を main に切り替えた。
- 完了の条件（Validation and Acceptance の最後）はすべて満たした。チェックありの人は 30 日以内なら管理画面が開き、チェックなしの人はブラウザーを閉じるか長く使わないとログイン画面になる。パスワードを変えるとほかの端末はログイン画面になり、編集中にセッションが切れても入力を残したまま保存を続けられる。公開側のセッションのファイルは 30 日残らない。
- 計画の外で決めたこと: 本人の判断で、トークンは https のサイトでだけ発行し、cookie は常に `Secure` と `__Secure-` の接頭辞にした（Decision Log の 10）。
- 自己レビューで見つかって直したもの:
  - 段階 2・3: 入り直したユーザーの破棄、自分のパスワードの変更、期限切れのセッション
  - 段階 4: keepalive の HTTP エラー、フォーカス中の入力、JS に写した CSRF トークン、60 秒ごとの blur
  - 段階 5: 1.2 との違いの docs の誤り
  - Surprises の各項に記録した。
- 学び: 「1.2 までと同じ動きに戻る」のような過去との比べは、計画の段階で 1.2 のタグのコードを読んで確かめる。cookie の寿命は 1.2 も 30 日だったのに、計画は gc_maxlifetime だけを見て「戻る」と書いていた。
- 残した課題（範囲外）: Artifacts and Notes の「範囲外」と、PR #2304 の備考の低い点。

## Context and Orientation

用語:

- **セッション**: PHP がブラウザーごとに持つ、ログインの状態などの置き場所。ブラウザーはセッションの cookie（`evo` で始まる短い名前。`cms_session_name()` が設置パスから決める）で自分のセッションを指す。サーバー側の中身は、既定ではファイル（`session.save_path`。未設定なら `/tmp`）に置かれる。
- **GC と `session.gc_maxlifetime`**: PHP が、一定の時間（既定 1440 秒＝24 分）使われなかったセッションのファイルを消す掃除と、その時間の設定。サイト全体（同じ置き場所を使う全員）に効く。
- **keepalive**: 開いている管理画面が 60 秒ごとに `manager/session_keepalive.php` を呼び、セッションを使われている状態に保つ仕組み。
- **トークン**: 「ログイン状態を維持」のために、ブラウザーの cookie と DB の両方に控える値。セレクター（行を引く値）とバリデーター（本人を確かめる値）の 2 つからなる。DB にはバリデーターのハッシュ（元に戻せない要約）だけを置く。
- **CSRF トークン**: 管理画面の保存などの POST が、その画面から送られたことを確かめる値。セッションに入っている。
- **アップデート待ち**: 未適用のマイグレーションがあるか、DB の `settings_version` が本体のバージョンと違う状態。公開側は 503、管理画面はアップデーターへ送る。

今の作り（裏付け）:

| 項目 | 場所 | 今の動き |
| --- | --- | --- |
| セッションの cookie の属性 | `manager/includes/initialize.functions.inc.php:62-71` `init::session_cookie_params()` | `lifetime` は 30 日（`:65`）、`path` は `MODX_BASE_URL`、`HttpOnly`、`SameSite=Lax`。チェックの有無に関係ない |
| サーバー側の寿命の書き換え | 同 `:73-82` `init::session_set_cookie_params()` | `ini_set('session.gc_maxlifetime', lifetime)`（`:80`）。`startCMSSession()`（`:9-23`）が毎回呼ぶ |
| 早い返し（フルページキャッシュ） | `index.php:93-108` | `basicConfig.php` の `$site_cookie_params` で cookie の属性を決め、`gc_maxlifetime` も同じ値に（`:101`）。`$site_cookie_params` がない古い `basicConfig.php` では 30 日に固定（`:105`） |
| 早い返し（条件付き GET） | `manager/includes/conditional_get.inc.php:14-31` | 同じ（`:21`・`:25`） |
| 早い返しへ値を渡す | `manager/includes/cache_sync.class.php:254-268` | `init::session_cookie_params()` から `path` を除いて `$site_cookie_params` に書き出す |
| 使われていない寿命の値 | `init::cookieExpiration()`（`initialize.functions.inc.php:444-457`）、設定 `session.cookie.lifetime`（`manager/includes/default.config.php:57`、`install/sql/default_settings.sql:24`） | 呼ぶ処理・読む処理がない |
| チェックの入力 | `manager/media/style/*/login.tpl`（8 テーマ。`common/login.tpl:79-81`）、`manager/media/script/login.js:50-54`、`login.processor.functions.php:204` | `rememberme` を POST で送る。表示は `[+remember_me+]`（チェックの状態）と `[+remember_username+]`（文言）。`accesscontrol-not-mgr.inc.php:107-126` が、cookie `modx_remember_manager` の値を名前の欄に入れ、あればチェックを付ける |
| フォームのログイン | `manager/processors/login.processor.php`、`login.processor.functions.php:559-638` `managerLogin()` | セッションを作り直して値を入れ、`rememberme` なら `$_SESSION['modx.mgr.session.cookie.lifetime']` と cookie `modx_remember_manager`（1 か月）を書く（`:594-622`） |
| URL のトークン | `document.parser.class.inc.php:1305-1404` `token_auth()`。呼ぶのは `getSettings()`（`:1484`） | `auth_token` を `user_settings` と照合し、`managerLoginDenialReason()` を通してセッションを組み立てる。URL の `rememberme` で同じ 2 つを書く（`:1380-1397`） |
| ログアウト | `manager/processors/logout.processor.php:16-35` | セッションの cookie を消し、`session_destroy()` |
| パスワードの変更 | `manager/processors/permission/save_password.processor.php:25-30`（本人）、`save_user.functions.php:498-` `updateUser()`（`:513-516`） | ハッシュを書き換える。自分の分をユーザーの編集画面で変えたときだけ、ログアウトさせる。ほかの端末のセッションは残る |
| ブロック・削除 | `save_user.functions.php:380-418` `validate()`（`blocked`・`blockeduntil`・`blockedafter`）、`delete_user.processor.php:49-60` | 開いているセッションは `refreshMgrPermissions()`（`ex_managerapi.php:1452-1479`）が次の要求で破棄する |
| ログインの確かめ | `manager/includes/helpers.php:1161` `managerLoginDenialReason()`、`:634` `isUserBlocked()`、`:693` `isUserBlockedByAdmin()` | フォームと `auth_token` が共通で使う |
| keepalive | `manager/session_keepalive.php`、`manager/frames/menu.php:14`・`:92-106`・`:260` | 画面を開いたときのセッション ID の md5（`tok`）が今のセッションと違えば `{"status":null}`。受けた側は管理画面を開き直す |
| ウェブユーザー | `assets/snippets/weblogin/weblogin.processor.inc.php:228`・`:418-422`、`weblogin.inc.php:49-51` | `rememberme` はイベントに渡すのと、読まれないセッションの値を書くだけ |
| ログイン履歴 | `manager/includes/login_log.class.inc.php:31-45` `EvoLoginLog::REASONS` | 理由の正本 |

設計（採る形）:

1. ログインのときにチェックがあれば、トークンを作る。cookie に `セレクター.バリデーター`、DB の `manager_login_tokens` にセレクターとバリデーターのハッシュ・ユーザー ID・期限を置く。
2. セッションがなく、この cookie がある GET の要求が管理画面に届いたら、行を引いて比べる。合えばログインを成立させ（段階 1 の共通の処理）、バリデーターを作り直す。
3. 合わなければ、そのユーザーのトークンをすべて取り消す。ログアウトはそのブラウザーの分、パスワードの変更・ブロック・削除は全部を取り消す。
4. 開いている画面は、keepalive が「ログインが戻った」ことを受けて CSRF トークンを差し替え、同じ画面から保存できる。
5. `session.gc_maxlifetime` の書き換えをやめ、セッションの cookie をブラウザーを閉じるまでの寿命にする。

ほかの作り方との比較（WordPress・Joomla・OWASP の欄は要確認。Decision Log の最後の項）:

| 観点 | WordPress | Joomla | OWASP など | この計画 |
| --- | --- | --- | --- | --- |
| DB に置く値 | セッションのトークンの SHA-256（ユーザーのメタ情報） | 系列の値と、トークンのハッシュ（表 `#__user_keys`） | 推測できない乱数（64 ビット以上）を使い、サーバーには比べるための値だけを置く | セレクターと、バリデーターの SHA-256 |
| 行を引く値と比べる値 | cookie にユーザー名・期限・トークン・署名 | 系列（引く）とトークン（比べる） | 引く値と比べる値を分け、比べるのは時間の差が出ない方法で（Paragon Initiative の記事の形） | セレクターとバリデーターに分け、`hash_equals()` |
| 使うたびに作り直す | しない | する（系列は同じ） | 盗まれたことに気づく手段として勧められる（Barry Jaspan の方式） | する。直前の値は 60 秒だけ受ける |
| 合わない値が来たとき | 無効として扱う | そのユーザーのトークンをすべて消して記録する | 全部取り消して知らせる | 全部取り消し、結びついたセッションも切り、ログイン履歴とシステムログに残す |
| 期限 | チェックあり 14 日、なし 2 日 | 既定 60 日 | ASVS: 使い続けていても定期的に確かめ直す（低い水準で 30 日） | 既定 30 日（ログインした日から） |
| パスワードの変更 | すべての cookie が無効になる（署名にハッシュの一部を使う） | — | 権限・認証の情報が変わったら取り消す | 全トークンを取り消す。ほかの端末のセッションも切る |
| cookie の属性 | `HttpOnly`、https なら `Secure` | `HttpOnly`、https の強制時に `Secure` | `Secure`・`HttpOnly`・`SameSite` を付ける | `HttpOnly`・`Secure`（https のとき）・`SameSite=Lax`・`path` は管理画面 |
| 対象 | 全ユーザー | 公開側のユーザー（管理側にはない） | — | 管理画面のユーザー |

DocumentParser への影響: `getSettings()` の `token_auth()` の次に、自動のログインの呼び出しを 1 つ足す（未ログイン・GET・cookie ありのときだけクラスを読む）。段階 1 で `token_auth()` の中のセッションの組み立てを共通の処理の呼び出しに替える。`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には触れない。

キャッシュへの影響: ページのキャッシュには影響しない（cookie は `manager/` にしか送られず、公開側の要求では何も動かない）。段階 5 で `init::session_cookie_params()` の `lifetime` を 0 にすると、`basicConfig.php` の `$site_cookie_params` の値が変わる。アップデーターが最後にキャッシュを作り直すので、古い `basicConfig.php`（`lifetime` が 30 日）は残らない。新しい設定は `default.config.php` の既定値で補われ、DB に行を足さない。

関係する Issue: #1892（閉。空のセッションを消す応急の直し。`index.php:24-45` の `evo_drop_empty_front_session()`。この計画では変えない）、#482（`gc_maxlifetime` を 30 日にした変更。段階 5 で戻す）、#1750（閉。ログイン履歴）、#2236（閉。`auth_token` にブロックなどの確かめを足した）。

## Plan of Work

段階ごとに意味の閉じた差分にし、PR は 4 本に分ける。前の PR がマージ前なら、次の PR は前のブランチを base にして積む。Issue を閉じるのは最後の PR（PR 4）で、PR 1〜3 は `Refs #1893` にする。

段階 1（PR 1。動きは変えない）: セッションの組み立てとログイン名の cookie を `EvoManagerLogin` に移し、フォームのログインと `token_auth()` がそれを呼ぶ。先に寄せるのは、自動のログインを 3 つ目の書き写しにしないため。差分が「移しただけ」と読めるよう、機能の PR と分ける。

段階 2・3（PR 2。機能の本体）: 段階 2 で表・設定・マイグレーション・2 つのクラス・単体テストを足し、使われていない設定 `session.cookie.lifetime` とその周りを消す（新しいクラスは、この時点ではどこからも呼ばない）。段階 3 でログイン・ログアウト・パスワードの変更・ブロック・削除・管理画面の入口につなぎ、ログイン履歴の理由と docs を足す。土台だけの PR は使われないコードになるので、つなぎ込みと同じ PR にする。この PR だけでは寿命は 30 日のままなので、動きの差は「チェックを付けた人の cookie と行が増える」だけで、セッションを手で消すと自動のログインを確かめられる。

段階 4（PR 3）: keepalive が「ログインが戻った」ことを返し、開いている画面が CSRF トークンを差し替える。セッションが切れてログインも戻らないときは、未保存の画面から離れずに知らせる。寿命を戻す前に入れる（戻したあとは、スリープ明けなどでセッション切れが増えるため）。

段階 5（PR 4）: `gc_maxlifetime` の書き換えをやめ、セッションの cookie の `lifetime` を 0 にする。docs（`cache-mechanism.md`・`deprecations.md`）を直す。最後にするのは、これが利用者に見える動きの差（チェックなしの人が切れる）を生む変更で、トークンと段階 4 がそろってから入れるため。

リスクと手当て:

- 共有の `/tmp` で、ほかのサイトの GC がセッションを早く消すサーバーは今もある。チェックを付けた人は自動で戻るので、今より影響が小さくなる。
- https かどうかを誤って判定する環境（中継の後ろ）では `Secure` が付かない。セッションの cookie と同じ `init::is_ssl()` を使うので、今より悪くはならない。
- 1 つのブラウザーで別のユーザーとしてチェックを付けてログインすると、前のユーザーの行を消して入れ替える。
- 寿命を戻した直後（段階 5 のアップデート）: 24 分ほど使われていなかったセッションのファイルは、次の GC で消える。そのセッションの人は、次に開いたときにログイン画面になる（トークンは、戻したあとにチェックを付けてログインしたブラウザーにしかないので、最初の 1 回は自動では戻らない）。ブラウザーに残っている 30 日の cookie は消えたセッションを指すので、次の要求で新しいセッション（ブラウザーを閉じるまでの cookie）に置き換わる。アップデーターを操作している管理者のセッションは、使われているので消えない。

## Concrete Steps

コマンドは作業ツリーのルート（`/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/issue-1893`）で実行する。検証環境は `adaptive-validation-runner` スキルの `references/environment.md` の「並走するとき」に従って名前とアドレスを決め、毎回コマンドの先頭に付ける（例: `EVO_VALIDATE_NAME=evo-validate-1893 EVO_BIND_IP=127.0.0.6`。以下 `<env>`。アプリのコンテナは `evo-validate-1893-app`、`<work>` はリポジトリの外の作業用ディレクトリ）。PHP は 7.4 で動く書き方にする（`match`・nullsafe・名前つき引数・`str_contains()` を使わない）。

### 段階 1: ログインを成立させる処理を 1 か所に寄せる（PR 1）

1. 新しいファイル `manager/includes/manager_login.class.inc.php` にクラス `EvoManagerLogin` を作る。
   - `static establish(array $user): void` — `managerLogin()` の `:561-592` と `:624-626` をそのまま移す: `session_regenerate_id(true)`、`$_SESSION` の `usertype`・`mgrShortname`・`mgrFullname`・`mgrEmail`・`mgrValidated`・`mgrInternalKey`・`mgrFailedlogins`・`mgrLogincount`・`mgrRole`・`mgrPermissions`（`manager()->getMgrPermissions()`）、`user_attributes` の更新（`failedlogincount`・`logincount`・`lastlogin`・`thislogin`・`sessionid`。条件は `'internalKey=' . (int) $user['internalKey']`）、`mgrLastlogin`・`modx.session.created.time`・`mgrDocgroups`、`remove_locks` の権限があれば `manager()->remove_locks()`。`$user` は `getUserInfo()`・`getUserFromName()` の行（`internalKey`・`username`・`fullname`・`email`・`failedlogincount`・`logincount`・`role`・`thislogin` を使う）。
   - `static rememberUsername(string $username, bool $remember): void` — cookie `modx_remember_manager` を書く（`$remember` なら値は名前・期限は `strtotime('+1 month')`、そうでなければ値は空・期限は過去）。属性は今と同じ（`path` は `MODX_BASE_URL`、`secure` は `init::is_ssl()`、`httponly`、`samesite` は `Lax`）。
2. `manager/processors/login.processor.functions.php`: 先頭で `require_once MODX_CORE_PATH . 'manager_login.class.inc.php';`。`managerLogin()` は `EvoManagerLogin::establish(loginUserRow())`、`EvoManagerLogin::rememberUsername(user('username'), (bool) input('rememberme'))`、`$_SESSION['modx.mgr.session.cookie.lifetime']` の 2 行（段階 2 で消す）、管理操作ログの「Logged in」（`:628-637`）の順にする。
3. `manager/includes/document.parser.class.inc.php` の `token_auth()`: `:1345-1378` を `EvoManagerLogin::establish($user)` に、`:1384-1397` を `EvoManagerLogin::rememberUsername((string) $user['username'], (bool) get_strvar('rememberme'))` に替え、`:1401-1403`（`remove_locks`。`establish()` が行う）を消す。`$_SESSION['modx.mgr.session.cookie.lifetime']` の行（`:1380-1383`）は段階 2 まで残す。クラスは `token_auth()` の中で、トークンが合ったあとに `require_once` する（トークンのない要求でファイルを読まない）。`ManagerAPI` の読み込み（`:1358-1360`）は `manager()` に任せる。
4. `assets/docs/core-issues.md` の「URL のトークン（auth_token）によるログインが…」の「状況」に、セッションの組み立てを `EvoManagerLogin::establish()` に寄せたこと（残るのは `OnManagerAuthentication` を通らない点）を書く。`assets/docs/method-index.md` に「管理画面へのログインを成立させる」の入口を足す。
5. 確かめ（下の「Validation and Acceptance」の段階 1 の表）。main とこのブランチで、同じ手順のセッションの中身・`user_attributes`・`Set-Cookie` を比べる。

コミット案: `refactor(login): 管理画面へのログインを成立させる処理を EvoManagerLogin に寄せる`

### 段階 2: トークンの土台（PR 2 の前半）

1. `install/sql/create_tables.sql` の `manager_login_log` の後ろに足す。

        CREATE TABLE IF NOT EXISTS `{PREFIX}manager_login_tokens`
        (
            `id`                  int(10)      NOT NULL AUTO_INCREMENT,
            `internalKey`         int(10)      NOT NULL DEFAULT '0',
            `selector`            char(24)     NOT NULL DEFAULT '',
            `validator_hash`      char(64)     NOT NULL DEFAULT '',
            `prev_validator_hash` char(64)     NOT NULL DEFAULT '',
            `rotated_at`          int(20)      NOT NULL DEFAULT '0',
            `created_at`          int(20)      NOT NULL DEFAULT '0',
            `last_used_at`        int(20)      NOT NULL DEFAULT '0',
            `expires_at`          int(20)      NOT NULL DEFAULT '0',
            `ip`                  varchar(45)  NOT NULL DEFAULT '',
            `user_agent`          varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id`),
            UNIQUE KEY `selector` (`selector`),
            KEY `internalKey` (`internalKey`),
            KEY `expires_at` (`expires_at`)
        ) {TABLE_OPTION} COMMENT ='Contains hashed tokens that keep a manager user logged in.';

   索引の役: `selector` は cookie から行を引く、`internalKey` はユーザーの全取り消し、`expires_at` は期限切れの削除。`ip` は `REMOTE_ADDR`（`EvoLoginLog` と同じ。`real_ip()` は使わない）。
2. `manager/includes/migrator.class.inc.php` の `coreTables()` に `'manager_login_tokens'` を足す（`manager_login_log` の次）。`assets/docs/migrations.md` の「`EvoMigrator::coreTables()` の 37 個」を 38 個にする。
3. 設定: `manager/includes/default.config.php` に `'remember_login_days' => '30',` を足し、`'session.cookie.lifetime'` の行を消す。`install/sql/default_settings.sql:24` の行を消す（`.github/validation/upgrade-fixture-data.sql:95` は古い版の DB の再現なので残す。下のマイグレーションの確かめに使う）。この設定を読んでいた行と、その値の読み手だった関数も同じコミットで消す: `login.processor.functions.php` の `managerLogin()` の `$_SESSION['modx.mgr.session.cookie.lifetime']` の 2 行、`document.parser.class.inc.php` の `token_auth()` の同じ行、`assets/snippets/weblogin/weblogin.processor.inc.php:418-422`（`modx.web.session.cookie.lifetime`）、`manager/includes/initialize.functions.inc.php` の `init::cookieExpiration()`。WebLogin はファイルの直しだけなので、`manifest.json` の `version` は上げない（`migrations.md` の「同梱の要素の manifest.json」）。
4. マイグレーション: `docker exec evo-validate-1893-app php evo.php make:migration retire_session_cookie_lifetime_setting` で雛形を作り（環境がなければ ID の形 `YYYYMMDD_HHMMSS_説明` で手で作る）、`20261214_200000_remove_fe_editor_lang_setting.php` と同じ形にする: `hasSetting('session.cookie.lifetime')` が偽なら何もしない。あれば値を `log()` に残して `deleteSetting()`。
5. 設定の画面: `manager/includes/settings_form.definition.inc.php` の `settings_section_login` の `rows`、`captcha_words` と `login_log_keep_days` の間に、`login_log_keep_days` と同じ形の行を足す（`key` `remember_login_days`、`type` `text`、`size` 3、`label`・`desc`・`after`）。
6. 言語ファイル `manager/includes/lang/ja.php`・`en.php`（書き方は `assets/docs/ui-wording.md`）。
   - `remember_login`: 「ログイン状態を維持する」/ `Keep me logged in`
   - `remember_login_days_title`: 「ログイン状態を維持する日数」、`remember_login_days_unit`: 「日」
   - `remember_login_days_message`: 「ログイン画面で「ログイン状態を維持する」を選ぶと、そのブラウザーでは、この日数のあいだパスワードを入力せずに管理画面を開けます。日数は、パスワードでログインした日から数えます。https で開いたときだけ使えます（http では、ログイン画面の項目は「ログイン名を記憶する」になります）。0 にすると、この機能を使用しません（ログイン画面の項目は「ログイン名を記憶する」になります）。」
   - `login_history_reason_remember_token`: 「ログイン状態の維持」、`login_history_reason_remember_token_reused`: 「ログイン状態の維持（使用済みの情報）」
7. 新しいファイル `manager/includes/cookie_token.class.inc.php` にクラス `EvoCookieToken`（外から使うものは「Interfaces and Dependencies」。docblock を使い方の正本にする）。
   - `judge(array $row, string $validator, int $now): string` — `expires_at <= $now` なら `expired`。`hash_equals($row['validator_hash'], hashValidator($validator))` なら `current`。`prev_validator_hash` が空でなく、同じく合い、`$now - rotated_at <= GRACE_SECONDS` なら `previous`。ほかは `mismatch`。
   - `parse($value): ?array` — 文字列で `^[0-9a-f]{24}\.[0-9a-f]{64}$` に合うときだけ `['selector' => …, 'validator' => …]`。
   - `issue(int $userId, int $expiresAt): array` — `generate()` の値で 1 行 `insert`（`db()->escape()` を通す。`ip` は `FILTER_VALIDATE_IP` を通らなければ空、`user_agent` は `fit_text(user_agent(), 255)` のあと 4 バイトの文字を置き換える。`EvoLoginLog::storable()` と同じ規則）。`['id' => 行の ID, 'cookie' => cookieValue(…)]` を返す。
   - `rotate(array $row): ?string` — 新しいバリデーターを作り、`update`（`validator_hash`・`prev_validator_hash`（読んだ `validator_hash`）・`rotated_at`・`last_used_at`・`ip`・`user_agent`）を条件 `id=<id> AND validator_hash='<読んだ値>'` で行う。`db()->getAffectedRows()` が 1 なら新しい cookie の値、0 なら `null`。
   - `prune(?int $now = null): int` — `DELETE … WHERE expires_at < <now>`。
   - cookie: `send()` は `setcookie(名前, 値, cookieOptions(期限, path))`、`clear()` は値を空・期限を過去にして同じ属性で送る。 `cookieOptions()` は `secure` を常に真にする（決まったことの 10）。
8. 新しいファイル `manager/includes/remember_login.class.inc.php` にクラス `EvoRememberLogin`（管理画面用の入口。中で `new EvoCookieToken(self::TABLE, self::cookieName(), MODX_BASE_URL . 'manager/')` を 1 つ使う）。
   - `issue(int $userId): bool` — `enabled()` でなければ `forget()` して偽。表がなければシステムログに警告（`Could not issue the remember-login token because the table is missing. Run the updater.`）を残して偽。要求に cookie があれば、その行を削除する（同じブラウザーの古い行を残さない）。`prune()` のあと、`expires_at = request_time() + days() * 86400` で発行し、cookie を送り、`$_SESSION['mgrLoginTokenId']` に行の ID を入れる。
   - `attempt(): bool` — 順に: 表がなければ偽（cookie は触らない）。`parse()` が `null`・`enabled()` でない・行がない・`judge()` が `expired` なら、行があれば削除し、cookie を消して偽。`mismatch` なら `revokeAll()`、cookie を消し、`EvoLoginLog::record('remember_token_reused', ユーザー ID, ユーザーの今の名前)`、`evo()->logEvent(0, 2, …, 'Login', ['internalKey' => …])`（値そのものはログに入れない）で偽。`evo()->getUserInfo()` が偽なら行を削除して cookie を消し偽。`managerLoginDenialReason()` が理由を返せば、その理由を記録し、行を削除して cookie を消し偽。`current` なら `rotate()` し、値が返れば `send()`（`null` なら何も送らない）。`previous` なら何も送らない。最後に `EvoManagerLogin::establish($user)`、`$_SESSION['mgrLoginTokenId']`、`EvoLoginLog::record('remember_token', …)` で真。
   - `forget(): void` — `$_SESSION['mgrLoginTokenId']` の行と、cookie のセレクターの行（`internalKey` がログイン中のユーザーのものだけ）を削除し、cookie を消し、セッションのキーを外す。
   - `revokeAll(int $userId): int` — そのユーザーの行をすべて削除する（表がなければ 0）。
   - `sessionStillValid(): bool` — `$_SESSION['mgrLoginTokenId']` がなければ真。あれば、表があり、その ID で `internalKey` が `mgrInternalKey` の行があるときだけ真。
9. `manager/includes/login_log.class.inc.php` の `REASONS` に `'remember_token' => self::RESULT_SUCCESS`（`auth_token` の次）と `'remember_token_reused' => self::RESULT_FAILURE`（`invalid_token` の次）を足す。
10. `manager/includes/backup_manager.class.inc.php`: `logTables()` を `structureOnlyTables()` に変え（呼ぶのは `:57` の 1 か所）、`'manager_login_tokens'` を足す。`assets/docs/backup.md` と `assets/docs/login-history.md` の `logTables()` の記述を直す。
11. 単体テスト: `tests/bootstrap.php` に `cookie_token.class.inc.php` の `require_once` を足し、`tests/Unit/CookieTokenTest.php` を作る（クラスのコメントに #1893）。確かめること: `generate()` の長さと 16 進、2 回呼んで違う値、`parse()` が正しい形だけを受ける（空・配列・区切りなし・大文字・長さ違いは `null`）、`cookieValue()` と `parse()` の往復、`hashValidator()` が 64 文字で元の値と違う、`judge()` の 4 つの結果（期限ちょうど・猶予の 60 秒ちょうどと 61 秒・`prev_validator_hash` が空のとき）、`cookieOptions()` の `httponly`・`samesite`・`secure`（常に真）・`path`・`expires`。
12. 確かめ: 下の実行で、単体テストが 7.4 と 8.5 で通る。

        docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install
        docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
        docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit

コミット案: `refactor(session): 使われていない設定 session.cookie.lifetime と cookieExpiration() を消す`（手順 3 の消す分と手順 4）、`feat(login): ログイン状態を維持するトークンの表・設定・クラスを追加`

### 段階 3: 発行・自動ログイン・取り消しをつなぐ（PR 2 の後半）

1. `manager/includes/accesscontrol-not-mgr.inc.php:126`: `remember_username` のプレースホルダーに、`EvoRememberLogin::enabled()`（`remember_login_days` が 1 以上で https）なら `lang('remember_login')`、そうでなければ今の `lang('remember_username')` を入れる。プレースホルダーの名前は変えない（同梱の 8 つの `login.tpl` と、サイトが作ったログイン画面をそのまま使えるようにする）。
2. `login.processor.functions.php` の `managerLogin()`: `rememberUsername()` のあとに、`input('rememberme')` なら `EvoRememberLogin::issue((int) user('internalKey'))`、そうでなければ `EvoRememberLogin::forget()`（先頭で `require_once MODX_CORE_PATH . 'remember_login.class.inc.php';`）。
3. `document.parser.class.inc.php`: `getSettings()` の `$this->token_auth();` の次の行に `$this->rememberLogin();` を足し、`token_auth()` の後ろに private メソッドを足す。

        private function rememberLogin()
        {
            if (sessionv('mgrValidated') || !is_get()) {
                return;
            }
            if (cookiev('__Secure-' . session_name() . '_remember') === null) {
                return;
            }
            require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
            EvoRememberLogin::attempt();
        }

   cookie の名前は `EvoRememberLogin::cookieName()` と同じ式。クラスを読まずに判定するため、ここにも書く（コメントで正本を指す）。
4. `manager/includes/extenders/ex_managerapi.php` の `refreshMgrPermissions()`: ユーザーの行の確かめ（`:1467-1471`）のあとに、`sessionv('mgrLoginTokenId')` があるときだけ `remember_login.class.inc.php` を読み、`EvoRememberLogin::sessionStillValid()` が偽なら、同じくセッションを破棄して偽を返す。
5. `manager/processors/logout.processor.php`: `session_destroy()` の前に `EvoRememberLogin::forget()`。
6. 全取り消し（`EvoRememberLogin::revokeAll()`）を呼ぶ場所。
   - `save_password.processor.php`: 保存に成功したあと（`OnManagerChangePassword` の前）。自分のセッションは続けるので、`forget()`（このブラウザーの行と cookie を消し、`$_SESSION['mgrLoginTokenId']` を外す）を先に呼んでから `revokeAll()`。
   - `save_user.functions.php` の `updateUser()`: 属性の更新のあと、`$changePassword` が真のとき、または保存した値（`validate()` の `blocked`・`blockeduntil`・`blockedafter` と `failedlogincount`）で `isUserBlockedByAdmin()` が真のとき。自分の分（`$isSelf`）なら、同じく `forget()` を先に呼ぶ（このあと今までどおりログアウトの画面へ進む）。
   - `delete_user.processor.php`: `manager_users` の削除のあと。
7. パスワードの指紋（パスワードを変えたら、ほかの端末で開いている管理画面も切る）: `refreshMgrPermissions()` の SELECT に `mu.password` を足す。セッションに `mgrPasswordStamp` がなければ `substr(hash('sha256', (string) $row['password']), 0, 16)` を入れる。あって違えば、セッションを破棄して偽を返す。自分のパスワードを変えてもログインを続ける `save_password.processor.php` は、保存のあとに新しいハッシュの指紋をセッションに入れ直す（`updateUser()` で自分の分を変えたときも入れ直す。入れ直さないと、そのあとのログアウトの要求が指紋の食い違いで先に破棄され、`logout.processor.php` のイベントと cookie の削除に届かない。2026-12-18 の自己レビューで改めた）。指紋の式は `ManagerAPI::passwordStamp()`（管理画面の要求ごとにトークンのクラスを読まないため、`refreshMgrPermissions()` と同じクラスに置く）。ログインのときには入れず、最初の管理画面の要求で入る（ログインの途中でハッシュを作り直す `updateNewHash()` があっても食い違わない）。
8. docs。
   - 新しい `assets/docs/remember-login.md`（「ログイン状態の維持」）: 何が起きるか（発行・自動のログイン・作り直し・取り消し）、表の列、cookie の名前と属性、設定、盗まれたと判定する条件と起きること、ログイン履歴の理由、イベントを呼ばないこと、表がないとき、スナップショット、範囲外（ウェブユーザー・一覧の画面・知らせ）、登録済みブラウザと共通にする列とクラス。比較の表を書くなら、原文を確かめてから書く。
   - `AGENTS.md` のドキュメントマップに 1 行、`assets/docs/login-history.md`（理由の 2 つ・記録の場所が 3 つになること・「範囲外」の登録済みブラウザの記述）、`method-index.md`、`events-and-plugins.md`（自動のログインはイベントを呼ばない）、`deprecations.md` の「1.4 で消した・変えたもの」に `session.cookie.lifetime`（消した。警告なし。代わりは `remember_login_days`。あわせて `init::cookieExpiration()` と `$_SESSION['modx.mgr.session.cookie.lifetime']`・`['modx.web.session.cookie.lifetime']` も消した。どれも読む処理がなかった）。`global-settings.md` は変えない。
   - `/doc-audit` を通す。
9. 確かめ（「Validation and Acceptance」の段階 2・3 の表、アップデートの確認、下限の版）。

コミット案: `feat(login): ログイン状態を維持するトークンを発行し、セッションが切れたら自動でログインし直す`、`docs(login): ログイン状態の維持の仕組みを remember-login.md に書く`

### 段階 4: セッションが切れても、編集中の画面から保存を続けられる（PR 3）

1. `manager/session_keepalive.php`: 順番を次のようにする。`getSettings()` を最初に呼ぶ（ここで自動のログインが動く）。`mgrValidated` がなければ `{"status":null}`。`tok` が `md5(session_id())` と同じなら今までどおり（`updatePublishStatus()`・`lasthit`・`{"status":"ok"}`）。違っていて、`get_intvar('uid')` が `mgrInternalKey` と同じで、`serverv('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest'` なら、`{"status":"renewed","tok":<md5(session_id())>,"csrf":<getCurrentCsrfToken()>}` を `json_encode()` で返す。ほかは `{"status":null}`。別のユーザーがログインしたブラウザーでは、今までどおり開き直しになる。
2. `manager/media/script/csrf.js`: `EvoCsrf.replaceToken(token)` を足す（`<meta name="csrf-token">` の `content` と、文書の中の `input[name="csrf_token"]` の値をすべて差し替える）。
3. `manager/frames/menu.php`: `#sessTokenInput` の隣に、ログイン中のユーザーの ID を持つ hidden（`id="sessUidInput"`、値は `(int) evo()->getLoginUserID()`）を足し、`keepMeAlive()` が `uid` も送る。応答の扱い: `ok` は何もしない。`renewed` は `#sessTokenInput` と `EvoCsrf.replaceToken()` を更新し、直前に保存が断られていれば知らせを出す。`null` は、未保存の変更（`window.documentDirty`）か開いているモーダルがあれば、開き直さずに 1 回だけ知らせ（`shell_session_lost`）、60 秒ごとの確かめは続ける。どちらもなければ今までどおり `EvoShell.refresh('page')`。`keepMeAlive()` は結果（`ok`・`renewed`・`null`）で解決する Promise を返す。タブが見える状態に戻ったとき（`visibilitychange`）と回線が戻ったとき（`online`）にも呼ぶ（5 秒以内の重ねての呼び出しは省く。メニューの再読込で二重に登録しない。`initMenuState()` の `__menuTimers` と同じ扱い）。
4. `manager/media/script/shell.js`: 保存が `X-Evo-Login: required`（`:783-787`）か CSRF の 403（`:855-858`）で断られたとき、`keepMeAlive()` を呼び、`renewed` なら `shell_session_renewed`、ほかは今のキーの文を `reportFailedPost()` に渡す。`keepMeAlive` がないとき（シェルの外の画面）は今までどおり。
5. 言語ファイル（`ja.php`・`en.php`）と `manager/actions/header.inc.php:72-73` の受け渡し。
   - `shell_session_renewed`: 「ログインし直しました。もう一度保存してください。」
   - `shell_session_lost`: 「セッションが切れました。入力した内容はこの画面に残っています。別のタブで管理画面にログインしてからこの画面に戻ると、保存できます。」
   - `shell_session_expired` を「セッションが切れたため、保存できませんでした。入力した内容はこの画面に残っています。別のタブで管理画面にログインしてからこの画面に戻り、もう一度保存してください。」に、`shell_save_rejected` を同じ案内（「コピーして開き直す」をやめる）に直す。
6. docs: `assets/docs/manager-shell.md` の、セッション切れの扱いの記述を直す。`remember-login.md` に、開いている画面がどう戻るかを足す。
7. 確かめ（「Validation and Acceptance」の段階 4 の表。Playwright）。

コミット案: `feat(manager): セッションが切れてログインし直したあと、開いていた画面から保存を続けられるようにする`

### 段階 5: セッションの寿命をサーバーの既定に戻す（PR 4）

1. `manager/includes/initialize.functions.inc.php`: `session_cookie_params()` の `lifetime` を `0` にする。`session_set_cookie_params()` の `ini_set('session.gc_maxlifetime', …)` とその上のコメント（`:78-80`）を消す。
2. `index.php:101` と `:103-106`（`else` の枝ごと）、`manager/includes/conditional_get.inc.php:21` と `:23-26` の `ini_set('session.gc_maxlifetime', …)` を消す。`session_set_cookie_params($site_cookie_params)` は残す。
3. docs。
   - `assets/docs/cache-mechanism.md:43`・`:47`: 寿命を cookie はブラウザーを閉じるまで、サーバー側はサーバーの `session.gc_maxlifetime` のまま、に直す。
   - `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に「セッションの寿命」を足す: 1.3 だけが 30 日に延ばしていたこと、戻したあとの動き、長くしたいサイトはサーバーの PHP の設定（php.ini・`.user.ini` など）で `session.gc_maxlifetime` を決めること（`extra.config.php` の `ini_set()` は、早い返しの経路では読まれないので効かない）。
   - `assets/docs/remember-login.md` に、チェックなしの人がいつログアウトされるかを足す。`core-issues.md` は変えない。
4. 確かめ（「Validation and Acceptance」の段階 5 の表、アップデートの確認）。

コミット案: `fix(session): session.gc_maxlifetime の書き換えをやめ、セッションの寿命をサーバーの既定に戻す`

告知に書くこと（PR 4 の本文に材料として残す。アップデートの手順は公式ドキュメントへ案内し、ここに書かない）: チェックを付けると 30 日ログインしたままになり、付けないと 1.2 までと同じくブラウザーを閉じるか使わない時間が続くとログアウトされること、アップデートのあと 1 回ログインし直すことがあること、控えはハッシュだけで、使うたびに作り直し、パスワードの変更で全端末の分が無効になること、セッションのファイルがたまらなくなること。

## Validation and Acceptance

環境: `<env> docker compose -f compose.yml -f .github/validation/compose.validation.yml up -d --build`、`<env> NODE_PATH=<work>/pw/node_modules node .github/validation/setup-site.js --sample --editor`、`<env> NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js`（全 PASS）のあとで行う。管理者は `admin` / `Passw0rd!2026`（`.github/validation/lib.js`）。管理画面への curl には必ず `-H 'Accept-Language: ja'` を付ける。パスワードを間違え続けると一時ロックされるので、ケースの間に `user_attributes` の `failedlogincount`・`blockeduntil` を 0 に戻す。

共通の道具（`J=<work>/cj.txt`、`B=http://127.0.0.6`）:

    # ログイン（チェックあり）。302 と Set-Cookie を見る
    rm -f $J; curl -s -c $J -b $J -o /dev/null -D - -H 'Accept-Language: ja' \
      --data-urlencode 'username=admin' --data-urlencode 'password=Passw0rd!2026' --data-urlencode 'rememberme=1' \
      $B/manager/processors/login.processor.php | grep -i -E '^(HTTP|location|set-cookie)'
    # トークンの cookie だけを取り出す（セッションの cookie を持たない要求を作る）
    R=$(awk '$6 ~ /_remember$/ {print $6"="$7}' $J)
    # ログイン済みかどうか（X-Evo-Login: required が出れば未ログイン）
    curl -s -o /dev/null -D - -H 'Accept-Language: ja' -H 'X-Requested-With: XMLHttpRequest' -H "Cookie: $R" $B/manager/ | grep -i -E '^(HTTP|x-evo-login|set-cookie)'
    # サーバー側のセッションのファイルを消す（GC で消えた状態を作る）
    S=$(awk '$6 ~ /^evo/ && $6 !~ /_remember$/ {print $7}' $J)
    docker exec evo-validate-1893-app sh -c "rm -f \$(php -r 'echo session_save_path() ?: sys_get_temp_dir();')/sess_$S"
    # 行とログイン履歴
    docker exec evo-validate-1893-app php evo.php db:query "SELECT id, internalKey, CHAR_LENGTH(selector) s, CHAR_LENGTH(validator_hash) h, expires_at-created_at life, rotated_at FROM modx_manager_login_tokens"
    docker exec evo-validate-1893-app php evo.php login:history --limit=3

段階 1（main と同じであること。同じ手順を main とブランチで行い、表にして PR に書く）:

| 経路 | 見るもの | 期待 |
| --- | --- | --- |
| フォームのログイン（`rememberme=1`） | セッションのファイルのキーの一覧（`docker exec … cat …/sess_<id>`）、`user_attributes` の `logincount`・`sessionid`・`failedlogincount`、`Set-Cookie` の `modx_remember_manager`（値・期限・属性） | main と同じ（時刻と ID の値を除く） |
| フォームのログイン（`rememberme` なし） | 同じ。`modx_remember_manager` は過去の期限 | main と同じ |
| `auth_token`（`user_settings` に `auth_token` の行を入れ、`$B/manager/?auth_token=<値>&rememberme=1` と、公開側の `$B/?auth_token=<値>`） | 同じ | main と同じ |
| `auth_token`（`rememberme` なし） | `Set-Cookie` の `modx_remember_manager` | 期限が過去で、ブラウザーから消える点は main と同じ。値の書き方だけが変わる（main はユーザー名を入れたまま過去の期限、ブランチは空の値。フォームのログインの書き方にそろう） |
| ブロック中のユーザーの `auth_token` | ログインしない。ログイン履歴に `blocked` | main と同じ |
| `smoke.js` | 全 PASS | main と同じ |

段階 2・3:

| 操作 | 見るもの | 期待 |
| --- | --- | --- |
| ログイン画面を開く | `curl -s -H 'Accept-Language: ja' $B/manager/` | 「ログイン状態を維持する」が出る。`remember_login_days` を 0 にする（`REPLACE INTO modx_system_settings …` のあと `php evo.php cache:clear`）と「ログイン名を記憶する」 |
| チェックありでログイン | `Set-Cookie`、表 | `evo…_remember=<24 文字>.<64 文字>`、`path=/manager/`、`HttpOnly`、`SameSite=Lax`、期限は 30 日後。行が 1 つ（`s`=24、`h`=64、`life`=2592000）。cookie のバリデーターと `validator_hash` は違う値 |
| チェックなしでログイン | 同じ | トークンの cookie は出ない（あれば消す `Set-Cookie`）。行は増えない |
| セッションの cookie なしで `GET /manager/`（`$R` だけ） | ヘッダー、表、ログイン履歴 | `X-Evo-Login` が出ない。新しいセッションの cookie と、同じセレクターでバリデーターの違うトークンの cookie。`validator_hash` が変わり `rotated_at` が入る。履歴に成功 `remember_token` |
| セッションのファイルを消して、cookie のファイルごと `GET /manager/` | 同じ | 同じ（ログインが戻る） |
| 上の直後（60 秒以内）に、作り直す前の `$R` でもう一度 | ヘッダー、表 | ログインが戻る。トークンの cookie は送られない。行は残る |
| 作り直す前の `$R` を、61 秒待ってから送る（`sleep 61`） | ヘッダー、表、履歴、`php evo.php log:search "remember" --level=warning --limit=5` | `X-Evo-Login: required`。トークンの cookie を消す `Set-Cookie`。そのユーザーの行が 0。履歴に失敗 `remember_token_reused`。システムログに警告。作り直したあとの cookie で入ったセッションも、次の `GET /manager/` でログイン画面になる |
| ログインし直して、発行したばかりの（まだ使っていない）`$R` で 5 本同時（`seq 5 \| xargs -P5 -I{} curl …`） | ヘッダー、表、履歴 | 5 本とも `X-Evo-Login` が出ない。トークンの cookie を送るのは 1 本だけ。行は残る。`remember_token_reused` が 0 件 |
| `$R` だけで POST（`curl -X POST -H 'X-Requested-With: XMLHttpRequest' -H "Cookie: $R" -d 'a=5' $B/manager/index.php`） | ヘッダー、表 | `X-Evo-Login: required`。行は変わらない（作り直さない） |
| 形の違う値・DB にないセレクター・期限切れ（`UPDATE … SET expires_at=1`） | ヘッダー、表、履歴 | 未ログイン。cookie を消す。期限切れの行は消える。履歴は増えない |
| ログアウト（管理画面から） | 表、`Set-Cookie` | そのブラウザーの行だけ消える（別の cookie のファイルでログインした 2 つ目の行は残る）。トークンの cookie を消す |
| パスワードを変える（`a=28` と、別の管理者がユーザーの編集画面から） | 表 | そのユーザーの行が 0。ほかの cookie のファイルのセッションは、次の `GET /manager/` でログイン画面。変えた本人のセッションは続く |
| ユーザーをブロックする・削除する | 表、`$R` での `GET /manager/` | 行が 0。未ログイン。ブロックを外しても戻らない |
| `allowed_ip` を別の IP にしたユーザーの `$R` | ヘッダー、履歴 | 未ログイン。履歴に `ip_denied`。行は消える |
| 公開側の `GET /`（cookie のファイルごと） | 要求のヘッダー（`curl -v`） | トークンの cookie は送られない（`path`）。応答は main と同じ |
| チェックありでログインしたあと、表の名前を一時的に変える（`RENAME TABLE modx_manager_login_tokens TO modx_manager_login_tokens_x`）→ 同じ cookie のファイルで `GET /manager/` → `$R` だけで `GET /manager/` → チェックありでログインし直す | ヘッダー、システムログ | 1 つ目はログイン画面（セッションが破棄される。エラーの画面にならない）。2 つ目は未ログインで、cookie は消されない。ログインはでき、発行を飛ばした警告が 1 件。確かめたあと名前を戻す |
| スナップショット（`php evo.php db:snapshot`） | ファイル | `CREATE TABLE IF NOT EXISTS \`modx_manager_login_tokens\`` があり、この表の `INSERT` がない |
| 単体テスト | 段階 2 の手順 12 | 7.4・8.5 とも通る |

段階 4（Playwright。`.github/validation/lib.js` の `login()` を使い、スクリプトは `<work>` に置く）:

| 操作 | 期待 |
| --- | --- |
| チェックありでログインし、リソースの編集画面でタイトルを書き換える。サーバーのセッションのファイルを消す。タブを隠して戻す（`visibilitychange`）か 60 秒待つ。保存を押す | 画面は開き直されない。保存が通り、DB の `pagetitle` が変わる。`<meta name="csrf-token">` の値が前と違う |
| 同じ準備で、ファイルを消した直後（keepalive の前）に保存を押す | 画面と入力は残り、「ログインし直しました。もう一度保存してください。」が出る。もう一度押すと保存が通る |
| チェックなしでログインし、編集中にセッションのファイルを消して 60 秒待つ | 開き直されず、「セッションが切れました。…」が 1 回出る。入力は残る。別のタブ（同じブラウザーの文脈）で同じユーザーとしてログインし、元のタブに戻って保存すると通る |
| 同じ準備で、別のタブで別のユーザー（`--editor` のユーザー）としてログインして戻る | 知らせは残り、保存は通らない（入力は残る） |
| 未保存の変更がない画面でセッションが切れる | 今までどおり、管理画面が開き直されてログイン画面になる |
| `smoke.js` | 全 PASS |

段階 5:

| 操作 | 見るもの | 期待 |
| --- | --- | --- |
| 関数の確かめ | `docker exec evo-validate-1893-app php -r 'define("MODX_BASE_URL","/"); require "manager/includes/helpers.php"; require "manager/includes/initialize.functions.inc.php"; init::session_set_cookie_params(); echo ini_get("session.gc_maxlifetime"), "\n";'` | イメージの既定（`1440`）。main は `2592000` |
| 公開側の初回の要求（フォームのあるページなど、セッションに書くページ） | `Set-Cookie` | セッションの cookie に `expires`・`Max-Age` がない。`HttpOnly`・`SameSite=Lax` は付く |
| キャッシュ方式 2・条件付き GET を有効にして、公開側とログイン | `temp/cache/basicConfig.php`、`Set-Cookie` | `$site_cookie_params` の `lifetime` が 0。早い返しの経路でも属性が同じ |
| チェックありでログインし、セッションのファイルを消す | 段階 3 と同じ | ログインが戻る |
| チェックなしでログインし、セッションのファイルを消す | `GET /manager/` | ログイン画面 |
| `grep -rn "gc_maxlifetime\|cookieExpiration\|session.cookie.lifetime" --include=*.php index.php manager assets install \| grep -v /migrations/` | 出力 | 0 件（設定の行を消すマイグレーションだけが名前を持つ） |
| `smoke.js`、単体テスト | | 全 PASS |

アップデートの確認（PR 2 と PR 4。`references/upgrade-fixtures.md` の「古い版のコードから上げる」）:

- 1.3.0J を入れた環境に、このブランチを上書きする（`overlay`）。上書きの直後（アップデーターの前）: 管理者がチェックありでログインでき、アップデーターへ送られる（表がなくても止まらない。警告が 1 件）。
- アップデーターを最後まで通したあと: `php evo.php db:describe manager_login_tokens` で表がある。`SELECT * FROM modx_system_settings WHERE setting_name='session.cookie.lifetime'` が 0 行。システムログに `Removing retired setting session.cookie.lifetime`。もう一度ログインすると行ができる。
- 同じ確認を `php evo.php migrate` でも行う（`manager/includes/cli/README.md`）。
- スキーマのそろい: `<env> EVO_WORK_DIR=<work> bash .github/validation/ci-upgrade.sh` が全タグで違いなし。
- PR 4: アップデーターを通している管理者のセッションは切れない。アップデーターのあとの `basicConfig.php` の `lifetime` が 0。

下限の版（PR 2 と PR 4）:

- PHP 7.4: `references/environment.md` の「ほかの PHP の版で検証するとき」で立て、段階 3 の表のうち発行・自動のログイン・作り直し・全取り消しを通す。
- MySQL 5.7: `EVO_DB_IMAGE=mysql:5.7` で立て直し、新規インストールで `SHOW CREATE TABLE modx_manager_login_tokens` に UNIQUE と 2 つの索引がある。作り直しの `UPDATE` で `getAffectedRows()` が 1 と 0 に分かれる（5 本同時のケース）。

完了の条件（利用者から見える動き）: チェックを付けてログインした人は、ブラウザーを閉じても、何日か空けても、30 日以内なら管理画面が開く。付けない人は、ブラウザーを閉じるか長く使わないとログイン画面になる。パスワードを変えると、ほかのパソコンはログイン画面になる。編集中にセッションが切れても、入力した内容を残したまま保存できる。公開側を閲覧しても、セッションのファイルが 30 日残らない。

実装と検証が終わったら「ExecPlan の実装と検証が完了した」と告げ、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」に進む。

## Idempotence and Recovery

- 表は `CREATE TABLE IF NOT EXISTS`、マイグレーションは行があるときだけ消すので、アップデーターと `migrate` は何度流しても同じ結果になる。
- 各段階は単独で戻せる。PR 2 を戻すと、表と cookie が残る（表はどのコードも読まず、cookie は期限で消える。害はない）。消した設定 `session.cookie.lifetime` の行は戻らないが、読む処理がもともとない。PR 4 だけを戻すと、寿命が 30 日に戻る（トークンはそのまま働く）。
- 途中で止めたときは、Progress の最後の完了した段階から再開する。段階 2 だけが入った状態は、どこからも呼ばれないコードで、動きは変わらない。
- 検証環境で行を作り直したいときは `php evo.php db:query "TRUNCATE modx_manager_login_tokens"`。一時ロックは `UPDATE modx_user_attributes SET failedlogincount=0, blockeduntil=0`。設定を戻すときは `DELETE FROM modx_system_settings WHERE setting_name='remember_login_days'` のあと `php evo.php cache:clear`。
- 片付けは `references/environment.md` の「後片付け」。ほかのセッションの環境（別の `EVO_VALIDATE_NAME`）は止めない。
- (2026-12-18、段階 4) `__Secure-` の cookie は https でしか受け付けられないので、画面の確かめ（Playwright）は、Node の TLS の中継（`https://localhost:8443` → 検証環境）と `fixed_site_url` の書き換え、Chromium の `--host-resolver-rules` で行った。curl の確かめは `Cookie:` ヘッダーで送り、Apache に `X-Fake-Https` で `HTTPS=on` を立てる上書きの compose を重ねた。
- (2026-12-18、段階 4) keepalive の失敗を 3 つに分けた。`{"status":null}`（セッションなし）だけを開き直し・知らせの対象にし、HTTP エラー・空や JSON でない応答は通信の失敗（`'error'`）として何もしない（main も HTTP エラーでは何もしなかった）。
- (2026-12-18、段階 4) 未保存の印（`documentDirty`）は `change` で立つので、フォーカス中の欄の入力はまだ印にならない。開き直すかを決めるときだけ `EvoShell.hasUnsavedWork()` が、印・モーダル・ダイアログが無いときに限って欄を確定（blur）させて見直す（印があるときに blur すると、60 秒ごとにキャレットや IME の変換が切れる）。
- (2026-12-18、段階 4) JS の設定に写した CSRF トークン（TinyMCE 7 の貼り付け画像のアップロード、ファイルブラウザーの `api.js`）は、ログインが戻ると古くなる。送る時点で `EvoCsrf.token()` を読む。ファイルブラウザーの単独の窓（csrf.js を読まない）は、今までどおり開き直しが要る。TinyMCE 7 の `manifest.json` の version は、本体のファイル（`plugin.php`）が変わらないので上げない（上げるとアップデーターが無効の控えの行を増やす）。
- (2026-12-18、段階 4) 残した低い点（PR 3 の備考）: 自動のログイン直後から次の keepalive までの最長 60 秒は meta のトークンが古い／403 の直後のごく短い二度押し／保存の応答待ちの間に切れたときの判定／知らせを閉じたあとカーソルが欄に戻らない／`establish()` のあと次の要求でセッション ID がもう 1 回作り直される（main と同じ）。
- (2026-12-18、段階 5) 「寿命を戻すと 1.2 までと同じ動き」は正確でなかった。1.2.6J もセッションの cookie は 30 日で（`initialize.functions.inc.php` の 61 行目）、1.3 だけだったのはサーバー側の `gc_maxlifetime` の書き換え。cookie をブラウザーを閉じるまでにするのは 1.4 で初めての動き。決まったことの 6 の動き（チェックなしはブラウザーを閉じるとログアウト）は変えず、`deprecations.md` を事実に合わせた。サーバーの `gc_maxlifetime` を長くしていたサイトでは、1.2 まではブラウザーを閉じてもログインが残っていた。
- (2026-12-18、段階 5) セッションを始めたあとの `ini_set('session.*')` は false を返して効かない（PHP 7.4・8.5 で確かめた）。`extra.config.php` は通常の経路でもセッションのあとに読まれるので、ここでの寿命の設定は効かない。
- (2026-12-18、段階 5) 既存のサイトの `basicConfig.php` に残った古い `lifetime`（30 日）は、アップデーター（最後にキャッシュを作り直す）・`cache:clear`・サイトのリフレッシュ・文書や設定の保存で 0 になる。公開側の閲覧やログインだけでは直らないが、サーバー側は既定で消えるので実害はない。

## Artifacts and Notes

- Issue: #1893
- ブランチ: `feat/1893-remember-login-token`（`gh issue develop` で Issue に紐づけ済み。計画の記録と作業はこのブランチで行い、最後の PR 4 はこのブランチから出す）。紐づいたブランチの PR は本文が `Refs` でもマージで Issue を閉じるので、PR 1〜3 は紐づけないブランチ（`git push origin HEAD:refs/heads/<名前>` で作る）から出す
- PR 1（段階 1）: #2291、ブランチ `refactor/1893-manager-login`（base main）
- PR 2（段階 2・3）: #2302、ブランチ `feat/1893-remember-login-core`（PR 1 のマージ前なので base は `refactor/1893-manager-login`。マージ後に main へ切り替える）
- PR 3（段階 4）: #2304、ブランチ `feat/1893-remember-login-resume`（base は `feat/1893-remember-login-core`。前の PR のマージ後に切り替える）
- PR 4（段階 5）: #2305、ブランチ `feat/1893-remember-login-token`（Issue に紐づいたブランチ。`Closes #1893`。base は `feat/1893-remember-login-resume`。前の PR のマージ後に main へ切り替える）
- 本人の判断: Issue #1893 のコメント（2026-12-17）。この計画の Decision Log の「決まったこと」と同じ内容
- 関係する Issue: #1892（閉）、#482、#1750（閉）、#2236（閉）
- 関係する計画: `.agent/plans/archive/2026-12-19-manager-login-history.md`（Decision Log の「#1893 との共通の作り」。この計画の Decision Log で決めた）
- 想定する PR とコミット: 各段階の「コミット案」。PR 1（段階 1、`Refs #1893`）、PR 2（段階 2・3、`Refs #1893`）、PR 3（段階 4、`Refs #1893`）、PR 4（段階 5、`Closes #1893`）
- 新しいファイル: `manager/includes/manager_login.class.inc.php`、`cookie_token.class.inc.php`、`remember_login.class.inc.php`、`manager/includes/migrations/<日時>_retire_session_cookie_lifetime_setting.php`、`tests/Unit/CookieTokenTest.php`、`assets/docs/remember-login.md`
- 範囲外（要るときは別の Issue）: ウェブユーザーのトークン（決まったことの 4）、トークンの一覧・個別の取り消しの画面と CLI、盗まれたと判定したときの本人への知らせ、登録済みブラウザ（表・cookie・`browser_id`）、`auth_token` の仕組みの作り直し、cookie を持ってきたが中身のないセッション（サーバー側で消えたあとの再訪）の扱い（今と同じく残る。寿命を戻したあとは 24 分ほどで消える）

## Interfaces and Dependencies

- 新しい表 `{prefix}manager_login_tokens`（`install/sql/create_tables.sql`、`EvoMigrator::coreTables()`）。
- 新しい設定 `remember_login_days`（既定 `30`、`0` で機能を止める）。消す設定 `session.cookie.lifetime`。
- 新しい cookie `<セッション名>_remember`（`path` は `<MODX_BASE_URL>manager/`）。今ある cookie `modx_remember_manager`（ログイン名）は変えない。
- 新しいセッションの値 `mgrLoginTokenId`（トークンの行の ID）、`mgrPasswordStamp`（パスワードのハッシュの指紋）。消すセッションの値 `modx.mgr.session.cookie.lifetime`・`modx.web.session.cookie.lifetime`。
- `EvoLoginLog::REASONS` に `remember_token`・`remember_token_reused`。
- クラス（PHP 7.4）:

        class EvoManagerLogin   // manager/includes/manager_login.class.inc.php
            public static function establish(array $user): void
            public static function rememberUsername(string $username, bool $remember): void

        class EvoCookieToken    // manager/includes/cookie_token.class.inc.php
            const GRACE_SECONDS = 60;
            public function __construct(string $table, string $cookieName, string $cookiePath)
            // DB・cookie・$modx に触れない（単体テストの対象）
            public static function generate(): array                  // ['selector' => 24 文字, 'validator' => 64 文字]
            public static function hashValidator(string $validator): string
            public static function cookieValue(string $selector, string $validator): string
            public static function parse($value): ?array
            public static function judge(array $row, string $validator, int $now): string   // current / previous / mismatch / expired
            public static function cookieOptions(int $expires, string $path): array   // secure は常に真
            // DB
            public function tableReady(): bool
            public function issue(int $userId, int $expiresAt): array // ['id' => int, 'cookie' => string]
            public function find(string $selector): ?array
            public function rotate(array $row): ?string
            public function exists(int $id, int $userId): bool
            public function delete(int $id): void
            public function deleteAllFor(int $userId): int
            public function prune(?int $now = null): int
            // cookie
            public function presented(): ?string
            public function send(string $value, int $expires): void
            public function clear(): void

        class EvoRememberLogin  // manager/includes/remember_login.class.inc.php
            const TABLE = '[+prefix+]manager_login_tokens';
            public static function cookieName(): string              // '__Secure-' . session_name() . '_remember'
            public static function days(): int
            public static function enabled(): bool                   // remember_login_days >= 1 かつ init::is_ssl()
            public static function issue(int $userId): bool
            public static function attempt(): bool
            public static function forget(): void
            public static function revokeAll(int $userId): int
            public static function sessionStillValid(): bool

- `session_keepalive.php` の応答に `{"status":"renewed","tok":…,"csrf":…}` が増える。要求に `uid` が増える。JS に `EvoCsrf.replaceToken()`。
- プラグインのイベント: 足さない。自動のログインでは `OnBeforeManagerLogin`・`OnManagerAuthentication`・`OnManagerLogin` を呼ばない。ログアウトの `OnBeforeManagerLogout`・`OnManagerLogout`、パスワードの `OnManagerChangePassword` は今までどおり。
- 使う既存の部品: `managerLoginDenialReason()`・`isUserBlockedByAdmin()`・`fit_text()`・`user_agent()`・`request_time()`（`helpers.php`）、`EvoLoginLog::record()`、`EvoMigrationHelper::hasSetting()`・`deleteSetting()`・`log()`、`ManagerAPI::refreshMgrPermissions()`、`getCurrentCsrfToken()`（`csrf_token.php`）、`EvoShell` の `reportFailedPost()`（`shell.js`）。
- 外部の依存: なし（PHP の `random_bytes()`・`hash()`・`hash_equals()`・`setcookie()` の配列の引数。どれも PHP 7.4 にある）。
