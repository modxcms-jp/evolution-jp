# やりたいことから探すメソッド

PHP の処理を書く前に、使える既存のメソッドを、やりたいことから探すための一覧。この資料は入口で、使い方の正本は各メソッドの docblock と、表の右に挙げた資料とする。ここには使い方を書き写さない。

画面の部品（JS・CSS）は `assets/docs/manager-components.md`、リクエスト値の取り出しは `assets/docs/request-input.md` を見る。

## 足すときの決まり

- 1 行に、やりたいことと使うメソッドを書く。似たメソッドとの違い（削除済みを含むか・キャッシュを使うか・権限を見るか など）だけを短く添える
- 似たメソッドが 2 つ以上あるときは、それぞれの docblock に、もう一方への案内とこの資料の節への案内を書く（探している途中で読むのは docblock なので、そこで正しいメソッドへたどり着けるようにする）
- 載っていない処理を書きかけたら、先に grep（`ancestor`・`parent`・`children` のように、やりたいことの英語の言い方で）で探す。既存のメソッドが見つかったら、その行をここに足す
- 新しいメソッドを足したときも、同じ用途のものが無いかをここで確かめ、行を足す

## 文書の木をたどる

| やりたいこと | 使うもの | 削除済み | 違い・注意 |
| --- | --- | --- | --- |
| 親の ID を 1 つ | `evo()->getParentID($id)`（ヘルパーは `parent()`） | たどらない | キャッシュする。表側でも使う |
| 祖先の ID を近い順に（表側・削除済みは要らない） | `evo()->getParentIds($id, $height)` | たどらない（削除済みの文書を渡すと空） | 戻り値は `[子の ID => 親の ID]`。既定は 10 段まで。キャッシュする |
| 祖先の ID を近い順に（管理画面・削除済みも） | `manager()->getAncestorIds($id)` | たどる | DB を直接たどり、深さの上限なし。循環しても止まる。根から順に欲しいときは `array_reverse()` |
| 根の直下（または `$top` の直下）にある祖先 | `evo()->getUltimateParentId($id, $top)`（ヘルパーは `uparent()`） | たどらない | 20 段で打ち切る。`$id` が `$top` の直下なら `$id` 自身 |
| 兄弟の ID（自分を含む） | `evo()->getSiblingIds($id)` | 除く | |
| 子孫の ID（表側・削除済みは要らない） | `evo()->getChildIds($id, $depth)` | 除く | キーは「パス/別名」なので、別名が重なる文書（別名の重複を許すサイトや、`use_alias_path` が無効なサイト）は 1 件しか返らない。公開・非公開では絞らない |
| 子孫の ID（管理画面・削除済みも） | `evo()->doc->descendants($id)` | 含む（値がゴミ箱にあるか） | `$id` 自身は含まない |
| 直下の子の行（公開中だけ） | `evo()->getActiveChildren($id, ...)` | 除く | 文書グループの権限で絞る |
| 直下の子の行（公開・削除の状態を選ぶ） | `evo()->getDocumentChildren($id, $published, $deleted, ...)` | 引数で選ぶ | 文書グループの権限で絞る。`$customWhere` はそのまま SQL に入る |
| 直下の子の行（状態で絞らない） | `evo()->getAllChildren($id, ...)` | 含む | 公開・非公開でも絞らない。文書グループの権限では絞る |
| 子があるか（管理画面） | `evo()->doc->hasLiveChildren($id)`・`idsWithChildren($ids, $liveOnly)` | `$liveOnly` で選ぶ | 何件かは数えない |
| ゴミ箱にある文書の ID | `evo()->doc->trashedIds()` | 削除済みだけ | |

## 権限を確かめる

判定の一覧と使い分けは `assets/docs/permissions.md` を正本とする。やりたいことから引く入口だけを並べる。

