# 権限と文書グループ

管理画面の権限（ロール・「管理者」の判定・文書グループ・許可するリソース）の今の仕組みと、判定を置く場所の決まり。コードを読んで確かめた事実だけを書く。

細かい規則（引数・戻り値・境界の扱い）は各メソッドの docblock を正とし、この文書には複製しない。この文書は、どの判定がどこにあり、何を正とするかの地図にあたる。

## 全体の見取り図

| 層 | 決めること | 正 |
| --- | --- | --- |
| ロール | 管理画面で何の操作ができるか（約 70 個の真偽） | `user_roles` の列、セッション `mgrPermissions` |
| 文書グループ | どの文書を開けるか（管理側）、公開側で見えるか（Web 側） | グループの結びつきの表（`document_groups`・`membergroup_access`・`webgroup_access` など） |
| 許可するリソース | 利用者ごとに、どの文書の下を編集してよいか | 利用者の設定 `allowed_parents` |

3 つは別々の仕組みで、それぞれ自分で判定する。文書を開いて編集するには、ロールの権限・文書グループ・許可するリソースの 3 つを（設定しているものすべて）通る必要がある。ただしロールの権限は 1 か所で文書グループとつながっていて、`access_permissions` と `web_access_permissions` を両方持つロール（管理者）は、文書グループの絞り込みを受けない（次の「管理者」の判定）。

## 管理ユーザーの権限

### ロール

管理ユーザーは `user_attributes.role` で 1 つのロール（`user_roles` の 1 行）を持つ。ロールの列は次のとおり。

- `id`・`name`・`description`
- 権限の列 69 個（`int(1)`、1 が許可。`save_password` だけ `int(11)`。定義は `manager/includes/setup/create_tables.sql`）

権限はロールごとの真偽の並びで、権限どうしの階層は持たない。「権限 A を持つには権限 B が要る」という依存だけを、ManagerAPI の表 `PERMISSION_DEPENDENCIES` が持つ（「権限の依存」の節）。ある権限を持っても、関連する別の権限が自動で付くことはない。要る権限が無い権限は、保存で外れる。

ロールの編集画面（`manager/actions/permission/mutate_role.dynamic.php`）は、権限を機能ごとの群に分けて並べる。一覧の正は `EvoRolePermissions`（`manager/includes/role_permissions.class.inc.php`。群・表示名・いつもオンか）で、編集画面と保存の処理が同じ一覧を読む。権限を足すときは、この一覧とテーブルの列の両方に足す（`tests/Unit/RolePermissionsTest.php` が突き合わせる）。保存（`manager/processors/permission/save_role.processor.php`）は、送られた値が 1 のものだけを 1、それ以外を 0 にし、権限の依存の表に合わせて（足さずに外して）から書く。この文書には全部を列挙しない。

- 画面では、`frames`・`home`・`logout`・`action_ok`・`error_dialog`・`about`・`credits`・`view_document` の 8 個は、オンで固定されている（外せない）
- `edit_parser`・`save_parser` の 2 個は、編集画面に出ない。どのコードも値を読まず、ロールの保存が送られない値として 0 に書き直す

### 主な権限の意味

| 群 | 代表の権限 | 意味 |
| --- | --- | --- |
| 文書 | `view_document` | 文書の編集画面（a=27）・ドラフトの画面（a=131・132）・文書の情報・リソース一覧・ツリーのメニューとツリーの断片・検索（a=71）を開く。画面の表記は「リソースデータの表示」で、ロールの編集画面ではオンで固定 |
| | `new_document`・`edit_document`・`save_document` | 文書の作成・編集・保存。ツリーのメニューなどが `edit_document` を、保存の処理が `save_document` を見る |
| | `move_document`・`publish_document`・`delete_document`・`empty_trash` | 移動・公開の切り替え・削除・ごみ箱を空にする |
| | `view_unpublished`・`view_schedule` | 未公開の文書を見る・予約の一覧 |
| エレメント | `new_template`・`edit_template`・`save_template`・`delete_template` | テンプレート。スニペット・チャンク・プラグイン・モジュールも、それぞれ `new_*`・`edit_*`・`save_*`・`delete_*`（モジュールは実行の `exec_module` も） |
| 利用者 | `new_user`・`edit_user`・`save_user`・`delete_user` | 管理ユーザー。Web ユーザーは `*_web_user` |
| | `access_permissions` | 管理側のグループ管理（ユーザーグループと文書グループの結びつき、所属）。ロールの編集画面の表記は「所属グループ」、メニューは「ユーザーグループ」（画面 a=40 の見出しは「グループ管理(管理操作グループ)」） |
| | `web_access_permissions` | Web 側のグループ管理。ロールの編集画面の表記は「ウェブアクセス許可」、メニューは「ウェブユーザーグループ」 |
| ロール | `new_role`・`edit_role`・`save_role`・`delete_role` | ロールの作成・表示・保存・削除 |
| 設定・保守 | `settings` | システム設定 |
| | `file_manager`・`bk_manager`・`export_static` | ファイル管理・バックアップ・静的 HTML の書き出し |
| | `file_upload`・`file_edit` | ファイルピッカーで、ファイルを増やす操作（アップロード・コピー・フォルダーの作成など）と、今あるファイルを変える操作（名前の変更・移動・削除・画像の上書き）。対応は `assets/docs/file-storage.md` の「エディターに貼り付けた画像の置き場所」 |
| | `logs`・`view_eventlog`・`delete_eventlog`・`remove_locks` | ログの表示（管理操作ログ・ログイン履歴の画面とユーザー編集画面のタブ）・イベントログ・ロックの解除 |
| その他 | `help`・`change_password`・`save_password`・`empty_cache` | ヘルプ・パスワードの変更・キャッシュの更新 |
| | `issue_api_token` | 自分の API トークンの発行・取り消し（a=151・152）と、そのトークンでの API の利用（`assets/docs/api.md` の「認証」）。`change_password` に依存する |

`save_role` は、ロールを保存する権限。管理者（`isAdmin()`）でない人が扱えるロールと権限は、「権限を渡せる範囲」の節の範囲に限る。

### 権限を渡せる範囲

管理者（`isAdmin()`）でない人は、自分の持つ権限の範囲でだけ、ロールと管理ユーザーを扱える。管理者にはこの節の制限は無い。「渡せるロール」は、値が 1 の権限をすべて自分も持つロールのこと。判定は ManagerAPI のメソッド（「ManagerAPI の判定」の節）が持ち、保存・削除の処理と画面が同じものを使う。

| 操作 | 決まり |
| --- | --- |
| 渡せないロールの保存・削除 | 断る。編集画面は開けるが、保存・削除のボタンを出さず、理由を出す |
| 渡せるロール・新規のロールの保存で、持たない権限を付ける | その権限だけを外して保存し、次の画面のダイアログで知らせる。画面では押せない |
| 自分のロールの保存・削除 | 断る。画面は渡せないロールと同じ |
| 利用者に渡せないロールを付ける | 断って差し戻す。選択肢にも出さない（その人の今のロールは出す） |
| 渡せないロールを持つ、ほかの利用者の保存・削除 | 断る。一覧の「削除」は押せず、編集画面は開けるが保存・削除のボタンを出さず、理由を出す |
| 自分のロールを変える | 断る。選択肢は今のロールだけ |
| 自分のユーザーグループの所属・「許可するリソース」を変える | 画面では押せず、送られても今の値のまま（ほかの項目は保存する） |
| システム設定の `use_udperms` | 今の値を見せるだけで押せない。送られても保存しない |

自分のプロフィール・パスワード・表示の設定の保存は、この節の制限を受けない。ロールや利用者を DB に直接書くコードにも掛からない。`access_permissions` を持つ人は、グループ管理で、自分のユーザーグループが届く文書グループを変えられる（その権限の役目。`web_access_permissions` も持てば管理者）。

### 既定のロール

インストール直後（`manager/includes/setup/default_settings.sql` と `manager/includes/setup/default_settings_custom.sql`）のロールは次のとおり。

