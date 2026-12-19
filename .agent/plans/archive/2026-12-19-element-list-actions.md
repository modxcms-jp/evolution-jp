# ExecPlan: エレメントの一覧の操作を、リソースの一覧と同じにする（複数選択・まとめての操作・行のメニュー）

## Purpose / Big Picture

テンプレート・テンプレート変数（TV）・チャンク・スニペット・プラグインの一覧（a=138〜142）で、リソースの一覧（a=120）と同じように、行のチェックボックスで複数を選び、下に出る帯からまとめて削除・カテゴリーの変更・有効と無効（プラグイン）・公開と非公開（チャンク）の切り替えができるようにする。1 件だけの操作は行のメニュー（アイコンのクリックか右クリック）で行い、右端の「削除」の列は無くす。操作のあとは、検索語・カテゴリー・並べ替え・ページを保ったまま一覧に戻る。

用語: 「帯」は選んだ件数とボタンが並ぶ下端の欄（`.data-table-selection-dock`）、「一覧の状態」は URL の `q`・`category`・`page`・`orderby`・`orderdir`、「1 件ずつの経路」は編集画面などから呼ぶ今の削除・複製の処理を指す。

## Progress

- [x] (2026-12-19) 計画の作成（今の処理・入口・イベントの調査と設計）
- [x] (2026-12-19) 本人の判断を反映（Decision Log の「本人の判断」）
- [x] (2026-12-19) M0: 検証環境・利用者・データの用意と、main の動きの記録
- [x] (2026-12-19) M1: 共通の部品（行のメニューの開閉とキーボード・選択の設定・手で切り替えたときの日付）→ PR 1
- [x] (2026-12-19) M2: まとめての操作（a=144・確認の画面・帯）→ PR 2
- [x] (2026-12-19) M3: 行のメニュー・「削除」の列の廃止・docs・通しの検証 → PR 3（Issue に紐づけたブランチ）。お試し環境は渡したが、本人はマージを先に決めた

## Surprises & Discoveries

- 状態だけ・カテゴリーだけを変える画面用の処理は無い。編集画面の保存（a=20・24・79・103・302）は全項目の POST が前提なので、一括に使うと名前や本文が空になる。
- 前例が 1 つある。設定の確認の TemplateSwitcher の警告からの「無効にする」（a=118、`manager/includes/mutate_settings.ajax.php` の `disableplugin`）は、`site_plugins.disabled` だけを更新し、保存のイベントを発火しない。権限は `save_plugin`。同じファイルの `deleteplugin` は `manager()->deleteElement('plugin', $id)` を呼ぶ。**`deleteElement()` の呼び出しは、削除の processor とここの 2 か所**（`grep -rn "deleteElement(" manager assets`）。
- カテゴリーの削除（a=501、`ManagerAPI::deleteCategory()`）は 6 種類の表の `category` を 0 にする。保存のイベントは発火しない。予約によるチャンクの公開（`DocumentParser::updatePublishStatus()`）も、チャンクについてはイベントを発火しない。
- 1 件分の削除は、すでに `ManagerAPI::deleteElement($type, $id)` にまとまっている（イベント → 本体 → 関連の表 → イベント。`exit` もリダイレクトもしない）。共有できていないのは「消してよいか」の判定（使用中・既定のテンプレート、値のある TV、編集中）で、processor の中の `echo`・`exit` と一体になっている。
- プラグインの保存は、有効なものどうしで同じ名前を禁じる（`save_plugin.processor.php` の `elementNameExists('plugin', …, ['disabled' => '0'])`）。アップグレードは前の行を無効にして同じ名前の新しい行を足すので（`element_installer.class.inc.php`）、無効の同名プラグインは実際に残る。「有効にする」は同じ判定を通さないと、同じプラグインが二重に動く。
- チャンクは `published` のほかに `pub_date`・`unpub_date`（予約）を持つ。`published` だけを書き換えると、次の予約の反映で元に戻ることがある。リソースの手での公開・非公開（`DocAPI::publish()`・`unpublish()`）は、矛盾する日付を 0 にしてこれを防いでいる。
- リソースの一括処理（a=121、`batch_content.processor.php`）は、**先に全件を確かめ、1 件でも操作できなければ何も変えず**、ID と理由を並べて一覧へ戻す。選択は消える。確かめのあとにプラグインが止めたときだけ、途中まで済んだ件数を示して止まる。リソースの削除はゴミ箱行きで戻せるが、エレメントの削除は戻せない。
- 編集中の確かめは削除（`delete_element.processor.php`）と編集画面（`openElementForm()`）にあり、保存と複製には無い。
- 画面の番号 144 は使われていない（`grep -rnw 144 manager` は `install/` の MySQL のエラー番号だけ）。
- `document-actions.js` は `button[data-batch-op]` と `document` のクリックを全画面で受ける。エレメントの帯のボタンに同じ属性を付けると、リソースの操作の表を引いて動かなくなる。
- リソースの一覧の行のメニューは、行のアイコン（`img[data-row-menu]`）のクリックか、アイコンとタイトルの右クリックで開く。タイトルの `span` はリンクの中にあり、キーボードのメニューキーではリンクが `contextmenu` の target になるので `closest('[data-row-menu]')` に当たらず、開かない。メニューの項目も `div` の `onclick` で、フォーカスできない。つまり**今はキーボードだけでは使えない**。モジュール管理（a=106）・ユーザー管理（a=75・99）も、項目は同じ `ContextMenu` の `div`。
- モジュール管理（a=106）・ユーザー管理（a=75・99）は、メニューの開閉・位置を各画面のインラインの JS に持ち、リソースの一覧は `document-actions.js` に持つ。位置の決め方も違う（リソースは `pageY - 150`、モジュールは `pageY`）。
- `refresh=reload` と知らせは、すでに両立している。`ManagerAPI::renderNotices()` は、シェルの断片で `refresh=reload` のときと移動の応答のときは知らせを読まずに残し、読み直した画面で出す。トーストもダイアログも同じキューを通る。
- 要素の複製（96・97・98・105・304・111）はキャッシュを消さず、知らせも積まない。複製のあとは新しいエレメントの編集画面へ移る。
- 一括の処理 a=121 の管理操作ログは、ID の無い 1 行（`itemid` が `x`）だけになる。1 件ずつの削除は ID が残る。
- `assets/docs/core-issues.md` の「テンプレートの削除の断りが、画面の枠の無い英語の文で出る」は、一覧からの操作については、この計画の確認の画面で解消する。編集画面からの削除には残る。
- (M0) main では、存在しない ID の削除も 302 で成功扱いになり、削除の前後のイベントが動く。まとめての削除では、先に行の有無を確かめる（「見つかりません」の扱い）。
- (M1) メニューキー・Shift+F10 の `contextmenu` は、Chromium では `button` が -1、Firefox では 0 で届く。座標では見分けられない（Chromium は要素の中央）。行は `document.activeElement` でなく `e.target` から探す。
- (M1) Playwright の Firefox は、メニューキーで `contextmenu` を出さない。実機の Firefox のメニューキーは未確認（合成したイベントで、コードの判定までを確かめた）。アイコンに Tab で移って Enter で開く経路は、Chromium と Firefox の両方で確かめた。
- (M1) 検証の記録を並走で流すと、Doc Manager の公開と予約の反映が競り合って結果が揺れる。DB を変える記録は単独で流す。
- (M2) 一覧が 0 件のとき、帯は出ないのに操作の欄だけが表の下に残った（`DataTable` は ID が空だと帯を作らず、`data-table.js` が欄を帯へ移せない）。行が無いときは操作の定義を空にする。
- (M2) `documentAccessCondition()` は文書グループだけで絞り、許可する範囲（`allowed_parents`）を見ない。文書を並べる所は `documentScopeCondition()` を使う。1 件ずつの TV・テンプレートの削除とテンプレートの編集画面にも、以前から同じ不足があった。
- (M2) 一括の削除の途中で SQL が失敗すると、`messageQuit()` が 500 の画面を出して `exit` する（`error_reporting` の値によらない）。プラグインの例外は `evalPlugin()` が受けるので、`try/finally` では済んだ分の後始末ができない。
- (M2) プラグインの同名の判定は、PHP で名前を正規化すると DB の照合と食い違う。比較は SQL の自己結合で DB に任せる（保存の `elementNameExists()` と同じ結果）。
- (M3) 行のメニューにカテゴリーの変更は入れない（移し先を選ぶ欄が要り、帯にある）。メニューの削除・状態の切り替えは、a=144 に 1 件の `batch[]` を送り、まとめての操作と同じ確かめを通る。
- (M3) 複製の確認の文は、ほかの項目にそろえて名前を入れる（`element_list_confirm_duplicate`）。編集画面の `confirm_duplicate_record` は今のまま。
- (M3) EvoDialog は閉じたあと、開く前のフォーカスへ戻す。マウスで開いたメニューから確認をキャンセルすると、フォーカスは body になる（リソースの一覧と同じ）。

