# コア改善課題

改修作業を通じて発見されたコア側の課題を記録する。各項目は発見日・発見元・関連する Issue を明記する。

## 記録ルール

- 新しい課題は末尾に追記
- 解決済みの課題は項目に `[解決済]` と日付を付記（削除しない）
- 優先度は記載しない（取り組む時期は Issue のマイルストーンで決める）

---

## ConfigCheck クラスの UI 結合 [解決済] 2027-01-01（#2657）

- **発見日**: 2026-02-11
- **発見元**: CLI self-bootstrap プラン (`health:check` 実装時)
- **ファイル**: `manager/includes/config_check.inc.php`
- **課題**: チェックロジックと HTML レンダリングが密結合している
  - `IN_MANAGER_MODE` ガードで CLI から `require` できない
  - `run()` 内で HTML `<fieldset>` を直接組み立てている
  - `$_SESSION` / `sessionv()` に依存（admin 判定、TemplateSwitcher チェック等）
  - ファイル末尾でクラスを即座にインスタンス化（定義と実行が混在）
- **改善案**: `generateWarnings()` が既に構造化配列を返しているので、UI 依存を `run()` 側に閉じ込め、チェックロジックを公開メソッドとして CLI・管理画面・API から共有可能にする。`sessionv()` 依存の除去も必要。
- **関連 Issue**: なし

## PHP のダンプの書き出し（EvoSqlDump）の設計上の制約

- **発見日**: 2026-02-11
- **発見元**: CLI self-bootstrap プラン (`db:export` mysqldump 改修時)
- **ファイル**: `manager/includes/sql_dump.class.inc.php`（#1561 で `Mysqldumper` から移した）
- **課題**:
  - ~~`addslashes` ベースのエスケープ（MySQL ネイティブエスケープではない）~~ → 解消（#1560、値は `db()->escape()` で書き出す）
  - トランザクション整合性なし（`LOCK TABLES` / `--single-transaction` 相当がない）
  - ~~全体を `file_get_contents` でメモリに読み込む設計~~ → 書き出しは解消（`EvoSqlDump::writeFile()` が一時ファイルへ書き、書き終えてから rename する。`db:export --driver=php` の標準出力へは流して書く。#1561）。復元も解消（`EvoBackupManager::restoreFile()` がダンプのファイルを 1 行ずつ読む。#1561）
  - ~~ファイル先頭の `$modx` グローバル変数チェックがクラス定義として不適切~~ → 解消（#1561。クラスの定義だけのファイルにした）
- **改善案**: CLI では `mysqldump` を既定にして回避済み。管理画面は `mysqldump` を使わず、いつも PHP の書き出しを使う（#1561 の本人の決定）。トランザクションの整合性は、PDO への切り替え（#677）では扱わず、残っている。
- **関連 Issue**: #677

## logEvent の HTML 混入（解決済み）

- **発見日**: 2026-02-11
- **解決日**: 2026-04-29
- **発見元**: CLI self-bootstrap プラン（旧DBログ表示の方針検討時）
- **ファイル**: `manager/includes/traits/document.parser.log-error.trait.php` (logEvent メソッド)
- **課題**: `event_log` テーブルの `description` カラムに HTML タグが混入していた。呼び出し元が管理画面表示を前提として HTML を含むメッセージを渡していたため、CLI やAPI で消費する際に `strip_tags` 等の後処理が必要だった。
- **対応**: システムログをJSONLines形式のファイル保存へ移行し、旧DBログ用の表示・削除・エクスポート入口を削除した。CLI は `log:tail` / `log:search` で構造化ログを扱う。
- **関連 Issue**: なし（システムログ機構の改修で解決した）

## a=29 (error_dialog.static.php) の欠損（解決済み）

- **発見日**: 2026-07-07
- **解決日**: 2026-11-08
- **発見元**: 管理画面frameset廃止プラン（全アクション疎通チェック時）
- **ファイル**: `manager/index.php` (case 29 の include)
- **課題**: `error_dialog.static.php` がリポジトリに存在せず、`index.php?a=29` へアクセスすると include 失敗で500になる。git履歴上もファイルが存在した形跡がなく、frameset廃止以前からの既存欠陥。
- **対応**: a=29 へ誘導するコードが無いことを確かめ、`manager/index.php` の case 29 と `manager/includes/actionlist.inc.php` の `29` を削除した。a=29 は、ほかの未定義の番号と同じ扱いになる。役割（user_roles）の `error_dialog` 列は、マイグレーションが要るので残している。
- **関連 Issue**: なし

## EvoShellモーダルを閉じると背後ページのTinyMCEまで消える（解決済み）

