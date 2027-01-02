# 非推奨の機能

非推奨にした機能と、消す予定の版、代わりの手段。サイトのスニペット・プラグイン・モジュールを書く人と、本体の開発者が読む。

## 警告の残し方

非推奨の機能が使われたら、`logDeprecated($name, $message)`（`manager/includes/helpers.php`）でシステムログに警告（type 2）を残す。

- 同じ `$name` は 1 回の要求につき 1 回だけ記録する
- コンテキストに `deprecated`（`$name`）・`file`・`line`（呼び出し元）だけを入れる。スニペット・プラグイン・URL は全ログ共通の `current_snippet`・`active_plugin`・`decoded_request_uri`・`request.url` に入る
- `$modx` の非推奨メソッド（`DeprecatedAPI`）は、これとは別に、`__call()` が別の条件で情報（type 1）のログを残す。`--level=warning` の検索には出ない
- 確認は `php evo.php log:search "deprecated" --level=warning`

## 一覧

| 機能 | 非推奨にした版 | 消す版 | 代わり |
| --- | --- | --- | --- |
| `Document` クラス（`manager/includes/extenders/ex_documentapi.php`） | 1.3 | 1.4 | `evo()->doc`（`loadExtension('DocAPI')` の DocAPI） |
| DocAPI の `canMoveDoc()`・`canCopyDoc()`・`canDeleteDoc()`・`canCreateDoc()`・`canEditDoc()`（`evo()->doc`） | 1.4 | 1.5 | `manager()->can('document.move')` など（`permissions.md` の操作の表） |
| DocAPI の `delete()`（`evo()->doc`） | 1.4 | 1.5 | `evo()->doc->trashCheck()` と `trash()` |
| TopicPath の `&stopIDs`（`&stopIds` の旧表記） | 1.3.1J | 未定 | `&stopIds` |
| 文書の列 `haskeywords`・`hasmetatags` とロールの列 `manage_metatags`・`edit_doc_metatags`（1.3 以前から上げたサイトに残る列。`[*haskeywords*]` など） | なし（警告なしで 1.4 で廃止） | 1.4 | なし（値を使う処理は無い。上げたサイトでは、ロールの列は消え、文書の列は 0 だけなら消える。下の「1.4 で消した・変えたもの」） |
| システム設定 `server_protocol`（画面の「サーバータイプ」。`[(server_protocol)]`・`config('server_protocol')`） | なし（警告なしで 1.3 で廃止） | 1.3 | `[(site_url)]`（常に https にするなら `fixed_site_url` を `https://` で書く。`site-url.md`） |
| システム設定 `server_offset_time`（画面の「サーバーオフセットタイム」。`[(server_offset_time)]`・`config('server_offset_time')`） | なし（警告なしで 1.4 で廃止） | 1.4 | `site_timezone`（「サイトのタイムゾーン」。下の「1.4 で消した・変えたもの」） |
| システム設定 `fe_editor_lang`（画面の「フロントエンドエディターの言語」。`[(fe_editor_lang)]`・`config('fe_editor_lang')`） | なし（警告なしで 1.4 で廃止） | 1.4 | なし（読んでいたのは1.1 系まで同梱していた旧 TinyMCE 3（`assets/plugins/tinymce/`。上書きで更新したサイトには残る）だけ。TinyMCE 7 は `manager_language` を使う。下の「1.4 で消した・変えたもの」） |
| システム設定 `datepicker_offset`（画面の「デートピッカーオフセット」。`[(datepicker_offset)]`・`config('datepicker_offset')`） | なし（警告なしで 1.4 で廃止） | 1.4 | なし（カレンダーはこの値を読んでいなかった。下の「1.4 で消した・変えたもの」） |
| TinyMCE 7 の設定 `tinymce7_template_category`（「チャンクのカテゴリー」。カテゴリーの名前の文字列） | なし（警告なしで 1.4 で廃止） | 1.4 | `tinymce7_template_category_id`（カテゴリーの id。設定画面でカテゴリーを選ぶ。下の「1.4 で消した・変えたもの」） |
| 言語の名前 `japanese-utf8`・`english`（言語ファイルの名前と、設定 `manager_language` の値） | 設定値の変更には警告なし | 1.4 | 言語のコード `ja`・`en`（下の「1.4 で消した・変えたもの」） |
| Ditto・eForm の `&language` の旧い言語の名前（`japanese-utf8`・`japanese-euc`・`english`） | 1.4 | 未定 | `ja`・`en` |
| 設定 `session.cookie.lifetime`（`config('session.cookie.lifetime')`）、`init::cookieExpiration()`、`$_SESSION['modx.mgr.session.cookie.lifetime']`・`['modx.web.session.cookie.lifetime']` | なし（警告なしで 1.4 で廃止） | 1.4 | `remember_login_days`（「ログイン状態を維持する日数」。下の「1.4 で消した・変えたもの」）。どれも読む処理がなかった |
| `config.inc.php` の `$https_port`（`init::is_ssl()` のポートの比較） | なし（警告なしで 1.4 で廃止） | 1.4 | なし（もともと効いていなかった。https を常にしたいときは `fixed_site_url` を `https://` で書く。下の「1.4 で消した・変えたもの」） |
| システム設定 `topmenu_site`・`topmenu_element`・`topmenu_security`・`topmenu_user`・`topmenu_tools`・`topmenu_reports`（画面の「メニュー」。`[(topmenu_site)]`・`config('topmenu_site')` など） | なし（警告なしで 1.4 で廃止） | 1.4 | なし（並びは本体が決める。項目を隠すのはロールの権限。下の「1.4 で消した・変えたもの」） |

### Document クラス

`new Document($id)` は本体から使われていない。`Document` クラスはパーサーの起動時に読み込まれるので、`loadExtension('documentapi')` を呼ばなくても使える。警告は `Document::__construct()` と静的メソッド（`documentExist()`・`chPublish()`・`chDelete()`・`erase()`）の先頭で残すため、`Document` を使ったときだけ出る（`loadExtension('documentapi')` を呼ぶだけでは出ない）。動き（`Document` の中身と戻り値）は 1.4 まで変えない。

1 件の文書を作る・更新するときは DocAPI の `create()`・`update()`・`saveTV()`、ゴミ箱へ移す・戻す・公開・非公開は `trashCheck()`・`trash()`・`restoreCheck()`・`restore()`・`publish()`・`unpublish()` を使う（#1085・#1914）。

- `create()`・`update()`・`publish()`・`unpublish()` はキャッシュを消す（`evo()->clearCache()`）が、`trash()`・`restore()` は消さない。呼んだあとでサイトの表示に反映するには `evo()->clearCache()` を呼ぶ。
- `saveTV()` もキャッシュを消さない。複数の TV を続けて保存したあとに、まとめて `evo()->clearCache()` を呼ぶ。

### DocAPI の can*Doc()

文書の操作の権限の組み合わせを、ManagerAPI の表（`OPERATION_PERMISSIONS`）と `can()` の 1 か所にした（#1357）。DocAPI の 5 つは本体から使われていない。1.4 では、中身を `manager()->can()` に任せる薄い関数として残し、呼ぶと警告を残す。

戻り値は表の組み合わせになるので、1.3 までと同じとは限らない（処理が求める組み合わせにそろえたため。`canMoveDoc()` は `save_document` だけでなく移動の画面と処理が求める 4 つ、`canCreateDoc()` は `new_document` に加えて `save_document` も見る）。

| 呼んでいるもの | 置き換え |
| --- | --- |
| `evo()->doc->canMoveDoc()` | `manager()->can('document.move')` |
| `evo()->doc->canCopyDoc()` | `manager()->can('document.duplicate')` |
| `evo()->doc->canDeleteDoc()` | `manager()->can('document.delete')` |
| `evo()->doc->canCreateDoc()` | `manager()->can('document.create')`（親を決めて開くなら `manager()->canCreateDocumentUnder($parentId)`） |
| `evo()->doc->canEditDoc()` | `manager()->can('document.edit')` |

### DocAPI の delete()

文書の状態を変える操作（ゴミ箱へ移す・戻す・公開・非公開）を DocAPI のメソッドにまとめた（#1914）。`delete()` は本体から使われていない。1.4 では、中身を `trashCheck()`・`trash()` に任せ、呼ぶと警告を残す。

動きが変わる。前の `delete()` はその文書だけを、子孫を見ずに削除済み・非公開にして公開日・公開終了日も消し、イベントを出さなかった。今は管理画面の削除と同じく、子孫も一緒にゴミ箱へ移し、`OnBeforeDocFormDelete`・`OnDocFormDelete` を出す。公開の状態と日付は変えない。文書が無い・すでにゴミ箱にある・設定で使っているページ・リンクされている文書・子孫にそれらのページがあるときは移さずに `false` を返し、システムログに理由を残す（前は値を返さなかった）。

置き換え: `$check = evo()->doc->trashCheck($id); if ($check['warning'] === '') { evo()->doc->trash($id, $check['children']); evo()->clearCache(); }`。利用者の権限は見ないので、管理画面から呼ぶなら先に `manager()->isDocumentInScope($id)` などを確かめる。

### TopicPath の &stopIDs

TopicPath 2.0.4（2023-12）で引数の名前を `&stopIds` に変えたあと、旧表記の `&stopIDs` はエラーも出さずに無視されていた。2.3.1 で旧表記も受け付け、使うと警告を残す。両方を書いたときは `&stopIds` を使う。#1964

### server_protocol

画面の項目・初期値・言語キーを 1.3 で消した。警告は残さない。1.3 の時点で、本体にこの値を読む処理は無く、https かどうかは接続ごとに判定する。

`server_protocol` の行があるのは、システム設定を保存したことがあるサイトだけ。その行は消さずに残すので、`[(server_protocol)]` は今の値のまま出る。新しいサイトや、一度も保存していないサイトは行が無く、`[(server_protocol)]` は空になる（`config('server_protocol')` は null）。

`[(server_protocol)]` を読んでいるときは `[(site_url)]` に書き換える。サイトの URL を常に https にしたいときは `fixed_site_url` を `https://` で書く（リバースプロキシが https を伝えない環境など）。

## 1.4 で消した・変えたもの

非推奨の期間を置かずに、1.4 で消した・動きを変えたもの。「警告」が「なし」のものは、使われても記録を残さない。

### システム設定の画面の組み方

システム設定（`a=17`）のタブを、左の大分類と検索に替えた（#2680）。警告: なし（画面の HTML なので、ログには出ない）。欄の名前・値・保存の処理・プラグインのイベントは変わらない。

- タブの JS の変数 `tpSettings` と、`#settingsPane`・`.tab-page`・`h2.tab` は無くなった。大分類は `section.settings-category`（id は `settingsTabSite` などで変わらない）。プラグインが `tpSettings.addTabPage()` で足していたタブは、`OnSystemSettingsRender` などのイベントの HTML で出す
- 行は `tr` でなく `div.field-row`。`[data-field]`・`[data-field-part]` で探すコードはそのまま動くが、`tr`・`th`・`td` を辿るコードは直す
- `custom_tpl_dir` の `field_row.tpl` はシステム設定に効かない（縦並びの行は `field_row_stacked.tpl`）
- 「エラー」の設定はサイトへ、「テンプレート変数」の設定はリソースへ移した
- ユーザー編集画面・プロフィール・Web ユーザーの設定欄は変わらない

PR・Issue: #2680

### システム設定をモーダルで開く

システム設定（`a=17`）は、本文でなくシェルのモーダルに出す（#2680）。URL を直接開くと、ダッシュボードの上に開く（`index.php?a=2&open=settings`）。警告: なし（画面の HTML と URL の動きなので、ログには出ない）。設定のキー・欄の名前・プラグインのイベントは変わらない。

- プラグインが設定画面に出す HTML や JS は、`#mainPane` の中にあることを前提にしない（モーダルの本文は `#evoShellModalBody`）
- 保存していない入力の確認は、欄の `input`・`change` で判定する。`documentDirty` は使わない。欄の値を JS で書き換える処理は、どちらかを発火する
- 言語の文言 `lock_settings_msg`（ほかの人がシステム設定を開いているときの知らせ）は無くなった。同時の変更は、保存のときに知らせる

PR・Issue: #2680

### 管理画面の素材の URL

`manager_asset()`・`manager_style_image_path()`・`manager_style_image_file()`・`manager_style_image_url()`・`style()` の画像の値（`style('tree_folder')` など）・`[+style_images_path+]` などは、`/manager/` から始まる URL を返すようになった。1.3 までは `manager/` からの相対パス（`manager_style_image_url()` はホスト名を含む URL）だった。管理画面の URL を変えられるようにするため（#672）。警告: なし。

- 前置きを付けずに `src`・`href` に出しているコードは、そのまま動く
- `MODX_MANAGER_URL` や `config('base_url') . 'manager/'` を前に付けているコードは、URL が二重になって読めなくなる。前置きを外す
- `MODX_MANAGER_PATH` を前に付けてファイルを探しているコードは、`MODX_MANAGER_PATH . 'media/style/…'` のようにパスを直接書く
- 素材の URL を自分で作るときは `MODX_MANAGER_ASSET_URL . 'media/…'` と書く（`manager-shell.md` の「JS・CSS の読み込みと版」）

### 管理画面の URL を変えたサイト

1.4 では、管理画面の URL の名前を変えられる（`site-url.md` の「管理画面の URL」）。名前を変えたサイトでは、`manager/` の PHP が 404 になり、相対の `media/…` や `MODX_MANAGER_URL . 'media/…'` で素材を読むコードは読めなくなる。素材は `MODX_MANAGER_ASSET_URL`、画面へのリンクは `MODX_MANAGER_URL` か `evo()->getManagerPath()` から作る。名前を変えないサイトには影響しない。警告: なし。

### 表のページ番号の範囲

管理画面の一覧（子リソース・ユーザー管理・Web ユーザー管理・モジュール管理・管理操作ログ・ログイン履歴・検索・リソースセレクター・エレメントの一覧）とサイト側の表（TV の出力ウィジェット `datagrid`・件数を書いた修飾子 `:datagrid(20)`・`getHTMLGrid()`）で、総ページ数より大きいページ番号は、1 ページ目でなく最後のページを出すようになった。一覧の最後の行を消して同じページ番号で戻ったときに、1 つ前のページを出すため。0 以下・読めない値は今までどおり 1 ページ目。件数なしの `:datagrid` はページ送りが無いので変わらない。サイト側のページのキャッシュは引数ごとに別なので、古いキャッシュは次の更新まで前の中身のまま。警告: なし。

### セッションの寿命

セッションの cookie は、ブラウザーを閉じるまでにした（1.3 までは 30 日。1.2.6J 以前から）。サーバー側のセッションは、サーバーの `session.gc_maxlifetime`（既定は 24 分ほど）に任せ、MODX は書き換えない（1.3 は、サーバー側のファイルを 30 日残すよう書き換えていた）。警告: なし。

- サーバーの `session.gc_maxlifetime` を長くしていたサイトは、1.2 まではブラウザーを閉じてもログインが残った。1.4 では、管理画面も会員（ウェブユーザー）も、ブラウザーを閉じた時点で切れる
- `session.gc_maxlifetime`（サーバーの PHP の設定。php.ini など。決め方はサーバーによって違う）を長くして延びるのは、ブラウザーを開いている間の放置の時間だけ。cookie の寿命は本体が 0 に固定するので、`session.cookie_lifetime` は効かない
- 閉じたあとも残したい管理画面の利用者は、ログイン状態の維持（`remember-login.md`）を使う。会員のログインを閉じたあとも残す方法は、今は無い
- `extra.config.php` の `ini_set('session.*')` は効かない。通常の経路では、`extra.config.php` はセッションを始めたあとに読まれ、セッションが有効な間の `session.*` の `ini_set()` は false を返す。キャッシュを返す早い返しの経路では、`extra.config.php` は読まれない

PR・Issue: #1893。設定 `session.cookie.lifetime` の削除は、下の「session.cookie.lifetime」を参照

### server_offset_time

システム設定 `server_offset_time`（画面の「サーバーオフセットタイム」）を消した。警告: なし。代わりは `site_timezone`（「サイトのタイムゾーン」。既定 `Asia/Tokyo`。PHP の時間帯として使う）。

アップデートのマイグレーション（`20261129_212445_move_server_offset_to_site_timezone`）が、時差から時間帯を決めて `site_timezone` に保存し、`server_offset_time` の行を消す。決め方は、PHP の時間帯のずれと時差の和が +9 時間なら `Asia/Tokyo`、0 なら `UTC`、それ以外は `Etc/GMT±N`（`Etc/GMT-14` から `Etc/GMT+12` まで。時差を ±24 時間まで選べたので、表せない範囲ではアップデートが止まる）。時差が 0 で PHP の時間帯が `Asia/Tokyo` なら `Asia/Tokyo` にする（下の「時差が 0 で PHP の時間帯が `Asia/Tokyo` でない」は選ばせる）。決めた名前は、既定と同じ `Asia/Tokyo` でも `site_timezone` の行に保存する（どの時間帯で動くかを DB の行で決め、PHP の環境が変わっても揺れないようにする）。`server_offset_time` の行が無いサイト（システム設定を一度も保存していないサイト）は移し替えない。`extra.config.php` などで `Asia/Tokyo` 以外の時間帯にしていたなら、アップデートのあとにシステム設定の「サイトのタイムゾーン」で選び直す。地域の名前（`Asia/Seoul` など）が要るときは、設定画面で選び直す。

- 行が無くなるので `[(server_offset_time)]` は空、`config('server_offset_time')` は null。`time() + config('server_offset_time')` のような足し算は 0 を足すだけで、時間帯の側でサイトの時刻になるので、そのままで正しい時刻になる。拡張で時差を足していたなら外してよい
- 時差のあったサイトで、`[*pub_date:date*]` などの修飾子、日付の TV、Ditto の RSS の日時が、正しいサイトの時刻で出る。`[*createdon*]` など修飾子なしの表示と Ditto の一覧の日付は今と同じ。時差 0 のサイトは何も変わらない
- 時間帯として表せない組み合わせ（PHP の時間帯が `Asia/Tokyo` のまま時差 +9 で UTC+18 になる、`Asia/Tokyo` で +6〜+8・+10 以上、30 分単位の時間帯に時差を足したもの など）は、アップデーターのオプションの画面で直し方を選ぶ（判定は `EvoOffsetTimezone::nameFor()`）。既定は「予約の日時は動かさない」（時差は二重に足されていたとみなし、入力した日時のとおりに公開する）。もう一つは「予約の日時から時差を引く」（これまで実際に公開されていた時刻を保つ）。画面には、いちばん近い予約がそれぞれ何時に動くかを出す（`EvoOffsetTimezone::nearestSchedules()`）。決まりは 1 つで、直し方ごとのずらす量（動かさないは 0、引くは時差）を使い、元の値で「今 + ずらす量」の時刻の予約の条件（`EvoPublishSchedule::columns()`）を満たす列のうち、いちばん小さい値からずらす量を引いた日時にする。動いたあとの値で今の条件を見るのと同じなので、公開終了が先に過ぎて片方では動かない予約もある（動く予約が無い直し方は「予約なし」）。日時が今以前なら「アップデートの直後」と出す。時刻を過ぎた予約は、アップデートのあと最初のアクセスで反映される（`assets/docs/cache-mechanism.md` の「TTL と失効」）。PHP が `Asia/Tokyo` で時差 +9 のサイトは、1.3.0J までは入力した日時のとおりに保存し、表示と予約の判定にだけ時差を足していたので、予約が 9 時間早く公開されていた。CLI（`php evo.php migrate`）では止まり、選べる直し方（`--offset-timezone=keep`・`--offset-timezone=shift`）と、いちばん近い予約が動く日時を出す。値を付けて流し直す
- 時差が 0 で PHP の時間帯が `Asia/Tokyo` でない（`UTC` など）ときも、アップデーターのオプションの画面で選ぶ（判定は `EvoOffsetTimezone::resolve()`。#2048）。PHP の時間帯は `php.ini` の置き方や SAPI（CGI・モジュール・CLI）で変わり、`UTC` は `date.timezone` が無いときの PHP の既定値なので、サイトがその時間帯で動いていた証拠にならない。選ぶのは「`Asia/Tokyo`（日本時間）にする」（既定）と「PHP の時間帯にする」で、それぞれの今の時刻を並べて出す。`UTC` に限らず `Asia/Tokyo` 以外のすべてで選ばせるのは、どの名前もアップデーターを動かした PHP の環境の値で、確かさが同じため。CLI（`php evo.php migrate`）では止まり、選べる直し方（`--offset-timezone=tokyo`・`--offset-timezone=php`）を出す。値を付けて流し直す。1.3.0J までのアップデーターは、この組み合わせで PHP の時間帯をそのまま保存していた（共用サーバーで公開フォルダーの `php.ini` が `date.timezone` を外し、`UTC` が保存されて時刻が 9 時間ずれた例がある）
- システム設定の「サイトのタイムゾーン」の欄の説明に、`site_timezone` と、ふだんの PHP の時間帯（サイトのタイムゾーンに切り替える前のもの）が違うときだけ、PHP の時間帯と今の時刻を続けて出す。上のように意図しない値が保存されたサイトが気づけるようにするため。意図して違う時間帯にしているなら、そのままでよい
- 下書きの中身（`site_revision.content` にシリアライズした `pub_date`・`unpub_date` とチェックサム）も、同じく時差を引く。採用・復元で `site_content` に書き戻されるため
- アップデートが途中で止まっても、やり直すと続きから進む（二重に引かない）
- 戻せない値: 保存のたびにずれた予約の日時と、過去に予約公開した文書の公開日時（`publishedon`）。「公開開始日時の自動入力」（`auto_pub_date`）で入った過去の公開日（`pub_date`。公開した本当の時刻が入っていた）も、時差を引くので、その分早く表示される（予約の動きには影響しない。`publishedon` はそのまま）
- 設定ファイルの雛形の `date_default_timezone_set('Asia/Tokyo')` を外した（アップデーターが `config.inc.php` を書き直すので、既存のサイトからも消える）。`extra.config.php` でタイムゾーンを設定していたサイトは、移し替えのときの値が `site_timezone` に入り、以後は設定が優先する

PR・Issue: #1852・#2025・#2048

### MyISAM のテーブル

