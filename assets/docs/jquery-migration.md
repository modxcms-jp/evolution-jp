# 管理画面の jQuery 置き換えの書き方

管理画面の jQuery を素の JS（ES6+）へ置き換えるときの書き方のメモ。#679（jQuery 廃止）とその子 Issue で使う。

## 共通部品

`manager/media/script/evo.js`（`header.inc.php` で読み込む）に次の部品がある。

| 部品 | 代わりにするもの | 補足 |
| --- | --- | --- |
| `Evo.ready(fn)` | `$j(function(){…})` / `$j(document).ready(…)` | DOM の準備ができていれば待たずに実行する。シェルが後から差し込んだインラインスクリプトでも動く |
| `Evo.fetch(url, options)` | `$j.ajax(…)` / `$j.get(…)` / `$j.getJSON(…)` | `X-Requested-With` を付け、GET・HEAD 以外では `X-CSRF-Token` を付ける。セッション切れならログイン画面へ移る |
| `Evo.post(url, data)` | `$j.post(url, data, …)` | `data` はオブジェクト・`FormData`・`URLSearchParams`・文字列（`a=1&b=2` の形）。配列の値は `key[]` で送る（入れ子のオブジェクトは扱わない） |
| `Evo.fieldRow(field, root)` / `Evo.fieldPart(field, part)` | `.parents('tr')` / `.closest('td').prev()` など、表の並びをたどって行・見出しを探す処理 | 下の「編集画面の行と data-field 属性」を参照 |

- `DOMContentLoaded` へ単純に書き換えない。シェルの画面遷移で差し込まれたスクリプトでは、すでに発火していて実行されない。
- シェルの画面遷移では、画面の `<script>`（`src` のものも含む）が同じ window で読み直される。トップレベルは `const`・`let`・`class` で宣言せず、`var` か `window` への代入で定義する（二重宣言のエラーになる）。状態は読み直すたびに作り直し、前の画面の設定が残らないようにする（例: `manager/media/script/tabpane.js`、`manager/media/script/element-properties.js`）。
- `fetch` は 404・500 などでも reject しない。`$j.post` の失敗時の処理にあたるものは `response.ok` を見て書く。
- `X-CSRF-Token` は `csrf.js` が XHR と `fetch` の全体にも付けている。`Evo.fetch` は読み込み順に頼らずに付ける。

```js
// 前
$j.post('index.php?a=118', { action: 'setsetting', key: k, value: v }, function (data) { … });

// 後
Evo.post('index.php?a=118', { action: 'setsetting', key: k, value: v })
    .then(function (response) { return response.text(); })
    .then(function (data) { … });
```

## 編集画面の行と data-field 属性

編集画面の欄の行は、`tr`・`td` の並びをたどらず、行に付けた `data-field` 属性で探す。

| 属性 | 付ける所 | 値 |
| --- | --- | --- |
| `data-field` | 欄の行（`tr`）。行の中に入れ子になった欄は、その欄を囲む要素 | 欄の名前 |
| `data-field-part` | 行の中の部分 | `title`（見出し）・`value`（入力のセル）・`help`（説明）・`input`（`value` の中に入れ子の欄が並ぶとき、この欄自身の入力のまとまり。`menuindex` だけ） |
| `data-field-group` | 欄の行をまとめる入れ物（メインタブの開閉する `details.mutate-group`、ページ設定タブの `div.mutate-section`） | まとまりの名前。メインタブは `basic`・`menu`、ページ設定タブは `publish`・`type`・`behavior` |
| `data-group-summary` | メインタブのまとまりの見出し（`summary`）の中の、欄の名前の並びを出す `span` | 値なし |
| `data-moved-fields` | ほかの場所から移した欄の行を入れる表（タブの直下に 1 つ） | 値なし |

