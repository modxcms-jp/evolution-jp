# ExecPlan: 公開中のリソースを JSON で読める API

## Purpose / Big Picture

別に作ったフロントエンド（Next.js・アプリなど）や静的サイトの生成から、公開中のリソースを JSON で読めるようにする。終わると、`GET /api/v1/documents` が一覧を、`GET /api/v1/documents/12` が本文とテンプレート変数（TV）を含む 1 件を返す。返すのは、ログインしていない人が公開側のページで開けるリソースだけ。

## Progress

- [x] (2026-12-30) 今のコードを調べて計画を書き直した
- [x] (2026-12-30) 本人が、設定・返す TV・名前・media の 4 点を決めた（Decision Log）
- [x] (2026-12-30) #674（PR #2558）が main に入り、このブランチに取り込んだ
- [x] (2026-12-30) 手順 1: 設定
- [x] (2026-12-30) 手順 2: 本文を展開する処理
- [x] (2026-12-30) 手順 3: 一覧と 1 件のルート
- [x] (2026-12-30) 手順 4: TV
- [x] (2026-12-30) 手順 5: 文書とスモークテスト
- [x] (2026-12-30) 手順 6: 非公開の内容が漏れないことの検証（検証表はすべて期待どおり。PHP 7.4 と 8.4）
- [x] (2026-12-30) 自己レビューと検証の指摘を直した（`depth` の一覧の取りこぼし、`template=0`、設定の文言、`api.md` の説明）

## Surprises & Discoveries

コードを読んで確かめたこと（2026-12-30。動かして確かめるのは手順 6）。行の番号は変わるので、関数の名前で探す。

- 公開側のページは、`getDocumentObject()` が `privateweb` と閲覧者の所属で絞り、`prepareResponse()` が `published` と `deleted` を見る。祖先の状態は見ない。親が未公開でも、子のページは開ける。`use_udperms` も見ない（`privateweb` は保存のときに計算した列）
- エイリアスの URL は、祖先がゴミ箱にあると 404 になる（`getIdFromAlias()` が `deleted=0` でたどる）。同じリソースも `index.php?id=N` では開ける。ゴミ箱へ移す処理は子孫も移すので、ふつうは起きない
- 公開日・公開終了日は、列の日時を毎回比べているのではない。`executeParser()` が呼ぶ `updatePublishStatus()` が、時刻の来た予約を `published` に反映する。**`api.php` は `executeParser()` を通らないので、そのままでは、公開終了日を過ぎたリソースが、次に誰かがページを開くまで返り続ける**
- **`$_GET` などからタグの記号を崩す処理（`sanitizeVars()`）も、`executeParser()` だけが呼ぶ。** これを通さずに API で本文のタグを展開すると、リクエストの値を出力するスニペットを通して、URL に書いた `[[…]]` が動く
- 本文だけでなく、`introtext`・`description` などの短い項目にもタグを書ける。一覧でそのまま返すと、スニペットの名前や引数（メールの宛先など）が見える。`@` で始まる値も、`enable_bindings` が有効ならページでは展開される
- 公開側のページは、TV の権限（`site_tmplvar_access`）を見ない。これは管理画面での編集の制限。テンプレートに書いていない TV（社内向けのメモなど）は、ページには出ていないが、公開・非公開の印は無い
- `getDocumentObject()` は、文書の行と、そのテンプレートのすべての TV（既定値を含む）を 2 回の問い合わせで返す
- `makeUrl()` は、別名をまだ読んでいない文書に当たると、その文書と、同じ親の文書すべてを読む（`getAliasListing()`・`setAliasListingByParent()`）。一覧で使うと、親の数だけ問い合わせが増え、子の多いフォルダーでは多くの行を読む
- #674 のあとの `api.php` はセッションを始めず、`$_SESSION` は空。cookie が付いていても、公開のルートは常に「ログインしていない人」として動く。`Cache-Control: no-store` は、ルートの処理が同じ名前のヘッダーを返せば上書きされる
- スニペットの中の `sendRedirect()`・`sendErrorPage()`・`exit` は、その場で応答を終える。ページでも同じ

実装と検証で分かったこと:

- `/api/…` の要求は `index.php` を 2 度通る。`basicConfig.php` を `include_once` で読んでいたので、2 度目は予約の時刻が既定値の 0 に戻り、公開終了日を過ぎた文書が返っていた。`include` に変えて直した
- `getChildIds()` は「パス/別名」をキーにするので、別名が重なる文書が落ちる
- テキスト型の TV の `@SELECT` は、main の公開側のページでもエラーになる（#2569）

## Decision Log

2026-02-14 の案の決定（`rest/controllers/` の作り・回数の制限・合計件数のヘッダー・media・`q` での検索・`executeParser()` を通らないことに触れていない点）は、今の API の作り（#671・#674）と合わないので、すべて下で置き換えた。

- 2026-12-30 / 本人 / 設定を分ける。書き込みの自動化（#676）のために API を有効にしたサイトで、知らないうちに全リソースの一覧が誰でも読めるようになるのを避ける。どこからもリンクしていないページも一覧に出るうえ、プラグインや、フォルダーごとの Basic 認証で守っているページは、API ではその守りを通らない
- 2026-12-30 / 本人 / TV は選んだものだけを返す。ページに出しているかを本体は判断できない。設定には名前でなく ID を持つので、名前を変えても選択が外れない。TV の表に列を足す案は、マイグレーション・編集画面・複製・manifest.json まで手が入るのでやめた。設定なら、公開している TV が 1 か所で分かる
- 2026-12-30 / 本人 / パスは `documents`、項目はタグ（`[*pagetitle*]`）・DB の列と同じ名前にする。対応の表が要らず、#676 の書き込みでも同じ名前を使える。型だけ JSON に合わせる（数・真偽値・日時）
- 2026-12-30 / 本人 / media は作らない。ファイルには公開・非公開の印が無く、一覧にすると、どこにも載せていないファイルの名前が分かる。フロントエンドが要る画像は、本文と TV の値にパスがある
- 2026-12-30 / Claude / 読めるかの条件は `published=1 AND deleted=0 AND privateweb=0`。ログインしていない人のページの条件（上の調査）と同じで、`EvoApiDocuments::visible()` の 1 か所に書き、一覧・件数・1 件がどれも使う。一覧に使える既存の関数は無い（`getActiveChildren()`・`getDocumentChildren()` は親が 1 つに決まり、`getDocuments()` は ID の指定が要る）。1 件の取得は、これに加えてページと同じ `getDocumentObject()` を通す
- 2026-12-30 / Claude / 親が未公開・ゴミ箱の子は、ページと同じく返す。API だけ別の決まりにすると、どちらが正しいか分からなくなる
- 2026-12-30 / Claude / 文書が無い・未公開・ゴミ箱・閲覧制限のどれも、同じ 404（`document_not_found`）にする。ページは閲覧制限に 403 を返すが、API では有るかどうかも答えない
- 2026-12-30 / Claude / 本文はタグを展開して返す。展開前の値は、スニペットの名前や引数が見え、使う側も展開できない。展開は、ページと同じ `parseDocumentSource()` と仕上げの処理で行う。費用は、キャッシュの無いページを開くのと同じかそれより少ない。本文は 1 件のときだけ返す
- 2026-12-30 / Claude / 短い項目は、タグか `@` の値を含むときだけ、同じ処理で展開する。多くのリソースでは含まないので、一覧の問い合わせは増えない
- 2026-12-30 / Claude / テンプレートは使わない。テンプレートのスニペットが入れるプレースホルダーや、`regClientScript()` で登録した JS・CSS は、API の本文には入らない。`OnWebPageInit`・`OnLoadWebDocument`・`OnWebPagePrerender` も出さない（ページではないため）。`OnLoadDocumentObject`・`OnParseDocument`・`OnMakeUrl` は、使う関数の中で出る
- 2026-12-30 / Claude / ページのキャッシュ（`page_cache`）は読まず、書かない。API の要求では `cache_type` を 0 にする
- 2026-12-30 / Claude / TV は出力ウィジェットを通さない。画像の TV なら `<img>` でなくパスを返す。`@` の値は、ページと同じ `tvProcessor()` が処理する（`enable_bindings` が無効なら、ページと同じく「@Bindings is disabled.」になる）。複数選べる種類（`checkbox`・`listbox-multiple`）は配列にする
- 2026-12-30 / Claude / 一覧には TV と本文を入れない。1 件ごとの問い合わせが要るため。サムネイル付きの一覧の求めが出たら、まとめて読む形で足す（項目が増えるだけなので、使う側は壊れない）
- 2026-12-30 / Claude / 返さない: 作成者・更新者・公開者の ID、`privateweb`・`privatemgr`・`published`・`deleted`、`pub_date`・`unpub_date`（公開を終える予定）、`createdon`・`richtext`・`cacheable`・`donthit`
- 2026-12-30 / Claude / メニューに出さない（`hidemenu`）・検索対象にしない（`searchable`）リソースも、ページは開けるので返す。使う側が選べるように、2 つの値を入れる
- 2026-12-30 / Claude / ウェブリンクは `type` を `"reference"`、`content` を `null` にし、`url` で行き先を伝える。`url` は `[~id~]` と同じ `makeUrl()`
- 2026-12-30 / Claude / 絞り込みは `parent`・`depth`・`template` だけ。更新の差分は `sort=-editedon` で新しい順に読めば取れる。並びは `sort` 1 つで、`-` を付けると降順
- 2026-12-30 / Claude / 件数は本文の `total`。ヘッダーにすると、別ドメインの JS から読むための設定が要る
- 2026-12-30 / Claude / 正しくない値は 400（`invalid_parameter`）。上限で丸めると、足りないことに気づけない。知らない名前の引数は、計測用の引数が付くことがあるので無視する
- 2026-12-30 / Claude / 応答は 60 秒だけキャッシュさせる（`Cache-Control: public, max-age=60`）。公開をやめた内容が残る時間も 60 秒まで。`[!…!]` を展開した応答と、「キャッシュ有効」を外したリソースの 1 件は `no-store` のまま（人や時刻で変わるため）。条件付き GET は作らない。本文を作ってからでないと答えられず、軽くならない
- 2026-12-30 / Claude / 公開のルートの応答に `Access-Control-Allow-Origin: *` を付ける。cookie もトークンも見ないので、どのサイトの JS が読んでも、直接開くのと同じ内容。認証の要るルートには付けない
- 2026-12-30 / Claude / `depth` が 2 以上の一覧は、`getChildIds()` を使わず、`EvoApiDocuments::descendantIds()` で 1 段ずつ ID を集める。`depth=1` を順にたどった結果と一致させるため
- 2026-12-30 / Claude / `template=0`（テンプレートなし）も受け付ける。応答が `template: 0` を返すので、その値で絞れるようにする
- 2026-12-30 / Claude / PR は 1 つ。作業のブランチが Issue に紐づいていて、マージで Issue が閉じるため。設定は初めは無効で、途中の状態を出す利点も無い

