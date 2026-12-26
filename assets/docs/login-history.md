# ログイン履歴

管理画面へのログインを、成功も失敗も 1 回ごとに 1 行、IP アドレス・ブラウザーの情報・結果・理由と一緒に DB（表 `manager_login_log`）に記録する仕組み。「このユーザーはふだんどこから入っているか」「知らない場所から入られていないか」「失敗が続いている IP アドレスはどこか」を調べるために使う。公開側の Web ユーザーのログイン（WebLogin）は対象外。

処理は `EvoLoginLog`（`manager/includes/login_log.class.inc.php`）に集めてあり、ログインの処理・画面・CLI が共有する。使い方の正本はクラスの docblock。使えるメソッドの入口は `method-index.md` の「ログイン履歴を扱う」。

## 記録するもの

1 回のログインの試みにつき 1 行。列の意味は次のとおり（定義は `manager/includes/setup/create_tables.sql`）。

| 列 | 内容 |
| --- | --- |
| `internalKey` | ユーザーの ID。存在しないユーザーは 0 |
| `username` | 入力された名前（そのまま。255 文字を超えるときは切り詰める）。メールアドレスでのログインはメールアドレスが入る。URL のトークンのログインは入力がないので、ユーザーの今の名前が入る |
| `logged_at` | UNIX 時間 |
| `ip` | 接続元の IP アドレス（下の「IP アドレス」） |
| `user_agent` | ブラウザーの情報（User-Agent。255 文字に切り詰める） |
| `result` | `success` か `failure` |
| `reason` | 理由（固定の短い文字列） |

理由の値と、それが成功・失敗のどちらかは `EvoLoginLog::REASONS` を正とする（ここに書き写さない）。表示名は言語キー `login_history_reason_<理由>`。成功は「どう入ったか」（パスワード・プラグインによる認証・パスワード再設定のリンク・URL のトークン・ログイン状態の維持のトークン）、失敗は「どこで止まったか」（パスワードが違う・存在しないユーザー・ブロック・一時ロック・確認コード・IP アドレスの制限・曜日の制限・無効な再設定のリンク・無効なトークン・ログイン状態の維持で使用済みの情報が来た）を表す。

`auth_token` の失敗（`invalid_token`）は、公開側のページへの要求からも記録される（`token_auth()` は `getSettings()` の中、サイトのタイムゾーンを設定した直後に、すべての要求で動くため）。

`auth_token` によるログインも、フォームのログインと同じ確かめ（ブロック・IP アドレスの制限・曜日の制限）を通る。通らないときはセッションを作らず、その理由（`blocked`・`locked`・`ip_denied`・`day_denied`）を記録する。確かめは `isUserBlocked()` と `managerLoginRestriction()`（`helpers.php`）で、トークン側の入口は `managerLoginDenialReason()`。

記録の場所は、フォームのログイン（`manager/processors/login.processor.php` と `login.processor.functions.php` の `recordLoginAttempt()`）と、URL の `auth_token` によるログイン（`DocumentParser::token_auth()`）、ログイン状態の維持のトークンによる自動のログイン（`EvoRememberLogin::attempt()`。`remember-login.md`）の 3 つ。出口ごとに 1 回だけ書く。

記録しないもの: 不正な URI（`checkSafedUri()`）と空の入力（`validateLoginInput()`）。ログインの試みとして形になっていないため。

ユーザーを削除しても、そのユーザーの行は消さない（監査の記録として残し、保存日数で消える）。イベント（`OnManagerLogin` など）は足していない。

## IP アドレス

記録する IP アドレスは `REMOTE_ADDR`（Web サーバーが受けた TCP の接続元）だけ。`real_ip()` は、クライアントが変えられる `Client-IP`・`X-Forwarded-For` を先に見るので使わない。`FILTER_VALIDATE_IP` を通らない値（CLI など）は空文字で残す。

プロキシ・WAF・CDN などの中継を通るサイトでは、すべての行が中継の IP アドレスになり、場所の見分けには使えない。この点は画面の説明にも表示する。信頼する中継を指定する設定は、この仕組みには含めない（後の Issue）。

`active_users.ip`（ログイン中の人の一覧の表示用）は `real_ip()` のままで、この記録とは別のもの。

## 保存日数と削除

グローバル設定 `login_log_keep_days`（セキュリティタブの「ログイン」。既定 365 日、0 で削除しない）より古い行を削除する。

- ログインの処理で 1 行記録するたびに、索引で一番古い時刻だけを見て、期限を過ぎた行があるときだけ `DELETE` する（`EvoLoginLog::prune()`）。1 日に 1 回などの状態は持たない
- 1 回に消すのは 1000 行まで。日数を短くしたときも 1 回のログインが重くならず、残りは次のログインで消える
- URL のトークンのログインは、設定を読む前に動くので、記録だけで削除は呼ばない
- 消したときは、システムログに `Removed old login history` を残す

IP アドレスとブラウザーの情報は個人に結びつく情報なので、必要な日数だけ残す。

## 見られる人と画面

見られるのは `logs` の権限を持つ人だけ（`permissions.md`）。

- 画面「ログイン履歴」（`a=136`。ヘッダーの「システム」の「レポート」の「管理操作ログ」の次）: 全員の記録を新しい順に表示する。ユーザー・IP アドレス・結果で絞り込める。絞り込みの条件は `EvoLoginLog::where()` が組み、CLI と同じ
- ユーザー編集画面（`a=12`）のタブ「ログイン履歴」: そのユーザーの「よく使う場所」（ログインに成功した IP アドレスごとの初回・最終・回数。最終の新しい順に 20 か所まで）。失敗の行は、画面「ログイン履歴」でユーザーと結果で絞って見る。新規作成の画面（`a=11`）には出ない

画面「ログイン履歴」は、ヘッダーの「システム」の「レポート」に本体が出す（権限 `logs`）。メニューの項目と並びは `manager/includes/controls/manager_system_menu.class.php` が決める。

## CLI

```bash
php evo.php login:history --limit=20
php evo.php login:history --user=1 --result=failure --json
php evo.php login:places --user=1
```

説明は `manager/includes/cli/README.md`。

## 表がないとき

アップデーター（または CLI の `php evo.php migrate`）を通す前の古いサイト（ファイルを差し替えただけの状態）には表がない。ログインの処理は表がなくても止めず、記録を書かずにシステムログへ警告（`Could not record the login attempt …`）を残す。表があって書けない DB の障害のときは、ほかの書き込みと同じく DBAPI の `messageQuit()` で処理ごと止まる。CLI は案内を標準エラーに表示して終了コード 1 になる。

表は `manager/includes/setup/create_tables.sql` が作る（`migrations.md`）。アップデーターも CLI の `migrate` も、同じ手順（`EvoSetup::upgrade()`）の中でこれを流す。既存のサイトがアップデート待ちになるのは、未適用のマイグレーション（上のメニューのもの）があるか、DB の `settings_version` が本体のバージョンと違うため。

## スナップショット

スナップショットでは、この表を構造だけ書く（`EvoBackupManager::structureOnlyTables()`。`backup.md`）。画面から表を空にする入口（`EvoDbTables::truncatable()`）には含めない。消すのは保存日数で行う。

## 範囲外

新しいブラウザーからのログインの通知、登録済みブラウザー（ログイン状態の維持のトークンの表とは別。`remember-login.md`）、IP アドレスごとの締め出し、ログインできる場所の制限、信頼する中継（`X-Forwarded-For`）の設定、Web ユーザーのログインの記録、本人への「前回のログイン」の表示。URL のトークンのログインがブロックなどを確かめない点は `core-issues.md` に書いてある。
