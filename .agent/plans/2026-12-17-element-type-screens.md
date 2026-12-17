# ExecPlan: エレメント管理画面を種類ごとの画面に分ける

## Purpose / Big Picture

今の「エレメント管理」（`index.php?a=76`）は、開くたびに権限のある全種類の一覧を取ってタブに並べる。これを、テンプレート・テンプレート変数・チャンク・スニペット・プラグインのそれぞれが自分の一覧の画面を持つ形に分け、メニュー「エレメント」から種類ごとに直接開けるようにする。保存・削除・キャンセルのあとは、その種類の一覧に戻る。一覧の取得と描画は 1 か所にまとめ、後続の #2090（表・検索・絞り込み）がそこへ機能を足せる形にする。

この計画では、一覧の見た目（カテゴリーごとのリンクの並び）は変えない。表にする・検索する・並べ替える・一覧から削除する・最終更新日時は、後続の #2090・#2091 で扱う。

## Progress

- [x] (2026-12-17) 計画の作成（今の作りの調査・設計・本人の判断が要ることの整理）
- [ ] M0: 本人の判断の確定と、main の a=76 の出力の記録
- [ ] M1: 一覧の取得・描画の共通化（a=76 の見た目と動きは変えない）→ PR 1
- [ ] M2: 種類ごとの画面・メニュー・戻り先・マイグレーション → PR 2 の前半
- [ ] M3: 文言・docs・smoke.js・通しの検証・お試し環境 → PR 2 の後半

## Surprises & Discoveries

- Issue の完了条件にある `.claude/skills/adaptive-validation-runner/scripts/smoke.js` は、今は無い。スモークテストは `.github/validation/smoke.js` に移っている（CI の夜間検証も使う）。項目を足す先はこちら。`.claude/skills/adaptive-validation-runner/scripts/smoke-1.2.js` の 30 行目に `a=76` と `#elementsPane, #tabTemplates` があるが、これは 1.2 系（frameset）のコードに対して流すものなので直さない。
- Issue の「無効・非公開・ロック表示」のうち、ロック表示は今の一覧に無い。#1743 でエレメントの `locked` 列を消した（マイグレーション `20261207_130000_drop_element_locked_column.php`）ため。維持するのは、無効のプラグイン（`class="disabledPlugin"`）と非公開のチャンク（`class="unpublished"`）の 2 つ。
- 画面の番号（`a` の値）を 1 つ足すと、最大で 7 か所に書く（`manager/index.php` のヘッダーを出す番号の一覧・`switch`・フッターを出す番号の一覧、`ManagerAPI::setView()`、`actionlist.inc.php`、`ROUTE_OPERATIONS`、`EvoFormFlow::SCREENS`）。ヘッダーとフッターの一覧のどちらかに書き漏らすと、シェルの中の移動（断片）では動き、URL を直接開いたとき（全体の読み込み）だけ壊れる。検証で両方を見る理由はこれ。`assets/docs/core-issues.md` の「画面の番号（a）の登録が何か所にも分かれている」に書いた。
- `resources.static.php` の `createCategoryList()`（229〜352 行）は、HTML を返さず関数の中で `echo` している。呼び出しは `<?= createCategoryList() ?>`（109 行）で、戻り値（null）を出している。
- 今の a=76 は、編集の権限（`edit_template` など）だけで新規作成の権限（`new_template` など）が無い人にも「テンプレートを作成」のボタンを出す（タブを出す条件が「new か edit のどちらか」だけのため）。押すと `openElementForm()` がエラー 3 を出す。
- カテゴリー別の一覧に並ぶモジュールは、無効でも薄くならない（モジュールだけ `disabled` を取っていない。`resources.static.php` の 278〜286 行）。プラグインとチャンクは薄くなる。この計画では main と同じにする（#2090 の対象外で、変えるなら別に決める）。
- `EvoElementTypes::all()` の並び（snippet・chunk・plugin・module・template・tmplvar）は、今のタブの並び（テンプレート・テンプレート変数・チャンク・スニペット・プラグイン）と違う。メニューの並びは設定 `topmenu_element` が決めるので、定義の並びには頼らない。
- 英語の言語ファイルの `delete_category`（カテゴリーを消すリンクの文言）は `'Are you sure you want to delete this category name?'` で、リンクの名前ではなく確認の文になっている（日本語は「カテゴリー名を削除」）。

## Decision Log

- 2026-12-17 / Claude（planner）/ 決定: 種類ごとの一覧は、種類ごとに新しい画面の番号を持つ（138〜142）。`a=76&type=template` のように引数で分ける形にはしない。根拠: (1) エレメントは種類ごとに新規・編集・保存・削除・複製の番号をすでに持っていて、一覧だけ引数で分けると作りが 2 通りになる。(2) 保存・削除のあとの戻り先は `EvoFormFlow::SCREENS` の `close`（整数）で、番号を替えるだけで保存・削除・差し戻しの全部が新しい一覧へ向く。引数で分けると `screen()` が整数を返す前提（`saveFormValues()`・`editLockedBy()`・`mode()` も使う）を崩す。(3) 権限の入口の表 `ROUTE_OPERATIONS` と操作ログの名前 `actionlist.inc.php` は `a` の値がキーで、種類ごとの権限と名前をそのまま書ける。代替案: `a=76&type=<種類>`（番号は増えないが、上の 3 つに手当てが要る）。番号は、`manager/index.php` の `switch` と `actionlist.inc.php` に無い 138〜142 を使う（137 の次。`grep` で確かめた）。
- 2026-12-17 / Claude（planner）/ 決定（本人の判断 1 の推奨を仮置き）: `a=76` は、全種類をカテゴリー別に並べる画面（今の「エレメント一覧」タブの中身）の番号として使い続ける。転送の処理は足さない。
- 2026-12-17 / Claude（planner）/ 決定: 種類ごとの違い（名前の言語キー・ID を出すか・薄く出す条件・並びの追加の列・画面の説明・ボタン）は `EvoElementTypes` の定義に足し、取得と描画は新しいクラス `EvoElementList`（`manager/includes/element_list.class.inc.php`）の 1 か所に置く。画面のファイルは種類ごとに作らず、`element_list.static.php` の 1 つが番号から種類を引く。プラグインだけの「プラグインの実行順を編集」ボタンも定義（`list.extra_actions`）で持ち、画面に分岐を書かない。#2090 は `EvoElementList::rows()` に検索・絞り込み・ページ送りの引数を足し、描画を `DataTable` に替える。
- 2026-12-17 / Claude（planner）/ 決定: 一覧の入口の権限は `ROUTE_OPERATIONS` に書き、`manager/index.php` の `canOpenRoute()`（454 行）で確かめる。画面の先頭では確かめ直さない。メニューの項目は同じ `canOpenRoute(<番号>)` で出し分ける（検索 a=71 と同じ形）ので、メニューに出ることと開けることが食い違わない。テンプレート変数はテンプレートの権限を使う（`EvoElementTypes` の `tmplvar` と同じ）。操作 `element.tmplvar.manage` を足し、`ELEMENT_TYPES` に `tmplvar` を足して、`canManageElement()` が 6 種類を同じ呼び方で受けるようにする（カテゴリー別の一覧が種類を回すときに分岐を書かないため）。`canSaveAnyElement()` は `element.tmplvar.save`（テンプレートと同じ `save_template`）を見るだけなので、結果は変わらない。
- 2026-12-17 / Claude（planner）/ 決定: カテゴリー別の画面（a=76）を開ける条件は今のまま `element.manager.open`（テンプレート・スニペット・チャンク・プラグインのどれかを管理できる）。モジュールだけを管理できるロールは今も a=76 を開けず、この計画でも開けない。並ぶ種類は今と同じ（管理できる種類だけ。モジュールは `canManageElement('module')` のとき）。カテゴリーを消すリンクと処理の条件（`canSaveAnyElement()`）も変えない。
- 2026-12-17 / Claude（planner）/ 決定: 「〜を作成」ボタンは、新規作成の権限（`EvoElementTypes` の `permissions.new`）がある人にだけ出す。根拠: `assets/docs/permissions.md` の「文書以外の入口も、押した先の処理が今求める権限に合わせて出し分ける」。モジュール管理（`modules.static.php` の 131 行）と同じ。押すとエラーになるボタンが出なくなるだけで、できることは変わらない。
- 2026-12-17 / Claude（planner）/ 決定: メニューの項目の名前（設定 `topmenu_element` に書く値）は `template_list`・`tmplvar_list`・`chunk_list`・`snippet_list`・`plugin_list`（`<種類>_list`。`topmenu_site` の `resource_list` と同じ付け方）。a=76 の項目は `element_management` のまま。新しい既定値は `template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,element_management,manage_files`。旧既定値は 1.1.0J から `element_management,manage_files` の 1 つだけ（`git grep topmenu_element release-1.1.0J`・`release-1.2.6J`・`release-1.3.0J` で確かめた）。
- 2026-12-17 / Claude（planner）/ 決定: 戻り先の番号は `EvoFormFlow::SCREENS` の `close` を正とし、`EvoFormFlow::closeUrl($kind)` を足して、キャンセルボタン・カテゴリーの削除・ダッシュボードの直書きをこれに替える。カテゴリー別の画面は `SCREENS` に `'category' => ['close' => 76]` として持つ（カテゴリーの削除のあとの戻り先）。モジュールの編集画面のキャンセル（`a=106` の直書き 2 か所）も同じ形にそろえる。ロール・ユーザーの処理にある `EvoFormFlow::url(['a' => EvoFormFlow::screen(..., 'close')])` は、この計画では触らない。
- 2026-12-17 / Claude（planner）/ 決定: カテゴリー別の一覧の並びは、main と同じ `array_multisort()`（カテゴリー名・名前）のままにする。比較の関数に替えると、数字だけの名前の並びが変わるため。種類を取る順（プラグイン・スニペット・チャンク・テンプレート・テンプレート変数・モジュール）も main と同じにする（同じカテゴリー・同じ名前のときの順に効く）。main はプラグインだけ SQL で無効を後ろにしているが、共通の取得では付けない。同じカテゴリーに同じ名前のプラグインがあるときだけ順が変わりうる。M1 の比較で差が出たら、取得の並びに足す。
- 2026-12-17 / Claude（planner）/ 決定: PR は 2 本。PR 1 は共通化だけ（a=76 の HTML が main と同じことを比べて確かめられる）。PR 2 で画面を分ける（使い勝手が変わるので、お試し環境を本人に渡す）。PR 2 は PR 1 のブランチを base にして積む。
- 2026-12-17 / Claude（planner）/ 決定: 編集画面を開いているあいだ、メニューのその種類の項目に印（`aria-current`）を付けることはしない。今も付かず、Issue の範囲の外。
- 2026-12-17 / Claude（planner）/ 決定: 同梱の ManagerManager（`assets/plugins/managermanager/mm.inc.php` の 274 行の `case '76'`）は直さない。a=76 で HTML のコメントを 1 つ出すだけで、新しい画面では何も出さない。
- 要確認（M2 で確かめる）: `data-evo-post` と `data-evo-confirm` を付けたリンクが、`#mainPane` の中の普通の `<a>` で動くこと（`manager/media/script/csrf.js` の先頭の説明では動く。カテゴリーを消すリンクに使う）。動かなければ、今の `EvoDialog.confirm()` と `EvoCsrf.post()` を呼ぶ形を残す。