| やりたいこと | 使うもの | 詳しくは |
| --- | --- | --- |
| 操作（文書の保存・削除など）をしてよいか | `manager()->can($operation)` | `assets/docs/permissions.md` の「操作と必要な権限（OPERATION_PERMISSIONS）」 |
| 権限のキーを持っているか | `hasPermission($key)` | `assets/docs/permissions.md` の「権限の読み方（hasPermission）」 |
| 管理者（絞り込みを受けない）か | `manager()->isAdmin()`・`bypassesDocumentGroups()` | `assets/docs/permissions.md` の「「管理者」の判定」 |
| ロールを人に渡せるか（自分の持つ権限に収まるか） | `manager()->canGrantRole($roleRow)`。持たない権限を外すのは `limitRolePermissions($permissions)` | `assets/docs/permissions.md` の「権限を渡せる範囲」 |
| ロールを保存・削除してよいか | `manager()->canEditRole($roleRow)`（自分のロールは偽） | 同上 |
| 管理ユーザーを変更・削除してよいか | `manager()->canManageUser($userId, $roleId)`（自分は真） | 同上 |
| ロールの行が管理者のロールか | `ManagerAPI::isAdminRole($role)`。最後の管理者かは `manager()->isLastAdminUser($userId)`・`isLastAdminRole($roleId)` | `assets/docs/permissions.md` の「管理者のロール」 |
| 文書の状態を変えてよいか（ゴミ箱・公開・完全削除の前） | `manager()->isDocumentInScope($id)` | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 編集画面・表示画面・新規作成の画面を開けるか | `manager()->documentEditorDenial($id)`・`canCreateDocumentUnder($parent)` | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| ロールの権限を、権限の依存の表に合わせる（足さずに外す。DB には触れない） | `manager()->normalizeRolePermissions($permissions)`（外した権限名は `removed`）。表そのものは `permissionDependencies()` | `assets/docs/permissions.md` の「権限の依存（PERMISSION_DEPENDENCIES）」 |
| 一覧の SQL を、開ける文書に絞る（管理画面に文書の題名・件数を並べる） | `manager()->documentScopeCondition($alias)`（文書グループと、許可するリソースの範囲の両方） | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 一覧の SQL を、編集画面を開ける文書に絞る（題名から編集画面へ進める一覧。未公開の閲覧の権限も見る） | `manager()->visibleDocumentsCondition($alias)` | 各 docblock |
| 一覧の SQL を、文書グループだけで絞る（許可するリソースの範囲は見ない） | `manager()->documentAccessCondition($alias)`。範囲を別に絞る所（ツリーは `allowedDocsCondition()` を足す）か、範囲を問わない所（公開側のスニペット・パーサー）で使う | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 許可するリソースの範囲の中か | `manager()->isInAllowedParents($id)`（保存の判定）・`isContainAllowed($id)`（表示だけ） | `assets/docs/permissions.md` の「許可するリソース（allowed_parents）」 |

## 文書の状態を変える

`evo()->doc`（DocAPI、`manager/includes/extenders/ex_docapi.php`）を使う。どれも利用者の権限は見ないので、呼ぶ前に `isDocumentInScope()` などで確かめる。キャッシュの消去は、`create()`・`update()`・`rename()` のほかは呼び出し側で行う。

| やりたいこと | 使うもの | 詳しくは |
| --- | --- | --- |
| 作る・更新する | `create()`・`update()`（TV は `saveTV()`） | 各 docblock |
| ゴミ箱へ移す・戻す | `trashCheck()` → `trash()`、`restoreCheck()` → `restore()`（`*Check()` の `code` は、止める理由の種類） | `assets/docs/deprecations.md` の「DocAPI の delete()」 |
| 移動する（親を変える） | `manager()->moveDenial()`（移せるか）→ `moveAliasConflicts()`（エイリアスの重なり）→ `move()`。知らせと「元に戻す」は `EvoDocumentUndo::noticeMoved()` | `assets/docs/manager-notice.md` の「元に戻す（リソースの移動・削除）」 |
| 同じ親の中で並べ替える（`menuindex`） | `placeBeside($id, $refId, $after)`（隣の文書の前か後ろへ。必要な兄弟だけ番号をずらす）。番号の計算だけなら `EvoSiblingOrder::plan()` | docblock・`assets/docs/manager-shell.md` のドラッグの項 |
| 名前（題名・メニュータイトル・エイリアスのどれか 1 つ）だけを変えて保存する | `rename($id, $field, $value)`。イベントとキャッシュの消去まで行う | docblock・`assets/docs/manager-shell.md` の「名前の変更」 |
| 移動などの前後で、公開側の URL が変わったかを比べる | `urlPaths($ids)`（保存されている値から組み立てる。`makeUrl()` は結果を要求のあいだ覚えるので、同じ要求の中では比べられない） | docblock |
| 完全に削除する | `purgeCheck()` → `purge()`（全件は `trashedIds()` を渡す） | `assets/docs/manager-shell.md` の「リソースの右クリックメニュー」 |
| 公開・非公開にする | `publish()`・`unpublish()`（公開し直してよいかは `manager()->canPublishDocument()`） | 各 docblock |

