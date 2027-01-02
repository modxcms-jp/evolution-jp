# 管理画面のシェル

管理画面は、ヘッダー・ツリー・本文を 1 つのページに描く「シェル」でできている。frameset は使わない（AGENTS.md の移行ルール）。
この文書は、シェルの組み立てと、frameset 時代のコードのために残している互換の名前の決まりを書く。画面の JS から別の画面へ移る書き方は `jquery-migration.md` の「画面の JS から別の画面へ移る」を正本とする。

## 組み立て

| 部品 | 描く場所 | ルート要素 |
| --- | --- | --- |
| ヘッダー | `manager/frames/menu.php`（動きは `manager/media/script/shell-menu.js`） | `<header id="topMenu">` |
| 縦の帯 | `manager/frames/activity_bar.php`（項目は `ManagerSidebar::items()`。動きは `manager/media/script/sidebar.js`） | `<nav id="evoActivityBar">` |
| サイドバー | `header.inc.php` | `<div id="evoSidebar">`（中に区画を置く） |
| エレメントの区画 | `manager/frames/elements.php`（行は `manager/frames/element_nodes.php`。動きは `manager/media/script/element-tree.js`） | `<section id="elementPane">` |
| モジュールの区画 | `manager/frames/modules.php` | `<section id="modulePane">` |
| ツリー | `manager/frames/tree.php`（行は `manager/frames/nodes.php`。問い合わせと HTML は `manager/includes/controls/resource_tree_view.class.php` の `ResourceTreeView`） | `<aside id="treePane">` |
| 本文 | 各アクション | `<main id="mainPane">`（`header.inc.php` が開き、`footer.inc.php` が閉じる） |

- `manager/actions/header.inc.php` が、ヘッダー・縦の帯・ツリー・エレメントの区画・モジュールの区画を部品として読み込み、本文の前に描く。`?chromeless=1` の画面と QuickManager の埋め込みでは、これらの部品を描かない（body に `evo-shell` が付かない）。
- 左の欄の幅・開閉・「細くする」設定・本文との境目の線は、サイドバー `#evoSidebar` が受け持つ。縦のスクロールは、中の区画（`data-sidebar-view` を持つ直下の要素）がする。部品の読み直しは区画だけを差し替え、`#evoSidebar` は残る。
- ヘッダーの JS に渡す文言は、`#topMenu` の `data-menu-text`（JSON）に出す。`shell-menu.js` はページを読んだときに 1 回だけ動く。
- 画面の移動は `manager/media/script/shell.js`（`EvoShell`）が受け持つ。`X-Evo-Shell: 1` を付けて要求し、`#mainPane` だけを差し替える（応答は `X-Evo-Pane: 1` の断片）。
- 完全な HTML（`<html>`）を返す画面（外部のモジュールなど。`a=112`）は、`replaceDocument()` が文書ごと差し替える。GET で画面を移るときは `pushState` で応答先の URL を積み、直前の管理画面の項目を残す（リダイレクトしない POST・戻る／進むでは `replaceState`）。差し替えると `document.open()` で window のリスナーが消えるので、`popstate` を受け、URL（ハッシュを除く）が変わったら `location.reload()` する。戻るでその URL の管理画面を読み直し、進むでは読み直した管理画面のシェルが `navigate()` で取り直す。どちらもモジュールは 1 回だけ動く。断片を返すモジュール（同梱の docmanager など）はシェルの中に出る。ただし、モジュールの画面を全体で読み込んだあと（F5、モジュールの中でリンク・フォームで移ってから戻ったとき）の「戻る」では、読み込んだ画面に `popstate` のリスナーが無いので、URL だけが変わって管理画面に戻らない（F5 で戻る）。
- 差し替えた断片の `<script>` を実行し終わるまで、`#mainPane`（シェルのモーダルでは `#evoShellModalBody`）に `evo-pane-pending` を付けて隠し、マウスのクリックも受け付けない（`opacity: 0` と `pointer-events: none`）。`src` のある `<script>` の読み込みを待つ間に、タブの組み立てなど JS で整える前の HTML が一瞬描かれるのと、リスナーの登録前に押したボタンが何も起こさないのを防ぐ。非同期で後から整う部品（TinyMCE の初期化など）は待たない。
- シェルのモーダル（`#evoShellModalOverlay`）は、Esc・×・背景のクリックで閉じ、閉じたら開く前にフォーカスのあった要素へ戻す。開いている間は背後（`#topMenu`・`#evoActivityBar`・`#evoSidebar`・`#mainPane`・`#evoTreeResizer`・本文のエディタの `.tox-tinymce-aux`）を `inert` にし、画面が自分でフォーカスを移さなければモーダルへ移す。Esc は document で受けるので、モーダルの中の部品が先に受けて `preventDefault()` した Esc では閉じない（ファイルブラウザは、印があるときの Esc で印だけを外す）。部品の中だけで閉じる Esc（`EvoDialog`・ファイルブラウザのダイアログ）は `stopPropagation()` で止める
- 大きさと、閉じる前の確認は、差し込む断片のフォームの属性で選ぶ（次の「モーダルで開く画面」）。属性の無いモーダルの大きさと閉じ方は、上のとおり
- 断片の中の `<script>` は、画面を訪れるたびに実行し直す（ページ専用の初期化のため）。`<script src>` は、同じタグが今の文書に残っていれば読まない。
- 1 回だけ動かしたいスクリプトは、次のどちらかにする。
  - 自前のスクリプト: スクリプト自身が確かめて、2 回目は何もしない（例: `if (!window.EvoDataTable)`。`data-table.js`・`mcpuk-picker.js`）。
  - 手を入れられない外部のライブラリの本体: `data-shell-once="<本体が作るグローバル変数の名前>"` を付ける（例: `<script src="…/tinymce.min.js?…" data-shell-once="tinymce">`。TinyMCE 7 は `ScriptFactory::scriptTag()` の第 2 引数）。読めてその変数が出来たら、変数がそのままのあいだは、シェルの中で画面を移っても読み直さない。読めなかったとき（変数が出来ないとき）や、別のスクリプトが同じ名前の変数を作り直したときは、次に訪れたときにまた読む。
  - `data-shell-once` を付けてよいのは、読んだときに画面の要素に触らず、定義と窓への登録だけをするもの。画面の要素を拾って初期化するスクリプトに付けると、2 回目からの訪問で初期化されない。
- ヘッダーとツリーの読み直しは `EvoShell.reloadMenu()` / `EvoShell.reloadTree()`。`index.php?a=1&f=menu|tree|activity_bar|modules` を断片として取り直し、部品のルート要素ごと差し替える。部品の中の `<script>` だけが実行し直される。
- ツリーの JS は 4 つ（`manager/media/script/`）。開閉・選択・行のクリックの振り分け・キー操作は `evo-tree.js`（`EvoTree.create(rules)`）、ドラッグの動きは `tree-dnd.js`（`EvoTreeDnd.bind(rules)`）、名前の入力欄の動きは `tree-rename.js`（`EvoTreeRename.start(rules)`）で、どれも行が何を表すかを知らない。要求・行を押したときの画面・ツリーの上のボタン・本文との連動など、リソースの決まりは `resource-tree.js`。`tree.php` が `#treePane` の前で読むので、ページを読んだときに 1 回だけ動く。`tree.php` に残る JS は、最後の `EvoResourceTree.init()` の 1 行で、ツリーの部品を読み直したときもここで合わせ直す。文言・アイコンの URL・権限は、`tree.php` が `#treePane` の `data-tree-config`（JSON）で渡す。`window.tree` は、ツリーのイベント（`events-and-plugins.md` の「リソースツリーのイベント」）で出した `<script>` からも使える。
- ツリーの行の値（番号・親・題名・公開状態・押したときに開く画面など）は、行の要素 `#node<ID>` の `data-*` 属性にある。行には `onclick` を書かず、クリック・右クリック・キーは `#treePane` で受けて振り分ける（リソースの行は `evo-tree.js`、ほかの行とボタンは `resource-tree.js` の `onTreeClick()`）。ツリーの上のボタンは `data-tree-action="<名前>"` で、動きは `resource-tree.js` の `treeActions` の表に書く。
- キー操作と読み上げ。ツリーは `role="tree"`（`tree.php` の、サイト名の行と `#treeRoot` を包む要素。名前は言語の文言 `resource_tree`）、行は `role="treeitem"`、子の入れ物は `role="group"` で、サイト名の行が深さ 1（いつも開いている）。深さは、行と子の入れ物の入れ子（`aria-owns`）からブラウザーが決める（`aria-level` は書かない）。開いているかは `aria-expanded`。本文に開いている文書（`paneDocument()`）の行だけに `aria-current="page"` を付け、選んだ見た目（`treeNodeSelected`）は読み上げに出さない。キーの割り当ては `evo-tree.js` の先頭の説明を正とする。
  - 矢印キーではフォーカスだけが動き、Enter・Space で行を押したのと同じになる。開いたあとも、フォーカスはツリーに残る。閉じたフォルダーで右を押すと開き、子を読み込むあいだはフォーカスを動かさない（もう一度右で最初の子へ）。
  - Tab で止まる行は 1 つ（`tabindex="0"`。ほかは `-1`）。初めはサイト名の行で、フォーカスがツリーの外にあるときに行を選ぶと（本文の画面の移動など）、その行になる。描き直し・ドラッグ・閉じたあとも、同じ行（無ければ見えている親）に残し、「残り N 件を表示」を読み込んだら増えた最初の行へ移す。ツリーの部品ごと読み直したとき（メニューの項目の処理の応答の `refresh=tree` など、どの読み直しでも）は、フォーカスのあった行が置き換えで消えて body に落ちていれば、同じ行へ戻す。行が残ったままフォーカスが外れていたとき（本文の空いた所を押した、など）は戻さない。
  - 文字キーでの頭出しと `*` は入れない（Firefox の拡張 Vimium などが、入力欄の外の文字キーを使う）。修飾キーと一緒なら何もしない。F2 は名前の変更に使う（`EvoTreeRename.bindKey()`）。
  - メニューキー・Shift+F10 は、ブラウザーが出す `contextmenu`（見分けは `EvoContextMenu.isKeyboardContextMenu()`）を受け、名前の下にメニューを出す。行を `opener` に渡すので、Esc・Tab・項目の実行で閉じるとその行へ戻る。
  - マウスで押した行にもフォーカスを移す（ドラッグできる行では、Firefox が押し下げで移さないことがある）。ツリーの空いた所を押したときは、Tab で止まる行へ移し、続けて矢印キーで操作できる（ボタンの帯と、プラグインが足したリンク・欄を除く）。枠は `:focus-visible` のときだけ、行の帯の内側に出す（`tree.css`。色は `--button-focus-ring-color`）。
  - 行の画像は `alt=""` で、名前に入れない。押すとメニューを出すアイコンは、説明（`title`）が名前に入らないように `aria-hidden="true"` も付ける。サイト名の行の画像（テーマの `tree_showtree`。alt が無い）は `<span aria-hidden="true">` で包む（名前の `span` は `aria-hidden` の無いもの）。開閉の印（`.tree-toggle`）も `aria-hidden` の `span` で、押すと開閉するが、button にはしない（キーでは行の左右で開閉する）。