## Outcomes & Retrospective

## Context and Orientation

### 用語

- エレメント: テンプレート・テンプレート変数（TV）・チャンク・スニペット・プラグイン・モジュールの総称。DB の表は `site_templates`・`site_tmplvars`・`site_htmlsnippets`・`site_snippets`・`site_plugins`・`site_modules`。
- 画面の番号（`a`）: 管理画面の URL `manager/index.php?a=<番号>` の値。`manager/index.php` の `switch` が、番号ごとに画面（`manager/actions/`）か処理（`manager/processors/`）のファイルを読む。
- シェル・断片: 管理画面は、メニュー・ツリー・本文を 1 ページに描く「シェル」でできている。メニューやリンクで移るときは、本文（`#mainPane`）だけを取り直す（要求に `X-Evo-Shell: 1`、応答に `X-Evo-Pane: 1` が付く。これを断片と呼ぶ）。URL を直接開く・F5 のときは、ページ全体を読み込む（`assets/docs/manager-shell.md`）。
- `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）: エレメントの種類ごとの定義（表・名前の列・権限・イベント・関連する表）の 1 か所。
- `EvoFormFlow`（`manager/includes/form_flow.class.inc.php`）: 編集画面の「戻り先」（保存後・差し戻し先）を決める 1 か所。`SCREENS` が種類ごとの新規・編集・閉じたあとの画面の番号を持つ。
- `ROUTE_OPERATIONS`（`manager/includes/extenders/ex_managerapi.php`）: 画面の入口（`a` の値）→ 開くのに要る操作の表。操作に要るロールの権限は `OPERATION_PERMISSIONS` が持つ。
- `topmenu_element`: メニュー「エレメント」に並べる項目を、項目の名前のカンマ区切りで持つシステム設定。グローバル設定の「メニュー」で変えられる。既定値は `manager/includes/default.config.php`。グローバル設定を一度でも保存したサイトは、DB（`system_settings`）に行がある。
- マイグレーション: 既存のサイトの DB・設定を 1 段階だけ新しい形にする PHP ファイル（`manager/includes/migrations/`。`assets/docs/migrations.md`）。未適用のものがあるサイトは「アップデート待ち」になり、アップデーター（Web）か `php evo.php migrate`（CLI）で流す。

### 今の作り

| 何 | 場所 | 内容 |
| --- | --- | --- |
| a=76 の画面 | `manager/actions/element/resources.static.php` 1〜117 行 | 見出し（16 行）、キャンセル（18〜23 行。a=2 へ）、タブ（26〜112 行。`#elementsPane` の中に `#tabTemplates`・`#tabVariables`・`#tabChunks`・`#tabSnippets`・`#tabPlugins`・`#tabCategory`）、タブの初期化（114〜117 行。`remember_last_tab` で前のタブを覚える） |
| タブを出す条件 | 同 29・42・59・73・87 行 | `manager()->canManageElement('template' / 'chunk' / 'snippet' / 'plugin')`（その種類の `new_*` か `edit_*`）。TV はテンプレートの権限。カテゴリーのタブ（104 行）は無条件 |
| タブの中のボタン | 同 34・51・65・79・93・96 行 | 新規作成（a=19・300・77・23・101 の直書き）。プラグインだけ、`save_plugin` があれば「プラグインの実行順を編集」（a=100、`data-modal` でモーダルに開く） |
| 種類ごとの一覧の取得 | 同 `getArray()` 178〜227 行 | その種類の表とカテゴリー（`categories`）を結合して全件を取る。列は id・名前・説明・`version`、プラグインは `disabled`、チャンクは `published`、TV は `rank`、`requires` を書ける種類（スニペット・プラグイン）は `manifest_path`。カテゴリーが無い行は、SQL の中で言語キー `no_category` の文言を入れる。並びはカテゴリー名・（TV は `rank`）・名前 |
| 種類ごとの一覧の描画 | 同 `createResourceList()` 119〜157 行・`title()` 159〜165 行・`addclass()` 167〜176 行 | カテゴリーごとの入れ子の `<ul>`。行は編集画面へのリンク。テンプレートと TV は名前の前に `[ID]`。無効のプラグインは `class="disabledPlugin"`、非公開のチャンクは `class="unpublished"`。説明は `element_version_html()`・`element_description_html()`・`EvoElementPropertiesForm::unsupportedBadge()` |
| カテゴリー別の一覧 | 同 `createCategoryList()` 229〜352 行 | 管理できる種類（プラグイン・スニペット・チャンク・テンプレート・TV・モジュールの順に取る）を全部取り、`array_multisort()` でカテゴリー名・名前の順に並べる。行は「名前 (種類) - 説明」。`canSaveAnyElement()` の人には、カテゴリー名の横に「カテゴリー名を削除」（`deleteCategory()` 7〜14 行 → `EvoCsrf.post('index.php?a=501&catId=…')`） |
| カテゴリーの削除 | `manager/processors/delete_category.processor.php` | `canSaveAnyElement()` を確かめ、`manager()->deleteCategory()`（`ex_managerapi.php` 754〜781 行。6 つの表の `category` を 0 にしてカテゴリーの行を消す）。戻り先は `index.php?a=76` の直書き（6・11 行）。a=501 は POST だけ（`manager/includes/csrf_token.php` の `csrfProtectedActions()`） |
| 振り分け | `manager/index.php` | 入口の権限 454 行（`canOpenRoute()`）、ヘッダーを出す番号の一覧 461〜524 行、`switch` 526 行〜（`case 76` は 811 行、`case 106` は 688 行）、フッターを出す番号の一覧 893 行。`manager()->setView()`（187 行）が、戻り先の記録（`previous_request_uri`）の対象の番号を `ex_managerapi.php` 614〜625 行の一覧で持つ |
| 入口の権限 | `ex_managerapi.php` | `ELEMENT_TYPES` 31 行、`element.<種類>.manage` 77〜81 行、`element.manager.open` 83〜85 行、`ROUTE_OPERATIONS` 152〜157 行（`'76' => 'element.manager.open'`）、`canOpenRoute()` 1211 行、`canManageElement()` 1274 行、`canOpenElementManager()` 1289 行、`canSaveAnyElement()` 1300 行 |
| 操作ログの名前 | `manager/includes/actionlist.inc.php` 77 行 | `'76' => 'Element management'` |
| メニュー | `manager/frames/menu.php` | 項目の定義 280〜285 行（`element_management` は a=76、`manage_files` は a=31）、`item()` 397 行（数字だけの行き先は `index.php?a=<数字>` にする）、`buildMenu()` 408 行（`topmenu_element` の値を順に見て、`$item` にある名前だけを並べる。無い名前は飛ばす）、`markCurrentMenu()` 36 行（今の URL とクエリが全部合う項目に `aria-current` を付ける） |
| メニューの既定値 | `manager/includes/default.config.php` 93 行 | `'topmenu_element' => 'element_management,manage_files'` |
| 戻り先 | `manager/includes/form_flow.class.inc.php` 25〜37 行 | `SCREENS` の chunk・snippet・template・tmplvar・plugin の `close` が 76。保存（`redirectAfterSave()`）・削除（`EvoElementTypes::deletedUrl()`）・差し戻し（`formUrl()`）がここを引く |
| ダッシュボード | `manager/actions/main/welcome.static.php` 64〜70 行、`manager/media/style/common/welcome.php` 7〜18 行 | 「エレメント管理」のアイコン（プレースホルダ `ResourcesIcon`・`iconElements`）。行き先は a=76 の直書き。出す条件は `canOpenElementManager()` |