## 編集画面と同じ手順で文書を保存する

`EvoDocumentSave::create($form, $groupIds, $clearCache)`・`update($id, $form, $groupIds, $clearCache, $sent)`（`manager/includes/document_save.class.inc.php`）。権限と値の確かめ、イベント、キャッシュ、変更履歴まで編集画面の保存と同じ。`$form` は編集画面と同じ名前の値で、全項目を渡す（渡さない項目は空になる）。一部の項目だけを変えるときは、今の値に重ねた `$form` と、変える項目の名前の `$sent` を `update()` に渡す。返り値の `reason` が空でなければ止めている（`architecture.md` の「文書の保存」）。

## 保存する値を整える

`evo()->doc`（DocAPI）を使う。どれも DB は書かない（保存は `create()`・`update()`）。公開の項目を決めるもの（`normalizeForSave()` の `new`・`publishFieldsForUpdate()`・`publishedonForSave()`）は `publish_document` の権限を見る。権限と利用者の ID は引数で渡せる（渡さなければログイン中の利用者の値）。公開側から呼ぶときは引数で渡す。

| やりたいこと | 使うもの | 詳しくは |
| --- | --- | --- |
| 編集画面の保存と同じ整形をかける（エイリアス・contentType・日付・published など） | `normalizeForSave($form_v, $mode, $canPublish, $userId)`（`[値, 理由]` を返す。止めない） | 各 docblock |
| 更新の保存で、公開の権限と今の値から公開の項目を決める | `publishFieldsForUpdate($f, $existing, $canPublish, $userId)`・`publishedonForSave($f, $timestamp, $canPublish)` | 各 docblock |
| エイリアスの自動の付与・重複の確かめ | `aliasForSave()`・`findDuplicateAlias()`（見つかった文書の ID を返すだけ） | 各 docblock |
| 新規作成の画面の初めの値（テンプレート・並び順・連番のエイリアスなど） | `newDocumentDefaults($parent, $type)`。テンプレートだけなら `defaultTemplate($parent)` | 各 docblock |
| 子があれば isfolder を 1 にする値（保存の前に使う） | `isfolderForSave()` | 各 docblock |
| 親を isfolder=1 にする・子が無くなった前の親を 0 にする（保存のあとに DB を更新する） | `markAsFolder()`・`unmarkEmptyFolder()` | 各 docblock |
| 題名などが列の長さを超えていないか（通常の保存・下書きの保存と採用が共通） | `tooLongReason($values)`（最初に超えた項目の理由を返す）・`tooLongMessage($field)`（警告の文） | 各 docblock |
| ウェブリンクの本文（リンク先）を保存の形にする（URL は文書の ID、タグは除く） | `referenceContentForSave($content)` | 各 docblock |
| 本文の Data URI の画像をファイルにするか | `shouldConvertDataUri($fields)` | `assets/docs/datauri-conversion.md` |

## 要素のプロパティを扱う

スニペット・プラグイン・モジュールのプロパティ（既定の引数）。定義は manifest.json か DB の `definitions`、サイトの利用者の設定値は `properties` 列の `values`（`element-manifest.md`）。どれも `EvoElementProperties`（`manager/includes/element_properties.class.inc.php`）。管理画面の表と保存は `EvoElementPropertiesForm`（`manager/includes/element_properties_form.class.inc.php`）。

