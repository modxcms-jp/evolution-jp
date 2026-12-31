# ExecPlan: リソースを書き込む API

## Purpose / Big Picture

外部のプログラムが、API トークンでリソースを作成・更新・公開・非公開・削除・復元できるようにする。できることは、トークンを発行したユーザーが管理画面でできることと同じにする。権限も値の確かめも、管理画面と同じコードを通す。

終わると、次のように題名だけを直せる。本文・エイリアス・公開の状態は変わらない。

    curl -X PATCH -H "X-Api-Token: <値>" -d '{"pagetitle":"新しい題名"}' https://example.com/api/v1/manager/documents/12

## Progress

- [x] (2026-12-30) 今のコードを調べて計画を書き直した
- [x] (2026-12-30) 本人が、URL・作成のときの公開・編集中の更新・子のある削除の 4 点を決めた（Decision Log）
- [x] (2026-12-30) W1: 保存されている値を読むルート
- [x] (2026-12-31) W2: 公開・非公開・削除・復元のルート
- [x] (2026-12-31) #2566（変更履歴）が main に入った
- [x] (2026-12-31) W3: 保存の処理を `EvoDocumentSave` に移す（動きは変えない）
- [x] (2026-12-31) W4: 作成・更新のルート

## Surprises & Discoveries

コードを読んで確かめたこと（2026-12-30）。行の番号は変わるので、関数の名前で探す。