### a=76 を直書きしている場所

`grep -rnE "a=76\b|\b76\b"`（`manager/`・`assets/`・`install/`・`.github/`・`.claude/` の `*.php`・`*.js`・`*.tpl`・`*.md`。`assets/plugins/*/tinymce/` と `.agent/plans/archive/` を除く）の結果。

| 場所 | 行 | 今 | この計画での扱い |
| --- | --- | --- | --- |
| `manager/actions/element/mutate_templates.dynamic.php` | 73 | キャンセル `EvoShell.go('index.php?a=76')` | `EvoFormFlow::closeUrl('template')` |
| `manager/actions/element/mutate_tmplvars.dynamic.php` | 321 | 同上 | `closeUrl('tmplvar')` |
| `manager/actions/element/mutate_htmlsnippet.dynamic.php` | 153 | 同上 | `closeUrl('chunk')` |
| `manager/actions/element/mutate_snippet.dynamic.php` | 94 | 同上 | `closeUrl('snippet')` |
| `manager/actions/element/mutate_plugin.dynamic.php` | 228 | 同上 | `closeUrl('plugin')` |
| `manager/actions/element/mutate_plugin_priority.dynamic.php` | 142 | キャンセル（モーダルの外で開いたときの行き先） | `closeUrl('plugin')` |
| `manager/processors/delete_category.processor.php` | 6・11 | `header('Location: index.php?a=76')` | `closeUrl('category')` |
| `manager/actions/main/welcome.static.php` | 68 | `get_icon(..., 76, ...)` | `EvoFormFlow::screen('category', 'close')` |
| `manager/media/style/common/welcome.php` | 14 | `'index.php?a=76'` | `closeUrl('category')` |
| `manager/frames/menu.php` | 282 | `item(lang('element_management'), 76, ...)` | `EvoFormFlow::screen('category', 'close')` |
| `manager/includes/form_flow.class.inc.php` | 26〜30 | `'close' => 76` が 5 つ | 138〜142 にし、`'category' => ['close' => 76]` を足す |
| `manager/index.php` | 513・811・893 | 番号の一覧と `case 76` | 76 は残し、138〜142 を足す |
| `manager/includes/extenders/ex_managerapi.php` | 155・618 | `ROUTE_OPERATIONS`・`setView()` | 76 は残し、138〜142 を足す。82・1265・1283・1285 行のコメントも直す |
| `manager/includes/actionlist.inc.php` | 77 | 操作ログの名前 | 76 は残し、138〜142 を足す |
| `assets/plugins/managermanager/mm.inc.php` | 274 | `case '76'`（コメントを 1 つ出すだけ） | 直さない |
| `assets/docs/permissions.md` | 174・190・236・237・240 | a=76 の説明 | M3 で直す |
| `assets/docs/element-manifest.md` | 243・249 | 「要素の管理 a=76」 | M3 で直す |
| `.claude/skills/adaptive-validation-runner/scripts/smoke-1.2.js` | 30 | 1.2 系のスモークテスト | 直さない |
| `.agent/plans/2026-11-11-permission-model-review.md` ほか `.agent/` の記録 | — | 過去の記録 | 直さない |

モジュールの編集画面にも同じ形の直書きがある（`mutate_module.dynamic.php` 139 行・`mutate_module_resources.dynamic.php` 179 行の `a=106`）。行き先は変わらないが、`closeUrl('module')` にそろえる。

同梱のテーマ（`manager/media/style/` の 7 つ）の `welcome.tpl`・CSS・JS、同梱のモジュール・スニペットには、a=76 と `#elementsPane`・`#tabTemplates` などの参照は無い（`grep -rn "elementsPane\|tabTemplates\|tabVariables\|tabChunks\|tabSnippets\|tabPlugins\|tabCategory\|tpElements"` で、当たるのは `resources.static.php` と、別の画面の `assets/modules/docmanager/templates/main.tpl` の `#tabTemplates` だけ）。

### 外部が依存しうるもの

- URL `index.php?a=76`: ブックマーク、外部のプラグイン・モジュールのリンク、`OnManagerMainFrameHeaderHTMLBlock` などで `$action == 76` を見るプラグイン。
- a=76 の HTML の id（`#elementsPane` と 6 つの `#tab…`）: 外部のテーマの CSS、プラグインが足す JS。
- 設定 `topmenu_element` の中の名前 `element_management`: メニューを並べ替えたサイトの設定値。
- ダッシュボードのプレースホルダ `ResourcesIcon`・`iconElements`: `manager_welcome_tpl` で差し替えたテンプレート。名前は変えない。
- 言語キー `element_management`: この計画で本体が使わなくなる可能性がある（本人の判断 2・6）。外部のプラグイン・テーマが引いているかもしれないので、キーは消さない。

### 関連する決まり