- 保存後の読み直しの受け口は `EvoShell.refresh(target)` 1 つ。processor が戻り先の URL に付ける `refresh` を、画面の移動のとき `shell.js` が読んで呼ぶ。`target` の値と意味は `manager/includes/form_flow.class.inc.php` の docblock を正とする（`page` は管理画面のトップ（`index.php`）を読み直す。`reload` は戻り先の画面を、断片を差し込まずに `refresh` を除いた URL で管理画面ごと読み直す。モーダルの中の保存なら今のページの URL（管理画面の URL の名前が変わって今の URL が開けないときは、応答の URL）。`<head>` に出るプラグインの出力（`OnManagerMainFrameHeaderHTMLBlock`）を反映するため、プラグインの保存・削除・複製に付く。自分のユーザー設定の保存（プロフィールと、自分のユーザー編集）にも、テーマ・言語・帯の位置などを反映するために付く。reload だけは、応答の差し込みの前に `request()` が見る。保存した画面で応答を受けたとき（未保存の印を消して、確認なしで読み直す）と、モーダルの中の保存（印を残す）は、その場で読み直す。応答が届く前に、あとから別の画面の移動を始めていたときは、すぐには読み直さず印だけ立て、最後の移動の応答が届いたところで、その移動先を読み直す（移動がすでに終わっていれば、今の画面を読み直す）。この 2 つは未保存の印を残すので、入力中なら beforeunload の確認が出る。どれも `refresh` と `#` を除いた URL。画面の script が `EvoShell.refresh('reload')` を直接呼んだときも、今の画面を印を残して読み直す。読み直した画面で知らせを出すので、`reload` の応答は知らせを読まない）。画面の script から `EvoShell.refresh()` を直接呼ぶ使い方もある（`refresh_site.dynamic.php`、`wait.static.php`）。全体の読み込み（再読み込み・URL の直打ち）では `refresh` を読まない。シェルの画面でなければ（`chromeless`・QuickManager）何もしない。
- リソースの保存（`manager/processors/document/save_resource.processor.php`）は、ツリーの見た目が変わるときだけ戻り先に `refresh=tree` を付ける。新しいリソースはいつも付ける。更新では、保存の前と、`OnDocFormSave` まで終えたあとに `ResourceTree::nodeState()`（`manager/includes/controls/resource_tree.class.php`）を DB から読み、違えば付ける。比べるのは次の 3 つ。
  - `site_content` の行から、ツリーに出ない列（`ResourceTree::UNSHOWN_COLUMNS`）を除いたもの。出る列を並べるのではなく出ない列を決めているので、表に無い列（あとから足した列も）は、変われば読み直す。ツリー（`ResourceTreeView`・`tree.php`・`resource-tree.js`）に新しく出す列がこの表にあれば、表から外す。場面によって出る列は `nodeState()` が戻す（`content` はウェブリンクのリンク先、`editedon` は `resource_tree_node_name` で名前にしているとき）
  - 文書グループ
  - 同じ親の文書の ID を、ツリーの並べ方で並べたもの。並べ方の正本は `ResourceTree::orderBy()` で、ツリーの描画（`ResourceTreeView`）と同じものを使う。`editedon` は保存のたびに変わるので行では比べず、並びに効いたか（更新日時順のとき、並べ替えの値が同じ兄弟の中で前へ出たとき）をこの順で見る
- 保存でツリーを読み直さない（拾わない）のは次のとき。プラグインが `OnManagerNodePrerender`・`OnManagerNodeRender` で、ツリーに出ない値（説明・テンプレート・テンプレート変数の値・ほかの表の値など）を行に出しているとき。プラグインが `OnDocFormSave` でほかの文書の値（兄弟の題名など）を変えたとき（同じ親の中の並びが変わる分は、兄弟の順で拾う）。子を持つのにフォルダになっていない親（取り込みなどで食い違ったデータ）が、子の保存でフォルダに変わるとき
- 削除・復元・移動・複製・公開・非公開・一括の変更・下書きの処理は、いつも `refresh=tree` を付ける（`ChildDocumentListState::returnUrl()` は既定で付ける）
- `a=1&f=menu|tree|activity_bar|modules` を全体の読み込みで開くと（URL の直打ち・古いブックマーク）、管理画面のトップへ移る。部品は単独のページとしては出さない。
- `a=1&f=nodes`（`manager/frames/nodes.php`）はツリーのノードの断片で、`resource-tree.js` が取りに行く。フォルダーの子（`parent`）と続き（`offset`）は GET、根の描き直しは POST。根の描き直しは、開いているフォルダーの ID（`opened`。カンマ区切り）・並べ替え・ゴミ箱の開閉を同じ要求に載せ、サーバーはセッションに覚えてから描く。`savestateonly=1` を付けると、覚えるだけで描かない。
- フォルダーが開いているかは、行（`.tree-row`）の `aria-expanded` だけが持つ。JS に写しを持たず、保存する ID はその場で行から集める（`EvoTree` の `openNodes()`）。子の入れ物 `#c<ID>` は、ノードの直下で `aria-expanded="false"` の行の後ろにあるとき、`tree.css` の部品の規則が隠す（`#treeRoot` の外に置いたツリーでも効く）。
  - 覚えるのは、ツリーに今ある行の開閉。閉じたフォルダーの中は、画面を読み直すと行が無くなるので、次に開いたとき閉じた形で出る。
  - 根を描き終えるまでは、開閉を保存しない（空で上書きすると、覚えてある開閉が消える）。描き終えたかは、根の応答の終わりに付く印（`ResourceTreeView::rootMark()` の `data-tree-state`。並び `data-sort` とゴミ箱の件数 `data-trash` も持つ）で見る。描き終える前に描き直すときは `opened` を付けず、セッションの開閉で描く。
  - 根の応答を待つあいだに開閉されたら、届いた行は使わずに、今の開閉で取り直す（`loadTreeRoot()`）。取り直すときは、描くための値（すべて展開の `expandAll`・続きの件数の `shown`）と今の開閉を送り、並べ替え・ゴミ箱の開閉は送り直さない（サーバーが最初の要求で覚えている）。あとの要求の行を描いたあとに届いた前の要求の応答は、描かない（描いたあとの処理は、今の行で行う）。すべて展開を待つあいだに、あとの根の描き直しが先に描かれたときは、すべて展開は取りやめになる。
  - 「すべて折りたたむ」は、根を描いてあれば、描き直さずにその場で閉じて保存する。