| 部品 | 返すもの |
| --- | --- |
| `Evo.fieldRow(name, root)` | `root`（省略時は `document`）の中の、`data-field` が `name` の行。無ければ `null` |
| `Evo.fieldRow(el)` | 要素 `el` が入っている行（`el` 自身が行ならその行。入れ子のときはいちばん外側の行）。無ければ `null` |
| `Evo.fieldPart(nameOrEl, part)` | `Evo.fieldRow(nameOrEl)` の行の中の、`data-field-part` が `part` の要素（入れ子の欄の部分は含めない）。無ければ `null` |
| `Evo.shownFieldControls(container)` | `container` の中の、見えている入力欄の配列（`style.display` で隠れているかを見る。閉じた `details` の中の欄は、見えている欄に数える） |
| `Evo.hideEmptyFieldGroups(root)` | `root`（省略時は `document`）の中の、見えている入力欄が無い `data-field-group` のまとまりを隠し、`document` に `evo:fieldgroups` のイベントを送る。返り値なし |

- 文書の編集画面では、属性を行の部品の tpl `manager/media/style/common/field_row.tpl`（標準のフィールド。`manager-form-row.md`）に書いている（TV の行も同じ部品。`fieldsTV()` が `tv{id}` の名前と `class` `mutate-tv-row` を渡す）。名前は `fields.php` の各関数が `renderFieldTr()` を通して部品に渡す。
- 標準のフィールドの名前は `site_content` の列名にそろえる（`pagetitle`・`pub_date`・`contentType` など）。例外は 3 つ。ウェブリンクの URL の行は `weblink`（列は `content`）、「更新時にキャッシュを削除」の行は `syncsite`（列が無いので欄の name）、「メニューに表示」の `hidemenu` は行ではなく `menuindex` の行の中の入れ子。名前の正本は `fields.php`（`renderFieldTr()` の第 1 引数）と `field_menuindex.tpl`。
- `EvoFieldRow` を使う設定の表（システム設定・ユーザーの設定）の行は、設定のキー（例 `site_name`）。
- TV の行は `tv{id}`（例: `tv12`）。
- 「メニューに表示」は `hidemenu`。`menuindex` の行の中に入れ子になっていて、`data-field` はそのセル（`field_menuindex.tpl` の `td.menuindex-options`）に付く。
- 入れ子の欄は名前で探す。`Evo.fieldRow('hidemenu')` はそのセルを、`Evo.fieldRow('menuindex')` は外側の行を返す。`Evo.fieldPart('menuindex', part)` は `hidemenu` の部分を返さない。
- 要素から探すと、入れ子の欄の中の要素でも外側の行が基準になる（行を隠す・移す処理が、表の行をまるごと扱えるように）。「メニューに表示」のチェックボックス `el` では、`Evo.fieldRow(el)` は `menuindex` の行、`Evo.fieldPart(el, 'title')` は `menuindex` の見出しを返す。`hidemenu` の部分が要るときは `Evo.fieldPart('hidemenu', part)` と名前で指定する。
- ManagerManager の `mm_hideFields` は、この違いがそのまま出る。`show_in_menu`・`hidemenu` は名前で探すので「メニューに表示」のセルだけを隠し、`hide_menu` は欄の要素から探すので `menuindex` の行ごと隠す。
- 本文（`#content_body`）とエディターの選択（`#which_editor`、その前の「使用エディター」の文字は `#which_editor_title`。どちらも `rteContent()` が出す）は表の行ではないので、id で探す。
- `help` があるのは、TV の行（TV の説明の文字）、`hidemenu`（説明のアイコンを囲む `span`）、値の下に書式などの説明（部品の `help`）を出す行（`pub_date`・`unpub_date` など）。ほかの標準のフィールドの説明のアイコン（`img.tooltip`）は `value` の中にある。
- フィールドではない行（`renderFieldTr()` の第 1 引数が空。下書きの採用日時など）は `data-field` が空で、`Evo.fieldRow()` の対象にならない。
- エレメントの編集画面（`manager/actions/element/` の `mutate_templates`・`mutate_htmlsnippet`・`mutate_snippet`・`mutate_plugin`・`mutate_module`・`mutate_tmplvars` の各 `.dynamic.php`）の、新しいカテゴリー名の行は `data-field="newcategory"`（`manager/media/script/element-category.js` が使う）。
- 欄の並びは `manager/actions/document/mutate_content/` の `tab_general.tpl`・`tab_settings.tpl` が決める。メインタブは、リソース名（ウェブリンクのときは URL も）→ 開閉するまとまり（既定は閉じている）→ 本文 →（本文の下に出す設定のときは TV →）移した欄の表、の順。どのまとまりに入っていても、欄は `data-field` で探せる。閉じた `details` の中の欄もフォームと一緒に送られる。開閉の状態は `manager/media/style/common/jscripts.tpl` がブラウザーの `localStorage`（`evo.mutate.group.{名前}`）に覚える。覚えるのは見出しを押したときだけで、スクリプトが開いたとき（ManagerManager の `mm_requireFields` が必須の欄のまとまりを開くなど）は覚えない。
- 閉じたまとまりの見出しには、中の欄の名前を並べる（`manager/media/script/field-group-summary.js`）。まとまりの中で見えている `data-field` の行から作るので、ManagerManager・QuickManager が隠した・移した欄は出ず、変えた名前はそのまま出る。画面を開いたときと、`evo:fieldgroups` を受けたときに作る。プラグインが欄を隠す・移す・名前を変えるときは、そのあとに `Evo.hideEmptyFieldGroups()` を呼ぶ。
- 欄が 1 つも無いまとまりと、中身の無い `data-moved-fields` の表は、CSS（`manager/media/style/common/theme-base.css`）で出さない。欄をすべて隠した・移したまとまりは、`Evo.hideEmptyFieldGroups()`（`manager/media/script/evo.js`。見えている入力欄が無いまとまりを隠す）で隠す。ManagerManager はルールの実行後の後始末（`assets/plugins/managermanager/mm.js` の `MM.tidyUp()`）で、QuickManager は欄を隠したあと（`assets/plugins/qm/js/qm-edit.js` の `QMEdit.init()`）で呼ぶ。
- ManagerManager の `mm_moveFieldsToTab` は、移し先のタブの直下の `data-moved-fields` の表へ入れる。無ければタブの直下の最初の表（`mm_createTab` のタブなど）。TV のタブ（`'TVs'`）の直下には表が無いので、TV のタブへは移せない。
- TV は、システム設定の「リソース」タブの「テンプレート変数の表示位置」（`tvs_below_content`。既定は `manager/includes/default.config.php` の 0）が 0 なら TV のタブ（`tab_tv.tpl`。`#tabTVs` の中の `div.tmplvars#tv_body`）に、1 ならメインタブの本文の下（`section_tv.tpl` の `#tv_header`・`#tv_body`）に出す。判定は `manager/actions/document/mutate_content/functions.php` の `tvsBelowContent()`。ManagerManager の TV の指定（`mm_hideSections('tvs')`・`mm_renameSection('tvs')`・`mm_hideTabs('tv')`・`mm_renameTab('tv')`、TV をほかのタブへ移す `mm_moveFieldsToTab`）と QuickManager の `hidesections=tvs`・`hidetabs=tv` は、どちらの置き場所でも同じに効く（タブの指定は本文の下の見出しと本体にも、セクションの指定は TV のタブにも効く）。
- `custom_tpl_dir` で差し替えられる行の tpl は、`field_row.tpl`（標準のフィールドと TV の行）と `field_menuindex.tpl`。差し替えているサイトは、自分の tpl にも同じ属性を書く。属性が無いと、ManagerManager・QuickManager の欄の操作（隠す・名前を変える・タブへ移すなど）が効かない。`tab_general.tpl`・`tab_settings.tpl`・`tab_tv.tpl` を差し替えているサイトは、以前の並びのまま出る（プレースホルダーは以前のものも出す）。新しい並びに合わせるときは、まとまりに `data-field-group`、移した欄を入れる表に `data-moved-fields`、TV のタブの中身に `div.tmplvars#tv_body` を書く。