- 権限の判定は ManagerAPI の表を使い、画面ごとに条件を書かない（`assets/docs/permissions.md` の「判定の入口」「画面の入口（ROUTE_OPERATIONS）」）。
- 画面の JS から別の画面へ移るときは `EvoShell.go(url)`。普通のリンク `<a href="index.php?a=…">` はそのままでよい（`assets/docs/jquery-migration.md` の「画面の JS から別の画面へ移る」）。
- 確認して POST するリンクは、`data-evo-post` と `data-evo-confirm`（`manager/media/script/csrf.js` の先頭）。自前のダイアログは作らない（`assets/docs/manager-dialog.md`）。
- マイグレーションは利用者の設定を上書きしない。直すのは古い既定値のままの行だけ（`assets/docs/migrations.md` の「決まり」）。前例は `20261107_112600_retire_manager_messages.php`（`topmenu_user`）・`20261214_120000_add_login_history_menu.php`（`topmenu_reports`）。
- 新しい言語キーは日本語と英語の両方に足す。書き方と表記は `assets/docs/ui-wording.md`（CI の `.github/scripts/lang-key-lint.php` が片方だけのキーを検出する）。
- 動きを変えたものは `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に書く。
- PHP は 7.4 で動く書き方にする（`match`・名前付き引数などを使わない）。

## Plan of Work

### 入口

種類ごとの一覧に、新しい画面の番号を割り当てる（選んだ理由と代替案は Decision Log）。

| 番号 | 画面 | 種類（`EvoElementTypes` のキー） | 開くのに要る操作 |
| --- | --- | --- | --- |
| 138 | テンプレートの一覧 | `template` | `element.template.manage` |
| 139 | テンプレート変数の一覧 | `tmplvar` | `element.tmplvar.manage`（新設。`new_template` か `edit_template`） |
| 140 | チャンクの一覧 | `chunk` | `element.chunk.manage` |
| 141 | スニペットの一覧 | `snippet` | `element.snippet.manage` |
| 142 | プラグインの一覧 | `plugin` | `element.plugin.manage` |
| 76 | 全種類をカテゴリー別に並べる画面（今の「エレメント一覧」タブ） | — | `element.manager.open`（今のまま） |

138〜142 は 1 つの画面のファイル（`manager/actions/element/element_list.static.php`）が受け、`EvoElementTypes::typeByListAction()` で番号から種類を引く。番号の正は `EvoFormFlow::SCREENS` の `close`。a=76 は `resources.static.php` を `element_categories.static.php` に名前を替え、タブをやめてカテゴリー別の一覧だけにする。

### 一覧の取得・描画の共通化

`EvoElementTypes` の定義に、一覧に要る種類ごとの違いを足す。

- `title`（6 種類）: 種類の名前の言語キー。今のタブの見出しと、カテゴリー別の一覧の「(種類)」と同じ `manage_templates`・`tmplvars`・`manage_htmlsnippets`・`manage_snippets`・`manage_plugins`・`modules`。
- `dim`（プラグインとチャンク）: 行を薄く出す条件。プラグインは `['field' => 'disabled', 'value' => '1', 'class' => 'disabledPlugin']`、チャンクは `['field' => 'published', 'value' => '0', 'class' => 'unpublished']`。
- `list`（一覧の画面を持つ 5 種類。モジュールには書かない）: `show_id`（名前の前に `[ID]` を出すか。テンプレートと TV）、`order`（並びに足す列。TV の `rank`）。M2 で、画面の名前の言語キー `title`・説明の言語キー `intro`・新規作成ボタンの言語キー `new_label`・種類だけのボタン `extra_actions` を足す。

新しいクラス `EvoElementList`（`manager/includes/element_list.class.inc.php`）に、取得と描画を置く。

- `rows(string $type): array`: 1 種類の全件を、カテゴリーと結合して取る。列は id・`name`（名前の列の別名）・`description`・`version`・`category`（無い行は `no_category` の文言。今と同じく SQL の中で入れる）・`category_id`（無い行は NULL）、`dim` の列、`requires` を書ける種類は `manifest_path`。並びは `category`・（`list.order`）・`name`・id。
- `renderType(string $type): string`: 種類の一覧（カテゴリーごとの入れ子の `<ul>`）。今の `createResourceList()` と同じ DOM。
- `renderCategories(): string`: カテゴリー別の一覧。`manager()->canManageElement($type)` の種類だけを取って並べる。今の `createCategoryList()` と同じ DOM を、`echo` せず文字列で返す。

値は出す直前に `hsc()` する。`[+name+]` を `str_replace()` で差し込む今の作りは `sprintf()` に替える（名前に `[+id+]` などの文字があると置き換わるため）。

### カテゴリー別の画面（a=76）

タブの無い 1 枚の画面にする。見出しは本人の判断 2 の名前、説明は今の `category_msg`、ボタンはキャンセル（a=2）。カテゴリーを消すリンクは、インラインの `javascript:deleteCategory()` をやめ、`<a href="index.php?a=501&amp;catId=12" data-evo-post data-evo-confirm="…" data-evo-confirm-title="…">` にする（確認の文は今と同じ `confirm_delete_category`、見出しは `delete_category`）。消したあとは a=76 に戻る。

### メニューと既定値の移行

`menu.php` で、`EvoElementTypes::listTypes()` を回して `<種類>_list` の項目を作る（行き先は `EvoFormFlow::screen($type, 'close')`、出す条件は `manager()->canOpenRoute(<その番号>)`、名前は定義の `list.title`）。`element_management` は a=76 の項目として残す。`default.config.php` の `topmenu_element` を新しい既定値にし、マイグレーションを 1 本足す。DB の値が旧既定値 `element_management,manage_files` と同じときだけ新しい既定値にする。違う値（並べ替えたサイト）は書き換えず、新しい項目の名前が 1 つも入っていなければ、足せる名前をシステムログに 1 行残す。行が無いサイト（グローバル設定を保存したことが無い）は、`default.config.php` の新しい既定値がそのまま使われる。

### 権限

メニュー・直接の URL・操作のどれも、同じ判定を通る。

| 入口 | 確かめる場所 | 判定 |
| --- | --- | --- |
| メニューの項目（5 種類） | `menu.php` | `canOpenRoute(138〜142)` |
| 一覧の URL を直接開く（全体の読み込み・断片） | `manager/index.php` 454 行 | `canOpenRoute()`（通らなければエラー 3） |
| 「〜を作成」ボタン | `element_list.static.php` | `hasPermission(<permissions.new>)` |
| 「プラグインの実行順を編集」 | 同上（定義の `extra_actions`） | `hasPermission('save_plugin')`（今と同じ。a=100 の先頭も同じ権限を確かめる） |
| 行のリンク（編集画面） | 押した先の `openElementForm()` | 今のまま |
| a=76 | `manager/index.php` 454 行 | `element.manager.open`（今のまま） |
| カテゴリーを消すリンク・処理 | `EvoElementList::renderCategories()`・`delete_category.processor.php` | `canSaveAnyElement()`（今のまま） |

### 戻り先

`EvoFormFlow::SCREENS` の `close` を替えるだけで、次の全部がその種類の一覧へ向く: 保存して閉じる（`redirectAfterSave()`）、削除（`EvoElementTypes::deletedUrl()`。プラグインは `refresh=reload` 付き）、入力エラーで mode が空のときの差し戻し（`formUrl()`）。直書きの 9 か所（「a=76 を直書きしている場所」の表）は `closeUrl()` に替える。複製のあと（複製してできたものの編集画面）・TV の順位（a=117。テンプレートの編集画面へ戻る）・manifest.json の生成（a=137。編集画面へ戻る）は、一覧へ戻らないので変わらない。プラグインの実行順（a=100）は、モーダルで開いたときは閉じるだけ、直接開いたときのキャンセルがプラグインの一覧へ向く。

### 本人の判断が要ること

どれも、サイトを使う人から見える動きか、既存のサイトとの互換に関わる。計画は「推奨」で仮置きしてある。別の案を選んだら、M0 で Decision Log と Concrete Steps を直してから実装に入る。

1. 前の URL `index.php?a=76` を開いたとき（ブックマーク・外部のプラグインのリンク）
    - 推奨: a=76 を、全種類をカテゴリー別に並べる画面として使い続ける。例: ブックマークした `…/manager/index.php?a=76` を開くと、タブの無い 1 枚の画面に、テンプレート・テンプレート変数・チャンク・スニペット・プラグイン・モジュールがカテゴリーごとに並び、名前を押すと編集画面へ進む。今の「エレメント一覧」タブの中身がそのまま出る形。転送の処理を本体に足さずに、前の URL が生きる。
    - 別案: a=76 を開くと、その人が開ける最初の種類の一覧へ転送する。例: 管理者は「テンプレートの一覧」に、チャンクだけ触れるロールは「チャンクの一覧」に着く。カテゴリー別の画面は新しい番号（a=143）になる。転送の処理を本体に持ち続ける。
    - 別案: a=76 をやめる。開くと「未実装の機能」の画面になり、ブックマークと外部のリンクは切れる。
2. 画面とメニューの名前
    - 推奨: 「テンプレート一覧」「テンプレート変数一覧」「チャンク一覧」「スニペット一覧」「プラグイン一覧」。メニューの項目も画面の見出しも同じ名前にする。「リソース一覧」と同じ付け方で、問い合わせで「チャンク一覧で」と一言で通じ、編集画面（「チャンクの作成/編集」）と取り違えない。言語キーを 5 つ足す。
    - 別案: 今のタブの名前のまま「テンプレート」「テンプレート変数」「チャンク」「スニペット」「プラグイン」。メニューが短く、言語キーは足さない。編集画面と区別しにくい。
    - カテゴリー別の画面の名前は、推奨が今のタブ名のままの「エレメント一覧」。別案は「カテゴリー別エレメント一覧」「エレメントカテゴリー」。
3. メニュー「エレメント」の並び
    - 推奨: テンプレート一覧 / テンプレート変数一覧 / チャンク一覧 / スニペット一覧 / プラグイン一覧 / エレメント一覧 / ファイルマネージャー。今のタブの並びのあとに、今のメニューの並びを続ける。
    - 別案: エレメント一覧を先頭に置く（全体を見てから種類へ、の順）。
4. ファイルマネージャーの位置
    - 推奨: メニュー「エレメント」の最後のまま（Issue も「維持する」）。
    - 別案: 「ツール」へ移す。`topmenu_tools` の既定値も変わり、マイグレーションが 2 つの設定を扱う。「エレメント」は種類の一覧だけになる。
5. メニューを並べ替えていたサイト（`topmenu_element` を変えたサイト）。例: `element_management,manage_files,bk_manager` にしていたサイト
    - 推奨: 書き換えない。「エレメント一覧」（a=76）と、足していた項目はそのまま出る。種類ごとの 5 項目は自動では出ず、グローバル設定の「メニュー」に `template_list` などを足すと出る。アップデートのとき、足せる名前をシステムログに 1 行残す。保存・削除のあとは、メニューに無くてもその種類の一覧に着く。
    - 別案: `element_management` の前に 5 つの名前を差し込む。並べ替えた値を書き換えることになり、`migrations.md` の「利用者の設定を上書きしない」の例外を足す。
6. ダッシュボードの「エレメント管理」のアイコン
    - 推奨: アイコンは 1 つのまま、行き先は a=76。文言は画面の名前（判断 2）に合わせる。
    - 別案: 行き先を、その人が開ける最初の種類の一覧にする。／種類ごとにアイコンを 5 つ並べる。／アイコンをやめる。
7. 今の a=76 のタブの HTML が無くなること
    - `#elementsPane`・`#tabTemplates`・`#tabVariables`・`#tabChunks`・`#tabSnippets`・`#tabPlugins`・`#tabCategory` が無くなる。外部のテーマの CSS やプラグインの JS がこの id に当てていると、効かなくなる。同梱のものは使っていない。
    - 推奨: 互換の id は残さず、`deprecations.md` の「1.4 で消した・変えたもの」に書く。残す案は、a=76 をタブのまま残すことになり、Issue の目的と合わない。

別の案を選んだときに変わる所: 判断 1 の転送は、`case 76` を `header.inc.php` より前で転送する処理に替え（76 をヘッダー・フッターの一覧から外す）、カテゴリー別の画面に a=143 を足す（`SCREENS` の `category`・`ROUTE_OPERATIONS`・`actionlist.inc.php`・`setView()`）。`element_management` の項目の行き先もそれに合わせる。判断 2 の別案は、`list.title` を足さず `title` を使う。判断 3・4 は既定値の文字列とマイグレーションの `$new` だけ。判断 5 の別案はマイグレーションの中身。判断 6 は `welcome.static.php` と `common/welcome.php`。

### PR の分け方

- PR 1（M1。ブランチ `feat/2089-element-type-screens`、base は `main`、本文に `Refs #2089`）: 共通化だけ。a=76 の見た目と動きは変わらない。
- PR 2（M2・M3。PR 1 のブランチから切った `feat/2089-element-menu-switch`、base は PR 1 のブランチ。PR 1 のマージ後に base を `main` へ替える。本文に `Closes #2089`）: 画面を分ける・メニュー・戻り先・マイグレーション・文言・docs・smoke.js。

