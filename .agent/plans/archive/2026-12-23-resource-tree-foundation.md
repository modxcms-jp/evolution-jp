# ExecPlan: リソースツリーの作りを土台から作り直す

## Purpose / Big Picture

左のリソースツリーを、利用者から見た動きを保ったまま作り直す。終わると、矢印キーでツリーを移れて、読み上げソフトにもツリーだと伝わる。その場での名前の変更（#2334 の段階 3）とエレメントのツリー（#2328）は、新しい部品の上に足せる。

5 段階に分け、1 段階を 1 PR とする。どこで止めても、その時点の形で使える。

| 段階 | すること | 利用者から見た違い | 行数の増減（見込み） |
| --- | --- | --- | --- |
| 1 | サーバー側の整理。`nodes.php` の関数をクラスへ移す | なし（応答の HTML が 1 バイトも変わらない） | −110 |
| 2 | `tree.php` の中の JS をファイルへ移す。編集画面の欄の書き換えを、編集画面の側へ移す | なし | −200 |
| 3 | 行の HTML を 1 つのひな形と `data-*` 属性にし、クリックなどを 1 か所で受ける | 右クリックの範囲（Q6） | −180 |
| 4 | 状態を 1 か所にし、「ツリーの動き」と「リソースの決まり」をファイルで分ける | 開閉の復元が見えているとおりになる（後述） | −220 |
| 5 | キーボードと読み上げ | 矢印キーなどが使える | +110 |

今は 2,497 行（`tree.php` 650・`nodes.php` 697・`tree.js` 1,053・`resource_tree.class.php` 97。`tree-dnd.js` 353 は変えない）。終わりは 1,900 行ほどになる見込み。

## Progress

- [x] (2026-12-20) 今の作り・外から使われうるもの・過去の版の調査、計画の作成
- [x] (2026-12-20) 本人の答え（Q1〜Q6）。すべて A
- [x] (2026-12-20) #2339・#2340 が main に入った（前提）
- [x] (2026-12-20) 段階 1: サーバー側の整理。4 ファイルで 1,444 → 1,199 行。`record-nodes` は 399 組で差 0（PHP 7.4 + MySQL 5.7 でも）。約 990 行を全部開くと SELECT は 319 → 240
- [x] (2026-12-21) 段階 2: JS をファイルへ、編集画面の側へ。`tree.php` は 574 → 202 行、全体で 210 行減。`record-screen` は 427 操作で、差は `tree.updateTree` が見えるようになった 2 つと、直す前からある揺れ 1 つ
- [x] (2026-12-21) 段階 3: 行の HTML と操作の受け方。約 990 行の応答は 1,340,003 → 760,577 バイト。`record-nodes` 638 組・`record-screen` 427 操作で、違いは決めた変更と直した不具合だけ。7 テーマの画像 90 枚の差は 0
- [x] (2026-12-21) 段階 4: 状態とファイルの分け方。`tree.js` 1,210 行 → `evo-tree.js` 261 ＋ `resource-tree.js` 約 880 行。`manager/` で −87 行（見込みの −220 に届かなかった。部品の約束の docblock と、描き終える前・待つあいだの扱いが要った）。開いたフォルダー 1,500 でも保存できる。「すべて折りたたむ」は、描いてあれば描き直さずにその場で閉じる
- [x] (2026-12-21) 段階 5: キーボードと読み上げ（#2341 を閉じる）。`evo-tree.js` が約 +240 行（見込みは全体で +110）。フォーカスの管理・キー・読み直しのあとの戻しが要った。`aria-level` は付けない（`aria-owns` の入れ子で Chromium・Firefox の読み上げの木が正しい深さになる）。選択は `aria-selected` でなく、本文の文書の行の `aria-current="page"`。メニューを閉じたときに開いた要素へフォーカスを戻すのは `context-menu.js` が受け持ち、開閉の印は `aria-haspopup` のある要素にだけ付ける

## Surprises & Discoveries

行番号は 80cfe8bac（#2340 の先端）のもの。

