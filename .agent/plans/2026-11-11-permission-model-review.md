# ExecPlan: 管理画面の権限の判定を 1 か所に寄せ、権限の作りを見直す（Issue #1357 の第 2・3 段階）

## Purpose / Big Picture

管理画面で「この操作をしてよいか」の判定が、画面・メニュー・処理ごとに別々の権限の組み合わせで書かれているため、メニューに出るのに押すと断られる、別の画面では出ない、といった食い違いがある。第 2 段階では、文書グループで済ませた形（判定の正を `ManagerAPI` に置き、すべての入口がそれを使う）を、ロールの権限の判定にも広げる。第 3 段階では、そのうえで権限の作り（権限どうしの依存、`save_role` の扱い、ロール ID 1 の特別扱い、管理側と Web 側の利用者・グループ）を見直すかを決め、決めたものを既存のサイトのロールを壊さずに移す。

目指す形は、次の 3 文で説明できる構造（2026-11-12 に本人と決めた）:

- 何をできるかはロールで決まり、その判定は 1 つの表にある。ボタンもその表で出し分けるので、出たボタンは押せば通る。
- どの文書に触れるかは文書グループで決まる（機能がオフなら全部）。
- 管理者はそのどちらにも縛られない。管理者でない人は、自分が持つ以上の権限を人に渡せない。

使う人から見た変化は、第 2 段階では「メニュー・ボタンに出る操作は、押せば通る。通らない操作は出ない」こと、第 3 段階では「ロールの編集画面で付けた権限の意味が、その画面で読み取れる」こと。既定の設定（文書グループの機能 `use_udperms` が無効）で使うサイトの動きは、変えない側を優先する。

## Progress

- [x] (2026-11-11) 計画の下書き（develop/1.4 ＋ #1394 の変更、2ba7e4b05 で調査。#1394 は #1405 で develop/1.4 にマージ済み）
- [x] (2026-11-12) Decision Log の D1〜D8 を決めた（本人が 4 点、内部の 3 点は Claude）
- [x] (2026-11-12) M0: 修正前の記録（Docker。既定のロール・所属なしの利用者を含む）。16,840 行を取り、流し直して差 0。スクリプトの置き場所と観測された食い違いは Artifacts and Notes
- [x] (2026-11-12) M1: 非公開の印を 1 回の更新で計算し直す（決定不要。#1397 の残り）。PR #1407（ブランチ `fix/1357-m1-private-flags`）。計画の確認を待つため develop/1.4 へのマージは保留（2026-11-11 にマージ済み）
- [x] (2026-11-12) M2: 呼び出し元がそろっている権限の判定を ManagerAPI に寄せる（決定不要。動きは変えない）。ブランチ `refactor/1357-m2-permission-helpers`
- [x] (2026-11-12) M3: 文書の操作（移動・公開・削除・複製・編集・新規）の判定を 1 か所にし、入口をそろえる。ブランチ `refactor/1357-m3-document-operations`。表（`OPERATION_PERMISSIONS`）と `can()` を ManagerAPI に置き、M2 の `ELEMENT_PERMISSIONS` を取り込み、入口を表で出し分け、`DocAPI::can*Doc()` を消した。M0 の記録で取り直した結果は、差が 123 行で、すべて「M3 の変わる行」の行だった（既定のロール・ほかのロール・処理の行は差 0）。注記: 移動は、画面 a=51（`move`・`save`・`publish`）と処理 a=52（`move`・`edit`）の条件が、処理どうしでそろっていない（a=52 だけなら `move`・`edit` で通る）。a=51 から a=52 へ続けて通る経路の条件を合わせて表の `document.move` にしたので、4 つ要る。一覧の作成ボタンと QuickManager のカスタムの「new」ボタンを親ごとの `canCreateDocumentUnder()` にした追加の修正は、M0 の記録が一覧を id=0 と範囲の内の F だけで取るため、記録との差は 0 だった。範囲の外の親（104・105・108）を直接取り、範囲を絞った利用者で作成ボタンが出なくなり、範囲の内では出たままのこと、カスタムの「new」ボタンが範囲・文書グループの外の親とルートに置けないときに出なくなることを確かめた（2026-12-28 追記: `can*Doc()` のうち 5 つは、main の取り込みのあと、`manager()->can()` に任せる非推奨の関数として残した。1.5 で消す。`deprecations.md` の「DocAPI の can*Doc()」）
- [x] (2026-11-12) M4: 文書以外の入口の食い違いをそろえる（モジュール・利用者・ロール・エレメント）。ブランチ `refactor/1357-m4-other-entries`。`canExecuteModule()`・`getExecutableModules()` を ManagerAPI に置き、実行（a=112。#1409 の判定と同じ意味）・メニュー・ダッシュボード・モジュール管理の一覧の「実行」を寄せた。表（`OPERATION_PERMISSIONS`）に `module.execute`・`role.edit`・`role.create`・`user.edit`・`user.create`・`user.delete`・`webuser.edit`・`webuser.create`・`webuser.delete`・`template.duplicate`・`tmplvar.duplicate` を足した。入口の変更は「M4 の変わる行」の表のとおり。Docker で変更前（28694ec59）と同じ DB・同じスクリプトで取り直し、差は 57 行で、すべて表の行だった。その後、「モジュールの管理」の入口を元の形（作成・編集できる人だけ）に戻した（Decision Log）ので、メニューの「モジュールの管理」の 8 行が消え、差は 49 行になる（取り直しはせず、コードを戻したことと単体確認で確かめた）。既定のロールの差は、ダッシュボードのエレメントのアイコンが投稿担当者に出るようになった点（表に書いた）。ただし、これはモジュールのグループの結びつき（`site_module_access`）が無い DB の場合で、結びつきがあると、webmaster や editor のメニューのモジュールの一覧も変わる（表の最初の 3 行）
- [x] (2026-11-12) M5: サイトのインポートの取り込み先と初期化を確かめる（#1404）。ブランチ `fix/1404-import-parent-check`。D8 のとおり、取り込み先は (a)（`importParentDeniedMessage()`。存在・文書グループ・範囲。ルートは `canUseRootAsParent()`）、初期化は (a)（`canResetSiteContent()`）。表に `site.import` を足した。確認は単体（権限・設定をスタブにして php:7.4-cli）と `php -l`。tester の結果: M4 の記録との差は a=95 の行だけで、すべて「M5 の変わる行」。直接 POST で、範囲の外・存在しない親・文書グループの届かない親が止まり、文書グループで絞られた利用者の初期化が止まり、管理者・ウェブマスターは変わらない。JS エラー 0。自己レビューの指摘で、メニューの入口を `can('site.import')` にし、親が整数として読めない POST（負の数・文字列・配列）はルートに読み替えず断るようにした（2026-12-28 追記: 取り込みの機能ごと main で撤去したので、M5 は不要になった。次の行）
- [x] (2026-11-29) main の取り込み（1.3.0J の公開後。ブランチ `chore/merge-main-into-develop-1.4`）。main の #1590 で HTML インポート（a=95）を画面ごと廃止していたので、M5 の判定（`importParentDeniedMessage()`・`canResetSiteContent()`・表の `site.import`）は消した（#1417 も対象が無くなった）。main で右クリックメニューを `DocumentMenu::ITEMS` の表に寄せていたので、M3 の入口の判定は表の `operation`（`can()` に渡す名前）に移した。`DocAPI::can*Doc()` は main の新しい関数を残して消した。ログインの「ユーザー名:roleid=N」は main の #1821 で廃止したので、差し替えを保つ修正（`resolveMgrRole()`・`mgrForceRole`）は消した
- [x] (2026-12-07) M6: 権限の依存。ブランチ `refactor/1357-m6-permission-dependencies`（origin/main 2614cb348 から）。依存の表 `PERMISSION_DEPENDENCIES` と `permissionDependencies()`・`normalizeRolePermissions()` を ManagerAPI に置き、ロールの保存（処理でそろえ、外したものを `noticeDialog()` で知らせる）・ロールの編集画面（`data-requires` を読む JS。要る権限が外れると依存する権限を外して押せなくする。自動では付けない）・マイグレーション `20261207_140000_normalize_role_permission_dependencies`（外したロールと権限をシステムログと設定 `role_permission_removals` に残し、設定の確認で `role.edit` を持つ人に知らせる）の 3 か所を同じ表で「足さずに外す」にそろえた。確認: php:7.4-cli で単体確認 (a)〜(g)、検証環境で SQL のロールにマイグレーション（変わる 7 ロールが表のとおり、変わらないロールは同じ、再実行で不変）、新規インストールの既定のロールが不変、Playwright で画面の連動・保存・直接の POST・設定の確認の警告、1.0.0J・1.3.0J のフィクスチャからアップデーターで上げる（フィクスチャのロール 2 から `save_document`・`new_document`・`save_role` が外れる）。自己レビュー（高なし、中 2・低 9 を直した）。未決 D9・D10 と、画面で依存を自動で付けない向き・`new_*` → `edit_*` の辺は、PR（下書き）で本人に確かめる（2026-12-07 に PR #2117 で main にマージ）
- [x] (2026-12-07) M6b: 権限の意味の決め直し（本人の決定の D9 の (1)・(4) と D10 の (c)）。ブランチ `refactor/1357-m6b-permission-meaning`（M6 のブランチの上に積んだ）。移動を `move_document`・`save_document`（依存で `edit_document`）にし（a=51 と表の `document.move`）、モジュール管理（a=106）を `canManageElement('module')` にそろえた（実行の失敗の戻り先も、開けない人はダッシュボードへ）。古い Editor の入れ替わりを直すマイグレーション `20261207_135900`（M6 の正規化より前）と、`empty_trash` → `delete_document` の辺、辺を足した表で正規化する `20261207_150000` を足した。共通の処理は `EvoMigrationHelper::removeUnmetRolePermissions()`。確認: php:7.4-cli で単体確認、1.0.17J〜1.3.1J の既定のロール、検証環境で入れ替わりの Editor（配布の値のまま・変えたもの・M6 の正規化を記録済みのあと）、Playwright で移動・a=106・ロールの編集画面の連動・実行の失敗の戻り先、1.0.0J・1.3.0J のフィクスチャからアップデーター。自己レビュー（高なし、中 1・低 5 を直した）（2026-12-07 に PR #2120 で main にマージ）
- [x] (2026-12-28) M7a: 権限を渡せる範囲（ロールの保存・削除、利用者の保存・削除、自分の所属と「許可するリソース」、`use_udperms` の切り替え）。PR #2478（ブランチ `feat/1357-m7a-grant-scope`）。ManagerAPI に `limitRolePermissions()`・`canGrantRole()`・`canEditRole()`・`canManageUser()` を足した。スモークの節 2-10（27 件）は、本体を変える前が 10 PASS・17 FAIL（断る側の検査が FAIL、「今と同じ」が PASS）、後が 27 PASS
- [x] (2026-12-28) M7b: 文書グループの絞り込みを受けない人を `isAdmin()` だけにし、変わるロールを知らせる（PR #2481（ブランチ `feat/1357-m7b-document-group-admin`））。マイグレーションは `20261228_102258_notify_roles_limited_by_document_groups`。スモークの節 2-10 に文書グループの 6 件を足し（計 33 件）、本体を変える前が 28 PASS・5 FAIL（変わる検査が FAIL、「機能が無効なら管理画面はだれでも扱える」が PASS）、後が 33 PASS。マイグレーションと設定の確認は 1.3.0J のフィクスチャを上げた環境で確かめた
- [x] (2026-12-28) M8: ロール ID 1 の特別扱いを 1 つのメソッドに集め、保存を管理者だけにする。PR #2486（ブランチ `refactor/1357-m8-protected-role`）。スモークの節 2-10 は、本体を変える前が 41 PASS・5 FAIL（変わる検査だけ）、後が 46 PASS
- [x] (2026-12-28) M9・M10: 管理側と Web 側の説明、下限の環境（PHP 7.4・MySQL 5.7）での確認、文書の仕上げ（PR #2490。ブランチ `docs/1357-m10-permissions`）。`permissions.md` に「管理側と Web 側の利用者・グループ」を足し、今の決まりに合わない記述を直した。`deprecations.md` に「権限の作りの変更で、アップデートの前に見直すこと」を足した。PHP 7.4.33・MySQL 5.7.44 の新規インストールで `smoke.js` が 241/241 PASS（節 2-9・2-10 を含む）。MySQL の文ごとの集計（`performance_schema`）で、文書グループの表・非公開の印を読み書きする文（1,824 回）の警告・エラーは 0。PHP の警告はアプリのログに無く、システムログの警告・エラーはスモークが意図して起こすものだけ。同じ環境で、権限の依存と文書グループの知らせのマイグレーション（記録を消して `php evo.php migrate`）と、ダッシュボードの設定の確認の 2 つの警告も確かめた。残った 3 件は Issue の案にした

## Surprises & Discoveries

計画時（2026-11-11、2ba7e4b05 で調査）に分かったこと。行番号はこの時点のもの。

- `hasPermission()` の呼び出しは本体（`manager/`・`install/`・同梱の `assets/`）に 332 行ある。管理画面の入口（`manager/index.php` の `switch`）には、action ごとの権限の表が無く、各画面・処理の先頭が自分で確かめる。
- 文書の移動は、通る経路の条件が入口ごとに 5 通りある。画面 a=51（`manager/actions/document/move_document.dynamic.php:5`）は `move_document`・`save_document`・`publish_document`、処理 a=52（`manager/processors/document/move_document.processor.php:5,9`）は `move_document`・`edit_document` を求め、移動は a=51 → a=52 と続けて通るので、実際に移せるのは 4 つすべてを持つ利用者だけ。入口は、ツリーの右クリック（`manager/frames/tree.php:755-760`）と一覧のボタン（`resources_list.static.php:288`）と文書の情報（`document_data.static.php:156`）が `move`・`save`、一覧の右クリック（`resources_list.static.php:702`）が `move`・`save`・`publish`、一覧の一括の移動（同 21 行）は `move` だけ、編集画面のボタン（`mutate_content/action_buttons.php:32-33`）は `save`・`move`。`DocAPI::canMoveDoc()`（`ex_docapi.php:648`）は `save` だけで、どこからも呼ばれない。
- 公開・非公開の処理（a=61・62・121。`publish_content.processor.php:5`・`unpublish_content.processor.php:5`・`batch_content.processor.php:17`）は `save_document`・`publish_document` を求めるが、ツリーの右クリック（`tree.php:793,806`）・一覧の右クリック（`resources_list.static.php:712,715`）・ツリーの JS の `permpub`（`tree.php:75`）は `publish_document` だけで出す。
- 削除・元に戻す（a=6・63・121 の delete）は `delete_document` だけで通るが、一覧のボタン（`resources_list.static.php:294`）・文書の情報（`document_data.static.php:170`）・編集画面（`DocAPI::canDeleteDoc()`）は `save_document` も求めて出す（出ないのに処理は通る向き）。
- 複製（a=94。`duplicate_content.processor.php:5`）は `new_document`・`save_document`。一覧の右クリック（`resources_list.static.php:705`）だけ `new_document` で出す。
- 編集画面（a=27）の入口の判定（`ManagerAPI::documentEditorDenial()`）は `view_document`（ロールの編集画面でオンに固定）を見て、`edit_document` を見ない。`edit_document` で決まるのは、ツリー・一覧の右クリック・検索のリンク先（`search.static.php:166`）・下書きを作るボタン・移動の処理など、入口の表示が主。一覧のボタン「編集」（`resources_list.static.php:285`）と文書の情報の「編集」（`document_data.static.php:149`）は `save_document` で出す。
- 新規作成の画面（a=4・72。`mutate_content/functions.php:501`）は `new_document`、保存（a=5。`save_resource.processor.php:6,484`）は `save_document` と `new_document`。ダッシュボードの古いアイコン（`welcome.static.php:53` の `NewDocIcon`）は `new_document` または `save_document` で出す（#1394 でそろえたのは `manager/media/style/common/welcome.php` と `manager/frames/menu.php` の側）。
- モジュールの実行（a=112。`execute_module.processor.php:23`）は `isAdmin()` でなければモジュールのグループ（`site_module_access`）で絞るが、メニュー（`manager/frames/menu.php:294`）は「ロール ID が 1 でなければ」絞る。ウェブマスター（ロール 2、`isAdmin()` が真）は、メニューには所属のグループのモジュールしか出ないが、ほかのモジュールも実行できる。ダッシュボード（`welcome.static.php:148`）は `isAdmin()`。
- モジュールのグループの絞り込みは、`use_udperms` が無効でも実行の処理で効く（`execute_module.processor.php` は設定を見ない）。一方、モジュールの編集画面でグループを付け外しする欄は `use_udperms` が有効なときだけ出る（`mutate_module.dynamic.php:402`、保存も `save_module.processor.php:158`）。有効だった時期に付けた結びつきは、無効にすると見えないまま効き続ける。
- Web ユーザーの一覧の右クリック（`web_user_management.static.php:25,31`）は、項目の有効・無効を管理ユーザーの権限（`edit_user`・`delete_user`）で決める。開いた先は `edit_web_user`・`delete_web_user` を見る。
- ロールの管理: メニュー（`menu.php:319`）は `new_role`・`edit_role`・`delete_role` のどれかで出すが、一覧（a=86。`role_management.static.php:6`）は `edit_role` を求める。ユーザーの管理: ダッシュボードの `UserManagerIcon`（`welcome.static.php:108`）は `new_user` または `edit_user`、一覧（a=75）は `edit_user`。Web ユーザーも同じ形（`welcome.static.php:112`）。
- エレメントの管理（a=76）を出す条件が、メニュー（`menu.php:272-275`。テンプレート・スニペット・チャンク・プラグインの `new_*`・`edit_*` のどれか）とダッシュボードの 2 か所（`welcome.static.php:81`・`manager/media/style/common/welcome.php:12`。チャンクを含まない）で違う。
- TV の複製（`duplicate_tmplvars.processor.php:5`）は `edit_template`、テンプレートの複製（`duplicate_template.processor.php:5`）は `new_template`。
- 「`access_permissions` と `web_access_permissions` の両方」（`isAdmin()` と同じ式）を、`isAdmin()` を呼ばずに書いた場所が 2 つある（`mutate_content/functions.php:296`、`assets/modules/docmanager/classes/dm_backend.class.php:350`）。文書グループの「衝突」の知らせ（`access_permissions_docs_collision`）を出す条件は、`mutate_content.dynamic.php:107-113` と `mutate_draft.dynamic.php:110-114` に同じ式で 2 回ある。
- ルートでの新規作成の入口のうち、ツリー（`tree.php:371`）と一覧（`resources_list.static.php:318` の id が 0 のとき）は、`canCreateDocumentUnder(0)` と同じ式（`new_document`・`canPlaceAtRoot()`・`isInAllowedParents(0)`）を書き写していた（#1394 で `canCreateDocumentUnder(0)` に寄せた）。
- 文書の保存（`save_resource.processor.php:452,478,487`）と移動（`move_document.processor.php:47`。#1394 で消えた）は、`checkPermissions()` の前に `use_udperms == 1` を確かめるが、`checkPermissions()` 自身が先頭で `use_udperms` を見る（`document.parser.subparser.trait.php:1133`）。0・1 以外の値（設定の画面では選べない）のときだけ結果が違う。
- 非公開の印（`ManagerAPI::setMgrDocsAsPrivate()`・`setWebDocsAsPrivate()`。`ex_managerapi.php:795-879`）は、「対象の印をすべて 0 にする UPDATE」と「付ける文書を SELECT して 1 にする UPDATE」の 2 回に分けて書く。全件の計算（グループ管理の処理・文書グループの削除・マイグレーション・インストーラの後片付け）では、その間、Web 側で非公開の文書が公開側に `privateweb=0` として出る（管理側も同じく、絞られる利用者のツリーに出る）。DBAPI にトランザクションの API は無い。`setMgrDocsAsPrivate()` は SELECT に `DISTINCT` が無く、`$docid` の扱いが UPDATE（`$docid ?`）と SELECT（`$docid > 0`）で違い、id を `'%s'` で埋め込む。戻り値（印を付けた id のカンマ区切り）を使う呼び出し元は無い（`secureMgrDocument()`・`secureWebDocument()` は返すだけで、呼ぶ側は捨てる）。
- 利用者の保存（`save_user.functions.php:276-291` の `verifyPermission()`）がロールについて確かめるのは、ロール 1 を付けるかどうかだけで、付けるロールが保存する人の権限の範囲に収まるかは見ない。所属のユーザーグループ（`save_user.functions.php:514,651`）と「許可するリソース」も同じ。編集画面の選択肢（`mutate_user/tpl/form/tab_general.php:177-183`）は自分を編集するときに絞るが、保存の処理とはそろっていない（コードを読んだ範囲。M0 で確かめる）。グローバル設定（`settings`）は `use_udperms` そのものを切れる。つまり、`bypassesDocumentGroups()` が `save_role` を特別に扱う理由（アクセスの規則を自分で変えられる権限）は、`save_user` と `settings` にも当てはまる。
- サイトのインポート（`import_site.static.php:150-154`）は、「初期化」（`reset`）にチェックがあると、取り込み先や許可するリソースの範囲に関係なく `site_content` を全件消す。`import_static` の権限だけで通る。
  - M5 の自己レビューの残り（2026-11-12）: #1417 として別の Issue にした。インポートのリンクの変換（`convert_link`）が範囲の外の本文も書き換える点と、初期化で `site_content` 以外の結びつきの行（文書グループなど）が残る点。初期化を断るときの文言は `access_permission_parent_denied` のままで、理由（初期化を許されない）と合わない。直さない（文言の見直しは別の機会）。
  - M5 で直した（2026-11-12）。M0 の観測: 範囲を絞った利用者が範囲外の親に取り込めた。初期化は、範囲を絞った人には #1394 の判定（ルートを親にできるか）で既に止まっていたので、範囲を絞らず文書グループだけで絞られる人（`use_udperms` が有効で所属が限られ、ルートに置ける人）が残っていた。`canResetSiteContent()` はこの人も止める。親の判定は、`parentChangeDeniedMessage([], $parent)` が新規作成（空配列）にそのまま使えたので、取り込み先の名前で包んだ `importParentDeniedMessage()` にした（共通の中身の切り出しは不要）。画面の親の選択は D8 (a) のとおり変えず、処理で断る。

