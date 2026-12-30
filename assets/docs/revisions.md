# 変更履歴

文書（リソース）の中身が変わるたびに、全体を 1 件ずつ残す。記録・行の持ち方・画面の決まりを書く。

## 残すもの

- 中身の 7 項目（`EvoDocumentContent::FIELDS`）と、テンプレートに割り当てた TV の値。範囲は下書き（`assets/docs/drafts.md`）と同じ
- テンプレートの ID。変わったことを示すためで、戻す対象ではない
- エイリアス・親・公開の状態・並び順・文書グループ・画像などのファイルは残さない

TV は、値の行が無い（既定値のまま）なら `null`、そのときテンプレートに割り当てが無かった TV はキーを書かない。この 2 つを区別しないと、あとから割り当てた TV の値を、復元が消してしまう。既定値そのものの過去の値は残らない。

## 表とクラス

表は `site_revisions`。`type`（今は `document` だけ）と `target_id` で対象を指し、`content` に JSON を入れる。行は、足したあとに中身を変えない。

| クラス | 受け持つこと |
| --- | --- |
| `EvoDocumentContent`（`manager/includes/document_content.class.inc.php`） | 文書の中身の範囲・読み出し・項目の書き込み |
| `EvoRevisionStore`（`manager/includes/revision_store.class.inc.php`） | 行の読み書きと件数の上限。中身の意味は知らない |
| `EvoDocumentRevision`（`manager/includes/document_revision.class.inc.php`） | 文書の記録・復元・削除の規則と、2 つの内容の違いの判定（`changes()`） |
| `EvoDocumentRevisionView`（`manager/includes/document_revision_view.class.inc.php`） | タブ・一覧・比較の中身と、見せてよい TV の絞り込み |

`source`（きっかけ）の値:

| 値 | きっかけ | 変更者（`createdby`） |
| --- | --- | --- |
| `initial` | 記録を始めたときの内容 | 0（不明） |
| `create`・`edit` | 新規作成・編集画面の保存 | 保存した利用者 |
| `rename` | ツリーでの名前の変更 | 変えた利用者 |
| `draft` | 下書きの今すぐの採用 | 採用した利用者 |
| `scheduled` | 下書きの予約の採用 | 下書きを最後に保存した利用者 |
| `restore` | 過去の内容の復元。`restored_from` に元の記録の ID を入れる | 復元した利用者。CLI では 0 |
| `external` | 履歴を通らない変更（プラグイン・CLI・DB の直接の操作など） | 0（不明） |

`createdon` は記録した時刻。`initial`・`external` では、変わった時刻ではない。文書の `editedby`・`editedon` は、移動や公開だけでも変わるので、変更者として写さない。

## 記録のしかた

文書の中身を書く処理は、書く直前に `EvoDocumentRevision::before($docid)`、書いた直後に `after($docid, $source, $userId)` を呼ぶ。

- `before()` は、今の内容が最新の記録と違えば残す（`initial`・`external`）。`OnBeforeDocFormSave` の前に呼ぶ
- `after()` は、書いたあとの内容が最新の記録と違えば残す。プラグインが変えた値も同じ 1 件に入るよう、`OnDocFormSave` のあとに呼ぶ
- 新しい文書では `after($docid, 'create', …)` だけを呼ぶ。同じ ID の古い記録（ID の使い直し）を先に消す
- 中身の変わらない処理（公開・移動・並べ替え・ゴミ箱への移動）では呼ばない。中身の変わらない保存では増えない
- どちらも、残せなければ理由をシステムログに残して false を返す。保存は止めない。管理画面の処理は、false なら `manager()->notice(lang('revision_record_failed'))` で知らせる

複製した文書は、最初に編集したときから記録が始まる。`DocAPI::update()`・`saveTmplvars()` を直接呼ぶ処理は記録しない（次の保存の前に `external` で残る）。

TV の割り当てを変えると、中身を変えていない文書でも、次の保存の前に `external` が 1 件増える。割り当てが変わった時点の内容として残す。

## 件数

設定 `revision_keep`（0〜100、既定 20）は、今の内容のほかに残す、過去の内容の数。行は最大で「設定 + 1」件になる。超えた分は、その文書に次の 1 件を足したときに、古いものから消す。日数では消さない。

0 にすると記録しない。残っている記録は消えず、見ることと消すことはできる。戻す前の内容を残せないので、復元はできない。

## 画面

編集画面（a=27）とリソース情報（a=3）の「変更履歴」のタブに一覧を置き、比較は `EvoDialog` で開く。タブは `EvoDocumentRevisionView::tabHtml()` が出し、動きは `manager/media/script/revision-history.js` が持つ。

