# ExecPlan: API を有効にする設定と、トークンによる認証

## Purpose / Big Picture

API（`/api/v1/…`。`assets/docs/api.md`）を、サイトの管理者が有効にしたときだけ応答させる（M1。済み）。続けて、外部のプログラムが管理画面のユーザーとして API を使うためのトークンを、自分のプロフィールか CLI で発行・取り消しできるようにする（M2）。M2 が終わると、トークンを付けた `GET /api/v1/me` が発行した人の ID とユーザー名を返す。記事を書く API（#676）はこの上に作る。

## Progress

- [x] (2026-12-29) M1: 有効・無効の設定、メンテナンス中の 503
- [x] (2026-12-30) M2 の設計（この計画の Concrete Steps まで）
- [x] (2026-12-30) M2: トークンの発行・取り消し・照合（1 つの PR）

## Surprises & Discoveries

- PHP を FPM で動かす Apache では、`Authorization` ヘッダーが PHP に届かない。`.htaccess` の規則に `E=HTTP_AUTHORIZATION:%{HTTP:Authorization}` を付けると、`REDIRECT_HTTP_AUTHORIZATION` で届く（`httpd:2.4` と `php:8.4-fpm` で確かめた）。`/api.php?route=…` で直接開いたときは届かない。API のための規則を `.htaccess` に足さないと決めたので（#671）、M2 では、サーバーの設定が無くても届く `X-Api-Token` でも受け取る
- 今ある `bearer_token`（`DocumentParser::verifyBearerToken()`）は、メンテナンス中のサイトを書き出すための使い捨ての合言葉で、10 分で切れ、サイトに 1 つしか無い

検証で分かったこと（2026-12-30）:

- M2 の作業中に main に入った `php evo.php user:password`（#2544）は、API トークンを取り消さなかった。main を取り込んでそろえた。パスワードを変える入口を足すときは、`EvoRememberLogin::revokeAll()` と `EvoApiToken::revokeAll()` の両方を呼ぶ
- `httpd:2.4` と `php:8.4-fpm` では、同梱の `.htaccess` のままだと、`/api/v1/me` でも `Authorization` は届かない。`X-Api-Token` は届く

M2 の調査（2026-12-30。コードを読んで確かめた。動かして確かめるのは Concrete Steps の M2-1 と M2-4）:

- 権限の判定は、どれも `$_SESSION` の配列を読む。`hasPermission()`（と、それを呼ぶ `manager()->can()`・`isAdmin()`）は `mgrPermissions`、文書グループは `mgrDocgroups`、`canEditRole()` は `mgrRole`。PHP のセッションが始まっているかは見ない
- `getLoginUserID()` は、引数が無いと、管理画面として動いているとき（`isBackend()`。定数 `IN_MANAGER_MODE` が `'true'`）だけ管理ユーザーの ID を返す。`DocAPI` の作成者・更新者・公開者も、操作ログも、`canPublishDocument()` もこれを使う。API は公開側の扱いなので、`$_SESSION` を埋めるだけでは false になる
- `allowed_parents` は `$_SESSION` でなく `config()` の値。`getSettings()` が、ログイン中のユーザーの設定（`user_settings`）を重ねたときだけ入る。`$_SESSION` を埋めたあとに設定を読み直さないと「制限なし」になり、許可していない場所まで扱える
- 今の `api.php` は、`initialize.inc.php` の `startCMSSession()` でセッションを始める。管理画面の cookie が付いた要求は、ログイン中として動く。`getSettings()` の `token_auth()` も通るので、URL の `auth_token` でもログインが成り立つ
- 今の応答の `Cache-Control: no-store` は、PHP のセッションの既定（`session.cache_limiter`）が付けている。セッションを始めなくすると消えるので、`api.php` が自分で付ける
- `getSettings()` を同じ要求の中で読み直す例は、すでにある（`save_user.functions.php`）
- `managerLoginDenialReason()` は、失敗回数による一時ロックのときも止め、しかも IP と曜日を見る前に返す。このままトークンに使うと、他人がログインに何度も失敗するだけで、その人の API を止められる
- `IN_MANAGER_MODE` が `'true'` のとき、キャッシュのファイルに書けない失敗は HTML で終わる（`cache_sync.class.php` の `cache_put_contents()`）。キャッシュを消す #676 で扱う

## Decision Log

