# ExecPlan: リソースツリーのドラッグでの移動・並べ替えと、その場での名前の変更

## Purpose / Big Picture

左のリソースツリーで、ページをマウスでつかんで別のページの下へ移す・並びを入れ替える・その場で名前を直す、の 3 つができるようになる。移動の画面や編集画面を開かずに済み、間違えても知らせの「元に戻す」で戻せる。

3 段階に分け、1 段階を 1 PR とする。どの段階で止めても、その時点の形で使える。

1. 段階 1: ページの上に落として、その子にする（「元に戻す」と「URL が変わりました」を含む）
2. 段階 2: 行の間に落として、並びを変える（ツリーの並びがメニュー順のときだけ）
3. 段階 3: F2 と右クリックの「名前の変更」

## Progress

- [x] (2026-12-20) 仕様（#2334 の本文と「決まったこと」）とコードの調査、計画の作成
- [x] (2026-12-20) 本人の答え（Q1・Q3・Q4・Q7）を書き込む。Q2・Q5・Q6 は仮に決め、お試し環境で確かめる
- [x] (2026-12-20) #2303・#2336（#2306）・#2330 が main に入ったことを確かめた（7bebda132）。画面番号 146・147 は空いている
- [x] (2026-12-20) 段階 1: 落とした先の子にする（検証・自己レビュー済み。6c7522269）
- [x] (2026-12-20) 段階 1: お試し環境での本人の確認、マージ（#2339）
- [x] (2026-12-20) 段階 2: 行の間への差し込みと、行が避ける動き（検証・自己レビュー済み）
- [x] (2026-12-20) 段階 2: お試し環境での本人の確認、マージ（#2340）
- [x] (2026-12-23) 段階 3: その場での名前の変更（実装・検証・docs。ブランチ `feat/2334-tree-rename`）
- [x] (2026-12-23) 段階 3: お試し環境での本人の確認、マージ（#2394。#2334 は閉じた）。確認の中で、選んでいる行のクリックで始まる動きと、空いた所を押すと行へフォーカスが移る動きを足した

## Surprises & Discoveries

調査で分かった、計画の形を決めた事実。参照の印は、無印 = `feat/2287-retire-topmenu-settings`（48dfeb850）、[2289] = `origin/feat/2289-undo-move-delete`（92579092e）、[2306] = `refactor/2306-tree-filebrowser-menu`（82116713e）。行番号は調査した時点のもの。

- **管理画面へ要求を 1 つ送るだけで、自分の編集中の印が消える。** `active_users` は利用者ごとに 1 行（主キーが `internalKey`。`install/sql/create_tables.sql:12`）で、`a=1` 以外の要求はその行を今の action と id で `REPLACE` する（`manager/includes/accesscontrol.inc.php:96-111`）。本文でページ Y を編集しながらツリーでページ X を動かすと、Y の編集中の印（action=27・id=Y）が X の操作の行に置き換わり、ほかの人が Y を開けてしまう。生存の知らせ（`manager/session_keepalive.php:44-48`）は `lasthit` を更新するだけで、印は戻らない。
- **子を持たないページに落とすと、落とした先のページの URL も変わる。** `friendlyUrlSuffix()` はフォルダーの末尾を `/` にする（`manager/includes/document.parser.class.inc.php:4992-5001`）。`make_folders` は既定で有効（`manager/includes/default.config.php:103`）なので、`/about.html` に子ができると `/about/` になる。逆に、最後の子を出した元の親は `/about/` から `/about.html` に戻る。今の移動（a=52）でも起きているが、知らせていない。
- **ツリーを普通に読み直すと、開いていたフォルダーが閉じる。** `restoreTree()` は最後に `revealPaneDocument()` を呼び（[2306] `manager/media/script/tree.js:219-231`）、「開いているリソースのフォルダだけを開く」が既定でオン（同 `:313-321`）のとき、本文の文書の親以外を閉じる（同 `:279-285`）。ドラッグのあとに `EvoShell.reloadTree()` や `refresh=tree` を使うと、作業していた場所が閉じる。「残り N 件を表示」で読み込んだ行も消える。
- **今の「元に戻す」は本文の画面を移す。** a=145 は戻したあとに元の親の一覧へリダイレクトし（[2289] `manager/processors/document/undo_document.processor.php`）、知らせのボタンは `EvoCsrf.post()` で本文を差し替える（[2289] `manager/media/script/evo-notice.js:135-145`）。ツリーのドラッグのあとで押すと、本文で開いている別のページの編集が中断される。
- **同じ要求の中で、移動の前後の URL を `makeUrl()` で比べられない。** 引数ごとの結果を関数内の static に覚える（`document.parser.class.inc.php:4852-4861`）。しかも、移動のあとの URL の重なりの確かめ（`manager/includes/url_path_conflict.class.inc.php:79-81`）が同じ引数 `'rel'` で呼ぶので、移動の前に `makeUrl($id, '', '', 'rel')` を呼ぶと、その確かめまで古い URL を見る。
- **ツリーの行の文字は、保存されている値ではない。** エイリアスの表示では接頭辞と `.html` が付き、エイリアスが空なら ID が出る（`manager/frames/nodes.php:445-463`）。どの項目でも全角英数を半角にして出す（同 `:226`）。入力欄に行の文字を入れると、保存で値が化ける。
- **編集画面の保存は、開いたときの親・並び順・題名を送り返す。** 親は hidden（`manager/actions/document/mutate_content/field_parent_form.tpl:7`）、並び順は `name="menuindex"` の欄（`field_menuindex.tpl`）で、`save_resource.processor.php:404-431` が全項目を上書きする。開いたままのページをツリーで動かすと、そのあとの保存で元の場所へ戻る。
- **並び順が同じ兄弟は、ツリーでは「更新日時の新しい順、ID の順」で並ぶ**（`manager/includes/controls/resource_tree.class.php:26-42`）。`auto_menuindex` は既定で有効（`default.config.php:10`）なので、新しいサイトでは重複しにくいが、設定がオフのサイトや取り込んだサイトでは 0 が並ぶ。
- **続きを読み込む形のフォルダーは、フォルダーが先、ページが後に並ぶ。** 子の数が `limit_by_container`（既定 100）を超えると、初めはフォルダーだけを出し、ページは「残り N 件を表示」で出す（`nodes.php:155-180, 334-338`）。画面の並びと `menuindex` の順が、フォルダーとページの境目で食い違う。ルートの直下は対象外。
- **今の移動（a=52）は、最後に `exit` する**（[2289] `move_document.processor.php:107`）。管理操作ログは `manager/index.php:921-935` が処理のあとに書くので、そこに届かない。つまり今の移動は管理操作ログに残っていないと読める（実行しては未確認）。新しい処理は、ログを自分で書く。
- `docid()` は `OnDocFormSave` のあいだグローバル変数 `$id` を返す（`manager/includes/helpers.php:50-56`）。名前だけの保存の処理でも、`$id` に文書の ID を入れておかないと、プラグインが別の文書を見る。
- 行のクリックは `<a>` でなく `span` の `onclick`（`nodes.php:342-429`）。リンクのドラッグとの競合はない。ただしアイコンは `<img>` で、何もしなければブラウザーが画像のドラッグを始める。

段階 1 で分かったこと（2026-12-20）

