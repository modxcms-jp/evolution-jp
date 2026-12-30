# API

`api.php` が、サイトの API の入口になる。URL とメソッドから処理を選び、JSON を返す。ルートは、使えるルートの一覧（`GET /api/v1`）、トークンの持ち主（`GET /api/v1/me`。認証が必要）、公開中のリソース（`GET /api/v1/documents`。下の「公開中のリソースを読む」）、管理画面のユーザー向けのリソース（`GET /api/v1/manager/documents`。認証が必要。下の「管理画面のユーザーとしてリソースを読む」）。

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
| プラグインなどが `exit` や Fatal error で、応答を返さずに終わった。キャッシュを書けずに終わったときも同じ（システムログに残す） | 500 | `internal_error` |
| プラグインなどが画面の警告（`webAlertAndQuit()`・`alert()->dumpError()`）で止めた。`message` は警告の文 | 422 | `rejected` |

- `HEAD` は `GET` のルートが応え、本文を返さない
- `OPTIONS` は 204 と `Allow` ヘッダーを返す
- アップデート待ちのあいだは、公開側のページと同じ 503（HTML）を返す
- 本体がエラーで止まるとき（`messageQuit()`）の応答は `DocumentParser::$errorResponder`、画面の警告で止まるときの応答は `DocumentParser::$alertResponder` に、`api.php` が入れた処理が出す。`exit` と Fatal error は、`api.php` の shutdown 関数が 500 にする。その前（`index.php` の起動の途中）に止まると、HTML の応答になる
- 500 と 422 は、書き込みが済んだあとに起きることもある（書き込みのあとのイベントでプラグインが止めたときなど）。変更は残り、公開側のキャッシュが古いままのことがある。読み直して確かめ、必要ならキャッシュを消す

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
| ユーザーの設定「管理画面へのアクセス（全域）」が「いいえ」（`allow_manager_access`。戻せば、また使える） | ユーザーの設定 |
| ロールに「API トークンの発行」が無い（権限を戻せば、また使える） | ロールの編集画面 |

### 取り消し

次のときに、トークンを消す。

| きっかけ | 消す範囲 |
| --- | --- |
| 「API トークン」の画面の「取り消す」、`api-token:revoke` | その 1 つ |
| パスワードの変更（自分の画面・ユーザーの編集画面・CLI の `user:password`） | そのユーザーのすべて |
| ユーザーの削除 | そのユーザーのすべて |

## 公開中のリソースを読む

ログインしていない人が公開側のページで開けるリソースを、JSON で返す。別に作ったフロントエンドや、静的サイトの生成で使う。認証は要らない。

| ルート | 返すもの |
| --- | --- |
| `GET /api/v1/documents` | 一覧 |
| `GET /api/v1/documents/{id}` | 1 件（本文とテンプレート変数を含む） |

### 設定

システム設定の「サイト」の「API」で、次の 2 つを指定する。

- 「公開中のリソースを API で返す」（`api_public_documents`）: 初めは無効。無効のあいだはルートが無く、404（`route_not_found`）になる。`api_enabled` も有効にする必要がある
- 「API で返すテンプレート変数」（`api_public_tvs`）: チェックしたテンプレート変数だけを返す。設定には ID を持つので、名前を変えても選択は外れない

### 返すリソース

`published=1`・`deleted=0`・`privateweb=0`（文書グループで閲覧を制限していない）のリソース。cookie やトークンが付いていても、ログインしていない人として扱う。

- どこからもリンクしていないリソース、メニューに出さない・検索対象にしないリソースも返す
- 親が非公開でも、子は返す（ページも開ける）
- プラグイン、テンプレートに置いたスニペット、フォルダーごとの Basic 認証、IP アドレスでの制限は効かない。閲覧を制限するには文書グループを使う
- 要求のたびに、時刻の来た公開の予約を反映してから読む

### 引数

一覧の引数。どれも省ける。

