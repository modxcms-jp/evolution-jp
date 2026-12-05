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
| 子孫の ID（表側・削除済みは要らない） | `evo()->getChildIds($id, $depth)` | 除く | キーは「パス/別名」。公開・非公開では絞らない |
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
| 文書の状態を変えてよいか（ゴミ箱・公開・完全削除の前） | `manager()->isDocumentInScope($id)` | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 編集画面・新規作成の画面を開けるか | `manager()->documentEditorDenial($id)`・`canCreateDocumentUnder($parent)` | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 一覧の SQL を、開ける文書に絞る | `manager()->documentScopeCondition($alias)`・`documentAccessCondition($alias)` | `assets/docs/permissions.md` の「ManagerAPI の判定」 |
| 許可するリソースの範囲の中か | `manager()->isInAllowedParents($id)`（保存の判定）・`isContainAllowed($id)`（表示だけ） | `assets/docs/permissions.md` の「許可するリソース（allowed_parents）」 |

## 文書の状態を変える

`evo()->doc`（DocAPI、`manager/includes/extenders/ex_docapi.php`）を使う。どれも利用者の権限は見ないので、呼ぶ前に `isDocumentInScope()` などで確かめる。キャッシュの消去は呼び出し側で行う。

| やりたいこと | 使うもの | 詳しくは |
| --- | --- | --- |
| 作る・更新する | `create()`・`update()`（TV は `saveTV()`） | 各 docblock |
| ゴミ箱へ移す・戻す | `trashCheck()` → `trash()`、`restoreCheck()` → `restore()` | `assets/docs/deprecations.md` の「DocAPI の delete()」 |
| 完全に削除する | `purgeCheck()` → `purge()`（全件は `trashedIds()` を渡す） | `assets/docs/manager-shell.md` の「リソースの右クリックメニュー」 |
| 公開・非公開にする | `publish()`・`unpublish()`（公開し直してよいかは `manager()->canPublishDocument()`） | 各 docblock |
| 編集画面の保存と同じ整形をかける（エイリアス・contentType・日付・published など） | `normalizeForSave($form_v, $mode)`（`[値, 理由]` を返す。止めず、DB も書かない） | 各 docblock |
| 更新の保存で、公開の権限と今の値から公開の項目を決める | `publishFieldsForUpdate($f, $existing)`・`publishedonForSave()` | 各 docblock |
| エイリアスの自動の付与・重複の確かめ | `aliasForSave()`・`findDuplicateAlias()`（見つかった文書の ID を返すだけ） | 各 docblock |
| 保存のあとの isfolder（子があれば 1・親を 1・子が無くなった前の親を 0） | `isfolderForSave()`・`markAsFolder()`・`unmarkEmptyFolder()` | 各 docblock |