- 落としてから応答が返るまでの間の操作で、2 つの不具合が出た。直後に押した別の行への移動を、本文の取り直しが捨てる。待つ間に編集画面へ入力すると取り直さないので、親と並び順の欄が古いまま残り、保存で元の場所へ戻る。本文の移動・保存の応答待ちなら取り直さず（`EvoShell.isPaneLoading()`）、欄は取り直すかによらず先に合わせる（`tree.js` の `syncPaneFields()`）。**段階 2・3 の操作（並べ替え・名前の変更）も、同じ 2 つを通す。** 段階 2 でずれた兄弟の `menuindex` の欄も `syncPaneFields()` で合わせる。
- 元の親・新しい親の編集画面は `isfolder` を hidden で持つ。古い値のまま保存するとフォルダーに戻るので、動かしたリソースと同じに合わせる。
- `active_users` を置き換えない操作は `ManagerAPI::PANE_KEEPING_ACTIONS` に置いた。段階 3 で 147 を足す。
- クリックとドラッグの境目は、Chromium で 4px、Firefox で 5px（ヘッドレスの Linux）。main は動かしてもクリックになっていた。
- 細いツリーは、ドラッグのあいだ広がったまま。Chromium は標準でも端で送るので、自前の送りから差し引く。Firefox に標準の送りは無い。
- 計画の表の「`use_alias_path`・`make_folders` をオフ」は、両方オフのときだけ URL の文が出ない。片方だけなら URL は変わる。
- スクロールの位置は、取り直しで戻す処理が無くても両ブラウザーで保たれる。

段階 2 で分かったこと（2026-12-20）

- 避ける行は、すぐ上と下の 1 行ずつでは外側の行のアイコンに重なる。線の上下 3 行ずつを、5px・3.3px・1.7px と外ほど小さく動かす（140ms）。
- Chromium は、下の要素が入れ替わった直後に離すと `drop` を出さない。`dragenter` も `dragover` と同じに受ける。
- 応答の兄弟の番号は「ずらした量」でなく「ID => 今の番号」にした。応答を待つ間に開いた画面で、二重にずれない。
- 行の HTML を丸ごと替えるプラグインの行には `.tree-row` が無い。落とし先を決める所で先に弾く（例外が出ると、次のドラッグまで始まらない）。
- `db()->update()` は、SQL が失敗すると中で `exit` する。失敗の戻り値を見て巻き戻す処理は動かない。
- 別の親からの移動のあと並べ替えだけが失敗したときは、移動の成功として扱い、末尾に入ったことを知らせに添える（計画の「`ok:false` と `reload`」から変えた）。
- 何も変えずに断った「元に戻す」は、控えとボタンを残す。2 回並べ替えて古いほうを先に押しても、新しいほうを戻したあとでもう一度押せる。
- 約 930 行を開いたツリーで、`dragover` の処理は中央 1.5ms・最大 9.2ms（Chromium）。CPU を 1/4 に落とすと約 24 コマ/秒になる。

段階 3 で分かったこと（2026-12-23）

- プラグインが `OnBeforeDocFormSave` で値を変えるときは `$modx->event->cm->setParam()` を使う。`doc_vars`・`tv_vars` を渡しておけば、変えた題名・TV・親・公開状態も編集画面の保存と同じに反映できる。
- 応答を待つあいだに投稿画面を書いて保存すると、古い題名を送り返して前の名前へ戻った。段階 1 と同じく、`document-form.js` が先に欄を合わせる（`evotree:renamed`）。
- 共通の入力欄は `min-height: var(--control-height)` を持つので、`height` だけでは行が 22px から 28px に伸びる。`min-height: 0` で打ち消す。
- 公開の権限がない利用者は、下書きのあるリソースの編集画面を開けない。名前の変更も同じ条件で断る。

## Decision Log

### 本人が決めたこと（変えない。2026-12-20、#2334）

- 上に落とすとその子になる（子を持たないページでも同じ）。行の間に落とすとその位置へ。並べ替えは、ツリーの並びが `menuindex` のときだけ
- 確認は出さず、知らせの「元に戻す」で戻せる。URL が変わる移動では「URL が変わりました」と添える
- 名前の変更は F2・右クリックの「名前の変更」・選んでいる行のクリック（2026-12-23 に本人の希望で追加）。Enter で確定、Esc で取りやめ。変えるのはツリーに表示中の項目（エイリアス表示ならエイリアス）。日時の表示では変えられない
- 右クリックのメニューと移動の画面は残す。複数選択のドラッグ、エレメントのツリー、アイコンの描き直しは対象外

### 本人が答えたこと（2026-12-20）

- **Q1. 並び順の数字が同じページが並ぶフォルダーでの並べ替え（段階 2）**: 必要な分だけずらす。動かしたページの位置だけを決め、同じ数字どうしは同じ数字のまま残す（「全部 0 にして日付順に並べる」作りのサイトで、動かしていないページの並びが変わらない）
- **Q3. ほかの人が編集画面で開いているページ**: 動かす・名前を変えるのを断る（「○○ さんが編集中です」）。移動の画面と編集画面からの移動は今のまま
- **Q4. 自分が本文で開いていて、未保存の変更があるページ**: 断る（保存してから動かすよう知らせる）。未保存でなければ動かし、本文を新しい内容で開き直す
- **Q7. 名前の変更の「元に戻す」（段階 3）**: 付けない。もう一度 F2 で直せる

- **落とす場所の見せ方（段階 1 のお試し環境を見た本人の求め）**: 動かしたリソースがそこに入ることが分かるよう、動きを付ける。たとえば、入る場所の前後の行が少し上下に避ける。段階 2 で入れる

### 仮に決めたこと（お試し環境で本人に見てもらう）

- **Q2. 子を持たないページに落として、落とした先のページの URL も変わるときの知らせ（段階 1）**: 落とした先（と、子がなくなった元の親）の名前も出す（「移動しました。URL が変わりました。「会社案内」の URL も変わりました。」）
- **Q5. メニュータイトルを表示する設定で、メニュータイトルが空の行の名前の変更（段階 3）**: 出ているタイトルを変える
- **Q6. 名前の入力中に別の場所をクリック（段階 3）**: 確定する（VS Code・Windows のエクスプローラーと同じ）。変えていなければ何もしない

### 内部の作り（2026-12-20、計画の担当が決めた）

