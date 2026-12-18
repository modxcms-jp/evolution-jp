# ExecPlan: 管理画面のメニューの設定（topmenu_*）を廃止し、メニューは本体が決める

## Purpose / Big Picture

管理画面の上のメニューは、グローバル設定の 6 つの値（`topmenu_site` など）に書いた項目の名前の並びで組まれている。本体が画面を足す・廃止するたびにこの値を書き換えるマイグレーションが要り、独自の並びにしたサイトには新しい画面が出ず、廃止した画面の名前が残る。この計画で設定を廃止し、メニューのタブと項目の並びを `manager/frames/menu.php` の 1 か所の定義で決める。項目を権限で出し分ける動きは今のまま。既存のサイトの設定の行はアップデートのマイグレーションで消し、独自の値にしていたサイトには、消したことと元の値をシステムログ（警告）に残す。

既定の設定のサイトでは、どの利用者にも、メニューの HTML が今と 1 文字も変わらないことを完了の条件にする。

## Progress

- [x] (2026-12-18) 計画の作成（今の作りの調査・設計）
- [ ] 本人の判断（「本人の判断が要ること」の 3 つ）を受けて Decision Log に書く
- [ ] M0: main のメニューの出力を 7 人分記録する（`main-menu.json`）・main の DB を控える
- [ ] M1: メニューの定義を `menu.php` の 1 か所にし、設定の画面・保存・既定値・言語キーを消し、マイグレーションを足す
- [ ] M2: docs・検証のスクリプト・通しの検証・PR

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
    | `topmenu_site` | `home,preview,refresh_site,search,resource_list,add_resource,add_weblink` | `home,preview,refresh_site,search,add_resource,add_weblink`（2014 年まで） |
    | `topmenu_element` | `template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,category_list,manage_files` | `element_management,manage_files,manage_metatags`（2015 年まで）・`element_management,manage_files`・`template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,element_list,manage_files`（main の 6f7f83fc8〜81f81ab77 の間だけ） |
    | `topmenu_security` | `user_manage,web_user_manage,role_manage,manager_permissions,web_permissions,remove_locks` | なし |
    | `topmenu_user` | `change_user_pf,change_password` | `change_user_pf,change_password,messages` |
    | `topmenu_tools` | `bk_manager,export_site,edit_settings` | `bk_manager,import_site,export_site,edit_settings`・`bk_manager,export_site,import_site,edit_settings` |
    | `topmenu_reports` | `site_schedule,eventlog_viewer,view_logging,view_login_history,view_sysinfo` | `site_schedule,eventlog_viewer,view_logging,view_sysinfo` |

- 項目の名前は、メニューの読み方（`buildMenu()`）では前後の空白と `*` を除いて比べる。保存の処理の `setModifiedConfig()`（`save_settings.processor.php` の 83 行。使うのは `topmenu_*` だけ）も、既定値と違う値の先頭の `* ` を除く。古い画面の印の名残で、今の画面は `*` を付けない。

## Decision Log

