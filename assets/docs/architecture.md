# アーキテクチャ概要

## 主要エントリポイント

- `index.php` がフロントコントローラとして動作し、`define-path.php` のロード後に `DocumentParser` を生成して `executeParser()` を呼び出します。ここで静的キャッシュの判定や初期タイミングの計測が行われます。
- 管理画面の入口は `manager/index.php` です。管理画面の URL の名前を変えたサイトでは、`index.php` が `EvoManagerUrl`（`manager/includes/manager_url.inc.php`）で、その URL を `manager/` の中の入口へ振り分け、`manager/` の直接の要求は `initialize.inc.php` が 404 にします（`site-url.md` の「管理画面の URL」）。
- `DocumentParser`（`manager/includes/document.parser.class.inc.php`）がフロントエンド表示・管理画面判定・イベント発行・キャッシュ制御を一手に担います。メソッドは責務ごとのトレイトに分かれています（下の「DocumentParser のファイル」）。

## リクエストライフサイクル

1. **ブートストラップ**: `executeParser()` がグローバル値をサニタイズし、ユーザーエージェント分類とドキュメント識別子の解決を行います。静的 HTML キャッシュが存在する場合はここでショートサーキットします。
2. **初期化**: サイト公開状態や公開期限、HTTP ステータスの検証を行った後、最初のイベント `OnWebPageInit` が発火します。
3. **ドキュメント解決**: `prepareResponse()` がページキャッシュを確認し、ミスした場合はリソース取得・権限チェック・`reference` タイプの解決・テンプレート継承の展開を実施します。
   - 投稿画面のプレビューは、`index.php?a=309`（`preview_draft.processor.php`）が編集中の値をセッションの `preview_drafts` に一時的に置き、フロントを `?mgr_preview=<キー>`（保存済みの内容を見るときは `?mgr_preview=1`）の GET で開きます。`getDocumentObject()` が `loadPreviewDraft()` で読み、`previewObject` として本文・TV に反映します（件数の上限と期限は `previewDraftPolicy()`）。画面は受け取ったキーを次の送信で `preview_key` に入れて使い回し（`storePreviewDraft()` が同じ文書の下書きなら同じキーで上書きする）、プレビューの窓が開いている間は編集の変更を入力が止まって 1.5 秒後に自動で送り、窓を再読み込みします（直前に送った内容と同じなら自動では送りません。窓の中で別のページへ移っていても、同じオリジンなら下書きの URL に戻します。別オリジンでは再読み込みのたびにスクロールの位置が先頭に戻ります）。保存で画面が読み直されても、開いたままの同じ文書の窓は引き継いで自動更新を続け（窓が同じオリジンでこの文書のプレビューを表示しているとき。そうでなければもう一度「プレビュー」で再開）、日本語などの変換中は送りません（確定で送ります）。
4. **テンプレート組み立て**: TV をドキュメントオブジェクトへマージし、`parseDocumentSource()` がテンプレート内の MODX タグを段階的に解析します。
5. **出力**: `outputContent()` が登録済みスクリプトの注入、`OnLogPageHit`/`OnWebPagePrerender` の発火、レスポンス出力を担当し、`postProcess()` を遅延実行として登録します。
6. **後処理**: `postProcess()` がキャッシュエントリを生成し、セキュリティメタデータを付与した上でユーザーエージェント別に書き出し、最後に `OnWebPageComplete` を発火します。

## DocumentParser のファイル

クラスの本体（`manager/includes/document.parser.class.inc.php`）は、プロパティと `__construct()`・`loadExtension()` などの起動だけを持ちます。ほかのメソッドは `manager/includes/traits/document.parser.<名前>.trait.php` にあり、本体が先頭で読み込んで `use` します。どのトレイトも同じオブジェクトの状態を共有し、互いの private のメソッドも呼べます。