- **入口は操作ごとに新しい番号を 2 つ作る**: 置く = `a=146`（`manager/processors/document/place_document.processor.php`。段階 1 で作り、段階 2 で位置の引数を足す）、名前の変更 = `a=147`（`rename_document.processor.php`）。応答は JSON。146・147 は、origin/main・[2289]・[2306] の `manager/index.php` と `actionlist.inc.php` に無いことを grep で確かめた（着手時に確かめ直す）。a=52 に JSON を足す案は採らない。a=52 は「親が同じなら断る」「移動の画面へ戻す」が前提で、並べ替えと合わない。確かめと書き込みは同じ `moveDenial()`・`moveAliasConflicts()`・`move()` を通す。
- **ツリーからの操作（145・146・147）は、`active_users` の行を置き換えない。** `accesscontrol.inc.php` で、これらの番号のときは `REPLACE` の代わりに `lasthit` だけを更新する。`mgrDocgroups` の更新（同 `:119`）は今までどおり行う。番号の一覧は `ManagerAPI` の定数に置き、理由を書く。`a=1` の `f=` に載せれば触らずに済むが、処理を「シェルの部品の表示」に混ぜることになるので採らない。
- **権限**: ドラッグは移動も並べ替えも `manager()->can('document.move')`（`move_document`・`save_document`・`edit_document`。`ex_managerapi.php:40` 以下の表）。公開済みの文書でも `publish_document` は求めない（今の移動・保存と同じ。`assets/docs/permissions.md:171`）。名前の変更は、表に `document.rename` = `edit_document`・`save_document` を足す。
- **並べ替えには、その親の下に置ける権限を求める。** `moveDenial()` は、親が変わらなければ親を見ない（[2289] `ex_managerapi.php:1973-1988`）。並べ替えは兄弟の数字も書き換えるので、親が同じときも `parentChangeDeniedMessage()` を通す。許可するリソースの範囲の頂点のページや、ルートに置けない利用者のルート直下のページは、並べ替えられない。
- **見えない兄弟も、順の計算とずらす対象に含める。** 権限・文書グループ・ゴミ箱・「残り N 件」で見えない兄弟を無視すると、番号が重なって並びが決まらない。書き換えるのは `menuindex` だけで、兄弟どうしの順は変えない。`editedby`・`editedon` も触らない（更新日時を変えると、同じ番号の兄弟の並びや公開側の更新日が動く）。
- **位置の決め方は「どの行の、前か後ろか」で送る。** 続きを読み込む形でも、画面に出ていない兄弟を数えずに済む。サーバーは、全部の兄弟を `ResourceTree::orderBy()` の順に並べ、指定の行のすぐ隣に入れる。
- **番号の計算は DB に触れないクラス `EvoSiblingOrder`（`manager/includes/sibling_order.class.inc.php`）に分け、PHPUnit で確かめる。** 決まりは次のとおり（Q1 の答えのとおり）。番号の小さい順に見て、直前の兄弟 + 1 を入れる。先頭なら、次の兄弟の番号が 1 以上なら −1、0 以下ならその番号。今の番号がすでに隣どうしの間にあれば変えない。次の兄弟の番号と重なる・越えるときだけ、後ろの兄弟を足りる分だけ上へずらし、足りたところで止める。同じ番号どうしは、同じ番号のまま一緒にずらす。ずらす量は 1 か 2 の 2 通りしかないので、`UPDATE … SET menuindex=menuindex+N WHERE id IN (…)` は多くて 2 回で、数千件の兄弟でも重くならない。DESC の表示では、並びを裏返してから同じ計算をする。全体を 0 から振り直す案は、見えないページまで毎回書き換え、Q1 の B と同じ副作用があるので採らない。
- **「元に戻す」は、ずらした兄弟の番号も含めて元の値に戻す。** 控えに `shift`（ずらした量 => [兄弟の ID => 元の番号]）と、動かした文書の移した先の番号を足す。戻す前に、動かした文書の親と番号、ずらした兄弟の親と番号が、操作の直後のままかを確かめ、1 件でも違えば戻さない（[2289] の「1 件でも戻せなければ何も変えない」と同じ）。続けて 2 回並べ替えたときは、新しいほうから順に戻せる。古いほうを先に押すと、今の知らせと同じ文言（`notice_undo_changed`）で断る。
- **ツリーの直し方は、根から取り直して、状態を戻す**（`tree.js` に `refreshTreeInPlace()` を足す）。動かした要素だけを DOM で差し替える案は、親のアイコン・開閉の印・プラグインの加工（`OnManagerNodeRender`）・題名順などの並びを JS で作り直すことになり、決まりが 2 か所に分かれるので採らない。開閉はセッションへ先に保存してから取り、縦のスクロールを戻し、「残り N 件」で読み込んだ行数を `shown` で渡して同じ数だけ出す。本文の文書の親を開く処理と自動の折りたたみは通さない。
- **URL が変わったかは、保存されている値から組み立てて比べる**（`DocAPI::urlPaths(array $ids): array` を足す）。`friendly_urls` がオフなら常に同じ。`friendly_alias_urls`・`use_alias_path`・エイリアス（空なら ID）・祖先・`friendlyUrlSuffix()` だけを使い、DB を直接読む。比べるのは、動かした文書・元の親・新しい親の 3 つ。子孫の URL は、動かした文書の道のりが変わったときにだけ変わるので、子孫は調べない。`OnMakeUrl` のプラグインが作る URL は見ない（限界として docs に書く）。
- **ドラッグの部品は新しく作り、`dnd.js`・`dragdrop-sort.js` とは共通にしない。** `dnd.js` は要素ごとに登録する ES モジュールで、ファイル名の配列を運び、落とせる場所は「要素の全体」だけ。`dragdrop-sort.js` は、1 つのリストの中で行をその場で動かし、並び順を hidden に書く。ツリーに要るのは、行を 3 つに分けた判定・親子の確かめ・待って開く・自動のスクロール・遅れて増える行への対応で、重なるのは `dataTransfer` の読み書きの数行だけ。無理に 1 つにすると、種類ごとの分岐が増える。代わりに、ツリーの部品を「動き」（`tree-dnd.js`）と「リソースの決まり」（`tree.js` が渡す関数）に分け、#2328 のエレメントのツリーが「決まり」だけを書けば乗れるようにする。
- **ドラッグは HTML 標準のドラッグ（`draggable`・`dragstart` など）を使う。** 既存の 2 つと同じで、Esc での取りやめをブラウザーが行い、ドラッグのあとに `click` が出ない。
- **ノードの HTML（行の `onclick`・`onmousedown`・`id="node…"`・`p` 属性・`showPopup()`・`itemToChange`・`selectedObject…`）は変えない。** ドラッグと名前の変更は、`document` に 1 回だけ登録した委譲で受け、`draggable` は押した瞬間に JS が付ける。足すのは `.tree-row` のクラス 1 つ（`is-out-of-scope`）だけ。プラグインが `tpl` を差し替えても、クリックの動きは変わらない。
- **右クリックの「名前の変更」は、ツリーだけに出す。** `DocumentMenu::ITEMS` は子リソースの一覧（a=120）と共用（`document_menu.class.php:26`、`resources_list.static.php:611`）なので、出す場所を決める列を足す。一覧での名前の変更は今回の対象外。
- **名前の変更は、通常の保存と同じイベント（`OnBeforeDocFormSave`・`OnDocFormSave`。`mode` は `upd`）を通す。** `doc_vars` は `save_resource.processor.php:406-408` と同じ項目を DB の行から、`tv_vars` はテンプレート変数の今の値から作る。書くのは、名前の項目・`editedon`・`editedby` と、プラグインが変えた項目だけ。フォーム全体の保存（a=5）をツリーから呼ぶ案は、公開日の読み直しで `published` が変わりうる（`ex_docapi.php:777-789`）ので採らない。
- **入力欄に入れる値は、名前の変更を始めるときにサーバーから取る**（`a=147` の GET）。行の文字は保存されている値ではないため。権限と編集中の確かめも、入力の前に済む。行ごとに生の値を埋める案は、全行の HTML が増えるので採らない。

- **避ける動き（段階 2）**: 行の間を指しているとき、すぐ上の行を少し上へ、すぐ下の行を少し下へ `transform` で動かして隙間を開け、そこに線を引く。行の高さと並び（レイアウト）は変えない。どこを指しているかの判定は、動く前の行の位置で行う（動いた行で判定すると、境目で前後に揺れ続ける）。移したあとは、入った行を短く目立たせる（「子にする」で入った行も同じ）。`prefers-reduced-motion: reduce` では動かさず、線と枠だけにする。元の場所へ戻る・Esc・欄の外では、避けた行を元に戻す。

## Outcomes & Retrospective

2026-12-23 に完了した。PR は 3 本（#2339・#2340・#2394）で、Issue #2334 は閉じた。