| やりたいこと | 使うもの | 詳しくは |
| --- | --- | --- |
| 実行時に渡す値（既定値と設定値を合わせたもの）を DB の行から作る（manifest.json を読めない行は `null`。その要素は実行しない） | `EvoElementProperties::runtimeValues($row)`（`parseProperties()` は旧形式の文字列を読むためのもの） | `element-manifest.md` |
| 画面のために、行の状態（manifest.json が読める・読めない・DB の定義だけ・どちらも無い）と定義・設定値を調べる | `EvoElementProperties::inspect($row)`（読めない理由を返す） | 各 docblock |
| 管理画面のフォームの値から設定値を作る（型・選択肢・足す名前を確かめる） | `EvoElementProperties::valuesFromForm()`。保存の処理は `EvoElementPropertiesForm::fromPost($type, $id)`。値の比べ方は `EvoElementProperties::sameValue()` | 各 docblock |
| 編集画面に「プロパティ」タブ（表・追加のパラメーター・状態の知らせ）を出す | `EvoElementPropertiesForm::tab($type, $row, $input, $leadingRows)` | `element-manifest.md` の「管理画面」 |
| 編集画面に識別子・バージョン・manifest.json の場所の行を出す | `EvoElementPropertiesForm::render($type, $row)`（カテゴリー・説明の近く） | `element-manifest.md` の「管理画面」 |
| 一覧の説明の前に版を置く | `element_version_html($version)`（`helpers.php`。説明は `element_description_html()`） | 各 docblock |
| エレメントの一覧（a=138〜142）の、絞り込みに合う全件の id（件数は `count($ids)`）と 1 ページ分の行（SQL で絞る）・URL の状態・並べ替え・表の列 | `EvoElementList::ids($type, $filters)`・`rows($type, $filters, $orderBy, $offset, $limit)`・`filters()`・`links($type, $filters)`・`orderBy()`・`columns($type)` | `data-table.md` の「戻り先で状態を引き継ぐ」 |
| エレメントを一覧から消したあとの戻り先（今の絞り込み・ページ・並べ替えと、プラグインの refresh を引き継ぐ） | `EvoElementList::returnUrl($type, $refresh = true)`（足す引数だけは `returnParams($type)`） | `data-table.md` の「戻り先で状態を引き継ぐ」 |
| エレメントの一覧の行のメニューの項目・隠す条件・アイコンの画像 | `EvoElementList::menuItems($type, $menuOperations)`・`menuHide($type)`・`menuOperations($type)`（一覧。エレメントツリーは `EvoElementTypes::operations($type)`）・`icon($type)`（メニューへの足し方は `ContextMenu::addItems()`） | `data-table.md` |
| エレメントの一覧からのまとめての操作（削除・カテゴリーの変更・有効と無効・公開と非公開）の、できる操作・操作できない id と理由・実行 | `EvoElementOperation::available($type)`・`problems($type, $op, $ids)`・`run($type, $op, $ids, $category, $onDone)`（操作の一覧は `EvoElementTypes::operations($type)`。編集中の複数の対象は `manager()->editLocks($action, $ids)`） | `permissions.md`・`events-and-plugins.md` |
| エレメントをゴミ箱へ移す・戻せない理由・戻す・完全に消す・ゴミ箱の一覧と件数と名前で引く | 削除は `manager()->deleteElement($type, $id, $trashId)`（イベントつき。`$trashId` はゴミ箱の行の id を受け取る）。削除の知らせと「元に戻す」は `EvoElementTrashList::noticeDeleted($type, $count, $trashIds)`。`EvoElementTrash::trash()`・`problems($trashIds)`・`restore($trashId)`（まとめて戻す順は `restoreOrder($rows)`。親が先）・`purge($trashIds)`・`rows($type)`・`counts()`・`find($type, $name)`（新しく削除した 1 件。プラグインは有効なまま削除した行を優先）。権限・CSRF・`evo()->clearCache()`・管理操作ログは呼び出し側 | 各 docblock |
| ゴミ箱の画面（a=149）で扱える種類（削除の権限がある種類）・件数・URL・一覧からの入口 | `EvoElementTrashList::types()`・`counts()`・`total()`・`url($type)`・`entryLink($type)` | `permissions.md` |
| エレメントの行に書く作成日時・更新日時（記録する種類か・新しい行と利用者の操作で足す値。記録する経路と記録しない経路は docblock） | `EvoElementTypes::stampFields($type, $created, $edited = true)`（種類の定義の `timestamps`。呼び出しは保存・複製・a=144・a=118・a=137・`EvoElementInstaller`） | `data-table.md`・`element-manifest.md` |
| エレメントの検索が「内容」として探す列（本文の列。テンプレート変数は見出し・既定値・オプション値） | `EvoElementTypes::contentFields($type)` | 各 docblock |
| 同梱の要素（manifest.json・旧い雛形）を DB に登録・更新する（インストーラー・CLI・マイグレーションから） | `EvoElementInstaller`（`manager/includes/element_installer.class.inc.php`）の `catalog()` → `plan($catalog, $isUpgrade)` → `install($manifest, $options)`。失敗は `EvoElementInstallException`。インストーラーの選択から入れるかを決めるのは `EvoElementInstaller::isSelected()` | `element-manifest.md` の「インストーラー」 |
| 同梱の要素の本体が、同梱のままか手直しされたものかを調べる | `EvoElementBody::state($manifest, $body)`（`current`・`past`・`modified`）・`isBundledBody()`（`manager/includes/element_body.class.inc.php`） | `element-manifest.md` の「手直しの見分け」 |
| 同梱の要素の本体を、同梱のファイルと DB のどちらから実行するか切り替える | `EvoElementBody::bundledManifest($type, $row)` → `switchSource($type, $row, $manifest, $source)`（同上） | 編集画面（a=153）と CLI の `element:body` が使う。権限は呼び出し側で確かめる |