- **発見日**: 2026-07-11
- **解決日**: 2026-07-11（同一ExecPlan内で対応）
- **発見元**: ファイルブラウザモーダル化ExecPlan(2026-07-11-file-browser-modal-rewrite)の実機検証。リソース編集で本文(TinyMCE)を開いたまま、TVの画像入力からファイルブラウザモーダルを開いて選択・確定すると、本文欄のTinyMCEエディタが消えて素のtextareaに戻る事象を確認。
- **ファイル**: `manager/media/script/shell.js` (`teardownPane`関数)
- **課題**: `teardownPane(pane)`は#mainPane差し替え時とモーダルclose時の両方から呼ばれる共通クリーンアップだが、TinyMCE破棄処理が`window.tinymce.remove()`(引数なし=全インスタンス一括削除)になっていた。#mainPane差し替え時は妥当(旧ページのエディタを一掃してから新ページを差し込む)だが、モーダルclose時に同じ関数を呼ぶと、モーダル内容と無関係な背後ページのエディタまで巻き添えで削除されていた。モーダル内にエディタを含まない操作(ファイルブラウザ等)でも発生する一般的な副作用で、ファイルブラウザ固有のバグではない。
- **対応**: `tinymce.editors`(現存インスタンス一覧)を`pane.contains(editor.getElement())`で絞り込み、閉じるpaneの内側にあるエディタだけを`remove()`するよう変更。#mainPane差し替え時は従来通り全エディタが対象になり(通常すべて#mainPane内にあるため)、モーダルclose時はモーダル内にエディタがなければ何も削除されない。
- **関連 Issue**: なし（frame 要素の廃止で解決した）

## モジュール実行 (a=112) のシェル外表示（解決済み）

- **発見日**: 2026-07-07
- **解決日**: 2026-07-07 に断片と完全 HTML を判定する形で対応し、#1824 で「戻る」と `target="main"` を直した
- **ファイル**: `manager/processors/module/execute_module.processor.php`、`manager/media/script/shell.js`
- **課題**: モジュールは独自の完全 HTML を出すことがある。シェルが応答を `document.write` で文書ごと差し替えるため、アドレスバーだけが変わって「戻る」が効かなかった。モジュールの `target="main"` のリンク・フォームも、frameset 時代の名前の `main` が無く、新しいタブを開いていた。
- **対応**: `replaceDocument()` が、GET の移動では `pushState` で応答先の URL を積み、差し替えたあとの `popstate` で（ハッシュだけの移動を除いて）`location.reload()` する（戻るで管理画面に戻り、モジュールは 1 回だけ動く）。`target="main"` は `target` の無いものと同じに扱い、`window.name = 'main'` で、差し替えた画面からも同じタブへ届く。`top.mainMenu.reloadPane()`・`doRefresh()` は戻さない。詳細は `manager-shell.md`。
- **関連 Issue**: なし（frame 要素の廃止で解決した）

## アップデーターの要素の入れ直しで、利用者の紐付けが戻る [解決済] 2027-01-01（#2658）

- **発見日**: 2026-10-26
- **発見元**: マイグレーション機構の ExecPlan（`.agent/plans/archive/2026-10-30-migration-mechanism-modernization.md`）の着手前の調査
- **ファイル**: `manager/includes/element_installer.class.inc.php`（`bindEvents()`・`installTmplvar()`）
- **課題**: アップデーターは、同梱プラグインのイベントの紐付け（`site_plugin_events`）と、TV のテンプレートの割り当て（`site_tmplvar_templates`）を、その要素の分をすべて消してから入れ直していた。利用者が外したイベントは戻り、足したイベントは消えた。
- **対応**: ある行の更新では紐付けを残し、manifest.json の `eventsSince`（イベントが増えたバージョン）が登録済みのバージョンより後のイベントだけを足す。決まりは `element-manifest.md` の「増えたイベント」。同梱でないプラグインは新しい行を入れるので、今までどおり `events` にそろえる。
- **関連 Issue**: #2658

## 古いサイトのテーブルのエンジンが MyISAM のまま残る

- **発見日**: 2026-10-26
- **発見元**: マイグレーション機構の ExecPlan の着手前の調査
- **ファイル**: `manager/includes/utf8mb4_converter.class.inc.php`、`manager/includes/setup/create_tables.sql`
- **課題**: 1.0.x の新規インストールは `TYPE=MyISAM` で表を作っていた。今の新規インストールは DB の既定（InnoDB）で作るが、アップデーターの utf8mb4 への変換は文字セットだけを変え、エンジンは変えない。古いサイトだけ MyISAM のまま残り、索引の長さの上限（1000 バイト）やトランザクションの有無が新規インストールと違う。
- **改善案**: エンジンをそろえる処理を、利用者が選べる変換としてアップデーターに足すか、マイグレーションで行う。大きな表では時間がかかるので、事前に件数と所要時間の目安を示す。
- **関連 Issue**: #2020（マイグレーション機構の #667 では非対象として切り出した）

