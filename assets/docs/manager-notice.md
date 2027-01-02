# 管理画面の知らせ（トースト）

保存・複製・移動のあとなど、操作を止めずに短く知らせるときは、共通の部品 `EvoNotice`（`manager/media/script/evo-notice.js`）で出す。`manager/actions/header.inc.php` が全画面で読み込むので、画面ごとに読み込まなくてよい。部品は「文を 1 つ受けて、3 秒で消える成功の知らせ」で、`EvoNotice.show(message)` で出す（引数は `evo-notice.js` の先頭の docblock）。知らせの中にボタンを 1 つ持てる（「元に戻す」。下の「ボタンを持つ知らせ」）。見た目は `manager/media/style/common/notice.css`。

## ダイアログとの使い分け

| 知らせたいこと | 使う部品 |
| --- | --- |
| 操作が済んだこと（保存しました・複製しました） | `EvoNotice`（3 秒で消える） |
| 操作が済んだことと、その取り消し（移動しました・削除しました ＋「元に戻す」） | `EvoNotice` のボタンを持つ知らせ（10 秒で消える） |
| 続ける前に読ませる・選ばせること（削除の確認）、読ませたいこと、失敗（保存できなかったこと） | `EvoDialog`（`manager-dialog.md`） |
| プラグインのエラー | これまでどおりシステムの知らせ（`SystemAlertMsgQueque` → `ManagerAPI::sysAlert()`） |

保存できなかったことや、読ませたい説明を `EvoNotice` で知らせない（数秒で消えると、読めない・保存できたと思われる）。警告・案内の型、閉じるまで残す指定、知らせの中のリンク、2 つ以上のボタンは持たない。

## サーバー側から出す

画面を移る（リダイレクトする）処理は、移る前に `manager()->notice($message)`（`manager/includes/extenders/ex_managerapi.php`）で積む。セッションに置かれ、次に描く画面の後処理 `evoRenderPaneFooterExtras()`（`manager/includes/helpers.php`）が `EvoNotice.show()` の呼び出しを出す。ページ全体の応答でも、シェルの部分の応答（`X-Evo-Pane`）でも同じ通り道を通る。管理画面ごと読み直す画面（`refresh=page`。システム設定の保存のあとの待ちの画面）では出さずに残し、読み直したあとの画面で出す。シェルの断片の応答で `refresh=reload`（プラグインの保存のあとなど。シェルが断片を差し込まずに読み直す）のときも同じ。

`$message` は文字として出す（HTML にしない）。文言は言語ファイルに置く（キーは `notice_*`）。シェルの部品（ツリー・メニュー。`a=1`）の再取得の応答でも読まずに残す。

読ませたい警告（保存は通したが、このままでは困ること）は、`manager()->noticeDialog($message, $title)` で積む。同じキュー（`ManagerNoticeQueue`）に「ダイアログ」の種類として入り、次に描く画面で `EvoDialog.alert(message, title, null, {icon: "warning"})` が 1 回出る。トーストと違い `$message` は HTML として出すので、値は積む側が `hsc()` してから文言に差し込む。文言は言語ファイルに置く（キーは `notice_*`）。例は、リソースの URL が実在のファイル・フォルダーとぶつかるときの警告（判定と文言の組み立ては `EvoUrlPathConflict::noticeForDocuments()`。保存・移動・複製の各 processor から呼ぶ。複数のリソースがぶつかる一括の移動では、1 つのダイアログに文言を並べる。子孫は調べない）。

保存の処理は、知らせを自分で組み立てない。

- 要素・ユーザーなど、行き先を `EvoFormFlow` の表で決める保存は `EvoFormFlow::redirectAfterSave($kind, $id, $afterSave, $extra)`（「保存しました。」を積んで `afterSaveUrl()` へ移る）
- 行き先を自分で決める保存（文書・下書き・システム設定・プロフィール）は、移る前に `EvoFormFlow::noticeSaved()`

