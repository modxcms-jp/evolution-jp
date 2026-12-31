# キャッシュメカニズム

## ページキャッシュ方式

ページのキャッシュは 2 つの方式があり、置き場所が違います。設定 `cache_type` で選びます。

| 方式 | 置き場所 | 保存するもの |
| --- | --- | --- |
| タイプ 1（標準） | DB の表 `page_cache` | オブジェクト情報と、`[!…!]` を展開する前の本文 |
| タイプ 2（フルページキャッシュ） | `temp/cache/pages/` のファイル | 出力の全体。`index.php` の早い返しが、DB につながずに返す |

どちらも、保存などでキャッシュを消すときは、サイト全体を消します。変わったページだけを消す仕組みは持ちません。

### タイプ 1（表 `page_cache`）

1 つの URL が 1 行です。読み書きは `EvoPageCache`（`manager/includes/page_cache.class.inc.php`）だけが行い、`DocumentParser` がキーと、行を使ってよいかを決めます。

| 列 | 中身 |
| --- | --- |
| `cache_key` | キー（下の値をつないだものの sha256） |
| `url` | 計測用のパラメータを除いた URL。人が見るためのもので、読むときの判定には使わない |
| `document_id` | リソース ID |
| `created_at`・`build_ms` | 作った時刻と、リクエストの始まりから本文ができるまでの時間（ミリ秒） |
| `document` | オブジェクト情報（`documentObject` を `serialize()` したもの。文書グループと、登録した JS を含む） |
| `content` | 本文 |

- **流れ**: `getDocumentIdentifier()` が URL のキーで行を引き、あれば `document_id` を使います（エイリアスをたどりません）。`getCache()` は同じ行の `document` と `content` を使い、文書グループの確認をしてから返します。無ければページを作り、`postProcess()` が行を書きます
- **キー**（`urlPageCacheKey()`）: 端末の種類（`uaType`）、URL、トップページの ID（`site_start`。ホスト名や言語で切り替えるサイトのため）、ログイン中の会員の ID を含む `qs_source`、`qs_hash`。URL は `removeTrackingParameters()` の計測用のパラメータを除き、クエリをキーで並べたもの。`utm_*` などだけが違う URL は同じ行になり、スニペットがその値を読んでいても、同じ内容を返します（許容します）
- **同じリソースでも URL が違えば別の行**: `/alias.html` と `/index.php?id=N` は別の行です
- **エラーページ**: 404・403・503 は、URL によらず種類ごとに 1 行です。URL ごとに持つと、存在しない URL へのアクセスで行が増え続けるためです
- **プラグインが表示する文書を切り替えたとき**（`OnWebPageInit` で `documentIdentifier` を変える、`OnPageNotFound` で `sendForward()` する）: 切り替えた先の ID を含む別のキーにします（`pageCacheKey()`）。URL だけのキーに書くと、次からプラグインの判断を通らずに結果が固定されるためです
- **キャッシュがあるときの問い合わせ**: アップデート待ちの判定の 2 回（`migrations` と `settings_version`。更新の途中に公開側を守るもの）と、`page_cache` の 1 行だけです。毎回使う処理をここに足すときは、使うときまで読まない形にします。次のときは、その分が加わります: `[!…!]` のあるページ、プラグインが問い合わせをするとき、`regClientScript()` などで JS・CSS を登録したページ（出すときにトップページの URL を作る）、会員や管理者がログイン中のとき（その人の設定を読む）
- **キャッシュしないページ**: `document` と `content` が NULL の、ID だけの行を持ちます（`canSaveDocumentIdOnly()`）。クエリ付きの URL では書きません（検索のように値が変わり続ける URL で、行ばかり増えるため）
- **書けなかったとき**（`max_allowed_packet` を超えた本文など）: ログに残し、表示は続けます。そのページは毎回作ります
- **バックアップ**: スナップショットには表の構造だけを入れます

表示の途中で保存されると、保存の前に読んだ内容の行が、消去のあとに書かれることがあります。まれで、次の消去で消えるので、防ぐ仕組みは持ちません。

### タイプ 2（ファイル）