- **開いたフォルダーの行は、プラグインに閉じていない HTML を渡している。** `tplFopenNode()` は `<div id="c12">` を開いたまま終わり、`getNodes()` が子を足してから `</div></div>` を付ける（`nodes.php:323-342`）。`OnManagerNodeRender` で行を丸ごと替えるプラグインは、閉じたフォルダーでは動き、開いたフォルダーでは入れ子が崩れる。段階 3 で、どちらも閉じた HTML を渡す。
- **行のイベントの値を変える方法は、`$modx->event->cm->setParam('icon', …)`。** `$modx->event->vars` を書き換えても、`invokeEvent()` が渡した元の値へ戻すので効かない（段階 1 で `icon`・`nodetitleDisplay`・`tpl` を確かめた。計画を作ったときの記述は誤りだった）。プラグインの中の `$icon` や `$tpl` も写しなので効かない。`ph` という引数は無い。この約束は docs のどこにも書かれていない。
- **フォルダーの行の値（`fid`・`indent` など）が、同じ親のあとの行のイベントにも残って渡る。** 段階 3 で、行ごとに値を作り直して無くす。
- **並べ替えの小窓で「並べ替え」を押すと、URL に `#` が付き、本文も取り直される。** 小窓の click の `stopPropagation()` のせいで、シェルが `href="#"` を止められない。前からの不具合で、段階 2 では残した。段階 3 で、クリックを 1 か所で受けるときに直す。
- **右クリックメニューの項目には `onclick`・`onmouseover`・`onmouseout` が残る。** ツリー・一覧・エレメントで共通の `contextmenu.php` が出す。ツリーだけの問題ではないので、この計画では変えない。
- **`indent` の引数と `treeNodeIndent()` は段階 3 で無くした。** 段階 5 の `aria-level` は、行の入れ子から深さを求める。
- **smoke の「ツリーのドラッグ」がまれに 15 秒待って落ちたのは、Playwright の `route` を `times: 1` で外していたため。** 外す瞬間に出たほかの要求が、Chromium では送られずに残る。`route` を外さず、2 回目から `route.fallback()` で素通しにした（段階 3）。
- **`tree.php` は、セッションの開閉が空（すべて閉じた）でもキー無しと同じに扱い、`allowed_parents` のある利用者で祖先を開き直していた。** 段階 4 で、キー無しのときだけ既定を使うように直した。
- **根の描き直しを待つあいだの操作は、要求に番号を付けて扱う。** あとの要求の行が先に描かれたら、前の応答は描かない。待つあいだに開閉したら、並べ替え・ゴミ箱（サーバーが覚える値）は送らず、すべて展開（描くための値）と今の開閉で取り直す。
- **許可するリソースの範囲の外のフォルダーを開いた状態で描くと、行は出ないのに `</div></div>` だけが出る。** 段階 3 で、行をいつも閉じた HTML にすると直る。
- **並べ替えの既定の向きは、列の種類によらずいつも昇順。** 段階 1 で消した `tree_sortdir_default()` は、日付の列を新しい順にする表を持っていたが、列の名前でなく向きの設定を渡していて効いていなかった。動きは変えない。
- **本家（Evolution CMS）のツリーのプラグインは、今でもこの本体では動かない。** 2026-12-20 に GitHub の公開コードをイベント名で検索した。行のイベントを使う公開のプラグイン（evocms-directory・collections）は、`ph` を受け取って `serialize()` した文字列を返す。この本体では、返した文字列がそのまま行の前に出てしまう。この本体向けの公開のプラグインは見つからなかった。非公開のサイト独自のものは調べようがない。
- **開閉の保存は GET の URL に全部の ID を並べる**（`tree.js:575-592`）。ID が 5 桁なら、開いたフォルダーが 1,300 を超えるあたりで URL が 8KB に届き、Apache の既定では断られる計算になる（未確認）。段階 4 で POST の本文に移す。
- **フォルダーを開く要求は、開閉の状態を `expandAll` の値の中に紛れ込ませている**（`tree.php:206`）。`0&opened=1|2` という値になり、`get_intvar()` が読めずに 0 になるので、たまたま動いている。
- **開いたフォルダーを覚える場所が 2 つあり、ずれる。** A の中の B を開き、A を閉じて画面を再読み込みし、A を開くと、B は閉じて見えるのに `openedArray` では開いている。もう一度再読み込みすると、B が開いて出る。
- **ツリーの部品の読み直しでは、`tree.js` は動き直さない。** `shell.js:951-956` は `#treePane` の中の script だけを実行する。`tree.js` と `openedArray` の初期化は `#treePane` の外（`tree.php:30-302`）にあるので、ページを読んだときの 1 回だけ動く。`tree.js:633-634` のコメント（読み直すとこのファイルも読み直される）は誤り。
- **メニューの「ツリーを再読み込み」は、開閉の保存を送ってから 100 ミリ秒後に読み直す**（`menu.php:192-193`）。保存が遅れると古い状態で描かれる。
- **セッション切れの判定が要らなくなっている。** `tree.js` は応答の中の `mx_loginbox` という文字を探すが、`Evo.fetch()`（`evo.js:128-155`）を通せばヘッダーで分かり、今の画面をログイン画面にする。
- **DocManager の「自分の子孫か」の確かめは動いていない。** `main.tpl:71-72` は `pn.p` を読むが、独自の属性は今のブラウザーではプロパティにならず、いつも通る。この画面は並べ替える親を選ぶだけなので害は無く、確かめ自体が要らない。
- **フォルダーの行ごとに、子があるかを 1 回ずつ問い合わせている**（`hasChildren()`、`nodes.php:284, 687-697`）。同じ行の問い合わせに `EXISTS` の列が既に 1 つあり（同 `:129`）、同じ形で足せば 0 回になる。
- 行の HTML は、見本の値でページ 1,466 バイト、フォルダー 1,718 バイト。新しいひな形のフォルダーは 1,027 バイトで、約 4 割減る（手元で文字列を組み立てて数えた。実際の応答は段階 3 で測る）。
- 管理画面のキー操作で F2 を使うのはファイルブラウザーの一覧の中だけ。知らせの操作は F8（`evo-notice.js:24`）。矢印・Home・End・Enter を使うメニュー（`context-menu.js:298-349`）・タブ・ダイアログは、どれもフォーカスが自分の中にあるときだけ受ける。
- ツリーの CSS の class を使うテーマは同梱に無い（7 テーマの `style.css` は `--tree-*` の変数だけ）。

## Decision Log

### 本人が決めたこと（2026-12-20）

やめるものは `assets/docs/deprecations.md` とリリースノートに書く。

- **Q1. 行の HTML の中から呼んでいた JS の名前はやめる**（段階 3）。`showPopup()`・`menuHandler()`・`treeAction()`・`toggleNode()`・`setSelected()`・`itemToChange`・`selectedObjectName`・`openedArray` など。`updateTree()` のような、`tree.` を付けずに呼ぶ書き方も同じ。本人の見立ては「公開の推奨 API ではなかったはず」で、使っているのも `tree.php` と `nodes.php` の中だけ（同梱のプラグイン・モジュールには無い）。内部の名前として扱い、同じ名前の別名も、代わりの読み方も用意しない。
- **Q2. プラグインが行の見た目を変えるイベントは、新しい行の形だけにする**（段階 3）。`OnManagerNodePrerender`・`OnManagerNodeRender` は残し、アイコン（`icon`）・名前（`nodetitleDisplay`）・説明（`alt`）・番号・親・公開状態を変える書き方はそのまま動く。変わるのは、ひな形（`tpl`）の中身と、`onclick` のための値（`ca`・`pid`・`fid`・`indent`・`_style_tree_plusnode` など）。古い行の HTML を写して `tpl` を丸ごと替えるプラグインは、行は出るが押しても開かない。イベントで使える値の一覧と書き換え方を docs に書く。
- **Q3. 行を探すための属性は `data-*` にそろえる**（段階 3）。`id="node12"`・`id="c12"` は残し、属性 `p` と `id="s12"`・`id="p12"`・`id="f12"` をやめる。対応表を docs に書く。
- **Q4. `tree.resizeTree()` をやめる**（段階 3）。`tree.ca`・`updateTree`・`restoreTree`・`saveFolderState`・`expandTree`・`collapseTree`・`reload` は残す。
- **Q5. 矢印キーでは印だけが動き、Enter で開く**（段階 5）。開いたあとも印はツリーに残り、続けて移れる。
- **Q6. 右クリックのメニューは、行のどこでも出す**（段階 3）。＋－の左クリックは今までどおり開閉。

### 内部の作り（2026-12-20、計画の担当が決めた）

- **サーバーは HTML を返す（JSON にしない）。** 比べた結果は次のとおり。プラグインのイベントが HTML を受けて HTML を返す以上、JSON にしても中身は HTML の断片になる。