- 公開・非公開・ゴミ箱・復元の処理は、すでに `DocAPI` の `publish()`・`unpublish()`・`trash()`・`restore()` にあり、画面の処理は入力の受け取り・権限・戻り先だけを持つ。API もそのまま呼べる。保存（a=5）だけは、手順の全体が `save_resource.processor.php` にある
- **文書グループの計算は `$_POST` を直接読む。** `ManagerAPI::postedChangeableDocumentGroupIds()` が `postv('document_groups')` を読むので、JSON で受ける API からそのまま `updatedDocumentGroupIds()` を呼ぶと「何も選ばなかった」ことになり、変えられるグループがすべて外れる。閲覧制限が消えるので、W3 で必ず引数にする
- **画面の保存は全項目が届く前提で、値を補う。** エイリアスが空で `automatic_alias` が有効なら自動で付け（既定は 2＝フォルダー内の連番）、複数選択の TV が届かなければ空として行を消す。一部の項目だけの更新で素通しにすると、題名を直しただけで URL が変わったり TV が消えたりする
- `published` は `pub_date`・`unpub_date` から決め直される（`DocAPI::setPubStatus()`）。公開日が過去なら公開、未来なら非公開になり、送った `published` と食い違うことがある
- `docid()` は `OnDocFormSave` のあいだグローバルの `$id` を返す（`manager/includes/helpers.php`）。API でも入れないと、プラグインが別の文書を見る
- プラグインの `echo` は `evalPlugin()` が受け止めるので、JSON には混ざらない。混ざるのは、プラグインが `webAlertAndQuit()`・`alert()->dumpError()`・`exit` で止めたとき。今のままだと、200 の HTML が返る
- `DocAPI` の `publish()`・`trash()` などと、キャッシュの書き込みの失敗（`cache_sync.class.php` の `cache_put_contents()`）は、`exit` や HTML で終わる。応答を返さずに終わったことを `api.php` が見分けないと、失敗が 200 になる
- 編集中の印（`active_users`）は、編集画面を開いているあいだ 60 秒ごとに延び、120 秒途絶えると古いとみなされる。a=5 は印を見ない。見るのは、編集画面を開くときと、ツリーでの名前の変更（a=147）
- a=5 は、テンプレートがあるか、`type` が決まった値かを確かめない（画面では選択肢でしか選べないため）
- 本文の PHP・`@EVAL`・スニペットのタグは、a=5 では制限が無い
- (W1) キャッシュの作り直し（`cache_sync.class.php` の `_get_settings()`）は、`config` をサイトの値で上書きする。`system_settings` に `allowed_parents` の行があるサイトでは、そのあと同じ要求の中で「許可するリソース」が外れる。W1 では、予約の反映をユーザーの設定を読む前（`EvoApiToken::authenticate()`）に移した。書き込みは要求の途中でキャッシュを消すので、W2・W4 でも確かめる
- (W1) 認証は、ユーザーの設定 `allow_manager_access` を見ていなかった。管理画面と同じく締め出すようにした
- (W2) `DocAPI` の `publish()`・`unpublish()` はキャッシュを消し、`config` がサイトの値に戻る。`keepingUserSettings()` で前後の値を保つ。W4 も、権限の確かめを書き込みの前に済ませたうえで、応答を作る前に同じ手当てをする
- (W2) システムログの種類 3 は、既定で管理者へメールを送る。公開の API は認証なしで呼べるので、応答を返さずに終わった要求は種類 2 で残す
- (W2) 書き込みのあとのイベントでプラグインが止めると、422・500 を返しても変更は残り、公開側のキャッシュが古いままのことがある。画面の同じ操作も同じ。`api.md` に書いた
- (W3) 移す前後で変わったのは、`OnStripAlias` のあいだの `$GLOBALS['id']`（前は `null`、今は文書の ID）と、プラグインがイベントの中で `$_POST['alias']`・`$_POST['mode']` を書き換えたとき（前は書き換えた値、今は送られた値で決める）だけ。同梱の要素に当てはまるものは無い
- (W3) OPcache の `revalidate_freq` の間は、CLI で作り直した `basicConfig.php` を Web の要求が古いまま読む。比べるスクリプトでは、予約のある場合の次に待つ
- (W4) エイリアスを決めない整形では、`automatic_alias` もその間だけ切る。切らないと、保存しない自動のエイリアスの長さで、題名だけの更新や移動が 422 になる
- (W4) PHP 7.4 の `DateTimeImmutable` は、小数秒が 9 桁以上だと例外を投げる。取り除いてから読む
- (W4) フォームの `Content-Type` で POST すると、`display_startup_errors` が有効なサーバーでは、PHP が本文を読むときの警告が JSON の前に出る。PHP の側からは防げないので、`api.md` で `application/json` を付けるよう案内した
- (#2566) 変更履歴の記録の決まりは `assets/docs/revisions.md` の「記録のしかた」。編集画面を通らずに中身を変えてよいかは `ManagerAPI::canChangeDocumentContent()` で確かめる（W4 で使う）
- (W1) `view_unpublished` が無いユーザーには、無い ID も 403 を返す。404 にすると、ほかの人の未公開の文書（403）と区別できる

### 保存の経路の差

| 確かめ・処理 | 画面の保存（a=5） | `DocAPI::create()`・`update()` | `DocAPI::rename()` |
| --- | --- | --- | --- |
| 権限（ロール・文書グループ・許可するリソース・未公開・親） | する | しない | 呼び出し側（a=147）がする |
| 編集中・下書きの確かめ | しない（画面を開くときにする） | しない | 呼び出し側がする |
| エイリアス（整形・自動・重複）、長さ、日付、循環する親、設定で使うページ | する | しない | 長さ、エイリアス、プラグインが変えた親 |
| `OnBeforeDocFormSave`・`OnDocFormSave` | 出す | 出さない | 出す |
| 公開の権限・公開日の扱い | `publishFieldsForUpdate()` | 見ない。`published` を渡すと、公開日時が毎回今になる | 変えない |
| TV | 既定値と同じなら行を消す。変えられない TV は触らない | 名前で受け、そのまま書く | 変わったものだけ |
| 文書グループと非公開の印 | 親からの引き継ぎと印の計算 | 作成で渡したものだけ。更新では触らない | 触らない |
| 親の `isfolder` | 付け外しの両方 | 作成で付けるだけ | 両方 |
| 本文の `data:` 画像をファイルにする | する | しない | しない |
| `editedby`・`editedon` | 書く | 書く | 書く |
| キャッシュ | 変わった項目で `sitecache` か `pagecache`。消さないときは予約の時刻だけ更新 | 全部消す | 変わった項目で選ぶ |
| 管理操作ログ | `manager/index.php` が書く | 書かない | 呼び出し側が書く |

画面への依存は、`postv()`（値・文書グループ）、差し戻し（`saveFormValues()`・`webAlertAndQuit()`・`alert()->dumpError()`）、保存後の行き先（`goNextAction()`）の 3 つ。

## Decision Log

2026-02-14 の案のうち、`X-EVO-*` の署名・セッションと nonce の認証・回数の制限・`rest/controllers/` の作りは、今の API（#671・#674・#675）と合わないので消した。

- 2026-12-30 / 本人 / URL は公開の読み取り（`/v1/documents`）と分け、`/v1/manager/documents` にする。公開のほうはタグを展開した値、こちらは保存されている値を返し、同じ URL の GET と PATCH で値の形が食い違わない
- 2026-12-30 / 本人 / 作成で `published` を省いたら非公開で作る。画面の初めの値（`publish_default`。既定は公開）に合わせると、書き忘れた記事がその場で公開される
- 2026-12-30 / 本人 / ほかの人が編集画面を開いているときの更新は 409 で断る。通すと、その人があとで保存したときに API の変更が古い値で消える。編集画面を開いたまま帰った人がいると、自動の更新は止まる
- 2026-12-30 / 本人 / 子のあるリソースの削除は 409（`has_children`）で断り、`?with_children=1` を付けたときだけ子孫ごとゴミ箱へ移す。API には、画面のような確認が無い
- 2026-12-31 / 本人 / `save_resource.processor.php` の中の関数（`validated()`・`checkParent()` など）は、W3 で移したあと残さない。保存のイベントから呼んでいるプラグインは Fatal error で気付ける。`deprecations.md` に、イベントの引数（`doc_vars`・`tv_vars`）から値を読むよう書く
- 2026-12-31 / Claude / 作成で `published` を省いたら `false` を送ったのと同じに扱い、`pub_date` が過去なら 422 で断る。「省いたら非公開」の決定を、公開日の決まりで破らないため
- 2026-12-31 / Claude / JSON の中の同じ名前の重なりは確かめない。権限の確かめも保存も同じ `json_decode()` の結果を使うので、食い違わない
- 2026-12-30 / Claude / 保存の手順を `EvoDocumentSave` に移し、画面（a=5）と API の両方が使う。`DocAPI::create()`・`update()` は確かめとイベントを持たず、足すと今の呼び出し側（下書きの採用・外部のコード）の動きが変わる。`$_POST` を作って processor を読み込む案は、`exit` とリダイレクトが応答に混ざるのでやめた
- 2026-12-30 / Claude / W3 は、#2566 の M2 が main に入ったあとに始める。M2 は実装中で、a=5 に足すのは数行。先に移すと、実装済みの差分を移した先へ書き直させることになる。W1・W2 は a=5 に触れないので、待たずに進められる
- 2026-12-30 / Claude / `EvoDocumentContent`（#2573）は保存の入口に使わない。下書きの採用と復元のための、中身の 7 項目だけの部品
- 2026-12-30 / Claude / 変更履歴の `source` は画面と同じ `create`・`edit` にする。誰の操作かは、トークンのユーザーで分かる
- 2026-12-30 / Claude / 更新は PATCH だけ。送った項目だけを変える。全部を置き換える PUT は、送り忘れた項目を消すので作らない
- 2026-12-30 / Claude / 送っていない項目は、保存の決まりで補わず、今の値を残す。送った項目から決まる項目（下の表）だけは、一緒に変わる
- 2026-12-30 / Claude / 知らない項目・読むだけの項目・型の違う値は 400 で断る。黙って無視すると、綴りの間違いに気づけない
- 2026-12-30 / Claude / 公開の権限が無い人が公開の項目を送ったら 403。画面は黙って今の値のままにするが、API では気づけない
- 2026-12-30 / Claude / 送った `published` が、公開日から決まる値と食い違うときは 422。黙って逆の状態にしない
- 2026-12-30 / Claude / PATCH の `published` は編集画面のチェックと同じで、`OnDocPublished` は出ない。公開のボタンと同じ操作は `/publish`・`/unpublish`
- 2026-12-30 / Claude / 文書グループの変更は、初めは作らない。作成では親のグループを引き継ぎ（画面で何も変えずに作るのと同じ）、更新では変えない。あとから項目を足しても、使う側は壊れない
- 2026-12-30 / Claude / ゴミ箱のリソースは、読む・戻すのほかは 409。名前の変更と同じ。a=5 より厳しいが、消したものを気づかずに直し続けるのを防ぐ
- 2026-12-30 / Claude / 下書きのあるリソースの更新は、公開の権限がある人だけができる（編集画面を開く条件・a=147 と同じ）。下書きは変えない。採用すると API の変更が上書きされることがあるので、応答の `has_draft` で知らせる
- 2026-12-30 / Claude / `editedon` を比べる確かめは作らない。送った項目しか書かないので、重なるのは同じ項目を同時に直したときだけで、消えた値は変更履歴に残る。求めが出たら、省ける引数で足せる
- 2026-12-30 / Claude / 二重の作成を防ぐ鍵は作らない。`alias` を指定すれば、やり直しは `duplicate_alias` で止まる（`friendly_urls` が有効で、重複を許さない設定のとき）。`api.md` に書く
- 2026-12-30 / Claude / 本文と TV に書けるものは、画面と同じで制限しない。API だけの制限は、同じ人が画面でできることと食い違う。`api.md` に、トークンはそのユーザーのパスワードと同じに扱うよう書く
- 2026-12-30 / Claude / 書き込みだけの有効・無効の設定は足さない。トークンは権限のあるロールしか発行できず、できることは本人の権限までと決まっている
- 2026-12-30 / Claude / CSRF の確かめは要らない（cookie を見ない）。CORS のヘッダーは付けない（トークンをブラウザーの JavaScript に置かせない）。メンテナンス中は、今と同じく 503
- 2026-12-30 / Claude / `Content-Type` は確かめない。本文を JSON のオブジェクトとして読めなければ 400。大きさの上限はサーバーと PHP に任せる
- 2026-12-30 / Claude / 成功は、画面と同じ番号（5・6・61・62・63）で管理操作ログに残し、文の終わりに「 (API)」を付ける。断った要求は、画面と同じく残さない。例外は今の仕組みでシステムログに残る
- 2026-12-30 / Claude / 規則で断った理由の文（`message`）は、画面と同じ言語ファイルの文を使う。英語の文を別に持つと、同じ理由が 2 か所に分かれる。プログラムは `code` で見分ける
- 2026-12-30 / Claude / ゴミ箱から完全に消す操作は作らない

## Outcomes & Retrospective

- (2026-12-31) 4 段階を PR 4 本で入れた: #2586（W1）、#2593（W2）、#2598（W3）、#2600（W4、`Closes #676`）。API トークンで、リソースの読み取り・作成・更新・公開・非公開・削除・復元ができる。使い方は `assets/docs/api.md`。
- 画面と API は、同じコード（`EvoDocumentSave`・`DocAPI`・`ManagerAPI` の判定）を通る。権限は画面と 553 通り比べ、画面より緩い所は無い。厳しい所は、ゴミ箱の中・ほかの人が編集中・公開の権限が無い人による下書きのある文書の更新。
- W3 の移動は、移す前後の保存を同じスクリプト（`.github/validation/document-save-regression.js`）の 122 件で比べて差 0 件。特殊なプラグインでの違いは Surprises の (W3) に記録した。
- W4 は夜間の検証に回帰テスト（`.github/validation/api-write-regression.js`）を加えた。
- 残る制限: 同じエイリアスの作成を同時に送ると重複することがある（画面も同じ）。`OnDocFormSave` で止めると、422 を返しても書き込みは残る。大きすぎる本文は 500 になる。いずれも `api.md` に書いた。

## Context and Orientation

用語:

- リソース（文書）: サイトの 1 ページ。`site_content` の 1 行
- TV: テンプレートごとに足せる入力欄。値は `site_tmplvar_contentvalues`。行が無ければ既定値を使う
- `a`: 管理画面の操作の番号。`manager/index.php` が振り分ける

先に読む文書: `assets/docs/api.md`・`permissions.md`・`database.md`・`drafts.md`・`events-and-plugins.md`・`cache-mechanism.md`・`testing.md`。

今あるもの:

- `api.php`: 入口。`errorResponder` で、SQL の失敗と PHP の警告を 500 の JSON にする
- `manager/includes/api_router.class.inc.php`・`api_routes.inc.php`: 振り分けとルート。認証の要るルートは `addAuthenticated()`
- `manager/includes/api_token.class.inc.php`: 認証を通ると、`$_SESSION` と `IN_MANAGER_MODE` を管理画面の要求と同じにし、設定を読み直す。`manager()->can()`・`isDocumentInScope()`・`getLoginUserID()` が画面と同じ答えになる
- `manager/includes/api_documents.class.inc.php`: 公開の読み取り。項目の型の変換は `present()`
- `manager/processors/document/save_resource.processor.php`: 保存（a=5）
- `manager/processors/document/rename_document.processor.php` の `renameTarget()`: 権限・未公開・下書き・ゴミ箱・編集中の確かめ
- `manager/includes/extenders/ex_docapi.php`（`evo()->doc`）・`ex_managerapi.php`（`manager()`）

並走する作業:

- #2566（変更履歴）の M2 は、`save_resource.processor.php` の `OnBeforeDocFormSave` の前に `EvoDocumentRevision::before()`、`OnDocFormSave` のあとに `after()` を足す。ほかに `DocAPI` の `rename()`・`purge()` に触る。名前は変わりうる
- 同じく M4 は、`renameTarget()` の権限の条件を `ManagerAPI` のメソッドに出す。W4 も同じ条件を使うので、先に入ったほうのメソッドを使う
- W3 に着手する前に、#2566 の担当へ知らせる

## Plan of Work

### ルート

すべて認証が必要。

| ルート | 操作 | ロールの権限 | そのほかの確かめ |
| --- | --- | --- | --- |
| `GET /v1/manager/documents` | 一覧 | `document.view` | `visibleDocumentsCondition()` で絞る |
| `GET /v1/manager/documents/{id}` | 1 件 | `document.view` | `documentEditorDenial()` |
| `POST /v1/manager/documents` | 作成 | `document.create` | a=5 の新規と同じ |
| `PATCH /v1/manager/documents/{id}` | 更新 | `document.rename`（`edit_document` と `save_document`） | `documentEditorDenial()`・下書き・編集中と、a=5 の更新と同じ確かめ |
| `POST /v1/manager/documents/{id}/publish` | 公開 | `document.publish` | `isDocumentInScope()`・`canPublishDocument()` |
| `POST /v1/manager/documents/{id}/unpublish` | 非公開 | `document.publish` | `isDocumentInScope()`・`unpublishCheck()` |
| `DELETE /v1/manager/documents/{id}` | ゴミ箱へ移す | `document.delete` | `isDocumentInScope()`・`trashCheck()`・`movedDocumentsDenial()` |
| `POST /v1/manager/documents/{id}/restore` | ゴミ箱から戻す | `document.delete` | `isDocumentInScope()`・`restoreCheck()`・`movedDocumentsDenial()` |

確かめの順は、ロールの権限 → 文書の範囲（403）→ 有無（404）→ 状態（409）→ 値（400・422）。範囲を先に見て、扱えない文書があるかどうかを答えない。

一覧の引数は、公開の一覧（`parent`・`depth`・`template`・`sort`・`page`・`per_page`・`fields`）に、`published`（0 か 1）を足したもの。ゴミ箱の文書は含めない。本文と TV は 1 件のときだけ返す。

### 項目

名前と型は公開の読み取りと同じ。値はタグを展開せず、保存されているまま返す。

| 項目 | 型 | 書き込み |
| --- | --- | --- |
| `pagetitle`・`longtitle`・`menutitle`・`description`・`introtext`・`alias`・`link_attributes`・`contentType`・`content` | 文字列 | できる。`null` は 400、空文字は空にする |
| `type` | `document` か `reference` | できる。`reference` では `content` がリンク先 |
| `parent`・`template`・`menuindex` | 0 以上の数 | できる。無いテンプレートは 400 |
| `published`・`isfolder`・`hidemenu`・`searchable`・`cacheable`・`richtext`・`donthit` | 真偽値 | できる |
| `content_dispo` | 0 か 1 | できる |
| `pub_date`・`unpub_date` | ISO 8601（時差つき）か `null` | できる。`null` は指定なし |
| `tvs` | TV の名前と値のオブジェクト | 書いた TV だけを変える |
| `id`・`url`・`publishedon`・`publishedby`・`editedon`・`editedby`・`createdon`・`createdby`・`deleted`・`has_draft` | | 読むだけ |

- `pagetitle` を空にすると、画面と同じく「無題」の題名が入る。`alias` を空にすると、`automatic_alias` の決まりで付く
- `tvs` の値は、`checkbox`・`listbox-multiple` が文字列の配列、ほかは文字列。既定値のままの TV は `null` で返す。`null` か空を書くと既定値に戻る（既定値と同じ値も同じ）。割り当てられていない TV と、変える権限の無い TV は、読むときは出さず、書くと 400
- 作成で省いた項目は、新規作成の画面の初めの値（テンプレート・並び順・`search_default` など）。`published` だけは `false`

更新で、送った項目から一緒に変わるもの:

| 送った項目 | 変わりうる項目 |
| --- | --- |
| `alias` | `contentType`（`.css` など）、`isfolder`（末尾が `/`） |
| `contentType` | `richtext` |
| `type` | `content`・`richtext` |
| `published`・`pub_date`・`unpub_date` | 左の 3 つと `publishedon`・`publishedby` |
| どれでも | `editedon`・`editedby` |

エイリアスの重複は、`alias` か `parent` を送ったときだけ確かめる。前からある重複のために、関係の無い項目を直せなくなるのを防ぐ。

### 要求と応答の例

    POST /api/v1/manager/documents
    {"parent": 5, "pagetitle": "お知らせ", "alias": "news-1", "content": "<p>本文</p>", "tvs": {"thumb": "assets/images/a.jpg"}}

    201
    {"id": 31, "type": "document", "pagetitle": "お知らせ", "alias": "news-1", "parent": 5, "template": 3,
     "published": false, "pub_date": null, "content": "<p>本文</p>", "tvs": {"thumb": "assets/images/a.jpg", "color": null},
     "deleted": false, "has_draft": false, …}

    PATCH /api/v1/manager/documents/31
    {"published": true, "alias": "news-0"}

    409
    {"error": {"code": "duplicate_alias", "message": "…"}}

作成・更新・公開・非公開は、終わったあとの 1 件を返す（プラグインが変えた値も分かる）。すでに公開中の文書の公開と、すでに非公開の文書の非公開は、何も変えずに 200 を返す。削除は `{"id": 12, "trashed": [12, 13]}`、復元は `{"id": 12, "restored": [12, 13]}`。

### エラー

形は今と同じ `{"error": {"code", "message"}}`。

| ステータス | `code` | 状況 |
| --- | --- | --- |
| 400 | `invalid_json` | 本文が JSON のオブジェクトでない（空を含む） |
| 400 | `invalid_parameter` | 引数・項目の名前か型が違う。`message` に項目の名前を入れる |
| 403 | `forbidden` | 権限が無い、範囲の外、その親に置けない |
| 404 | `document_not_found` | 文書が無い |
| 409 | `document_deleted`・`document_not_deleted` | ゴミ箱にある・無い |
| 409 | `document_locked` | ほかの人が編集画面を開いている |
| 409 | `duplicate_alias` | エイリアスが重なる |
| 409 | `protected_page` | サイトのトップなど、設定で使っているページ |
| 409 | `linked_document` | 本文からリンクされているので削除できない |
| 409 | `has_children` | 子があり、`with_children=1` が無い |
| 422 | `too_long`・`invalid_parent`・`publish_date_conflict` | 長さの超過、循環・無い親、`published` と日付の食い違い |
| 422 | `rejected` | プラグインが止めた |
| 500 | `internal_error` | 途中で失敗した。書き込みが済んでいることもあるので、読み直して確かめる |

### 応答を返さずに終わる処理への備え（W2）

- `DocumentParser` に `$alertResponder`（`errorResponder` と同じ形の、初めは空の property）を足す。`webAlertAndQuit()` と `errorHandler::dumpError()` は、入っていれば出力の控えを捨て、理由の文を渡して呼び、終わる。`api.php` は 422 の `rejected` を返す処理を入れる。画面では空なので動きは変わらない
- `api.php` に、応答を送ったかの印と shutdown 関数を足す。送らずに終わったら、出力の控えと `Location` を捨てて 500 を返し、システムログに残す。これで `exit` と Fatal error も JSON になる
- `DocAPI::trashCheck()`・`restoreCheck()` の戻り値に `code`（`not_found`・`already_deleted`・`protected`・`linked`・`not_deleted`）を足す。今の `warning` は変えない

### 保存の処理を移す（W3）

`manager/includes/document_save.class.inc.php` に、状態を持たない `final` の静的クラス `EvoDocumentSave` を作る。`save_resource.processor.php` の確かめ・書き込み・イベント・キャッシュ・変更履歴の記録を、順を変えずに移す。

- `create(array $form, ?array $groupIds = null, bool $clearCache = true): array`
- `update(int $id, array $form, ?array $groupIds = null, bool $clearCache = true): array`（W4 で `?array $sent = null` を足す）

`$form` は編集画面と同じ名前の値（TV は `tv<ID>`）。`$groupIds` は選んだ文書グループで、`null` なら `$_POST` から読む。W4 で足す `$sent` は送られた項目の名前で、`null` なら全項目（画面）。戻り値は `['id' => int, 'values' => 保存した値, 'reason' => [] か ['code' => …, 'message' => …]]`。止めたときは何も書かずに理由を返し、`exit`・リダイレクト・出力をしない。

processor に残すもの: ログインと `mode`・`id` の確かめ、`postv()` から `$form` を作る所、「保存後」の記憶、`code` ごとの今までどおりの知らせ方（`dumpError()` の番号、差し戻し先、`after_save` の引き継ぎ）、ツリーを読み直すかの判定、保存後の行き先。

一緒に直すもの:

- `ManagerAPI` の `newDocumentGroupIds()`・`updatedDocumentGroupIds()`・`setNewDocumentGroups()` に、選んだグループの ID を渡す引数を足す。省けば今までどおり `$_POST` から読む（ddAutoFolders も使うため）
- `convertDataUriToFiles()`・`finishDataUriFiles()`・`dataUriSaveStore()` を `mutate_content/functions.php` から `manager/includes/datauri_save.inc.php` に移し、元のファイルから読み込む
- 新規の初めの値（`default_value()`・`getDefaultTemplate()`・`getMenuIndexAtNew()` の中身）を、親の ID を引数で受ける `DocAPI::newDocumentDefaults(int $parent, string $type): array` に移し、画面の関数はそれを呼ぶ

### API の作成・更新（W4）

`EvoDocumentSave` の `code` のうち、エラーの表に無いものは次のとおりに返す: `access_denied`・`parent_denied`・`document_groups` は 403 `forbidden`、`current_not_found` は 404 `document_not_found`、`invalid_date` は 400 `invalid_parameter`、`save_failed` は 500 `internal_error`（SQL の文を応答に出さない）。変更履歴を残せなかった知らせ（`manager()->notice()`）は、API では表示されない（システムログには残る）。

`EvoApiManagerDocuments`（`manager/includes/api_manager_documents.class.inc.php`）が、JSON を確かめて `$form` を作り、`EvoDocumentSave` を呼ぶ。

- 更新の `$form` は、今の行と、変えられるすべての TV の今の値に、送った項目を重ねたもの。プラグインには、編集画面の保存と同じく全項目が渡る
- `EvoDocumentSave::update()` は、`$sent` があるとき、整形のあとで「送った項目と、上の表で一緒に変わる項目」以外を今の行の値に戻してから、`OnBeforeDocFormSave` を出す。`alias` も `parent` も送っていなければ、整形には空のエイリアスを渡し（重複を確かめない）、今の値に戻す。対応の表はクラスの定数に置く
- `$groupIds` は、作成では親に付いているグループ、更新では今付いているグループ
- 呼ぶ前に `$GLOBALS['id']` に文書の ID（作成では 0。画面と同じ）を入れる
- キャッシュはいつも消す（画面の初めの値と同じ）
- 本文は `file_get_contents('php://input')` で読む

## Concrete Steps

1 段階を 1 つの PR にし、前の段階が main に入ってから次を切る。`Closes #676` は W4 だけに書く。検証環境は `adaptive-validation-runner` スキルの `references/environment.md` で立てる。どの段階も、コミットの前に PHPUnit を PHP 7.4 と 8.6 で、`php .github/scripts/doc-ref-lint.php` を PHP 7.4 で流し、`/doc-audit` を行う。

### W1: 読むルート（`feat/676-manager-read`）

1. `manager/includes/api_manager_documents.class.inc.php` を作り、`index()`・`show()` を書く。引数は `EvoApiDocuments::listParams()`、子孫の ID は `descendantIds()`（公開のメソッドにする）、型の変換は `present()` に項目を足して使う。TV は `DocAPI::templateTmplvars()` と `site_tmplvar_contentvalues` から作る。文書グループなどの条件は SQL の文字列なので、一覧は `db()->run()` で読む
2. `api_routes.inc.php` に `addAuthenticated()` で 2 つを足す
3. `tests/Unit/ApiDocumentsTest.php` に、足した項目の型の変換を足す。公開の応答の項目が増えていないことも確かめる
4. `smoke.js` の API の節に、未公開の文書がタグを展開せずに読めること・トークンなしで 401 を足す
5. `api.md`・`method-index.md`・`permissions.md` を直す

期待: `curl -H "X-Api-Token: …" …/api/v1/manager/documents/<未公開の ID>` が 200 で、本文の `[*pagetitle*]` がそのまま返る。公開の `/v1/documents` の応答は、変える前と同じ。

コミット: `feat(api): 管理画面のユーザーとしてリソースを読むルートを足す`

### W2: 状態を変えるルート（`feat/676-document-state`）

1. `$alertResponder` と、`api.php` の shutdown の備えを足す
2. `trashCheck()`・`restoreCheck()` に `code` を足す
3. 公開・非公開・削除・復元のルートを足す。削除と復元のあとは、画面と同じく `evo()->clearCache()` を呼ぶ（公開・非公開は `DocAPI` が消す）
4. 管理操作ログを `logHandler::initAndWriteLog()` に番号・ID・題名を渡して書く
5. `smoke.js` に、公開 → 非公開 → 削除 → 復元の 1 巡と、`webAlertAndQuit()`・`exit` を呼ぶプラグインのときの応答を足す
6. `api.md`・`events-and-plugins.md` を直す

応答の作り方（W1 のレビューから。W4 も同じ）:

- 書き込みのあとの応答に `show()` をそのまま使わない。`documentEditorDenial()` をもう一度通るので、`view_unpublished` が無い人が非公開にした直後などに、成功したのに 403 を返しうる。`show()` の「行を応答にする」部分を分けて使う
- 権限と範囲の確かめは、キャッシュを消す前に済ませる
- `makeUrl()` と別名の一覧は、要求の中で控えを持つ。`alias`・`parent` を変える前に URL を作ると、応答の `url` が古くなる（W4）

期待: `OnBeforeDocFormDelete` で `webAlertAndQuit('だめ')` を呼ぶプラグインを入れて DELETE すると、422 の JSON が返り、文書はゴミ箱へ移らない。画面の同じ操作は、今までどおり警告を出す。

コミット: `feat(api): リソースの公開・非公開・削除・復元のルートを足す`

### W3: 保存の処理を移す（`refactor/676-document-save`）

着手の条件: #2566 の M2 が main にある。担当に知らせた。

1. **先に** `.github/validation/document-save-regression.js` を作る。管理画面にログインして a=5 を送り、`site_content` の行・TV・文書グループ・動いたイベントと渡った値・消えたキャッシュの種類・管理操作ログ・変更履歴・応答（転送先か警告の文）を JSON に書き出す。日時と ID は記号に置き換える。イベントの値は、検証用のプラグインがファイルに書く
2. main で流し、結果を控える
3. 「保存の処理を移す」のとおりに移す
4. 同じスクリプトを流し、控えと差が無いことを確かめる
5. `smoke.js`・`smoke-drafts.js`・`smoke-revisions.js`（#2566）を流す
6. `architecture.md`・`permissions.md`・`datauri-conversion.md`・`method-index.md` の `save_resource.processor.php` の説明を直す

期待: 手順 4 の差が 0 件。`git grep -n "postv\|webAlertAndQuit\|exit" manager/includes/document_save.class.inc.php` が 0 件。

コミット: `refactor(document): リソースの保存の処理を EvoDocumentSave に分ける`

### W4: 作成・更新（`feat/676-write-api`）

1. 中身を変えてよいかの確かめは、`ManagerAPI::canChangeDocumentContent()`（#2566）を使う
2. `EvoDocumentSave::update()` に `$sent` の引数を足し、扱いと、一緒に変わる項目の表を書く。整形に空のエイリアスを渡しても、`$aliasOmitted` は送られた値で決める。足したあと `document-save-regression.js` を流し、画面の保存に差が無いことを確かめる
3. `EvoApiManagerDocuments` に、入力の確かめ（DB に触れない静的メソッド）と `create()`・`update()` を書き、ルートを足す
4. `tests/Unit/ApiManagerDocumentsTest.php` で、知らない項目・読むだけの項目・型・`null`・日付（時差つき）・`tvs` の形を確かめる
5. `.github/validation/api-write-regression.js` を作り、下の表を流す。`smoke.js` から呼び、夜間の実行に載せる
6. `post_max_size` を超える本文を送ったときの応答を確かめ、`api.md` に書く。空の更新として成功しないこと
7. `api.md`・`permissions.md`・`events-and-plugins.md`・`drafts.md` を直す

期待: Purpose の例で題名だけが変わり、`editedon`・`editedby` のほかの列と TV・文書グループが前と同じ。

コミット: `feat(api): リソースを作成・更新するルートを足す`

## Validation and Acceptance

### 画面と API の一致（W2・W4）

同じ内容の文書を 2 つ用意し、片方を画面、もう片方を API で操作して、行・TV・文書グループ・`privatemgr`・`privateweb`・親の `isfolder`・イベントの順と値・キャッシュ・変更履歴・管理操作ログ（「 (API)」を除く）を比べる。

| 操作 | 期待 |
| --- | --- |
| 作成（最上位・フォルダーの下・文書グループのある親の下） | 同じ。API は `published` を画面の値に合わせて送る |
| 作成（ウェブリンク、`.css` のエイリアス、`data:` の画像、`[*content*]` を含む本文） | 同じ |
| 更新（題名・本文・エイリアス・親・テンプレート・TV をそれぞれ） | 同じ |
| 更新（公開日が未来・過去、公開終了日が過去） | 同じ |
| 公開・非公開（予約つきを含む） | 同じ |
| 子孫のある文書の削除・復元、親がゴミ箱の文書の復元 | 同じ |
| `OnBeforeDocFormSave` で題名・親・TV を変えるプラグイン（ddAutoFolders を含む） | 同じ |

### 送っていない項目が変わらないこと（W4）

`{"pagetitle": "x"}` だけの更新で、次の文書のほかの列・TV・文書グループが変わらない。

- エイリアスが空（`automatic_alias` が 1・2 のそれぞれ）
- エイリアスがほかの文書と重なっている
- 複数選択の TV に値がある、既定値のままの TV がある、変えられない TV に値がある
- 予約中・公開中・非公開、`auto_pub_date` が有効
- 文書グループが付いている（`use_udperms` が有効・無効のそれぞれ）

### 権限（W1・W2・W4）

ユーザーごとに 8 つのルートを流し、画面の同じ操作の許可と拒否に一致すること。断ったときは DB が変わらないこと。

| ユーザー・文書 | 期待 |
| --- | --- |
| 管理者 | すべて通る |
| `save_document` なし | 作成・更新・公開・非公開が 403 |
| `new_document` なし | 作成だけ 403 |
| `publish_document` なし | 公開・非公開と、公開の項目を含む作成・更新が 403。ほかの項目の更新は通り、公開中のまま |
| `delete_document` なし | 削除・復元が 403 |
| `view_unpublished` なし | ほかの人が最後に編集した未公開の文書は、読む・更新・公開が 403。一覧にも出ない |
| 文書グループの外の文書、許可するリソースの外の文書 | すべて 403。無い ID との違いが分からない |
| 外の親への作成・移動、`udperms_allowroot` が無効での最上位への作成 | 403 |
| 範囲の外の子孫を持つ文書の削除 | 403 |
| TV のアクセスを制限されたユーザー | その TV は応答に出ず、書くと 400。値は残る |
| 下書きのある文書を、`publish_document` なしで更新 | 403 |

### そのほか

- サイトのトップを非公開・削除・公開日つきにすると 409。自分か子孫を親にすると 422
- ほかの人が編集画面を開いていると更新が 409 で、閉じて 120 秒たつと通る。自分の編集画面では止まらない
- プラグインが `echo`・`webAlertAndQuit()`・`alert()->dumpError()`・`exit`・例外のどれで終わっても、応答は JSON。成功に見せない
- どの応答にも `Set-Cookie` が無く、`Cache-Control: no-store`
- 更新のあと、公開側のページに新しい内容が出る（ページのキャッシュが有効なとき）
- 変更履歴に、作成が `create`、更新が `edit` で 1 件ずつ残り、変更者がトークンのユーザー。公開・非公開・削除では増えない
- PHP 7.4 と 8.6、MySQL 5.7 と MariaDB 11 で同じ結果
- PHP のエラーログに、新しい警告が無い

## Idempotence and Recovery

- どの段階も DB の構造を変えない。戻すときは、その PR を取り消せばよい
- W1・W2 だけが入った状態でも、読むルートと状態を変えるルートは使える
- 検証のスクリプトは、自分が作った文書・ユーザー・トークン・プラグインを、失敗しても最後に消す
- 使う側の復帰: 500 や通信の切断のあとは、`GET` で読み直して、変わったかを確かめてから送り直す。更新・公開・非公開は、同じ要求を送り直してよい

## Artifacts and Notes

- Issue: #676
- 土台: `.agent/plans/archive/2026-12-30-rest-api-foundation-security.md`（#674）・`.agent/plans/archive/2026-12-30-headless-read-api.md`（#675）
- ブランチ: W1 `feat/676-manager-read`、W2 `feat/676-document-state`、W3 `refactor/676-document-save`、W4 `feat/676-write-api`（これだけが Issue に紐づく）
- 並走: #2566（変更履歴）、PR #2567（計画）・#2573（`EvoDocumentContent`）

## Interfaces and Dependencies

- 使う側との約束: ルート・項目の名前と型・`code`。項目と `code` は増えることがある
- 依存: W3 は #2566 の M2 のあと。W4 は W3 のあと
- プラグインとの約束: `OnBeforeDocFormSave`・`OnDocFormSave`・`OnBeforeDocFormDelete`・`OnDocFormDelete`・`OnBeforeDocFormUnDelete`・`OnDocFormUnDelete`・`OnDocPublished`・`OnDocUnPublished` の名前と引数は変えない。API の要求では `$_POST` に値が無いので、`doc_vars`・`tv_vars` から読む。画面を組み立てるイベント（`OnDocFormPrerender`・`OnDocFormRender`）は出ない
- `save_resource.processor.php` の中の関数（`validated()` など）は、W3 で無くす（2026-12-31 に本人が決めた）。`assets/docs/deprecations.md` に書く