## 画面の JS から別の画面へ移る

キャンセル・ボタン・一覧の行クリックなど、管理画面の JS から別の管理画面へ移るときは `document.location.href = url` と書かず、`EvoShell.go(url)` を使う（`manager/media/script/shell.js`）。

- シェルの中では `#mainPane` だけを入れ替え、左のツリーは読み直さない。body に `evo-shell` が無い画面（`?chromeless=1`・QuickManager の埋め込みなど）と、管理画面の URL でない移動先は、ページ全体で移る。`if (window.EvoShell) … else …` を画面ごとに書かない。
- 未保存の変更があれば確認を出す。確認を出さずに捨てる（もともと `documentDirty = false` と明示していたキャンセルなど）ときだけ `EvoShell.go(url, {discard: true})`（先に `documentDirty = false` にするのと同じ）。編集画面のキャンセルは、確認を残すため `discard` を付けない。
- URL の組み立ては今までどおり（PHP からの埋め込みは `js_literal()`）。
- モーダル（`#evoShellModal`）の中の画面を閉じるだけなら `EvoShell.closeModal()`。
- ログイン・ログアウト、エラー画面（`webAlert` 系）、別窓、ダウンロード、シェルの外で動く processor のように、ページ全体を読み直すのが正しいものは、これまでどおり `location` を使う。
- ふつうのリンク `<a href="index.php?a=…">` は `shell.js` がクリックを拾うので、JS を書かずにリンクのままにしてよい。

