# キャッシュメカニズム

## ページキャッシュ方式

- `DocumentParser::getCache()` は `temp/cache/<uaType>/` 以下のファイルを読み込み、URL ハッシュ（タイプ 2）または `docid_<id>`（タイプ 1）でページを判定します。TTL の検証や管理画面セッションの除外、シリアライズ済みドキュメントオブジェクトの復元をここで行います。
- `postProcess()` はレンダー完了後にキャッシュを書き戻します。タイプ 1 はメタ情報とコンテンツをまとめて保存し、タイプ 2 は MIME タイプと生の出力を URI ハッシュで管理します。404 などのステータスはファイル名として反映されます。
- キャッシュは元のリクエストの値を中に持ち、読むときに今のリクエストと照合します。ファイル名のハッシュ（crc32b）が同じでも、元と合わなければ使わず、作り直して同じファイル名に書き直します。取り違えを防ぐためで、照合に使う値を持たない古い形のキャッシュも同じく作り直します。
  - タイプ 1: 先頭の `<?php ... exit; ?>` の次の行に `qs:<値>` を書きます。値は `DocumentParser::$qs_source` で、`genQsHash()` がファイル名のハッシュにするクエリ（`id` を除き、キーで並べた `http_build_query()`）と、ログイン中のユーザーの id を `^` でつないだ `<クエリ>^<id>` です。`id` を除いたクエリが無くログインもしていないとき、またはクエリ文字列そのものが無いとき（`/alias.html` と `/index.php?id=N`、中身の無い `/?&` など、同じファイル名になるリクエスト）は空にそろえます。`getCache()` が今の値と比べます。
  - タイプ 2: 先頭の `<?php ... exit; ?>` の次の行に `request_uri()` を書きます。`index.php` の早い返しが、決まった終了の行と今の `REQUEST_URI` をつないだ文字列を `strncmp()` で 1 回比べ、合うときだけ返します（読むファイルも関数も増やしません）。
  - タイプ 2 の対象のリクエストかは、`index.php` の `evo_is_full_page_cache_request()` で決めます。閲覧者を区別せずに配るので、管理画面にもウェブ会員にもログインしておらず、クエリも POST の値も無い GET・HEAD だけが対象です。セッションが無くてログインの有無が分からないときは対象にしません。読む側（`index.php` の早い返し）と書く側（`postProcess()` の `canSaveFullPageCache()`）の両方がこの関数を使うので、条件を足すときはここに足します。ヘルパーを読み込む前に動くため、`index.php` に置きます。書く側は、これに加えて、GET の応答で、アクセス制御（`privateweb`）の無いページだけを保存します。
  - エラーページ（`error404` など）は URL に関わらず 1 ファイルなので、照合しません。
  - タイプ 2 でも、`REQUEST_URI` に `?` が付いた GET・HEAD の要求は、`executeParser()` の冒頭（`setUaType()` の前）と、予約の公開を反映した直後（設定を読み直すため）で、その要求だけ `cache_type=1` に切り替えます（`[!…!]` を含むページと同じ扱い。`useDocCacheForQuery()`）。ほかのメソッドはタイプ 2 のままにし、`postProcess()` の「タイプ 2 は GET の応答だけを保存する」を効かせます。ファイル名が生の `REQUEST_URI` のハッシュのため、クエリの値ごとにファイルが増えるのを防ぐためです。計測用のパラメータ（`utm_*` など）だけの URL も同じです。`temp/cache/pages/` に残るのはクエリなしの URL のキャッシュだけで、クエリ付きは通常のタイプ 1 のキャッシュ（`genQsHash()` のハッシュ付き）として読み書きされます。早い返しはクエリ付きの URL では命中しません。
  - タイプ 1 のファイル名のハッシュと `qs:` の値は、計測用のパラメータ（`removeTrackingParameters()` の一覧）を除いたクエリから作ります。計測用のパラメータだけの URL は、クエリなしと同じファイル・同じ照合の値（空）になります。スニペットが計測用のパラメータを読んで出力を変えるサイトでも、値が違う要求に同じキャッシュを返します（計測用のパラメータの性質上、許容します）。