- 2026-12-29 / 本人 / API は初めは無効にする。アップデートしただけのサイトに、新しい入口を開かない
- 2026-12-29 / 本人 / 管理画面の URL の変更（#672・#673）より API を先に進める
- 2026-12-29 / Claude / メンテナンス中は、管理画面にログインしていても 503 にする。セッションで結果が変わると、使う側が動きを確かめにくい
- 2026-12-29 / Claude / `bearer_token` とはまとめない。期限・数・誰の権限で動くかが違う
- 2026-12-29 / Claude / 管理画面のセッションは、API の認証に使わない。使う画面が無く、別のサイトからの送信を防ぐ仕組みが余分に要る
- 2026-12-29 / Claude / 時刻と使い捨ての値による再送の防止、独自の署名（`X-EVO-*`）は作らない。HTTPS の上のトークンで足り、使う側の手間が増える
- 2026-12-29 / Claude / 回数の制限は、読む API には付けない。公開側のページと同じ負荷で、ページにも制限は無い。トークンの照合の失敗だけを M2 で扱う（下の 2026-12-30 で、作らないと決めた）
- 2026-12-30 / 本人 / トークンでできることは、発行したユーザーの権限と同じ。読み取り専用などの範囲の指定は作らない。絞りたいときは、権限の少ない専用のユーザーを作る
- 2026-12-30 / 本人 / 期限は、発行するときに 30 日・90 日・1 年・無期限から選ぶ。初期値は 1 年。一覧に期限を出す
- 2026-12-30 / 本人 / 発行できるのは、新しい権限「API トークンの発行」を持つロールだけ。初めは管理者だけが持つ。持つ人は、自分のプロフィールで自分の分を発行・取り消しする。DB にトークンの表を 1 つ足す
- 2026-12-30 / Claude / 認証した要求は「セッションの無い、管理画面の要求」として動かす。PHP のセッションは始めず、`$_SESSION` をその要求の中だけの配列として埋め、`IN_MANAGER_MODE` を `'true'` にして、設定を読み直す。権限・文書グループ・許可するリソース・作成者の記録が、管理画面と同じコードのまま同じ答えになる。`hasPermission()` などにユーザーを引数で渡す案は、判定を使うすべての場所に手が入り、渡し忘れが「制限なし」になるのでやめた。`getLoginUserID()` だけを変える案は、`isBackend()` で分かれるほかの判定（文書の取得・文書グループ）が公開側のまま残るのでやめた
- 2026-12-30 / Claude / 認証が要らないルートは、トークンが付いていても見ない。公開の API（#675）の答えが、トークンの有無で変わらないようにする
- 2026-12-30 / Claude / 両方のヘッダーが届いたら `X-Api-Token` だけを使い、合わなくても `Authorization` は試さない。Basic 認証を掛けたサイトでは `Authorization` がそちらに使われる。順は `verifyBearerToken()` と同じ
- 2026-12-30 / Claude / 値の生成・形・ハッシュは `EvoCookieToken` の static メソッドを使う。`judge()` は、期限の 0 を期限切れとみなし、作り直す直前の値も受けるので使わない
- 2026-12-30 / Claude / 照合では、ブロックと有効期間に加えて、ユーザーごとのログインの制限（`allowed_ip`・`allowed_days`）も見る。見ないと、トークンがその制限の抜け道になる。失敗回数による一時ロックでは止めない（開いている管理画面を切らないのと同じ。止めると、他人が API を止められる）
- 2026-12-30 / Claude / 失敗は、どの理由でも同じ 401 にする。期限切れやブロックを外から見分けさせない。使う人は、一覧の期限と `api.md` の原因の表で確かめる
- 2026-12-30 / Claude / 照合の失敗の回数制限は作らず、ログにも残さない。確かめる値は 256 ビットの乱数で、総当たりでは当たらない。記録すると、でたらめな値を送り続けるだけでログがあふれる。発行と取り消しは操作ログに残す
- 2026-12-30 / Claude / パスワードを変えたら、その人のトークンをすべて消す。remember-login と同じで、「パスワードを変えれば、ほかで使われている分は止まる」という今の約束を保つ。乗っ取った人が発行したトークンを残さない。連携は発行し直しになるので、画面とドキュメントに書く
- 2026-12-30 / Claude / ブロックではトークンを消さない（remember-login は消す）。照合のたびにブロックを見るので、すぐ止まる。日付で始まるブロックには消すきっかけの処理が無く、結局この確かめが要る。解除すれば連携も戻る
- 2026-12-30 / Claude / 権限を外したロールのトークンも消さない。照合が 401 にし、権限を戻せばまた使える
- 2026-12-30 / Claude / 最後に使った日時は、前の記録から 1 時間以上たったときだけ書く。使われているかを見分けるための値で、要求のたびに書くと読むだけの API でも DB に書き込みが出る
- 2026-12-30 / Claude / 期限の切れた行は自動で消さない。連携が止まった理由を一覧で確かめられるようにする。行は人が発行した分しか増えない
- 2026-12-30 / Claude / 画面は、プロフィールの上のボタンから開く別の画面にする（「パスワード変更」a=28 と同じ形）。プロフィールは全体が 1 つのフォームなので、中に置くと、発行のときに入力中の内容が残る・消えるの扱いが要る
- 2026-12-30 / Claude / 発行した値は、発行の処理の JSON の応答で返し、ダイアログに 1 度だけ出す。セッションに控えて次の画面で出す形は、値がセッションのファイルに残るのでやめた
- 2026-12-30 / Claude / 権限 `issue_api_token` は `change_password` を要る（`PERMISSION_DEPENDENCIES`）。プロフィールの画面を開く権限が無いと、発行も取り消しもできないため
- 2026-12-30 / Claude / M2 は 1 つの PR にする。照合だけ・画面だけでは使えず、分けても単独で確かめられない

## Outcomes & Retrospective

