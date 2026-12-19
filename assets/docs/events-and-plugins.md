# イベントとプラグイン統合

## SystemEvent オブジェクト

- `SystemEvent` はイベント名・パラメータ・収集された出力・伝播フラグを保持します。プラグインは UI アラートの追加、出力の追記、伝播停止などをこの API 経由で行います。

## ディスパッチの仕組み

- `DocumentParser::invokeEvent()` がプラグインキャッシュからリスナーを解決し、既定プロパティ（manifest.json の既定値と DB の設定値を合わせたもの。出どころは `cache-mechanism.md` の「要素のプロパティ」）を注入した上でプラグインコードを実行します。`$extParams`（イベントが渡した値）は `event()->callParams` にも入り、既定値やサイトの設定値と区別して「イベントが渡したか」を見られます（`element-manifest.md` の「callParams」）。`event()->params`・`callParams` とイベントの状態（名前・`activePlugin`・`stopPropagation()`・`_output`・`setGlobalVariable()` で預けた値）は、`invokeEvent()` の終わりに呼ぶ前の値へ戻すので、プラグインの中から別のイベントを呼んでも、外側のイベントの続きに影響しません。`returnedValues` だけは戻しません（呼び出した側が、プラグインの入れた値を読む場所のため）。manifest.json を読めないプラグイン（キャッシュの `名前Props` が `null`）は飛ばし、ログにエラーを残します。`$modx->event->stopPropagation()` が呼ばれると後続のプラグインがスキップされます。
- プラグイン定義とイベント紐付けは `synccache::buildCache()` が生成する `siteCache.idx.php` に保存され、データベースへの追加アクセスを避けます。
- キャッシュにはプラグインコード・プロパティ・エラーレポート設定も含まれ、再利用時の初期化コストを削減します。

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

## エレメントの一覧からの操作（a=144）で動くイベント

エレメントの一覧（a=138〜142）の行を選んで行う、まとめての操作（行のメニューの削除・状態の切り替えは、1 件だけを同じ処理に渡すので、同じイベントが動く。行のメニューの複製は、編集画面からの複製と同じ処理（`duplicate_element.processor.php`）で、イベントも同じ）（`manager/processors/element/element_operation.processor.php`、`EvoElementOperation`）で動くイベントは次のとおり。

- **削除**: 1 件の削除と同じイベント（`OnBefore…FormDelete`・`On…FormDelete`）を、1 件ごとに「前 → 削除 → 後」の順で動かす。キャッシュの消去は、最後に 1 回だけ。
- **カテゴリーの変更・状態の切り替え（プラグインの有効・無効、チャンクの公開・非公開）**: 保存のイベント（`OnBefore…FormSave`・`On…FormSave`）も、そのほかのイベントも動かさない。編集画面の入力が送られている前提のプラグインが、空の値で動くおそれがあるため。保存のたびに控えを取るプラグインは、一覧での切り替え・変更を記録しない。状態の切り替えは、保存と同じくキャッシュを消す。カテゴリーの変更は消さない（`cache_sync.class.php` がカテゴリーを読まないため）。

## プラグインが失敗したとき

- 管理画面（ログイン後）: エラーの画面（`messageQuit()` の画面、捕まえられなかった例外、Fatal の後の表示）に、セーフモードのボタンが出る（プラグインの権限のある人だけ。`manager_safe_mode_button_html()`）。プラグインの権限が無い人には、詳細の代わりに「管理者に連絡」の案内（日時・エラーの番号 = システムログの trace_id・開いた画面と、管理画面のトップへの通常のリンク、「ログアウト」のボタン）だけを出す（`manager_error_guide_html()`）。権限の無い人には、`manager/index.php` の要求では PHP の標準のエラー表示（パス入り）も出さない（`manager_sync_error_display()` が `display_errors` を切る）。ボタンは `<form>` を出さず、押したときに body 直下へフォームを作って送る（`manager_error_post_button_html()`。編集画面のフォームの途中に出ても入れ子にならず、保存が動かない）。案内のログアウトは、その要求だけプラグインを止める（ログイン中の要求に限る。`manager_is_logout_without_plugins_request()`。`OnGetConfig`・`OnBeforeManagerLogout`・`OnManagerLogout` も動かない）。セーフモードの間は、その人の管理画面の要求でプラグインを動かさない。セーフモードは `manager/index.php` の `getSettings()` より前に効くので、`OnGetConfig` のプラグインも止まる（`manager_sync_safe_mode()`）。アップデート待ちのときも、セーフモードに入ればアップデーターへ進める。
- ログイン画面: 画面を出す前に守りの目印（`manager_login_guard_path()`）を置き、出せたら消す。目印を置いてから 300 秒のうちは守りが効き（`manager_login_guard_active()`）、ログイン画面をプラグインを外して出す。ログイン画面のイベント（`OnManagerLoginFormPrerender`・`OnManagerLoginFormRender`）でプラグインが失敗すると、`messageQuit()` は `Error` を出さずに同じログイン画面へ送り直す（`manager_retry_login_form_without_plugins()`）。送り直した要求は、守りが効いているのでプラグインを外して出る。守りが効いていない（目印を置けない・古い目印を新しくできない）ときは、送り直さずに `Error` を出す。
- ログイン状態の維持のトークンによる自動のログイン（`EvoRememberLogin::attempt()`）は、`OnBeforeManagerLogin`・`OnManagerAuthentication`・`OnManagerLogin` を呼ばない（`token_auth()` と同じ。パスワードを前提にしたプラグインが誤って動かないため）。2 段階認証などを毎回求めたいサイトは、設定 `remember_login_days` を 0 にする（`remember-login.md`）。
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