- できたこと: ツリーのドラッグで、ページを別のページの下や行の間へ移せる。F2・選んでいる行のクリック・右クリックから、その場で名前を変えられる。
- 計画に無かったこと: 選んでいる行のクリックと、空いた所を押したときのフォーカスは、お試し環境で触った本人の希望で足した。
- 確かめていないこと: RevoClassic 以外のテーマでの入力欄の見た目。
- 学び: 途中で止まった `smoke.js` は一時データを DB に残し、次に流したとき、関係の無い項目が失敗した。全角の文字を SQL に直に書いた確認は、下限の環境（MySQL 5.7）の CI でだけ失敗した。

## Context and Orientation

用語:

- リソース・文書: CMS の 1 ページ（`site_content` の 1 行）。親の ID を `parent`、並び順の数字を `menuindex`、子を持つ印を `isfolder` に持つ
- ツリー: 管理画面の左の欄。`manager/frames/tree.php` が枠、`manager/frames/nodes.php` が行の HTML を返し、`manager/media/script/tree.js` が動かす
- 本文: 右の欄 `#mainPane`。シェル（`manager/media/script/shell.js` の `EvoShell`）が中身だけを差し替える
- 知らせ: 右上に短く出る `EvoNotice`（`assets/docs/manager-notice.md`）
- 許可するリソース: 利用者ごとに、触ってよいページの範囲を決める設定（`allowed_parents`）

この計画は、次の 3 つが main に入った形から始める。入った形が違っていたら、先にこの節を直す。

| 前提 | 使うもの |
| --- | --- |
| #2287（PR #2303） | 共通のメニュー（`context-menu.js`・`ContextMenu`） |
| #2306 | ツリーの右クリックが `new ContextMenu('mx_contextmenu', 180)` と `menuHandler(キー)`（[2306] `tree.php:78-97, 476-575`）。項目は `data-menu-item="<キー>"` |
| #2289（PR #2330） | `manager()->moveDenial()`（[2289] `ex_managerapi.php:1973`）、`evo()->doc->moveAliasConflicts()`・`move()`（[2289] `ex_docapi.php:1624, 1667`）、`EvoDocumentUndo`（[2289] `manager/includes/document_undo.class.inc.php`）、`a=145`、`EvoNotice.show(message, {action: {label, post}})` |

ツリーの行の形（`nodes.php:342-429`）。子の箱 `#c<id>` の中に、子の行が入れ子で入る。

    <div id="node12" p="3" …>
      <div class="tree-row"><img id="s12" …開閉の印><img id="f12" …アイコン><span class="treeNode" onclick=…>名前</span></div>
      <div id="c12" class="tree-children">…子の行…</div>
    </div>

- 子のない行は `.tree-row.is-leaf` で、`#s`・`#c` がなく、アイコンは `#p<id>`
- 開閉は `toggleNode(印, indent, id, 0, 0)`（[2306] `tree.php:177-243`）。読み込みまで待てる Promise を返す。状態は `openedArray` と、セッション（`savestateonly`）
- ツリーの並びは、セッションの `tree_sortby`・`tree_sortdir`（`nodes.php:31-38`）
- `tree.ca` は行を押したときの動き。移動先・親・リンク先を選ぶ画面のあいだは `move`・`parent`・`link` になる（[2306] `tree.php:264-298`）

安全の決まり: POST は、`accesscontrol.inc.php` が action によらず CSRF トークンを確かめる。`Evo.post()` がヘッダーに付ける（`manager/media/script/evo.js:128-166`）。状態を変える番号は `csrfProtectedActions()`（`manager/includes/csrf_token.php`）に載せる（GET は 405）。DBAPI は値をエスケープしないので、直前に `(int)` か `db()->escape()` を通す。公開側のパーサー（`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()`）には手を入れない。

## Plan of Work

### 段階 1: 落とした先の子にする

サーバー。`a=146` を作る。受け取るのは POST の `id`（`post_intvar()`）、`parent`（`post_uintvar()`。0 はルート、読めなければ断る）、`from`（画面で見えていた今の親）。順に確かめる。

1. `is_post()` と `manager()->can('document.move')`
2. 文書があり、今の親が `from` と同じ（違えば、ほかの人が先に動かしている。`reload` の印つきで断り、ツリーを取り直させる）。文書も移動先も `deleted=0`
3. 親が変わる（段階 1 では同じ親への移動は何もせず終える）
4. 編集中のほかの利用者がいない（Q3。`remove_locks(27)` で古い印を消してから `editLocks(27, [$id])`）
5. `moveDenial([$id], $parent, $from)`
6. `moveAliasConflicts([$id], $parent)`（1 件でも重なれば断る。文言は `duplicate_alias_found`）

通れば、`urlPaths()` を取る → `evo()->doc->move([$id], $parent)` → `evo()->clearCache()`（`a=52` と同じ全体の消去。並び順もエイリアスもサイトキャッシュに入る）→ `urlPaths()` を取り直して比べる → `EvoDocumentUndo::rememberMove()` → 管理操作ログ → JSON。移動の専用のイベントは無いので、今の移動と同じく何も発火しない（[2289] `ex_docapi.php:1656-1658`）。

応答の形。断ったときも HTTP 200 で `ok: false` を返し、理由を出す。

    {"ok": true, "message": "移動しました。URL が変わりました。", "undo": "index.php?a=145&format=json&token=…", "undoLabel": "元に戻す",
     "id": 12, "from": 3, "to": 8, "warning": {"title": "…", "message": "…"}}
    {"ok": false, "message": "…", "reload": true}

`warning` は、移動後の URL が実在のファイル・フォルダーとぶつかるとき。`EvoUrlPathConflict::noticeForDocuments()` は次の画面に積む作りなので、文を作る部分を `messagesForDocuments(array $ids): string` に分け、今の関数と `a=146` の両方が使う。

`a=145` に `format=json` を足す。JSON のときはリダイレクトせず、同じ形の応答を返す。戻す処理は変えない。知らせの部品は、`action` に `post` の代わりに `onPress` を渡せるようにする。`onPress` は `true`・`false`・Promise を返し、`false` なら知らせを残してボタンを押せる状態に戻す（今の `post` が `false` のときと同じ）。

画面。新しい `manager/media/script/tree-dnd.js`（`EvoTreeDnd.bind(rules)`）が動きを持つ。

- 押した瞬間: 行を `rules.canDrag(row)` で確かめ、`draggable` を付ける。離したら外す。`tree.ca` が `open`・`docinfo`・`doclist` 以外、削除済みの行（`.deletedNode`）、`.protectedNode`・`.is-out-of-scope` の行、処理中、`can('document.move')` が無い利用者では始めない
- 始まり: `dataTransfer` には独自の種類 `application/x-evo-resource` だけを入れる（`text/plain` を入れると、本文の入力欄に落としたときに文字が入る）。`setDragImage()` は行にする（アイコンをつかんでも画像のドラッグに見せない）
- 重ねたとき: `rules.target(動かす行, 乗っている行, 位置)` が返した落とし先だけに `preventDefault()` し、印（`is-drop-into`）を付ける。落とせない場所では何もしない（ブラウザーが禁止のカーソルを出す）。落とせないのは、自分・子孫（`#node` の入れ子で分かる）・今の親・削除済み・権限の外
- 待って開く: 閉じたフォルダーの上に 700 ミリ秒とどまったら `toggleNode()` で開く。開いたものは閉じ戻さない
- 自動のスクロール: `#treePane` の上端（貼り付いたボタンの帯 `.tree-toolbar` の下）と下端の 32px に入っているあいだ、`requestAnimationFrame` で縦に送る。端に近いほど速くする
- 終わり・Esc・欄の外: 印・待ち時間・スクロールをすべて止める

サイト名の行（`.rootNode`）と、ツリーの下の空いた場所は、ルートへの移動先にする。出すのは `manager()->canUseRootAsParent()` のとき。