## 下書きを扱う

下書きの項目・状態・採用の流れは `assets/docs/drafts.md` を正本とする。`EvoDraftStore` は下書きの行、`EvoDraftAdoption` は値の規則と文書への採用を受け持つ（どちらも静的。`require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php'` で両方読める）。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 下書きの行を読む（有無・状態・日時） | `EvoDraftStore::find($docid)` | 無ければ null。状態は `DRAFT`・`SCHEDULED`・`FAILED` |
| 下書きの中身を読む | `EvoDraftStore::content($docid)`・`decode($row)` | `EvoDocumentContent::FIELDS` と `tv<数字>` だけ。壊れていれば、`content()` は空、`decode()` は false |
| 下書きに入れる値を整える（保存・採用が共通） | `EvoDraftAdoption::normalize($doc, $fields)` | `[値, 理由]`。DB は書かない。公開側から呼べる |
| フォームの値から、保存する値を作る | `EvoDraftAdoption::valuesForSave($doc, $fields, $existing)` | テンプレートに無い TV を落とす。変えられない TV は、保存済みの下書き（`$existing`）の値を引き継ぐ。既定値と同じ値は空にする |
| 下書きを保存する・消す | `EvoDraftStore::save($docid, $values)`・`delete($docid)` | `save()` は状態と予約の日時を変えない |
| 予約する・取り消す | `EvoDraftAdoption::schedule($docid, $pubDate)`・`EvoDraftStore::cancelSchedule($docid)` | 前者は採用できない理由を返す。`pub_date` は取り消しても残る |
| 採用する（今すぐ・予約の時刻） | `EvoDraftAdoption::adoptNow($docid)`・`adoptDue($now)` | 権限は呼び出し側。後者は `updatePublishStatus()` だけが呼ぶ |
| 失敗の理由を文にする | `EvoDraftAdoption::failureMessage($row)` | 行はコードで持つ |
| 文書の中身の項目（題名・本文など）を文書へ書く | `EvoDocumentContent::writeFields($docid, $fields, $extra)`（`manager/includes/document_content.class.inc.php`） | 中身の項目は `EvoDocumentContent::FIELDS`。整形・権限・イベント・キャッシュの消去はしない。TV は、このあとに `DocAPI::saveTmplvars()` で書く |
| 文書の中身を読む | `EvoDocumentContent::read($docid)` | 7 項目と、テンプレートに割り当てた TV の値（既定値のままなら null） |
| 文書の中身を書く処理で、変更履歴を残す | `EvoDocumentRevision::before($docid)`・`after($docid, $source, $userId)`（`manager/includes/document_revision.class.inc.php`） | 書く前と後に呼ぶ。決まりは `assets/docs/revisions.md` |
| 文書を過去の内容へ戻す・履歴を消す | `EvoDocumentRevision::restore($revisionId, $keys, $baseHash, $userId)`（戻せない理由を返す）・`delete($docid, $revisionId)` | 権限と編集中の確かめは呼ぶ側。`assets/docs/revisions.md` の「復元」 |
| 「変更履歴」のタブを画面に足す・2 つの内容で違う項目 | `EvoDocumentRevisionView::tabHtml($docid)`・`EvoDocumentRevision::changes($before, $after)` | `assets/docs/revisions.md` の「画面」 |