## 画面の JS から出す

`EvoNotice.show(message)`。文言は `js_literal(lang(...))` で JS へ渡す（JS に直書きしない）。

## ボタンを持つ知らせ

済んだ操作を取り消せるときに、知らせの中にボタンを 1 つ表示する。

- サーバー側: `manager()->notice($message, ['label' => ボタンの文字, 'post' => 押したときに POST する URL])`。押すと `EvoCsrf.post()` で送る（CSRF トークンが付く）。送り先は状態を変える操作なので、`csrfProtectedActions()`（`manager/includes/csrf_token.php`）に載せる
- JS: `EvoNotice.show(message, {action: {label, post}})`
- JS（本文の画面を移さない処理）: `post` の代わりに `onPress`（関数）を渡す。`EvoNotice.show(message, {action: {label, onPress}})`。`onPress` は `true`・`false` か、それで解決する Promise を返す。`false`（送らなかった・失敗した）なら、知らせを残してボタンを押せる状態に戻す。使っているのは、リソースツリーのドラッグの「元に戻す」（`resource-tree.js` の `undoTreePlacement()`）と、エレメントツリーの削除・カテゴリーの変更の「元に戻す」（`element-tree.js` の `undoOperation()`）
- 10 秒で消える（読んで、押すまでの時間が必要なため）。乗せている間・中にフォーカスがある間は消さないのは、文だけの知らせと同じ
- 押すとボタンを押せなくし（二度押しで 2 回送らない）、送ってから知らせを閉じる。未保存の確認でキャンセルされて送らなかったとき（`EvoCsrf.post()` が `false` を返す）は、知らせを残し、ボタンを押せる状態に戻す
- キーボードでは F8 で、いちばん新しい知らせのボタンへフォーカスが移る（`#evoNotice` は body の最後にあり、Tab では遠いため。ボタンには `aria-keyshortcuts="F8"` と、`title` に「元に戻す (F8)」が付く）。Enter・Space で押す。フォーカスが知らせの中にあるときの Esc は、知らせを閉じて、フォーカスを F8 の前の場所へ戻す。ボタンを持つ知らせがないときの F8 は何もしない
- 知らせが消えたあとに取り消す道は、部品としては残さない
- 続けて操作すると、知らせは 1 つずつ積まれ、それぞれのボタンが別の操作を取り消す

## 元に戻す（リソースの移動・削除）

リソースを移動・削除すると、「移動しました。」「削除しました。」の知らせに「元に戻す」が付く。対象は、移動（a=52。1 件・一覧からの複数）、ツリーのドラッグでの移動・並べ替え（a=146）、削除（a=6。編集画面のボタン・行のメニュー・ツリーの右クリックメニュー）、一覧からの一括の削除（a=121 の `op=delete`）。仕組みは `EvoDocumentUndo`（`manager/includes/document_undo.class.inc.php`）の 1 か所にある。