- `postProcess()`（`saveFullPageCache()`）が、出力の全体を `request_uri()` のハッシュ（crc32b）の名前で書きます。先頭の `<?php ... exit; ?>` の次の行に `request_uri()` を書き、`index.php` の早い返しが、決まった終了の行と今の `REQUEST_URI` をつないだ文字列を `strncmp()` で 1 回比べ、合うときだけ返します（読むファイルも関数も増やしません）
- タイプ 2 の対象のリクエストかは、`index.php` の `evo_is_full_page_cache_request()` で決めます。閲覧者を区別せずに配るので、管理画面にもウェブ会員にもログインしておらず、クエリも POST の値も無い GET・HEAD だけが対象です。セッションが無くてログインの有無が分からないときは対象にしません。読む側（`index.php` の早い返し）と書く側（`postProcess()` の `canSaveFullPageCache()`）の両方がこの関数を使うので、条件を足すときはここに足します。ヘルパーを読み込む前に動くため、`index.php` に置きます。書く側は、これに加えて、GET の応答で、アクセス制御（`privateweb`）の無いページだけを保存します。
- クエリの付いた GET・HEAD は、`executeParser()` の冒頭（`setUaType()` の前）と、予約の公開を反映した直後（設定を読み直すため）で、その要求だけ `cache_type=1` に切り替え、タイプ 1 で扱います（`useDocCacheForQuery()`）。クエリの値ごとにファイルが増えるのを防ぐためで、計測用のパラメータだけの URL も同じです。ほかのメソッドはタイプ 2 のままにし、`postProcess()` の「タイプ 2 は GET の応答だけを保存する」を効かせます
- `[!…!]` を含むページは、出力の途中で `cache_type=1` に切り替わり、ファイルには書きません
- エラーページと、`[!…!]` を含むページは、タイプ 2 でも表 `page_cache` に書きます。読むのは 404 だけで、ほかは毎回作ります

### どちらにも共通

- プレビューのリクエスト（管理画面にログイン中で、GET の `mgr_preview`（管理画面からのプレビュー）があるとき）は、POST と同じく `executeParser()` の冒頭で `cache_type=0` にし、ページキャッシュを読まず書きません。`getCache()` は `cache_type` が 0 なら空を返し、`postProcess()` もキャッシュを書かないため、プレビューの内容が通常のキャッシュに混ざりません。ログインしていないときは `mgr_preview` を無視し、通常どおりのキャッシュで配信します（保存済みの下書きの `mgr_preview=draft` だけは、ログイン画面へ送ります）。
- 端末ごとのキャッシュ（`individual_cache`）を使うタイプ 1 のサイトでは、端末の種類（`pc`・`smartphone`・`tablet`・`mobile`）ごとに分けます。使わないときと、タイプ 2 では、すべて `pages` です。

## 静的 HTML キャッシュ

- `get_static_pages()` は `temp/public_html/` の事前生成ファイルを配信し、動的パーサーの手前でレスポンスを返します。スニペットやプレースホルダーなど一部の要素は、必要に応じて最新の状態で評価される場合がありますが、通常は `parseDocumentSource()` は実行されません。

## 設定の正本と読み込みの順

設定の正本は DB の表 `system_settings` です。`temp/cache/` のファイルは、そこから作る写しです。直接書き換えたり消したりせず、`evo()->clearCache()` で作り直します。

| 写し | 使う所 |
| --- | --- |
| `config.siteCache.idx.php` | 公開側・API・CLI の `getSettings()`。無ければ DB から読む。管理画面は、いつも DB から読む |
| `basicConfig.php` | 設定を読む前に要る値だけ（早い返しの判定、`$fixed_site_url`、セッションの名前など）。文書などの予約から求めた、次に反映する時刻（`$cacheRefreshTime`）も入る。`index.php`・`manager/index.php` と `updatePublishStatus()` が読む |

`getSettings()`（`DocumentParser`）は、次の順に重ねます。あとのものが前のものに勝ちます。

1. `default.config.php` の既定値（`system_settings` に無いキーだけに効く。DB には書かない）
2. `system_settings`（管理画面のほかは、その写し）。ここまでの値を `systemConfig()` が返す
3. 実行時に決まる値（`base_path`・`core_path`・`base_url`・`site_url`）
4. ログイン中のウェブ会員の設定（`web_user_settings`）、管理者の設定（`user_settings`）
5. `OnGetConfig` のプラグインによる変更