## よく使う呼び出しの置き換え

| jQuery | 素の JS |
| --- | --- |
| `$j('#id')` / `$j('.cls')` | `document.getElementById('id')` / `document.querySelectorAll('.cls')` |
| `.val()` / `.val(v)` | `el.value` / `el.value = v` |
| `.prop('checked')` / `.prop('disabled', true)` | `el.checked` / `el.disabled = true` |
| `.attr(n)` / `.removeAttr(n)` | `el.getAttribute(n)` / `el.removeAttribute(n)` |
| `.hide()` / `.show()` / `.toggle()` | `el.hidden = true` / `el.hidden = false` / `el.hidden = !el.hidden`（CSS の `display` で隠している要素は `el.style.display`） |
| `.fadeIn()` / `.fadeOut()` / `.slideUp()` | `el.hidden` の切り替え。動きが要るときは CSS の `transition` |
| `.addClass` / `.removeClass` / `.toggleClass` | `el.classList.add` / `remove` / `toggle` |
| `.css(n, v)` | `el.style.setProperty(n, v)` |
| `.html(s)` / `.text(s)` | `el.innerHTML = s` / `el.textContent = s`（利用者の入力を入れるときは `textContent`） |
| `.append(el)` / `.after(el)` / `.before(el)` / `.remove()` / `.empty()` | `append` / `after` / `before` / `remove` / `replaceChildren()` |
| `.closest(sel)` / `.parent()` | `el.closest(sel)` / `el.parentElement` |
| `.parents(sel)` | 一致する祖先をすべて返す（自身は含まない）。`el.parentElement` から `closest(sel)` をたどって集める。1 つだけ使っているなら `el.parentElement.closest(sel)` |
| `.siblings()` / `.next()` / `.prev()` | `Array.from(el.parentElement.children).filter(c => c !== el)` / `nextElementSibling` / `previousElementSibling` |
| `.each(function (i, el) { … this … })` | `document.querySelectorAll(sel).forEach(function (el, i) { … el … })`。引数の順が逆で、`this` は要素にならないので、コールバックの中も書き換える |
| `.click(fn)` / `.change(fn)` / `.on(ev, fn)` / `.bind` | `el.addEventListener(ev, fn)`。後から差し込まれる要素は `document.addEventListener` で受けて `e.target.closest(sel)` で絞る |
| `.click()` / `.submit()` / `.trigger('change')` | `el.click()` / `form.requestSubmit()` / `el.dispatchEvent(new Event('change', { bubbles: true }))` |
| `.focus()` | `el.focus()` |
| `.data(k)` | `el.dataset.k` |
| `.offset()` | 文書基準の座標。`const r = el.getBoundingClientRect();` に `r.top + window.scrollY` / `r.left + window.scrollX`（`getBoundingClientRect()` だけではビューポート基準） |
| `.outerWidth()` / `.outerHeight()` | `el.offsetWidth` / `el.offsetHeight`（padding と border を含む） |
| `.width()` / `.height()` | 内容領域の大きさ。`getComputedStyle(el)` の `width` / `height` を数値にする（`box-sizing: border-box` のときは padding と border を引く）。`offsetWidth` / `offsetHeight` とは違う |
| `$j.inArray(v, arr)` / `$j.extend` | `arr.indexOf(v)` / `Object.assign` |
| `$j.each(arr, function (i, v) { … })` | `arr.forEach(function (v, i) { … })`。引数の順が逆になる。オブジェクトは `Object.keys(obj).forEach(function (k) { … obj[k] … })` |
| jquery.alerts の `jAlert` / `jConfirm` / `jPrompt` | `EvoDialog.alert` / `EvoDialog.confirm` / `EvoDialog.prompt`（引数は同じ。欄を複数並べるなら `EvoDialog.form`）。jQuery UI の dialog や自前のモーダルのうち、知らせる・確かめる・入力させるものは `EvoDialog` にし、別の管理画面を開くものはシェルのモーダル（`EvoShell.openModal()`）にする。決まりは `manager-dialog.md` |

