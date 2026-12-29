# API

`api.php` が、サイトの API の入口になる。URL とメソッドから処理を選び、JSON を返す。今あるのは、使えるルートの一覧を返すルートだけ。

管理画面の画面が使う JSON の入口（`manager/media/browser/evo/api.php` など）は、これとは別のもの。

## 有効にする

システム設定の「サイト」の「API」（`api_enabled`）を「有効」にすると応答する。初めは無効で、どの URL にも 403（`api_disabled`）を返す。

## URL

- `/api/v1/…`: 本体の API。`/api/evo/v1/…` の省略形
- `/api/<名前空間>/v<番号>/…`: 名前空間は半角の小文字・数字・ハイフンで、小文字から始める。本体の名前空間は `evo`
- `/api.php?route=/v1/…`: URL の書き換えが使えないサーバー、または下の規則が無いサイト

`/api/` で届いたときは、`route` の値を使わない。

### 書き換えの規則

`.htaccess` の `# BEGIN MODX`〜`# END MODX` の中に、`/api/` の URL を `api.php` へ渡す規則が入る（元は `sample.htaccess`）。既存のサイトでは、アップデートのときに本体が足す。

```
RewriteRule ^api/([a-z][a-z0-9-]*/)?v[0-9]+(/.*)?$ api.php [E=HTTP_AUTHORIZATION:%{HTTP:Authorization},L]
```

- `E=HTTP_AUTHORIZATION:…` は、`Authorization` ヘッダーを PHP へ渡すためのもの。PHP を FPM や CGI で動かすサーバーでは、これが無いと PHP に届かない
- 対象は `v1` のような版の番号がある URL だけ。`/api/` や `/api/guide` は、今までどおりサイトのページとして開く
- `/api/v1` のように版の番号と同じ形のページは、API が優先される。`.htaccess` に規則があるサイトでは、そのような URL のリソースを保存すると、管理画面が警告を表示する
- 目印の中をサイトが書き換えている `.htaccess` と、目印の無い `.htaccess` には足さない（nginx など `.htaccess` を使わないサーバーも同じ）。`/api/…` の形で使うときは、`RewriteRule ^(manager|assets)/.*$ - [L]` の次の行に上の規則を書く。書かなくても `/api.php?route=…` で使える

## 応答

本文は JSON（UTF-8）。エラーは次の形で返す。`code` はプログラムで見分けるための値、`message` は人が読む文（英語）。

```json
{"error": {"code": "route_not_found", "message": "No API route matches the URL."}}
```

| 状況 | ステータス | `code` |
| --- | --- | --- |
| API が無効 | 403 | `api_disabled` |
| サイトがメンテナンス中（`site_status` が 0。管理画面にログインしていても同じ） | 503 | `site_unavailable` |
| ルートが無い | 404 | `route_not_found` |
| ルートはあるが、メソッドが違う（`Allow` ヘッダーに使えるメソッドを入れる） | 405 | `method_not_allowed` |
| 処理の中で例外・PHP の警告・SQL の失敗が起きた（内容はシステムログに残し、応答には出さない） | 500 | `internal_error` |

- `HEAD` は `GET` のルートが応え、本文を返さない
- `OPTIONS` は 204 と `Allow` ヘッダーを返す
- アップデート待ちのあいだは、公開側のページと同じ 503（HTML）を返す
- 本体がエラーで止まるとき（`messageQuit()`）の応答は、`api.php` が `DocumentParser::$errorResponder` に入れた処理が出す。その前（`index.php` の起動の途中）に止まると、HTML の応答になる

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
- 認証と回数の制限の仕組みはまだ無い。公開してよい情報だけを返す

プラグインからルートを足す方法は、まだ無い。
