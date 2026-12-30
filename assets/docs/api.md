# API

`api.php` が、サイトの API の入口になる。URL とメソッドから処理を選び、JSON を返す。今あるのは、使えるルートの一覧を返すルート（`GET /api/v1`）と、トークンの持ち主を返すルート（`GET /api/v1/me`。認証が必要）だけ。

管理画面の画面が使う JSON の入口（`manager/media/browser/evo/api.php` など）は、これとは別のもの。

## 有効にする

システム設定の「サイト」の「API」（`api_enabled`）を「有効」にすると応答する。初めは無効で、`/api/v1/…` の URL も今までどおりサイトのページとして扱う。`/api.php` を直接開くと 403（`api_disabled`）を返す。

`index.php` は、設定を読み込む前に振り分けるので、キャッシュの `basicConfig.php` に書き出した `$api_enabled` を見る。このファイルがまだ無いときは `api.php` に渡し、`api.php` が設定を確かめる。

## URL

- `/api/v1/…`: 本体の API。`/api/evo/v1/…` の省略形
- `/api/<名前空間>/v<番号>/…`: 名前空間は半角の小文字・数字・ハイフンで、小文字から始める。本体の名前空間は `evo`
- `/api.php?route=/v1/…`: URL の書き換えが使えないサーバー

`/api/` で届いたときは、`route` の値を使わない。

### 振り分け

`/api/…` の URL は、フレンドリー URL の規則でほかのページと同じく `index.php` に届き、`index.php` が `api.php` に渡す（`EvoApiRouter::isApiUrl()`）。API のための規則を `.htaccess` やサーバーの設定に足さない。

- 対象は `v1` のような版の番号がある URL だけ。`/api/` や `/api/guide` は、今までどおりサイトのページとして開く
- `/api/v1` のように版の番号と同じ形のページは、API を有効にすると開けない（API が優先される）。有効なあいだにそのような URL のリソースを保存すると、管理画面が警告を表示する
- 条件付き GET とページのキャッシュより前に分ける。あとに置くと、API に 304 やページのキャッシュが返る
- `.jpg`・`.png` などの画像の拡張子で終わる URL は、`sample.htaccess` の規則で `index.php` に届かない。ルートをそのような形にしない

## 応答

本文は JSON（UTF-8）。エラーは次の形で返す。`code` はプログラムで見分けるための値、`message` は人が読む文（英語）。

```json
{"error": {"code": "route_not_found", "message": "No API route matches the URL."}}
```

| 状況 | ステータス | `code` |
| --- | --- | --- |
| API が無効で、`/api.php` を開いた | 403 | `api_disabled` |
| サイトがメンテナンス中（`site_status` が 0。管理画面にログインしていても同じ） | 503 | `site_unavailable` |
| 認証が必要なルートで、トークンが無いか使えない（`WWW-Authenticate: Bearer` を付ける） | 401 | `unauthorized` |
| 認証は通ったが、ルートの処理に要る権限が無い（`/v1/me` は返さない） | 403 | `forbidden` |
| ルートが無い | 404 | `route_not_found` |
| ルートはあるが、メソッドが違う（`Allow` ヘッダーに使えるメソッドを入れる） | 405 | `method_not_allowed` |
| 処理の中で例外・PHP の警告・SQL の失敗が起きた（内容はシステムログに残し、応答には出さない） | 500 | `internal_error` |

- `HEAD` は `GET` のルートが応え、本文を返さない
- `OPTIONS` は 204 と `Allow` ヘッダーを返す
- アップデート待ちのあいだは、公開側のページと同じ 503（HTML）を返す
- 本体がエラーで止まるとき（`messageQuit()`）の応答は、`api.php` が `DocumentParser::$errorResponder` に入れた処理が出す。その前（`index.php` の起動の途中）に止まると、HTML の応答になる

## 認証

認証が必要なルートは、管理画面のユーザーが発行した API トークンを要求のヘッダーで受け取る。管理画面のログインの cookie では通らない。認証の要らないルートは、トークンが付いていても見ない。

認証を通った要求は、トークンを発行したユーザーの権限・文書グループ・許可するリソースで動く。PHP のセッションは始めず、`Set-Cookie` も返さない。

### トークンを発行する