## サイトを上げる（アップデート）

使い方の正本は `EvoSetup`・`EvoMigrator`・`EvoReleaseSource`・`EvoUpdateCheck`・`EvoSystemUpgrade`・`EvoUpgradeDbCheck` の docblock と `assets/docs/migrations.md`・`online-update.md`。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 既存のサイトを今のコードに合わせる（マイグレーションから後片付けまで） | `(new EvoSetup($log))->upgrade($options)` | 手順の並びはここだけ。Web のアップデーターと CLI の `migrate` が呼ぶ。画面に出さず、出来事の配列を返す。手順を別の場所に書き写さない |
| アップデート待ちか | `(new EvoMigrator())->updatePending()`（管理画面は `manager()->isUpdatePending()`） | 未適用のマイグレーションがある、または `settings_version` が本体のバージョンと違う。`hasPending()` は未適用のマイグレーションだけ |
| 未適用のマイグレーションだけを流す | `(new EvoMigrator())->run()` | 残りの手順（表の作成・イベント名・要素など）は行わない。サイトを上げるときは `upgrade()` を使う |
| GitHub のリリースを取得して、取るものを選ぶ | `EvoReleaseSource::releases()`・`pick()`・`newestOfOtherSeries()`・`get()` | 系列の判定もここ（`series()`）。失敗は `RuntimeException` |
| 新しいバージョンがあるか | `(new EvoUpdateCheck())->notice(EvoMigrator::codeVersion())` | 記録を読むだけで通信しない。取りに行くのは `run()`（`ONLINE_UPDATE` と間隔に従う） |
| 本体のファイルを新しいバージョンに差し替える（検証・巻き戻しを含む） | `EvoSystemUpgrade` | 呼ぶ順は docblock。出力しない。DB のアップデートは含まず、差し替えのあとに別のプロセスか次のリクエストで行う（`online-update.md` の「処理のクラス」） |
| 差し替えずに、何が変わるか・リンクや書き込みで止まるかを調べる | `EvoSystemUpgrade::inspect()` | `prepare()` と違い、何も書かない |
| DB のアップデートが途中で止まる条件を調べる | `EvoUpgradeDbCheck::problems()` | 何も変えない。当たった問題を順に返し、文は呼ぶ側が作る |
| アップデートのファイル操作（zip の項目の検査・上書き・巻き戻しなど） | `EvoUpgradeFiles` | 差し替えのあとも使えるよう、本体のほかのコードに頼らない。ふだんのファイルの削除は下の「ファイルを消す」 |

## 値を加工する

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| タグの修飾子（`strip_tags`・`limit`・`date` など）を PHP の値に当てる | `evo()->filter($value)->stripTags()->limit(100)->get()` | 値と引数のタグを解析しないので、利用者の入力に使える。タグの展開が要るときは `evo()->applyFilter($value, $modifiers)`（`assets/docs/modifiers.md` の「filter() と applyFilter() の使い分け」） |
| 文字列に書かれたタグを、評価せずに木にする・書き方を調べる | `new EvoTagSyntax($source)` の `nodes`、`EvoTagSurvey::inspect($source, $inDocument)` | `manager/includes/tag_syntax.class.inc.php`・`tag_survey.class.inc.php`。DB と `$modx` に触れない。公開側のパーサーは使っていない |

## 公開の入口で文書を展開する