## API でも PHP の警告が HTML のエラーページになり、JSON のエラーに届かない [解決済] 2027-01-01（#2652）

- **発見日**: 2026-10-31
- **発見元**: ファイルブラウザの KCFinder 級拡張（#678）と、削除の失敗が表示されない不具合（#969）
- **ファイル**: `manager/includes/document.parser.class.inc.php`（`set_error_handler()`）、`manager/includes/traits/document.parser.log-error.trait.php`（`phpError()`）、`manager/media/browser/evo/api.php`
- **課題**: `MODX_API_MODE` で動く API でも、PHP の警告（`unlink()`・`filesize()` の Permission denied など）を DocumentParser のエラーハンドラーが拾い、HTML のエラーページを出して HTTP 500 で止まる。`display_errors=Off` でも起きる。そのため、API が JSON の `errors` を返すはずの分岐に届かず、画面はエラーを読めない
  - ファイルブラウザでは、削除（#969、#988 で修正）、壊れたシンボリックリンクがあるフォルダの一覧、コピーで繰り返し問題になり、そのたびに `@` と戻り値の確認で個別に避けた
- **改善案**: API の入口で警告を例外か JSON のエラーに変える、またはエラーハンドラーが API（`MODX_API_MODE`、または JSON を返すリクエスト）では HTML を出さずに記録だけにする。それまでは、API のファイル操作は戻り値を確かめ、警告で止まらないように書く
- **対応済みの範囲**: サイトの API の入口 `api.php` は、`messageQuit()` の HTML の代わりに JSON の 500 を返す（`DocumentParser::$errorResponder`。#671）。ファイルピッカーの `manager/media/browser/evo/api.php` も同じ仕組みで、`{"error": {"code": "internal_error", ...}}` の 500 を返す（#2652）
- **関連 Issue**: #671・#2652

## システム設定の保存が、送られたキーをすべて保存する

- **発見日**: 2026-11-05
- **発見元**: システム設定の画面を定義から組む ExecPlan（`.agent/plans/archive/2026-11-08-settings-screen-definition.md`）の着手前の調査
- **ファイル**: `manager/processors/save_settings.processor.php`（`save_settiongs()`・`nonSettingKeys()`）
- **課題**: 保存は `$_POST + default.config.php` のキーを許可リスト無しで `system_settings` に `REPLACE INTO` する。設定ではない欄（言語から文面を読み込む select、初期文面の hidden、テンプレートの一括変更など）は、`nonSettingKeys()` の一覧に手で足して除いている。画面に設定でない欄を足すたびに一覧を直す必要があり、漏れると不要な行が `system_settings` に残る。プラグインの欄（`On…SettingsRender`）も同じ仕組みで保存されるため、単純に許可リストへ替えるとプラグインの設定が保存されなくなる
- **改善案**: #1067 で設定の定義（`manager/includes/settings_form.definition.inc.php`）ができたら、保存するキーを「定義の設定キー + `default.config.php` のキー + プラグインが宣言したキー」に絞る。プラグインがキーを宣言する口（イベントの戻り値や定義への追加）を先に決める。#1067 では保存の処理を変えないと決めたので、別の課題として扱う
- **関連 Issue**: #1067（設定の定義。非対象として切り出した）

## 表とページ送りの組み方が DataTable の外に残る（解決済み）

- **発見日**: 2026-11-07
- **解決日**: 2026-11-08
- **発見元**: 表の部品（DataGrid・MakeTable）を作り直す ExecPlan（`.agent/plans/archive/2026-11-07-data-table-component.md`、#1087）の利用箇所の洗い出し
- **ファイル**: `paginate.inc.php`（`Paging`、`manager/includes/` にあった）、`manager/actions/report/logging.static.php`、`manager/actions/main/search.static.php`、`manager/actions/report/site_schedule.static.php`、`tablesort.js`（`manager/media/script/` にあった）、`assets/plugins/managermanager/libs/OnPluginFormRender.inc.php`
- **課題**: #1087 で表の部品を `DataTable`（`manager/includes/controls/data_table.class.php`）にまとめるが、その対象（DataGrid・MakeTable）の外に、同じ役割の作りが残る
  - ページ送りの 3 つ目の実装 `Paging`（引数 `int_cur_position`）を、管理ログが使っている（メッセージの画面も使っていたが、メッセージ機能は本体から外された）。リンクの HTML を配列で返し、画面ごとに組み立て直している
  - 管理ログ・検索・スケジュールの表は手書きで、`border`・`cellpadding`・`bgcolor`・`width` の属性を出し、並べ替えはブラウザ側の `tablesort.js`（IE 向けの分岐を含む古いライブラリ）で行う
  - ManagerManager の設定の補助の表も、`gridItem`・`gridAltItem` を手で付けて組んでいる