| 見るところ | HTML（採る） | JSON と JS の組み立て |
| --- | --- | --- |
| プラグインのイベント | 今の約束のまま | 行を丸ごと替えるイベントと合わない。廃止か、HTML を JSON に入れるか |
| 決まりの置き場所 | アイコン・権限・名前・並びは PHP だけ | 見た目の組み立てが JS へ移り、`tree_*` のアイコンの選び方なども渡す |
| 数千行の速さ | 1 回の `innerHTML`。ひな形の縮小で応答は約 4 割減る | 応答はさらに小さいが、行ごとの組み立てが足される。遅さの中心はサーバーの問い合わせと配置の計算で、どちらでも変わらない |
| 開閉の復元 | サーバーが開いた形で返す | 返す形は同じ。JS で入れ子を組む |

- **行のひな形。** 1 つだけ。`tree.php` のサイト名の行は、`tree.php` に置いたまま同じ属性を持たせる。

      <div id="node12" class="tree-node" data-id="12" data-parent="3" data-title="…" data-preview-url="…"
           data-published="1" data-deleted="0" data-draft="0" data-has-children="1" data-screen="27">
        <div class="tree-row is-folder" role="treeitem" aria-level="2" aria-expanded="false"
             aria-selected="false" aria-owns="c12" tabindex="-1">
          <img class="tree-toggle" …><img class="tree-node-icon" …><span class="treeNode" title="…">名前 [12]</span>
        </div>
        <div id="c12" class="tree-children" role="group">（子）</div>
      </div>

  - `data-*` の名前は、子リソースの一覧の行（`resources_list.static.php`。`manager-shell.md:175`）と同じにする。メニューを押したあとの処理を 1 つにできる
  - `data-screen` は、押したときに開く画面（27・3・120）。今の `[+ca+]`（open・docinfo・doclist）の代わりで、決めるのは今までどおり PHP
  - `aria-expanded` は、子のあるフォルダーにだけ付ける
  - 属性の値は `hsc_for_tpl()`。`parseText()` は、差し込んだ値の中の `[+id+]` も置き換えるため（段階 3 で確かめた。`hsc()` だけだと、題名の `[+id+]` が番号になる）
  - 子の入れ物は、行の中ではなく隣に置き、`aria-owns` で結ぶ。行だけにフォーカスの枠が付き、今の入れ子・字下げの CSS・`tree-dnd.js` がそのまま使える。WAI-ARIA の手引きの Navigation Treeview の例と同じ形
- **見た目の class は残す**（`treeNode`・`treeNodeSelected`・`publishedNode`・`unpublishedNode`・`deletedNode`・`notInMenuNode`・`protectedNode`・`emptyNode`・`rootNode`・`tree-row`・`tree-children`・`tree-node-title`）。外のテーマの CSS が選ぶ名前なので、変えて得るものが無い。選んでいる行で `treeNode` を `treeNodeSelected` に替える今の形も残す。乗せたときの色の詳細度（`tree.css:30-43`）がこれを前提にしている。
- **状態の置き場所は、それぞれ 1 つ。** 選んでいる行は class、フォーカスのある行は `tabindex="0"`、開いているかは `aria-expanded`。JS の写し（`openedArray`・`data-closing`・箱の `display`）は持たない。箱を隠すのは CSS（`aria-expanded="false"` の隣の `.tree-children` を隠す。動いている間の `.treeSlide` は除く）。セッションに保存する値は、その場で `aria-expanded="true"` の行から作る。
- **行を押したときの動きは `tree.ca` のまま、表で引く。** `{move: 'setMoveValue', parent: 'setParent', link: 'setLink'}` の 3 つは `window` の同じ名前の関数を呼び、`open` は `data-screen` の画面を開く。`docinfo`・`doclist` は、押した行の値でいつも上書きされていた内部の値なので消す。選ぶ画面の側に登録する新しい API は作らない。使う画面が 3 つと DocManager だけで、外のモジュールも `tree.ca` を使う約束になっている（`manager-shell.md:143`）。
- **操作は、`#treePane` で 1 回だけ受ける**（`click`・`contextmenu`・`keydown`）。行ごとには登録しない。ツリーの上のボタンは `data-tree-action="expand|collapse|trash|…"` で分ける。
- **PHP から JS への値は、`#treePane` の `data-tree-config`（JSON）だけ。** 文言・アイコンの URL・権限・読んでよいか。`tree.php` に残る JS は、最後の `EvoResourceTree.init()` の 1 行。部品の読み直しでは `#treePane` の中の script だけが動くので、この 1 行が、新しい部品に合わせ直すきっかけになる。`tree.js` を読む位置（`<aside>` の前）は変えない。`OnManagerTreeInit`・`OnManagerTreePrerender` で出す script が `window.tree` を使えるようにするため。
- **編集画面へは、イベント `evotree:placed` で知らせる**（`document` に出す。`detail` は `{id, from, to, parentTitle, menuindex, isfolder, path}`。`path` はルートから新しい親までの ID）。受けるのは新しい `manager/media/script/document-form.js` で、欄と `data-tree-parents` を合わせる。関数の呼び出しにしないのは、ツリーが「今どの画面が開いているか」を知らなくて済むため。段階 3 の名前の変更も同じイベントに載せられる。イベントは出した場で処理が終わるので、本文の取り直しより先に欄が合う、という今の順も保てる。本文を取り直すかの判断（`syncPaneAfterPlacement()` の後半）は 3 つの画面に共通なので、ツリーの側に残す。
- **「自分の子孫か」は `tree.isInside(id, ancestorId)` の 1 つにする。** `jscripts.tpl:571-591`・`move-document.js:20-45`・`tree.js` の `treePathTo()` が、それぞれ親をたどっている。DocManager の効いていない確かめは消す。
- **メニューを押したあとの処理を 1 つにする。** ツリーの `menuHandler()`（`tree.php:477-565`）と一覧の `EvoDocumentActions.menu()`（`document-actions.js:136-176`）は同じことをしている。`EvoDocumentActions.perform(key, doc, returnQuery)` にまとめ、ツリーは「先に行を選ぶ」だけを足す。`menuHandler()` の「もう削除済みです」などの知らせは、その状態では項目が出ないので消す。
- **「ツリーの動き」と「リソースの決まり」の境目。** `evo-tree.js` の `EvoTree.create(rules)` は、開閉と動き・選択・フォーカス・キー・クリックの振り分け・行を見せるスクロールを持つ。ページの番号も URL も知らない。行の鍵は `data-id` の文字列で、数とは決めない。#2328 で確かめると次のとおりで、分岐は要らない。