本体のテーブルを InnoDB にそろえ、MyISAM を考慮した扱いをやめた。警告: なし。新規インストールは全部の表を InnoDB（`ROW_FORMAT=DYNAMIC`）で作る。MyISAM の本体の表が残る古いサイトは、アップデーターが、マイグレーションの前に 1 表ずつ InnoDB に変換する（変換の段。プログレスバーが出る）。CLI は `php evo.php migrate --convert-innodb` で同じ変換をする。

- 変換するのは本体のテーブル（`EvoMigrator::coreTables()`）だけ。拡張が作ったテーブルは MyISAM のまま残る。手で変換する SQL は `migrations.md` の「テーブルのエンジン（InnoDB）」
- InnoDB が使えない DB は、アップデーターの状態確認で止まる
- 変換の段を通らずに実行の段を開いても、InnoDB でない本体のテーブルが残っていれば、何も変更せずに中断する
- `php evo.php migrate` は、InnoDB でない本体のテーブルが残っていると、マイグレーションを流さずに止まる。`--convert-innodb` を付けると、1 表ずつ InnoDB に変換してから上げる（`php evo.php system:upgrade` も同じオプションを `migrate` に渡す）
- マイグレーションは、InnoDB のテーブルの上で流れるので、DML をトランザクションでまとめてよい（DDL は暗黙のコミットで戻せない）。「MyISAM の表の変更は途中で戻せない」ことを考えた書き方は要らない

Issue: #2020

### @DIRECTORY・@DIR の値

テンプレート変数の選択肢を作る `@DIRECTORY`・`@DIR` の値に、フォルダーとファイル名の間の `/` が入るようにした。`@DIRECTORY assets/images` の選択肢の値は `assets/imagesphoto.jpg` から `assets/images/photo.jpg` になる（表示の名前 `photo.jpg` は同じ）。警告: なし。

- 保存済みのテンプレート変数の値は書き換えない。前の形（`/` の抜けた値）で保存した文書は、編集画面でその選択肢が選ばれていない表示になる。選び直して保存すると、新しい形の値になる。前の形の値を受け付ける互換は足さない
- 前の形の値は、そもそも実在しないファイルを指していた（`[*tv*]` を `<img src>` などに使っても読めない）。値をそのまま出していたなら、選び直すまで同じく読めない

PR・Issue: #1833

### エレメントの Deprecated・Notice の記録（ログインしていない訪問者）

スニペット・プラグインの実行中に出た E_DEPRECATED・E_NOTICE と、OPcache がコンパイルしたファイルの警告を、ログインしていない訪問者のリクエストでも、エラー報告の段階のとおりに扱うようにした。これまでは、出力にエラー文が混ざったとき（`display_errors` が有効なログイン中だけ）に限っていた。警告: なし。

- 段階 2 以上のサイトでは、訪問者のリクエストでも、Deprecated でシステムログに記録して公開側のページが止まる（ログイン中はこれまでも止まっていた）。段階 1 は今までどおり記録しない。アップデートの前に、システムログやログイン中の表示で Deprecated が出ていないかを確かめ、出ていればエレメントを直すか、そのエレメントの段階を 1 にする
- `@` で抑えたエラーは、今までどおり扱わない
- `@include` で読んだファイルのコンパイル時の警告は、PHP 8.0〜8.4 で OPcache が有効なとき、ユーザーのハンドラを通らず `@` の有無が残らないので、抑えていても記録される（段階 2 以上なら止まる）。PHP 8.5 と、OPcache が無効なとき・ファイルを更新した直後（`opcache.file_update_protection` の秒数のあいだ）は、ハンドラを通るので記録しない

PR・Issue: #1987

### リソースグループ（文書グループ）の削除と非公開の印

リソースグループを削除したとき、そのグループだけで非公開だった文書の非公開の印（`privatemgr`・`privateweb`）が残り、公開側で誰にも見えず、管理画面でも管理者のほかは開けない文書が出ていた。削除で印を求め直すようにし、あわせて削除の扱いを変えた。警告: なし。

- アップデートのマイグレーション（`20261201_180000_recalc_document_private_flags`）が、印を全件で求め直す。過去に消したグループのせいで非公開扱いだった文書は、公開側で見えるように・管理画面で開けるようになる。アップデートの前に、公開してよいかを確かめたい文書があれば、リソースグループに入れ直しておく
- 削除のボタンは、EvoDialog で確かめてから消す。そのグループで非公開にしていた文書が非公開でなくなるときは、その件数を出す
- 管理ユーザーとウェブユーザーの両方のグループに関連付けたリソースグループの削除は、ロールの「所属グループ」と「ウェブアクセス許可」の両方の権限が要る（片方の権限だけでは、もう片方の制限を外せない）
- そのグループだけに限っていたテンプレート変数は、全員に開かず、管理者だけが使える制限になる（テンプレート変数の編集画面に「削除したリソースグループに限っていた制限」として出る）。使えるようにするには、編集画面で制限を付け直すか「グループ制限なし」を選ぶ

PR・Issue: #1834

### エレメントの削除（ゴミ箱）

エレメント（テンプレート・テンプレート変数・チャンク・スニペット・プラグイン・モジュール）の削除は、行と関連の行をゴミ箱の表（`element_trash`・`element_trash_relations`）へ移すようになった（`EvoElementTrash`）。警告: なし。

- `manager()->deleteElement()` も同じ。元の表から行が消えるのは今までと同じなので、表を直接読むコードには影響しない
- 削除したエレメントの中身（テンプレート変数の値を含む）は、完全に消すまで DB に残り、全体のスナップショットにも入る
- ほかのテンプレートの親になっているテンプレートは、削除できない（子も一緒に選んだまとめての削除はできる）
- ゴミ箱にある同梱のエレメントは、アップデート（Web のアップデーター・`php evo.php migrate`）で入れ直さない。完全に削除したものは、今までどおり入り直す。Web はオプション画面に「ゴミ箱にあります」と出してチェックを外し、選んだときだけ戻してから更新する。CLI は入れなかったものの名前を出力する

PR・Issue: #2327

### 再帰するチャンク

チャンクの展開の途中で同じチャンクに戻ったら、条件に関わらずそこを空にして止めるようにした（`assets/docs/template-system.md` の「展開の循環」）。`{{a}}` の中に `{{a}}` を書く・`{{a}}` と `{{b}}` が互いを呼ぶ、といった循環でページが 500 になっていたのを直すため。警告: システムログに、文書 ID と展開の順（`{{a}} → {{a}}`）を残す。

- `:setvar` で数えて条件タグで止める再帰チャンクは、条件を満たす前に 1 回めで止まる。例: 文書（`menuindex` は 90）の本文が `{{start}}`、チャンク `start` が `[*menuindex:setvar(i)*]v=[+i+] {{count}}`、チャンク `count` が `` <@IF:[+i+] < 93>c[+i+][+i:math(`?+1`):setvar(i)+]{{count}}<@ENDIF> `` のとき、これまでは `v=93 c90c91c92`、今は `v=91 c90` になる
- 繰り返しは、スニペット（Ditto・Wayfinder など）に書き換える
- スニペットの出力やプレースホルダーの値から来た同じチャンクは、これまでどおり展開する。例: `` {{panel? &title=`新着` &body=`[[Ditto? &tpl=`row`]]`}} `` で、チャンク `row` の中に `{{panel}}` があるとき
- 同じチャンクを並べて書く・引数に直に重ねて書く（`` {{wrap? &body=`{{wrap? &body=`inner`}}`}} ``）・深く入れ子にするのは、これまでどおり
- id 修飾子の省略形（`[*content:362*]`）は、今の文書の値を先に解析しなくなった（`[*content:id(362)*]` と同じ扱い）。出力は同じだが、今の文書の値の中のスニペットや `:setvar` が、このタグでは動かなくなる。警告: なし

PR・Issue: #2013

### 自分を含む値

修飾子なしのタグの値が自分に戻る書き方（本文に書いた `[*content*]`、値に自分を含む `[(setting)]`、出力に自分の呼び出しを含む `[[snippet]]`、互いを含む 2 つの値 など）は、戻ってきた箇所を空にして止めるようにした（`assets/docs/template-system.md` の「解析せずに差し込む値」）。これまでは、解析の周回の上限（10 回）まで値がくり返して出て、同じタグを 2 つ以上書くとページが 500 になっていた。警告: システムログに、文書 ID と展開の順（`[*content*] → [*content*]`）を残す。

- 表示が変わるのは、値が自分に戻る書き方だけ。本文が `A [*content*] B` の文書は、これまで `A` と `B` が 10 回ずつ出ていたのが、`A  B` の 1 回になる
- 同じ呼び出しを出力するスニペットで、出力が同じまま、スニペットの中の状態（プレースホルダーや static の変数で数えた回数）だけで終わるものは、戻った 1 回めで止まる。例: `[[x]]` が 3 回めまで `x[[x]]`、4 回めに `x` を返すとき、これまでは `xxxx`、今は `x` になる。回数を出力に入れる（`n1[[x]]`、`n2[[x]]`…）か、引数を変えて呼べば、これまでどおり続く
- 同じタグを並べて書く・同じ値を別の場所から読む・深く入れ子にするのは、これまでどおり
- 条件分岐（`<@IF:…>`〜`<@ENDIF>`）の中に書いたタグを通って自分に戻る書き方は、これまでどおり周回の上限まで続く（条件を評価せずに、どの枝が残るかを見分けられないため）

PR・Issue: #2017

### 条件の修飾子の無い :show・:this・:then・:else

条件の修飾子（`:is`・`:gt` など）を付けずに `:show`・`:this`・`:then`・`:else` を使うと、条件が無いので真とみなすようにした。これまでは条件の式が空のまま評価して、ページが 500 になっていた。警告: なし

- `[*pagetitle:show*]`・`[*pagetitle:this*]` は pagetitle をそのまま出す
- `` [*pagetitle:then=`T`*] `` は `T`、`` [*pagetitle:else=`E`*] `` は pagetitle を出す
- 条件の修飾子を付けた書き方は、これまでどおり

PR・Issue: #2212

### DocAPI の setValue()

DocAPI の `setValue()`（`evo()->doc`）を消した。警告: なし。文書の保存の処理（`save_resource.processor.php`）の中にだけある関数を呼んでいたので、保存の画面の外からは動かず、本体にも呼び出しが無かった。保存する値を決める整形は `normalizeForSave($form_v, $mode, $canPublish, $userId)` に移した（戻り値は `[値, 理由]`。`method-index.md`）。文書の保存の処理のファイルの中の関数（`get_alias()`・`_check_duplicate_alias()`・`checkPublished()`・`checkPub_date()`・`checkUnpub_date()`・`checkPublishedon()`・`checkPublishedby()`・`getPublishPermission()`・`checkFolderStatus()`・`updateParentStatus()`・`folder2doc()`）も同じ理由で消した。保存のイベント（`OnBeforeDocFormSave`・`OnDocFormSave`）のプラグインからなら呼べたが、本体・同梱には呼び出しが無い。代わりは DocAPI のメソッド（`method-index.md` の「保存する値を整える」）。

PR・Issue: #1844

### 文書の保存の処理（a=5）の中の関数

保存の手順を `EvoDocumentSave`（`manager/includes/document_save.class.inc.php`）に移し、`save_resource.processor.php` の中の関数を消した。警告: なし。消したのは `validated()`・`checkDocPermission()`・`checkParent()`・`checkAllowedParents()`・`checkDocumentGroupsOpenable()`・`checkProtectedPage()`・`syncParentAfterEvent()`・`renumberAliasAfterParentChange()`・`recheckAliasAfterParentChange()`・`refreshNewDocId()`・`get_tmplvars()`・`rejectSave()`・`convertDataUriAfterInsert()`・`getInputValues()`・`registerSchedule()`・`isfolderFromChildren()`・`getExistsValues()`・`setDocPermissionsNew()`・`setDocPermissionsEdit()`・`markParentAsFolder()`・`unmarkEmptyFolder()`・`noticeUrlPathConflict()`・`postedMode()`・`postedScreen()`・`formReturnUrl()`。編集画面の関数（`manager/actions/document/mutate_content/functions.php`）の `getMenuIndexAtNew()`・`getAliasAtNew()` も消した。

- 保存のイベントのプラグインがこれらを呼ぶと、Fatal error（`Call to undefined function`）になる
- 保存する値は、`OnBeforeDocFormSave` の引数 `doc_vars`（文書の項目）・`tv_vars`（TV の ID => 値）から読む。例えば `validated('pagetitle')` は `evo()->event->params['doc_vars']['pagetitle']`。
- `tv_vars` は `validated('tv<ID>')` と同じ値ではない。値が TV の既定値と同じか空なら `false`（保存した値を消す指示）で、利用者が変えられない TV はキーが無い。送られていない TV もキーが無いが、複数の値を持つ型（チェックボックスなど）は、何も選ばないと送られないので `false` になる。`doc_vars`・`tv_vars` があるのは `OnBeforeDocFormSave` のときだけ。`OnDocFormSave` の引数は `mode`・`id` なので、保存した値は DB から読む
- 新規作成の画面の初めの値は `evo()->doc->newDocumentDefaults($parent, $type)`

PR・Issue: #676

### 下書きで変えられる項目

下書きが持つ項目を、文書の中身だけにした。警告: なし。下書きで変えられるのは、題名・長い題名・説明・要約・本文・メニューの名前・リンク属性・TV だけで、エイリアス・親・テンプレート・メニューの並び順・公開日などは通常の保存で変える。下書きの持つ項目と採用の流れは `drafts.md`。

- 1.3 以前に保存した下書きを採用すると、中身の項目だけが反映される（予約の下書きも同じ）。1.3 では、下書きに入れたエイリアス・親なども採用で文書へ書いていたので、「来月 1 日にエイリアスを変える」ような予約は、本文や題名だけが変わり、エイリアスは変わらない。アップデートのマイグレーション（`20261206_120000_log_drafts_with_non_content_changes`）が、中身以外の項目が今の文書と違う下書きを探し、文書の ID・下書きの状態（`standby`・`draft`。予約を先に見られるように）・項目名をシステムログに 1 回残す（下書きも文書も書き換えない）。ログは `php evo.php log:search "Drafts with changes" --level=warning` で読める
  - 下書きを作ったあとの文書の変更（並べ替えで変わった `menuindex`、子ができた `isfolder` など）や、1.3 の画面の既定値（ウェブリンクの `cacheable` など）も、違いとして出る。出た項目が予約したかった変更とは限らない
  - 下書きを保存し直すと、古い値は消える。必要な値は、先にログで確かめて、通常の保存で反映する
  - ログに載るのは、文書の ID の順で先頭 50 文書まで（件数は `count`）
- 採用しても `publishedon` が変わらなくなった（新着の一覧の先頭に来ない）。`published`・`publishedby` も変えない
- 下書きの画面（a=131）に「設定」のタブと「アクセス権」のタブが無くなった。`OnDocFormRender` でこれらのタブに欄を足すプラグインは、下書きの画面では足す先が無い。リンク属性の欄は「一般」のタブの「メニュー」のまとまりに出る。`custom_tpl_dir` に前の版の `tab_general.tpl` を置いたサイトでは、下書きの画面にリンク属性の欄が出ない（`[+fieldLink_attributes+]` を足す。値は消えない）。同じく前の版の `_template.tpl` では、予約の採用に失敗した下書きの理由が出ない（`[+draftAdoptFailedNotice+]` を足す）
- 下書きの画面で、ManagerManager の規則が外した欄に当たっても何も起きない。`mm_requireFields` は、画面に無い欄を確かめない。これは通常の編集画面でも同じで、公開の権限の無い利用者に出ない `unpub_date` や、今のテンプレートに無い TV を必須にした規則で、名前の空のダイアログのまま保存が止まっていたのが止まらなくなる。`mm_moveFieldsToTab` で「設定」のタブへ移す規則は、下書きの画面では欄が元の位置のままになる
- 予約の採用に失敗したとき（長さの超過・ゴミ箱の文書・読めない下書き・途中で止まった）は、試し直さずに下書きへ戻し、理由を残す。ゴミ箱の文書の予約は採用しない（今すぐ採用は今までどおり通る）。予定の一覧（a=70）・下書きの画面・リソースツリーと子リソースの一覧のアイコン・システムログに出る。同時に来た要求が同じ予約を 2 回採用することもなくなった
- 下書きの行が壊れていても通知や例外にならない。`Document` クラス（`ex_documentapi.php`）の下書きの読み込みで、TV の値を接頭辞つきの値で上書きしていた不具合が消えた
- `DocAPI::update()` に、最後の引数 `$clearCache = true` を足した。偽にするとキャッシュを消さない（まとめて何件も更新する呼び出し側が、最後に 1 回だけ消すため。既定のままなら今までと同じ）
- キャッシュのファイルを消す処理（`synccache::emptyCache()`・`clearCache($docid)`）は、消そうとしたファイルが既に無ければ成功として扱う（`Filesystem::unlinkIfExists()`）。並行の要求がぶつかっても 500 にならない。まだあるのに消せなかったとき（権限・ロックなど）は、消去を止めず、システムログに警告を 1 件残す（消去 1 回につき 1 件。件数と先頭 5 件のパス）

PR・Issue: #1844・#2082・#2084

### 下書きのクラスとプレビューの URL

`REVISION` クラス（`evo()->revision`・`loadExtension('REVISION')`）を消し、下書きの処理を `EvoDraftStore` と `EvoDraftAdoption` に集めた。警告: なし。使っていたプラグイン・モジュールは動かなくなる。

| 消したもの | 代わり |
| --- | --- |
| `evo()->revision->getDraft($id)` | `EvoDraftStore::content($id)` |
| `evo()->revision->getRevisionObject()`・`getRevisionStatus()`・`hasDraft`・`hasStandby`・`$modx->revisionObject` | `EvoDraftStore::find($id)`（無ければ null。`status` は `draft`・`scheduled`・`failed`） |
| `evo()->revision->save()`・`delete()` | `EvoDraftStore::save($id, $values)`・`delete($id)` |
| `evo()->revision->reserve()`・`chStandbytoDraft()` | `EvoDraftAdoption::schedule($id, $pubDate)`・`EvoDraftStore::cancelSchedule($id)` |
| `evo()->doc->draftFieldsForSave()`・`limitDraftTmplvars()` | `EvoDraftAdoption::normalize()`・`valuesForSave()` |
| `evo()->doc->draftForAdoption()`・`updateFromDraft()`、`evo()->updateDraft()` | `EvoDraftAdoption::adoptNow($id)`・`adoptDue($now)` |

- 使う前に `require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php';` で読む。`OnDocPublished`（`draftManual`・`draftScheduled`）は変わらない
- `custom_tpl_dir` に前の版の `action_buttons.php` を置いたサイトは、編集画面が開けなくなる（消した `evo()->revision` を読むため）。本体の `manager/actions/document/mutate_content/action_buttons.php` を写し直して、変更を入れ直す。`getActionButtons($id, $draftRow)`・`ab_save($draftRow)` の引数に下書きの行が渡る。フォームの値 `save_standby` は `save_scheduled` になった
- 公開側の URL の `?revision=` は何もしなくなった。保存済みの下書きのプレビューは `?mgr_preview=draft`（管理画面にログインし、その文書を編集画面で開ける人だけ。未公開の文書は `view_unpublished` も要る）
- 予定の一覧の「プレビュー」が、公開中の内容でなく下書きの内容を出すようになった。採用の画面（a=133）には、予約中の下書きでも、予約した日時が出る。選べなかった「承認を申請する」の項目は無くした

PR・Issue: #2540

### 下書きの表 site_revision

下書きの表 `site_revision` を `site_drafts` に変えた。警告: なし。アップデートのマイグレーション（`20261230_200000_convert_site_revision_to_site_drafts`）が、下書き・予約の日時・失敗の理由をそのまま移す。`site_revision` を直接読み書きしているプラグイン・モジュール・スニペットは動かなくなるので、`EvoDraftStore` を使うか、次のように読み替える。

| 前（`site_revision`） | 今（`site_drafts`） |
| --- | --- |
| `elmid`（`element='resource'`・`version=0`） | `docid`（主キー。`element`・`version`・`internalKey` は無い） |
| `status='draft'` で `description` が空 | `status='draft'` |
| `status='standby'` | `status='scheduled'` |
| `status='draft'` で `description` が `adopt_failed:<コード>:<項目名>` | `status='failed'`・`failure_code`・`failure_field` |
| `checksum`・`submittedon`・`submittedby`・`approvedon`・`approvedby` | なし |

- 文書の下書きでない行・履歴の行・申請や承認の記録・`description` に独自の文のある行は、元の形のまま `site_revision_old` に残る。本体は読まないので、要らなければ削除してよい。残した行があれば、件数をシステムログに書く
- `site_drafts` のあるサイトに 1.3 以前のバックアップを戻してから上げると、戻した `site_revision` の下書きを使い、前からあった `site_drafts` の行は `site_drafts_old` に残る（予約は採用されない）
- 日時の無い予約（これまでも採用されなかった行）と、`draft`・`standby` のほかの状態の行は、ふつうの下書きになる

PR・Issue: #2540

### env() などと同じ名前の関数

本体の `env()`・`isEvoPaneRequest()`・`evoIsPaneResponse()`・`evoRenderPaneFooterExtras()`・`manager_is_dashboard_action()` は、同じ名前の関数が先にあると、本体の定義を飛ばしていた。1.4 からは飛ばさず、`Cannot redeclare` の Fatal error で止まる（#560）。どちらの定義が動いているか分からない状態を無くすため。

- **影響を受けるサイト**: `vendor/` に Laravel の部品（`illuminate/support` と、それに依存する `illuminate/database` など）を入れているサイト。`env()` の名前がぶつかり、すべてのページが止まる
- **アップデートの前の確認**: `grep -rn "function env(" vendor/`（サイトの直下で）。`function_exists('env')` で囲まれた定義も、本体より先に読まれるので当てはまる
- **直し方**: その部品を `vendor/` から外すか、MODX とは別のプロセスで動かす。どうしても一緒に使うときは、`manager/includes/helpers.php` の `env()` の定義を外せば動くが、本体の動作保証の対象外になる

### DBAPI の接続メソッド

DBAPI の `connection_method` プロパティと、コンストラクターの 7 番目の引数（`$connection_method`）を消した。警告: なし。`config.inc.php` に書かれる項目が無く、どのサイトでも `SET CHARACTER SET` のまま変えられなかった。接続の文字セットは、これまでどおり `SET CHARACTER SET <$database_connection_charset>` で設定する。

- `db()->connection_method` を読んでいる拡張は、未定義のプロパティを読むことになり、PHP の警告が出る。読む必要は無いので外す
- システム情報の「接続メソッド」の行も消した