- 2026-12-18 / Claude（planner）/ 決定: メニューの定義は `manager/frames/menu.php` に置き、タブの並び・タブの中の項目の並び・項目ごとの権限の判定を 1 つの配列（`$tabs`）で書く。クラスには出さない。根拠: 使うのは `menu.php` だけで、項目の判定は `evo()`・`manager()` の権限の呼び出しそのもの（単体テストで差し替える意味が薄い）。`DocumentMenu::ITEMS`（右クリックメニュー）のような列の表にもしない。項目ごとの判定が `hasPermission()`・`can()`・`canOpenRoute()`・`canCreateDocumentUnder(0)`・`use_udperms` と 5 通りあり、表の列にすると分岐が増えるため。
- 2026-12-18 / Claude（planner）/ 決定: 項目の配列のキーは今の項目の名前（`home`・`bk_manager` など）のまま残す。出力には使わないが、コードを読むときの目印になり、Decision Log・ログ・docs で同じ名前を使える。
- 2026-12-18 / Claude（planner）/ 決定: タブの `id`（`limenu1`〜`limenu7`・`menu1`〜`menu7`）・タブの出る順（メイン 1・エレメント 2・モジュール 3・権限管理 4・ユーザー 7・ツール 5・レポート 6）・最初のタブだけ `class="active"`・項目の HTML（`item()`）は変えない。テーマの CSS とシェルの JS（`markCurrentMenu()`・`fitMenuHeight()`）が頼るため。
- 2026-12-18 / Claude（planner）/ 決定: 項目の並びは、今の既定値の並びそのまま（Surprises の表の「今の既定値」）。モジュールのタブ（モジュール管理 → 実行できるモジュール。`module.execute` が無ければタブごと出さない）は今も設定を読まないので、そのまま。
- 2026-12-18 / Claude（planner）/ 決定: 関数 `buildMenu()` は消す。`menu.php` の中だけで定義され、メニューを描くときにしか存在しないので、外のコードから呼べる前提は無い。`item()` は残す。
- 2026-12-18 / Claude（planner）/ 決定: 既存のサイトの行は、新しいマイグレーション 1 本で、値を問わず消す。値を「カンマで分け、前後の空白と `*` を除き、空を捨てて、カンマでつなぎ直した形」にして、Surprises の表の今の既定値か過去の既定値のどれかと同じなら、情報のログ（`Removing retired setting topmenu_site` と `value`）。違えば（空を含む）、警告のログ（type 2）に元の値を残す。根拠: 過去の既定値のままのサイトは、利用者が選んだ並びではない（ベースラインと前のマイグレーションが、同じ値を今の既定値へ直してきた）。警告は、利用者が変えた値のサイトだけに出したい。過去の既定値の表はこのマイグレーションの中に書く（`default.config.php` から消えるため。マイグレーションは書いた時点の値を持つのが前例）。前例: `20261214_200000_remove_fe_editor_lang_setting.php`・`20261202_180000_remove_xhtml_urls_setting.php`（値を問わず消し、値をログに残す）。
- 2026-12-18 / Claude（planner）/ 決定: ベースライン（`00000000_baseline.php`）の 404〜407 行（`topmenu_site` を古い既定値から今の既定値へ直す）を消す。新しいマイグレーションが、古い既定値も既定値として情報のログで消すので、結果は同じ。
- 2026-12-18 / Claude（planner）/ 決定: `20261218_100000_split_element_menu.php` は、警告の枝（`element_management` があれば足す名前を案内する）を消し、旧既定値を今の既定値に直す部分だけ残す。docblock も合わせる。根拠: main だけにあり、まだどのリリースにも入っていない。残すと、同じアップデートで「設定に足す」案内と「設定を消した」警告が続けて出る。リリース済みの `20261107_112600`・`20261118_180538` と、`manager_login_log` の表を作るためにアップデーターへ送る役もある `20261214_120000` は触らない（値を直したあと新しいマイグレーションが消すだけで、ログが 1 行増えるほかに害は無い）。
- 2026-12-18 / Claude（planner）/ 決定: `user_settings`・`web_user_settings` の `topmenu_*` は探さない。設定の行は `scope` を持たず（`settings_form.definition.inc.php` の 926〜941 行）、1.2.6J のユーザー編集画面にも無い（`git grep topmenu release-1.2.6J` はグローバル設定の画面だけ）。
- 2026-12-18 / Claude（planner）/ 決定: アップデートの前に開いていたグローバル設定の画面から保存すると、`topmenu_*` の欄が送られ、行が戻る。手当てしない。送られたキーを全部保存する作りは `assets/docs/core-issues.md` の「グローバル設定の保存が、送られたキーをすべて保存する」で扱う課題で、戻った行はどのコードも読まない。
- 2026-12-18 / Claude（planner）/ 決定: PR は 1 本（Issue に紐づいた `feat/2287-retire-topmenu-settings` から、本文に `Closes #2287`）。根拠: メニューの組み替えと設定の廃止は切り離せない（設定を読んだまま定義だけ 1 か所にする段階は、意味のある中間の形にならない）。差分は `menu.php`・設定の画面と保存・既定値・言語キー・マイグレーション 2 本の手直しと 1 本の新規・docs・検証のスクリプトで、1 本でレビューできる量。本人の判断で項目を足す入口（イベント）を作ることになっても、同じ PR の別のコミットにする。
- 2026-12-18 / Claude（planner）/ 決定: 検証のスクリプトにも足す。`.github/validation/smoke.js` に、管理者のメニューの 7 つのタブと、タブごとに 1 つの項目のリンク（エレメントの `a=31`、ツールの `a=17`、レポートの `a=53` など）が出ることの確かめ。`.github/validation/upgrade-fixture.js` の `verify-upgrade` に、`topmenu_` で始まる設定の行が無いことの確かめ（`upgrade-fixture-data.sql` は古い既定値の `topmenu_site` を入れている）。
- 2026-12-18 / Claude（planner）/ 決定: `assets/docs/migrations.md` の「利用者の設定を上書きしない」に、廃止した設定の行は値を問わず消し、既定値と違う値は元の値を警告で残す、という例外を書き足す。xhtml_urls（「いいえ」を選んだサイトの値も消した）で既にそうしているが、決まりに書かれていない。
- 2026-12-18 / Claude（planner）/ 決定: `assets/docs/core-issues.md` には足さない。メニューとダッシュボードが同じ画面の入口の権限を別々に書いている点（例: バックアップは両方が `hasPermission('bk_manager')`）は見つけたが、権限の整理は 1.4 の権限の作業（#1357 の続き）の範囲で扱う。
- 要確認（M1 で確かめる）: `setup-site.js` で入れたサンプルのサイトに、有効なモジュールがあるか（`php evo.php db:query "SELECT id,name,disabled FROM modx_site_modules"`）。無ければ M0 の 2 で 1 つ足す（「モジュール」のタブを出すため）。