- プレビューのリクエスト（管理画面にログイン中で、GET の `mgr_preview`（管理画面からのプレビュー）、または `revision` があるとき）は、POST と同じく `executeParser()` の冒頭で `cache_type=0` にし、ページキャッシュを読まず書きません。`getCache()` は `cache_type` が 0 なら空を返し、`postProcess()` もキャッシュを書かないため、プレビューの内容が通常のキャッシュに混ざりません。ログインしていないときは `mgr_preview` を無視し、通常どおりのキャッシュで配信します。
- キャッシュはユーザーエージェントごとに `pages` / `pc` / `smartphone` / `tablet` / `mobile` といったバケットに分割され、必要に応じてディレクトリを生成します。

## 静的 HTML キャッシュ

- `get_static_pages()` は `temp/public_html/` の事前生成ファイルを配信し、動的パーサーの手前でレスポンスを返します。スニペットやプレースホルダーなど一部の要素は、必要に応じて最新の状態で評価される場合がありますが、通常は `parseDocumentSource()` は実行されません。

## サイトキャッシュインデックス

- `synccache::buildCache()` が設定・コンテンツマップ・要素キャッシュを再生成し、`config.siteCache.idx.php` やエイリアスマップ、ドキュメントマップ、プラグインのキャッシュをまとめて書き出します。チャンクとスニペットは DB から読むので、ファイルには書き出しません。`OnBeforeCacheUpdate` / `OnCacheUpdate` イベントでプラグインフックが提供されます。

### 要素のプロパティ

実行時に使うプロパティ（`snippetCache`・`pluginCache` の `名前Props`）は、既定値と設定値を合わせた配列（名前 => 文字列）で、`EvoElementProperties::runtimeValues($row)` で作る。プラグインは `temp/cache/plugin.siteCache.idx.php` に書き出したものを読み、実行時に manifest.json を読まない。プラグインの manifest.json（要素の既定値）を直したら、サイトのキャッシュを消すまで反映されない。管理画面の保存・アップデーター・`php evo.php migrate`・`cache:clear` はキャッシュを消す。以前のキャッシュにある文字列（旧形式・JSON）も `DocumentParser::parseProperties()` が読むので、消す前でも動く。キャッシュに無い要素（`runSnippet()` の DB 読みなど）も、同じ関数で配列にする。

- **スニペットはファイルに書き出さない**: `getSettings()` が要求ごとに `setSnippetCache()` で DB から全部のスニペットを読み、`runtimeValues()` で `Props` を作る。スニペットの manifest.json を直したら、すぐ反映される
- **`Props` が `null`**: manifest.json を読めない要素（`manifest_path` があるのに読めない）と、`requires` を満たさない要素（`element-manifest.md` の「動くのに要るバージョン」）は、`runtimeValues()` が `null` を返し、`名前Props` に `null` が入る（`var_export()` は `NULL` と書く）。`null` の要素は実行しない（スニペットは空、プラグインは飛ばす）。`Props` の有無は `isset()` でなく `array_key_exists()` で見る（`isset()` は `null` を「無い」と読み違え、既定値なしで動かしてしまう）
- manifest.json を直しても（`requires` を満たすようにしても、PHP のバージョンを上げても）、プラグインはサイトのキャッシュを消すまで `null` のまま飛ばされる。その間に作られたページのキャッシュには、スニペットの空の出力が残る。直したらキャッシュを消す

## キャッシュクリア

- `DocumentParser::clearCache()` はドキュメント ID や `full`、`['target' => 'pagecache']` のようなオプションを受け取り、対象ページのキャッシュをユーザーエージェントバケット横断で削除します。その後 `synccache::emptyCache()` を呼び出してサイトキャッシュを再生成します。
- コンテンツや設定を変更する際は手動でファイルを削除せず、`evo()->clearCache()` を利用してください。

## basicConfig.php とセッション名