PR・Issue: #1854

### db() の内部の PDO への切り替え

DB へのつなぎ方を、PHP の拡張 mysqli から PDO（`pdo_mysql`）に替えた。警告: なし。`db()->select()`・`query()`・`getRow()`・`escape()` などのメソッドの使い方と戻り値は変わらない（下の `connect()` を除く）。

- サーバーに PHP の拡張 `pdo_mysql` が要る。無いと、公開側・管理画面・CLI・インストーラーが、理由を出して止まる。アップデートの前に、`php -m` や `phpinfo()` で有効かを確かめる。mysqli は要らなくなった
- `localhost` へソケットで接続するときの場所は、`mysqli.default_socket` でなく `pdo_mysql.default_socket`（php.ini）から決まる。前者だけを設定しているサーバーでは、後者も設定する
- mysqli を直接使うスニペット・プラグインは動かなくなる。`grep -rnE 'mysqli_|->conn\b|num_rows|fetch_(assoc|row|array|object|all)|data_seek|free_result' assets/` で探し、次の表のとおりに書き換える（DB に保存したスニペット・プラグインのコードは、管理画面かダンプで探す）。`foreach ($rs as $row)` は検索では見分けにくいので、実行したときの例外（`EvoDbResult cannot be used in foreach`）で見つける

| 使えなくなった書き方 | 代わり |
| --- | --- |
| `$modx->db->conn->real_escape_string($v)`・`mysqli_real_escape_string($modx->db->conn, $v)` | `$modx->db->escape($v)` |
| `$modx->db->conn->query($sql)`・`mysqli_query($modx->db->conn, $sql)` | `$modx->db->query($sql)` |
| `$rs->fetch_assoc()`・`mysqli_fetch_assoc($rs)` | `$modx->db->getRow($rs)` |
| `$rs->fetch_row()`・`$rs->fetch_object()`・`$rs->fetch_array()` | `$modx->db->getRow($rs, 'num')`・`'object'`・`'both'` |
| `$rs->fetch_all(MYSQLI_ASSOC)`・`$rs->fetch_all()` | `$modx->db->makeArray($rs)`・`$modx->db->getRows($rs, 'num')` |
| `$rs->data_seek($n)`・`$rs->free_result()` | `$modx->db->dataSeek($rs, $n)`・`$modx->db->freeResult($rs)` |
| `foreach ($rs as $row)` | `while ($row = $modx->db->getRow($rs))` |
| `$rs->num_rows`・`mysqli_num_rows($rs)` | `$modx->db->count($rs)` |
| `$modx->db->conn->insert_id`・`->affected_rows`・`->error`・`->errno` | `$modx->db->getInsertId()`・`getAffectedRows()`・`getLastError()`・`getLastErrorNo()` |

- これらは黙って空にならず、エラー（例外）になる。ただし PHP 7.4 では、`mysqli_fetch_assoc($rs)` などの関数に結果を渡すと、例外でなく PHP の警告になり、`null` が返る
- `db()->connect()` の戻り値が、接続のオブジェクトから `true` に変わった（失敗は今までどおり `false`）
- `db()->dataSeek()` で前の行に戻れるのは、読んだ量が 8MB までの結果。超えた結果で戻ろうとすると例外になるので、`query()` をやり直す（後ろの行へ進むのは、大きさによらずできる）
- `$modx->rs` を消した。値を入れていたのは非推奨の `$modx->dbConnect()` だけ

Issue: #677

### xhtml_urls（XHTML形式のURL）

システム設定 `xhtml_urls`（画面の「XHTML形式のURL」）を消した。警告: なし。`makeUrl()` は設定に関わらず生の URL（`&` のまま）を返し、HTML に出す `[~ ~]` の置き換えだけが `&` を `&amp;` にする。エイリアスは、いつも `urlencode()` する（今の「はい」の書き方）。アップデートのマイグレーション（`20261202_180000_remove_xhtml_urls_setting`）が `xhtml_urls` の行を消す。行が無くなるので `[(xhtml_urls)]` は空、`config('xhtml_urls')` は null。

- 既定の「はい」のサイト: `[~2?a=1&b=2~]` は今と同じ `index.php?id=2&amp;a=1&amp;b=2`。日本語のエイリアスの URL も今と同じ `news/%E6%96%B0%E3%82%B5….html`
- 「いいえ」にしていたサイト: `href` の書き方が変わる。`[~2?a=1&b=2~]` が `&` から `&amp;` に、日本語のエイリアスが `news/新サービス.html` から `news/%E6%96%B0%E3%82%B5….html` の形になる。どちらの書き方でも同じ文書が開く（ブラウザーの動きは変わらない）。WebLogin のフォームの `action` も `&amp;` になる
- `makeUrl()` を直接使う独自のスニペット・プラグインは、「はい」のサイトでも戻り値から `&amp;` が無くなる。HTML に出すなら出力の直前で `hsc()` を通す。転送・メール・JS に使うなら、`html_entity_decode()` や `str_replace('&amp;', '&', …)` で戻す処理は要らなくなるので外す（残しても `&amp;` が無いので結果は変わらない）。`OnMakeUrl` のプラグインが受け取る `url` も生の URL になる
- `config('xhtml_urls')` を見て判定しているスニペット（「1 なら `&amp;` 済みとみなし、そうでなければ自分で `&amp;` にする」など）は、値が null になるので、いつも自分でエスケープする側に倒れて正しく出る。判定は要らなくなるので外す。`$modx->config['xhtml_urls'] = 0` で一時的に書き換える処理も要らない（何も起きない）
- ウェブリンクの内容が外部の URL のとき、`[~ ~]` で出すと `&` が `&amp;` になる（HTML として正しい形）
- 「はい」のサイトで、`sendRedirect()` の `REDIRECT_REFRESH`（`Refresh` ヘッダー）と、`[~2?a=1&b=2~]` を内容に持つウェブリンクの転送先に `&amp;` が混ざっていたのが直る

PR・Issue: #1789

### fe_editor_lang（フロントエンドエディターの言語）

システム設定 `fe_editor_lang`（画面の「フロントエンドエディターの言語」）を消した。警告: なし。読んでいたのは1.1 系まで同梱していた旧 TinyMCE 3（`assets/plugins/tinymce/`。上書きで更新したサイトには残る）だけで、TinyMCE 7 は管理画面の言語（`manager_language`）を使う。アップデートのマイグレーション（`20261214_200000_remove_fe_editor_lang_setting`）が `fe_editor_lang` の行を消す。行が無くなるので `[(fe_editor_lang)]` は空、`config('fe_editor_lang')` は null。

- TinyMCE 3 を入れたままのサイトは、フロントエンドのエディターが英語になる
- `config('fe_editor_lang')` を読むスニペット・プラグインは、値が null になるので、`manager_language` など別の値に置き換える

PR・Issue: #2241

### auto_pub_date（公開開始日時の自動入力）が新規作成でも働く

`auto_pub_date` が有効なサイトで、リソースを新しく作って公開したときにも、空白の公開開始日時（`pub_date`）に公開日時（`publishedon`）の値が入る。1.3 までは、次に編集して保存したときに入っていた。警告: なし。

- 編集画面の保存と書き込み API（`POST /api/v1/manager/documents`）で働く。`OnBeforeDocFormSave` のプラグインが受け取る `pub_date` にも入っている
- 無効なサイト（既定）、公開しないで作ったリソース、公開の権限が無いユーザーの保存は変わらない
- `evo()->doc->create()`・複製・一覧からの公開は、今までどおり入れない

Issue: #2722

### datepicker_offset（デートピッカーオフセット）

システム設定 `datepicker_offset`（画面の「デートピッカーオフセット」）を消した。警告: なし。カレンダーでさかのぼって選べる年数の設定だったが、今のカレンダーは年を制限せず、この値を読んでいなかった。

- カレンダーの動きは変わらない
- 保存済みの行は消さない。行があるサイトでは `config('datepicker_offset')` は保存した値のまま。行が無いサイトでは、既定値の `-10` が無くなり null になる

Issue: #2706

### CLI の db:backup

CLI の `db:backup` を `db:snapshot` に改名した。警告: なし。別名は残していない。`db:backup` を呼ぶと `Unknown command: db:backup` を出して終了コード 1 で終わる（cron の実行結果のメールなどで気づける）。引数（`--max`・`--driver`）と、作るスナップショットのダンプの中身・保存先は変わらない（保存先のファイルの名前と先頭の行、出力の行は、下の「スナップショットのファイルの形」で変わった）。アップデートのマイグレーション（`20261203_120000_remove_cli_db_backup`）が、上書きで残った `manager/includes/cli/commands/db-backup.php` を消す。

- cron などで `php evo.php db:backup` を呼んでいるなら、`php evo.php db:snapshot` に書き換える
- 管理画面のバックアップ管理（a=93）のタブ「バックアップ」は「ダウンロード」に、ボタン「選択したテーブルをバックアップ・ダウンロード」は「選択したテーブルをダウンロード」になった。「スナップショット」のタブはそのまま。言葉の決まりは `backup.md` の「言葉」

PR・Issue: #1584

### スナップショットのファイルの形

DB のスナップショットの、保存先（既定は `temp/backup/`）のファイルの形を変えた。警告: なし。保存先のファイルは `<名前から .sql を除いたもの>.<乱数 32 桁>.php` になり、1 行目に `<?php __halt_compiler(); ?>` が入る（2 行目からがダンプ）。`.htaccess` が効かないサーバーで、URL から内容を読まれないようにするため。一覧に表示する名前（`.sql` で終わる）、設定 `snapshot_path`、ダンプの中身は変わらない。以前に作った `.sql` のスナップショットも、アップデートのマイグレーション（`20261216_100000_convert_legacy_snapshots`）が同じ形のファイルに置き換える（保存先の `<名前>.sql` は無くなる。一覧に表示する名前・日時・並びは同じ）。1.0 系の置き場所 `assets/backup/` に残る `.sql` も置き換える。置き換えられなかったファイル（書き込めない保存先など）は `.sql` のまま残り、システムログに件数の警告が残る。残った `.sql` と、あとから保存先に置いた `.sql` も、一覧・復元・ダウンロード・世代の削除の対象になる。作りは `backup.md` の「スナップショットのファイルの形」。

- 保存先の `*.sql` を直接コピーする・`mysql` コマンドに流す運用（cron・手順書）は、新しく作ったスナップショットにも、アップデートの前に作ったスナップショットにも当たらなくなる（どちらも `.php` になる）。管理画面の一覧の「ダウンロード」（先頭の行を除いた `.sql` を渡す）か、`php evo.php db:import <ファイル>`（先頭の行のあるファイルをそのまま読む）を使う。`mysql` コマンドに流すなら `tail -n +2 <ファイル> | mysql ...` で 1 行目を除く
- `$modx->snapshot('name')` のあとに `<保存先>/name.sql` を読むスニペット・プラグインは、ファイルが無いので読めない。戻り値（ファイルの大きさ。失敗は `false`）は同じ。ファイルは `(new EvoSnapshotStore())->path('name.sql')` で引く（読むときは `EvoSnapshotStore::open()` で開くと、先頭の行を飛ばす）
- CLI の出力の行が変わった。出力を読んでいるスクリプトは直す
  - `db:snapshot`・`content:extract-datauri` の `Backup written: <パス>` は、パスの末尾が `.<乱数>.php` になる
  - `db:snapshot`・`content:extract-datauri` の `Removed old backup: <ファイル名>` と、`db:import` の `Pre-restore snapshot: <ファイル名>`・`Restore the previous state from <ファイル名> in <保存先>` は、保存先のファイルの名前（今の形なら `.<乱数>.php`、以前の形なら `.sql`）
  - 書けなかったときの文は `Error: failed to write backup in <保存先>`（`content:extract-datauri` は `Error: failed to write the backup in <保存先>; nothing was changed.`）になり、ファイルのパスを含まない
- `EvoSnapshotStore::files()` の各要素に `file`（保存先のファイルの名前）が増え、`name` は一覧に表示する名前（`.sql` で終わる）になった。以前は `name` がファイルの名前だった。`<保存先>/<name>` でファイルを開くコードは、`path($name)` を使う。`prune()`（と `EvoBackupManager::pruned()`）が返すのは、消したファイルの名前
- 保存先に、空の `index.html` が無ければ置く

PR・Issue: #2262

### ログのファイルの形

システムログ（`temp/logs/system/YYYY/MM/`）とインストールのログ（`temp/logs/install/YYYY/MM/`）のファイルの形を変えた。警告: なし。ファイルは `<種類>-YYYY-MM-DD.<乱数 32 桁>.php`（大きさの上限で回したファイルは `<種類>-YYYY-MM-DD.<世代>.<乱数 32 桁>.php`）になり、1 行目に `<?php __halt_compiler(); ?>` が入る（2 行目からが記録）。`.htaccess` が効かないサーバーで、URL から内容を読まれないようにするため。記録の中身（システムログは JSON Lines）、置き場所、保存日数（`system_log_keep_days`）、管理画面のシステムログ（a=114）と CLI（`log:tail`・`log:search`・`log:clear`）の表示・絞り込み・出力は変わらない。画面に表示する名前と、ダウンロードするファイルの名前・中身は、以前と同じ `system-YYYY-MM-DD.log`（1 行目を除いた JSON Lines）。以前に書かれた `.log` も、アップデートのマイグレーション（`20261216_110000_convert_legacy_logs`）が同じ形のファイルに置き換える。置き換えられなかったファイル（書き込めないフォルダなど）は `.log` のまま残り、システムログに件数の警告が残る。残った `.log` と、あとから置いた `.log` も、表示・検索・削除・保存日数での片付けの対象になる。作りは `file-storage.md` の「ログのファイルの形」。

- `temp/logs/system/YYYY/MM/system-YYYY-MM-DD.log` を名前で開く運用（`tail -f`・監視・ログの収集・手順書）は、ファイルが無いので当たらなくなる。`php evo.php log:tail`・`log:search`（`--json` で 1 行 1 件の JSON）を使うか、名前を `system-YYYY-MM-DD.*.php` で探す（例: `tail -f temp/logs/system/2026/12/system-2026-12-16.*.php`）
- ファイルを直接読むときは、1 行目が記録ではない。`tail -n +2 <ファイル>` で 1 行目を除く（`jq` などに流すとき）
- ファイルの名前を `\.log$` で絞っている処理（ログの収集の設定・片付けのスクリプト）は、`.php` を対象に足す
- `temp/logs/<種類>/.lock`（空のファイル。その日のファイルを作るときの鍵）が増える
- インストーラーは、ログのパスをセッション（`install_log_path`）に持たなくなった。日付をまたいだインストール・アップデートのログは、日付ごとのファイルに分かれる
- `SystemLogViewer::files()` の各要素の `name` は表示する名前（`.log` で終わる）になり、`date`（YYYY-MM-DD）・`generation`（0 が書き込み中、1 以上が回したファイル）が増えた。保存先のファイルの名前は `relative`・`path` に入る。並びは、同じ日の中で書き込み中のファイル、回したファイルの世代の小さい順（新しい順）になった。以前は回したファイルが書き込み中のファイルより先に並び、「最新」の表示と `log:tail` で、回したあとの同じ日の記録の順が前後していた

PR・Issue: #2266

### config.inc.php の $https_port

設定ファイルの `$https_port` と、`init::is_ssl()` のポートの比較（`SERVER_PORT == $https_port`）を消した。警告: なし。`config.inc.php` は関数の中で読まれて変数がグローバルにならないので、`init::is_ssl()` が読む `$https_port` は常に null で、設定ファイルの値は効いていなかった（#2248）。

- https かどうかは `$_SERVER['HTTPS']` が `on` のときだけ決まる。`SERVER_PORT` が無い環境（CLI など）で https と判定されていた穴が消える。ポートが 443 でも `HTTPS` が `on` でなければ、今までも https ではなかった
- 古いサイトの `config.inc.php` に `$https_port` の行が残っていても、読まれずに無視される。アップデーターが設定ファイルを書き直すときに消える

PR・Issue: #2248

### メタタグ・キーワードの列

廃止したメタタグ・キーワード管理の列を、1.4 で消した。警告: なし。文書（`site_content`）の `haskeywords`・`hasmetatags` と、ロール（`user_roles`）の `manage_metatags`・`edit_doc_metatags` の 4 列で、1.3 までどの処理も値を読み書きしていなかった。

- 1.4 の新規インストールでは、4 列を作らない
- 1.3 以前から上げたサイトでは、アップデートのマイグレーションが列を消す。ロールの 2 列は、値を問わず消す
- 文書の 2 列は、列ごとに 0 以外の値が入った行が 1 つでもあれば、消さずに残す。残した列と件数はシステムログに書く（`php evo.php log:search "Kept columns"`）。0 だけの列は消える。残った列はどのコードも読まないので、要らなければ消してよい
- モディファイアー `:haskeywords` は、文書の項目として扱わなくなった（値をそのまま返し、警告のログが残る）。TV の予約名は、そのサイトの文書の列で決める（列が消えたサイトでは `haskeywords`・`hasmetatags` を TV の名前に使える。列が残ったサイトでは使えない）
- 列が消えたサイトでは、`SELECT haskeywords …` のように列を名指しする独自のスニペット・プラグインは SQL のエラーになり、`[*haskeywords*]`・`[*hasmetatags*]` は空になる。使っているなら外す
- `evo()->doc` の作成・更新（DocAPI）は、`haskeywords`・`hasmetatags` を渡されても項目として扱わず、書かない（列が残ったサイトでも書かない）
- Ditto の `[+haskeywords+]`・`[+hasmetatags+]` は、同名の TV が無ければ空になる

PR・Issue: #1248

### abort_if_invalid_id()

`abort_if_invalid_id()` の引数を、リクエストのキー名から確かめる値に変えた。警告: なし。1.3.0J までは `abort_if_invalid_id($key = 'id', $required = false)` で、関数の中で `anyv($key)` を読んでいた。1.4 は `abort_if_invalid_id($value, $required = false)` で、値の取り出しは呼び出し側が受け取り元を選んで行う（GET と POST のどちらで届く値かは呼び出し側が知っているため。`request-input.md` の「値の置き場所で選ぶ」）。

- 旧形の `abort_if_invalid_id('id', true)` のまま呼ぶと、`'id'` という文字列そのものを id として確かめるので整数として読めず、エラー 2 の画面（`alert()->setError(2)`・`dumpError()`）で止まる。実際の `id` の値が正しくても止まるので、編集の画面が開かなくなる。PHP 7.4・8.4 で同じ
- 引数なしの `abort_if_invalid_id()` は、PHP 7.4・8.4 とも `ArgumentCountError`（Too few arguments to function abort_if_invalid_id(), 0 passed ... and at least 1 expected）になる
- 置き換えは、値が届く場所に合わせて `abort_if_invalid_id(getv('id'), true)`（URL のクエリ）・`abort_if_invalid_id(postv('id'), true)`（フォームの本文）のように書く。新規作成の画面など id が無くてよいときは第 2 引数を省く。確かめる値とそのあとで使う値は同じ受け取り元にそろえる

PR・Issue: #1070

### request_*var()

リクエスト値の型つきヘルパー `request_intvar()`・`request_uintvar()`・`request_strvar()`・`request_textvar()`・`request_boolvar()`・`request_choicevar()`・`request_idsvar()` の 7 つを消した。警告: なし。別名は残していない。`request_intvar()` は 1.2.0J から、ほかの 6 つは 1.3.0J から配布していた。1.3.0J では GET と POST の両方（`anyv()`）から読んでいた（1.2 系の `anyv()` は `$_REQUEST` から読み、`request_intvar()` は数字の文字列を int にせずに返していた）。

- 1.4 で呼ぶと、関数が無いので止まる。スニペット・プラグインから呼んだときは、システムログに「Uncaught Throwable」（本文は `Error: Call to undefined function request_intvar()` など）を残してページが止まる。探すときは `php evo.php log:search "Call to undefined function"`
- 置き換えは、GET と POST の両方から届く値なら同じ型の `any_*var()`（`any_intvar()` など。引数・戻り値は同じ）。値が届く場所が決まっているなら、`get_*var()`（URL のクエリ）・`post_*var()`（フォームの本文）に書き換える（`request-input.md` の「値の置き場所で選ぶ」）
- 同梱のコードは 1.4 で、実際に値が届く場所に合わせて `get_` / `post_` / `any_` に書き換え済み
- あわせて、自動ログインの「ログイン状態を保持」（`rememberme`）・管理画面の処理（`manager/processors/`）・ファイルブラウザの API・Ditto の JSONP のコールバック名は、同梱の画面や URL が送る場所（URL のクエリか、フォームの本文か）からだけ値を読むようにした。外部のコードが本来と違う場所に値を置いて送っていると、値が無いときの動きになる。値ごとの送る場所は PR #2106（自動ログイン）・#2109（処理）・#2110（ファイルブラウザ）・#2111（Ditto）の本文

PR・Issue: #1070

### エレメントのロック

エレメント（スニペット・チャンク・プラグイン・モジュール・テンプレート・テンプレート変数）の「ロック」をやめた。警告: なし。編集画面の「ロック」のチェックと、一覧の「(ロック中)」・モジュール一覧の「ロック中」の列が無くなり、編集の可否はロックでなく権限で決まる。今は、保存の権限（`save_snippet` など。`permissions.md`）がある人は、どのエレメントも編集でき、保存の権限が無い人には、編集画面が読み取り専用で出る。

- アップデートのマイグレーション（`20261207_130000_drop_element_locked_column`）が、6 つのテーブル（`site_snippets`・`site_htmlsnippets`・`site_modules`・`site_plugins`・`site_templates`・`site_tmplvars`）の `locked` 列を、値を問わず消す。上げたサイトでは、ロックしていたエレメントも、保存の権限がある人は編集できる。消す前に、`locked` が 1 だったエレメントの名前を種類ごとに、システムログ（`php evo.php log:search "Elements that were locked"`）へ 1 回だけ残す
- `locked` 列を名指しする独自のスニペット・プラグイン・モジュール（`SELECT locked …` など）は、1.4 では SQL のエラーになる。外す
- 編集画面の JS `element-lock.js`（`EvoElementLock`）は `element-readonly.js`（`EvoElementReadonly.apply(form)`）に変わった。呼ぶコードは、`init()` の `locked` の指定をやめ、読み取り専用にしたいときに `apply()` を呼ぶ。マイグレーションが、上書きで残った `element-lock.js` を消す
- モジュールの依存（リソース）の管理（a=113）は、「ロック済みなら管理者だけ」をやめ、`edit_module` と `save_module` の両方がある人だけが開ける（以前は `edit_module` だけで、ロックされていなければ変えられた）