| id | 名前 | 権限 |
| --- | --- | --- |
| 1 | `Administrator`（管理者） | すべて |
| 2 | ウェブマスター | すべて。ロールを編集できるので、必要に応じて自分を昇格できる。最初に作る管理ユーザーのロール |
| 3 | 投稿担当者 | 文書の作成・編集・保存・移動・公開・削除、未公開の文書を見る、予約、キャッシュの更新、ファイル管理、チャンクの編集・保存、モジュールの実行、ロックの解除など。利用者・ロール・グループ・設定の権限は無い（`access_permissions`・`web_access_permissions`・`save_role` も無い） |

古いサイト（インストールのときに `default_settings_custom.sql`（1.0.17J から配布）を使わなかった、またはそれより前に作ったサイト）では、id 2 が `Editor`、id 3 が `Publisher` のことがある。`Editor` の権限は投稿担当者と同じ。`Publisher` は、`Editor` に利用者・Web ユーザー・テンプレート・設定・バックアップなどを加えたもので、`access_permissions`・`web_access_permissions`・`save_role` は無い。

アップグレードのとき、`user_roles` に権限の列が足されると、そのときの値は id 1 のロールにだけ 1 で入る（`manager/includes/migrations/00000000_baseline.php`）。id 1 が無ければ作る。例外は、`file_upload`・`file_edit`（今あるすべてのロールに 1）と `issue_api_token`（管理者のロールに 1）で、列を足すマイグレーションが値を入れる。

### 権限の読み方（hasPermission）

`hasPermission($key)`（ヘルパー）と `evo()->hasPermission($key)` は、セッションの `mgrPermissions[$key] == 1` を返す。`mgrPermissions` は、ロールの行（`ManagerAPI::getMgrPermissions($role)`。ロールが無ければ空）をそのまま持つ。ログインしていなければ false。`$key` を省くと、セッションの内容を文字列にして返す。

- 管理画面へのログイン時にセットする（`manager/processors/login.processor.functions.php` と、`DocumentParser::token_auth()` のログイン処理。API トークンで認証した要求は `EvoApiToken::authenticate()` がその要求の中だけ入れる）
- 管理画面のリクエストごとに `manager/includes/accesscontrol.inc.php` が `refreshMgrPermissions()` で読み直す。ロールを変えると、ログインし直さなくても次のリクエストから反映される
- 公開側でも、管理画面にログインしているセッションなら同じ値が読める

## 「管理者」の判定

「管理者」は、`access_permissions` と `web_access_permissions` の両方を持つ人。

| 判定 | 定義 | 使う場所 |
| --- | --- | --- |
| `ManagerAPI::isAdmin()` | `access_permissions` と `web_access_permissions` の両方を持つ | バックアップの復元・ファイルブラウザの保護する場所（`PathGuard`）・モジュールの実行・ロールとユーザーを扱える範囲（「権限を渡せる範囲」）・`use_udperms` の切り替え・文書グループを付け外しできる範囲（`documentGroupAccess()`）・文書の編集画面の「すべての文書グループ」の欄・DocManager の文書グループの付け外しなど。アクセスの規則（ユーザーグループ）を扱える人 |
| `ManagerAPI::bypassesDocumentGroups()` | `isAdmin()` と同じ | 文書グループの絞り込みを受けない人。本体（DocumentParser・ManagerAPI）の文書グループの判定が使う |

文書グループの絞り込みの判定は、`isAdmin()` でなく、意味を表す `bypassesDocumentGroups()` を呼ぶ。

文書グループの絞り込みは、ロールの ID では決めない。同梱の Ditto・Wayfinder の管理画面側の分岐も、`documentAccessCondition()` を使う。

### 管理者のロール

管理者のロールは、ロールの ID でなく権限で決める（`access_permissions` と `web_access_permissions` の両方が 1。ログイン中の人は `isAdmin()`、ロールの行は `ManagerAPI::isAdminRole($role)`）。ID を数値で比べない。新規インストールの `Administrator`（ID 1）とウェブマスター（ID 2）は同じ権限で、扱いも同じ。

- 管理者でない人は、管理者のロールを保存・削除・付与できず、その利用者を変更・削除できない。自分の持たない権限を含むロールだから（`canGrantRole()`。「権限を渡せる範囲」）。ユーザーの一覧には、管理者も出る
- 管理者が 1 人もいなくなる変更は、管理者でも断る。ログインできる最後の管理者のロールの変更とブロック（`isLastAdminUser()`。`save_user.processor.php`）、最後の管理者のロールから管理者の権限を外す保存（`isLastAdminRole()`。`save_role.processor.php`）。ブロック中の管理者は数えない
- 自分は削除できず、利用者のいるロールも削除できないので、削除では管理者がいなくならない
- アップグレード（`manager/includes/migrations/00000000_baseline.php`）は、このファイルが足した権限の列を ID 1 のロールにだけ 1 で入れ、ID 1 のロールが無ければ作り、メールの送信元が初期値（you@example.com）のままのときだけ、ID 1 のロールのユーザーのうち ID が最も小さい人のアドレスにする

## 管理側と Web 側の利用者・グループ

管理画面の利用者（管理ユーザー）と、公開側の会員（Web ユーザー）は、別々の表と別々のログインを持つ。この 2 つは分けたままにし、1 つにまとめない。共通なのは、文書グループ（`documentgroup_names`）と、文書との結びつき（`document_groups`）。

| | 管理側 | Web 側 |
| --- | --- | --- |
| 利用者 | `manager_users`・`user_attributes`・`user_settings` | `web_users`・`web_user_attributes`・`web_user_settings` |
| ユーザーグループと所属 | `membergroup_names`・`member_groups` | `webgroup_names`・`web_groups` |
| ユーザーグループと文書グループの結びつき | `membergroup_access` | `webgroup_access` |
| 非公開の印（文書の列） | `privatemgr` | `privateweb` |
| 所属の文書グループ（セッション） | `mgrDocgroups`（管理画面のリクエストごとに読み直す） | `webDocgroups`（Web ログインのときに作る） |
| ロール（権限） | ある（`hasPermission()`） | 使わない |

設定 `allow_mgr2web`（画面の「管理画面の閲覧権限をサイトにも適用」。既定は無効）を有効にすると、公開側でも、管理画面にログイン中の利用者の管理側の所属が使われる。`DocumentParser::getUserDocGroups()` が、Web 側の所属に `mgrDocgroups` を足す（管理画面側では、この設定に関係なく管理側の所属を返す）。変わるのは所属だけで、Web ユーザーとしてのログイン（`webValidated`・Web ユーザーの id）は作らない。この所属を使うのは、本体の取得の関数、ページキャッシュの読み込みの確認（`getCache()`）、同梱の Ditto。

Web 側の表は、同梱の WebLogin（`assets/snippets/weblogin/`）が直接読む。ログインで `web_users`・`web_user_attributes`・`web_user_settings` を確かめ、`web_groups` と `webgroup_access` から `webDocgroups` を、`webgroup_names` から所属の名前（`webUserGroupNames`）を作り、ログアウトで消す。所属を変えた内容は、次の Web ログインから効く。本体では、修飾子 `:memberof` と Web ユーザーのパスワードの変更（`changeWebUserPassword()`）も Web 側の表を読む。表の形を変えるときは、これらと、サイト独自のスニペットに影響する。

## 文書グループ

利用者のグループと文書をグループで結びつけて、文書を開ける人・見える人を絞る仕組み。

### 表

| 表 | 内容 |
| --- | --- |
| `documentgroup_names` | 文書グループの名前。列 `private_memgroup`・`private_webgroup` は、管理側・Web 側のユーザーグループに結びつけられているかの印（後述） |
| `document_groups` | 文書（`document`）と文書グループ（`document_group`）の結びつき |
| `membergroup_names` | 管理側のユーザーグループの名前 |
| `member_groups` | 管理ユーザー（`member`）とユーザーグループ（`user_group`）の結びつき |
| `membergroup_access` | 管理側のユーザーグループ（`membergroup`）と文書グループ（`documentgroup`）の結びつき（アクセスを許す） |
| `webgroup_names`・`web_groups`・`webgroup_access` | 上の 3 つの Web 側。`web_groups` は Web ユーザー（`webuser`）とユーザーグループ（`webgroup`）の結びつき |
| `site_tmplvar_access` | TV（`tmplvarid`）と文書グループ（`documentgroup`）の結びつき。`documentgroup` が 0（`ManagerAPI::TMPLVAR_ACCESS_NO_GROUP`）の行は、消したグループだけに限っていた制限で、どの利用者グループからも届かない。TV のアクセスを絞る。絞る相手は文書と同じ（`restrictsByDocumentGroups()`）だが、届く条件は「`site_tmplvar_access` に行が無い、または所属のグループの行がある」で、`membergroup_access` の有無は見ない（文書の非公開の規則とは違う） |