- 本文で開いている文書をツリーで選ぶ。`#mainPane` の中の要素に `data-tree-document="<文書の ID>"` と `data-tree-parents="<根から順の親の ID をカンマで>"` を付けると、`resource-tree.js` の `revealPaneDocument()` が、閉じている親のフォルダを根の側から順に開き（開閉状態も保存する）、その文書のノードを選んで、ツリーの中で見えるところまでスクロールする。リソース一覧から開いたときや URL を直接開いたときのため。呼ぶのは、シェルでの画面の移動（`evoshell:load`）・全体の読み込み・ツリーの読み直し（`restoreTree()`。保存のあとも通る）のとき。並べ替え・削除済みの表示の切り替え・すべて展開では、親を開かずに見えていれば選ぶだけ。すべて折りたたむときは選び直さない。今付けているのは文書の編集画面（`manager/actions/document/mutate_content/_template.tpl` の form。値は `functions.php` の `tree_document_attr()`）。文書が直接の親の中の「残り N 件を表示」で省かれているときは、続きを自動では読み込まず、その行を選んだ見た目にして、この中にあることだけを示す（数千件のフォルダでツリーを重くしないため。続きを読むかは利用者が決める）。利用者がその行を押して続きを読み込んだら、文書が出てくれば文書を、まだ先なら新しい「残り」の行を選び直す。続きの行は、フォルダを開くときと同じ動き（`EvoTree` の `replaceRow()`。動きを減らす設定では動かさない）で広げ、動き終わってからフォルダの箱の直下へ並べ直して選び直す。親がツリーに無いとき（権限で見えない）は、そこで止める。
- 開いているリソースのフォルダだけを開く切り替え（`#treeAutoCollapse`。アイコンは `style('auto_collapse_tree')`、`common/images/icons/tree_focus.svg`）。既定はオンで、ブラウザーの保存領域（`evo.tree.autoCollapse`。オンは `1`、オフは `0`）にブラウザーごとに覚える（値が無ければオン。読み書きは `try/catch`。使えなくてもツリーを読み直すまでは効く）。状態は `aria-pressed` を正とし、`syncTreeAutoCollapse()` がツリーを描いたときに保存領域から戻す。オンのときは、`revealPaneDocument()` が親を開き終えたあと（画面の移動・全体の読み込み・`restoreTree()` のあと）に `collapseTreeToDocument()` が、開いている文書の親（根まで）と文書自身（フォルダのとき）を残して、ほかのフォルダを閉じる。見えているいちばん外側のフォルダだけを動かして閉じ（`EvoTree` の `close()`）、中は動かさず閉じた状態にして、開閉の状態を 1 回保存し（`saveFolderState()`）、閉じ終えたら今選ばれている行を見せ直す（選び直しはしない）。閉じるのは、親がすべて開いていて、親が 1 つ以上ある（根直下の文書は、その行がある）ときだけ。文書の行が「残り N 件を表示」で省かれていても、親が開けていれば閉じ、省略の行を見せる。リソースの画面でないとき、親がツリーに無いとき、根直下の文書の行が無いときは何もしない（手で開いたフォルダは、次にリソースの画面へ移るまで閉じない）。オンにした瞬間は `revealPaneDocument()` を呼んで今のリソースに合わせ、オフにしても開閉は変えない。
- ドラッグでの移動・並べ替え。行をつかんで別の行の上に落とすと、そのリソースの子にする（子のないページでも同じ）。サイト名の行と、ツリーの下の空いた場所は、ルートへの移動。ツリーの並びが `menuindex` のときは、行の間に落とすとその位置へ入れる（同じ親の中でも、別の親の間でも）。
  - 分担: つかむ・印（`is-drop-into`・`is-drop-before`・`is-drop-after`）・行を避けさせる・閉じたフォルダーの上で 700 ミリ秒待って開く・端での縦の送りは `manager/media/script/tree-dnd.js`（`EvoTreeDnd.bind(rules)`）。どの行を動かせるか・どこに落とせるか・落としたあとの処理は、`resource-tree.js` の `resourceTreeDragRules`。リスナーは `document` に 1 回だけ登録し、`draggable` は押した瞬間に付けて離したら外すので、行の HTML（`ResourceTreeView`）には足さない。
  - つかめないのは、`move_document` などが無い利用者（`can('document.move')`）、移動先・親・リンク先を選ぶ画面のあいだ（`tree.ca`）、ゴミ箱の行、権限の外の行。落とせないのは、自分と子孫・今の親・ゴミ箱の行・権限の外の行。権限の外の印は、`ResourceTreeView` が `.tree-row` に付ける `is-out-of-scope`（文書グループで届かない、許可するリソースの範囲の外）。最後の確かめはサーバーが行う。
  - 行の間: 行の縦の上 4 分の 1 は前、下 4 分の 1 は後ろ、真ん中は「その子にする」（`resource-tree.js` の `treeGapTarget()`）。並びは、`ResourceTreeView::rootMark()` がツリーの根に付ける印の `data-sort`（`ResourceTree::sortKey()`）で見る。`menuindex` 以外の並びでは、行の全体が「その子にする」になる。
    - 開いているフォルダーの下側は、最初の子の前。開いているフォルダーが並びの最後にあるとき、その後ろへは閉じてから落とす。
    - 続きを読み込む形のフォルダーでは、フォルダーはフォルダーどうし、ページはページどうしの間だけに入る（境目に `ResourceTreeView` が `data-tree-split` を付ける。フォルダーの行は `.tree-row` の `is-folder` で見分け、子の無いフォルダーにも付く。境目をまたぐと、番号の順と画面の並びが合わない）。
    - プラグインが行の HTML を替えて `.tree-row` が無くなった行は、落とす先にならない。その行の前後の線も、線を付ける行が無ければ出ない。
    - 見せ方: 線の上下の 3 行ずつを `transform` で避けさせ（線に近い行から 5px・3.3px・1.7px。140 ミリ秒）、開いた隙間に線を引く。行の高さと並びは変えない。どの行を指しているかは、避ける前の位置で判定する（避けた位置で判定すると、境目で揺れ続ける）。`prefers-reduced-motion` では避けずに線だけを引く。量と時間は `tree.css` の `--tree-drop-shift`・`--tree-drop-time`、行の数は `tree-dnd.js` の `SHIFT_ROWS`。
    - 移したあと、入った行を短く目立たせる（`is-placed`。「その子にする」と「元に戻す」も同じ）。
  - 置く処理は a=146（`manager/processors/document/place_document.processor.php`）。POST の `id`・`parent`・`from`（ツリーに見えていた今の親）を受け、行の間のときは `ref`（隣の行）・`side`（`before`・`after`）・`sort`（画面の並び）も受けて、JSON（`ok`・`message`・`undo`・`warning`・`reload`）を返す。断ったときも HTTP 200 で `ok: false`。今の親が `from` と違う（ほかの人が先に動かした）とき・移動先が完全に削除されているとき・隣の行の親が変わっているとき・`sort` がサーバーの並びと違う（別のタブで並びを変えた）ときは `reload: true` で断り、ツリーを取り直させる。ほかの人が投稿画面で開いているリソースは断る。
  - 並び順の番号は `evo()->doc->placeBeside()` が書く。計算は `EvoSiblingOrder`（`manager/includes/sibling_order.class.inc.php`）で、動かしたリソースを隣の番号 + 1 にし、重なる兄弟だけを必要な分ずらす。同じ番号の兄弟は、同じ番号のまま一緒にずらす（番号を全部 0 にして日付順に並べるサイトで、動かしていないページの並びが変わらない）。権限・文書グループ・ゴミ箱で見えない兄弟も計算に含める。兄弟の `editedon`・`editedby` は変えない。別の親へ移したあとで位置だけを決められなかったときは、移動の成功として扱い（「元に戻す」も出す）、末尾に入ったことを知らせに添える。
  - 公開側の URL が変わったら、知らせに添える。落とした先に初めて子ができたとき・元の親に子がなくなったときは、その親の URL も末尾が変わるので、名前を出す。比べるのは `evo()->doc->urlPaths()` で、`OnMakeUrl` のプラグインが作る URL の変化は知らせない。
  - 本文: 動かしたリソース・元の親・新しい親の、投稿画面（a=27）・情報（a=3）・一覧（a=120）だけを取り直す（`EvoShell.reloadPane()`）。ほかの画面は触らない。次のときは取り直さない。
    - 画面の移動・保存の応答を待っているとき（`EvoShell.isPaneLoading()`）。取り直すと、その結果を捨ててしまう。
    - 書きかけのとき（`EvoShell.isPaneDirty()`）。取り直しの応答を待つあいだに入力が始まったときも、差し替えない。
  - 投稿画面の欄は、取り直すかどうかに関わらず、先に応答の値へ合わせる（`manager/media/script/document-form.js`）。`resource-tree.js` が `document` に出すイベント `evotree:placed` を受け、その場で合わせ終える（`await` や `setTimeout` を挟むと、待たせてある保存が古い値のまま送られる）。`detail` は `{id, from, to, parentTitle, path, menuindex, isfolder}`（`path` は根から新しい親までの ID。ツリーに無ければ `null`）。ツリーは、本文にどの画面が開いているかを見ない。動かしたリソースなら親・親の表示名・並び順、並べ替えで番号がずれた兄弟なら並び順、元の親・新しい親なら `isfolder`。古い値のまま保存すると、元の場所やフォルダーの状態へ戻るため。未保存の印（`documentDirty`）は変えない。値は a=146・a=145 の JSON が持つ（`EvoDocumentUndo::placement()`）。
  - 応答を待つあいだに本文で押した保存は、欄を合わせ終えてから送る（`EvoShell.holdSubmit()`）。動かせなかったときも、欄をそのままにして送る。
  - 動かすリソースそのものを投稿画面で書きかけのときは、動かさずに知らせる。
  - ツリーからの操作と、変更履歴のタブの読み込み・復元・削除（`ManagerAPI::PANE_KEEPING_ACTIONS`。a=145〜148・154・155。システム設定のモーダルの a=17・30・118 も同じ）は、`active_users` の行を置き換えず、`lasthit` だけを進める（`ManagerAPI::recordActiveUser()`）。置き換えると、本文で編集しているリソースの編集中の印が消える。画面を移らない操作を足したら、この一覧にも足す。
  - 画面を開けずに断ったとき（編集中・権限が無いなど）は、`dumpError()` がその人の行を開こうとする前に戻す（`ManagerAPI::restoreActiveUser()`）。残すと、断られた人が編集中に数えられ、先に開いている人が復元や開き直しを断られる。
  - 分かっている限界
    - ツリーの文字は、ドラッグでは選べない（コピーは投稿画面から）。
    - 番号がずれた兄弟を、ほかの人が投稿画面で開いていると、その人の保存で番号が前の値に戻ることがある。
    - 2 人が同時に同じフォルダーを並べ替えると、あとの操作が古い番号で計算することがある。
- **名前の変更**: ツリーの行で F2 を押すか、選んでいる行の名前をクリックするか、右クリックの「名前を変更」を選ぶと、名前の場所が入力欄になる。Enter か欄の外のクリックで保存し、Esc で取りやめる。空か同じ名前なら何も送らない。
  - F2 の対象は、フォーカスのある行。フォーカスがツリーにも本文にもないときは、選んでいる行（本文で開いているリソース）。本文の欄にフォーカスがあるとき・ダイアログやモーダルを開いているときは何もしない。
  - クリックで始まるのは、本文がそのリソースの画面（概要・編集・子リソースの一覧）で、行が選ばれているときだけ。ほかの行のクリックは開くだけで、ダブルクリックでも始まらない。Enter・Space、ゴミ箱の中のリソース、名前を変えられない利用者・設定では、今までどおり開く（`resource-tree.js` の `isRenameClick()`）。
  - 変える項目は、ツリーに表示している名前の元の列（設定 `resource_tree_node_name`）。決めるのは `ResourceTree::renameField()` の 1 か所で、メニュータイトルが空の行は題名、日付を表示する設定では変えられない（項目も出ない）。
  - 処理は a=147（`manager/processors/document/rename_document.processor.php`）。GET で変える項目と保存されている値を返し、POST（`op=save`・`id`・`field`・`value`）で保存する。応答は JSON（`ok`・`message`・`warning`・`reload`）。権限は `ManagerAPI::canChangeDocumentContent()`（編集画面を開いて保存できる利用者と同じ条件）。ほかの人が編集中・ゴミ箱の中のリソースも断る。
  - 保存は `DocAPI::rename()`。整形・エイリアスの重複の確かめ・イベントは編集画面の保存と同じ（`events-and-plugins.md` の「ツリーでの名前の変更で動くイベント」）。
  - 本文がそのリソースか親の画面なら取り直す。取り直さないときのために、投稿画面の欄を先に合わせる（イベント `evotree:renamed`。`detail` は `{id, fields}`。プラグインが親を変えたときは `evotree:placed` も。`document-form.js`）。応答を待つあいだに押した保存は、そのあとに送る。投稿画面で書きかけのときは、名前の変更を始めずに知らせる。「元に戻す」は付けない（もう一度変えれば戻せる）。
- ツリーの取り直しは 2 通り。`restoreTree()` は、本文で開いている文書の親を開き、切り替え（`#treeAutoCollapse`）がオンならほかのフォルダを閉じる。`refreshTreeInPlace()` は、開いているフォルダ・縦のスクロール・選んでいる行・「残り N 件を表示」で出した行を残したまま取り直す（ドラッグのあと）。続きの行は、`a=1&f=nodes` の `shown=<親の ID>:<件数>|…` で件数を渡す。`EvoShell.reloadPane()` で本文を取り直したとき（`evoshell:load` の `detail.reloaded` が `true`）も、フォルダの開閉を変えない。
- 「リソースツリーを展開」（`#treeExpand`）と「リソースツリーを縮小」（`#treeCollapse`）は 1 つ分の場所で出し分ける（それぞれを包む `<td>` の `hidden`。`<a>` の `display` をテーマが決めていても両方出ない）。見えているフォルダが 1 つでも開いていれば後者、全部閉じていれば前者だけを見せる。`syncTreeToggleAll()` が、開閉のたび（`EvoTree` の `changed`。自動の折りたたみも通る）と根を描いたときに表示を合わせる。どちらの id と `expandTree()`・`collapseTree()` も、外部の拡張やテーマの CSS が参照しうるので残す。ツリーの上のボタンは 10 個（権限で減る）で既定の幅に収まる。
- ツリー上部のボタンの並びは `.tree-toolbar` が包む（`#treeMenu` と `#floater`）。`#treePane`（スクロールする箱）の上端に `position: sticky; top: 0` で貼り付き、並べ替えの小窓 `#floater` の位置の基準になる（`top: 100%` で並びの直下に出す）。背景はテーマの `.treeframebody` から引き継ぐ（`background: inherit`）。`.treeframebody` が透明・半透明のテーマは、下のツリーが透けて読めなくならないよう、テーマ側で `.tree-toolbar` の背景を上書きする（例: SakuraFlow・AromaHop は、ツリーの地に近い半透明の色を重ね、`backdrop-filter` でぼかす）。下の境界線は、既定では `--color-border-default` の 1px の線。テーマが帯の `box-shadow` を上書きして別の作りにしてよい（例: SakuraFlow は `#topMenu` と同じく、白い光の筋とやわらかい影）。規則は `manager/media/style/common/shell.css`。
- 右上の操作ボタン（`#actions`）は、ふだんは見出し（`h1`）の行の右に固定する。見出しの文字とボタンの列が 1 行に並ばないときは、`shell.js` の `syncActions()` が `#mainPane` に `is-actions-below` を付け、ボタンの列を見出しの下の行に移す（`position: sticky`。スクロールしても上に残る）。画面の幅の境目ではなく、文字とボタンの実際の幅を測って決めるので、画面ごと・テーマごとの指定は要らない。このときタブの行は、ボタンの列の高さ（`--shell-actions-height`）の分だけ下に貼り付く。`h1` の直後に `#actions` を置く決まり（`theme-spacing.md`）を前提にしている。スマートフォンの幅では別の並べ方にする（`manager-narrow.md` の「スマートフォンの幅の見出しと操作ボタン」）
- 本文のタブの行（`tabpane.js` の `.tab-row`。入れ子のタブは外側だけ）は、`#mainPane` の上端に `position: sticky` で貼り付く（スマートフォンの幅では貼り付けない。`manager-narrow.md` の「スマートフォンの幅のタブ」）。上の余白（`--shell-main-padding`）の分だけ上に寄せる。背景は `shell.js` の `copyPageBackground()` が body の背景の計算値を `--shell-page-bg-*` に写したものを `background-attachment: fixed` で塗り、地の模様とつなげる。行の下端には本体の上の枠（`--tab-page-border-top`）と同じ線を `::after` で引き、本体と一緒に流れないようにする。貼り付いているあいだは `shell.js` が `is-stuck` を付け、右上に固定した `#actions` の幅（`--shell-actions-width`。ResizeObserver で測る）の分だけ行の右を空けてタブを折り返す（ボタンの列が見出しの下にあるときは、下の項のとおり）。タブの行と `#mainPane` の間の要素に背景色や `overflow` を付けると、地と色が合わない・貼り付かなくなる。規則は `manager/media/style/common/shell.css`。