| rules の項目 | リソース（今回作る） | エレメント（#2328。作らない） |
| --- | --- | --- |
| `data-id` | `12` | `chunk:12`・`category:chunk:3` |
| `load(node)` 子の HTML | `a=1&f=nodes&parent=12` | 種類とカテゴリーで取る断片 |
| `activate(node)` 押したとき | `tree.ca` の表 | 編集画面 `a=78&id=12` |
| `menu(node, at)` | `#mx_contextmenu` と `perform()` | 種類ごとのメニュー |
| `saveOpened(keys)` | セッション | 同じ形 |
| ドラッグ（`tree-dnd.js`） | 今の `resourceTreeDragRules` | カテゴリーの変更 |

- **`EvoTree` には、リソースだけの機能を入れない。** ゴミ箱・並べ替えの小窓・「開いているリソースのフォルダだけを開く」・「残り N 件を表示」・置く処理・本文との連動は `resource-tree.js` に置く。「残り N 件」の行は、`rules.activate()` に行として渡す。
- **サーバーの描画は `ResourceTreeView` クラスにする**（`manager/includes/controls/resource_tree_view.class.php`）。`ResourceTree` は並び・見え方の決まり、`ResourceTreeView` は問い合わせと行の HTML。`$opened`・`$shownRows`・`$privateweb` などのグローバル変数は、クラスの値にする。
- **プラグインに渡す行の HTML は、いつも閉じた形にする。** 子の入れ物の中に印を置いて行を作り、`OnManagerNodeRender` のあとで印を子の HTML に置き換える。印が無ければ（丸ごと替えた行）子は出さない。イベントの起きる順（親が先）は変えない。
- **根の描き直しは、開閉の状態を同じ要求に載せて POST する。** 保存してから取り直す 2 回の要求（`refreshTreeInPlace()`）と、100 ミリ秒待つ読み直し（`menu.php:193`）が 1 回になる。`a=1` の POST はトークンを確かめるので、`Evo.post()` で送る。ページを開いた最初の 1 回は状態を送らず、セッションの値で描く。根を描き終えるまで保存しない（空で上書きしないため）。
- **印の `span` を 1 つにまとめる。** `#treeSortState`・`#binFull`・`data-tree-opened` は、根の応答の `<div hidden data-tree-state data-sort data-trash>` だけにする。「すべて展開」の開いた ID は `aria-expanded` から分かるので要らない。`data-tree-split` は残す。
- **キーの割り当て**（段階 5）。WAI-ARIA の手引きに合わせ、文字キーでの頭出しと `*` は入れない。Firefox の拡張 Vimium は、入力欄の外で文字キーを横取りするため。修飾キー（Shift+F10 を除く）と一緒なら何もしない。

| キー | 動き |
| --- | --- |
| 上・下 | 見えている前・次の行 |
| 右 | 閉じたフォルダーを開く。開いていれば最初の子へ |
| 左 | 開いたフォルダーを閉じる。ほかは親へ（RTL の言語では左右が逆） |
| Home・End | 最初・最後の行 |
| Enter・Space | 行を押したのと同じ（Q5） |
| メニューキー・Shift+F10 | その行のメニュー。閉じるとフォーカスが行に戻る |
| F2 | 使わない。#2334 の段階 3 が使う |

  - ツリーの中で Tab が止まる行は 1 つだけ。選んでいる行、無ければ最初の行
  - 行を押したら、JS でその行へフォーカスを移す。`draggable` の付いた要素では、Firefox がフォーカスを移さないことがあるため（要確認。JS で移せば、どちらでも同じになる）
  - 描き直しでフォーカスのある行が消えたら、同じ `data-id` の行、無ければ親へ戻す
- **ツリーの上のボタンの表（`table` の入れ子）、並べ替えの小窓の形、アイコンは変えない。** 見た目の刷新（#2335）の仕事。

### 外から使われうるものと扱い

| もの | 1.2.6J | 1.3.1J | 使うところ（同梱） | 扱い |
| --- | --- | --- | --- | --- |
| `tree.ca` | あり | あり | `jscripts.tpl`・`move-document.js`・`move_document.processor.php`・DocManager | 残す |
| `tree.updateTree` など 6 つ | あり（`reload` は 1.3 から） | あり | `menu.php`・`jscripts.tpl`・DocManager | 残す（Q4） |
| `tree.resizeTree` | あり | 空の関数 | なし | やめる（Q4） |
| `setMoveValue`・`setParent`・`setLink`（選ぶ画面が用意する） | あり | あり | 3 画面 | 残す |
| `itemToChange` などの変数、`showPopup` などの関数 | あり | あり（`hideMenu`・`_rc` は 1.4 で済み） | なし（`smoke.js` の `updateTree()` だけ） | やめる（Q1） |
| `id="node…"`・`id="c…"`・`#treePane`・`#treeHolder`・`#treeRoot`・ボタンの id | あり | あり | 3 画面・`shell.css` | 残す |
| `p`・`id="s…"`・`id="p…"`・`id="f…"` | あり | あり | 3 画面 | やめる（Q3） |
| `#binFull`・`#treeSortState` | `#binFull`（印だけ。件数なし） | `#binFull`（件数つき） | なし | まとめる。ゴミ箱のボタンを本体が合わせるためだけの隠れた印なので、聞かない |
| `OnManagerTreeInit`・`TreePrerender`・`TreeRender` | あり | あり | なし | 残す。出る場所も同じ |
| `OnManagerNodePrerender`・`NodeRender` | あり | あり（`spacer`・`pad` は 1.3 で無くなった） | なし | 形を変えて残す（Q2） |
| `#mx_contextmenu` と `data-menu-item` | あり | 中は 1.4 で変更済み | なし | 残す |
| `a=1&f=nodes` の引数 | あり | あり | `tree.js` だけ | 内部のもの。変える |

`1.3.1J` の列の根拠は、`git show release-1.3.1J:manager/frames/{tree,nodes}.php`。行の `onclick` の形と `itemToChange` などの名前は、1.2.6J から 1.3.1J まで変わっていない。

## Outcomes & Retrospective

2026-12-23 に完了処理をした。PR は 5 本（#2342・#2345・#2346・#2347・#2349）で、Issue #2341 は閉じた。