アクセスを許す結びつき（`membergroup_access`・`webgroup_access`）が 1 つでもある文書グループは、その側で「非公開」になる。結びつきの無い文書グループは、その側では何も絞らない。

### 設定

| 設定 | 意味 |
| --- | --- |
| `use_udperms` | グループ管理機能を使う。無効（既定）のとき、管理画面の文書グループの絞り込みはなく、グループ管理の画面はメニューに出ない。Web 側（a=91）は直接開いても入れず、管理側（a=40）は開けるが無効の旨を出す。文書の保存も印を計算し直さない |
| `udperms_allowroot` | 管理者でない利用者が、ルート直下に文書を置いてよいか（`isAllowroot()`）。`use_udperms` が有効なときだけ効く（設定画面にも有効なときだけ出る）。無効なら誰でもルートに置ける（`canPlaceAtRoot()`。`new_document` の権限と許可するリソースの範囲は別に見る） |
| `tree_show_protected` | 開けない文書を、ツリーと子の一覧に印つきで出すか。表示だけの設定で、アクセスの判定には使わない。親の選択・検索・取得の関数は、この設定を見ずに絞る |
| `allow_mgr2web` | 公開側で、管理画面にログイン中の利用者の管理側の所属も使う（「管理側と Web 側の利用者・グループ」） |

設定の画面は、システム設定の「ユーザーとログイン」の「ロールとグループ」（`manager/includes/settings_form.definition.inc.php`）。

### 非公開の印

文書（`site_content`）には、`privatemgr`（管理側で非公開）と `privateweb`（Web 側で非公開）の列がある。1 は「その文書が付く文書グループのどれかに、その側のユーザーグループへのアクセスの結びつきがある」ことを表す。

印は、結びつきから計算した結果を持っておく列で、正は結びつき（`document_groups` と `membergroup_access`・`webgroup_access`）。管理画面の絞り込み（`documentAccessCondition()`）は `privatemgr` の列を、公開側の取得の関数は `privateweb` の列を読む。

印を計算するのは、次の 2 つのメソッド。

- `ManagerAPI::setMgrDocsAsPrivate($docid = '')`: `privatemgr`
- `ManagerAPI::setWebDocsAsPrivate($docid = '')`: `privateweb`

どちらも、正の `$docid` を渡すとその文書の分だけ、正の整数にならない値（0 以下・空・数字でない文字列）は全文書を計算し直す（全件に及ぶので、id を渡し忘れない）。計算は、列に 0 と 1 を同時に書く 1 回の `UPDATE`（結びつきから求めた文書の派生表を `LEFT JOIN` し、あれば 1、無ければ 0）で行うので、途中で非公開の文書の印が 0 になっている状態は他のリクエストから見えない。戻り値は、印が 1 の文書の id のカンマ区切り（無ければ空文字）。呼ぶのは、グループ管理の処理（`manager/processors/permission/access_groups.processor.php`・`manager/processors/permission/web_access_groups.processor.php`。全件）、文書の保存（`EvoDocumentSave`（`manager/includes/document_save.class.inc.php`）。`use_udperms` が有効のときだけ）、QuickManager の保存（`assets/plugins/qm/inc/on_doc_form_save.php`。その文書）、ddAutoFolders（`assets/plugins/managermanager/widgets/ddautofolders/ddautofolders.php`。その文書）、マイグレーション `20261111_120000_delete_orphan_document_group_rows`（全件）、インストールとアップデートの手順（`EvoSetup::recalcPrivateFlags()`。マイグレーションの記録の前。新規インストールと、Web のアップデーター・CLI の `migrate` のアップデート、全件）、`DocAPI::create()`（`manager/includes/extenders/ex_docapi.php`。`refreshDocumentPrivateFlags()` 経由。文書グループを付けたとき、`use_udperms` に関係なく）。

その文書の 2 つの印を 1 度に計算し直すのは `ManagerAPI::refreshDocumentPrivateFlags($docId)`（`DocAPI::create()`・ddAutoFolders・DocManager の文書グループの付け外し（`assets/modules/docmanager/classes/dm_backend.class.php`）が使う。0 以下の id では何もしない）。

`documentgroup_names.private_memgroup`・`private_webgroup` も、同じく結びつきから計算した印で、グループ管理の処理が、結びつきを変えたとき（ユーザーグループと文書グループの結びつきの追加・削除、ユーザーグループの削除）に書き直す。Web 側のグループ管理は、このとき `privateweb` を計算し直したあとページキャッシュも消す（ページキャッシュは文書の `privateweb` ごと残り、公開側の読み込みの確認がそれを使うため）。管理側は `privatemgr` を公開側の判定に使わないので消さない（テンプレートで `[*privatemgr*]` を出す場合は、次にキャッシュが消えるまで古い値が出る）。文書グループを付け外しできるか（`documentGroupAccess()`）が読む。文書グループの削除は、`ManagerAPI::deleteDocumentGroup($groupId)` に 1 か所にある（管理側・Web 側のグループ管理のどちらからも呼ぶ）。`document_groups`・`documentgroup_names`・`membergroup_access`・`webgroup_access` の行を消し、そのグループに文書が付いていたときは、印を全件で計算し直してページキャッシュも消す。TV の制限（`site_tmplvar_access`）は、そのグループだけに限っていた TV なら「どの文書グループにも属さない制限」（`documentgroup` が `ManagerAPI::TMPLVAR_ACCESS_NO_GROUP`、つまり 0。文書グループの id には使われない）に移し、どの利用者グループからも届かず管理者だけが使えるようにする（全員に開かない。消したグループの id のまま残すと、id の再利用で新しいグループに結びつくため）。ほかのグループの制限もある TV は、そのグループの行だけを消す。TV の編集画面は、この制限を選んだ状態の項目として出し、ふつうに保存しても残る（「グループ制限なし」を選ぶか項目を外すと外れる）。消すと起きること（非公開でなくなる文書の数・両側の結びつき・TV の制限）は `documentGroupDeletionImpact($groupId)` が返し、画面（`manager/actions/permission/access_permissions.inc.php`）は削除の前に EvoDialog でその件数を出して確かめる。両側に結びつきのあるグループの削除は両方の権限（表の `access.manager`・`access.web`）が要り、判定は `documentGroupDeleteDenial($groupId)`（処理の 2 つと画面の削除のボタンが使う）。以前の版の削除で残った行は、マイグレーション `20261111_120000_delete_orphan_document_group_rows` が消し、残った印はマイグレーション `20261201_180000_recalc_document_private_flags` が全件で求め直す（#1834）。

### 管理側の所属（mgrDocgroups）

管理ユーザーが所属するユーザーグループにアクセスを許す文書グループの id を、セッション `mgrDocgroups` に持つ（`ManagerAPI::getMgrDocgroups()`。`member_groups` と `membergroup_access` を結んで作る）。

- ログイン時にセットし、`action` が 1（ツリーなどの一部の読み込み）以外の管理画面のリクエストごとに `manager/includes/accesscontrol.inc.php` が読み直す。所属を変えると、次のリクエストから反映される
- 判定は `ManagerAPI::userMgrDocumentGroupIds()` を通して読む。重複と 0 以下を除いた整数の配列で返す

### 公開側（Web 側）の絞り込み

公開側では、`privateweb` と `DocumentParser::getUserDocGroups()` が返す所属（Web 側の `webDocgroups`。`allow_mgr2web` が有効なら管理側の所属も足す）で絞る。

