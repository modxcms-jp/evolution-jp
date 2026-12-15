# ExecPlan: ファイルブラウザのキー操作と選択の操作を整理し、矢印キーとスペースキーで選べるようにする

## Purpose / Big Picture

ファイルブラウザ（ファイル管理 `a=31` とファイルピッカー）の一覧で、矢印キーで項目を移り、スペースキーでファイルを選ぶ・外すことができるようにする。マウスを使わずに、複数のファイルを選んでコピー・移動・削除まで進められるようになる。

その前に、ばらばらに書かれているキー操作（`keydown` が 3 つ）と選択の操作（クリック・囲み選択・右クリックがそれぞれ `state.selection` を書き換える）を 1 か所ずつにまとめる。まとめる 2 段階は動きを変えず、記録用のスクリプトで変更前と同じであることを確かめる。最後の段階で矢印とスペースを足す。

用語:

- ファイルブラウザ: `manager/media/browser/evo/` の画面。入口が 2 つある。ファイル管理（メニューの「ファイル管理」、`index.php?a=31`。入口の JS は `js/manage.js`）と、ファイルピッカー（画像の TV などからファイルを選ぶ画面。`browser.php`。シェルのモーダルで開くときと、単独のページで開くときがある。入口の JS は `js/picker.js`）。
- 一覧: ファイルブラウザの右側の、フォルダとファイルが並ぶ部分（`[data-role="grid"]`。スクロールする入れ物は `[data-role="dropzone"]` の `.evo-fb-main`）。
- リスト表示とアイコン表示: 一覧の 2 つの見せ方。`state.view` が `'list'` のとき 1 行 1 項目（見出しの行つき）、`'grid'` のときサムネイルのタイル。ツールバーの `[data-role="view-toggle"]` で切り替え、`localStorage` の `evoFb.<入口>.view`（`picker` か `manage`）に残る。
- 選択: 一括の操作（コピー・移動・削除など）の対象になっているファイル。`state.selection`（ファイル名の `Set`）に入り、項目に `.is-checked` が付き、下に選択の帯が出る。フォルダは選択に入らない。
- フォーカス: キーを受ける要素。ブラウザが枠（フォーカスリング）で示す。今はファイルの名前のボタン（`[data-role="name"]`）とフォルダのボタン（`.evo-fb-item-main`）に Tab で止まる。この Issue では「フォーカスを移す」と「選択を変える」を別のこととして扱う。
- 範囲の起点: Shift+クリックで範囲を選ぶときの始まりのファイル。今は `grid.js` の変数 `lastClickedFile`。
- 囲み選択: 一覧の何も無い所からドラッグして、四角に触れたファイルを選ぶ操作（`js/marquee.js`）。
- 記録用のスクリプト: Playwright（ブラウザを自動で操作する道具）で一覧を操作し、操作ごとの状態（選択・フォーカス・開いたダイアログなど）を JSON Lines に書き出すスクリプト。変更前と変更後で同じ操作を流し、`diff` で比べる。

## Progress

- [x] (2026-12-14) M0: 検証環境を 2 つ（基点 a181bd7b1 と作業ブランチ）立て、基点を記録した。2 回流して `diff -r` が空
- [x] (2026-12-14) M1: 一覧のキー操作を `KEY_BINDINGS` と `onListKeydown` にまとめた（db53154ff）。記録が基点と同じ（差なし）
- [x] (2026-12-14) M2: 選択の操作と範囲の起点を `js/selection.js` にまとめた（4e766696c）。記録が基点と同じ（差なし）
- [x] (2026-12-14) M3: 本人の決定（Decision Log の 14）の動きで、矢印・Ctrl+矢印・Shift+矢印・スペースを足し、`filebrowser.css` にフォーカスの枠を足した（bad9e7f18）。記録の差は R39・R40・R43・R44 と下流の R45a だけ、追加の確認は 16 の組み合わせで全 PASS
- [x] (2026-12-14) 配布 zip の大きさの差を測った（+4,428 バイト。Surprises の実装時の最後）
- [x] (2026-12-14) PR #2245 を作った
- [x] (2026-12-14) お試し環境で本人が触ったあとの直し: 開いたとき一覧にフォーカス、枠の二重をなくす、Ctrl+スペース、リスト表示の右で開き左で上へ（決定 16）
- [x] (2026-12-14) fable の設計の見直しで整理し（動きを変えない 5 コミット）、印を付ける式に変えた（6 コミット。決定 17）。記録の差は計画どおりの手順だけ、16 の組み合わせで全 PASS
- [x] (2026-12-14) Esc・Ctrl+A・Shift+Enter・ダイアログのボタンの左右矢印、キーの操作でカーソルのファイルに印を付けない（決定 18）。16 の組み合わせで確認し、自己レビューの中 1 件（Shift+Enter がフォルダ・編集できないファイルでボタンのクリックになる）を直した

## Surprises & Discoveries

- 2026-12-14（計画時）: Issue の試作（main 236e1b566）は、マージのコミットの上で試しただけで、差分はどこにも残っていない。試作の要点（Firefox の `keyup`、アイコン表示の列の数え方、フォルダのスペース）は Issue の本文を正にする。
- 2026-12-14（計画時）: 今の範囲の起点には、次のくせがある。M2 は動きを変えない段階なので、すべてそのまま残す（直すかは別の話。Decision Log の 6）。
  - 起点を動かすのはクリック（名前・サムネイル、修飾キーの有無を問わない）だけ。Shift+クリックのあとも、起点はそのクリックしたファイルに移る（エクスプローラは起点を残す）。
  - 囲み選択・右クリックで選択が変わっても、選択の解除のボタンを押しても、フォルダを移っても、起点は前のまま残る。フォルダを移ったあと Shift+クリックすると、前のフォルダの名前が今のフォルダに無ければ、クリックしたファイルだけが選ばれ、同じ名前があればそこからの範囲になる。
  - 起点が無いときの Shift+クリックは、Ctrl も押していれば足す・外す、押していなければそのファイルだけを選ぶ。
- 2026-12-14（計画時）: 右クリックメニュー（`js/contextmenu.js`）は `document` の capture で `keydown` を受け、矢印では `preventDefault()` だけをして伝わりを止めない。一覧の `keydown` にも同じ矢印が届くので、M3 の矢印は「右クリックメニューが開いているときは受けない」共通の条件に必ず入れる（今の 3 つの `keydown` も同じ条件を持っている）。
- 2026-12-14（計画時）: `.evo-fb-item:focus-within` の背景（薄い灰色）は、選んだ項目では `.is-checked` の背景に負ける。選んだ項目にフォーカスがあるかは、ボタンのフォーカスリングだけが示す。アイコン表示の項目は `overflow: hidden` なので、リングが欠けて見えないことがありうる（M3 で画面写真で確かめる。Decision Log の 11）。
- 2026-12-14（実装時）: ピッカーの `type=images` のルートは `rb_base_dir` の `content/images/` なので、試すファイルは `assets/images/fb1810/` ではなく `content/images/fb1810/` に置いた（ファイル管理では `folder=content/images/fb1810`、ピッカーでは `folder=fb1810`）。
- 2026-12-14（実装時）: R45 の Shift+クリックの相手を `p04` から `p07` に変えた。`p04` は R25〜R27 の切り取りと貼り付けで `dest/` へ移っていて、今のフォルダに無いため。
- 2026-12-14（実装時）: R40 のあとの Esc は、名前の変更の入力欄があるときだけ押す。M3 ではスペースで入力欄が出ないので、いつも押すと Esc が別の所（ピッカーのモーダルを閉じるなど）に効いてしまう。
- 2026-12-14（実装時）: 行の操作のアイコンは、項目にポインタもフォーカスも無いあいだ隠れていて、スクリプトの `.focus()` が効かない。check の「行の操作のアイコンでスペース」は、名前のボタンから Tab で届く形にした。
- 2026-12-14（実装時）: M3 の記録の R45a（`p02` だけを選ぶ）の差は、R43・R44 で選択が変わったことの下流。基点では R45a の前の選択が空なので `evofb:selectionchange` が 1 回、M3 では矢印で `p02`（リスト表示）や `p08`（アイコン表示）が選ばれているので、空にする 1 回と `p02` を選ぶ 1 回の 2 回になる。最後の選択とフォーカスは同じ。
- 2026-12-14（実装時）: M2 の 1 回目の記録で、Firefox のピッカーのモーダルの貼り付けのあとの読み込み直しが 1200 ミリ秒を超え、記録が基点とずれた（R23b の `evofb:navigate` が出る前に状態を取り、R24 でフォーカスが `body` になった）。コードの違いではなく待ちの足りなさなので、貼り付け（R23・R26）のあとの待ちを 2000 ミリ秒にした。流し直した記録（`out/m2b`）は基点と同じ。
- 2026-12-14（実装時）: Firefox はリスト表示で名前のボタンにフォーカスがあるとき、表が受けない左右の矢印でフォーカスを外す（`body` に移る）ことがある（基点の同じ経路では起きなかった。最小の再現は特定できなかった）。フォーカスが外れると一覧のキー操作が効かなくなるので、リスト表示でも左右を受けて既定の動きを止める形に変えた（決定 9）。check は「左右では動かず、フォーカスが項目に残り、続けて上下が効く」で 16 の組み合わせ全 PASS。
- 2026-12-14（実装時）: Firefox は、スクリプトの `.focus()` のあとにスペースを押しただけでは `:focus-visible` にならないことがある。フォーカスの枠の画面写真は、矢印で移ってから撮った。
- 2026-12-14（実装時）: 配布 zip の差は +4,428 バイト（基点 1,900,247、作業ブランチ 1,904,675）で、見込み（約 2 KB）を超えた。M3 の動きが本人の決定で増えた（Ctrl+矢印・Shift+矢印・フォルダへ移ったときの扱い・起点の `keepAnchor`）のと、表とモジュールの先頭のコメントの分。重なった処理は残っていない（キーの判定は `keyMatches()`、選択の書き換えは `js/selection.js` だけ）。