PR・Issue: #1743

### 権限の作りの変更で、アップデートの前に見直すこと

このあとの 5 つの節（権限の依存・権限の意味の決め直し・権限を渡せる範囲・ロール ID 1 の特別扱い・文書グループの絞り込み）は、ロールの権限の扱いを変える。新規インストールの既定のロール（1・2・3）の値は変わらない。次に当てはまるサイトは、アップデートの前に確かめる。「管理者」は、ロールの「所属グループ」と「ウェブアクセス許可」の両方を持つ利用者。

| 当てはまるサイト | 見直すこと | アップデート後の知らせ |
| --- | --- | --- |
| 自分で作った、または権限を変えたロールがある | 要る権限の無い組み合わせは外れる（例: 文書の編集が無いのに保存・削除、文書の削除が無いのにごみ箱を空にする、エレメントの作成・保存があって編集が無い、ロールの表示が無いのに保存）。続けて使う権限は、要る権限も付けておく | 設定の確認とシステムログ |
| モジュールの実行の権限だけのロール（既定の投稿担当者など）の利用者が、モジュール管理の画面を開いている | 開けなくなる。続けて開くなら、モジュールの作成か編集の権限を付ける | なし |
| 管理者でない人が、ロール・利用者・システム設定を管理している（古いサイトの Publisher など） | 管理者の利用者でログインできることを確かめる。担当者は、自分の権限に収まるロールと利用者だけを扱えるようになる。続けて任せる利用者のロールと同じ権限を担当者のロールに付けるか、管理者が行う | なし |
| グループ管理機能を使い、「ロールの保存」の権限を持つ管理者でないロールがある | そのロールは文書グループに絞られる。全部の文書を扱わせるなら管理者にし、一部でよければユーザーグループに所属させる | 設定の確認とシステムログ（ロールの表示の権限が無いロールは「ロールの保存」が外れるので、権限を外した知らせのほうに出る） |

設定の確認の知らせは、ロールを開ける人にだけ出る。システムログは `php evo.php log:search "Removed role permissions" --level=warning` と `php evo.php log:search "limited by document groups" --level=warning` で確かめる。

### ロールの権限の依存

ロールの権限に依存（「権限 A を持つには権限 B が要る」）を入れ、要る権限の無い権限を、ロールの保存とアップデートで外すようにした。警告: なし。依存の表は ManagerAPI の `PERMISSION_DEPENDENCIES`（`permissions.md` の「権限の依存」）。

- アップデートのマイグレーション（`20261207_140000_normalize_role_permission_dependencies`）が、全ロールを表に合わせる。要る権限が 1 でない権限を 0 にし、外すだけで足さない。配布した既定のロール（新規インストールの 1・2・3 と、古い Editor・Publisher・ウェブマスター・投稿担当者）は表に合うので変わらない（1.0.20J〜1.2.6J の入れ替わった Editor は、表に `empty_trash` の依存を足したあと「ロールの権限の意味の決め直し」で先に直す）。外れるのは、利用者が作った・変えたロールの組み合わせだけ（例: `edit_document` が無いのに `save_document`・`delete_document` が 1 のロール）。ただし 1.0.23J〜1.2.6J のずれた投稿担当者（`default_settings_custom.sql` の値がずれていた版）で、利用者が値を 1 つでも変えた行は、ずれで付いた `delete_snippet`・`new_chunk`・`delete_chunk`・`save_module`・`delete_user` が外れる（ずれた値のままの行は、先に `20261031_093958_fix_shifted_role3_permissions` が直す）
- 外れた権限の分だけ、そのロールの利用者ができることが減る。実際に減るのは次の利用者
  - `edit_document` が 0 で `save_document` が 1 のロール: 保存・新規作成・公開・移動・削除が外れ、文書名のクリックから編集画面を開けるが読むだけになる
  - `delete_document` だけを持つロール（`edit_document` が 0）: 削除・元に戻すができなくなる
  - `new_*`・`save_*` があり `edit_*` が無いエレメントのロール: 新規作成と複製ができなくなる。`file_manager` も持つなら、ファイル管理で `assets/templates`・`assets/snippets`・`assets/plugins`・`assets/modules` を書き換えられなくなる（`save_*` が守る場所を決める。`manager/media/browser/evo/lib/PathGuard.php`）
  - `delete_module` があり `edit_module` が無いロール: モジュール管理（a=106）の右クリックの「削除」ができなくなる
  - `save_role` が 1 で `edit_role` が 0 のロール: `use_udperms` が有効なサイトで、文書グループに絞られるようになる（`bypassesDocumentGroups()`）。公開側でログイン中の非公開ページの見え方も変わる（下の「文書グループの絞り込みを受けない人」）
- 外したロール名と権限は、システムログ（警告。メッセージ「Removed role permissions that lack the permissions they need」）とシステム設定 `role_permission_removals`（JSON）に残る。ダッシュボードの設定の確認が、ロールを開ける人（`edit_role`）に一覧を出す。必要ならロールの編集画面で権限を付け直す（要る権限を先に付ける）。「次からこの警告を表示しない」で消せる
- ロールの保存は、要る権限の無い権限を 0 にして保存し、次の画面のダイアログで外した権限を知らせる。ロールの編集画面は、要る権限が外れていると依存する権限のチェックを外して押せなくする
- 処理の条件（どの処理がどの権限を見るか）は変えていない（このあとの「ロールの権限の意味の決め直し」で、移動の画面とモジュール管理は変えた）

PR・Issue: #1357

### ロールの権限の意味の決め直し（移動・モジュール管理・ごみ箱）

権限の依存のあと、権限の意味が食い違っていた 3 か所を決め直した。警告: ごみ箱の依存で外れたロールだけ、依存のときと同じ警告（システムログと設定の確認）。Editor の直しは情報のログだけ（外した権限ではないので、設定の確認には出ない）。

- 移動の画面（a=51。`move_document.dynamic.php`）が、公開の権限（`publish_document`）を求めなくなった。画面は `move_document`・`save_document`、処理（a=52）は `move_document`・`edit_document`（依存で `save_document` も要る）。公開の権限が無く移動の権限があるロールは、これまでは入口が出ず（a=51 がエラー 3）、今はツリー・文書一覧・文書の情報・編集画面・右クリックから移動できる（できることが増える）。`manager()->can('document.move')` を使うコードの結果も同じに変わる
- モジュール管理（a=106。`modules.static.php`）は、`new_module` か `edit_module` を持つロールだけが開ける（`manager()->canManageElement('module')`）。これまでは `exec_module` だけでも URL で開けた。`exec_module` だけのロール（既定の投稿担当者など）は、a=106 を開くとエラー 3 になる。モジュールの実行はサイドバーのモジュールの区画から（実行の処理 a=112 は変わらない）
- ごみ箱を空にする権限（`empty_trash`）が `delete_document` に依存するようになった。`empty_trash` が 1 で `delete_document` が 0 のロールは、`empty_trash` が外れ、ごみ箱を空にできなくなる。ただし 1.0.20J〜1.2.6J の `install/sql/default_settings.sql` で入れた Editor（id 2。`delete_document` 0・`empty_trash` 1 の入れ替わりで入っていた）は、配布の値と全部同じ行だけ、先にマイグレーション `20261207_135900_fix_shifted_editor_role_permissions` が `delete_document` 1・`empty_trash` 0 に直す（情報のログ「Fixed the shifted permissions of role 2」）ので、外れない。外した権限の警告には出ないが、アップデートのあと、この Editor は文書を削除できるようになり、ごみ箱は空にできなくなる（配布の意図した値）。知らせは情報のログだけ。利用者が値を変えた Editor は直さず、`empty_trash` が外れる
- 辺を足したので、マイグレーション `20261207_150000_normalize_role_permission_dependencies_empty_trash` が全ロールを表に合わせ直す（前の回に記録済みのサイトでは、`20261207_140000` は流れ直さないため）。外したものがあれば、前の回の `role_permission_removals` の一覧に足し、「次からこの警告を表示しない」を押していても警告を出し直す（`_hide_configcheck_role_permission_removals` を消す）

PR・Issue: #1357

### ロールの権限を渡せる範囲

管理者（`access_permissions` と `web_access_permissions` の両方を持つ人）でない人は、自分の持つ権限の範囲でだけ、ロールと管理ユーザーを扱えるようになった。警告: なし。決まりの全体は `permissions.md` の「権限を渡せる範囲」。管理者の操作は変わらない。

- 変わるのは、`save_role`・`save_user`・`new_user`・`delete_user`・`settings` を持ち、管理者でないロールの利用者。新規インストールの既定のロールにこの組み合わせは無い。古いサイトの Publisher（id 3）は `save_user`・`settings` を持つので当たる。例: Publisher は、Publisher・Editor・投稿担当者の利用者を作成・変更・削除できるが、ウェブマスターを付けることと、ウェブマスターの利用者の変更・削除はできない
- ロール: 自分のロールと、自分の持たない権限を含むロールは保存・削除できない（画面は開け、ボタンが出ない）。ほかのロールと新規のロールには、自分の持たない権限を付けられない
- 利用者: 自分の持たない権限を含むロールは付けられず、そのロールの利用者は変更・削除できない（一覧の右クリックの「削除」は押せない）。一覧の「削除」は、自分の行でも押せない
- 自分のロール・ユーザーグループの所属・「許可するリソース」は変えられない（管理者に頼む）。システム設定の「グループ管理機能を使用」（`use_udperms`）は切り替えられない
- アップデートのときの注意: 利用者の管理だけを任せる独自のロールは、文書の権限を持つロール（投稿担当者など）の利用者を作成・変更・削除できなくなる。続けて任せるには、管理者がロールの編集画面で、担当者のロールに、扱う利用者のロールと同じ権限を足す（担当者も同じ操作ができるようになる）。足したくないときは、その利用者の管理は管理者が行う

PR・Issue: #1357

### ロール ID 1 の特別扱い

ロール ID 1（`Administrator`）を番号で特別扱いするのをやめ、管理者のロールかどうかを権限（`access_permissions` と `web_access_permissions` の両方）で決めるようにした。警告: なし。決まりは `permissions.md` の「管理者のロール」。

- ID 1 のロールも、ほかのロールと同じく一覧から編集でき、利用者がいなければ削除できる。「ロールの初期値」にも選べる。ID が 1 のロールがあることを前提にする独自のコードがあるサイトは、このロールを削除しない
- 管理者でない人のユーザーの一覧に、ID 1 のロールの利用者も出る（変更・削除はできない）
- ID 1 のロールから管理者の権限を外しているサイトでは、ほかのロールと同じ扱いになり、自分の権限に収まる人が保存・付与できる
- 設定の確認の「特権ロールでログインしています」は出ない
- 最後の管理者のロールの変更・ブロックと、そのロールから管理者の権限を外す保存は断る

PR・Issue: #2493

### 文書グループの絞り込みを受けない人

文書グループ（画面の「リソースグループ」）の絞り込みを受けないのは、管理者（`access_permissions`「所属グループ」と `web_access_permissions`「ウェブアクセス許可」の両方を持つ人）だけになった。これまでは `save_role` を持つ人も受けなかった。警告: グループ管理機能（`use_udperms`）を使うサイトで、該当するロールがあるときに、システムログと設定の確認。

- 変わるのは、`save_role` を持ち管理者でない独自のロールの利用者だけ。配布した既定のロール（新規インストールの 1・2・3 と、古い Editor・Publisher・ウェブマスター・投稿担当者）は変わらない
- `use_udperms` が有効なサイトの管理画面: ツリー・一覧・検索・編集・保存と、ルートに置けるか（`udperms_allowroot` に従う）が、ほかの管理者でない人と同じになり、所属するユーザーグループが届かない非公開の文書は扱えない
- 公開側（`use_udperms` の有効・無効に関係しない）: 管理画面にログイン中に見えていた非公開（`privateweb=1`）の文書が、ログインしていない人と同じ扱いになる。`allow_mgr2web` が有効なら、管理側の所属で届く文書は見える
- ロールの値は変えない。マイグレーション `20261228_102258_notify_roles_limited_by_document_groups` が、`use_udperms` が 1 のサイトで該当するロールをシステムログ（警告。メッセージ「Roles that are not administrators are now limited by document groups」）とシステム設定 `role_document_groups`（`id`・`name` の JSON）に残し、ダッシュボードの設定の確認がロールを開ける人（`edit_role`）に一覧を出す。「次からこの警告を表示しない」で消せる
- 今までどおりすべての文書を扱わせるロールには、管理者がロールの編集画面で「所属グループ」と「ウェブアクセス許可」の両方を付ける（ユーザーグループの管理などもできる管理者になる）。一部の文書だけでよければ、利用者をその文書グループに届くユーザーグループに所属させる

PR・Issue: #1357

### 要素の properties 列と版

スニペット・プラグイン・モジュールの `properties` 列を、旧形式の文字列（`&名前=ラベル;型;値 …`）から JSON に変えた。警告: なし。要素の定義（ラベル・型・選択肢・既定値）は同梱の要素の `manifest.json` に移り、DB には設定値だけが入る（仕様は `element-manifest.md`）。6 つの要素の表には `manifest_path`（manifest.json のパス）と `version`（登録したときの定義のバージョン）の列が増え、説明文の先頭の `<strong>版</strong>` は `version` の列に移る。

- 列の形は `{"values": {名前: 値}, "definitions": {名前: 定義}}`。`values` は設定値で、キーが無ければ未設定（実行時は既定値）。`definitions` は manifest.json の無い要素だけが持つ。値が空のプロパティは、既定値が無ければ今も実行時に渡らない（移すときに未設定にする）
- `properties` 列を SQL で直接読んで旧形式の文字列として解釈している拡張は、JSON を読む。同じ要素の実行時の値は `evo()->parseProperties($row['properties'])` ではなく、manifest.json の既定値を合わせた `EvoElementProperties::runtimeValues($row)`（行に `manifest_path` を含める）で取る。`evo()->parseProperties()` は、配列ならそのまま、JSON の文字列なら行の中の定義の既定値と設定値を合わせたもの、旧形式の文字列なら今までの読み方で返すので、旧形式を渡す呼び出しは動き続ける（manifest.json の既定値は、行を渡さない `parseProperties()` からは見えない）
- 管理画面でプロパティを書き換える欄（textarea）と、`&名前=ラベル;型;値` を表にする JS（`EvoElementProperties`）は無くなった。表は manifest.json（または DB の `definitions`）の定義から PHP が組み、利用者が変えた項目だけが `values` に入る（既定値と同じ値に戻すと未設定。「既定値と違う行」の横の「既定値に戻す」ボタンで戻せる）。型や選択肢に合わない値は保存せず、編集画面へ戻す。`list-multi` を何も選ばないと、既定値が空でなければ空の配列（空文字を渡す設定）、空か無ければ未設定。`integer` を空にすると未設定。この JS を呼んでいた拡張・プラグインは動かなくなる。`properties` を POST で送る古い連携は、受け取らない（保存の処理は `prop_value[名前]`・`prop_remove[名前]`・`prop_new_name[]`・`prop_new_value[]` だけを読む）。これまで「既定のプロパティ」の欄に `&名前=値` と書いていた定義の無い設定（たとえば、定義を持たない Ditto に足した `&dateFormat=…`）は、「追加のパラメーター」の名前と値の行になる。ラベルは無くなり、`list` などもテキストの欄になる。名前と値の組は、同梱の要素に足したものも同じ。既定値の無い項目（追加のパラメーターを含む）は、空にして保存すると未設定になり、スニペットなどに渡らない（これまでも空の値は渡らなかった。空文字を設定値に残すのは、既定値のある項目だけ）
- スニペット・プラグイン・モジュールの編集画面のタブが変わった。これまでの「プロパティ」（プラグインは「設定」と「プロパティ」）は「設定」に、プロパティの表と manifest.json の知らせは新しい「プロパティ」のタブになった（識別子・バージョン・manifest.json の場所は「設定」のタブ）。タブの名前や並びに頼る ManagerManager の規則・プラグインは確かめる。「プロパティ」のタブは新規作成の画面を含めていつも出る
- アップデートのマイグレーション（`20261207_170000_element_manifest_properties`）が列を足し、版を移し、manifest.json につなぎ、`properties` を移す。同梱の要素の既定値と同じ値は未設定、違う値は設定値として残る。移すときの変更点:
  - `menu` と `list-multi` は、管理画面で選んだ値（4 番目の欄）になる。今は選択肢の全部（`red,blue`）がスニペットに渡っていたので、`menu`・`list-multi` を持つ要素は渡る値が変わる。4 番目の欄の無い `menu` は先頭の選択肢になる。該当する要素とプロパティの名前をシステムログ（`php evo.php log:search "menu or list-multi"`）に警告で残す。同梱の要素には無い
  - 既定値のあるプロパティを空にしていた要素（ManagerManager の `config_chunk`、QM の `hidefields` など）は、既定値に戻さず、空文字を設定値として残す。今は何も渡っていなかったのが、空文字が渡るようになる（`isset()` で見ている拡張は結果が変わる）。外部の雛形から入れた要素を入れ直したときも同じ。マイグレーションで該当した要素とプロパティの名前をシステムログ（`php evo.php log:search "emptied by the site"`）に残す。例外は WebLogin の `logintext`・`logouttext` で、これまでの雛形が既定値なしで宣言していたため、空なら未設定に戻す（これまでどおり `Login`・`Logout` が出る。`20261230_110000_unset_empty_weblogin_texts`）。この 2 つも上の警告には出るが、続くマイグレーションが未設定に戻すので、対応は要らない
  - 直せない版（`1.2b`・`1.5.0.1`）は元の文字列のまま `version` に入る。同梱の eForm・TopicPath は版が変わったので、1.3.1J から上げると一度入れ直される
- 同梱のプラグインの既定値を manifest.json で直すと、キャッシュ（`temp/cache/plugin.siteCache.idx.php`）を消すまで反映されない（`cache-mechanism.md`）

PR・Issue: #2075

### プラグインの編集画面の DocBlock の取り込み

プラグインの編集画面で、コードの欄を離れるたびに、コードの DocBlock から名前・説明・イベント・カテゴリー・プロパティを画面に入れていた機能を無くした。警告: なし。要素の情報は manifest.json で管理する（`element-manifest.md`）。

- DocBlock の付いたコードを貼り付けて登録するときは、名前・イベントなどを画面で入力する。イベントを選ばずに保存すると、今までどおり `OnWebPageInit` だけになる
- 今までのように DocBlock から取り込みたいサイトは、別配布のプラグイン DocBlock Import（`https://github.com/modxcms-jp/evo-docblock-import`）を入れる。取り込むのは、コードの欄の上のボタンを押したときだけ
- 登録済みのプラグインの動き・設定値は変わらない。コードの中の DocBlock も、ただのコメントとして残る
- インストーラーが外部の拡張の `*.install_base.tpl` の DocBlock を読む処理は、今までどおり動く

PR・Issue: #2605

### 要素の引数の既定値

要素に渡る引数の既定値を、manifest.json の `default` とプロパティタブの設定値に一本化する（仕様は `element-manifest.md` の「引数の既定値の置き場所」）。警告: 変更ごとにログで知らせる。

- **読めない manifest.json の要素を実行しない**: `manifest_path` があるのに manifest.json を読めない（ファイルが無い・壊れている・本体のファイルを読めない）要素は、動かさない。これまでは設定値だけで動かし、警告（type 2。`manifest.json を読めません`）を残していた。スニペットは空を返し、プラグインは飛ばし、モジュールは画面の本文の欄にエラーの文を出す。ログにエラー（type 3。タイトル `Element manifest`）を、1 回の要求につき要素ごとに 1 件残す。読めない理由は、要素の編集画面の「プロパティ」タブに出る。修飾子として呼んだスニペットも同じ（下の「修飾子として呼ぶスニペットの設定値」）。直し方は、manifest.json を直すか、直せないなら要素を入れ直すこと（直したらキャッシュを消す。プラグインは消すまで飛ばされ続ける）。確認は `php evo.php log:search "manifest.json" --level=error`
- **同梱のものと同じコードの複製は manifest.json に結びつく**: 1.3.0J 以降の同梱のコードと同じで `manifest_path` が空の行（1.3 で「複製」して作ったものなど）を、アップデートのマイグレーション（`20261209_120000_link_bundled_element_copies`）が、同じ種類の同梱の manifest.json に結びつける。設定値は引き継ぐ。コードを変えた行・自作の要素・1.3.0J より前の同梱のコードの複製は触らない。結びついた要素は、manifest.json の `default` が実行時に渡る。直し方:
  - 自作のスニペットが同梱のファイルを `require` しているとき: ファイルを読まず、同梱のスニペットを `runSnippet()` で呼ぶ。`return evo()->runSnippet('Ditto', $params);`（`$params` は呼び出しの引数。既定値は同梱の manifest.json から渡る）