## Decision Log

### 本人の判断（2026-12-19）

1. **消せないものが混ざったとき**は、いったん止めて、消せないものと理由を 1 画面に出し、「残りの N 件を削除」か「キャンセル」を選ぶ。押すまで何も変えない。値のある TV も同じ画面で確かめ、状態とカテゴリーの変更にも同じ画面を使う。採らなかった案: 何も消さずに一覧へ戻す（リソースの一覧の動き）、消せるものだけすぐに消す。
2. **一覧での切り替え・カテゴリーの変更では、保存のイベント（`OnBefore…FormSave`・`On…FormSave`）を動かさない**。編集画面の入力が送られている前提のプラグインが、空の値で動くおそれがあるため。短所: 保存のたびに控えを取るプラグインは、一覧での切り替えを記録しない（`assets/docs/events-and-plugins.md` に書く）。削除は今と同じイベントが 1 件ごとに動く。
3. **行のメニューからの複製のあと**は、一覧に残り「複製しました。」と知らせる。編集画面からの複製は今のまま。
4. **メニューを開く場所**は、名前の左の小さなアイコン。クリックか、アイコンと名前の右クリックで開く（リソースの一覧と同じ）。アイコンに「操作メニュー」の吹き出しを付ける。

本人に伝えて、こちらで決めたもの: カテゴリーは帯の中の選択欄と「カテゴリーを変更」で変える。一覧からの操作を受ける番号 144 を足す（今の番号と動きは変えない）。マイルストーンは、#2090・#2091 と同じく付けない。

### 内部の判断（2026-12-19 / Claude（planner））

- **操作の入口**は a=144 の 1 つ。帯も行のメニュー（削除・状態の切り替え）も、ID の配列 `batch[]` を POST で送る。行のメニューは 1 件の配列を送る。理由: 確かめ・知らせ・戻り先が 1 つになり、一覧から消したときだけ英語の文の画面に着くこともなくなる。代替案の「行のメニューは今の a=21 などへ送る」は、同じ一覧で断り方が 2 通りになるので採らない。編集と複製は今の番号を使う。
- **URL と値**: `index.php?a=144&type=<種類>&op=<操作>&<一覧の状態>` に、本文で `batch[]`・`to_category`（カテゴリーの変更だけ）・`force`（確認の画面から）。`type` と `op` は `get_choicevar()` で、`op` はその種類の操作の表の値だけを受ける。移す先を `to_category` にするのは、一覧の絞り込みの `category`（クエリ）と分けるため。
- **種類ごとの違いは `EvoElementTypes` の定義**に置く。`inactive` に次を足す。操作の一覧は `EvoElementTypes::operations($type)` が定義から組み立てる（共通の `delete`・`category` と、`inactive.operations`）。

    | 種類 | `operations` | そのほか |
    | --- | --- | --- |
    | プラグイン | `enable`（`disabled`=0）・`disable`（1） | `EvoElementOperation::CHECKS` の `plugin`/`enable`（有効にするとき、有効なものどうしの同名を断る） |
    | チャンク | `publish`（`published`=1）・`unpublish`（0） | `scheduled` が真（予約の日付も直す） |
    | ほか 3 種類 | なし | — |

    各操作は、言語キー（ボタン・確認・済んだ知らせ）、アイコンの `style()` のキー、管理画面の読み直しが要るか（`refresh`）を持つ。画面と JS は、この表から作った値だけを見る。