- **改善案**: これらの画面を `DataTable`・`DataTablePager` に移し、`paginate.inc.php` と `tablesort.js` を消す。並べ替えは `DataTableLinks` のサーバー側の並べ替えにそろえる。それまで、新しく書くページ送りと表は `DataTable` の部品だけを使い、`Paging` と `tablesort.js` を使うコードを増やさない（決まりは `assets/docs/data-table.md` に書いた）
- **対応**: 管理ログ・検索・スケジュール・ManagerManager の表を `DataTable`・`DataTablePager` に移し（#1204）、`paginate.inc.php` と `tablesort.js` を消した。並べ替えは `DataTableLinks` のサーバー側に替えた。
- **関連 Issue**: #1204

## ユーザー編集画面の「ユーザー」タブの設定が、設定の定義の外にある [解決済 2026-11-22]

- **発見日**: 2026-11-09
- **発見元**: 管理ユーザーの設定を保存してよい名前の一覧で受ける ExecPlan（`.agent/plans/archive/2026-11-09-user-settings-allowlist.md`、#1304）
- **ファイル**: `tab_settings.php`（`manager/actions/permission/mutate_user/tpl/form/` にあった）、`manager/includes/settings_form.class.inc.php`（`USER_TAB_KEYS`）
- **課題**: `allow_manager_access`・`allowed_parents`・`allowed_ip`・`allowed_days` の 4 つは、設定の定義（`settings_form.definition.inc.php`）に無く、画面が手書きで出す。保存してよい名前としては `EvoSettingsForm::USER_TAB_KEYS` に手で書いて合わせている（画面に欄を足したら一覧にも足す、というコメントだけが頼り）。同じ表に、設定ではない行（ログイン回数・ブロック。`user_attributes` の列）が挟まっている。`allowed_days` は複数のチェックボックス（`allowed_days[]`）で、`EvoSettingsForm` に対応する型が無い
- **改善案**: 設定の行は定義に移し、設定でない行（ブロックなど）は別の表に分ける。`allowed_days` の複数のチェックボックスの型を `EvoSettingsForm` に足す。移したら `USER_TAB_KEYS` を消す
- **確かめ方（移す前後と、欄を足すとき）**: ユーザー編集画面（`a=12`）を開き、`document.userform.elements` の `name` を集める（`allowed_days[]` の `[]` を除く）。そのうち設定として保存されるものを、保存が実際に受ける一覧（`EvoSettingsForm::names('user')` に、セッションの `pluginSettingNames.user` を足したもの。`save_user.functions.php` の `allowedSettingNames('user')` と同じ）と突き合わせ、過不足がないことを確かめる。集めた名前から除くのは、設定として保存されない名前（`user_attributes` の列・アカウントやプロフィールの項目・`csrf_token`・`mode`・`userid`・`changed_settings`・保存後の行き先 `after_save`・`theme_refresher`・「システム設定に従う」の `default_<キー>` など。`default_<キー>` は `EvoSettingsForm::userDefaultNames()` の行にだけ付く）。画面にあって一覧に無い名前は保存されず、一覧にあって画面に無い名前は無駄な許可になる
- **対応**: 4 つの設定を設定の定義（`settingsTabUser` の scope `['user']` の行）に移し、`allowed_days` の複数のチェックボックスは `EvoSettingsForm` の型 `checkboxes` にした。`EvoSettingsForm::USER_TAB_KEYS` と手書きの `tab_settings.php` は消した。設定ではない行（ログイン回数・ブロックなど）は「ログイン設定」タブの末尾の別の表に、行の部品で出す（#1631 の段階 3B）。
- **関連 Issue**: なし（新規候補。#1304 では定数とコメントで 1 か所にして、定義への移動は採らなかった）

## 公開側の文書の取得で、Web 側の非公開の扱いが関数ごとに違う