- ツリーの幅は `--shell-tree-width`（既定は header.inc.php が設定 `manager_tree_width`、無ければ 260px で出す）。ツリーの欄（サイドバー）と本文の境目のつまみ（`#evoTreeResizer`。header.inc.php が body の直下に出し、shell.js の `initTreeResizer()` が動かす）をドラッグすると、ツリーの上のボタンの並びが切れない幅（テーマで違う。160px より狭くはしない）から画面の幅の半分までで変わり、幅をブラウザの保存領域（`evo.shell.treeWidth`）に覚える。下限よりさらに左へ、下限の半分より左まで動かすと、ツリーを薄くして知らせ、離すか、そのまま待つとツリーを隠す（待つ間は少しずつ薄くなり、1.1 秒で畳む。時間は shell.css の `tree-collapse-wait` の長さで決め、shell.js は `animationend` で畳む）（`mainMenu.hideTreeFrame(true)`。表示し直すと、ドラッグを始める前の幅で出る）。ドラッグは押した位置からの差で幅を変え、4px 動くまでは始めない。ダブルクリックで既定の幅に戻す
- 利用者の操作でツリーを隠す・表示するとき（`hideTreeFrame(true)`・`defaultTreeFrame(true)`）は、`body` に `tree-animating` を付け、列の幅を 0.2 秒で動かす（急に消えたり広がったりして不具合に見えないように）。ページを開いたときの呼び出し（引数なし）には付けない。隠した状態は `display: none` ではなく、列の幅 0 と `visibility: hidden`（列の形は `0 minmax(0, 1fr)`。表示のときと形をそろえないと、幅が途中の値を取れない）。動きを減らす設定（`prefers-reduced-motion`）では動かさない
- ツリーを閉じているとき（`body.tree-hidden`）は、左端に幅 14px の帯（同じ `#evoTreeResizer`）を残し、ツリーの列の幅をその帯の幅にする（本文が帯の下に潜らないように）。帯はボタンとして読ませ（`role="button"`、名前は `lang('show_sidebar')`）、押すか Enter・Space で前の幅で開き、右へドラッグするとその幅で開く。上のメニューに出していた「ツリーを表示」のボタン（`#tocText`）はやめた
- ツリーの列は、設定で細くできる（本文を広く使うため）。
  - 設定: システム設定の「ツリーペインを細くする」（`manager_tree_narrow`。`0` しない・`2` 半分・`3` 3 分の 1、既定は `0`。ユーザー編集画面・プロフィールでも選べる）。header.inc.php が body に `tree-narrow` と、元の幅を割る数 `--shell-tree-narrow` を出す（`0` なら出さず、今までの幅のまま）。ホバーの無い端末（`@media (hover: hover)` に当たらないタッチ端末）では細くしない。
  - 今までの幅の画面: `#mainPane` の中に `data-shell-tree="full"` の要素を置く。ダッシュボードは `welcome.static.php` が、差し替えられるテンプレートとは別に空の要素を出す。ツリーで移動先を選ぶリソースの移動の画面は `move_document.dynamic.php` の form に付ける。投稿画面の親・リンク先の選択や DocManager の移動のタブなど、画面の一部でツリーから選ぶものは細いままで、ホバーで広げて選ぶ。
  - ホバー: ツリー（サイドバーの上に並べた帯も）に乗る・キーボードでフォーカスすると、元の幅に戻して本文を右へ押し出す（本文を隠さない。広げるときは 0.3 秒待ち、通り過ぎただけでは動かさない）。ノードを押して画面を移っても、マウスがツリーに乗っているあいだは元の幅のままで、離れると縮む。
  - 境目のつまみ: 乗っただけでは広げない。細く見せているあいだは、当たりをツリーの側（左）へ 24px 広げる（`shell.css` の `--shell-tree-resizer-reach`。見える線は 8px のまま）。そのため細い幅が狭いときは、ツリーの右側（境目から 28px まで）がつまみになり、そこにかかるノードの文字はホバーで広げてから押す。広げているあいだは 8px に戻し、ツリーの右端のスクロールバーやボタンを覆わない。広げている途中でつまみへ移ったときは、つまみが逃げないよう、離れるまで広げたままにする（`shell.js` が body に `tree-resizer-hold` を付ける。広げていたかは、`#mainPane` の `ResizeObserver` が直前の描画で測ったツリーの幅で見る）。
  - 細い幅: 細い状態でつまみを動かすと細い幅を変え、ブラウザーの保存領域（`evo.shell.treeNarrowWidth`）に覚える。下限は 64px で、32px より左まで動かすとツリーを閉じる。元の幅より広くはしない。覚えた細い幅が無ければ、元の幅を設定の数で割った幅。元の幅を細い幅以下まで縮めたら（ドラッグでも、ダブルクリックで既定に戻したときでも）、細い幅を忘れる。ドラッグ中は body に `is-resizing-narrow` を付け、ツリーを広げない。
  - 自動の拡縮を止める: 細い状態で元の幅まで広げて離すと、そのブラウザーでは止める。ブラウザーの保存領域（`evo.shell.treeNarrowOff`）に止めたときの設定の数を覚え、body に `tree-narrow-off` を付ける（細くする規則はこのクラスのあいだ効かない）。読み込んだときに設定の数が違えば（設定を変えた・「しない」にした）、止めた状態を解く。止めているあいだは、境目にツールチップ（`lang('tree_narrow_restore_hint')`）で戻し方を出し、境目のダブルクリックで自動に戻す。止める・戻すときは、覚えた細い幅を忘れる。
  - ピン: ツリーの上のボタンの並びの右（「ツリーを隠す」の左）に、自動の拡縮を止める・戻すボタン `#treePin`（アイコンは `style('pin_tree')`、`common/images/icons/pin.svg`）を出す。細くする設定のときだけ `manager/frames/tree.php` が出し（判定は `manager_tree_narrow()`。header.inc.php と同じ）、ホバーの無い端末では隠す。押すと止め、もう一度押すと戻す（`EvoShell.toggleTreePin()`）。境目の操作と同じ状態を使い、押された見た目（`.treeButton.is-active`・`aria-pressed`）は `EvoShell.syncTreePin()` が `tree-narrow-off` に合わせる（ツリーを描いたとき・読み直したときは `EvoResourceTree.init()` が呼ぶ）。
  - ダブルクリック: 止めているときは自動に戻す。それ以外は、細い状態なら細い幅を、広げているときは元の幅を既定に戻す。
  - 受け持ち: 細くするかどうかと広げるかどうかは `shell.css` の `:has()` で決める。JS（`shell.js`）は、幅の記憶と、body のクラス `tree-resizer-hold`・`tree-narrow-off`・`is-resizing-narrow` の付け外しを受け持つ。

## モーダルで開く画面

画面の URL のまま、本文の上にシェルのモーダルで開く画面。今はシステム設定（`a=17`）だけ。番号の正本は `ManagerAPI::MODAL_SCREENS`（`[名前 => 番号]`）で、`header.inc.php` が `EvoShell.modalScreens` に渡す。

- 振り分け: `EvoShell.navigate()` が、番号がこの一覧にある URL を、未保存の確認より前に `openModal()` へ渡す。メニュー・ダッシュボード・コマンドパレット・文言の中のリンクは書き換えない。背後の本文は移らないので、書きかけと編集中の印は残る。URL と履歴も変えない
- シェルの外から画面の URL を開いたとき（直接の入力・再読み込み）は、画面の側が権限を確かめてから `index.php?a=2&open=<名前>` へ送り、ダッシュボードがモーダルを開く。受ける `open` の値は `MODAL_SCREENS` の名前だけで、閉じたら URL から `open` を消す
- 重ねる位置: `#evoShellModalOverlay` は body の `#mainPane` より前に置く。背後と同じ id があっても、モーダルの中の `label` と `getElementById()` が中の要素を指すようにするため。閉じたら中身・見出し・ボタンを消し、背後の id が当たるようにする。見出し（断片の `h1`）はモーダルの名前にする（`aria-labelledby`）。表示するものが無い応答（知らせの script だけ）は、モーダルを残さない
- 大きさ: 断片のフォームに `data-modal-size="large"` を付けると、幅 `min(1200px, 90vw)`・高さ `85vh` の固定（スマートフォンの幅では全画面）にする。モーダルの本文には、`#mainPane` と同じ幅の判定で `is-narrow` を付ける。中身のどこをスクロールさせるかは、画面の CSS が決める
- 未保存の確認: フォームに `data-unsaved-guard` を付けると、中の `input`・`change` で印を立て（`data-unsaved-ignore` の中は数えない。検索欄など）、×・Esc・背景のクリック・`EvoShell.dismissModal()`（キャンセル）・モーダルの中のリンクは、印があれば `EvoDialog.confirm()` で確かめる。あるあいだは `beforeunload` でも確認を出す（`EvoShell.isModalUnsaved()`）。差し戻した入力を出す画面は、フォームに `data-unsaved` を付けて初めから印を立てる。`EvoShell.closeModal()` は確かめずに閉じる
- フォーカス: 開いたら `data-modal-autofocus` の欄に置く（無ければモーダル自体）。背後は `inert` なので、Tab は背後へ移らない
- ブラウザーの「戻る」: `data-unsaved-guard` のあるモーダルは、開くと履歴を 1 つ積み（URL は背後の画面のまま）、「戻る」で閉じる。未保存なら確認を出し、やめたらモーダルの項目へ戻す。背後の画面は移らない。ほかの閉じ方では、積んだ項目を `history.back()` で戻すので、閉じたあとの「戻る」は 1 回で前の画面へ移る。閉じたあとの「進む」と、開いたままの再読み込みでは、開き直す。判定はフォームの有無でなく「モーダルの項目から離れて背後の画面の項目に来たか」で、中身が届く前や、保存がエラーの表示になったあとでも、閉じる（要求を無効にする）だけで背後には触らない。開いたまま別の画面へ移る操作は、閉じてから移る。ほかのモーダルは履歴を変えない
- 保存: 応答の断片をモーダルに差し込んだまま、戻り先の URL の `refresh` を読む（`a=17&refresh=all` でツリーとメニューを読み直す）。管理画面ごと読み直すときは `a=2&refresh=reload` を返す（モーダルを閉じてから読み直す）
- 背後が書きかけのときに送れない変更: 保存すると管理画面の URL が変わる欄は、`data-needs-clean-pane` に保存している値を持たせる（システム設定は定義の `needsCleanPane`）。値を変えていて背後が未保存なら、送らずに `shell_pane_dirty` を知らせる
- `data-unsaved-guard` のあるモーダルを開いているあいだは、別のモーダルで開く画面へ移る操作をしても、開いている画面を残す

