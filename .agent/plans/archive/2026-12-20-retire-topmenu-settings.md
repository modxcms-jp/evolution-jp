# ExecPlan: 管理画面のメニューの設定（topmenu_*）を廃止し、メニューは本体が決める

## Purpose / Big Picture

管理画面の上のメニューは、グローバル設定の 6 つの値（`topmenu_site` など）に書いた項目の名前の並びで組まれている。本体が画面を足す・廃止するたびにこの値を書き換えるマイグレーションが要り、独自の並びにしたサイトには新しい画面が出ず、廃止した画面の名前が残る。この計画で設定を廃止し、メニューのタブと項目の並びを `manager/frames/menu.php` の 1 か所の定義で決める。項目を権限で出し分ける動きは今のまま。既存のサイトの設定の行はアップデートのマイグレーションで消し、独自の値にしていたサイトには、消したことと元の値をシステムログ（警告）に残す。

そのうえで、メニューのタブの名前・項目名・並びそのものを見直す（本人の判断 3）。段階を分け、設定の廃止の段階（M1・M2。PR 1）では、既定の設定のサイトのどの利用者にも、メニューの HTML が今と 1 文字も変わらないことを完了の条件にする。名前と並びは、そのあとの段階（M3。PR 2）で、案 B のとおりに変える。

## Progress

- [x] (2026-12-18) 計画の作成（今の作りの調査・設計）
- [x] (2026-12-18) 本人の判断 3 つを Decision Log に反映（独自の値は本体の並びにして警告のログ・項目を足す入口は作らない・項目名と並びもこの Issue で見直す）。見直しの案を「本人の判断が要ること」に追加。のち案 B に決定
- [x] (2026-12-18) 本人が見直しの案を選ぶ（案 B。名前の細部も決定）
- [x] (2026-12-18) M0: main のメニューの出力を 7 人分記録する（`main-menu.json`）・main の DB を控える
- [x] (2026-12-18) M1: メニューの定義を `menu.php` の 1 か所にし、設定の画面・保存・既定値・言語キーを消し、マイグレーションを足す（メニューの HTML は main と同じ）
- [x] (2026-12-18) M2（#2301。マージ済み）: 設定の廃止の docs・検証のスクリプト・通しの検証 → PR 1
- [x] (2026-12-18) M3（#2303。マージ済み）: メニューのタブの名前・項目名・並びの見直し（案 B）・お試し環境 → PR 2
- [x] (2026-12-19) M3 の追加（本人の判断）: 右上のユーザーのメニュー（アイコン・名前のボタンを押すと開く。プロフィール・パスワード変更・ヘルプ・ログアウト・バージョン）を、共通のメニューの部品（`ContextMenu`・`EvoContextMenu`）を広げて popover で作った。main の #2319 の作り（`bindRows()`・`open()`・キーボード）を正にして載せ直した

## Surprises & Discoveries

- Issue の本文は `install/sql/default_settings.sql` を消す対象に挙げているが、このファイルに `topmenu_*` は無い（`grep -rn topmenu install/` が 0 件）。既定値は `manager/includes/default.config.php` だけにある。インストールの直後に行が無くても、読み込み時に `default.config.php` で補われる（242f947ab）。グローバル設定の保存（`save_settiongs()` の `postv() + $default_config`）が `default.config.php` の全部のキーを書くので、一度でも設定を保存したサイトには 6 つの行がそろってある。
- 今の設定でできるのは、項目の並べ替え・隠すこと・タブを丸ごと隠すこと（値を空にすると `buildMenu()` が `false` を返し、そのタブが出ない）・モジュールをほかのタブにも出すこと（`buildMenu()` の `elseif (isset($item['modules'][$v]))`。モジュールの名前を `topmenu_tools` などに書くと、そのタブにも出る。`$item` は値渡しなので `unset()` は効かず、「モジュール」のタブにも残る）。`menu.php` の `$item` に無い名前は飛ばすので、任意のリンクを足すことはできない。
- 権限を見ない項目がある: 「ダッシュボード」（`item(lang('home'), 2)`）と「サイトを表示」（`item(..., 1, 'target="_blank"')` の第 3 引数が `1`）。設定を廃止すると、この 2 つを隠す手段は無くなる。
- メニューに項目を足すイベントは無い。`grep -rn "OnManagerMenuPrerender\|OnManagerTopPrerender\|MenuPrerender"` は 0 件。`install/sql/system_eventnames.sql` で管理画面の外枠に関わるのは `OnManagerMainFrameHeaderHTMLBlock`（206）・`OnManagerPreFrameLoader`（207）・`OnManagerFrameLoader`（208）だけで、どれもメニューの項目を受け取らない（`manager/actions/header.inc.php` の 195・211 行は `['action' => …]` だけを渡す）。
- `manager/includes/migrations/00000000_baseline.php` の 405〜407 行が `$defaults['topmenu_site']`（`default.config.php` の値）を読む。既定値を消すと、ここが未定義のキーを読む。
- `20261218_100000_split_element_menu.php`（#2089。main だけにあり、どのリリースのタグにも無い）は、独自の値に `element_management` があるサイトへ「6 つの名前を設定に足す」よう警告を残す。設定を廃止すると、この案内は誤りになる。`assets/docs/login-history.md` の 59 行と `deprecations.md` の 519・534 行も、設定で項目を足す前提で書いてある。
- 今の既定値と過去の既定値（`git log -G"topmenu_" -- manager/includes/default.config.php` から）:

    | 設定 | 今の既定値 | 過去の既定値 |
    | --- | --- | --- |
    | `topmenu_site` | `home,preview,refresh_site,search,resource_list,add_resource,add_weblink` | `home,preview,refresh_site,search,add_resource,add_weblink`（2014 年まで）・`home,preview,refresh_site,resource_list,add_resource,add_weblink`（release-1.0.10J の `updateMenus()` が書いた値） |
    | `topmenu_element` | `template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,category_list,manage_files` | `element_management,manage_files,manage_metatags`（2015 年まで）・`element_management,manage_files`・`template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,element_list,manage_files`（main の 6f7f83fc8〜81f81ab77 の間だけ） |
    | `topmenu_security` | `user_manage,web_user_manage,role_manage,manager_permissions,web_permissions,remove_locks` | なし |
    | `topmenu_user` | `change_user_pf,change_password` | `change_user_pf,change_password,messages` |
    | `topmenu_tools` | `bk_manager,export_site,edit_settings` | `bk_manager,import_site,export_site,edit_settings`・`bk_manager,export_site,import_site,edit_settings`・`bk_manager,import_site,export_site,search,edit_settings`（release-1.0.10J の `updateMenus()` が書いた値） |
    | `topmenu_reports` | `site_schedule,eventlog_viewer,view_logging,view_login_history,view_sysinfo` | `site_schedule,eventlog_viewer,view_logging,view_sysinfo` |

