# イベントとプラグイン統合

## SystemEvent オブジェクト

- `SystemEvent` はイベント名・パラメータ・収集された出力・伝播フラグを保持します。プラグインは UI アラートの追加、出力の追記、伝播停止などをこの API 経由で行います。

## ディスパッチの仕組み

- `DocumentParser::invokeEvent()` がプラグインキャッシュからリスナーを解決し、既定プロパティ（manifest.json の既定値と DB の設定値を合わせたもの。出どころは `cache-mechanism.md` の「要素のプロパティ」）を注入した上でプラグインコードを実行します。`$extParams`（イベントが渡した値）は `event()->callParams` にも入り、既定値やサイトの設定値と区別して「イベントが渡したか」を見られます（`element-manifest.md` の「callParams」）。`event()->params`・`callParams` とイベントの状態（名前・`activePlugin`・`stopPropagation()`・`_output`・`setGlobalVariable()` で預けた値）は、`invokeEvent()` の終わりに呼ぶ前の値へ戻すので、プラグインの中から別のイベントを呼んでも、外側のイベントの続きに影響しません。`returnedValues` だけは戻しません（呼び出した側が、プラグインの入れた値を読む場所のため）。manifest.json を読めないプラグイン（キャッシュの `名前Props` が `null`）は飛ばし、ログにエラーを残します。`$modx->event->stopPropagation()` が呼ばれると後続のプラグインがスキップされます。
- プラグイン定義とイベント紐付けは `synccache::buildCache()` が生成する `siteCache.idx.php` に保存され、データベースへの追加アクセスを避けます。
- キャッシュにはプラグインコード・プロパティ・エラーレポート設定も含まれ、再利用時の初期化コストを削減します。同梱のファイルを実行するプラグインは、コードの代わりに、そのファイルを `include` する 1 行が入ります（`element-manifest.md` の「本体の実行」）。

## フロントエンドイベントの時系列

1. `OnWebPageInit`: リクエストのサニタイズとリソース解決が完了した直後に実行されます。
2. `OnLoadWebPageCache`: キャッシュ済みページを利用する前に発火し、キャッシュ参照を抑止する機会を提供します。
3. `OnLoadWebDocument`: ドキュメントオブジェクトが構築された直後で、テンプレート解析の前に実行されます。
4. `OnParseDocument`: `parseDocumentSource()` の各ループで呼ばれ、`documentOutput` を検査・変更できます。
5. `OnLogPageHit`: 訪問ログ取得が有効な場合に `outputContent()` 内で呼び出されます。
6. `OnWebPagePrerender`: レスポンス出力の直前で、最終的なプレースホルダー調整に対応します。
7. `OnBeforeSaveWebPageCache`: `postProcess()` 内でキャッシュ書き込みの前に呼ばれ、キャッシュ処理をスキップする判断を行えます。
8. `OnWebPageComplete`: レスポンス完了後、静的キャッシュ経由のショートサーキットも含めて発火します。

## プラグイン実装のヒント

- ヘルパーの `evo()->invokeEvent()` を利用し、常に共有の `DocumentParser` インスタンスを介してイベントを発行する。
- 同一イベントで複数回実行される可能性があるため、`$modx->event->name` や `$modx->event->activePlugin` を確認して副作用を制御する。
- リッチテキストのエディタ（TinyMCE など）は、内容が変わったら元の欄（textarea）へ bubbles の `input` イベントを送る。日本語などの変換中は送らず、確定（`compositionend`）で送る。composition イベント（`compositionstart` / `compositionend`）も元の欄へ送る（フォーム側が変換中かを普通の欄と同じ処理で判定できる）。iframe の中の変更はフォームから見えないため、フォームの `input` を拾う仕組み（ライブプレビューの自動更新など）はこれに頼る。
- テンプレートへデータを渡す場合は `$modx->setPlaceholder()` を用いてプレースホルダーに値を仕込み、標準の解析サイクルに乗せる。

## リソースツリーのイベント

管理画面の左のリソースツリー（`manager/frames/tree.php`・`nodes.php`）で動くイベント。返した HTML（`$modx->event->output()`）の出る場所が違う。

| イベント | 動くとき | 出る場所 |
| --- | --- | --- |
| `OnManagerTreeInit` | ツリーの枠を描くとき | 枠（`#treePane`）の先頭。上のボタンより前 |
| `OnManagerTreePrerender` | 同じ | サイト名の行の前 |
| `OnManagerTreeRender` | 同じ | ツリーの後ろ |
| `OnManagerNodePrerender` | 行を 1 つ描くたび（ひな形に値を入れる前） | その行の前 |
| `OnManagerNodeRender` | 行を 1 つ描くたび（値を入れたあと） | その行の代わり（何も返さなければ、元の行のまま） |