## 縦の帯とサイドバーの切り替え

左端の縦の帯（画面での名前は「アクティビティバー」）で、サイドバーに出す区画（リソース・検索・エレメント・モジュール・ファイル）を切り替える。

- 帯の項目・並び・権限は `ManagerSidebar::items()`（`manager/includes/controls/manager_sidebar.class.php`）の 1 か所で決める。使えるものがリソースの区画のほかに 1 つでもあれば帯を出す。無ければ出さない（`#evoActivityBar` は `hidden` で残し、`reloadMenu()` で出せるようにする）
- 区画を足すときは、`items()` に足し、`header.inc.php` で `#evoSidebar` の中に `data-sidebar-view="<キー>"` の要素を `hidden` で出し、中の最後の script で `EvoSidebar.sync()` を呼ぶ。部品として読み直すなら、`manager/index.php` の `a=1` の `f` にも足す
- 切り替えは `hidden` を付け外しするだけで、DOM は残す。ツリーの開閉はそのままで、スクロールの位置は `sidebar.js` が区画ごとに控えて戻す。ほかの区画を出しているあいだに開いた文書の行は、リソースに戻したときに見せる（イベント `evosidebar:shown`。`detail` は `{view}`）。選んだ区画はブラウザーの保存領域（`evo.shell.sidebarView`）に覚える
- 本文の画面と組になる区画（ファイル）は、`items()` に `action`（画面の番号）も書く。`sidebar.js` は、次のように動かす
  - ボタンを押すと先に画面を開き、画面が出たら区画を切り替える。未保存の確認で取りやめれば、どちらも変わらない。画面がもう出ていれば、区画だけを切り替える
  - その画面をほかから開いたときも、区画を切り替える（覚えない。閉じているサイドバーは開かない）。ほかの画面へ移っても、区画は戻さない
  - 狭い幅の引き出しでは、ボタンは画面を開かず、区画だけを出す
- 出している区画のボタンをもう一度押すとサイドバーを閉じる。閉じているときにボタンを押すと、その区画で開く
- 画面が `tree.ca` に `move`・`parent`・`link` を入れると（ツリーから移動先・親・リンク先を選ぶあいだ）、リソースの区画に切り替わる。この切り替えは覚えない
- `EvoShell.reloadMenu()` は、同じ権限とモジュールから描く帯とモジュールの区画も読み直す
- 縦の帯の幅は `shell.css` の `--shell-bar-width`（44px。出さないときは 0）。ツリーの幅の設定には含めない
- 帯の位置は設定 `manager_activity_bar`（`side` 画面の左端に縦・`top` サイドバーの上に横。既定は `side`。ユーザー編集画面・プロフィールでも選べる）で決める。HTML は同じで、`top` のとき header.inc.php が body に `activity-bar-top` を付け、`shell.css`（置き場所）と `sidebar.css`（中の並べ方）が並べ替える。サイドバーを閉じているときと狭い幅の引き出しでは、入口が無くならないよう、`top` でも左端に縦に出す

### 狭い幅での引き出し

本文の中の表とフォームの、狭い幅での並べ方は `manager-narrow.md`。

画面の幅が 1024px より狭いときは、サイドバーを本文に重ねて出し入れする。

- 境目の幅は `sidebar.js` の `drawerQuery` だけが持ち、当たるあいだ `body` に `sidebar-drawer` を付ける。CSS はこのクラスで書き、同じ幅の `@media` を足さない
- 閉じているときのつまみの帯は出さない（縦の帯のアイコンで開けるため）。縦の帯を出さない利用者（`ManagerSidebar::isBarVisible()` が偽）には、唯一の入口なので残す
- 閉じた状態から始める。開閉は広い幅と同じ `body.tree-hidden` で表し、`mainMenu.hideTreeFrame()`・`defaultTreeFrame()` もそのまま使える。幅を広げると、引き出しにする前の開閉に戻る
- 閉じるのは、画面が移ったとき（`evoshell:load`。`EvoShell.reloadPane()` の取り直しでは閉じない）、外側の幕（`body::after`）を押したとき、Esc のほか、広い幅と同じ操作（帯のボタン・ツリーの「隠す」・つまみを左端まで動かす）
- `tree.ca` が `move` に変わると（ツリーから移動先を選ぶ画面・DocManager の並べ替えのタブ）開く。投稿画面で親・リンク先の選択を始めたときも開く（`EvoSidebar.openDrawer()`）。選ぶと閉じる。選んだ行を受け取る関数（`setMoveValue`・`setParent`・`setLink`）が `false` を返したら（選べない行）、閉じない
- 「ツリーペインを細くする」設定は効かない（`tree-narrow` を外す）
- 画面の幅が 640px より狭いとき（スマートフォン）は、縦の帯もふだんは隠し、本文を画面の端から端まで使う。`sidebar.js` の `phoneQuery` が境目を持ち、`body` に `is-phone` を付ける（`sidebar-drawer` も付いたまま）。ヘッダーの左端のボタン（`data-sidebar-toggle`。この幅だけで出す）で、帯とサイドバーを 1 枚の板として画面の 88%（`--shell-phone-drawer`）まで開く。つまみは出さない

## エレメントツリー

サイドバーのエレメントの区画に、テンプレート・テンプレート変数・チャンク・スニペット・プラグインを「種類 → カテゴリー → 名前」で並べる。モジュールは別の区画に置く。

- 行の HTML は `ElementTreeView`（`manager/includes/controls/element_tree_view.class.php`）、開閉・選択・キー操作は `EvoTree`、決まりは `element-tree.js` が持つ。種類と権限は `EvoElementList::entrances()`、並びは一覧の既定（`EvoElementList::orderBy()`）と同じ
- 行の鍵（`data-id`）は、種類が `chunk`、カテゴリーが `chunk:c5`、エレメントが `chunk:12`。カテゴリーの無いエレメントは、種類の直下のカテゴリーの後ろに並べる
- 種類の名前は一覧の画面、エレメントの名前は編集画面を開く。カテゴリーの名前は開閉する（選んだ行は変わらない）。種類の行の「＋」と、見出しの「…」のメニューから新しく作る（「＋」はマウス用で、キーボードでは「…」を使う）。「…」には、その種類だけの画面（プラグインの実行順。`EvoElementTypes` の `extra_actions`）とカテゴリー一覧も並べる。実行順はイベントごとの並びで、ツリーの並びでは表せないので、ツリーの中では変えない
- エレメントの行は、右クリック・アイコン・メニューキーでメニューを開く（編集・名前を変更・複製・カテゴリーを変更・状態の切り替え・削除）。カテゴリーの行のメニューは「名前を変更」だけで、いずれかのエレメントを保存できる人（`canSaveAnyElement()`）に出す。種類の行にはメニューが無い。項目は種類と権限で違うので、`elements.php` が種類ごとに 1 つ描く（`EvoElementList::menuItems()`。操作は `EvoElementTypes::operations()`）
- メニューの操作は、一覧と同じ処理（a=144、複製は種類ごとの番号）に `format=json` を付けて送り、本文の画面を移らない。結果は `{ok, message, reload}`（複製は `id`、削除は `undo` も）。操作できないとき（編集中・同じ名前の有効なプラグインなど）は、何も変えずに理由をダイアログで出す。本文がそのエレメントの編集・その種類の一覧・カテゴリー一覧・ゴミ箱なら、入力中でないときだけ読み直す
- **削除**: 一覧の行のメニューと同じ確認の文を出してから送る。値のあるテンプレート変数は、サーバーが何も変えずに `confirm: true` と件数の入った文を返すので、もう一度確かめて `force` を付けて送り直す。消したあと、本文が消したエレメントの編集画面なら、その種類の一覧へ移る（応答を待つあいだ、その画面は `inert`）。知らせの「元に戻す」は、本文の画面を移らずに戻し、戻った行を見せる（`manager-notice.md`）
- 本文で編集中のエレメントに保存していない変更があるときは、複製のほかの操作をしない（あとの保存で古い値に戻るため）。プラグインの有効・無効・削除・「元に戻す」は画面ごと読み直すので（`reload: true`。判定は `EvoElementTypes::reloadsManager()`。`EvoShell.reloadAll()`。別の画面へ移っている途中なら、移った先を読み直す）、どの画面でも保存していない変更があればしない。プラグインの複製は、キャッシュを消さず画面の出力も変わらないので、読み直さない
- **名前の変更**: 行で F2 を押すか、本文で開いていて選んでいる行の名前をクリックするか、メニューの「名前を変更」を選ぶ。欄の動きはリソースツリーと同じ（`tree-rename.js`）。編集画面の保存と同じ権限（`element.<種類>.save`）が要る
  - 受け口は a=148（`rename_element.processor.php`）。始めるときに GET で今の名前・権限・編集中かを確かめ、POST（`op=save`）で保存する。保存は `EvoElementOperation::rename()` で、名前の確かめ（空・同じ名前・テンプレート変数の予約された名前）は編集画面の保存と同じ。列の長さ（50 文字）も確かめる
  - チャンクとテンプレート変数は、編集画面の保存と同じく、リソース・テンプレート・チャンクなどの本文にある呼び出しのタグも書き換える（`EvoElementTypes` の `name_tags`）。スニペットの呼び出し（`[[名前]]`）は書き換えず、知らせにそう書く
  - 本文がそのエレメントの編集画面か、タグの書き換わる本文の編集画面（リソース・テンプレート・チャンク）なら取り直す。そこに保存していない変更があれば、名前の変更を始めずに知らせる（あとの保存で、前の名前とタグに戻るため）。同じ理由で、保存の応答と取り直しを待つあいだは、本文を `inert` にして入力させない（`element-tree.js` の `lockPane()`）
- **カテゴリーの名前の変更**: カテゴリーの行で F2 を押すか、メニューの「名前を変更」を選ぶ（クリックは開閉のまま）。カテゴリー一覧と同じ a=502 に `format=json` を付けて送る。カテゴリーは全種類で共通なので、ほかの種類の行の名前も変わる。本文がエレメントの一覧・編集かカテゴリー一覧なら、入力中でないときだけ読み直す
- **ドラッグでのカテゴリーの変更**: エレメントの行をつかみ、同じ種類の中の別のカテゴリーの行か、その中の行に落とすと、そのカテゴリーへ移る。種類の行か、カテゴリーの無い行に落とすと、カテゴリーを外す。ほかの種類の中と、今のカテゴリーには落とせない。閉じたカテゴリーの上では、待つと開く。動きはリソースツリーと同じ `EvoTreeDnd`（`tree-dnd.js`）、送り先と権限（`element.<種類>.save`）と書きかけの確かめは、メニューの「カテゴリーを変更」と同じ。並びは名前の順なので、行の間には落とせない
- カテゴリーを変えた知らせ（ドラッグもメニューも）には「元に戻す」が付く。`element-tree.js` が前のカテゴリーを覚えていて、同じ a=144 で戻す。新しく作ったカテゴリーは、戻しても残る
- **新しいカテゴリー**: 「カテゴリーを変更」のダイアログに名前を入力すると、そのカテゴリーを作って移す（a=144 の `new_category`）。同じ名前があれば、そこへ移す。ツリーには中身のあるカテゴリーだけを出すので、空のカテゴリーを作る入口は置かない
- カテゴリーの選択肢は、ダイアログを開くたびに `a=1&f=element_categories` で取る
- 見出しのゴミ箱のボタン（`#elementTrash`）はゴミ箱の画面（a=149）を開く。件数は行の応答のヘッダー `X-Evo-Element-Trash` で受けて `element-tree.js` が見た目と題名を描き、0 件なら薄くして押せなくする。削除の権限がどの種類にも無ければ出さない。ゴミ箱の操作のあとも行を取り直す
- 行は `a=1&f=element_nodes` で取る（POST。`type` があればその種類の中だけ、無ければ種類から。`opened` は開いて描く行の鍵、`reveal` は上の行を開いて見せるエレメントの鍵）。区画を出すまでは取らず、開いた種類の中だけを読む
- 開いている行はブラウザーの保存領域（`evo.shell.elementTreeOpen`）に覚える
- 本文に編集画面・一覧の画面を開いているあいだは、その行を選ぶ。初めて開いたエレメントでは、上の行を開いて見える所まで動かす
- エレメントの画面へ送信した応答が届いたら（イベント `evoshell:posted`。`detail` は `{screenUrl}`）、行を取り直す。区画を隠しているあいだなら、出したときに取り直す

