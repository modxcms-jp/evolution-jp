# 管理画面の共通の部品

管理画面の画面を作る・直すときに使う共通の部品の一覧と、新しい部品を足すときの決まり。部品ごとの使い方は、それぞれの資料（資料が無い部品は先頭の docblock）を正本とする。部品を足すときに横断で守る決まりは、この資料を正本とする。この資料は入口で、各部品の使い方を書き写さない。

## 今ある部品

作る前に、ここにあるものを使えないか確かめる。足りないときは、部品のほうを広げる（画面の中で作らない）。

| 用途 | 部品 | 置き場所 | 資料 |
| --- | --- | --- | --- |
| 画面の差し替え・モーダルで別の画面を開く・保存の送信 | `EvoShell` | `manager/media/script/shell.js`・`manager/media/style/common/shell.css` | `manager-shell.md` |
| 知らせる・確かめる・入力を求める（操作を止める） | `EvoDialog`（サーバー側から次の画面に積む形は `manager()->noticeDialog()`） | `manager/media/script/evo-dialog.js` | `manager-dialog.md`・`manager-notice.md` |
| 済んだことを短く知らせる（操作を止めない）。取り消しのボタン（「元に戻す」）を 1 つ持てる | `EvoNotice`・`manager()->notice()` | `manager/media/script/evo-notice.js`・`manager/media/style/common/notice.css` | `manager-notice.md` |
| 「元に戻す」の控え（セッション・1 回だけ使える番号・10 件まで）とボタンつきの知らせ | `EvoUndoStore`（PHP） | `manager/includes/undo_store.class.inc.php` | `manager-notice.md`（元に戻す） |
| リソースの移動・削除の「元に戻す」（操作の控え・知らせ・戻す処理） | `EvoDocumentUndo`（PHP） | `manager/includes/document_undo.class.inc.php` | `manager-notice.md`（元に戻す（リソースの移動・削除）） |
| 説明の吹き出し | `EvoTooltip` | `manager/media/script/evo-tooltip.js`・`manager/media/style/common/src/tooltip.css` | 先頭の docblock |
| 文書の削除・公開などの確認と実行（入口が共通で使う） | `EvoDocumentActions` | `manager/media/script/document-actions.js` | `manager-shell.md`（文書の操作の設定） |
| 一覧の選択の設定（文言・上限）・見出しのチェックボックスの列・選んだ ID の受け取り | `EvoListSelection`（PHP） | `manager/includes/controls/list_selection.class.php` | `data-table.md`（選択の帯） |
| 表・ページ送り・並べ替え・一括の選択 | `DataTable`・`EvoDataTable` | `manager/includes/controls/data_table.class.php`・`manager/media/script/data-table.js`・`manager/media/style/common/selection-dock.css` | `data-table.md` |
| 狭い幅の並べ方（一覧のカード・フォームの縦積み・`.table-scroll`・`.stack-when-narrow`・`.wrap-anywhere`） | 共通の CSS と `shell.js` の `is-narrow` | `manager/media/style/common/narrow.css` | `manager-narrow.md` |
| 一覧の表・ページ送りの見た目（`.grid`・`.pagination`） | 共通の CSS | `manager/media/style/common/tables.css` | `theme-variables.md`（表・一覧） |
| セクションの箱（`.sectionHeader`・`.sectionBody`） | 共通の CSS | `manager/media/style/common/sections.css` | `theme-variables.md`（セクション） |
| 操作ボタンの帯（`#actions`・`.actionButtons`） | 共通の CSS | `manager/media/style/common/action-buttons.css` | `theme-variables.md`（操作ボタンの帯） |
| ボタン（`.button`） | daisyUI | `manager/media/style/common/src/buttons.css` | `theme-variables.md`（daisyUI の部品） |
| チェックボックス・トグル・ラジオ | daisyUI | `manager/media/style/common/src/choices.css` | `theme-variables.md`（daisyUI の部品） |
| 入力欄・複数行の欄・セレクト | daisyUI | `manager/media/style/common/src/fields.css` | `theme-variables.md`（フォーム部品） |
| ボタンをリンクの見た目にする（押すと何かを開く。画面の移動は `a` のまま） | 共通の CSS（`.evo-link-button`）。使っている画面は、要素の編集画面の「設定」タブの「manifest.json の場所」（`EvoElementPropertiesForm::metaRows()`） | `manager/media/style/common/forms.css` | `element-manifest.md`（管理画面） |
| 編集画面の行（見出しと値。表の行と、項目名・説明・入力欄を縦に並べる行） | `EvoFieldRow` | `manager/includes/field_row.class.inc.php`・`manager/media/style/common/field_row.tpl`・`field_row_stacked.tpl` | `manager-form-row.md` |
| 画面の本文に出す枠つきのメッセージ（成功 `.okmsg`・失敗 `.errmsg`。`<div class="okmsg">…</div>` の形） | 共通の CSS。色つきの文字だけのときは `.success`・`.warning`・`.fail`（言語ファイルの文の中も同じ） | `manager/media/style/common/theme-base.css` | `theme-variables.md`（`--okmsg-border-color`・`--color-error-bg`） |
| 更新ボタンと、保存後の行き先（次の作成・この画面・閉じる）の選択欄をつなげた 1 つのボタン | `EvoFormFlow::afterSaveSelect()`（`manager/includes/form_flow.class.inc.php`）を、`.actionButtons` の `li.primary` の中の `a` のすぐ後ろに出す。つなぎ目の形は `manager/media/style/common/src/buttons.css` |
| メニュー（右クリック・行のアイコン・ボタンを押して開く。popover。右上のユーザーのメニューもこれ。開閉・位置・キーボード・状態での項目の出し分け・表の行からの開き方） | `ContextMenu`（PHP。`addItem()` で 1 件、`addItems()` で `key`・`text`・`icon`・`separator` の配列（`DocumentMenu::items()`・`EvoElementList::menuItems()`）をまとめて足す。見出しは `addTitle()`。項目は `role="menuitem"`・`tabindex="-1"`。ボタンで開くメニューは `forButton()`・`addLink()`・`beginGroup()`・`addLabel()`・`buttonAttributes()`。横に開く子のメニューは `addSubmenu()`（1 段だけ）、1 つを選ぶ項目は `addChoice()`（`role="menuitemradio"`。押してもメニューは閉じない）。使っているのはユーザーのメニューの「テーマ」）・`EvoContextMenu`（JS。`bindRows()`・`open()`・`openItems()`（開くたびに項目が変わるメニュー。ファイルブラウザー）・`bindItemsButton()`（それをボタンで開く。スマートフォンの幅の「…」とタブの一覧）・`hide()`・`applyState()`。ボタンは `data-menu-button="<メニューの id>"` で開閉する。`header.inc.php` が `document-actions.js` より前に読み、`render()` も `<script>`・`<link>`（CSS）を、ヘッダーを通らないモジュールのときだけ出す。キー操作は ↑↓・Home・End・Enter・Space・Esc・Tab。`open()` の `opener` は閉じたときにフォーカスを戻す要素で（Esc・Tab・Enter のほか、フォーカスがメニューの中にあるまま閉じたときも）、`aria-expanded` を書き換えるのは `aria-haspopup` も持つメニューのボタンだけ。メニューキー・Shift+F10 かどうかは `isKeyboardContextMenu()` で見る。ツリー（`tree.php`）・一覧・右上のユーザーのメニュー・ファイルブラウザー（単独のページは `BrowserView::standalonePage()` が `context-menu.js` を読む）のメニューは、すべてこの部品。自前のメニューの表示・位置・閉じ方・キー操作を画面の中で作らない） | `manager/includes/controls/contextmenu.php`・`manager/media/script/context-menu.js`・`manager/media/style/common/context-menu.css` | `context-menu.js` の先頭のコメント・`theme-variables.md`（右クリックメニュー）・`manager-shell.md`（ヘッダー） |
| リソースの右クリックメニューの項目（ツリーと子リソースの一覧が同じ表から描く。権限・状態での出し分け） | `DocumentMenu`（PHP。項目の定義の表）・`EvoDocumentActions.applyMenuState()`（JS。状態での出し分け） | `manager/includes/controls/document_menu.class.php`・`manager/media/script/document-actions.js` | `manager-shell.md`（リソースの右クリックメニュー） |
| リソースのアイコン（種類の画像・重ねる印・薄くするか。ツリー・子リソースの一覧・検索結果が使う） | `ResourceIcon`（PHP） | `manager/includes/controls/resource_icon.class.php`・`manager/media/style/common/tree.css`（`.resource-icon`） | 先頭の docblock |
| サイドバーの区画と、切り替える縦の帯 | `ManagerSidebar`（PHP。項目の表）・`EvoSidebar`（JS。`show()`・`sync()`・狭い幅での `openDrawer()`・`closeDrawer()`） | `manager/includes/controls/manager_sidebar.class.php`・`manager/media/script/sidebar.js`・`manager/media/style/common/sidebar.css` | `manager-shell.md`（縦の帯とサイドバーの切り替え） |
| エレメントの木（種類 → カテゴリー → 名前） | `ElementTreeView`（PHP）・`EvoElementTree`（JS） | `manager/includes/controls/element_tree_view.class.php`・`manager/media/script/element-tree.js` | `manager-shell.md`（エレメントツリー） |
| コマンドパレット（リソース・エレメント・画面を名前で開く） | `CommandPalette`（PHP。候補）・`EvoCommandPalette`（JS。`open()`） | `manager/includes/controls/command_palette.class.php`・`manager/media/script/command-palette.js`・`manager/media/style/common/command-palette.css` | `manager-shell.md`（コマンドパレット） |
| ダッシュボードのグラフ（割合のドーナツ・日ごとの棒） | `ManagerDashboardChart`（PHP） | `manager/includes/controls/dashboard_chart.class.php`・`manager/media/style/common/dashboard.css` | `dashboard.md` |
| ダッシュボードのカード（登録・出し分け・テンプレートへの差し込み） | `ManagerDashboard`・`ManagerDashboardCards`（PHP） | `manager/includes/controls/dashboard.class.php`・`manager/includes/controls/dashboard_cards.class.php`・`manager/media/style/common/dashboard.css` | `dashboard.md` |
| 検索（条件での絞り込み・件数・抜粋・強調と、入力欄） | `ResourceSearch`・`ResourceSearchForm`（PHP） | `manager/includes/controls/resource_search.class.php`・`manager/includes/controls/resource_search_form.class.php`・`manager/media/script/resource-search.js`・`manager/media/style/common/search.css` | `manager-shell.md`（検索） |
| タブ | `WebFXTabPane` | `manager/media/script/tabpane.js`・`manager/media/style/common/src/tabs.css`（見出しの行）・`manager/media/style/common/tabs.css`（本体） | `tabpane.js` の先頭の docblock・`theme-variables.md`（タブ） |
| 2 つの内容の、項目ごとの差分（追加・削除の印） | `EvoRevisionDiff` | `manager/media/script/revision-diff.js`・`manager/media/style/common/revisions.css` | `revisions.md`（画面） |
| 開閉できる行の木（リソースツリー・エレメントツリー・ファイルのフォルダーツリー）。並びと見た目は `tree.css` で、ツリーを包む箱に `.tree-holder` を付ける（題名を「…」で縮めるなら `.is-trim-title` も）。開閉・選んだ見た目・行のクリックの振り分け・行を見せるスクロール・フォーカスとキー操作・読み上げの形（`role="tree"`・`treeitem`・`aria-current`）。行のドラッグは `EvoTreeDnd`、行の名前をその場で変える入力欄は `EvoTreeRename` | `EvoTree`・`EvoTreeDnd`・`EvoTreeRename` | `manager/media/script/evo-tree.js`・`manager/media/script/tree-dnd.js`・`manager/media/script/tree-rename.js` | 先頭の docblock（リソースツリーでの使い方は `manager-shell.md`） |
| 行の並べ替え（`data-sortable`） | `MODXSortable` | `manager/media/script/dragdrop-sort.js` | `dragdrop-sort.js` の先頭近くのコメント |
| 日付選び（`class="DatePicker"`） | `EvoDatePicker` | `manager/media/script/datepicker/datepicker.js`・`manager/media/script/datepicker/datepicker.css`（`loadDatePicker()` が読み込む） | 先頭のコメント |
| フォルダーのツリー（ファイルブラウザ）。行の HTML・子の取得・一覧との同期・ドロップでの移動。置き場所は、画面の中（ピッカー）かサイドバー（ファイルマネージャー） | `createTree()`・`createPaneTree()`・`attach()`（ES モジュール） | `manager/media/browser/evo/js/tree.js`・`manager/media/browser/evo/js/paneTree.js`・`manager/media/browser/evo/js/sidebarTree.js` | `manager-shell.md`（ファイルの区画） |
| ファイルピッカーを開く | `window.evoOpenFilePicker` | `manager/media/browser/evo-file-picker.js` | 先頭のコメント |
| パスワードの欄（表示の切り替え・自動生成・決まりの確かめ） | `EvoPasswordField` | `manager/media/script/password-field.js` | `password-policy.md` |
| 保存後の行き先・差し戻し先 | `EvoFormFlow` | `manager/includes/form_flow.class.inc.php` | 先頭の docblock |
| POST・AJAX への CSRF トークンの付与（画面で足さない）。リンク・ボタンの POST（`data-evo-post`）と、送る前の確認（`data-evo-confirm`。EvoDialog で確かめる） | `EvoCsrf` | `manager/media/script/csrf.js` | 先頭の docblock |
| 素の JS の共通の関数（`Evo.ready()`・`Evo.fetch()`・`Evo.escapeHtml()` など） | `Evo` | `manager/media/script/evo.js` | `jquery-migration.md`（`escapeHtml` は `evo.js` を見る） |