- 操作した処理は、済んだあとに `EvoDocumentUndo::noticeMoved($origins, $movedTo)`（`$origins` は DocAPI の `move()` が返す、移す前の親と並び順）か `EvoDocumentUndo::noticeTrashed($ids)` を呼ぶ。リソースを移動する入口を追加するときも、`manager()->moveDenial()` → `evo()->doc->moveAliasConflicts()` → `evo()->doc->move()` → `noticeMoved()` の同じ並びにする。画面を移らずに JSON で返す入口（a=146）は、最後に `noticeMoved()` の代わりに `rememberMove()` で控え、番号を付けた URL を返す。行の間に入れたときは `placeBeside()` の結果も渡す
- 戻す入口は a=145（`manager/processors/document/undo_document.processor.php`）の 1 つ。POST と CSRF トークンが必要（GET は 405）。`format=json` を付けると、画面を移らずに結果を JSON（`ok`・`message`・`title`・`reload`・`EvoDocumentUndo::placement()` の移動後の値）で返す。戻す処理と確かめは同じ。ツリーのドラッグの知らせが使い、本文で開いている別の画面の入力を残す
- 戻すための情報（移動は、文書ごとの移す前の親・並び順・`editedby` と移動先。行の間に入れたときは、入れたあとの並び順と、ずらした兄弟の元の並び順も。削除は、文書ごとの親と `deletedon`）は、セッション（`DocumentUndo`）に控える。ブラウザへ渡すのは、控えを引く番号（32 桁の乱数。URL の `token`）だけで、文書の ID や戻し先はリクエストから受け取らない。控えの置き場所は `EvoUndoStore`（`manager/includes/undo_store.class.inc.php`。エレメントの削除の「元に戻す」と共通）で、番号を書き換えても、自分のセッションの控えにないものは動かせない。番号は 1 回だけ使え、控えは新しいものから 10 件まで残す。ツリーの知らせ（`format=json`）では、下の `notice_undo_changed` で何も変えずに断ったときだけ、控えを残して応答に `retry: true` を付け、知らせのボタンも残す（続けて 2 回並べ替えて古いほうを先に押しても、新しいほうを戻したあとでもう一度押せる）
- 戻すときの確かめは、通常の操作と同じものを通す
    - 削除: ロールの `delete_document`、文書と一緒に戻る子孫・先祖の `isDocumentInScope()`、`restoreCheck()` → `restore()`（ゴミ箱から戻す a=63 と同じ。一緒に削除した子孫も戻り、`OnBeforeDocFormUnDelete`・`OnDocFormUnDelete` が発火する）
    - 移動: ロールの `move_document`・`edit_document`、`manager()->moveDenial()`（自分自身・子孫・存在しない親、文書と戻し先の文書グループ・許可するリソースの範囲、未公開の文書を開けるか）、エイリアスの重なり（`moveAliasConflicts()`）、`move()`（移動 a=52 と同じ。元の親と、移す前の並び順・`editedby` へ戻す）。行の間に入れたときは、続けて、ずらした兄弟の番号も元に戻す（`shiftMenuindex()`）
- 戻せなかったときは、移った先の画面のダイアログで理由を知らせる（`manager()->noticeDialog()`。見出しは `notice_undo_failed_title`）。先の確かめで止めたときは何も変えない。途中で止まったとき（プラグインが止めた・更新に失敗した）は、そこまで戻る
- 操作のあとに、対象の文書がほかの操作で変えられていたら、戻さない（`notice_undo_changed`。移動: 親が移動先のままでない。行の間に入れたときは、並び順が入れたあとのままでない・ずらした兄弟の親か並び順が変わっている、も含む（続けて 2 回並べ替えたら、新しいほうから順に戻せる）。削除: ゴミ箱にない・`deletedon` が違う（戻されてから削除し直された）・完全に削除されている）。複数の文書は先に全件を確かめ、1 件でも戻せなければ何も変えない。控えにない番号（使ったあと・ほかの人の番号）は `notice_undo_expired`。親と子を両方選んで削除したときは、親と一緒に戻った子をもう一度は戻さない（復元のイベントを 2 回発火させない。先祖として一緒に戻った文書は、選ばれていれば改めて戻し、その子孫も戻す）
- 戻したあとは、キャッシュを消し、「元に戻しました。」を知らせる。行き先は、戻せたときも戻せなかったときも、控えにある操作の前の親の一覧（`refresh=tree` つき。一覧の `page`・並べ替え・`q` を引き継ぐ。`ChildDocumentListState::returnUrl()`。親がルートならダッシュボード。ゴミ箱から戻す a=63 と同じ）。控えにない番号のときはダッシュボード。管理操作ログには、実際に戻した文書 1 件ごとに a=145 で ID と名前を書く（途中で止まったときは、そこまでに戻した文書だけ）