権限の外の行で印を出さないために、`nodes.php` の 3 つの tpl の `.tree-row` に `[+scopeclass+]` を足し、文書グループで届かない（`$hasAccess` が 0）か、許可するリソースの範囲の外（範囲へたどる途中の祖先）なら ` is-out-of-scope` を入れる。範囲の中かは、行ごとに DB を引かないよう、`isContainAllowed()` と同じ覚えた集合（`allowedDocIdsCache[2]`。`ex_managerapi.php:1981-1997`）を見る `ManagerAPI::isInAllowedDocs($id)` を足して使う。最後の守りは、サーバーの確かめ。

落としたとき（`tree.js` の `placeTreeNode()`）:

1. 本文がその文書の編集画面（`[data-tree-document]`）で `window.documentDirty` なら断る（Q4）。入力中の欄は `change` がまだ出ていないので、印を見る前に `blur` させる必要がある。`shell.js` の `commitFocusedField()` を通す公開の関数 `EvoShell.isPaneDirty()` を足す
2. 行に `is-busy` を付け、`Evo.post()` で送る。返るまで次のドラッグは始めない。JSON でない応答（プラグインの `exit`、500）は「動かせませんでした」のダイアログを出し、ツリーを取り直す
3. 断られたら `EvoDialog.alert(Evo.escapeHtml(message))`。`reload` があればツリーも取り直す
4. 通ったら、`openedArray[to] = 1` にして `refreshTreeInPlace({reveal: id})`、本文の追随、`EvoNotice.show(message, {action: {label, onPress}})`、`warning` があればダイアログ

`refreshTreeInPlace()`: 開閉を保存し終えるのを待つ → 続きを読み込んだ箱ごとの行数を集める → `a=1&f=nodes&parent=0&indent=1&expandAll=2&shown=<親>:<行数>|…` を取る → 差し替える → スクロールを戻す → 選んでいた行に印を付け直す（スクロールはしない）→ `reveal` の行が見えていなければ `scrollTreeRowIntoView()`。`nodes.php` は、`too_many` の枝で `shown` に親があれば、`getNodes()` の続きの枝を offset 0・件数 `shown` で呼んで足す（`getNodes()` に件数の引数を足す）。

本文の追随: 本文がその文書の編集画面なら開き直す。リソースの情報（a=3）がその文書、子リソースの一覧（a=120）が元の親・新しい親・その文書のどれかなら、開き直す。ほかの画面は触らない。開き直しは、履歴を積まずに今の URL を取り直す `EvoShell.reloadPane()` を足す（中身は `shell.js:914` と同じ `request(currentUrl, …, false)`）。本文が、動かした文書の子孫の編集画面なら、`data-tree-parents` を取り直したツリーの `p` 属性から作り直す（古いままだと、次の読み直しで前の場所を開こうとする）。

### 段階 2: 行の間へ差し込む

`EvoSiblingOrder::plan(array $siblings, int $at, bool $desc, ?int $current): array` を作る。`$siblings` は、動かす文書を除いた全部の兄弟（表示の順の `id => menuindex`）、`$at` は入れる位置。返り値は `['menuindex' => 新しい番号, 'shift' => [ずらす量 => [id => 元の番号]]]`。

`DocAPI::placeBeside(int $id, int $refId, bool $after)` は、兄弟を `ResourceTree::orderBy()` の順に全部読み、`plan()` の結果を書く。書く順は、並びの遠いほう（ずらす量の小さいほう）の兄弟から、最後に動かす文書（途中で止まっても兄弟の順が崩れない）。別の親からの差し込みは、`move()` で末尾へ移してから `placeBeside()` を呼ぶ。同じ親の中では `placeBeside()` だけを呼び、`editedby` は移動と同じくログイン中の利用者にする。

`a=146` に `ref`（隣の行の ID）・`side`（`before`・`after`）・`sort`（画面の並び。例 `menuindex ASC`）を足す。`ref` があるときは、`sort` がセッションの並びと同じで列が `menuindex`、`ref` の親が `parent` であることも確かめる（別のタブで並びを変えた・隣が動かされたときは `reload` つきで断る）。番号が何も変わらなければ、知らせを出さずに終える。知らせの文は、親が変わったら「移動しました。」、同じ親の中なら「並べ替えました。」（新しいキー `notice_reordered`）。

`EvoDocumentUndo::rememberMove()` に、`shift` と移した先の番号を渡せるようにする。`isAsLeft()` は、渡されていれば番号と、ずらした兄弟の親・番号も見る。`undoMove()` は、今の流れ（元の親・番号・`editedby` へ）のあとに、兄弟を `menuindex - ずらした量` で戻す。段階 1 と今の a=52 の控え（`shift` なし）は、今の動きのまま。

画面。行を縦に 3 つに分け、上の 4 分の 1 は「前」、下の 4 分の 1 は「後ろ」、真ん中は「子にする」。線の印（`is-drop-before`・`is-drop-after`）は、行の高さを変えない疑似要素で引く。分けるのは、`nodes.php` が根の応答に付ける印 `<span id="treeSortState" hidden data-sort="menuindex ASC">`（`#binFull` と同じ置き方）が `menuindex` のときだけ。ほかの並びでは、行の全体が「子にする」になる。

- 開いているフォルダーの下側は、最初の子の前に入れる。開いたフォルダーが並びの最後にあるとき、そのすぐ後ろ（フォルダーの外）へは、閉じてから落とす
- 自分の行と、自分のすぐ隣の線（動かない場所）には印を出さない
- 続きを読み込む形のフォルダー（`nodes.php` が子の箱の先頭に付ける印 `<span hidden data-tree-split>`）では、フォルダーの行はフォルダーどうし、ページの行はページどうしの間だけに差し込める。境目は、画面の並びと番号の順が食い違うため。「残り N 件を表示」の行には、何も落とせない
- 差し込んだ行が続きの中に入っても見えるよう、`refreshTreeInPlace()` の `shown` は、その親だけ 1 件多く頼む

本文で開いている兄弟（番号がずれたページ）の編集画面は、`name="menuindex"` の欄がずれる前の値のままなら、新しい値に直す（未保存でも直す。古い番号のまま保存されると並びが戻るため）。このため応答に `shift`（`[[量, [id…]], …]`）を入れる。ほかの人が編集中の兄弟は直せず、その人が保存すると番号が戻りうる。限界として docs に書く。

### 段階 3: その場での名前の変更

どの項目を変えるかは `ResourceTree::renameField(array $row): ?string` の 1 か所で決める。`getNodeTitle()`（`nodes.php:445-480`）と同じ分け方で、`menutitle` は空なら `pagetitle`（Q5）、`alias` は `alias`、日時は null、ほかは `pagetitle`。

`a=147`。GET は `{ok, field, label, value}`（`label` は「タイトル」など、今ある言語キー）。POST は `op=save`・`id`・`field`（GET で渡した項目。設定が変わっていたら断る）・`value`（`post_textvar()`）。どちらも、`can('document.rename')`・文書があり `deleted=0`・`isDocumentInScope()`・編集中のほかの利用者がいない（Q3）・下書きがあるのに `publish_document` が無い利用者ではない（編集の項目を隠す条件と同じ。`document_menu.class.php:30`）を確かめる。

保存は `DocAPI::rename(int $id, string $field, string $value): array`（`['error' => 理由, 'value' => 保存した値, 'changed' => 変わったか]`）。