M3 の実装でコードを読んで分かったこと（2026-11-12）:

- 計画の記述とコードが一致した範囲: 移動（a=51 は `move`・`save`・`publish`、a=52 は `move`・`edit`）、公開・非公開（a=61・62・121 は `save`・`publish`）、削除・元に戻す（a=6・63・121 の delete は `delete` だけ）、複製（a=94 は `new`・`save`）、保存（a=5 は `save`、新規のときだけ `new` も）。表の組み合わせはこのとおり。
- ツリーの右クリックの「移動」は、入口の HTML では `move`・`save` で出るが、ツリーの JS（`showPopup()`）が `permpub`（`publish_document` の有無）が 0 のとき `item51` を隠していた。`publish_document` の無いロール（`R_mv`）では、画面上は M0 より前から移動が出ていない。HTML の出力で記録する M0 の記録では「出る」で残っているので、変わる行では「出る→出ない（画面上は元から出ない）」と書く。表で `move` に `publish` を含めたので、この隠す記述は要らなくなり外した。
- 同じ JS の `permpub` が 0 のときの分岐は、`item27`（編集）を「下書きがあれば隠す」処理も持つ（`permpub` が公開・非公開の項目の出し分けと、この下書きの分岐の 2 つの役に使われていた）。`permpub` を `can('document.publish')`（`publish` と `save`）に変えると、`publish_document` を持つが `save_document` を持たないロールが、この分岐に入って「編集」が消える（M3 の検証で見つかった）。そこで、下書きの分岐には元の意味（`publish_document` の有無そのもの）を別の JS 変数 `hasPublishPermission` で渡し、`permpub` は公開・非公開の項目だけに使う。これで下書きの分岐の動きは変わらない。分岐そのものは、下書きの出し分けの別の癖（`publish_document` の有無で編集の出し方が変わる）なので M3 では変えていない。
- 編集画面（a=27）の「移動」「複製」「削除」のボタンは、外側が `canSaveDoc()`（`save_document`）の条件だった。削除は処理が `save_document` を求めないので、外側を外し、操作ごとの条件だけで出すようにした（`R_del` に、編集画面の「削除」が出る。計画の Validation の表は一覧のボタンと文書の情報だけを挙げていた）。
- 新規作成の画面（a=4・72）の保存ボタンも `new_document` だけで出していた（保存 a=5 は `save_document` も求める）。入口の「新規」に含め、`can('document.create')` にそろえた。画面そのもの（`mutate_content/functions.php:497` の確かめ）は処理側なので変えていない。`new_document` だけのロールは、画面を開けるが、保存のボタンは出ない。
- ダッシュボードの古いアイコン（`welcome.static.php` の `NewDocIcon`）は、同梱のテンプレート（welcome.tpl は 4 つのテーマとも `[+iconNewDoc+]` だけを使う）のどれも読まない。入口としてはそろえた（`canCreateDocumentUnder(0)`）が、使われていない。
- 一括の公開（`$canBatchPublish`）と、一覧のボタン「複製」（`DocAPI::canCopyDoc()` が `new`・`save`）、ツリーの「複製」は、元から処理の条件と同じだった。`DocAPI::can*Doc()` は、入口を表に切り替えると同梱のコードのどこからも呼ばれなくなったので、7 つとも消した（`canSaveDraft()` は権限の判定ではなく、定数 1 を返すだけで、これも呼ばれていないが、M3 の対象外として残した）。（2026-12-28 追記: いまは 5 つが非推奨の関数として残っている。Progress の M3）
- 表を引かずに権限名を直接見る場所を、あえて残した: 下書きの画面とボタン（a=131・132・128、`save_draft_content`・`publish_draft_content` など。`save_document` と `publish_document` の組み合わせが下書き固有）、下書きの作成ボタン（`edit_document`）、編集画面の中の公開の切り替え（`fields.php`・`functions.php:327` の `publish_document`）、QuickManager の TV の編集（`assets/plugins/qm/inc/edit_tv.inc.php` の `save_document`）、親の選択（a=135。`save_document`）。入口というより画面の中の項目か、書き込み範囲の外。
- 編集画面（a=27）を開く入口のうち、次の 3 つは `document.edit`（`edit_document`）を見ず、`view_document` で開く: ツリーの文書名のクリック（`tree.php` の `tree.ca == "open"` と、`nodes.php` の `tree_page_click` の既定 27）、文書一覧のタイトルのリンク（`resources_list.static.php` の `$doc['link']`）、QuickManager の編集ボタン（`canOpenDocumentEditor()`）。`edit_document` を持たないロール（`R_noedit` 相当）でも、文書名のクリックで編集画面を開け、保存もできる（処理 a=27・a=5 が見るのは `view_document` と `save_document`）。処理が通る入口しか出ない点は保たれているので、M3 では変えない。`edit_document` を編集の基点にするかは、第 3 段階（権限の依存）で決める。`permissions.md` の判定の置き場所と分かっている課題にも書いた。
- QuickManager の本文中の新規作成ボタン（`on_web_page_prerender.php` の `newbclass` のコメントの置き換え）は、親の id が置き換えのパターンの中にあり、権限を確かめずに出す。M3 では変えず、`permissions.md` の分かっている課題に書いた。カスタムの「new」ボタンは、親の id が分かるので `canCreateDocumentUnder()` で出し分けた。文書一覧の作成ボタンも、`new_document` だけを見る分岐を外し、常に `canCreateDocumentUnder($id)` にした（範囲の外の親では出なくなる）。
- ツリーの区切り線（`itemSeperator1`・`itemSeperator2`・`itemSeperator3`）は、操作の項目について同じ式にした（`itemDocList`・`itemDelDocComplete` の項目は含まない）。以前は `edit`・`new`・`save` のどれかなど、項目と食い違い、操作の項目が 1 つも出ないのに線だけ出る場合があった。

M4 の実装でコードを読んで分かったこと（2026-11-12）:

- メインメニュー（`menu.php`）は、モジュールの項目（`module_management` と各モジュール）をまとめた `$modulemenu` を、`exec_module` があるときだけ作る。`exec_module` を持たず `new_module`・`edit_module` だけを持つロール（M0 の `R_modnew`）は、`module_management` の項目が真でも、モジュールの群そのものがメニューに出ない（M0 から出ていない。確かめた）。a=106 の画面の先頭の確かめは `new_module`・`edit_module`・`exec_module` のどれかなので、`exec_module` だけのロールは URL を直接開ける。M4 では、本人の決定（Decision Log）で、この入口は変えない（M3 までと同じ `canManageElement('module')` のまま）。分かっている課題に書いた。
- ダッシュボードのモジュールの一覧（`[+Modules+]`）とモジュール管理のアイコン（`ModulesIcon`）、ユーザーの旧アイコン（`SecurityIcon`・`WebUserIcon`）、`ResourcesIcon`・`NewDocIcon` は、同梱の 4 つの `welcome.tpl` が読まない（`<!--+Modules+-->` はコメント）。読むのは `iconElements`・`UserManagerIcon`・`WebUserManagerIcon` など。ダッシュボードの判定は、メニューと同じにそろえた。画面で確かめるときは、`manager_welcome_tpl` に `@CODE:` で `[+Modules+]` などを置いて確かめた。
- モジュールの実行のグループの判定は、`use_udperms` が無効のときは絞らない（#1409）。メニュー・ダッシュボードの以前の判定（`mg.member IS NULL OR mg.member = <利用者>`）は、`use_udperms` を見ず、所属者のいないグループで制限したモジュール（X3）を「グループ無し」と同じに出した。M4 では、管理者（`isAdmin()`）は全部、それ以外は `use_udperms` が有効なときだけグループで絞り、所属者のいないグループだけで制限したモジュールは出さない（実行も断る）。
- Web ユーザーの一覧とロールの一覧の「新規」ボタン（a=87・a=38）は、処理が `new_web_user`・`new_role` を求めるのに、常に出していた。管理ユーザーの一覧は、`new_user` で出していた。表の `webuser.create`・`role.create`・`user.create` にそろえた。
- TV の編集画面（a=301）の「複製」ボタンは `new_template` で出していたが、複製の処理（a=304）は `edit_template`。テンプレートの編集画面（a=16）の「複製」ボタン（`new_template`）は、処理（a=96）と同じだった。
- M0 の記録のメニュー（`a=1&f=menu`）の応答は、メニューの項目とダッシュボードの両方を含む（ダッシュボードの入口と区別するには、メニューの項目だけを見る）。メニューは `<a onclick="this.blur();" href="…">` の項目、ダッシュボードは `class="dashboard-link"` のアイコンで取る。
- 入口は、押した先の画面・処理が求める権限にそろえたので、`isAdmin()` や `bypassesDocumentGroups()` の意味は変えていない。`isAdmin()` の書き写し（`mgrRole != 1`）が 1 つ消えた（メニューのモジュール一覧）。ロール ID 1 の特別扱いは、`permissions.md` の一覧から、モジュール一覧の項目を外した。

M6 の計画でコードを読んで分かったこと（2026-12-07、origin/main 2614cb348。行番号はこの時点のもの）:

- 古いサイトの Editor（id 2。`install/sql/default_settings.sql` で入れたサイト）は、`delete_document` が 0、`empty_trash` が 1 のことがある。1.0.15J の行は正しく（`delete_document` 1・`empty_trash` 0）、`move_document` の列が入った 1.0.20J から 1.2.6J まで、新規インストールの値が入れ替わっていた（1.3.0J で直した）。d234b721b（`fix(install): 投稿担当者の既定の権限のずれを直す`）は新規インストールの値だけを直し、既存の Editor を直すマイグレーションは無い（ロール 3 には `20261031_093958_fix_shifted_role3_permissions` がある）。依存の表に「`empty_trash` は `delete_document` を要る」を入れると、この既定のロールから `empty_trash` が外れるので、M6 の表には入れない（Decision Log の未決 D10）。
- 古いサイトの投稿担当者（id 3。`default_settings_custom.sql` で入れたサイト）で、ずれた 18 の値のどれかを利用者が変えた行は、`20261031_093958_fix_shifted_role3_permissions` が触らないので、ずれたまま残る。この行には M6 の表で `delete_user`・`delete_snippet`・`new_chunk`・`delete_chunk`・`save_module` が外れる（`edit_*` が 0 で、ずれで 1 になった値。1.2.6J の行で確かめた）。外れるのは、ずれで付いた権限だけ。
- アップグレードのフィクスチャ（`.github/validation/upgrade-fixture-data.sql`）のロール 2（Editor）は、`new_document`・`save_document`・`save_role` が 1 で、`edit_document`・`edit_role` を入れていない（列の既定の 0 になる）。M6 の表で `new_document`・`save_document`・`save_role` が外れる。ロール 1 は、どのタグでも外れない（足した列は baseline がロール 1 だけ 1 にし、入れた列は組で 1）。フィクスチャの説明（`references/upgrade-fixtures.md` の「ロール 2（`save_role=1` で一部の権限が 0）」）は、流し込む前の値として正しいまま。上げたあとのロール 2 の `save_role` は 0 になる。
- `file_upload` を見るのはピッカー（`PickerScope::allows()`。`manager/media/browser/evo/lib/PickerScope.php:139`）と、TinyMCE7 の `FileBrowserResolver.php:74`・`datauri_store.class.inc.php:151` だけ。ファイル管理（a=31）は `ManageScope::authorize()` が `file_manager` だけを見て、`ManageScope::allows()` は常に true を返す（`ManageScope.php:94`）。`file_upload` は `file_manager` と別の場所の権限なので、依存させない。`20261121_180000_add_file_upload_permission` が全ロールに 1 を入れたこととも合う。
- 移動の処理 a=52（`move_document.processor.php:5,9`）は `move_document`・`edit_document` だけを見るので、`save_document` の無いロールでも直接の POST なら移動できる。入口は a=51（`save_document` も要る）だけ。表の `move_document` → `save_document` で外れるのは、この直接の POST だけ。
- `publish_document` を見る処理は、どれも `save_document` も求める（`publish_content.processor.php:5`・`unpublish_content.processor.php:5`・`batch_content.processor.php:17`・`publish_draft.dynamic.php:8`・`unpublish_draft_content.processor.php:6`・`publish_draft_content.processor.php:7`・`save_draft_content.processor.php:7`）。`save_document` の無いロールの `publish_document` は、入口の出し分け（`document_menu.class.php:155` の下書きの分岐）のほかに効き目が無い。
- モジュールの削除の処理（`delete_element.processor.php:12`）は `delete_module` だけを見る。モジュール管理（a=106）は `exec_module` だけでも開け、その右クリックの「削除」（`modules.static.php:44`）は `delete_module` で有効になる。`edit_module` の無いロールでもモジュールを削除できる。ほかのエレメントの削除のボタンは編集の画面（`mutate_*.dynamic.php`。`edit_*` が要る）の中にだけある。
- エレメントの `save_*` は、エレメントの保存のほかに、ファイル管理の守る場所も決める（`PathGuard.php:42-53`。`save_plugin`・`save_snippet`・`save_template`・`save_module` が無いと、`assets/plugins`・`assets/snippets`・`assets/templates`・`assets/modules` をファイル管理で書き換えられない）。`edit_*` の無いロールから `save_*` を外すと、`file_manager` を持つそのロールは、そのフォルダーをファイル管理で書き換えられなくなる。セーフモードの切り替え（`helpers.php:267-278` の `manager_safe_mode_can_toggle()`）は `save_plugin`・`edit_plugin`・`delete_plugin` のどれかなので、正規化のあとも変わらない（`save_plugin`・`delete_plugin` を持てば `edit_plugin` も持つ）。
- `save_role` は、ロールの保存のほかに `bypassesDocumentGroups()`（`ex_managerapi.php:2215`）と利用者の編集画面のロールの選択肢（`mutate_user/tpl/form/tab_general.php:27`）と、ダッシュボードの警告の出し分け（`welcome.static.php:148`）が読む。`edit_role` の無いロールから `save_role` を外すと、`use_udperms` が有効なサイトで、そのロールが文書グループに絞られるようになる（公開側で管理画面にログイン中の `privateweb` の判定も同じ。`managerBypassesDocumentGroups()`）。
- ロールの編集画面には tpl が無く、`mutate_role.dynamic.php` 1 つに HTML・JS・`render_form()` がある。チェックの切り替えは `changestate()` が `eval()` で隠し欄を探して値を反転させる形（`onchange="changestate(document.userform.<権限>)"`）。
- ロールの権限の一覧が、`save_role.processor.php` の 1 行の文字列（`explode(',', 'frames,home,…')`）、`mutate_role.dynamic.php` の `render_form()` の呼び出し、`create_tables.sql`、既定の SQL 2 つ、`00000000_baseline.php` に書き写されている。M6 では増やさず、依存の表は依存のある権限だけを持つ（`core-issues.md` に記録した）。
- `assets/docs/migrations.md` の「利用者の設定を上書きしない」は「外した権限など」を書き換えない決まりで、D6 (c)（依存に合わない権限を外す）はこの例外になる。M6 で例外として書き足す（同じ節の TinyMCE の名前の例外と同じ形）。
- M0 の記録のスクリプトと出力（Artifacts and Notes）は、リポジトリにも作業用ディレクトリ（`/tmp`）にも残っていない。M6 の確かめ方は、M0 の記録を使わずに完結する形にした（Concrete Steps の M6）。
- Plan of Work の「M6 の論点（M5 の自己レビュー）: `site.import` と初期化に要る権限」は、main の #1590 で HTML インポート（a=95）を画面ごと廃止したので、対象が無い（2026-11-29 の取り込みの行のとおり）。消した。