- 画面を移らない。入力中の内容と編集中の印を残すため
- 中身は a=154 が返す（`rev` が無ければ一覧の HTML、あれば比較の JSON）。`ManagerAPI::PANE_KEEPING_ACTIONS` に入れてあるので、`active_users` の行（編集中の印）を置き換えない
- 編集画面を開くときは件数だけを数える。一覧はタブが初めて見えたとき、jsdiff は初めて比べるときに読む
- 比較のダイアログは `<form>` の外にある。中の欄は、保存する値にも未保存の判定にも入らない
- 比べるのは保存済みの内容。入力中なら、入力中の内容が比較に入らないことを示す
- 復元と削除のボタンは編集画面（`edit=1`）だけに出す。リソース情報では比較だけができる
- 見られるのは、その文書の編集画面を開ける利用者（`canOpenDocumentEditor()`）。`rev` がその文書の記録かどうかも確かめる
- 開いただけでは記録しない。最新の記録が今の内容と違うときは、記録していない今の内容の行を先頭に足す
- 今の利用者が変えられない TV（`tmplvarAccessCondition()`）は、名前も値も、変わったことも出さない。今のテンプレートに無い TV にも同じ判定を使う。削除された TV は名前も権限も分からないので、変わったことだけを示す
- 一覧は、中身を 1 件ずつ読んで隣とだけ比べる。全件をまとめて読まない
- 比較は「今の内容との違い」と、1 つ前の記録との違い（「このとき変わったところ」）の 2 通り。今の内容の行からは後者を開く
- 本文の変化には、1 つ前の内容との文字数の差（タグと空白を除く）を一覧で添える。本文が消えたことに気付けるようにするため
- HTML の項目は、タグを除いた文章の差分を先に出し、「HTML を表示」で切り替える。文章は 1 列の中で変わった所に印を付け、HTML は変わった行に地を敷いて、その中の変わった語に印を付ける（変わっていない行は前後 3 行を残して畳む）

差分は `manager/media/script/revision-diff.js`（`EvoRevisionDiff.render()`）がブラウザーで計算する。前後の値の組を受け取り、リビジョンの行には依存しない。jsdiff（`manager/media/script/jsdiff/`、10.0.1、BSD-3-Clause。npm の `diff` パッケージの `diff.min.js` をそのまま置く）を使う。1 項目の計算が 1.5 秒を超えたら打ち切り、前後の全文を並べる。値は `textContent` で入れる。

## 復元

比較のダイアログの「この内容に復元…」か一覧の「復元」で、復元のダイアログを開く。今の内容との違いを、戻る向き（前が今の内容、後が過去の内容）で項目ごとに示し、チェックの付いた項目だけを戻す。処理は a=155（`manager/processors/document/document_revision.processor.php`）と `EvoDocumentRevision::restore()`。

- 戻せるのは中身の 7 項目と、記録にも今のテンプレートにもある TV（`restorableKeys()`）。ウェブリンクに変えた文書では、リンク先にならない HTML の本文も戻さない。テンプレート・エイリアス・親・公開の状態・下書き・画像などのファイルは戻らない
- `null` の TV は、行を消して既定値に戻す
- 公開中のページへすぐ反映する。戻したことも 1 件として残るので、その前の記録を選べば取り消せる
- できるのは `ManagerAPI::canChangeDocumentContent()` が真の利用者。変えられない TV は、送られても戻さない。ほかの人が編集中のとき・ゴミ箱の中の文書は断る
- 比較の JSON の `hash`（今の内容のハッシュ）を送り返し、画面を開いたあとに内容が変わっていたら断る。プラグインを動かす前と、トランザクションの中で行をロックしたあとの 2 回確かめる
- 戻す前の内容の記録・文書・TV・復元の記録は 1 つのトランザクションで書く。どれかに失敗したら、どれも変えない
- イベントは `assets/docs/events-and-plugins.md` の「過去の内容の復元で動くイベント」。プラグインが途中で確定しないよう、トランザクションの外で出す
- 復元すると編集画面を読み直す。入力中の内容は失われるので、ダイアログの中で知らせる。断られたときは、入力を残す

CLI は `revision:list`・`revision:show`・`revision:restore`（`manager/includes/cli/README.md`）。利用者の権限では絞らず、ほかの人が編集中かも見ない。

## 消えるとき

- 編集画面で消したとき（`EvoDocumentRevision::delete()`）。比較のダイアログから 1 件、一覧の下から過去の履歴すべて。`document.delete` の権限も要る。今の内容と同じ最新の 1 件は、ページにまだ載っている内容なので消せない。個人情報などを消すときは、先にページを直す。スナップショット・手元のバックアップ・下書きに入っている内容は残る

- 文書を完全に削除したとき（`DocAPI::purge()`）
- バックアップの復元で、文書と履歴の片方だけがダンプにあったとき（`assets/docs/backup.md` の「復元で残すもの」）

## 確かめ方

`.github/validation/smoke-revisions.js`（記録の規則は `.github/validation/revision-regression.php`）と、復元の `.github/validation/restore-migrations.php`。