## ファイルの区画

サイドバーのファイルの区画（`manager/frames/files.php` の `#filesPane`）に、ファイルマネージャー（a=31）のフォルダーのツリーを出す。ファイルマネージャーの本文にはツリーを置かない。

- ツリーの部品は `createTree()`（`manager/media/browser/evo/js/tree.js`）の 1 つで、置き場所は入口が `behaviors.createTree` で決める。ファイルマネージャー（`manage.js`）はサイドバー（`manager/media/browser/evo/js/sidebarTree.js`）、ファイルピッカー（`picker.js`）は画面の中の左（`manager/media/browser/evo/js/paneTree.js`）。ピッカーはシェルの外でも開くので、サイドバーには頼れない
- 今いるフォルダーは画面（`filebrowser.js`）が、開閉はツリーが持つ。画面は一覧を読むたびに `show(folder, folders)` で知らせ、ツリーは押されたフォルダーとドロップを `onNavigate`・`onDropMove` で返す
- 本文は入れ替わるので、画面は開くたびに `attach()` でつなぐ。本文にファイルマネージャーが出ていなければ、フォルダーを押すと、そのフォルダーで開く
- ツリーは、区画を初めて出したときに作る（出すまで一覧を取らない）。開いているフォルダーはブラウザーの保存領域（`evo.shell.fileTreeOpen`）に覚える
- 出すのは、権限 `file_manager` のある利用者だけ。一覧の要求のたびに、API（`ManageScope::authorize()`）が同じ権限を確かめる

## ヘッダー

1 段で、左からサイト名（ダッシュボードを開く）・サイトを表示・コマンドパレットを開くボタン（「名前で開く」）・処理中の表示・「システム」・ユーザーを並べる。描くのは `manager/frames/menu.php`。設定は無い。

- 「システム」のメニューの項目・並び・権限は `ManagerSystemMenu::groups()`（`manager/includes/controls/manager_system_menu.class.php`）の 1 か所で決める。項目の無いまとまりは出さず、1 つも無ければボタンも出さない。判定は `permissions.md`
- 日常の画面の入口はヘッダーに置かない。検索・ファイル管理は縦の帯、エレメントとモジュールはサイドバーの区画、リソース一覧と公開スケジュールはツリーの上の「…」（`#evoResourceMenu`。`tree.php`）にある
- 「システム」とユーザーのメニューは、共通のメニュー（`ContextMenu`・`EvoContextMenu` のボタン版。`manager-components.md`）で描く。popover（トップレイヤー）なので、`#topMenu` の `overflow: hidden` で切れない
- ユーザーのメニューの「テーマ」は、自分の管理画面のテーマを選ぶ（`manager/media/script/user-theme.js`）。ページは読み直さず、テーマの `style.css` の `<link>`（`data-manager-theme` 属性）だけを差し替え、`document` に `evo:themechange` を送る。テーマの CSS から値を写す JS は、これを受けて取り直す（`shell.js` の `copyPageBackground()`）。テーマが自前の画像や `welcome.tpl` を持つときは、その部分だけ次に画面を開いたときに変わる
- ユーザーのメニューの「配色」も `user-theme.js` が扱い、`<html>` の `data-theme` を替えて同じ知らせを送る。保存先は同じ `a=1&f=theme`（`color_scheme` を送る。設定は `manager_color_scheme`）。対応するテーマのときだけ出す（[theme-variables.md](theme-variables.md) の「配色（ライト・ダークなど）」）
- テーマの保存は `a=1&f=theme`（POST。`manager/frames/theme.php`）。`user_settings` の `manager_theme` に書き、サイトの設定と同じテーマなら行を消してサイトの設定に従う。項目を出す・保存する権限は、プロフィール（a=74）と同じ `change_password`（`ManagerAPI` の `user.profile`）
- 表示中の画面を開く項目には、`sidebar.js` が `aria-current="page"` を付ける（帯・モジュールの一覧と同じ処理）
- 高さは `shell.css` の `--shell-menu-height`（44px）。幅 640px 以下では、サイト名のほかはアイコンだけになる
- 独自の画面は、モジュールにするとモジュールの区画に出る。ヘッダーに項目を足すイベントは無い

## コマンドパレット

リソース・エレメント・画面を、名前か ID で探して開く。Ctrl+K（Mac は ⌘K）か、ヘッダーの「名前で開く」で開く。

- 候補は `CommandPalette`（`manager/includes/controls/command_palette.class.php`）が決め、`a=1&f=palette`（POST。`{html, message}` の JSON）で返す。入力・キー操作・開閉は `command-palette.js`、入れ物の `<dialog>` は `menu.php`、見た目は `common/command-palette.css`
- 探すのは、リソースの題名・長い題名・メニュータイトル・エイリアス・ID、エレメントの名前・ID、画面の名前と「新規作成」などの添え書き。画面は、名前の言語ファイルのキー（ログイン履歴なら `login_history`）でも探せるので、日本語の表示でも英語で当たる。画面の名前のキーは、英語の名前に合わせて付ける。空白で分けた語は、すべてを含むものだけにする。本文は探さない（検索の画面 a=71 の役割）
- 今の利用者が開けるものだけを出す。リソースは編集画面を開ける条件（`documentEditorDenial()`）と同じ条件を SQL で掛け、ゴミ箱の中は出さない。リソースに添える親の題名も、見られるものだけにする。エレメントは `EvoElementList::entrances()`、画面はサイドバーとヘッダーのメニューの表（`ManagerSidebar`・`ManagerSystemMenu`）から作るので、メニューに足した画面はパレットにも出る
- リソースは編集画面（a=27）で開く。`tree_page_click` が 3 か、`document.edit` が無い利用者は概要（a=3）で開く
- 候補はリンク（`role="option"`）で、選ぶとクリックと同じに扱う。未保存の確認・POST・送る前の確認は、メニューから開くときと同じになる
- 入力が空のときは「最近開いたもの」を出す。ブラウザーの保存領域（`evo.shell.recentScreens:<管理画面のパス>`）には画面の番号と ID だけを新しい順に残し、名前と、今も開けるかは、開くたびにサーバーで確かめる
- Ctrl+K は、エディター（TinyMCE）の本文の中では今までどおりリンクの挿入。ダイアログ・モーダルが開いているあいだは何もしない。TinyMCE の本文は iframe なので、キーは管理画面へ届かない
- 共通の `EvoDialog` を使わないのは、打つたびに候補を描き直し、ボタンを持たないため

## 検索

本文や条件でリソースを探す。名前で素早く開くのはコマンドパレットの役割。

- 探す処理は `ResourceSearch`、書き方（`title:`・`is:` など）の読み取りは `ResourceSearchQuery`、入力欄は `ResourceSearchForm` が持つ。文書グループと許可するリソースの範囲での絞り込みは `ResourceSearch` の中で必ず掛けるので、呼ぶ側で足さない
- 入力欄に出すのは、語の欄と「本文も探す」「絞り込み」の切り替えだけにする。項目ごとの欄は作らず、書き方で足りるようにする。書き方の説明は、サイドバーの幅では読みにくいのでダイアログ（`EvoDialog`）で出す
- 「本文も探す」は、はじめはオン（切り替えるとブラウザーに覚える）。本文に当たるものに埋もれないよう、既定の並びは、題名に語を含むものを先にする
- サイドバーの区画（`search.php`・`resource-search.js`）は、入力が止まるか Enter で探し、先頭の 50 件を出す（`a=1&f=search_results`。`{html, message}` の JSON）。本文の画面は変えないので、結果を続けて開ける。日本語の変換の途中では探さない
- 検索の画面（`a=71`）は、並べ替えとページ送りのある表で結果を出す。区画の「検索画面で開く」が、同じ条件で開く
- 更新日の欄は、ほかの画面と同じ `EvoDatePicker`。サイトの書式（`datetime_format`）で出し、`ResourceSearchQuery::normalizeDate()` が `YYYY-MM-DD` に直す。条件のリンクはこの形で作り、どちらの形の URL も受け付ける
- 結果の行に足す情報は、区画では増やさない（題名・ID と、語の前後の 1 行）。URL や説明は表に出す

## 画面の差し替えと入力の保護

`manager/media/script/shell.js` の `request()` が、画面を差し替える通信（GET・POST・モーダル）の入口。書きかけの入力を失わないよう、次のように決めている。