- 2026-12-14（お試しのあと）: TinyMCE のピッカーはシェルのモーダルではなく、TinyMCE 自身のダイアログの中の iframe で開く。Firefox ではその iframe で、開いた直後の `focus()` が効かず、一覧にフォーカスが入らない（作業の前から同じ。100 ミリ秒ほどあとなら効く）。待って置き直す手当ては場当たりになるので入れていない。
- 2026-12-14（お試しのあと）: 整理しても配布 zip は小さくならず、コメントの分だけ増えた（整理の先端で 860467a76 から +353 バイト）。

## Decision Log

（14・15 の矢印の動きは、17 の印を付ける式で置き換えた）

1. **14 で置き換えた。** 2026-12-14（planner）: 矢印キーはフォーカスを移すだけで、選択は変えない。スペースキーで、フォーカスのあるファイルを選択に足す・外す（ほかの選択はそのまま。Ctrl+クリックと同じ）。Issue の試作と同じ動き。代わりの案は、エクスプローラのように矢印で選択も一緒に動かす（矢印で移るとそのファイルだけが選ばれ、Ctrl+矢印で選択を変えずに移る）。この案は、スペースの意味（Ctrl+スペースで足す）と、移るたびに選択の帯が出入りすることを別に決める必要があり、試作で確かめていない。**本人に確かめる（朝）**。どちらになっても M1・M2 はそのまま使える（M3 の表の 2 行と `grid.moveFocus()` の呼び先が変わるだけ）。
2. **14 で置き換えた（Shift+矢印は足し、Home・End は足さない）。** 2026-12-14（planner）: Shift+矢印の範囲選択と Home・End は、この Issue では足さない。M2 で範囲の起点を `js/selection.js` に移し、スペースで選んだときも起点を動かすので、あとで足すときは M1 の表に行を足して `selection.pick(name, { range: true })` を呼ぶだけで済む。**本人に確かめる（朝）**。
3. 2026-12-14（planner）: PR は 1 本。段階ごとにコミットを分ける（M1・M2・M3、加えて計画の更新）。M3 の動き（1・2）が朝の確認で変わったら、同じ PR に M3 の直しを積む。結果: 確認の前に本人が 14 のとおり決めたので、M3 のコミット（bad9e7f18）は初めから 14 の動きで作った。
4. 2026-12-14（planner）: キーの表と、`keydown` を受ける 1 つのリスナーは `filebrowser.js` に置く（新しいモジュールは作らない）。表の各行の処理は `filebrowser.js` の中の関数（`setClipboard`・`pasteTo`・`startRenameFor`・`behaviors.openFile`）を呼ぶので、選択に対する操作の表（`SELECTION_ACTIONS`）と同じく、組み立ての場所に置くのが素直。ダイアログ（`js/overlay.js` の Esc）・右クリックメニュー（`js/contextmenu.js`）・名前の変更の入力欄（`grid.js`）・テキストの編集（`js/textEditor.js`）・画像の編集（`js/imageEditor.js`）のキーは、開いている間フォーカスを持つ部品が自分で受けるもので、一覧のキーではないので、それぞれに残す（一覧の表は、共通の条件でそれらが開いているときに受けない）。
5. 2026-12-14（planner）: 共通の条件に「変換中（`e.isComposing`）は受けない」を入れる。今は Ctrl+C・X・V の `keydown` だけがこれを見ていないが、変換は入力欄の中でしか起きず、入力欄は共通の条件で既に外しているので、動きは変わらない。
6. 2026-12-14（planner）: 選択の操作は新しい `js/selection.js` の `createSelection()` にまとめ、`state.selection` を書き換えるのはこのモジュールだけにする（読むのはどこからでもよい）。範囲の起点もここに持つ。今のくせ（Surprises の 2 つめ）は M2 ではすべて残し、直さない。起点を動かすのは `pick()` だけ、`replace()`・`clear()` は動かさない、という形で今の動きをそのまま表す。くせを直すか（エクスプローラのように Shift+クリックで起点を残す、フォルダを移ったら起点を消すなど）は、この Issue の外にする。
7. 2026-12-14（planner）: `createSelection()` は `filebrowser.js` が作って `createGrid()` に渡す（grid は表示、selection は状態、という分け方）。一覧に描かれているファイルの並び（範囲を選ぶのに要る）は `grid.fileNames()` から受け、変わったときの描き直しは `grid.updateSelectionDom()` に任せる。どちらも呼ぶのはイベントのときなので、`grid` を後で作っても困らない。囲み選択は今 `state.selection` を新しい `Set` に差し替えているが、同じ `Set` を空にして足し直す形にする。`state.selection` を覚えておいて後で読む所は無い（`grep -n "state.selection" manager/media/browser/evo -r` で、どこもその場で読んでいる）ので、動きは変わらない。
8. 2026-12-14（planner）: `load()` の中の「読み込んだあと、指定のファイルを選ぶ」は、一覧を描いてから `selection.replace([selectName])` を呼ぶ順にする。今は「選択に足す → 描く → 帯と `evofb:selectionchange` を更新」の順で、イベントは一覧を描いたあとに出る。`replace()` は呼ぶとすぐ知らせるので、描く前に呼ぶとイベントが描く前に出てしまう。描いたあとに呼べば、イベントの順も、最後の DOM（`.is-checked`）も今と同じになる。
9. **既定は 14 で置き換えた（選択の扱いは 14・15。移り先・端・スクロール・受ける場所・名前の変更の待ちは、このとおり実装した）。** 2026-12-14（planner）: 矢印の細かい動きは次のとおりにする（試作と、エクスプローラに合わせた。本人に聞かずに決める内部の判断）。
   - リスト表示は上下だけを受け、1 項目ずつ移る。左右は受けて何もしない（`preventDefault` で既定の動きを止め、フォーカスも選択も動かさない。Firefox でフォーカスが外れるのを防ぐため。2026-12-14 の自己レビューのあとで変更）。アイコン表示は左右で 1 項目、上下で列の数だけ移る。列の数は、先頭の項目と同じ `offsetTop` の項目の数。下の行が途中までしかなく、真下に項目が無いときは最後の項目へ移る。真下の行が無ければ動かない。
   - 端（先頭で上・左、最後で下・右）では動かず、折り返さない。端でもキーの既定の動き（入れ物のスクロール）は止める。
   - 移る順は、一覧に描かれている順（フォルダのあとにファイル。検索で絞った項目は描かれないので入らない）。フォルダにもファイルにも止まる。
   - 一覧そのもの（`dropzone`）にフォーカスがあるとき（何も無い所をクリックした・選択の解除を押したあとなど）は、どの矢印でも、選んでいる最初の項目へ、選んでいなければ先頭の項目へ移る。
   - 受けるのは、フォーカスが `dropzone` か、一覧の項目の中（名前・サムネイル・フォルダのボタン、行の操作のアイコン）にあるときだけ。リスト表示の見出しの行・ツリー・ツールバー・選択の帯では受けない。
   - 移った先は、名前のボタン（ファイル）かフォルダのボタンにフォーカスし、`focus({ preventScroll: true })` のうえで、`dropzone` の中だけを最小限スクロールして見せる（リスト表示は上に貼り付く見出しの行の高さを除いて見せる）。`scrollIntoView` はモーダルの外の画面まで動かすことがあるので使わない（`scrollToSelected()` のコメントと同じ理由）。すぐ移す（スムーズにしない）。
   - 移る前に、名前の変更の待ち（選んだ名前をもう一度クリックしてから 450 ミリ秒の待ち）を取り消す。取り消さないと、移った後に前の項目で名前の変更が始まり、フォーカスを取られる。