- 本体のテーマの CSS・JS は、タブの id（`limenu1`〜`limenu7`・`menu1`〜`menu7`）を見ていない（`grep -rn "limenu\|#menu[0-9]" manager/media assets/plugins assets/modules --include=*.css --include=*.js --include=*.php` が 0 件）。`markCurrentMenu()`・`fitMenuHeight()` は `#nav`・`ul.subnav`・`li.active` で選ぶ。タブを減らしても本体は壊れない（外のテーマが id で選んでいれば効かなくなる）。
- メニューの表示名の言語キーには、画面の見出しやダッシュボードと共用のものがある（`grep` で数えた。`/lang/` を除く）: `user_management_title`（a=75 の見出し・ダッシュボード）・`web_user_management_title`（a=99・ダッシュボード）・`role_management_title`（a=86）・`module_management`（a=106）・`site_schedule`（a=70）・`bk_manager`（a=93・ダッシュボード）・`profile`（a=74）・`change_password`（a=28）・`login_history`（a=136）・`view_sysinfo`（a=53・ダッシュボード）・`edit_settings`（ダッシュボード）・`site`（ダッシュボードの `[+site+]`）・`add_resource`（ツリー・ダッシュボード）。メニューだけが使うのは `users`・`user`・`tools`・`reports`（設定の画面の `topmenu` の行は M1 で消える）・`resources_list`・`manager_permissions`・`web_permissions`・`refresh_site`・`view_logging`・`eventlog_viewer`・`remove_locks`。
- 右上のユーザー名は、`change_password` の権限があればプロフィール（a=74）へのリンク（`menu.php` の 225〜229 行）で、メニューの「ユーザー」タブの「プロフィール」と同じ行き先。プロフィールの画面からパスワード変更（a=28）へのリンクは無い。
- 項目の名前は、メニューの読み方（`buildMenu()`）では前後の空白と `*` を除いて比べる。保存の処理の `setModifiedConfig()`（`save_settings.processor.php` の 83 行。使うのは `topmenu_*` だけ）も、既定値と違う値の先頭の `* ` を除く。古い画面の印の名残で、今の画面は `*` を付けない。
- 検証で分かったこと（M1 の 5）: 作業ブランチのコードには未適用のマイグレーションがあるので、`migrate` を流す前は管理画面がアップデーターへ送られ、メニューを取れない。メニューの比べは `migrate` のあとに行い、そのうえで設定の行（独自の値）を入れ直しても読まれないことを確かめた。`db:export` は `--driver=php` が要る（mysqldump が無い）。`db:import` も mysqldump を使うため、DB の復元は SQL を `mariadb` に流した。検証で `20261218_100000` のログを見るには、`modx_migrations` の `20261218_%` の記録も消してから流す。

## Decision Log

- 2026-12-18 / 本人 / 決定（判断 1）: 独自の値にしていたサイトも、アップデートのあとは本体の並びにする。元の値はシステムログの警告に残す。隠したい項目はロールの権限で外す。
- 2026-12-18 / 本人 / 決定（判断 2）: メニューに項目を足す入口（イベント）は作らない。独自の画面はモジュールにすれば「モジュール」のタブに出る。
- 2026-12-18 / 本人 / 決定（判断 3）: メニューのタブの名前・項目名・並びそのものも、この Issue で見直す。見直しの案は判断 4 で、案 B（6 タブ）に決まった（「グループ管理」→「ユーザーグループ」、「モジュール管理」→「モジュールの編集」）。
- 2026-12-18 / Claude（planner）/ 決定（判断 3 の中身）: 見直しは設定の廃止と段階を分ける。M1・M2（PR 1）は今の名前と並びのまま設定を廃止し、メニューの HTML が main と同じことで確かめる。M3（PR 2）で名前と並びを変える。根拠: 名前と並びを同時に変えると、組み替えの誤り（権限の出し分けの取り違えなど）を main との比べで見つけられない。PR 1 は本人の案の選択を待たずに出せる。
- 2026-12-18 / Claude（planner）/ 決定（判断 3 の中身）: M3 の名前の決め方。画面の見出しはメニューの項目名と別でよい。表示名の言語キーが画面の見出し・ダッシュボードと共用なら（Surprises の一覧）、メニュー用のキー `menu_<項目の名前>`（例: `menu_user_manage`）を足して見出しは変えない。メニューだけが使うキーは値を直す。英語の言語ファイルも同じ方針で直す。使わなくなった言語キーは消す（#2089 と、この計画の M1 で `topmenu_items_title` などを消したのと同じ）。
- 2026-12-18 / Claude（planner）/ 決定: メニューの定義は `manager/frames/menu.php` に置き、タブの並び・タブの中の項目の並び・項目ごとの権限の判定を 1 つの配列（`$tabs`）で書く。クラスには出さない。根拠: 使うのは `menu.php` だけで、項目の判定は `evo()`・`manager()` の権限の呼び出しそのもの（単体テストで差し替える意味が薄い）。`DocumentMenu::ITEMS`（右クリックメニュー）のような列の表にもしない。項目ごとの判定が `hasPermission()`・`can()`・`canOpenRoute()`・`canCreateDocumentUnder(0)`・`use_udperms` と 5 通りあり、表の列にすると分岐が増えるため。
- 2026-12-18 / Claude（planner）/ 決定: 項目の配列のキーは今の項目の名前（`home`・`bk_manager` など）のまま残す。出力には使わないが、コードを読むときの目印になり、Decision Log・ログ・docs で同じ名前を使える。
- 2026-12-18 / Claude（planner）/ 決定: M1 では、タブの `id`（`limenu1`〜`limenu7`・`menu1`〜`menu7`）・タブの出る順（メイン 1・エレメント 2・モジュール 3・権限管理 4・ユーザー 7・ツール 5・レポート 6）・最初のタブだけ `class="active"`・項目の HTML（`item()`）は変えない。M3 でも、残るタブの id は今の番号のまま使い、無くしたタブの番号はほかに使い回さない（外のテーマが id で選んでいても、別のタブに当たらないように）。
- 2026-12-18 / Claude（planner）/ 決定: M1 の項目の並びは、今の既定値の並びそのまま（Surprises の表の「今の既定値」）。モジュールのタブ（モジュール管理 → 実行できるモジュール。`module.execute` が無ければタブごと出さない）は今も設定を読まないので、そのまま。
- 2026-12-18 / Claude（planner）/ 決定: 関数 `buildMenu()` は消す。`menu.php` の中だけで定義され、メニューを描くときにしか存在しないので、外のコードから呼べる前提は無い。`item()` は残す。
- 2026-12-18 / Claude（planner）/ 決定: 既存のサイトの行は、新しいマイグレーション 1 本で、値を問わず消す。値を「カンマで分け、前後の空白と `*` を除き、空を捨てて、カンマでつなぎ直した形」にして、Surprises の表の今の既定値か過去の既定値のどれかと同じなら、情報のログ（`Removing retired setting topmenu_site` と `value`）。違えば（空を含む）、警告のログ（type 2）に元の値を残す。根拠: 過去の既定値のままのサイトは、利用者が選んだ並びではない（ベースラインと前のマイグレーションが、同じ値を今の既定値へ直してきた）。警告は、利用者が変えた値のサイトだけに出したい。過去の既定値の表はこのマイグレーションの中に書く（`default.config.php` から消えるため。マイグレーションは書いた時点の値を持つのが前例）。前例: `20261214_200000_remove_fe_editor_lang_setting.php`・`20261202_180000_remove_xhtml_urls_setting.php`（値を問わず消し、値をログに残す）。
- 2026-12-18 / Claude（planner）/ 決定: ベースライン（`00000000_baseline.php`）の 404〜407 行（`topmenu_site` を古い既定値から今の既定値へ直す）を消す。新しいマイグレーションが、古い既定値も既定値として情報のログで消すので、結果は同じ。
- 2026-12-18 / Claude（planner）/ 決定: `20261218_100000_split_element_menu.php` は、警告の枝（`element_management` があれば足す名前を案内する）を消し、旧既定値を今の既定値に直す部分だけ残す。docblock も合わせる。根拠: main だけにあり、まだどのリリースにも入っていない。残すと、同じアップデートで「設定に足す」案内と「設定を消した」警告が続けて出る。リリース済みの `20261107_112600`・`20261118_180538` と、`manager_login_log` の表を作るためにアップデーターへ送る役もある `20261214_120000` は触らない（値を直したあと新しいマイグレーションが消すだけで、ログが 1 行増えるほかに害は無い）。
- 2026-12-18 / Claude（planner）/ 決定: `user_settings`・`web_user_settings` の `topmenu_*` は探さない。設定の行は `scope` を持たず（`settings_form.definition.inc.php` の 926〜941 行）、1.2.6J のユーザー編集画面にも無い（`git grep topmenu release-1.2.6J` はグローバル設定の画面だけ）。
- 2026-12-18 / Claude（planner）/ 決定: アップデートの前に開いていたグローバル設定の画面から保存すると、`topmenu_*` の欄が送られ、行が戻る。手当てしない。送られたキーを全部保存する作りは `assets/docs/core-issues.md` の「グローバル設定の保存が、送られたキーをすべて保存する」で扱う課題で、戻った行はどのコードも読まない。
- 2026-12-18 / Claude（planner）/ 決定: PR は 2 本。PR 1（M1・M2）は、Issue に紐づけないブランチ `feat/2287-retire-topmenu-core`（M2 を終えた時点の `feat/2287-retire-topmenu-settings` から作る。紐づいたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため）から、base は `main`、本文に `Refs #2287`。PR 2（M3）は、Issue に紐づいた `feat/2287-retire-topmenu-settings` から、base は PR 1 のブランチ（PR 1 のマージ後に `main` へ替える）、本文に `Closes #2287`。設定の廃止の中で、メニューの組み替えと設定の廃止は切り離さない（設定を読んだまま定義だけ 1 か所にする段階は、意味のある中間の形にならない）。
- 2026-12-18 / Claude（planner）/ 決定: 検証のスクリプトにも足す。`.github/validation/smoke.js` に、管理者のメニューのタブの数と、タブごとに 1 つの項目のリンク（エレメントの `a=31`、ツールの `a=17`、レポートの `a=53` など）が出ることの確かめ（M2 で今の 7 タブで足し、M3 で選んだ案に合わせて直す。文言ではなく `href` で見るので、名前の変更では直さなくてよい）。`.github/validation/upgrade-fixture.js` の `verify-upgrade` に、`topmenu_` で始まる設定の行が無いことの確かめ（`upgrade-fixture-data.sql` は古い既定値の `topmenu_site` を入れている）。
- 2026-12-18 / Claude（planner）/ 決定: `assets/docs/migrations.md` の「利用者の設定を上書きしない」に、廃止した設定の行は値を問わず消し、既定値と違う値は元の値を警告で残す、という例外を書き足す。xhtml_urls（「いいえ」を選んだサイトの値も消した）で既にそうしているが、決まりに書かれていない。
- 2026-12-18 / Claude（planner）/ 決定: `assets/docs/core-issues.md` には足さない。メニューとダッシュボードが同じ画面の入口の権限を別々に書いている点（例: バックアップは両方が `hasPermission('bk_manager')`）は見つけたが、権限の整理は 1.4 の権限の作業（#1357 の続き）の範囲で扱う。
- 要確認（M1 で確かめる）: `setup-site.js` で入れたサンプルのサイトに、有効なモジュールがあるか（`php evo.php db:query "SELECT id,name,disabled FROM modx_site_modules"`）。無ければ M0 の 2 で 1 つ足す（「モジュール」のタブを出すため）。