## Outcomes & Retrospective

2026-12-30。公開中のリソースの一覧と 1 件を、認証なしの API で返せるようになった。設定は初めは無効。約 1 万件のサイトで、一覧 100 件は問い合わせ 9〜13 回・およそ 35〜60 ms（同じ件数の Ditto のページは約 80 ms）。`depth=3` では約 100 ms（ID の集め方を直す前の計測。直したあとは、問い合わせが段の数だけで、件数では増えないことを確かめた）。`site_content` に索引は足していない。

公開側のページを cookie なしで開いた結果と並べる検証表は、非公開の条件を 1 か所にまとめる設計と合っていて、状態ごとの漏れをすべて確かめられた。取りこぼし（返すべき文書が落ちる）は表に無く、`depth` の不具合は検証の担当が表の外で見つけた。絞り込みを足すときは、既知の結果との一致も表に入れる。

## Context and Orientation

用語:

- リソース: 画面での呼び名。コードでは文書（document）で、表は `site_content`
- TV: テンプレート変数。値は `site_tmplvar_contentvalues`、空なら `site_tmplvars.default_text`
- タグ: 本文などに書く `[[スニペット]]`・`[!スニペット!]`（毎回動かす）・`{{チャンク}}`・`[*項目*]`・`[(設定)]`・`[~12~]`（リンク）

今のコード（#674 のあと）:

- `api.php`: 入口。`api_enabled` とメンテナンス中を確かめ、ルートの処理の戻り値を JSON にする。例外と PHP の警告は 500（`internal_error`）
- `manager/includes/api_router.class.inc.php`・`api_routes.inc.php`: 振り分けとルートの一覧。`add()` は誰でも、`addAuthenticated()` はトークンが要る
- `manager/includes/traits/document.parser.request-response.trait.php`: `executeParser()`・`sanitizeVars()`・`outputContent()`
- `manager/includes/traits/document.parser.document-tree.trait.php`: `getDocumentObject()`・`getChildIds()`
- `manager/includes/traits/document.parser.url-alias.trait.php`: `makeUrl()`・`setAliasListingByParent()`
- `manager/includes/traits/document.parser.tv.trait.php`: `tvProcessor()`
- `manager/includes/settings_form.definition.inc.php`・`settings_form.class.inc.php`: 設定画面

先に読む文書: `assets/docs/api.md`・`database.md`・`permissions.md`（公開側の絞り込み）・`template-system.md`・`global-settings.md`・`testing.md`。

## Plan of Work

ルートの処理は、新しいクラス `EvoApiDocuments` に置く。`DocumentParser` には、公開側のページと同じ準備をするメソッドと、文書の項目を 1 つ展開するメソッドを足す。どちらも `private` の処理を使うので、trait の中に置く。

1 つの要求は次の順に動く。

1. `preparePublicRead()`: 基準の時刻を決め、リクエストの値を無害化し、時刻の来た予約を反映し、ページのキャッシュを使わないようにする（`executeParser()` の冒頭と同じ仕事）
2. 引数を読んで確かめる
3. `visible()` の条件で行を読む
4. 要るときだけタグを展開し、決まった項目だけの配列にする

`DocumentParser` への影響: `executeParser()`・`parseDocumentSource()`・`postProcess()` は変えない。`prepareResponse()` が呼ぶ `outputContent()` は、連続する 3 つの仕上げ（残ったタグの掃除・リンクタグ・`\[\[` を戻す）を 1 つの private メソッドに分けるだけで、順も結果も変えない。API は `prepareResponse()` と `postProcess()` を通らず、ページのキャッシュに影響しない。予約の反映でキャッシュが消えるのは、ページを開いたときと同じ。

### ルートと引数

| ルート | 引数 |
| --- | --- |
| `GET /v1/documents` | `parent`（親の ID。0 は最上位）、`depth`（1〜10。既定 1。`parent` があるときだけ）、`template`（ID）、`sort`（`id`・`pagetitle`・`menuindex`・`publishedon`・`editedon`。`-` で降順。既定 `-publishedon`）、`page`（既定 1）、`per_page`（1〜100。既定 20）、`fields` |
| `GET /v1/documents/{id}` | `fields` |

`fields` は、返す項目を「,」でつないだもの（`fields=id,pagetitle,url`）。省くと全部。

### 項目

| 項目 | 型 | 一覧 | 1 件 |
| --- | --- | --- | --- |
| `id`・`parent`・`template`・`menuindex` | 数 | ○ | ○ |
| `type`（`document`・`reference`）・`contentType` | 文字列 | ○ | ○ |
| `pagetitle`・`longtitle`・`menutitle`・`description`・`introtext`・`alias` | 文字列 | ○ | ○ |
| `url`（`makeUrl()` の `full`。作れないときは `null`） | 文字列か `null` | ○ | ○ |
| `isfolder`・`hidemenu`・`searchable` | 真偽値 | ○ | ○ |
| `publishedon`・`editedon`（ISO 8601、サイトのタイムゾーン。値が 0 なら `null`） | 文字列か `null` | ○ | ○ |
| `content`（展開した HTML。ウェブリンクは `null`） | 文字列か `null` | | ○ |
| `tvs`（TV の名前 => 値。返す TV が無ければ `{}`） | オブジェクト | | ○ |

### 応答の例

`GET /api/v1/documents?parent=5&sort=-publishedon&per_page=2&fields=id,pagetitle,url,publishedon`:

    {
      "items": [
        {"id": 31, "pagetitle": "冬季休業のお知らせ", "url": "https://example.com/news/winter.html", "publishedon": "2026-12-20T10:00:00+09:00"},
        {"id": 28, "pagetitle": "新製品", "url": "https://example.com/news/new.html", "publishedon": "2026-12-01T09:00:00+09:00"}
      ],
      "total": 14, "page": 1, "per_page": 2
    }

`GET /api/v1/documents/31`:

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

エラー:

    404 {"error": {"code": "document_not_found", "message": "No public document has this ID."}}
    400 {"error": {"code": "invalid_parameter", "message": "Invalid value for \"per_page\"."}}