API を有効にする設定と、トークンによる認証ができた。使い方と 401 の原因は `assets/docs/api.md`。認証が要るルートは `EvoApiRouter::addAuthenticated()` で足し、その中では管理画面と同じ権限の判定を使える。#676 はこの上に作る。

## Context and Orientation

- `api.php`: 入口。設定を見て、ルートを選んで JSON を返す
- `manager/includes/api_router.class.inc.php`・`api_routes.inc.php`: 振り分けとルートの一覧。振り分けは DB・`$modx` に触れない
- `manager/includes/initialize.inc.php`: 起動の処理。最後にセッションを始める
- `manager/includes/traits/document.parser.auth-user.trait.php`: `hasPermission()`・`getLoginUserID()`・`token_auth()`・`rememberLogin()`・`getAuthorizationHeader()`
- `manager/includes/traits/document.parser.cache-config.trait.php`: `getSettings()`（ユーザーごとの設定を重ねる）
- `manager/includes/manager_login.class.inc.php`: ログインの成立（`$_SESSION` の組み立てと、ログイン回数の更新）
- `manager/includes/cookie_token.class.inc.php`・`remember_login.class.inc.php`: ログイン状態の維持のトークン（`assets/docs/remember-login.md`）
- トークン: 外部のプログラムがパスワードの代わりに送る、長い乱数の値。形は「セレクター（行を引く値。24 文字）.バリデーター（確かめる値。64 文字）」で、DB にはバリデーターの SHA-256 だけを置く

## Plan of Work

M1 は設定と応答だけで、DB は変えない。

M2 は、まず API の要求でセッションを始めないようにし、表と権限を足し、照合をルートにつなぐ。そのあと、取り消しのきっかけ、画面、CLI の順に足す。認証した要求は次の順に動く。

1. `api.php` が `MODX_SESSIONLESS` を定義し、`$_SESSION` を空の配列にして起動する。設定は、ログインしていない状態で読む
2. ルートが認証を求めるときだけ、ヘッダーから値を取り出し、行・期限・ユーザー・ブロック・ログインの制限・ロールの権限を確かめる。どれかで落ちたら 401
3. 通ったら、`$_SESSION` にログイン中と同じ値を入れ、`IN_MANAGER_MODE` を `'true'` にし、`getSettings()` を読み直す
4. ルートの処理を呼ぶ。権限が足りなければ、処理が 403（`forbidden`）を返す