- **コードを変えた複製・同梱のファイルを直接読む自作のスニペットは止まる（Wayfinder）**: `manifest_path` が無く、プロパティに `sortBy` の既定値も無い行（1.2.6J の複製は宣言が無いので該当する）から `snippet.wayfinder.php` を読むと、既定値が渡らないので、入口の守りが止める（エラー（type 3）をログに残し、空を返す）。直し方は、変えた部分を、同梱の Wayfinder を `runSnippet()` で呼ぶ自作のスニペットやプリセット（下）に移す。複製を使い続けるなら、manifest.json に `default` のある引数をすべて、その複製の「プロパティ」タブに書く
- **Wayfinder の `configs/default.config.php` を読まない**: これまでは、`$hideSubMenus = 1;` のように書いたファイルを、すべての呼び出しの前に読んでいた。読まなくなった。残っていれば、警告（type 2。`Wayfinder configs/default.config.php`）を 1 回の要求に 1 件残す。直し方は、値を Wayfinder の編集画面の「プロパティ」タブの設定値に移し（宣言の無い名前は「追加のパラメーター」）、ファイルを消す。配布していた `default.config.php.blank` は、アップデートが消す（サイトが作った `default.config.php` は消さない）
- **Wayfinder のプリセット（`&config`）は、値の配列を返す PHP にする**: プリセットは、配布の既定値・サイトの既定値より強く、呼び出しの引数より弱い（配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数）。仕様は `element-manifest.md` の「プリセット」
  - 変数に代入するだけの古い形（`$level = 1;`）は、動かない。エラー（type 3）をログに残し、`# 名前 # Wayfinder &config error` の 1 行を出力する。直し方は `return ['level' => 1];` に書き換える（関数の中で読むので、`$modx` や、スニペットの変数は見えない。`evo()` を使う）
  - プリセットがサイトの既定値に勝つ。「プロパティ」タブに `outerTpl` を入れたサイトで `&config=breadcrumb` と書くと、これまでは「プロパティ」タブの値が使われていたが、breadcrumb の `outerTpl` が使われる。サイトの値を使いたいときは、呼び出しに `&outerTpl` を書く
  - 見つからないプリセット（`&config=typo`）は、エラー（type 3）と 1 行の出力になる。これまでは黙って、プリセットなしで出していた。1.3 で消した `&config=bootstrap-navbar` なども同じ
  - 探し方は 2 つだけになった。`configs/名前.config.php` は `&config=名前`、サイトのルートからのパスは `&config=@FILE パス`（`.php` だけ）と書く。ファイル名で書く（`&config=breadcrumb.config.php`）か、`@FILE` を付けずにパスを書く（`&config=assets/my/wf.php`）と、エラーになる
  - `&config=@CHUNK チャンク名` は廃止した。チャンクの PHP は実行せず、警告（type 2）を残してプリセットなしで出す。直し方は、中身を `return [...]` のファイルに移して `&config=@FILE パス` で指定する
  - `&config=default` は、警告（type 2）を残してプリセットなしで出す。`&config` を外す
- **Wayfinder の引数が、いつも渡る**: `level`・`sortBy`・`sortOrder`・`hideSubMenus`・`ignoreHidden` など、manifest.json に `default` のある引数は、呼び出しに書いていなくても、変数と `event()->params` に入る。`isset($hideSubMenus)` で「呼び出しに書いたか」を見る自作のコードは、いつも真になる。呼び出しに書いたかは `array_key_exists('hideSubMenus', event()->callParams)` で見る
- **`breadcrumb.class.inc.php`（`WFBC`）を消した**: `[+home+]`・`[+delim+]` の置き換えを Wayfinder 本体に移した。自作のコードが `configs/breadcrumb.class.inc.php` を読んで `WFBC` を使っていると、ファイルが無いエラーになる（アップデートが消す）。直し方は、`WFBC::fetch()` を使わず、Wayfinder のテンプレートの指定（チャンク名・`@CODE:`・`@FILE`）をそのまま Wayfinder の引数に渡す
- **Wayfinder のテンプレートの `[+delim+]`・`[+home+]` は、`&config` に関係なく置き換わる**: `[+delim+]` は全テンプレートで `&delim`（既定は ` &raquo; `。チャンク名・`@CODE:` なども書ける）に、`outerTpl` の `[+home+]` はトップへのリンクと `&delim`（今のページがトップなら空）に置き換わる。これまで、同じ名前のプレースホルダーや TV で埋めていた呼び出し、空になっていた呼び出しでは、` &raquo; ` やトップへのリンクが出るようになる。警告は出ない。直し方は、テンプレートのプレースホルダーの名前を変えるか、空の `&delim` を書く（`` &delim=`` `` ）。`[+home+]` はトップのページでだけ空になる
- **breadcrumb で `&outerTpl` を書いたとき、トップのページの出力が変わる**: トップのページで `&config=breadcrumb &outerTpl=…` と書くと、これまでは `&outerTpl` を無視して空を出していた。プリセットの値（`'@CODE: '`）が呼び出しの引数に負けるようになり、書いた `outerTpl` で出る（`[+home+]` は空になる）。これまでと同じ出力（空）にしたいときは、トップのページの呼び出しから `&outerTpl` を外す。`&outerTpl` を書かない呼び出しは変わらない
- **コードを変えた複製・同梱のファイルを直接読む自作のスニペットは止まる（Ditto）**: `manifest_path` が無く、プロパティに `format` の既定値も無い行（1.2.6J の複製は宣言が無いので該当する）から `snippet.ditto.php` を読むと、既定値が渡らないので、入口の守りが止める（エラー（type 3）をログに残し、空を返す）。直し方は Wayfinder と同じ（変えた部分を、同梱の Ditto を `runSnippet()` で呼ぶ自作のスニペット・extender・プリセットに移す。`return require …/snippet.ditto.php;` は `return evo()->runSnippet('Ditto', $params);` に直す。複製を使い続けるなら、manifest.json に `default` のある引数をすべて、その複製の「プロパティ」タブに書く）
- **Ditto の `configs/default.config.php` を読まない**: これまでは、`$tpl = 'news';` のように書いたファイルを、すべての呼び出しの前に読んでいた。読まなくなった。残っていれば、警告（type 2。`Ditto configs/default.config.php`）を 1 回の要求に 1 件残す。直し方は、値を Ditto の編集画面の「プロパティ」タブの設定値に移し（宣言の無い名前は「追加のパラメーター」）、ファイルを消す。配布していた `default.config.php.blank` は、アップデートが消す（サイトが作った `default.config.php` は消さない）
- **Ditto のプリセット（`&config`）は、値の配列を返す PHP にする**: 重なり方と仕様は Wayfinder と同じ（`element-manifest.md` の「プリセット」。配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数）
  - 変数に代入するだけの古い形（`$display = 5;`）は、動かない。エラー（type 3）をログに残し、`# 名前 # Ditto &config error` の 1 行を出力する。直し方は `return ['display' => 5];` に書き換える（関数の中で読むので、`$modx` や、スニペットの変数は見えない。`evo()` を使う）。`$extenders[] = 'summary';` は `'extenders' => ['summary']`、`$filters['custom']['名前'] = [...]` は `'filters' => ['custom' => ['名前' => [...]]]`、`$placeholders['名前'] = [...]` は `'placeholders' => ['名前' => [...]]` に書く。並び順を足す `$orderBy['parsed'][] = [...]` は、プリセットでは書けない（`orderBy` は文字列。配列で足したいなら extender に移す）
  - 優先順位が変わる。これまでの config は、スニペットの変数に代入するので、「プロパティ」タブの設定値だけでなく、呼び出しに書いた引数も上書きしていた。これからは、プリセットは「プロパティ」タブの設定値に勝ち、呼び出しに書いた引数には負ける。プリセットの値を、呼び出しの引数で変えられるようになる（呼び出しに同じ引数を書いたサイトは、その値が使われる）
  - 見つからないプリセット（`&config=typo`）は、エラー（type 3）と 1 行の出力になる。これまでは黙って、プリセットなしで出していた
  - `&config=default` は、警告（type 2）を残してプリセットなしで出す。`&config` を外す。`@CHUNK`・`compatibility` は 1.3 の決めのまま（警告を残して続ける）。`&config=@CHUNK チャンク名` の移し先は、中身を `return [...]` の形に書き直したファイルを `&config=@FILE パス` で指定する（Wayfinder と同じ）。プリセットに書いた `ditto_base` は使えない（警告を残して無視する。呼び出しの `&ditto_base` かプロパティタブで指定する）
  - `@FILE サイトのルートからのパス` は今のまま（`.php` だけ）
- **Ditto の古いパラメータ名は、呼び出しに書いたものだけ引き継ぐ**: `&startID`・`&summarize`・`&descendentDepth`・`&emptyText` などの 14 個（一覧は Ditto の README の「廃止予定のパラメータ名」）は、スニペットの呼び出しに書いたものだけ、今の名前に引き継ぐ。「プロパティ」タブの「追加のパラメーター」や、プリセットに書いた古い名前は引き継がず、効かなくなる。警告（type 2。`Ditto の古いパラメータ名は廃止予定です…`）の `ignored` に出る。直し方は、今の名前に書き換える（`startID=5` → `parents=5`）。引き継ぎは呼び出しの引数（`event()->callParams`）で決めるので、`depth` などが `params` にいつもあっても、古い名前の引き継ぎは起きる
- **Ditto の引数が、いつも渡る**: `depth`・`display`・`total`・`paginate`・`showPublishedOnly`・`showInMenuOnly`・`hideFolders`・`hidePrivate`・`seeThruUnpub`・`start`・`globalFilterDelimiter`・`localFilterDelimiter`・`randomize`・`save`・`paginateAlwaysShowLinks`・`format` は、呼び出しに書いていなくても、変数と `event()->params` に入る（manifest.json の `default`）。自作の extender やプリセットの `isset($depth)` は、いつも真になる。呼び出しに書いたかは `array_key_exists('depth', event()->callParams)` で見る。`$display` などの変数の値は、これまでと同じ
- **コードを変えた複製・同梱のファイルを直接読む自作のスニペットは止まる（eForm・TopicPath・WebLogin）**: `manifest_path` が無く、プロパティに守りに使う引数（eForm は `formid`、TopicPath は `theme`、WebLogin は `expireTime`）の既定値も無い行から `eform.inc.php`（`eForm()`）・`topicpath.class.inc.php`・`snippet.weblogin.php` を読むと、既定値が渡らないので、入口の守りが止める（エラー（type 3）をログに残し、空を返す）。1.2.6J の複製のうち、eForm（`sendAsText` だけを宣言）と WebLogin（`expireTime` なし）は止まり、TopicPath は `theme` を古い形式のプロパティで宣言しているので守りを通る。直し方は Wayfinder と同じ（変えた部分を、同梱のスニペットを `runSnippet()` で呼ぶ自作のスニペットに移す。`return include …/snippet.eform.php;` は `return evo()->runSnippet('eForm', $params);` に直す。複製を使い続けるなら、manifest.json に `default` のある引数をすべて、その複製の「プロパティ」タブに書く）。コードが同梱のものと同じ複製は、アップデートが結びつける（止まらない）
- **eForm・TopicPath・WebLogin の引数が、いつも渡る**: manifest.json に `default` のある引数は、呼び出しに書いていなくても、変数と `event()->params` に入る。eForm は `formid`・`ccsender`・`noemail`・`allowhtml`・`debug`・`sendAsText`・`postOverides`・`submitLimit`・`protectSubmit`・`requiredClass`・`invalidClass`、TopicPath は `theme`・`showTopicsAtHome`・`showAtLeastOneTopic`・`jsonld`・`menuItemOnly`・`showUnpublished`・`limit`・`topicGap`・`titleField`・`descField`、WebLogin は `logintext`・`logouttext`・`expireTime`・`emailsubject`。自作の拡張が `isset($debug)` などで「呼び出しに書いたか」を見ていると、いつも真になる。呼び出しに書いたかは `array_key_exists('debug', event()->callParams)` で見る。WebLogin の `logintext`・`logouttext` は、`placeholder` から `default` に変えた（出力は同じ）
- **コードを変えた複製・同梱のファイルを直接読む自作のプラグインは止まる（QuickManager+・ManagerManager）**: `manifest_path` が無く、プロパティに `tbwidth`（QuickManager+）・`config_chunk`（ManagerManager）の既定値も無い行から `qm.inc.php`・`mm.inc.php` を読むと、既定値が渡らないので、入口の守りが止める（エラー（type 3）をログに残し、何もしない。ログは 1 回の要求にプラグインごとに 1 件）。1.2.6J の複製は、これらを古い形式のプロパティ（`&tbwidth=…;text;90%` など）で宣言しているので、その既定値で守りを通り、これまでどおり動き続ける。止まるのは、本体だけを貼ってプロパティの無い行。これまでは、止めずにクラスの既定値（manifest.json と違う値。`tbwidth` は `600`、`loadtb` は `false` など）で黙って動いていた（QuickManager+ の「インストールし直してください」の表示は、`plugin.php` が `version` を渡すので出ない）。直し方は、変えた部分を別のプラグイン（QuickManager+ は `OnWebPagePrerender` で出力を足す、ManagerManager は `mm_rules` の規則）に移し、同梱のプラグインはそのまま使う。複製を使い続けるなら、manifest.json に `default` のある引数（QuickManager+ は `tbwidth` など、ManagerManager は `config_chunk`）をすべて、その複製の「プロパティ」タブに書く。コードが同梱のものと同じ複製は、アップデートが結びつける（止まらない）
- **`Qm` のプロパティの既定値をコードから消した**: `Qm` のクラスのプロパティから、manifest.json の `default` と違っていた既定値（`'false'`・`'600'`・`'qm_edit'` など）を消した。`default` の無い 4 つ（`hidetabs`・`hidesections`・`tplid`・`custombutton`）は、書かなければ空文字になる。manifest.json に結びついた行では、これらの値は使われていなかったので、出力は変わらない
- **TopicPath の `theme` が空のとき警告が出る**: 呼び出しの `&theme=` や、上げたサイトの「プロパティ」に残った空の値のとき、これまでは、空の `theme` を `simple` として黙って使っていた。今は設定にないテーマ名と同じ扱いで、`simple` で表示し、警告（type 2。`TopicPath: 設定にないテーマ名のため simple で表示しました`）を残す。出力は同じ

PR・Issue: #2151

### 存在しない URL の 404 の応答のリンクタグ

`link_tag_url` が `rel`（相対パス）のサイトで、存在しない URL への応答としてエラーページを返す応答（`error_page` への転送で `http_status_code` が `404`）では、本文の `[~ID~]` をルート相対パスで出力する。`news/` が `/news/` になる。相対パスのままだと、`/a/b/c/` のような深い存在しない URL の本文のリンクが `/a/b/c/news/` になり、次の存在しない URL を作り続けるため。

- 変わるサイト: `link_tag_url` が `rel` で、エラーページの本文に `[~ID~]` を置いているサイト。エラーページを直接開いたとき（200）と、実在するページの出力は変わらない
- `/`・`[(site_url)]`・`[(base_url)]` の直後の `[~ID~]` は、これまでどおり相対パス
- `[~ID~]` を使わず、相対パスを直接書いたエラーページのリンクは、この変更の対象外
- エラーページに、JS での文字列の連結（`base + '[~5~]'`）・キャッシュしないプレースホルダーの直後（`[+x+][~5~]`）・PHP で `MODX_SITE_URL` と連結する書き方があると、`rel` のサイトでも 404 の応答では `/` が重複する（`//news/`）。確かめ方は `template-system.md` の「リンクタグ `[~ID~]`」の節
- 警告: なし（出力だけが変わる）

PR・Issue: #2184

### :esc・:escape の { と }

修飾子 `:esc`（別名 `:escape`）は、`[`・`]`・`` ` `` に加えて `{`・`}` も文字参照（`&#123;`・`&#125;`）にする。値の中の `{{チャンク}}` が、あとのページの解析で展開されないようにするため（#2473）。警告: なし

- 変わるサイト: `{`・`}` を含む値に `:esc` を当てているサイト。HTML の本文と属性では、ブラウザが元の文字に戻すので、見た目は変わらない。`<script>`・`<style>` の中に出している値は、文字参照のまま残る。`:esc` のあとに `:limit`・`:len`・`:replace`・`:is` などを続けているときも、結果が変わる
- 直し方（別の修飾子を続けているとき）: `:esc` を最後に書く
- 直し方（`<script>` の中の文字列）: スニペットで `strtr(js_literal($v), ['[' => '\u005B', '{' => '\u007B'])` を返す。スニペットの戻り値はページの解析に戻るので、`js_literal()` だけでは値の中のタグが展開される
- 直し方（配列を JS に渡すとき）: `data-*` 属性に `hsc_for_tpl(js_value($v))` を出し、JS で `JSON.parse()` する

### 組み込みの修飾子の結果

組み込みの修飾子のうち、書いたとおりに動いていなかったものを直した。タグでも `evo()->filter()` でも同じ結果になる。警告: なし（`:math`・`:calc` の式の誤りだけは、システムログに警告を残す）

結果が変わる書き方と、変わるサイト:

| 書き方 | これまで | 1.4 | 変わるサイト・直し方 |
| --- | --- | --- | --- |
| `:isgte`、記号の `:!=`・`:==`・`:!==`・`:<>`・`:!<=`・`:!>=`・`:!<`・`:!>` | `:isgte` は、単独で終えると値がそのまま出て、空の値では比較しなかった。記号は比較されず、値がそのまま出て、続く `:then` が常に出た | 比較の結果（単独なら `1`・`0`） | `:then` だけが出る前提の表示は、成り立たないときに `:else` に変わる。いつも出すなら、比較を外す |
| `` :strip_tags=`b,br` ``（残すタグの 2 番目以降に `br`。`:notags`・`:remove_html` も同じ） | `<br>` を改行に置き換えた | `<br>` が残る（先頭に書いたときと同じ） | 改行にしたいときは、`` :br2nl:strip_tags=`b` `` と書く（`<br>` の直後に改行がある所は、改行が 2 つになる） |
| `:word_count`・`:wordcount`・`:str_word_count` | 値の先頭・末尾に記号があると、その分も数えた | 語の数だけ | 語の数を表示・比較しているサイト |
| `:wrap_text`（管理画面の言語が日本語以外） | 多バイトの文字をバイト数で数え、日本語は指定より短く切れた | 文字数で切る。英文を空白で折るのは同じ | 日本語以外の言語の設定で、多バイトの文字に使っているサイト。短く切れる前提で大きめに書いた数は減らす |
| `:nl2br`（引数なし） | 設定 `mce_element_format` が `html` なら `<br />`、それ以外は `<br>` | `xhtml` なら `<br />`、それ以外（`html`・設定なし）は `<br>` | この設定（1.1 系まで同梱していた旧 TinyMCE 3 のもの）のあるサイトだけ。表示は変わらない。続けて `<br>` を `:replace` などで探しているなら、`` :nl2br=`true` ``（`<br />`）か `` :nl2br=`false` ``（`<br>`）で決める |
| `:then`・`:else`・`:tpl`・`:replace_to`・`:eachtpl`・チャンクの修飾子の、値の差し込み | 差し込んだ値の中の `%s`・`{value}` なども値に置き換えた（`100%sale` が `100100%saleale`） | 1 回だけ差し込む（`100%sale`） | 値に `%s`・`{value}`・`[+output+]` などを入れて、もう一度置き換わるのを使っていたサイト。`:replace` で置き換える |
| `:math`・`:calc` で値が負の数 | `-5` をそのまま差し込んだ（`?**2` は `-5**2` で `-25`、`10-?` は 500） | `(-5)` を差し込む（`?**2` は `25`、`10-?` は `15`） | 累乗（`**`）の式と、演算子を書かずに負の値をつなげた式（`10?`・`?00`。今は式の誤りで空になる）。`-25` が要るなら `0-?**2`、つなげた式は `10+?`・`?*100` と書く |

次は、PHP の版によってページが 500 になっていたのを、止まらないようにしたもの。

- `:math`・`:calc` の正しくない式と 0 での割り算は、空を出してログに残す（`evo()->filter()` では例外。PHP 7.4 の `/ 0` も `DivisionByZeroError` になる）
- `:%` の割る数が 0・数でないときは偽。値が数でないときは 0 とみなす
- `:url_decode` は `:urldecode` と同じ
- `:round`・`:abs`・`:floor`・`:ceil` は、数でない値を、先頭の数として読める部分（無ければ 0）で計算する。`:rotate`・`:evenodd` も同じ
- `:number_format` の、数で始まらない値（「要相談」など）は、値をそのまま出す（PHP 7.4 では空だった）
- `:takeval` の範囲外は空、`:select` の `=` の無い項目は飛ばす、`:is_image` の画像でないファイルは偽、`:strpos` の空の引数は値をそのまま返す
- `addFilter()` に `strrev` のような引数の少ない PHP の関数の名前を渡しても動く

PR・Issue: #2464

### 修飾子として呼ぶスニペットの設定値

DB のスニペットを修飾子として呼んだとき（`[*pagetitle:cut*]`）も、「プロパティ」タブの設定値と manifest.json の既定値が、変数と `event()->params` に入るようにした。これまでは値（`$value`）とオプション（`$opt`）だけで動き、設定値は届いていなかった。

- 変わるサイト: 設定値のあるスニペットを、修飾子としても使っているサイト。たとえば `$length = $length ?? 10;` と書いたスニペットに、設定値の `length=20` があると、修飾子として呼んだときの結果が 10 から 20 に変わる
- 直し方: 修飾子のときだけ別の値を使うなら、オプションで渡す（``[*pagetitle:cut=`10`*]`` を `$opt` で読む）か、別のスニペットに分ける
- manifest.json を読めないスニペットと、`requires` を満たさないスニペットは、修飾子としても動かさず、空を返す。ログにエラー（type 3。タイトル `Element manifest`）が残る
- 修飾子として呼んだ DB のスニペットの中の `event()->params` は、自分の設定値になる（設定値が無ければ空）。外側のスニペットの引数は読めない。終わったら外側の値に戻る
- 修飾子のスニペットの中で、別の修飾子のついたタグを解析したとき、外側の修飾子の結果が捨てられて元の値のまま出ていた。結果が出るようになる
- 普通に呼んだスニペットの `$k`・`$v` に、最後の引数の名前と値が入っていたのをやめた。`k`・`v` という名前の引数は、ほかの引数と同じように渡る
- 警告: なし（動くスニペットの結果が変わることは、ログに出ない）

PR・Issue: #2169

### 入れ子の修飾子

修飾子のついたタグの中で、別の修飾子のついたタグが解析されたとき（修飾子の引数に書いたタグ、修飾子として呼んだスニペットが解析したタグ）、外側の修飾子の元の値と条件が、内側のタグのものに置き換わっていたのを直した（`assets/docs/template-system.md` の「入れ子の修飾子」）。

- 変わるサイト: 条件の修飾子の引数に修飾子つきのタグを書き、`:show`・`:this` で終えているサイト。``[*a:gt=`[*b:trim*]`:show*]`` は、これまで条件が真のとき `[*b*]` の値（`:trim` を当てる前のもの）が出ていたのが、`[*a*]` の値になる。`:then`・`:else` に書いたタグの後ろに `:show` を続けたときも同じ。`:then`・`:else` で終えるタグ（``[*a:gt=`[*b:trim*]`:then=`yes`:else=`no`*]``）は変わらない
- 修飾子として呼んだスニペットの中で、修飾子つきのタグを解析しているサイト（`[*pagetitle:mySnippet:isnotempty:show*]` で、`mySnippet` が `$modx->parseDocumentSource('[*longtitle:ucase*]')` などを呼ぶ）。どれも外側のタグの値と条件で動く。これまでは次のとおり
  - スニペットに続く `:show`・`:this` は、内側のタグの値を返していた
  - スニペットより前に書いた条件（`` :is=`…`:mySnippet:then=`…` ``）は、内側のタグに条件の修飾子が無いと空になり、ページが 500 になっていた。内側のタグに条件の修飾子があると、その条件に置き換わっていた（外側が真でも、内側が偽なら `:else` になる）
  - スニペットより後ろに書いた条件（`` :mySnippet:isnotempty:then=`…` ``）は、内側のタグに条件の修飾子があると、その条件と混ざってページが 500 になっていた。内側のタグに条件の修飾子が無ければ、これまでも正しく動いていた