- **発見日**: 2026-11-10
- **発見元**: 文書グループの絞り込みを受けない管理者の条件をそろえる ExecPlan（`.agent/plans/archive/2026-11-10-docgroup-admin-bypass.md`、#1338）
- **ファイル**: `manager/includes/traits/document.parser.document-tree.trait.php`（`getDocumentObject()`・`getDocuments()`・`getPageInfo()`・`getAllChildren()`・`getActiveChildren()`・`getDocumentChildren()`）、`manager/includes/traits/document.parser.cache-config.trait.php`（`getCache()`。ページキャッシュの読み込みの確認）
- **課題**: 公開側（`privateweb`。Web 側で非公開）の絞り込みを、管理画面にログインした管理者に外すかどうかが関数ごとに違う。`getDocumentObject()`・`getDocuments()`・`getAllChildren()`・キャッシュの読み込みの確認は外し（`getAllChildren()` は所属に関係なく外す）、`getPageInfo()`・`getActiveChildren()`・`getDocumentChildren()` は外さない。同じ文書が、ページとしては見えるのにメニューや一覧には出ない、といった食い違いになる。外す関数の結果は、「ログイン時のキャッシュ」（`disable_cache_at_login`）を無効にしたサイトでは、キャッシュする部品の出力ごとページキャッシュに入り、ログインしていない訪問者にも出うる
- **改善案**: 公開側の取得の条件を、管理画面側と同じく 1 か所（`privateweb` と Web 側の所属と管理者の判定から式を返すメソッド）にまとめ、各関数はそれを使う。外す向きにそろえるなら、外した結果がページキャッシュに入らないようにする（外したリクエストではページキャッシュを書かない、など）。外さない向きにそろえるなら、管理者がログインしたまま非公開のページを確かめる手段（プレビューなど）を別に用意する
- **関連 Issue**: なし（新規候補。#1338 で、管理者の判定を「ロールの ID が 1」から `ManagerAPI::bypassesDocumentGroups()`（管理者）に置き換えた。公開側の扱いをそろえる向きはここで決める）

## ロールの権限の一覧が、何か所にも書き写されている [解決済] 2027-01-01（#2656）

- **発見日**: 2026-12-07
- **発見元**: 権限の作りを見直す ExecPlan（`.agent/plans/archive/2026-12-28-permission-model-review.md`、#1357）の M6（権限の依存）の計画
- **ファイル**: `manager/processors/permission/save_role.processor.php`（保存する列の一覧を 1 行の文字列で持つ）、`manager/actions/permission/mutate_role.dynamic.php`（`render_form()` の呼び出しの並び。群・表示名・オンで固定かを持つ）、`manager/includes/setup/create_tables.sql`（`user_roles` の列）、`manager/includes/setup/default_settings.sql`・`default_settings_custom.sql`（既定のロールの値）、`manager/includes/migrations/00000000_baseline.php`（足す列の一覧）
- **課題**: 権限（`user_roles` の列）の一覧の正が無く、権限を足す・消すたびに、保存の処理と編集画面の両方を手で合わせている。保存の一覧から漏れると、画面で付けても保存されない。編集画面から漏れると、保存で 0 に書き直される（`edit_parser`・`save_parser` はこの形で、画面に出ず保存で 0 になる）。権限の表示名を出したい場所（設定の確認でロールの権限を知らせるなど）は、編集画面の中の言語キーを引けないので、列名をそのまま出すしかない
- **改善案**: 権限の一覧（列名・群・表示名の言語キー・オンで固定か）を ManagerAPI の定数 1 つに置き（#1357 の `OPERATION_PERMISSIONS`・`PERMISSION_DEPENDENCIES` の隣）、保存の処理・編集画面・設定の確認がそれを読む。列の定義（`create_tables.sql`）と既定の値・マイグレーションは別に残る（SQL とマイグレーションの決まり）が、単体確認で定数と `create_tables.sql` の列を突き合わせられる
- **関連 Issue**: #1357（M6 では一覧を増やさず、依存のある権限だけの表を足す）

## URL のトークン（auth_token）によるログインが、ログインの処理の確かめを通らない

- **発見日**: 2026-12-14
- **発見元**: 管理画面へのログインを 1 回ごとに記録する ExecPlan（`.agent/plans/archive/2026-12-19-manager-login-history.md`、#1750）
- **ファイル**: `manager/includes/traits/document.parser.auth-user.trait.php`（`DocumentParser::token_auth()`）、`manager/processors/login.processor.functions.php`
- **課題**: 管理画面へのログインの入口は 2 つある。フォームからのログイン（`login.processor.php`）は、ブロック（`isUserBlocked()`）・IP アドレスの制限（`allowed_ip`）・曜日の制限（`allowed_days`）・`OnManagerAuthentication` を通る。URL の `auth_token` とユーザー設定 `auth_token` を照合する `token_auth()` は、これらを確かめずにセッションを作る。そのため、ブロック中や、IP・曜日の制限の外のユーザーでも、トークンを知っていればログインできる。セッションに入れる値（`mgrShortname` など）を組み立てる処理も、2 か所に書き写されている
- **改善案**: ログインを成立させる処理（確かめとセッションの組み立て）を 1 か所のクラスに寄せ、2 つの入口はそれを呼ぶ。トークンの入口でも、ブロックと IP・曜日の制限を同じ判定で確かめる。トークンの仕組みそのものは、#1893（ログイン状態を維持するトークン）で作りを決めるので、それに合わせる
- **状況**: #2236 で、トークンの入口にもブロックと IP・曜日の制限の確かめを足した（確かめは `helpers.php` に共通化）。セッションの組み立てとログイン名の cookie は `EvoManagerLogin::establish()`・`rememberUsername()`（`manager/includes/manager_login.class.inc.php`）に寄せた。残るのは `OnManagerAuthentication` を通らない点
- **関連 Issue**: #2236。#1893・#1750