- できたこと: ツリーの動き（`evo-tree.js`）とリソースの決まり（`resource-tree.js`）が分かれ、行の HTML は 1 つのひな形になった。矢印キーで移れ、読み上げソフトにもツリーだと伝わる。その場での名前の変更（#2334 の段階 3）は、この土台の上に入った。
- 見込みとの違い: 行数は見込みほど減らなかった（段階 4 は −220 の見込みに対して −87、段階 5 は +110 に対して `evo-tree.js` だけで約 +240）。部品の約束の説明と、描き終える前・読み直しのあとの扱いが要った。
- 残り: エレメントのツリー（#2328）は、時期を本人が決めるまで着手しない。下調べは Issue のコメントにある。
- 学び: イベントの値の変え方は、計画の記述が誤りで、段階 1 で動かして初めてわかった。smoke のまれな失敗は、製品ではなく検証のスクリプトの書き方が原因だった。

## Context and Orientation

用語:

- ツリー: 管理画面の左の、ページ（リソース、文書とも呼ぶ）の親子の一覧。行は 1 つのページ
- シェル: 管理画面の枠。上のメニュー・左のツリー（`#treePane`）・本文（`#mainPane`）が 1 つのページにあり、画面を移るときは本文だけを差し替える（`manager/media/script/shell.js`）。以前はフレームだったので、`top.tree`・`parent.main` という書き方が残っている
- 部品の読み直し: `EvoShell.reloadTree()`。`#treePane` を丸ごと取り直す。ページの保存のあとなどに動く
- 行のイベント: 行を描くたびに、サイトのプラグインを呼ぶ仕組み

今の流れ:

1. `manager/actions/header.inc.php:213` と `a=1&f=tree` が `manager/frames/tree.php` を出す。中の JS（`:30-300`・`:470-567`・`:578-605`）が、メニュー・開閉・行を押した動き・文言を持つ
2. `tree.php` の最後の `restoreTree()` が `a=1&f=nodes` を呼び、`manager/frames/nodes.php` の `getNodes()` が行の HTML を返す。`expandAll` は 0（閉じて）・1（全部開いて）・2（セッションの `openedArray` のとおりに開いて）
3. 行の `onmousedown` が `itemToChange` などに値を入れ、`onclick` が `treeAction()`・`showPopup()`・`toggleNode()` を呼ぶ
4. `manager/media/script/tree.js` が、読み込み・選択・自動の折りたたみ・ゴミ箱・並べ替えの小窓・ドラッグのあとの処理を持つ。`tree-dnd.js` はドラッグの動きだけで、決まりは `tree.js` の `resourceTreeDragRules`
5. 移動の画面（`move-document.js`）・編集画面の親とリンク先（`jscripts.tpl:496-591`）・DocManager は、`tree.ca` を変え、行が押されると `setMoveValue()`・`setParent()`・`setLink()` が呼ばれるのを待つ。画面を移ると `shell.js:367-370` が `open` に戻す
6. ドラッグのあとは `tree.js` の `syncPaneFields()`（`:903-940`）が、編集画面の親・並び順・フォルダーかどうかの欄を書き換える。古い値のまま保存すると元の場所へ戻るため

関わる設定: `tree_page_click`（押したときの画面。auto・27・3）、`limit_by_container`（「残り N 件」にする件数。既定 100、空なら全部、0 ならフォルダーだけ）、`resource_tree_node_name`（行に出す項目）、`tree_show_protected`、`manager_treepane_trim_title`、`enable_draft`、`resource_tree_show_deleted_default`、`manager_tree_narrow`（細いツリー）、`allowed_parents`（利用者ごとの、許可するリソースの範囲）。

関連する docs: `assets/docs/manager-shell.md`（ツリーの節・「frameset 時代の名前の互換」・「リソースの右クリックメニュー」）、`deprecations.md`、`events-and-plugins.md`、`manager-components.md`、`permissions.md`、`theme-variables.md`。前の段階の計画は `.agent/plans/archive/2026-12-23-resource-tree-drag-rename.md`。

## Plan of Work

危険の小さい順に、サーバー → JS の置き場所 → 行の HTML → 状態 → 新しい操作と進める。外に影響するのは段階 3 だけに集め、そこまでは動きを 1 つも変えない。

段階 1 は、HTML の応答をそのまま比べられるので、いちばん確かめやすい。クラスに移し、子の有無の問い合わせをまとめる。`tree.php` の末尾の関数（`select()`・`isSelectedTreeSortby()`・`tree_sortby_default()` など）は `ResourceTree` の並びの表に寄せる。

段階 2 は、行の `onclick` が呼ぶ名前を残したまま、JS を `tree.php` から `tree.js` へ移す。文言と権限は `data-tree-config` から読む。編集画面の欄の処理をイベントで渡し、メニューのあとの処理を一覧と 1 つにする。

段階 3 で、行のひな形を 1 つにし、`onclick` と、それが使っていた変数をなくす。プラグインへの渡し方もここで変わる。外に知らせる変更はこの PR にまとまる。

段階 4 で、状態を 1 か所にしてから `tree.js` を `evo-tree.js`（動き）と `resource-tree.js`（決まり）に分ける。状態を先に片付けないと、分けた 2 つのファイルが互いの変数を触ることになる。

段階 5 で、フォーカスとキーを足し、`role` を付ける。`role="tree"` は、キーで動けるようになってから付ける。先に付けると、読み上げソフトに嘘をつくことになるため。

終わりの形:

| ファイル | 役割 | 行数（見込み） |
| --- | --- | --- |
| `manager/frames/tree.php` | ボタン・小窓・サイト名の行・イベント・設定の JSON | 210 |
| `manager/frames/nodes.php` | 要求を読み、クラスを呼ぶ | 70 |
| `manager/includes/controls/resource_tree.class.php` | 並び・見え方の決まり | 130 |
| `manager/includes/controls/resource_tree_view.class.php`（新規） | 問い合わせと行の HTML | 430 |
| `manager/media/script/evo-tree.js`（新規） | ツリーの動き | 420 |
| `manager/media/script/resource-tree.js`（新規。`tree.js` は無くなる） | リソースの決まり | 580 |
| `manager/media/script/document-form.js`（新規） | 編集画面の欄を、ツリーでの移動に合わせる | 60 |

## Concrete Steps

### 共通の準備

#2339・#2340 が main に入ってから、main を元に切る。段階 1〜4 は Issue に紐づけないブランチ（`refactor/2341-tree-foundation`・`-tree-scripts`・`-tree-rows`・`-tree-state`）、段階 5 だけ `gh issue develop 2341 --name refactor/2341-tree-keyboard` で切る。紐づいたブランチの PR は、マージで Issue を閉じるため。前の段階がマージ待ちなら、そのブランチを base にした PR で積む。