## 元に戻す（エレメントの削除）

エレメントを削除すると、「1 件の〜を削除しました。」の知らせに「元に戻す」が付く。対象は、種類ごとの編集画面の削除ボタンとモジュール管理の行のメニュー（a=21・303・25・80・104・110）、種類ごとの一覧の行のメニューとまとめての削除（a=144 の `op=delete`）。1 回の削除で 1 つのボタンが付き、まとめての削除は全部を一緒に戻す。削除の入口を追加するときは、`manager()->deleteElement($type, $id, $trashId)` でゴミ箱の行の id を受け取り、`EvoElementTrashList::noticeDeleted($type, $count, $trashIds)` を呼ぶ。

- 控え（`EvoUndoStore`。セッションの `ElementUndo`）に入れるのは、ゴミ箱の行の id だけ。番号の扱いはリソースと同じ
- 戻す入口はゴミ箱の操作と同じ a=150（`manager/processors/element/element_trash.processor.php`）の `op=undo`。権限（種類ごとの削除の権限。失っていれば断る）・CSRF・戻す順（親が先）・戻せない理由のダイアログ・管理操作ログ・キャッシュの消去は、ゴミ箱の画面の「元に戻す」と同じ
- 戻せるものだけを戻す。同じ名前ができた・ID が使われたものは理由を、先にほかの操作で戻された・完全に削除されたものは件数を、ダイアログで知らせる
- エレメントツリーの削除は、a=144 に `format=json` を付けて送り、応答の `undo`（`EvoElementTrashList::undoUrl()`）を知らせのボタンにする。`op=undo` も `format=json` で、画面を移らずに `ok`・`message`・`reload`・`title`・`id`（戻したエレメント）・`warning` を返す。画面ごと読み直すとき（プラグイン）は、知らせをブラウザーの `sessionStorage` に持ち越す
- 画面を移る「元に戻す」の戻り先は、削除のあとに開いた種類ごとの一覧（モジュールはモジュール管理）。一覧で削除したときは、絞り込み・並べ替え・ページを引き継ぐ。控えにない番号（使ったあと・ほかの人の番号）は `notice_undo_expired`

## 置き場所と読み上げ

- 画面の右下の `#evoNotice` に、新しいものを下へ積む。その場所に操作のボタンが掛かるときは、`evo-notice.js` がボタンの上端を測って `--evo-notice-bottom` に入れ、その上に出す。相手は `evo-notice.js` の `BOTTOM_BARS`（一覧で行を選ぶと出る操作の帯 `.selection-dock`（`data-table.md`）と、シェルのモーダルのボタンの列）。知らせは乗せている間は消えないので、ボタンに重なると押せないままになる。画面の下に固定するボタンを増やしたら、ここに足す。シェルが `#mainPane` を差し替えても残すため body の直下に置き、`shell.css` の body 直下の規則の例外に入れてある（`manager-shell.md`）
- `#evoNotice` を読み込み時に空のまま作って `role="status"`（`aria-live="polite"`）を付け、中の知らせには role を付けない。初めて出すときは、領域を作った次のフレームで中身を入れる（空の領域が先にあるほうが、追加を読み上げに拾われる）
- 3 秒で消える（「保存しました。」のような短い文に合わせた長さ。ボタンを持つ知らせは 10 秒）。乗せている間・中にフォーカスがある間は消さない。× で閉じられる
- 動きを減らす設定（`prefers-reduced-motion`）では、出し入れの動きを付けない

## 見た目

全テーマ共通（`@layer evo-components`）。箱は daisyUI の `alert`（`manager/media/style/common/src/notice.css`）で、位置・動き・中のボタンは `manager/media/style/common/notice.css`。色は `--color-success` から作り、地は後ろが透けない `--overlay-bg`（`theme-variables.md` の「重なって出る箱」）に重ねる。テーマには、この部品の規則を書かない。
