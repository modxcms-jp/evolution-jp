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
- [x] (2026-11-12) M1: 非公開の印を 1 回の更新で計算し直す（決定不要。#1397 の残り）。PR #1407（ブランチ `fix/1357-m1-private-flags`）。計画の確認を待つため develop/1.4 へのマージは保留
- [x] (2026-11-12) M2: 呼び出し元がそろっている権限の判定を ManagerAPI に寄せる（決定不要。動きは変えない）。ブランチ `refactor/1357-m2-permission-helpers`
- [x] (2026-11-12) M3: 文書の操作（移動・公開・削除・複製・編集・新規）の判定を 1 か所にし、入口をそろえる。ブランチ `refactor/1357-m3-document-operations`。表（`OPERATION_PERMISSIONS`）と `can()` を ManagerAPI に置き、M2 の `ELEMENT_PERMISSIONS` を取り込み、入口を表で出し分け、`DocAPI::can*Doc()` を消した。M0 の記録で取り直した結果は、差が 123 行で、すべて「M3 の変わる行」の行だった（既定のロール・ほかのロール・処理の行は差 0）。注記: 移動は、画面 a=51（`move`・`save`・`publish`）と処理 a=52（`move`・`edit`）の条件が、処理どうしでそろっていない（a=52 だけなら `move`・`edit` で通る）。a=51 から a=52 へ続けて通る経路の条件を合わせて表の `document.move` にしたので、4 つ要る。一覧の作成ボタンと QuickManager のカスタムの「new」ボタンを親ごとの `canCreateDocumentUnder()` にした追加の修正は、M0 の記録が一覧を id=0 と範囲の内の F だけで取るため、記録との差は 0 だった。範囲の外の親（104・105・108）を直接取り、範囲を絞った利用者で作成ボタンが出なくなり、範囲の内では出たままのこと、カスタムの「new」ボタンが範囲・文書グループの外の親とルートに置けないときに出なくなることを確かめた
- [x] (2026-11-12) M4: 文書以外の入口の食い違いをそろえる（モジュール・利用者・ロール・エレメント）。ブランチ `refactor/1357-m4-other-entries`。`canExecuteModule()`・`getExecutableModules()` を ManagerAPI に置き、実行（a=112。#1409 の判定と同じ意味）・メニュー・ダッシュボード・モジュール管理の一覧の「実行」を寄せた。表（`OPERATION_PERMISSIONS`）に `module.execute`・`role.edit`・`role.create`・`user.edit`・`user.create`・`user.delete`・`webuser.edit`・`webuser.create`・`webuser.delete`・`template.duplicate`・`tmplvar.duplicate` を足した。入口の変更は「M4 の変わる行」の表のとおり。Docker で変更前（28694ec59）と同じ DB・同じスクリプトで取り直し、差は 57 行で、すべて表の行だった。その後、「モジュールの管理」の入口を元の形（作成・編集できる人だけ）に戻した（Decision Log）ので、メニューの「モジュールの管理」の 8 行が消え、差は 49 行になる（取り直しはせず、コードを戻したことと単体確認で確かめた）。既定のロールの差は、ダッシュボードのエレメントのアイコンが投稿担当者に出るようになった点（表に書いた）。ただし、これはモジュールのグループの結びつき（`site_module_access`）が無い DB の場合で、結びつきがあると、webmaster や editor のメニューのモジュールの一覧も変わる（表の最初の 3 行）
- [x] (2026-11-12) M5: サイトのインポートの取り込み先と初期化を確かめる（#1404）。ブランチ `fix/1404-import-parent-check`。D8 のとおり、取り込み先は (a)（`importParentDeniedMessage()`。存在・文書グループ・範囲。ルートは `canUseRootAsParent()`）、初期化は (a)（`canResetSiteContent()`）。表に `site.import` を足した。確認は単体（権限・設定をスタブにして php:7.4-cli）と `php -l`。tester の結果: M4 の記録との差は a=95 の行だけで、すべて「M5 の変わる行」。直接 POST で、範囲の外・存在しない親・文書グループの届かない親が止まり、文書グループで絞られた利用者の初期化が止まり、管理者・ウェブマスターは変わらない。JS エラー 0。自己レビューの指摘で、メニューの入口を `can('site.import')` にし、親が整数として読めない POST（負の数・文字列・配列）はルートに読み替えず断るようにした
- [x] (2026-11-29) main の取り込み（1.3.0J の公開後。ブランチ `chore/merge-main-into-develop-1.4`）。main の #1590 で HTML インポート（a=95）を画面ごと廃止していたので、M5 の判定（`importParentDeniedMessage()`・`canResetSiteContent()`・表の `site.import`）は消した（#1417 も対象が無くなった）。main で右クリックメニューを `DocumentMenu::ITEMS` の表に寄せていたので、M3 の入口の判定は表の `operation`（`can()` に渡す名前）に移した。`DocAPI::can*Doc()` は main の新しい関数を残して消した。ログインの「ユーザー名:roleid=N」は main の #1821 で廃止したので、差し替えを保つ修正（`resolveMgrRole()`・`mgrForceRole`）は消した
- [x] (2026-12-07) M6: 権限の依存。ブランチ `refactor/1357-m6-permission-dependencies`（origin/main 2614cb348 から）。依存の表 `PERMISSION_DEPENDENCIES` と `permissionDependencies()`・`normalizeRolePermissions()` を ManagerAPI に置き、ロールの保存（処理でそろえ、外したものを `noticeDialog()` で知らせる）・ロールの編集画面（`data-requires` を読む JS。要る権限が外れると依存する権限を外して押せなくする。自動では付けない）・マイグレーション `20261207_140000_normalize_role_permission_dependencies`（外したロールと権限をシステムログと設定 `role_permission_removals` に残し、設定の確認で `role.edit` を持つ人に知らせる）の 3 か所を同じ表で「足さずに外す」にそろえた。確認: php:7.4-cli で単体確認 (a)〜(g)、検証環境で SQL のロールにマイグレーション（変わる 7 ロールが表のとおり、変わらないロールは同じ、再実行で不変）、新規インストールの既定のロールが不変、Playwright で画面の連動・保存・直接の POST・設定の確認の警告、1.0.0J・1.3.0J のフィクスチャからアップデーターで上げる（フィクスチャのロール 2 から `save_document`・`new_document`・`save_role` が外れる）。自己レビュー（高なし、中 2・低 9 を直した）。未決 D9・D10 と、画面で依存を自動で付けない向き・`new_*` → `edit_*` の辺は、PR（下書き）で本人に確かめる
- [x] (2026-12-07) M6b: 権限の意味の決め直し（本人の決定の D9 の (1)・(4) と D10 の (c)）。ブランチ `refactor/1357-m6b-permission-meaning`（M6 のブランチの上に積んだ）。移動を `move_document`・`save_document`（依存で `edit_document`）にし（a=51 と表の `document.move`）、モジュール管理（a=106）を `canManageElement('module')` にそろえた（実行の失敗の戻り先も、開けない人はダッシュボードへ）。古い Editor の入れ替わりを直すマイグレーション `20261207_135900`（M6 の正規化より前）と、`empty_trash` → `delete_document` の辺、辺を足した表で正規化する `20261207_150000` を足した。共通の処理は `EvoMigrationHelper::removeUnmetRolePermissions()`。確認: php:7.4-cli で単体確認、1.0.17J〜1.3.1J の既定のロール、検証環境で入れ替わりの Editor（配布の値のまま・変えたもの・M6 の正規化を記録済みのあと）、Playwright で移動・a=106・ロールの編集画面の連動・実行の失敗の戻り先、1.0.0J・1.3.0J のフィクスチャからアップデーター。自己レビュー（高なし、中 1・低 5 を直した）
- [ ] M7: `save_role` などアクセスの規則を変えられる権限の扱い
- [ ] M8: ロール ID 1 の特別扱い
- [ ] M9: 管理側と Web 側の利用者・グループ
- [ ] M10: 最終の突き合わせ（PHP 7.4・MySQL 5.7）と文書の仕上げ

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
- 一括の公開（`$canBatchPublish`）と、一覧のボタン「複製」（`DocAPI::canCopyDoc()` が `new`・`save`）、ツリーの「複製」は、元から処理の条件と同じだった。`DocAPI::can*Doc()` は、入口を表に切り替えると同梱のコードのどこからも呼ばれなくなったので、7 つとも消した（`canSaveDraft()` は権限の判定ではなく、定数 1 を返すだけで、これも呼ばれていないが、M3 の対象外として残した）。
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