検証環境は `.claude/skills/adaptive-validation-runner/references/environment.md` に従って起動する。

    docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in <変えた PHP>; do php -l "$f" || exit 1; done'
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    NODE_PATH=<作業用>/node_modules node .github/validation/smoke.js

期待する結果は、`No syntax errors detected`、`OK (…)`、`N/N PASS`。

### 記録するスクリプト（段階 1 の前に作る。リポジトリには入れない）

作業用の場所に 3 本置き、段階ごとに「前の段階の先端」と「今」で動かして突き合わせる。ずっと残す確かめは `smoke.js` へ足す。

1. `record-nodes`: `a=1&f=nodes` の応答を保存する。組み合わせは次の表。ページは、公開・非公開・ゴミ箱・メニューに出ない・下書き（予約・採用の失敗も）・ウェブリンク・限定公開・子の無いフォルダー・引用符と `<` と `[+id+]` を含む題名・全角英数を 1 つずつ含む
2. `record-screen`: ブラウザーで決まった操作を行い、操作ごとに、行の意味（番号・親・深さ・文字・アイコン・class・説明・開閉・選択）、送った要求（方法・番号・値）、DB（親・並び順・フォルダーか）、セッションの開閉、出たダイアログ、JS のエラーを書き出す。行の意味は、古い HTML と新しい HTML の 2 つの読み取りが同じ形を返すようにする
3. `measure`: 約 900 行を開いたツリーで、応答の時間とバイト数、差し込みから描き終わるまで、フォルダーを開くまで、`dragover` の処理の時間を 10 回ずつ測り、中央値を出す

| `record-nodes` の軸 | 値 |
| --- | --- |
| 利用者 | 管理者、文書グループで絞る利用者（`tree_show_protected` オン・オフ）、`allowed_parents` のある利用者 |
| `expandAll`・続き | 0・1・2、`offset`、`shown` |
| 並び | 6 つの列 × 昇順・降順 |
| 設定 | `resource_tree_node_name` の 6 通り、`tree_page_click` 3 通り、`limit_by_container`（100・5・0・空）、ゴミ箱の開閉、`enable_draft`、RTL の言語 |
| プラグイン | 無し、後の表の 5 種類 |

軸の全部の掛け合わせはしない。1 つの軸ずつ変え、`limit_by_container` × `expandAll` × 利用者だけ掛け合わせる。

### 段階 1: サーバー側の整理

| コミット | 変えるファイル | 期待する結果 |
| --- | --- | --- |
| `refactor(manager): ツリーの行の描画をクラスに分ける` | `nodes.php`、`resource_tree_view.class.php`（新規） | `record-nodes` の前後の差が 0 |
| `perf(manager): ツリーのフォルダーごとの子の問い合わせをまとめる` | `resource_tree_view.class.php`。`tree_visibility_condition()` に表の別名を渡せるようにし、`EXISTS` の列を足す | 差が 0。900 行で問い合わせの数がフォルダーの数だけ減る。MySQL 5.7 の `ONLY_FULL_GROUP_BY` で通る |
| `refactor(manager): ツリーの並べ替えの選択肢を 1 つの表にする` | `tree.php`、`resource_tree.class.php` | 小窓の選択肢と既定の並びが同じ |

### 段階 2: JS をファイルへ、編集画面の側へ

| コミット | 変えるファイル | 期待する結果 |
| --- | --- | --- |
| `refactor(manager): リソースのメニューの処理をツリーと一覧で 1 つにする` | `document-actions.js`、`tree.php`、`resources_list.static.php` | 15 項目それぞれの要求と確認の文言が同じ。一覧では戻り先の引数も同じ |
| `refactor(manager): ツリーの中の JS をファイルへ移す` | `tree.php`、`tree.js` | `tree.php` の JS は初期化の 1 行。`record-screen` の差が 0。部品の読み直しのあとも、ゴミ箱のボタン・ピン・自動の折りたたみの印が合う |
| `refactor(manager): ツリーでの移動に編集画面の欄を合わせる処理を、編集画面の側へ移す` | `document-form.js`（新規）、`mutate_content/functions.php`、`tree.js` | smoke の「応答を待つあいだに入力を始めたら」「元の親の投稿画面も」「番号がずれた兄弟の投稿画面も」が通る |
| `refactor(manager): 親をたどる確かめを tree.isInside() にまとめる` | `tree.js`、`jscripts.tpl`、`move-document.js`、DocManager の `main.tpl` | 自分・子孫を選ぶと今と同じ文言で断る。DocManager は今と同じに選べる |

画面を開くたびに動く `jscripts.tpl:8-10` の `saveFolderState()` は、開閉のたびに保存されているので段階 4 で消す。段階 2 では残す。

### 段階 3: 行の HTML と操作の受け方

| コミット | 変えるファイル | 期待する結果 |
| --- | --- | --- |
| `refactor(manager)!: ツリーの行を 1 つのひな形と data 属性にする` | `resource_tree_view.class.php`、`tree.php`、`tree.js`、`tree-dnd.js` の使う側、`jscripts.tpl`・`move-document.js`、`tree.css`・`shell.css` | 応答に `onclick=`・`onmousedown=`・`oncontextmenu=` が 0 件。行の意味の差が 0。`tree.php` も 0 件 |
| `fix(manager): 開いたフォルダーの行も、閉じた HTML をプラグインへ渡す` | `resource_tree_view.class.php` | 下のプラグインの表 |
| `test(validation): …` | `smoke.js`（`#s<ID>` → `#node<ID> > .tree-row > .tree-toggle`、`[oncontextmenu]` → `.treeNode`、`updateTree()` → `tree.updateTree()`） | 全部 PASS |
| `docs: …` | `deprecations.md`（やめた名前と書き換え方）、`events-and-plugins.md`（ツリーの 5 つのイベントと、`$modx->event->cm->setParam()` で変えられる値の一覧。今は記述が無い）、`manager-shell.md`（143・145・177・178 行目あたりの「名前を変えない」を直す） | |

### 段階 4: 状態とファイルの分け方