10. 2026-12-14（planner）: スペースは、ファイルの名前のボタンとサムネイルのボタンにフォーカスがあるときだけ受ける。フォルダのボタン（開く）、行の操作のアイコン（そのボタンを押す）、`dropzone`（入れ物のスクロール）では受けず、ブラウザの既定の動きのまま。Firefox は `keydown` を止めてもスペースの `keyup` でボタンのクリックが起きる（Issue の試作）ので、表が受けて止めたキーは、続く同じキーの `keyup` も止める（スペースに限らず、表が受けたキーすべて。`keyup` に既定の動きがあるのはボタンのスペースだけなので、ほかのキーでは何も変わらない）。これで、選んだファイルの上でスペースを押すと名前の変更が始まる今の動きは無くなる（名前の変更は F2・名前のゆっくりした 2 回のクリック・行のアイコン・帯・右クリックから）。
11. 2026-12-14（planner）: フォーカスの見え方は、まず M3 の画面写真（選んでいない項目と選んだ項目、リスト表示とアイコン表示、Chromium と Firefox、既定のテーマ）で確かめる。どこかでフォーカスのある項目が見分けられないときだけ、`filebrowser.css` に項目の枠を足す（`.evo-fb-item:has(:focus-visible)` に、既存の `.is-dropover` と同じ形の `outline: var(--border-medium, 2px) solid var(--color-link, #1285a4)`。色はテーマの変数）。足したら PR と朝の確認に書く。
    - 結果（2026-12-14、実装時）: Firefox のリスト表示で、選んだ行のフォーカスが見分けられなかった。`filebrowser.css` の `.evo-fb-item:has(:focus-visible)` に、`outline: var(--border-medium, 2px) solid var(--color-link, #1285a4)` と `outline-offset: 1px` を足した。`:focus-visible` に限るので、マウスのクリックでは枠は出ない。
12. 2026-12-14（planner）: 読み上げの役割（`role="listbox"`・`aria-selected` など）は、この Issue では足さない。選んだ件数は今も選択の帯の `role="status"` で読み上げられる。役割を付けるなら、一覧全体のキー操作（今の Tab で止まる場所）の作りを変えることになるので、別の Issue にする。
13. 2026-12-14（planner）: 記録用のスクリプトはリポジトリに入れず、作業用のディレクトリ（`/tmp/evo1810/`）に置く。中身は Concrete Steps の「記録用のスクリプト」に、作り直せるだけ書いておく。基点は作業ブランチの元の a181bd7b1 で、main が進んでも基点は動かさない。
14. 2026-12-14 夜（本人の決定）: 矢印はエクスプローラと同じにする。矢印で移ると、移った先のファイルだけが選ばれ、ほかの選択は外れ、範囲の起点もそこへ移る。Ctrl・Cmd+矢印は、選択を変えずにフォーカスだけを移す。Shift+矢印は、範囲の起点から移った先までを選ぶ（起点は動かさない。`selection.pick()` の `keepAnchor`）。Home・End は足さない。スペースは、ファイルの名前・サムネイルのボタンにフォーカスがあるとき、そのファイルを選択に足す・外す（10 のとおり）。1・2・9 の既定（矢印は選択を変えない、Shift+矢印は足さない）を、この決定に置き換える。
15. 2026-12-14（実装時、14 を受けて決めた内部の判断）:
    - フォルダへ矢印で移ると、選択は空になる（フォルダは選択に入らないので、「移った先だけを選ぶ」は空になる）。Shift+矢印でフォルダへ移ったときは、選択を変えない（範囲は起点のファイルと移った先のファイルの間で決まるので、フォルダでは決まらない）。Ctrl+矢印は、ファイルでもフォルダでも選択を変えない。
    - 一覧そのもの（`dropzone`）にフォーカスがあるときは、どの矢印（修飾キーの有無を問わない）でも、選んでいる最初の項目へ、選んでいなければ先頭の項目へ移る（9 のとおり）。移った先の選択の扱いは、上と同じくキーの種類で決まる。
    - 先頭の行へ移ったら、一覧を一番上までスクロールする。リスト表示の見出しの行と、一覧の上の余白まで見せるため（項目だけを最小限に見せると、見出しの行が隠れたままになる）。
    - フォーカスの見え方は 11 の結果のとおり、`filebrowser.css` に枠を足した。

16. 2026-12-14（本人、お試し環境で触ったあと）: 開いたとき一覧にフォーカスを置く（「挿入」ボタンから開いたモーダルでも取りに行き、閉じたら開く前の要素へ戻す）。枠を二重にしない。リスト表示の右矢印はフォルダを開く・ファイルを開く、左矢印は上のフォルダへ戻る（空のフォルダ・検索 0 件でも）。Alt+左右はブラウザに任せる。Shift+クリックの起点はエクスプローラと同じく動かさない。
17. 2026-12-14（本人）: 選択の操作を「印を付ける式」（PC-98 の DOS ファイラー HF のような形）にする。矢印はカーソル（フォーカス）を動かすだけで印は変えない。スペースで印を付ける・外して次へ進む（押し続けは 1 回だけ）。Shift+矢印は通った項目に印を足す（フォルダには付けない）。Ctrl+矢印・Ctrl+スペースは受けない。マウスの動きは変えない。カーソルは行の枠、印は選択の色で見分ける。表の `MOVE_MODES`（修飾キー → 動き）とスペースの行を差し替えるだけで、エクスプローラ式にも戻せる。
18. 2026-12-14（本人）: Esc は印があれば全部外し、印が無ければシェルのモーダルを閉じる（shell.js は止めた Esc では閉じない）。Ctrl+A で表示中のファイルすべてに印。Shift+Enter で、編集できるファイルなら編集のダイアログを直接開く（一覧の中では、編集できないとき・フォルダでも受けて止める）。ダイアログの下のボタンは左右矢印で移る（EvoDialog も同じにした）。キーの操作でカーソルのファイルに印を付けない: F2・Enter・Shift+Enter はカーソルのファイル（一覧そのものにフォーカスがあるときは印が 1 つならそのファイル）、Ctrl+C・X は印があれば印、無ければカーソルのファイル（どちらも帯の表の条件で判定）。Enter で開いたあとに印が残り、別のファイルで Shift+Enter を押すと前のファイルが対象になる、という本人の報告から。

## Outcomes & Retrospective

- 2026-12-15: PR #2245 をマージし、#1810 を閉じた。キー操作は `KEY_BINDINGS` と `onListKeydown`、選択（印）は `js/selection.js` に 1 か所ずつまとまり、キーボードだけで移る・印を付ける・開く・編集できる。
- 整理の段階（M1・M2）は記録の突き合わせで差が無く、動きの決定が 14 → 16 → 17 → 18 と変わっても作り直さずに済んだ。表を差し替えるだけで選択の式を変えられた。
- 動きの決定のうち 16〜18 は、本人がお試し環境で触ってから決まった。M3 を入れて PR を作ったあとに手直しのコミットが続いたので、手触りで決まる操作は、整理の段階のあと新しい動きを入れる前に、本人に触ってもらう段階を計画に入れるほうがよかった。
- Shift+Enter の対象が前のファイルになる不具合は、本人の操作（Enter で開いて閉じ、別のファイルで Shift+Enter）で見つかった。キーごとの単独の確認では出ないので、キー操作の確認には操作の続け方を入れる。
- 残り: Firefox で TinyMCE の画像ダイアログ（iframe）から開くと一覧にフォーカスが入らない（作業の前から同じ）。WebKit では確かめていない。