- 2026-11-12 / M3（Claude）/ 決定（実装。動きの決め直しは含まない）: D1 の (b) の表は、ManagerAPI の private 定数 `OPERATION_PERMISSIONS`（操作の名前 → `['all' => [...]]`・`['any' => [...]]`）と、公開の `can(string $operation): bool`（知らない名前は `InvalidArgumentException`）にした。名前は `<対象>.<操作>`（`document.move` など）。入口が引く名前は、入口が実際に使う操作の単位だけを置く（編集 `document.edit`、保存 `document.save`、新規 `document.create`、複製 `document.duplicate`、移動 `document.move`、公開・非公開 `document.publish`、削除・元に戻す `document.delete`、エレメントの `element.<種類>.manage`・`.save`）。削除と元に戻すは処理の条件が同じなので 1 つにまとめた（分けると表が 2 か所になる。意味が分かれたら分ける）。M2 のメソッド（`canManageElement()`・`canOpenElementManager()`・`canSaveAnyElement()`）は、名前も戻り値も例外の文言も変えず、`ELEMENT_TYPES`（種類の一覧）と表を引く形にした（`ELEMENT_PERMISSIONS` は消した）。`DocAPI::can*Doc()` は、入口を表に切り替えると呼ぶ所が無くなったので、委ねる形にせず消した。`canCreateDocumentUnder()` は `can('document.create')` を見るので、メニュー・ダッシュボード・ツリー・一覧のルートの入口と QuickManager の追加ボタンは、D2 の (c) のとおり `new_document` と `save_document` の両方で出る。編集画面（a=27）を開く入口は `edit_document`（`document.edit`）のまま。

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

## Outcomes & Retrospective

## Context and Orientation

この計画で使う言葉:

- ロール: 管理ユーザーが 1 つ持つ、約 70 個の「できる・できない」の並び（`user_roles` の 1 行）。`hasPermission('xxx')` は、ログイン中の利用者のロールの `xxx` が 1 かを返す（`manager/includes/document.parser.class.inc.php:4156`、ヘルパーは `manager/includes/helpers.php:40`）。
- 入口: 操作を始める画面の部品（メニュー・ボタン・右クリックの項目・ダッシュボードのアイコン）。処理: 実際に変える部分（`manager/processors/`）と、画面を開く部分の先頭の確かめ（`manager/actions/` の先頭）。
- 文書グループ・許可するリソース・`use_udperms`・`isAdmin()`・`bypassesDocumentGroups()`: `assets/docs/permissions.md` が正。この計画では説明を繰り返さない。

正本は `assets/docs/permissions.md`（今の仕組み・判定の置き場所・残る課題の表）。第 1 段階（#1377）でこの文書を作った。各マイルストーンは、変えた判定をこの文書に反映する（SSOT）。

主なファイル:

- `manager/includes/extenders/ex_managerapi.php`: 判定の正（文書グループ・範囲・ルート・非公開の印）。この計画で権限の判定を足す場所
- `manager/includes/extenders/ex_docapi.php:625-671`（計画時）: `DocAPI::canSaveDoc()` などの文書の操作の権限（`evo()->doc`）。M3 で消した
- M6: `manager/actions/permission/mutate_role.dynamic.php`（ロールの編集画面。tpl は無い）、`manager/processors/permission/save_role.processor.php`（ロールの保存）、`manager/includes/config_check.inc.php`（設定の確認）、`manager/includes/migrations/`（マイグレーション）、既定のロールの値 `install/sql/default_settings.sql`・`default_settings_custom.sql`、列の定義 `install/sql/create_tables.sql` の `user_roles`
- 入口: `manager/frames/menu.php`・`manager/frames/tree.php`（右クリックの `item*()`）・`manager/actions/document/resources_list.static.php`（ボタン・右クリック・一括）・`manager/actions/document/document_data.static.php`・`manager/actions/document/mutate_content/action_buttons.php`・`manager/actions/main/welcome.static.php`・`manager/media/style/common/welcome.php`・`manager/actions/element/resources.static.php`・`manager/actions/permission/*_management.static.php`
- 処理: `manager/processors/document/*.php`・`manager/actions/document/move_document.dynamic.php`・`manager/processors/module/execute_module.processor.php`・`manager/processors/permission/save_user.*`・`manager/processors/permission/save_role.processor.php`
- 非公開の印: `ex_managerapi.php:777-879`。呼び出し元は `permissions.md` の「非公開の印」の節
- サイトのインポート: `manager/actions/tool/import_site.static.php`

DocumentParser への影響: M1 は `privateweb` の値を書く処理だけで、読む側（`prepareResponse()` の中の文書の取得とページキャッシュの読み込みの確認）は変えない。M7 で D4 の (b)・(c) を選ぶと、`managerBypassesDocumentGroups()`（同じく `prepareResponse()` の文書の取得・キャッシュの読み込みの確認と、取得の関数）の結果が変わる。ほかのマイルストーンは管理画面だけで、`executeParser()`・`parseDocumentSource()`・`postProcess()` には触れない。M6 は DocumentParser のコードに触れないが、マイグレーションで `edit_role` の無いロールの `save_role` を外すと、そのロールの利用者について `managerBypassesDocumentGroups()` の結果（`prepareResponse()` の文書の取得・キャッシュの読み込みの確認）が変わる（値が変わるだけ。M7 で定義を変える前の効き目）。

キャッシュ: M6 のロールの値は、管理画面のリクエストごとに `refreshMgrPermissions()` が DB から読み直すので、キャッシュのファイルは関わらない。設定の確認が読む `role_permission_removals` はシステム設定のキャッシュに入るが、マイグレーションのあとはインストーラ・`php evo migrate` がキャッシュを消す（`migrations.md`）。M1 は印の値そのものは変えないので、ページキャッシュの消し方は今のまま（Web 側のグループ管理と文書グループの削除が消す）。M7 で公開側の見え方が変わる場合は、`disable_cache_at_login`（既定 1）が 0 のサイトで管理者の出力がページキャッシュに入る既知の課題（`core-issues.md`「公開側の文書の取得で、Web 側の非公開の扱いが関数ごとに違う」）を広げないことを確かめる。

前提: 対象のマイルストーンは 1.4。PR の base は main（2026-11-29 に `develop/1.4` を main に入れ、main で 1.4 を開発している。`.claude/skills/exec-plan-runner/SKILL.md` の「次の版のまとめ用ブランチ」。M5 までの記述にある `develop/1.4` は、その時点の記録）。#1394（ルートでの新規作成の入口）は #1405 でマージ済みで、ツリー（`tree.php`）と文書一覧（`resources_list.static.php`）のルートの入口は `canCreateDocumentUnder(0)` に寄せ終わった。ルートに置けて範囲にもルートが入るかの判定は `ManagerAPI::canUseRootAsParent()` に 1 つにした。

非対象: 公開側の取得の関数ごとの `privateweb` の扱いの違い（`core-issues.md` の課題。D4 の結果を受けて別に扱う）。ファイルブラウザーの守る場所（`PathGuard`）の権限の表。権限の数を減らす・名前を変えること（D3 で必要になったら別に決める）。

## Plan of Work

進め方は「記録 → 動きを変えない寄せ集め → 決めたことに沿ってそろえる → 作りの見直し」。1 マイルストーン＝1 PR（base は main。M5 までは `develop/1.4`）。決定待ちのマイルストーンは、その決定が出るまで着手しない。M1・M2 は決定を待たずに進められる。

第 2 段階:

- M0（PR なし）: 既定のロールとカスタムのロール、所属のある・ない利用者で、入口と処理の結果を記録する。以後のマイルストーンは、この記録との差が「期待した行だけ」であることで確かめる。
- M1（決定不要）: 非公開の印の計算を 1 回の UPDATE にする（Decision Log の最初の項）。`$docid` は `(int)` にそろえ、0 以下は全件（今の意味）、`setMgrDocsAsPrivate()` にも `DISTINCT` 相当を入れる。印の値は今と同じで、計算の途中の状態が見えなくなるだけ。
- M2（決定不要。動きは変えない）: 呼び出し元の条件が一致している判定だけを、意味の名前の ManagerAPI のメソッドに寄せる。対象は、`isAdmin()` の書き写し 2 か所、文書グループの衝突の知らせの条件 2 か所、エレメントの種類ごとの「管理を開けるか」（`new_X` または `edit_X`。`resources.static.php` のタブと右クリック、メニュー）と「どれかを保存できるか」（カテゴリの削除と `resources.static.php:264-268`）、`checkPermissions()` の前の重ねた `use_udperms == 1`（設定が 0・1 のとき結果が同じことを確かめてから外す）。食い違っている呼び出し元（ダッシュボードのエレメントのアイコンなど）は M2 では触らず、M4 に回す。
- M3（D1・D2）: 文書の操作の権限の組み合わせを 1 か所にし（D1 の形）、入口と処理を D2 で決めた向きにそろえる。`DocAPI` の `can*Doc()` は、ManagerAPI に委ねる形にするか、使われていないものを消す（外部のコードが `evo()->doc->can*Doc()` を呼ぶ可能性は低いが、消すなら PR に書く）。
- M4（D1・D2）: 文書以外の入口をそろえる。モジュール（メニューの判定を実行の処理と同じ `isAdmin()` とグループの判定に。D2 の補足）、Web ユーザーの一覧の右クリック、ロール・ユーザー・Web ユーザーの管理の入口、ダッシュボードのエレメント、TV の複製。
- M5（D8）: サイトのインポートの取り込み先の親と初期化。

第 3 段階:

- M6（D3・D6）: 依存の表、ロールの保存での正規化、ロールの編集画面での連動、既存のロールのマイグレーション（D6 の方法）。中身は下の「M6 の進め方」。
- M6b（D9・D10。2026-12-07 に本人が決めた D9 の (1)・(4) と D10 の (c)）: 移動から `publish_document` を外す（`document.move` と a=51 の先頭の確かめを、`move_document`・`save_document`、依存で `edit_document` にそろえる）、モジュール管理（a=106）を `canManageElement('module')` にそろえる、古い Editor の入れ替わりを直すマイグレーション（`20261207_135900_fix_shifted_editor_role_permissions`。`20261207_140000` より前に流れる名前にした。依存の表に `empty_trash` → `delete_document` を足すと、`20261207_140000` が表の全体で正規化するので、入れ替わった Editor の `empty_trash` が先に外れて直せなくなるため）、依存の表への `empty_trash` → `delete_document` の追加、辺を足した表で正規化し直すマイグレーション（`20261207_150000_normalize_role_permission_dependencies_empty_trash`。M6 の `20261207_140000` は記録済みのサイトでは流れ直さない）。全ロールを回してログへ書く処理は `EvoMigrationHelper::removeUnmetRolePermissions()` に寄せ、2 本のマイグレーションが呼ぶ（設定への書き方は各マイグレーションが決める。`20261207_140000` は置き換え、`20261207_150000` は前の回の一覧に足して、隠す印を消す）。D9 の (2)・(3) は今のまま（変えない）。中身は下の「M6b の進め方」。
- M7（D4・D6）: 権限を渡す操作の制限（ロールの保存・利用者の保存）、`bypassesDocumentGroups()` の定義の見直し、`settings` での `use_udperms` の切り替えの扱い、マイグレーション。
- M8（D7）: ロール ID 1 の扱いを 1 つのメソッド（または列）に集める。
- M9（D5）: (a) なら `permissions.md` の Web 側の節と `allow_mgr2web` の説明を整えるだけ。(b)・(c) なら別の ExecPlan に分ける旨を記録して閉じる。
- M10: PHP 7.4・MySQL 5.7 での確認と、`permissions.md`・`architecture.md`・`core-issues.md` の仕上げ。

マイグレーションを伴うマイルストーン（M6・M7・D4 (c)・D7 (c)）は、`assets/docs/migrations.md` に従い、`php evo make:migration` で作る。各 PR は、変えた判定を `permissions.md` の該当の節と「分かっている課題」の表に反映する。

### M6 の進め方

M6 は「権限 A を持つには権限 B が要る」という依存の表を 1 つ持ち、ロールの値がいつもこの表に合うようにする。表に合わない組み合わせ（例: 保存できるのに編集できない）は、どの入口でも「足さずに外す」向きでそろえる（D6 (c)）。処理の条件（`OPERATION_PERMISSIONS` や各処理の先頭の確かめ）は変えない（D9 は M6b）。

#### M6 の依存の表

「権限 → 直接要る権限」。先の先はたどる（`publish_document` は `save_document` を、`save_document` は `edit_document` を要るので、`publish_document` を持つには 3 つ要る）。根拠の行番号は origin/main 2614cb348。

| 権限 | 直接要る権限 | 根拠（その権限が今許すこと） |
| --- | --- | --- |
| `save_document` | `edit_document` | D3 の基本の向き。保存の処理（`save_resource.processor.php:6`）は `save_document` だけを見るので、今は `edit_document` の無いロールも、文書名のクリック（`view_document` で開く）から編集画面を開いて保存できる（Surprises の M3 の項）。これが無くなる |
| `publish_document` | `save_document` | 公開・非公開の処理はすべて `save_document` も求める（Surprises の M6 の項）。外しても減ることは無い |
| `move_document` | `save_document` | 移動の画面 a=51（`move_document.dynamic.php:5`）が `save_document` を求める。減るのは a=52 への直接の POST だけ |
| `delete_document` | `edit_document` | D3 の基本の向き。削除・元に戻す（`delete_content.processor.php:6`・`undelete_content.processor.php:5`・`batch_content.processor.php:15`）は `delete_document` だけで通る。`edit_document` の無いロールの削除が無くなる |
| `new_document` | `edit_document` | 作ったものを直す権限を要る（エレメントと同じ向き）。新規の保存は `save_document` も要る（`save_resource.processor.php:6,334`）ので、新たに減るのは、`new_document` だけで開ける新規の画面（a=4・72。`mutate_content/functions.php:534`）だけ |
| `new_template`・`save_template`・`delete_template` | `edit_template` | エレメント 5 種で同じ形（TV はテンプレートの権限）。`save_*`・`delete_*` は D3 の基本の向き。既存の保存のボタンは編集の画面にあり、削除のボタンも編集の画面にある（`mutate_templates.dynamic.php:62` など）。`new_*` は、複製（`duplicate_element.processor.php:12`。複製はテンプレート・スニペット・チャンク・プラグイン・モジュールが `new_*`、TV が `edit_template`）のあと必ず編集の画面へ移り（`EvoElementTypes::duplicatedUrl()`、`element_types.class.inc.php:168-173`）、新規の保存も「保存のあと」で続けて編集を選ぶと編集の画面へ移る（`EvoFormFlow::redirectAfterSave()`）ので、`edit_*` が無いと作ったものを開けずにエラー 3 になる。新たに減るのは「`edit_*` の無いロールの複製」と、モジュール管理（a=106）の右クリックの削除（`delete_module` だけで有効。`modules.static.php:44`）と、ファイル管理で `assets/templates` などを書き換えること（`save_*` が守る場所を決める。Surprises の M6 の項） |
| `new_snippet`・`save_snippet`・`delete_snippet` | `edit_snippet` | 同上 |
| `new_chunk`・`save_chunk`・`delete_chunk` | `edit_chunk` | 同上 |
| `new_plugin`・`save_plugin`・`delete_plugin` | `edit_plugin` | 同上。`save_plugin` はプラグインの並び（`mutate_plugin_priority.dynamic.php:5`）と設定の確認の TemplateSwitcher の無効化（`config_check.inc.php:140`）も許すが、設定の確認の警告は `edit_plugin` で出す（`config_check.inc.php:123`） |
| `new_module`・`save_module`・`delete_module` | `edit_module` | 同上 |
| `new_user`・`save_user`・`delete_user` | `edit_user` | ユーザーの一覧 a=75（`user_management.static.php:6`）と編集の画面 a=12（`mutate_user/functions.php:65`）が `edit_user` を求め、新規・保存・削除の入口はその中にある。減るのは URL を直接開く・直接 POST するだけ |
| `new_web_user`・`save_web_user`・`delete_web_user` | `edit_web_user` | 同上（`web_user_management.static.php:6`・`mutate_web_user.dynamic.php:15`） |
| `new_role`・`save_role`・`delete_role` | `edit_role` | 同上（`role_management.static.php:6`・`mutate_role.dynamic.php` の a=35）。ただし `save_role` は `bypassesDocumentGroups()` の効き目も持つ（Surprises の M6 の項） |
| `delete_eventlog` | `view_eventlog` | 削除はイベントログの画面の中だけ（`eventlog.dynamic.php:5` で `view_eventlog` を確かめたあとの `:13`・`:76`）。減ることは無い |
| `save_password` | `change_password` | パスワードの変更の画面（`mutate_password.dynamic.php:6`）とプロフィール（`mutate_user_pf.dynamic.php:6`、保存は `save_user.functions.php:17-19`）が `change_password` を求める。減るのは保存の処理（`save_password.processor.php:5`）への直接の POST だけ |

