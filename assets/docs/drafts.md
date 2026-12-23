# 下書き

文書の下書き（`site_revision` の `element='resource'` の行）の持つ項目、行の状態、採用の流れ、予約の採用に失敗したときの扱い。下書きの保存・採用・予約を触る開発者と、サイトの下書きを管理する人が読む。使えるメソッドは `method-index.md`、1.3 からの変更は `deprecations.md` の「下書きで変えられる項目」を見る。

## 下書きが持つ項目

下書きは、文書の中身だけを持つ。持つ項目は `REVISION::DRAFT_FIELDS` の 1 か所で決める。

| 種類 | 項目 |
| --- | --- |
| 文書の項目 | `pagetitle`・`longtitle`・`description`・`introtext`・`content`（本文。ウェブリンクではリンク先）・`menutitle`・`link_attributes` |
| TV | `tv<TV の ID>` |

エイリアス・親・テンプレート・メニューの並び順・公開の項目（公開日・公開終了日・種類・フォルダーなど）・文書グループは持たない。これらは通常の保存（a=5）で変える。下書きの画面（a=131）にも、これらの欄は出ない。

- 保存（`REVISION::save()`）は `DRAFT_FIELDS` と `tv<数字>` のキーだけを通す。送られなかった項目は入れない（既定値で埋めない）
- 読み込み（`REVISION::getDraft()`）も、同じキーだけを返す。行に余分なキーが残っていても（1.3 以前の下書きは 22 項目を持つ）、読むときに落ちる。DB の行を書き換えるマイグレーションは無い
- 保存と採用の整形は、同じ `DocAPI::draftFieldsForSave()` を通る（前後の空白を除く・空の題名・ウェブリンクの本文・長さの確かめ）。種類とテンプレートは、下書きでなく今の文書の行から取る
- 下書きを作ったあとに通常の保存で変えた親・エイリアス・テンプレートは、採用では戻らない。下書きの TV が今のテンプレートに無ければ、その値は捨てる

## 行の状態

下書きは、文書ごとに 1 行（`version` が 0）。

| `status` | `description` | 意味 |
| --- | --- | --- |
| `draft` | 空 | ふつうの下書き |
| `standby` | 空 | 予約中。`pub_date` の時刻に採用する |
| `draft` | `adopt_failed:<理由のコード>`（詳細があれば `adopt_failed:<理由のコード>:<詳細>`） | 予約の採用に失敗した下書き |

予約の取り消し（予定の一覧の「公開取り消し」。a=134 の `unpublish_draft_content.processor.php`）は、`REVISION::chStandbytoDraft()` が `standby` の行を `draft` に戻す。`pub_date` と `description` は触らない（予約中の行の `description` は空）。

`status` を読む所（一覧・ボタン・`DocumentAPI`）は、失敗の行をふつうの下書きとして扱う。予約の対象は `status='standby'` の行だけ（`EvoPublishSchedule::draftWhere()`）なので、失敗の行は試し直さない。

状態の切り替えは `REVISION` のメソッドで行う（`method-index.md` の「下書きを扱う」）。`status`・`description` を直接書かない。

### 失敗の理由のコード

| コード | 詳細 | 意味 |
| --- | --- | --- |
| `too_long` | 項目名 | 題名などが列の長さを超えている（古い下書き） |
| `deleted` | なし | 予約の時刻に文書がゴミ箱にある |
| `unreadable` | なし | 下書きの行のシリアライズが壊れていて読めない |
| `interrupted` | なし | 採用の処理が途中で止まった。文書の一部だけが更新されていることがある |

理由は文でなくコードで持つ。公開側の要求で書くので、閲覧者の言語で決まる文にしないため。出すときに `REVISION::adoptFailureMessage()` が言語ファイルの文にする。

## 下書きを扱える人

下書きの画面（a=131・132）・保存（a=128）・採用（a=129・133）・削除（a=130）・予約の取り消し（a=134）は、どれも `manager()->documentEditorDenial()`（`canOpenDocumentEditor()`）で、編集画面（a=27）と同じ条件を確かめる。`view_unpublished` の無い利用者は、ほかの人が最後に編集した未公開の文書の下書きを扱えない（採用すると中身を変えられるため）。ロールの権限は処理ごとに別に確かめる。`save_document` は画面（a=131・132）のほかのすべてが、`publish_document` は採用の画面（a=133）・予約・予約の取り消し（a=134）が求める。

## 採用の流れ

### 今すぐ採用（a=129）