| 引数 | 値 | 省いたとき |
| --- | --- | --- |
| `parent` | 親のリソースの ID。0 は最上位 | 絞らない |
| `depth` | 1〜10。`parent` の何段下までを含めるか。`parent` が必要 | 1 |
| `template` | テンプレートの ID（0 以上。0 はテンプレートなし） | 絞らない |
| `sort` | `id`・`pagetitle`・`menuindex`・`publishedon`・`editedon`。`-` を付けると降順 | `-publishedon` |
| `page` | 1 以上 | 1 |
| `per_page` | 1〜100 | 20 |
| `fields` | 返す項目を「,」でつないだもの（`fields=id,pagetitle,url`） | 全部 |

1 件の引数は `fields` だけ。知らない名前の引数は無視する。値が正しくなければ 400 を返す（範囲の外の数を丸めない）。更新の差分は `sort=-editedon` で新しい順に読んで取る。

### 項目

| 項目 | 型 | 一覧 | 1 件 |
| --- | --- | --- | --- |
| `id`・`parent`・`template`・`menuindex` | 数 | ○ | ○ |
| `type`（`document`・`reference`）・`contentType` | 文字列 | ○ | ○ |
| `pagetitle`・`longtitle`・`menutitle`・`description`・`introtext`・`alias` | 文字列 | ○ | ○ |
| `url`（作れないときは `null`） | 文字列か `null` | ○ | ○ |
| `isfolder`・`hidemenu`・`searchable` | 真偽値 | ○ | ○ |
| `publishedon`・`editedon`（ISO 8601、サイトのタイムゾーン） | 文字列か `null` | ○ | ○ |
| `content`（展開した HTML。ウェブリンクは `null`） | 文字列か `null` | | ○ |
| `tvs`（テンプレート変数の名前と値） | オブジェクト | | ○ |

- 文字列はタグを展開して返す。本文にはテンプレートの部分が入らない。テンプレートのスニペットが入れるプレースホルダーや、`regClientScript()` で登録した JavaScript・CSS も入らない
- `tvs` の値は出力ウィジェットを通さない（画像のテンプレート変数はパスを返す）。`checkbox`・`listbox-multiple` は配列にする
- ウェブリンクの `url` は、外部の URL を指すものはその URL、リソースを指すものはウェブリンク自身の URL（開くと転送される。フレンドリー URL が無効なサイトでは、指す先の URL）
- 本文とテンプレート変数の相対パス（`assets/images/…`・`/news/`）は、サイトの URL を基準に直して使う
- 文字列はタグを展開しただけの値なので、HTML に出すときは、使う側がエスケープする
- スニペットが転送や `exit` をすると、500（`internal_error`）になる。画面の警告（`webAlertAndQuit()`）で止めると、422（`rejected`）になる

### 応答の例

`GET /api/v1/documents?parent=5&per_page=2&fields=id,pagetitle,url,publishedon`:

```json
{
  "items": [
    {"id": 31, "pagetitle": "冬季休業のお知らせ", "url": "https://example.com/news/winter.html", "publishedon": "2026-12-20T10:00:00+09:00"},
    {"id": 28, "pagetitle": "新製品", "url": "https://example.com/news/new.html", "publishedon": "2026-12-01T09:00:00+09:00"}
  ],
  "total": 14, "page": 1, "per_page": 2
}
```

`GET /api/v1/documents/31`:

```json
{
  "id": 31, "type": "document", "contentType": "text/html",
  "pagetitle": "冬季休業のお知らせ", "longtitle": "", "menutitle": "", "description": "", "introtext": "12月29日から休みます。",
  "alias": "winter", "url": "https://example.com/news/winter.html",
  "parent": 5, "template": 3, "menuindex": 4,
  "isfolder": false, "hidemenu": false, "searchable": true,
  "publishedon": "2026-12-20T10:00:00+09:00", "editedon": "2026-12-21T15:30:00+09:00",
  "content": "<p>12月29日から1月4日まで…</p>",
  "tvs": {"thumbnail": "assets/images/winter.jpg", "tags": ["お知らせ", "店舗"]}
}
```

### エラー