| 名前 | 入れるもの |
| --- | --- |
| `request-response` | 要求の受け取りから出力まで（`executeParser()`・`prepareResponse()`・`outputContent()`・`postProcess()`）、転送、エラーページ、スクリプトの登録 |
| `tag-parse` | タグの解析（`parseDocumentSource()`・`merge*Content()`）、チャンク、プレースホルダー、修飾子 |
| `element-exec` | スニペットとプラグインの実行、イベント（`invokeEvent()`）、引数の解析 |
| `document-tree` | 文書の取得、親子、プレビューの下書き |
| `url-alias` | URL の組み立て、URL・エイリアスから文書を引く処理 |
| `auth-user` | ログイン、権限、文書グループ、利用者の情報 |
| `cache-config` | キャッシュ、設定値、公開状態の更新 |
| `tv` | テンプレート変数の値、入力欄、`@` の束縛 |
| `log-error` | ログ、PHP のエラー、メール |
| `utility` | 対象の責務を持たない道具（文字列・日付・ファイル・言語ファイル） |
| `misc` | 分類できない古いメソッド。新しいものは入れない |

メソッドを足すときは、扱う対象の責務のトレイトに置きます。1 つのトレイトからだけ呼ぶ private のメソッドは、呼ぶ側と同じトレイトに置きます。

## 修飾子のファイル

修飾子を実行する `MODIFIERS` クラス（`manager/includes/extenders/ex_modifiers.php`）は、組み込みの修飾子を分類ごとのトレイト `manager/includes/traits/modifiers.<分類>.trait.php` に分けています。分類は `condition`（条件）・`string`（文字列の加工と変換）・`calc`（日時と計算）・`document`（文書の項目）・`file`（ファイル）・`user`（利用者の情報）・`misc`（そのほか）です。修飾子の文字列を分ける `ModifierSyntax`、PHP から使う `FilterChain` との分担と、組み込みの修飾子の足し方は `assets/docs/modifiers.md` を参照してください。

## 設定ファイル（config.inc.php）と起動の順

- `manager/includes/config.inc.php` は値だけのファイルです（`$database_type`・`$database_server`・`$database_user`・`$database_password`・`$database_connection_charset`・`$dbase`・`$table_prefix`・`$lastInstallTime` の 8 つ）。インストーラーが `manager/includes/setup/config.inc.tpl`（`EvoConfigFile::templatePath()`）から作り、アップデーターが同じテンプレートで書き直します（DB の接続の値は、`.env`・`extra.config.php` を通す前の、ファイルに書かれたシングルクォートの値・`env()` の既定値を残します。`EvoConfigFile::defaults()`。シングルクォートの値で、代入が 1 回だけのときに限り、それ以外は上書き後の値を書きます）。処理は書かず、手で足した行はアップデーターで消えます。値を環境ごとに変えたいときは `.env`（`DB_HOST` など。外から開けないことを確かめます。`file-storage.md` の「`.env` と「.」で始まるファイル」）に、処理を足したいとき（`setlocale()`・`ini_set()` など）は `extra.config.php` に書きます。
- 起動の順は次のとおりです。どの入口も、先に `document.parser.class.inc.php` が `initialize.inc.php`（ヘルパーの読み込み・`.env`・定数・`setlocale(LC_TIME, 'ja_JP.UTF-8')`・セッション）を読みます。そのあと `DocumentParser` のコンストラクターが `loadExtension('DBAPI')`（`manager/includes/extenders/ex_dbapi.php`）で `EvoConfigFile::load()` を呼び、設定ファイルと、同じディレクトリの `extra.config.php`（あれば）を続けて読み、DB に接続します。
- `extra.config.php` は設定ファイルを読んだ同じ変数の範囲で動くので、`$database_server = '127.0.0.1';` のように 8 つの変数を上書きできます。1 リクエストに 1 回だけ、DB に接続する前に読まれます。関数の中で読まれるため、`$this`・`$modx` は使えません。`evo()`（と、`global $modx;` のあとの `$modx`）は使えます。
- 設定ファイルの値が要るサイトのスクリプトは、`config.inc.php` を直接 `include` せず、API モードで CMS を起動して（`define('MODX_API_MODE', true); include 'index.php';`）、`db()->hostname`・`db()->dbname` などから読みます。`extra.config.php` の上書きを受けます。`define-path.php` だけを読んだ状態では、ヘルパー（`env()` など）が無く設定ファイルを読めません。
- 古い形式（末尾に `setlocale()`・`extra.config.php` の読み込み・`initialize.inc.php` の読み込みがある設定ファイル）が残っていても、同じ結果になります。`extra.config.php` は先に設定ファイル自身が読み、`EvoConfigFile` の `include_once` は読み直しません。アップデーターを流すと、値だけの形に書き直されます。
- ページキャッシュを返す早い経路（`index.php` の `cache_type == 2`）は、`initialize.inc.php` も設定ファイルも読みません。