## Concrete Steps

作業の場所はブランチ `feat/675-read-api` のワークツリーの直下。始める前に #674 が main に入っていることを確かめ、main を取り込む（`MODX_SESSIONLESS` と `addAuthenticated()` があること）。PHP は Docker の検証環境（`adaptive-validation-runner` スキル）で動かす。

### 1. 設定

- `manager/includes/default.config.php`: `'api_public_documents' => '0'` と `'api_public_tvs' => ''`（返す TV の ID を「,」でつないだもの）
- `manager/includes/settings_form.definition.inc.php`: 「サイト」のタブに小見出し「API」（`settings_section_api`）を足し、`api_enabled` をそこへ移す（キーと保存は変えない）。続けて次の 2 行を置く
  - `api_public_documents`: `type` は `enabled`、`showIf` は `['api_enabled', '1']`
  - `api_public_tvs`: `type` は `checkboxes`、`showIf` は `['api_public_documents', '1']`、`options` は `EvoSettingsForm::templateVariables()`
- `manager/includes/settings_form.class.inc.php`: `templateVariables(): array` を `roles()` の隣に足す。`[ID => 名前（見出し）]` を名前の順に返す。`checkboxes()` は表示名をエスケープしないので、ここで `hsc()` する
- `manager/includes/lang/ja.php`・`en.php`:

| キー | 日本語 |
| --- | --- |
| `settings_section_api` | API |
| `api_public_documents_title` | 公開中のリソースを API で返す |
| `api_public_documents_message` | 公開中のリソースのリソース名・要約・本文などを、誰でも /api/v1/documents から読めるようにします。どこからもリンクしていないリソースも一覧に含まれます。リソースグループで閲覧を制限したリソースは返しません。プラグイン・テンプレートに置いたスニペット・Basic 認証・IP アドレスで閲覧を制限しているページの内容も読めるようになるので、そのようなサイトでは有効にしないでください。 |
| `api_public_tvs_title` | API で返すテンプレート変数 |
| `api_public_tvs_message` | チェックしたテンプレート変数の値を、リソースと一緒に返します。ページに表示していない値も読めるようになるので、公開してよいものだけを選んでください。 |

期待: 設定画面で 2 つの行が出入りし、TV を選んで保存すると `system_settings` に `3,7` の形で入る。全部外して保存すると空になる。名前に `<b>` を含む TV も文字のまま出る。

コミット: `feat(settings): 公開中のリソースを API で返す設定を追加`

### 2. 本文を展開する処理

`manager/includes/traits/document.parser.request-response.trait.php`:

- `outputContent()` の `cleanUpMODXTags()`・`rewriteUrls()`・`RecoveryEscapedTags()` の部分を `private function finishTags($content)` に分け、`outputContent()` がこれを呼ぶ
- `public function preparePublicRead(): void`: `setBaseTime()`、`sanitizeVars()`、`updatePublishStatus()` の順に呼び、最後に `$this->config['cache_type']` と `$GLOBALS['cache_type']` を 0 にする（予約の反映は設定を読み直すので、最後に置く）
- `public function renderDocumentField(array $documentObject, string $field): array`: 戻り値は `[展開した値, キャッシュしてよいか]`
  1. 今の `documentIdentifier` と `documentObject` を控え、`$documentObject` とその `id`（文字列）に入れ替える。`resetExpansions()` を呼ぶ（前の文書の控えで、循環と誤って判定しないため）
  2. `parseDocumentSource("[*{$field}*]")`
  3. 結果に `[!` があれば「キャッシュしてよいか」を false にし、`parseNonCachedSnippets()` を通す
  4. `finishTags()`、`normalizeSiteStartUrl()`
  5. `finally` で、控えた 2 つを戻す

`manager/includes/traits/document.parser.url-alias.trait.php`:

- `setAliasListingByParent()` の繰り返しの中身（1 行から `aliasListing` を作る）を `public function addAliasListing(array $row): void` に分ける。使う列は `id`・`alias`・`isfolder`・`parent`。既にあれば何もしない

期待: タグの展開の回帰テスト（`node .github/validation/tag-regression.js`）が、変更の前と後で同じ結果になる。

コミット: `refactor(parser): 文書の項目を 1 つだけ展開する処理を分ける`

### 3. 一覧と 1 件のルート