依存させない権限: `frames`・`home`・`logout`・`action_ok`・`error_dialog`・`about`・`credits`・`view_document`（画面でオンに固定）、`edit_*`（開く権限そのもの）、`empty_trash`（未決 D10 は M6b で依存させた。`delete_document` を要る）、`view_unpublished`・`view_schedule`・`empty_cache`（見る・キャッシュの更新で、書き換える対象を持たない）、`exec_module`（実行は編集と別の操作）、`access_permissions`・`web_access_permissions`（開くのと書き換えるのが同じ 1 つの権限）、`settings`・`logs`・`bk_manager`・`export_static`・`remove_locks`・`help`（それぞれ 1 つで完結する画面）、`file_manager`・`file_upload`（別の場所の権限。Surprises の M6 の項）、`edit_parser`・`save_parser`（どのコードも読まず、保存で 0）、`manage_metatags`・`edit_doc_metatags`（上げたサイトにだけ残る列。どのコードも読まない）。

#### 既定のロールへの当て込み

上の表を、配布した既定のロールの値に当てた（作業用のスクリプトで、各版の SQL の INSERT を列名ごとに読み、表で外れる権限を数えた）。

| ロール（出どころ） | 外れる権限 |
| --- | --- |
| 1 管理者・2 ウェブマスター・3 投稿担当者（今の `default_settings.sql`・`default_settings_custom.sql`） | なし |
| 古い Editor・Publisher（1.0.15J・1.0.22J・1.0.23J・1.2.6J の `default_settings.sql`。Editor は `delete_document` 0・`empty_trash` 1 の入れ替わりのある版を含む） | なし |
| 古いウェブマスター・投稿担当者（1.0.15J・1.0.22J・1.2.6J の `default_settings_custom.sql`。1.2.6J の投稿担当者は、ずれたままの値） | ずれたままの投稿担当者だけ `delete_user`・`delete_snippet`・`new_chunk`・`delete_chunk`・`save_module`。ずれた値のままの行は `20261031_093958_fix_shifted_role3_permissions` が先に直すので、残るのは利用者が 18 の値のどれかを変えた行だけ |
| アップグレードのフィクスチャのロール 1 | なし |
| アップグレードのフィクスチャのロール 2（Editor） | `new_document`・`save_document`・`save_role` |

表に `empty_trash` → `delete_document` を入れると、入れ替わりのある古い Editor から `empty_trash` が外れる（既定のロールが変わる）ので入れていない（未決 D10。M6b で足した）。

#### 作りの要点

- ManagerAPI（`manager/includes/extenders/ex_managerapi.php`）: private 定数 `PERMISSION_DEPENDENCIES`（上の表。`'save_document' => ['edit_document']` の形）を `OPERATION_PERMISSIONS` の隣に置く。公開のメソッドを 2 つ足す。`permissionDependencies(): array`（表をそのまま返す。ロールの編集画面が `data-requires` 属性を作るのに使う）と、`normalizeRolePermissions(array $permissions): array`（`['permissions' => そろえた配列, 'removed' => 外した権限名の配列]` を返す。表にある権限で、値が 1 なのに要る権限のどれかが 1 でない（無いキーも 1 でないとみなす）ものを 0 にし、変わらなくなるまで繰り返す。表に無いキー（`name`・`description` など）は触らない。`removed` は表の順に並べる。DB には触れない）。既存の `can()`・`OPERATION_PERMISSIONS` は変えない。
- ロールの保存（`manager/processors/permission/save_role.processor.php`）: `$fields` を組んだあと、DB に書く前に `normalizeRolePermissions()` を通す（画面の値を信じない）。外した権限があれば、`manager()->noticeDialog()` で次の画面に出す（文言は言語ファイルの `notice_*`。権限名は `hsc()` して差し込む）。
- ロールの編集画面（`manager/actions/permission/mutate_role.dynamic.php`）: `render_form()` がチェックボックスに `data-permission` と、要る権限があれば `data-requires`（空白区切り）を付ける。例: `<input name="save_documentcheck" class="click" type="checkbox" data-permission="save_document" data-requires="edit_document" checked>`。JS（Vanilla。`Evo.ready`）は、チェックが変わるたびに隠し欄の値（1・0）をそろえ、`data-requires` の権限のどれかのチェックが外れている権限を、チェックを外して `disabled` にし、全部付いていれば `disabled` を外す（変わらなくなるまで繰り返す）。画面を開いたときにも 1 回そろえる。「Select all」は、固定のもの以外のすべてのチェックを付ける・外すのあとで同じ処理を通す（今は `:not(:disabled)` だけを付けるので、依存で押せない権限が付かない）。`eval()` で隠し欄を探す `changestate()` は、この処理に置き換える。押せない理由は、「Select all」の近くに 1 行の説明（言語ファイル）を置き、押せないチェックボックスの `title` に要る権限の表示名（同じ画面のラベルの文字）を入れる。
- マイグレーション（`php evo make:migration normalize_role_permission_dependencies` で作る）: `user_roles` が無ければ何もしない。全ロールを id の順に読み、`manager()->normalizeRolePermissions()` で外れる権限があるロールだけ、その列を 0 にする UPDATE（列名は表の定数、id は `(int)`）。外したロールがあれば、補助の `log()` に警告（type 2）で `['roles' => [['id' => …, 'name' => …, 'removed' => [...]], …]]` を残し、`saveSetting('role_permission_removals', json_encode(同じ一覧))` で設定に残す。外したものが無ければ何も書かない（流し直しても、前の回の設定を消さない）。値を問わず決まりどおりに当てる（ロール 1 も同じ。既定のロールは外れない）。`migrations.md` の「利用者の設定を上書きしない」の例外として、ファイルの docblock に migrations.md の該当の項への参照と #1357 を書く（計画の中だけの記号 D6 は書かない）。
- 設定の確認（`manager/includes/config_check.inc.php`）: `role_permission_removals` が空でなく、`_hide_configcheck_role_permission_removals` が無く、`manager()->can('role.edit')` のとき、警告を出す。中身は、ロールごとに編集画面へのリンク（`index.php?a=35&id=<id>`）と名前と外した権限名。名前は利用者の値なので、`parseText()` に渡す文言へは `hsc_for_tpl()` で差し込む（`configcheck_retired_files` の形）。`settings` の権限があれば既存の「次からこの警告を表示しない」のリンク（`configcheck_hide_warning`）を足す（`config-check.js` は変えない）。
- 文書: `permissions.md`（ロールの節の「権限どうしの関係（階層・依存）は持たない」を書き換え、判定の置き場所に「権限の依存（PERMISSION_DEPENDENCIES）」の節を足す。表の中身は写さず、表が正であること、保存・画面・マイグレーションの 3 か所が同じ表を読むこと、向きは「足さずに外す」こと、表に辺を足したら正規化のマイグレーションをもう 1 本足すことを書く。既定のロールが表に合うこと。分かっている課題の「編集画面（a=27）を開く入口が `edit_document` を見ない」の行は、保存が `edit_document` を要るようになった点を書き直し、D9 の (3) に回すことを書く）、`migrations.md`（「利用者の設定を上書きしない」に例外を書き足す）、`deprecations.md`（「1.4 で消した・変えたもの」に「ロールの権限の依存」。アップグレードで外れる組み合わせと、設定の確認での知らせ。警告: なし）、`method-index.md`（「権限を確かめる」に `normalizeRolePermissions()`）。

## Concrete Steps

作業ディレクトリは、各マイルストーンのブランチの作業ツリー（段階ごとのブランチは、Issue に紐づけずに `git switch -c <ブランチ名> origin/main` で作る。紐づけたブランチの PR はマージで Issue を閉じるため。M5 までは `origin/develop/1.4` から作った。#1404 は M5 で `gh issue develop 1404 --base develop/1.4`）。コンテナの操作はホストから `docker compose -p evo-validate exec app ...`（`adaptive-validation-runner` スキルの `references/environment.md`）。

M0: 修正前の記録