M7 の着手の前に、計画を今のコードに合わせて分かったこと（2026-12-28、origin/main a7f23097c。利用者の経路は 998da87d5）:

- 上の各項のパスと行番号は、書いた時点のもの。主な移動: `hasPermission()`・`checkPermissions()`・`managerBypassesDocumentGroups()` は `manager/includes/traits/document.parser.auth-user.trait.php`（SubParser クラスは廃止）、初期データと表の定義の SQL は `manager/includes/setup/`、上のメニューは無くなりヘッダーの「システム」（`manager/includes/controls/manager_system_menu.class.php`）とサイドバー（`manager_sidebar.class.php`・`manager/frames/modules.php`）、モジュール管理の画面は `manager/actions/element/modules.static.php`。エレメント管理（a=76）は廃止され、種類ごとの一覧（a=138〜142）になった
- 画面の入口の表 `ROUTE_OPERATIONS` と `canOpenRoute()` が ManagerAPI に入った（`permissions.md` の「画面の入口」）。M7〜M10 はこの表を変えない
- 既定のロール 2（ウェブマスター）は `access_permissions`・`web_access_permissions` がどちらも 1 なので、`isAdmin()` が真（`manager/includes/setup/default_settings_custom.sql` を列名ごとに読んで確かめた）。D4 の (b) でも変わらない
- 古いサイトの Publisher（id 3。`default_settings.sql`）は `save_user`・`settings` を持ち、`isAdmin()` ではない。D4 を書いたときの「既定のロールは変わらない」は、このロールを数えていなかった。M7a で、ウェブマスターなど自分の権限に収まらないロールを付けられず、そのロールの利用者を変更・削除できず、`use_udperms` を切り替えられなくなる（どれも D4 (b) と 2026-12-28 の決定の意図どおり）。Editor・投稿担当者の権限は Publisher の権限に収まる（列名ごとに比べて確かめた）ので、今までどおり付けられる。`save_role` は無いので、M7b では変わらない
- グローバル設定の保存（`save_settings.processor.php` の `save_settiongs()`）は、送られなかった設定を `default.config.php` の値で補って書く（`postv() + $default_config`）。`use_udperms` の欄を隠すか `disabled` にするだけだと、管理者でない人の保存で既定値の `0` が書かれ、文書グループの機能が切れる。保存の処理でキーを飛ばす必要がある
- 利用者の管理だけを任せるロール（`edit_user`・`save_user` などだけで、文書の権限が無いもの）は、M7a のあと、文書の権限を持つロール（投稿担当者など）の利用者を作る・変える・消すことができなくなる。この結果はそのままにする（Decision Log）。既定のロールには無い形なので、`deprecations.md` で、担当者のロールに、扱う利用者のロールと同じ権限を足すよう案内する
- 利用者の設定の保存（`saveUserSettings()`）は、その利用者の行を消して書き直す。`allowed_parents` を変えさせないときは、処理で飛ばすだけでなく、保存済みの値を書き直す一覧に入れる
- 設定の定義の `disabled` は、そのまま真偽で見る（`EvoSettingsForm` の 3 か所の `!empty($row['disabled'])`）。編集している利用者で変わる `allowed_parents` の欄には、関数を `resolve()`（画面の値を渡して呼ぶ）で受けられるようにする必要がある。利用者の編集画面の値には、利用者の `id` が入っている（`getUser()`）
- ロール ID 1 の特別扱いに、これまでの一覧に無いものがあった: グローバル設定の「ロールの初期値」（`default_role`）の選択肢から ID 1 を除く `EvoSettingsForm::roles()`
- ManagerManager（`mm.inc.php`）と QuickManager（`on_web_page_prerender.php`）が読む `mgrRole` は、利用者が書いたロールの ID との一致で、ID 1 の特別扱いではない。M8 の対象外

M7a の実装で分かったこと（2026-12-28）:

- 渡せるかの確かめは、`user_roles` の値が 1 の列をすべて見るので、画面に出ない `edit_parser`・`save_parser` も数える。配布した既定のロールでこの 2 つを持つのは管理者のロール（1・ウェブマスター）だけで、Publisher・Editor・投稿担当者は持たない
- 利用者の編集画面のロールの選択肢の「その人の今のロール」は、`$user['role']` でなく `user_attributes` から読む。保存の差し戻しのあとの `$user` には、送ったロールが入るため
- 新規の利用者でロールを選んでいない（0）送信は、`verifyPermission()` を通して、今までどおり「ロールを選んでください」で差し戻す
- 一覧の「削除」は、管理者でも自分の行では押せない（`can_delete` に「自分でない」を含むため。これまでは押せて、処理が断っていた）
- 設定の定義の `'disabled'` は真偽値でなく関数にした（定義は画面の外でも読むので、読んだときに `manager()` を呼ばない）

M7b の実装で分かったこと（2026-12-28）:

- 本体の `save_role` を見る所で、文書グループの絞り込みに関わるのは `bypassesDocumentGroups()` だけ。ダッシュボードの警告の出し分け（`welcome.static.php`）と利用者の編集画面のロールの選択肢は、別の役目なので変えていない
- `getDocumentObject()`・`getDocuments()`・`getAllChildren()`・ページキャッシュの読み込みの確認は、`managerBypassesDocumentGroups()` を通るので、呼ぶ側は変えずに追随した。管理者が開いてページキャッシュができた非公開の文書も、管理者でない人には出ない
- アップグレードのフィクスチャ（1.3.0J）のロール 1 は `web_access_permissions` が 0（データが入れていない）。記録を入れた 1.3.0J は baseline を流さないので、そのまま上げるとロール 1 も知らせの一覧に入る。確認では 1 にしてから上げた
- 知らせは `use_udperms` が 1 のサイトだけに出す。公開側の扱いは `use_udperms` が無効でも変わるが、無効のサイトで `privateweb=1` の文書があるのは、有効だった時期の印が残るか `DocAPI::create()` で付けた場合だけ。`deprecations.md` に書いた

- M8: 守るロールの権限がすべて 1 の行では、管理者でない人の保存は M7a の判定（持たない権限を含むロール）で先に断られ、守るロールの条件の有無が結果に出ない。スモークは、守るロールの行を一時的に投稿担当者と同じ値にして確かめ、写しから戻す
- M8: `delete_user.processor.php` の ID の比較を消すと、管理者でない人がロール 1 の利用者の削除を送ったときの応答が、英語の 1 行から、ほかの渡せないロールと同じ `user_not_manageable` のダイアログ（一覧へ戻る）にそろう。断ることと行が変わらないことは同じ

M9・M10 でコードを読み、下限の環境で確かめて分かったこと（2026-12-28）:

- 「#1357 の続き」の残り 3 件は、今のコードでも残る。画面で確かめた: `edit_module` だけのロールは、サイドバーのモジュールの区画が出ないが、コマンドパレットにはモジュール管理が出て、a=106 も開ける（前の記述の「URL を直接開けば開ける」より入口が多い）。`new_document` の無いロールでも、QuickManager の `newbuttons` を有効にすると `newbclass` のコメントが新規作成ボタンになる（既定は無効）
- ダッシュボードはカードになっていて、同梱の `welcome.tpl` は、旧いアイコンのプレースホルダとモジュールの一覧を 1 つも読まない。`permissions.md` の「ダッシュボードのアイコン」「メニュー」の説明を、今の入口（ヘッダーの「システム」・サイドバー・コマンドパレット・ダッシュボードのショートカット）に直した
- 権限の依存で `save_role` が外れるロール（`edit_role` の無いもの）は、文書グループの知らせ（`role_document_groups`）の対象にならない（依存のマイグレーションが先に流れる）。`deprecations.md` の見直しの表に書いた
- 編集画面（a=27）を開く条件は `view_document` のまま（D9 (3) の (a)）。`permissions.md` の「決め直しで決める」の記述を消した

## Decision Log

- 2026-11-11 / 計画（Claude）/ 決定（実装の選び方。動きは変わらないので本人の判断を待たない。違う案がよければ M1 の前に言ってもらう）: 非公開の印は、1 回の UPDATE で 0 と 1 を同時に書く（`SET privateweb = CASE WHEN id IN (<結びつきから求めた文書の副問い合わせ>) THEN 1 ELSE 0 END`。範囲は、全件なら「今 1 の文書、または付ける文書」、1 件ならその id）。根拠: 1 つの文は InnoDB でも MyISAM（古いサイトに残る。`core-issues.md`）でも、読む側から途中の状態が見えない。副問い合わせは `document_groups` と `webgroup_access`（`membergroup_access`）だけを読み、更新する `site_content` を読まないので、MySQL の「更新する表を副問い合わせで読めない」制限に当たらない。代替案: (イ) 順序を入れ替える（先に 1 を付け、次に付けない文書を 0 に）。間は残るが、公開の文書が一時的に非公開になる向き（安全側）になる。1 つの文で済むなら選ぶ理由が無い。(ロ) トランザクションで囲む。DBAPI に API が無く、MyISAM では効かない。PDO の新 API（#677）の後なら候補。戻り値（印を付けた id）は使う呼び出し元が無いが、外部のコードのために、付けた id を別に SELECT して今と同じ形で返す（要確認: 同梱以外の呼び出しを想定するか本人に確かめる。不要なら戻り値をやめる）。

- 2026-11-12 / M1（Claude）/ 決定（実装の改め）: 1 文の UPDATE は、`id IN (副問い合わせ)` ではなく、結びつきの一覧（`document_groups` ⋈ アクセスの表の `SELECT DISTINCT dg.document`）への LEFT JOIN にした（`SET col = IF(x.document IS NULL, 0, 1)`。全件は `WHERE col = 1 OR x.document IS NOT NULL`、1 件は `WHERE sc.id = <id>` で、派生表の中も `dg.document = <id>` に絞る）。根拠: MySQL 5.7 で `IN (副問い合わせ)` が文書 1 行ごとの副問い合わせ（DEPENDENT SUBQUERY）になり、文書約 5,000 件で一度 4 秒かかって同時の書き込みが止まった（再現は不安定）。JOIN の形は 5.7・8.0・MariaDB 11 のどれでも行ごとの副問い合わせにならず、全件の計算は MariaDB で修正前 59 ms → 19 ms。`db()->update()` は JOIN 付きの UPDATE を想定していないので、`db()->query()` に `replaceFullTableName()` で展開した文を渡す。戻り値は今と同じ形で残した（本人への確認は未了。外部のコードを壊さない側）。

- 2026-11-11 / 計画（Claude）/ 未決 D1: 文書以外の権限の判定を、ManagerAPI でどんな形で持つか。
  - (a) 操作ごとのメソッド（`canMoveDocuments()`・`canManageRoles()` など）。今の `canCreateDocumentUnder()`・`canOpenDocumentEditor()` と同じ形。利点: 呼ぶ側が読みやすく、範囲・文書グループの判定と同じメソッドで混ぜられる。欠点: 操作が 30 前後あり、ManagerAPI（約 1,850 行）がさらに膨らむ。権限の組み合わせが各メソッドの本文に散り、第 3 段階の依存の表と別に持つことになる。
  - (b) 操作 → 必要な権限の表（ManagerAPI の定数）と、それを引く 1 つのメソッド（`can('document.move')` のような形）。範囲・文書グループが要る操作だけ、(a) の形のメソッドを足し、その中で表を引く。利点: 権限の組み合わせの正が 1 つの表になり、第 3 段階で依存（D3）や「強い権限」（D4）の情報を同じ表に足せる。ロールの編集画面が表を読んで「この権限で使える操作」を出すこともできる。欠点: 操作の名前（文字列）を呼ぶ側が持つので、綴りの誤りが実行時まで分からない（未知の名前は例外にして防ぐ）。
  - (c) 権限の判定だけの新しいクラス（例: `manager/includes/permission_policy.class.php`）に (b) の表を置き、ManagerAPI は委ねるだけにする。利点: ManagerAPI が膨らまない。欠点: Issue と `permissions.md` の「判定の正は ManagerAPI」から外れ、判定の置き場所が 2 つになる（文書グループの判定は ManagerAPI に残る）。
  - 影響: どれでも、決めるのは置き場所と呼び方で、`use_udperms` が無効のサイトの動きには関わらない。推奨: (b)。理由は、第 2 段階の目的が「組み合わせの正を 1 つにする」ことで、第 3 段階の依存の表も同じ表に育てられるため。M2 は (a) の形（意味の名前のメソッド）で進め、(b) を選んだら M3 でその中身を表を引く形に変える（M2 のメソッド名はそのまま使える）。

- 2026-11-11 / 計画（Claude）/ 未決 D2: 入口（メニュー・ボタン・右クリック・ダッシュボード）と処理で権限の組み合わせが違うとき、どちらにそろえるか（Surprises の食い違い。M3・M4 の中身）。
  - (a) 処理の今の条件（通る経路が複数あるときは、すべての処理の条件を合わせたもの）を正にして、入口を合わせる。処理は変えない。利点: 誰が何をできるかは変わらない。変わるのは、押しても断られる項目が出なくなる・通るのに出ていなかった項目が出ることだけ。欠点: 処理の今の条件に意味の通らないもの（移動に `publish_document`・`edit_document` が要る、削除に `save_document` が要らない）がそのまま正になる。編集画面だけは処理の条件が `view_document`（外せない）なので、入口は今の `edit_document` を正とする例外にする。
  - (b) 操作ごとに意味の通る組み合わせを決め直し、処理も入口も合わせる（案: 移動＝`move`・`save`、公開・非公開＝`publish`・`save`、削除・元に戻す＝`delete`・`save`、複製＝`new`・`save`、編集画面を開く＝`edit_document`、新規＝`new`・`save`）。利点: 1 回で意味がそろう。欠点: カスタムのロールで、できることが増える利用者（移動に `publish`・`edit` が要らなくなる）と減る利用者（削除・元に戻すに `save` が要る、編集画面に `edit_document` が要る）が出る。
  - (c) 第 2 段階は (a) にとどめ、意味の決め直しは第 3 段階の依存の表（D3）で行う。
  - 影響: ロールの権限は `use_udperms` と別の仕組みなので、どれを選んでも文書グループの機能の有効・無効で差は無い。既定のロール（1 管理者・2 ウェブマスター・3 投稿担当者、古いサイトの Editor・Publisher）は、文書の権限を全部持つか（1・2）、文書の操作の権限をすべて持つ（3・Editor・Publisher）ので、(a)〜(c) のどれでも見え方は変わらない。変わるのはカスタムのロールだけ。推奨: (c)。理由は、第 2 段階を「できることを変えない」範囲に保ち、できることが変わる判断を、依存と移し方（D3・D6）と一度に決めるため。
  - 補足（M4 の 1 件）: モジュールのグループの絞り込みは、`use_udperms` が無効でも実行の処理で効く。(a) なら実行の処理を正として、無効のときも絞る今の動きを保ち、編集画面の欄は「無効でも、既に結びつきがあるモジュールには出す」にそろえる案を推奨する（無効のサイトで実行できるモジュールを増やさない）。

- 2026-11-11 / 計画（Claude）/ 未決 D3: 権限の階層・依存を持つか。
  - (a) 依存の表を持ち、ロールの保存で正規化する（例: `save_document` を付けると `edit_document` も付く、`edit_document` を外すと `save_document` も外れる）。DB の値は常に表に合う。ロールの編集画面は依存を見せる（JS で連動）。利点: 画面に見える値と実際の判定が一致する。欠点: 既存のロールで依存に合わないものを、アップグレードでどう扱うか決める必要がある（D6）。
  - (b) 依存の表を持ち、判定のときに解釈する（`save_document` を持てば `edit_document` を持つとみなす）。DB の値は今のまま。利点: マイグレーションが要らない。欠点: ロールの編集画面のチェックと、実際にできることが食い違う（外したはずの権限が効く）。アップグレードしただけで、カスタムのロールのできることが黙って増える。
  - (c) 平らなまま（依存を持たない）。ロールの編集画面で、依存に合わない組み合わせを保存するときに知らせるだけ。利点: 動きは変わらない。欠点: 「意味の通らない組み合わせ」が残り続け、D2 の (b) の組み合わせを表で表せない。
  - 影響: `use_udperms` と無関係。既定のロールは依存に合う（すべて、または文書の操作をすべて持つ）ので、(a)・(b) でも値は変わらない見込み（M0 で確かめる）。推奨: (a)。依存の向きは「書き換える権限（`save_*`・`delete_*`・`publish_document`・`move_document`）は、その対象を開く権限（`edit_*`）を要る」を基本にし、表は D1 の (b) の表に足す。