- `index.php` の早い返し（フルページキャッシュと条件付き GET）は、`temp/cache/basicConfig.php` の `$site_sessionname` でセッションを始め、ログイン中の人を見分けます。早い返しを軽く保つため、`index.php` の側で名前を計算しません。
- 名前は Web サーバーから見た設置パスで決まります（`cms_session_name()`）。Web で書き出すときはこの名前を書き、CLI（`php evo.php cache:clear` など）ではパスが違うことがあるので計算せず、今ある `basicConfig.php` の名前を引き継ぎます。
- 設置パスを変えたサイトで CLI だけで作り直すと、前のパスの名前が残ります。Web 側で一度作り直してください（リソースの保存や「サイトをリフレッシュ」など）。
- `basicConfig.php` が無い状態で CLI が書き出すと名前が分からないので、`$cache_type` と `$conditional_get` を書かず、早い返しを使いません。`cache_type=2` では毎回ページを生成します。次に Web 側でキャッシュを作り直したときに元に戻ります（早い返しを使う設定のときは、システムログに警告を残します）。デプロイなどで `temp/cache/` を消してから CLI で作り直さないでください。
- 早い返しの経路も、`session_start()` の前にセッションの cookie の属性（`HttpOnly`・`SameSite`。寿命はブラウザーを閉じるまで）を揃えます。`init::session_cookie_params()` の値のうち path 以外を `basicConfig.php` の `$site_cookie_params` に書き出し、早い返しはそのまま `session_set_cookie_params()` に渡します（読むファイルを増やさず、値の写しを作らないため）。`$site_cookie_params` は CLI からの書き出しでも書かれます。
- `secure` は接続ごとに決まるので、早い返しが `HTTPS` が `on` か `X-Forwarded-Proto` が `https` かで決めます。通常の経路（`init::is_ssl()`）より狭く、`HTTP_HTTPS`・`HTTP_X_SAKURA_HTTPS`・`HTTPS=1`・`autoload.php` で立てる `HTTPS` は見ません。これらだけで https と分かる環境では、早い返しの cookie に `secure` が付きません。
- path は書き出しません。早い返しは今までどおり php.ini の既定（`/`）で、サブディレクトリ設置でも通常の経路（`/sub/` など）とは揃えません（作り直した要求と訪問者の設置パスが違っても cookie が戻るようにするため）。`$site_cookie_params` が無い（古い `basicConfig.php`）ときは属性を付けず、次に書き出したときから効きます。
- 公開側のセッションは、何も書かれなければ cookie を送らず、ファイルも消します（`index.php` の `evo_drop_empty_front_session()`）。対象は、そのリクエストで新しく作ったセッション（リクエストにセッションの cookie が無い）で、MODX が自分で入れる値（`evo_sid_hash`）のほかに何も入っていないものです。判定はヘッダーを送る直前に行い、そのとき空なら、応答の `Set-Cookie` からセッションの cookie を外して destroy します。cookie とファイルは、両方残すか両方消すかのどちらかにします（cookie だけが残ると、初めて来たブラウザの同時のリクエストが、それぞれ別のセッションを作るため）。呼ぶ所は、キャッシュを返す経路の `session_write_close()` の前、ヘッダーを送る直前（`header_register_callback()`）、本文の無い応答（リダイレクト・304）のための shutdown（メインの処理で登録された shutdown 関数のあと）です。ヘッダーを送ったあとは何もしません。そのため、ページを出し始めたあとに初めての訪問者のセッションへ書いた値（`OnWebPageComplete` のプラグインなど）は残りません。ログイン・フォーム・スニペットが出力の前に書いたセッション、cookie を持ってきた訪問者のセッション、管理画面のリクエストは消しません。
- セッションの置き場所は PHP の既定（`session.save_path`）のままで、有効期限は `session.gc_maxlifetime`（サーバーの設定。既定は 24 分ほど）で決まり、MODX は書き換えません。`/tmp` を他のサイトと共有するサーバーでは、他のサイトの GC 設定の影響を受け、ファイルが早く消えることがあります。
- `saveToFile()` は書き出した直後に、そのファイルの OPcache を `opcache_invalidate()` で捨てます。`revalidate_freq` の間は古い `basicConfig.php` が使われ、保存の直後の条件付き GET が古い `ETag` に 304 を返すのを防ぎます（CLI からの書き出しは Web の OPcache に届きません）。