- 未保存の印（`window.documentDirty`）は、応答で画面を実際に差し替えるとき（`applyFragment()`・`replaceDocument()`）にだけ消す。送信を始めた時点では消さない。保存のエラーで入力を戻した画面では、開いたときに `documentDirty` を `true` にする（`manager()->markFormRestored()`）。モーダルのフォームは背後の印に触らない。
- 「画面を変えてよいか」の確認は `confirmIfDirty()` の 1 か所。本体の画面を GET で移る入口（リンク・`navigate()`・GET フォーム・戻る／進む）は、これを通る。
- フォーカス中の欄の変更は blur するまで change が出ず印に反映されないため、確認（`confirmIfDirty()`）と画面の差し替え（`applyFragment()`・`replaceDocument()`）、`go()` の `discard` の前に、`commitFocusedField()` で欄を blur して change を出させる。
- モーダルを閉じたときの背後の取り直しは、背後が未保存なら行わない（書きかけが消えるため）。`data-unsaved-guard` のあるモーダルを閉じたときは、背後に POST のフォームがあるときも行わない（画面の JS が値を入れた欄や、未保存の印を追わない画面の入力を消さないため）。取り直して消える入力の無い、操作のボタンだけのフォーム（ダッシュボードのカードなど）には `data-refetch-ok` を付ける。画面の JS が欄に値を入れるときは、`change` を発火して未保存の印を立てる。モーダルで保存した内容は、背後を保存し直すか開き直すと反映される。
- POST の通信失敗・セッション切れ（`X-Evo-Login`）・CSRF トークンの不一致（`text/plain` の 403）では、画面を変えず入力を残し、EvoDialog で知らせ、未保存の印を立てる。文は言語キー `shell_network_error`・`shell_session_expired`・`shell_save_rejected`・`shell_session_renewed`・`shell_session_lost` で、`header.inc.php` が `EvoShell` に渡す。セッション切れ・トークンの不一致のときは、先に `reportRejectedPost()` がメニューの `mainMenu.keepMeAlive({quiet: true})`（`manager/frames/menu.php`）を呼ぶ。ログイン状態の維持（`remember-login.md`）で同じユーザーのログインが戻っていれば、画面のトークン（`EvoCsrf.replaceToken()`）を差し替え、`shell_session_renewed`（もう一度保存してください）で知らせる。保存は自動でやり直さない。戻らなければ `shell_session_expired`・`shell_save_rejected`（別のタブでログインしてから、この画面に戻って保存する）で知らせる。`X-Evo-Login` がリダイレクトした先の応答に付いているとき（`response.redirected`）は、送信は処理済みで、移った先だけが開けないので、失敗とせずに移った先（モーダルなら今の画面）を全体で読み直す（スナップショットのリストアでアップデート待ちになったときは、アップデーターが開く）。5xx と HTML のエラー応答は、これまでどおり応答で画面を置き換える（PHP の致命的なエラー画面とセーフモードの案内のボタンを見せるため。この場合、入力は残らない）。例外は `data-unsaved-guard` のあるモーダルで、転送していない（または成功でない）断片以外の応答では置き換えず、入力を残して `shell_network_error` を知らせる（背後の書きかけも消さないため）。成功でない断片の応答も、読める文が無ければ（致命的なエラーの内容を隠した 500 で、セーフモードの案内のボタンだけ）同じ扱いにし、エラーの文がある応答はモーダルの中に出す。
- `keepMeAlive()` は 60 秒ごと・タブが見える状態に戻ったとき・回線が戻ったとき（後ろの 2 つは、前の確かめから 5 秒以内なら省く。登録は `window.__keepAliveEventsBound` で 1 回だけ）に `session_keepalive.php` を呼ぶ。応答が `renewed` なら画面のトークンを差し替える（JS の設定に写した CSRF トークンは使わず、送る時点で `EvoCsrf.token()` を読む）。HTTP エラー・空の応答・JSON でない応答は `'error'`（何もしない。5 秒の省略にも掛けない）。セッションがなく、入力中の作業（`EvoShell.hasUnsavedWork()`。`window.documentDirty`・モーダル・`dialog[open]` のどれかがあれば、フォーカスを動かさずに真。どれも無いときだけ、フォーカス中の欄を blur で確定してから `documentDirty` を見直す）があるときは、画面を開き直さず `shell_session_lost` を 1 回だけ知らせる（入力を失わないため）。なければ `EvoShell.refresh('page')` で管理画面を開き直す。
- `EvoShell.holdSubmit(promise)` は、`promise` が終わる（失敗も含む）まで、本文（`#mainPane`）のフォームの POST を待たせ、終わった時点の欄の値で送る。本文の欄を書き換える処理の応答を待つときに使う。`promise` には、応答を待つところから欄を書き換え終えるまでを含める。
  - 待つあいだも「送信中」の見た目を出し、同じフォームは二重に送らず、`isPaneLoading()` は `true` を返す。
  - 待つあいだは、まだ保存していないので未保存の印を立てる。別の画面へ移ろうとすると確認が出て、移れば送らない。
  - モーダルのフォーム・GET・本文の外のフォーム（`EvoCsrf.post()`）は待たせない。
- `request()` は、本体（`#mainPane`）とモーダルを別に数えた番号を付け、最後に始めた要求の応答だけで画面を差し替える。古い応答は捨てる。POST は中断しないが、その後に別の画面を始めていれば、結果の画面で上書きしない（サーバーの処理は終わっている。結果の画面と、その中の知らせは出ない。ツリー・メニューの `refresh` だけ行う）。モーダルを閉じたときも番号を進め、遅れて届いた応答でモーダルを開き直さない。モーダルの保存の応答が閉じたあとに届いたときは、背後が未保存でなく、その間に本体で別の画面を始めていなければ背後を取り直し、別のモーダルが開いていれば、それを閉じるときの取り直しに任せる。
- 番号の対象外: ダウンロード（`Content-Disposition: attachment` の応答は番号によらず保存するが、番号は進めるので、その前に始めた遷移は捨てられる）・アップロード・ツリーとメニューの部分更新（`reloadPartial()`）。
- 「処理中」の表示は、始めた `request()` の数が 0 に戻るまで出す。

## body 直下の要素

シェルの body（`body.evo-shell`）はグリッドで、ヘッダー・縦の帯・サイドバー・本文を並べる。ほかの body 直下の要素は、ライブラリが足すオーバーレイなどでレイアウトが崩れないよう、本文の領域に重ねた幅 0・高さ 0 の要素になる（`manager/media/style/common/shell.css` の `body.evo-shell > :not(...)`）。

- 画面の部品は `#mainPane` の中に置く。body 直下に要素を足すと、幅 0 になって見えない（`position: fixed` でも、幅を決めていなければ潰れる）。
- 例外は、この規則の `:not(...)` に並べたものだけ（`#preLoader`・`#evoShellModalOverlay`・ダイアログの `.evo-dialog`・ツールチップの `#evoTooltip`・ツリーの幅を変えるつまみの `#evoTreeResizer`・権限の無い人へのエラーの案内 `.evo-error-guide`・知らせ（トースト）の `#evoNotice`）。`.evo-error-guide` は、#mainPane より前の失敗では body 直下に出るので、本文の領域に置く。`#evoNotice` は、#mainPane を差し替えても残すため body 直下に置く（`manager-notice.md`）。ダイアログは自前で作らず `EvoDialog` を使う（`manager-dialog.md`）。body 直下に置くしかない部品を本体に足すときは、この規則に足して理由をコメントに書く。

## JS・CSS の読み込みと版

管理画面の静的な JS・CSS は、読み込みの URL に必ず版（ファイルの更新日時）を付ける。付けないと、アップグレード後にブラウザが古い JS・CSS をキャッシュから使い続け、画面が壊れる（#1358）。付け方は `manager/includes/helpers.php` のヘルパーにそろえる。

- 版を計算するのは `asset_version($absPath)`（更新日時。読めないときは本体の版）だけ。渡すパスは `MODX_MANAGER_PATH . '…'` か `MODX_BASE_PATH . '…'` で書く（`__DIR__` 起点にしない）。
- URL を作るヘルパーは 2 つ。`manager/` の中の素材は、`manager/` からの相対パスを渡す `manager_asset('media/script/resource-tree.js')`（`MODX_MANAGER_ASSET_URL` から始まる URL に `?版` を付けて返すので、前置きは付けない）。URL をすでに持っている所（ManagerManager の `includeJs()` / `includeCss()`、QuickManager、TinyMCE 7 の設定 CSS など）は `site_asset($url)`（サイト内の URL にだけ版を付け、外部の URL・`//` で始まる URL・`?` や `#` を含む URL はそのまま返す）。
- `.tpl`（PHP を使えない）: パスはそのまま見える形で書き、版だけを `?[+<ファイル名>_<拡張子>_ver+]` のプレースホルダーにする（ハイフンは `_`。例: `login.js?[+login_js_ver+]`）。値は、その tpl を置き換える PHP 側で `asset_version()` で作って渡す（例: `manager/includes/accesscontrol-not-mgr.inc.php`、`assets/modules/docmanager/classes/docmanager.class.php`）。置き換える所は、プレースホルダー名で grep して見つける。例外は 2 つ。テーマの `style.css` はテーマ名もプレースホルダーなので `theme_css_ver`、QuickManager の編集画面は `style.css` が 2 つ並ぶので自分の分を `qm_css_ver`。
- ES モジュール（ファイルブラウザの `manager/media/browser/evo/filebrowser.js` と `js/*.js`）: モジュールの中の `import`（`'./js/grid.js'` など）には版を書けないので、import map で版つきの URL に置き換える。URL と import map は `manager/media/browser/evo/lib/BrowserModules.php` の 1 か所で作る（`BrowserModules::url()`・`importMap()`。版は `manager_asset()`、モジュールの一覧は `js/` を見て作る）。import map はどのモジュールよりも前に置く必要があり、1 つの文書に 1 つなので、シェルの文書（`manager/actions/header.inc.php` の `<head>` の始まり）と単独のページ（`BrowserView::standalonePage()`）に出す。モーダルやファイル管理の画面は断片として差し込むので、シェルの文書の import map が効く。入口の `<script type="module">` の `src` も `BrowserModules::url()` にして、1 つのモジュールを 2 つの URL で読まないようにする。URL はパスだけ（ホストを含めない）なので、どのホストから管理画面を開いてもキーに合う。
- 対象外: DocumentParser の `regClientScript()` / `regClientCSS()`（サイト側の汎用の入口）、外部の URL、`assets/plugins/*/tinymce/`、`install/`、TinyMCE 7 の `ScriptFactory`（TinyMCE 本体の `cache_suffix` の `v=` 形式に合わせた作りで、互換を守る対象）。
- 素材（CSS・JS・画像）の URL は `MODX_MANAGER_ASSET_URL`（`MODX_BASE_URL . 'manager/'`）から作る。`MODX_MANAGER_URL` は画面の URL で、素材には使わない。`media/…` のような画面の URL からの相対パスも書かない（`asset-version-lint.php` が検出する）。プラグイン・モジュールは `MODX_MANAGER_ASSET_URL . 'media/…'`、`.tpl` は `[+manager_asset_url+]media/…`（値は PHP から渡す。ログイン画面の tpl には `set_manager_style_placeholders()` が入れる）。`manager_style_image_path()`・`manager_style_image_file()`・`manager_theme_stylesheets()` の返り値も、この URL から始まる。CSS ファイルの中の `url()` は、CSS ファイルからの相対のままでよい
- 付け忘れは CI の `.github/scripts/asset-version-lint.php`（`php .github/scripts/asset-version-lint.php`）が検出する（`token_get_all()` で PHP の文字列と HTML を読み、`<script src>`・`<link href>` の値が `.js`・`.css` で終わり `?` が無いものを拾う）。`'src="' . $x . '"'` のように連結で URL を組み立てる形は検査できないので、ヘルパーを通すこと。除外はそのスクリプトの先頭の一覧に、理由つきで書く。

## frameset 時代の名前の互換

frameset 時代のコードは、`top.main`・`parent.tree`・`top.mainMenu` のように、ほかのフレームの window を名前で指していた。シェルは 1 つのページなので、同じ名前を自分の window に用意して、そのまま動くようにしている。

| 名前 | 中身 | 用意している場所 |
| --- | --- | --- |
| `window.main` | 自分の window（`window.main = window`） | `manager/actions/header.inc.php` |
| `window.tree` | ツリーの状態（`ca`）と操作（`saveFolderState`・`restoreTree`・`expandTree`・`collapseTree`・`updateTree`・`reload`・`isInside`） | `manager/media/script/resource-tree.js` |
| `window.mainMenu` | ヘッダーとツリーの操作（`reloadtree`・`reloadmenu`・`hideTreeFrame`・`defaultTreeFrame`・`keepMeAlive`・`work`・`stopWork`） | `manager/media/script/shell-menu.js` |