設定は `evo()->config()` で読み、`basicConfig.php` の変数を直接読むのは、設定を読む前に動く処理だけにします。「サイトのURL」（`fixed_site_url`）もその 1 つで、読む場所は `init::fixed_site_url()` だけです。`.env` の `SITE_URL` があれば、そちらが勝ちます。

`siteCache.idx.php` が無いときは、`getSettings()` がその場で設定・プラグインなどのファイルを作り直します。`basicConfig.php` が無いときも、同じ所で作り直します（CLI とインストーラーを除く）。作り直した要求では、早い返し・「サイトのURL」・「管理画面の URL」はまだ効かず、次の要求から効きます。

### 作り直しと、読み込み済みの設定

- キャッシュを作り直しても、そのリクエストの `config()` は、利用者ごとの設定、実行時に決まる値、`setConfig()` で入れた値を保ちます。作り直しで読み直した `system_settings` のうち、前に読んだ値から変わった項目だけを `DocumentParser::refreshSettings()` が反映します（`systemConfig()` も新しい値になります）。利用者の設定がある項目は、利用者の値のままです
- `synccache` がファイルの中身を決める設定（`legacy_cache`・`friendly_urls` など）は、`config()` でなく `systemConfig()` で読みます。`config()` は作り直しを起こした利用者の設定を含むためです。`synccache` に設定の読み取りを足すときも同じです
- `system_settings` を DB で直接書き換えただけでは、`config()` は変わりません。同じリクエストで反映するには `clearCache()` を呼びます

## サイトキャッシュインデックス

- `synccache::buildCache()` が設定・コンテンツマップ・要素キャッシュを再生成し、`config.siteCache.idx.php` やエイリアスマップ、ドキュメントマップ、プラグインのキャッシュをまとめて書き出します。チャンクとスニペットは DB から読むので、ファイルには書き出しません。`OnBeforeCacheUpdate` / `OnCacheUpdate` イベントでプラグインフックが提供されます。

### 要素のプロパティ

実行時に使うプロパティ（`snippetCache`・`pluginCache` の `名前Props`）は、既定値と設定値を合わせた配列（名前 => 文字列）で、`EvoElementProperties::runtimeValues($row)` で作る。プラグインは `temp/cache/plugin.siteCache.idx.php` に書き出したものを読み、実行時に manifest.json を読まない。プラグインの manifest.json（要素の既定値）を直したら、サイトのキャッシュを消すまで反映されない。管理画面の保存・アップデーター・`php evo.php migrate`・`cache:clear` はキャッシュを消す。以前のキャッシュにある文字列（旧形式・JSON）も `DocumentParser::parseProperties()` が読むので、消す前でも動く。キャッシュに無い要素（`runSnippet()` の DB 読みなど）も、同じ関数で配列にする。

- **同梱の要素の本体**: `body_source` が `file` の行は、`snippetCache`・`pluginCache` に本体でなく、同梱のファイルを `include` する 1 行が入る（`element-manifest.md` の「本体の実行」）。本体のファイルを書き換えた分は、キャッシュを消さなくても次の実行から効く
- **スニペットはファイルに書き出さない**: `$modx->snippetCache` が最初に使われたとき（外のコードが直接読んだときも。`__get()`）に、`setSnippetCache()` で DB から全部のスニペットを読み、`runtimeValues()` で `Props` を作る。スニペットの manifest.json を直したら、すぐ反映される
- **`Props` が `null`**: manifest.json を読めない要素（`manifest_path` があるのに読めない）と、`requires` を満たさない要素（`element-manifest.md` の「動くのに要るバージョン」）は、`runtimeValues()` が `null` を返し、`名前Props` に `null` が入る（`var_export()` は `NULL` と書く）。`null` の要素は実行しない（スニペットは空、プラグインは飛ばす）。`Props` の有無は `isset()` でなく `array_key_exists()` で見る（`isset()` は `null` を「無い」と読み違え、既定値なしで動かしてしまう）
- manifest.json を直しても（`requires` を満たすようにしても、PHP のバージョンを上げても）、プラグインはサイトのキャッシュを消すまで `null` のまま飛ばされる。その間に作られたページのキャッシュには、スニペットの空の出力が残る。直したらキャッシュを消す

## キャッシュクリア