`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には影響しない（API はどれも通らない）。変わるのは起動と `getSettings()` の、`MODX_SESSIONLESS` があるときだけ。公開側・管理画面・CLI の動きは変えない。キャッシュの内容にも影響しない。

表 `{PREFIX}manager_api_tokens`（`create_tables.sql` の `manager_login_tokens` の前）:

| 列 | 定義 | 内容 |
| --- | --- | --- |
| `id` | `int(10) NOT NULL AUTO_INCREMENT` | 主キー。取り消しで指定する |
| `internalKey` | `int(10) NOT NULL DEFAULT '0'` | ユーザーの ID。`KEY` |
| `name` | `varchar(100) NOT NULL DEFAULT ''` | 使い道を見分ける名前 |
| `selector` | `char(24) NOT NULL DEFAULT ''` | 行を引く値。`UNIQUE KEY` |
| `validator_hash` | `char(64) NOT NULL DEFAULT ''` | バリデーターの SHA-256 |
| `created_at` | `int(20) NOT NULL DEFAULT '0'` | 発行した時刻（UNIX 時間。下も同じ） |
| `last_used_at` | `int(20) NOT NULL DEFAULT '0'` | 最後に使った時刻。0 は未使用 |
| `expires_at` | `int(20) NOT NULL DEFAULT '0'` | 期限。0 は無期限 |

列 `user_roles.issue_api_token`: `int(1) NOT NULL DEFAULT '0'`。`save_password` の後ろ。

触るファイル:

| 種類 | ファイル |
| --- | --- |
| 新規 | `manager/includes/api_token.class.inc.php`、`manager/includes/migrations/20261230_120000_add_api_tokens.php`、`manager/actions/permission/api_tokens.static.php`（a=151）、`manager/processors/permission/api_token.processor.php`（a=152）、`manager/media/script/api-tokens.js`、`manager/includes/cli/commands/api-token-list.php`・`api-token-issue.php`・`api-token-revoke.php`、`tests/Unit/ApiTokenTest.php` |
| API | `api.php`、`manager/includes/api_router.class.inc.php`、`manager/includes/api_routes.inc.php`、`manager/includes/initialize.inc.php`、上の 2 つの trait、`manager/includes/manager_login.class.inc.php`、`manager/includes/helpers.php` |
| DB | `manager/includes/setup/create_tables.sql`・`default_settings.sql`・`default_settings_custom.sql`、`manager/includes/migrator.class.inc.php`（`coreTables()`）、`manager/includes/backup_manager.class.inc.php`（`structureOnlyTables()`） |
| 権限 | `manager/includes/extenders/ex_managerapi.php`、`manager/actions/permission/mutate_role.dynamic.php`、`manager/processors/permission/save_role.processor.php` |
| 取り消し | `manager/processors/permission/delete_user.processor.php`・`save_password.processor.php`・`save_user.functions.php` |
| 画面 | `manager/index.php`、`manager/includes/csrf_token.php`・`actionlist.inc.php`、`manager/actions/permission/mutate_user_pf.dynamic.php`、`manager/includes/lang/ja.php`・`en.php` |
| CLI | `manager/includes/cli/commands/help.php`、`manager/includes/cli/README.md` |
| テスト | `tests/bootstrap.php`、`tests/Unit/ApiRouterTest.php`、`.github/validation/smoke.js`・`upgrade-fixture.js` |
| 文書 | `assets/docs/api.md`・`permissions.md`・`remember-login.md`・`backup.md`・`method-index.md`・`events-and-plugins.md`、`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md`（`user_roles` の列の数） |

## Concrete Steps

1. M1: `api.php`・`default.config.php`・`settings_form.definition.inc.php`・言語ファイル・`index.php`・`cache_sync.class.php`・`api.md`。期待: 無効のとき `/api/v1` はサイトのページ（無ければ 404）、`/api.php` は 403、メンテナンス中 503、有効のとき 200

以下は M2。作業の場所はブランチ `feat/674-api-tokens` のワークツリーの直下。PHP は Docker の検証環境（`adaptive-validation-runner` スキル）で動かす。行の番号は変わるので、関数の名前で探す。

M2-1. API の要求でセッションを始めない

- `api.php`: `MODX_API_MODE` の次に `define('MODX_SESSIONLESS', true);` と `$_SESSION = [];` を書く（どちらも `index.php` を読む前。`security-lint` が `$_SESSION` を指摘したら、理由を添えた `security-lint: ignore` を付ける）。セッションが無くなるので、`evo_drop_empty_front_session()` の呼び出しを消す。応答には、ルートのヘッダーより先に `Cache-Control: no-store` を付ける（ルートが同じ名前で上書きできる）
- `initialize.inc.php`: `startCMSSession()` の条件に `!defined('MODX_SESSIONLESS')` を足す
- `getSettings()`: `MODX_SESSIONLESS` のとき、`token_auth()` と `rememberLogin()` を呼ばない
- 期待: 管理画面にログイン中の cookie を付けても付けなくても、`GET /api/v1` が 200 で、`Set-Cookie` が無く、`Cache-Control: no-store` がある。`?auth_token=<有効な値>` を付けても、`user_attributes.logincount` が増えない。前と後で、公開側・管理画面・ログインの動きは同じ
- コミット: `fix(api): API の要求でセッションを始めない`

M2-2. 表と権限

- `create_tables.sql` に表と列を足す。`coreTables()` と `structureOnlyTables()` に `manager_api_tokens` を足す（スナップショットには構造だけを入れる。理由は `manager_login_tokens` と同じ）
- `default_settings.sql`・`default_settings_custom.sql`: `user_roles` の列の並びの最後に `issue_api_token` を足す。値は、`Administrator` と `ウェブマスター` が 1、ほかは 0（最初の管理ユーザーのロールは `ウェブマスター`）
- マイグレーション: `addColumn('user_roles', 'issue_api_token', …)` が真のときだけ、`access_permissions=1 AND web_access_permissions=1 AND change_password=1` のロールを 1 にする。列が既にあれば何もしない（形は `20261228_190000_add_file_edit_permission.php`）。表は、このマイグレーションがあることでサイトがアップデート待ちになり、`create_tables.sql` が作る。docblock にそう書く
- `ex_managerapi.php`: `OPERATION_PERMISSIONS` に `'user.api_tokens' => ['all' => ['issue_api_token']]`、`PERMISSION_DEPENDENCIES` に `'issue_api_token' => ['change_password']`、`ROUTE_OPERATIONS` に `'151'` と `'152'`（どちらも `user.api_tokens`）。依存を足しても、既存のロールをそろえるマイグレーションは要らない（新しい列で、条件に `change_password` を入れてあるため）
- `save_role.processor.php` の一覧と、`mutate_role.dynamic.php` の `save_password` の次に足す。後者は `render_form('issue_api_token', lang('role_issue_api_token'), '', false, lang('role_issue_api_token_desc'))`。この 2 つの言語キーは、ここで足す（文言は M2-6 の表）
- 期待: 新規インストールと、1 つ前の状態から `php evo.php migrate` で上げたサイトで、`SHOW CREATE TABLE` の結果（表と `user_roles`）が同じ。もう一度流しても何も変わらない。管理者でないロールは 0。ロールの画面で付け外しして保存でき、「パスワード変更」を外すと一緒に外れる
- コミット: `feat(permission): API トークンの発行の権限と表を追加`

M2-3. トークンのクラスと、ログイン中の値の組み立て

- `EvoManagerLogin::fillSession(array $user): void` を作り、`establish()` から、`usertype` と `mgrShortname`〜`mgrPermissions`・`mgrDocgroups` を入れる部分を移す。`establish()` もこれを呼ぶ。セッションの番号の作り直し・`mgrPasswordStamp` と `mgrLoginTokenId` の初期化・`user_attributes` の更新・`mgrLastlogin`・作成時刻・ロックの掃除は `establish()` に残す（API の要求は、ログインの回数や最終ログインに数えない）
- `helpers.php`: `managerLoginDenialReason()` の後ろ半分（`allowed_ip`・`allowed_days` を読んで `managerLoginRestriction()` に渡し、履歴の理由にする）を `managerLoginRestrictionReason(int $userId): ?string` に分け、元の関数もこれを呼ぶ
- `DocumentParser::getAuthorizationHeader()` を public にする
- `EvoApiToken` を作る。公開するメソッドは Interfaces に書いたもの。DB は `db()->table('manager_api_tokens')` を使う
- `authenticate()` の順: `tokenFromHeaders((string) serverv('HTTP_X_API_TOKEN'), evo()->getAuthorizationHeader())` → `EvoCookieToken::parse()` → `selector` で 1 行 → `accepts()` → `evo()->getUserInfo()` が行を返す → `!isUserBlockedByAdmin($user)` → `managerLoginRestrictionReason()` が null → `manager()->getMgrPermissions($user['role'])` の `issue_api_token` が 1。すべて通ったら、使った日時を書き（1 時間以上たったときだけ）、`fillSession($user)`、`define('IN_MANAGER_MODE', 'true')`、`evo()->getSettings()` の順に呼んで true を返す
- 設定の読み直しで、プラグインの `OnGetConfig` は 2 度、`OnBeforeManagerPageInit` は 1 度動く（管理モードで動くファイルピッカーの API でも、`OnBeforeManagerPageInit` は動く）。`events-and-plugins.md` に書く
- 単体テスト `ApiTokenTest`（DB を使わない `tokenFromHeaders()`・`accepts()`・`expiresAt()`）: `Bearer` の大文字小文字、`Basic` は空、両方あれば `X-Api-Token`、`X-Api-Token` の値が誤りでも `Authorization` に移らない、どちらも無ければ空。期限の 1 秒前は真・ちょうどと後は偽・0 は真、バリデーター違いは偽。30・90・365 日の計算と、0 は 0、ほかの日数は `InvalidArgumentException`
- 期待: PHP 7.4 と 8.6 で PHPUnit が通る。フォームのログイン・ログイン状態の維持・`auth_token` のログインは前と同じ
- コミット: `feat(api): API トークンの発行と照合を追加`

M2-4. ルートと `GET /v1/me`

- `EvoApiRouter`: コンストラクターで認証の処理 `?callable $authenticate = null`（`function (): bool`）を受ける。`addAuthenticated(string $method, string $path, callable $handler): void` を足す（引数と確かめは `add()` と同じ）。`dispatch()` は、パスとメソッドが合ったあと、処理を呼ぶ前に認証を呼び、false なら `error(401, 'unauthorized', 'A valid API token is required.', ['WWW-Authenticate' => 'Bearer'])` を返す。認証の処理を渡さずに `addAuthenticated()` を呼んだら `LogicException`。ルートが無い 404・メソッド違いの 405・`OPTIONS` の 204 は、認証の前に返す
- `api.php`: `new EvoApiRouter([EvoApiToken::class, 'authenticate'])`。クラスは、認証が要るときだけ読む形（クロージャーの中で `require_once`）にする
- `api_routes.inc.php`: `addAuthenticated('GET', "{$root}/me", …)`。返すのは `{"id": 1, "username": "admin"}`（`id` は整数）
- 単体テスト `ApiRouterTest` に足す: 認証が真なら処理を呼ぶ、偽なら 401・ヘッダー・処理を呼ばない、`add()` のルートでは認証を呼ばない、404・405・`OPTIONS` では認証を呼ばない、`HEAD` も認証する、認証の処理なしは例外
- 権限の受け渡しを確かめる: 検証環境のコピーだけに、`hasPermission('save_document')`・`manager()->can('document.publish')`・`getLoginUserID()`・`config('allowed_parents')`・`manager()->isInAllowedParents(<範囲の外の ID>)`・`manager()->canAccessDocument(<所属していないグループの文書>)`・`session_status()` を返すルートを足し、管理者と、`allowed_parents` と文書グループを付けた権限の少ないユーザー（ロールに `issue_api_token` を付ける）の 2 つのトークンで見る。確かめたら消し、コミットしない。期待: 管理画面で同じユーザーが得る答えと同じで、`session_status()` は `PHP_SESSION_NONE`。違ったら先へ進まず、この計画の Decision Log に書いて方針を直す
- コミット: `feat(api): 認証が必要なルートと /v1/me を追加`

M2-5. 取り消しのきっかけ

- `delete_user.processor.php`・`save_password.processor.php`・`save_user.functions.php` の `updateUser()` で、`EvoRememberLogin::revokeAll()` の次に `EvoApiToken::revokeAll($userId)` を呼ぶ。`updateUser()` では、`$changePassword` が真のときだけ（ブロックだけでは消さない）
- 期待: Validation の表のとおり
- コミット: `feat(api): ユーザーの削除とパスワードの変更で API トークンを取り消す`

M2-6. 画面

- `mutate_user_pf.dynamic.php`: 「パスワード変更」の次に、`manager()->can('user.api_tokens')` の人にだけ「API トークン」のボタン（a=151。作りは「パスワード変更」と同じ）を出す
- a=151（`api_tokens.static.php`）: 見出し「API トークン」、上に「プロフィール」へ戻るボタン。`api_enabled` が無効なら、API が無効で、設定で有効にするまで使えないことを枠つきの文で出す。説明の文、発行の欄（`EvoFieldRow` で名前（必須・100 文字まで）と期限（`select`。初期値 1 年）、「発行」ボタン）、一覧（`DataTable`。名前・発行した日時・最後に使った日時・期限・「取り消す」）。並びは新しい順で、ページ送りは付けない。日時は `evo()->toDateFormat()`、0 は「未使用」「無期限」、期限の過ぎた行は「期限切れ」を添える
- 「取り消す」は `data-evo-post` のリンク（`index.php?a=152&op=revoke&id=…`）と `data-evo-confirm`（名前は `hsc()` してから入れ、属性の値としてもう一度 `hsc()`）。処理は `revoke()` のあと `manager()->notice()` を積んで a=151 へ移る。他人の行・無い行は何も消さず、`api_token_not_found` の文で知らせる
- 発行は `api-tokens.js` が `Evo.post('index.php?a=152&op=issue', …)` で送り、`{ok, message, token}` を受ける。`ok` なら `EvoDialog.alert()` の `options.node`・`wide` で、読み取り専用の入力欄（`textContent` か `value` で入れ、HTML にしない）と「コピー」ボタンを出す。コピーは、`navigator.clipboard` が使えなければ欄を選んで `document.execCommand('copy')`。閉じたら a=151 を開き直す。`ok` でなければ `message` をダイアログで出し、入力を残す。JSON でない応答・通信の失敗も知らせる
- a=152（`api_token.processor.php`）: `op` は `get_choicevar('op', ['issue', 'revoke'], '')`、名前は `trim(post_strvar('name'))`（空と 100 文字を超えるものは断る）、期限は `post_choicevar('days', …, '')`（一覧に無い値は断る）、`id` は `get_intvar('id')`。いつも `getLoginUserID()` の人の分だけを扱う。JSON の応答に `Cache-Control: no-store` を付ける
- `manager/index.php`: `case 151`・`case 152`、フッターを付ける番号の一覧に 151、操作を記録しない番号に 152（処理が `logHandler::initAndWriteLog()` で、発行と取り消しをトークンの ID と名前つきで書く。値は書かない）。`csrfProtectedActions()` に `152 => true`、`actionlist.inc.php` に 151 と 152
- 言語ファイル（日本語。英語も同じ意味で足す。`ui-wording.md`）:

| キー | 日本語 |
| --- | --- |
| `role_issue_api_token` | API トークンの発行 |
| `role_issue_api_token_desc` | 自分の権限で API を使うためのトークンを、プロフィールから発行できます。 |
| `api_tokens` | API トークン |
| `api_tokens_intro` | 外部のプログラムが、あなたと同じ権限で API を使うための値です。パスワードと同じように扱ってください。パスワードを変更すると、すべて取り消されます。 |
| `api_tokens_disabled` | API が無効になっています。システム設定で有効にするまで、トークンは使用できません。 |
| `api_token_name`・`api_token_expires` | 名前・期限 |
| `api_token_name_note` | 使い道がわかる名前を付けてください（例: 記事の自動投稿）。 |
| `api_token_days_30`・`_90`・`_365`・`_0` | 30日・90日・1年・無期限 |
| `api_token_issue`・`api_token_revoke` | 発行・取り消す |
| `api_token_created_at`・`api_token_last_used_at` | 発行日時・最後に使用した日時 |
| `api_token_unused`・`api_token_expired`・`api_token_none` | 未使用・期限切れ・トークンはありません |
| `api_token_issued_title` | API トークンを発行しました |
| `api_token_issued_message` | この値は今だけ表示されます。閉じる前にコピーして保存してください。 |
| `api_token_copy`・`api_token_copied` | コピー・コピーしました |
| `api_token_name_invalid`・`api_token_days_invalid` | 名前は1文字以上100文字以内で入力してください。・期限を選択してください。 |
| `api_token_revoke_confirm` | 「%s」を取り消しますか？このトークンを使っているプログラムは、API を使用できなくなります。 |
| `api_token_revoked`・`api_token_not_found` | API トークンを取り消しました。・API トークンが見つかりません。 |

- 期待: Validation の画面の項目のとおり
- コミット: `feat(manager): プロフィールで API トークンを発行・取り消しできるようにする`

M2-7. CLI

- 作法は `login-places.php` と同じ（引数を回して読み、知らない引数は `cli_usage()`、表が無ければアップデーターを案内して終了コード 1、結果は標準出力、エラーと知らせは標準エラー）
- `api-token:list [--user=ID]`: ID・ユーザー名・名前・発行・最後の使用・期限。値とハッシュは出さない。0 件は `(no API tokens)`
- `api-token:issue --user=ID --name=NAME [--days=30|90|365|0]`: 既定は 365。ユーザーが無い、またはロールに `issue_api_token` が無ければ、発行せずに理由を出して終了コード 1。標準出力は値の 1 行だけで、2 度と表示しないことの知らせは標準エラーに出す
- `api-token:revoke --id=ID`: 無い ID は終了コード 1
- 発行と取り消しは `evo()->logEvent()` に、種類 1・見出し `API token`・トークンの ID・ユーザーの ID・名前（値は入れない）を残す
- `help.php` と `README.md` に足す
- 期待: `T=$(php evo.php api-token:issue --user=1 --name=test)` の `$T` で `/api/v1/me` が 200。`revoke` のあとは 401
- コミット: `feat(cli): API トークンの一覧・発行・取り消しのコマンドを追加`

M2-8. 文書と検証のスクリプト

- `api.md`: 「認証」の節（発行のしかた、2 つのヘッダーと優先順、URL では受け取らない、HTTPS で使う、401 になる原因の表、取り消しのきっかけ、権限の少ない専用のユーザーの勧め、FPM で `Authorization` が届かないときは `X-Api-Token`）。エラーの表に `unauthorized` と `forbidden`。「ルートの足し方」に `addAuthenticated()` と、権限は処理の中で `manager()->can()` などを確かめて 403 を返すこと。「認証と回数の制限の仕組みはまだ無い」を直す
- `permissions.md`（権限の列の数・主な権限の表・依存）、`remember-login.md`（API トークンとの違いを 1 行）、`backup.md`、`method-index.md`（「管理画面へのログインを扱う」）、`events-and-plugins.md`、`upgrade-fixtures.md` を合わせる
- `smoke.js`: API を有効にする → 画面で発行 → `/api/v1/me` が 200・`Set-Cookie` なし → 取り消し → 401。終わったら設定と行を元に戻す。夜間の実行で PHP 7.4・MySQL 5.7 と、PHP 8.6・MySQL 9.7 でも流れる
- `upgrade-fixture.js` の `verify-upgrade`: `manager_api_tokens` の表と、`user_roles.issue_api_token` が管理者のロールだけ 1 であることを足す
- コミットの前に `/doc-audit`
- コミット: `docs(api): トークンによる認証の説明と検証を追加`

M2-9. 下の Validation をすべて通し、PR を出す（本文に `Closes #674`）。