- 2026-11-11 / 計画（Claude）/ 未決 D4: `save_role` と、同じくアクセスの規則を自分で変えられる権限の扱い。今は `bypassesDocumentGroups()` が「`isAdmin()` または `save_role`」で、`save_role` を持つと文書グループの判定をすべて通る（管理画面の絞り込み・`checkPermissions()`・ルートに置けるか・公開側の `privateweb` の判定）。ただし Surprises のとおり、`save_user`（付けるロール・所属を保存する人の権限の範囲で確かめない）と `settings`（`use_udperms` を切れる）も、アクセスの規則を変えられる点で同じ。
  - (a) 今の定義を保ち、ロールの編集画面で「アクセスの規則を変えられる権限」（`save_role`・`save_user`・`access_permissions`・`web_access_permissions`・`settings`）に、持つと実質すべての権限を得られる旨を出す。利点: 動きは変わらない。欠点: `save_user` と `settings` を持つ利用者が文書グループで絞られる一方、`save_role` だけ特別、という説明しにくい形が残る。
  - (b) 権限を渡す操作を「自分が持つ権限の範囲まで」に制限する（ロールの保存は、自分のロールが持たない権限を付けられない・自分のロールは書き換えられない。利用者の保存は、自分のロールが持たない権限を含むロールを付けられない・自分のロールは変えられない）。自分の制限を外す道が `settings` だけになるので、`bypassesDocumentGroups()` を `isAdmin()` だけに戻せる。利点: 「管理者」の定義が 1 つの権限の組（`isAdmin()`）になり、`save_role` の特別扱いが消える。欠点: `save_role` を持ち `isAdmin()` でないカスタムのロールは、文書グループで絞られるようになり（`use_udperms` が有効なサイトの管理画面と、管理画面にログイン中の公開側の `privateweb`）、ほかのロールに自分より強い権限を付けられなくなる。`settings` の扱いは別に残る（設定の画面で `use_udperms` を `isAdmin()` だけが変えられるようにする、などを (b) に含めるか決める）。
  - (c) ロールに「管理者」の印（列 1 つ）を新設し、`isAdmin()`・`bypassesDocumentGroups()`・ロール ID 1 の特別扱い（D7）をすべてこの印で決める。アクセスの規則を変えられる権限は、この印のロールだけが持てる（保存で正規化）。利用者の保存でのロールの付与は (b) と同じ制限。利点: 「管理者」の意味がロールの編集画面で 1 つのチェックとして見える。欠点: 列の追加とマイグレーションが要り、既存のロールのどれに印を付けるか（D6）を決める必要がある。変更が最も大きい。
  - 影響: `use_udperms` が無効のサイトでは、管理画面の文書の絞り込みはもともと無いので、(b)・(c) で変わるのは、ロール・利用者の保存で付けられるものと、公開側で `privateweb=1` の文書（無効のサイトでは、有効だった時期の印か `DocAPI::create()` で付いたものだけ）の見え方。既定のロールは、1・2 が全部の権限、3 が `save_role`・`save_user`・`settings` を持たないので、(a)〜(c) のどれでも変わらない。推奨: (b)。理由は、`save_role` だけを特別にする理由を、権限を渡す操作の範囲をそろえることで消せるため。`settings` での `use_udperms` の切り替えは、(b) に含め、`isAdmin()` に限る案を推奨する。

- 2026-11-11 / 計画（Claude）/ 未決 D5: 管理側と Web 側の利用者・グループを統合するか。
  - (a) 統合しない（2 系統のまま）。1.4 では、文書と判定の置き場所（Web 側も ManagerAPI・DocumentParser の判定を使う）だけ整える。`allow_mgr2web` は今の意味のまま文書に書く。利点: 外部のスニペット（WebLogin など、`web_users`・`web_groups` を読むもの）を壊さない。欠点: 2 系統の説明と保守が続く。
  - (b) ユーザーグループだけ 1 系統にする（グループごとに「管理側で効く」「Web 側で効く」の印。利用者の表は別のまま）。`privatemgr`・`privateweb` の 2 つの印と、`membergroup_access`・`webgroup_access` の 2 つの表をまとめられる。利点: 文書グループの結びつきの画面が 1 つになる。欠点: 表の作り替えとマイグレーションが大きく、Web 側の表を直接読む外部のコードが動かなくなる。
  - (c) 利用者も 1 つの表にする（「管理画面にログインできるか」の印）。利点: 仕組みが 1 つになる。欠点: ログイン・セッション・WebLogin・パスワードの扱いまで作り直しになり、権限の見直しの範囲を大きく超える。
  - 影響: (a) は `use_udperms` の有効・無効のどちらでも動きは変わらない。(b)・(c) は Web 側のグループを使っていない無効のサイトでも、表の作り替え（マイグレーション）を通る。推奨: (a)。(b) をやるなら、この計画から外して別の Issue と ExecPlan にする。

- 2026-11-11 / 計画（Claude）/ 未決 D6: 既存のロールを、アップグレードでどう移すか（D3・D4 で決めた規則を、既存のサイトに当てる方法）。
  - (a) DB の値は変えず、新しい規則で判定する。規則に合わないロールは、設定の確認（`config_check.inc.php`）とアップグレードのログで知らせる。利点: マイグレーションが要らない。欠点: アップグレードしただけで、カスタムのロールのできることが変わる（D3 の (a) なら保存し直したときに初めて値が変わる）。
  - (b) マイグレーションで、今と同じことができる値に書き換える（依存で要る権限を明示的に付ける、など）。利点: アップグレードの直後に、できることが変わらない。欠点: 「今と同じ」を保つために、今は効いていない権限を付けることになる場合がある（例: D2 の (b) で削除に `save_document` を求めるとき、削除できていたロールに `save_document` を付けると、保存もできるようになる）。D4 の (b) の「文書グループを通る」を保つ方法は無い（`access_permissions` などを付けると、グループ管理まで開ける）。
  - (c) マイグレーションで新しい規則に合う値に直し（依存に合わない組み合わせは、権限を足さずに外す側で直す）、変えたロールと権限の一覧をアップグレードのログと設定の確認に残す。利点: 権限が増える向きの変更を自動で行わない（安全側）。欠点: できなくなる利用者が出る。
  - 影響: 既定のロールはどの案でも値が変わらない見込み（M0 で確かめる）。推奨: (c)。権限を自動で足すと、サイトの運用者が意図しない操作を許すことになるため、足さずに外し、何を外したかを必ず知らせる。外したことでできなくなる操作は、ログの一覧を見て運用者が戻せるようにする。

- 2026-11-11 / 計画（Claude）/ 未決 D7: ロール ID 1 の特別扱い（`permissions.md` の「管理者」の判定の節）。
  - (a) すべて `isAdmin()`（D4 の (c) なら管理者の印）に置き換える。利点: 「管理者」の判定が 1 つになる。欠点: ロール 1 を消せる・管理者でない利用者が見える、など今の守りが変わる（ロール 1 を削除させない、`isAdmin()` でない人にロール 1 のユーザーを変えさせない、は残す必要がある）。
  - (b) ロール 1 を「守るロール」として残し、扱いを 1 つのメソッド（例: `ManagerAPI::isProtectedRole($roleId)`）に集める。守る内容は、削除させない・管理者でない利用者に付け外しさせない・管理者でない利用者の一覧に出さない。モジュールのメニューなど「管理者なら全部」の判定は `isAdmin()` にそろえる。ロール切り替え（`:roleid=N`）は今のまま。利用者の一覧で隠す条件を、今の「ロール ID が 1 でなければ」から「`isAdmin()` でなければ」にする（ウェブマスターに、既に編集・削除できるロール 1 のユーザーが一覧に出るようになる）。利点: 今の守りを保ったまま、判定の書き方が 1 つになる。欠点: ID に頼る形は残る。
  - (c) ロールに「守る」の列を足し、ID に頼らない。利点: 運用者が守るロールを選べる。欠点: 列の追加とマイグレーションが要る。D4 の (c) と同時でないと二度手間。
  - 影響: `use_udperms` と無関係。推奨: (b)。D4 で (c) を選ぶなら (c)。

- 2026-11-11 / 計画（Claude）/ 未決 D8: サイトのインポート（#1404）。
  - 取り込み先の親: (a) Issue の案どおり、ルート以外の親を `parentChangeDeniedMessage([], $parent)` と同じ判定（文書グループ・許可するリソースの範囲・存在）で確かめ、だめなら取り込まずにエラーを出す。画面の親の選択（ツリーから選ぶ操作）は、選べない親でも選べたまま（処理で断る）。(b) (a) に加え、画面の親の選択でも断る（JS でツリーの選択を受けるので、選んだときに確かめる問い合わせが要る）。
  - 「初期化」（`reset`。`site_content` の全件の削除）: (a) 許可するリソースの範囲の設定が空（制限なし）で、文書グループで絞られない（`restrictsByDocumentGroups()` が偽）利用者だけに許す。画面でも、許さない利用者にはチェックを出さない。(b) 今のまま（`import_static` だけ）。
  - 影響: `use_udperms` が無効のときは `checkPermissions()` が常に真なので、変わるのは「許可するリソース」を設定した利用者だけ。既定のロールで `import_static` を持つのは 1・2（と古いサイトの Publisher）で、範囲を設定していなければ変わらない。推奨: 親は (a)、初期化は (a)。どちらも、範囲や文書グループで絞った利用者に `import_static` を与えたサイトで、これまで通った取り込みが断られる（意図どおりの変更）。

- 2026-11-12 / 本人 / 決定（D1〜D8）: 利用者から見て動きが変わる 4 点を本人が決め、動きが変わらない内部の 3 点（D1・D5・D7）は Claude が推奨のとおりに決めた。
  - D1: (b)。操作から必要な権限を引く表を ManagerAPI に置き、それを引く 1 つのメソッドで判定する（内部の論点）
  - D2: (c)。第 2 段階は、処理の今の条件を正にして、入口（ボタン・メニュー・右クリック）を合わせる。誰が何をできるかは変えない。権限の意味の決め直しは第 3 段階で、依存とロールの移し方とあわせて行う（本人）
  - D3: (a)。権限の依存の表を持ち、ロールの保存で値をそろえ、ロールの編集画面でも連動させる（本人）
  - D4: (b)。ロール・利用者を保存する人は、自分が持たない権限を人に渡せず、自分のロールは変えられない。そのうえで、文書グループの絞り込みを全部通るのは `isAdmin()` だけにする。設定の画面での `use_udperms` の切り替えも `isAdmin()` だけにする（本人）
  - D5: (a)。管理側と Web 側の利用者・グループは統合しない（内部の論点。統合するなら別の計画）
  - D6: (c)。アップグレードで、依存に合わないロールは権限を足さずに外す側で直し、外したロールと権限をアップグレードのログと設定の確認に出す（本人）
  - D7: (b)。ロール ID 1 は「守るロール」として残し、扱いを 1 つのメソッドに集める。「管理者なら全部」の判定は `isAdmin()` にそろえる（内部の論点）
  - D8: 取り込み先は (a)、初期化は (a)。取り込み先の親を、移動・保存と同じく許可するリソースと文書グループで確かめる。初期化（全件の削除）は、範囲の制限が無く文書グループでも絞られない利用者だけに許す（本人）
- 2026-11-12 / 本人 / 決定: 作り直さず、今の骨組み（ロール＝何の操作をできるか、文書グループ＝どの文書に触れるか）を残して整える。権限そのもの（約 70 個）を操作単位に整理し直す案は採らない（全サイトのロールの移し替えと、権限名を見るプラグインへの影響が大きいため）。目指す形は Purpose の 3 文。
  - これで M3〜M9 は決定待ちではなくなった。進める順は Plan of Work のとおり（M0 の記録 → M2 → M3・M4 → M5 → 第 3 段階）

- 2026-11-12 / M3（Claude）/ 決定（実装。動きの決め直しは含まない）: D1 の (b) の表は、ManagerAPI の private 定数 `OPERATION_PERMISSIONS`（操作の名前 → `['all' => [...]]`・`['any' => [...]]`）と、公開の `can(string $operation): bool`（知らない名前は `InvalidArgumentException`）にした。名前は `<対象>.<操作>`（`document.move` など）。入口が引く名前は、入口が実際に使う操作の単位だけを置く（編集 `document.edit`、保存 `document.save`、新規 `document.create`、複製 `document.duplicate`、移動 `document.move`、公開・非公開 `document.publish`、削除・元に戻す `document.delete`、エレメントの `element.<種類>.manage`・`.save`）。削除と元に戻すは処理の条件が同じなので 1 つにまとめた（分けると表が 2 か所になる。意味が分かれたら分ける）。M2 のメソッド（`canManageElement()`・`canOpenElementManager()`・`canSaveAnyElement()`）は、名前も戻り値も例外の文言も変えず、`ELEMENT_TYPES`（種類の一覧）と表を引く形にした（`ELEMENT_PERMISSIONS` は消した）。`DocAPI::can*Doc()` は、入口を表に切り替えると呼ぶ所が無くなったので、委ねる形にせず消した。`canCreateDocumentUnder()` は `can('document.create')` を見るので、メニュー・ダッシュボード・ツリー・一覧のルートの入口と QuickManager の追加ボタンは、D2 の (c) のとおり `new_document` と `save_document` の両方で出る。編集画面（a=27）を開く入口は `edit_document`（`document.edit`）のまま。（2026-12-28 追記: `can*Doc()` は消さず、1.4 で非推奨にして 1.5 で消す形に変わった）

- 2026-11-12 / M4（Claude）/ 決定（実装。動きの決め直しは含まない）: 文書以外の入口を、押した先の処理（画面の先頭の確かめを含む）が今求める権限にそろえた（D2 の (c)）。(1) モジュールの実行は `ManagerAPI::canExecuteModule(int $moduleId)` 1 つにした（`exec_module`、`isAdmin()` なら全部、それ以外は `use_udperms` が有効なときだけモジュールのグループで絞る。#1409 と同じ意味）。グループの結びつき（`site_module_access` と `member_groups` の LEFT JOIN）は、リクエスト内で 1 回だけ読んで持つ（メニューが一覧を作るとき、モジュールごとに問い合わせない）。実行できるモジュールの一覧は `getExecutableModules()`（`canExecuteModule()` で絞る）で、メニューとダッシュボードが同じ関数を呼ぶ。モジュール管理の一覧の右クリックの「実行」は、行ごとに有効・無効が違うので、実行できる項目と無効の項目を並べて置き、行の `data-can-execute` で JS が切り替える（`ContextMenu` は項目ごとの出し分けを持たないので、部品は変えない）。(2) 表の名前は `<対象>.<操作>` のまま、ロール・ユーザー・Web ユーザーは一覧の先頭の確かめと入口が同じ権限なので、`.manage` を別に持たず `role.edit`・`user.edit`・`webuser.edit` 1 つで（メニュー・アイコン・右クリックの編集が引く）、`.create`・`.delete` を足した。モジュール管理（a=106）を開く入口は、本人の決定（次の項）で表を足さず、`canManageElement('module')` のままにした。(3) a=76 の画面の先頭の確かめは「処理」なので変えず、エレメントの権限が無くても開ける件は `permissions.md` の分かっている課題に書いた。(4) 同梱のテンプレートが読まないダッシュボードのプレースホルダ（`Modules`・`ModulesIcon` など）も、判定はメニューにそろえた（消すかは別）。

- 2026-11-12 / 本人 / 決定: メニュー・ダッシュボードの「モジュールの管理」は作成・編集できる人だけに出す。a=106 が実行の権限だけで開けることは処理側の課題として残す
  - 入口は `canManageElement('module')`（`new_module` か `edit_module`）のまま、メニューのモジュールの群を作る分岐も `exec_module` のあるときの元の形に戻した。表の `module.open` は、使う入口が無くなったので消した。投稿担当者など、実行の権限だけの既定のロールの見た目は M0 と同じ。a=106 の画面が `exec_module` だけで開けること（と、`R_modnew` のようなロールにモジュールの群が出ないこと）は、`permissions.md` の分かっている課題に書いた