- 枠の 3 つには、URL のクエリの値が渡る。出した `<script>` からは `window.tree`（`tree.ca`・`tree.updateTree()` など。`manager-shell.md`）が使える
- 行の 2 つには、次の値が渡る。行はフォルダーを開くたびに描くので、行ごとに DB へ問い合わせる処理は避ける

### 行の値

`OnManagerNodePrerender` の中で `$modx->event->cm->setParam('名前', 値)` と書くと、その行の値が変わる（読むのは `$modx->event->params['名前']`）。`$modx->event->vars` や、変数 `$icon` などを書き換えても変わらない。値は HTML としてそのまま出るので、値に入れる題名などの文字を `hsc_for_tpl()` でエスケープする（`nodetitleDisplay` のような HTML の値では、中に入れる文字だけ。タグごと通すと、タグが文字で出る）。

| 名前 | 中身 |
| --- | --- |
| `icon` | 行のアイコンの画像の URL |
| `badges` | アイコンに重ねる印の HTML（限定公開の鍵・下書きの鉛筆・公開の予約待ちの時計。無ければ空） |
| `iconclass` | アイコンの class に足す文字（先頭に空白。公開していない・削除済みで ` is-dimmed`） |
| `nodetitleDisplay` | 名前と番号の HTML（`<span class="publishedNode tree-node-title">名前</span> <span class="tree-node-id">[12]</span>`） |
| `alt` | 名前にマウスを乗せたときの説明 |
| `draftDisplay` | 名前の前の、予約の採用に失敗した下書きの印の HTML（無ければ空） |
| `pageIdDisplay` | 名前の後ろに足す HTML（ふだんは空） |
| `pagetitle`・`url` | 題名と、ページの URL。右クリックのメニューと、移動先・親の欄で使う |
| `published`・`deleted`・`hasdraft`・`haschildren` | 公開・ゴミ箱・下書きがある・操作に巻き込まれる子がある（`1` か `0`）。メニューの項目と、確認の文を決める |
| `screen` | 行を押したときに開く画面の番号（`27` 編集・`3` 文書の情報・`120` 子の一覧） |
| `rowclass` | 行の class に足す文字（先頭に空白。`is-leaf`＝開閉の印が無い、`is-folder`＝フォルダー、`is-out-of-scope`＝動かせない） |
| `expanded` | 行に足す属性（先頭に空白。子のあるフォルダーで ` aria-expanded="true"` か `"false"` と、子の入れ物を結ぶ ` aria-owns="c12"`。ページでは空） |
| `id`・`parent` | 番号と、親の番号 |
| `toggle`・`children` | 開閉の印（`<span class="tree-toggle" aria-hidden="true"></span>`。形は CSS が描く）と、子の入れ物の HTML（ページでは空） |
| `_lang_click_to_context` | アイコンにマウスを乗せたときの説明 |
| `tpl` | 行のひな形。上の値を `[+icon+]` のように書く |

例: 名前に印を足し、アイコンを替える。

```php
if ($modx->event->name === 'OnManagerNodePrerender' && $modx->event->params['id'] == 12) {
    $title = $modx->event->params['nodetitleDisplay'];
    $modx->event->cm->setParam('nodetitleDisplay', $title . ' ★');
    // 素材の URL は MODX_MANAGER_ASSET_URL から作る（MODX_MANAGER_URL は画面の URL）
    $modx->event->cm->setParam('icon', MODX_MANAGER_ASSET_URL . 'media/style/common/images/icons/info.svg');
}
```

`OnManagerNodeRender` には、上の値に加えて、できた行の HTML が `node` で渡る。一部を変えるときは、変えた `node` を返す。返した HTML は、プラグインの分がすべてつながって出る。2 つのプラグインが行を返すと、同じ行が 2 つ出るので、行を返すプラグインは 1 つにする。値を変えるだけなら、`OnManagerNodePrerender` の `setParam()` を使う。

```php
if ($modx->event->name === 'OnManagerNodeRender') {
    $node = $modx->event->params['node'];
    $modx->event->output(str_replace('class="tree-node"', 'class="tree-node my-node"', $node));
}
```

### 行を丸ごと替えるときに要る形