| ステータス | `code` | 状況 |
| --- | --- | --- |
| 400 | `invalid_parameter` | 引数の値が正しくない |
| 404 | `document_not_found` | 返せるリソースがない。存在しない・非公開・ゴミ箱・閲覧制限を区別しない |

### キャッシュと別ドメインからの読み取り

- 200 の応答は `Cache-Control: public, max-age=60`。公開をやめた内容が残る時間は 60 秒まで
- `[!…!]` を含む値を返した応答と、「キャッシュ有効」を外したリソースの 1 件は `no-store`
- `Access-Control-Allow-Origin: *` を付けるので、別ドメインの JavaScript から読める。独自のヘッダーや `Content-Type` を付けない GET で読む（プリフライトには応えない）
- IP アドレスで閲覧を制限したサイトでも `Access-Control-Allow-Origin: *` が付くので、許可された人のブラウザーで開いた別のサイトの JavaScript から読める
- ページのキャッシュは読まず、書かない

## 管理画面のユーザーとしてリソースを読む

トークンを発行したユーザーが管理画面で開けるリソースを、保存されている値のまま返す。非公開・予約中・閲覧を制限したリソースも読める。認証が要る。公開・非公開・削除・復元は、下の「リソースの状態を変える」。作成と更新のルートは無い。

| ルート | 返すもの |
| --- | --- |
| `GET /api/v1/manager/documents` | 一覧 |
| `GET /api/v1/manager/documents/{id}` | 1 件（本文とテンプレート変数を含む） |

`api_enabled` が有効なら使える。「公開中のリソースを API で返す」の設定は関係しない。

```bash
curl -H "X-Api-Token: <値>" https://example.com/api/v1/manager/documents/31
```

### 読めるリソース

ロールに `view_document` が要る。

| 制限 | 一覧 | 1 件 |
| --- | --- | --- |
| 文書グループ・許可するリソースの外 | 含まない | 403 |
| `view_unpublished` が無いユーザーの、ほかの人が最後に編集した非公開のリソース | 含まない | 403 |
| ゴミ箱の中 | 含まない | 返す（`deleted` が `true`） |

- 文書グループや許可するリソースで絞られるユーザーと、`view_unpublished` が無いユーザーには、無い ID も 403 を返す。開けないリソースがあるかどうかを答えないため
- 認証を通る要求のたびに、管理画面の一覧と同じく、時刻の来た公開の予約を反映してから読む

### 引数と項目

引数は「公開中のリソースを読む」の引数に、次の 1 つを足したもの。

| 引数 | 値 | 省いたとき |
| --- | --- | --- |
| `published` | 0（非公開）か 1（公開） | 絞らない |

項目は「公開中のリソースを読む」の項目に、次を足したもの。一覧は `content` と `tvs` のほかを返し、`fields` で選べる。

| 項目 | 型 |
| --- | --- |
| `link_attributes` | 文字列 |
| `published`・`cacheable`・`richtext`・`donthit`・`deleted`・`has_draft`（下書きがある） | 真偽値 |
| `content_dispo`（0 か 1）・`publishedby`・`editedby`・`createdby`（ユーザーの ID） | 数 |
| `pub_date`・`unpub_date`・`createdon`（ISO 8601） | 文字列か `null` |

値が公開中のリソースの API と違うもの:

- 文字列はタグを展開せず、保存されているまま返す。`content` はウェブリンクではリンク先
- 下書きの中身は返さない
- `tvs` は、テンプレートに割り当てた TV のうち、ユーザーが変えられるもの（`site_tmplvar_access`）。`api_public_tvs` は関係しない。値を保存していない（既定値のままの）TV は `null`。`checkbox`・`listbox-multiple` は配列

### エラーとキャッシュ

| ステータス | `code` | 状況 |
| --- | --- | --- |
| 400 | `invalid_parameter` | 引数の値が正しくない |
| 401 | `unauthorized` | トークンが無いか使えない |
| 403 | `forbidden` | ロールに権限が無い、または読めるリソースでない |
| 404 | `document_not_found` | リソースが無い |