## Outcomes & Retrospective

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

本人の判断 2 で決める。推奨は「作らない」。作ると決まったら、M1 の最後に別のコミットで足す（イベント名・渡す値・`system_eventnames.sql` の行・既存のサイトにイベント名の行を足すマイグレーション・`events-and-plugins.md` の説明。設計はそのときに Decision Log に書く）。

### docs

- `assets/docs/deprecations.md`: 「一覧」の表に `topmenu_*` の行（非推奨にした版「なし（警告なしで 1.4 で廃止）」、消す版 1.4、代わり「なし。メニューは本体が決める。項目を隠すのはロールの権限」）。「1.4 で消した・変えたもの」に「### 管理画面のメニューの設定（topmenu_*）」の項: 消したもの（設定 6 つ・グローバル設定の小見出し「メニュー」・言語キー 3 つ）、マイグレーションの ID と、既定値のサイト（情報のログ）と独自の値のサイト（警告のログ。`php evo.php log:search "topmenu" --level=warning`）、独自の値のサイトで変わること（本人の判断 1 の例をそのまま）、`config('topmenu_site')` などは null になること、`[(topmenu_site)]` は空になること。#2089 の項（519 行の「警告」と 534 行の後半）を、設定の廃止に合わせて直す。
- `assets/docs/manager-shell.md`: 部品の表のあとに「上のメニュー」の短い節。項目と並びは `menu.php` の `$tabs` の 1 か所で決め、設定は無いこと。項目は権限で出し分けること（判定は `permissions.md`）。タブの id は変えないこと（テーマと `shell.js` が頼る）。独自の画面はモジュールにすると「モジュール」のタブに出ること（判断 2 の結果に合わせる）。
- `assets/docs/global-settings.md`: 40 行の型の一覧から `topmenu` を消し、97 行の「表示・ツリー・メニュー・件数・その他」から「メニュー」を消す。
- `assets/docs/login-history.md` の 59 行: 設定で足す案内を消し、メニュー「レポート」に本体が出すことだけにする。
- `assets/docs/migrations.md` の「利用者の設定を上書きしない」: 廃止した設定の例外を足す（Decision Log）。
- `.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の 146 行: `topmenu_site`（古い既定）は、マイグレーションが行を消すことを確かめる、と書き直す。

### PR

1 本（Decision Log）。PR のタイトルと本文は `.github/codex-pr-rules.md` に従う。`備考` に、独自の値のサイトで変わること（本人の判断 1 の例）と、確かめ方（警告のログの検索）を書く。ラベル「仕様変更」はリリース記事に書く印（Issue に付いている）。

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
6. 項目を足す入口を作ると決まっていれば、ここで別のコミットにする。
7. 推奨コミット: `feat(manager)!: メニューの設定 topmenu_* を廃止し、メニューは本体が決める`（`menu.php`・設定の画面・保存・既定値・言語ファイル）／`feat(migration): 廃止したメニューの設定の行を消し、独自の値をログに残す`（新しいマイグレーション・ベースライン・`20261218_100000`）。

### M2: docs・検証のスクリプト・通しの検証・PR

1. 編集: docs（Plan of Work の「docs」）。`/doc-audit` で変更したファイルを確かめ、見つかった問題を直す。
2. 編集: `.github/validation/smoke.js` に管理者のメニューの確かめ（Decision Log）、`.github/validation/upgrade-fixture.js` の `verify-upgrade` に `SELECT COUNT(*) FROM <接頭辞>system_settings WHERE setting_name LIKE 'topmenu\_%'` が 0 の確かめ（冒頭の「確かめる項目」のコメントにも足す）、`upgrade-fixtures.md` の説明。
    - 実行: `smoke.js` を流す → 全部 PASS。足した確かめが効くことは、`$tabs` から「レポート」のタブを一時的に消して FAIL になるのを見てから戻して確かめる。
3. 通しの検証（Validation and Acceptance の全部）。結果は PR の本文の `確認手順` に表で書く。
4. 配布 zip の大きさを main と比べる（`.github/scripts/build-release-zip.sh`。使い方は先頭のコメント）。差を PR の本文に書く。
5. 推奨コミット: `docs: メニューの設定の廃止を反映する`／`test(validation): メニューと設定の行の確かめを足す`。
6. push して PR を作る（`Closes #2287`）。