- 外側のスニペットが、内側のタグを解析したあとで `$modx->filter->vars['value']` に書いた値が、結果になる（これまでは捨てられて空になっていた）。`vars['name']`・`vars['option']` も、内側のタグのあとで読める
- `$modx->filter->setModifiersVariable()` で入れた値（引数の `[+key+]`）は、引数に修飾子つきのタグがあっても、そのタグの引数で読める（これまでは、引数のどこかに修飾子つきのタグがあると、そのタグの引数で読めなかった）
- 入れ子の中で続けて解析されるタグの引数でも、いちばん外側のタグが引数を読み終えるまで読める（これまでは次の 1 つのタグまで）
- 直し方: これまでの出力（内側のタグの値）が要るなら、`:then` に書く（``[*a:gt=`[*b:trim*]`:then=`[*b*]`*]``）
- 入れ子でない修飾子は変わらない
- 警告: なし（出力が変わることは、ログに出ない）

PR・Issue: #2180

### 修飾子の引数のタグの出力にある区切りの記号

修飾子の 2 つ目以降の引数に書いたタグ（スニペットの戻り値・TV の値・チャンク）の出力にバッククォートがあると、区切りの解析が崩れていたのを直した。引数のタグは、1 つ目の引数と同じように、すべての引数を区切ったあとで展開する（`assets/docs/template-system.md` の「入れ子の修飾子」）。

- 変わるサイト: 区切りの無い引数（`` :then={{te}} ``・`` :then=[[bt]] `` のように、バッククォートで囲まない引数）の位置のタグが、区切りの記号ごと返す書き方。これまでは、タグの出力が区切りとして読まれた（チャンク `te` が `` `T`:else=`E` `` のとき、`` :is=`Outer`:then={{te}} `` は `T`、条件が偽なら `E`。スニペットが `` `S` `` を返す `` :then=[[bt]]:else=`E` `` は `S`）。今は区切りの記号を作らず、出力がそのまま値になる（それぞれ `` `T`:else=`E` ``・空・`` `S` ``）。区切りの無い引数の位置のタグが `:` を含む値（`12:30`）を返すと、これまでは `:30` 以降が修飾子として読まれて壊れていたが、今は値のまま使える
- 直し方: 区切りの記号と `:else` などの修飾子は、タグの出力にせず、テンプレートに書く（`` :is=`Outer`:then=`{{t}}`:else=`{{e}}` ``）
- 修飾子の続きを返すタグ（`` [*a:then=`x`{{mods}}*] `` で、チャンクが `` :else=`y` `` を返す）は、これまでどおり動く。その中の引数のタグの出力にあるバッククォートは、展開し切ってから読むので守れない
- 警告: なし（出力が変わることは、ログに出ない）

PR・Issue: #2228

### 言語の名前

言語ファイルの名前と、設定 `manager_language` の値を、古い MODX の名前（`japanese-utf8`・`english`）から言語のコード（`ja`・`en`）にした（#2144）。HTML の `lang` 属性・ブラウザー・TinyMCE と同じ形。コードは `ja`・`en` のほか、地域つきの `pt-BR`・`zh-Hant` のようなハイフン区切りも受け付ける（`evo()->isLanguageCode($code)`）。旧い名前は、この形に合わないので言語として扱われない。警告: なし（Ditto・eForm の `&language` だけは読み替えて警告を残す。下の「効かなくなる書き方と書き換え方」）。

ファイルの場所と名前:

| 旧 | 新 |
| --- | --- |
| `manager/includes/lang/` の `english.inc.php`・`japanese-utf8.inc.php` | 同じフォルダーの `en.php`・`ja.php`（`language_name` のキーを足した。言語の選択肢に出る名前） |
| `manager/includes/lang/country/` の `english_country.inc.php`・`japanese-utf8_country.inc.php` | `manager/includes/lang/en/country.php`・`manager/includes/lang/ja/country.php`（`return [国の番号 => 名前]` の形。#2530） |
| `manager/includes/lang/locale/` の `japanese-utf8.inc.php` | `manager/includes/lang/ja/locale.php`（`return [...]` の形。#2530） |
| `install/langs/` の `english.inc.php`・`japanese-utf8.inc.php` | 同じフォルダーの `en.php`・`ja.php`（`language_name` のキーを足した） |
| DocManager・Ditto・eForm・TinyMCE 7 の `lang/` の `english.inc.php`・`japanese-utf8.inc.php` | 同じフォルダーの `en.php`・`ja.php` |

アップデートで移すもの:

- マイグレーション `20261214_100000_rename_language_setting_values` が、`manager_language` の値を、システム設定（`system_settings`）とユーザーごとの設定（`user_settings`）の両方で移す。`japanese-utf8`・`japanese-euc` は `ja`、`english` は `en`（大文字・小文字は区別しない）。`japanese-euc` は 1.0.x が配布した日本語のファイルで、今は読めずに英語になっていた
- マイグレーション `20261214_110000_remove_old_language_files` が、旧い名前のファイル（上の表の旧）を消す。外から入れた言語ファイル（`german.inc.php` など）は消さない
- 移さないもの: ほかの値（外から入れた `german` など）は書き換えず、システムログに警告を残す。管理画面は英語になるので、言語ファイルを `de.php` のように改名し、`language_name` を足してから、設定で選び直す。文書・チャンク・テンプレートに書いた `` &language=`japanese-utf8` `` と、要素の「プロパティ」に選んだ `language` の値も書き換えない（下の書き換え方）
- アップデートの途中（新しいファイルを置いてから、マイグレーションが値を移し終わるまで）は、設定の値がまだ旧い名前のまま。この間に出る 2 つの画面（公開側の「アップデート中」の表示と、管理画面のアップデート待ちの表示）だけは、旧い名前を `ja`・`en` に読み替えて日本語のまま出す（`manager/includes/update_guard.php` の `evo_update_pending_lexicon()`）。読み替えはこの 2 画面の中だけで、マイグレーションのあとは使われない。ほかの画面（ログイン画面など）は、移し終わるまで英語になる
- `fe_editor_lang`（フロントエンドエディターの言語）は移さずに消した（上の「fe_editor_lang」）

効かなくなる書き方と書き換え方:

- 言語の名前で分岐する: `config('manager_language') === 'japanese-utf8'`・`== 'english'`・`strpos(..., 'japanese')` は、`'ja'`・`'en'` に書き換える。新旧の両方で動かすなら `in_array($lang, ['ja', 'japanese-utf8'], true)`
- 本体の言語ファイルを直接 `include` する: ファイルの名前が変わったので、`evo()->getLexicon($code)` か `lang($key)` で読む
- 拡張の言語ファイルを `manager_language` の値で探す（`lang/` の `japanese-utf8.inc.php`）: `ja.php` のように改名する。探す側は `evo()->languageFile($dir, $code)`（コードの形に合い、`{$dir}{$code}.php` があればそのパス、無ければ空文字）を使うと、コードの形の確認も済む。`evo()->loadLexicon($path)` は `{$path}<コード>.php` を読む
- 国名のファイル `lang/country/<名前>_country.inc.php`: `lang/<コード>/country.php` へ移す。置かなければ、国名は英語になる。中身は `return [国の番号 => 名前]` の形にする（`$_country_lang` に書き込む形は読まない）
- 曜日のファイル `lang/locale/<名前>.inc.php`（日付の書式 `%a`・`%A`）: `lang/<コード>/locale.php` へ移す。置かなければ、曜日は英語になる。中身は `return ['days.short' => '…', 'days.wide' => '…']` の形にする（`$_lc` に書き込む形は読まない）
- Ditto・eForm の呼び出しの `` &language=`japanese-utf8` ``・プロパティの値: `ja`・`en` に書き換える。ここだけは旧い名前を読み替えて動かす（`japanese-utf8`・`japanese-euc` は `ja`、`english` は `en`。大文字・小文字は区別しない。#2278）。`japanese-utf8`・`english` の出力は今までどおり（`japanese-euc` と大文字・小文字の違う値は、1.3 では英語で出力されたが、今は読み替えて ja・en で出力される）。読み替えたときは、システムログに警告（`logDeprecated()`。名前は `Ditto &language=japanese-utf8` の形で、同じ値は 1 回の要求で 1 回）を残す。文言は「Ditto の &language の値 japanese-utf8 は旧い言語の名前で、非推奨です。ja に書き換えてください（今は ja として読み替えています）」。読み替えを外す時期は未定（既定だった書き方で多くのサイトが使っているため。警告で書き換えを促す）。外したあとは、旧い名前はファイルがないので英語で出力される。読み替えの表は `legacy_language_code()`（`manager/includes/helpers.php`。アップデート中の 2 画面の読み替えと同じ表）。読み替えの対象外の値（`german` など）は、ファイルがないので英語で出力され、システムログに警告（`&language に指定した言語のファイルが無いので、英語で出しました`）を残す。`&language` を書かずに管理画面の言語を使うときは、ファイルがなくても警告を残さない
- 旧 TinyMCE 3: 読んでいた `fe_editor_lang` を消したので、エディターの表示と設定の文言が英語になる（上の「fe_editor_lang」）。TinyMCE 7 は `manager_language` の値をそのまま使う（地域つきは `pt-BR` を `pt_BR` にする）

PR・Issue: #2144

### 管理画面の id・class の名前

管理画面の HTML の場当たり的な名前を、意味のある名前に置き換えた（#1916）。古い名前は残さない。外のテーマの CSS・JS、プラグイン・モジュールが古い名前を使っていると、その規則は効かなくなる。警告: なし（HTML の名前なので、ログには出ない）。同梱の 7 テーマと本体の JS は新しい名前に直してあり、見た目は変わらない。例外は 2 つ。DocManager の「閉じる」（`main.tpl`）が主ボタンの色でなくなったことと、RevoStyle のリソース編集画面（a=27）の保存ボタンの hover・active の色が、ほかの保存ボタンと同じになったこと。

| 古い名前 | 新しい名前 | 影響と置き換え |
| --- | --- | --- |
| `#Button2`〜`#Button6`（`#actions` の `li` の id） | なし（id を消した） | ページごとに意味が違う名前で、本体も同梱のテーマも参照していなかった。外のテーマが色などを付けていたら、その規則は効かなくなる。`.actionButtons li` の中の `a` の `data-doc-action`・`onclick` などで見分ける |
| `#Button1`（保存・更新・編集のボタンの `li` の id） | `li.primary`（`<li class="primary">`） | 主ボタンの色は共通の CSS（`common/forms.css`）が `li.primary a` で付ける。外のテーマが `#Button1 a` で色を付けていたら、その色は消える。`.actionButtons li.primary a` に書き換える。モジュールの「閉じる」のボタン（DocManager の `main.tpl`）は主ボタンではなくなった |
| `select#stay`（保存後の動作の選択欄の id。`name="after_save"` は同じ） | `#after_save` | 本体の変更検知（`header.inc.php`）が、この欄を除いている。外の JS・CSS が `#stay` で選んでいたら `#after_save` か `select[name="after_save"]` にする |
| `.searchtext`（一覧・ユーザー管理の検索欄の class） | `.list-search` | 外のテーマが `.searchtext` に高さなどを付けていたら、`.list-search` に書き換える |
| `.settings`（システム設定・要素のプロパティ・プラグインの設定、ユーザー編集・パスワード変更、書き出しの表の class） | `.settings-table`（システム設定・ユーザーごとの設定・要素のプロパティ・プラグインの設定。TinyMCE 7 の設定の表も）、`.user-edit-table`（ユーザー・ウェブユーザーの編集、パスワード変更）、`.export-table`（サイトの書き出し） | 全幅・点線・見出しの幅などは、3 つの class に同じ CSS を当てているので、見た目は同じ。外のテーマが `.settings` で規則を足していたら、対象の表の class に書き換える。プラグインがイベント（`OnInterfaceSettingsRender` など）で `<table class="settings">` を出していると、全幅・行の間の点線・見出しの幅などが当たらなくなるので、`settings-table` に書き換える。`manager_welcome_tpl` などの外のテンプレートで表を作るときも同じ |
| `.inputBox`（欄の幅をそろえる class） | `.field-fixed-width` | ユーザー・ウェブユーザーの編集、パスワード変更、リソース・要素の編集の欄などに付く。外のテーマ・モジュールが `.inputBox` の幅を決めていたら書き換える。ヘルパー `input_text_tag()`・`select_tag()`・`textarea_tag()` の既定の class も `inputBox` から `field-fixed-width` に変わった（`class` を渡せば従来どおりその値）。プラグインが `class="inputBox"` を出していると、幅の規則は当たらなくなる。移動先の `hidden` 欄と、ファイルブラウザのチェックボックスからは、効かない class を外した |
| `.split`（編集画面の区切りの線） | `.form-divider` | 変数 `--split-display` は変えない（見せないテーマは `none`）。外のテーマが `.split` に規則を足していたら書き換える。ManagerManager のウィジェット（`mm_movefieldstotab`）・DocManager が出す区切りも `.form-divider` |
| `.wm_buttons`・`.wm_button`・`a.hometblink`（ダッシュボードのボタン） | `.dashboard-buttons`・`.dashboard-button`・`a.dashboard-link` | 外のテーマの `welcome.tpl`・`welcome.php`（`manager_welcome_tpl` で差し替えたもの）が古い名前を出していると、共通の CSS が当たらなくなる。名前の色の変数 `--dashboard-link-color`・`--dashboard-link-hover-color` は変えない。ボタンは `.dashboard-buttons` の一定幅のグリッドに並ぶ（float や margin での配置は要らない） |

`ta`（本文の textarea の id）は、ManagerManager とリビジョンの保存が使うので、この整理に入れていない。

PR・Issue: #1916

### TinyMCE 7 の「チャンクのカテゴリー」

TinyMCE 7 の設定「チャンクのカテゴリー」を、カテゴリーの名前の文字列（`tinymce7_template_category`）から、カテゴリーの id（`tinymce7_template_category_id`）で持つ形に変えた。警告: なし（移せなかったときだけ、マイグレーションが警告のログを出す）。設定画面はカテゴリーを選ぶ形になり、カテゴリーの名前を変えても（#2293）、エディターの「ひな形の挿入」に出るチャンクは変わらない。アップデートのマイグレーション（`20261219_090000_tinymce7_template_category_to_id`）が、同じ名前のカテゴリーの id を `tinymce7_template_category_id` に保存して、古い行を消す。値が空なら古い行を消すだけ。

- 同じ名前のカテゴリーが無かったときは、古い行を残して警告（件数と名前）をシステムログに残す。TinyMCE 7 は古い行を読まないので、設定画面の「チャンクのカテゴリー」の欄に「前の値「○○」のカテゴリーが見つかりませんでした」と知らせが出るので、カテゴリーを選び直して保存する（保存すると古い行が空になり、知らせも消える。名前で引き続けるフォールバックは無い）。選んでいたカテゴリーを削除したときは、欄に「（見つからないカテゴリー #id）」が選ばれて出る
- `config('tinymce7_template_category')` を読む外のコードは、`tinymce7_template_category_id`（id）に置き換える

PR・Issue: #2294

### config.inc.php の読み込みと extra.config.php

`config.inc.php` を値の 9 行だけにし、`setlocale(LC_TIME, 'ja_JP.UTF-8')`・`extra.config.php` の読み込み・`initialize.inc.php` の読み込みを本体（`initialize.inc.php` と `EvoConfigFile`）へ移した。警告: なし。古い形式の設定ファイルが残っていても同じ結果になり、アップデーターが値だけの形に書き直す（読み込みの順は `architecture.md` の「設定ファイル（config.inc.php）と起動の順」）。

- `extra.config.php` の中では `$this`・`$modx`（`DocumentParser`）が使えない。値の上書きは変数への代入、ほかの処理は `evo()`（か `global $modx;` のあとの `$modx`）で書く。入口（公開側・管理画面・CLI・インストーラー）による違いはなくなった
- `extra.config.php` は、1 リクエストに 1 回だけ読まれる（インストーラーでは最大 3 回だった）。1.0 系の形（`extra.config.php` の行が無い）の設定ファイルが残っていても、置いてあれば読まれる
- 設定ファイルを直接 `include` して DB の値を得ているスクリプトは、API モードで CMS を起動して（`define('MODX_API_MODE', true); include 'index.php';`）`db()` から読む（`migrations.md` の「サイトのコードの書き換えが要る差」）
- 設定ファイルに手で足した行は、アップデーターが書き直すときに消える。`extra.config.php`・`.env` に書く

PR・Issue: #2130

### エレメント管理（a=76）

エレメント管理の画面（`index.php?a=76`。種類ごとのタブを 1 画面に並べたもの）を消し、種類ごとの一覧とカテゴリー一覧に分けた。警告: なし。

| 前 | 今 | 見分ける属性 |
| --- | --- | --- |
| a=76 の「テンプレート」タブ（`#tabTemplates`） | テンプレート一覧 `index.php?a=138` | `[data-element-list="template"]` |
| 「テンプレート変数」タブ（`#tabVariables`） | テンプレート変数一覧 `index.php?a=139` | `[data-element-list="tmplvar"]` |
| 「チャンク」タブ（`#tabChunks`） | チャンク一覧 `index.php?a=140` | `[data-element-list="chunk"]` |
| 「スニペット」タブ（`#tabSnippets`） | スニペット一覧 `index.php?a=141` | `[data-element-list="snippet"]` |
| 「プラグイン」タブ（`#tabPlugins`） | プラグイン一覧 `index.php?a=142` | `[data-element-list="plugin"]` |
| 「エレメント一覧」タブ（`#tabCategory`。全種類をカテゴリー別に並べ、カテゴリーの削除リンクがあった） | カテゴリー一覧 `index.php?a=143`（カテゴリーの名前・種類ごとのエレメントの数・名前の変更・削除。エレメントは種類ごとの一覧に並び、既定ではカテゴリー名の順） | `[data-element-categories]` |

- `index.php?a=76` は、ほかの存在しない `a` と同じ扱い（「まだ実装されていない機能」の画面）になる。転送はしない。ブックマークと、外のプラグイン・モジュールのリンクは、上の表の番号に直す。プラグインが `OnManagerMainFrameHeaderHTMLBlock` などで画面の番号 76 を見ている枝は、動かなくなる
- タブの id（`#elementsPane` と、表の 6 つの `#tab…`）と JS の変数 `tpElements` は無くなった。外のテーマの CSS・プラグインの JS は、表の属性（`<div class="sectionBody" data-element-list="template">` など）で選ぶ。一覧の中身は `DataTable` の表（`[data-table="element-list"]`。ID・名前・カテゴリー・説明の列と、検索・カテゴリーの絞り込み・並べ替え・ページ送り）になり、カテゴリーごとの入れ子の `ul` は無くなった（外側の `data-element-list` は同じ）
- 保存して閉じる・削除・キャンセルのあとは、その種類の一覧へ戻る（前は a=76）。カテゴリーの名前の変更（`index.php?a=502`。POST と CSRF トークンが要る）と削除のあとはカテゴリー一覧（a=143）へ戻る。名前の変更は、空・45 文字を超える・ほかのカテゴリーと同じ名前のとき保存せず、ダイアログで知らせる。キャッシュは消さない（カテゴリー名はキャッシュに入らない）。TinyMCE 7 の「チャンクのカテゴリー」は id で持つので、名前を変えても外れない（下の「TinyMCE 7 の「チャンクのカテゴリー」」）。同梱のエレメントのアップデートで、変えたカテゴリー名が元に戻ることがある（#2295）
- 一覧の「〜を作成」ボタンは、新規作成の権限（`new_template` など）がある人にだけ出る。前は、編集の権限だけの人にも出て、押すと権限のエラーになった
- メニューの項目 `element_management` は無くなり、`template_list`・`tmplvar_list`・`chunk_list`・`snippet_list`・`plugin_list`・`category_list`（カテゴリー一覧。メニューの表示名は「カテゴリー」）の 6 つになった。メニューの項目と並びは本体が決める（設定 `topmenu_element` は廃止した。下の「管理画面のメニューの設定（topmenu_*）」）。独自の並びにしていたサイトも、アップデートのあとは本体の並びで、メニュー「エレメント」に 5 つの一覧とカテゴリー一覧が出る
- ダッシュボードの「エレメント管理」のアイコンは無くなり、`[+iconElements+]` と旧式の `[+ResourcesIcon+]` は、開ける一覧のアイコン（種類ごとの 5 つ。権限で出し分ける。カテゴリー一覧はメニューだけで、アイコンは無い）を並べて出す。プレースホルダの名前とテーマの設定 `iconElements` は変えていないので、`manager_welcome_tpl` で差し替えたテンプレートは書き換えなくてよい（アイコンが 1 つから最大 5 つに増える）。同梱の `welcome.tpl` は、`[+iconElements+]` を独立した行にした
- ダッシュボードの種類ごとのアイコンは、32×32 の画像 `template.svg`・`tmplvar.svg`・`chunk.svg`・`snippet.svg`・`plugin.svg`（`elements.png` は無くなった）。自前の `images/` を持つテーマは、`images/icons/large/` にその名前の画像を置くとテーマの画像が使われ、置かなければ共通の画像（`media/style/common/images/icons/large/`）が使われる（判定は `manager_style_image_file()`。`[+iconElements+]` と `[+ResourcesIcon+]` のどちらも同じ）。`$_style` には、同じ判定で決めたパスが `icons_template_large`・`icons_tmplvar_large`・`icons_chunk_large`・`icons_snippet_large`・`icons_plugin_large` として入る
- 自前の `welcome.php` を持つ外のテーマは、`iconElements()` が `index.php?a=76` を直書きしていると、アイコンの行き先が「まだ実装されていない機能」の画面になる。共通の `welcome.php`（`manager/media/style/common/welcome.php`）と同じく、`EvoElementList::entrances()` を回してアイコンを並べる形に直す（返すのは種類ごとの 5 つ）
- 権限が無くてアイコンが 1 つも出ない行（`<div class="dashboard-buttons">` の中が空）は、出さなくなった
- 英語の言語キー `delete_category` を、確認の文（`Are you sure you want to delete this category name?`）からリンクの名前（`Delete category name`）に変えた（日本語は「カテゴリー名を削除」のまま）。確認の文は `confirm_delete_category`
- 言語キー `element_management`（「エレメント管理」）・`element_categories`（「エレメント一覧」）・`category_msg` は消した。カテゴリー一覧の言語キーは `category_list`（見出し）・`categories`（メニューの表示名）