画面ごとの JS（`move-document.js`・`publish-draft.js`・`config-check.js` など）は、その画面のためのもので、ここには載せない。要素（テンプレート・チャンク・スニペットなど）の編集画面だけで共有している `element-category.js`・`element-readonly.js`・`element-manifest-view.js`（`EvoElement*`。「manifest.json の場所」を押したときの中身のダイアログ。6 画面すべてが読む）と `element-properties.js`（`EvoPropertyDefaults`。プロパティの表の「既定値に戻す」ボタンの出し分けと戻し（入力欄はテキスト・セレクト・ラジオ・チェックボックス）。表は `table.settings-table`、まとまりの見出しは `h3.settings-section` で、ユーザーごとの設定と同じ部品。行は PHP の `EvoElementPropertiesForm` が組む。ボタンの見た目は `forms.css` の `.evo-prop-reset`）も同じ扱いで、使い方は各ファイルの先頭の docblock を見る。

## 新しい部品を足すとき

1. **本当に新しい部品が要るか**を上の一覧で確かめる。一画面だけの部品は作らない（AGENTS.md の「既存パターンの評価と改善」）。作るなら、ほかの画面からも同じ呼び方で使える形にする
2. **JS** は `manager/media/script/<名前>.js` に 1 部品 1 ファイル。ファイル名は小文字のハイフンつなぎ（`evo-dialog.js`・`data-table.js` と同じ）。外から使う名前は `window.Evo<名前>` の 1 つだけにし、中は即時関数で閉じる。jQuery は使わない。シェルの画面遷移で同じ JS が読み直されるので、トップレベルは `var` か `window` への代入で定義し、全画面で読む部品は `if (!window.EvoX)` で 2 回目を何もしない形にする（`assets/docs/jquery-migration.md`・`assets/docs/manager-shell.md` の「組み立て」）。使い方（引数・戻り値）は先頭の docblock に書き、これを正本にする
3. **CSS** は `manager/media/style/common/<名前>.css`（小文字のハイフンつなぎ）に書き、`@layer evo-components` に入れる（テーマ・画面の規則に負けるように。`manager/media/style/common/forms.css` の先頭の説明）。色はテーマの変数（`assets/docs/theme-variables.md`）から選ぶ。余白は、部品の内側も含めて、既定値つきの `var(--space-2, 8px)` の形で読む（値は `assets/docs/theme-spacing.md` の表。この資料はブロックの縦の間が対象で、部品の内側の余白は対象外なので、値だけを借りる）。新しい変数は、テーマごとに変えたいときだけ足し、`theme-variables.md` に書く。JS の中に CSS を持たない。例外は 2 つ
    - テーマの CSS を通らない画面（ログイン・単独のページ）でも出す部品は、JS が CSS を足してよい（`EvoDialog`。`assets/docs/manager-dialog.md`）
    - テーマの規則に勝たせる必要があるときは、層の外に置く（`manager/media/style/common/selection-dock.css` の先頭のコメント・`theme-variables.md`）