`manager/includes/api_documents.class.inc.php`（新規。クラス `EvoApiDocuments`、メソッドはすべて static）:

- `index(): array`・`show(string $id): array`: ルートの処理。先頭で `evo()->preparePublicRead()` を呼ぶ。`InvalidArgumentException` は 400 にする
- `listParams(array $query): array`: 引数を確かめ、`parent`・`depth`・`template`・`sort`・`desc`・`page`・`per_page`・`fields` の配列にする。DB と `$modx` に触れない。値があって読めないときは `InvalidArgumentException`。`parent` は `to_uintvar()`、ほかの数は `to_intvar()`。`parent` の無い `depth` も 400
- `fields($value, array $allowed): array`: 知らない名前は `InvalidArgumentException`（一覧の `content`・`tvs` もこれになる）
- `visible(): EvoQuery`（private）: `db()->table('site_content')->where('published', 1)->where('deleted', 0)->where('privateweb', 0)`。読めるかの条件はここだけに書く
- `needsRendering(string $value): bool`: `[` か `{` を含む、`@` で始まる、`<@` か `<!--@` を含む、のどれか
- `present(array $row, array $fields): array`: 決まった項目だけを、JSON の型にして返す。`url` と展開した値は、先に `$row` に入れておく（DB と `$modx` に触れない）

`index()` の動き: `parent` があれば、`depth` が 1 なら `where('parent', …)`、2 以上なら `whereIn('id', self::descendantIds($parent, $depth))`。先に `count()` し、`page` がその範囲を超えていれば行を読まずに空の `items` を返す（大きい `page` で掛け算があふれるのも防ぐ）。並びは指定の列、続けて同じ向きの `id`。読むのは一覧の項目の列だけで、`content` は読まない。各行を `addAliasListing()` に渡してから `makeUrl()` を呼ぶ。短い項目に `needsRendering()` が真のものがあれば、その文書だけ `getDocumentObject('id', $id)` を読んで `renderDocumentField()` を通す。

`show()` の動き: `to_intvar($id)` が 0 か、`visible()->where('id', $id)->exists()` が偽なら 404。`getDocumentObject('id', $id)` を読み、false なら 404。`content` はウェブリンクなら `null`、ほかは必ず `renderDocumentField()` を通す（`fields` に無いときは呼ばない）。

応答のヘッダー: 400・404 を含むすべてに `Access-Control-Allow-Origin: *`。200 で、どの値も「キャッシュしてよい」なら `Cache-Control: public, max-age=60`。1 件は、`cacheable` が 1 であることも条件。

`manager/includes/api_routes.inc.php`: `evo()->config('api_public_documents')` が有効なときだけ、2 つのルートを `add()` する。無効なら `route_not_found` になり、`/v1` の一覧にも出ない。

`tests/Unit/ApiDocumentsTest.php`（新規）: `listParams()`・`needsRendering()`・`present()`。

期待: `curl -s http://<検証環境>/api/v1/documents` が一覧を返す。設定が無効なら 404。単体テストが PHP 7.4 と 8.4 で通る。

コミット: `feat(api): 公開中のリソースの一覧と 1 件を返す`

### 4. TV

`EvoApiDocuments::tvs(array $documentObject): array` を足す。`getDocumentObject()` が返した TV（値が配列の項目）のうち、`tvid` が `api_public_tvs` にあるものを扱う。

- 値を `['display' => '', 'sep' => '||'] + $tv` にして（`+` は左が勝つ）、`$documentObject['api_tv']` に入れ、`renderDocumentField($documentObject, 'api_tv')` を通す。名前に `:` や `|` があってもタグとして正しく読まれ、出力ウィジェットも通らない
- `type` が `checkbox`・`listbox-multiple` なら、`||` で分けた配列にする（空なら `[]`）
- 返す TV が無ければ `(object) []`

期待: 選んだ TV だけが `tvs` にあり、画像の TV はパスになる。値を入れていない TV は既定値になる。

コミット: `feat(api): 選んだテンプレート変数をリソースと一緒に返す`

### 5. 文書とスモークテスト