- `target="main"` のリンク・フォームは、`target` の無いものと同じに扱う（`shell.js` の `hasOwnTarget()`）。完全な HTML に差し替わった画面にはシェルが無いので、`header.inc.php` が最上位の窓（iframe を除く）の `window.name` を `main` にしておく。差し替えても同じ窓なので名前は残り、モジュールの `target="main"` はそのタブへ届く（管理画面を経ずに URL を直接開いたタブでは届かず、新しいタブが開く）。
- シェルでは `top`・`parent` も自分の window を指すので、`top.tree` や `parent.mainMenu` と書いたコードも同じものに届く。
- シェルのモーダル（`#evoShellModal`。シェルの中で開くファイルブラウザを含む）は iframe ではなく、断片を同じ window に差し込む。互換の名前はそのまま届く。
- シェルの中に置いた iframe（TinyMCE のダイアログなど）では、iframe 自身の window には `tree`・`mainMenu` が無いが、`parent`・`top` からはシェルのものに届く。
- QuickManager が公開側のページに埋め込んだ編集画面では、`parent`・`top` が公開側のページを指すので、届かない（自分の window にも無い）。
- `window.tree` は、ツリーの状態 `ca` を持つ。ツリーのノードを押したときの動き（開く・移動先にする・親にする・リンク先にする）は `ca` で決まり、移動・親の選択・リンク先の選択の画面が書き換える。画面を移るたびに `shell.js` が `open` に戻す。
- 移動先・親を選ぶ画面が、自分の子孫を断るときは `tree.isInside(id, ancestorId)` で確かめる（行の親を画面の側でたどらない）。最後の確かめはサーバーが行う。

### 決まり

新しく書く・書き換えるコードに当てはめる。

- 互換の名前を使わない。画面の移動・メニューやツリーの読み直しは `EvoShell` の API（`go`・`navigate`・`reloadTree`・`reloadMenu`・`refresh`・`closeModal`）を使う。
- 例外は `window.tree` だけ。ツリーの状態 `ca` を変える API は `EvoShell` に無いので、`window.tree` を使う。`top.`・`parent.` を付けずに書き、無いとき（`chromeless`・QuickManager の埋め込み）は何もしない（例: `manager/media/style/common/jscripts.tpl` の `enableParentSelection()`）。

互換の名前は、外部のプラグイン・モジュール・テーマのために残す。本体の中には、まだ `top.`・`parent.` の書き方で使っている箇所がある（`move_document.dynamic.php`・`move_document.processor.php`、同梱の docmanager など）。これらを書き換えても、互換の名前は消さない。消すときは、外部への影響を Issue で調べてから決める。

## 画面・処理の番号を足す

画面と処理は番号（URL の `a`）で呼ぶ。番号の定義は `EvoManagerActions`（`manager/includes/manager_actions.class.inc.php`）の表に 1 行で書き、`manager/index.php`（振り分け・ヘッダーとフッター・操作ログ）、`setView()`（直前の画面）、`actionlist.inc.php`（操作ログの名前）が読む。

- ファイルを読むだけの番号は `file` に書く。前後に別の処理が要る番号だけ `file` を書かず、`manager/index.php` の `switch` に置く
- 次の 3 つは役割が別なので、表の外にある。当てはまる番号は、それぞれにも書く: 入口の権限（`ManagerAPI::ROUTE_OPERATIONS`。`permissions.md`）、状態を変える処理の CSRF の確かめ（`csrfProtectedActions()`）、保存後の戻り先（`EvoFormFlow::SCREENS`）
- 廃止した番号は、名前だけを `NAMES_ONLY` に移す（過去の操作ログのため）

## タイトル（`<title>`）

書式「画面名 | サイト名」の正本は `manager_title($screen)`（`manager/includes/helpers.php`。エスケープ前の文字列を返し、出力の直前で `hsc()`）。ログイン画面もこれを使う。管理画面の `header.inc.php` は、書式（画面名の位置に `{screen}`）とサイト名だけのタイトルを `<title>` の `data-format` / `data-site-only` に渡し、`shell.js` の `updateDocumentTitle()` が `#mainPane` の最初の `<h1>` の文字を当てはめる（h1 が無ければサイト名だけ）。見出しと違う名前をタブに出したい画面は、`#mainPane` の中の要素に `data-page-title="..."`（tpl を `parseText()` に通す画面では、値は `hsc_for_tpl()`。タグ解析を通るため）を付ける。空でなければ h1 より優先する（例: 文書の編集画面は、既存の文書なら pagetitle）。全体の読み込み時と、`#mainPane` の差し替え後に呼ぶ。画面に画面名を付けるには、その画面に `<h1>` を置く。

## 残している名残

frameset の名前やしくみが残っているが、理由があって残しているもの。

| 名残 | 残す理由 |
| --- | --- |
| セーフモードの切り替えは、本文の `a=1`・`f=menu`・`manager_safe_mode` を `index.php` へ POST する（送り先の URL にクエリは付けない。`manager/includes/helpers.php` の送る値 `manager_safe_mode_request_fields()` と、受け手の判定 `manager_is_safe_mode_request()`） | 送る値と受け手の判定がそろっていて動いている。送り先を変えるなら両方を一緒に変える |
| 画面の `body` の `id` は `f` から取り、既定は `mainpane`（`manager/actions/header.inc.php`） | テーマの CSS が `body#mainpane` を参照している |
| ログイン画面とロックアウトの画面は、最上位の画面にフレーム（iframe）があれば、最上位の画面で開き直す（`manager/media/script/login.js`、`manager/media/style/common/manager.lockout.tpl` の `top.frames.length` の判定） | iframe の中（TinyMCE のダイアログ、QuickManager の埋め込みなど）でセッションが切れたとき、ログイン画面を最上位に出すため |
| イベント名 `OnManagerMainFrameHeaderHTMLBlock`・`OnManagerPreFrameLoader`・`OnManagerFrameLoader` | プラグインの API なので改名しない |
| ディレクトリ名 `manager/frames/`、テーマの CSS の `div.treeframebody` | テーマや拡張が参照しうる |
| ロールの権限 `frames` | 本体では確かめていないが、DB の列の既定値が 0 で、外部の拡張が `hasPermission('frames')` を見ている可能性がある（#1265） |

## 文書の操作の設定

`document-actions.js` は header で全画面に 1 回だけ読み、確認と警告の文言・トップページ・エラーページ・メンテナンス中ページの ID（`EvoDocumentActions.config`、`ex_docapi.php` の `actionConfig()`）もページ全体を読んだときに決まる。システム設定でこれらを変えたあと、シェルの遷移だけで読み直さずにいると古い ID で判定されるが、サーバー側（`ex_docapi.php` の `trashCheck()`）が正しく断るので壊れない（断りの警告が確認のあとに出る）。

## リソースの右クリックメニュー

リソースツリーの右クリックメニュー（`manager/frames/tree.php` の `#mx_contextmenu`。共通のメニュー `ContextMenu` で、アイコンのクリックか行の右クリックで開く）と、子リソースの一覧（`a=120`）の行メニュー（`manager/actions/document/resources_list.static.php` の `getContextMenu()`）は、同じ項目を出す。項目の定義は `manager/includes/controls/document_menu.class.php` の `DocumentMenu::ITEMS` の 1 か所にあり、項目を足す・権限や出し分けを変えるときはこの表だけを直す（列の意味は表の docblock）。片方だけに出す項目は `place` 列に場所を書く（`tree` か `list`。`DocumentMenu::items()` に渡す値。「名前を変更」はツリーだけ）。

- **権限・設定**（`operation`・`perms`・`setting`）で出さない項目は、PHP がメニューに入れない（`DocumentMenu::items()`）。文書の操作の権限の組み合わせは `operation` に書いた名前で `ManagerAPI::can()` の表から引き（`permissions.md`）、表に無い権限（`view_document`・`empty_trash`）だけを `perms` に書く。1 件の完全な削除（`a=64&id=<id>`）の処理側（`remove_content.processor.php`）も、同じ表から `DocumentMenu::permitted('64')` で断る
- **完全な削除**の処理は `DocAPI`（`evo()->doc`、`manager/includes/extenders/ex_docapi.php`）にある。`purgeCheck($id)` が 1 件の対象（そのリソースと子孫）を集めて消せるかを確かめ、`purge($ids)` が消す（結び付いた表の行の削除と `OnBeforeEmptyTrash`・`OnEmptyTrash`。1 件でも、`trashedIds()` の全件でも同じ）。`remove_content.processor.php` は、リクエストの受け取り・権限の確かめ・キャッシュの消去・戻り先だけを持つ。ゴミ箱に無い子孫（個別に復活させたものなど）が 1 つでもあれば、何も消さずに断る（`cannot_purge_live_child`）。確認には、子があるとき `confirm_purge_resource_children` の行を足す
- **リソースの状態**（公開・ゴミ箱・下書きの有無）での出し分けは、表の `hide` 列を `EvoDocumentActions.config.menu` として JS へ渡し、メニューを開く直前に当てはめる。当てはめる規則は `EvoContextMenu.applyState(メニューの要素, hide, 状態)`（`context-menu.js`）の 1 つで、ツリーは `EvoDocumentActions.applyMenuState(メニューの要素, {published, deleted, draft})`（権限の `canPublish` を足して `applyState()` を呼ぶだけ）、一覧は `EvoContextMenu.bindRows()` が呼ぶ。項目の要素は `data-menu-item="<キー>"` を持つ。`display` を書くのは `hide` の決まりがある項目だけで、決まりの無い項目と、外部のプラグインが足した項目（`data-menu-item` の無い要素）の `display` は書かない（プラグインが隠した項目を出し直さない）。前後に出ている項目が無い区切り線は隠す（プラグインが足した項目も出ている項目に数え、見出し `.cntxMnuTitle` は数えない）
- **状態の渡し方**: 行の `data-published`・`data-deleted`・`data-draft`・`data-title`・`data-preview-url`・`data-has-children`。ツリー（`#node<ID>`）と一覧（`tr`。`DataTable` の `rowAttributes`）で同じ名前で、`EvoDocumentActions.fromRow()` が読む
- **開閉・位置・キーボード**は `EvoContextMenu`（`context-menu.js`。popover で開く）が持ち、一覧の行メニューは `bindRows()` で使う。押した位置に出し、下と横にはみ出すぶんだけ画面の中へ戻す（右から左に書く言語では、押した位置の左側）。メニューキー・Enter で開いたときは、押した要素の下に出す。開くと最初の項目へフォーカスし、↑↓・Home・End で移り、Enter・Space で実行、Esc・Tab で閉じて開いた要素へフォーカスを戻す。行のアイコンは `button[data-row-menu]`（`data-table.md`）
- **描く部品**は 1 つ（`ContextMenu`。ツリーは `new ContextMenu('mx_contextmenu', 180)` に `addTitle()`・`addItems()`。見出しの文字は `resource-tree.js` の `openTreeMenu()` が `.cntxMnuTitle` に入れる）。**押したあとの処理**も 1 つ（`document-actions.js` の `EvoDocumentActions.perform(キー, リソース, 戻り先のクエリ, 直前に呼ぶ関数)`）。一覧は `EvoDocumentActions.menu()` が戻り先のクエリを付けて呼び、ツリーは `EvoResourceTree.menu()` が、移る・送る直前にその行を選んでから呼ぶ（削除・復元・完全な削除では選ばない）。項目を足したら `perform()` に処理を足す（キーが action の番号で、`id` だけで開く画面なら足さなくてよい。ツリーだけの「名前を変更」は `EvoResourceTree.menu()` が処理する）
- ツリーの行は、どこを右クリックしてもメニューが開く（アイコンは左クリックでも）。`resource-tree.js` が開いたクリックを `document` へ届かせない（`stopPropagation()`。届くと共通のメニューが閉じる）。項目は `data-menu-item="<キー>"` で探す