- 所属があるときは `privateweb=0` または所属のグループに入っている文書を返す。所属が無いときは `privateweb=0` の文書だけ
- 条件の式は `DocumentParser::webDocumentAccessCondition()` の 1 か所。取得の関数（`getDocumentObject()`・`getDocuments()`・`getPageInfo()`・`getAllChildren()`・`getActiveChildren()`・`getDocumentChildren()`）と Ditto が使う
- 管理画面にログイン中の管理者（`managerBypassesDocumentGroups()` が真）にも同じ条件を使い、一覧・メニュー・埋め込みは訪問者と同じ結果にする。外すのは、今開いているページ（`documentIdentifier`）を `getDocumentObject()`・`getDocument()`・`getPageInfo()` で 1 件だけ読むときと、そのページのキャッシュを読むときだけ。非公開のページも、管理者が URL を直接開けば内容を確かめられる
- Wayfinder は所属を見ず、`&showPrivate` を指定しなければ `privateweb=0` の文書だけを出す
- ページキャッシュの文書オブジェクトには文書グループ（`__MODxDocGroups__`）を入れ、キャッシュを読み込むときに `privateweb` と所属を確かめる
- 公開中のリソースを返す API（`/api/v1/documents`）は、ログインを見ず、`published=1`・`deleted=0`・`privateweb=0` の文書だけを返す。条件は `EvoApiDocuments::visible()` の 1 か所（`api.md`）

## 判定の置き場所

文書グループとロールの権限の組み合わせの判定の正は ManagerAPI（`manager/includes/extenders/ex_managerapi.php`）。**文書グループで絞る問い合わせや確認、文書の操作・エレメントの管理などの権限の組み合わせは、自前で条件を書かず、次の判定を使う。** 画面・処理・プラグインごとに条件を書き写さない（食い違いが、権限の抜けや無駄な拒否になる）。

### 操作と必要な権限（OPERATION_PERMISSIONS）

ロールの権限の組み合わせは、ManagerAPI の定数 `OPERATION_PERMISSIONS`（操作の名前 → 必要な権限）が 1 か所で持つ。`can($operation)` がこの表を引いて、ログイン中の利用者がその操作をしてよいかを返す。**操作ごとの権限の一覧は、この表が正で、この文書には写さない。** 表を読んで確かめる。

- 名前は `document.move`・`element.template.manage` のような `<対象>.<操作>`。知らない名前は `InvalidArgumentException`
- 1 つの操作に 3 つの書き方ができる。`all` は列挙した権限のすべて（文書の移動など）、`any` はどれか 1 つ（エレメントの種類ごとの一覧を開くには new か edit）。両方あれば、`all` のすべてと `any` のどれか。`any_operation` は、表のほかの操作のどれか 1 つが通ること（`element.manager.open` は、4 種類の `element.<種類>.manage` のどれか。種類ごとの組み合わせを写さずに束ねる）
- 表が持つのは権限の組み合わせだけ。範囲（`isInAllowedParents()`）・文書グループ（`canAccessDocument()`）・ルート（`canUseRootAsParent()`）が要る操作は、呼ぶ側が表を引いたうえで合わせる（`canCreateDocumentUnder()` が `document.create` を引いて合わせる形）。エレメントの種類（`canManageElement()` が使う `ELEMENT_TYPES`。テンプレート変数を含む 6 種類）は、表のキーの `element.<種類>.manage` と `element.<種類>.save` に対応する（テンプレート変数の `element.tmplvar.manage`・`element.tmplvar.save` は、テンプレートと同じ権限）
- 文書の操作の入口（ツリー・文書一覧・文書の情報・編集画面のボタン・コマンドパレット・ダッシュボード・検索結果のリンク先）は、`can()` か `canCreateDocumentUnder()` で出し分ける。ツリーと文書一覧の右クリックメニューは、項目の表 `DocumentMenu::ITEMS`（`manager/includes/controls/document_menu.class.php`）の `operation` から `can()` を引く。QuickManager は、追加ボタン・カスタムの「new」ボタン・本文中の新規作成ボタン（`newbclass`）が `canCreateDocumentUnder()`、編集のボタンが `canOpenDocumentEditor()`。表の組み合わせは、処理（`manager/processors/` と `manager/actions/` の先頭の確かめ）が今求める条件に合わせてあり、通る経路が複数ある操作（移動は a=51 から a=52）は、すべての経路の条件を合わせたもの。つまり、ロールの権限の面では、出た入口は押せば通る。移動（`document.move`）は、画面 a=51 が `move_document`・`save_document`、処理 a=52 が `move_document`・`edit_document` を求め、公開の権限（`publish_document`）は要らない（公開の権限が無くても、ツリーの右クリック・文書一覧・文書の情報・編集画面のボタンから移動できる）。削除（`document.delete`）は `delete_document` だけを求める（依存で `edit_document` も要る）
- 編集画面（a=27）を開く入口は例外。処理は `view_document`（ロールの編集画面でオンに固定）しか見ないので、入口の条件にならない。表の `document.edit`（`edit_document`）で出し分けるのは、ツリー・一覧の右クリック、一覧のボタンと文書の情報の「編集」、検索結果のリンク先。次の入口は `document.edit` を見ずに a=27 を開く（`view_document` で開く）ので、`edit_document` を持たないロールでも編集画面を開ける（保存は、`save_document` が `edit_document` に依存するので、`edit_document` の無いロールはできない。読むだけになる。画面を開く条件は `view_document` のままにする）: ツリーの文書名のクリック（`tree_page_click` が 27 のとき。`manager/frames/tree.php`・`manager/includes/controls/resource_tree_view.class.php`）、文書一覧のタイトルのリンク（`resources_list.static.php`）、QuickManager の編集ボタン（`canOpenDocumentEditor()`）。出た入口は押せば通る点は保たれている。
- 下書きの画面・ボタン（a=131・132・128、下書きの保存・公開）、QuickManager の TV の編集（`save_document`）、文書の編集画面の中の公開の切り替え（`publish_document`）は、表を引かず権限名を直接見る。操作の入口でなく、画面の中の項目のため
- エレメントの一覧（a=138〜142）の行のメニューは、項目ごとに押した先の処理が求める権限で出し分ける（複製は定義の `permissions.duplicate`、削除・状態の切り替えは、まとめての操作と同じ `EvoElementOperation::available()`。カテゴリーの変更は帯だけ）。エレメントツリーの行のメニューも同じ条件で出し分ける（加えて、名前の変更（a=148。`element.<種類>.save`）とカテゴリーの変更がある）。カテゴリーの選択肢（`1/element_categories`）は、`canSaveAnyElement()` の人にだけ返す。権限の無い項目はメニューに入れず、押した先の処理（a=144・複製）も同じ権限を確かめ直す。
- エレメントのゴミ箱（a=149・処理 a=150）は、種類ごとの削除の権限（定義の `permissions.delete`。TV はテンプレートの権限）で扱う。入口の表の操作 `element.trash.open` は、どれか 1 種類の削除の権限で通り、画面に並べる種類・件数・処理の対象は `EvoElementTrashList::types()` が権限のある種類に絞る（処理は、ほかの種類の `type` を権限のエラーで断り、`type` と違う種類の行は「ゴミ箱に無い」として何も変えない）。一覧（a=138〜142）とモジュール管理（a=106）の「ゴミ箱 (件数)」は `entryLink()`、エレメントツリーの見出しのメニューの項目は `elements.php` が出し、どちらも権限が無いか 0 件なら出さない。戻すのに必要なのも削除の権限だけ（自分が削除できるものを取り消せる）。削除の知らせの「元に戻す」も同じ a=150（`op=undo`）なので、押すまでのあいだに削除の権限を失っていたら断る。処理 a=150 は POST と CSRF トークンが必要
- 文書以外の入口も、押した先の処理（画面の先頭の確かめを含む）が今求める権限に合わせて、`can()` で出し分ける。ロール・管理ユーザー・Web ユーザーの管理（ヘッダーの「システム」・コマンドパレット・ダッシュボードのショートカット（管理ユーザーと Web ユーザー））は、一覧（a=86・75・99）の先頭の確かめと同じ `role.edit`・`user.edit`・`webuser.edit`。一覧の中の「新規」ボタン・右クリックの編集・削除は、それぞれの表の項目（`role.create`・`user.create`・`user.delete`・`webuser.create`・`webuser.edit`・`webuser.delete`）。エレメントの種類ごとの一覧（a=138〜142）は、サイドバー・コマンドパレット・ダッシュボードのショートカットが `EvoElementList::entrances()` の返すものだけを出す（中身は入口と同じ `canOpenRoute()`。次の「画面の入口」）。カテゴリー一覧（a=143）はコマンドパレットと、エレメントツリーの見出しのメニューにあり、`command_palette.class.php` と `elements.php` が `canOpenRoute(143)` で出し分ける。その中の名前の変更・削除は `canSaveAnyElement()` の人にだけ出し、処理（a=502・a=501）も同じ判定を先頭で確かめる。一覧の「〜を作成」ボタンと、サイドバーのエレメントツリーの「＋」・見出しのメニューの「〜を作成」は、新規の画面が求める `new_template` などの権限（`EvoElementTypes` の `permissions.new`）がある人にだけ出し（ツリーは `EvoElementList::newUrl()`）、プラグイン一覧の「プラグインの実行順を編集」は `save_plugin` がある人にだけ出す。編集画面の「削除」ボタンが送る削除の処理（a=21・303・80・25・104）は、先頭で `permissions.delete`（`delete_template` など。TV はテンプレートの権限）と、ほかの利用者が編集画面を開いていないか（`editLockedBy()`。編集画面を開くときの守りと同じ）を確かめる。テンプレート・TV の複製ボタンは、複製の処理が求める `template.duplicate`（`new_template`）・`tmplvar.duplicate`（`edit_template`）。一覧の行のチェックボックスと選んだときの帯は、まとめての操作（a=144）が 1 つでもできる人にだけ出す（`EvoElementOperation::available($type)`。削除は `permissions.delete`、カテゴリーの変更と状態の切り替え（プラグインの有効・無効、チャンクの公開・非公開）は保存と同じ `element.<種類>.save`）。処理 a=144 は、種類が不正なら（`type`）、その種類にない操作なら（`op`）エラー 2、できない操作ならエラー 3、`batch[]` が空か 1 つでも読めない値があればエラー 2 で、何も変えない（`EvoListSelection::postedIds()`）。移し先のカテゴリー（`to_category`）は 0 か実在するものだけ。ほかの利用者が編集画面を開いている行と、使用中・既定のテンプレート、同じ名前の有効なプラグインは、何も変えずに確認の画面で理由を出し、「残りの N 件」を続けたときだけ実行する。モジュールは次の節