## Context and Orientation

対象のファイル（すべて `manager/media/browser/evo/` の下。ES モジュールで、`lib/BrowserModules.php` が `js/*.js` を見て import map を作るので、`js/` にファイルを足しても登録は要らない）:

- `filebrowser.js`（約 1000 行）: 組み立ての場所。`init()` が `state` を作り、`js/*.js` の部品をつなぐ。キー操作はここに `root.addEventListener('keydown', …)` が 3 つある。
  - 720 行目付近: Ctrl/Cmd + C・X・V。Ctrl か Cmd を押し、Alt と Shift を押していないとき。キーは `e.key.toLowerCase()` で比べる。入力欄（`input, textarea, select, [contenteditable]`）・開いているダイアログ（`.evo-fb-overlay[open]`）・右クリックメニュー（`contextMenu.isOpen()`）・文字を選んでいるとき（`window.getSelection().toString() !== ''`）は受けない。V は貼れるとき（`canPasteTo(state.folder)`）だけ、C・X は選択があるときだけ `preventDefault()` して動く。
  - 755 行目付近: F2。修飾キーなし・変換中でない・`canRenameSelection()`（選択が 1 件で書き込める）のとき、`startRenameFor()` で名前の変更を始める。
  - 772 行目付近: Enter。修飾キーなし・変換中でない・選択が 1 件のとき。フォーカスが `dropzone` か、選んでいるファイルの名前・サムネイルのボタンにあるときだけ、`behaviors.openFile()` を呼ぶ（ファイル管理は表示・編集、ピッカーは選んで閉じる）。ほかのボタンでは受けず、Enter はそのボタンを押す。
  - 3 つとも `e.defaultPrevented` なら受けない。
  - 選択を書き換えている所: `load()`（読み込みの始めに空にし、読み込んだら `selectName` を足す）、選択の解除のボタン（`[data-action="clear-selection"]`）、右クリック（`contextMenuItems()` の中。選択に入っていないファイルを右クリックしたら、そのファイルだけにする）。
- `js/grid.js`（約 450 行）: 一覧の描画と、クリックでの選択。`lastClickedFile`（範囲の起点）、`selectRange()`、各ファイルの `selectByClick(e)`（Shift と起点があれば範囲、Ctrl/Cmd なら足す・外す、どちらでもなければそのファイルだけ。最後に起点をそのファイルにする）、名前のボタンを、選んでいる 1 件のままもう一度クリックしたときの名前の変更の待ち（`schedulePendingRename()`、450 ミリ秒）、囲み選択の `createMarquee({ onChange: names => state.selection = new Set(names) })`。項目の HTML は、ファイルが `.evo-fb-item.evo-fb-item-file[data-name][data-kind="file"]` の中に `[data-role="thumb"]`（`tabindex="-1"`）と `[data-role="name"]` のボタン、フォルダが `.evo-fb-item.evo-fb-item-folder[data-kind="folder"]` の中に `.evo-fb-item-main` のボタン。どちらにも行の操作のアイコン（`.evo-fb-item-actions` の中のボタン）がある。リスト表示では、一覧の先頭に見出しの行（`.evo-fb-list-head`、`position: sticky`）が入る。
- `js/marquee.js`: 囲み選択。`onChange(names)` を呼ぶだけで、選択は持たない（変えない）。
- `js/contextmenu.js`: 右クリックメニュー。開いている間は `document` の capture で `keydown` を受ける（Surprises の 3 つめ）。
- `js/overlay.js`: ファイルブラウザのダイアログ（`<dialog class="evo-fb-overlay">`、`root` の中にある）。Esc はダイアログの要素で受ける。
- `filebrowser.css`: 450 行目付近にアイコン表示の `display: grid`（`repeat(auto-fill, minmax(96px, 1fr))`）、480 行目付近に `.evo-fb-item:focus-within` と `.is-checked`、770 行目付近にリスト表示の見出しの行。
- `lib/BrowserView.php`: 画面の HTML。変えない。
- `js/picker.js`・`js/manage.js`: 入口。変えない。

外の JS 向けの約束（変えない）: `#evoFileBrowser` から出る `evofb:selectionchange`（`detail.names` は選んだ名前の配列、同じ選択では出さない）と `evofb:navigate`。本体の中に受け手は無い（`grep -rn "evofb:" --include=*.js --include=*.php .` で `filebrowser.js` だけ）。

関係する資料: `assets/docs/manager-shell.md`（ファイルブラウザの ES モジュールと import map、シェルの遷移）、`assets/docs/manager-dialog.md`（ファイルブラウザのダイアログ）、`assets/docs/jquery-migration.md`（シェルの遷移で同じ window に読み直される）。ファイルブラウザのキー操作を書いた資料は無く、`filebrowser.js` の先頭のコメントを正にする。

DocumentParser（`executeParser()` などの表側の処理）には関わらない。管理画面の JS だけの変更で、PHP・DB・キャッシュ（ページのキャッシュ）には影響しない。JS の URL の版はファイルの更新時刻（`asset_version()`）で付くので、置き換えたファイルはブラウザにすぐ読み直される。

## Plan of Work

M1（キー操作をまとめる）: `filebrowser.js` の 3 つの `keydown` を消し、キーの表 `KEY_BINDINGS` と、それを引く 1 つのリスナー `onListKeydown` にする。表の行は `{ key, mods, when, run }`。`key` は `e.key` の値（1 文字のキーは小文字で比べる。スペースは `' '`）、`mods` は `'ctrl'`（Ctrl か Cmd を押し、Alt と Shift を押していない）か `'none'`（Ctrl・Cmd・Alt・Shift のどれも押していない）。リスナーは、まず共通の条件（`e.defaultPrevented`、`e.isComposing`、入力欄の中、開いているダイアログ、右クリックメニュー）で外し、`key` と `mods` の合う行を探し、`when(e)` が真のときだけ `e.preventDefault()` して `run(e)` を呼ぶ。`when` が偽なら何もしない（ブラウザの既定の動きのまま）。行は今の 3 つの中身を写す: `c`・`x`（`ctrl`。文字を選んでいない・選択がある → `setClipboard('copy' | 'cut')`）、`v`（`ctrl`。文字を選んでいない・`canPasteTo(state.folder)` → `pasteTo(state.folder)`）、`F2`（`none`。`canRenameSelection()` → `startRenameFor(…)`）、`Enter`（`none`。今の条件をそのまま関数 `enterOpensSelection(e)` に移す → `behaviors.openFile(file, host)`）。先頭のコメントに「一覧で受けるキーはこの表だけに書く」と、共通の条件を書く。

M2（選択の操作をまとめる）: `js/selection.js` を作り、`createSelection({ state, getOrder, onChange })` を書き出す。持つ操作は次の 3 つと読み取りだけ。

- `pick(name, { range, toggle })`: 利用者がファイルを 1 つ指して選ぶ操作（クリック、M3 のスペース）。`range` が真で起点があれば、起点から `name` まで（`getOrder()` の並びで）を選択にする（起点か `name` が並びに無ければ `name` だけ）。そうでなく `toggle` が真なら `name` を足す・外す。どちらでもなければ `name` だけにする。最後に起点を `name` にする。今の `selectByClick()` と `selectRange()` を写したもの。
- `replace(names)`: 選択を `names` にする。起点は動かさない（囲み選択・右クリック・読み込んだあとの選択）。
- `clear()`: 選択を空にする。起点は動かさない（読み込みの始め・選択の解除のボタン）。