1. 検証環境を `adaptive-validation-runner` の手順で `develop/1.4` に立て、`.github/validation/smoke.js` が全 PASS することを確かめる。
2. ロールを用意する。既定の 1・2・3 に加え、カスタムのロールを管理画面（a=38）で作る: `R_mv`（3 から `publish_document` を外す）、`R_pub`（`publish_document` だけ）、`R_del`（`delete_document` だけ）、`R_new`（`new_document` だけ）、`R_noedit`（3 から `edit_document` を外す）、`R_saverole`（3 に `edit_role`・`save_role`）、`R_saveuser`（3 に `edit_user`・`save_user`）、`R_chunk`（`new_chunk`・`edit_chunk`・`save_chunk`）、`R_webuser`（`edit_web_user`・`delete_web_user`）、`R_roledel`（`delete_role` だけ）、`R_mod`（`exec_module` だけ）、`R_import`（3 に `import_static`）。ロールの編集画面でオンに固定の 8 個は全ロールで 1。
3. 利用者を用意する: `admin`（ロール 1）、`webmaster`（2、所属なし）、`editor`（3、管理側のユーザーグループ G1 に所属）、`editor0`（3、所属なし）、カスタムのロールごとに 1 人（所属なし。`R_saverole`・`R_saveuser`・`R_mod` は G1 所属の人も）。`R_import` の利用者は「許可するリソース」をフォルダ F に絞った人も作る。
4. データ: フォルダ F とその子、文書グループ D1（G1 に結びつける）・D2（G1 以外のグループ G2 に結びつける）、D1・D2 をそれぞれ付けた文書、モジュール X1（グループの制限なし）・X2（G1 に制限）・X3（所属者の無いグループ G3 に制限）。設定は V0（`use_udperms=0`、既定）と V1（`use_udperms=1`）の 2 通り。
5. 記録のスクリプトを作業用ディレクトリ（リポジトリの外）に置き、`.github/validation/lib.js` のログインのヘルパーで各利用者×V0・V1 について次を取って TSV に残す。入口: メニュー（a=1&f=menu）の項目、ツリーの右クリックの項目（`tree.php` の出力）、一覧 a=120（F と 0）のボタン・右クリック・一括のボタン、文書の情報 a=3 のボタン、編集画面 a=27 のボタン、ダッシュボード a=2 のアイコン、エレメントの管理 a=76 のタブ、ユーザー a=75・Web ユーザー a=99・ロール a=86・モジュール a=106 の一覧の表示と右クリック。処理: a=51・52・61・62・6・63・94・121（各 op）・112（M1〜M3）の応答（成功・エラー 3・`access_permission_denied` など）。処理を試した文書は、毎回 DB のダンプから戻す（`php evo db:export` / `db:import`）。
6. あわせて、Surprises の要確認を確かめる: 利用者の保存の処理が、付けるロールを保存する人の権限の範囲で確かめるか（M0 では記録だけ。そろえるのは M7）。

期待: Surprises の食い違いが、表のとおりに観測される（例: `R_mv` はツリーと一覧のボタンに「移動」が出て、押すと a=51 がエラー 3。`R_pub` は右クリックに「公開」が出て、a=61 がエラー 3。`R_del` は右クリックの「削除」で a=6 が通り、一覧のボタンには「削除」が出ない）。既定のロールの利用者は、どの入口でも出た項目が通る。

M1: 非公開の印

1. 編集: `ex_managerapi.php` の `setMgrDocsAsPrivate()`・`setWebDocsAsPrivate()`。結びつきの一覧への LEFT JOIN の 1 文の UPDATE にする（Decision Log の 2026-11-12 の項）。`$docid` は `(int)` にし、0 以下は全件。戻り値は Decision Log のとおり。
2. 確認のコマンド（前後で同じになること）:
   docker compose -p evo-validate exec app php evo db:query "SELECT id, privatemgr, privateweb FROM evo_site_content ORDER BY id"
   を、グループ管理での結びつきの追加・削除、文書グループの削除、文書の保存（V1）、QuickManager の保存、マイグレーション `20261111_120000_delete_orphan_document_group_rows` の再実行のそれぞれの後に取り、M0 の同じ操作の後の結果と一致すること（表のプレフィックスは環境に合わせる）。
3. 間が無くなったことの確認: 文書を約 2 万件にして（`php evo` かSQL で複製）、片方のシェルで全件の計算（Web 側のグループ管理で結びつきを付け外し）を繰り返し、もう片方で `SELECT COUNT(*) … WHERE privateweb=1` を回し続ける。修正前は計算の途中で件数が 0 に落ちる回が出て、修正後は一度も落ちない。人工的に処理を止めず、件数を増やして遅くした実際の条件で見る（スキルの Workflow 4 の 5）。
4. MariaDB の general log で、1 回の計算の UPDATE が印ごとに 1 文であることを確かめる。

M2: そろっている判定を寄せる

1. 編集: `ex_managerapi.php` に意味の名前のメソッドを足す（例: `canManageElement($type)`・`canSaveAnyElement()`・`documentGroupCollision()`。名前は実装時に決め、docblock に使う場所を書く）。呼び出し元: `mutate_content/functions.php:296`・`dm_backend.class.php:350` を `isAdmin()` に、`mutate_content.dynamic.php:107-113`・`mutate_draft.dynamic.php:110-114` を衝突のメソッドに（今の式が使う `$permissions_yes`・`$permissions_no` のグローバルが、`documentGroupAccess()` の `yes`・`no` と同じ値であることを先に確かめる。要確認）、`resources.static.php` のタブと右クリックの組み合わせと `menu.php:272-275` をエレメントのメソッドに、`delete_category.processor.php:5-11` と `resources.static.php:263-269` を保存のメソッドに、`save_resource.processor.php:452,478,487` の重ねた `use_udperms` を外す（移動の処理の分は #1394 で `parentChangeDeniedMessage()` に寄せて消えた）。
2. 確認: M0 の記録を取り直し、M0 と差が 0 であること（V0・V1、全利用者）。
3. `permissions.md` の「判定の置き場所」に足したメソッドを書く。

M3〜M5: 決定が出たら、Decision Log の結論に合わせて手順を書き足す。共通の手順は、(1) 決めた組み合わせを Validation の表に「変わる行」として書く、(2) 実装、(3) M0 の記録を取り直し、M0 との差が表の「変わる行」だけであること、(4) `permissions.md` の反映。M3 の対象の入口と処理は Surprises の文書の操作の 6 項目、M4 は文書以外の 5 項目、M5 は `import_site.static.php` の `run()`（親の確認は、#1394 で足したルートの判定（`canUseRootAsParent()`）の分岐の隣に置き、初期化の削除より前に止める）。M3 の手順には次の 2 つも含める: M2 で足した `ELEMENT_PERMISSIONS`（エレメントの種類 → new・edit・save の権限名）を、操作から必要な権限を引く表に取り込む。表は「どれか 1 つ」（OR）と「全部」（AND）の両方を表せるようにする（エレメントの管理は new または edit の OR、文書の移動は move・save・publish などの AND）。

M6: 権限の依存（Plan of Work の「M6 の進め方」が中身の正。ここは手順と確かめ方）

M0 の記録は残っていない（Surprises）ので、M6 の確かめは、単体確認と、検証環境で作るロールで完結させる。コンテナは `adaptive-validation-runner` の手順で立て、`.github/validation/smoke.js` が全 PASS することを先に確かめる。表の接頭辞は環境に合わせる（下では `modx_`）。

1. ブランチ: `refactor/1357-m6-permission-dependencies`（origin/main 2614cb348 から作成済み）。着手の前に `git merge-tree --write-tree HEAD origin/main` で main との衝突が無いことを確かめ、遅れていれば origin/main を取り込む。
2. ManagerAPI: `ex_managerapi.php` に `PERMISSION_DEPENDENCIES`・`permissionDependencies()`・`normalizeRolePermissions()` を足す（docblock に、使う場所（保存の処理・ロールの編集画面・マイグレーション）と「足さずに外す」向きを書く）。確認:
   docker compose -p evo-validate exec app php -l manager/includes/extenders/ex_managerapi.php
   期待: `No syntax errors detected`