### 権限の依存（PERMISSION_DEPENDENCIES）

「権限 A を持つには権限 B が要る」という関係（例: 文書の保存は文書の編集を要る）は、ManagerAPI の定数 `PERMISSION_DEPENDENCIES`（権限 → 直接要る権限）が 1 か所で持つ。**どの権限がどれを要るかは、この表が正で、この文書には写さない。** 表を読んで確かめる。先の先は引く側がたどる。`OPERATION_PERMISSIONS`（処理の条件）とは別の表で、処理の条件は変えない。ロールの値がいつもこの表に合うようにするための表。

- 同じ表を 3 か所が読む。ロールの保存（`save_role.processor.php`）と、アップデートのマイグレーション（`20261207_140000_normalize_role_permission_dependencies.php` と、辺を足したあとの `20261207_150000_normalize_role_permission_dependencies_empty_trash.php`。全ロールを回す処理は `EvoMigrationHelper::removeUnmetRolePermissions()` が持つ）は、`normalizeRolePermissions()` で値を表に合わせる。ロールの編集画面は、`permissionDependencies()` を `data-requires` 属性にして出し、JS が属性を読むだけで、表を JS に写さない
- 向きは「足さずに外す」。要る権限が 1 でない権限は 0 にし、依存する側のチェックを自動で付けることはしない。編集画面は、要る権限のチェックが外れている権限のチェックを外して押せなくし、要る権限を付ければ押せるようになる（付けるのは利用者）。保存で外れるのは、画面を通さない送信か JS が動かなかったときで、黙って外さず、次の画面のダイアログで外した権限を知らせる
- 表に辺を足したら、既存のロールを表に合わせるマイグレーションをもう 1 本足す（記録済みのサイトでは、前のマイグレーションは流れ直さないため）。同じ `normalizeRolePermissions()` を呼ぶ。マイグレーションは流れた時点の表で外すので、配布した値が表に合わないロールがあるときは、それより前の ID のマイグレーションで先に値を直す（例: `install/sql/default_settings.sql` で入れた Editor を直す `20261207_135900_fix_shifted_editor_role_permissions.php`）。外したものがあれば `_hide_configcheck_role_permission_removals` を消して警告を出し直し、`role_permission_removals` の一覧を前の回に足すか置き換えるかはそのときに決める
- 外部のコードがロールを書くときも、先に `normalizeRolePermissions()` を通す（通さないと、表に合わない組み合わせが DB に入る）
- マイグレーションが外したロールと権限は、システムログ（警告）とシステム設定 `role_permission_removals`（JSON）に残り、設定の確認（`config_check.inc.php`）が、ロールを開ける人（`role.edit`）に出す。「次からこの警告を表示しない」で消せる（`deprecations.md`）
- `empty_trash` は `delete_document` に依存する（完全に消す操作は削除の権限を要る）。`file_upload`・`file_edit`・`file_manager`、`exec_module` とモジュールの編集は、それぞれ別の操作の権限で、依存させない

### 画面の入口（ROUTE_OPERATIONS）

先頭で権限を確かめない画面・断片の入口は、ManagerAPI の定数 `ROUTE_OPERATIONS`（入口 → 要る操作）に書き、`manager/index.php` が振り分けの前に `canOpenRoute($action, $frame)` で 1 回だけ確かめる（通らなければエラー 3）。キーは `a` の値、シェルの部品は `1/<f の値>`（ツリーの断片は `1/nodes`）。表の値は `OPERATION_PERMISSIONS` の操作の名前で、権限の組み合わせはそちらが正。ツリーの断片・検索（a=71）は `document.view`（`view_document`）、エレメントの種類ごとの一覧（a=138〜142。テンプレート・テンプレート変数・チャンク・スニペット・プラグイン）は `element.<種類>.manage`（テンプレート変数は `element.tmplvar.manage`）、カテゴリー一覧（a=143）は `element.manager.open`。画面の先頭で確かめる入口（エレメントの編集画面の `openElementForm()`、文書の編集画面の `documentEditorDenial()` など）は表に書かない。その入口へ送る項目も `canOpenRoute()` で出し分ける（検索はサイドバー・コマンドパレット・ダッシュボードのショートカット、エレメントの種類ごとの一覧は `EvoElementList::entrances()`、カテゴリー一覧はコマンドパレットとエレメントツリーの見出しのメニュー）。シェルのツリー（`manager/frames/tree.php`）は、`1/nodes` を開けない利用者ではノードを読み込まない。エレメントツリーの断片（`a=1&f=element_nodes`）は表に載せず、`ElementTreeView` が `EvoElementList::entrances()` で種類ごとに絞る（開ける種類が無ければ空を返す）。

### エレメントの保存

エレメント 6 種（テンプレート・TV・チャンク・スニペット・プラグイン・モジュール）の保存の処理は、`canSaveElement($type, $mode)` で確かめる。既存のものの保存は `element.<種類>.save`（`save_*`）、新規の保存は `element.<種類>.create`（新規の画面と同じ `new_*` と `save_*`）。TV はテンプレートの権限（`new_template`・`save_template`）を使う（`EvoElementTypes` の `tmplvar` と同じ）。新規の画面を開けない人が、保存の処理へ直接送って新規に作ることはできない。編集の画面は、同じ判定（`isElementFormReadOnly($type)`。画面の `mode` に合わせて create か save）で、保存ボタンを出すかと、読み取り専用（`element-readonly.js`）にするかを 1 つに決める。モジュールの依存の管理（a=113）は `element.module.dependencies`（`edit_module` と `save_module`）で、入口とモジュール編集画面のリンク・説明文が同じ判定を使う。

### モジュールの実行

モジュールを実行してよいかは `ManagerAPI::canExecuteModule($moduleId)` が 1 つで決める。実行の処理（a=112。`execute_module.processor.php`）・サイドバーのモジュールの区画とコマンドパレット（`getExecutableModules()` で一覧を作る。差し替えたダッシュボードのテンプレートの `[+Modules+]` も同じ）・モジュール管理の一覧（a=106）の右クリックの「実行」が、この判定を使う。無効のモジュールは、この判定ではなく状態の話なので、呼ぶ側で除く（`getExecutableModules()` は無効を除き、a=106 は無効の行の「実行」を押せなくする）。