PR のタイトルと本文は `.github/codex-pr-rules.md` に従う。

## Concrete Steps

`<work>` は作業用ディレクトリ（リポジトリの外）。検証環境の名前は `evo-validate-2089` とし、`docker compose` と同梱スクリプトの先頭に毎回 `EVO_VALIDATE_NAME=evo-validate-2089`（と決めたアドレス・ポート）を付ける。起動・Playwright・後片付けは `.claude/skills/adaptive-validation-runner/SKILL.md` と `references/environment.md` に従う。

### M0: 本人の判断の確定と、main の出力の記録

1. 「本人の判断が要ること」の 7 つの答えを Decision Log に書く。推奨と違う答えがあれば、Plan of Work と以下の手順を直す。
2. 検証環境を main のコードで立てる（作業ブランチは main の `e1f22beff` から切ってあり、M1 の変更を入れる前はコードが main と同じ。M1 に入る前にここまで済ませる）。
    - 実行: `environment.md` の「並走するとき」で同じ名前の環境とポートの空きを確かめてから、「起動からスモークテストまで」の 1〜4（`setup-site.js --sample --editor`）。
    - 期待: `.github/validation/smoke.js` が全部 PASS。
3. 権限の違う利用者を作る。どれも、どのユーザーグループにも入れない（`member_groups` に行を足さない）。既定のロール（1〜3）とは別のロールにする。
    - 実行: `docker exec -w /var/www/html evo-validate-2089-app php evo.php db:describe user_roles` で列を確かめ、`docker exec evo-validate-2089-db mariadb -uuser -ppassword evodb -e "…"` で、ロール 3 の行を一時表に写し、id と名前を替え、エレメントの 21 列（`edit_/new_/save_/delete_` の `template`・`snippet`・`chunk`・`plugin`・`module` と `exec_module`）を 0 にしてから下の表の列だけ 1 にして、`user_roles` に入れる。利用者は `setup-site.js` の `createEditor()` と同じ 2 つの INSERT（`manager_users` と `user_attributes`）で作る。

      | 利用者 | ロール（id） | 1 にする列 |
      | --- | --- | --- |
      | `u_tpl` | 101 | `edit_template`・`new_template`・`save_template`・`delete_template` |
      | `u_chunk_ro` | 102 | `edit_chunk` だけ |
      | `u_plugin` | 103 | `edit_plugin`・`new_plugin`・`save_plugin`・`delete_plugin` |
      | `u_module` | 104 | `edit_module`・`new_module`・`save_module`・`delete_module` |
      | `u_none` | 105 | なし |

    - 期待: 5 人ともログインでき、`admin`・`editor` と合わせて 7 人になる。`editor`（ロール 3）のエレメントの権限は `php evo.php db:query "SELECT * FROM modx_user_roles WHERE id=3"` で読んで控える。
4. サンプルのデータに、状態の違う行を足す: 無効のプラグイン 1 つ、非公開のチャンク 1 つ、カテゴリーなしのテンプレート 1 つ、`rank` が名前の順と逆の TV 2 つ（同じカテゴリー）、モジュール 1 つ（カテゴリーあり）、どのエレメントも持たないカテゴリー 0、エレメントを 2 種類以上持つカテゴリー 1 つ。管理画面か SQL で足し、足した内容を `<work>/fixture.sql` に残す。
5. main の a=76 の出力を記録する。
    - 編集: `<work>/capture-76.js`（`.github/validation/lib.js` の `login()` を使う）。7 人それぞれで `index.php?a=76` を全体の読み込みで取り（`page.request.get()`）、応答の HTML を `DOMParser` に通して、`.tab-page` ごとに「id・最後の `ul`（`.actionButtons` でないもの）の `outerHTML`・`ul.actionButtons` のリンクの `href` と文言」を JSON にする。開けない利用者は、応答の本文にエラーの画面が出たことを記録する。メニュー（`index.php?a=1&f=menu` を `X-Evo-Shell: 1` 付きで取る）の `#menu2` の項目の `href` と文言も記録する。
    - 実行: `EVO_VALIDATE_NAME=evo-validate-2089 NODE_PATH=<work>/pw/node_modules node <work>/capture-76.js > <work>/main-76.json`
    - 期待: `admin` は 6 つのタブ、`u_tpl` はテンプレート・テンプレート変数・カテゴリーの 3 つ、`u_chunk_ro` はチャンクとカテゴリー、`u_plugin` はプラグインとカテゴリー、`u_module`・`u_none` はエラー 3 の画面。
6. DB を控える: `docker exec -w /var/www/html evo-validate-2089-app php evo.php db:export > <work>/db-main.sql`（`db:export` の引数は `manager/includes/cli/README.md` で確かめる）。

### M1: 一覧の取得・描画の共通化（PR 1）

1. 編集: `manager/includes/element_types.class.inc.php`。6 種類に `title`、プラグインとチャンクに `dim`、5 種類に `list`（`show_id`・`order`）を足す（値は Plan of Work）。docblock に 3 つのキーの説明を足す。`listTypes()`（`list` を持つ種類のキーの配列）を足す。
2. 編集（新規）: `manager/includes/element_list.class.inc.php`。`EvoElementList` の `rows()`・`renderType()`・`renderCategories()`。先頭で `element_properties_form.class.inc.php` を `require_once` する（`unsupportedBadge()` のため）。
    - `rows()`: `db()->select()` で、`[+prefix+]<表> e LEFT JOIN [+prefix+]categories c ON e.category = c.id`。列は表の別名を付けて書く（`rank` は MySQL 8 の予約語なので `e.rank` と書く）。`no_category` の文言は `db()->escape()` して SQL に入れる（今の `getArray()` の 184・207 行と同じ）。
    - `renderType()`: 行が無いときは今と同じく `<ul>` の中に `no_results` の文言。行のリンクは `EvoFormFlow::url(['id' => …, 'a' => EvoFormFlow::screen($type, 'edit')])` を `hsc()` して出す（今の HTML は `index.php?id=5&amp;a=16`。クエリの並びを今と同じ id・a にする）。右から左の言語（`$modx_textdir === 'rtl'`）では、今と同じく名前のあとに `&rlm;`。
    - `renderCategories()`: 種類を取る順は、プラグイン・スニペット・チャンク・テンプレート・TV・モジュール（クラスの定数に持つ）。並べ替えは今と同じ `array_multisort($category, SORT_ASC, $name, SORT_ASC, $rows)`。カテゴリーを消すリンクは、この段階では今のまま（`javascript:deleteCategory('12')`）。出す条件は `category_id` が NULL でなく、`canSaveAnyElement()` のとき。説明は今と同じ（`element_version_html()` と `element_description_html()`。`unsupportedBadge()` は付けない）。
3. 編集: `manager/includes/extenders/ex_managerapi.php`。`OPERATION_PERMISSIONS` に `'element.tmplvar.manage' => ['any' => ['new_template', 'edit_template']]`、`ELEMENT_TYPES` に `'tmplvar'` を足す。`canManageElement()` の docblock の種類の一覧を直す。
4. 編集: `manager/actions/element/resources.static.php`。先頭の `require_once` を `element_list.class.inc.php` に替え、5 つのタブの `createResourceList(...)` を `EvoElementList::renderType('<種類>')` に、`createCategoryList()` を `EvoElementList::renderCategories()` に替える。関数 `createResourceList()`・`title()`・`addclass()`・`getArray()`・`createCategoryList()` を消す。タブ・ボタン・`deleteCategory()` の JS は触らない。
5. 編集: `tests/bootstrap.php` に `form_flow.class.inc.php` と `element_types.class.inc.php` の `require_once` を足し、`tests/Unit/ElementTypesTest.php` を作る。確かめること: 6 種類に `title` がある、`listTypes()` が 5 種類（モジュールを含まない）、`dim` を持つのはプラグインとチャンクだけで `field`・`value`・`class` がそろっている、`list.order` を持つのは `tmplvar` だけ。
6. 実行と期待:
    - `docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in manager/includes/element_list.class.inc.php manager/includes/element_types.class.inc.php manager/includes/extenders/ex_managerapi.php manager/actions/element/resources.static.php; do php -l $f; done'` → 4 つとも `No syntax errors detected`。
    - `assets/docs/testing.md` の「実行」の 2 行（`composer:2 install` と `php:7.4-cli vendor/bin/phpunit`）→ 全部通る。`php:8.5-cli` でも通る。
    - 検証環境を作業ブランチのコードにし（数秒待つ）、`<work>/capture-76.js` を流して `<work>/m1-76.json` を作る。`diff <work>/main-76.json <work>/m1-76.json` → 差が無い（7 人とも、タブごとの一覧の DOM・ボタン・メニューが main と同じ）。差が出たら、main の出力に合わせて `EvoElementList` を直す。
    - `smoke.js` が全部 PASS。
7. コミットと PR 1。doc の変更は無い（`EvoElementList` の使い方は docblock に書く）。

### M2: 種類ごとの画面・メニュー・戻り先・マイグレーション（PR 2 の前半）