3. 単体確認（php:7.4-cli。作業用ディレクトリのスクリプト。M3・M4 と同じく、`ex_managerapi.php` は先頭の `$this->manager = new ManagerAPI` のため、小さなクラスのメソッドの中で include し、`hasPermission()` などのヘルパーはスタブにする）:
   docker run --rm -v "$PWD":/app -v <作業用ディレクトリ>:/work -w /app php:7.4-cli php /work/m6-unit.php
   確かめること: (a) 表のすべての権限名が `install/sql/create_tables.sql` の `user_roles` の列にある。(b) 表に循環が無い（たどって 3 段を超えない）。(c) 今の `default_settings.sql`・`default_settings_custom.sql` のロールの値（INSERT を列名ごとに読む）を通すと `removed` が空。(d) 「M6 の変わる行」の上の表のロール（`R_pub` など）の値を通すと、`removed` が表のとおり。(e) 1 度そろえた値をもう 1 度通すと `removed` が空（冪等）。(f) すべて 1・すべて 0 は変わらない。(g) `name`・`description` など表に無いキーは同じ値のまま。期待: すべて PASS。
4. ロールの保存: `save_role.processor.php` で正規化と `noticeDialog()`。言語ファイル（`manager/includes/lang/japanese-utf8.inc.php`・`english.inc.php`）に `notice_role_permissions_removed` を足す（`ui-wording.md`）。確認は 6 で画面と一緒に行う。
5. ロールの編集画面: `mutate_role.dynamic.php` の `render_form()` に `data-permission`・`data-requires`、JS の差し替え、説明の 1 行（言語ファイルの `role_permission_requires_note`）。確認:
   docker compose -p evo-validate exec app php -l manager/actions/permission/mutate_role.dynamic.php
6. 画面と保存の確認（Playwright。`.github/validation/lib.js` のログインのヘルパーで admin。作業用ディレクトリのスクリプト）:
   - a=35&id=3（投稿担当者）を開き、「リソースの編集」（`edit_document`）のチェックを外す。期待: 「リソースの保存」「公開」「移動」「削除」「作成」のチェックが外れて押せなくなり、隠し欄（`name="save_document"` など）が 0。もう 1 度付けると、押せるようになるがチェックは外れたまま。「リソースの保存」を付けると「公開」「移動」が押せるようになる。
   - 「Select all」を付けると全部が付き、外すと固定の 8 個のほかは外れ、`edit_*` を要る権限は押せなくなる。
   - 保存（a=36）して `php evo db:query "SELECT edit_document, save_document, publish_document, move_document, delete_document, new_document FROM modx_user_roles WHERE id=3"` が画面のとおり。保存のあと元の値に戻しておく（もう 1 度画面で付けて保存）。
   - 直接の POST（画面の CSRF を使い、`page.request.post()` で a=36 に `mode=edit`・`id=<確認用のロール>`・`save_document=1`・`edit_document=0` などを送る）。期待: DB の `save_document` が 0、次の画面でダイアログに `save_document` が出る。
   - ブラウザのコンソールのエラー 0。
7. マイグレーション: `docker compose -p evo-validate exec app php evo make:migration normalize_role_permission_dependencies` で作り、中身を書く（docblock に `migrations.md` の例外であることと #1357 を書く。計画の中だけの記号は書かない）。確認（検証環境は新規インストールなので、新しいマイグレーションは適用済みとして記録されていない状態から流す）:
   - 確かめるロールを SQL で入れる: `php evo db:query "INSERT INTO modx_user_roles (name, frames, home, view_document, …) VALUES ('R_pub', …)"` の形で、「M6 の変わる行」の上の表のロールと、変わらないロール（`R_mv`・`R_chunk`・`R_webuser`・`R_mod`）を入れる。既定のロール（1・2・3）の行は `php evo db:query "SELECT * FROM modx_user_roles WHERE id<=3"` で控えておく。
   - `docker compose -p evo-validate exec app php evo migrate` → 期待: 新しいマイグレーションが 1 本だけ適用される。
   - `php evo db:query "SELECT id, name, <表の権限> FROM modx_user_roles ORDER BY id"` → 期待: 「M6 の変わる行」の上の表のとおり外れ、変わらないロールと既定のロール（控えと比べる）は同じ。
   - `php evo log:search "Removed role permissions" --limit=5` → 期待: 1 件。外したロールの id・名前・権限が context にある。`php evo config:show role_permission_removals` → 期待: 同じ一覧の JSON。
   - もう 1 度 `php evo migrate` → 期待: 適用するものが無い。`php evo migrate:status` で 1 回だけ記録。記録の行を `php evo db:query "DELETE FROM modx_migrations WHERE id='<新しいマイグレーションの id>'"` で消してもう 1 度流すと、ロールの値・設定は変わらず、ログも増えない（冪等）。
   - ダッシュボード（a=2）: admin で警告が出て、ロール名のリンクが a=35 の各ロールを開く。「次からこの警告を表示しない」を押すと、次から出ない。`edit_role` の無い利用者（投稿担当者）には出ない。ロール名に `[*pagetitle*]` や `<b>` を入れたロールでも、そのまま文字として出る。
8. 既定のロールで変わらないこと: 新規インストールの直後（`setup-site.js` のまま）に、記録の行を消して `php evo migrate` を流し、`SELECT * FROM modx_user_roles` が前後で同じ・ログに `Removed role permissions` が無い・`role_permission_removals` の設定が無いこと。
9. アップグレード: `.github/validation/upgrade-fixture.js` で 1.0.0J と 1.3.0J のフィクスチャを作って流し込み、アップデーターで上げる（`references/upgrade-fixtures.md`）。期待: ロール 2（Editor）から `new_document`・`save_document`・`save_role` が外れ、ロール 1 は変わらない。システムログに 1 件、ダッシュボードに警告。`snapshot`・`diff` の差は今までと同じ（M6 は列を変えない）。
10. 文書: `permissions.md`・`migrations.md`・`deprecations.md`・`method-index.md`（Plan of Work の「作りの要点」の最後の項）。`doc-maintainer` の手順（`/doc-audit`）を通す。
11. 自己レビューと PR（base は main。タイトル案 `feat(permission): 権限の依存をそろえる（#1357 の M6）`）。本文に、アップグレードで外れる組み合わせ（「M6 の変わる行」）と、D9・D10 を M6b に回したことを書く。

推奨のコミット単位（M6）: `feat(permission): 権限の依存の表を ManagerAPI に置き、ロールの保存でそろえる`（手順 2・4）、`feat(permission): ロールの編集画面で権限の依存を連動させる`（手順 5）、`feat(migration): 依存に合わないロールの権限を外し、ログと設定の確認で知らせる`（手順 7 と設定の確認・言語ファイル）、`docs(permissions): 権限の依存とアップグレードで外す決まりを書く`（手順 10）。

M6b: 権限の意味の決め直し（Plan of Work の M6b が中身の正。ここは手順と確かめ方。ブランチ `refactor/1357-m6b-permission-meaning`。M6 のブランチ `refactor/1357-m6-permission-dependencies`（PR #2117）の上に積む）

1. 移動: `manager/actions/document/move_document.dynamic.php` の先頭の確かめから `publish_document` を外す。`ex_managerapi.php` の `OPERATION_PERMISSIONS` の `document.move` を `move_document`・`save_document`・`edit_document` にする。入口（ツリー・文書一覧・文書の情報・編集画面のボタン・右クリック）は表（`can('document.move')`・`DocumentMenu::ITEMS`）を引くので追随する。ツリーの JS に `permpub` を見て移動を隠す処理が残っていないことを `grep -rn "permpub" manager assets` で確かめる（無い）。
2. モジュール管理: `modules.static.php` の先頭の確かめを `manager()->canManageElement('module')` にする。`canManageElement()` の docblock と `permissions.md` の該当の節・「分かっている課題」の行を直す。
3. 依存の表: `PERMISSION_DEPENDENCIES` に `empty_trash` → `delete_document` を足す。
4. マイグレーション 3 本（流れる順）: `20261207_135900_fix_shifted_editor_role_permissions`（id 2・名前 `Editor` で、1.0.20J〜1.2.6J の `default_settings.sql` の Editor の値と、今ある列の全部が同じ行だけ、`delete_document` を 1・`empty_trash` を 0 にする。20 の版（1.0.17J〜1.3.1J）の Editor の値を `git show release-<版>:install/sql/default_settings.sql` から列名ごとに読んで照合し、1.0.20J〜1.2.6J の 15 版が同じ値であることを確かめた）、`20261207_140000`（中身は `removeUnmetRolePermissions()` を呼ぶ形に寄せた。動きは同じ）、`20261207_150000_normalize_role_permission_dependencies_empty_trash`。
5. 確かめ（作業用ディレクトリ `/home/yamamoto/.claude/jobs/032251a2/tmp/m6b`。M6 のスクリプトを写して使った）: (a) php:7.4-cli で `php -l` と M6 の単体確認 (a)〜(g) を新しい表で流し直す。(b) 1.0.17J〜1.3.1J の既定のロールの値を新しい表に通すと、1.0.20J〜1.2.6J の Editor だけ `empty_trash` が外れ、入れ替わりを直したあとは全部が空。(c) 検証環境で SQL の Editor（配布の値のまま、値を 1 つ変えたもの）にマイグレーションを流し、ログ・設定・隠す印・流し直しを確かめる。(d) `publish_document` の無いロールで移動の入口と a=51 → a=52、`exec_module` だけのロールで a=106 とメニューからの実行、`new_module`・`edit_module` のロールで a=106。(e) 1.0.0J と 1.3.0J のフィクスチャをアップデーターで上げ、1.3.0J にはロール 2 を入れ替わりの Editor にしたものも。
6. 文書: `permissions.md`・`deprecations.md`・`migrations.md`・`core-issues.md`（入れ替わりの課題の項を、解消したので消した）。