`publish_draft_content.processor.php`。

1. `DocAPI::draftForAdoption()` で採用する値を整える。理由があれば（長さの超過など）、文書も下書きも変えずに警告を出して下書きの画面（a=131）へ戻す
2. `DocAPI::updateFromDraft()` で、中身の項目と TV だけを文書へ書く。`editedon` は採用の時刻、`editedby` は採用した利用者。`published`・`publishedon`・`publishedby` は変えない
3. 下書きの行（`draft`・`standby`）を消し、キャッシュを消して `OnDocPublished`（`type` は `draftManual`）を出す

ゴミ箱の文書も採用できる（通常の保存もゴミ箱の文書を保存できる）。下書きが無いときは、文書を更新せず、イベントも出さずに文書の画面へ戻す。

### 予約の受け付け（a=129）

採用の日時が今より先のとき、採用できる下書きか（手順 1 と同じ確かめ）を見てから、`REVISION::reserve()` で `status='standby'`・`pub_date`・`description` の空に切り替える。予約し直すと、失敗の理由が消える。予約を受け付けられるのは `publish_document` の権限がある利用者だけ。

### 予約の時刻の採用（`updatePublishStatus()` → `updateDraft()`）

`DocumentParser::updateDraft()`（`manager/includes/traits/document.parser.document-tree.trait.php`）。時刻を過ぎたあとの最初の要求（公開側・管理画面側のどちらも）が、`status='standby'` で `pub_date` が来た行を 1 行ずつ処理する。

1. `REVISION::claimForAdoption()` で、行を先に失敗の状態（理由 `interrupted`）にする。1 文の UPDATE で、変わった行が 1 でなければ、ほかの要求が先に取ったので飛ばす。この切り替えが、同時に来た要求が同じ下書きを 2 回採用しないためのロックになる。採用の途中で SQL のエラーなどで止まっても、行はもう予約でないので次の要求は試さず、理由 `interrupted` が残る
2. 取った行を `internalKey` で読み直し、その中身で採用する
3. 読めなければ `unreadable`、文書がゴミ箱なら `deleted`、整形で理由が出れば `too_long` などを書いて、システムログに残して次の行へ。文書の行が無いときは、行を消してログに残す。中身が空の下書きは、文書を更新せずイベントも出さずに行を消す
4. 採用できたら行を消し、文書の ID を返り値に足す。`editedby` は、下書きを最後に保存した利用者（予約の採用には操作する人がいないため）
5. 全部の行を処理したあと、`updatePublishStatus()` がキャッシュを 1 回だけ消し、反映した文書に `OnDocPublished`（`type` は `draftScheduled`）を出す。行ごとの採用ではキャッシュを消さない（`updateFromDraft()` の `$clearCache` を偽にして呼ぶ）

公開側の要求から動くので、管理画面だけの関数は呼ばず、例外や通知で 500 にしない。壊れた行は `unreadable` として扱うため、公開側が毎回 500 になることはない。

### 既知の差

- 同じ要求で、先に採用した行のあとに SQL のエラーで止まる行があると、要求が終了するため、先に採用した文書の `OnDocPublished` が出ない。止まった行は `interrupted` として残る。先に採用した文書のキャッシュは、次の要求の最後のキャッシュの消去で消える

## 失敗の知らせ

失敗の行は、次の場所に出る。

- 予定の一覧（a=70）の「採用できなかった下書きの予約の一覧」: 文書・予約していた日時・理由
- 下書きの画面（a=131）: タブの上に、予約していた日時と理由。`_template.tpl` の `[+draftAdoptFailedNotice+]` に入る（`custom_tpl_dir` に前の版の `_template.tpl` を置いたサイトでは出ない）
- リソースツリー・子リソースの一覧（a=120）: 失敗のアイコン（`tree_draft_failed`）。右クリックのメニューはふつうの下書きと同じ。問い合わせは `REVISION::failedSelectExpr()` の列を足して判定する（`rev.status` を式にすると、`ONLY_FULL_GROUP_BY` の MySQL で `DISTINCT` の `ORDER BY` が通らない）
- システムログ: 失敗のたびに 1 件（ゴミ箱は警告、ほかはエラー）

失敗の行を直すには、下書きを開いて直し、採用の画面（a=133）で採用の日時を指定し直す（予約し直すと理由が消える）。下書きを保存し直しただけでは、理由は消えない。今すぐ採用・下書きの削除で行が消えるときは、理由も一緒に消える。