`tpl` を替えるか、`OnManagerNodeRender` で別の HTML を返す。押す・右クリック・開閉・ドラッグ・キー操作は、次の形の要素を見て動く。無い部分の動きは無くなる（`aria-expanded`・`aria-owns`・開閉の印・子の入れ物は、全部を置くか、全部を無くす）。

```html
<div id="node12" class="tree-node" data-id="12" data-parent="3" data-title="名前" data-preview-url="http://…/12.html"
     data-published="1" data-deleted="0" data-draft="0" data-has-children="1" data-screen="27">
  <div class="tree-row is-folder" role="treeitem" tabindex="-1" aria-expanded="false" aria-owns="c12">
    <span class="tree-toggle" aria-hidden="true"></span><span class="tree-node-icon resource-icon" aria-hidden="true"><img src="…" alt=""></span><span class="treeNode">名前 [12]</span>
  </div>
  <div id="c12" class="tree-children" role="group"></div>
</div>
```

- `.tree-row` は `#node12` のすぐ下に置く。`.tree-toggle` は押すと開閉、`.tree-node-icon` は押すとメニュー、`.treeNode` は押すと `data-screen` の画面を開く
- 行の直下は `flex` で横に並ぶ（`shell.css`）。名前（`aria-hidden` の無い `span`）の中も `flex` で並ぶので、要素の間の空白の文字は出ない（間は CSS が空ける）。開閉の印の向き（`aria-expanded`）・帯の地（名前が `.treeNodeSelected` の行）は CSS が決める
- 開いているかは、`.tree-row` の `aria-expanded` だけで決まる。`tpl` では `<div class="tree-row[+rowclass+]" role="treeitem" tabindex="-1"[+expanded+]>` と書く
- キーで移れるのは `role="treeitem"` の行で、Enter・Space で押すのは行の直下の `span`（`aria-hidden` の付いたものを除く）。`aria-level` は書かない（深さは、行と子の入れ物の入れ子からブラウザーが決める）。`aria-current` は `evo-tree.js` が付ける
- 子の入れ物 `#c12` は、`#node12` のすぐ下で、`.tree-row` の後ろに並べる（`aria-expanded="false"` のとき、CSS が隠す）。`tpl` では `[+children+]` と書く。`node` を組み立て直すときは `children` の値を入れる。開いているフォルダーでは、この中の印（`<!--tree-children-->`）が、イベントのあとで子の行に置き換わる。印が無ければ、子は出ない
- 属性の値は `hsc()`、`tpl` に直接書くときは `hsc_for_tpl()` でエスケープする

## エレメントの一覧からの操作（a=144）で動くイベント

エレメントの一覧（a=138〜142）の行を選んで行う、まとめての操作（行のメニューの削除・状態の切り替えは、1 件だけを同じ処理に渡すので、同じイベントが動く。エレメントツリーの行のメニューも同じ。行のメニューの複製は、編集画面からの複製と同じ処理（`duplicate_element.processor.php`）で、イベントも同じ）（`manager/processors/element/element_operation.processor.php`、`EvoElementOperation`）で動くイベントは次のとおり。

- **削除**: 1 件の削除と同じイベント（`OnBefore…FormDelete`・`On…FormDelete`）を、1 件ごとに「前 → 削除 → 後」の順で動かす。キャッシュの消去は、最後に 1 回だけ。
- **カテゴリーの変更・状態の切り替え（プラグインの有効・無効、チャンクの公開・非公開）・エレメントツリーでの名前の変更（a=148）**: 保存のイベント（`OnBefore…FormSave`・`On…FormSave`）も、そのほかのイベントも動かさない。編集画面の入力が送られている前提のプラグインが、空の値で動くおそれがあるため。保存のたびに控えを取るプラグインは、一覧やツリーでの切り替え・変更を記録しない。状態の切り替えと名前の変更は、保存と同じくキャッシュを消す。カテゴリーの変更は消さない（`cache_sync.class.php` がカテゴリーを読まないため）。

## ツリーでの名前の変更で動くイベント

リソースツリーの「名前を変更」（a=147。`DocAPI::rename()`）は、編集画面の保存（a=5）と同じイベントを同じ順で呼ぶ。エイリアスを変えるときは `OnStripAlias` も動く。