- **権限**: 削除は `permissions.delete`、状態とカテゴリーの変更は保存と同じ `manager()->can("element.<種類>.save")`。チャンクの公開に別の権限は無い（今の保存と同じ）。
- **新しいクラス `EvoElementOperation`**（`manager/includes/element_operation.class.inc.php`）に、確かめと実行を置く。`exit`・リダイレクト・出力をしない。問い合わせは件数によらず定数回にするため、確かめは ID の配列を受けて `id => 理由` を返す。種類に固有の確かめは、種類 => メソッドの小さな表で引き、1 つの関数に分岐を並べない。
- **1 件ずつの処理との共有**: `delete_template.processor.php`・`delete_tmplvars.processor.php`・`delete_element.processor.php` は、判定だけを `EvoElementOperation` の同じメソッドに替える。確かめの順・出す文・確認の画面・イベントの順・戻り先は変えない。実行は、どちらも今の `ManagerAPI::deleteElement()`。
- **まとめての実行**: 1 件ずつ `deleteElement()` を呼び（イベントは「前 → 削除 → 後」を 1 件ごと）、`clearCache()` は最後に 1 回。途中で失敗したら（戻り値が false）そこで止め、済んだ件数をダイアログで知らせ、1 件でも変えていればキャッシュを消す。トランザクションは張らない（プラグインのイベントを挟み、MyISAM の表もあるため。1 件ずつの削除と同じ）。
- **キャッシュ**: 削除と状態の変更は、保存と同じく `clearCache()`。カテゴリーの変更は消さない。`cache_sync.class.php` はカテゴリーを読まず、公開側の出力が変わらない。カテゴリー名の変更・削除も消していない。
- **編集中の確かめ**は、状態とカテゴリーの変更にも付ける。編集中の人があとで保存すると、フォームの古い値で黙って元に戻るため。
- **チャンクの予約の日付**: 「公開すると未来の公開日と過ぎた公開終了日を外す」「非公開にすると過ぎた公開日を外す」を `EvoPublishSchedule::manualDates()` に出し、`DocAPI::publish()`・`unpublish()` と `EvoElementOperation` が使う。未来の公開日があるチャンクを非公開にしても予約は残る（リソースと同じ）。
- **全件の ID**: `EvoElementList::count()` を `ids(string $type, array $filters): int[]` に替え、件数は `count($ids)` で得る。問い合わせは今と同じ 2 回（ID の全件と、1 ページ分）で、リソースの一覧と同じ方式。`count()` の呼び出しは一覧の画面だけ（`grep -rn "EvoElementList::count" manager tests assets`。資料は `method-index.md` に 1 行あり、一緒に直す）。並びは要らないので `ORDER BY` を付けない。上限はリソースの一覧と同じ `max_input_vars` − 50 で、超えたら「この一覧のすべてを選択」のリンクを出さない。余裕の 50 に、`to_category`・トークン・`force` が入る。
- **選択の設定の共通化**: リソースの一覧に直書きされている `selection` の文言・上限、ID の受け取り（1 つでも読めなければ全体を止める）を `EvoListSelection`（`manager/includes/controls/list_selection.class.php`）に移し、両方の一覧と両方の processor が使う。`post_idsvar()` は読めない値を黙って捨てるので使わない。
- **行のメニューの共通化**: 開く・閉じる・位置・キーボード・状態での出し分けを `context-menu.js`（`EvoContextMenu`）に置く。リソースの一覧は `document-actions.js` のその部分をこれに替え、文書の確認・警告・番号の表は `document-actions.js` に残す。エレメントの確認と送信は、新しい `element-list.js` が、PHP の渡す表を引く。モジュール管理（対象外）・ユーザー管理は変えない。
- **気づけるようにする手当て**: リソースの一覧と同じ開き方のままにし、アイコンをボタン（`<button type="button">`）にして、`title` と `aria-label` に「操作メニュー」を付ける。リソースの一覧のアイコンも同じ形にする。画面に説明文は足さない。
- **確認の画面**は a=144 がその場で返す（TV の今の確認の画面と同じ作り。`header.inc.php`・`footer.inc.php` を自分で読む）。続けるボタンは、残りの ID と `force=1` を同じ URL へ POST する。`force` が飛ばすのは TV の値の確認だけで、消せないものの判定は毎回やり直す。操作できるものが 1 件も無いときは画面を出さず、理由を `noticeDialog()` で出して一覧へ戻す。
- **TV の値**: 確認の画面に、TV ごとの「値のあるリソースの数」と、開けるリソースへのリンクを先頭の 10 件、残りは「ほか N 件」で出す。数は権限で絞らず、リンクは `documentScopeCondition()`（文書グループと許可する範囲）で絞る。1 件ずつの経路の画面（全件を並べる）は変えない。
- **知らせ**: 成功は `notice()`（「3 件のチャンクを削除しました。」）、断りと失敗は `noticeDialog()`。プラグインの削除・有効・無効は、戻り先に `refresh=reload` を付ける（`returnUrl()`）。プラグインのカテゴリーの変更には付けない（`<head>` の出力が変わらない）。
- **複製**: 一覧のメニューは `index.php?a=<今の複製の番号>&id=<id>&return=list&<一覧の状態>` を送る。`duplicate_element.processor.php` は `get_choicevar('return', ['list'], '')` が `list` のときだけ「複製しました。」を積んで `returnUrl()` へ移る。印が無ければ今のまま。一覧の状態の有無では見分けられない（絞り込みなしの 1 ページ目では何も付かない）ので、印を付ける。
- **管理操作ログ**: 1 件ごとに 1 行書く。削除は今の削除の番号（21・25・80・104・303）と ID と名前、ほかは 144 と ID と名前で、文に操作の名前を入れる。書いたあと `exit` し、`index.php` の末尾の ID の無い 1 行は書かない。一覧からの 1 件の削除で ID が残らなくなるのを防ぐため。
- 行のメニューの項目は「編集・複製｜状態の切り替え｜削除」。押せない操作は、権限によるものはメニューに入れず、今の状態に合わないもの（有効なプラグインの「有効にする」）は開くときに隠す。
- (2026-12-19 / Claude) 1 件ずつの経路のうち、TV の削除（a=303）の値のある文書の一覧と、テンプレートの削除（a=21）・テンプレートの編集画面の使用中の文書の一覧は、`documentAccessCondition()` から `documentScopeCondition()` に替えた。許可する範囲（`allowed_parents`）の外の文書のタイトルが出ていたため（`assets/docs/permissions.md` の文書を並べる画面の決まり）。件数は全件のまま。「1 件ずつの経路は変えない」の例外で、範囲を絞らない利用者の見え方は変わらない。
- (2026-12-19 / Claude) 一括の削除の途中で止まったとき（SQL の失敗・プラグインの exit）は、`register_shutdown_function()` で済んだ分の `clearCache()` を呼ぶ。止まったときの画面は 1 件ずつの削除と同じ 500 のままで、知らせは出ない。

## Outcomes & Retrospective

2026-12-19 に 3 本の PR（#2322・#2323・#2324）で main に入った。エレメントの一覧（テンプレート・TV・チャンク・スニペット・プラグイン）の操作が、リソースの一覧と同じになった。行を選んでまとめて削除・カテゴリーの変更ができ、プラグインは有効・無効、チャンクは公開・非公開も切り替えられる。名前の左のアイコンか右クリックで行のメニューが開き、右端の「削除」の列は無くなった。操作できないものが混ざると、何も変えずに理由を並べた確認の画面を出す。