- 2026-12-19 / 本人 / 決定（右上のユーザーのメニュー）: 右上のユーザー名のリンク・ヘルプ・ログアウト・バージョンの表示を、ユーザーのアイコンと名前のボタンにまとめ、押すと開くメニュー（プロフィール・パスワード変更・ヘルプ・ログアウト・バージョン）にする。項目の出し分けは変えない（プロフィール・パスワード変更は `change_password`、ヘルプは `help`）。
- 2026-12-19 / 本人 / 決定（共通のメニューの部品）: メニューを出す場面はほかにもあるので、右上のためだけの部品は作らず、今の共通の部品 `ContextMenu`・`EvoContextMenu` を広げる。右クリックに加えて「ボタンを押して開く（ボタンの下に出す）」形を足し、popover で開く。ファイルブラウザーの自前のメニュー（`manager/media/browser/evo/js/contextmenu.js`）を移すのは別の Issue。
- 2026-12-19 / 本人 / 決定（互換）: 外のモジュール・プラグインが `render()` の結果を JS で `style` を直接変えて出す古い書き方への互換は持たない。`deprecations.md` の「共通のメニュー（ContextMenu・EvoContextMenu）」で、`EvoContextMenu.open()`・`hide()` への直し方を知らせる。
- 2026-12-19 / 本人 / 決定: `ContextMenu::render()` が JS（`context-menu.js`）と CSS も出す。ただし `header.inc.php` を通る全体のページと、断片の応答では出さない（`ContextMenu::markAssetsLoaded()`）。ヘッダーを通らない、完全な HTML を出すモジュールでも使えるため。
- 2026-12-19 / 本人 / 決定: 古いブラウザーは考えない。popover に対応した今のブラウザー（Chrome・Edge 114 以降、Firefox 125 以降、Safari 17 以降）を `README.md` の動作要件に書く。
- 2026-12-19 / Claude / 決定: main の #2090・#2319（`e64d27092` など。行のメニューの開閉・位置・出し分け・キーボードを `EvoContextMenu` に共通化）が先に同じ部品を作り直していたので、その作り（`bindRows()`・`open()`・`applyState()`・キー操作）を正にして、popover での開閉とボタンで開く形（`data-menu-button`）をその上に載せた。同じ機能を重ねて持たない。ユーザー・ウェブユーザー・モジュールの一覧は、main の `open()` に替えた（位置は押した位置の +10px で、画面の中に収める）。

## Outcomes & Retrospective

2026-12-20 に完了した。PR は 2 本（#2301・#2303）で、Issue #2287 は閉じた。

- できたこと: `topmenu_*` の設定を廃止し、メニューの定義を `menu.php` の 1 か所にした。独自の値を使っていたサイトには、マイグレーションが警告のログを残す。メニューは 6 タブに見直し、右上をユーザーのメニューにした。
- お試し環境で本人が見て直したこと: 右上のメニューのバージョンが「1.4.0」だけで、何の数字か分からなかった。「MODX Evolution 1.4.0」にした。
- 計画から変わったこと: 右上のメニューは、この画面だけの作りにせず、共通のメニューの部品（`ContextMenu`・`EvoContextMenu`）を広げて作った。ほかの画面でもメニューが要るため（本人の判断）。
- 残したこと: ツリーとファイルブラウザーの右クリックメニューを共通の部品へ移すのは #2306。

## Context and Orientation

### 用語

- **メニュー**: 管理画面の上の帯（`<nav id="Navcontainer">` の `<ul id="nav">`）。タブ（「メイン」「エレメント」など）を押すと、その下に項目の帯（`ul.subnav`）が出る。
- **項目の名前**: 設定 `topmenu_*` に書く `home`・`bk_manager` などの名前。`menu.php` の `$item` のキー。
- **既定値**: `manager/includes/default.config.php` の値。DB に行が無ければ読み込み時に補われる。

### 今の作り

- `manager/includes/default.config.php` の 92〜97 行: 6 つの設定の既定値（Surprises の表）。
- `manager/frames/menu.php`（シェルの部品。`manager/actions/header.inc.php` の 204 行が読む。`EvoShell.reloadMenu()` は `index.php?a=1&f=menu` を取り直す）:
    - 264〜344 行: 項目を `$item['<名前>'] = item(<表示名>, <a の番号か URL>, <出すか>, <属性>)` で作る。`item()`（398〜407 行）は、出さないときは `false`、出すときは `<li><a onclick="this.blur();" href="…" …>…</a></li>`。エレメントの 5 つの一覧は `EvoElementList::entrances()`（`manager/includes/element_list.class.inc.php` の 30 行。開ける種類だけを返す）、カテゴリー一覧は `canOpenRoute(143)`。モジュールのタブは 288〜302 行で `$modulemenu` に直接作る。
    - 346〜352 行: `buildMenu('<タブ>', $item)` でタブごとの項目の配列を作る。
    - 354〜384 行: タブごとに `parseText()` で `<li id="limenu<id>">…<ul class="subnav" id="menu<id>">…</ul></li>` を出す。項目が無いタブは出さない。
    - 409〜439 行: `buildMenu()`。`config('topmenu_<タブ>', '')` をカンマで分け、`$item` にある名前を並べる（Surprises のとおり、モジュールの名前も拾う）。