- `OnBeforeDocFormSave`: `mode`（`upd`）・`id`・`doc_vars`・`tv_vars`。`doc_vars` は保存されている行の全項目で、名前だけが新しい値。`tv_vars` は、テンプレートの TV のうち、その利用者が変えられるものの保存されている値（TV の ID => 値。保存されていなければ `false`）。プラグインが変えた項目・TV・親も保存する
- `OnDocFormSave`: `mode`（`upd`）・`id`
- 編集画面のフォームは送られないので、`$_POST` に本文や TV の値はない。値は `doc_vars`・`tv_vars` から読む

## API からの作成・更新で動くイベント

`POST /api/v1/manager/documents` と `PATCH /api/v1/manager/documents/{id}`（`api.md`）は、編集画面の保存（a=5）と同じ `EvoDocumentSave` を通り、`OnBeforeDocFormSave`・`OnDocFormSave` とキャッシュの作り直しのイベントを同じ引数で呼ぶ。

- `doc_vars`・`tv_vars` には、更新でも全項目が渡る。プラグインが変えた値は、API が送っていない項目も保存する
- `$_POST` に保存する値は無い。`doc_vars`・`tv_vars` から読む
- `docid()` は画面と同じ（`OnDocFormSave` のあいだ、作成では 0、更新ではリソースの ID。作った ID は `$e->params['id']`）
- 編集画面の関数（`manager/actions/document/mutate_content/functions.php`）は呼べる
- `webAlertAndQuit()`・`alert()->dumpError()` で止めると 422（`rejected`）になる。`OnDocFormSave` は書き込みのあとなので、止めても変更は残る（作成を送り直すと二重になる）
- 画面を組み立てるイベント（`OnDocFormPrerender`・`OnDocFormRender`）と `OnManagerPageInit` は出ない。`OnDocPublished`・`OnDocUnPublished` も出ない

## API からの公開・非公開・削除・復元で動くイベント

`POST …/publish`・`…/unpublish`・`…/restore` と `DELETE /api/v1/manager/documents/{id}`（`api.md`）は、管理画面の操作（a=61・62・63・6）と同じ DocAPI の処理を通り、同じイベントを同じ引数で呼ぶ（`OnBeforeDocFormDelete`・`OnDocFormDelete`・`OnBeforeDocFormUnDelete`・`OnDocFormUnDelete`・`OnDocPublished`・`OnDocUnPublished` と、キャッシュの作り直しのイベント）。`OnManagerPageInit` などの画面のイベントは出ない。

- リクエストの値（`$_GET['id']` など）に文書の ID は無い。イベントの引数から読む
- `webAlertAndQuit()`・`alert()->dumpError()` で止めると、警告の文を持つ 422（`rejected`）になる。`exit` は 500
- `OnDocFormDelete`・`OnDocPublished` のように書き込みのあとのイベントで止めると、変更は残る（管理画面と同じ）

## 過去の内容の復元で動くイベント

変更履歴の復元（a=155 と `php evo.php revision:restore`。`EvoDocumentRevision::restore()`）は、`OnBeforeDocFormSave` と `OnDocFormSave` を、名前の変更と同じ引数で 1 回ずつ呼ぶ。違いは次のとおり。

- `tv_vars` は、テンプレートの TV すべての値（利用者が変えられないものも含む）
- プラグインが変えた値のうち、保存するのは中身の 7 項目と TV だけ（`assets/docs/revisions.md` の「残すもの」）。親やエイリアスの変更は使わない
- 内容が変わったなどの理由で断るときは、どちらも呼ばない。書き込みの直前に内容が変わったときと、書き込みに失敗したときは、`OnBeforeDocFormSave` だけが動いて終わる

## プラグインが失敗したとき