応答は `Cache-Control: no-store` で、`Access-Control-Allow-Origin` を付けない（トークンをブラウザーの JavaScript に置かない）。

## リソースの状態を変える

管理画面の公開・非公開・削除・ゴミ箱から戻す操作と同じことをする。権限も管理画面の操作と同じで、認証が要る。本文は送らない。

| ルート | 操作 | ロールの権限 |
| --- | --- | --- |
| `POST /api/v1/manager/documents/{id}/publish` | 公開する | `save_document`・`publish_document` |
| `POST /api/v1/manager/documents/{id}/unpublish` | 非公開にする | `save_document`・`publish_document` |
| `DELETE /api/v1/manager/documents/{id}` | ゴミ箱へ移す | `delete_document` |
| `POST /api/v1/manager/documents/{id}/restore` | ゴミ箱から戻す | `delete_document` |

```bash
curl -X POST -H "X-Api-Token: <値>" https://example.com/api/v1/manager/documents/31/publish
curl -X DELETE -H "X-Api-Token: <値>" "https://example.com/api/v1/manager/documents/12?with_children=1"
```

- 文書グループ・許可するリソースの外のリソースは 403。`view_unpublished` が無いユーザーが公開できるのは、`publishedby` が自分のリソースだけ。非公開にすると `publishedby` は消えるので、自分で非公開にしたものも公開し直せない
- 子のあるリソースの削除は 409（`has_children`）。`?with_children=1` を付けると子孫ごとゴミ箱へ移す（`0` と省略は同じ）。子がゴミ箱の中にしか無ければ、付けなくても移せる
- 一緒に動く子孫（復元では、ゴミ箱にある先祖も）に操作できないものがあれば 403 で、何も変えない
- 公開中のリソースの公開と、非公開のリソースの非公開は、何も変えずに 200 を返す（`OnDocPublished`・`OnDocUnPublished` も出ない。公開の予約は残る）
- 管理操作ログに、管理画面の同じ操作の番号で残し、文の終わりに「 (API)」を付ける

### 応答

公開と非公開は、終わったあとの 1 件を返す（項目は `GET` の 1 件と同じ）。そのユーザーが開けないリソース（`view_document` が無いときなど）は `{"id": 12}` だけを返す。削除は `{"id": 12, "trashed": [12, 13]}`、復元は `{"id": 12, "restored": [12, 13]}`。

### エラー

401・403・404 は `GET` と同じ。ほかに次を返す。`message` は、管理画面の警告と同じ文（そのユーザーの管理画面の言語）のことがある。

| ステータス | `code` | 状況 |
| --- | --- | --- |
| 400 | `invalid_parameter` | `with_children` が `0`・`1` でない |
| 409 | `document_deleted` | 公開・非公開・削除の対象がゴミ箱にある |
| 409 | `document_not_deleted` | 復元の対象がゴミ箱に無い |
| 409 | `protected_page` | サイトのトップなど、設定で使っているページ（子孫にある場合も） |
| 409 | `linked_document` | 本文の `[~ID~]` でリンクされているので削除できない |
| 409 | `has_children` | 子があり、`with_children=1` が無い |
| 422 | `rejected` | プラグインが止めた |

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
- 処理は `EvoApiRouter::respond()` か `EvoApiRouter::error()` の戻り値を返す。`echo` や `exit` をしない（`exit` で終わった要求は 500 になる）
- 認証が必要なルートは `add()` の代わりに `addAuthenticated()` で足す（引数は同じ）。`add()` で足したルートは、公開してよい情報だけを返す
- 認証は「誰か」を確かめるだけ。操作の権限は、処理の中で `manager()->can()` などで確かめ、無ければ `EvoApiRouter::error(403, 'forbidden', …)` を返す。文書を扱う処理は、文書ごとの範囲（`manager()->isDocumentInScope()` など。`assets/docs/permissions.md`）も確かめる
- 認証した要求では CSRF の確かめは要らない（cookie で認証しないため）。`$_SESSION` に書いた値は次の要求に残らない
- 回数の制限の仕組みは無い

プラグインからルートを足す方法は、まだ無い。