- 残り:
  - 一括の削除の途中で SQL が失敗したときは、1 件ずつの削除と同じエラーの画面のまま（済んだ分のキャッシュは消す）。
  - Firefox のメニューキーは、自動操作で再現できず、合成したイベントで確かめた。
  - 登録日時・更新日時の列（#2091）。
- 振り返り:
  - 文書を並べる所の絞り込みが、文書グループだけを見る `documentAccessCondition()` と、許可する範囲も見る `documentScopeCondition()` に分かれていた。新しい画面で前者を使い、自己レビューで見つかった。同じ不足は、1 件ずつの TV・テンプレートの削除とテンプレートの編集画面にも以前からあり、あわせて直した。
  - 0 件の一覧（検索の結果が無い、最後の 1 件を消した）で、操作のボタンだけが表の下に残った。検証の表に「行が無い状態」が無く、自己レビューで見つかった。
  - 本人が選んだボタンの文言（「残りの N 件を削除」）と違う文で実装され、M2 の確かめで直した。本人の判断の文言は、worker への依頼にそのまま写す。

## Context and Orientation

### 5 種類の今の処理

| 種類 | 一覧 | 編集 | 保存 | 複製 | 削除 | 削除の権限 | 保存の権限 | 複製の権限 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| テンプレート | 138 | 16 | 20 | 96 | 21 | `delete_template` | `save_template` | `new_template` |
| TV | 139 | 301 | 302 | 304 | 303 | `delete_template` | `save_template` | `edit_template` |
| チャンク | 140 | 78 | 79 | 97 | 80 | `delete_chunk` | `save_chunk` | `new_chunk` |
| スニペット | 141 | 22 | 24 | 98 | 25 | `delete_snippet` | `save_snippet` | `new_snippet` |
| プラグイン | 142 | 102 | 103 | 105 | 104 | `delete_plugin` | `save_plugin` | `new_plugin` |

| 種類 | 保存のイベント | 削除のイベント | 状態の列 | 変更のあとの読み直し |
| --- | --- | --- | --- | --- |
| テンプレート | `OnBeforeTempFormSave`・`OnTempFormSave` | `OnBeforeTempFormDelete`・`OnTempFormDelete` | なし | なし |
| TV | `OnBeforeTVFormSave`・`OnTVFormSave` | `OnBeforeTVFormDelete`・`OnTVFormDelete` | なし | なし |
| チャンク | `OnBeforeChunkFormSave`・`OnChunkFormSave` | `OnBeforeChunkFormDelete`・`OnChunkFormDelete` | `published`（`pub_date`・`unpub_date` も） | なし |
| スニペット | `OnBeforeSnipFormSave`・`OnSnipFormSave` | `OnBeforeSnipFormDelete`・`OnSnipFormDelete` | なし | なし |
| プラグイン | `OnBeforePluginFormSave`・`OnPluginFormSave` | `OnBeforePluginFormDelete`・`OnPluginFormDelete` | `disabled` | `refresh=reload` |

保存と削除は `evo()->clearCache()` を呼び、複製は呼ばない。編集中の確かめは削除と編集画面にだけある。状態だけ・カテゴリーだけを変える処理は無い。

### 変える処理を通る入口（`manager/index.php` の `case` と、include・呼び出しの grep）

| 変えるもの | 通る入口 |
| --- | --- |
| `processors/element/delete_element.processor.php` | a=25・80・104・**110（モジュール）**。a=21 は `delete_template.processor.php`、a=303 は `delete_tmplvars.processor.php` から include |
| `ManagerAPI::deleteElement()`（中身は変えない） | 上の 6 つと、a=118 の `deleteplugin`（`mutate_settings.ajax.php`）、新しい a=144 |
| `processors/element/duplicate_element.processor.php` | a=96・97・98・105・304・**111（モジュール）** |
| `DocAPI::publish()`・`unpublish()` | a=61・62・121、Doc Manager の一括変更（`assets/modules/docmanager/classes/dm_backend.class.php`。a=112 のモジュールの実行） |
| `ContextMenu`（`controls/contextmenu.php`）・`context-menu.js` | a=120・106・75・99。a=75・99・106 は自前の JS で開閉する |
| `EvoDocumentActions.applyMenuState()` | a=120 と、リソースツリー（`frames/tree.php` の `showPopup()`。全画面） |
| `DataTable` の `selection`・`data-table.js` | a=120、新しく a=138〜142。`data-table.js` は選択の無い表（a=75 など）でも読まれることがある |
| `batch_content.processor.php`（ID の受け取り） | a=121 |
| `EvoCsrf.post()`（引数を足す） | 全画面の POST のリンク（`data-evo-post`）とツリー・一覧の操作 |

### ほかの関連するファイル

`manager/includes/element_types.class.inc.php`（種類の定義）、`element_list.class.inc.php`（一覧の状態・取得・列・戻り先）、`form_flow.class.inc.php`（画面の番号）、`csrf_token.php`（`csrfProtectedActions()`。POST だけを受ける番号の一覧）、`actionlist.inc.php`（管理操作ログの文言）、`publish_schedule.class.inc.php`、`.github/validation/smoke.js`（スモークテスト。「2-2c」が一覧の削除のリンク、「2-2d」がモジュールの削除）。

決まり: DB へ渡す値は直前に `(int)` か `db()->escape()`、出力は直前に `hsc()`・`js_literal()`・`js_value()`、確認は `EvoDialog`、文言は日本語と英語の両方、PHP 7.4 で動く書き方（`match`・名前付き引数・`str_contains()`・nullsafe を使わない）。

## Plan of Work

### 共通の部品（M1）

`EvoContextMenu` に次を足す。

- `bindRows({root, menuId, rtl, hide, onOpen})`: 表の中の `button[data-row-menu]` のクリックと、`[data-row-menu]` の `contextmenu` を受ける。`onOpen(id, row)` は行の状態を返し、`hide`（項目のキー => 隠す条件）で項目を出し分けてから開く。表は画面の差し替えで消えるので表に付け、二重に付けない印は今の `data-row-menu-bound`。
- `applyState(menu, hide, state)`: 今の `EvoDocumentActions.applyMenuState()` の中身。`applyMenuState()` は名前を残し、自分の設定で呼ぶだけにする（`tree.php` が使う）。
- `open()` は押した位置に出し、下と横にはみ出すぶんだけ画面の中へ戻す（`pageY - 150` は無くす）。メニューキー・Enter で開いたときは、押した要素の下に出す。
- キーボード: 開いたら最初の項目へフォーカス。↑↓・Home・End で移り、Enter・Space で実行、Esc と Tab で閉じて開いた要素へ戻る。外のクリックで閉じる。`ContextMenu::addItem()` の項目に `role="menuitem"` と `tabindex="-1"`、入れ物に `role="menu"` を付け、`context-menu.css` の乗せた見た目を `:focus-visible` にも当てる。