PR 1 のブランチから `feat/2089-element-menu-switch` を切る。

1. 編集: `manager/includes/form_flow.class.inc.php`。`SCREENS` の `close` を、template 138・tmplvar 139・chunk 140・snippet 141・plugin 142 にし、`'category' => ['close' => 76]` を足す（コメントに「全種類をカテゴリー別に並べる画面。カテゴリーの削除のあとの戻り先」）。`closeUrl(string $kind, array $extra = []): string`（`url(['a' => screen($kind, 'close')] + $extra)`）を足し、`afterSaveUrl()` の close の分岐と `EvoElementTypes::deletedUrl()` をこれで書く。
2. 編集: `manager/includes/element_types.class.inc.php`。`list` に `title`（判断 2 の言語キー）・`intro`（`template_management_msg`・`tmplvars_management_msg`・`htmlsnippet_management_msg`・`snippet_management_msg`・`plugin_management_msg`）・`new_label`（`new_template`・`new_tmplvars`・`new_htmlsnippet`・`new_snippet`・`new_plugin`）を足す。プラグインに `'extra_actions' => [['label' => 'plugin_priority', 'action' => 100, 'permission' => 'save_plugin', 'modal' => true]]`。`typeByListAction(int $action): ?string`（`listTypes()` を回し、`EvoFormFlow::screen($type, 'close')` が合う種類。無ければ null）を足す。
3. 編集（新規）: `manager/actions/element/element_list.static.php`。先頭の決まり文句（`if (!isset($modx) || !evo()->isLoggedin()) exit;`）のあと、`EvoElementTypes::typeByListAction((int) manager()->action)` で種類を引く（null なら `exit`）。出すもの: `<h1>`（`list.title`）、`#actions` の `ul.actionButtons`（`hasPermission(<permissions.new>)` のとき `<a class="default" href="index.php?a=<新規の番号>">`、`extra_actions` は権限があるとき `<a href="index.php?a=100" data-modal>`、最後にキャンセル `EvoShell.go('index.php?a=2')`）、`<div class="section"><div class="sectionBody" data-element-list="<種類>">` の中に説明（`list.intro`）と `EvoElementList::renderType($type)`。番号は `EvoFormFlow::screen()` から作り、数字を書かない。
4. 編集: `git mv manager/actions/element/resources.static.php manager/actions/element/element_categories.static.php`。タブと `WebFXTabPane` の初期化、`deleteCategory()` の JS を消し、`<h1>`（判断 2 の名前）・キャンセル・`<div class="sectionBody" data-element-categories>` の中に `category_msg` と `EvoElementList::renderCategories()` だけにする。`renderCategories()` のカテゴリーを消すリンクを `data-evo-post`・`data-evo-confirm`（値は `hsc(lang('confirm_delete_category'))`）・`data-evo-confirm-title`（`hsc(lang('delete_category'))`）の形に替える。
5. 編集: `manager/index.php`。ヘッダーを出す番号の一覧（461〜524 行）とフッターを出す番号の一覧（893 行）の両方に 138〜142 を足す。`switch` に `case 138:`〜`case 142:` → `element/element_list.static.php` を足し、`case 76` の読むファイルを `element/element_categories.static.php` にする。
6. 編集: `manager/includes/extenders/ex_managerapi.php`。`ROUTE_OPERATIONS` に 138〜142（Plan of Work の表）を足す。`setView()` の番号の一覧（618 行）に 138〜142 を足す。82・1265・1283〜1285 行のコメントと、`canManageElement()`・`canOpenElementManager()`・`canSaveAnyElement()` の docblock の「使う場所」を新しい画面に合わせる。
7. 編集: `manager/includes/actionlist.inc.php`。`'138' => 'Viewing templates'`・`'139' => 'Viewing template variables'`・`'140' => 'Viewing chunks'`・`'141' => 'Viewing snippets'`・`'142' => 'Viewing plugins'` を足す。76 は `'Viewing elements by category'` にする。
8. 編集: `manager/frames/menu.php`（280〜283 行）。`foreach (EvoElementTypes::listTypes() as $type)` で `$item["{$type}_list"] = item(lang(<list.title>), <番号>, manager()->canOpenRoute(<番号>))` を作る。`element_management` は名前を判断 2 の言語キーに、番号を `EvoFormFlow::screen('category', 'close')` にする。
9. 編集: `manager/includes/default.config.php`（93 行）を新しい既定値にする。
10. マイグレーションを作る。
    - 実行: `docker exec -w /var/www/html evo-validate-2089-app php evo.php make:migration split_element_menu` → `manager/includes/migrations/<YYYYMMDD_HHMMSS>_split_element_menu.php` ができる。ID が、そのとき main にある最後のマイグレーションより後ろになることを確かめる。
    - 編集: 中身は `20261214_120000_add_login_history_menu.php` と同じ形。`system_settings` が無ければ何もしない。`$m->setting('topmenu_element')` が `element_management,manage_files` と同じなら `$m->saveSetting()` で新しい既定値にして `$m->log('Updated the setting', [...])`。行があり、値が違い、5 つの新しい名前のどれも含まないときは、`$m->log('Kept the customized setting. Add these names to show the element list screens', ['setting' => 'topmenu_element', 'names' => 'template_list,tmplvar_list,chunk_list,snippet_list,plugin_list'])`。先頭のコメントに、何をするかと 2 回目は何もしないことを書く。
11. 編集: 戻り先の直書き（「a=76 を直書きしている場所」の表）。5 つの `mutate_*.dynamic.php` のキャンセルは `'onclick' => hsc('EvoShell.go(' . js_literal(EvoFormFlow::closeUrl('<種類>')) . ');')`（`manager()->ab()` は属性をエスケープしない。`html_tag()` が値をそのまま `"` で囲むため）。`mutate_module.dynamic.php` 139 行も同じ形で `closeUrl('module')`。`mutate_module_resources.dynamic.php` 179 行は `href="<?= hsc(EvoFormFlow::closeUrl('module')) ?>"`。`mutate_plugin_priority.dynamic.php` 142 行は `evoCancelPluginPriority(this, <?= hsc(js_literal(EvoFormFlow::closeUrl('plugin'))) ?>)`。`delete_category.processor.php` の 2 か所は `header('Location: ' . EvoFormFlow::closeUrl('category'))`。
12. 編集: `manager/actions/main/welcome.static.php`（68 行）と `manager/media/style/common/welcome.php`（14・15 行）。行き先を `EvoFormFlow` から作り、文言を判断 6 に合わせる。
13. 編集: `tests/Unit/ElementTypesTest.php` に足す。5 種類の `EvoFormFlow::screen($type, 'close')` が互いに違い 76 でも 106 でもない、`typeByListAction()` がその番号から種類を返す、76・106・0 は null、`EvoFormFlow::screen('category', 'close')` が 76、`closeUrl('template')` が `index.php?a=138`。
14. 実行と期待:
    - `php -l`（M1 の 6 と同じ形で、触った PHP 全部）と PHPUnit（7.4 と 8.5）が通る。
    - `grep -rn "a=76" manager/ --include=*.php` → 当たらない（コメントの「a=76」を除く）。`grep -rn "createResourceList\|createCategoryList\|resources\.static" manager/` → 当たらない。
    - Validation and Acceptance の「画面」「権限」「戻り先」「メニューの設定」の表を、検証環境で確かめる。

### M3: 文言・docs・smoke.js・通しの検証・お試し環境（PR 2 の後半）

1. 編集: `manager/includes/lang/ja.php`・`en.php`。判断 2 が推奨のとおりなら、`template_list`（テンプレート一覧 / Template List）・`tmplvar_list`（テンプレート変数一覧 / Template Variable List）・`chunk_list`（チャンク一覧 / Chunk List）・`snippet_list`（スニペット一覧 / Snippet List）・`plugin_list`（プラグイン一覧 / Plugin List）を足す（同じ名前のキーが無いことは `grep` で確かめた）。英語の `delete_category` を `'Delete category name'` に直す。`template_management_msg` の「カッコ内の数字はテンプレートIDです」など、説明がタブの前提になっていないかを読み、画面と食い違うものだけ直す。`element_management` のキーは残す。
    - 実行: `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/lang-key-lint.php` → 違反なし（CI は ubuntu-latest の PHP で流すので、lint のスクリプトは 8 系で動かす）。
2. 編集: `.github/validation/smoke.js`。管理者でログインしたページで、138〜142 と 76 について次を足す。
    - シェルの移動: `EvoShell.navigate('index.php?a=<番号>')` の応答が `X-Evo-Pane: 1` で `<html` を含まず、`#mainPane` と `#topMenu` が 1 つずつで、`#mainPane [data-element-list="<種類>"]`（76 は `[data-element-categories]`）がある。
    - 全体の読み込み: `page.goto(config.manager + 'index.php?a=<番号>')` が 200 で、`#topMenu` と `#mainPane` が 1 つずつあり、同じ要素があり、本文に `Fatal error`・`Parse error`・`SQL syntax` が無い。
    - 実行: `EVO_VALIDATE_NAME=evo-validate-2089 NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js` → 全部 PASS（足した 12 項目を含む）。main のコードで流すと、138〜142 の項目が FAIL になる（項目が新しい画面を実際に見ていることの確かめ）。