- `exec_module`（表の `module.execute`）を持つこと
- 管理者（`isAdmin()`）は、すべてのモジュールを実行できる
- それ以外は、`use_udperms` が有効なときだけ、モジュールのグループ（`site_module_access`）で絞る。グループの指定が無いモジュールは誰でも、指定があれば、どれかのグループの所属者だけ。所属者のいないグループだけで制限したモジュールは、管理者以外は実行できず、一覧にも出ない
- `use_udperms` が無効のときに絞らないのは、グループを付け外しする欄（`mutate_module.dynamic.php`）と保存（`save_module.processor.php`）が有効なときだけ働くので、有効だった時期の結びつきが、見えないまま効き始めないようにするため
- モジュールの画面から呼ぶ Ajax も、モジュールの実行（a=112）に POST して、この判定を通す。モジュールのフォルダーに a=112 を通らない入口のファイルを置かない（例: Doc Manager の TV の入力欄の読み込みは、`assets/modules/docmanager/bootstrap.php` の `dmAction=templatevars`）
- モジュールを実行できても、文書を変える操作は文書の権限で確かめる。Doc Manager の一括変更（`assets/modules/docmanager/classes/dm_backend.class.php`）は、項目ごとに要る操作（テンプレート・TV・並べ替え・ほかの項目・日付・作成者は `document.save`、公開・非公開は `document.publish`、公開日・公開終了日は `document.save` と `document.publish` の両方、ゴミ箱へ移す・戻すは `document.delete`）を `can()` で確かめ、対象を `documentScopeCondition()` で開ける文書に絞る（開けない文書は外して件数を知らせる）。TV は、編集画面と同じく今の利用者が変えられるもの（`templateTmplvars()`）だけを出し、書く。公開・非公開・ゴミ箱へ移す・戻すは、管理画面の一括の操作（a=121）・ゴミ箱から戻す操作（a=63）と同じく DocAPI の確かめ（`canPublishDocument()`・`unpublishCheck()`・`trashCheck()`・`restoreCheck()`。一緒に動く子孫・先祖は `movedDocumentsDenial()`）と操作（`publish()`・`unpublish()`・`trash()`・`restore()`）を使い、イベントも DocAPI が出す。公開日・公開終了日を変えると、編集画面と同じ決まり（`setPubStatus()`）で公開の状態も変わる。1 件でも確かめで止まれば何も変えない。状態を変えるのは今の値と違う文書だけ

モジュール管理（a=106）は、作成・編集できる人だけが開く。入口（サイドバーのモジュールの区画の「…」・コマンドパレット）も、画面そのもの（`modules.static.php`）の先頭の確かめも `canManageElement('module')`（`new_module` か `edit_module`）。区画は、モジュールを管理できるか、実行してよいモジュールがあるときに出る（`ManagerSidebar::hasModules()`）。`exec_module` だけのロール（投稿担当者など）は a=106 を開けず、モジュールはサイドバーのモジュールの区画から実行する。

### ManagerAPI の判定