M7〜M9: 決定が出たら同じ形で書き足す。マイグレーションを作るときは `docker compose -p evo-validate exec app php evo make:migration <名前>` で作り、`php evo migrate` と `php evo migrate:status` で 1 回だけ当たること、もう一度実行しても何も変えないことを確かめる。アップグレードは `.github/validation/upgrade-fixture.js` で、古いサイトのロール（Editor・Publisher）を含むデータから上げて確かめる。

M10: PHP 7.4（`references/environment.md` の PHP 7.4 の節）と、DB を `mysql:5.7` の公式イメージにした環境で、M0 の記録の V0・V1 を admin・webmaster・editor・editor0・`R_mv`・`R_saverole` について取り直し、PHP 8 側の最後の記録と一致すること。M1 の UPDATE（結びつきへの JOIN）が MySQL 5.7 で通ること（M1 で 5.7・8.0 は確認済み）。

推奨のコミット単位（各 PR の中）: 判定のメソッドを足すコミット（`refactor(manager): 〇〇の判定を ManagerAPI に寄せる`）、呼び出し元を置き換えるコミット、`permissions.md` のコミット（`docs(permissions): 〇〇の判定の置き場所を書く`）。M1 は `fix(manager): 非公開の印を 1 回の更新で計算し直す`。

## Validation and Acceptance

M0 の記録と比べる。「同じ」は M0 と一致すること。各マイルストーンは、表に書いた行だけが変わり、それ以外は M0 と同じであること。V0（`use_udperms=0`、既定）の行は、ロールの権限の食い違いをそろえる行を除いて、すべて M0 と同じでなければならない（オフの動きを変えない）。PHP の警告・JS のエラーは 0 件（`php evo log:search "" --level=error`、ブラウザのコンソール）。

| マイルストーン | 確かめること | 期待 |
| --- | --- | --- |
| M1 | 各操作の後の `privatemgr`・`privateweb` の値 | M0 と同じ |
| M1 | 約 2 万件での全件の計算の途中の `privateweb=1` の件数 | 一度も 0 に落ちない（M0 では落ちる回がある） |
| M2 | M0 の記録のすべての行（V0・V1、全利用者） | M0 と同じ（差 0） |
| M3（D2 が (a)・(c) の場合） | 各ロール・入口の出し分け | 下の「M3 の変わる行」の行だけが変わる |
| M3（同） | 各利用者の処理 a=51・52・61・62・6・63・94・121・5 の応答 | M0 と同じ（処理は変えない） |
| M3（同） | 既定のロール（admin・webmaster・editor・editor0）のすべての行 | M0 と同じ |
| M4（D2 が (a)・(c) の場合） | webmaster（所属なし）のメニュー・ダッシュボードのモジュール（V0・V1） | X1〜X3 がすべて出る（M0 の記録のモジュール X1〜X3。「M4 の変わる行」の確認では X4 を足した X1〜X4 で読む。M0 は X1・X3 だけ。X2 は G1 に所属者がいるので出ず、X3 は所属者の無いグループなので出ていた）。a=112 は M0 から X1〜X3 とも通る |
| M4（同） | 管理者でないロール（editor・editor0・`R_mod`。所属あり・なし）のメニュー・ダッシュボードのモジュールと a=112 の応答。V1（`use_udperms=1`） | 出るモジュールと a=112 が通るモジュールが一致する。所属なし: X1 だけ（M0 はメニューに X1・X3、a=112 は X1〜X3 とも通る）。G1 所属: X1・X2（M0 はメニューに X1〜X3、a=112 は X1〜X3 とも通る）。X3 は M0 ではメニューに出て、M4 では出ず、a=112 もエラー 3 |
| M4（同） | 同じロールの V0（`use_udperms=0`） | メニュー・ダッシュボードは X1〜X3 がすべて出る（M0 は V1 と同じ絞り方で、X2 が所属なしには出なかった）。a=112 は M0 から X1〜X3 とも通る（#1409 でも V0 は絞らない） |
| M4（同） | モジュール管理（a=106）の一覧の右クリックの「実行」 | 実行できるモジュールの行だけ有効（M0 は `exec_module` があれば全行で有効。V1 で実行できないモジュールでは、押すと a=112 がエラー 3）。無効（disabled）のモジュールの行も無効（M0 は有効で、押すと「無効で実行できない」の表示） |
| M4（同） | `R_webuser` の Web ユーザーの一覧の右クリックの「編集」「削除」 | 有効（M0 は無効）。「新規」ボタンは出ない（M0 は出て、押すと a=87 がエラー 3） |
| M4（同） | `R_roledel` のメニューの「ロールの管理」 | 出ない（M0 は出て、開くとエラー 3） |
| M4（同） | `R_chunk` のダッシュボードのエレメントのアイコン | 出る（M0 は出ない。メニューには出る） |
| M4（同） | `new_user`・`new_web_user` だけを持つロールのダッシュボードのユーザー・Web ユーザーのアイコン | 出ない（M0 は出て、開くとエラー 3） |
| M4（同） | `edit_template` だけを持つロール（M0 の `R_chunk` などとは別。確認では `R_tvdup`）の TV 編集画面（a=301）の「複製」 | 出る（M0 は出ない。a=304 は通る） |
| M5（D8 が推奨の場合。下の「M5 の変わる行」が正） | `R_import`（範囲を F に絞った人）の F の外への取り込み | `access_permission_parent_denied` で止まり、文書は増えない |
| M5（同） | 同じ人の初期化 | チェックが出ず、POST しても `site_content` が消えない |
| M5（同） | admin・webmaster の取り込みと初期化 | M0 と同じ |
| M6（下の「M6 の変わる行」が正。M0 の記録は使わない） | 既定のロール（新規インストールの 1・2・3、フィクスチャのロール 1）の値と、その利用者の入口・処理 | マイグレーションの前後で `user_roles` の行が同じ。ロールの保存で外れるものも無い |
| M6（同） | 「M6 の変わる行」の上の表のロールの値 | マイグレーションのあと、表の権限だけが 0。ほかの列と、変わらないロールは同じ。ログに 1 件、設定の確認に一覧 |
| M6（同） | ロールの編集画面の連動と保存 | 要る権限が外れた権限は押せず、送られても保存されない（ダイアログで知らせる） |
| M6（同） | マイグレーションの流し直し | 値・設定・ログが変わらない |
| M6b（下の「M6b の変わる行」が正） | `publish_document` が無く `move_document`・`save_document`・`edit_document` があるロールの移動 | 入口（ツリー・一覧・文書の情報・編集画面・右クリック）が出て、a=51 → a=52 で移動できる |
| M6b（同） | `exec_module` だけのロールのモジュール管理 | a=106 はエラー 3。メニューの一覧からの実行（a=112）はできる。`new_module` か `edit_module` のロールは a=106 を開ける |
| M6b（同） | 古い Editor（配布の値のまま）・値を変えた Editor・unshifted の Editor | 配布の値のままは `delete_document` 1・`empty_trash` 0 で何も外れない。変えたものは `empty_trash` が外れて警告に出る。1.3.0J の値は変わらない。流し直しで不変 |
| M7〜M9 | 決定後に書き足す | 既定のロールの行は M0 と同じ。マイグレーションで変えたロールは、ログと設定の確認に一覧が出る |
| M10 | PHP 7.4・MySQL 5.7 での取り直し | PHP 8 側の最後の記録と同じ、エラー 0 |