どれも `state.selection`（同じ `Set`）を書き換えたあと `onChange()` を 1 回呼ぶ。`filebrowser.js` が `createSelection({ state, getOrder: () => grid.fileNames(), onChange: () => grid.updateSelectionDom() })` で作り、`createGrid()` の `ctx.selection` に渡す。`grid.js` は `lastClickedFile` と `selectRange()` を消し、`selectByClick(e)` を `ctx.selection.pick(name, { range: e.shiftKey, toggle: e.ctrlKey || e.metaKey })` の 1 行にし、囲み選択の `onChange` を `ctx.selection.replace(names)` にし、一覧に描いたファイルの名前を並びの順に返す `fileNames()` を返り値に足す。`filebrowser.js` の `load()`（Decision Log の 8 の順）・選択の解除・右クリックも `selection` の操作に置き換え、それぞれの後の `grid.updateSelectionDom()`・`grid.updateSelectionBar()` の呼び出しは `onChange` に任せて消す（`load()` で選ぶファイルが無いときの `grid.updateSelectionBar()` だけは、書き込めるかが変わった帯のボタンを今と同じ時機に直すために残す）。

M3（矢印とスペース。Decision Log の 14・15 の動き）: `grid.js` に、フォーカスを移す 2 つと、スペースで選ぶ 2 つを足して返す。

- `canMoveFocus(target, key)`: Decision Log の 9 の「受ける」条件（フォーカスの場所・表示とキーの組み合わせ・一覧に項目があるか）を満たすか。
- `moveFocus(target, key, mode)`: 名前の変更の待ちを取り消し、Decision Log の 9 のとおりに移り先を決め、`mode` に応じて選択を変え、移った先へフォーカスし、`dropzone` の中だけスクロールして見せる（先頭の行なら一番上まで）。`mode` は `'select'`（矢印だけ。移った先のファイルだけを `pick()`、フォルダなら `replace([])`）・`'focus'`（Ctrl・Cmd+矢印。選択を変えない）・`'range'`（Shift+矢印。移った先がファイルなら `pick(name, { range: true, keepAnchor: true })`、フォルダなら選択を変えない）。
- `fileNameAt(target)`: `target` がファイルの名前かサムネイルのボタンなら、そのファイルの名前。違えば `null`。
- `toggleAt(target)`: 名前の変更の待ちを取り消し、`ctx.selection.pick(fileNameAt(target), { toggle: true })`。

`js/selection.js` の `pick()` に、起点を動かさない `keepAnchor` を足す。`filebrowser.js` は、`mods` に `'shift'`（Shift だけを押している）を足し、`KEY_BINDINGS` に 13 行を足す。矢印 4 つ（`ArrowUp`・`ArrowDown`・`ArrowLeft`・`ArrowRight`）× `mods` 3 つ（`none` → `'select'`、`ctrl` → `'focus'`、`shift` → `'range'`）の 12 行（`when` は `grid.canMoveFocus(e.target, arrow)`、`run` は `grid.moveFocus(e.target, arrow, mode)`。行は矢印と組み合わせの表から作る）と、`' '`（`none`。`when` は `grid.fileNameAt(e.target) !== null`、`run` は `grid.toggleAt(e.target)`）の 1 行。`onListKeydown` で表が受けたキーを覚え、`root` の `keyup` で同じキーの `keyup` を 1 回だけ `preventDefault()` する（Decision Log の 10）。リスナーは `root` にだけ付ける（`document`・`window` に付けると、シェルで画面を開き直すたびに残って重なる）。フォーカスの見え方を確かめ、`filebrowser.css` に枠を足す（Decision Log の 11 の結果）。

選んだ理由: Issue の進め方のとおり、整理（M1・M2）を先にして、足す処理（M3）が表の行と grid の 4 つの関数で済む形にする。整理を先にしないと、スペースの「選ぶ」が 4 つ目の選択の書き換えとして増え、Firefox の `keyup` の手当ても 4 つ目の `keydown` の横に足すことになる（試作の形）。M1・M2 は動きを変えないので、記録の突き合わせで「変わっていない」を機械的に確かめられる。

## Concrete Steps

以下、`WT` はこの作業ツリー（`.claude/worktrees/issue-1810`、ブランチ `refactor/1810-filebrowser-keyboard`）、`BASE` は基点のワークツリー（`.claude/worktrees/issue-1810-base`）、`PW` は Playwright を入れる作業用のディレクトリ（`/tmp/evo1810/pw`）の絶対パス。git は 1 コマンドずつ `git -C <パス>` で動かす。

### 0. 検証環境と基点の記録（M1 の前に 1 回）

1. 基点のワークツリーを作る。`git -C "$WT" worktree add --detach "$BASE" a181bd7b1`。期待: `$BASE` に a181bd7b1 の中身がある。既にあれば `git -C "$BASE" rev-parse HEAD` が a181bd7b1 であることだけ確かめる。
2. 使えるアドレスとポートを確かめる（`.claude/skills/adaptive-validation-runner/references/environment.md` の「並走するとき」）。`docker ps --format '{{.Names}} {{.Ports}}'` で `0.0.0.0:80`・`0.0.0.0:8025` を使うコンテナがあれば、下のコマンドに `EVO_HTTP_PORT`・`EVO_MAILPIT_PORT` を足す。
3. 2 つの環境を起動する。作業ブランチ: `EVO_VALIDATE_NAME=evo-validate-1810 EVO_BIND_IP=127.0.0.18 docker compose --project-directory "$WT" -f "$WT/compose.yml" -f "$WT/.github/validation/compose.validation.yml" up -d --build`。基点: 同じ形で `EVO_VALIDATE_NAME=evo-validate-1810base EVO_BIND_IP=127.0.0.19`、パスを `$BASE` に。期待: `docker ps` に `evo-validate-1810-app` と `evo-validate-1810base-app` が出る。
4. Playwright を入れる。`mkdir -p "$PW"`、`npm --prefix "$PW" init -y`、`npm --prefix "$PW" install playwright`、`"$PW/node_modules/.bin/playwright" install chromium firefox`。期待: エラーなく終わる。Chromium・Firefox が OS のライブラリ不足で起動しないときは、`environment.md` の「既知の落とし穴」の `install-deps` を見る。それでも動かないとき（sudo が要る）は、Playwright の公式イメージ（`mcr.microsoft.com/playwright:v<入れた版>-noble`）を `docker run --rm --network host -v /tmp/evo1810:/tmp/evo1810 -v "$WT/.github/validation:$WT/.github/validation:ro" -e EVO_BIND_IP=… -e EVO_VALIDATE_NAME=… …` で使い、その中で同じスクリプトを動かす（DB とコンテナを触る `lib.js` の関数は `docker` を呼ぶので、記録用のスクリプトの下ごしらえ（ファイルの用意）はホストで先に済ませる形に分ける）。
5. それぞれの環境でインストールとスモークテストを通す。`EVO_VALIDATE_NAME=evo-validate-1810 EVO_BIND_IP=127.0.0.18 NODE_PATH="$PW/node_modules" node "$WT/.github/validation/setup-site.js"`、続けて同じ環境変数で `node "$WT/.github/validation/smoke.js"`。基点は `$BASE` のスクリプトと基点の環境変数で同じことをする。期待: smoke が全 PASS。
6. 記録用のスクリプト `/tmp/evo1810/record-fb.js` を書く（下の「記録用のスクリプト」）。
7. 基点を記録する。`EVO_VALIDATE_NAME=evo-validate-1810base EVO_BIND_IP=127.0.0.19 NODE_PATH="$PW/node_modules" node /tmp/evo1810/record-fb.js --mode=record --out=/tmp/evo1810/out/base`。期待: 16 個の `.jsonl`（ブラウザ 2 × 入口 4 × 表示 2）ができ、`pageerror` の行が無い。同じコマンドをもう 1 回流して `diff -r` が空であること（記録が毎回同じになること）も確かめる。違いが出たら、その項目は時機によって変わるので、待ち方を直してから記録し直す。

### 記録用のスクリプト

`/tmp/evo1810/record-fb.js`（CommonJS）。`require('<WT>/.github/validation/lib.js')` の `config`・`login`・`waitForIdle`・`appExec`・`newPage` を使い、書き方は `.github/validation/smoke.js` にならう。引数: `--mode=record|check`、`--out=<ディレクトリ>`、絞り込み用の `--browsers=chromium,firefox`・`--entries=…`・`--views=list,grid`。画面の大きさは 1280×800 に固定する。