| コミット | 変えるファイル | 期待する結果 |
| --- | --- | --- |
| `refactor(manager): ツリーの開閉を aria-expanded の 1 か所で持つ` | `tree.js`、`resource_tree_view.class.php`、`shell.css` | `openedArray` が無い。「開閉の復元」の表のとおり |
| `fix(manager): ツリーの開閉の保存を POST にし、描き直しと 1 つの要求にまとめる` | `nodes.php`、`tree.js`、`menu.php`、`jscripts.tpl` | 1,500 のフォルダーを開いて再読み込みしても、開いたまま。保存の要求の URL に ID が並ばない |
| `refactor(manager): ツリーの動きとリソースの決まりを分ける` | `evo-tree.js`・`resource-tree.js`（新規）、`tree.js`（削除）、`tree.php` | `grep -nE "index\.php|menuindex|mainPane" manager/media/script/evo-tree.js` が 0 件 |
| `docs: …` | `manager-components.md`（`EvoTree` を一覧に足す）、`manager-shell.md`、`tree.js` を指す docblock | `git grep "tree\.js"` に、ファイルブラウザーの `js/tree.js` だけが残る |

### 段階 5: キーボードと読み上げ

| コミット | 変えるファイル | 期待する結果 |
| --- | --- | --- |
| `feat(manager): リソースツリーをキーボードで移れるようにする` | `evo-tree.js`、`resource-tree.js`、`resource_tree_view.class.php`、`tree.php`（サイト名の行。`role="tree"`）、`tree.css`（`:focus-visible` の枠） | 「キーの割り当て」の表のとおり |
| `test(validation): …`・`docs: …` | `smoke.js`、`manager-shell.md` | 全部 PASS |

アイコンの `img` には `alt=""` を付け、名前に混ざらないようにする。`role="tree"` は `#treeHolder` の中の、サイト名の行と `#treeRoot` を包む `div` に付け、名前はサイト名にする。「残り N 件を表示」の行も `treeitem` にし、Enter で読み込んだら、増えた最初の行へフォーカスを移す。「空のフォルダ」の行は移る先に入れない。

各段階の PR の前に、`/doc-audit`、review-agent の `/review-diff`、配布 zip の大きさの main との差（基準は `release-process.md` の 1.9 MiB）を確かめる。

## Validation and Acceptance

### 全部の段階に共通

- smoke のツリーの項目（今 21 件。ドラッグ 10・並べ替え 9・右クリックメニュー 2）が全部 PASS
- `record-screen` の前後の差が、その段階の表に書いた違いだけ。操作は、開く・閉じる（動きの途中の押し直しも）、全部開く・閉じる、並べ替え、ゴミ箱の開閉、続きの読み込み、行を押す（`tree_page_click` 3 通り）、メニューの 15 項目、ドラッグと「元に戻す」、別の入口（一覧）から編集画面を開いたときの選択と自動の折りたたみ、保存のあとの部品の読み直し
- PHP 7.4 と MySQL 5.7 でツリーが出る。PHP のエラーログと、ブラウザーのコンソールに新しい警告が無い
- Chromium と Firefox。7 テーマは、ツリーの部分のスクリーンショットを前後で比べる（段階 3・4 は差が無い、段階 5 はフォーカスの枠だけ）
- 速さは、約 900 行のツリーで、`measure` の各値が前の段階の 1.1 倍以内。段階 1 はサーバーの時間、段階 3 はバイト数が減る

### ツリーを通る入口

段階 2〜4 では、この表の全部を手か `record-screen` で通す。根拠は、`tree.ca`・`setMoveValue`・`setParent`・`setLink`・`window.tree` などの grep（`assets`・`manager`・`install`）。

| 入口 | 期待する結果 |
| --- | --- |
| 行を押す（ふだん） | 設定どおりの画面が開き、行が選ばれる |
| 移動の画面（a=51）で行を押す。一覧からの複数の移動も | 移動先が入る。自分・子孫は断る。ルートに置けない利用者では、サイト名の行を断る |
| 編集画面の親の鍵を開けて行を押す | 親が入り、未保存の印が付く |
| ウェブリンクのリンク先の鍵を開けて行を押す | リンク先が入る |
| DocManager の並べ替えのタブで行を押す | 親が選べる。別のタブでは、押しても開かない（`tree.ca` が空） |
| 移動先を選ぶ途中で別の画面へ移る | 行を押すと、ふつうに開く |
| DocManager の更新のあと・メニューの「ツリーを再読み込み」 | ツリーが新しくなり、開閉が残る |
| `view_document` の無い利用者 | 枠だけで、行は読まない |
| ツリーの無い画面（`chromeless`・QuickManager の編集） | エラーが出ず、親の鍵は何もしない |

### プラグインの表（段階 1〜3。検証用のプラグインを入れて確かめる）

| プラグイン | 段階 1・2 | 段階 3 から |
| --- | --- | --- |
| `$modx->event->cm->setParam('icon', …)` で替える | 変わらない | 変わらない |
| `$modx->event->cm->setParam('nodetitleDisplay', …)` で印を足す | 変わらない | 変わらない |
| `OnManagerNodePrerender` で HTML を返す（行の前に出る） | 変わらない | 変わらない |
| `OnManagerNodeRender` で `node` の一部を置き換えて返す | 変わらない | 開いたフォルダーでも、閉じた HTML が渡る |
| `OnManagerNodeRender` で行を丸ごと替える | 開いたフォルダーで入れ子が崩れる（今と同じ） | 崩れない。その行の子は出ない |
| `OnManagerTreeInit`・`TreePrerender`・`TreeRender` で HTML と script を出す | 変わらない | 変わらない（script から `tree.ca` と `tree.updateTree` が見える） |

### 開閉の復元（段階 4）

| 操作 | 期待する結果 |
| --- | --- |
| いくつか開いて、画面を再読み込み・ログインし直し（セッションが残る間） | 今と同じに開く（自動の折りたたみがオンなら、本文の文書の親だけ） |
| A の中の B を開き、A を閉じて、すぐ A を開く | B は開いている（今と同じ） |
| A の中の B を開き、A を閉じて再読み込みし、A を開いて、もう一度再読み込み | A は開き、B は閉じている。今は B が開いて出る（見えているとおりにする） |
| ツリーを描き終える前に編集画面を開く・別の画面へ移る | 開閉が消えない |
| ほかのタブで開閉したあと、このタブで開閉 | あとの操作が残る（今と同じ） |

### 段階 5 の完了条件