## Validation and Acceptance

M1:

- 新しく入れたサイトと、上げたサイトで、`/api/v1` はサイトの 404、`/api.php` は 403（`api_disabled`）
- 設定を「有効」にして保存すると、次の要求から 200
- メンテナンスモードでは、ログインしていても 503（`site_unavailable`）

M2 の自動の確かめ:

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    node .github/validation/smoke.js

PHPUnit は 8.6 でも流す（`assets/docs/testing.md`）。変えた PHP のファイルは 7.4 の `php -l` を通す。

M2 の実機。サイトは標準の検証環境（PHP 8.4）と、PHP 7.4 のイメージの 2 つ。新規インストールと、このブランチの前の main で入れてから `php evo.php migrate` で上げたサイトの両方で見る（上げる側は Web のアップデーターでも 1 回）。

    curl -si -H "Authorization: Bearer $T" http://<host>/api/v1/me
    curl -si -H "X-Api-Token: $T" "http://<host>/api.php?route=/v1/me"

期待: どちらも 200、`{"id":1,"username":"admin"}`、`Cache-Control: no-store`、`Set-Cookie` なし。

| 送るもの・状態 | 結果 |
| --- | --- |
| ヘッダーなし／形の違う値／無いセレクター／バリデーター違い | 401 `unauthorized`、`WWW-Authenticate: Bearer`。本文はどれも同じ |
| トークンなしで、管理画面にログイン中の cookie | 401。そのあと管理画面はログインしたまま |
| `?token=`・`?api_token=`・`?auth_token=` に正しい値 | 401 |
| 正しい `X-Api-Token` と、`Authorization: Basic …` か誤った Bearer | 200 |
| 誤った `X-Api-Token` と、正しい Bearer | 401 |
| `GET /api/v1`（認証の要らないルート）に誤ったトークン | 200 |
| `POST /api/v1/me`・`OPTIONS /api/v1/me`（トークンなし） | 405・204 |
| API が無効・メンテナンス中に正しいトークン | 403 `api_disabled`・503 `site_unavailable`（M1 と同じ） |
| 期限切れ（`expires_at` を過去にする）／無期限（0） | 401／200 |
| ブロック・`blockeduntil` が未来（失敗回数は 0）・`blockedafter` が過去 → 解除 | 401 → 200 |
| ログインの失敗回数による一時ロック | 200 |
| `allowed_ip` が別の IP・`allowed_days` が別の曜日 | 401 |
| ロールの「API トークンの発行」を外す → 戻す | 401 → 200 |
| パスワードを、パスワード変更の画面・プロフィール・ほかの管理者の編集画面・CLI の `user:password` のそれぞれで変える | 401。行も無い |
| パスワードを変えずにプロフィール・ユーザーを保存 | 200 のまま |
| ユーザーを削除 | 401。行も無い |
| 続けて 2 回使う | `last_used_at` は 1 回目だけ変わる。1 時間より前に書き換えると、次の要求で変わる |
| 失敗を 100 回送る | システムログ・ログイン履歴・操作ログに行が増えない |