| メソッド | 返すもの |
| --- | --- |
| `bypassesDocumentGroups()` | 文書グループの絞り込みを受けない管理者か（`isAdmin()`）。`use_udperms` は見ない（公開側の判定にも使う） |
| `restrictsByDocumentGroups()` | 管理画面で文書を絞るか（`use_udperms` が有効で、`bypassesDocumentGroups()` でない） |
| `documentAccessCondition($alias)` | 絞るときの SQL の条件式（前に `AND` を付けない。絞らないなら空文字）。副問い合わせの形で、どの問い合わせにも入れられる |
| `canAccessDocument($docId)` | 1 つの文書を開けるか |
| `canOpenWithDocumentGroups($groupIds)` | 保存前の文書グループの集合が付いた文書を開けるか（保存で文書グループを変えたあとに開けなくなる状態を作らない） |
| `tmplvarAccessCondition($alias)` | TV（テンプレート変数）の SQL の条件式。絞るかどうかは文書と同じ（`restrictsByDocumentGroups()`）。届く条件は `site_tmplvar_access` の行で決まり、文書の非公開の規則とは別 |
| `canAccessTmplvar($tmplvarId)` | 1 つの TV を扱えるか |
| `canOpenDocumentEditor($docId)` | 文書の編集画面（a=27）を開けるか。許可するリソースの範囲（`isInAllowedParents()`）・`view_document` の権限・文書グループ（`canAccessDocument()`）・未公開の文書を開けるか（`canOpenUnpublished()` と同じ条件）の順に見る。QuickManager のボタンの表示と TV の保存、下書きの保存・採用・削除・予約の取り消し（a=128・129・130・134）、採用の画面（a=133）、変更履歴のタブの中身と復元（a=154・155）が使う。開けない理由を返す `documentEditorDenial($docId)`（`invalid_id`・`out_of_range`・`no_permission`・`document_group`・`unpublished` のどれか、開けるなら空文字）が正で、編集画面の入口（a=27・131・132）・表示画面（a=3）（どちらも理由ごとにエラーの出し方を変える）と、管理画面のユーザー向けの API の 1 件の読み取りと更新（`/api/v1/manager/documents/{id}`）も同じ判定を使う。無い ID は、許可するリソースか文書グループで絞る利用者には開けない理由が返り、`view_unpublished` だけが無い利用者には返らないので、API は後者にも開けない文書と同じ 403 を返す（`api.md`） |
| `isDocumentInScope($docId)` | 文書グループの権限（`checkPermissions()`）と許可するリソースの範囲（`isInAllowedParents()`）で、その文書を操作できるか。文書の状態を変える処理（ゴミ箱へ移す・戻す・公開・非公開・完全に削除。a=6・63・61・62・121・64、削除の「元に戻す」の a=145、API の公開・非公開・削除・復元）が、DocAPI を呼ぶ前に確かめる（DocAPI の `trash()`・`restore()`・`publish()`・`unpublish()`・`purge()` は利用者の権限を見ない） |
| `moveDenial($docIds, $parentId, $currentParentId)` | 文書を今の親から別の親へ移せるか。循環と存在（`invalidParentMessage()`）、移す文書の `isDocumentInScope()`、未公開なら編集画面を開けるか（`canOpenUnpublished()` と同じ条件）、親が変わるときは移動先に置けるか（`parentChangeDeniedMessage()`）の順に見て、移せない理由（`message`）と、移す文書を操作する権限がないこと（`forbidden`）を返す。移動の処理（a=52）、ツリーのドラッグでの移動（a=146）、移動の「元に戻す」（a=145。`EvoDocumentUndo`）が、DocAPI の `move()` の前に確かめる。親が変わらない並べ替え（a=146）は兄弟の番号も書き換えるので、`parentChangeDeniedMessage()` も通し、その親の下に置ける権限を求める（範囲の頂点の文書は並べ替えられない。ロールの `move_document`・`edit_document` は呼び出し側） |
| `canCreateDocumentUnder($parentId)`・`canChangeDocumentContent($docId)` | 親の下に新規作成できるか・編集画面を通らずに中身を変えてよいか（編集画面を開いて保存できる利用者と同じ条件）。作成の API（`POST /api/v1/manager/documents`）は前者、更新の API（`PATCH …/{id}`）は後者を、値の確かめより先に見る。更新の API は、親を変えるときに移動先の `isDocumentInScope()`（最上位は `canUseRootAsParent()`）も見て、公開の項目は `publish_document` が無ければ断る。後者は名前の変更（a=147）と変更履歴の復元（a=155）も使う |
| `movedDocumentsDenial($plan)` | ゴミ箱へ移す・戻すときに一緒に動く文書（`trashCheck()`・`restoreCheck()` が返す子孫 `children` と、戻すときにゴミ箱にある先祖 `ancestors`）が、すべて `isDocumentInScope()` の中か。外のものがあれば止める理由（`access_permission_denied` と ID）を返す。管理画面のゴミ箱の操作（a=6・63・121、削除の「元に戻す」の a=145）と API の削除・復元、Doc Manager の一括変更が、選んだ文書の確かめのあとに使う。1 件でも外なら何も変えずに止める |
| `documentScopeCondition($alias)` | `isDocumentInScope()` を SQL の条件式にしたもの（`documentAccessCondition()` と `allowedDocsCondition()` を AND でつなぐ。前に `AND` を付けない。絞らないなら空文字）。文書を並べる画面が、開けない文書を出さないために使う（管理画面の検索 `manager/includes/controls/resource_search.class.php` の結果・件数・「文字として含むもの」の件数、予約の一覧 `manager/actions/report/site_schedule.static.php`、システム情報の最近の文書 `sysinfo.static.php`、Doc Manager の一括変更の対象と並べ替えの一覧） |
| `visibleDocumentsCondition($alias)` | `documentScopeCondition()` に、未公開の文書の条件（`canOpenUnpublished()` と同じ）を足した SQL の条件式（絞らないときは `1=1`）。題名から編集画面へ進める一覧（コマンドパレット・ダッシュボード）と、管理画面のユーザー向けの API の一覧（`/api/v1/manager/documents`）が使う。`view_document` の権限とゴミ箱の文書は呼ぶ側が確かめる |
| `canOpenUnpublished($published, $editedby)` | 未公開の文書の編集画面を開けるか。`view_unpublished` が無い利用者は、自分が最後に編集した文書（`editedby`）だけ。保存（a=5 の更新）が使い、名前の変更（a=147）と履歴の復元（a=155）は `canChangeDocumentContent()` の中で、編集・下書き・表示の画面と下書きの処理は `documentEditorDenial()` の中で、移動（a=52・146 と「元に戻す」）は `moveDenial()` の中で、複製（a=94）は子孫も含めて、`canOpenUnpublishedAll($docIds)` で同じ条件を確かめる |
| `canChangeDocumentContent($docId)` | 編集画面を通らずに、文書の中身を変えてよいか（編集画面を開いて保存できる利用者と同じ条件）。`document.rename`（`edit_document` と `save_document`）・`isDocumentInScope()`・未公開の文書を開けるか・公開の権限が無いなら下書きが無いことを見る。名前の変更（a=147）と、履歴の復元・削除（a=155。削除は `document.delete` も）が使う。ゴミ箱の中か・ほかの人が編集中かは見ない |
| `canPublishDocument($docId)` | 文書を公開してよいか。`view_unpublished` が無い利用者は、自分が公開した文書（`publishedby`）だけ。公開の処理（a=61・121）と Doc Manager の一括の公開が使う |
| `can($operation)` | 操作から必要なロールの権限を表（`OPERATION_PERMISSIONS`）から引いて判定する。文書の操作の入口・エレメントの管理・ロールとユーザーの管理の入口・テンプレートと TV の複製などが使う（前の節。知らない操作は `InvalidArgumentException`） |
| `canCreateDocumentUnder($parentId)` | 親の下に新規作成の画面を開けるか。新規作成の権限（`can('document.create')`）・範囲・親の文書グループを見る。ルート（親が 0 以下）は `canUseRootAsParent()`。コマンドパレット・ダッシュボード・ツリー・文書一覧・QuickManager（追加ボタン・カスタムの「new」ボタン・本文中の新規作成ボタン）が使う |
| `deleteDocumentGroup($groupId)` | 文書グループの削除（印の節） |
| `documentGroupDeletionImpact($groupId)` | 文書グループを消すと起きること（非公開でなくなる文書の数・両側の結びつき・TV の制限。印の節） |
| `documentGroupDeleteDenial($groupId)` | 文書グループを削除してよいか（両側に結びつきがあれば両方の権限が要る。印の節） |
| `isAllowroot()` | `udperms_allowroot` の設定を管理者の判定込みで返す（`bypassesDocumentGroups()` または `udperms_allowroot`）。`use_udperms` は見ないので、ルートに置けるかの判定には使わず `canPlaceAtRoot()` を使う |
| `canUseRootAsParent()` | ルートを親にできるか。`canPlaceAtRoot()` と `isInAllowedParents(0)` の両方。新規作成の権限は見ない。`canCreateDocumentUnder()`・`parentChangeDeniedMessage()`・親の選択・移動の画面・ツリーのドラッグが使う |
| `canPlaceAtRoot()` | 文書をルート（親が 0）に置いてよいか（`use_udperms` が無効、または `isAllowroot()`）。許可するリソースの範囲（`isInAllowedParents(0)`）は混ぜない別の判定 |
| `isInAllowedParents($id)` ほか | 許可するリソースの範囲の判定（次の節） |
| `isAdmin()` | 定義は「管理者」の判定の節。同じ式を書き写さずにこれを呼ぶ |
| `limitRolePermissions($permissions)` | 持たない権限を 0 にする（管理者なら何も変えない）。ロールの保存が、権限の依存より先に通す |
| `canGrantRole($role)` | ロールの行を渡して、渡せるロールか。利用者のロールの選択肢と保存が使う。`canEditRole()`・`canManageUser()` もこれに従う |
| `ManagerAPI::isAdminRole($role)` | ロールの行の権限の値が、管理者のロールのものか（「管理者のロール」の節） |
| `isLastAdminUser($userId)`・`isLastAdminRole($roleId)` | ログインできる管理者が、そのユーザーだけか・そのロールの利用者だけか。ユーザーとロールの保存が使う |
| `canEditRole($role)` | そのロールを保存・削除してよいか（自分のロールと渡せないロールは偽）。ロールの保存・削除の処理と編集画面 |
| `canManageUser($userId, $roleId)` | その管理ユーザーを変更・削除してよいか（自分は真）。利用者の保存・削除の処理、編集画面、一覧 |
| `hasDocumentGroupCollision()` | 文書グループの「衝突」の知らせを出すか（出すグループがあるのに所属が 0 で、管理者でなく、グループの権限のどちらかを持つ）。文書の編集画面が使う |
| `canManageElement($type)` | テンプレート・テンプレート変数・スニペット・チャンク・プラグイン・モジュールの管理を開けるか（`new_X` または `edit_X`。表の `element.<種類>.manage`。テンプレート変数はテンプレートの権限）。カテゴリー一覧（a=143）に数を出す種類（`category_list.static.php`）、サイドバーのモジュールの区画の「…」とコマンドパレットのモジュール管理の入口が使う。種類ごとの一覧（a=138〜142）の入口は、同じ操作を `ROUTE_OPERATIONS` で見る（知らない種類は `InvalidArgumentException`） |
| `canOpenElementManager()` | カテゴリー一覧（a=143）を開けるか（表の `element.manager.open`。テンプレート・スニペット・チャンク・プラグインのどれかの `element.<種類>.manage`）。a=143 の入口（`ROUTE_OPERATIONS`）と同じ操作を見る。入口の項目は `canOpenRoute(143)` で出し分けるので、本体はこのメソッドを呼ばない |
| `canExecuteModule($moduleId)` | そのモジュールを実行してよいか（前の節）。実行の処理・モジュールの一覧（`getExecutableModules()`）・モジュール管理の一覧が使う |
| `getExecutableModules()` | 実行してよい（無効でない）モジュールの一覧（`id`・`name`・`icon`）。サイドバー・コマンドパレット・プレースホルダ `Modules` が使う |
| `canSaveAnyElement()` | いずれかのエレメントを保存できるか（表の `element.<種類>.save` のどれか）。カテゴリーの削除・名前の変更とカテゴリー一覧（a=143）の変更・削除の欄が使う |
| `canSaveElement($type, $mode)` | そのエレメントを保存してよいか。新規（`$mode` が `new`）は `element.<種類>.create`、それ以外は `element.<種類>.save`（前の節）。エレメント 6 種の保存の処理が使う |
| `isReadOnlyElementEditScreen()` | 今開いている画面が、エレメントの編集画面を読み取り専用で出す画面か。管理画面の各要求で active_users に編集中の id を記録するとき、読み取り専用なら id を 0 にする（`editLockedBy()` に数えられず、保存できる人を止めない） |
| `isElementFormReadOnly($type)` | エレメントの編集画面を読み取り専用で出すか（`canSaveElement()` を画面の `mode` で引いた結果の否定）。保存ボタンを出す条件と読み取り専用にする条件、`openElementForm()` が編集中のほかの人を確かめるか（`editLockedBy()`。読み取り専用の人は確かめず、エラー 5 で止めない）の判定が使う |
| `canOpenRoute($action, $frame)` | 画面・断片の入口を開けるか（表の `ROUTE_OPERATIONS`。表に無い入口は true）。`manager/index.php` が振り分けの前に使う |

### DocumentParser の判定