## Validation and Acceptance

確かめる利用者は M0 の 7 人（`admin`・`editor`・`u_tpl`・`u_module`・`u_users`・`u_ops`・`u_none`）。

### 既定の設定のサイトでメニューが変わらない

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

### Issue のやることとの対応

- 設定の画面の項目・既定値・保存・言語キーを消す → 「グローバル設定の画面」と M1 の 2 の `grep`。`install/sql/default_settings.sql` には元から無い（Surprises）。
- 既存のサイトの行を消し、独自の値はログに残す → 「アップデート」。
- 権限で出し分ける動きは今のまま → 「既定の設定のサイトでメニューが変わらない」の 7 人の比べ。
- 項目を足す入口 → 本人の判断 2。
- `deprecations.md` に書く → M2 の 1。

## Idempotence and Recovery

- マイグレーションは、行が無ければ何もしないので、何度流しても同じ。アップデートの途中で止まって流し直しても、消した行は消えたまま、残った行だけが消える（ログは残った行の分だけ出る）。
- 検証の DB は `<work>/db-main.sql` からいつでも戻せる（`db:import` は戻す前の DB をスナップショットに取る）。
- 途中で止めるときは、Progress と Decision Log を更新し、どの手順まで済んだかを書く。ブランチを切り替えたあとは数秒待つ（OPcache が古いコードを返すことがある）。
- 検証環境は、PR を出したあと `environment.md` の「後片付け」で消す（本人がお試し環境を求めたときは残す）。

## Artifacts and Notes

- Issue: #2287
- マイルストーン: 1.4。ラベル: enhancement・仕様変更。
- 関連: #2089（エレメントの種類ごとの画面。main に入っている。計画は `.agent/plans/2026-12-17-element-type-screens.md`。その「判断 5」で、設定の廃止をこの Issue に回した）。PR #2292・#2296。
- ブランチ: `feat/2287-retire-topmenu-settings`（Issue に紐づけ済み。main の 3ea54f153 から）。PR は 1 本で、このブランチから出す。
- 主なファイル: `manager/frames/menu.php`、`manager/includes/default.config.php`、`manager/includes/settings_form.definition.inc.php`、`manager/includes/settings_form.class.inc.php`、`manager/processors/save_settings.processor.php`、`manager/includes/lang/ja.php`・`en.php`、`manager/includes/migrations/<ID>_retire_topmenu_settings.php`（新規）・`00000000_baseline.php`・`20261218_100000_split_element_menu.php`、`.github/validation/smoke.js`・`upgrade-fixture.js`、docs（Plan of Work の「docs」）。
- 検証の記録: `<work>/main-menu.json`・`main-menu-udperms.json`・`m1-menu.json`・`m1-menu-udperms.json`・`db-main.sql`。