## 気をつけること

- フォームの中の欄は `form.elements['name']` ではなく `form.querySelector('[name="name"]')` で探す。フォームに `name="elements"` などの欄があると、`form.elements` がその欄で上書きされる（テンプレート変数の編集画面）。いくつかの画面で使う共通の JS では特に気をつける（例: `manager/media/script/element-category.js`）。
- `form.submit()` は `submit` イベントを発火しない。jQuery の `.submit()`（引数なし）は発火するため、置き換えでは `form.requestSubmit()` を使う（シェルの送信の横取りや、送信前の確認が動く）。
- 要素が無いとき、jQuery は何もしないが、素の JS では `null` への操作で例外になる。無いことがある要素は先に確かめる。

## 外部のアドオンの互換（jQuery を読み込まなくなったこと）

管理画面は jQuery を同梱せず、読み込まない。`$j` も `jQuery` も定義されない（#823・#858）。他の作者のプラグイン、自作の ManagerManager のウィジェット、`mm_rules` に手で書いた `$j(...)` などの JS は、そのままでは動かない（`$j is not defined` のエラーになる）。

### アドオンの作者へ

このファイルの「共通部品」と「よく使う呼び出しの置き換え」の表に沿って、素の JS に書き換える。ManagerManager のルールやウィジェットは「ManagerManager のウィジェット」の決まりに沿って書く。

### どうしても jQuery が要る場合（利用者向け）

jQuery の本体は同梱していない（`manager/media/script/jquery/` は #858 で削除した）。必要なら、jQuery のファイルを自分で用意し（例: `assets/js/jquery.min.js` に置く）、`OnManagerMainFrameHeaderHTMLBlock` のプラグインで読み込む。このイベントの出力は `header.inc.php` の `<head>` の中、共通のスクリプト（`evo.js` など）より前に出る。本体は `$j` を定義しないので、`$j` を使うアドオンのためには、次の例のようにプラグインの側で定義する。

```php
// プラグイン（システムイベント OnManagerMainFrameHeaderHTMLBlock にチェック）
event()->output(
    '<script src="' . MODX_BASE_URL . 'assets/js/jquery.min.js"></script>'
    . '<script>var $j = jQuery.noConflict();</script>'
);
```

シェルの画面遷移で後から差し込まれた画面のインラインスクリプトからも `$j` を使える（`<head>` は最初の読み込みのときだけ出る）。

以前の隠れた設定 `mgr_jquery_path` は廃止した（入れても読み込まない）。

### 公開側（QuickManager）

QuickManager は jQuery を使わず、公開側でも読み込まない。以前の設定 `loadfrontendjq`（公開側に同梱の jQuery を読み込む）は廃止した。サイトのテンプレートのスクリプトが jQuery を使うときは、テンプレートで自分で読み込む。以前の設定 `noconflictjq`（`$j` の別名を付ける）も廃止し、QM は `$j` を定義しない。QM の編集画面のモーダルを閉じるときは、`parent.$j.colorbox.close()` ではなく `parent.QM.close()` を呼ぶ。

## ManagerManager のウィジェット

ManagerManager（`assets/plugins/managermanager/`）が出力する JS は、#819 で jQuery を使わない形になった。ルール（`mm_rules`）に手で書く JS や自作のウィジェットも、次の決まりで書く。自作のウィジェットの置き場所は `file-storage.md` の「サイトの自作のファイル（assets/app/）」。

### ルールの動く時機

- OnDocFormRender のルールの出力は `mm_run` という関数に包まれ、`Evo.ready(mm_run)` で動く。ルールの中で `$j(function(){…})` のように包み直さなくてよい。
- 1 つのルールで例外が出ると、MM が alert を出して残りのルールがすべて止まる。ルールが指す項目がテンプレートに無いことはよくあるので、要素が無いときは黙って何もしない形にする。

### 部品 `MM`