- 管理画面（ログイン後）: エラーの画面（`messageQuit()` の画面、捕まえられなかった例外、Fatal の後の表示）に、セーフモードのボタンが出る（プラグインの権限のある人だけ。`manager_safe_mode_button_html()`）。プラグインの権限が無い人には、詳細の代わりに「管理者に連絡」の案内（日時・エラーの番号 = システムログの trace_id・開いた画面と、管理画面のトップへの通常のリンク、「ログアウト」のボタン）だけを出す（`manager_error_guide_html()`）。権限の無い人には、`manager/index.php` の要求では PHP の標準のエラー表示（パス入り）も出さない（`manager_sync_error_display()` が `display_errors` を切る）。ボタンは `<form>` を出さず、押したときに body 直下へフォームを作って送る（`manager_error_post_button_html()`。編集画面のフォームの途中に出ても入れ子にならず、保存が動かない）。案内のログアウトは、その要求だけプラグインを止める（ログイン中の要求に限る。`manager_is_logout_without_plugins_request()`。`OnGetConfig`・`OnBeforeManagerLogout`・`OnManagerLogout` も動かない）。セーフモードの間は、その人の管理画面の要求でプラグインを動かさない。セーフモードは `manager/index.php` の `getSettings()` より前に効くので、`OnGetConfig` のプラグインも止まる（`manager_sync_safe_mode()`）。アップデート待ちのときも、セーフモードに入ればアップデーターへ進める。
- ログイン画面: 画面を出す前に守りの目印（`manager_login_guard_path()`）を置き、出せたら消す。目印を置いてから 300 秒のうちは守りが効き（`manager_login_guard_active()`）、ログイン画面をプラグインを外して出す。ログイン画面のイベント（`OnManagerLoginFormPrerender`・`OnManagerLoginFormRender`）でプラグインが失敗すると、`messageQuit()` は `Error` を出さずに同じログイン画面へ送り直す（`manager_retry_login_form_without_plugins()`）。送り直した要求は、守りが効いているのでプラグインを外して出る。守りが効いていない（目印を置けない・古い目印を新しくできない）ときは、送り直さずに `Error` を出す。
- ログイン状態の維持のトークンによる自動のログイン（`EvoRememberLogin::attempt()`）は、`OnBeforeManagerLogin`・`OnManagerAuthentication`・`OnManagerLogin` を呼ばない（`token_auth()` と同じ。パスワードを前提にしたプラグインが誤って動かないため）。2 段階認証などを毎回求めたいサイトは、設定 `remember_login_days` を 0 にする（`remember-login.md`）。
- API トークンで認証した要求（`EvoApiToken::authenticate()`。`api.md` の「認証」）は、ログインのイベントを呼ばない。認証のあとに管理画面の要求として設定を読み直すので、`OnGetConfig` は 1 回の要求で 2 度動き、`OnBeforeManagerPageInit` が 1 度動く（`OnBeforeManagerPageInit` は、管理画面の要求として動くファイルピッカーの API でも動く）。
- ログインする前に止まるとき（ログインの処理 `login.processor.php` か `OnGetConfig` のプラグインが壊れているとき）は、DB でそのプラグインを無効にする。

## ファイルブラウザのイベント

ファイルブラウザ（`manager/media/browser/evo/api.php`）には、範囲が 2 つあります。投稿画面などから開いてファイルを選ぶ範囲（ピッカー）と、メニューの「ファイルマネージャー」（`index.php?a=31`）の範囲（管理モード）です。アップロードのイベントは範囲ごとに別の名前で、どちらも同じ値を渡します。

| 範囲 | イベント | 発火する場面 |
|---|---|---|
| ピッカー | `OnFileBrowserUpload` | アップロードで 1 ファイルを保存するたび（同じ名前があれば `名前(1).拡張子` のような空いている名前で保存する）と、画像を編集して別名で保存した後。画像の上書き保存では発火しません |
| 管理モード（ファイルマネージャー） | `OnFileManagerUpload` | アップロードで 1 ファイルを保存するたび（同じ名前のファイルがあれば、確認のうえ上書きして保存し、そのときも発火します）と、画像を編集して別名で保存した後。画像の上書き保存では発火しません |

- 渡す値は `filepath`（保存先フォルダの確かめた実パス）と `filename`（保存したファイル名）です。`filepath` は末尾に `/` が付き、区切りは Windows でも `/` です。
- `OnFileManagerUpload` は旧ファイル管理から引き継いだイベントで、付けてあるプラグインはそのまま動きます。ただし旧では `filepath` がリクエストで受けたパス（末尾の `/` なし）でしたが、今は上の形（確かめた実パス、末尾に `/`）です。プラグインが `filepath` と `filename` をつなぐときは、末尾の `/` の有無に左右されない書き方にします。
- 保存先は、管理モードでは設定 `filemanager_path` の下のどのフォルダでもありえます。ピッカーでは設定 `rb_base_dir` の下の種類のフォルダ（`images`・`media`・`files`）の中です。
- `OnFileBrowserUpload` は新しいイベントなので、既存のサイトのイベント一覧へは、アップデーター（`install/`）で上げると、イベント名の同期で追加されます（仕組みは `migrations.md`。同梱イベントの番号の決まりも同じ文書にあります。`php evo.php migrate` だけでは入りません）。既存のプラグインへの紐付けは自動では付かないので、プラグインの編集画面でこのイベントを選びます（`OnFileManagerUpload` は元からあるイベントです）。