### 本人の判断が要ること

1. **独自の値にしていたサイトのメニュー**（互換）。アップデートのあと、どのサイトも本体の並びになる。例: 「ツール」を「グローバル設定 → バックアップ」の順にしていたサイトは「バックアップ・リストア → エクスポート → グローバル設定」に戻る。値から外して隠していた「エクスポート」や「ウェブユーザー管理」は、その権限があれば出る（「ダッシュボード」「サイトを表示」は権限を見ないので必ず出る。既定の管理者のロール（ロール 1）は全部の権限を持つので全部出る）。値を空にして隠していたタブ（例:「レポート」）も出る。モジュールの名前を「ツール」に書いていたサイトでは、そのモジュールは「モジュール」のタブにだけ出る。
    - A（推奨）: 全部のサイトを本体の並びにし、元の値をシステムログの警告に残す（Issue の方針どおり。隠したい項目はロールの権限で外す）。
    - B: 並びは本体が決め、「項目を隠す」だけを新しい設定（項目ごとのチェックボックスなど）で残す。設定の画面・保存・既定値が別の形で残り、新しい画面を足すたびに考えることが残る。
    - C: 1.4 では独自の値のサイトだけ今の読み方を続け、非推奨の警告を出して 1.5 で消す。メニューの決め方が 2 通り残る。
2. **項目を足す入口**。今の設定でも任意のリンクは足せず（本体の項目とモジュールの名前だけ）、メニューに項目を足すイベントも無い。
    - A（推奨）: 作らない。独自の画面はモジュールにすれば「モジュール」のタブに出る。要望が来たら別の Issue で作る。
    - B: この PR で新しいイベント（例: `OnManagerMenuPrerender`。タブと項目の配列をプラグインに渡し、足す・並べ替える・外すを許す）を作る。イベント名の行を足すマイグレーションと docs が要り、配列の形がプラグインとの約束になる。
3. **メニューの項目名と並びそのもの**。
    - A（推奨）: 今の既定値の名前と並びのまま（既定のサイトでは何も変わらない）。見直すなら別の Issue にする。
    - B: この Issue で見直す。例: タブ「権限管理」（`lang('users')`）と「ユーザー」（`lang('user')`。プロフィール・パスワード変更）の名前が紛らわしい、「ロックを解除」を「権限管理」から「ツール」へ移す、など。どれを変えるかを実装の前に決める。

## Interfaces and Dependencies

- 無くなるもの: グローバル設定 `topmenu_site`・`topmenu_element`・`topmenu_security`・`topmenu_user`・`topmenu_tools`・`topmenu_reports`（`config('topmenu_*')` は null、`[(topmenu_*)]` は空）、グローバル設定の小見出し「メニュー」、設定の行の型 `topmenu`（`EvoSettingsForm`）、`setModifiedConfig()`（`save_settings.processor.php`）、`menu.php` の関数 `buildMenu()`、言語キー `settings_section_menu`・`topmenu_items_title`・`topmenu_items_message`、`20261218_100000_split_element_menu.php` の警告。
- 足すもの: マイグレーション `<ID>_retire_topmenu_settings`。本人の判断 2 が B なら、イベント 1 つ。
- 変えないもの: メニューの HTML（タブの id・並び・項目の HTML）、項目ごとの権限の判定、`EvoElementList::entrances()`、`ManagerAPI` の権限の表、`EvoShell.reloadMenu()`、モジュールのタブの作り、ダッシュボード、DB のスキーマ、イベント `OnManagerMainFrameHeaderHTMLBlock`・`OnManagerPreFrameLoader`・`OnManagerFrameLoader`。