### M3 の変わる行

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

### M4 の変わる行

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

### M5 の変わる行

利用者は M0 のロール名で書く。記録は、入口の HTML と a=95 の応答（M0 と同じ方法）。`use_udperms` は V0・V1。範囲 F はフォルダ F に絞った場合。

| 利用者 | 入口 | M0（変更前） | M5 |
| --- | --- | --- | --- |
| `R_import`（許可するリソースを F に絞った人） | F の外の親への取り込み（a=95 の POST） | 取り込まれる | `access_permission_parent_denied` で止まり、文書は増えない |
| 同 | F の中の親・存在しない親・文書グループで届かない親（V1） | F の中は取り込まれる | F の中は同じ。存在しない親は `parent_not_found`、V1 で届かない親は `access_permission_parent_denied` |
| 同 | 初期化のチェック（a=95 の画面）と `reset=on` の POST | チェックが出る。ルートに置けないので `access_permission_parent_denied` | チェックが出ない。POST は同じく止まり、`site_content` は消えない |
| 範囲の制限が無く、V1 で文書グループに絞られる利用者（`R_import` で所属あり、ルートに置ける設定。editor 相当に `import_static` を足した人） | 初期化 | チェックが出て、`site_content` が全件消える | チェックが出ない。POST は `access_permission_parent_denied` で止まり、消えない |
| admin・webmaster・範囲も文書グループも絞られない利用者 | 取り込みと初期化 | 通る | M0 と同じ（初期化のチェックも出る） |

### M6 の変わる行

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

### M6b の変わる行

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

M0 の記録のスクリプトとデータ（DB のダンプ）は作業用ディレクトリに残し、各マイルストーンで同じものを使う。処理を試すたびに `php evo db:import` で M0 の状態に戻すので、何度でもやり直せる。中断したら、Progress の最後の完了項目のブランチを main に追いつかせ（M5 までは `develop/1.4`）、M0 の記録を取り直して差が前回と同じことを確かめてから続ける。マイグレーションは、もう一度実行しても値を変えない形で作り（既に正規化されたロールは触らない）、`php evo migrate:status` で 1 回だけ記録されることを確かめる。

M6 は M0 の記録を使わない。中断したら、ブランチに origin/main を取り込み、Concrete Steps の M6 の 3 の単体確認から流し直す。検証環境のロールは、確かめるたびに入れ直す（`php evo db:query "DELETE FROM modx_user_roles WHERE id>3"` で消してから入れる。既定の 1〜3 は消さない）。マイグレーションをもう一度試すときは、`modx_migrations` の新しいマイグレーションの行と、設定 `role_permission_removals`・`_hide_configcheck_role_permission_removals` の行を消してから流す。正規化のマイグレーションは外れるものが無ければ何も書かないので、インストーラの途中の失敗で流し直されても、前の回の設定とログは残る。

## Artifacts and Notes

- Issue: #1357
- 関連: #1404（M5）、#1397 の自己レビューの残り（M1）、#1394（#1405 でマージ済み。ルートの入口は済んだ）
- 正本: `assets/docs/permissions.md`。前の計画: `.agent/plans/archive/2026-11-10-docgroup-admin-bypass.md`（文書グループの判定を ManagerAPI に寄せた #1338。記録と比べる確かめ方の見本）
- 計画時に `assets/docs/core-issues.md` に足す候補（この下書きでは書いていない）: 利用者の保存が、付けるロールを保存する人の権限の範囲で確かめないこと（M7 で扱う）、モジュールのグループの絞り込みが `use_udperms` の無効でも見えないまま効くこと（M4 で扱う）
- ブランチ名は着手時に作り、ここに書く。段階ごとのブランチは Issue に紐づけず `origin/main` から作る（M5 までは `origin/develop/1.4` から作った）
- M1: ブランチ `fix/1357-m1-private-flags`、PR #1407
- M2: ブランチ `refactor/1357-m2-permission-helpers`
- M3: ブランチ `refactor/1357-m3-document-operations`。表は `ManagerAPI::OPERATION_PERMISSIONS`、判定は `can()`。確認は、権限をスタブにした単体確認（php:7.4-cli。表の全項目で、`all` は 1 つ欠けると偽、`any` はどれか 1 つで真、未知の名前は例外、M2 のメソッドの動きは同じ）と、Docker（名前 `evo-m3check`）での入口の記録の前後比較（既定のロール 2 つとカスタムのロール 5 つ、ツリー・メニュー・一覧・文書の情報・編集画面・新規作成画面・ダッシュボード）
- M4: ブランチ `refactor/1357-m4-other-entries`。確認は、権限と DB をスタブにした単体確認（php:7.4-cli。追加した表の全項目で、権限があれば真・無関係の権限だけなら偽・未知の名前は例外、`canExecuteModule()` と `getExecutableModules()` が、制限なし・所属グループ・複数グループ・所属者のいないグループ・所属なし・管理者・`exec_module` なし・`use_udperms` 無効で期待どおり、M2・M3 のエレメントのメソッドの動きは同じ）と、Docker（名前 `evo-m4check`）での入口の記録の前後比較と、a=106 の右クリックのブラウザ操作（行ごとに「実行」が有効・無効に切り替わり、押すと実行できる）
- M6: ブランチ `refactor/1357-m6-permission-dependencies`（origin/main 2614cb348 から）。計画は 2026-12-07。既定のロールへの当て込みは、各版の SQL（今の `install/sql/default_settings.sql`・`default_settings_custom.sql`、`release-1.0.15J` の `install/sql/new_setvalues.sql`・`new_override.sql`、`release-1.0.22J`・`release-1.0.23J`・`release-1.2.6J` の `install/sql/default_settings.sql`・`default_settings_custom.sql`）を `git show <タグ>:<パス>` で取り出し、INSERT を列名ごとに読んで表を当てた（作業用のスクリプトはリポジトリの外。単体確認の (c) が同じことを今の SQL で確かめる）
- M0 の記録: 16,840 行（利用者×V0・V1 の入口と処理）。スクリプトと出力はリポジトリの外のジョブの一時ディレクトリに置いていたが、2026-12-07 の時点で残っていない（取り直すときは Concrete Steps の M0 の 5 で作る。M6 は使わない）。観測された食い違いは Surprises のとおり。新しく見つかった食い違い: モジュールの実行のグループの判定が働いていなかった（#1408）、エレメントの管理（a=76）はエレメントの権限が無くても開く、新規作成の権限だけのロールは入口がすべて出るのに保存で断られる。

## Interfaces and Dependencies

- `ManagerAPI`（`manager()`）: 足すメソッドは公開のメソッドとし、モジュール・プラグインからも呼べる。既存の `isAdmin()`・`bypassesDocumentGroups()`・`canCreateDocumentUnder()` などの意味は、M7（D4）まで変えない。
- `ManagerAPI` の M6 で足すもの: `permissionDependencies(): array`（権限 → 直接要る権限の一覧）、`normalizeRolePermissions(array $permissions): array`（`['permissions' => array, 'removed' => string[]]`。DB に触れない）。ロールの値を書く外部のコード（ロールを作るプラグイン・CLI など）も、書く前にこれを通す（`permissions.md` に書く）。
- システム設定 `role_permission_removals`（M6 のマイグレーションが書き、設定の確認が読む。JSON の配列で、要素は `id`・`name`・`removed`）。
- `DocAPI`（`evo()->doc`）: `can*Doc()` を M3 で整理する。同梱では `action_buttons.php` と `resources_list.static.php` だけが呼ぶ。
- `DocumentParser::checkPermissions()`・`managerBypassesDocumentGroups()`: M7 まで変えない。
- 同梱のモジュール・プラグイン: DocManager（`dm_backend.class.php`。M2）、QuickManager（`assets/plugins/qm/`。M1 の印の計算、M7 の管理者の判定）、ManagerManager（`mm.inc.php:86` がロール ID を読む。M8 で確かめる）、WebLogin（`assets/snippets/weblogin/`。M9）。
- DB: M1 は結びつきへの JOIN の UPDATE（MariaDB 11・MySQL 5.7・8.0、MyISAM で確かめた。5.5 は未確認で M10 で扱う）。M6・M7（・D4 (c)・D7 (c)）はマイグレーション。
- 依存するタスク: 「文書グループの絞り込みを受けない管理者の判定をそろえる」（#1338 ほか。main に入っている）、#1394（#1405 でマージ済み）。