`assets/plugins/managermanager/mm.js` がグローバルの `MM` を置く。`x` には要素・配列・NodeList・セレクタの文字列・`null` のどれでも渡せ、要素が無ければ何もしない。

| 部品 | 中身 |
| --- | --- |
| `MM.all(x)` | 要素の配列（`querySelectorAll` の結果を配列にしたもの） |
| `MM.parents(el, sel)` | `sel` に一致する祖先をすべて（自身は含まない）。1 つだけでよければ `el.parentElement.closest(sel)` |
| `MM.fieldRows(x)` | `x` の欄が入っている行（`data-field` の付いた行）の配列。同じ行は 1 つにまとめる。行の中の見出しなどは `Evo.fieldPart(el, part)` で取る（「編集画面の行と data-field 属性」） |
| `MM.hide(x)` / `MM.show(x)` | `style.display` を `none` / `''` にする（表の行も扱うので `hidden` 属性は使わない） |
| `MM.setValue(x, v)` / `MM.setChecked(x, bool)` / `MM.html(x, s)` | `value` / `checked` / `innerHTML` を入れる |
| `MM.fire(x, type)` | `bubbles: true` の素のイベントを起こす |
| `MM.addStyle(cssText)` | `head` に `<style>` を足す |

汎用のライブラリではないので、取った要素への操作は素の DOM で書く。

### 外部ファイルの読み込み（`includeJs` / `includeCss`）

- OnDocFormRender のルールの中で `includeJs($url)` / `includeCss($url)` を呼ぶと、URL を登録して空文字を返す。登録した JS は `mm_run` の前に `<script src>` で読まれるので、ルールの中で読み込んだ関数をすぐ使える。CSS は `head` に足す。1 つの画面の MM の出力の中では、同じ URL は 1 回だけ読む（シェルで開き直すと読み直す）。
- 返り値が空文字なので、JS の条件の中（`if (!window.X){ … }` など）に置いても条件は効かない。常に登録する。
- OnDocFormRender のルールの外で呼ぶと、`head` に要素を足す JS を返す（読み込みは非同期になる）。`includeJs($url, 'html')` / `includeCss($url, 'html')` の返り値は変わらない。

### change を起こすかどうか

- 管理画面の未保存の検知（`documentDirty`）は、画面を開いたとき（シェルで移ったときも）に `#mainPane` の input・textarea・select それぞれに付けた素の `change` のリスナーで動く（`header.inc.php` の `evoBindDirtyTracking`）。jQuery の `.trigger('change')` では届かない。後から足した要素には付かない
- 利用者の操作の代わりに値を変える処理（タグのクリック、画像の選択など）は `MM.fire(el, 'change')` を起こす。
- 値を入れるだけの処理（既定値・継承など、画面を開いたときに動くもの）は `change` を起こさない。起こすと、開いた直後に未保存の扱いになる。
- `change` か `input` が起きた欄は、開き直した画面（テンプレートの切り替え・入力エラー）で `mm_default()` が初期値に、`mm_inherit()` が親の値に戻さない（`MM.trackChanges()`）。
- ウィジェットの中だけで知らせ合う変更は、独自の名前のイベントにする（例: ddmultiplefields の `ddmultiple:change`）。

### 送信の前の処理

- `$j('#mutate').submit(function(){ … return false; })` は、`form.addEventListener('submit', function (e) { … e.preventDefault(); })` にする。シェルの送信の横取りは `e.defaultPrevented` を見るので、これで送信が止まる。

### 項目名（fieldname）を含むセレクタ

- `$mm_fields[…]['fieldname']` は、チェックボックス・複数選択などの TV で `tv5\\[\\]` を含む（CSS のセレクタのエスケープ）。`"…"` の文字列に埋め込むとセレクタとして働くが、`js_literal()` に通すと `\\` が残って壊れる。
- `getElementById` に渡すときは `\` を外す（`str_replace('\\', '', $fieldname)`）。セレクタを組み立てるときは今の埋め込み方を保つか、`\` を外した値を属性の引用（`[name="…"]`）で使う。

```php
// 前
$output .= '$j("#tv' . $tv['id'] . '").hide();';

// 後
$output .= 'MM.hide(document.getElementById("tv' . $tv['id'] . '"));';
```