- 2026-12-07 / M6 計画（Claude）/ 決定（D3 (a)・D6 (c) の中身。違う案がよければ M6 の着手の前に言ってもらう）:
  - 依存の表の中身は Plan of Work の「M6 の依存の表」。辺は 3 種類に分けて選んだ。(1) D3 の基本の向き（本人の決定）: 書き換える権限（`save_*`・`delete_*`・`publish_document`・`move_document`）は、その対象を開く権限を要る。(2) 外しても今できることが減らない辺: 処理がすでにその権限を求めているか（`publish_document` → `save_document`、`move_document` → `save_document`、`delete_eventlog` → `view_eventlog`）、入口がすべてその権限の画面の中にある（利用者・Web ユーザー・ロールの `new_*`、`save_password` → `change_password`）。減るのは URL を直接開く・直接 POST するだけ。(3) 基本の向きを `new_*` に広げた辺: `new_document` → `edit_document`、エレメントの `new_*` → `edit_*`。作ったもの・複製したものは編集の画面へ移るので、`edit_*` が無いと開けずにエラー 3 になる。`new_document` は `save_document` が無いと保存できず、`save_document` が `edit_document` を要るので、新たに減ることは無い（新規の画面 a=4・72 が開かなくなるだけ）。エレメントで新たに減るのは、`new_*`・`save_*` があり `edit_*` が無いロールの新規作成と複製、そのロールが `file_manager` も持つときのファイル管理での `assets/templates` などの書き換え（`PathGuard.php:42-51`）、`delete_module` だけのロールの a=106 の右クリックの削除。
  - 依存させない権限と理由は、同じ節の「依存させない権限」。`empty_trash` は未決 D10。`file_upload` は `file_manager` に依存させない（Surprises のとおり別の場所の権限）。`exec_module` はモジュールの編集と別の操作（投稿担当者は `exec_module` だけを持つ）。
  - 表は「権限 → 直接要る権限の一覧」（`all` の意味）だけを持ち、先の先は表を引く側がたどる（`publish_document` → `save_document` → `edit_document`）。辺はどれも `save_document` か `edit_*`・`view_eventlog`・`change_password` に向き、`save_document` の先は `edit_document` だけ、ほかの先は何も要らないので、深さは 2 までで循環しない（単体確認で確かめる）。
  - 表の置き場所は D1 (b) のとおり ManagerAPI の定数（`PERMISSION_DEPENDENCIES`。`OPERATION_PERMISSIONS` の隣）。ロールの保存・ロールの編集画面・マイグレーションの 3 つが同じ表を読む。画面は表を PHP で `data-requires` 属性にして出し、JS は属性を読むだけ（JS に表を書き写さない）。
  - 向きは 3 か所とも「足さずに外す」にそろえる。マイグレーションと保存の処理は、要る権限の無い権限を外す（D6 (c)）。画面は、要る権限のチェックが外れている権限のチェックを外して押せなくし（`disabled`）、要る権限にチェックを入れると押せるようになる（自動では付けない）。代替案は「依存する権限にチェックを入れると、要る権限にも自動でチェックが入る」で、1 回の操作で別の権限が付き、保存の処理（外す向き）と向きが逆になるので採らない。画面は正しい組み合わせしか送らないので、保存の処理で外れるのは直接の POST か JS が動かないときだけ。そのときは黙って外さず、次の画面でダイアログ（`manager()->noticeDialog()`）で外した権限を出す。
  - アップグレードで外したことは、システムログ（補助の `log()`、警告）と、システム設定 `role_permission_removals`（外したロールの id・名前・権限の JSON）に残し、設定の確認（`config_check.inc.php`）が設定を読んで出す。ログだけでは、ダッシュボードで気づけない（設定の確認はログを読まない。ログのファイルを毎回読むのは重い）。設定の確認の警告は、ロールを開ける人（`can('role.edit')`）に出し、既存の「次からこの警告を表示しない」（`_hide_configcheck_role_permission_removals`。`settings` の権限）で消せる。
  - `OPERATION_PERMISSIONS` は M6 では変えない。正規化のあとは、`document.move` の `edit_document` のように、表の `all` の一部が依存から導けるようになるが、ロールの値は DB を直接書く外部のコードでも変わりうるので、操作ごとの組み合わせは明示のまま残す。
  - 処理の条件そのものの決め直し（D2 (c) が第 3 段階に回したもの）は M6 では扱わない。どれも、できることが増えるか減るロールが出るので、本人の判断が要る（未決 D9）。M6 の依存の表と正規化は、D9 の答えに関わらずそのまま使える（D9 で辺が増えたら、M6b で同じメソッドを呼ぶマイグレーションをもう 1 本足す）。

- 2026-12-07 / M6 計画（Claude）/ 未決 D9: 権限の意味（処理の条件）の決め直し。D2 (c) で第 3 段階に回した。M6 のあと、M7 の前に本人に確かめ、決まったものを M6b で行う（どれも「変えない」なら M6b は閉じる）。項目ごとに選ぶ。
  - (1) 移動（今は `move_document`・`save_document`・`publish_document`・`edit_document` の 4 つが要る。画面 a=51 が `publish_document` を求めるため）: (a) 今のまま。(b) a=51 から `publish_document` を外し、移動を `move_document`・`save_document` にする（依存で `edit_document` も付く）。(b) で、`publish_document` を持たないが移動の権限を持つロール（M0 の `R_mv`）が移動できるようになる。推奨: (b)。移動は公開の状態を変えない
  - (2) 削除・元に戻す（今は `delete_document` だけ。依存で `edit_document` も要るようになる）: (a) M6 のまま（`delete_document`・`edit_document`）。(b) `save_document` も求める（依存の辺を `delete_document` → `save_document` にする）。(b) で、保存の権限が無く削除の権限があるロールが削除できなくなる。推奨: (a)。削除の権限を独立に渡したいサイト（保存はさせず整理だけさせる）を残す
  - (3) 編集画面（a=27）を開く条件（今は `view_document`。外せない権限なので、`edit_document` の無いロールも文書名のクリックで開ける）: (a) 今のまま（M6 のあとは、`edit_document` の無いロールは開けるが保存できない＝読むだけ）。(b) `edit_document` を求め、ツリーの文書名のクリック・一覧のタイトルのリンク・QuickManager の編集ボタンも `document.edit` で出し分ける。(b) で、`edit_document` を持たないロールは文書の中身を管理画面で見られなくなる（文書の情報 a=3 は `view_document` のまま）。推奨: (a)。M6 で保存が `edit_document` を要るようになり、「`edit_document` が無いのに保存できる」食い違いは消えるため
  - (4) モジュール管理（a=106）を開く条件（今は `new_module`・`edit_module`・`exec_module` のどれか。入口は作成・編集できる人だけ）: (a) 今のまま（`permissions.md` の分かっている課題）。(b) `canManageElement('module')` にそろえ、実行だけのロールは a=106 を開けなくする（実行はメニューから）。推奨: (b)。ただし、実行だけのロールが a=106 の右クリックで実行していたサイトでは、その道が無くなる
  - 影響: どれもロールの権限だけの話で、`use_udperms` に関係しない。既定のロール（1・2・3、古い Editor・Publisher）は、(1)〜(4) のどれを選んでも見え方が変わらない（文書の権限をすべて持つ。(4) の投稿担当者は a=106 の入口がもともと無い）

- 2026-12-07 / M6 計画（Claude）/ 未決 D10: `empty_trash`（ゴミ箱を空にする）を `delete_document` に依存させるか。今は、ツリーのゴミ箱のアイコン（`tree.php:395`）と処理（`remove_content.processor.php:5`）が `empty_trash` だけを見るので、削除の権限が無くてもゴミ箱を空にできる。古いサイトの Editor は、入れ替わりで `delete_document` 0・`empty_trash` 1 のことがある（Surprises）。
  - (a) 依存させない（M6 の表のまま）。Editor は今のまま（削除はできず、ゴミ箱は空にできる）
  - (b) 依存させる。Editor から `empty_trash` が外れ、削除もゴミ箱を空にすることもできなくなる
  - (c) 先に、古い Editor の入れ替わりを直すマイグレーション（ロール 3 の `20261031_093958_fix_shifted_role3_permissions` と同じく、id 2・名前 `Editor` で、権限の値が配布の値と全部同じ行だけ、`delete_document` を 1・`empty_trash` を 0 にする）を足し、そのあと依存させる。利用者が値を変えた Editor は (b) と同じ
  - 推奨: (c)。完全に消す操作が削除の権限を要るのは、D3 の基本の向きと同じ考え。(c) は `delete_document` を付ける（足す向き）が、配布の誤りを直すもので、利用者の選んだ値には触れない。(b)・(c) が M6 の着手の前に決まれば M6 に入れる（(c) は、入れ替わりの直し → 正規化の順に流れる名前（時刻）で 2 本）。M6 のあとに決まれば M6b で行い、入れ替わりの直しと、辺を足した表での正規化をもう 1 本足す（M6 の正規化のマイグレーションは記録済みのサイトでは流れ直さないため）

- 2026-12-07 / 本人 / 決定（D9・D10 と M6 の確かめ）:
  - M6 の画面の連動は、依存する権限を付けたときに要る権限を自動で付けず、要る権限を先に付けるまで押せなくする（今の実装のまま）。D3 (a) の例（「`save_document` を付けると `edit_document` も付く」）は、この向きに読み替える
  - `new_*` → `edit_*` の辺（文書とエレメント）はこのまま
  - D9: (1) は (b)。移動から `publish_document` を外し、`move_document`・`save_document`（依存で `edit_document`）にする。(4) は (b)。モジュール管理（a=106）を `canManageElement('module')` にそろえ、実行だけのロールは開けなくする。(2)・(3) は (a)（今のまま）
  - D10: (c)。古い Editor の入れ替わりを直すマイグレーションを足し、そのあと `empty_trash` を `delete_document` に依存させる。どちらも M6b で行う

- 2026-12-28 / M7〜M10 の計画（Claude）/ 決定（D4 (b)・D7 (b) の中身。内部の選び方）:
  - 制限を受けるのは `isAdmin()` でない人だけ。D4 の「自分のロールは変えられない」も同じ。根拠: Purpose の 3 文目（「管理者はそのどちらにも縛られない。管理者でない人は…」）と、ウェブマスターは自分を昇格できる、という既定のロールの説明。代替案（全員に当てる）は、ウェブマスターの動きが変わるので採らない
  - 渡せるロールの編集と新規のロールで、自分の持たない権限を付けようとしたら、その権限だけを外して保存し、次の画面のダイアログ（`noticeDialog()`）で知らせる。画面では押せない。根拠: M6 の依存と同じ「足さない・黙って変えない」向き。代替案（保存ごと断る）は、ほかの直しも捨てる。渡せないロールは、次の項のとおり保存ごと断る
  - 順は「持たない権限を外す → 権限の依存をそろえる（`normalizeRolePermissions()`）」
  - 利用者の保存で、渡せないロールを選んだら断る（入力を残して差し戻す）。ロールは 1 つの値で、一部だけ外す形が無いため。相手のロールを変えない保存は、このロールの確かめでは断らない（相手そのものの確かめは、後の項の `canManageUser()`）
  - `bypassesDocumentGroups()` は消さず、中身を `isAdmin()` だけにする。呼ぶ側に「文書グループを通るか」という意味の名前を残せて、公開の API も変わらない
  - 既存のロールの値は、M7 では書き換えない。文書グループに絞られるようになるロール（`save_role` を持ち `isAdmin()` でないもの）は D4 (b) で決まっていて、`access_permissions` などを自動で足すと権限が増えるため（D6 (c) と同じ考え）。`use_udperms` が有効なサイトでだけ、対象のロールをシステムログと設定の確認で知らせる
  - `use_udperms` のほかの設定（`udperms_allowroot`・`tree_show_protected`・`allow_mgr2web`）は、D4 のとおり今のまま `settings` の権限で変えられる
  - `access_permissions` だけを持つ人が、自分のユーザーグループの届く文書グループを変えられるのは、その権限の役目（グループ管理）なので変えない。`permissions.md` に書く
  - 設定の確認の「特権ロールでログインしています」は、ID 1 のまま（M8 のメソッドで見る）。文言が Administrator ロールを名指しし、ロールを変えるよう勧めるもので、`isAdmin()` にすると、最初に作る管理ユーザー（ウェブマスター）に出続ける。D7 の「管理者なら全部」の判定ではない
  - エレメントのゴミ箱（#2327）の `element.trash.open` は、種類ごとの削除の権限（`delete_template` など）で決める設計で、文書のゴミ箱の `empty_trash`（D10）とは別。この計画では決め直さない
  - M9 は文書だけなので M10 と 1 つの PR にする。MySQL 5.5 は動作要件（5.7 以上）の外なので確かめない

- 2026-12-28 / 本人 / 決定（D11 と、利用者・ロールの変更の範囲）:
  - D11（管理者でない人が利用者を保存するとき、ユーザーグループの所属と「許可するリソース」（`allowed_parents`）も制限するか）: (b)。自分の所属と「許可するリソース」は変えられない（管理者に頼む）。ほかの利用者の分は今のまま変えられる。代替案は、(a) ロールだけを制限する、(c) ほかの人にも、自分の所属と範囲の中のものしか付けられない。(c) は、どのグループにも入っていない利用者管理の担当者が、誰もグループに入れられなくなる
  - 管理者でない人の、ほかの利用者の変更・削除は、相手の今のロールが自分に渡せるロール（`canGrantRole()`）のときだけにする。そうでなければ、保存も削除も断る。M7a に入れる
  - ロールそのものの編集も同じにする。管理者でない人は、渡せないロールの保存を丸ごと断られ、渡せるロールは今までどおり編集できる（「持たない権限だけ今の値に戻す」という前の案は、これに置き換えた）
  - 利用者の管理だけを任せるロールで、文書の権限を持つ利用者を作る・変える・消すことができなくなる結果は、そのままでよい。`deprecations.md` で直し方を案内する
- 2026-12-28 / M7a・M8 の計画（Claude）/ 決定（上の決定の中身と、守るロールの保存）:
  - 相手の判定は ManagerAPI の `canManageUser()` 1 つにし、保存・削除の処理、編集画面、一覧が使う。自分は真（ロールと所属は、それぞれの決まりで守る）。ロールの無い利用者（0・存在しないロール）も真（権限を持たないので、渡せる範囲に収まる）
  - 相手を変えられないときも、編集画面（a=12）は開けて、保存・削除のボタンを出さず、理由を 1 行出す。`edit_user` は見る権限で、`save_user` の無い人の今の見え方と同じ。自分のロールの編集画面ともそろう。代替案（画面も断る）は、見る権限の意味を変えるので採らない
  - ロールの保存と削除の判定は、ManagerAPI の `canEditRole()` 1 つにする（自分のロールは偽、ほかは `canGrantRole()`）。削除（a=37）も同じ決まりにする。今ある決まり（ID 1 と、使っている利用者のいるロールは消せない）は残し、そこに足す。根拠: 消すことは編集より強い変更で、管理者でない人は、渡せないロールを同じ内容で作り直せない。ロールの複製は、画面にも処理にも無い（ロールの行を書くのは a=36・37 とマイグレーションだけ）ので、決まりは要らない
  - 渡せないロールの編集画面（a=35）は、開けて、保存・削除のボタンを出さない（自分のロール・変えられない利用者の画面と同じ）。一覧のリンクも残す
  - 自分の所属と「許可するリソース」は、送られても保存せず、ほかの項目は保存する（`use_udperms` と同じ）。画面で押せないので、ふつうの操作では送られない。保存ごと断ると、自分の氏名も直せなくなる
  - 守るロール（ID 1）の保存は管理者だけにする（M8）。専用の条件は足さず、`canGrantRole()` が守るロールを偽にし、`canEditRole()`・`canManageUser()` がそれに従う。権限の値の比べ方によらず、いつも断るため。根拠: ID 1 は、管理者のロールがどのサイトにも残るように守っているもの（消せない・足した権限の列はここにだけ 1 が入る・管理者でない人は付け外しできない）で、中身の保存も同じ人にそろえる。一覧は今も編集のリンクを出さないので、画面の見え方は変わらず、管理者の保存は今と同じ。代替案（管理者にも保存させない）は、今できることが減るので採らない

## Outcomes & Retrospective

- 目指した 3 文の構造になった。操作に要る権限は表（`OPERATION_PERMISSIONS`）、権限どうしの依存は表（`PERMISSION_DEPENDENCIES`）、文書グループの絞り込みを受けないのは `isAdmin()` だけ、管理者でない人は自分の持つ権限の範囲でだけロールと利用者を扱う。
- 既定の設定（`use_udperms=0`）で新規インストールの既定のロールを使うサイトの動きは、権限の依存・渡せる範囲・文書グループの段階では変わらない。変わる点は `deprecations.md` にまとめた。
- 計画と違えた点: M5 は HTML インポートの廃止で対象が無くなった。権限の意味の決め直しは M6b として足した。M10 は M0 の記録を使わず、各段階で足したスモークの節で確かめた。M9・M10 では、下限の環境を作業ツリーの写し（ジョブの一時ディレクトリ）で立てた（作業ツリーを使っている環境の `config.inc.php` を書き換えないため）。
- 残り: モジュール管理の入口（`exec_module` の無いロール）は #2488、QuickManager の `newbclass` のボタンは #2489 に分けた。ダッシュボードの旧いプレースホルダは、`manager_welcome_tpl` で差し替えたテンプレートが使うので残す。公開側の `privateweb` の扱いの違いと、権限の一覧の書き写しは `core-issues.md` に残る。
- 教訓: 入口の列挙（「メニュー・ダッシュボード」）を文書に書くと、画面の作り替えで古くなる。判定の正（表とメソッド）を書き、入口は最小限にする。

## Context and Orientation

この計画で使う言葉:

- ロール: 管理ユーザーが 1 つ持つ、約 70 個の「できる・できない」の並び（`user_roles` の 1 行）。`hasPermission('xxx')` は、ログイン中の利用者のロールの `xxx` が 1 かを返す（`manager/includes/traits/document.parser.auth-user.trait.php`、ヘルパーは `manager/includes/helpers.php`）。
- 入口: 操作を始める画面の部品（メニュー・ボタン・右クリックの項目・ダッシュボードのアイコン）。処理: 実際に変える部分（`manager/processors/`）と、画面を開く部分の先頭の確かめ（`manager/actions/` の先頭）。
- 管理者: `ManagerAPI::isAdmin()` が真の人（`access_permissions` と `web_access_permissions` の両方を持つ）。既定のロールでは 1（Administrator）と 2（ウェブマスター）。
- 文書グループ・許可するリソース・`use_udperms`・`bypassesDocumentGroups()`: `assets/docs/permissions.md` が正。この計画では説明を繰り返さない。

正本は `assets/docs/permissions.md`（今の仕組み・判定の置き場所・残る課題の表）。各マイルストーンは、変えた判定をこの文書に反映する（SSOT）。

M7〜M10 の主なファイル:

- `manager/includes/extenders/ex_managerapi.php`: 判定の正。`isAdmin()`・`bypassesDocumentGroups()`・`normalizeRolePermissions()`・`permissionDependencies()`・`getMgrPermissions()`。M7a・M8 のメソッドもここに足す
- ロール: `manager/processors/permission/save_role.processor.php`（保存 a=36）・`delete_role.processor.php`（a=37）、`manager/actions/permission/mutate_role.dynamic.php`（編集画面 a=35・38。HTML・JS・`render_form()` が 1 ファイル）・`role_management.static.php`（一覧 a=86）
- 利用者: `manager/processors/permission/save_user.processor.php` と `save_user.functions.php`（保存 a=32。`verifyPermission()`・`saveUserSettings()`・`updateUser()`）・`delete_user.processor.php`（a=33）、編集画面 a=12 の `manager/actions/permission/mutate_user/functions.php`（`aButtonSave()`・`aButtonDelete()`）・`tpl/form.php`・`tpl/form/tab_general.php`（ロールの選択）・`tab_access.php`（所属）、一覧 a=75 の `user_management.static.php`・`user_list_columns.php`（列は Web ユーザーの一覧 a=99 と共通）
- 設定: `manager/includes/settings_form.definition.inc.php`（`use_udperms`・`allowed_parents` の行）・`settings_form.class.inc.php`（`EvoSettingsForm`）、`manager/processors/save_settings.processor.php`（`save_settiongs()`）
- 知らせ: `manager/includes/config_check.inc.php`（`roleRemovalsWarning()` が見本）、`manager/includes/migrations/`、言語ファイル `manager/includes/lang/ja.php`・`en.php`
- 公開側: `managerBypassesDocumentGroups()`（`document.parser.auth-user.trait.php`）と、それを呼ぶ `document.parser.document-tree.trait.php`・`document.parser.cache-config.trait.php` の `getCache()`

DocumentParser への影響: M7b だけ。`managerBypassesDocumentGroups()` の結果が、`save_role` を持ち管理者でない人について真から偽に変わる。影響するのは `prepareResponse()` の文書の取得（`getDocumentObject()`）とページキャッシュの読み込みの確認（`getCache()`）、取得の関数（`getDocuments()`・`getAllChildren()`）で、`executeParser()`・`parseDocumentSource()`・`postProcess()` には触れない。ほかの段階は管理画面だけ。

キャッシュ: ロールの値は管理画面のリクエストごとに `refreshMgrPermissions()` が DB から読み直すので、キャッシュのファイルは関わらない。M7b は、公開側で非公開（`privateweb=1`）の文書が見える人を減らす向きなので、`disable_cache_at_login`（既定 1）が 0 のサイトの既知の課題（`core-issues.md` の「公開側の文書の取得で、Web 側の非公開の扱いが関数ごとに違う」）を広げない。マイグレーションが書く設定は、アップデートの手順がキャッシュを消したあとに読まれる。

前提: 対象のマイルストーンは 1.4。PR の base は main。エレメントのゴミ箱（#2327。PR #2460・#2463・#2467・#2471）はマージ済みで、`OPERATION_PERMISSIONS` に `element.trash.open`、`ROUTE_OPERATIONS` に a=149・150、`smoke.js` に節 2-9 が入っている。M7〜M9 はどちらの表も変えない。

非対象: 公開側の取得の関数ごとの `privateweb` の扱いの違い（`core-issues.md` の課題）。ファイルブラウザーの守る場所（`PathGuard`）の権限の表。権限の数を減らす・名前を変えること。権限の一覧の書き写し（`core-issues.md` の「ロールの権限の一覧が、何か所にも書き写されている」）。

## Plan of Work

終わった段階（M0〜M6b）の方針・依存の表・手順の全文は、この版の前の計画にある（`git show a7f23097c:.agent/plans/2026-11-11-permission-model-review.md`）。結果は Progress、今の決まりは `permissions.md`、依存の表の正は `ManagerAPI::PERMISSION_DEPENDENCIES`、サイトから見た違いは `deprecations.md` の「ロールの権限の依存」「ロールの権限の意味の決め直し」。Surprises・Decision Log が「Plan of Work の M6 の…」と指す所も、この前の版を見る。

残りは「渡せる範囲を絞る（M7a）→ それを前提に `save_role` の特別扱いをやめる（M7b）→ ID 1 の書き方をそろえる（M8）→ 確かめて文書を仕上げる（M9・M10）」の順。M7a が先なのは、M7b の「絞り込みを受けないのは管理者だけ」が、権限と所属を渡せる範囲が決まっていることを前提にするため（今の `bypassesDocumentGroups()` の docblock の理由が、M7a で無くなる）。1 段階 1 PR。

### M7a: 権限を渡せる範囲

`isAdmin()` でない人の操作を、次の決まりにそろえる。管理者は今のまま。

| 操作 | 決まり |
| --- | --- |
| 渡せないロール（自分の持たない権限を含むロール）の保存・削除（a=36・37） | 断る（エラー 3）。編集画面は開けるが、保存・削除のボタンが無い |
| 渡せるロール・新規のロールの保存で、自分の持たない権限を付ける | その権限だけを外して保存し、ダイアログで知らせる。画面では押せない |
| 自分のロールの保存 | 断る（エラー 3）。編集画面は開けるが、保存・削除のボタンが無い |
| 利用者の保存（a=32）で、渡せないロールを付ける | 断って差し戻す。選択肢にも出さない |
| 渡せないロールを持つ、ほかの利用者の保存・削除（a=32・33） | 断る。一覧の「削除」は押せず、編集画面は開けるが保存・削除のボタンが無い |
| 自分のロールを変える | 断る（選択肢は今のロールだけ） |
| 自分のユーザーグループの所属・「許可するリソース」を変える | 今の値のまま。画面では押せず、送られても保存しない。ほかの項目は保存する |
| グローバル設定の `use_udperms` | 今の値を見せるだけで、押せない。送られても保存しない |

ManagerAPI に足す公開のメソッドは 4 つ（どれも `isAdmin()` なら制限なし）。

- `limitRolePermissions(array $permissions): array`: 値が 1 の権限のうち、ログイン中の人が持たないものを 0 にする。戻り値は `normalizeRolePermissions()` と同じ形の `['permissions' => …, 'removed' => 外した権限名の配列]`。`name` など権限でないキーは触らない。DB に触れない。保存できるのは渡せるロールだけなので、今の値を残す場合分けは要らない
- `canGrantRole(array $role): bool`: ロールの行（`user_roles` の 1 行）の、値が 1 の権限を、ログイン中の人がすべて持つか。`id`・`name`・`description` は見ない。空の配列は false。DB に触れないので、一覧では読んだ行をそのまま渡す
- `canEditRole(array $role): bool`: そのロールを保存・削除してよいか。自分のロール（`id` が `mgrRole`）は偽、ほかは `canGrantRole()`
- `canManageUser(int $userId, ?int $roleId = null): bool`: その管理ユーザーを変更・削除してよいか。自分は真。それ以外は、相手の今のロールの行を `canGrantRole()` に通す（ロールの行が無ければ真）。`$roleId` を渡さなければ `user_attributes` から読む。ロールの行はリクエストの中で 1 回だけ読んで持つ（一覧が行ごとに問い合わせない）

管理ユーザーの行（`manager_users`・`user_attributes`・`user_settings`・`member_groups`）を書く経路と、M7a の扱い（4 つの表を書く所を `git grep` で挙げた。新規インストールとマイグレーションは除く。998da87d5）:

| 経路 | 書く相手 | M7a |
| --- | --- | --- |
| 利用者の保存 a=32 の `mode=edit`（氏名・メール・ユーザー名・パスワード・ロール・ブロックとその解除・失敗回数・設定・所属） | ほかの人・自分 | 相手・ロール・自分の所属を確かめる。どの項目も `updateUser()` 1 つを通るので、その前で断る |
| 同 `mode=new` | 新しい人 | ロールを確かめる |
| 同 `mode=profile`（プロフィール a=74） | 自分だけ（`canSaveUser()`）。ロール・ブロック・所属は保存済みの値を使い、「許可するリソース」は受けない | 変えない |
| 利用者の削除 a=33 | ほかの人（自分は断る） | 相手を確かめる |
| パスワードの変更 a=28・34、テーマとダッシュボードの設定（`save_own_setting()`） | 自分だけ | 変えない |
| ログイン（失敗回数・一時ロック）、ForgotManagerPassword（本人へのメールのリンク） | 本人の行だけ | 変えない |
| グループ管理 a=41 のユーザーグループの削除 | 所属の行 | 変えない（`access_permissions` の役目） |

Web ユーザー（a=89・90）はロールを持たないので対象外。DocumentParser・ManagerAPI に管理ユーザーを保存・削除する関数は無く、CLI にも、ある利用者を変える専用のコマンドは無い。

### M7b: 文書グループの絞り込みを受けない人

`bypassesDocumentGroups()` を `return $this->isAdmin();` にする。変わるのは、`save_role` を持ち管理者でないカスタムのロールだけ（既定のロールは、新しいものも古いものも変わらない）。`use_udperms=1` のサイトでは、管理画面のツリー・一覧・検索・編集・保存と、ルートに置けるか（`udperms_allowroot` に従う）が、ほかの人と同じになる。`use_udperms` に関係なく、公開側で管理画面にログイン中のときに見えていた `privateweb=1` の文書が、ログインしていない人と同じ扱いになる。

知らせ: マイグレーションが、`use_udperms` が 1 のサイトでだけ、`save_role=1` で `access_permissions`・`web_access_permissions` のどちらかが 1 でないロールを探し、あればシステムログ（警告）と設定 `role_document_groups`（`id`・`name` の JSON）に残す。設定の確認が、ロールを開ける人（`role.edit`）に一覧を出す（`role_permission_removals` と同じ形。値は書き換えない）。今までどおり全部の文書を扱わせたいロールには、「所属グループ」と「ウェブアクセス許可」の両方を付ける（管理者にする）よう案内する。

### M8: ロール ID 1

ManagerAPI に定数 `PROTECTED_ROLE_ID = 1` と `isProtectedRole($roleId): bool` を置き、次を通す。利用者・ロールの保存と削除の判定は、M7a の `canGrantRole()` に守るロールの条件を足すだけで、入口ごとの ID の比較は持たない。動きが変わるのは最初の 2 行だけ。

| 場所 | 今 | M8 |
| --- | --- | --- |
| 利用者の一覧（`user_management.static.php`） | `mgrRole` が 1 でない人には、ロール 1 の利用者を出さない | `isAdmin()` でない人に出さない。ウェブマスターには出るようになる（編集・削除は今も処理が許している。D7 (b)） |
| ロールの保存（`save_role.processor.php`）・編集画面（`mutate_role.dynamic.php`） | 一覧に ID 1 の編集のリンクを出さない | 守るロールの保存は管理者だけ（M7a の `canEditRole()` が `canGrantRole()` で見る。2 つのファイルは変えない） |
| 利用者の保存・削除（`save_user.processor.php`・`delete_user.processor.php`） | `isAdmin()` でない人が、ロール 1 の利用者を変える・消すのを断る | 同じ（M7a の `canManageUser()` が `canGrantRole()` で見るので、ID の比較を消す） |
| ロールの付与（M7a の `canGrantRole()`） | — | `isAdmin()` でない人には、守るロールを渡せない |
| ロールの削除（`delete_role.processor.php`）・一覧（`role_management.static.php`） | ID 1 は、管理者でも消せない・編集のリンクを出さない | 同じ（比較を `isProtectedRole()` に） |
| 設定の確認（`config_check.inc.php`）・`EvoSettingsForm::roles()` | ID 1 でログイン中の警告・「ロールの初期値」の選択肢から除く | 同じ |

過去のマイグレーション（`00000000_baseline.php`）は変えない。

### M9・M10: 説明・下限の環境・仕上げ

M9（D5 (a)）は `permissions.md` に、管理側と Web 側の利用者・グループを分けたままにすること、2 つの側の表の対応、`allow_mgr2web`（既定は無効。公開側で、管理画面にログイン中の人の管理側の所属を `getUserDocGroups()` が足す。本体の取得の関数・`getCache()`・Ditto が使う）、Web 側の表を読む同梱の WebLogin（`assets/snippets/weblogin/`）を書く。

M10 は、M7a・M7b・M8 の確かめを PHP 7.4・MySQL 5.7 で流し、「分かっている課題」の表を片付ける。M0 の記録は残っていないので使わず、各段階で足したスモークの節と、変更前（着手時の main）との比べで確かめる。

## Concrete Steps

作業ディレクトリは、各段階のブランチの作業ツリー。M7a・M7b・M8 のブランチは Issue に紐づけず `git switch -c <ブランチ名> origin/main` で作り、最後の M9・M10 だけ `gh issue develop 1357 --base main --name docs/1357-m10-permissions` で作る（紐づけたブランチの PR はマージで Issue を閉じるため）。検証環境は `adaptive-validation-runner` スキルの `references/environment.md` の手順で立て、`.github/validation/smoke.js` が全 PASS することを先に確かめる。以下の `<名前>` は環境の名前（`EVO_VALIDATE_NAME`）。

M0〜M6b: 完了（手順は Plan of Work の冒頭に書いた前の版）。M5 は機能の撤去で不要。

### M7a（ブランチ `feat/1357-m7a-grant-scope`）

1. 直す前に再現を確かめる。スモーク `.github/validation/smoke.js` に「権限を渡せる範囲」の節を先に足し、本体を変えないまま流す。Validation の表の M7a の行のうち、断る・値が変わらないことを期待する検査が FAIL し、「今と同じ」を期待する検査が PASS することを見る。FAIL しない検査があれば、前提（Surprises と経路の表）が違うので、コードを読み直して計画を直してから進む。PR には、直す前と後の PASS・FAIL の数だけを書く（操作の手順は書かない）。
   節は `smoke-limited` の節（`user_roles`・`manager_users`・`user_attributes` に直接入れ、最後に消す）と同じ形にする。ロールは投稿担当者の行の写しに権限を足したもの 3 つで、`R_saverole`（`edit_role`・`save_role`・`new_role`・`delete_role`）、`R_saveuser`（`edit_user`・`save_user`・`new_user`・`delete_user`・`change_password`・`save_password`）、`R_settings`（`settings`）。変える・消す相手も節の中で作る。ロールは、投稿担当者の写しと、それに `edit_user` を足したもの（`R_saverole` には渡せない。どちらも誰にも付けない）。利用者は、ロール 2・投稿担当者・ロール無しを 1 人ずつ（`admin` は相手にしない）。単体テスト（PHPUnit）は、`ex_managerapi.php` が読むだけで `$modx` に触れるので対象外（`testing.md`）。
2. `ex_managerapi.php` に `limitRolePermissions()`・`canGrantRole()`・`canEditRole()`・`canManageUser()` を足す（docblock に使う場所と「管理者でない人だけ」を書く）。確認: `docker run --rm -v "$PWD":/app -w /app php:7.4-cli php -l manager/includes/extenders/ex_managerapi.php` → `No syntax errors detected`。
3. ロールの保存と削除: `save_role.processor.php` は、編集のとき、今の行を `SELECT *` で読み（今は名前だけ）、`canEditRole($row)` が偽なら `alert()->setError(3)`・`dumpError()`。続けて、新規も編集も `limitRolePermissions($fields)` → `normalizeRolePermissions()` の順に通し、外した権限を、依存で外したものと合わせてダイアログで知らせる（言語キー `notice_role_permissions_not_held`）。今の「権限をそろえる」処理は行を読む前にあるので、判定の後ろへ移す。`delete_role.processor.php` は、ID 1 の確かめのあとで行を読み、行があって `canEditRole()` が偽なら同じエラー 3（行が無いときは今のまま）。
4. ロールの編集画面 `mutate_role.dynamic.php`: 編集で `canEditRole($roledata)` が偽なら、保存・削除のボタンと隠しの送信ボタンを出さず、1 行の説明を出す（自分のロールは `role_own_readonly_note`、渡せないロールは `role_readonly_note`）。`render_form()` は、管理者でない人が持たない権限（画面で固定の権限は除く）に `data-locked` と `disabled` を付ける（新規で初めからオンにする `file_upload` も、持たなければオフ）。例: `<input name="edit_usercheck" class="click" type="checkbox" data-permission="edit_user" data-locked disabled>`。JS の `sync()` は、`data-locked` のチェックを今の値のまま押せなくし（渡せるロールではいつも外れている）、「Select all」も触らない。`title` で理由を出す（`role_permission_locked_title`）。
5. 利用者の保存（ロール）: `verifyPermission()` を次に置き換える。管理者は真。送られたロールが保存済みのロール（`role_byuserid()`）と同じなら真（プロフィールは `userformv()` が保存済みの値を返すので、いつも真）。違うとき、自分なら偽、ほかの人・新規なら `canGrantRole(manager()->getMgrPermissions($role))`（権限なしを表す 0・空は、ほかの人なら真）。`save_user.processor.php` の英語の文は、言語キー `user_role_not_grantable` に替える。`tab_general.php` の選択肢は、管理者は今のまま、管理者でない人が自分を編集するときは今のロールだけ、それ以外は `canGrantRole($row)` が真のものと、その利用者の今のロール（`SELECT *` にして同じ行で判定し、ロールごとに問い合わせない）。
6. 利用者の保存・削除（相手）: `save_user.processor.php` は、`$userid` を読んだ直後（ユーザー名やメールの重なりを見る前）に `canManageUser($userid)` を確かめ、偽なら `evo()->webAlertAndQuit()` で言語キー `user_not_manageable` を出して一覧（a=75）へ戻す（入力は残さない）。`delete_user.processor.php` は、自分かどうかの確かめのあと、`OnBeforeUserFormDelete` の前で同じ形で断る。今のロール 1 の比較は残し、M8 で消す。画面は次の 2 つ。
   - 編集画面: `canManageUser()` が偽なら、`aButtonSave()`・`aButtonDelete()` と隠しの送信ボタンを出さず、`tab_general.php` の先頭に 1 行の説明（`user_readonly_note`）を出す。新規（a=11）は対象外。
   - 一覧: `$field` に `mua.role` を足し、行ごとに `can('user.delete')`・自分でない・`canManageUser($id, $role)` を合わせた値を `can_delete` に入れる。`userListColumns()` は、行に `can_delete` があるときだけ `data-can-delete` を出す（Web ユーザーの一覧は今のまま）。右クリックは、モジュール管理（`modules.static.php`）の「実行」と同じく、押せる「削除」と押せない「削除」を並べて行ごとに切り替える。「編集」は、画面が開けるので変えない。