## 表の定義が install/ にあり、CLI のアップグレードにも install/ が要る [解決済] 2026-12-21（#2352）

- **発見日**: 2026-12-17
- **発見元**: CLI の migrate でアップデーターの残りの手順まで行う ExecPlan（`.agent/plans/archive/2026-12-19-cli-upgrade-steps.md`、#2277）
- **ファイル**: `manager/includes/setup/create_tables.sql`・`manager/includes/setup/system_eventnames.sql`・`manager/includes/setup/config.inc.tpl`・`manager/includes/sql_parser.class.inc.php`・`manager/includes/utf8mb4_converter.class.inc.php`
- **課題**: 表の定義（表を作るのは `create_tables.sql` だけ、の決まり）・イベント名・設定ファイルの雛形と、それを流す部品が `install/` にある。アップグレードの処理を CLI から呼べるようにしても、`install/` を消したサイト（アップデーターのあとに消すのが既定の案内）では流せず、CLI の `php evo.php migrate` は `install/` を置くよう案内して止まる。本体の動きに要る定義が、インストーラーの置き場所に依存している
- **改善案**: 表の定義・イベント名・設定ファイルの雛形と `SqlParser` を `manager/includes/` の下へ移し、Web のインストーラーと CLI の両方から読む。新規インストールの処理を共通にする #485 で、置き場所をあわせて決める。配布物の構成（`.github/scripts/release-required-files.txt`）と、古い版のタグから表の定義を読む検証の道具（`.github/validation/upgrade-fixture.js`）は、タグごとの元のパスを持っているので、移しても読み分けられることを確かめる
- **対応**: 表の定義・イベント名・設定ファイルの雛形を `manager/includes/setup/` に、SQL を流すクラスと utf8mb4・InnoDB への変換のクラスを `manager/includes/` に置き、Web のインストーラー・アップデーターと CLI が同じものを読むようにした。`php evo.php migrate` は `install/` が無くても止まらない
- **関連 Issue**: #2352・#2277・#485

## WebLogin の rememberme（ログインの記憶）が働いていない

- **発見日**: 2026-12-17
- **発見元**: 「ログイン状態を維持」をトークンで行う ExecPlan（`.agent/plans/archive/2026-12-18-remember-login-token.md`、#1893）
- **ファイル**: `assets/snippets/weblogin/snippet.weblogin.php`（`$cookieKey`）、`assets/snippets/weblogin/weblogin.inc.php`（`$cookieSet`）、`assets/snippets/weblogin/weblogin.processor.inc.php`（`rememberme`）、`assets/snippets/weblogin/weblogin.js`
- **課題**: 同梱のログインフォームには、hidden の `rememberme` を切り替えるチェックボックスの仕組み（`[+rememberme+]`・`[+checkbox+]`）がある。受け取った `rememberme` は、`OnBeforeWebLogin`・`OnWebAuthentication`・`OnWebLogin` に渡すだけで、イベントのほかに値を使う処理がない（セッションの値 `modx.web.session.cookie.lifetime` への書き込みは、読む処理がなかったので #1893 で消した）。チェックの状態を決める `$cookieSet` を作る処理も、cookie の名前に使うはずだった `$cookieKey` を使う処理もない。そのため、チェックを付けても付けなくても、ウェブユーザーのログインの長さは変わらない（セッションの寿命で決まる）
- **改善案**: ウェブユーザーにも「ログイン状態を維持」が必要なら、#1893 で作る `EvoCookieToken`（cookie に識別子、DB にはハッシュだけ）の上に、ウェブユーザー用の表と、公開側での自動のログインを追加する。必要なければ、働いていない `rememberme` の入力と変数を削除する
- **関連 Issue**: #1893（管理画面の分だけを作る。ウェブユーザーには広げないと決めた）

## 画面の番号（a）の登録が何か所にも分かれている