`executeParser()` を通らない公開の入口（API）で使う。使い方の正本は各メソッドの docblock。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| DB の文書を読む前の準備（値の無害化・予約の反映・ページのキャッシュを使わない） | `evo()->preparePublicRead()` | 呼ばないと、公開終了日を過ぎた文書が残り、URL に書いたタグが動きうる |
| 文書の項目 1 つを、テンプレートを使わずに展開する | `evo()->renderDocumentField($documentObject, $field)` | `[!…!]` も展開し、`[値, キャッシュしてよいか]` を返す。`$documentObject` は `getDocumentObject()` の戻り値 |
| 読んだ行の別名を `makeUrl()` の前に登録する | `evo()->addAliasListing($row)` | `id`・`alias`・`isfolder`・`parent` の列を使う。一覧で、親の下の文書すべてを読まないようにする |

## ファイルを消す

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| ファイルを消す（既に無ければ成功。並行の要求とぶつかっても止めない） | `Filesystem::unlinkIfExists($path, &$reason)` | まだあるのに消せなければ false で、警告の文を `$reason` に入れる。警告は外へ出さない。ログは呼び出し側で残す（キャッシュの消去は 1 回につき 1 件） |
| フォルダーを中身ごと消す | `Filesystem::deleteTree($path, &$failures)` | シンボリックリンクはリンクだけ消す（`assets/docs/file-storage.md`）。失敗したパスは `$failures` に集める |

## エラーで止める

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 文を出して処理を止める（コマンドに限らない、起動や共通の処理から） | `exit_with_error($message, $webOutput)` | CLI では標準エラーに出して終了コード 1。Web では `$webOutput`（省くと `$message`）を出す。`exit('文')` は CLI で標準出力に出て終了コード 0 になるので使わない |
| CLI のコマンドの中で、使い方の誤りなどで止める | `cli_usage($message, $code)` | `manager/includes/cli/cli-helpers.php`。起動処理（`bootstrap.php`）の最後で読み込むので、それより前の処理からは使えない |
| 中身つきのエラーを出して止める（システムログにも残す） | `evo()->messageQuit($msg, $query)` | Web は管理画面のエラーの表示・ログインしていなければ `Error`。CLI は中身を文字で標準エラーに出して終了コード 1（文は `message_quit_cli_text()`） |

## 言語ファイルを読む

言語のコード（`ja`・`en`。設定 `manager_language` の値）と言語ファイルの決まりは `assets/docs/deprecations.md` の「言語の名前」。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 管理画面の文言を 1 つ引く | `lang($key)` | 管理画面で読み込み済みの言語から引く |
| 言語の配列を引く（英語で補う） | `evo()->getLexicon($code)` | 英語を読んでから、指定した言語で上書きする。省略すると `manager_language`。`lang/<コード>.php` と、`lexiconFiles()` の一覧にある `lang/<コード>/` のファイル（`filebrowser.php` など）をまとめた配列で、`lang()` でも引ける |
| 1 つの言語の配列を引く（補わない） | `evo()->readLanguageLexicon($code)` | その言語がどのキーを持つかを調べるときなど。まとめる範囲は `getLexicon()` と同じ。コードは `isLanguageCode()` で確かめてから渡す |
| 用途ごとに分けた言語ファイル（`manager/includes/lang/ja/validation.php` など）を引く | `evo()->getLexicon(null, 'validation')` | `lexiconFiles()` の一覧に無いファイル。使うときだけ読む。`lang()` では引けない |
| ファイル 1 つだけを配列で読む（補わない） | `evo()->readLexiconFile($path)` | パスを決めて 1 ファイルだけ読むとき。機能ごとに分けたファイルは含まない。`return [...]` の形と `$_lang` の形の両方を読める |
| 言語のコードの形か確かめる | `evo()->isLanguageCode($code)` | `ja`・`en`・`pt-BR` の形だけ。旧い名前（`japanese-utf8`）は合わない |
| 拡張の言語ファイル（`{$dir}{$code}.php`）を探す | `evo()->languageFile($dir, $code)` | コードの形に合い、ファイルがあればそのパス、ほかは空文字。パスを組み立てる前の確認も兼ねる |
| 旧い言語の名前（`japanese-utf8`・`english`）を言語のコードに読み替える | `legacy_language_code($name)` | 旧い名前なら `ja`・`en`、ほかは空文字。実行時の読み替えの表はここだけ（マイグレーションは流れた時点の表を自分で持つ）。使うのはアップデート中の 2 画面と、Ditto・eForm の `&language`（`snippet_language_param()` が警告も残す）だけで、ほかには広げない |
| 管理画面の言語の一覧（設定の選択肢） | `EvoSettingsForm::languages()` | `[コード => 各ファイルの language_name]` |