1. 前後の空白を除き、改行を空白にする。空なら取りやめと同じ（`changed=false`）。値が同じなら何もしない
2. `alias`: `evo()->stripAlias()`（`OnStripAlias` のプラグインを通る）で空になるなら断る → `aliasForSave()`（整形と重複）→ 末尾の `/` と `stripFriendlyUrlSuffix()` → 拡張子から `contentType`。この 2 つは `normalizeForSave()`（`ex_docapi.php:734-775`）の中に直書きなので、小さい関数に分けて両方から呼ぶ。通常の保存の結果は変えない
3. `tooLongReason()`
4. `OnBeforeDocFormSave` → プラグインが変えた項目を拾う。親を変えていれば、`invalidParentMessage()`・`markAsFolder()`・`unmarkEmptyFolder()` まで、通常の保存と同じに通す
5. `update(…, false)`（`editedon`・`editedby` が入る。`published` は渡さないので、公開日は変わらない）→ 変わった TV だけ `saveTmplvars()`
6. キャッシュ: エイリアスか親が変わったら `clearCache()`、題名・メニュータイトルだけなら `clearCache(['target' => 'pagecache'])`（通常の保存と同じ分け方。`save_resource.processor.php:146-153`）
7. `OnDocFormSave`（`mode` = `upd`、`id`）。処理のファイルでは、文書の ID をグローバルの `$id` に入れておく

続けて、`urlPaths()` の前後を比べて「名前を変更しました。」「URL が変わりました。」を作り、URL のぶつかりの警告とログを付けて返す。下書きがある文書の題名は、下書きの採用で下書きの題名に置き換わる（`ex_revision.php` の `DRAFT_FIELDS`）。通常の保存と同じなので、断らない。

画面（新しい `manager/media/script/tree-rename.js`）:

- F2: フォーカスが `body` か `#treePane` の中にあり、修飾キーなし、`defaultPrevented` でなく、ダイアログ・シェルのモーダル・メニューが開いていないときに、選ばれている行（`span.treeNodeSelected`。「残り N 件」の行は除く）で始める。ファイルブラウザーの F2 は一覧の中だけで受ける（`manager/media/browser/evo/filebrowser.js:916-921, 1038`）ので、ぶつからない
- 右クリックの項目のキーは `rename`。`menuHandler()` に枝を足し、`itemToChange` の行で始める
- 行の `span` を隠して、同じ場所に `<input>` を置く。全部を選んだ状態でフォーカスする。`aria-label` は「○○の変更」（`label` を使う）。`draggable` は付けない。`click`・`mousedown`・`keydown` は外へ伝えない
- Enter で確定、Esc で取りやめ。日本語の変換の確定の Enter（`event.isComposing`）では確定しない。欄の外のクリックは Q6
- 断られたら、入力欄を残して理由をダイアログで出し、閉じたら欄へフォーカスを戻す。通ったら `refreshTreeInPlace({reveal: id})` と本文の追随（段階 1 と同じ）
- 日時を表示する設定では、F2 は何もせず、右クリックの項目も出さない

`DocumentMenu::ITEMS` に `rename`（`edit` のグループ、編集のすぐ後）を足す。`operation` は `document.rename`、`hide` は `[['deleted' => true], ['draft' => true, 'canPublish' => false]]`、新しい列 `places` は `['tree']`。`items(string $place)` は、`places` がある項目を、その場所でだけ返す。日時の設定のときに出さない判定は、`ResourceTree` の関数を `items()` から見る。

## Concrete Steps

共通の準備。3 つの前提が main に入ってから、main を元にブランチを切る。段階 1・2 は Issue に紐づけないブランチ（`feat/2334-tree-drop-into`・`feat/2334-tree-reorder`）、段階 3 だけ `gh issue develop 2334 --name feat/2334-tree-rename` で切る。紐づいたブランチの PR は、マージで Issue を閉じるため。前の段階がマージ待ちなら、次の段階はそのブランチを base にした PR で積む。着手の時点で Project の Status を「対応中」にする（`assets/docs/release-process.md` の「Project の Status」）。

検証環境は `.claude/skills/adaptive-validation-runner/references/environment.md` に従って起動する。PHP の構文は、下限の版でも確かめる。

    docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in <変えた PHP>; do php -l "$f" || exit 1; done'
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit
    NODE_PATH=<作業用>/node_modules node .github/validation/smoke.js

期待する結果は、`No syntax errors detected`、`OK (…)`、`N/N PASS`。

### 段階 1

| コミット | 変えるファイル | 確かめ |
| --- | --- | --- |
| `feat(manager): 知らせのボタンに、画面を移らない処理を渡せるようにする` | `evo-notice.js`、`undo_document.processor.php`（`format=json`）、`shell.js`（`isPaneDirty()`・`reloadPane()`） | 今の移動・削除の「元に戻す」が smoke の既存の項目で通る。`a=145&format=json` を GET で呼ぶと 405、知らない番号を POST すると `ok:false` |
| `feat(manager): ツリーの操作で、自分の編集中の印を消さない` | `accesscontrol.inc.php`、`ex_managerapi.php` | 本文で a=27 を開いたまま a=146 を送り、`active_users` の自分の行が `action=27` のまま、`lasthit` だけ進む |
| `feat(manager): リソースを落とした先の子にする処理を足す` | `place_document.processor.php`（新規）、`manager/index.php`（`case 146`、ログの除外）、`actionlist.inc.php`、`csrf_token.php`、`ex_docapi.php`（`urlPaths()`）、`url_path_conflict.class.inc.php`、`lang/ja.php`・`lang/en.php` | curl で下の表の断る場合を 1 つずつ |
| `feat(manager): リソースツリーのドラッグで、ページを別のページの下へ移せるようにする` | `tree-dnd.js`（新規）、`tree.js`、`tree.php`（読み込みと、権限・文言を渡す行）、`nodes.php`（`shown`・`is-out-of-scope`）、`manager/media/style/common/tree.css` | 画面で下の表 |
| `test(validation): ツリーのドラッグでの移動を smoke に足す`・`docs: …` | `smoke.js`、`manager-shell.md`（ツリーのドラッグ・取り直し）、`manager-notice.md`（`onPress`・`format=json`・対象）、`permissions.md`（`isInAllowedDocs()`・入口）、`method-index.md`（`urlPaths()`） | smoke が全部 PASS |

印の色は `var(--color-primary, #375665)`、線の太さは `var(--border-medium, 2px)`（`filebrowser.css` の `.is-dropover` と同じ）。テーマごとの規則は書かない。

### 段階 2

| コミット | 変えるファイル | 確かめ |
| --- | --- | --- |
| `feat(document): 兄弟の間に入れる並び順の計算を足す` | `sibling_order.class.inc.php`（新規）、`tests/Unit/SiblingOrderTest.php`（新規）、`tests/bootstrap.php` | 下の「番号の計算の表」を data provider にして PHPUnit が通る |
| `feat(document): 並べ替えの保存と、「元に戻す」での並び順の復元を足す` | `ex_docapi.php`（`placeBeside()`）、`document_undo.class.inc.php`、`tests/Unit/DocumentUndoTest.php`、`place_document.processor.php`、`lang/*` | a=146 を `ref` つきで送り、DB の `menuindex` が表のとおり。a=145 で全部元の値 |
| `feat(manager): リソースツリーの行の間に落として並べ替えられるようにする` | `tree-dnd.js`、`tree.js`、`nodes.php`（`#treeSortState`・`data-tree-split`）、`tree.css` | 画面で下の表 |
| `test(validation): …`・`docs: …` | `smoke.js`、`manager-shell.md`、`manager-notice.md`（番号も戻す）、`permissions.md`（並べ替えの条件）、`method-index.md`（`placeBeside()`）、`testing.md`（単体テストの一覧があれば） | smoke が全部 PASS |