- **発見日**: 2026-12-17
- **発見元**: エレメント管理画面を種類ごとの画面に分ける ExecPlan（`.agent/plans/archive/2026-12-18-element-type-screens.md`、#2089）
- **ファイル**: `manager/index.php`（ヘッダーを出す番号の一覧・`switch`・フッターを出す番号の一覧）、`manager/includes/extenders/ex_managerapi.php`（`setView()` の番号の一覧・`ROUTE_OPERATIONS`）、`manager/includes/actionlist.inc.php`、`manager/includes/form_flow.class.inc.php`（`SCREENS`）、`manager/includes/csrf_token.php`（`csrfProtectedActions()`）
- **課題**: 画面を 1 つ足すと、番号を最大で 7 か所に書く（状態を変える処理の番号は、`csrfProtectedActions()` にも書く）。画面にヘッダーとフッターを付けるかは、`manager/index.php` の 2 つの一覧（`switch` の前と後ろ）が別々に持っている。片方に書き漏らしても、シェルの中の移動（断片の応答）では気づかず、URL を直接開いたとき（ページ全体の読み込み）だけ壊れる。今も 2 つの一覧は合っていない。スタイルガイド（a=201。`manager/actions/report/styleguide.static.php`）はヘッダーの一覧にだけあり、ページ全体で開くとフッター（`</main>`・`</body>`・`</html>` と `evoRenderPaneFooterExtras()`）が出ない。`setView()` の一覧（直前の画面の URL を覚える番号）も別に持っていて、足し忘れると、エラーの知らせ（`alert()->dumpError()`）を閉じたあとの行き先が、直前の画面にならない。廃止した画面の番号も消し残しやすく、a=95（HTML のインポート）は、`switch` から消えたあとも 2 つの一覧・`setView()`・`actionlist.inc.php` に残っている
- **改善案**: 番号ごとの定義（読むファイル・ヘッダーとフッターを付けるか・直前の画面として覚えるか・操作ログの名前）を 1 つの表にまとめ、`manager/index.php`・`setView()`・`actionlist.inc.php` がそれを読む。入口の権限（`ROUTE_OPERATIONS`）と戻り先（`EvoFormFlow::SCREENS`）は役割が別なので、表を分けたままでよい。まとめるまでは、新しい画面の確かめを、シェルの移動と全体の読み込みの両方で行う
- **関連 Issue**: #2089（a=138〜142 を足し、a=143 をカテゴリー一覧にして、a=76 を消す。表にはまとめない）

## テンプレートの削除の断りが、画面の枠の無い英語の文で出る [解決済] 2027-01-01（#2651）

- **発見日**: 2026-12-19
- **発見元**: エレメントの一覧を表にし、一覧から削除できるようにする ExecPlan（`.agent/plans/archive/2026-12-19-element-list-table.md`、#2090。#2319 で一覧の「削除」の列を行のメニューにした）
- **ファイル**: `manager/processors/template/delete_template.processor.php`（使用中・既定のテンプレートの断り）、`manager/processors/tmplvars/delete_tmplvars.processor.php`（値のある TV の確認の画面）。どちらも編集画面からの削除
- **課題**: テンプレートの削除は、文書が使っているときと既定のテンプレート（`default_template`）のときに、`This template is in use. ...`・`This template is set as the default template. ...` という英語の文を `echo` して `exit` する。言語ファイルを通らず、見出し・ボタン・戻り先も無い。シェルの中では、その文だけが本文（`#mainPane`）に入り、利用者はメニューかブラウザの「戻る」で戻るしかない。TV の確認の画面は画面の形をしているが、キャンセルは編集画面へ戻る。一覧の行のメニューの削除は a=144 の処理（確認の画面を持つ）を通るので、この断りには当たらず、残るのは編集画面の「削除」ボタンからの削除だけになる
- **改善案**: 断りの文を言語ファイルに置き、`alert()->setError()` の知らせ（`EvoDialog`）か、`manager()->noticeDialog()` を積んで一覧へ戻す形にする。使用中の文書の一覧は、TV の確認の画面と同じ形の画面にそろえる（開けない文書の数の知らせ `resources_hidden_by_permission` は残す）。
- **関連 Issue**: なし（#2090・#2319 では編集画面からの削除を今の動きのまま残す）

## モジュールの作成日時・更新日時の扱いが、ほかのエレメントと違う [解決済] 2027-01-01（#2654）