## 管理画面の URL を作る

管理画面の URL の名前はサイトで変えられる（`site-url.md` の「管理画面の URL」）。`manager/` を直接書かない。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 管理画面の画面へのリンク（ホストを含む） | `MODX_MANAGER_URL` | 設定した名前の URL |
| 同じホストの中の管理画面のパス（ファイルピッカーの URL など） | `evo()->getManagerPath()` | 設置パス + 名前 + `/` |
| CSS・JS・画像の URL | `manager_asset()`・`MODX_MANAGER_ASSET_URL`。DB に保存された `media/…` は `manager_stored_asset_url()` | 名前によらず `manager/` |

## 管理画面へのログインを扱う

入口の正本は `manager/includes/manager_login.class.inc.php` の docblock。IP・曜日の制限は `helpers.php` の `managerLoginRestriction()`・`managerLoginDenialReason()`。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 管理画面へのログインを成立させる（セッションの組み立て・user_attributes の更新） | `EvoManagerLogin::establish($user)` | `$user` は `getUserInfo()`・`getUserFromName()` の行。`remove_locks` の権限があれば、active_users の古いロックも消す。フォームのログインとトークンのログインが共通で使う。ログイン名の cookie は `EvoManagerLogin::rememberUsername($username, $remember)` |
| ログイン状態の維持のトークンを発行・取り消す・自動でログインする | `EvoRememberLogin::issue($userId)`・`forget()`・`revokeAll($userId)`・`attempt()` | 管理画面のユーザーだけ。https のときだけ働く（`EvoRememberLogin::enabled()`）。パスワードの変更・ブロック・削除では `revokeAll()`、自分のセッションを続けるときは先に `forget()`。`remember-login.md` |
| トークンのユーザーが開けるリソースを API で返す | `EvoApiManagerDocuments::index()`・`show($id)` | 認証を通った要求から呼ぶ。保存されている値を返す。`api.md` の「管理画面のユーザーとしてリソースを読む」 |
| API トークンを発行・一覧・取り消す・要求のトークンを照合する | `EvoApiToken::issue($userId, $name, $days)`・`rows($userId)`・`revoke($id, $userId)`・`revokeAll($userId)`・`authenticate()` | 管理画面のユーザーだけ。名前と権限は呼ぶ側が確かめる。API のルートは `addAuthenticated()` が照合を呼ぶ。パスワードの変更・削除では `revokeAll()`。`api.md` の「認証」 |
| 管理画面へのログインの IP・曜日の制限を確かめる | `managerLoginRestriction($allowedIp, $allowedDays, $remoteAddr, $weekday)` | フォームのログインとトークンのログインが共通で使う。ブロックは `isUserBlocked()`。DB の値で確かめるのは、次の行と `managerLoginDenialReason($userId)`（URL のトークン・ログイン状態の維持の入口。ブロックと一時ロックも見る） |
| ユーザーの ID から、IP・曜日の制限だけを確かめる | `managerLoginRestrictionReason($userId)` | ブロックは見ない。API トークンの照合は `isUserBlockedByAdmin()` と組み合わせる（一時ロックでは止めない） |

## ログイン履歴を扱う

使い方の正本は `EvoLoginLog` の docblock と `assets/docs/login-history.md`。

| やりたいこと | 使うもの | 違い・注意 |
| --- | --- | --- |
| 管理画面へのログインの試みを 1 行記録する | `EvoLoginLog::record($reason, $internalKey, $username)` | 理由は `EvoLoginLog::REASONS` の鍵。表がなくても止まらない。ログインの処理では `recordLoginAttempt()` が記録と古い行の削除をまとめる |
| 画面と CLI の絞り込みの条件を組む | `EvoLoginLog::where($filters)`（`count()`・`rows()` が使う） | 条件を画面と CLI に書き写さない |
| ユーザーのよく使う場所（IP アドレスごとの初回・最終・回数） | `EvoLoginLog::places($internalKey)` | ログインに成功した行だけから作る |