- 管理画面: プロフィールの「API トークン」で、名前と期限（30日・90日・1年・無期限。初めは 1 年）を指定して発行する。値は発行したときだけ表示される
- CLI: `php evo.php api-token:issue --user=<ID> --name=<名前> [--days=30|90|365|0]`（`manager/includes/cli/README.md`）

どちらも、ロールに「API トークンの発行」（`issue_api_token`）が要る。初めは管理者のロールにだけ付いている。

プログラムに渡すトークンは、使う操作の権限だけを持つロールの、専用のユーザーで発行するのを勧める。漏れたときに使える範囲が、そのユーザーの権限に限られる。

### トークンを送る

次のどちらかのヘッダーで送る。

```bash
curl -H "Authorization: Bearer <値>" https://example.com/api/v1/me
curl -H "X-Api-Token: <値>" https://example.com/api/v1/me
```

- `X-Api-Token` があれば、そちらだけを見る（合わなくても `Authorization` は試さない）。Basic 認証を掛けたサイトでは、`Authorization` を Basic 認証が使うので、`X-Api-Token` を使う
- PHP を FPM で動かす Apache では、同梱の `.htaccess` のままだと `Authorization` が PHP に届かない（`/api/v1/…` でも、`/api.php?route=…` でも）。`X-Api-Token` を使う
- URL のクエリや本文では受け取らない
- 値が通信の途中で読まれないように、HTTPS で使う

### 401 になる原因

どの原因でも、応答は同じ 401 になる。

| 原因 | 確かめるところ |
| --- | --- |
| ヘッダーが届いていない・値が違う・取り消されている | プロフィールの「API トークン」の一覧、送っているヘッダー |
| 期限が過ぎている | 一覧の「期限」 |
| ユーザーがブロックされている（ブロック・ブロックの期間）。ログインの失敗の回数による一時的なロックでは止まらない | ユーザーの編集画面 |
| ユーザーの「IPアドレス制限」「曜日制限」に合わない。IPアドレス制限があるときは、接続元の IP アドレスの逆引きの結果が元の IP アドレスと一致しない接続も通らない | ユーザーの設定 |
| ロールに「API トークンの発行」が無い（権限を戻せば、また使える） | ロールの編集画面 |

### 取り消し

次のときに、トークンを消す。

| きっかけ | 消す範囲 |
| --- | --- |
| 「API トークン」の画面の「取り消す」、`api-token:revoke` | その 1 つ |
| パスワードの変更（自分の画面・ユーザーの編集画面・CLI の `user:password`） | そのユーザーのすべて |
| ユーザーの削除 | そのユーザーのすべて |

## ルートの足し方

本体のルートは `manager/includes/api_routes.inc.php` に書く。振り分けは `EvoApiRouter`（`manager/includes/api_router.class.inc.php`）が行う。

```php
$router->add('GET', '/evo/v1/items/{id}', static function (array $params): array {
    return EvoApiRouter::respond(['id' => $params['id']]);
});
```

- `{id}` は「/」を含まない 1 区切りに合い、URL デコードした文字列で渡る。型の確かめと DB に渡す前の安全化は、処理の側で行う。「/」を含む値は、多くのサーバーが URL の中の `%2F` を断るので、パスでなくクエリで受け取る
- 先に登録したルートから順に見る。`/items/latest` のような決まった名前は、`/items/{id}` より先に登録する
- 同じメソッドとパスを 2 度登録すると、例外になる
- 処理は `EvoApiRouter::respond()` か `EvoApiRouter::error()` の戻り値を返す。`echo` や `exit` をしない
- 認証が必要なルートは `add()` の代わりに `addAuthenticated()` で足す（引数は同じ）。`add()` で足したルートは、公開してよい情報だけを返す
- 認証は「誰か」を確かめるだけ。操作の権限は、処理の中で `manager()->can()` などで確かめ、無ければ `EvoApiRouter::error(403, 'forbidden', …)` を返す。文書を扱う処理は、文書ごとの範囲（`manager()->isDocumentInScope()` など。`assets/docs/permissions.md`）も確かめる
- 認証した要求では CSRF の確かめは要らない（cookie で認証しないため）。`$_SESSION` に書いた値は次の要求に残らない
- 回数の制限の仕組みは無い

プラグインからルートを足す方法は、まだ無い。