PHP-FPM と Apache の組み合わせでは、`/api/v1/me` も `/api.php?route=/v1/me` も `X-Api-Token` で 200 になる。`Authorization` は、同梱の `.htaccess` では PHP に届かないので 401。

画面（標準のテーマと狭い幅）:

- 「API トークンの発行」を持つ人だけ、プロフィールにボタンが出る。持たない人が a=151・152 を直接開くと、権限のエラー
- 発行すると値が 1 度だけ出てコピーでき（HTTP のサイトでも）、開き直すと一覧に名前と 1 年後の期限があり、値はどこにも無い
- 名前が空だと知らせが出て、入力が残る。名前に `<b>"[[x]]` を入れても、一覧と確認のダイアログに文字のまま出る
- 取り消しは確かめてから消え、知らせが出る。URL の `id` を他人の行にしても消えない。a=152 を GET で開くと 405
- 操作ログに発行と取り消しが名前つきで残り、値は残らない。スナップショットのファイルに `validator_hash` の値が無い

今までの動きが変わらないこと: フォームのログイン・ログアウト、ログイン状態の維持での復帰、`auth_token` のログイン、公開側のページ（`Set-Cookie` とキャッシュ）、ファイルピッカー、`php evo.php` のコマンド。PHP のエラーログに新しい警告が無い。