番号の計算の表（D = 動かすページ、数字は `menuindex`。Q1 の答えのとおり）:

| 並び | 入れる場所 | 結果 |
| --- | --- | --- |
| A0 B5 C6 | A と B の間 | D=1。ほかは変えない |
| A0 B1 C2 | A と B の間 | D=1、B=2、C=3 |
| A0 B1 C1 E9 | A と B の間 | D=1、B=2、C=2。E は変えない |
| A0 B0 C0 | A と B の間 | D=1、B=2、C=2 |
| A0 B0 C0 | 先頭 | D=0、A=B=C=1 |
| A3 B4 | 先頭 | D=2。ほかは変えない |
| A0 B0 | 末尾 | D=1。ほかは変えない |
| A0 B5、D は今 3 | A と B の間（今の場所） | 何も変えない |
| 表示が降順で C2 B1 A0 | C と B の間 | D=2、C=3 |

### 段階 3

| コミット | 変えるファイル | 確かめ |
| --- | --- | --- |
| `refactor(document): エイリアスの末尾と拡張子の決まりを関数に分ける` | `ex_docapi.php` | 編集画面でエイリアスを `a.css`・`b/`・`c.html` にして保存した結果が、変更前と同じ |
| `feat(document): 名前だけを変える保存を足す` | `ex_docapi.php`（`rename()`）、`resource_tree.class.php`（`renameField()`）、`rename_document.processor.php`（新規）、`manager/index.php`、`actionlist.inc.php`、`csrf_token.php`（`147 => ['op' => ['save']]`。GET は値を読むだけ）、`ex_managerapi.php`（`document.rename`）、`lang/*` | curl で GET と POST。下の表の断る場合 |
| `feat(manager): リソースツリーで、その場で名前を変えられるようにする` | `tree-rename.js`（新規）、`tree.js`、`tree.php`、`document_menu.class.php`、`resources_list.static.php`（`items('list')`）、`tree.css` | 画面で下の表 |
| `test(validation): …`・`docs: …` | `smoke.js`、`manager-shell.md`（右クリックの `places` 列・F2）、`permissions.md`、`events-and-plugins.md`（名前の変更で動くイベントと渡る値）、`method-index.md` | smoke が全部 PASS |

各段階の PR の前に、`/doc-audit`、review-agent の `/review-diff`、配布 zip の大きさの main との差（基準は `release-process.md` の 1.9 MiB）を確かめる。

## Validation and Acceptance

smoke には、[2289] の項目と同じ作り方で、専用の文書を SQL で作り、終わったら消す（ID は 99911〜。[2289] は 99901〜99905 を使う）。ドラッグは Playwright のマウス操作で行う。Firefox は手で、または同じスクリプトの `firefox` で確かめる。

### 段階 1 の完了条件

| 操作 | 期待する結果 | 確かめ方 |
| --- | --- | --- |
| ページを、開いたフォルダーの上に落とす | その子の末尾に入り、フォルダーが開いたまま行が見える。知らせ「移動しました。」に「元に戻す」。開いていたほかのフォルダーとスクロールの位置が変わらない | smoke |
| 続けて「元に戻す」 | 元の親と並び順に戻る。本文の画面は移らない | smoke |
| 子のないページの上に落とす | フォルダーになって開き、URL の知らせが Q2 のとおり | smoke |
| `use_alias_path`・`make_folders` をオフ、`friendly_urls` をオフ | URL の文が出ない | 手で 3 通り |
| 閉じたフォルダーの上で 1 秒待つ・長いツリーの端で待つ | 開く・縦に流れる | Chromium と Firefox で手で |
| 自分の子孫・今の親・ゴミ箱のページの上 | 印が出ず、落としても何も起きない | smoke（子孫）、ほかは手で |
| 本文で別のページ Y を未保存で編集しながら X を動かす | Y の入力が残り、Y の編集中の印も残る（別の利用者で Y を開くと「編集中」と出る） | smoke（DB の `active_users`）と手で |
| 本文で開いている X を動かす（未保存なし・あり） | なし: 移したあとの内容で開き直る。あり: Q4 のとおり断る | 手で |
| ほかの人が X を編集中 | Q3 のとおり断る | smoke（`active_users` に行を入れる） |
| 移動先に同じエイリアスがある | 何も変わらず、理由のダイアログ | curl |
| `move_document` なし、文書グループの外、許可するリソースの範囲の外、ルートに置けない利用者 | 印が出ず、直接 POST しても断る | 手と curl |
| GET・CSRF トークンなし・読めない `id`/`parent`・古い `from` | 405・403・断る・断ってツリーを取り直す | curl |
| 100 件を超えるフォルダーで続きを読み込んだあとに別のページを動かす | 読み込んだ行が残る | 手で |
| 今までの経路: 行のクリック・開閉・右クリック・移動の画面での移動先の選択・編集画面の親の選択・並べ替えの小窓・すべて展開・ツリーの幅のつまみ・細いツリーのホバー | 変わらない | smoke の既存の項目と手で |
| `OnManagerNodePrerender` で `tpl` を替えるプラグインを入れる | クリックと右クリックが今までどおり | 手で |
| 7 つのテーマ | 落とす場所の印が見える | 画面の写し |
| PHP のエラーログ | 新しい警告が無い | 操作の前後で比べる |

### 段階 2 の完了条件

| 操作 | 期待する結果 | 確かめ方 |
| --- | --- | --- |
| 同じ親の中で行の間に落とす | その位置に入り、公開側のメニュー（`menuindex` 順）も同じ位置になる。「並べ替えました。」 | smoke と公開側 |
| 別の親の行の間に落とす | 親と位置が一度に変わる。「元に戻す」で全部の `menuindex` が元の値 | smoke（DB） |
| 番号が全部 0 のフォルダー・降順の表示 | 落とした位置に入り、動かしていないページどうしの順が変わらない | smoke（DB） |
| 見えない兄弟（文書グループ・ゴミ箱）があるフォルダー | 見えている隣のすぐ横に入る。見えない兄弟どうしの順は変わらない | 手で（文書グループをオンにした環境） |
| 行の間を指す | 前後の行が少し上下に避け、隙間に線が出る。境目でマウスを止めても揺れない。離す・Esc・欄の外で元に戻る | smoke（揺れないこと）と、Chromium・Firefox で手で |
| 移したあと | 入った行が短く目立つ | 手で |
| 「視差効果を減らす」の設定（`prefers-reduced-motion`） | 行は動かず、線と枠は出る | 手で（エミュレート） |
| 並びがタイトル順・ID 順 | 線が出ず、どこに落としても「子にする」 | smoke |
| 別のタブで並びを変えてから落とす | 断ってツリーを取り直す | 手で |
| 続きを読み込む形のフォルダー | ページどうし・フォルダーどうしの間にだけ入る。入れたあとも読み込んだ行が残る | 手で |
| 2 回並べ替えて、新しいほうから戻す・古いほうから戻す | 両方戻る・古いほうは「変更されています」で何も変わらない | smoke |
| 並べ替えでずれた兄弟を本文で編集中に保存する | ずれたあとの番号で保存される | 手で |
| 今までの経路: 移動の画面（a=52）・一括の移動・削除の「元に戻す」 | 変わらない | smoke の既存の項目 |
| PHPUnit | 番号の計算の表が全部通る | 7.4・8.5 |
| MySQL 5.7・PHP 7.4 | 並べ替えと「元に戻す」が通る | その版のコンテナで 1 回 |

### 段階 3 の完了条件