7. 自分の所属と「許可するリソース」: `save_user.functions.php` に `keepsOwnAccess($userid): bool`（管理者でなく、相手が自分）を足す。`updateUser()` は、真なら `member_groups` の書き直しを飛ばす。`saveUserSettings()` は、真なら `allowed_parents` を、送られた値を見る前に保存済みの値で残す（行が無ければ無いまま）。画面は、`tab_access.php` のチェックを `disabled` にし、設定の定義の `allowed_parents` に `'disabled'` の関数（画面の値の `id` が自分で、管理者でないとき真）を置く。`EvoSettingsForm` は、`disabled` を見る 3 か所（文字・選択・ラジオ）で `resolve()` を通す。どちらの欄にも、管理者だけが変えられる旨の説明（`user_own_access_readonly_note`）を出す。
8. 設定: `settings_form.definition.inc.php` の `use_udperms` の行に `'disabled' => !manager()->isAdmin()`（ラジオは対応済み。`udperms_allowroot` などの出し入れは、押せないラジオの選択でも今のまま働く）と、管理者だけが変えられる旨の説明を足す。`save_settiongs()` の `switch` に、`isAdmin()` でなければ `use_udperms` を飛ばす分岐（`continue 2`。`site_url` と同じ形）を足す。飛ばさないと既定値の 0 が書かれる（Surprises）。
9. 手順 1 の節を流し直し、全 PASS。言語キーは `ja.php`・`en.php` に足す（`ui-wording.md`）。
10. 文書: `permissions.md`（ロールの節の `save_role` の説明、「管理者」の判定、ManagerAPI の判定の表に 4 つのメソッド、許可するリソースの節に「自分の分は管理者だけが変える」）、`deprecations.md` の「1.4 で消した・変えたもの」に「ロールの権限を渡せる範囲」（変わる人・画面での見え方・ロールの保存と削除・利用者の変更と削除・自分の所属・Publisher の例。警告: なし）、`method-index.md` の「権限を確かめる」（ロールを渡せるか・ロールを編集してよいか・利用者を変更してよいか）。
   `deprecations.md` の同じ節に、アップデートのときの注意として次の案内を書く。利用者の管理だけを任せる独自のロールは、文書の権限を持つロール（投稿担当者など）の利用者を作成・変更・削除できなくなる。続けて任せるには、管理者がロールの編集画面で、担当者のロールに、扱う利用者のロールと同じ権限を足す（担当者も同じ操作ができるようになる）。足したくないときは、その利用者の管理は管理者が行う。

コミット: `feat(permission): 自分の権限に収まらないロールの編集と付与を断る`（2〜5）、`feat(user): 渡せないロールの利用者の変更・削除を断る`（6）、`feat(user): 自分の所属と許可するリソースの変更を管理者だけにする`（7）、`feat(settings): 文書グループの機能の切り替えを管理者だけにする`（8）、`test: スモークに権限を渡せる範囲の節を足す`、`docs(permissions): 権限を渡せる範囲を書く`。

### M7b（ブランチ `feat/1357-m7b-document-group-admin`。M7a の後）

1. `bypassesDocumentGroups()` を `isAdmin()` だけにし、docblock の `save_role` の理由と、`isAdmin()` の docblock の「文書グループの絞り込みの判定には使わない」を直す。確認: `git grep -n "bypassesDocumentGroups\|managerBypassesDocumentGroups" -- manager assets` の呼び出し元に、`save_role` を前提にした注記が残っていない。
2. マイグレーション: `docker exec -w /var/www/html <名前>-app php evo.php make:migration notify_roles_limited_by_document_groups`。中身は Plan of Work の「知らせ」。`user_roles` が無い・`$m->setting('use_udperms')` が 1 でない・対象のロールが無いときは何も書かない。
3. 設定の確認: `config_check.inc.php` に `roleRemovalsWarning()` と同じ形のメソッドを足す（隠す設定は `_hide_configcheck_role_document_groups`、外側の id は `role_document_groups_warning_wrapper`）。ロールの一覧のリンクを作る部分は 2 つのメソッドで共有する。言語キーは `ja.php`・`en.php` に足す（`ui-wording.md`）。
4. マイグレーションの確認: `use_udperms` を 1 にし、`R_saverole` を SQL で入れてから `php evo.php migrate` → 1 本だけ適用。`php evo.php log:search "document groups" --level=warning --limit=5` に 1 件、`php evo.php config:show role_document_groups` に同じ一覧、`user_roles` の値は前後で同じ。記録の行（`modx_migrations`）を消して流し直しても、設定は同じ。`use_udperms=0` では何も書かれない。
5. アップグレード: `references/upgrade-fixtures.md` の手順で 1.3.0J のフィクスチャを `use_udperms=1` にして上げる。ロール 2 の `save_role` は M6 の正規化で先に外れるので、一覧に出ない。
6. スモークの M7a の節に、`use_udperms=1` で `R_saverole` の利用者が所属の無い文書グループの文書を開けないこと、管理者は開けることを足す（終わったら設定と文書グループを戻す）。
7. 文書: `permissions.md`（冒頭の「ロールの権限は 1 か所で文書グループとつながっていて」の段落、「管理者」の判定の表と `save_role` を入れる理由、判定の表の `bypassesDocumentGroups()`）、`core-issues.md` の公開側の課題の定義の書き方、`deprecations.md`（変わるロール・公開側の見え方・元に戻す方法・警告: システムログと設定の確認。「ロールの権限の依存」の `save_role` の行はそのまま）。

コミット: `feat(permission): 文書グループの絞り込みを受けない人を管理者だけにする`、`feat(migration): 文書グループに絞られるようになるロールを知らせる`、`docs(permissions): 文書グループの絞り込みを受けない人の定義を直す`。

### M8（ブランチ `refactor/1357-m8-protected-role`）

1. `ex_managerapi.php` に `PROTECTED_ROLE_ID`（public）と `isProtectedRole()` を足し、`canGrantRole()` に、行の `id` が守るロールなら偽にする条件を足す（ロール・利用者の保存と削除は、これで M7a の判定から決まる）。
2. Plan of Work の M8 の表の残りの ID の比較を置き換える（利用者の保存・削除の比較は `canManageUser()` に任せて消す）。SQL の条件は定数を `(int)` で埋め込む。確認: `git grep -nE "mgrRole'\) (!=|==) 1|'?id'?\]? (==|===) 1\b|id!=1|role != 1|\) === 1\) \{|role == 1" -- manager/actions/permission manager/processors/permission manager/includes/config_check.inc.php manager/includes/settings_form.class.inc.php` が 0 件（998da87d5 では 9 件）。
3. 確認: Validation の表の M8 の行。ウェブマスター（検証環境の `admin`）でロール 1 の利用者を 1 人作って一覧を見る。
4. 文書: `permissions.md` の「ロールの ID 1 を特別扱いする場所」を、メソッドと使う場所に書き直す。`deprecations.md` の「ロールの権限を渡せる範囲」に、守るロールの保存は管理者だけになったことを 1 行足す。一覧に出る人が変わることは PR の本文に書く。

コミット: `refactor(permission): 守るロール（ID 1）の判定を ManagerAPI に集める`、`docs(permissions): 守るロールの判定の置き場所を書く`。

### M9・M10（ブランチ `docs/1357-m10-permissions`。最後の PR）

1. `permissions.md` に M9 の説明を足す。`getUserDocGroups()` の呼び出しは `git grep -n "getUserDocGroups\|allow_mgr2web" -- manager assets` で確かめてから書く。
2. `permissions.md` の古い記述を直す: 編集画面（a=27）を `edit_document` で開くかは「決め直しで決める」とある 2 か所を、D9 (3) の (a)（今のまま。`edit_document` の無い人は読むだけ）で決まった、に。冒頭の「作り直しの方針は #1357 で決める」と、「分かっている課題」の #1357 の行を消す。「#1357 の続き」の残り（`exec_module` の無いロールにモジュール管理の入口が出ない・読まれないプレースホルダ・QuickManager の `newbclass`）は、Issue に切り出す案をメインのセッションに返し、番号に書き換える。
3. 下限の環境: `environment.md` の「DB の版を変える」と「ほかの PHP の版で検証するとき」で、PHP 7.4 と `mysql:5.7` の環境を立て、`smoke.js` を流す（M7a・M7b の節と、エレメントのゴミ箱の節 2-9 を含む）。M1 の UPDATE（結びつきへの JOIN）は M1 で 5.7・8.0 を確認済みなので、M7b で足した文書グループの確かめで、警告とエラーが無いことだけを見る。
4. `architecture.md`・`core-issues.md` に、変わった名前・古い定義が残っていないかを `git grep -n "save_role" -- assets/docs` で見る。`/doc-audit` を通す。

コミット: `docs(permissions): 管理側と Web 側の分け方を書き、残る課題を整理する`。

## Validation and Acceptance

既定の設定（`use_udperms=0`）のサイトの、新規インストールのロール（1〜3）の動きは、M8 の利用者の一覧の 1 行を除いて変わらないこと。PHP の警告・JS のエラーは 0 件（`php evo.php log:search "" --level=error`、ブラウザのコンソール）。M1〜M6b の行は確認済み（結果は Progress）。

`R_saverole`・`R_saveuser`・`R_settings` は M7a の手順 1 のロール。「送信」は、画面の部品によらず処理に届いた要求を指す。Publisher は `default_settings.sql` の値を SQL で入れる。

| 段階 | 利用者 | 操作 | 期待 |
| --- | --- | --- | --- |
| M7a | `R_saverole` | 渡せるロール（投稿担当者の写し）の編集画面・保存・削除 | 持たない権限（ユーザーの編集など）が押せない。「Select all」でも付かない。持つ権限は付け外しでき、保存・削除できる |
| M7a | 同 | 渡せるロールと新規のロールに、持たない権限（`edit_user`）を付ける送信 | `edit_user` は 0、ほかの項目は保存される。次の画面のダイアログに `edit_user` が出る |
| M7a | 同 | 渡せないロール（`edit_user` が 1 のもの）の編集画面・保存（説明だけの変更を含む）と削除の送信 | 画面は開き、保存・削除のボタンが無く、理由が 1 行出る。送信はエラー 3 で、行は変わらず、消えない |
| M7a | 同 | 自分のロールの編集画面・送信 | 画面は開き、保存・削除のボタンが無い。送信はエラー 3 で、値は変わらない |
| M7a | 同 | 新しいロールを作る | 持つ権限だけを付けて作れる |
| M7a | `R_saveuser`・Publisher | 新規の利用者・ほかの利用者のロールの選択肢 | 自分の権限に収まるロール（Publisher なら Publisher・Editor・投稿担当者）と、その人の今のロールだけ |
| M7a | 同 | 渡せないロール（ウェブマスター）を付ける送信 | 差し戻しの文が出て、利用者は変わらない・作られない |
| M7a | 同 | ロール 2 の利用者の一覧の行・編集画面 | 一覧に出て「編集」で開ける。「削除」は押せず、編集画面に保存・削除のボタンが無く、理由が 1 行出る |
| M7a | 同 | ロール 2 の利用者の保存（氏名・パスワード・ブロックとその解除）・削除の送信 | 断る文が出て一覧へ戻る。4 つの表の行は変わらず、保存・削除のイベントも起きない |
| M7a | 同 | 渡せるロール（投稿担当者）の利用者・ロールの無い利用者の保存・ブロックの解除・削除 | 今と同じ |
| M7a | 同 | 自分のロールを変える送信／自分の氏名だけの保存 | 前者は断る。後者は保存できる |
| M7a | 同（`use_udperms=1`） | 自分の編集画面と、自分の所属・「許可するリソース」を変える送信（`changed_settings` のあるとき・無いとき） | 2 つの欄は押せず、説明が出る。`member_groups` と `allowed_parents` は前と同じ。同時に送った氏名は保存される |
| M7a | 同（`use_udperms=1`） | ほかの利用者（渡せるロール）の所属と「許可するリソース」 | 今と同じ（変えられる） |
| M7a | 同 | プロフィール（a=74）の保存・パスワードの変更（a=28） | 今と同じ |
| M7a | `R_settings` | 設定の画面を開いて保存（`use_udperms` が 1 と 0 のサイト） | `use_udperms` は押せず、どちらのサイトでも値が変わらない。ほかの設定は保存される。送信しても変わらない |
| M7a | admin（ウェブマスター） | ロール・利用者（ロール 1 の付与を含む）・自分のロールと所属・`use_udperms` の保存、ロールと利用者の削除、Web ユーザーの一覧（a=99）の右クリック | 今と同じ |
| M7b | `R_saverole`（所属なし。`use_udperms=1`） | 所属の無い文書グループの文書を、ツリー・一覧・検索・a=27・保存で | 出ない・開けない・保存できない（`editor` と同じ） |
| M7b | 同（`use_udperms` は 1 と 0） | 公開側の `privateweb=1` の文書 | ログインしていない人と同じ応答（`allow_mgr2web` が無効のとき。有効なら、管理側の所属で届く文書は見える） |
| M7b | 同（`use_udperms=0`） | 管理画面の文書 | 今と同じ |
| M7b | admin・`editor` | 同じ操作 | 今と同じ |
| M7b | admin | アップデート後のダッシュボード（`use_udperms=1` で `R_saverole` のあるサイト） | 対象のロールの一覧と、編集画面へのリンク。「次からこの警告を表示しない」で消える。`use_udperms=0` のサイトでは出ない |
| M8 | admin（ウェブマスター） | 利用者の一覧 | ロール 1 の利用者も出る（前は出ない） |
| M8 | `R_saveuser` | 利用者の一覧／ロール 1 の利用者の保存・削除 | 出ない／断られる（今と同じ） |
| M8 | `R_saverole` | 守るロール（ID 1）の編集画面・保存の送信 | 保存・削除のボタンが無い。送信はエラー 3 で、行は変わらない |
| M8 | admin（ウェブマスター） | 守るロールの保存の送信 | 今と同じ（保存できる） |
| M8 | admin・ロール 1 の利用者 | ロールの一覧と削除・設定の「ロールの初期値」・ダッシュボードの警告 | 今と同じ（ID 1 は消せず、選択肢に無く、警告はロール 1 の人だけ） |
| M10 | — | PHP 7.4・MySQL 5.7 でのスモーク | 全 PASS |

### 終わった段階の「変わる行」（記録）

Progress が指す表。M0 の記録と比べたときの差で、これから確かめるものではない。M5 の表は、機能の撤去で意味が無くなったので消した（前の版にある）。

#### M3 の変わる行

実装（表のコミット 89f2462b0 以降）に合わせて確定した。権限の判定はロールの権限だけで決まり、`use_udperms` に関係しないので、V0・V1 のどちらでも同じ（V1 では、文書グループ・範囲の面で元から出ない行は元から出ない）。利用者は M0 のロール名。記録は、入口の HTML から項目を取り出す方法（M0 の記録と同じ）。Docker で、変更前（cd9ffc54c）と変更後を同じ DB で取り、既定のロール（M0 の admin・webmaster・editor・editor0。この確認の Docker では、setup-site が作る admin（ロール 2）と editor（ロール 3））の全項目が同じで、カスタムのロール 5 つの差がこの表と一致することを確かめた。

| 利用者 | 入口 | M0（変更前） | M3 |
| --- | --- | --- | --- |
| `R_mv`（`publish_document` なし） | ツリーの右クリック「移動」（a=51） | 出る（HTML。画面上は JS の `permpub` で元から隠れる） | 出ない |
| `R_mv` | 一覧のボタン「移動」・一括の「移動」・文書の情報「移動」・編集画面（a=27）の「移動」 | 出る（押すと a=51 がエラー 3） | 出ない |
| `R_pub` | ツリーの右クリック「公開」「非公開」・ツリーの `permpub`・区切り線 | 出る・1 | 出ない・0 |
| `R_pub` | 一覧の右クリック「公開」「非公開」 | 出る（押すとエラー 3） | 出ない |
| `R_del` | 一覧のボタン「削除」・文書の情報「削除」・編集画面（a=27）の「削除」 | 出ない（右クリックからは通る） | 出る |
| `R_new`（`new_document` だけ） | ツリーの右クリック「新規（a=4）」「ウェブリンク（a=72）」・ツリーの新規ボタン | 出る（保存で断られる） | 出ない |
| `R_new` | メニュー「リソースを投稿」「ウェブリンクを作成」・ダッシュボードの新規アイコン | 出る | 出ない |
| `R_new` | 一覧の作成ボタン（子の一覧・ルート） | 出る | 出ない |
| `R_new` | 一覧の右クリック「作成」「複製」「ウェブリンク」 | 出る（複製は押すとエラー 3） | 出ない |
| `R_new` | 新規作成画面（a=4・72）の保存ボタン | 出る（押すと a=5 が断る） | 出ない（画面そのものは開ける） |
| `R_noedit`（`edit_document` なし） | ツリーの右クリック「移動」 | 出る（押すと a=52 がエラー 3） | 出ない |
| `R_noedit` | 一覧のボタン「編集」「移動」・一括の「移動」・一覧の右クリック「移動」・文書の情報「編集」「移動」・編集画面（a=27）の「移動」 | 出る | 出ない |
| 範囲を絞った利用者（M0 の `u_import_f` など。許可するリソースを F に絞り、`new_document` と `save_document` を持つ） | 文書一覧の作成ボタン（F の外の親の一覧） | 出る（保存で断られる） | 出ない |

上記の行以外は、変わらない（たとえば、編集画面の保存・複製・削除、ツリーと一覧の編集・複製・削除・公開・非公開、既定のロールのすべて）。`R_saverole`・`R_saveuser`・`R_import` は文書の権限が投稿担当者と同じ、`R_chunk`・`R_webuser`・`R_roledel`・`R_mod` は文書の権限が無いので、論理上は変わらない（この確認では取っていない）。QuickManager の追加ボタンとカスタムの「new」ボタンも `canCreateDocumentUnder()` を通るので、`R_new`、範囲・文書グループの外の親、ルートに置けないとき（文書グループの機能が有効で「ルートに置く」を許していない利用者のルート）では出なくなる（公開側の画面で、M3 の追加の確認で直接取った）。