- `DocumentParser::clearCache()` は、`synccache::emptyCache()` を呼び、表 `page_cache` を空にし、`temp/cache/` のファイルを消して、サイトキャッシュを作り直します。サイトキャッシュのファイル（`synccache::SITE_CACHE_FILES`）は先に消さず、新しい内容で置き換えます。消してから作ると、そのあいだに来た要求も作り直しを始め、イベントや予約の時刻も読めないためです。サイトキャッシュに書き出すファイルを増やすときは、この一覧に足し、書くものが無いときに前の内容が残らないようにします。作り直しが途中で止まったときは（書き込めない、`OnBeforeCacheUpdate` のプラグインの Fatal error など）、前の内容が残ります。原因を除いてから、もう一度消してください。
- `saveToFile()` は `temp/cache/` に一時ファイル（`tmp…`）を作り、`rename()` で置き換えます。消去は、ほかの要求が書いている途中かもしれないので、1 時間以内の一時ファイルを消しません。それより古いものは、途中で落ちた要求の残りとして消します。バックアップのダウンロードの一時ファイル（`dump…`・`bktemp…`）も同じです。
- `['target' => 'pagecache']` では、サイトキャッシュのファイルは作り直しません。引数にドキュメント ID を渡しても、サイト全体を消します。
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

- `config('cache_ttl')` が設定されている場合、`getCache()` が `created_at` と比べ、期限の切れた行を使わずにページを作り直します（同じ行に書き直します）。タイプ 2 の早い返しには効きません。
- 公開・非公開の切り替えは `cacheRefreshTime` を更新し、`updatePublishStatus()` によってキャッシュ状態が再確認されます。
  - `basicConfig.php` の `$cacheRefreshTime` は、次に予約（文書・チャンクの公開日と公開終了日、下書きの予約）を反映する時刻です。この時刻を過ぎた最初のリクエストで `updatePublishStatus()` が時刻の来た予約をまとめて反映し、キャッシュを作り直します。
  - 反映される前にキャッシュを作り直したとき（管理画面の保存・`cache:clear` など）は、前の `$cacheRefreshTime` を過ぎ、そのあとに時刻が来た予約が残っていれば、その時刻（過去）を書き続けて次のリクエストで反映させます（`synccache::getCacheRefreshTime()`）。前の時刻より前の日付だけが残る文書（非公開にした文書の古い公開日など）は数えません。
  - アップデーターと `php evo.php migrate` のあとの作り直しは、前の時刻を当てにしません（`clearCache(['reflectDueSchedules' => true])` → `synccache::reflectDueSchedules()`）。アップデーターは確認の画面で `basicConfig.php` を書き直すので前の時刻が残らず、マイグレーションが予約の日時や時刻の比べ方を変えることもあるためです。時刻の来た予約が 1 つでも残っていれば、過去の時刻を書いて、アップデートのあと最初の公開側のリクエストで反映させます。このとき `updatePublishStatus()` は時刻の来た予約をすべて反映するので、古い公開日だけが残った未公開の文書も公開されます。残っていなければ、ふだんどおり今より後のいちばん近い予約の時刻を書きます。
  - 同時に来た要求がどれも反映に入っても、文書は条件つきの UPDATE で 1 件ずつ変え、実際に変えた要求だけが `OnDocPublished`・`OnDocUnPublished` を出します。
  - `updatePublishStatus()` は反映のあと `cacheRefreshTime` を 0 にしてから作り直すため、採用できない下書きの予約が残っても、リクエストのたびに作り直すことはありません。
  - どの予約を反映の対象にするかの条件は `EvoPublishSchedule`（`manager/includes/publish_schedule.class.inc.php`）の 1 か所にあり、`updatePublishStatus()`・`EvoDraftStore` と `synccache` が使います。公開終了日が過ぎた文書・チャンク（予約で公開が終わったもの）は、公開の予約として扱いません（ほかの予約の反映のたびに公開して非公開に戻し、OnDocPublished・OnDocUnPublished を出し直さないため）。
  - 「キャッシュを更新」を外して保存したときは、作り直しと同じ条件で次の反映の時刻を求め、今の時刻より早くなるときだけ `basicConfig.php` を書き直します（`synccache::publishSoonerRefreshTime()`）。非公開の文書の公開終了日のように、反映の対象にならない日付は数えません。