## 条件付き GET とキャッシュ有効（cacheable）

- 条件付き GET（`conditional_get`）の 304 は、`index.php` の早い返しがリソースを読む前に、サイト全体の更新時刻だけで決めます。リソースごとの設定は見られません。
- そのため `prepareResponse()` は、リソースを読んだ直後（スニペットと、`OnLoadWebDocument` 以降のプラグインが動く前）に、「キャッシュ有効」（`cacheable`）を外したページの応答から `ETag` と `Last-Modified` を外します。ブラウザーの手元に条件が残らず、再訪のたびにページを作ります。`Cache-Control: no-store` は付けません（「戻る」でのフォームの入力を妨げないため）。
- すでにブラウザーに残っている分は、サイトのキャッシュが作り直される（保存・リフレッシュ・アップデートなど）か、ブラウザーがその分を捨てるまで 304 になります。`[!…!]` を含むだけのページ（`cacheable` は有効）は対象外です。

## TTL と失効

- `config('cache_ttl')` が設定されている場合、`getCache()` がファイルの更新時刻を比較し、期限切れのキャッシュを自動削除します。次のアクセスで再生成が行われます。
- 公開・非公開の切り替えは `cacheRefreshTime` を更新し、`updatePublishStatus()` によってキャッシュ状態が再確認されます。
  - `basicConfig.php` の `$cacheRefreshTime` は、次に予約（文書・チャンクの公開日と公開終了日、下書きの予約）を反映する時刻です。この時刻を過ぎた最初のリクエストで `updatePublishStatus()` が時刻の来た予約をまとめて反映し、キャッシュを作り直します。
  - 反映される前にキャッシュを作り直したとき（管理画面の保存・`cache:clear` など）は、前の `$cacheRefreshTime` を過ぎ、そのあとに時刻が来た予約が残っていれば、その時刻（過去）を書き続けて次のリクエストで反映させます（`synccache::getCacheRefreshTime()`）。前の時刻より前の日付だけが残る文書（非公開にした文書の古い公開日など）は数えません。
  - アップデーターと `php evo.php migrate` のあとの作り直しは、前の時刻を当てにしません（`clearCache(['reflectDueSchedules' => true])` → `synccache::reflectDueSchedules()`）。アップデーターは確認の画面で `basicConfig.php` を書き直すので前の時刻が残らず、マイグレーションが予約の日時や時刻の比べ方を変えることもあるためです。時刻の来た予約が 1 つでも残っていれば、過去の時刻を書いて、アップデートのあと最初の公開側のリクエストで反映させます。このとき `updatePublishStatus()` は時刻の来た予約をすべて反映するので、古い公開日だけが残った未公開の文書も公開されます。残っていなければ、ふだんどおり今より後のいちばん近い予約の時刻を書きます。
  - `updatePublishStatus()` は反映のあと `cacheRefreshTime` を 0 にしてから作り直すため、採用できない下書きの予約が残っても、リクエストのたびに作り直すことはありません。
  - どの予約を反映の対象にするかの条件は `EvoPublishSchedule`（`manager/includes/publish_schedule.class.inc.php`）の 1 か所にあり、`updatePublishStatus()`・`updateDraft()` と `synccache` が使います。公開終了日が過ぎた文書・チャンク（予約で公開が終わったもの）は、公開の予約として扱いません（ほかの予約の反映のたびに公開して非公開に戻し、OnDocPublished・OnDocUnPublished を出し直さないため）。
  - 「キャッシュを更新」を外して保存したときは、作り直しと同じ条件で次の反映の時刻を求め、今の時刻より早くなるときだけ `basicConfig.php` を書き直します（`synccache::publishSoonerRefreshTime()`）。非公開の文書の公開終了日のように、反映の対象にならない日付は数えません。