- `manager/includes/settings_form.definition.inc.php` の 925〜942 行: グローバル設定の「管理画面」タブの小見出し「メニュー」（`settings_section_menu`）と、その中の 1 行（`type => 'topmenu'`、`items` に 6 つの設定キー、`label` は `topmenu_items_title`、`desc` は `topmenu_items_message`）。
- `manager/includes/settings_form.class.inc.php`: `names()` の 186〜187 行（`topmenu` の行は `items` のキーを設定キーに数える）・179 行の docblock、`render` の `case 'topmenu'`（480〜481 行）、`topmenu()`（675〜687 行）。
- `manager/processors/save_settings.processor.php`: `setModifiedConfig()`（83〜89 行）、`stringSettingKeys()` の 187〜188 行、`save_settiongs()` の `case 'topmenu_*'`（281〜288 行）。
- 言語キー: `manager/includes/lang/ja.php` の `settings_section_menu`（923 行）・`topmenu_items_title`・`topmenu_items_message`（1348〜1349 行）、`en.php` の同じキー（921・1346〜1347 行）。ほかに使う所は無い（`grep -rln "topmenu_items\|settings_section_menu" manager assets install` が定義と言語ファイルだけ）。
- マイグレーション: `00000000_baseline.php` の 404〜407 行、`20261107_112600_retire_manager_messages.php`（`topmenu_user`）、`20261118_180538_retire_html_import.php`（`topmenu_tools`）、`20261214_120000_add_login_history_menu.php`（`topmenu_reports`）、`20261218_100000_split_element_menu.php`（`topmenu_element`）。補助は `EvoMigrationHelper`（`manager/includes/migration_helper.class.inc.php`）の `setting()`・`hasSetting()`・`deleteSetting()`・`log($message, $context, $type)`（`$type` は 1 情報・2 警告）。
- docs: `assets/docs/global-settings.md` の 40 行（行の型の一覧の `topmenu`）と 97 行（`settingsTabManager` の小見出しの一覧の「メニュー」）、`assets/docs/deprecations.md` の 519・534 行（#2089 の項）、`assets/docs/login-history.md` の 59 行、`assets/docs/manager-shell.md`（メニューの部品の説明。項目の決め方は書いていない）、`assets/docs/migrations.md` の「決まり」。
- 検証のスクリプト: `.github/validation/upgrade-fixture-data.sql` の 67 行（`topmenu_site` の古い既定値）と、その説明 `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の 146 行。`.github/validation/smoke.js` はメニューを見ていない。

DocumentParser（`executeParser()` などの公開側の流れ）には影響しない。キャッシュ: 設定の行を消すので設定のキャッシュが古くなるが、アップデート（`EvoSetup::upgrade()`）が最後に `evo()->clearCache()` する（`manager/includes/setup.class.inc.php` の 512 行）。メニューはキャッシュに入らない。

### 前提

- #2089（エレメントの種類ごとの画面）は main に入っている（#2292・#2296）。その計画 `.agent/plans/2026-12-17-element-type-screens.md` の M0 の 7 人の作り方を、この計画の M0 でも使う。
- マイルストーンは 1.4。1.3.x には持っていかない。

## Plan of Work

### メニューの定義（`manager/frames/menu.php`）

264〜384 行と `buildMenu()` を、次の形に置き換える。

    $tabs = [
        ['id' => 1, 'name' => lang('site'), 'items' => [
            'home' => item(lang('home'), 2),
            'preview' => item(lang('view_site'), hsc(config('site_url')), 1, 'target="_blank"'),
            …（今の 268〜278 行の判定をそのまま、既定値の並びで）
        ]],
        ['id' => 2, 'name' => lang('elements'), 'items' => $elementItems],   // entrances() の 5 つ → category_list → manage_files
        ['id' => 3, 'name' => lang('modules'), 'items' => $moduleItems],     // module.execute が無ければ []
        ['id' => 4, 'name' => lang('users'), 'items' => [...]],
        ['id' => 7, 'name' => lang('user'), 'items' => [...]],
        ['id' => 5, 'name' => lang('tools'), 'items' => [...]],
        ['id' => 6, 'name' => lang('reports'), 'items' => [...]],
    ];
    foreach ($tabs as $tab) {
        $items = array_filter($tab['items']);
        if (!$items) continue;
        echo $modx->parseText($tab['id'] === 1 ? $tplActive : $tpl, ['id' => …, 'name' => …, 'menuitem' => implode("\n", $items)]);
    }

注意点:

- 今の出力と同じ文字列にする。`$tpl`・`$tplActive` はそのまま使う。`class="active"` は今と同じく「メイン」のタブ（id 1）だけに付ける（「メイン」は権限を見ない「ダッシュボード」があるので必ず出る）。
- `$perm_mgruser`・`$perm_webuser`（305〜306 行）の判定はそのまま。
- モジュールのタブ: 今は `module.execute` のときだけ `$modulemenu` を作る（無ければ未定義で、タブが出ない）。`$moduleItems = []` を先に置き、同じ条件で埋める。
- 項目ごとの末尾のコメント（`// clear-cache` など）は、キーが同じ意味を持つので消してよい。
- `require_once MODX_CORE_PATH . 'element_list.class.inc.php'`（6 行）は残す。

### 設定の画面・保存・既定値・言語キー

- `default.config.php` の 92〜97 行を消す。
- `settings_form.definition.inc.php` の小見出し「メニュー」の section ごと（925〜942 行）を消す。
- `settings_form.class.inc.php` の `topmenu` の型（`names()` の分岐と docblock の「（topmenu の欄も含む）」、`render` の `case`、`topmenu()`）を消す。`items` を読む所はほかに無い（`grep -n "'items'\|\['items'\]" manager/includes/settings_form.class.inc.php` で確かめる）。
- `save_settings.processor.php` の `setModifiedConfig()`、`stringSettingKeys()` の 6 つ、`case 'topmenu_*'` を消す。
- 言語キー `settings_section_menu`・`topmenu_items_title`・`topmenu_items_message` を `ja.php`・`en.php` から消す。

### マイグレーション

`php evo.php make:migration retire_topmenu_settings` で作る（ID は、そのとき main にある最後のマイグレーションより後ろ）。中身:

- `system_settings` が無ければ何もしない。
- 6 つの設定キーごとに、行が無ければ飛ばす。あれば値を読み、Decision Log の正規化をして、そのキーの「既定値の一覧」（今の既定値と過去の既定値。Surprises の表をそのまま配列で書く）にあれば `log(sprintf('Removing retired setting %s', $name), ['value' => $value])`、無ければ `log(sprintf('Removing retired setting %s. The manager menu is now decided by the core, so this custom value is no longer used. Use role permissions to hide menu items', $name), ['value' => $value], 2)`。そのあと `deleteSetting($name)`。
- docblock: 何をするか・既定値の一覧の意味（書いた時点の値）・2 回目は行が無いので何もしないこと。

あわせて、ベースラインの 404〜407 行を消し、`20261218_100000_split_element_menu.php` の警告の枝と、それを説明する docblock の行を消す（Decision Log）。

### 項目を足す入口

作らない（本人の判断 2）。docs には、独自の画面はモジュールにすれば「モジュール」のタブに出ることだけを書く。

### メニューの名前と並びの見直し（M3）