`context-menu.js` は `header.inc.php` で `document-actions.js` より前に読む（ツリーが全画面で `applyState()` を使うため）。`ContextMenu::render()` の自分での読み込みは、ヘッダーを通らない画面のために残す（2 回読んでも何もしない作り）。

`EvoListSelection`（DB に触れない静的クラス）: `options(string $name, array $ids): array`（`DataTable` の `selection` に渡す配列。文言 5 つと上限）、`column(string $name): array`（見出しの「すべて選択」を含むチェックボックスの列）、`postedIds(string $name): array`（重複を除いた正の整数。空・配列でない・1 つでも読めなければ空の配列）。`resources_list.static.php` と `batch_content.processor.php` を、動きを変えずに載せ替える。フォームの Enter で送らない守りは、リソースの一覧のインラインの `onkeydown` から `data-table.js` の委譲へ移す（`[data-selection-actions]` のあるフォームだけ）。

### まとめての操作（M2）

`EvoElementOperation`:

    available(string $type): array                 今の利用者ができる操作（名前 => 定義）
    problems(string $type, string $op, array $ids): array     id => 理由の文。空なら全部できる
    tmplvarUsage(array $ids): array                 TV の id => 値のあるリソースの数
    templatesInUse(array $ids): array               テンプレートの id => 使っているリソースの数（deleted=0）
    isDefaultTemplate(int $id): bool
    run(string $type, string $op, array $ids, int $category = 0): int        済んだ件数

`problems()` の理由は、行が無い（ほかの人が先に消した）、編集中（今の `lock_msg`）、テンプレートの使用中・既定、プラグインの同名（すでに有効なものと、選んだ中で先にあるもの。すでに有効なプラグインは見ない）。編集中は `ManagerAPI::editLockedBy()` の隣に `editLocks(int $action, array $ids): array`（id => 利用者名。自分の行は除く）を足し、1 回で引く。理由の中の名前は、出す側で `hsc()` する。

処理 `manager/processors/element/element_operation.processor.php`（a=144）の順: 種類と操作を読む（不正ならエラー 2）→ 権限（エラー 3）→ ID（エラー 2）→ カテゴリーの変更なら `to_category` を `post_uintvar()` で読み、0 か実在するカテゴリーだけ（無ければ `category_not_found`）→ `problems()` と、`force` の無い TV の削除なら `tmplvarUsage()` → どれかあれば確認の画面 → `run()` → 知らせ → `returnUrl()`。

確認の画面:

    テンプレートの削除
    [残りの 3 件を削除] [キャンセル]
    次のテンプレートは削除できません。
      ID 4  ブログ記事   12 件のリソースで使われています。
      ID 7  会社案内     tanaka さんが編集中です。

TV では、続けて「次のテンプレート変数には値があります。削除すると、値も消えます。」の表が付く。キャンセルは、一覧の状態のまま一覧へ戻るリンク。

一覧の画面: 検索の GET のフォームの下に、表を包む POST のフォームを置く（入れ子にしない）。行の先頭にチェックボックス（操作が 1 つでもできる人にだけ）。フォームの中に `data-selection-actions="batch[]"` の欄を置き、`<button type="submit" formaction="…&op=…" data-element-op="…">` を並べる。順は「カテゴリーの選択欄とカテゴリーを変更・有効にする・無効にする（または公開する・非公開にする）・削除（`is-danger`、右端）」。カテゴリーの選択欄の先頭は「カテゴリーを選択」（値は空）で、選ぶまで「カテゴリーを変更」を押せない。

`manager/media/script/element-list.js`（`window.EvoElementList`）: `init(config)` で画面ごとの設定（送り先の URL・操作ごとの確認の文・メニューの id）を受け、帯のボタンと行のメニューの確認と送信を行う。リスナーは 1 回だけ登録する。`EvoCsrf.post(url, opts)` に `opts.fields`（名前と値の組の配列。hidden として足す）を足し、行のメニューは `batch[]` を 1 つ送る。

### 行のメニュー（M3）

`EvoElementList::menuItems($type)` が、今の利用者に出す項目を `DocumentMenu::items()` と同じ形（`key`・`text`・`icon`・`separator`）で返す。`ContextMenu::addItems(array $items, string $handler)` を足し、リソースの一覧とエレメントの一覧が同じ繰り返しを使う。名前の列は、種類のアイコンのボタンと、`data-row-menu` を付けた名前のリンク。アイコンは新しい画像を足さず、ダッシュボードの画像（`entrances()` が決めているもの）を 16px で出す。決め方は `EvoElementList::icon($type)` に出して共有する。行（`tr`）は `rowAttributes` で `data-title`・`data-inactive` を持つ。有効・無効・公開・非公開のアイコンは、リソースの公開・非公開の画像を使う。

`columns()` から `$canDelete` と「削除」の列を消し、`list.confirm_delete`（1 件の確認の文）はメニューが使う。`delete_tmplvars.processor.php` の `force=1` の URL に足していた `returnParams()` は、一覧から届かなくなるので外す。`returnUrl()` は a=144 と共有なので残す。

### 文言（日本語。英語も同じ数だけ足す）

| キー | 文 |
| --- | --- |
| `row_menu` | 操作メニュー |
| `element_op_enable`・`element_op_disable` | 有効にする・無効にする（チャンクは `element_op_publish`・`element_op_unpublish`。公開する・非公開にする） |
| `element_op_category`・`element_op_category_choose` | カテゴリーを変更・カテゴリーを選択 |
| `element_op_confirm_delete`・`_tmplvar` | 選んだ %1$d 件の%2$sを削除しますか？・選んだ %1$d 件のテンプレート変数と、保存されている値をすべて削除しますか？ |
| `element_op_confirm_enable`・`_disable`・`_publish`・`_unpublish`・`_category` | 選んだ %1$d 件の%2$sを有効にしますか？ など。カテゴリーは「…のカテゴリーを「%3$s」に変更しますか？」 |
| `notice_element_deleted`・`_enabled`・`_disabled`・`_published`・`_unpublished`・`_category` | %1$d 件の%2$sを削除しました。 など |
| `element_op_problem_*` | %d 件のリソースで使われています。／グローバル設定の既定のテンプレートです。／同じ名前の有効なプラグインがあります。／見つかりません。すでに削除されている可能性があります。 |
| `element_op_page_*`・`element_op_stopped` | 確認の画面の見出し・説明・ボタン／%1$d 件のうち %2$d 件で止まりました。 |

1 件の状態の切り替えの確認は、名前を入れて「「header」を非公開にしますか？」。

### PR の分け方

1 本にまとめず 3 本にする。共通の部品はリソースの一覧とツリーに影響するので、エレメントの変更と分けて確かめる。