- `assets/docs/api.md`: 「公開中のリソースを読む」の節を足す。設定、引数、項目、応答の例、エラーの 2 つの `code`、キャッシュの 60 秒、別ドメインから読めること。あわせて次も書く
  - 本文にはテンプレートの部分が入らない。スニペットが転送や `exit` をすると、JSON でなくその応答が返る
  - 本文と TV の相対パス（`assets/images/…`・`/news/`）は、サイトの URL を基準に直す
  - 文字列はタグを展開しただけの値なので、HTML に出すときは、使う側がエスケープする
  - プラグインや Basic 認証での制限は効かない。閲覧を制限するには文書グループを使う
- `assets/docs/permissions.md` の「公開側（Web 側）の絞り込み」に API の条件を 1 行、`method-index.md` に `renderDocumentField()`・`addAliasListing()`、`global-settings.md` のタブの表に小見出し「API」
- `.github/validation/smoke.js`: API トークンの確認の隣に足す。公開・未公開・閲覧制限（`privateweb=1`）の 3 件で一覧と 1 件を確かめ、設定と文書を元に戻す
- コミットの前に `/doc-audit`

コミット: `docs(api): 公開中のリソースを読む API の使い方を書く`、`test(api): 公開中のリソースの API をスモークテストに足す`

### 6. 検証

下の表をすべて流し、結果を Progress に書く。`security-lint`・`lang-key-lint`・`doc-ref-lint`・単体テスト・スモークテスト・タグの展開の回帰テストも流す。

## Validation and Acceptance

### 非公開の内容が漏れないこと

ページは cookie の無い要求で開く。ID の URL は `/index.php?id=N`。断りの無い行は、どちらの URL でも同じ。`page_cache` は、確かめる前に空にする。

| 状態 | 公開側のページ | 1 件 | 一覧と `total` |
| --- | --- | --- | --- |
| 公開中 | 200 | 200 | ある |
| 未公開 | 404 | 404 | 無い |
| 公開日が先（`published=0`） | 404 | 404 | 無い |
| 公開日が過ぎ、まだ反映されていない（API を先に開く） | 200 | 200 | ある |
| 公開終了日が過ぎ、まだ反映されていない（API を先に開く） | 404 | 404 | 無い |
| ゴミ箱 | 404 | 404 | 無い |
| 閲覧制限（`privateweb=1`） | 403 | 404 | 無い |
| 閲覧制限のあと `use_udperms` を無効にした | 403 | 404 | 無い |
| 管理側だけの制限（`privatemgr=1`） | 200 | 200 | ある |
| 親が未公開・親が閲覧制限 | 200 | 200 | ある |
| 親だけがゴミ箱（DB で直接作る） | ID の URL は 200、エイリアスの URL は 404 | 200 | ある |
| メニューに出さない・検索対象にしない | 200 | 200（値で分かる） | ある |
| ウェブリンク | 301 | 200、`content` は `null` | ある |
| エラーページ・閲覧制限の告知のページ | 200 | 200 | ある |
| メンテナンス中（`site_status=0`） | 503 | 503 | 503 |

次の要求でも、表の「1 件」と「一覧」の結果が変わらないこと: 管理者・Web ユーザーのログインの cookie を付ける、API トークンを付ける（正しい値・でたらめな値）、`?revision=1`、`?mgr_preview=x`、`?baseTime=2000000000`。

応答に出ないこと: 項目の表に無い列の名前、選んでいない TV の名前と値、テンプレートに無い TV、展開前のタグ（`introtext`・`description` に `[[s? &to=a@example.com]]` や `{{chunk}}` を書いた文書を、一覧と 1 件の両方で見る）。閲覧制限のリソースの題名が、`parent`・`template`・`sort` のどの組み合わせでも出ないこと。

### 展開

| 本文など | 期待 |
| --- | --- |
| `[[スニペット]]`・`{{チャンク}}`・`[*pagetitle*]`・`[(site_name)]`・`[~12~]`・`\[\[` | テンプレートを「使わない（空白）」にした同じ文書のページの出力と一致する |
| `getv('q')` を出力する `[!スニペット!]` に `?q=[[別のスニペット]]` | ページでも API でも、別のスニペットは動かない |
| `[!スニペット!]` のある本文、「キャッシュ有効」を外した文書 | `Cache-Control: no-store` |
| ふつうの本文 | `Cache-Control: public, max-age=60` |
| 本文が自分を読む（`[*content*]`） | ページと同じ結果で終わる |
| 一覧に、同じタグを `introtext` に書いた 2 つの文書 | それぞれの値で展開される（前の文書の値が混ざらない） |
| `sendErrorPage()` を呼ぶスニペット | HTML の 404。`page_cache` の行は増えない |
| 警告を出すスニペット | 500 `internal_error`（ページも 500） |
| `@INHERIT`・`@SELECT` の TV（`enable_bindings` を有効と無効で） | `[*TV*]`（ウィジェットなし）をページに出した値と同じ |
| API の要求の前後の `page_cache` の行の数（`cache_type` が 1 と 2） | 同じ（予約の反映があったときを除く） |