## Idempotence and Recovery

設定を「無効」に戻せば、API は応答しなくなる。M1 は DB の構造を変えない。

M2 のマイグレーションは、列があれば何もせず、表は `CREATE TABLE IF NOT EXISTS` で作るので、途中で止まっても流し直せる。コードを前に戻しても、足した表と列は使われないだけで、ほかの動きに影響しない。トークンを一度に止めたいときは、API を無効にするか、`php evo.php api-token:revoke` で消す。

## Artifacts and Notes

- Issue: #674
- 順は GitHub の依存が正（親の #2060 は閉じた）
- 前の段階: `.agent/plans/archive/2026-12-29-api-router-foundation.md`（#671）
- M1 のブランチ（#671 の PR に積む。Issue に紐づけない）: feat/674-api-enable
- M2 のブランチ（この PR で Issue を閉じる）: feat/674-api-tokens
- M2 を使う計画: `.agent/plans/archive/2026-12-31-manager-write-api.md`（#676）。セッションと nonce による認証・`X-EVO-*` の署名は、この計画で作らないと決めた。#676 の着手のときに合わせて直す

## Interfaces and Dependencies

- システム設定 `api_enabled`（`0`・`1`。既定は `0`）
- エラーの `code`: `api_disabled`（403）・`site_unavailable`（503）・`unauthorized`（401。トークンが無い・使えない）・`forbidden`（403。ルートの処理が、権限の不足で返す。M2 の `/v1/me` は返さない）
- 要求のヘッダー: `X-Api-Token: <値>`、または `Authorization: Bearer <値>`
- 定数 `MODX_SESSIONLESS`: セッションを始めず、`auth_token` とログイン状態の維持も使わない入口の印。定義するのは `api.php` だけ。外部のスクリプトが使う `MODX_API_MODE` は、今までどおりセッションを始める
- 権限 `issue_api_token`、操作 `user.api_tokens`、画面の番号 151（一覧と発行）・152（処理）
- 認証した要求の中では、`evo()->hasPermission()`・`manager()->can()`・`evo()->getLoginUserID()`・`manager()->isDocumentInScope()`・`canCreateDocumentUnder()`・`documentScopeCondition()` を、管理画面と同じ書き方で使える（#676）。CSRF の確かめは要らない（cookie で認証しないため）。`$_SESSION` に書いた値は次の要求に残らない