下ごしらえ（組み合わせ 1 つごとに作り直す。コピー・移動でファイルが変わるため）: `appExec(['sh', '-c', …])` で `content/images/fb1810/` を消して作り直す（ピッカーの `type=images` のルートが `rb_base_dir` の `content/images/` のため。Surprises の実装時の 1 つめ）。中身はフォルダ `dest/`・`sub/`・`many/`、ファイル `p01.png`〜`p08.png`、`many/` の中に `m001.png`〜`m060.png`。PNG は 1×1 の画像を base64（`iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==`）から `base64 -d` で書く。終わったら（失敗しても `finally` で）`content/images/fb1810/` を消す。作業ツリーに残すと、コミット前の `git status --porcelain` が空にならない。

入口（4 つ）: 表示は、開く前に管理画面のページで `localStorage` の `evoFb.manage.view`・`evoFb.picker.view` に `list` か `grid` を入れて決める。

- `manage-full`: `index.php?a=31&folder=content%2Fimages%2Ffb1810` を `page.goto()` で開く（全体の読み込み）。
- `manage-shell`: 管理画面のトップを開き、`EvoShell.navigate('index.php?a=31&folder=…')` → `EvoShell.navigate('index.php?a=2')` → もう一度 `a=31` へ（シェルの遷移で 2 回目に開いた画面）。
- `picker-page`: `media/browser/evo/browser.php?type=images&folder=fb1810` を `page.goto()` で開く（単独のページ）。選んだ結果は、ページのコンソールの `[filebrowser] picked <パス>` で受ける。
- `picker-modal`: 管理画面のトップで `window.SetUrl = u => { window.__picked = u; }` を置き、`window.evoOpenFilePicker('/manager/media/browser/evo/browser.php?type=images&folder=fb1810')`（`EVO_HTTP_PORT` などで `base_url` が違えば合わせる）で開き、閉じてもう一度開く（モーダルの 2 回目）。選ぶと閉じるので、Enter で選んだあとの手順の前に開き直す。操作は `#evoShellModal #evoFileBrowser` の中に限る。

手順ごとに書き出す状態（1 行 1 つの JSON。値が毎回変わるもの（時刻・スクロールの位置・サムネイルの URL）は入れない）: 手順の名前、`.is-checked` の名前の並び、その手順の間に出た `evofb:selectionchange` の `names` の並び（`#evoFileBrowser` の親で受けて数える）、フォーカスのある要素（項目の中なら `<data-name>/<data-role か class>`、`dropzone`、`search`、ほかは `タグ.クラス`）、名前の変更の入力欄がある項目、`.is-cut` の名前、貼り付けのボタンの `hidden`、開いている `<dialog>` の `data-role`、右クリックメニューの `aria-label` と項目の文字、選んだ結果（ピッカー）、今のフォルダ（最後の `evofb:navigate`）、ページのエラー（`pageerror`）。

手順（R01 から順に、1 つの組み合わせの中で続けて流す。名前をクリックした手順のあとは 700 ミリ秒待ってから状態を取る（名前の変更の待ちが 450 ミリ秒のため））:

- R01 開いた直後（何もしない）
- R02 起点が無いまま `p03` の名前を Shift+クリック → `p03` だけ
- R03 再読み込み（入口を開き直す）してから、起点が無いまま `p03` を Ctrl+Shift+クリック → 足す
- R04 `p02` の名前をクリック、R05 `p04` を Ctrl+クリック、R06 `p02` を Ctrl+クリック（外す）
- R07 `p06` を Shift+クリック（起点は R06 の `p02`）、R08 `p03` を Shift+クリック（起点は `p06`）
- R09 `p01` のサムネイルをクリック、R10 `p01` の名前をクリック（1 件のまま 2 回目 → 名前の変更が始まる）、R11 Esc
- R12 囲み選択（一覧の最後の項目より下の何も無い所から、`p02` の真ん中までドラッグ）、R13 `p05` を Shift+クリック（起点は R10 の `p01` のまま）
- R14 Ctrl を押したまま囲み選択（足す）
- R15 一覧の何も無い所をクリック（選択が空、`dropzone` にフォーカス）
- R16 選んでいない `p03` を右クリック → Esc、R17 `p02` と `p03` を選んで `p03` を右クリック → Esc、R18 フォルダ `sub` を右クリック → Esc、R19 何も無い所を右クリック → Esc
- R20 選択の解除のボタン（`p02` を選んでから押す）
- R21 何も選ばずに Ctrl+C（何も起きない）、R22 `p02`・`p03` を選び、`p03` の名前にフォーカスして Ctrl+C、R23 フォルダ `dest` をクリックして開き、`dropzone` にフォーカスして Ctrl+V（貼り付けのあとは 2000 ミリ秒待つ。R26 も同じ）、R24 パンくずで戻る
- R25 `p04` を選んで Ctrl+X、R26 `dest` を開いて Ctrl+V、R27 戻る
- R28 検索欄にフォーカスして Ctrl+C（何も起きない）、R29 `p05` の名前を選んで、その上で文字をドラッグで選んだ状態で Ctrl+C（Playwright の `page.evaluate` で `getSelection().selectAllChildren(名前の span)` にしてから押す。何も起きない）
- R30 `p05` だけを選んで F2 → 入力欄、R31 Esc、R32 `p05`・`p06` を選んで F2（何も起きない）、R33 検索欄で F2（何も起きない）
- R34 `p02` だけを選び、`p02` の名前にフォーカスして Enter（ファイル管理: プレビューが開く → Esc で閉じる。ピッカー: 選んだ結果が出る。モーダルなら開き直して続ける）
- R35 `p02` を選んで `dropzone` にフォーカスして Enter（R34 と同じ）
- R36 `p02` を選んで、`p05` の名前にフォーカスして Enter（`p05` だけが選ばれる。開かない）
- R37 `p02`・`p03` を選んで `p03` の名前にフォーカスして Enter（`p03` だけが選ばれる）
- R38 `p01` の名前にフォーカスして Tab を 3 回（毎回のフォーカスを書く）
- R39 選んでいない `p06` の名前にフォーカスしてスペース、R40 もう一度スペース（M3 で変わる）。そのあと、名前の変更の入力欄があるときだけ Esc
- R41 フォルダ `sub` のボタンにフォーカスしてスペース（開く）、R42 戻る
- R43 `p01` の名前にフォーカスして ArrowDown、R44 ArrowRight（M3 で変わる）
- R45a `p02` だけを選ぶ、R45b `sub` を開く、R45c 戻る、R45d `p07` を Shift+クリック（起点がフォルダをまたいで残る。`p04` は R26 で `dest/` へ移っているので `p07`）

`--mode=check`（M3 だけで使う。中身は `/tmp/evo1810/check-fb.js` に分け、`record-fb.js` から呼ぶ）は、下の Validation の M3 の表の各行を PASS / FAIL で出し、失敗があれば終了コード 1 にする。フォーカスの見え方の画面写真（選んでいない項目と選んだ項目にフォーカスがある状態）を `/tmp/evo1810/out/shots/` に残す。

### M1: キー操作をまとめる

編集するファイル: `manager/media/browser/evo/filebrowser.js` だけ。

1. Plan of Work の M1 のとおりに、3 つの `keydown` を `KEY_BINDINGS` と `onListKeydown` に置き換える。表とリスナーは今の 3 つがあった場所（`// --- 選択に対する操作の表 ---` の前）に置く。
2. 構文を確かめる。`cp "$WT/manager/media/browser/evo/filebrowser.js" /tmp/evo1810/check.mjs` してから `node --check /tmp/evo1810/check.mjs`。期待: 何も出ない。
3. 1 つにまとまったことを確かめる。`grep -c "addEventListener('keydown'" "$WT/manager/media/browser/evo/filebrowser.js"`。期待: `1`。
4. 記録して比べる。`EVO_VALIDATE_NAME=evo-validate-1810 EVO_BIND_IP=127.0.0.18 NODE_PATH="$PW/node_modules" node /tmp/evo1810/record-fb.js --mode=record --out=/tmp/evo1810/out/m1`、`diff -r /tmp/evo1810/out/base /tmp/evo1810/out/m1`。期待: 何も出ない。
5. コミット: `refactor(filebrowser): 一覧のキー操作を 1 つの表にまとめる`（本文に `Refs #1810`）。

### M2: 選択の操作をまとめる

編集するファイル: `manager/media/browser/evo/js/selection.js`（新規）、`manager/media/browser/evo/js/grid.js`、`manager/media/browser/evo/filebrowser.js`。