PR・Issue: #2089

### session.cookie.lifetime

設定 `session.cookie.lifetime` を消した。警告: なし。あわせて `init::cookieExpiration()` と、セッションの値 `modx.mgr.session.cookie.lifetime`・`modx.web.session.cookie.lifetime` も消した。どれも、設定を書き込むか定義があるだけで、値を読む処理がなかった（設定の画面にも出ていなかった）ので、サイトの動きは変わらない。アップデートのマイグレーション（`retire_session_cookie_lifetime_setting`）が、設定の行を消す（値はアップデートのログに残す）。

代わりは、ログイン画面の「ログイン状態を維持する」と、その日数の設定 `remember_login_days`（`remember-login.md`）。

PR・Issue: #1893

### 管理画面のメニューの設定（topmenu_*）

システム設定 `topmenu_site`・`topmenu_element`・`topmenu_security`・`topmenu_user`・`topmenu_tools`・`topmenu_reports`（画面の「管理画面」タブの小見出し「メニュー」）を消した。警告: システムログ（独自の値にしていたサイトだけ。`php evo.php log:search "topmenu" --level=warning`）。上のメニュー（タブと項目の 2 段）も無くし、ヘッダーを 1 段にした（下の「上のメニュー」）。項目は今までどおり、権限で出し分ける。

消したもの: 設定 6 つ（`default.config.php` の既定値・システム設定の小見出し「メニュー」・保存の処理）、言語キー `settings_section_menu`・`topmenu_items_title`・`topmenu_items_message`、`menu.php` の関数 `buildMenu()`。アップデートのマイグレーション（`20261219_100000_retire_topmenu_settings`）が 6 つの行を値を問わず消し、システムログに `Removing retired setting topmenu_…` と元の値（`value`）を残す。これまでの既定値（過去の既定値を含む）のままだったサイトは情報、利用者が変えていた値（空を含む）は警告。行が無くなるので、`config('topmenu_site')` などは null、`[(topmenu_site)]` は空になる。

- 独自の値にしていたサイト: アップデートのあとは本体の並びになる。値から外して隠していた項目（「エクスポート」「ウェブユーザー」など）は、その権限があれば出る。隠したい項目は、ロールの権限で外す
- モジュールの名前をタブの値に書いていたサイト: そのモジュールは、サイドバーのモジュールの区画に出る
- アップデートの前に開いていたシステム設定の画面から保存すると、`topmenu_*` の行が戻ることがある。どのコードも読まないので、メニューには効かない（`core-issues.md` の「システム設定の保存が、送られたキーをすべて保存する」）

PR・Issue: #2287

### ダッシュボードのタブ

標準のダッシュボードのタブ（「ダッシュボード」「あなたの情報」「オンライン」）と大きいアイコンの並びを無くし、カードを並べた 1 画面にした（`dashboard.md`）。警告: なし。

- `manager_welcome_tpl` やテーマの `welcome.tpl` で差し替えた画面は、今までのまま動く。アイコンとタブのプレースホルダも残している
- プラグインが `OnManagerWelcomeHome`・`OnManagerWelcomeRender` で返した HTML は、カードとして出る。`OnManagerWelcomeRender` でタブを足し、`tpPane.addTabPage()` を呼ぶものは、標準の画面に `tpPane` が無いので JS のエラーになる。タブの枠（`.tab-page` と、`tpPane` を呼ぶ `<script>`）を外し、中身だけを返す形に書き換える

### 上のメニュー（タブと項目の 2 段）

管理画面の上のメニューを無くし、ヘッダーを 1 段にした。項目の行き先の画面と権限の条件は変えていない。前の並びに戻す設定は無い。警告: なし。

| 1.3 の項目 | 1.4 の入口 |
| --- | --- |
| ダッシュボード・サイトを表示 | ヘッダーの左（ダッシュボードはサイト名を押す） |
| 検索・ファイル管理 | 左の縦の帯 |
| リソース一覧・公開状態の一覧（「公開スケジュール」） | リソースツリーの上の「…」 |
| リソース・ウェブリンクの追加 | リソースツリーの上のボタン |
| エレメントの管理・カテゴリー | 縦の帯の「エレメント」 |
| モジュール・モジュール管理 | 縦の帯の「モジュール」 |
| サイトをリフレッシュ、ユーザー・ロール・グループの管理、バックアップ・エクスポート・ロックを解除・システム設定、レポート | ヘッダーの「システム」 |
| プロフィール・パスワード変更・ヘルプ・ログアウト | 右上のユーザー名のメニュー |

- 外のテーマ・プラグイン・モジュールが選んでいれば効かなくなるもの
    - HTML の id・class: `#nav`・`#Navcontainer`・`limenu<番号>`・`menu<番号>`・`ul.subnav`・`#topbar`・`#supplementalNav`・`.supplementalNav__*`・`#menuSplitter`・`form[name="menuForm"]`（`#topMenu` は残る）
    - CSS の変数: `--subnav-*`・`--supplemental-nav-*` と、`--topnav-*` のうち `theme-variables.md` の「ヘッダー」に無いもの
    - JS: `top.mainMenu` の `removeLocks()`・`showWin()`・`initMenuState()`、グローバル関数 `NavToggle()`
- `manager_menu_height`（テーマの `config.php` とシステム設定の値）は読まない。高さは `shell.css` が決める
- 言語キー: `user` を消した。`users`・`resources_list` は値を変えた（英語は `Security` → `Users` など）。`system_menu` を足した。画面の名前のキーは、英語の名前に合わせて次のように改名した（コマンドパレットがキーでも探すため。古いキーは残さない）。メニューの表示名を言語ファイルの上書きなどで変えていたサイトや、`$_lang` で読んでいたモジュールは、新しい名前で書き直す

| 前のキー | 1.4 のキー |
| --- | --- |
| `add_resource`・`add_weblink` | `new_resource`・`new_weblink` |
| `new_htmlsnippet`・`new_tmplvars` | `new_chunk`・`new_template_variable` |
| `manage_files` | `file_manager` |
| `refresh_site` | `clear_cache` |
| `user_management_title`・`web_user_management_title` | `manager_users`・`web_users`（後者は前からあるキー） |
| `role_management_title` | `roles` |
| `manager_permissions`・`web_permissions`（値も `User Groups`・`Web User Groups` に変えた） | `user_groups`・`web_user_groups` |
| `bk_manager` | `backup_restore` |
| `export_site` | `export_static_html` |
| `edit_settings`・`settings_title` | `system_settings` |
| `eventlog_viewer` | `system_log`（前からあるキー） |
| `view_logging` | `manager_actions` |
| `view_sysinfo` | `system_info` |
| `site_schedule`・`role_site_schedule`（値も「公開スケジュール」に変えた） | `publishing_schedule` |

1.4 の開発中に足した `menu_site_schedule`・`tmplvar_list` は、`publishing_schedule`・`template_variable_list` にした。権限の名前（`bk_manager` など）は変えていない。

画面の名前「グローバル設定」（英語は `Configuration`・`System configuration`）は「システム設定」（`System Settings`）に変えた。画面の番号（`a=17`）と設定のキーは変わらない。

- 項目を足す入口（イベント）は無い。独自の画面は、モジュールにするとモジュールの区画に出る

PR・Issue: #2287・#2425

### 共通のメニュー（ContextMenu・EvoContextMenu）

共通のメニュー（PHP の `ContextMenu`、JS の `EvoContextMenu`。`manager-components.md`）を、popover で開く形にし、ボタンを押して開くメニューにも使えるようにした。右上のユーザーのメニューがその 1 つ。警告: なし。ツリーの右クリックメニューとファイルブラウザーの右クリックメニューは、下の「ツリーとファイルブラウザーのメニュー」で、この部品に移した。

- 管理画面は popover に対応したブラウザー（Chrome・Edge 114 以降、Firefox 125 以降、Safari 17 以降）が前提。古いブラウザーでは、メニューが隠れずに出たままになり、操作できない（`README.md` の動作要件）
- `ContextMenu::render()` は、メニューの要素を `popover="manual"` で出す（`visibility:hidden` の `style` は無い）。コンストラクターの第 3 引数 `$visible` は無くなった
- 外のモジュール・プラグインが、`render()` の結果を JS で要素の `style`（`style.visibility = 'visible'`・`style.left`・`style.top`）を直接変えて出していると、メニューが出なくなる（1.3 までの本体と同じ書き方）。`EvoContextMenu.open(メニューの要素, {x, y, opener})`（`x`・`y` はビューポート基準の座標。位置・画面の中への収め方・フォーカス・キー操作・外を押したときに閉じる動きを部品が持つ）と `EvoContextMenu.hide(id)` に替える。表の行から開く画面は `EvoContextMenu.bindRows()`（`context-menu.js` の先頭のコメント）。`EvoContextMenu.get(id)` は今までどおり要素を返す。`document` に自分で閉じる処理を足さなくてよい
- `ContextMenu::render()` は、部品の JS（`context-menu.js`）と CSS も一緒に出す（1 ページで 1 回）。管理画面のヘッダー（`header.inc.php`）を通らない、完全な HTML を出すモジュールでも使える。JS は二重に読み込まれても 1 回だけ登録する
- ボタンで開くメニューは `ContextMenu::forButton()`・`addLink()`・`addLabel()`・`buttonAttributes()` で作る。ボタンには `buttonAttributes()` の属性（`data-menu-button`）を付ける。ボタンの下に出す間隔と、ボタンの端からのはみ出しは、テーマが `--context-menu-button-gap`・`--context-menu-button-overhang`（px）で変える（`theme-variables.md`）

PR・Issue: #2287

### ツリーとファイルブラウザーのメニュー

リソースツリーの右クリックメニュー（`manager/frames/tree.php`）と、ファイルブラウザーの右クリックメニュー（`manager/media/browser/evo/`）が持っていた、自前の表示・位置・閉じ方・キー操作を消し、共通のメニュー（`ContextMenu`・`EvoContextMenu`）に移した。項目・権限と状態での出し分け・押したときの動作は変えていない。見た目と閉じ方は、一覧の行メニューと同じになる（メニューの外を押す・Esc・Tab・ウィンドウの大きさの変更で閉じる。ファイルブラウザーは、一覧をスクロールしても閉じる）。警告: なし。

- ツリーのメニュー: 要素は今までどおり `#mx_contextmenu` だが、中が変わった。見出しは `#nameHolder` でなく `.cntxMnuTitle`、項目は `div.menuLink#item<キー>` でなく `div.cntxMnuItem[data-menu-item="<キー>"]`、区切りは `.seperator` でなく `.cntxMnuSeparator`。`visibility` で出し入れせず、popover で開く。外のテーマ・プラグインが、これらの id・class を CSS や JS で選んでいる場合は、新しい名前に書き直す（項目を隠すなら `data-menu-item` を探す）。`hideMenu()`（ツリーの JS）・`dopopup()`・`_rc` は無くなった。メニューを閉じるのは `EvoContextMenu.hide('mx_contextmenu')`
- ファイルブラウザーのメニュー: `.evo-fb-contextmenu`・`.evo-fb-contextmenu-item`・`.evo-fb-contextmenu-danger`（`filebrowser.css`）と、自前のメニューの JS（`createContextMenu()`。`filebrowser.js` の import 元）を消した。メニューは `.contextMenu`・`.cntxMnuItem`（削除などは `.cntxMnuDanger`）。ファイルブラウザーを単独のページ（`BrowserView::standalonePage()`）で出す外のコードは、`context-menu.js` を一緒に読む（本体のページは読み込み済み）
- 色は `--context-menu-*`（`theme-variables.md`）。ファイルブラウザーのメニューの色・角・影も、テーマの値にそろう

PR・Issue: #2306

### リソースツリーの行の HTML と JS の名前

左のリソースツリーの行（`ResourceTreeView`）を、1 つのひな形と `data-*` 属性にし、クリックと右クリックを `#treePane` の 1 か所で受けるようにした。行を押したときの動きは変えていない。右クリックのメニューは、行のどこでも（＋－の上でも）開く。警告: なし。

行を探す・値を読む書き方は、次のように替える。`id="node12"`（行と子を包む要素）・`id="c12"`（子の入れ物）・`.tree-row`・`.treeNode`・`.treeNodeSelected` と、状態の class（`publishedNode` など）は残る。

| 無くなったもの | 代わり |
| --- | --- |
| 属性 `p`（親の ID） | `#node12` の `data-parent` |
| `id="s12"`（＋－の画像） | `#node12 > .tree-row > .tree-toggle` |
| `id="p12"`・`id="f12"`（行のアイコン） | `#node12 > .tree-row > .tree-node-icon` |
| 行の `onclick`・`onmousedown`・`oncontextmenu` の中の値 | `#node12` の `data-id`・`data-title`・`data-preview-url`・`data-published`・`data-deleted`・`data-draft`・`data-has-children`・`data-screen`（押したときに開く画面の番号） |
| `itemToChange`・`selectedObjectName`・`selectedObjectDeleted`・`selectedObjectUrl` などの変数 | 行の `data-*` |
| `openedArray`・`showPopup()`・`menuHandler()`・`treeAction()`・`toggleNode()`・`setSelected()`・`loadMoreNodes()`・`showSorter()` など、ツリーの JS の関数と変数 | なし（内部のもの） |
| `updateTree()`・`restoreTree()`・`expandTree()`・`collapseTree()`・`saveFolderState()`（`tree.` を付けない書き方） | `tree.updateTree()` のように `tree.` を付ける |
| `tree.resizeTree()` | なし（何もしない関数だった） |
| `tree.ca` の値 `docinfo`・`doclist` | `open`（開く画面は行の `data-screen` が決める）。`docinfo`・`doclist` を入れると、行を押しても開かない |

`tree.ca`・`tree.updateTree()`・`tree.restoreTree()`・`tree.saveFolderState()`・`tree.expandTree()`・`tree.collapseTree()`・`tree.reload()` と、選ぶ画面が用意する `setMoveValue()`・`setParent()`・`setLink()` は、今までどおり使える。

`OnManagerNodePrerender`・`OnManagerNodeRender` のプラグインは、使える値が変わった（今の一覧と、行を丸ごと替えるときに要る形は `events-and-plugins.md` の「リソースツリーのイベント」）。

- `icon`・`nodetitleDisplay`・`alt` などを `$modx->event->cm->setParam()` で替えるものは、そのまま動く
- `ca`・`pid`・`fid`・`indent`・`private_status`・`_style_tree_plusnode`・`_style_tree_minusnode` は渡らない
- `pagetitle`・`url` は、引用符つきの JS の文字列ではなく、HTML の属性に入れる値（エスケープ済み）になった
- ひな形（`tpl`）や行を、前の行の HTML を写して丸ごと替えるものは、行は出るが、押しても何も起きない。新しい形に書き直す
- `OnManagerNodeRender` に渡る行は、開いているフォルダーでも閉じた HTML になった

PR・Issue: #2341

### インストーラーの表の定義・雛形・クラスの場所

アップデートが読む表の定義・イベント名・設定ファイルの雛形と、SQL を流すクラス・utf8mb4 への変換のクラス・InnoDB への変換のクラスを、`install/` から `manager/includes/` へ移した。警告: なし。古い場所に新しいファイルを読むだけのファイルや、古いクラス名の別名は置いていない。`install/` を消したサイトでも `php evo.php migrate` で上げられ、`php evo.php system:upgrade` は `install/` の無いサイトに `install/` を置かなくなった。

| 前の場所 | 今の場所 | クラス名 |
| --- | --- | --- |
| `install/sql/create_tables.sql` | `manager/includes/setup/create_tables.sql` | — |
| `install/sql/system_eventnames.sql` | `manager/includes/setup/system_eventnames.sql` | — |
| `install/tpl/config.inc.tpl` | `manager/includes/setup/config.inc.tpl`（`EvoConfigFile::templatePath()`） | — |
| `install/sqlParser.class.php` | `manager/includes/sql_parser.class.inc.php` | `SqlParser` → `EvoSqlParser` |
| `install/convert2utf8mb4.php` | `manager/includes/utf8mb4_converter.class.inc.php` | `convert2utf8mb4` → `EvoUtf8mb4Converter` |
| `install/convert2innodb.php` | `manager/includes/innodb_converter.class.inc.php` | `convert2innodb` → `EvoInnodbConverter` |

- `EvoSqlParser::intoDB()` は SQL のファイルの絶対パスを受け取る（ファイル名だけを渡すと `install/sql/` から読む動きは無い）
- `convert2utf8mb4` の `getPlan()`・`getTargetTables()` と `convert2innodb` の `getTablesToConvert()` は無い。`EvoSetup::utf8mb4Plan()`・`EvoMigrator::coreTables()`・`EvoMigrator::nonInnodbCoreTables()` を使う
- `EvoInnodbConverter::tableProgress()` の `unavailable_reason` は、文言ではなく理由のコード（`privilege`・`disabled`・`stages`）を返す
- 上書きで更新したサイトに古い場所のファイル（上の表の前の場所のうち `install/convert2innodb.php` を除く 5 つ。1.3.x までが配布した）が残っていれば、アップデートのマイグレーション（`20261221_100000_remove_install_setup_files`）が消す。`install/` のほかのファイルには触らない。消せなかったときはアップデートを止めず、システムログに警告を残し、システム設定の確認の「残っているファイル」に出す。`install/tpl/config.inc.tpl` を手で書き換えていたサイトでも消える（書き換えは、これまでも配布物の上書きで消えていた）

PR・Issue: #2352

### 新規インストールの初期データの SQL の場所

新規インストールだけが読む初期データの SQL を、`install/sql/` から `manager/includes/setup/` へ移した。名前と中身は変えていない。警告: なし。古い場所に新しいファイルを読むだけのファイルは置いていない。

| 前の場所 | 今の場所 |
| --- | --- |
| `install/sql/default_settings.sql` | `manager/includes/setup/default_settings.sql` |
| `install/sql/default_settings_custom.sql` | `manager/includes/setup/default_settings_custom.sql` |
| `install/sql/sample_data.sql` | `manager/includes/setup/sample_data.sql` |

- 上書きで更新したサイトに古い場所のファイル（1.0.17J〜1.3.x が配布した）が残っていれば、アップデートのマイグレーション（`20261222_100000_remove_install_sql_files`）が消す。`install/` のほかのファイルには触らない。消せなかったときはアップデートを止めず、システムログに警告を残し、システム設定の確認の「残っているファイル」に出す
- `install/sql/default_settings_custom.sql` に手を入れて新規インストールの初期値を変えていたときは、同じ変更を `manager/includes/setup/default_settings_custom.sql` に入れ直す（古い場所のファイルは、アップデートで消える）

PR・Issue: #485

### SubParser クラス

パーサーのメソッドを責務ごとのトレイトに分け（#2059）、非推奨だった `SubParser` クラスと、トレイト `DocumentParserSubParserTrait`（`manager/includes/traits/` の `document.parser.subparser.trait.php`）を消した。警告: なし。

- `new SubParser()` は使えない。代わりは `evo()` のメソッド（同じ名前で、同じ動き）
- `$modx->loadExtension('SubParser')` と `$modx->sub` は、今までどおり使える
- 上書きで更新したサイトに残る古いファイルは、マイグレーションが消す

### リソースツリーの見た目

左のリソースツリーの行を、名前を囲む箱から、欄の幅いっぱいの帯に替えた（`theme-variables.md` の「ツリー」）。警告: なし。

- テーマの変数 `--tree-node-hover-border-color`・`--tree-node-selected-border-color` を消した。`--tree-node-hover-bg`・`--tree-node-selected-bg`・`--tree-node-radius` は、名前の箱でなく行の帯に効く
- 開閉の＋－の画像のキー（`style('tree_plusnode')`・`tree_minusnode`・`tree_blanknode`）と画像（ツリーの画像の plusnode・minusnode・empty の png）を消した。開閉の印は tree.css が描く山形。既存のサイトに残る画像は、アップデートのマイグレーションが消す（`EvoRetiredFiles` の `tree_sign_images`）。外のテーマ・プラグインで開閉の印が要るときは、`.tree-toggle` を CSS で描く
- 行の `.tree-toggle` は `img` でなく `<span aria-hidden="true">` になった。行の直下と名前の中は `flex` で並ぶ。行の中の画像に付けた余白（`#treeRoot div img` など）や、名前の `.treeNode`・`.treeNodeSelected` に付けた枠・地を当てる規則は消した
- 名前の後ろの番号の `span` に、class `tree-node-id` が付いた

PR・Issue: #2356

### リソースのアイコン

リソースツリー・子リソースの一覧・検索結果のアイコンを SVG で描き直し、限定公開・下書き・公開の予約待ちを、アイコンに重ねる印で表すようにした。画像と印を選ぶ処理は `ResourceIcon`（`manager/includes/controls/resource_icon.class.php`）の 1 か所にまとめた。警告: なし。

- `style()` のキーのうち、鍵付きの `tree_*_secure`、`tree_deletedpage`・`tree_deletedfolder`・`tree_folderopen`・`tree_globe`・`tree_page_blank`・`tree_page_html`・`tree_linkgo`・`tree_draft` を消した。名前を替えたのは次のとおり

| 前 | 今 |
| --- | --- |
| `tree_page_hourglass` | `tree_page_unavailable` |
| `tree_page_info` | `tree_page_unauthorized` |
| `tree_page_jpg`・`tree_page_png`・`tree_page_gif` | `tree_page_image` |
| `tree_linkgo` | `tree_weblink` |
| `tree_page_html` | `tree_page` |
| `tree_draft` | `tree_badge_draft`（重ねる印。ほかに `tree_badge_private`・`tree_badge_scheduled`） |