| 操作 | 期待する結果 | 確かめ方 |
| --- | --- | --- |
| Tab でツリーに入り、上下・左右・Home・End | 「キーの割り当て」の表のとおり。見えない行は縦にスクロールして出る（上のボタンの帯に隠れない） | smoke |
| Enter | 行を押したのと同じ。続けて下を押すと次の行へ移る | smoke |
| 編集画面に未保存の変更があるときに Enter | 今の確認が出る。取りやめるとフォーカスは行に残る | smoke |
| メニューキー → Esc | その行のメニューが出て、閉じると行に戻る | smoke（Chromium）、手で（Firefox） |
| 閉じたフォルダーで右（子の読み込みが遅い） | 読み終えてから、もう一度右で最初の子へ。待つ間に上下へ移っても、引き戻されない | `record-screen` で応答を止めて |
| フォーカスのある行をドラッグで動かす・描き直す | 同じ行にフォーカスが残る | smoke |
| 細いツリー（`manager_tree_narrow`）で Tab で入る | 広がり、ツリーを出ると縮む（`shell.css` の `:focus-visible` の決まりのまま） | 手で |
| マウスで行を押す | フォーカスの枠は出ない。見た目は今と同じ | スクリーンショット |
| Firefox + Vimium | 矢印・Enter が届く | 本人の確認 |
| 読み上げ | アクセシビリティーのツリー（Playwright の `ariaSnapshot()`）に、`tree` と、深さ・開閉・選択の付いた `treeitem` が出る | smoke |

本人の確認は、段階 3（右クリックの範囲）と段階 5（キーボード）で、お試し環境を用意して行う。ほかの段階は見た目も操作も変わらないので、比べた結果を PR に書く。

## Idempotence and Recovery

- DB の形は変えない。セッションの `openedArray` も、ID の配列という形を変えないので、どの段階のコミットを戻しても、そのまま読める
- 段階 1・2・4 は、戻しても外への影響が無い。段階 3 を戻すと、プラグインの値の形も戻る
- JS のファイルを差し替えた直後に古い画面を開いたままのタブでは、古い JS が新しい行の HTML を受けることがある。シェルを読み直せば直る。`manager_asset()` が版を付けるので、新しく開いたページでは起きない
- 中断したら、Progress と `git log` で済んだコミットを確かめ、`record-nodes`・`record-screen` を前の段階の先端で取り直してから続ける
- 検証用のページとプラグインは、名前を決めて使い捨てにし、最後に消す（`EVO_VALIDATE_NAME`）
- 実装と検証が済んだら、「ExecPlan の実装と検証が完了した」ことを先に伝え、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」に進む

危ないところ:

- 段階 3 は、行の HTML・操作・プラグインの値が一度に変わる。ひな形だけ先に変えて `onclick` を残す分け方は、同じ値を 2 通り持つ時期ができるので採らない。代わりに、その前の 2 段階で置き場所を片付け、段階 3 の差分を「形」だけにする
- 段階 4 の、描き終える前の保存。ここを誤ると、利用者の開閉が全部閉じる
- ドラッグの部品は `.tree-row` と `#node<ID>` の形を前提にしている。段階 3 で形を変えないこと（`data-id` へ読み替えるのは、使う側の `treeNodeId()` などだけ）

## Artifacts and Notes

- Issue: #2341
- 親: #2333
- 前提: #2339・#2340（#2334 の段階 1・2）のマージ
- 待っているもの: #2334 の段階 3（名前の変更）、#2328（エレメントのツリー）
- 対象外: #2335（アイコンの描き直し）、#2328 の中身、ファイルブラウザーのフォルダーのツリー（`manager/media/browser/evo/js/tree.js`。別の部品で、独立したページでも動く）
- ブランチ: 段階 1 は `refactor/2341-tree-foundation`（PR #2342）、段階 2 は `refactor/2341-tree-scripts`（PR #2345）、段階 3 は `refactor/2341-tree-rows`（PR #2346）、段階 4 は `refactor/2341-tree-state`（PR #2347）、段階 5 は `feat/2341-tree-keyboard`（PR #2349。段階 4 の上に積む。Issue に紐づけない。最後の PR で Closes を書いても、紐づけていないのでマージまで閉じない）。どれも Issue に紐づけない
- #2334 の計画の段階 3 は、`menuHandler()`・`itemToChange`・`span.treeNodeSelected` を前提に書いてある。この計画の段階 5 のあとで、`EvoDocumentActions.perform()`・`data-*`・`EvoTree` の選んでいる行に読み替えて直す

段階 5 で確かめたこと: `aria-owns` の入れ子は、Chromium（CDP の読み上げの木）と Firefox で正しい深さになった（WebKit は Playwright の読み上げの木に役割が出ず、確かめられない）。Firefox の smoke の通しは、段階 4 の先端でも同じ所（`#node99917` 待ち、画像の要求の止まり）で止まる。前からの不安定さ。

未確認のこと: Firefox で `draggable` の付いた行を押したときのフォーカス（段階 5 の初めに確かめる）。`aria-owns` で結んだ入れ子を、NVDA と Firefox が正しい深さで読むか（読まなければ、深さは `aria-level` が持つので、入れ子を `role="none"` で包む）。Vimium が Esc を横取りするか（右クリックメニューを閉じる操作に関わる。今も同じ）。

## Interfaces and Dependencies

- 外部のライブラリは足さない。PHP 7.4・MySQL 5.7 で動く書き方にする
- 足すもの（PHP）: `ResourceTreeView`（`children(int $parent, int $level, …): string`、`more(int $parent, int $offset): string`、`root(): string`）、`ResourceTree::sortOptions(): array`
- 足すもの（JS）: `EvoTree.create(rules)`（返すもの: `open(id)`・`close(ids)`・`isOpen(node)`・`openedIds()`・`select(id)`・`isInside(id, ancestorId)`・`setRows(html)`）、`EvoResourceTree.init()`、`EvoDocumentActions.perform(key, doc, returnQuery)`、`tree.isInside(id, ancestorId)`、イベント `evotree:placed`
- 変えるもの: 行の HTML、`OnManagerNodePrerender`・`OnManagerNodeRender` の値（Q2。`pagetitle` と `url` は、引用符つきの JS の文字列から、属性に入れるための HTML エスケープ済みの値になる）、`a=1&f=nodes` の開閉の保存（GET → POST）
- 無くすもの: `manager/media/script/tree.js`（段階 4）、Q1・Q3・Q4 の名前
- 変えないもの: `tree-dnd.js` の `EvoTreeDnd.bind(rules)`、`tree.ca` と選ぶ画面の 3 つの関数、`EvoShell.reloadTree()`、`data-tree-document`・`data-tree-parents`、a=145・146 の要求と応答、`DocumentMenu` の表、localStorage の `evo.tree.autoCollapse`