4. **読み込み**は、CSS は `manager_theme_stylesheets()`（`manager/includes/helpers.php`）の一覧に足す。テーマより先に読めて、ヘッダを通らない単独のページにも効く。全画面で使う JS は `manager/actions/header.inc.php`、一部の画面だけで使う JS は、使う画面で読む。どちらも URL には `manager_asset()` で版を付ける（`assets/docs/manager-shell.md` の「JS・CSS の読み込みと版」）。`header.inc.php` が自分で読む CSS は、`shell.css`・`selection-dock.css`・`notice.css` の 3 つに限る
5. **置き場所**は `#mainPane` の中。body の直下に置くしかないとき（シェルが `#mainPane` を差し替えても残す、など）だけ、`manager/media/style/common/shell.css` の body 直下の規則の例外に足し、理由をコメントと `manager-shell.md` に書く
6. **文言**は言語ファイル（日本語と英語）に置き、`js_literal(lang(...))` で JS へ渡す。書き方は `assets/docs/ui-wording.md`
7. **出力のエスケープ**は出す直前で、部品が持つ（呼び出し側に任せない）。文字として受ける引数は部品がエスケープする。HTML を受ける引数は、呼び出し側でのエスケープが要ることを docblock に書く（`EvoDialog` の `message`）
8. **読み上げとキーボード**: 状態の知らせは `role="status"` の領域（急ぎは `role="alert"`）、閉じるボタンには `aria-label`。Esc・フォーカスの扱いは `EvoDialog` にそろえる。動きは `prefers-reduced-motion` で止める
9. **資料**: docblock に収まらない使い分け・決まりがあるときだけ、`assets/docs/<名前>.md` を作り（使い分け・決まり・置き場所）、この資料の一覧と AGENTS.md の「ドキュメントマップ」に足す。収まるときは docblock を正本にして、この資料の一覧に足す
10. **シェルの中と外**で確かめる（シェルの部分の応答・モーダル・単独のページ）。ファイルピッカーの単独のページは `header.inc.php` を通らず、読むのは `manager/media/browser/evo/lib/BrowserView.php` の `standalonePage()` に並べたものだけ（`shell.css` のほか `evo.js`・`csrf.js`・`evo-notice.js` なども無い）

## 今の部品で、決まりとそろっていないもの

- `EvoDatePicker` の CSS（`manager/media/script/datepicker/datepicker.css`）は JS の隣にあり、`@layer evo-components` に入っていない（上の 3.）