- `common/images/tree/` の PNG は、同じフォルダーの SVG に替わった。既存のサイトに残る PNG は、アップデートのマイグレーションが消す（`EvoRetiredFiles` の `tree_png_icons`）。自前の `images/tree/` を持つテーマは、`page.svg` のような同じ名前の画像を置くとそれが使われ、無いものは共通の画像になる（Doc Manager の並べ替えの画面だけは、`images/tree/` があればその中の画像だけを使う）
- ツリーの行の `.tree-node-icon` は、`img` でなく、画像と印を包む `span` になった。`draftDisplay` には、予約の採用に失敗した下書きの印だけが入る。印は `badges` に入る（`events-and-plugins.md` の「行の値」）
- 「残り N 件を表示」と空のフォルダーの行の画像は無くなった
- 状態の字の色の既定値を濃くし、非公開は斜体でも表す（`theme-variables.md` の「ツリー」）

PR・Issue: #2335・#2363・#2412

### ツリー以外のアイコン

ツリーの上のボタンの帯・メニュー・ダッシュボード・各画面のボタン・ファイルブラウザーのアイコンを、SVG で描き直した。描き方は、表すもので分ける。操作の小さいアイコン（16×16）は灰色の線で、消す操作だけ赤。ダッシュボードの大きいアイコン（32×32）と、ファイルブラウザーのフォルダー・ファイルは、リソースのアイコンと同じく種類ごとの色の面で、枠線は付けない。警告: なし。

- `common/images/icons/` の PNG・GIF と `32x/` のフォルダー、`common/images/misc/` の日付の欄の画像（`date-icon.png`・`date-icon-focus.png`・`datefocus.gif`・`datenofocus.gif`）は無くなった。既存のサイトに残る画像は、アップデートのマイグレーションが消す（`EvoRetiredFiles` の `manager_icon_images`）。モジュールのアイコンやプラグインのメニューに `media/style/common/images/icons/` の PNG・GIF（information の png など）のパスを書いていると、画像が出なくなる。`info.svg` のような今の画像か、サイト側に置いた画像に替える
- 自前の `images/icons/` を持つテーマは、`edit.svg` や、`large/` の中の `newdoc.svg` のような同じ名前の画像を置くとそれが使われ、無いものは共通の画像になる（判定は `manager_style_image_file()`。キーと画像の名前の対応は `manager/media/style/common/style.defaults.php`）
- 使っていなかった `style()` のキーを消した: `show_tree`・`icons_add`・`icons_cal`・`icons_cancel`・`icons_close`・`icons_date`・`icons_delete_document`・`icons_elements_large`・`icons_email`・`icons_folder`・`icons_home`・`icons_new_weblink`・`icons_resource_overview`・`icons_view_document`
- `icons_tooltip_over` は `icons_tooltip` にまとめた。`icons_loading_doc_tree`・`icons_working` は消し、ヘッダーの「処理中」は CSS の輪（`.evo-loading-spinner`）にした
- 右上のユーザーのボタンのアイコンは、`img` でなく、文字の色で塗る `.top-menu__icon` になった（`icons_user` は一覧などで使う）
- メニューの使える項目と、ボタンの中の画像を薄くする CSS（`opacity`）をやめた
- `manager_welcome_tpl` で差し替えたダッシュボードのテンプレートに `[+style_icons_path+]error.png` があると、設定の確認の警告の画像が出なくなる。`[+configcheck_icon+]` に替える
- ダッシュボードの MODX のロゴと、その画像（`common/images/misc/` の logo の png）を無くした。差し替えたテンプレートがロゴを出しているサイトのために、既存のサイトに残る画像は消さない

PR・Issue: #2357・#2412

### 表 system_cache と purgeDBCache()・uri_parent_dir

ページのキャッシュを表 `page_cache` に置くようにしたので、使わなくなった次のものを消した。

- 表 `system_cache`。アップデートのときに、行が残っていても消す（中身は作り直せるキャッシュだけ）。以前のダンプを復元すると戻るが、使わず、次のアップデートで消える
- 1.4 に上げたサイトを 1.3 以前へ戻すとき、1.3 はこの表が無いと動かない。ファイルと DB を戻したあと、戻したバージョンのアップデーター（`install/`）を流すと、表が作り直される
- `$modx->purgeDBCache()`。呼ぶと空文字を返す。代わり: `evo()->clearCache()`。警告: システムログに「Call undefined method」（type 3）
- `$modx->uri_parent_dir`。読むと空になる。代わり: `request_uri()` から求める。警告: システムログに「Call undefined property」

Issue: #535

### 同梱の要素の本体

同梱のスニペット・プラグイン・モジュールの本体を、DB の列でなく同梱のファイルから実行する。警告: なし。表の列 `body_source`（`file` か `db`）が `file` の行が対象（仕様は `element-manifest.md` の「本体の実行」）。

- `file` の行は、DB の本体の列を書き換えても動きが変わらない。書き換えるときは、編集画面の「カスタマイズする」か `php evo.php element:body` で `db` に切り替える
- `$modx->snippetCache`・`pluginCache` の値は、本体でなくファイルを `include` する 1 行になる。本体を文字列として調べるコードは、ファイルを読む。DB の列は古いことがある
- 同梱の要素の編集画面は、「カスタマイズする」を押すまで本体を書き換えられない
- アップデートは、同梱のプラグインの行を同じ ID のまま更新し、無効な控えを増やさない（前のアップデートで残った控えは消さない）。前の本体を、無効の控えの行から取り出す運用はできなくなる。手直しした本体は、同梱のものに替えても同じ行の列に残り、「カスタマイズする」で戻せる。サイトで同梱のプラグインに足したイベントは、今までと同じく外れる（今までは控えの行に残っていたが、残らない）

Issue: #2553

### 同梱のチャンク・テンプレート・TV と manifest.json のつながり

同梱のチャンク `mm_rules`・テンプレート `bootstrap`・TV `documentTags` は、入れたあとはサイトのもので、アップデートで入れ直さない。1.4 の開発版は、この 3 つの行の `manifest_path` に manifest.json の場所を入れていたが、空にする（マイグレーション `20261231_120000_unlink_site_owned_elements`）。警告: なし。

- 名前・内容・バージョンは変わらない。1.3 系までのサイトに、することは無い
- `mm_rules` の元のファイルは `assets/chunks/mm_rules/`（1.4 の開発版だけが配布）から `assets/plugins/managermanager/install/mm_rules/` に移した。前の場所の配布ファイルはマイグレーションが消す
- `mm_rules` は ManagerManager を新しく入れたときに一緒に入る。両方を削除したサイトでは、アップデートで ManagerManager と一緒に `mm_rules` も入る（ManagerManager を無効にしてあるサイトや、ゴミ箱にあるサイトでは入らない）。要らなければ、アップデートの画面で ManagerManager のチェックを外す。インストールの選択画面で `mm_rules` だけを選ぶことはできない

Issue: #2608

### 同梱の要素の古いファイル

1.2 系までの配布物などにあって 1.3 以降に無い、同梱の要素のファイルを、アップデートのマイグレーション（`20261230_220000_remove_bundled_element_old_files`）が消す（`EvoRetiredFiles` の `bundled_element_old_files`）。ManagerManager の説明書（`docs/`）・旧い `functions/`・`example.mm_rules.inc.php`、QuickManager+ の `close.php`・colorbox の JS と画像、eForm の `docs/`、Wayfinder の説明書など。警告: システムログ（消したことを `Migration` が情報で残す）。

利用者が名前で呼べる設定・拡張（Ditto・Wayfinder の `configs/`、Ditto の `extenders/`、`mm_rules.inc.php`）と、過去の同梱の本体が読むファイル（WebLogin の `crypt.class.inc.php` など）は残す。一覧と理由は `.github/scripts/retired-files-keep.php`。

- 自分のテンプレート・スニペット・`mm_rules.inc.php` で、消したファイル（QuickManager+ の `jquery.colorbox-min.js`、ManagerManager の色の選択の `farbtastic.js` など）のパスを読んでいるサイトは、アップデートの前に取った控えから取り出して、要素のフォルダーの外に置く
- 1.0.14J〜1.0.22J で Forgot Manager Login のメールの文面（`assets/plugins/fmp/` の直下の `sendmail.tpl`）を直していたら、アップデートの前に取っておき、同じフォルダーの `template/` の `sendmail.tpl` へ移す

### 公開側で、管理者に見える非公開の文書

管理画面にログインしたまま公開側を見ている管理者に、Web 側で非公開の文書を見せるのは、開いたページだけにした。文書グループを使っていないサイトには影響しない。

- `getDocumentObject()`・`getDocument()`・`getDocuments()`・`getAllChildren()`・`getField()` と、ほかの文書の値の埋め込み（`[*pagetitle@5*]` など）は、管理者にも訪問者と同じ結果を返す。今までは、管理者にだけ非公開の文書を返していた
- URL を直接開いたページは、今までどおり内容と TV が出る。ただし、親も非公開のときは、`[*x@parent*]`・`[*x@inherit*]` などで親から引き継ぐ値は出ない
- 公開側の QuickManager の TV の編集では、TinyMCE 7 の「ひな形のリソース ID」に書いた非公開のリソースが、ひな形の一覧に出なくなる（管理画面の編集では出る）
- グループに所属する会員の見え方は変わらない
- 非公開の文書を管理者にだけ一覧で見せていたスニペットは、`db()->table('site_content')` で自分で読む

### QuickManager で選んだ画像・ファイルの値

公開側の QuickManager で画像・ファイルの TV を選ぶと、リソースの編集画面と同じ相対パス（先頭が `content/images/` の値）が入る（#2760）。1.3 まではドメインつきの URL が入っていた。警告: なし。すでに入っている値は変わらない。

`<img src="[*image*]">` のように値をそのまま出すテンプレートでは、`base` タグが無いと、下の階層のページで画像が出ないことがある（編集画面で選んだ場合と同じ）。

### システム設定の保存が受けるキー

システム設定の保存は、送られたキーをすべて書くのをやめ、本体の設定と、プラグインが設定画面のイベント（`OnSiteSettingsRender` など）の HTML で出した欄だけを書く（`global-settings.md` の「5. 保存されるキー」）。

- プラグインの HTML に書いた欄は、今までどおり保存される
- プラグインが JS であとから足した欄、`disabled` を付けて出してから JS で有効にした欄、外部のツールが直接送る画面に無いキーは、保存されない。名前がシステムログに残る
- 直し方: 欄をイベントの HTML に書く。画面を使わずに設定を書くツールは、`system_settings` に直接書いてキャッシュを消す
- すでに保存されている行は消さない

### Doc Manager の公開日・公開終了日

Doc Manager の「その他」で公開日時・公開終了日時をまとめて入れると、リソースの編集画面と同じく、公開の状態も変わる（#2759）。1.3 までは日付だけを書き換えていた。警告: なし。

- 未来の公開日を入れると、公開中のページも公開日まで非公開になる。過ぎた公開日なら公開、過ぎた公開終了日なら非公開になる
- 公開の権限（`publish_document`）が無い利用者は、公開日・公開終了日を変えられない

## 1.3 で消した・変えたもの

非推奨の期間を置かずに、1.3 で消した・動きを変えたもの。サイトのスニペット・プラグイン・テンプレート・モジュールが使っていると影響する。「警告」が「なし」のものは、使われても記録を残さない。動きは 1.2 系（1.2.6J）との差で、実装を読んで確かめた。

### 本体の API

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| `$modx->input_get()`・`input_post()`・`input_any()`・`input_cookie()` | 定義が無いので、呼ぶと空文字を返す。警告: システムログに「Call undefined method」（type 3）を 1 要求に 1 件 | `getv()`・`postv()`・`anyv()`・`cookiev()`、型つきの `get_` / `post_` / `any_` ヘルパー（`request-input.md`） | #1111 |
| `loadExtension('MakeTable')`・`$modx->table`（`MakeTable`） | `loadExtension()` が `false` を返し、`$modx->table` は空文字になる（`$modx->table->…()` は PHP のエラー）。警告: `$modx->table` を読んだときのシステムログのみ | 表側は `datagrid`（TV の出力ウィジェット・修飾子）、`db()->getHTMLGrid()`。独自の表は `DataTable`（`data-table.md`） | #1160・#1087 |
| `DataGrid`・`DataSetPager`（`manager/includes/controls/`） | クラスのファイルを消した。直接使うコードは動かない。警告: なし | 同上。表側の出力の変化（行の class・ページ送りの引数名など）は `data-table.md` の「サイト側の表」 | #1216・#1087 |
| 修飾子 `:datagrid` のページ送り | 1.2 は 20 件ずつのページ送りが出た。1.3 は件数の指定がなく、全件を出す（ページ送りなし）。警告: なし | 1.2 と同じように分けるときは `[*tv名:datagrid(20)*]` と件数を書く（1.4 で追加。`data-table.md` の「サイト側の表」）。0 以下・数でない値は全件 | #1087・#2311 |
| `loadExtension('EXPORT_SITE')`（クラス `EXPORT_SITE`、`$modx->export`） | `loadExtension()` が `false` を返す。警告: なし | `EvoSiteExporter`・`EvoSiteExportJob`、`php evo.php export:site` | #910 |
| `top.mainMenu.reloadPane()`・`doRefresh()`（管理画面の JS） | 関数が無い。呼ぶと JS のエラーになる。再読み込みを求める URL の引数も `r=1`・`r=2`・`r=3`・`r=9`・`r=10` から `refresh=tree`・`menu`・`all`・`page` に変わり、`r` は読まない。戻さない（#1824 の決定）。警告: なし | `EvoShell.refresh()`、リダイレクト先の URL に `refresh` を付ける（`manager-shell.md`） | #1296・#1824 |
| ログインの「ユーザー名:roleid=N」（`login.processor.functions.php`） | ユーザー名の後ろに `:roleid=N` を付けると、ロール 1 のユーザーが、そのセッションだけロール N の権限で入る動き。管理画面はリクエストごとにロールを DB から読み直す（`refreshMgrPermissions()`、#46）ので、ログイン直後の次のリクエストから効かなくなっていた。#1821 でコードを消した。警告: なし | ロールを変えて確かめるときは、そのロールのユーザーでログインする | #1821・#46 |
| `$modx->contentTypes` | 宣言は残るが、値が入らなくなる（文書ごとの contentType の控えで、本体のどこからも使っていなかった書き出しをやめた）。読むと空。警告: なし | 文書の contentType を読む（`$modx->documentObject['contentType']` か `getDocument()`） | #1814 |

### DB の API

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| `db()->exec()`・`query()` が無視していた DB エラー | エラー番号 1064（構文）・1054（列が無い）・1060（列の重複）・1061（キーの重複）・1091（DROP の失敗）を、成功（`true`）として返していた。すべての DB エラーで、システムログにエラー（type 3）を残し、500 でその要求を止める（`error_reporting` が 0 のときだけ止めずに `false` を返す）。失敗を許す呼び出しは、第 2 引数 `$watchError` を `false` にして `false` を受け取る。警告: システムログのエラー | 失敗を許す呼び出しは `db()->query($sql, false)` | #602・#585 |
| `db()->update()` の文字列「null」・`escape(null)`・`insert()` の `null` | `update()` は文字列「null」「NULL」を SQL の NULL にしない（PHP の `null` だけ NULL）。`escape(null)` は文字列 `'NULL'` でなく `null` を返す。`insert()` 系は `null` を SQL の NULL にする（空文字や文字列「NULL」でなく）。NOT NULL の列に入れる値は空文字にする。警告: なし | `null` を入れたいときは PHP の `null` を渡す | #554・#540 |

### ファイルの読み込み

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| ファイル系の修飾子（`is_file`・`is_dir`・`file_exists`・`is_readable`・`is_writable`・`is_image`・`imageinfo`（別名 `getimageinfo`）・`filesize`・`file_get_contents`（別名 `readfile`）） | サイトのルートの下のパスだけを見る。`content/` をサイトの外へのシンボリックリンクにした構成では、実体がサイトの外になるので読めない（#1833 で扱う）。サイトの外、管理画面の下、`.` で始まる区切りを含む場所、バックアップ・スナップショットの置き場所は、存在しない扱い（`file_get_contents` は空、値がファイルでなければ値のまま）。1.2.6J では `is_file` 系・`is_image`・`imageinfo` は任意のパスを見ていた。ファイルブラウザが返す URL エンコードした名前も探せる。条件の修飾子（`is_file` 系）に管理画面の下の絶対パスを渡すと、`exit('Can not read core path')` でページを止める（1.2.6J から）。警告: なし | サイトの中に置く | #959・#1833 |
| `@FILE`・`@INCLUDE`・`@DIRECTORY`（`@DIR`）（バインド）、Ditto・Wayfinder・eForm の `@FILE` | `@FILE`・`@INCLUDE` は 1.2.6J で場所の制限が入っている（それより古い版から上げるときの変更）。実パスがサイトのルートの下にあり、管理画面の下・`.` で始まる区切り・バックアップ・スナップショットの置き場所のどれでもないときだけ読む。1.3 では `@DIRECTORY`・`@DIR` も同じ判定を通し、フォルダーが無い・読まない場所のときは空を返す（#1823）。`content/` がサイトの外へのシンボリックリンクの構成では、実体がサイトの外なので読めない（#1833 で扱う）。`@FILE` で `.php` は読まない。警告: なし | サイトの中の `assets/` などに置く | #1823 |

### 管理画面の機能

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| メッセージ機能（`a=10`・`a=65`・`a=66`、上部の「メッセージ」、ロールの権限 `messages`、設定 3 項目） | 画面を消した。`a=10` などはほかの存在しない `a` と同じ扱い。`hasPermission('messages')` は常に偽、`[+MessageInfo+]`・`[+MessageIcon+]`・`[+iconMessage+]` は空、`$_style` の `icons_mail` など・消した言語キーが無くなる。保存済みのメッセージがあれば `user_messages` テーブルは残る（画面からは読めない）。警告: なし | なし | #1131・#1069 |
| 「HTMLからサイトをインポート」（`a=95`）、ロールの権限 `import_static` | 画面と権限を消した。列 `user_roles.import_static` はマイグレーションで消し、移り先をシステムログに残す | 別配布のモジュール Import HTML（`https://github.com/modxcms-jp/evo-import-html`） | #1590 |
| 旧ファイルブラウザ `manager/media/browser/mcpuk/`（配布ファイル） | 更新（マイグレーション）で配布ファイルを消す。この URL を直に開くプラグインや設定は 404 になる。警告: なし | 後継の `manager/media/browser/evo/`（ファイルピッカー） | #1827・#1815 |

### TV・テンプレート

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| TV の選択肢のラベル（ドロップダウン・リスト・チェックボックス・ラジオ。`@SELECT` で作るものを含む） | 編集画面でエスケープして出す。ラベルに書いた HTML はタグが文字として出る。保存する値は変わらない。TV の説明は、対の `<b>`・`<strong>`（属性なし）だけ太字になり、ほかのタグは文字になる。警告: なし | ラベルには文字だけを書く | #1018・#895 |
| 下書きの採用（今すぐ採用・予約の時刻の採用）での TV の値 | 下書きに保存したときの TV の値も文書へ反映する（1.2 系は TV を反映せず、文書の項目だけだった）。1.2 系で保存した予約の下書きも、時刻が来ると、その下書きを保存した時点の TV の値が入る（その後に文書の編集で変えた TV の値は、下書きの値で上書きされる）。警告: なし | 古い予約の下書きの TV の値が今と違うなら、アップデートの前に下書きを開いて保存し直すか、予約を取り消す | #1843・#1844 |

### 同梱のスニペット

| もの | 1.3 での動き | 代わり | PR・Issue |
| --- | --- | --- | --- |
| Ditto の `&debug` | 効かない。警告: システムログに警告（type 2）を 1 呼び出しに 1 件 | 外す | #1582・#1573 |
| Ditto の `&config=@CHUNK …` | チャンクの PHP を実行せず、その指定を飛ばして続ける。警告: 同上 | チャンクの PHP を、引数の値の配列を返す形（`return [...];`。1.4 のプリセット）に書き直してファイルに置き、`&config=@FILE`（サイトのルートからのパス）で指定する | 同上 |
| Ditto の `&extenders=@CHUNK …` | チャンクの PHP を実行せず、その指定を飛ばして続ける。警告: 同上 | チャンクの PHP をファイルに移し、`@FILE`（サイトのルートからのパス）で指定する | 同上 |
| Ditto の `&extenders` にチャンク名だけを書く指定 | チャンクの PHP を実行しない。警告（type 2）に加え、「extender が無い」エラー（type 3）をログに残し、その文を返して一覧は出さない（`@CHUNK` と違い、続けない）。警告: 同上 | 同上 | 同上 |
| Ditto の TV の `tv` 接頭辞（`[+tvimage+]` で TV `image` を出す書き方） | TV として読まない。警告: 同上（対象のフィールドをコンテキストに入れる） | `tv` を付けずに TV の名前を書く | 同上 |
| Ditto 1.x 時代のパラメータ名（`&startID`・`&summarize`・`&limit`・`&tplAltRows` など 14 個）と `&config=compatibility` | 呼び出しに書いた値だけ、今の名前（`&parents`・`&display`・`&queryLimit`・`&tplAlt` など）に引き継ぐ（1.4 から。プロパティタブの追加のパラメーターやプリセットに書いたものは引き継がず、警告の `ignored` に出す。下の「要素の引数の既定値とプリセット」）。`&config=compatibility` は `summary` extender を足す。警告: 同上（廃止予定。消す版は未定） | 今の名前に書き換える。`[+summary+]` は `&extenders=summary` | 同上 |
| eForm の `&mobile`・`&mobiletext`・`&sendAsHtml`・`&reportAbuse`・`&sendirect` | 効かない。警告: フォームの送信のときだけシステムログに警告を 1 件（処理は止めない） | 携帯向けのメールは通常の宛先（`&to`・`&cc`・`&bcc`）に入れる。控えは `&ccsender`、自動返信は `&automessage` | #1568・#1565 |
| eForm の検証ルール・`#FILTER` の `#EVAL` | `#EVAL` の検証ルールは「知らないルール」として入力エラー、`#FILTER #EVAL` は値を変えない。警告: 同上 | `#FUNCTION` | 同上 |
| Wayfinder の `&debug` | 効かない。警告: システムログに警告（type 2）を呼び出しごとに 1 件 | 外す | #1575・#1570 |
| Wayfinder の `&config=bootstrap-navbar`（`configs/bootstrap-navbar.config.php`。Bootstrap 3 向け） | 設定ファイルを消したので、既定のメニューの出力になる。警告: なし | `&outerTpl`・`&rowTpl`・`&parentRowTpl` などに、自分のテンプレート（`@CODE:`・`@FILE:`・チャンク）を指定する。`startId=0`・`level=1` はその設定が決めていた値なので、必要なら呼び出しに書く | #1575・#1570 |