1. `js/selection.js` を作る。先頭のコメントに、操作ごとに起点を動かすかどうか（`pick` だけが動かす）と、`state.selection` を書き換えるのはこのモジュールだけ、を書く。書き方はほかの `js/*.js` に合わせる（`export function`、`var`、関数の式）。
2. Plan of Work の M2 のとおりに `grid.js` と `filebrowser.js` を置き換える。`grid.js` の先頭の docblock の `@param` に `ctx.selection` を足す。`filebrowser.js` の先頭のコメントに「選択を変えるのは js/selection.js だけ」を足す。
3. 構文を確かめる（M1 の 2 と同じ形で 3 ファイル）。
4. 書き換えの場所が 1 か所になったことを確かめる。`grep -rnE "state\.selection(\.(add|delete|clear)\(| =)" "$WT/manager/media/browser/evo"`。期待: `js/selection.js` の行だけ。`grep -rn "lastClickedFile" "$WT/manager/media/browser/evo"`。期待: 何も出ない。
5. 記録して比べる（M1 の 4 と同じ。出力先は `out/m2`）。期待: `diff -r out/base out/m2` が空。
6. コミット: `refactor(filebrowser): 選択の操作と範囲の起点を selection.js にまとめる`（本文に `Refs #1810`）。

### M3: 矢印とスペース

編集するファイル: `manager/media/browser/evo/js/grid.js`、`manager/media/browser/evo/js/selection.js`（`keepAnchor`）、`manager/media/browser/evo/filebrowser.js`、`manager/media/browser/evo/filebrowser.css`（フォーカスの枠）。

1. Plan of Work の M3 のとおりに足す。`filebrowser.js` の先頭のコメントのキー操作の説明に、矢印とスペースを足す。
2. 構文を確かめる。
3. 記録して比べる（出力先は `out/m3final`）。期待: `diff -r out/base out/m3final` の違いが、R39・R40（スペース）、R43・R44（矢印）と、その下流の R45a の行だけで、中身が Validation の M3 の表のとおり。ほかの手順（R41 のフォルダのスペースを含む）は同じ。違いのある手順の一覧は `diff -r out/base out/m3final | grep '^[<>]' | sed 's/.*"step":"\([^"]*\)".*/\1/' | sort | uniq -c` で出す（期待: 5 つの手順がそれぞれ 32 行）。
4. 追加の確認を流す。`… node /tmp/evo1810/record-fb.js --mode=check --out=/tmp/evo1810/out/m3check`。期待: 全 PASS。
5. `/tmp/evo1810/out/shots/` の画面写真で、フォーカスのある項目が見分けられるかを見る。見分けられないものがあれば Decision Log の 11 のとおり CSS を足し、3・4 を流し直す（CSS は動きを変えないので、記録は同じになるはず）。結果: Firefox のリスト表示の選んだ行で見分けられず、枠を足した（Decision Log の 11 の結果）。
6. コミット: `feat(filebrowser): 矢印キーで項目を移り、スペースキーで選べるようにする`（本文に `Refs #1810`）。

### 仕上げ

1. 配布 zip の大きさの差を測る。`bash "$WT/.github/scripts/build-release-zip.sh" a181bd7b1 /tmp/evo1810/base.zip`、`bash "$WT/.github/scripts/build-release-zip.sh" HEAD /tmp/evo1810/head.zip`、`stat -c %s /tmp/evo1810/base.zip /tmp/evo1810/head.zip`。期待: 差は 2 KB ほどまで（試作は足すだけで約 460 バイト。整理で行が増える分を見込む）。大きく超えたら、重なった処理が残っていないかを見直す。差は PR の本文に書く。
2. PR の本文の「確認手順」に、記録の比べ方（基点・16 の組み合わせ・M1 と M2 は差なし・M3 は計画どおりの差だけ）と M3 の確認の表、「備考」に本人の決定（Decision Log の 14）で決まった矢印の動きと、足したフォーカスの枠の見た目、zip の差（+4,428 バイト）とその理由を書く。

## Validation and Acceptance

すべて、Chromium と Firefox、入口 4 つ（`manage-full`・`manage-shell`・`picker-page`・`picker-modal`）、リスト表示とアイコン表示の 16 の組み合わせで確かめる。

M1・M2（動きを変えない）: 記録用のスクリプトの R01〜R45d の記録が、基点（a181bd7b1）と 1 文字も違わない。対象の今の経路は次のとおりで、どれも記録に入っている。

| 今の経路 | 手順 |
| --- | --- |
| クリック・Ctrl+クリック・Shift+クリック（名前とサムネイル） | R02〜R09・R13 |
| 選んだ名前のもう一度のクリックで名前の変更 | R10・R11 |
| 囲み選択（Ctrl で足す） | R12・R14・R15 |
| 範囲の起点のくせ（起点なし・囲み選択で動かない・フォルダをまたいで残る） | R02・R03・R13・R45a〜R45d |
| 右クリック（選んでいないファイル・選んだファイル・フォルダ・何も無い所） | R16〜R19 |
| 選択の解除のボタン | R20 |
| Ctrl+C・X・V（選択なし・入力欄・文字を選んでいるときは受けない） | R21〜R29 |
| F2（1 件・2 件・入力欄） | R30〜R33 |
| Enter（選んだファイルの名前・一覧・ほかのファイル・2 件） | R34〜R37 |
| Tab の止まる順 | R38 |
| スペース・矢印の今の動き | R39〜R44 |
| シェルで開き直した画面・モーダルを開き直した画面（リスナーが重ならない） | `manage-shell`・`picker-modal` のすべての手順 |

M3（矢印とスペース。Decision Log の 14・15 の動き）: 記録の違いは次の 5 つの手順だけ。

| 手順 | 基点 | M3 |
| --- | --- | --- |
| R39 選んでいない `p06` でスペース | `p06` だけが選ばれる（クリックと同じ） | `p06` が足される（前の選択 `p03` も残る） |
| R40 もう一度スペース | 名前の変更の入力欄が出る | `p06` が外れる（`p03` が残る）。入力欄は出ない |
| R43 `p01` で ArrowDown | フォーカスも選択も変わらない | リスト表示は次の項目（`p02`）、アイコン表示は 1 行下（この並びでは真下が無いので最後の `p08`）へ移り、そのファイルだけが選ばれる |
| R44 ArrowRight | 動かない | アイコン表示は最後の項目なので動かない。リスト表示は受けない。どちらも選択は変わらず、`evofb:selectionchange` も出ない |
| R45a `p02` だけを選ぶ | `evofb:selectionchange` が 1 回 | 前の選択（R43 で選ばれた項目）があるので、空にする 1 回と `p02` の 1 回の 2 回。最後の選択とフォーカスは同じ（R43・R44 の下流。Surprises の実装時） |

加えて `--mode=check` で次を確かめ、すべて PASS（項目の多くは 16 の組み合わせ。アイコン表示だけの項目は 8）:

| 確かめること | 期待 |
| --- | --- |
| 矢印で移る | 移った先のファイルだけが選ばれる（ほかの選択は外れる） |
| Ctrl+矢印 | 選択を変えずにフォーカスだけ移る |
| Ctrl+矢印のあとの矢印 | 移った先だけが選ばれる（範囲の起点も移る） |
| 矢印で動かした位置が範囲の起点になる | そのあとの Shift+クリックが、矢印で移った先からの範囲になる |
| Shift+矢印 | 範囲の起点から移った先までが選ばれ、起点は動かない |
| フォルダへ矢印で移る | 選択が空になる |
| スペースで選ぶ・外す（Firefox を含む） | 1 回で足され、500 ミリ秒後も足されたまま（`keyup` のクリックでそのファイルだけにならない）。もう 1 回で外れる。名前の変更は始まらない |
| スペースで選んだ 1 件に F2・Enter | F2 で名前の変更、Enter でファイル管理は表示・ピッカーは選んだ結果が返る |
| スペースで 2 件選んで Ctrl+C → 別のフォルダで Ctrl+V | 2 件が貼られる |
| フォルダのボタンでスペース | フォルダが開く |
| 行の操作のアイコンでスペース（名前のボタンから Tab で届く） | そのアイコンの操作が動く（名前の変更のアイコンで入力欄） |
| リスト表示の上下・左右 | 上下は 1 項目ずつ。左右では動かず、既定の動きを止め、フォーカスが項目に残る。続けて上下が効く |
| 端でのキー | 表が受けた矢印は端でも既定の動き（スクロール）を止める。受けないキーは止めない |
| 一覧の先頭で ArrowUp、最後で ArrowDown | 動かず、`dropzone` もスクロールしない |
| アイコン表示の上下・左右 | 上下は列の数（先頭と同じ `offsetTop` の項目の数。1280×800 では 6 つの組み合わせで 9、2 つで 7）だけ移る。下の行の真下が無いときは最後の項目へ。左右は 1 項目 |
| `dropzone` にフォーカスして矢印 | 選んでいる最初の項目、無ければ先頭の項目へ |
| `many/`（60 件）で矢印を押し続ける | フォーカスのある項目がいつも `dropzone` の中に見えている（リスト表示は見出しの行に隠れない）。ページ（とシェルのモーダル）のスクロールは動かない |
| 名前をクリックした直後（450 ミリ秒以内）の矢印 | 前の項目で名前の変更が始まらず、フォーカスは次の項目にある |
| 検索欄・名前の変更の入力欄・右クリックメニュー・プレビューの中で矢印 | 一覧のフォーカスは動かない（入力欄はカーソル、メニューは項目が移る） |
| ページのエラー | 0 件 |

シェルで開き直した画面・開き直したモーダルでリスナーが重なっていないことは、`manage-shell`・`picker-modal` の組み合わせのすべての確認（スペース 1 回で 1 回だけ変わる、など）で見ている。

フォーカスの見え方: `out/shots/` の画面写真（Chromium と Firefox、リスト表示とアイコン表示、選んでいない項目と選んだ項目）で、フォーカスのある項目が見分けられる。

結果（2026-12-14、bad9e7f18）:

- M1・M2: `diff -r out/base out/m1`・`diff -r out/base out/m2` が空（M2 の Firefox のピッカーのモーダルのリスト表示は、待ちを直して流し直した `out/m2b` で空）。
- M3: `diff -r out/base out/m3final` の違いは、16 の組み合わせのそれぞれで R39・R40・R43・R44・R45a の 5 行だけで、中身は上の表のとおり。
- check: 自己レビューの直し（162f61baf・034b13656）のあと、16 の組み合わせで全 PASS（ログ `/tmp/evo1810/out/check5.log`）。Shift+矢印の起点の 4 項目と、リスト表示の左右のあとに上下が効く項目を足した。記録の差は R39・R40・R43・R44・R45a のまま。
- 画面写真: Firefox のリスト表示の選んだ行で見分けられなかったので、`filebrowser.css` に枠を足した（Decision Log の 11 の結果）。

## Idempotence and Recovery

- 記録用のスクリプトは、組み合わせごとに `content/images/fb1810/` を作り直してから流すので、何度流しても同じ状態から始まる。途中で止まって `content/images/fb1810/` が残ったら、`docker exec -w /var/www/html evo-validate-1810-app rm -rf content/images/fb1810`（基点は `evo-validate-1810base-app`）で消す。
- 出力のディレクトリは段階ごとに別（`out/base`・`out/m1`・`out/m2`・`out/m3final`）。流し直すときは、そのディレクトリを消してから流す。
- `/tmp/evo1810/` が消えたら（WSL の再起動など）、Concrete Steps の 0 の 4・6・7 をやり直す（基点の記録も取り直す）。基点の環境は M3 が終わるまで止めない。
- 段階の途中で記録に違いが出たら、違いの行を「計画どおりの変化」と「不具合」に分け、不具合ならその段階のコミットの前に直す。コミット後に見つかったら、その段階を直すコミットを足す（履歴は書き換えない）。
- 後片付け（PR を出したあと）: `EVO_VALIDATE_NAME=evo-validate-1810 EVO_BIND_IP=127.0.0.18 docker compose --project-directory "$WT" -f "$WT/compose.yml" -f "$WT/.github/validation/compose.validation.yml" down -v`、基点も同じ形で `down -v`、`git -C "$WT" worktree remove "$BASE"`、`rm -rf /tmp/evo1810`。本人が画面で確かめたいと言ったときは、作業ブランチの環境を残す。
- 完了処理: 実装と検証が終わったら「ExecPlan の実装と検証が完了した」ことを告げ、本人の確認を得てから、`.agent/PLANS.md` の「完了処理プロトコル」に従ってアーカイブする。

## Artifacts and Notes

- Issue: #1810
- ブランチ: `refactor/1810-filebrowser-keyboard`（基点 a181bd7b1）
- PR: #2245（1 本。2026-12-15 にマージ、353ecd2af）
- コミット:
  - ea9eac0a1 `docs(plan): ファイルブラウザのキー操作と選択の整理の ExecPlan を追加`
  - db53154ff M1 `refactor(filebrowser): 一覧のキー操作を 1 つの表にまとめる`（`filebrowser.js`）
  - 4e766696c M2 `refactor(filebrowser): 選択の操作と範囲の起点を selection.js にまとめる`（`js/selection.js`・`js/grid.js`・`filebrowser.js`）
  - bad9e7f18 M3 `feat(filebrowser): 矢印キーで項目を移り、スペースキーで選べるようにする`（`js/grid.js`・`js/selection.js`・`filebrowser.js`・`filebrowser.css`）
  - 計画の更新 `docs(plan): ファイルブラウザのキー操作の ExecPlan を実装の結果に合わせる`
- 作業用: `/tmp/evo1810/record-fb.js`（記録用のスクリプト）、`/tmp/evo1810/check-fb.js`（`--mode=check` の中身）、`/tmp/evo1810/run-wt.sh`・`run-base.sh`（環境変数をそろえて記録を流す。`EVO_MAILPIT_PORT`・`NODE_PATH` の値もここ）、`/tmp/evo1810/out/`（記録・`check.log`・画面写真の `shots/`）、`/tmp/evo1810/base.zip`・`head.zip`（配布 zip）、検証環境 `evo-validate-1810`（127.0.0.18）と `evo-validate-1810base`（127.0.0.19）
- 配布 zip: 基点 1,900,247 バイト、作業ブランチ 1,904,675 バイト（+4,428）

## Interfaces and Dependencies

- `js/selection.js`（新規）: `export function createSelection(ctx)`。`ctx` は `{ state, getOrder: () => string[], onChange: () => void }`。返り値は `{ pick(name, { range, toggle, keepAnchor }), replace(names), clear() }`（`keepAnchor` は M3。真なら起点を動かさない。Shift+矢印だけが使う）。`state.selection`（`Set`）は同じオブジェクトのまま書き換える。
- `createGrid(ctx)`（`js/grid.js`）: `ctx.selection` を足す（M2）。返り値に `fileNames()`（M2）、`canMoveFocus(target, key)`・`moveFocus(target, key, mode)`・`fileNameAt(target)`・`toggleAt(target)`（M3）を足す。`mode` は `'select'`（矢印）・`'focus'`（Ctrl・Cmd+矢印）・`'range'`（Shift+矢印）。既存の返り値（`renderList` など）は変えない。
- `KEY_BINDINGS`（`filebrowser.js`）: `mods` は `'ctrl'`・`'shift'`・`'none'`。M3 で足した行は、矢印 4 つ × `none`・`ctrl`・`shift` の 12 行（それぞれ `moveFocus` の `'select'`・`'focus'`・`'range'`）と、スペース（`none`）の 1 行。M1 の 5 行（Ctrl+C・X・V、F2、Enter）と合わせて 18 行。
- `createMarquee()`（`js/marquee.js`）: 変えない。`onChange` の受け手だけが変わる。
- 変えないもの: 入口の `behaviors`（`js/picker.js`・`js/manage.js`）、`registerEntry()`・`window.EvoFileBrowserEntries`、イベント `evofb:selectionchange`・`evofb:navigate` の中身と出る回数、`lib/BrowserView.php` の HTML、PHP・API・言語ファイル。
- 外の道具: Playwright（作業用のディレクトリに入れる。リポジトリには入れない）、Chromium・Firefox、検証環境（`compose.yml` と `.github/validation/compose.validation.yml`、`.github/validation/lib.js`・`setup-site.js`・`smoke.js`）。