| メソッド | 返すもの |
| --- | --- |
| `checkPermissions($docid, $duplicateDoc)` | 文書グループの面で扱ってよいか。管理者・`use_udperms` が無効・ルートの扱いを先に決め、それ以外は `canAccessDocument()`。モジュール・プラグインからも呼べる公開の API |
| `managerBypassesDocumentGroups()` | 公開側で、管理画面にログイン中の利用者が絞り込みを受けないか（`isLoggedIn('mgr')` かつ `bypassesDocumentGroups()`）。ログインしていなければ ManagerAPI を読み込まない。`use_udperms` は見ない（`privateweb` の判定に使う） |
| `webDocumentAccessCondition($alias, $docid)` | 公開側で見せてよい文書の条件の式。今開いているページを 1 件で読むときだけ、管理者に条件を外す |
| `getDocumentObject()`・`getDocuments()`・`getPageInfo()`・`getAllChildren()`・`getActiveChildren()`・`getDocumentChildren()` | 取得の関数。管理画面側（`isFrontend()` が偽）は `documentAccessCondition()`、公開側は `webDocumentAccessCondition()` を使う |

ページキャッシュの読み込みの確認（`manager/includes/traits/document.parser.cache-config.trait.php` の `getCache()`）も、公開側の分岐と同じく `managerBypassesDocumentGroups()` を使う。

### ルートに置けるか

文書を変える処理（保存・移動・複製）と、ツリー・文書一覧・親の選択・QuickManager の表示は、ルート（親が 0）に置けるかを `canPlaceAtRoot()` で決める。新規作成の入口（ダッシュボード・ツリー・文書一覧・QuickManager の追加ボタン）は、すべて `canCreateDocumentUnder(0)` と同じ意味で決める。文書グループへのアクセス（`checkPermissions()`）は、ルートには使わない。許可するリソースの範囲は別の判定で、ルートでは入口ごとに `isInAllowedParents(0)` も重ねて確かめる。

| 入口 | 判定 |
| --- | --- |
| ツリーの「ルートに新規作成」（`manager/frames/tree.php`）・文書一覧のルートの作成ボタン（`resources_list.static.php`） | `canCreateDocumentUnder(0)`（新規作成の権限と `canUseRootAsParent()`） |
| 親の選択のルートの項目（`parent_picker.dynamic.php`） | `canUseRootAsParent()`（新規作成の権限は不要） |
| ツリーの上の新規作成のボタン（`manager/frames/tree.php`）・ダッシュボードのショートカット（`dashboard_cards.class.php`）・コマンドパレット | `canCreateDocumentUnder(0)` |
| 保存後の「続けて新規」（`save_resource.processor.php` の `goNextAction()`） | 親がルートで `canCreateDocumentUnder(0)` が偽なら、「続けて編集」に戻す。新規作成の画面（a=4・72）そのものは止めない（フォームで親を選べるため） |
| 新規作成の保存・保存での親の変更（`EvoDocumentSave`。`manager/includes/document_save.class.inc.php`） | 新規は、親がルートなら常に `canPlaceAtRoot()`、それ以外の親は `checkPermissions()`。更新は、文書そのものを開けるかを先に確かめ、親が変わるときだけ、親がルートなら `canPlaceAtRoot()`、それ以外の親は `checkPermissions()` |
| 移動（`move_document.dynamic.php`・`move_document.processor.php`） | 画面は、ルートを選ぶ操作を `canUseRootAsParent()` で受け付けるか決める。処理は、移す文書それぞれの範囲を見たあと、親が変わるときに `parentChangeDeniedMessage()` で決める（拒否は `alertAndQuit()`） |
| 複製（`duplicate_content.processor.php`・`checkPermissions($docid, true)`） | 複製元の親がルートなら `canPlaceAtRoot()` |
| QuickManager の追加ボタン（`canCreateDocumentUnder()`） | ルートは `canCreateDocumentUnder(0)` 経由で `canUseRootAsParent()` |

## 許可するリソース（allowed_parents）

利用者ごとの設定 `allowed_parents` に、編集を許可する親の文書の id（空白・カンマ・`|` 区切り）を書く。ユーザー編集画面の「許可するリソース」で、空なら制限しない。0 を含めるとサイト全体を許可する。

自分の「許可するリソース」を変えられるのは管理者だけ（「権限を渡せる範囲」）。

文書がこの範囲の中かの基準は 1 つで、`ManagerAPI::isInAllowedParents($id)` が正。許可した親の文書そのものか、その子孫（深さの制限なし、削除済みも含む）なら範囲の中。設定が空、または 0 を含むときは制限なし（0 を含まないとき、ルートは範囲の外）。設定があるのに正しい ID が 1 つも無いときは、すべて範囲の外。範囲を使う判定は、すべてこの基準にそろえてある。

| メソッド | 返すもの | 使う場所 |
| --- | --- | --- |
| `isInAllowedParents($id)` | 1 つの文書が範囲の中か。祖先を `getAncestorIds()` で DB の親からたどる | 文書の編集画面と表示画面（a=3）の入口（`documentEditorDenial()` 経由）・`canOpenDocumentEditor()`・`canCreateDocumentUnder()`・リソース一覧のボタン・戻り先・パンくず（`manager/actions/document/resources_list.static.php`）・文書を変える処理（保存・移動・複製・公開の切り替え・削除・元に戻す・ドラフトの保存と公開など。`manager/processors/document/` 以下）・移動先の親の確認（`parentChangeDeniedMessage()`） |
| `allowedDocsCondition($alias)` | 範囲の中の文書に絞る SQL の条件式（前に `AND` を付けない。制限なしなら空文字）。許可した親から子孫の ID を集めて `IN` で絞る | ツリーの子の問い合わせ（`manager/includes/controls/resource_tree_view.class.php`）・親の選択・`documentScopeCondition()`（管理画面の検索・予約の一覧・システム情報・Doc Manager） |
| `isInAllowedDocs($id)` | 範囲の中か（頂点へたどる途中の祖先は含まない）。答えは `isInAllowedParents()` と同じで、行ごとには問い合わせない（`getUserAllowedDocs()` のキャッシュを見る）。表示用 | ツリーの行の `is-out-of-scope`（ドラッグで動かせない・落とせない印）・`isContainAllowed()` |
| `getUserAllowedDocs()` | 範囲の中の文書の ID の配列。戻り値は 3 通りで、制限なしは `[]`、正しい ID が 1 つも無いときは `''`、それ以外は ID の配列（リクエスト内でキャッシュ） | `allowedDocsCondition()`・`isInAllowedDocs()` |
| `isContainAllowed($id)` | ツリー・一覧に出してよいか。範囲の中、または範囲の頂点へたどる途中の祖先なら true。行ごとには問い合わせない（最初の 1 回だけ `getUserAllowedDocs()` と `allowedParentAncestorIds()` が読んでキャッシュする） | ツリーとリソース一覧の行 |
| `allowedParentAncestorIds()` | 許可した親それぞれの祖先の ID（ツリーに出す・初期に開くために使う） | ツリーの初期表示（`manager/frames/tree.php`）・`isContainAllowed()` |
| `isAllowed($id)` | `isInAllowedParents()` と同じ判定。`$id` が 0 のときはリクエストの `pid` を見る（`pid` が無ければ true）。外部のコードが使うことがあるので残している | 新しいコードは `isInAllowedParents()` を使う |

新規作成の画面（a=4・72）は、作成先の親の範囲を保存の処理が確かめる。`id` を付けた要求は、その文書を読むので、入口でその文書の範囲を `isInAllowedParents()` で確かめる。

## 分かっている課題

未解決の課題。判定を ManagerAPI に集める方向で扱うものが多い。

| Issue | 内容 |
| --- | --- |
| #1394 の続き | 保存の処理（`EvoDocumentSave::updateDenial()`）の親の切り分けは、範囲の確認の順序と拒否の出し方が `parentChangeDeniedMessage()` と違うため寄せていない |
| `core-issues.md` | 公開側の文書の取得で、Web 側の非公開の扱いが関数ごとに違う（「公開側の文書の取得で、Web 側の非公開の扱いが関数ごとに違う」の項） |

## 関連ドキュメント

- `architecture.md`: 処理フローと、`DocumentParser` の位置づけ
- `core-issues.md`: コア課題（公開側の取得の関数ごとの違い）