- PR 1（M1）: 共通の部品。ブランチ `feat/2319-list-parts`（Issue に紐づけない）。リソースの一覧はキーボードで使えるようになる以外、見た目も操作も変わらない。
- PR 2（M2）: まとめての操作。ブランチ `feat/2319-element-batch`（紐づけない）。「削除」の列は残し、行き先は今のまま。これだけでも使える。
- PR 3（M3）: 行のメニューと「削除」の列の廃止・docs。Issue に紐づけた `feat/2319-element-list-actions` から出す（紐づいたブランチの PR はマージで Issue を閉じるので、最後の 1 本だけにする）。

本文は `.github/codex-pr-rules.md` に従い、PR 1・2 は `Refs #2319`、PR 3 は `Closes #2319`。

配布 zip の増え方の見込みは、3 本の合計で 10 KB 前後（新しい PHP 3 ファイル・JS 1 ファイル・言語の文で、圧縮前 30 KB ほど）。今の 1.749 MiB に対し約 1.76 MiB で、基準の 1.9 MiB に収まる。画像は足さない。

## Concrete Steps

`<work>` はリポジトリの外の作業用ディレクトリ。検証環境の名前は `evo-validate-2319`。起動・Playwright・後片付けは `.claude/skills/adaptive-validation-runner/SKILL.md` と `references/environment.md` に従い、並走するときはアドレスとポートも変える。

### M0: 検証環境と main の記録

1. 実行: `environment.md` の「起動からスモークテストまで」（`setup-site.js --sample --editor`）。期待: `.github/validation/smoke.js` が全部通る。
2. 利用者を作る（前の計画 `2026-12-19-element-list-table.md` の M0 の 2 と同じ手順）。`u_tpl`（テンプレートの `edit`・`new`・`save`・`delete`）、`u_chunk_ro`（`edit_chunk` だけ）、`u_snip_nodel`（スニペットの `edit`・`new`・`save`）、`u_chunk_delonly`（`edit_chunk`・`delete_chunk`）、`u_plugin`（プラグインの 4 つ）、`u_other`（5 種類すべて。編集中の相手役）。期待: 全員ログインできる。
3. データを SQL で入れ、`<work>/fixture.sql` に残す。カテゴリー 2 つ（A・B）。チャンク 45 件（うち非公開 3 件、未来の公開日つきの非公開 1 件、過ぎた公開終了日つきの非公開 1 件、名前が `<b>&"'` のもの 1 件）。テンプレートは未使用 3 件・使用中 1 件・既定 1 件・ゴミ箱のリソースだけが使うもの 1 件。TV は値なし 2 件・値あり 2 件（1 件は 12 リソース、うち 2 つは `u_tpl` が開けない文書グループ）。プラグインは有効 2 件・無効 2 件・同じ名前の有効と無効の組・同じ名前の無効 2 件、`<head>` に印を出すもの 1 件（`OnManagerMainFrameHeaderHTMLBlock`）。スニペット 3 件。モジュール 2 件。
4. 保存と削除の 24 のイベント（モジュールを含む 6 種類）を受けて `evo()->logEvent()` に名前と id を書く検証用のプラグインを入れる。
5. main の動きを `<work>/main.json` に記録する: 「変える処理を通る入口」の表の全部（1 件ずつの削除・複製・モジュール・a=118 の 2 つ・a=61・62・121・Doc Manager・ツリーと a=120・106・75・99 のメニュー）の、応答の番号・`Location`・本文・イベントの順・DB の行・管理操作ログの行。期待: 記録が残る。`<work>/db-main.sql` に DB を書き出す。

### M1: 共通の部品（PR 1）

1. 編集: `manager/media/script/context-menu.js`・`manager/includes/controls/contextmenu.php`・`manager/media/style/common/context-menu.css`・`manager/actions/header.inc.php`。期待: a=106・75・99 のメニューが main と同じに動く。
2. 編集: `manager/media/script/document-actions.js`（`showMenu()`・`hideMenu()`・`initChildMenu()` の登録・`applyMenuState()` の中身を共通へ）、`manager/actions/document/resources_list.static.php`（アイコンを `button` に）。期待: 一覧とツリーの項目の出し分けが main と同じ。アイコンの大きさと位置が 7 つのテーマで変わらない。
3. 編集: `manager/includes/controls/list_selection.class.php`（新規）、`resources_list.static.php`・`batch_content.processor.php`・`manager/media/script/data-table.js`。期待: a=120・121 が main と同じ。
4. 編集: `manager/includes/publish_schedule.class.inc.php`（`manualDates(bool $publish, int $pubDate, int $unpubDate, int $now): array`。0 にする列だけを返す）、`manager/includes/extenders/ex_docapi.php`。期待: a=61・62・121・Doc Manager の DB の行が main と同じ。
5. 編集: `tests/Unit/`（`manualDates()` の境目、`postedIds()` の空・配列でない・`0`・`abc`・重複）、`assets/docs/data-table.md`・`manager-components.md`・`manager-shell.md`（部品の置き場所とキーボード）。
6. 実行: 触った PHP の `php -l` と PHPUnit を `php:7.4-cli` と標準のイメージで、`.github/scripts/` の lint。期待: 全部通る。

推奨コミット: `refactor(manager): 行のメニューの開閉と出し分けを共通の部品にする`／`feat(manager): 行のメニューをキーボードだけで使えるようにする`／`refactor(manager): 一覧の選択の設定と ID の受け取りを 1 か所にする`／`refactor(docapi): 手での公開・非公開で外す日付の決まりを 1 か所にする`

### M2: まとめての操作（PR 2）

1. 編集: `element_types.class.inc.php`（定義と `operations()`）、`element_operation.class.inc.php`（新規）、`ex_managerapi.php`（`editLocks()`）。
2. 編集: 削除の 3 つの processor の判定を共有のメソッドへ。期待: 1 件ずつの経路（モジュールを含む 6 つ）が `main.json` と同じ。
3. 編集: `manager/index.php`（`case 144`。画面のヘッダーの配列には入れない）、`csrf_token.php`（`144 => true`）、`actionlist.inc.php`（`'144' => 'Changing elements from the list'`）、`processors/element/element_operation.processor.php`（新規）。期待: GET は 405、トークン無しは 403。
4. 編集: `element_list.class.inc.php`（`ids()`・選択の列）、`element_list.static.php`（フォーム・帯）、`manager/media/script/element-list.js`（新規）・`csrf.js`（`opts.fields`）・`manager/media/style/common/selection-dock.css`（帯の中の選択欄）・言語ファイル 2 つ。
5. 編集: `tests/Unit/ElementTypesTest.php`（種類ごとの操作の一覧）、`.github/validation/smoke.js`（チャンク 2 件を SQL で作り、2 件を選んで非公開 → 削除。シェルの移動と全体の読み込みの両方。応答の 302・着いた一覧の表・エラーの文字列が無いことも見る）。期待: main のコードでは FAIL、この変更で PASS。
6. 実行: M1 の 6 と同じ。続けて Validation の「まとめての操作」から「権限」まで。

