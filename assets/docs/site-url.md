# サイトのURL（fixed_site_url / SITE_URL）

管理画面の URL を変える設定は、下の「管理画面の URL」。

サイトの URL（`MODX_SITE_URL`。テンプレートの `[(site_url)]`、リンク、リダイレクト、メールのリンク）を固定するための設定。

## 決まり方

`init::get_site_url()`（`manager/includes/initialize.functions.inc.php`）が、次の順で決める。

1. `define-path.php` で `MODX_SITE_URL` を定義していれば、それを使う（この先の判定は通らない）
2. `.env`（またはサーバーの環境変数）の `SITE_URL`
3. システム設定の「サイトのURL」（内部名 `fixed_site_url`）。保存すると `temp/cache/basicConfig.php` に `$fixed_site_url` として書き出され（パスは使わないので、スキーム・ホスト・ポートだけを書く）、初期化のときに読まれる
4. どれも無ければ、今までどおりリクエストから決める（`init::get_host_name()`）

2 か 3 があるときは、次のように URL を作る。

- ホストとポート：設定した URL のものを使う。どのホスト名・ポートでアクセスされても変わらない
- http / https：`https://` と書いたときは常に https。`http://` と書いたときは、今までどおりアクセスに合わせる（`init::is_ssl()`）
- パス：設定した URL のパスは使わず、今までどおりサイトの設置場所から決める（`MODX_BASE_URL`）

インストール中（インストーラの中、または `manager/includes/config.inc.php` が無いとき）は 3 を読まず、アクセスされたホストをポート込みで使う。入れ直す前の古い `basicConfig.php` が残っていても、インストールを進められるようにするため。

`config('site_url')` と `[(site_url)]` は、これまでどおり、決まった `MODX_SITE_URL` を返す。

## 書式

`http://ホスト名[:ポート]/` または `https://ホスト名[:ポート]/`。

- 例：`https://example.com/`、`http://localhost:8181/`、`http://[::1]:8080/`
- スキームを省くと `http://` とみなす
- ホストは小文字にそろえ、スキームの既定のポート（http は 80、https は 443）は省く
- 形式の正しくない値（ポートが 1〜65535 の範囲外、ホスト名の形が不正など）は、未設定と同じ扱いになる（システム設定では空として保存される）。`.env` の値が不正なときは、システム設定の値を使う

80 番（https は 443 番）以外のポートで動かすときは、ポートも書く。リバースプロキシの内側で動かしていて、表からは https の 443 番でアクセスされる場合は、`https://example.com/` と書く（内側のポートは書かない）。

## 設定のしかた

- 管理画面：「システム設定」→「サイト」→「サイトのURL」。Web のインストーラーで新規インストールすると、インストールしたときの URL が自動で入る（`.env` で `SITE_URL` を決めている場合を除く）。CLI の `php evo.php install` は、アクセスされたホストを知らないので、`--site-url` を渡したときだけ入れる（`.env` で `SITE_URL` を決めている場合は入れない）
- `.env`：サイトのルートの `.env` に `SITE_URL=https://example.com/` と書く。システム設定より優先される。`.env` を外から開けないことを確かめる（`file-storage.md` の「`.env` と「.」で始まるファイル」）

設定していないサイトでは、システム設定の画面に、設定をすすめる案内が出る。今開いているホストと違う値が設定されているときは、注意が出る。

## 以前の site_url 設定からの移行

以前のシステム設定「サイトのURL」（`site_url`）は、`basicConfig.php` に書き出されて一部のリダイレクトに使われていたものの、URL の決定には使われていなかった。設定を保存するたびにそのときの URL が自動で保存されていたため、DB には利用者が意識していない値が残っていることがある。

- アップデートでは、DB の `site_url` の行を消す。`fixed_site_url` は足さないので、既存のサイトの動きは変わらない（URL を固定したいときは、管理画面で設定する）
- 既存のサイトを 80 番（https は 443 番）以外のポートで動かしている場合は、設定しないと今までどおり URL からポートが落ちる。管理画面か `.env` で、ポート付きの URL を設定する
- 設定の保存では `site_url` を保存しない
- リダイレクト（`sendRedirect()`）は `MODX_SITE_URL` を使う

## DB の取り込み

`php evo.php db:import` と、管理画面のバックアップからの復元（`EvoBackupManager::restoreFile()`。`assets/docs/backup.md`）は、どちらも取り込み先の `fixed_site_url` を残す。

- 取り込み先に値があれば、その値に戻す（取り込むダンプに行が無くても戻す）
- 取り込み先に値が無ければ、取り込んだ値（別の環境の URL）は使わず、未設定にする

## 設定を誤ったときの戻し方

管理画面に入れなくなった場合は、次のどちらかで戻せる。

- `.env` に正しい `SITE_URL` を書く（システム設定より優先される）
- DB の `modx_system_settings`（接頭辞はサイトによる）で `setting_name='fixed_site_url'` の値を空にし、`php evo.php cache:clear` で `basicConfig.php` を作り直す（空なら今までの動きに戻る）

## 補足