### 引数

- `per_page=0`・`101`・`abc`、`sort=createdby`、`fields=createdby`、`fields[]=id`、`depth=2`（`parent` なし）、一覧の `fields=content` は 400
- `page=999999999` は 200 で空の `items`。`/documents/abc`・`/documents/0` は 404
- 無い親・閲覧制限の親を指定しても、エラーにならず、読める子だけが返る
- `HEAD` は本文なしの 200、`POST` は 405

### 今の動き

- 公開側・管理画面・`GET /v1`・`GET /v1/me` は前と同じ。設定画面で `api_enabled` の値が保たれる
- 設定を変えていないサイトを上げても、`/api/v1/documents` は開かない

### 速さ

リソース 1 万件（1 つの親に 5 千件）で、一覧（`per_page=100`、タグなし）の問い合わせの数を数える。100 件が同じ親のとき 10 回以内で、`per_page` を 20 から 100 にしても増えないこと。応答の時間を、同じ件数を並べた Ditto のページ（キャッシュなし）と並べて記録する。遅いときは索引を足す前に本人に相談する（`site_content` の索引は `parent`・`alias`・`type` だけ）。

## Idempotence and Recovery

DB の表は変えず、マイグレーションも無い。手順は何度でもやり直せる。設定 2 つは、`system_settings` の行を消せば初めの状態（返さない）に戻る。途中で止まったら、`git log` のコミットと手順の番号を照らして続ける。公開したあとに問題が見つかったら、設定を無効にすれば、すぐにルートが無くなる。

## Artifacts and Notes

- Issue: #675
- ブランチ: `feat/675-read-api`（Issue に紐づけ済み）。PR はこのブランチから 1 本
- 先に main に入る必要がある: #674（PR #2558）。あとに続く: #676
- media を外したことは、Issue のコメントに残した（2026-12-30）

触るファイル:

| 種類 | ファイル |
| --- | --- |
| 新規 | `manager/includes/api_documents.class.inc.php`、`tests/Unit/ApiDocumentsTest.php` |
| API | `manager/includes/api_routes.inc.php` |
| 入口 | `index.php`（`basicConfig.php` の読み込み） |
| パーサー | `manager/includes/traits/document.parser.request-response.trait.php`・`document.parser.url-alias.trait.php` |
| 設定 | `manager/includes/default.config.php`・`settings_form.definition.inc.php`・`settings_form.class.inc.php`、`manager/includes/lang/ja.php`・`en.php` |
| テスト | `.github/validation/smoke.js` |
| 文書 | `assets/docs/api.md`・`permissions.md`・`method-index.md`・`global-settings.md` |

## Interfaces and Dependencies

    final class EvoApiDocuments
    {
        public static function index(): array;                   // GET /v1/documents
        public static function show(string $id): array;          // GET /v1/documents/{id}
        public static function listParams(array $query): array;  // 正しくない値は InvalidArgumentException
        public static function needsRendering(string $value): bool;
        public static function present(array $row, array $fields): array;
    }

    // DocumentParser
    public function preparePublicRead(): void;
    public function renderDocumentField(array $documentObject, string $field): array;  // [値, キャッシュしてよいか]
    public function addAliasListing(array $row): void;

    // EvoSettingsForm
    public static function templateVariables(): array;  // [ID => 名前（見出し）]

- 使う既存の処理: `EvoApiRouter::respond()`・`error()`、`db()->table()`、`getDocumentObject()`、`getChildIds()`、`makeUrl()`、`tvProcessor()`（`mergeDocumentContent()` の中で動く）、`updatePublishStatus()`
- 外部のライブラリは足さない
- #676 への約束: 項目の名前と型は、書き込みでも同じものを使う。未公開の文書を読むルートは、#676 が認証つきで別に作る