## コンテキスト判定

- `DocumentParser::isBackend()` が `IN_MANAGER_MODE` 定数を確認し、`isFrontend()` がその逆を返します。
- ヘルパーの `manager()` や `hasPermission()` はこれらの判定を内包しており、直接グローバル変数を参照する代わりに利用します。

## 文書の保存

編集画面の保存（a=5）は、整形と確かめ・`OnBeforeDocFormSave`・書き込み・キャッシュ・`OnDocFormSave`・変更履歴の記録を `EvoDocumentSave`（`manager/includes/document_save.class.inc.php`）の `create()`・`update()` が行います。このクラスはリクエストの値を読まず（文書グループは、引数で渡さなければ `ManagerAPI` が送られた値を読みます）、止めたときは理由の `code` と文を返します。ログインと `mode`・`id` の確かめ、フォームの値の受け取り、理由の知らせ方、保存後の行き先は `save_resource.processor.php` にあります。

## 管理画面の保存後の戻り先

- 編集画面の保存後の行き先（`after_save`）・新規か更新か（`mode`）・保存後に読み直すもの（`refresh`）の名前と値は、`EvoFormFlow`（`manager/includes/form_flow.class.inc.php`）を正とします。画面の種類ごとの画面の番号の表と、戻り先・差し戻し先の URL の組み立てもここにあります。要素・ロール・管理ユーザー・Web ユーザーの編集画面の保存の processor は、画面の番号を書き写さずにこれを通します（文書の保存後の戻り先は、親や下書きで変わるので `save_resource.processor.php` の `goNextAction()` に残ります）。
- `refresh` の受け口は `EvoShell.refresh()`（`manager/media/script/shell.js`）です。詳細は `manager-shell.md` を参照してください。

## データアクセスと拡張

- `loadExtension()` によって `DBAPI`（`manager/includes/extenders/dbapi/DBAPI.php`）などが遅延ロードされ、必要な拡張のみを読み込みます。
- TV は `getDocumentObject()` 内でドキュメントと同時に取得され、後続の解析パスでコアフィールドと同じ扱いを受けます。
- 権限・文書グループによる絞り込みの判定（ManagerAPI の `bypassesDocumentGroups()`・`documentAccessCondition()` など、`checkPermissions()`、DocumentParser の取得の関数の分岐）の置き場所と決まりは `permissions.md` を正とします。文書グループで絞る問い合わせは、自前で条件を書かずにそこに挙げた判定を使います。

## イベントフローの概要

- 通常のフロントエンドリクエストでは `OnWebPageInit` → `OnLoadWebPageCache` → `OnLoadWebDocument` → `OnParseDocument`（解析ループ内）→ `OnLogPageHit` / `OnWebPagePrerender` → `OnBeforeSaveWebPageCache` → `OnWebPageComplete` の順でイベントが進行します。詳細は `events-and-plugins.md` を参照してください。