- ページのキャッシュには、サイトの URL を含む HTML が残る。設定を変えたら、キャッシュを消す（システム設定の保存で消える）
- Wayfinder のリンクは、既定ではサイトの URL を付けず、`/news/` のようにルート相対で出す（`&fullLink` の既定値は FALSE。1.3.0rc1 までは TRUE で、サイトの URL から出していた）。ngrok や Cloudflare Tunnel などで公開すると、サイトの URL が内側の URL のままになりやすいため。サイトの URL から出したいときは `&fullLink=1` を指定する（`&fullLink=TRUE` も同じ。スニペットのパラメータの `true` / `false` は大文字小文字を問わず真偽値として扱われる）
- リンクタグ `[~ID~]` の出力形式（ルート相対パスか相対パスか）は、システム設定 `link_tag_url` で指定する（`template-system.md` の「リンクタグ `[~ID~]`」）

## 管理画面の URL（manager_url_name / MANAGER_URL_NAME）

管理画面を `manager/` でなく別の名前の URL で開き、元の `manager/` の入口を 404 にする設定（#672）。ログイン画面を狙う機械的なアクセスを減らすためのもの。ページのソースには `manager/media/…`（CSS・JS・画像）が残るので、MODX のサイトだと分からなくするものではない。

### 決まり方

`init::manager_url_name()`（`manager/includes/initialize.functions.inc.php`）が、次の順で決める。

1. `.env`（またはサーバーの環境変数）の `MANAGER_URL_NAME`
2. システム設定の「管理画面の URL」（内部名 `manager_url_name`）。`manager` 以外なら `temp/cache/basicConfig.php` に `$manager_url_name` として書き出される
3. どちらも無ければ `manager`

`basicConfig.php` が無いときは 2 を読まないので、`manager/` で開く。`temp/cache/` を消したあとは、サイトのどのページでも 1 回開けば作り直され、次の要求から設定した名前に戻る。インストール前（`manager/includes/config.inc.php` が無い）も 2 を読まない。

```
MANAGER_URL_NAME=admin
```

### 使える名前

1 段の英小文字・数字・`-`・`_` だけ。`assets`・`install`・`temp`・`api`・`content` と、サイトのルートに実在するフォルダー・ファイルの名前は使えない。`manager` は「元のまま」の意味で使える。決まりは `EvoManagerUrl::isUsableName()`（`manager/includes/manager_url.inc.php`）の 1 か所。

- システム設定：使えない値は保存を断る。同じ URL になるリソース（ルートの別名で、接尾辞の無いもの・フォルダーなど）があるときも断る
- `.env`：使えない値（空を含む）のときは `manager/` で開き、システム設定の値は使わない。ダッシュボードの「設定の確認」で知らせる
- あとから同じ名前のフォルダーを作ると、`manager/` で開くようになる（「設定の確認」で知らせる）。フォルダーを消したあとは、「サイトをリフレッシュ」で設定した名前に戻る
- 名前と同じ URL になるリソースを保存すると、警告する

### 開き方

- `index.php` が、`<設置パス><名前>/` と、ブラウザが直接開く `manager/` の中の PHP（`EvoManagerUrl::ENTRIES`）の URL を、`manager/` の中のファイルへ振り分ける。`<名前>` は `<名前>/` へ転送する。条件付き GET とページのキャッシュより前に分ける
- 名前を変えたサイトでは、`manager/` の下の PHP を直接開くと 404（`initialize.inc.php`）。`assets/` の下から管理画面を起動するもの・インストーラー・CLI は対象外
- `MODX_MANAGER_URL`・`evo()->getManagerPath()` は設定した名前の URL。CSS・JS・画像は、名前によらず `MODX_MANAGER_ASSET_URL`（`manager/`）から読む。`manager/` を直接書いているプラグイン・モジュールは、この 2 つから作るように直す
- ログイン状態の維持の cookie のパスも設定した名前になるので、名前を変えると、この cookie は使われなくなる
- 公開側の要求に足す処理は、URL が「1 段の名前」の形かを比べる正規表現だけ。当たったときに、設定（`basicConfig.php` の値・環境変数・`.env` の有無）を見る。`.env` のあるサイトでは、`/about` や `/news/` のような URL でも `.env` を読んで名前を確かめる
- ログインしていない人が下書きのプレビューの URL を開いたときは、ログイン画面へ転送せず 404 にする（転送すると、変えた URL が分かるため）

### サーバーの前提

- ウェブサーバーが、実在しない URL を `index.php` へ渡すこと（`sample.htaccess` の書き換えの規則）。`.php` で終わる URL（セッションの延長の要求など）も渡す。nginx では `location ~ \.php$` が先に当たって 404 になるので、`try_files $uri /index.php?$args;` などで `index.php` へ回す
- システム設定で `manager` 以外にして保存すると、フレンドリー URL と同じく `.htaccess` を確かめる（無ければ置き、書き換えの規則が無ければ足す。できなければ保存を断る）。nginx の設定は確かめられない
- IIS には `.htaccess` を置かないので、同じ書き換えを自分で設定してから変える
- `manager/` のフォルダーに置いた `.htaccess`（ベーシック認証・接続元の制限）や `.user.ini` は、変えた URL の要求には効かない（`.htaccess` があると、設定の欄に注意が出る）。使っているサイトは、サイトのルートの設定で変えた URL にも掛け直す

### 管理画面に入れなくなったとき

`.env` に `MANAGER_URL_NAME=manager` と書くと、システム設定の値によらず `manager/` で開く。DB やキャッシュは触らない。開いたら、システム設定を直して、`.env` の行を消す。

### DB の取り込み

`fixed_site_url` と同じく、`php evo.php db:import` と管理画面からの復元は、取り込み先の `manager_url_name` を残す。