| 操作 | 期待する結果 | 確かめ方 |
| --- | --- | --- |
| 行を選んで F2 → 書き換えて Enter | 名前が変わり「名前を変更しました。」。編集日時と編集者が今の操作になり、公開日は変わらない | smoke（DB） |
| Esc・同じ名前・空 | 何も変わらない（要求も出ない） | smoke |
| 日本語の変換の確定の Enter | 確定しない。次の Enter で確定する | 手で（Chromium・Firefox の IME） |
| エイリアスの表示 | 入力欄は `.html` の無い値。変えると URL の知らせ。重なるエイリアスと、使えない文字だけの値は断る | smoke |
| メニュータイトルの表示（あり・空） | あり: メニュータイトルが変わる。空: Q5 のとおり | smoke（DB） |
| 日時の表示 | F2 は何もせず、右クリックの項目も無い | smoke |
| 子リソースの一覧（a=120）の行メニュー | 「名前の変更」が出ない。ほかの項目は今までどおり | smoke |
| 全角英数を含む題名 | 入力欄に全角のまま出る | 手で |
| 編集画面・ファイルブラウザー・ダイアログでの F2 | ツリーの名前の変更は始まらない。ファイルの名前の変更は今までどおり | 手で |
| ManagerManager を有効にし、`OnBeforeDocFormSave` で題名を変えるプラグインと `mm_ddAutoFolders` を入れる | 題名の変更が反映される。日付のフォルダーへの移動も通常の保存と同じ | 手で（ManagerManager の `make_changes()` が編集画面の外で動くかは未確認） |
| プラグインが保存を止める（`exit`） | 名前は変わらず、動かなかったことを知らせてツリーを取り直す | 手で |
| 今までの経路: 編集画面の保存（題名・エイリアス・拡張子・末尾の `/`） | 変わらない | 段階 3 の最初のコミットの前後で DB を比べる |

### 本人の確認（各段階、マージの前）

どの段階も使い勝手が変わるので、PR は下書きで出し、お試し環境（Windows のブラウザーから開けるよう `127.0.0.1`。サンプルのデータ入り）で確かめてもらう。答えをもらうまでマージしない。確かめてもらうことは、PR の本文に次の形で書く。

1. 段階 1: ①ページをフォルダーの上に落とす ②「元に戻す」を押す ③子のないページの上に落として知らせの文を読む ④閉じたフォルダーの上で待つ ⑤何かを編集しながら別のページを動かす ⑥行を普通にクリックして、誤ってつかんでしまわないか
2. 段階 2: ①行の間に落とす ②「上に落とす」と「間に落とす」を狙って分けられるか ③公開側のメニューの並びを見る ④タイトル順に変えて線が出ないことを見る
3. 段階 3: ①行を選んで F2、日本語で書き換えて Enter ②Esc ③右クリックの「名前の変更」 ④Firefox + Vimium で F2 が届くか

## Idempotence and Recovery

- どの段階も DB の形を変えない（マイグレーションなし）。コミットを戻せば、前の動きに戻る。並べ替えで変わった `menuindex` は、そのまま正しい値として残る
- 同じドラッグをもう一度送っても、2 回目は `from` か番号が合わず、断るか何も変えない
- 移動のあと、並べ替えの書き込みだけが失敗したときは、文書は新しい親の末尾にある。応答は `ok:false` と `reload` で知らせ、もう一度並べ替えればよい
- 兄弟を 2 回に分けてずらす途中で止まっても、遠いほうから書くので、兄弟どうしの順は崩れない
- 作業を中断したら、Progress と `git log` で、どのコミットまで済んだかを確かめて続ける。検証環境は名前を決めて使い捨てにする（`EVO_VALIDATE_NAME`）。smoke の文書は、最後に必ず消す
- 実装と検証が済んだら、「ExecPlan の実装と検証が完了した」ことを先に伝え、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」に進む

分かっている限界（docs に書く）: 2 人が同時に同じフォルダーを並べ替えると、あとの操作の計算が古い番号に基づくことがある。ほかの人が編集画面で開いている兄弟は、保存で番号が戻りうる。戻すまでの間に新しいページが作られると、戻したページと同じ番号になることがある。`OnMakeUrl` が作る URL の変化は知らせない。ツリーの文字は、ドラッグでは選べなくなる（コピーは編集画面から）。

## Artifacts and Notes

- Issue: #2334
- 親: #2333
- 関連: #2289（PR #2330、戻す処理）、#2306（右クリックのメニュー）、#2287（PR #2303）、#2328（エレメントのツリー。`tree-dnd.js` に乗せられる形にする）、#2335（アイコン）
- PR: 段階 1 は #2339、段階 2 は #2340、段階 3 は #2394
- ブランチ: `feat/2334-tree-drop-into`・`feat/2334-tree-reorder`（紐づけない）、`feat/2334-tree-rename`（`gh issue develop`）
- 作業ツリー: `.claude/worktrees/issue-2334`（段階 1）
- 画面番号: 146・147 はこの計画が使う。#2327（エレメントのゴミ箱）の計画も同じ番号を挙げているので、#2327 の側をずらす
- #2306 で、共通のメニューは外を押し下げた時点で閉じるようになった（`context-menu.js` の `mousedown` の取り込み）。ドラッグを始めるとメニューも閉じる

未確認のこと: 細いツリーの設定で、ドラッグのあいだ CSS の `:hover` が保たれて広がったままか（`shell.css:245`）。Firefox の標準のドラッグでの端の自動のスクロールと、自前のスクロールの重なり。少しだけ動いたクリックがドラッグになり、行が開かないことがどのくらいあるか。どれも段階 1 の手の確認で見る。

## Interfaces and Dependencies

- 外部のライブラリは足さない。jQuery は使わない。PHP 7.4 と MySQL 5.7 で動く書き方にする
- 足すもの（PHP）: `DocAPI::urlPaths(array $ids): array`、`DocAPI::placeBeside(int $id, int $refId, bool $after): array`、`DocAPI::rename(int $id, string $field, string $value): array`、`EvoSiblingOrder::plan(array $siblings, int $at, bool $desc, ?int $current): array`、`ResourceTree::renameField(array $row): ?string`、`ManagerAPI::isInAllowedDocs($id): bool`、操作 `document.rename`、`EvoUrlPathConflict::messagesForDocuments(array $ids): string`
- 変えるもの（PHP）: `EvoDocumentUndo::rememberMove()`（兄弟の番号を渡せる。渡さなければ今と同じ）、`DocumentMenu::items(string $place)`（呼ぶのは `tree.php` と `resources_list.static.php` の 2 か所。`DocumentMenu::` の grep で確かめた）、`getNodes()`（件数の引数）、`a=145`（`format=json`）
- 足すもの（JS）: `EvoTreeDnd.bind(rules)`、`EvoShell.isPaneDirty()`・`reloadPane()`、`EvoNotice` の `action.onPress`。`tree.js` の `refreshTreeInPlace()`・`placeTreeNode()` は本体の中だけで使い、`window.tree` には載せない
- 変えないもの: `showPopup()`・`menuHandler()`・`itemToChange`・`selectedObjectName`・`id="node…"`・`id="c…"`・`id="s…"`・`p` 属性、`window.tree` の今の名前、`OnManagerTreeInit`・`OnManagerTreePrerender`・`OnManagerTreeRender`・`OnManagerNodePrerender`・`OnManagerNodeRender` の渡し方
- 発火するイベント: ドラッグは無し（今の移動と同じ）。名前の変更は `OnStripAlias`（エイリアスのとき）・`OnBeforeDocFormSave`・`OnDocFormSave`