#### M4 の変わる行

実装（表と `canExecuteModule()` のコミット f1bd54c14 以降）に合わせて確定した。利用者は M0 のロール名で書く。モジュールの絞り込みは `use_udperms` で変わるので V0・V1 を分け、それ以外の行（権限だけで決まる入口）は V0・V1 のどちらでも同じ。記録は、入口の HTML から項目を取り出す方法（M0 と同じ）。Docker で変更前（28694ec59）と変更後を、同じ DB・同じスクリプトで取った。ロール（`R_mod`・`R_roledel`・`R_chunk`・`R_webuser`・`R_modnew`・`R_tvdup`・`R_newuser`・`R_rolenew`）と、所属のある利用者（G1 に所属する `R_mod`。editor は G2 に所属）を用意し、モジュールは X1（制限なし）・X2（G1）・X3（所属者の無い G3）・X4（G1 と G2）の 4 つ。既定のロールは、setup-site の admin（ロール 2 = ウェブマスター）と editor（ロール 3 = 投稿担当者）。取り直した結果は、差が 57 行（V0 25・V1 32。ロール・利用者ごとに数えた項目の差）で、すべて次の表の行（と、その後に元へ戻した「モジュールの管理」のメニューの 8 行）だった。メニューの「モジュールの管理」は M0 と同じで、取り直していない（コードを戻し、php -l と単体確認で確かめた）。差は 49 行（V0 21・V1 28）になる（モジュール管理の一覧の右クリックは、実行の項目が「有効」と「無効」の 2 つになり、行に `data-can-execute` が付いたので、全員の記録の表記が変わる。表では動きの差だけを書いた）。それ以外（ロールが開く画面の応答、モジュールの実行 a=112 の応答のうち表にないもの）は変わらない。同梱の Doc Manager（制限なし）は、どの場合も出る。

| 利用者 | 入口 | M0（変更前） | M4 |
| --- | --- | --- | --- |
| webmaster（所属なし。V0・V1） | メインメニューのモジュール | X1・X3 だけ（X2・X4 は所属者のいるグループなので出ない） | X1〜X4 すべて（`isAdmin()` なので全部。M0 でも a=112 は全部通る） |
| 管理者でないロール（editor・editor0・`R_mod`）。V1 | メインメニューのモジュールと a=112 | メニュー: 所属なし X1・X3、G1 所属は X1〜X4。a=112 はどれも通る（#1408） | メニューと a=112 が一致: 所属なし X1 だけ、G1 所属は X1・X2・X4（X3 は出ず、a=112 はエラー 3）、editor（G2 所属）は X1・X4 |
| 同。V0 | メインメニューのモジュール | 所属で絞る（所属なしは X1・X3） | すべて（`use_udperms` が無効なので絞らない。a=112 は M0 から全部通る） |
| 同（`exec_module` あり）。V1 | モジュール管理（a=106）の右クリックの「実行」 | 全行で有効 | 実行できるモジュールの行だけ有効（所属なしの `R_mod`: X1 だけ） |
| 管理の権限（`new_module`・`edit_module`）が無く、実行できるモジュールが 0 件のロール（V1 で所属なしの `exec_module` だけのロールなど） | メインメニューのモジュールのタブ | 出る（中身が空） | 出ない |
| `R_webuser` | Web ユーザーの一覧の右クリック「編集」「削除」 | 無効 | 有効 |
| `R_webuser` | Web ユーザーの一覧の「新規」ボタン | 出る（押すと a=87 がエラー 3） | 出ない |
| `R_roledel` | メニューの「ロールの管理」 | 出る（開くと a=86 がエラー 3） | 出ない |
| `R_newuser`（`new_user`・`new_web_user` だけ） | ダッシュボードのユーザー管理・Web ユーザー管理のアイコン | 出る（開くとエラー 3） | 出ない |
| `R_chunk`・editor（投稿担当者） | ダッシュボードのエレメントのアイコン | 出ない（メニューには出る） | 出る |
| `R_tvdup`（`edit_template` だけ） | TV の編集画面（a=301）の「複製」 | 出ない（a=304 は通る） | 出る |

無効のモジュールの行の「実行」と、モジュールのタブの空の表示は、自己レビューで直した行で、記録は取り直していない（コードと `php -l` で確かめた）。表のほかに、記録では取っていないが論理上変わる入口: `edit_role` だけを持つロールのロール一覧（a=86）の「新規」ボタン（M0 は出て、押すと a=38 がエラー 3。M4 は出ない）、`edit_user` だけを持つロールのユーザー一覧（a=75）の「新規」ボタン（M0 でも `new_user` で出し分けていたので変わらない）。`R_rolenew`（`edit_role`・`new_role`）、`R_saverole`・`R_saveuser`・`R_import` は、ロール・ユーザーの管理の権限の組み合わせが変わらないので、この確認でも同じだった。ダッシュボードのモジュールの一覧は、同梱のテンプレートが読まないので、`manager_welcome_tpl` を `@CODE:` で差し替えて確かめた（メニューと同じモジュールが出る）。

#### M6 の変わる行

ロールの値（マイグレーションのあと。保存し直したときも同じ）。ロール名は M0 のもの（Concrete Steps の M0 の 2、M4 の確認で足したもの）と、アップグレードのフィクスチャ。

| ロール | M6 の前に 1 の権限（関係するものだけ） | 外れる権限 |
| --- | --- | --- |
| `R_pub` | `publish_document` だけ | `publish_document` |
| `R_del` | `delete_document` だけ | `delete_document` |
| `R_new` | `new_document` だけ | `new_document` |
| `R_noedit`（投稿担当者から `edit_document` を外したもの） | `new_document`・`save_document`・`publish_document`・`move_document`・`delete_document` | 左の 5 つすべて |
| `R_roledel` | `delete_role` だけ | `delete_role` |
| `R_newuser` | `new_user`・`new_web_user` | 左の 2 つ |
| フィクスチャのロール 2（Editor） | `new_document`・`save_document`・`save_role`（`edit_document`・`edit_role` は 0） | `new_document`・`save_document`・`save_role` |
| 古いサイトの、ずれたままの投稿担当者（利用者が値を変えた行） | ずれで付いた `delete_user`・`delete_snippet`・`new_chunk`・`delete_chunk`・`save_module` | 左のうち 1 のもの |

変わらないロール: 既定のロールすべて（新しいもの・古い Editor・Publisher・ウェブマスター）、フィクスチャのロール 1、`R_mv`・`R_saverole`・`R_saveuser`・`R_chunk`・`R_webuser`・`R_mod`・`R_import`・`R_modnew`・`R_tvdup`・`R_rolenew`。

それで変わる動き（入口は M3・M4 で処理の条件にそろえてあるので、権限が外れると入口も一緒に消える）:

| 利用者 | 操作 | M6 の前 | M6 |
| --- | --- | --- | --- |
| `R_noedit` | ツリーの文書名のクリックから編集画面（a=27）を開いて保存 | 開けて保存できる（a=5 は `save_document` だけを見る） | 開ける（`view_document`）が、保存は a=5 がエラー 3（読むだけになる） |
| `R_noedit` | 新規作成・複製・公開・非公開・削除の入口（ツリー・一覧・文書の情報・メニュー・ダッシュボード）と処理 | 出て通る（移動だけは M3 から出ない。`edit_document` が要るため） | 出ない。処理はエラー 3 |
| `R_del` | 一覧・文書の情報・編集画面・右クリックの「削除」と a=6・63 | 出て通る | 出ない。a=6・63 はエラー 3 |
| `new_*`・`save_*` があり `edit_*` が無いエレメントのロール | 新規作成・複製。`file_manager` も持つとき、ファイル管理で `assets/templates`・`assets/snippets`・`assets/plugins`・`assets/modules` を書き換える | できる | できない（`new_*`・`save_*` が外れる。`PathGuard.php:42-51` は `save_*` が守る場所を決める） |
| `delete_module` だけのロール（`edit_module` が 0） | モジュール管理（a=106）の右クリックの「削除」 | 有効で通る | `delete_module` が外れ、できない |
| `save_role` 1・`edit_role` 0 のロール | `use_udperms=1` のサイトでの文書グループの絞り込み、公開側でログイン中の非公開ページの見え方、利用者の編集画面で選べるロールの一覧 | `bypassesDocumentGroups()` が真なので絞られない | `save_role` が外れ、文書グループに絞られる。公開側の見え方と選べるロールの一覧も変わる |
| `R_new` | 新規作成の画面（a=4・72）を URL で開く | 開ける（保存のボタンは M3 から出ない） | エラー 3 |
| `R_pub` | 公開・非公開 | 入口は M3 から出ず、a=61・62 もエラー 3 | 同じ（値だけが変わる） |
| `R_roledel` | ロールの削除（a=37 への直接の POST） | 通る（入口は M4 から出ない） | エラー 3 |
| `R_newuser` | 新規作成の画面（a=11・87）を URL で開く | 開ける（入口は M4 から出ない） | エラー 3 |
| フィクスチャのロール 2 の利用者 | 文書の保存・新規作成。`use_udperms=1` のときの文書グループの絞り込み | 保存・新規作成できる。`save_role` があるので文書グループに絞られない | 保存・新規作成できない。文書グループで絞られる |
| ロールを開ける人（`edit_role`）。アップグレードで外したロールがあるサイト | ダッシュボードの設定の確認 | 何も出ない | 外したロールと権限の一覧（「次からこの警告を表示しない」で消せる） |
| ロールを保存できる人 | ロールの編集画面で、要る権限（例: `edit_document`）のチェックを外す | 依存する権限のチェックは残る | 依存する権限のチェックが外れて押せなくなる |
| 同 | 要る権限の無い組み合わせを直接 POST | そのまま保存される | 依存する権限は 0 で保存され、次の画面のダイアログで外した権限を知らせる |

上の行のほかは変わらない（`OPERATION_PERMISSIONS`・`can()`・処理の先頭の確かめは変えないので、表に合うロールの入口と処理は同じ）。

#### M6b の変わる行

| 利用者・ロール | 操作 | M6b の前 | M6b |
| --- | --- | --- | --- |
| `publish_document` が無く、`move_document`・`save_document`・`edit_document` があるロール | 移動（ツリー・文書一覧・文書の情報・編集画面・右クリック、a=51・52） | 入口が出ず、a=51 はエラー 3 | 出て、移動できる（できることが増える） |
| `exec_module` だけを持つロール（既定の投稿担当者など） | モジュール管理（a=106）を URL で開く | 開ける | エラー 3。メニューの一覧からの実行（a=112）は今のまま |
| `new_module`・`edit_module` のどちらかを持つロール | a=106 | 開ける | 同じ |
| `empty_trash` が 1・`delete_document` が 0 のロール（利用者が作った・変えたもの） | ごみ箱を空にする | できる | `empty_trash` が外れ、できない。ログ（警告）と設定の確認に出る |
| 1.0.20J〜1.2.6J の配布の値のままの Editor（id 2） | 削除・ごみ箱を空にする | 削除できず、ごみ箱は空にできる | `delete_document` が 1・`empty_trash` が 0 になり、削除できて、ごみ箱は空にできない（配布の意図）。外れるものは無い |
| 上の Editor で、利用者が値を 1 つでも変えたもの | 同上 | 同上 | 直されず、`empty_trash` が外れる |

上の行のほかは変わらない。1.3.0J 以降の配布の Editor（`delete_document` 1・`empty_trash` 0）、Publisher、ウェブマスター、新規インストールのロールは変わらない。

## Idempotence and Recovery

どの段階も、中断したらブランチに origin/main を取り込み、`php -l` と `smoke.js` から流し直す。スモークの節は、使うロール・利用者・文書を初めと終わりに消すので、何度でも流せる。`use_udperms` を変える確かめは、終わったら 0 に戻してキャッシュを消す。手で確かめるときのロールは `DELETE FROM modx_user_roles WHERE id>3` で消してから入れ直す（既定の 1〜3 は消さない）。

M7b のマイグレーションは値を書き換えず、知らせを書くだけで、流し直しても同じ結果になる。もう一度試すときは、`modx_migrations` の行と、設定 `role_document_groups`・`_hide_configcheck_role_document_groups` を消してから流す。M7b を取り消すときは `bypassesDocumentGroups()` の 1 行を戻せば、ロールの値に触れていないので元の動きになる。

最後の PR がマージされて #1357 が閉じたら、実装と検証の完了を伝え、本人の確認のあとに `.agent/PLANS.md` の「完了処理プロトコル」に従う。

## Artifacts and Notes

- Issue: #1357
- 関連: #1404（M5）、#1397 の自己レビューの残り（M1）、#1394（#1405 でマージ済み。ルートの入口は済んだ）
- 正本: `assets/docs/permissions.md`。前の計画: `.agent/plans/archive/2026-11-10-docgroup-admin-bypass.md`（文書グループの判定を ManagerAPI に寄せた #1338。記録と比べる確かめ方の見本）
- M1: ブランチ `fix/1357-m1-private-flags`、PR #1407
- M2: ブランチ `refactor/1357-m2-permission-helpers`
- M3: ブランチ `refactor/1357-m3-document-operations`。表は `ManagerAPI::OPERATION_PERMISSIONS`、判定は `can()`。確認は、権限をスタブにした単体確認（php:7.4-cli。表の全項目で、`all` は 1 つ欠けると偽、`any` はどれか 1 つで真、未知の名前は例外、M2 のメソッドの動きは同じ）と、Docker（名前 `evo-m3check`）での入口の記録の前後比較（既定のロール 2 つとカスタムのロール 5 つ、ツリー・メニュー・一覧・文書の情報・編集画面・新規作成画面・ダッシュボード）
- M4: ブランチ `refactor/1357-m4-other-entries`。確認は、権限と DB をスタブにした単体確認（php:7.4-cli。追加した表の全項目で、権限があれば真・無関係の権限だけなら偽・未知の名前は例外、`canExecuteModule()` と `getExecutableModules()` が、制限なし・所属グループ・複数グループ・所属者のいないグループ・所属なし・管理者・`exec_module` なし・`use_udperms` 無効で期待どおり、M2・M3 のエレメントのメソッドの動きは同じ）と、Docker（名前 `evo-m4check`）での入口の記録の前後比較と、a=106 の右クリックのブラウザ操作（行ごとに「実行」が有効・無効に切り替わり、押すと実行できる）
- M6: ブランチ `refactor/1357-m6-permission-dependencies`（origin/main 2614cb348 から）。計画は 2026-12-07。既定のロールへの当て込みは、各版の SQL（今の `install/sql/default_settings.sql`・`default_settings_custom.sql`、`release-1.0.15J` の `install/sql/new_setvalues.sql`・`new_override.sql`、`release-1.0.22J`・`release-1.0.23J`・`release-1.2.6J` の `install/sql/default_settings.sql`・`default_settings_custom.sql`）を `git show <タグ>:<パス>` で取り出し、INSERT を列名ごとに読んで表を当てた（作業用のスクリプトはリポジトリの外。単体確認の (c) が同じことを今の SQL で確かめる）
- M7a: ブランチ `feat/1357-m7a-grant-scope`。確認は、スモークの節 2-10（本体の変更の前後）と、Docker での画面の確認（Publisher の選択肢、断る送信でプラグインのイベントが起きないこと、画面の目視、JS のエラーと PHP のログ）
- M7a〜M10 のブランチ名は Concrete Steps の各節。PR は作ったときにここに足す
- M0 の記録: 16,840 行（利用者×V0・V1 の入口と処理）。スクリプトと出力はリポジトリの外のジョブの一時ディレクトリに置いていたが、2026-12-07 の時点で残っていない（作り方は、この版の前の計画の Concrete Steps の M0。M6 は使わない）。観測された食い違いは Surprises のとおり。新しく見つかった食い違い: モジュールの実行のグループの判定が働いていなかった（#1408）、エレメントの管理（a=76）はエレメントの権限が無くても開く、新規作成の権限だけのロールは入口がすべて出るのに保存で断られる。

## Interfaces and Dependencies

- `ManagerAPI`（`manager()`）に足す公開のもの: M7a の `limitRolePermissions(array $permissions): array`・`canGrantRole(array $role): bool`・`canEditRole(array $role): bool`・`canManageUser(int $userId, ?int $roleId = null): bool`、M8 の `PROTECTED_ROLE_ID`・`isProtectedRole($roleId): bool`。M6 の `permissionDependencies()`・`normalizeRolePermissions()` はそのまま使う。
- 意味が変わる公開のもの（M7b）: `bypassesDocumentGroups()` と、それを使う `restrictsByDocumentGroups()`・`isAllowroot()`・`canPlaceAtRoot()`・`canAccessDocument()`、`DocumentParser::checkPermissions()`・`managerBypassesDocumentGroups()`。`save_role` を持ち管理者でない人についてだけ、結果が変わる。外部のコードが呼んでいても、名前と引数は変わらない。
- システム設定: `role_document_groups`（M7b のマイグレーションが書き、設定の確認が読む）と `_hide_configcheck_role_document_groups`。M6 の `role_permission_removals` とは別に持つ（外した権限ではないため）。
- プラグインのイベント（`OnBeforeUserFormSave`・`OnUserFormSave` など）の呼ぶ順と値は変えない。断る保存・削除では、どのイベントも呼ばない。ロールや利用者を DB に直接書く外部のコードには、M7a の制限は掛からない。
- 同梱の要素: Ditto・Wayfinder・DocManager は `documentAccessCondition()`・`isAdmin()` を通るので、M7b に追随する。QuickManager・ManagerManager のロールの ID の指定は変えない。WebLogin は M9 で説明だけ。
- DB: 列の追加・変更は無い。マイグレーションは M7b の 1 本。
- 依存するタスク: 無し。