3. 編集: docs。
    - `assets/docs/permissions.md`: 174・190・236・237・240 行と「画面の入口（ROUTE_OPERATIONS）」の節を、種類ごとの一覧（a=138〜142。`element.<種類>.manage`、TV は `element.tmplvar.manage`）と a=76（`element.manager.open`）に合わせる。`canManageElement()` が 6 種類を受けること、「〜を作成」ボタンが `new_*` で出ることを書く。
    - `assets/docs/element-manifest.md` 243・249 行: 「要素の管理 a=76」を、種類ごとの一覧とカテゴリー別の一覧に直す。
    - `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に節を足す: エレメント管理（a=76）を種類ごとの画面に分けたこと、a=76 の今の動き（判断 1）、無くなった id（判断 7）、`topmenu_element` の既定値と、並べ替えたサイトで足す名前（判断 5）、保存・削除のあとの戻り先が種類の一覧になったこと。警告: システムログ（並べ替えたサイトだけ）。
    - `assets/docs/core-issues.md` の「画面の番号（a）の登録が何か所にも分かれている」: この計画で直していないので、状況は書き足さない。
    - 実行: `/doc-audit`（doc-maintainer スキル）と `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/doc-ref-lint.php` → `0 violations`。
4. 通しの検証（Validation and Acceptance の全部）。結果は PR 2 の本文の `確認手順` に表で書く。
5. 配布 zip の大きさを main と比べる（`.github/scripts/build-release-zip.sh`。使い方は先頭のコメント）。差を PR の本文に書く。
6. お試し環境を本人に渡す（下の「お試し環境」）。本人の確認が済んでから、PR 2 をレビューに出す。
7. Issue の完了条件の 5 つを 1 つずつ確かめ、`.agent/PLANS.md` の決まりどおり「ExecPlan の実装と検証が完了した」ことを告げて、本人の確認を待つ（完了処理はそのあと）。

### お試し環境

画面の使い勝手が変わる M2・M3 のあと、本人が Windows 側のブラウザで触れる環境を渡す。

1. 検証で使った環境とは別に立てる（名前 `evo-try-2089`）。本人のブラウザから開くので `EVO_BIND_IP` は `127.0.0.1` のままにし、80 番が埋まっていれば `EVO_HTTP_PORT`（例: 8089）、8025 番が埋まっていれば `EVO_MAILPIT_PORT` を変える。アドレスとポートはインストールの前に決める（`environment.md` の「並走するとき」）。
2. PR 2 のブランチのコードで `setup-site.js --sample --editor` を流し、M0 の 3・4 の利用者とデータを入れる。
3. 渡す前に、curl でログインして応答の `Location` がそのポートのままかを確かめる（`environment.md` の「既知の落とし穴」）。
4. 本人に伝えること: URL（`http://localhost:8089/manager/` など）、利用者とパスワード（`admin`・`editor`・`u_tpl`・`u_chunk_ro`・`u_plugin`・`u_module`・`u_none`）、見てほしい所（メニュー「エレメント」の並びと名前、各一覧、保存して閉じる・削除・キャンセルのあとの行き先、エレメント一覧でのカテゴリーの削除、ダッシュボードのアイコン、テーマを替えたときのメニューの折り返し）。
5. 環境は本人の確認が済むまで残す。直しが出たら PR 2 のブランチに積み、数秒待ってから見直してもらう。済んだら `environment.md` の「後片付け」で消す。

## Validation and Acceptance

確かめる利用者は M0 の 7 人（`admin`・`editor`・`u_tpl`・`u_chunk_ro`・`u_plugin`・`u_module`・`u_none`）。URL を開く確かめは、どれも「シェルの移動（`EvoShell.navigate()`）」と「全体の読み込み（`page.goto()`）」の 2 通りで行う。

### main と同じであること（M1・M2）

| 見るもの | 比べ方 | 期待 |
| --- | --- | --- |
| a=76 の 6 つのタブの一覧（M1） | `<work>/main-76.json` と `<work>/m1-76.json` の `diff` | 7 人とも差が無い |
| 種類ごとの一覧（M2） | a=138〜142 の `[data-element-list] > ul` の `outerHTML` と、`main-76.json` の同じ種類のタブの一覧 | 7 人とも同じ（カテゴリーの並び、TV の `rank` の順、`[ID]`、`disabledPlugin`・`unpublished`、説明・バージョン・「動かない」の知らせ） |
| カテゴリー別の一覧（M2） | a=76 の `[data-element-categories] > ul` と、`main-76.json` の `#tabCategory` の一覧 | カテゴリーを消すリンクの属性（`href`・`data-evo-*`）のほかは同じ |
| 取得の範囲（M2） | DB の一般ログを表に取って a=138 を開く（`docker exec evo-validate-2089-db mariadb -uroot -ppassword -e "SET GLOBAL log_output='TABLE'; SET GLOBAL general_log=1"` → 開く → `SELECT argument FROM mysql.general_log WHERE argument LIKE '%site_%'` → `general_log=0` に戻す） | `site_templates` と `categories` だけを読み、`site_snippets`・`site_htmlsnippets`・`site_plugins`・`site_tmplvars`・`site_modules` の一覧の SELECT が無い。a=139〜142 も同じく、その種類の表だけ |

### 画面（M2・M3）

- メニュー「エレメント」に、判断 3 の並びで 7 項目が出る（`admin`）。項目を押すと本文だけが替わり、押した項目に `aria-current="page"` が付く。
- 各一覧に、見出し・「〜を作成」・キャンセル・説明・カテゴリーごとの一覧が出る。プラグインの一覧だけに「プラグインの実行順を編集」が出て、押すとモーダルで開き、キャンセルでモーダルが閉じる。`index.php?a=100` を直接開いたときのキャンセルは、プラグインの一覧（a=142）へ移る。
- a=76 にタブが無く、全種類がカテゴリー別に並ぶ。「カテゴリー名を削除」を押すと確認のダイアログ（`EvoDialog`）が出て、OK でカテゴリーが消えて a=76 に戻り、そのカテゴリーのエレメントが「カテゴリーなし」に並ぶ。キャンセルでは何も起きない。`index.php?a=501&catId=<id>` を GET で開くと 405。
- 行が 1 つも無い種類（検証用にスニペットを全部消した DB）では、一覧に「何もありません」が出て、エラーにならない。
- 7 つのテーマ（`manager_theme` を `AromaHop`・`AuroraFlow`・`RevoClassic`・`RevoStyle`・`RubberWhite`・`SakuraFlow`・`SoftSlate` に替え、`php evo.php cache:clear`）で、5 つの一覧と a=76 を幅 1280px と 1024px で撮る。メニューの帯が折り返しても本文の上に重ならない（`--shell-menu-height` が帯の下端に合う）、見出し・ボタンの帯・一覧が崩れない。RevoStyle は凍結のテーマなので、崩れが無いことだけを見る。
- ダッシュボードのアイコンが判断 6 のとおりの文言と行き先になる（既定のテンプレートと、`manager/media/style/common/welcome.tpl` の両方）。

### 権限（M2）

| 利用者 | メニュー「エレメント」に出る一覧 | a=138 | a=139 | a=140 | a=141 | a=142 | a=76 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `admin` | 5 つとエレメント一覧 | 開く | 開く | 開く | 開く | 開く | 開く（6 種類） |
| `u_tpl` | テンプレート・テンプレート変数・エレメント一覧 | 開く | 開く | エラー 3 | エラー 3 | エラー 3 | 開く（テンプレートと TV だけ） |
| `u_chunk_ro` | チャンク・エレメント一覧 | エラー 3 | エラー 3 | 開く（「チャンクを作成」は出ない） | エラー 3 | エラー 3 | 開く（チャンクだけ。カテゴリーを消すリンクは出ない） |
| `u_plugin` | プラグイン・エレメント一覧 | エラー 3 | エラー 3 | エラー 3 | エラー 3 | 開く（実行順のボタンあり） | 開く（プラグインだけ） |
| `u_module` | どれも出ない | エラー 3 | エラー 3 | エラー 3 | エラー 3 | エラー 3 | エラー 3（main と同じ） |
| `u_none` | どれも出ない | エラー 3 | エラー 3 | エラー 3 | エラー 3 | エラー 3 | エラー 3 |
| `editor` | M0 で控えたロール 3 の権限のとおり | 権限のとおり | 同左 | 同左 | 同左 | 同左 | main と同じ |

エラー 3 は、「この操作をする権限がありません。」のダイアログ（`alert()->dumpError()`）が出て、閉じると直前の画面へ移る動き。確かめでは、応答に `[data-element-list]`・`[data-element-categories]` が無いことと、ダイアログの文（`lib.js` の `shellState()` の `alert`）を見る。シェルの移動でも全体の読み込みでも同じに出る。`u_chunk_ro` が `index.php?a=77`（新規の画面）を直接開くとエラー 3、チャンクの編集画面は読み取り専用で開く（どちらも main と同じ）。`use_udperms=1` にしても、この表は変わらない。

### 戻り先（M2）

種類ごとに（テンプレート・TV・チャンク・スニペット・プラグイン）、`admin` で確かめる。