判断 4 で決まった案 B のとおりに、`$tabs` のタブ・項目の並びと表示名を変える。表示名の言語キーの扱いは Decision Log（判断 3 の中身）。項目の権限の判定と行き先は変えない（項目を別のタブへ移すときも、判定ごと移す）。「パスワード変更」のリンクは、その画面（`manager/actions/permission/mutate_user_pf.dynamic.php`）の `#actions` のボタンに足し、表示の条件は a=28 と同じ `change_password`。

### docs

- `assets/docs/deprecations.md`: 「一覧」の表に `topmenu_*` の行（非推奨にした版「なし（警告なしで 1.4 で廃止）」、消す版 1.4、代わり「なし。メニューは本体が決める。項目を隠すのはロールの権限」）。「1.4 で消した・変えたもの」に「### 管理画面のメニューの設定（topmenu_*）」の項: 消したもの（設定 6 つ・グローバル設定の小見出し「メニュー」・言語キー 3 つ）、マイグレーションの ID と、既定値のサイト（情報のログ）と独自の値のサイト（警告のログ。`php evo.php log:search "topmenu" --level=warning`）、独自の値のサイトで変わること（本人の判断 1 の例をそのまま）、`config('topmenu_site')` などは null になること、`[(topmenu_site)]` は空になること。#2089 の項（519 行の「警告」と 534 行の後半）を、設定の廃止に合わせて直す。
- `assets/docs/manager-shell.md`: 部品の表のあとに「上のメニュー」の短い節。項目と並びは `menu.php` の `$tabs` の 1 か所で決め、設定は無いこと。項目は権限で出し分けること（判定は `permissions.md`）。残るタブの id は番号を変えず、無くしたタブの番号は使い回さないこと。独自の画面はモジュールにすると「モジュール」のタブに出ること。M3 で、タブと項目の名前・並びが決まったら、この節に今のタブの一覧を書く（`menu.php` を正とし、項目の一覧は書き写さない）。
- M3 の docs: `assets/docs/permissions.md` の 44・45 行（「メニューは「グループ管理」」など、メニューの表示名を挙げている所）、`assets/docs/login-history.md`（メニュー「レポート」）、`deprecations.md`（タブを減らす・項目を移す案なら、「1.4 で消した・変えたもの」の同じ項に、無くなったタブの id と、移った項目を書く）。ほかに `grep -rn "権限管理\|公開状態の一覧\|リソース一覧\|ロール管理\|グループ管理\|モジュール管理" assets/docs` で、メニューの名前として挙げている所を直す（画面の見出しとして挙げている所は、見出しを変えないので直さない）。
- `assets/docs/global-settings.md`: 40 行の型の一覧から `topmenu` を消し、97 行の「表示・ツリー・メニュー・件数・その他」から「メニュー」を消す。
- `assets/docs/login-history.md` の 59 行: 設定で足す案内を消し、メニュー「レポート」に本体が出すことだけにする。
- `assets/docs/migrations.md` の「利用者の設定を上書きしない」: 廃止した設定の例外を足す（Decision Log）。
- `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の 146 行: `topmenu_site`（古い既定）は、マイグレーションが行を消すことを確かめる、と書き直す。

### PR

2 本（Decision Log）。PR のタイトルと本文は `.github/codex-pr-rules.md` に従う。PR 1 の `備考` に、独自の値のサイトで変わること（「決まったこと」の判断 1 の例）と、確かめ方（警告のログの検索）を書く。PR 2 の `備考` に、名前と並びの前後の対応表（今の表示名 → 新しい表示名・移ったタブ）を書く。公式のマニュアル（modx.jp/docs）の画面の説明が古くなることも書く。ラベル「仕様変更」はリリース記事に書く印（Issue に付いている）。

## Concrete Steps

`<work>` は作業用ディレクトリ（リポジトリの外）。検証環境の名前は `evo-validate-2287`。`docker compose` と同梱スクリプトの先頭に毎回 `EVO_VALIDATE_NAME=evo-validate-2287`（と決めたアドレス・ポート）を付ける。起動・Playwright・後片付けは `.claude/skills/adaptive-validation-runner/SKILL.md` と `references/environment.md` に従う。作業ディレクトリは `/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/issue-2287`。

### M0: main の出力の記録

ブランチは main の 3ea54f153 から切ってあり、M1 の変更を入れる前はコードが main と同じ。

1. 検証環境を立てる。
    - 実行: `environment.md` の「並走するとき」で同じ名前の環境とポートの空きを確かめてから、「起動からスモークテストまで」の 1〜4（`setup-site.js --sample --editor`）。
    - 期待: `.github/validation/smoke.js` が全部 PASS。
2. 利用者を作る。`admin`・`editor`（ロール 3）に、次の 5 人を足して 7 人にする。ロールは、ロール 3 の行を一時表に写し、id と名前を替え、メニューに関わる列（`empty_cache`・`view_document`・`new_document`・`save_document`・エレメントの 21 列（`edit_/new_/save_/delete_` の `template`・`snippet`・`chunk`・`plugin`・`module` と `exec_module`）・`file_manager`・`edit_user`・`edit_web_user`・`edit_role`・`access_permissions`・`web_access_permissions`・`remove_locks`・`bk_manager`・`export_static`・`settings`・`view_schedule`・`view_eventlog`・`logs`・`change_password`）を 0 にしてから、表の列だけ 1 にして `user_roles` に入れる。列の名前は先に `docker exec -w /var/www/html evo-validate-2287-app php evo.php db:describe user_roles` で確かめる（無い列は飛ばし、飛ばした列を Progress に書く）。利用者は `setup-site.js` の `createEditor()` と同じ 2 つの INSERT で作り、どのユーザーグループにも入れない。

    | 利用者 | ロール（id） | 1 にする列 |
    | --- | --- | --- |
    | `u_tpl` | 101 | `edit_template`・`new_template`・`save_template`・`delete_template` |
    | `u_module` | 104 | `edit_module`・`new_module`・`save_module`・`delete_module`・`exec_module` |
    | `u_users` | 106 | `edit_user`・`edit_web_user`・`edit_role`・`access_permissions`・`web_access_permissions`・`remove_locks`・`change_password` |
    | `u_ops` | 107 | `bk_manager`・`export_static`・`settings`・`view_schedule`・`view_eventlog`・`logs`・`empty_cache`・`file_manager` |
    | `u_none` | 105 | なし |

    - 期待: 7 人ともログインできる。モジュールが無ければ 1 つ足す（Decision Log の要確認）。
3. main のメニューを記録する。
    - 編集: `<work>/capture-menu.js`（`.github/validation/lib.js` の `login()` を使う）。7 人それぞれでログインし、`index.php?a=1&f=menu` を `X-Evo-Shell: 1` 付きで `page.request.get()` し、応答の `<ul id="nav">` の `outerHTML` を文字列のまま JSON に入れる（`{ "<利用者>": "<ul id=\"nav\">…</ul>" }`）。引数でファイル名の接尾辞を受ける。
    - 実行: `EVO_VALIDATE_NAME=evo-validate-2287 NODE_PATH=<work>/pw/node_modules node <work>/capture-menu.js > <work>/main-menu.json`。続けて `php evo.php db:query "UPDATE modx_system_settings SET setting_value='1' WHERE setting_name='use_udperms'"`（行が無ければ INSERT）で `use_udperms` を 1 にし、同じく `<work>/main-menu-udperms.json` を作り、0 に戻す。
    - 期待: `admin` は 7 つのタブ、`u_none` は「メイン」（ダッシュボード・サイトを表示）だけ、`u_users` は `use_udperms` が 1 のときだけ「グループ管理」2 つが出る、`u_module` は「モジュール」のタブにモジュール管理とモジュールが出る。
4. DB を控える: `docker exec -w /var/www/html evo-validate-2287-app php evo.php db:export --output=/tmp/db-main.sql` → `docker cp evo-validate-2287-app:/tmp/db-main.sql <work>/db-main.sql`。

### M1: 実装

1. 編集: `manager/frames/menu.php`（Plan of Work の「メニューの定義」）。
2. 編集: `manager/includes/default.config.php`・`settings_form.definition.inc.php`・`settings_form.class.inc.php`・`manager/processors/save_settings.processor.php`・`manager/includes/lang/ja.php`・`en.php`（Plan of Work の「設定の画面・保存・既定値・言語キー」）。
    - 実行: `grep -rn "topmenu" --include=*.php manager install assets/snippets assets/plugins assets/modules` → マイグレーション（`migrations/` の 5 本と新規の 1 本）だけが残る。
3. マイグレーション（Plan of Work の「マイグレーション」）。
    - 実行: `docker exec -w /var/www/html evo-validate-2287-app php evo.php make:migration retire_topmenu_settings` → `manager/includes/migrations/<ID>_retire_topmenu_settings.php` ができる。ファイルの所有者がコンテナのユーザーなら、ホストで編集できるか確かめる。
    - 編集: 新しいファイル、`00000000_baseline.php`、`20261218_100000_split_element_menu.php`。
4. 構文の確かめ。
    - 実行: `docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in manager/frames/menu.php manager/includes/default.config.php manager/includes/settings_form.definition.inc.php manager/includes/settings_form.class.inc.php manager/processors/save_settings.processor.php manager/includes/lang/ja.php manager/includes/lang/en.php manager/includes/migrations/00000000_baseline.php manager/includes/migrations/20261218_100000_split_element_menu.php manager/includes/migrations/*_retire_topmenu_settings.php; do php -l $f; done'` → 全部 `No syntax errors detected`。
    - 実行: `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/lang-key-lint.php` → 違反なし。
    - 実行: `assets/docs/testing.md` の「実行」の 2 行（`composer:2 install` と `php:7.4-cli vendor/bin/phpunit`）→ 全部通る（`MigratorTest` がマイグレーションのファイル名を見る）。
5. メニューが main と同じこと。
    - 実行: 検証環境を作業ブランチのコードにし（数秒待つ。OPcache）、M0 の DB のまま `capture-menu.js` で `<work>/m1-menu.json`・`<work>/m1-menu-udperms.json` を作る（このときはまだマイグレーションを流さない。設定の行が残っていても読まないことの確かめになる）。`cmp <work>/main-menu.json <work>/m1-menu.json` と `cmp <work>/main-menu-udperms.json <work>/m1-menu-udperms.json`。
    - 期待: どちらも差が無い。差が出たら、main の出力に合わせて `menu.php` を直す。
6. 推奨コミット: `feat(manager)!: メニューの設定 topmenu_* を廃止し、メニューは本体が決める`（`menu.php`・設定の画面・保存・既定値・言語ファイル）／`feat(migration): 廃止したメニューの設定の行を消し、独自の値をログに残す`（新しいマイグレーション・ベースライン・`20261218_100000`）。

### M2: docs・検証のスクリプト・通しの検証・PR 1

1. 編集: docs（Plan of Work の「docs」。「M3 の docs」の行を除く）。`/doc-audit` で変更したファイルを確かめ、見つかった問題を直す。
2. 編集: `.github/validation/smoke.js` に管理者のメニューの確かめ（Decision Log）、`.github/validation/upgrade-fixture.js` の `verify-upgrade` に `SELECT COUNT(*) FROM <接頭辞>system_settings WHERE setting_name LIKE 'topmenu\_%'` が 0 の確かめ（冒頭の「確かめる項目」のコメントにも足す）、`upgrade-fixtures.md` の説明。
    - 実行: `smoke.js` を流す → 全部 PASS。足した確かめが効くことは、`$tabs` から「レポート」のタブを一時的に消して FAIL になるのを見てから戻して確かめる。
3. 通しの検証（Validation and Acceptance の「M1・M2」の節の全部）。結果は PR 1 の本文の `確認手順` に表で書く。
4. 配布 zip の大きさを main と比べる（`.github/scripts/build-release-zip.sh`。使い方は先頭のコメント）。差を PR 1 の本文に書く。
5. 推奨コミット: `docs: メニューの設定の廃止を反映する`／`test(validation): メニューと設定の行の確かめを足す`。
6. PR 1: `git -C <作業ディレクトリ> branch feat/2287-retire-topmenu-core` で今の位置にブランチを作り、そのブランチを push して、base `main`・本文に `Refs #2287` で PR を作る（Decision Log）。

### M3: メニューの名前と並びの見直し・PR 2

判断 4 は案 B に決まっている。`feat/2287-retire-topmenu-settings`（M2 のコミットまで PR 1 のブランチと同じ）で続ける。

1. 編集: `manager/frames/menu.php` の `$tabs`（Plan of Work の「メニューの名前と並びの見直し」）。`manager/includes/lang/ja.php`・`en.php`（足すキーは日本語と英語の両方。`ui-wording.md` の「変えるときの確かめ」）。案に「パスワード変更」のボタンがあれば `mutate_user_pf.dynamic.php`。
    - 実行: M1 の 4 と同じ `php -l`・`lang-key-lint.php`。
2. 選んだ案の表を、7 人それぞれの期待（出るタブ・項目の並び・表示名）に書き直して `<work>/expected-m3.json` にし、`capture-menu.js` の出力（`<work>/m3-menu.json`・`m3-menu-udperms.json`）から、タブの名前・項目の表示名・`href` を抜き出して比べるスクリプト `<work>/check-m3.js` を作る。
    - 期待: 7 人とも、`expected-m3.json` と同じ。`main-menu.json` と比べて、どの利用者にも、出る項目の `href` の集合が変わらない（名前と位置だけが変わり、出し分けは変わらない）。
3. 編集: docs（Plan of Work の「M3 の docs」と、manager-shell.md の「上のメニュー」の節）、`.github/validation/smoke.js` のタブの数。
    - 実行: `smoke.js` が全部 PASS。
4. お試し環境を本人に渡す（`.agent/plans/2026-12-17-element-type-screens.md` の「お試し環境」と同じ手順。名前は `evo-try-2287`）。見てほしい所: タブと項目の名前・並び、テーマを替えたときのメニューの折り返し（タブの数・名前の長さが変わるため）、`u_users`・`u_ops` で入ったときの見え方。直しが出たらこのブランチに積む。
5. 推奨コミット: `feat(manager): メニューのタブと項目の名前・並びを見直す`／（ボタンを足すなら）`feat(manager): プロフィールにパスワード変更のボタンを足す`／`docs: メニューの名前の見直しを反映する`。
6. PR 2: push して、base は PR 1 のブランチ、本文に `Closes #2287`。本人の確認が済んでからレビューに出す。PR 1 のマージ後に base を `main` へ替える。

## Validation and Acceptance

確かめる利用者は M0 の 7 人（`admin`・`editor`・`u_tpl`・`u_module`・`u_users`・`u_ops`・`u_none`）。

「既定の設定のサイトでメニューが変わらない」から「互換の版」までは M1・M2（PR 1）の完了の条件。M3（PR 2）の完了の条件は最後の「見直したメニュー（M3）」の節で、M3 のあとはメニューの HTML が main と違ってよい。

### 既定の設定のサイトでメニューが変わらない（M1・M2）

| 見るもの | 比べ方 | 期待 |
| --- | --- | --- |
| 7 人のメニュー（`use_udperms` 0） | `cmp main-menu.json m1-menu.json` | 差が無い |
| 7 人のメニュー（`use_udperms` 1） | `cmp main-menu-udperms.json m1-menu-udperms.json` | 差が無い |
| マイグレーションのあとのメニュー | M2 で `migrate` のあと、もう一度 `capture-menu.js` → `cmp` | 差が無い |
| シェルの動き | 管理者で、タブを押す・項目を押す（シェルの移動）・ページの再読み込み | 開いた画面の項目に `aria-current="page"`、タブの帯が本文に隠れない（`--shell-menu-height`）。main と同じ |

### アップデート

`<work>/db-main.sql` を `EVO_CLI_IMPORT=1 php evo.php db:import` で戻し、`system_settings` を次の形にしてから、作業ブランチのコードで `docker exec -w /var/www/html evo-validate-2287-app php evo.php migrate` を流す。

| 設定 | アップデートの前の値 | 期待するログ |
| --- | --- | --- |
| `topmenu_site` | 古い既定値 `home,preview,refresh_site,search,add_resource,add_weblink` | 情報 `Removing retired setting topmenu_site` |
| `topmenu_element` | `element_management,manage_files`（#2089 の前の既定値） | 情報 `Updated the setting`（`20261218_100000`）と情報 `Removing retired setting topmenu_element`。`element_management` の警告は出ない |
| `topmenu_user` | ` change_user_pf , change_password `（空白入り） | 情報 |
| `topmenu_tools` | `edit_settings,bk_manager,<モジュールの名前>`（並べ替え・エクスポートを隠す・モジュールを移す） | 警告。`value` が元の値 |
| `topmenu_reports` | 空 | 警告。`value` が空 |
| `topmenu_security` | 行なし（`DELETE`） | なし |

- 実行: `php evo.php db:query "SELECT setting_name FROM modx_system_settings WHERE setting_name LIKE 'topmenu\_%'"` → 0 行。`php evo.php log:search "topmenu" --level=warning` → 2 件（`topmenu_tools`・`topmenu_reports`）。`php evo.php log:search "element_management"` → 0 件。
- 2 回目の `php evo.php migrate` → `Nothing to migrate.`。
- 管理者のメニュー → 既定の 7 タブ（`capture-menu.js` の `admin` が `main-menu.json` と同じ）。「ツール」にモジュールは出ず、「モジュール」のタブにだけ出る。
- Web のアップデーター（`admin` でログイン → アップデート）でも、上の表の形を 1 回通し、同じログが出る。

### 新規インストール

`setup-site.js --reinstall` のあと、`topmenu_` の行が 0 行（グローバル設定を保存したあとも 0 行）、管理者のメニューが既定の 7 タブ。

### グローバル設定の画面

- `index.php?a=17` の「管理画面」タブに小見出し「メニュー」が無い。ほかの小見出し（表示・ツリー・件数・その他）は main と同じ並び。
- 何も変えずに保存 → 保存できる、`topmenu_` の行が増えない、`php evo.php log:search "Undefined" --limit=5` に新しい記録が無い。

### 互換の版

- `php:7.4-cli` の `php -l`（M1 の 4）。
- PHP 7.4 の環境（`environment.md` の「ほかの PHP の版で検証するとき」）で `smoke.js` が全部 PASS、管理者のメニューが `main-menu.json` の `admin` と同じ。
- DB を `EVO_DB_IMAGE=mysql:5.7` にした環境で、「アップデート」の表の形を 1 回通す（`environment.md` の「DB の版を変える」）。

### 見直したメニュー（M3）

- 7 人のメニューが、選んだ案の表と同じ（M3 の 2 の `check-m3.js`）。`use_udperms` 1 でも同じ。
- どの利用者にも、出る項目の行き先（`href`）の集合が main と同じ（権限の出し分けが変わらない）。
- 画面の見出し（a=75・99・86・106・70 など）とダッシュボードの文言は main と同じ（メニュー用のキーを足した項目）。
- シェルの動き（`aria-current`・`--shell-menu-height`）が、「既定の設定のサイトでメニューが変わらない」と同じく動く。同梱の 7 テーマで、幅 1024px と 1280px のときにタブが重ならない（画面写真）。
- 右上のユーザーのメニューが、ボタンで開閉でき（もう一度押すと閉じる・Esc・Tab）、キーボードだけで選べ、項目が権限どおり。右クリックのメニュー（子リソースの一覧・ユーザー・モジュール・ツリー）が main と同じ項目・開閉で動く。
- `smoke.js` が全部 PASS。`lang-key-lint.php` が違反なし。

### Issue のやることとの対応

- 設定の画面の項目・既定値・保存・言語キーを消す → 「グローバル設定の画面」と M1 の 2 の `grep`。`install/sql/default_settings.sql` には元から無い（Surprises）。
- 既存のサイトの行を消し、独自の値はログに残す → 「アップデート」。
- 権限で出し分ける動きは今のまま → 「既定の設定のサイトでメニューが変わらない」の 7 人の比べと、「見直したメニュー」の `href` の集合の比べ。
- 項目を足す入口 → 作らない（本人の判断 2）。
- `deprecations.md` に書く → M2 の 1（と M3 の 3）。

## Idempotence and Recovery

- マイグレーションは、行が無ければ何もしないので、何度流しても同じ。アップデートの途中で止まって流し直しても、消した行は消えたまま、残った行だけが消える（ログは残った行の分だけ出る）。
- 検証の DB は `<work>/db-main.sql` からいつでも戻せる（`db:import` は戻す前の DB をスナップショットに取る）。
- 途中で止めるときは、Progress と Decision Log を更新し、どの手順まで済んだかを書く。ブランチを切り替えたあとは数秒待つ（OPcache が古いコードを返すことがある）。
- 検証環境は、PR を出したあと `environment.md` の「後片付け」で消す（本人がお試し環境を求めたときは残す）。

## Artifacts and Notes

- Issue: #2287
- マイルストーン: 1.4。ラベル: enhancement・仕様変更。
- 関連: #2089（エレメントの種類ごとの画面。main に入っている。計画は `.agent/plans/2026-12-17-element-type-screens.md`。その「判断 5」で、設定の廃止をこの Issue に回した）。PR #2292・#2296。
- ブランチ: `feat/2287-retire-topmenu-core`（PR 1。M2 の時点の `feat/2287-retire-topmenu-settings` から作り、Issue に紐づけない）、`feat/2287-retire-topmenu-settings`（PR 2。Issue に紐づけ済み。main の 3ea54f153 から）。
- 主なファイル: `manager/frames/menu.php`、`manager/includes/default.config.php`、`manager/includes/settings_form.definition.inc.php`、`manager/includes/settings_form.class.inc.php`、`manager/processors/save_settings.processor.php`、`manager/includes/lang/ja.php`・`en.php`、`manager/includes/migrations/<ID>_retire_topmenu_settings.php`（新規）・`00000000_baseline.php`・`20261218_100000_split_element_menu.php`、`.github/validation/smoke.js`・`upgrade-fixture.js`、docs（Plan of Work の「docs」）。
- 検証の記録: `<work>/main-menu.json`・`main-menu-udperms.json`・`m1-menu.json`・`m1-menu-udperms.json`・`db-main.sql`・`expected-m3.json`・`m3-menu.json`・`m3-menu-udperms.json`。

### 決まったこと

1. **独自の値にしていたサイトのメニュー**（本人の判断 1 → A）。アップデートのあと、どのサイトも本体の並びになり、元の値はシステムログの警告に残る。例: 「ツール」を「グローバル設定 → バックアップ」の順にしていたサイトは本体の並びに戻る。値から外して隠していた「エクスポート」や「ウェブユーザー管理」は、その権限があれば出る（「ダッシュボード」「サイトを表示」は権限を見ないので必ず出る。既定の管理者のロール（ロール 1）は全部の権限を持つので全部出る）。値を空にして隠していたタブ（例:「レポート」）も出る。モジュールの名前を「ツール」に書いていたサイトでは、そのモジュールは「モジュール」のタブにだけ出る。隠したい項目はロールの権限で外す。
2. **項目を足す入口**（本人の判断 2 → A）。作らない。独自の画面はモジュールにすれば「モジュール」のタブに出る。
3. **メニューの項目名と並びそのもの**（本人の判断 3 → B）。この Issue で見直す。段階は M3（PR 2）。案は B（判断 4）。

4. **メニューの見直しの案**（本人の判断 4 → 案 B。細部も決まった）。6 タブにする。名前は項目名から「〜管理」「一覧」を外す方針で、「グループ管理」は「ユーザーグループ」（ウェブは「ウェブユーザーグループ」）、「モジュール管理」は「モジュールの編集」。

### 見直しの内容（M3。決まったもの）

今のメニュー（`manager/frames/menu.php`。表示名は `ja.php` / `en.php`。出し分けは、空なら必ず出る）:

| タブ（id・キー） | 項目 | 表示名 | 行き先 | 出し分け |
| --- | --- | --- | --- | --- |
| メイン / Site（1・`site`） | `home` | ダッシュボード / Home | a=2 | なし |
| | `preview` | サイトを表示 / View Site | サイトの URL（別のタブ） | なし |
| | `refresh_site` | サイトをリフレッシュ / Clear Cache | a=26（POST） | `empty_cache` |
| | `search` | 検索 / Search | a=71 | `canOpenRoute(71)`（`view_document`） |
| | `resource_list` | リソース一覧 / Resources List | a=120 | `can('document.view')` |
| | `add_resource` | リソースを投稿 / New Resource | a=4 | `canCreateDocumentUnder(0)` |
| | `add_weblink` | ウェブリンクを作成 / New Weblink | a=72 | `canCreateDocumentUnder(0)` |
| エレメント / Elements（2・`elements`） | `template_list`〜`plugin_list` | テンプレート・テンプレート変数・チャンク・スニペット・プラグイン | a=138〜142 | `EvoElementList::entrances()`（`canOpenRoute()`） |
| | `category_list` | カテゴリー / Categories | a=143 | `canOpenRoute(143)` |
| | `manage_files` | ファイルマネージャー / File Manager | a=31 | `file_manager` |
| モジュール / Modules（3・`modules`） | `module_management` | モジュール管理 / Manage Modules | a=106 | `canManageElement('module')`（タブは `exec_module` のときだけ） |
| | 各モジュール | モジュールの名前 | a=112&id=… | `getExecutableModules()` |
| 権限管理 / Security（4・`users`） | `user_manage` | ユーザー管理 / Manager Users | a=75 | `can('user.edit')` |
| | `web_user_manage` | ウェブユーザー管理 / Web Users | a=99 | `can('webuser.edit')` |
| | `role_manage` | ロール管理 / Roles | a=86 | `can('role.edit')` |
| | `manager_permissions` | グループ管理 / Manager Permissions | a=40 | `access_permissions` かつ `use_udperms` |
| | `web_permissions` | グループ管理（ウェブ） / Web Permissions | a=91 | `web_access_permissions` かつ `use_udperms` |
| | `remove_locks` | ロックを解除 / Remove Locks | 確認のあと a=67 へ POST | `remove_locks` |
| ユーザー / User（7・`user`） | `change_user_pf` | プロフィール / Profile | a=74 | `change_password` |
| | `change_password` | パスワード変更 / Change Password | a=28 | `change_password` |
| ツール / Tools（5・`tools`） | `bk_manager` | バックアップ・リストア / Backup | a=93 | `bk_manager` |
| | `export_site` | エクスポート / Export Static HTML | a=83 | `export_static` |
| | `edit_settings` | グローバル設定 / Configuration | a=17 | `settings` |
| レポート / Reports（6・`reports`） | `site_schedule` | 公開状態の一覧 / Schedule | a=70 | `view_schedule` |
| | `eventlog_viewer` | システムログ / System log | a=114 | `view_eventlog` |
| | `view_logging` | 管理操作ログ / Manager Actions | a=13 | `logs` |
| | `view_login_history` | ログイン履歴 / Login history | a=136 | `logs` |
| | `view_sysinfo` | システム情報 / System Info | a=53 | `logs` |

案 B（項目の行き先と権限の出し分けは変えない。画面の見出しは変えない）:

- タブ: 「メイン」→「サイト」、「権限管理」→「ユーザー」。タブ「ユーザー」（id 7。自分のアカウント）は無くす。
- サイト（1）: ダッシュボード・サイトを表示・サイトをリフレッシュ・検索・リソース・公開スケジュール（「レポート」から移す）・リソースを投稿・ウェブリンクを作成。
- エレメント（2）・モジュール（3）: タブは今のまま。「モジュール管理」→「モジュールの編集」。
- ユーザー（4）: ユーザー・ウェブユーザー・ロール・ユーザーグループ・ウェブユーザーグループ。
- ツール（5）: バックアップ・リストア・エクスポート・ロックを解除（「権限管理」から移す）・グローバル設定。
- レポート（6）: システムログ・管理操作ログ・ログイン履歴・システム情報。
- 項目名: 「リソース一覧」→「リソース」、「公開状態の一覧」→「公開スケジュール」、「ユーザー管理」→「ユーザー」、「ウェブユーザー管理」→「ウェブユーザー」、「ロール管理」→「ロール」。英語も同じ方針（例: Security → Users、Resources List → Resources）。
- 自分のアカウントのタブ（7）を無くす代わりに、プロフィールは右上のユーザー名から開き、プロフィールの画面（a=74）のボタンに「パスワード変更」（a=28。条件は `change_password`）を足す。
- 影響: 言語キーは、メニューだけが使うキー（`users`・`resources_list`・`manager_permissions`・`web_permissions`）の値を直し、見出しと共用のキー（`site`・`user_management_title`・`web_user_management_title`・`role_management_title`・`module_management`・`site_schedule`）は `menu_*` のキーを足す。`user` は、ほかに使う所が無ければ消す。マイグレーションは不要。docs は `permissions.md` の 44・45 行と `manager-shell.md`、`deprecations.md` にタブの id `limenu7`・`menu7` が無くなったことと移った項目を書く（本体のテーマは id を見ていない。Surprises）。smoke はタブの数を 6 に直す。

## Interfaces and Dependencies

- 無くなるもの: グローバル設定 `topmenu_site`・`topmenu_element`・`topmenu_security`・`topmenu_user`・`topmenu_tools`・`topmenu_reports`（`config('topmenu_*')` は null、`[(topmenu_*)]` は空）、グローバル設定の小見出し「メニュー」、設定の行の型 `topmenu`（`EvoSettingsForm`）、`setModifiedConfig()`（`save_settings.processor.php`）、`menu.php` の関数 `buildMenu()`、言語キー `settings_section_menu`・`topmenu_items_title`・`topmenu_items_message`、`20261218_100000_split_element_menu.php` の警告。M3 で、タブ 1 つ（id 7）。
- 足すもの: 共通のメニューの、ボタンで開く形（`ContextMenu::forButton()`・`addLink()`・`addLabel()`・`buttonAttributes()`・`markAssetsLoaded()`、`EvoContextMenu` の `data-menu-button`）と popover での開閉、右上のユーザーのメニュー、テーマの変数 `--context-menu-button-gap`・`--context-menu-button-overhang`、README の動作要件のブラウザー。マイグレーション `<ID>_retire_topmenu_settings`。M3 で、メニュー用の言語キー `menu_*`（見出しと共用のキーの項目の分）。プロフィールの画面の「パスワード変更」のボタン。
- 変えないもの: ツリーの `#mx_contextmenu`、項目ごとの権限の判定と行き先、画面の見出し、`EvoElementList::entrances()`、`ManagerAPI` の権限の表、`EvoShell.reloadMenu()`、モジュールのタブの作り、ダッシュボード、DB のスキーマ、イベント（メニューに項目を足すイベントは作らない）。M1・M2 では、メニューの HTML（タブの id・並び・名前・項目の HTML）も変えない。