- **発見日**: 2026-12-20
- **発見元**: エレメントの作成日時・更新日時を記録する ExecPlan（`.agent/plans/archive/2026-12-20-element-timestamps.md`、#2091）
- **ファイル**: `manager/includes/element_types.class.inc.php`（module の `copy_fields` に `createdon`・`editedon`）、`manager/processors/module/save_module.processor.php`（`time()`）、`manager/includes/element_installer.class.inc.php`（`installModule()`）、`manager/actions/element/mutate_module.dynamic.php`
- **課題**: モジュールの表は `createdon`・`editedon` を持つが、複製（a=111）は元のモジュールの日時をそのまま写す（新しい行の作成日時が元の行の日時になる）。インストーラーが入れたモジュールは両方 0 のまま。保存は `time()` で、ほかの記録（`request_time()`）と時刻の取り方が違う。編集画面には日時を出さない。#2091 でテンプレート・TV・チャンク・スニペット・プラグインは、種類の定義の `timestamps` と `EvoElementTypes::stampFields()` に記録の決まりを寄せたが、モジュールは Issue の対象外として今のまま残した
- **改善案**: モジュールの定義にも `timestamps` を付け、`copy_fields` から `createdon`・`editedon` を外し、`save_module.processor.php` の日時を `stampFields()` に替える。インストーラーの新しい行も同じメソッドを通す。編集画面の行は `EvoElementPropertiesForm::render()` が出すようになる。モジュール管理（a=106）とメニューの並び（`editedon DESC`）はそのまま使える
- **関連 Issue**: #2091

## システム設定の「ベースURL」（base_url）が実行時に使われない [解決済] 2027-01-01（#2653）

- **発見日**: 2026-12-22
- **発見元**: CLI のアップデートで .htaccess を置けるようにする ExecPlan（`.agent/plans/archive/2026-12-22-cli-base-url.md`、#2353）の、CLI から通る道の洗い出し
- **ファイル**: `manager/includes/settings_form.definition.inc.php`（`base_url` の欄）、`manager/includes/lang/ja.php`・`en.php`（`base_url_message`）、`manager/includes/traits/document.parser.cache-config.trait.php`（`getSettings()`）、`manager/includes/cache_sync.class.php`（`publishBasicConfig()` の `$base_url`）、`manager/includes/backup_manager.class.inc.php`・`sql_dump.class.inc.php`（`base_url` の行の置き換え）
- **課題**: システム設定の「ベースURL」は、DB の値を欄に出して保存する（行が無ければ `default.config.php` の `MODX_BASE_URL`）。説明は「MODXの設置ディレクトリです。空なら自動で決めますが、値を書いておくことをおすすめします」だが、`getSettings()` は DB の値を読んだあと `config['base_url']` を必ず `MODX_BASE_URL`（リクエストから決めた値）で上書きするので、書いた値はどこにも効かない。`publishBasicConfig()` が `basicConfig.php` に書き出す `$base_url` も、読むところが無い。画面は DB の値を出して保存し直すので、サイトを別の場所へ動かすと古い値が残り続ける。CLI のように設置場所を知らない入口が、この値を設置場所として使うこともできない
- **改善案**: 欄を、書き込めない表示（今の設置場所と `[(base_url)]` の使い方）に替えるか外し、`basicConfig.php` の `$base_url` の書き出しをやめる。DB の行は残っていても害が無いので、消すかは空の行だけにするかを含めて別に決める（`backup_manager`・`sql_dump` の置き換えは、行が残る古いダンプのために残す）。将来 CLI に設置場所の正本を作るときも、この設定を流用しない
- **関連 Issue**: #2353

## インストール前のサイトや DB につながらないとき、CLI が何も出さずに終了コード 0 で終わる [解決済] 2026-12-22（#485）

- **発見日**: 2026-12-22
- **発見元**: CLI のインストーラーの ExecPlan（`.agent/plans/archive/2026-12-22-cli-install.md`、#485）の、CLI の起動の道筋の調べ
- **ファイル**: `manager/includes/extenders/ex_dbapi.php`（設定ファイルが無いときの `gotoSetup()` の呼び出し、接続の失敗の `exit('Cannot access db ...')`）、`manager/includes/traits/document.parser.request-response.trait.php`（`gotoSetup()`）、`manager/includes/cli/bootstrap.php`
- **課題**: 設定ファイル（`manager/includes/` の `config.inc.php`）が無い（または `$lastInstallTime` が無い）サイトで `php evo.php <コマンド>` を動かすと、`DocumentParser` を作る途中で `gotoSetup()` に入る。CLI の `SCRIPT_NAME` は `/evo.php` なので、`install/index.php` があれば `header('Location: ...')`（CLI では何もしない）のあと `exit()`、無ければ `exit('Not installed.')` で終わり、どちらも終了コード 0。検証用のイメージで `php evo.php help`・`php evo.php db:tables` が出力なしの終了コード 0 になることを確かめた。DB に接続できないときの `exit('Cannot access db ...')` も、標準出力に出して終了コード 0 になる。CI やスクリプトから CLI を動かすと、失敗に気づけない
- **改善案**: `gotoSetup()` と `ex_dbapi.php` の接続の失敗に CLI の分かれ道を足し、標準エラーに理由（インストールしていないなら `php evo.php install` の案内）を出して終了コード 1 にする。Web の動き（リダイレクト・文）は変えない
- **関連 Issue**: #485（ExecPlan の段階 4 で直す）