| 操作 | 着く画面 |
| --- | --- |
| 編集画面で「閉じる」を選んで保存 | その種類の一覧（a=138〜142）。「保存しました。」の知らせが出る |
| 編集画面で「この画面」を選んで保存 | 同じ編集画面（main と同じ） |
| 編集画面で「次の作成」を選んで保存 | 新規の画面（main と同じ） |
| 編集画面のキャンセル（変更あり・なし） | その種類の一覧。変更があれば確認が出る |
| 編集画面から削除 | その種類の一覧。プラグインは管理画面ごと読み直される（`refresh=reload`） |
| 複製 | 複製してできたものの編集画面（main と同じ） |
| 使用中のテンプレートの削除・値のある TV の削除 | main と同じ画面（使用中の一覧・確認） |
| 名前を空にして保存（入力エラー） | 同じ編集画面に差し戻し（main と同じ） |
| モジュールの編集画面のキャンセル・依存の管理のキャンセル | モジュール管理（a=106。main と同じ） |
| カテゴリーの削除 | a=76 |

### メニューの設定（M2・M3）

`<work>/db-main.sql`（main で入れた DB）を戻し、`topmenu_element` を次の形にしてから、作業ブランチのコードで `docker exec -w /var/www/html evo-validate-2089-app php evo.php migrate` を流す。

| アップデートの前の `topmenu_element` | あとの値 | メニュー | システムログ |
| --- | --- | --- | --- |
| 旧既定値 `element_management,manage_files` | 新しい既定値 | 7 項目 | `Updated the setting` |
| 並べ替えた値 `element_management,manage_files,bk_manager` | 変わらない | エレメント一覧・ファイルマネージャー・バックアップ | `Kept the customized setting…` |
| 新しい名前を含む値 `chunk_list,manage_files` | 変わらない | チャンクの一覧・ファイルマネージャー | なし |
| 行なし（`DELETE` で消す） | 行は無いまま | 7 項目（`default.config.php` の既定値） | なし |

どの場合も、2 回目の `php evo.php migrate` は `Nothing to migrate.`。Web のアップデーター（`admin` でログイン → アップデート）でも、旧既定値の場合を 1 回通す。新規インストール（`setup-site.js --reinstall`）では、`topmenu_element` の行が無いか新しい既定値で、メニューに 7 項目が出る。DB を `EVO_DB_IMAGE=mysql:5.7` にした環境でも、旧既定値の場合を 1 回通す（`environment.md` の「DB の版を変える」）。PHP 7.4 の環境（`environment.md` の「ほかの PHP の版で検証するとき」）で、`smoke.js` が全部 PASS。

### Issue の完了条件との対応

- 各種類へ直接移動でき、他種類の一覧を取得しない → 「画面」と「main と同じであること」の「取得の範囲」。
- 既存の表示・編集導線・カテゴリー機能を維持できる → 「main と同じであること」と「画面」。
- 種類ごとの権限がメニュー・直接アクセス・操作に反映される → 「権限」。
- 既存サイトの設定、旧 URL、保存・削除・キャンセル後の遷移 → 「メニューの設定」「戻り先」と、a=76 が判断 1 のとおりに開くこと。
- smoke.js に新しい一覧画面の項目を足し、通常遷移・シェル遷移を検証する → M3 の 2。

## Idempotence and Recovery

- M1 と M2 は別のブランチ・別の PR なので、M2 で詰まっても M1 はそのまま出せる。
- 検証環境は何度でも作り直せる。DB は `<work>/db-main.sql` を戻せば（`docker exec -i evo-validate-2089-db mariadb -uuser -ppassword evodb < <work>/db-main.sql`）M0 の直後に戻る（権限の違う利用者と足したデータを含む）。設定だけ戻すときは `DELETE FROM modx_system_settings WHERE setting_name='topmenu_element'` のあと `php evo.php cache:clear`。
- マイグレーションは、値が旧既定値のときだけ書き換えるので、何度流しても結果は同じ。流し直したいときは、`modx_migrations` からその ID の行を消して `php evo.php migrate`。
- `git mv` でファイル名を替えたあとに中断したら、`git status` で名前の変更が残っていることを確かめてから続ける。`manager/index.php` の `case 76` の読むファイルと名前がそろっていないと、a=76 が白い画面になる。
- 途中で止めるときは、Progress と Decision Log を更新し、どの手順まで済んだかを書く。ブランチを切り替えたあとは数秒待つ（OPcache が古いコードを返すことがある）。
- 実装と検証が済んだら、完了を告げて本人の確認を待つ。アーカイブなどの完了処理は、`.agent/PLANS.md` の「完了処理プロトコル」に従い、Issue が閉じて本人の確認が取れてから行う。

## Artifacts and Notes

- Issue: #2089
- 後続: #2090（一覧の表・検索・絞り込み・並べ替え・一覧からの削除）、#2091（最終更新日時）。この計画には含めない。
- 関連（どれも閉じている）: #1622（削除・複製の共通化）、#1624（保存の戻り先を `EvoFormFlow` に）、#1630（画面の番号の決め打ちを `EvoFormFlow` から作る）、#1853（閲覧と新規作成の権限）、#1743（エレメントのロックの廃止）、#1357（権限の表）。
- ブランチ: `feat/2089-element-type-screens`（PR 1。Issue に紐づけ済み）、`feat/2089-element-menu-switch`（PR 2。PR 1 のブランチから切る）。
- 主なファイル: `manager/actions/element/resources.static.php`（M2 で `element_categories.static.php` に改名）、`manager/actions/element/element_list.static.php`（新規）、`manager/includes/element_list.class.inc.php`（新規）、`manager/includes/element_types.class.inc.php`、`manager/includes/form_flow.class.inc.php`、`manager/includes/extenders/ex_managerapi.php`、`manager/index.php`、`manager/includes/actionlist.inc.php`、`manager/frames/menu.php`、`manager/includes/default.config.php`、`manager/includes/migrations/<ID>_split_element_menu.php`（新規）、`.github/validation/smoke.js`、`tests/Unit/ElementTypesTest.php`（新規）。
- 想定するコミットの単位:
    - M1: `refactor(element): エレメントの一覧の取得と描画を EvoElementList にまとめる`（`element_types`・`element_list`・`ex_managerapi`・`resources.static.php`）／`test(element): エレメントの種類の一覧の定義を確かめる`（`tests/`）
    - M2: `feat(element): エレメントの一覧を種類ごとの画面に分ける`（`form_flow`・`element_types`・`element_list.static.php`・`element_categories.static.php`・`index.php`・`ex_managerapi`・`actionlist`）／`feat(menu): メニュー「エレメント」に種類ごとの一覧を並べる`（`menu.php`・`default.config.php`・マイグレーション・ダッシュボード）／`refactor(element): 編集画面のキャンセルとカテゴリーの削除の戻り先を EvoFormFlow から作る`（`mutate_*`・`delete_category`）／`test(element): 一覧の画面の番号と種類の対応を確かめる`
    - M3: `feat(lang): エレメントの一覧の画面の名前を足す`／`test(validation): スモークテストにエレメントの一覧を足す`／`docs: エレメントの一覧を種類ごとに分けたことを反映する`

## Interfaces and Dependencies

- 足すもの: `EvoElementList::rows()`・`renderType()`・`renderCategories()`、`EvoElementTypes::listTypes()`・`typeByListAction()` と定義のキー `title`・`dim`・`list`、`EvoFormFlow::closeUrl()` と `SCREENS` の `category`、操作 `element.tmplvar.manage`、画面の番号 138〜142、メニューの項目の名前 `template_list`・`tmplvar_list`・`chunk_list`・`snippet_list`・`plugin_list`、言語キー（判断 2 が推奨のとおりなら 5 つ）。
- 変わるもの: `EvoFormFlow::SCREENS` の 5 種類の `close`（76 → 138〜142）、`topmenu_element` の既定値、a=76 の画面（タブ → カテゴリー別の一覧だけ）、`ManagerAPI::canManageElement()` が受ける種類（`tmplvar` を足す）。
- 変えないもの: 新規・編集・保存・削除・複製の画面の番号、エレメントのイベント（`OnBeforeTempFormDelete` など）、`ROUTE_OPERATIONS` の 76 と `element.manager.open`、カテゴリーの削除の処理（a=501）と条件、ダッシュボードのプレースホルダの名前、モジュール管理（a=106）、設定の保存の処理（`save_settings.processor.php`）、DB のスキーマ。
- DocumentParser（`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()`）には影響しない。管理画面の一覧と振り分けだけを変える。ページのキャッシュにも影響しない（エレメントの中身を変えない。マイグレーションで設定を書き換えたあとは、アップデーターが最後にキャッシュを消す）。
- #2090 が使う前提: 種類ごとの違いは `EvoElementTypes` の `list` に足す。取得は `EvoElementList::rows()` に引数（検索・カテゴリー・並び・ページ）を足して、SQL の側で絞る。描画は `renderType()` を `DataTable`（`assets/docs/data-table.md`）に替える。画面の URL は `index.php?a=<138〜142>` に検索などの引数を足す形になる。
- 外部への影響: 「外部が依存しうるもの」の節のとおり。同梱のプラグイン・モジュール・テーマは直さなくてよい。