`EvoApiToken`（`manager/includes/api_token.class.inc.php`。すべて static）:

| メソッド | 内容 |
| --- | --- |
| `const PERMISSION = 'issue_api_token'`・`DAYS = [30, 90, 365, 0]`・`DEFAULT_DAYS = 365`・`NAME_MAX = 100` | 画面・処理・CLI が同じ値を使う |
| `tokenFromHeaders(string $apiToken, string $authorization): string` | 2 つのヘッダーから値を選ぶ。無ければ空文字。DB に触れない |
| `accepts(array $row, string $validator, int $now): bool` | 期限と `hash_equals()`。DB に触れない |
| `expiresAt(int $days, int $now): int` | 期限の時刻。0 は 0。DB に触れない |
| `authenticate(): bool` | 今の要求を照合し、通ればその人として動く状態にする |
| `issue(int $userId, string $name, int $days): array` | `['id' => int, 'token' => string]`。値を返すのはここだけ |
| `rows(?int $userId = null): array` | 行の配列（新しい順。ハッシュを含めない） |
| `revoke(int $id, ?int $userId = null): bool` | 1 つ取り消す。画面はいつも `$userId` を渡す |
| `revokeAll(int $userId): int` | その人の全部。消した数 |

`EvoApiRouter::__construct(?callable $authenticate = null)`・`addAuthenticated()`、`EvoManagerLogin::fillSession(array $user)`、`managerLoginRestrictionReason(int $userId)` を足す。