推奨コミット: `refactor(element): 消してよいかの判定を 1 件ずつの削除と共有できる形に出す`／`feat(element): エレメントの一覧で、まとめて削除・カテゴリーの変更・状態の切り替えをできるようにする`／`test(validation): スモークテストにエレメントの一括の操作を足す`

### M3: 行のメニューと docs（PR 3）

1. 編集: `element_list.class.inc.php`・`element_list.static.php`・`contextmenu.php`（`addItems()`）・`resources_list.static.php`・`element-list.js`・`duplicate_element.processor.php`（`return=list`）・`delete_tmplvars.processor.php`。期待: 「削除」の列が無く、メニューから同じことができる。
2. 編集: `smoke.js` の「2-2c」を、削除のリンクからメニューの「削除」に替える（POST は a=144 の 302）。期待: 全部通る。
3. 編集: docs。`data-table.md`（エレメントの一覧の選択と戻り先）、`permissions.md`（a=144 が求める権限と出し分け）、`events-and-plugins.md`（一覧からの変更で動くイベントと動かないイベント）、`manager-components.md`、`method-index.md`（`EvoElementOperation`・`editLocks()`）、`core-issues.md`（テンプレートの削除の断りの項目を、編集画面からの削除だけが残る形に直す）。実行: `/doc-audit` と `doc-ref-lint.php`。期待: `0 violations`。
4. 通しの検証（Validation の全部）。PHP 7.4 と MySQL 5.7 の環境でも `smoke.js` と「まとめての操作」のチャンクとプラグインを 1 回ずつ。
5. 実行: `.github/scripts/build-release-zip.sh`。期待: main との差を PR の本文に書ける。
6. お試し環境（`evo-try-2319`）で本人に見てもらう。渡す前に、ログインの応答の `Location` が正しいポートかを確かめる。

推奨コミット: `feat(element): エレメントの一覧に行のメニューを付け、削除の列を外す`／`docs: エレメントの一覧の操作と権限・イベントを資料に足す`

実装と検証が済んだら「ExecPlan の実装と検証が完了した」と告げ、本人の確認を待つ。

## Validation and Acceptance

特に書かないかぎり `admin`。画面の操作は、シェルの移動と全体の読み込みの 2 通りで開いた一覧で行う。どの行も、応答に `Fatal error`・`Uncaught`・`Warning` が無く、システムログに新しいエラーが無いこと。

### まとめての操作（5 種類）

| 操作 | 期待 |
| --- | --- |
| 2 行を選ぶ | 下の帯に「2 件を選択しています。」とボタン。プラグインだけに有効・無効、チャンクだけに公開・非公開 |
| 見出しのチェック → 「この一覧の 45 件すべてを選択」（チャンク） | 45 件が選ばれ、操作がほかのページのものにも効く。`q`・`category` で絞ると、絞った結果の全件だけ |
| `max_input_vars` を 60 にして 45 件の一覧を開く | 「すべてを選択」のリンクが出ない（上限 10）。ページの中の選択は使える |
| 削除 → 確認で OK | 行と関連の表の行が消える。イベントは「1 件目の前・後、2 件目の前・後」の順。「2 件の…を削除しました。」が出て、一覧の状態が残る |
| 確認でキャンセル | 何も起きず、選択が残る |
| カテゴリーを選ばない | 「カテゴリーを変更」を押せない |
| カテゴリーを B・「カテゴリーなし」に変更 | その件だけ変わる。絞り込みの `category` は元のまま残る。名前・本文・ほかの列は変わらない |
| 最後のページの全件を消す | 1 つ前のページが出る |
| 操作のあと、公開側の `{{チャンク}}`・プラグインの出力 | 非公開・無効・削除がすぐ反映される（ページのキャッシュが残らない） |
| 45 件の削除で発行される問い合わせ（一般ログ） | 確かめの問い合わせは件数で増えない。増えるのは 1 件ごとの `DELETE` とログだけ。`clearCache()` は 1 回 |
| 1,000 件のチャンクを入れて一覧を開く | 問い合わせは 2 回のまま。開く時間を main と比べて記録する |

### 操作できないものが混ざったとき（判断 1 が (c) の場合）

| 選んだもの | 期待 |
| --- | --- |
| テンプレート: 未使用 2・使用中 1・既定 1 | 何も消えずに確認の画面。使用中（件数）と既定の理由。「残りの 2 件を削除」で 2 件だけ消える。キャンセルは一覧の状態のまま戻る |
| 使用中のテンプレート 1 件だけ | 画面を出さず、一覧でダイアログに理由。行は残る |
| ゴミ箱のリソースだけが使うテンプレート | 消せる（1 件ずつの削除と同じ） |
| TV: 値なし 1・値あり 2 | 確認の画面に、値のある 2 件と件数。12 件の TV はリンク 10 件と「ほか 2 件」。`u_tpl` では開けない文書のタイトルが出ず、件数は 12 のまま。「削除」で 3 件とも消える |
| `u_other` が編集中のチャンクを含む 3 件（削除・公開・カテゴリーの変更） | どの操作も確認の画面に「u_other さんが…編集中です。」。自分が編集中のものは止めない |
| 確認の画面を開いたあとに、残りの 1 件をほかの人が使い始める・編集を始める | 「残りの…」を押すと、もう一度確認の画面。消えない |
| 選んだあとに、ほかの人が 1 件を消す | 「見つかりません。…」。残りは続けられる |

### 状態の切り替え

| 操作 | 期待 |
| --- | --- |
| 無効のプラグインを有効にする | 有効になり、管理画面ごと読み直して、`<head>` に印が出る。読み直した画面で知らせが 1 回だけ出る。一覧の状態が残る |
| 有効の同名がある無効のプラグイン／同じ名前の無効 2 件を一緒に有効にする | 前者は断る。後者は 1 件目だけ有効にでき、2 件目を断る |
| 有効と無効を混ぜて有効にする | 全部有効。元から有効のものは断らない |
| 未来の公開日つきのチャンクを公開 | 公開になり、公開日は 0。予約の反映のあとも公開のまま |
| 過ぎた公開終了日つきのチャンクを公開 | 公開になり、公開終了日は 0 |
| 過ぎた公開日のチャンクを非公開 | 非公開になり、公開日は 0。予約の反映のあとも非公開のまま |
| 状態とカテゴリーの変更で動くイベント | 判断 2 が (a) なら、保存のイベントの記録が増えない |

### 行のメニューとキーボード（5 種類と、リソースの一覧）

| 操作 | 期待 |
| --- | --- |
| アイコンのクリック／アイコンと名前の右クリック | メニューが開く。名前のクリックは編集画面 |
| 編集・複製・状態の切り替え・削除 | 編集画面へ／一覧に戻り「複製しました。」（判断 3 が (a) の場合）／切り替わる／確認のあと消える |
| 有効の行・無効の行 | 合わない項目が出ない。前後に項目の無い区切り線が出ない |
| 画面の右下の行・右から左の言語 | メニューが画面からはみ出さない |
| Tab → Enter → ↓ → Enter、Esc、メニューキー | キーボードだけで開き、選び、閉じられる。閉じるとアイコンにフォーカスが戻る。Chromium と Firefox の両方 |
| 名前が `<b>&"'` の行 | 確認の文と確認の画面で文字のまま出る |
| 一覧 → 別の画面 → 一覧を 3 回くり返して削除 | 確認が 1 回だけ出て、POST も 1 回 |

### 権限と不正な要求

| 利用者・要求 | 期待 |
| --- | --- |
| `u_chunk_ro` の a=140 | チェックボックスと帯が無い。メニューは「編集」だけ |
| `u_snip_nodel` の a=141 | 帯はカテゴリーの変更だけ。メニューに「削除」が無い |
| `u_chunk_delonly` の a=140 | 帯は削除だけ。メニューは編集・削除 |
| 上の 3 人が、出ていない操作を直接 POST | エラー 3。行は変わらない |
| `u_tpl` が `type=plugin` | エラー 3 |
| `type=module`・`type=x`・`type=template&op=enable`・`op` なし・`batch` なし・`batch[]=abc`・`batch[]=1&batch[]=x`・`batch=1` | エラー 2。行は変わらない |
| `op=category` で `to_category` が空・`abc`・無い ID | 変わらない。理由が出る |
| GET・トークン無しの POST | 405・403 |

### 今の経路が main と同じであること（`main.json` と比べる）

| 経路 | 見るもの |
| --- | --- |
| 編集画面からの削除 a=21・25・80・104・303 | 着き先・使用中と既定の文・TV の確認の画面とキャンセルの行き先・編集中のエラー・イベントの順・ログ |
| モジュールの削除 a=110（a=106 のメニューと編集画面） | 着き先 `a=106&refresh=menu`・編集中のエラー・関連の表 |
| 編集画面からの複製 a=96・97・98・105・304 と、モジュールの複製 a=111 | 新しいエレメントの編集画面へ移る |
| 設定の確認 a=118 の `disableplugin`・`deleteplugin` | 応答 `true` と DB の行 |
| リソースの a=61・62・121（1 件でも操作できなければ全体を止めることを含む）・Doc Manager の公開と非公開 | DB の行・イベント・文 |
| リソースの一覧の選択・全件選択・Enter・一括の移動 a=51 | 今と同じ |
| ツリーの右クリック・a=106・75・99 のメニュー | 項目・出し分け・動き |
| カテゴリー一覧 a=143 の変更と削除、ログアウトなどの `data-evo-post` | 今と同じ |

### テーマ

7 つのテーマで、a=142（幅 1280px と 1024px）の、帯（選択欄とボタンの高さ・折り返し）・行のアイコン・メニュー・確認の画面と、a=120 の行のアイコンを撮る。RevoStyle は凍結のテーマなので、崩れて使えなくないことだけを見る。

## Idempotence and Recovery

- 3 本の PR は段階ごとに閉じている。M2・M3 で詰まっても、前の段階はそのまま出せる。
- 検証用の DB は `<work>/db-main.sql` を戻せば M0 の直後に戻る。削除の確かめの前に毎回戻す。
- `max_input_vars` を変えたら戻す。編集中の行が `active_users` に残ったら、その利用者の行だけを消す。
- 途中で止めるときは、Progress と Decision Log に、済んだ手順と未決の点を書く。
- DB のスキーマとマイグレーションは無いので、戻すときはコミットを戻すだけでよい。一括の削除そのものは取り消せない。

## Artifacts and Notes

- Issue: #2319
- ブランチ: `feat/2319-element-list-actions`（Issue に紐づけ。この計画と PR 3）、`feat/2319-list-parts`（PR 1）、`feat/2319-element-batch`（PR 2）
- PR: #2322（M1）・#2323（M2）・#2324（M3）。2026-12-19 にすべて main へ
- 先行: #2090（PR #2316・#2318。計画は `.agent/plans/archive/2026-12-19-element-list-table.md`）
- 関連: #2091（同じ表に更新日時の列を足す。入ったあとは、状態とカテゴリーの変更で更新日時を変えるかをそちらで決める）、#2289（リソースの削除の「元に戻す」）
- 対象外: モジュール管理（a=106）とカテゴリー一覧（a=143）の操作の見直し
- 要確認（実装のときに確かめた。結果は Surprises の M2）: 一括の削除の途中で SQL が失敗したときの動き（`messageQuit()` は、サイトの設定 `error_reporting` が 0 のときだけ何も出さずに戻り、`db()->delete()` が false を返す。ほかの値で画面が止まるときは、それまでに消したぶんのキャッシュが残るので、1 件ずつの削除と同じ扱いでよいかを見る）。ダッシュボードの 32px の画像を 16px に縮めた見え方。帯の中の `select` が各テーマの `.actionButtons` の中で崩れないか。配布 zip の実際の差

## Interfaces and Dependencies

- 足すもの: a=144、`EvoElementOperation`、`EvoListSelection`、`EvoElementTypes::operations()` と定義のキー（`inactive` の `operations`・`scheduled`）、`EvoElementList::ids()`・`menuItems()`・`icon()`、`ManagerAPI::editLocks()`、`EvoPublishSchedule::manualDates()`、`ContextMenu::addItems()`、JS の `EvoContextMenu.bindRows()`・`applyState()`・`EvoElementList.init()`・`EvoCsrf.post()` の `opts.fields`、複製の引数 `return=list`。
- 無くなるもの: 一覧の「削除」の列、`EvoElementList::count()`。どちらも 1.4 で入ったもので、1.3 系には無い。
- 変えないもの: 今の番号・権限・イベント、`ManagerAPI::deleteElement()`・`duplicateElement()`、`EvoDocumentActions.applyMenuState()` の名前と引数、ツリーの項目の id と関数、DB のスキーマ、設定キー。
- DocumentParser の `executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には影響しない。公開側に届くのは、`clearCache()` を通した状態の変化だけ。
