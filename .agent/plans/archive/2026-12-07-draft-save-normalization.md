# ExecPlan: 下書きを中身の項目だけにし、採用で通常の保存と違う値が入らないようにする

## Purpose / Big Picture

文書の下書き（今すぐ採用・予約の採用で文書へ反映する、保存前の版）は、文書の 22 項目を丸ごと写して持ち、採用で全項目を上書きしていた。そのため採用のときに、通常の保存では起きない値（重複したエイリアス、フォルダーにならない親、文字の入った `menuindex` で UPDATE が失敗 など）が文書に入るか、公開側の要求がエラーで止まった。下書きで変えられる項目を中身（題名・長い題名・説明・要約・本文・メニューの名前・リンク属性・TV）だけにし、エイリアス・親・テンプレート・公開の欄などは通常の保存でだけ変える形にする。予約の採用が失敗したときは、公開側の要求を止めずにその予約を「失敗」の状態にし、予定の一覧・下書きの画面・リソースツリーで分かるようにする（#1844 の 4。1.4 で進め、1.3.x には持っていかない）。

この計画は、はじめ「下書きの保存も通常の保存と同じ整形を通す」という題で、全項目の下書きに通常の保存の整形を足す方針だった（ファイル名はそのまま）。2026-12-05 の本人の決定で、上の仕様に変えた。

## Progress

- [x] (2026-12-01) ExecPlan を作る（このファイル）
- [x] (2026-12-05) M1: 通常の保存・下書きの保存・採用の整形を棚卸しした（30 項目の差の表。この書き直しで表は外した。コミット 6274a7616 のこのファイルにある）
- [x] (2026-12-05) M2: 通常の保存の整形を DocAPI の共通のメソッド（`normalizeForSave()`・`aliasForSave()`・`findDuplicateAlias()`・`publishFieldsForUpdate()`・`isfolderForSave()`・`markAsFolder()`・`unmarkEmptyFolder()` など）へ寄せ、`save_resource.processor.php` の整形の関数と `DocAPI::setValue()` を消した。通常の保存を 12 ケース・188 手順で記録し、修正前後で一致（PR #2081。main の 750453613 に入っている）
- [x] (2026-12-05) 最初の M3（全項目の下書きのまま、採用に通常の保存の整形を足す）を 5 コミットで実装・検証・自己レビューした（148eae072・5c9f712f9・1c197a52e・2de73fe75・3b2c77992。push していない）。設計の見直しで作り直しに決めた。生かす部分は Context の表
- [x] (2026-12-06) 本人の決定（2026-12-05）に合わせて、この計画を書き直した
- [x] (2026-12-06) 書き直しのあとの本人の答え 5 点（古い下書きをログで知らせる・#2085 は 1.3 だけの直しで進める・リンク属性を下書きに残す・ごみ箱の文書の予約は失敗にする・失敗をリソースツリーにも出す）を反映した
- [x] (2026-12-06) M3: 最初の M3 から、生かす部分だけを積み直した（5fece5099・93feac420）。自己レビューの低 1 と #2082 の main 側を 9c79de440 で足した。記録用スクリプト（M2 の 188 手順にケース 13・14 を足した 231 手順）で main と突き合わせ、違いは #2082 による 5 手順だけ（PHP 8.4・7.4）
- [x] (2026-12-06) M4: 下書きの中身を中身の項目だけにした（8ad17cd4f・871d9a01f・2dda1e9cf）。自己レビューの中 1（長い題名で差し戻した画面の管理操作ログが SQL のエラーになる）を be23980c5 で、低 1・2・3・6 を 259bb3c8f で直した。PHP 8.4・7.4 で検証し、通常の保存の 231 手順で main との違いは #2082・#2084 だけ
- [x] (2026-12-06) M5: 下書きの画面から中身でない欄を外した（2ad62fa92・cc25f44c1）。下書きの画面は今の文書のテンプレートだけを使う（M4 の自己レビューの低 4）。PHP 8.4・7.4 で検証し、a=27・a=4・a=72 は main と同じ。自己レビューは高・中なし
- [x] (2026-12-06) M6: 予約の採用の失敗の状態を実装した（d29476558・aaaacb1ee・34e76a6e2）。検証で見つかった MySQL の ONLY_FULL_GROUP_BY でツリーが落ちる点を e9c322cb8、並行の要求でキャッシュの消去がぶつかる点を a93101047 で直した。自己レビューは高なし。中 1（まだあるのに消せないキャッシュのファイルがどこにも残らない）と低 2・5・6 を 6b15a5193 で直し、低 3・4（計画と実装のずれ）は c6ef5dfd7 で計画を合わせた。MySQL 5.7・8.0 と PHP 8.4 で、ツリー・子リソースの一覧・予定の一覧、消せないファイルのログ、SQL のエラーのあとの作り直し、壊れた行の予約し直し、管理画面側の要求、前の版の `_template.tpl`、並行 10 本（500 なし・二重採用なし）を確かめた。PHP 7.4 は `php -l` だけで、画面は M8 で確かめる
- [x] (2026-12-06) M7: 中身以外の変更を持つ古い下書きをログに残すマイグレーション（821a56575）と資料（72b807a93。`drafts.md` を新設）。自己レビューは高なし。中 1（`permissions.md` に下書きが親を変える前提が残っていた）を 1f4d49eec、低 2〜6（無効な参照・予約の取り消しの記載・マイグレーションを 200 行ずつ読む・ログの読み方と文書ごとの状態・資料の細かい食い違い）を 93736b1dc で直した。PHP 7.4・8.4 で 255 行の下書きを 2 回流し、ログ 1 件・チェックサム不変・2 回目は流れない
- [x] (2026-12-06) M8: Validation の表を PHP 8.4・7.4（M6 の行は MySQL 5.7 も）で全行 PASS。smoke 6/6（8.4・7.4・MySQL 5.7）、JS のエラー 0、`php -l` 21 ファイル、配布 zip は main より +8,146 バイト。PR を #2099（M3〜M5）と #2100（M6・M7）に分けて作った
- [x] (2026-12-07) 完了処理: archive へ移した

## Surprises & Discoveries

- 2026-12-06: M6 の最初の形（ツリーの `status` を式にし、`GROUP BY` に `rev.description` を足す）は、MySQL 8.0・5.7 の既定の `ONLY_FULL_GROUP_BY` でツリーが全部 500 になった（DISTINCT と ORDER BY の `sc.editedon`）。素の `rev.status` を残して別の列を足す形にした
- 2026-12-06: 並行の要求で `clearCache()` のファイルを消す処理どうしがぶつかり（main からある）、予約の採用の途中で 500 になって、採用済みの文書の行が `interrupted` のまま残ることがあった。既に無いファイルは失敗にせず、予約の採用ではキャッシュを最後に 1 回だけ消すようにした

- 2026-12-06: 予約の下書きの行のシリアライズが壊れていると、PHP 8.4 では `unserialize()` の通知が 500 に上がり、公開側の要求が毎回 500 になる（行が消えないので続く。7.4 では空として扱われ、行が消えた）。正常な保存ではできず、DB を手で触ったときくらいだが、起きると公開側の全部に響くので、M6 の失敗の理由に `unreadable` を足して扱う
- 2026-12-06: 長い題名で差し戻した画面（a=27・a=131）は、管理操作ログの項目名に題名を入れて、厳格な SQL モードで SQL のエラーになっていた（main では 500 の画面の続きで出ていたので目立たなかった）。`logHandler::writeToLog()` で列の長さに切り詰めた（be23980c5。1.3.x 向けの #2095 にも同じ直しを入れた）

- 2026-12-06: #2082 の直しで、main と違うのは計画の 3 手順のほかに 2 手順（05/upd-bar-html・05/upd-to-existing-baz-html）あった。新規では suffix を外さないので、DB に `bar.html` のようなエイリアスがそのまま入っていることがある。main は更新で `bar.html` を付けると、外す前の値でそれと衝突させて差し戻していた。修正後は外した `bar` で確かめるので保存される。URL は `bar.html` と `bar.html.html` で、実際には衝突しない（正しい側の違い）。記録は `rec-m3b.js`（#2082 で変わる手順を末尾に移したもの）で取ると、新しい文書の ID のずれの連鎖が消える
- 2026-12-06: a=133（下書きの表示）で権限のダイアログが出るように見えた件は、M5 の検証でも main と同じだった。検証のスクリプトが、応答に含まれるツリー用の JS の `alert(` の文言を拾った読み違いの見込みが高い（M3 の検証で、本物のダイアログは jAlert で判定すると確かめた）。公開の権限の無い利用者が送る値を作って `save_draft` で a=133 へ移る経路は main と同じで、M5 の範囲外（見送る）

設計の見直し（2026-12-05）で分かったこと:

- 根の無理は 4 つあった。(1) 下書きの中身を作る `REVISION::convertData()` が文書の 22 列を全部埋める写しで、採用が全項目を上書きする。フォームから送られなかった項目も既定値（`content_dispo`・`hidemenu` は空文字、`parent` は 0 など）で埋まる (2) 文書を更新する手順が、通常の保存（`save_resource.processor.php`）と採用（`DocAPI::updateFromDraft()`）の 2 本ある。採用の側に通常の保存の後始末（エイリアスの重複・`isfolder`・親のフォルダーの状態・`publishedon`）を 1 つずつ足すことになった (3) 失敗しうる全項目の保存を公開側の要求の中で動かしていて、失敗の置き場が無い (4) 下書きの中身に型も版も無い
- SQL のエラーは戻り値にならない。`db()->update()` は失敗すると `evo()->messageQuit()` を呼び、システムログに書いて 500 を返して `exit` する（`manager/includes/extenders/dbapi/mysqli.inc.php` の `exec()`、`manager/includes/traits/document.parser.subparser.trait.php` の `messageQuit()`）。予約の採用の UPDATE が失敗すると、その公開側の要求が 500 で終わり、予約の行は `standby` のまま残る。`cacheRefreshTime` も過去のままなので、次の要求も同じ採用を試して 500 になる（main の今の動き。直すまでサイトの全部の要求が 500 になりうる）。`updateDraft()` の「Update failed」のログの枝には、SQL のエラーでは入らない
- main の下書きは、もともと壊れていた。`menuindex` に文字の入った下書きは厳格な SQL モードで採用の UPDATE 全体が失敗する、重複したエイリアスのまま採用する、`publishedon` が採用のたびに今の時刻になる、親を変える下書きで親のフォルダーの状態が直らない、など
- 下書きの画面（`mutate_draft.dynamic.php`）は、通常の編集画面と同じ `tab_general.tpl`・`tab_settings.tpl` と `fields.php` の欄を出していて、エイリアス・親・テンプレート・公開の欄まで下書きで変えられた。採用の失敗の主な原因はここ
- 中身の項目だけなら、採用の値は「下書きの値」と「今の文書の行（種類とテンプレート）」だけで決まる。DB のほかの行（同じエイリアスの文書・子・親）を見る必要が無くなり、下書きの保存のときの整形と採用のときの整形が同じ関数になる
- `REVISION::getDraft()` は、読むときにも保存用の `convertData()` を通している。URL 型の TV は、保存済みの値にもう一度 `normalize_url_tv_value()` がかかる（`tv5_prefix` のキーも下書きに入っているため）。保存のときの変換と、読むときの絞り込みを分ける
- `DocumentAPI`（`manager/includes/extenders/ex_documentapi.php` の 419 行付近）は、`getDraft()` を通さずに `site_revision.content` を直接読み、文書の列にあるキーを全部上書きする。TV は `/^tv([0-9]+)(.*)$/` で拾うので、`tv5_prefix`（接頭辞）の値が `tv5` の値を上書きする
- プレビュー（`getPreviewObject()`）は、フォームに `pub_date`・`unpub_date`・`publishedon` が無くても `toTimeStamp(0)` の値で埋める。`getDocumentObject()` は `isset($previewObject[$k])` の項目を文書の値に重ねるので、欄の無い画面からのプレビューでは、これらが文書の値でなく空になる（今も、公開の権限の無い利用者の画面と `publishedon` で起きている）
- ManagerManager（同梱。`assets/plugins/managermanager/`）は、下書きの画面（a=131）でも `OnDocFormRender` で規則を実行する。`mm_requireFields` は、必須にした欄が画面に無いと、`mmRequire.fieldValue(undefined)` が空文字を返して保存を止める（`widgets/mm_requirefields/mm_requirefields.js` の `submit` の処理）。ほかの規則（`mm_hideFields`・`mm_renameField`・`mm_changeFieldHelp`・`mm_synch_fields`・`mm_moveFieldsToTab` など）は、欄や移し先のタブが無ければ何もしない（`mmMoveFields.forTab()` はタブが無いと `null` を返す）。`mm_default`・`mm_inherit` は新規の画面（a=85・4・72。`mm_inherit` は 85・4）でだけ動き、下書きの画面では何もしない（`mm_default.php` の 25〜28 行。「下書きの画面でも `mm_default('template', …)` が動く」という見立てがあったが、実装では動かない）
- 完全な削除（`DocAPI::purge()`）は下書きの行も消す。残っていた古い孤立した行はマイグレーション `20261201_180000_remove_orphan_resource_drafts.php` が消した。予約の採用で文書の行が無いのは、外から SQL で消したときなどに限る
- 予約を受け付ける `setStandBy()`（`publish_draft_content.processor.php` の中の関数）と、予約を取り消す `REVISION::chStandbytoDraft()` は、行の状態を別々の場所で書き換えている。`site_revision.description`（varchar(255)）は、本体のどこも書いていない
- 予約に失敗した行は、main では `standby` のまま残るが、`updatePublishStatus()` が最後に `cacheRefreshTime` を 0 にするので、次に試すのは、ほかの予約の時刻が来たときかアップデートのあと（`reflectDueSchedules()`）になる。いつ試されるかが決まっていない

M1・M2 と最初の M3 で分かったこと（新しい仕様でも残るもの）:

- 予約の採用（`DocumentParser::updateDraft()`）は、`executeParser()` の始めの `updatePublishStatus()` から公開側で動く（ほかに `manager/session_keepalive.php`・`resources_list.static.php`・`document_data.static.php`）。管理画面の関数（`webAlertAndQuit()`・`saveFormValues()`・`convertDataUriToFiles()`）は、予約の採用から呼べない
- 採用の `DocAPI::update()` は、`fieldsForUpdate()` で `published` が 1 なら `publishedon` をいつも今の時刻にし、`publishedby` が空なら `editedby` を入れる。中身の項目だけを渡すなら `published` を渡さないので、この枝に入らない（`publishedon`・`publishedby` は変わらない）
- `DocAPI::correctResourceFields()` は、`editedby` が空のとき中で `getLoginUserID()` を読む。予約の採用（公開側）では、下書きの行の `editedby`（`REVISION::save()` が管理画面の利用者の ID を必ず入れる）を渡すので、閲覧者のセッションは読まれない
- 新規の `publishedon` を決める規則が 2 か所にあった（`normalizeForSave()` の `published ? 今 : 0` と、そのあと `getInputValues()` が上書きする `publishedonForSave()`）。最初の M3 で 1 か所にした（M3 で生かす）
- 通常の保存の癖（M2 では変えていない）: 末尾 `/` のエイリアスは `/` を付けたまま重複を確かめる。更新で `bar` がある状態で別の文書を `bar.html` にすると、重複の確かめのあとで suffix を外すので `bar` の重複が生まれる。URL 型の TV は値が空でも接頭辞が `http://` なら `http://` だけが保存される。題名が 255 文字を超えると 500 になる（最後の 1 つは M4 で直す。ほかは別の Issue の候補）
- 範囲の見立て（最初の M3 まで）: M2・M3 で 8〜11 ファイル・400〜600 行ほどになり、採用の側に書く処理が増え続けた。これが設計の見直しのきっかけ

新しい仕様で意味を失ったもの（記録として残す）:

- 「下書きの画面は `donthit` の欄を出すが、下書きの保存は入れない」「ウェブリンクの画面は `content_dispo` を送らないので、下書きに空文字で入り、厳格な SQL モードで採用が失敗する」「採用は下書きの `published` を使わず、今の文書の `published` を起点に `setPubStatus()` をかけ直す（#2003）」「表示順の差は整数化だけ」は、下書きがこれらの項目を持たなくなるので、main では起きなくなる（1.3.x では残る。#2085）

## Decision Log

本人の決定（2026-12-05。新しい仕様）:

- 2026-12-05（本人の決定）: 下書きで変えられる項目は中身だけにする。題名（`pagetitle`）・長い題名（`longtitle`）・説明（`description`）・要約（`introtext`）・本文（`content`）・メニューの名前（`menutitle`）・TV。エイリアス・親・テンプレート・メニューの並び順・公開の欄（`published`・`pub_date`・`unpub_date`）・種類・`contentType`・`isfolder`・`richtext`・`searchable`・`cacheable`・`hidemenu`・`donthit` などは、下書きの画面から外し、通常の保存で変える。「来月 1 日に URL ごと差し替える」はできなくなる
- 2026-12-05（本人の決定）: 下書きを作ったあとの文書の変更は、今のまま上書きでよい。下書きが持つのは中身の項目だけになるので、上書きされるのもそれだけ（移動・並べ替え・エイリアスの変更は巻き戻らない）。下書きの中身の形を差分にはしない
- 2026-12-05（本人の決定）: 予約の採用が失敗したら、止めて理由を出す。公開側の要求は止めず、その予約を「失敗」の状態にして試すのをやめる。予定の一覧（`manager/actions/report/site_schedule.static.php`）と下書きの画面に理由を出し、直したら予約し直す
- 2026-12-05（本人の決定）: M3 は決めた仕様で作り直す。最初の M3 の使える部分は生かし、場当たりの手当てを main に残さない

本人の決定（2026-12-06。書き直した計画への答え）:

- 2026-12-06（本人の決定）: アップグレードの時点でサイトに残っている下書きに、中身以外の変更が入っていたら、ログで知らせる。例: 1.3 で「来月 1 日にエイリアスを `campaign` から `campaign-2027` に変える」下書きを予約してあるサイトを 1.4 に上げると、来月 1 日には本文や題名だけが変わり、エイリアスは `campaign` のまま（予約は成功の扱いで、どこにも何も出ない）。選択肢は (1) 何もしない。告知（`deprecations.md` とリリースノート）に書くだけ (2) アップグレードのマイグレーションで、中身以外の項目が今の文書と違う下書きを探し、文書の ID と違っていた項目（`alias`・`parent` など）をシステムログに 1 回残す。下書きも文書も書き換えない → 決定: (2)（M7）
- 2026-12-06（本人の決定）: #2085（1.3.x）は、1.3 だけの直しで進める。退避した最初の M3 の実装を元に、1.3 の作り（全項目の下書き）のまま 4 点（採用でのエイリアスの重複・親のフォルダーの状態・整数の列・予約の権限）を直す。main と直し方が違うことを #2085 に書く（Artifacts and Notes）
- 2026-12-06（本人の決定）: リンク属性（`link_attributes`）は下書きに残す。`REVISION::DRAFT_FIELDS` に入れ、下書きの画面にも欄を残す（下の Claude の決定「本人が挙げた 7 つに無い項目は外す」のうち、`link_attributes` の分を上書きする）
- 2026-12-06（本人の決定）: ごみ箱に入った文書の予約は、採用せず失敗にする（理由のコード `deleted`。下の Claude の決定「ごみ箱にあっても採用する」を上書きする）
- 2026-12-06（本人の決定）: 予約の失敗は、リソースツリーにも出す（予定の一覧・下書きの画面・システムログに加えて。下の Claude の決定「失敗を出す場所は 3 つ」を上書きする）

Claude の決定（2026-12-06。新しい仕様の中の作り）:

- 2026-12-06（Claude）: 本人が挙げた 7 つに無い項目は、下書きから外す。`link_attributes`（リンク属性）・`content_dispo`・`type`・「キャッシュを空にする」（`syncsite`）も外れる。ウェブリンクのリンク先は `content` の列なので、下書きで変えられる → `link_attributes` は、同じ日の本人の決定で下書きに残すことになった。`content_dispo`・`type`・`syncsite` は外すまま
- 2026-12-06（Claude）: 下書きが持つ項目の一覧は `REVISION::DRAFT_FIELDS` の 1 か所に置く。保存のとき（フォームの値 → 下書き）も、読むとき（`getDraft()`）も、この一覧と `tv<数字>` のキーだけを通す。古い下書き（22 項目）は読むときに絞られるので、DB の行を書き換えるマイグレーションは要らない（行に残る余分なキーは、次に保存したときに消える）。代替案: マイグレーションで全部の行を書き直す → 読むときに絞れば同じ結果になり、書き換えの失敗の心配が増えるだけなので採らない
- 2026-12-06（Claude）: 下書きの中身に版の印は足さない。読むときに項目の一覧で絞るので、古い形も新しい形も同じ読み方になる（版で分ける処理が要らない）
- 2026-12-06（Claude）: 下書きの保存のときの整形と、採用のときの整形は、同じメソッド `DocAPI::draftFieldsForSave($doc, $fields)` にする。前後の空白を除く（通常の保存の `initValue()` と同じ）、空の題名（ウェブリンクは `untitled_weblink`、ほかは `untitled_resource`）、ウェブリンクの本文（`referenceContentForSave()`）、長さの確かめ。種類とテンプレートは、下書きでなく今の文書の行から取る。止めずに `[値, 理由]` を返す（理由は `normalizeForSave()` と同じ配列の形）
- 2026-12-06（Claude）: 文書を更新する手順を 1 本にまとめる作り直しはしない。採用が書くのは 7 つの列と TV だけになり、通常の保存の後始末（エイリアス・フォルダー・公開の項目）が要らなくなるので、2 本のままで食い違いが起きない。代替案: 採用も `save_resource.processor.php` の手順を通す → 管理画面の関数とイベントに頼っていて公開側から呼べず、大きな作り直しになる
- 2026-12-06（Claude）: `DocAPI::update()` の `publishedon`・`editedby` の扱いは、main のままに戻す（最初の M3 の変更を入れない）。中身だけの採用は `published` を渡さないので `publishedon` を触らず、予約の採用の `editedby` は下書きの行の値がいつも入っている。push していない変更を入れないだけなので、外部のコードから見た `update()` の動きは 1.3 と変わらない。`deprecations.md` の「DocAPI の update() の publishedon」の項も入れない
- 2026-12-06（Claude）: 採用で入る利用者の ID。`publishedby` は触らない（公開の状態を変えないため）。`editedby` は、今すぐ採用は操作した利用者（通常の保存と同じ）、予約の採用は下書きを最後に保存した利用者（`site_revision.editedby`。main と同じ）。予約の採用には操作する人がいないので、中身を書いた人にする。`editedon` はどちらも採用の時刻。代替案: 予約を受け付けた利用者にする → 行に入れる列が無く、表を変えることになるので採らない
- 2026-12-06（Claude）: 予約の採用の失敗の状態は、表を変えずに `status='draft'` に戻し、`description` に `adopt_failed:<理由のコード>` を入れて表す（例: `adopt_failed:too_long:pagetitle`）。`status` の値を読む所（一覧・ボタン・`DocumentAPI`）は、失敗の行をふつうの下書きとして扱うので、直さずに済む（リソースツリーだけは、本人の決定で失敗のアイコンを出すので、問い合わせとアイコンの出し分けを直す）。予約の対象（`EvoPublishSchedule::draftWhere()` の `status='standby'`）から外れるので、試すのをやめる。代替案: (a) `status` に新しい値 `failed` を足す → `draft`・`standby` で絞っている読む所の全部（`nodes.php`・`resources_list.static.php`・`REVISION::_setStatus()`・採用と削除の処理・`DocumentAPI`）と外部のコードが、その行を見失う (b) `standby` のまま `description` で見分ける → ツリーに予約の時計のアイコンが出続け、採用されない予約が予約に見える
- 2026-12-06（Claude）: 理由は文でなくコードで持つ（`interrupted`・`too_long`）。公開側の要求で書くので、文にすると閲覧者の言語で決まってしまう。出すときに言語ファイルの文にする
- 2026-12-06（Claude）: 予約の採用は、先に行を失敗の状態（理由は `interrupted`＝途中で止まった）にしてから採用し、成功したら行を消す。1 文の `UPDATE … WHERE internalKey=… AND status='standby'` で切り替え、変わった行が 1 でなければ、ほかの要求が先に取ったものとして飛ばす。SQL のエラーで要求が `exit` しても、行はもう予約でないので次の要求は試さず、理由が残る。この切り替えが、同時に来た 2 つの要求が同じ下書きを 2 回採用するのを防ぐロックにもなるので、「予約の採用にロックが無い」はこの計画で一緒に直す（別々に作ると、同じ行の状態の切り替えを 2 度設計することになる）
- 2026-12-06（Claude）: 失敗の状態を消すのは、予約し直したとき（`description` を空にする）と、今すぐ採用・下書きの削除で行が消えるとき。下書きを保存し直しただけでは消さない。予定していた更新がまだ行われていないことを、予約し直すか採用か削除で片付くまで見せ続けるため
- 2026-12-06（Claude）: 失敗を出す場所は、予定の一覧・下書きの画面・システムログの 3 つにする。ツリーのアイコンやダッシュボードは変えない（本人の決定の範囲。足すなら別の Issue） → 同じ日の本人の決定で、リソースツリーにも出すことになった。ダッシュボードは変えないまま（別の Issue の候補）。子リソースの一覧（`resources_list.static.php`）は、ツリーと同じ見方をすると書かれているので、M6 でツリーとそろえる（2026-12-06、Claude）
- 2026-12-06（Claude）: 予約の時刻に文書がごみ箱にあっても、採用する（今と同じ）。中身だけの更新はごみ箱の文書に害が無く、文書の公開の予約（`pub_date`）もごみ箱かどうかを見ずに反映している。失敗にすると、復元のあとに予約し直す手間が増える。代替案: 失敗にして理由「ごみ箱にある」を出す → 同じ日の本人の決定で、代替案（失敗にする）になった
- 2026-12-06（Claude）: ごみ箱の文書を失敗にするのは、予約の採用だけにする。確かめる場所は `updateDraft()`（予約の採用の入口）で、`draftForAdoption()` には入れない。今すぐ採用と予約の受け付け（a=129）は、今までどおりごみ箱の文書でも通す（通常の保存も、ごみ箱の文書を保存できる。`save_resource.processor.php` と `ManagerAPI::documentEditorDenial()` に `deleted` の確かめが無い）。予約を受け付けたあと、時刻までに復元すれば採用される
- 2026-12-06（Claude）: リンク属性の欄は、下書きの画面では「一般」のタブの「メニュー」のまとまり（メニューの名前の下）に出す。`tab_general.tpl` に `[+fieldLink_attributes+]` を 1 つ足し、`collect_tab_general_ph()` が下書きの画面のときだけ `fieldLink_attributes()` を入れる（通常の編集画面では空文字で、今までどおり「設定」のタブに出る）。出す条件は今と同じ（種類によらずいつも出す）。代替案: 下書きの画面にも「設定」のタブを出し、リンク属性以外の 12 の欄を空にする → 見出しだけの空のまとまり（公開設定・種類）が残り、欄が 1 つだけのタブになるので採らない
- 2026-12-06（Claude）: リソースツリーの失敗のアイコンは、既存の Silk の画像 `manager/media/style/common/images/icons/error.png` を使い、新しい画像は足さない（`style.defaults.php` に `tree_draft_failed` のキーを足す）。ツリーの問い合わせは、`rev.status AS status` を main のまま素の列で残し、失敗かどうかを別の列（`REVISION::failedSelectExpr()` の `EXISTS(…) AS adopt_failed`）で足す。`GROUP BY` は main の `sc.id,rev.status` のまま。列の順番で受けているのは `nodes.php` の 1 か所だけで、`status` の直後の列を受ける（M6 の検証で、`status` を式に変える形や `GROUP BY` に `rev.description` を足す形は、MySQL の ONLY_FULL_GROUP_BY で DISTINCT と ORDER BY の `sc.editedon` の判定に通らず、ツリーが 500 になった）
- 2026-12-06（Claude）: 予約の時刻に文書の行が無いとき（外から消されたとき）は、予約の行を消してシステムログに残す（完全な削除とマイグレーション `20261201_180000` が孤立した行を消すのと同じ扱い）。どの画面からも開けない行を失敗の状態で残しても、理由を出す場所が無い
- 2026-12-06（Claude）: 採用するとき、下書きの TV が今の文書のテンプレートに無ければ、その値は捨てる（失敗にしない）。種類が変わっていれば、今の種類で整える。下書きを作ったあとの文書の変更は巻き戻さない、という本人の決定に合わせる
- 2026-12-06（Claude）: 下書きが無いのに採用の処理（a=129）が呼ばれたときは、文書を更新せず、イベントも出さずに文書の画面へ戻す。main は `published` だけを渡して `update()` を呼ぶので、`editedon` と `publishedon` が今の時刻になり、`OnDocPublished` が出ていた
- 2026-12-06（Claude）: #2082（エイリアスの重複の確かめを保存する形にそろえてから行う）と #2084（長さを超える保存が 500 になる）の main 側を、この計画に入れる。どちらも `ex_docapi.php` の同じ整形（`aliasForSave()`・`normalizeForSave()`）を触り、別の PR にすると衝突するため。#2082 は M3 のコミット 3、#2084 は M4 の長さの確かめで閉じる。M3 の自己レビューの低 1（新規の `createdby`・`createdon` を `getInputValues()` と `normalizeForSave()` の 2 か所で決めている）も同じコミットで直す
- 2026-12-06（Claude）: 長さの確かめ（`pagetitle`・`longtitle`・`description`・`menutitle`・`link_attributes` は 255 文字まで）は DocAPI の 1 つのメソッドにし、下書きの保存・採用と、通常の保存（`normalizeForSave()`）の 3 か所から呼ぶ。通常の保存は、題名が 255 文字を超えると 500 になっていたのが、警告を出して編集画面へ戻る形に変わる（正常な保存の動きは変えない）。`introtext`（text）・`content`・TV（mediumtext）の大きさは確かめない（起きにくく、起きたときは上の「途中で止まった」で扱う）
- 2026-12-06（Claude）: 下書きの画面は「設定」のタブを丸ごと出さない。残る欄が無いため（同じ日の本人の決定でリンク属性が残ることになったが、欄が 1 つだけのタブにはせず、「一般」のタブへ出す。上の決定）。「一般」のタブの中で外す欄（エイリアス・テンプレート・メニューの並び順の行・親）は、`collect_tab_general_ph()` の中で、既存の `evo()->doc->mode === 'normal' ? fieldPublished() : ''` と同じ書き方で出し分ける。tpl は通常の編集画面と共用のまま
- 2026-12-06（Claude）: `mm_requireFields` は、必須にした欄が画面に無いときは確かめから外す（`els` が空なら飛ばす）。`mm_default`・`mm_inherit` は新規の画面でだけ動くので、下書きの画面のための手当ては要らない
- 2026-12-06（Claude）: `DocumentAPI` の下書きの読み込みは `REVISION::getDraft()` を通す形に直す（この計画で一緒に直す）。直接読む所が残ると、古い下書きの中身以外の項目を読む経路が残る。同じ直しで、TV の値を接頭辞で上書きする不具合も消える
- 2026-12-06（Claude）: 最初の M3 の 5 コミットは push していないので、main（750453613）から積み直す。元の実装は `backup/1844-m3-first-attempt` のブランチ（ローカル）に残し、1.3.x 向けの #2085 の元にする（Artifacts and Notes）
- 2026-12-06（Claude）: PR は 1 本（M3〜M7。ブランチは Issue に紐づけた `fix/1844-draft-save-normalization`）にし、段ごとにコミットを分ける。差分が大きくて読みにくいとき（目安は 800 行超）は、M6 と M7 を別のブランチ（base はこのブランチ）に分ける

要確認（実装のときに Docker で確かめる前提）:

- 確認済み（M6）: `db()->update()` のあとの `db()->getAffectedRows()` は、変わった行の数を返す（MariaDB 11・MySQL 8.0。`claimForAdoption()` の 2 回目は false）
- 要確認: 公開側の要求で `lang()` が言語ファイルを読めること（`draftFieldsForSave()` の空の題名。main の `fieldsForUpdate()` も公開側で `lang('untitled_resource')` を呼んでいる）
- 要確認: `save_resource.processor.php` が `normalizeForSave()` の理由を `code` ごとにどう戻しているか（`too_long` を `invalid_date` と同じ戻り方にする）
- 確認済み（M6）: リソースツリーの問い合わせの `GROUP BY` に `rev.description` を足す形は、MySQL の `ONLY_FULL_GROUP_BY` で通らなかった（上の Decision Log の別の列の形にした）。MariaDB は `ONLY_FULL_GROUP_BY` を足すと main でもツリーが落ちる（主キーからの関数従属を見ない）ので、この計画の対象外
- 要確認: テーマごとの `style.php` が `style.defaults.php` のキーを上書きする作りで、`tree_draft_failed` を既定に足すだけで全テーマに出ること（`assets/docs/theme-variables.md`）
- 確認済み（M5）: `getPreviewObject()` で、フォームに無い `pub_date`・`unpub_date`・`publishedon` を埋めないようにしたので、通常の編集画面からのプレビューの `[*publishedon*]` が、0 で上書きされた 1970 年のような値ではなく文書の値になる。公開の権限の無い利用者の `pub_date`（disabled で送られない）も同じく文書の値になる（改善。PR の本文に書く）

これまでの決定（2026-12-01〜05。新しい仕様で意味を失ったものは、そう書いて残す）:

- 2026-12-01（Claude）: #1844 の 2・3・1・5 は先に別の PR で直した（#2003・#2004・告知・`@@EVAL` を公開側で評価しない）。4 は整形の場所が保存の処理のファイルの関数・`DocAPI::initValue()`・`setValue()` に分かれていて、下書きの保存（`save_draft_content.processor.php`）からは使えない形のため、寄せる作業が大きく、ExecPlan にした。ユーザーの決定（Issue #1844 のコメント）で 1.4 で進める
- 2026-12-05（Claude）: 共通のメソッドは、エラーで止めず理由を返す（`draftForAdoption()` と同じ `[値, 理由]` の形）。差し戻し（`saveFormValues()`・`webAlertAndQuit()`）は呼ぶ側の処理のファイルで行う。予約の採用が公開側で動くため → 新しい仕様でも同じ
- 2026-12-05（Claude）: 下書きの保存の時点で決められる整形（型と既定値、エイリアスの整形と自動の付与、末尾 `/`、拡張子から contentType、`richtext`、ウェブリンクの本文と空の題名）は下書きの保存でかけ、下書きの画面にも整えた値が出るようにする。DB の今の状態で決まるもの（エイリアスの重複、子があれば `isfolder`、親・前の親の `isfolder`）は採用のときに通常の保存と同じメソッドで決める → 新しい仕様で大半が意味を失った。残るのは、ウェブリンクの本文と空の題名を保存の時点で整えること。DB の今の状態で決まるものは、下書きが持たなくなった
- 2026-12-05（Claude）: M2 は通常の保存の動きを変えない。`friendly_url_suffix` を外す順（重複の確かめのあと・更新だけ）も今のまま移す → 済み
- 2026-12-05（ユーザー決定）: 採用のときにエイリアスの重複が見つかったら。選択肢: (1) 採用しない。今すぐ採用は警告を出して下書きの画面へ戻し、予約は反映せずにログを残して予約を残す（今の、設定で使っているページの `protectedPubError()` と同じ扱い） (2) 連番（`_2` など）を付けて採用する (3) エイリアスだけ今の文書の値のままにして採用する。推奨は (1)（通常の保存も重複なら保存しない） → 決定: (1) → 新しい仕様で、main では意味を失った（下書きがエイリアスを持たないので、採用で重複は起きない）。1.3.x（#2085）では生きている
- 2026-12-05（ユーザー決定）: 下書きの保存・採用で `OnBeforeDocFormSave`・`OnDocFormSave` を出すか。選択肢: (1) 今のまま出さない（採用は `OnDocPublished` の `draftManual`・`draftScheduled` だけ） (2) 今すぐ採用だけで出す (3) 予約の採用も含めて出す。推奨は (1)（予約の採用は公開側で動き、管理画面を前提にしたプラグインが壊れうる。イベントの引数を変えない Interfaces の決まりにも合う） → 決定: (1) → 新しい仕様でも同じ
- 2026-12-05（ユーザー決定）: 採用のときの `publishedon`・`publishedby`。選択肢: (1) 通常の保存と同じ（公開のままなら今の値を保ち、過去の公開日ならその日、非公開になれば 0） (2) 今のまま（公開なら採用のたびに今の時刻、非公開でも残す）。(1) にすると、`publishedon` の新しい順で並べる一覧（新着など）で、採用した文書が先頭に来なくなる。実装は `updateFromDraft()` で値を決めて渡し、`DocAPI::update()` の `fieldsForUpdate()` は渡された `publishedon` を上書きしない形にする（外部のコードが `update()` に `publishedon` を渡したときの動きも変わる） → 決定: (1) → 新しい仕様では、採用が公開の状態を変えないので、`publishedon`・`publishedby` に触らないことで同じ結果になる（採用しても `publishedon` は変わらない。新着の一覧で先頭に来なくなる点は同じ）。`update()` を変える実装は要らなくなった
- 2026-12-05（ユーザー決定）: 下書きの画面の文書グループ。選択肢: (1) 下書きの画面にアクセス権のタブを出さない (2) 下書きに入れて、採用で文書グループに反映する（下書きの形が変わる） (3) この計画では扱わず、別の Issue にする。推奨は (1)（画面で変えたのに消える状態をなくし、下書きの形も変えない） → 決定: (1) → 新しい仕様でも同じ（M5 で「設定」のタブと一緒に外す）
- 2026-12-05（Claude 決定）: `donthit` を下書きに入れるか。選択肢: (1) 入れる（`convertData()` で、項目があるときだけ足す。古い下書きは項目が無いので、採用で変えない） (2) 今のまま。推奨は (1) → 決定: (1) → 新しい仕様で意味を失った（`donthit` は下書きの項目でない。最初の M3 の実装は入れない）
- 2026-12-05（Claude 決定）: 下書きの本文の Data URI の画像。選択肢: (1) 下書きの保存で通常の保存と同じくファイルにする（下書きを捨ててもファイルは残る） (2) 今すぐ採用のときだけファイルにし、予約の採用は CLI の移行に任せる (3) この計画では扱わない。推奨は (1)（`convertDataUriToFiles()` は管理画面の関数で、下書きの保存は管理画面で動く） → 決定: (1) → 新しい仕様でも同じ（本文は下書きの項目）
- 2026-12-05（Claude）: 整形のメソッドは `normalizeForSave($form_v, $mode, $canPublish = null, $userId = null)` にし、今の文書の値は引数にしない。今の文書の値で公開の項目を決める部分は `publishFieldsForUpdate($f, $existing, $canPublish = null, $userId = null)` に分けた。保護ページの確かめが、公開の権限で上書きする前の値を見る必要があるため。理由は配列（`[]` か `['code' => …, 'message' => …]`）で返す（`draftForAdoption()` の理由は文字列で、型が違う） → 通常の保存の作りとして残る。`draftForAdoption()` の理由も、この計画で配列の形にそろえる
- 2026-12-05（Claude）: 公開の権限と利用者 ID は引数で受け、`null` のときだけ `hasPermission('publish_document')`・`getLoginUserID()` で補う。権限を引数で受ける点は `draftForAdoption()` と同じだが、既定は逆（`draftForAdoption()` の既定は権限あり。こちらは通常の保存の動きを変えないため、ログイン中の利用者で補う）。M3 で渡し忘れると閲覧者のセッションで判定するので、採用からは必ず渡す。予約の採用は公開側で動き、閲覧者のセッションで判定させないため。M3 の予約の採用では、権限ありと下書きの `editedby` を渡す → 通常の保存の作りとして残る。採用は公開の項目を決めなくなったので、採用から権限と利用者を渡す話は意味を失った（`draftForAdoption()` の `$canPublish` の引数も消す）
- 2026-12-05（Claude）: `get_alias_from_title()`・`get_alias_num_in_folder()` は ManagerAPI に残し、DocAPI からは `manager()` で呼ぶ（`manager()` が ManagerAPI を読み込む）。新規の画面（`mutate_content/functions.php`）と処理のファイルからも呼ばれているため → 通常の保存の作りとして残る（公開側から呼ぶことは無くなった）
- 2026-12-05（ユーザー決定）: `DocAPI::setValue()`（public）は、非推奨の期間を置かずに消す（警告なし）。処理のファイルの関数を呼んでいて保存の画面の外からは動かず、本体にも呼び出しが無かった。`deprecations.md` の「1.4 で消した・変えたもの」に書いた → 済み（M2）

## Outcomes & Retrospective

- （途中の教訓。2026-12-05）最初の M3 は、検証と自己レビューのたびに採用の側へ手当てを足すことになった（エイリアスの重複・`isfolder`・親のフォルダーの状態・`publishedon`・古い下書きの整数の列・利用者の ID）。指摘が同じ場所に続いたときは、手当てを重ねる前に「その処理が持つ範囲が広すぎないか」に戻る。今回の根は、下書きが文書の全項目を持つことだった

## Context and Orientation

用語:

- 通常の保存: 文書の編集画面（a=27・a=4・a=72）の保存。処理は `manager/processors/document/save_resource.processor.php`（a=5）。整形は `DocAPI::initValue()`・`normalizeForSave()`・`publishFieldsForUpdate()`（`manager/includes/extenders/ex_docapi.php`。M2 で寄せた）
- 下書き: 既存の文書にだけ作れる、採用するまで公開側に出ない版。`site_revision` の 1 行（`element='resource'`・`elmid`＝文書の ID・`version=0`）で、値は `content` の列に PHP の `serialize()` で入る。読み書きは `manager/includes/extenders/ex_revision.php` の `REVISION`（`evo()->revision`。`evo()->loadExtension('REVISION')` で読み込む）
- 下書きの画面: a=131（`manager/actions/document/mutate_draft.dynamic.php`）。欄は `manager/actions/document/mutate_content/` の `fields.php`（欄ごとの関数）・`functions.php`（`collect_tab_general_ph()` など）・`tab_general.tpl`・`tab_settings.tpl` を、通常の編集画面と共用している。下書きの画面では `evo()->doc->mode` が `'draft'`
- 下書きの保存: `manager/processors/document/save_draft_content.processor.php`（a=128）
- 採用: 下書きを文書へ反映すること。今すぐ採用と予約の受け付けは `manager/processors/document/publish_draft_content.processor.php`（a=129。画面は a=133 の `manager/actions/document/publish_draft.dynamic.php`）。予約の採用は `DocumentParser::updateDraft()`（`manager/includes/traits/document.parser.subparser.trait.php`）で、`DocumentParser::updatePublishStatus()`（`manager/includes/document.parser.class.inc.php`）から呼ばれ、公開側では `executeParser()` の始めで動く。どちらも `DocAPI::draftForAdoption()` で採用する値を決め、`DocAPI::updateFromDraft()` で `update()` と TV の保存をする
- 予約: 下書きの行が `status='standby'` で `pub_date`（採用の日時）を持つ状態。対象の条件は `EvoPublishSchedule::draftWhere()`（`manager/includes/publish_schedule.class.inc.php`）の 1 か所。取り消し（a=134。`unpublish_draft_content.processor.php`）は `REVISION::chStandbytoDraft()` で `status='draft'` に戻す
- 予定の一覧: a=70（`manager/actions/report/site_schedule.static.php`）
- 厳格な SQL モード: MySQL 5.7 以降・MariaDB の既定。整数の列に空文字、長さを超える文字列を入れると、切り詰めずにエラーにする
- ManagerManager（MM）: 同梱のプラグイン（`assets/plugins/managermanager/`）。サイトごとの規則（`mm_rules`）で、編集画面の欄を隠す・必須にする・タブを移すなどを、`OnDocFormRender` で出す JS で行う

`site_revision` の表（`install/sql/create_tables.sql`。この計画では表を変えない）: `internalKey`（主キー）・`element`・`elmid`・`version`・`status`（varchar(20)。コメントは inherit,pending,draft,auto-draft,standby,private）・`description`（varchar(255)。本体は書いていない）・`content`（mediumtext）・`editedon`・`editedby`・`submittedon`・`submittedby`・`approvedon`・`approvedby`・`pub_date`・`checksum`。一意のキーは（`element`, `elmid`, `version`）。

下書きが持つ項目と、下書きの画面の欄（新しい仕様）:

| 欄（`fields.php` の関数） | 列 | 下書きの画面 | 下書きの中身 |
| --- | --- | --- | --- |
| 題名（`fieldPagetitle()`） | `pagetitle` | 出す | 持つ |
| ウェブリンクのリンク先（`fieldWeblink()`。種類がウェブリンクのとき） | `content` | 出す | 持つ |
| 長い題名（`fieldLongtitle()`） | `longtitle` | 出す | 持つ |
| 説明（`fieldDescription()`） | `description` | 出す | 持つ |
| 要約（`fieldIntrotext()`） | `introtext` | 出す | 持つ |
| メニューの名前（`fieldMenutitle()`） | `menutitle` | 出す | 持つ |
| リンク属性（`fieldLink_attributes()`。通常の編集画面では「設定」のタブ） | `link_attributes` | 出す（「一般」のタブの「メニュー」のまとまり、メニューの名前の下） | 持つ |
| 本文（`sectionContent()`。エディターの切り替え `which_editor` を含む） | `content` | 出す | 持つ |
| TV（`fieldsTV()`） | `site_tmplvar_contentvalues` | 出す（今の文書のテンプレートの TV） | 持つ（`tv<TV の ID>`） |
| エイリアス（`fieldAlias()`） | `alias` | 外す | 持たない |
| テンプレート（`fieldTemplate()`） | `template` | 外す | 持たない |
| メニューの並び順と「メニューに表示」（`fieldMenuindex()`。同じ行） | `menuindex`・`hidemenu` | 外す | 持たない |
| 親（`fieldParent()`） | `parent` | 外す | 持たない |
| 「設定」のタブ（`tab_settings.tpl`）のうち、リンク属性のほかの全部: 公開（もとから下書きでは出していない）・公開日・公開終了日・種類・コンテントタイプ・コンテントの扱い・フォルダー・リッチテキスト・検索の対象・キャッシュ・訪問の記録・キャッシュを空にする | `published`・`pub_date`・`unpub_date`・`type`・`contentType`・`content_dispo`・`isfolder`・`richtext`・`searchable`・`cacheable`・`donthit`（`syncsite` は列でない） | タブごと外す | 持たない |
| アクセス権のタブ（文書グループ） | `document_groups` | 外す（決定済み） | 持たない |

`site_revision.status` を読む所と、失敗の行（`status='draft'` で `description` が `adopt_failed:` で始まる）の見え方:

| 読む所 | 見る値 | 失敗の行の見え方 | 直すか |
| --- | --- | --- | --- |
| リソースツリー（`manager/frames/nodes.php` の 110・122・200・273 行付近） | `draft`・`standby` | 失敗のアイコン（下書きの鉛筆・予約の時計と別のもの）。右クリックのメニューは下書きあり | 直す（M6。問い合わせで失敗の行を `failed` として返し、アイコンを出し分ける） |
| 子リソースの一覧（`manager/actions/document/resources_list.static.php` の 156・188・485 行付近） | `draft`・`pending`・`standby` | 下書きのアイコン（予約の時計でない）。行のメニューは下書きあり | ツリーと同じく失敗のアイコンを出す（M6。`getStatusIcon()` に「下書きの有無はツリーと同じ見方」とあるので、ツリーとそろえる） |
| 編集画面のボタン（`mutate_content/action_buttons.php`。`REVISION::_setStatus()` の `hasDraft`・`hasStandby`） | `draft`・`standby` | 「下書きを開く」「下書きを削除」と、保存の選択肢の「下書きを採用」が出る。「下書採用日時を再指定」（予約中だけ）は出ない | 直さない |
| 予定の一覧（`site_schedule.static.php` の 130 行付近） | `standby` で `pub_date` が 0 より大きい | 予約の一覧からは消える | 「採用できなかった予約」の一覧を足す（M6） |
| 予約の対象（`EvoPublishSchedule::draftWhere()`。`updateDraft()` と、次に反映する時刻を求める `manager/includes/cache_sync.class.php` が使う） | `standby` | 対象から外れる（試さない。次に反映する時刻にも数えない） | 直さない |
| 採用の画面（`publish_draft.dynamic.php` の `fieldDraftPub_date()`） | `draft` の行の `pub_date` | 失敗した予約の日時が、日時の欄に入る（過去の日時のまま送ると、今と同じく今すぐ採用になる） | 直さない |
| 今すぐ採用の後始末（`publishDraft()` の DELETE） | `draft`・`standby` | 行が消える（失敗の状態も消える） | 直さない |
| 下書きの削除（a=130。`delete_draft_content.processor.php`） | `draft`・`standby` | 行が消える | 直さない |
| `DocumentAPI`（`ex_documentapi.php` の 419 行付近） | `draft` | 下書きとして読む | `getDraft()` を通す（M4） |
| `REVISION::getRevisionStatus()` | `version=0` の行の `status` | `draft` | 直さない |
| CLI `content:extract-datauri`（`manager/includes/cli/commands/content-extract-datauri.php`） | `element`・`version` | 変わらない | 直さない |

最初の M3 の 5 コミット（main の 750453613 との差。`git -C <作業ディレクトリ> diff 750453613 backup/1844-m3-first-attempt` で見られる）と、新しい仕様での扱い:

| コミット | 中身 | 扱い | 理由 |
| --- | --- | --- | --- |
| 148eae072 | 下書きの保存で `normalizeForSave()` の `draft` モードを通す（型と既定値・エイリアスの整形と自動の付与・末尾 `/`・拡張子から contentType・`richtext`）。`aliasForSave()` の `$checkDuplicate` の引数 | 戻す（作り直す） | 下書きがこれらの項目を持たない。`draft` モードと `$checkDuplicate` は消し、中身の項目の整形（`draftFieldsForSave()`）に作り直す（M4） |
| 148eae072 | 下書きの保存で、空の題名とウェブリンクの本文を整える。`DocAPI::referenceContentForSave()` | 生かす | 題名と本文は中身の項目。`referenceContentForSave()` は通常の保存の重なりを消す部品でもある（M3）。下書きからの呼び方は `draftFieldsForSave()` に作り直す（M4） |
| 148eae072 | 下書きの保存で、本文の Data URI の画像をファイルにする | 生かす | 本文は中身の項目（M4 で `save_draft_content.processor.php` に入れ直す） |
| 148eae072 | 下書きに `donthit` を入れる（`ex_revision.php`） | 戻す | `donthit` は下書きの項目でない |
| 148eae072 | 採用（`draftForAdoption()`）で、エイリアスの重複・`friendly_url_suffix`・子があれば `isfolder`・`publishedon`・`publishedby`・`pub_date` を決める。`$userId` の引数 | 戻す | 採用がこれらの項目を書かない。`draftForAdoption()` は中身だけの形に作り直す（M4） |
| 148eae072 | 採用（`updateFromDraft()`）で、親と前の親の `isfolder` を直す | 戻す | 採用が親を変えない |
| 148eae072 | `DocAPI::update()` は渡された `publishedon` を上書きせず、`editedby` が渡されたとき（空でも）はログイン中の利用者で補わない | 戻す（main のまま） | 採用が `published`・`publishedon` を渡さず、予約の採用の `editedby` はいつも入っている。push していない変更を入れないだけなので、互換の変化は無い |
| 148eae072 | 新規の `publishedon` を `publishedonForSave()` の 1 か所で決める（`normalizeForSave()` の `new`） | 生かす | 通常の保存の SSOT。5c9f712f9 の `getInputValues()` の上書きを消す変更と組（M3） |
| 148eae072 | 下書きの画面にアクセス権のタブを出さない（`mutate_draft.dynamic.php`） | 生かす | 決定済み。M5 で「設定」のタブと一緒に外す |
| 148eae072 | 予約の採用（`updateDraft()`）に権限ありと下書きの `editedby` を渡す。採用できないときは予約を残してログ | 戻す（作り直す） | 権限と利用者を渡す先が無くなる。予約を残す扱いは、失敗の状態に作り直す（M6） |
| 148eae072 | `deprecations.md` の「DocAPI の update() の publishedon」の項、`method-index.md` の行 | 戻す（書き直す） | 中身が新しい仕様と違う（M7 で書く） |
| 5c9f712f9 | `getInputValues()` のウェブリンクの本文の整形を消して `referenceContentForSave()` だけにする。新規の `publishedon` の上書きを消す。Data URI をファイルにする条件を `DocAPI::shouldConvertDataUri()` にする | 生かす | 通常の保存の重なりを消す整理で、下書きの仕様に依らない（M3。下書きの保存からの呼び出しは M4 で入れ直す） |
| 1c197a52e | 採用の前に、古い下書きの整数の列（空文字など）を `initValue()` で整える | 戻す | 採用が整数の列を書かない（古い下書きからも中身の項目だけを取り出す）。1.3.x では要る（#2085） |
| 2de73fe75 | 下書きの保存の予約（`after_save=save_standby`）に `publish_document` を求める | 生かす | 下書きの仕様に依らない権限の抜け（M3） |
| 2de73fe75 | 型の整形の列を `DocAPI::INTEGER_KEYS`・`FLAG_KEYS`・`FLAG_ON_KEYS` の定数にし、`initValue()` と採用が同じ一覧を使う | 戻す | 使い手が `initValue()` だけになり、定数に出す理由が無い（main の `switch` のまま） |
| 2de73fe75 | `updateFromDraft()` の最後に `clearCache()` を 1 回呼ぶ | 戻す | 親の `isfolder` を書いたあとに消すための変更。main の形（`update()` の中と、TV を保存したあと）で足りる |
| 2de73fe75 | 効いていなかった予約の採用の `editedon` の代入を消す | 生かす | `correctResourceFields()` がいつも採用の時刻で上書きしている（M4 で `updateDraft()` を書き直すときに入れない） |
| 2de73fe75 | `draftForAdoption()` の docblock | 戻す（書き直す） | メソッドを作り直す |
| 3b2c77992 | `datauri-conversion.md`（下書きの保存でも変換する）・`permissions.md`（`hasDocumentGroupCollision()` の使い手から下書きの画面を外す） | 生かす | どちらも新しい仕様でも正しい（`datauri-conversion.md` は M4、`permissions.md` は M5 のコミットに入れる） |

予約の採用で、中身だけになっても残りうる失敗の原因と扱い:

| 原因 | 扱い |
| --- | --- |
| 題名・長い題名・説明・メニューの名前・リンク属性が 255 文字を超える（古い下書き、または保存のあとに列の定義より長い値が入っていた場合） | 下書きの保存の時点で差し戻す。採用の時点で見つかったら、文書を変えずに失敗の状態にする（理由 `too_long` と項目名） |
| SQL のエラー（要約が 64KB を超える・本文や TV が大きすぎる・DB の一時的な障害・ロック待ちの時間切れ）や、PHP の致命的なエラー・時間切れ | その要求は 500 で終わる（`messageQuit()`。システムログに SQL のエラーが残る）。先に失敗の状態（理由 `interrupted`）にしてあるので、次の要求からは試さない。文書の一部だけ（文書の列は済み、TV は途中 など）が更新されていることがある。トランザクションは使っていない |
| 文書の行が無い（外から消された） | 予約の行を消して、システムログに残す |
| 文書がごみ箱にある | 文書を変えずに失敗の状態にする（理由 `deleted`）。復元してから予約し直す。今すぐ採用は、今までどおりごみ箱の文書でも通る |
| 下書きのあとにテンプレートが変わった | 失敗でない。今のテンプレートにある TV だけ書き、無い TV の値は捨てる |
| 下書きのあとに種類が変わった（文書 ↔ ウェブリンク） | 失敗でない。今の種類で整える（ウェブリンクなら `referenceContentForSave()`） |
| 設定で使っているページ（トップページなど）の公開の状態 | 当たらない（採用が公開の状態を変えない。`protectedPubError()` は採用から呼ばない） |
| 予約のあとに、予約した利用者が権限を失った | 確かめない（今と同じ。権限は予約を受け付けるときに確かめる） |
| 同時に来た 2 つの要求 | 先に行を切り替えた 1 つだけが採用する |
| 予約のあとに、ほかの人が文書を保存した | 失敗でない。中身の項目は下書きの値で上書きする（本人の決定） |

## Plan of Work

下書きが持つ項目の一覧を `REVISION::DRAFT_FIELDS` に置き、保存・読み込み・画面・採用が、すべてこの一覧を通る形にする。`REVISION::convertData()`（保存にも読み込みにも使っている、22 項目を既定値で埋める関数）は、フォームの値から下書きを作る関数（`ta` を `content` にする・URL 型の TV の接頭辞をつなぐ・一覧と `tv<数字>` だけを残す）と、保存済みの下書きを絞る関数（一覧と `tv<数字>` だけを残す。変換はしない）に分ける。`getDraft()` が絞った値を返すので、古い下書き（22 項目）は、画面・プレビュー・採用のどこから読んでも中身の項目だけになる。

採用する値は `DocAPI::draftFieldsForSave($doc, $fields)` で決める。入力は今の文書の行（種類とテンプレートを読む）と下書きの値で、DB のほかの行は、ウェブリンクの本文の URL から文書の ID を引くとき（`referenceContentForSave()`）だけ読む。下書きの保存の処理も同じメソッドを呼ぶので、保存で通った下書きは採用でも通る（保存のあとに文書の種類が変わった場合を除く）。`draftForAdoption($docid, $draft)` は文書の行を読んでこのメソッドを呼ぶだけにし、`updateFromDraft()` は 7 つの列と TV を書くだけにする。`DocAPI::update()` には手を入れない。

予約の採用（`updateDraft()`）は、行ごとに「失敗の状態に切り替える（同時の要求のうち 1 つだけが通る）→ 値を決める → 書く → 行を消す」の順にする。値を決める段で理由が返れば、理由を書き直して次の行へ進む。書く段で要求が終わっても、行は失敗の状態で残る。行の状態の切り替え（予約する・採用のために取る・失敗にする・失敗の理由を読む）は `REVISION` のメソッドにまとめ、処理のファイルや一覧・リソースツリーに SQL の条件を書き写さない。

画面は、`collect_tab_general_ph()` の中で外す欄を空文字にし、`mutate_draft.dynamic.php` は `tab_settings.tpl` を出さない。「設定」のタブにあるリンク属性の欄だけは、`tab_general.tpl` に足す `[+fieldLink_attributes+]` で「一般」のタブに出す（通常の編集画面では空文字）。tpl は通常の編集画面と共用のままで、`fields.php` は変えない。保存の処理は、送られてきた値のうち中身の項目だけを読むので、古いブックマークや手で組んだ POST でエイリアスなどが送られても無視される。

最初の M3 のうち、下書きの仕様に依らない部分（通常の保存で重なっていた整形の整理、予約に公開の権限）は、先に M3 として積み直す。そのあと M4（中身）→ M5（画面）→ M6（失敗の状態）の順に進める。M4 を先にするのは、画面から欄を先に外すと、`convertData()` が送られなかった親・テンプレートを 0 で埋めた下書きを作ってしまうため。

DocumentParser への影響: `executeParser()` の始めの `updatePublishStatus()` → `updateDraft()` の中身が変わる（`updatePublishStatus()` 自体は変えない）。`prepareResponse()` では、プレビュー（`getDocumentObject()` が `?revision=` で `REVISION::getDraft()` を読む所と、`getPreviewObject()`）の値が、中身の項目だけになる。`parseDocumentSource()`・`postProcess()` には触れない。

キャッシュへの影響: 今すぐ採用は今と同じく `DocAPI::update()` の `clearCache()` で全体を消す。予約の採用は、行ごとには消さず（`updateFromDraft(…, $clearCache = false)`）、`updatePublishStatus()` の最後に 1 回だけ消す（並行の要求でキャッシュのファイルを消す処理どうしがぶつかり、採用の途中で 500 になって行が `interrupted` のまま残ったため。消そうとしたファイルが既に無いのは失敗にしない `Filesystem::unlinkIfExists()`）。失敗の状態への切り替えは `site_revision` の行だけを変え、キャッシュは消さない。失敗の行は予約の対象から外れるので、`cache_sync.class.php` の次に反映する時刻（`getCacheRefreshTime()`）に数えられず、失敗した予約のために反映を繰り返すことは無い。

## Concrete Steps

コマンドは作業ディレクトリ（このリポジトリのワークツリー）で実行する。ワークツリーの中の git は、`git -C <作業ディレクトリ> …` の形で 1 コマンドずつ実行する。コンテナの中の PHP は `docker compose exec app php …`（サービス名は `compose.yml` の `app`）。画面を含む確認は `adaptive-validation-runner` スキルの手順に従う。

### M3: 生かす部分だけを積み直す

- 準備（実行）: 最初の M3 を退避してから、ブランチを main に戻して積み直す。

      git -C <作業ディレクトリ> branch backup/1844-m3-first-attempt 3b2c77992
      git -C <作業ディレクトリ> reset --soft 750453613
      git -C <作業ディレクトリ> restore --staged .

  `reset --soft` のあとも作業ツリーは元のままなので、このファイル（ExecPlan）を最初にコミットし直す。そのあと、下の 2 つのコミットに入れるファイルだけを残し、ほかは `git -C <作業ディレクトリ> restore --source=750453613 -- <ファイル>` で main に戻す。あとの段で生かすファイル（`assets/docs/datauri-conversion.md`・`assets/docs/permissions.md`）は、その段で `git -C <作業ディレクトリ> restore --source=backup/1844-m3-first-attempt -- <ファイル>` で取り出す
- 編集対象（コミット 1）: `manager/processors/document/save_resource.processor.php`（最初の M3 の最後の状態のまま。`shouldConvertDataUri()` の関数を消して `evo()->doc->shouldConvertDataUri()` を呼ぶ、`getInputValues()` のウェブリンクの本文の整形と新規の `publishedon` の上書きを消す）、`manager/includes/extenders/ex_docapi.php`（main に、`shouldConvertDataUri()`・`referenceContentForSave()` の 2 つのメソッド、`normalizeForSave()` のウェブリンクの本文を `referenceContentForSave()` に通す 1 行、`new` モードの `publishedon` を `publishedonForSave($form_v, 0, $canPublish)` で決める 1 行だけを足す。`INTEGER_KEYS` などの定数・`draft` モード・`$checkDuplicate`・`draftForAdoption()`・`updateFromDraft()`・`correctResourceFields()`・`fieldsForUpdate()` の変更は入れない）
- 編集対象（コミット 2）: `manager/processors/document/save_draft_content.processor.php`（main に、`$afterSave === 'save_standby' && !hasPermission('publish_document')` ならエラー 3 で止める 6 行だけを足す）
- 編集対象（コミット 3、自己レビューの低 1 と #2082）: `manager/processors/document/save_resource.processor.php`（`getInputValues()` の新規の `createdby`・`createdon` の 2 行を消す。`$db_v_names` にあるので `validated()` から同じ値が入る。更新のときの `unset` は残す）、`manager/includes/extenders/ex_docapi.php`（`aliasForSave()` で、重複を確かめる前に保存する形にそろえる。末尾の `/` を外した値、更新では `friendly_url_suffix` を外した値で `findDuplicateAlias()` を呼ぶ。そろえた値が空なら確かめない。返すエイリアスと `/` 付きでフォルダーにする動きは変えない）
- 実行: 通常の保存を M2 と同じやり方（PR #2081 の 12 ケース・188 手順の記録）で main と比べる。違うのは #2082 の 3 手順（04/new-slash-dup・04/upd-slash-dup・05/upd-strip-creates-duplicate）が重複の警告で差し戻しになることだけ。新規の公開（`publishedon`）・過去の公開日つきの新規・ウェブリンクの保存（URL を入れると文書の ID になる、タグは除かれる、改行や `<` を含むと空になる）・Data URI の画像つきの本文を含める
- 観測: 保存された `site_content` の値と警告・戻り先が main と同じ。公開の権限の無い利用者が a=128 に `after_save=save_standby` を直接送ると、権限のエラーになり、下書きの行の `status` が変わらない
- コミット案: `refactor(docapi): 通常の保存で重なっていた整形を DocAPI の 1 か所にする`、`fix(draft): 下書きの予約に公開の権限を求める`

### M4: 下書きの中身を中身の項目だけにする

- 編集対象 `manager/includes/extenders/ex_revision.php`: 定数 `DRAFT_FIELDS = ['pagetitle', 'longtitle', 'description', 'introtext', 'content', 'menutitle', 'link_attributes']` を足す。`convertData()` を、保存用（フォームの値 → 下書き。`ta` を `content` にする、`tv<数字>` は配列なら `||` でつなぎ、`tv<数字>_prefix` があれば `normalize_url_tv_value()` でつなぐ、`DRAFT_FIELDS` と `tv<数字>` だけを残す。`_prefix` のキーは残さない。送られなかった項目を既定値で埋めない）と、読み込み用（`DRAFT_FIELDS` と `/^tv[0-9]+$/` のキーだけを残す。値は変えない）に分ける。`save()` は保存用、`getDraft()` は読み込み用を通す
- 編集対象 `manager/includes/extenders/ex_docapi.php`:
  - 長さの上限の表（`pagetitle`・`longtitle`・`description`・`menutitle`・`link_attributes` は 255、`alias` は 245。`install/sql/create_tables.sql` の列の定義と同じ）と、渡された値のうち上限を超えた最初の項目名を返すメソッド（`mb_strlen($value, 'UTF-8')` で数える。無ければ空文字）を足す
  - `draftFieldsForSave($doc, $fields)` を足す。`$doc` は今の文書の行、`$fields` は下書きの値。`REVISION::DRAFT_FIELDS` と `tv<数字>` のキーだけを残し、`DRAFT_FIELDS` の値は前後の空白を除く。題名が空なら、`$doc['type']` が `reference` のとき `lang('untitled_weblink')`、ほかは `lang('untitled_resource')`。`$doc['type']` が `reference` なら `content` を `referenceContentForSave()` に通す。長さの上限を超えた項目があれば、理由 `['code' => 'too_long', 'field' => 項目名, 'message' => 警告の文]` を返す。返り値は `[値, 理由]`（理由が無ければ `[]`）。DB は書かない（読むのはウェブリンクの本文の URL から ID を引くときだけ。docblock にも書く）。管理画面だけの関数は呼ばない
  - `draftForAdoption($docid, $draft)` を作り直す。文書の行（`SELECT *`）を読み、無ければ理由 `['code' => 'doc_missing', …]` を返す。あれば `draftFieldsForSave()` の結果を返す。`$canPublish` の引数、`setPubStatus()`・`protectedPubError()` の呼び出しは消す
  - `updateFromDraft($values, $docid, $evaluateEvalDefault = true)` を作り直す。`$values` のうち `DRAFT_FIELDS` と、呼び出し側が足した `editedby` だけを `update()` に渡す。TV は、文書の今の `template`（`site_content` から読む）の `templateTmplvars($template, false)` にあるものだけを、今と同じ `tmplvarValueForSave()`・`saveTmplvars()` で保存する
  - `normalizeForSave()` に、長さの確かめを足す（理由 `too_long`）。`limitDraftTmplvars()` は変えない
- 編集対象 `manager/processors/document/save_draft_content.processor.php`: 権限の確かめ（M3 の 6 行を含む）のあと、今の文書の行を読む。`DRAFT_FIELDS` の値は `post_textvar()` で読み（本文は、文書なら `ta`、ウェブリンクなら `content`）、TV は `postv()` の `tv<数字>`・`tv<数字>_prefix` のキーを取り、`evo()->doc->fixTvNest()` に通す。`draftFieldsForSave($doc, $fields)` の理由があれば、今と同じ `manager()->saveFormValues(131)` と `evo()->webAlertAndQuit(理由の文, manager()->formReturnUrl(131, $id, $doc['template']))` で差し戻す。`limitDraftTmplvars()` には `template` に今の文書のテンプレートを入れた配列を渡す（POST の `template` は使わない）。`evo()->doc->shouldConvertDataUri(['type' => $doc['type'], 'content' => …])` が真なら、`mutate_content/functions.php` を読み込んで `convertDataUriToFiles()`・`finishDataUriFiles()` を呼ぶ（最初の M3 と同じ形）。日付の確かめ・`setPubStatus()`・公開の権限が無いときの値の保持・親の確かめ（`parentChangeDeniedMessage()`）のブロックは消す
- 編集対象 `manager/processors/document/publish_draft_content.processor.php`: 下書きの親を確かめるブロック（`$draftParent`）を消す。`adoptableDraft()` は `draftForAdoption($docid, $draft)` の理由が空でなければ、理由の文で `webAlertAndQuit()` して下書きの画面（a=131）へ戻す。下書きが無いときは、文書を更新せず、イベントも出さずに文書の画面（a=3）へ戻す。`publishDraft()` の DELETE・`clearCache()`・`OnDocPublished`（`draftManual`）は今のまま
- 編集対象 `manager/includes/traits/document.parser.subparser.trait.php` の `updateDraft()`: `draftForAdoption($row['elmid'], getDraft(…))` の理由が空でなければ、main と同じくログを残して飛ばす（M6 で失敗の状態に置き換える）。`$draft['editedby'] = (int)$row['editedby']` を足して `updateFromDraft($draft, $row['elmid'], false)` を呼ぶ。`editedon` の代入は書かない
- 編集対象 `manager/includes/extenders/ex_documentapi.php`（419 行付近）: `status='draft'` の行があるかを確かめたうえで、中身は `REVISION::getDraft($id)` で読む（`evo()->loadExtension('REVISION')`）。TV は `tv<数字>` のキーだけを拾う
- 編集対象 `manager/actions/document/mutate_content/functions.php` の `mergeDraft()`: 公開の権限が無いときに `published` を 0 にする行を消す（下書きが `published` を持たない）
- 編集対象 `assets/docs/datauri-conversion.md`: 最初の M3 の記述（下書きの保存でも変換する）を入れる
- 実行: 古い形の下書きを作る検証用のスクリプトを `temp/` に置き（コミットしない）、`docker compose exec app php temp/<スクリプト> <文書の ID>` で、main の `convertData()` の 22 項目に `alias`＝今と違う値・`parent`＝別の文書・`template`＝別のテンプレート・`menuindex`＝空文字・`content_dispo`＝空文字・`published`＝0 を入れた配列を `serialize()` して `site_revision` に入れる（`checksum` は `hash('crc32b', $content)`、`status` は `draft`）。その文書の下書きを今すぐ採用する。別の文書で、下書きの画面から題名・本文・TV を変えて保存し、今すぐ採用する
- 観測: 古い形の下書きの採用が SQL のエラーにならず、`site_content` の `pagetitle`・`longtitle`・`description`・`introtext`・`content`・`menutitle`・`link_attributes`・`editedon`・`editedby` と TV の行だけが変わり、`alias`・`parent`・`template`・`menuindex`・`published`・`pub_date`・`unpub_date`・`publishedon`・`publishedby`・`isfolder` は変わらない。新しく保存した下書きの `site_revision.content` を `unserialize()` すると、キーが `DRAFT_FIELDS` の 7 つと `tv<数字>` だけ。題名を 256 文字にした下書きの保存は、警告が出て下書きの画面へ戻り、入力が残る。通常の保存で題名を 256 文字にすると、500 でなく警告が出て編集画面へ戻る
- コミット案: `fix(docapi): 題名などが列の長さを超える保存を、エラーでなく警告で差し戻す`、`fix(draft): 下書きが持つ項目を中身だけにし、採用で中身だけを書く`、`fix(documentapi): 下書きを REVISION::getDraft() で読む`

### M5: 下書きの画面から、中身でない欄を外す

- 編集対象 `manager/actions/document/mutate_content/functions.php` の `collect_tab_general_ph()`: `fieldAlias`・`fieldTemplate`・`fieldMenuindex`・`fieldParent` を、`evo()->doc->mode === 'draft'` のとき空文字にする（852 行付近の `fieldPublished` と同じ書き方）。`fieldLink_attributes` のキーを足し、`evo()->doc->mode === 'draft'` のときだけ `fieldLink_attributes()`、ほかは空文字にする。`collect_tab_settings_ph()` の `fieldLink_attributes` は今のまま（通常の編集画面の「設定」のタブに出す）。`collect_tab_settings_ph()` の `fieldPublished` の出し分けは、下書きの画面がこの関数を呼ばなくなるので外す
- 編集対象 `manager/actions/document/mutate_content/tab_general.tpl`: 「メニュー」のまとまり（`data-field-group="menu"`）の `[+fieldMenutitle+]` の下に `[+fieldLink_attributes+]` を足す（通常の編集画面では空文字になり、何も出ない）。`tab_settings.tpl` は変えない
- 編集対象 `manager/actions/document/mutate_draft.dynamic.php`: `tab_settings.tpl` を出す行を消す。アクセス権のタブを出すブロックを消す（最初の M3 と同じ）。下書きの `template` で `$docObject['template']` を上書きする行（38〜40 行付近）と、`newtemplate` で上書きする行（46〜48 行付近）を消し、`getRevisionObject()` の 3 つ目の引数 `'template'` を外す
- 編集対象 `assets/plugins/managermanager/widgets/mm_requirefields/mm_requirefields.js`: `submit` の処理で、`MM.all(selector)` が空（欄が画面に無い）なら、その欄を確かめから飛ばす
- 編集対象 `manager/includes/traits/document.parser.subparser.trait.php` の `getPreviewObject()`: `pub_date`・`unpub_date`・`publishedon` は、入力にキーがあるときだけ `toTimeStamp()` に通す（無いキーを足さない）
- 編集対象 `assets/docs/permissions.md`: 最初の M3 の記述（`hasDocumentGroupCollision()` の使い手は文書の編集画面）を入れる
- 実行: 文書とウェブリンクのそれぞれで下書きの画面（a=131）を開く。エディターの切り替え（`which_editor`）で画面が開き直ることを確かめる。プレビューを開く。`mm_rules` に、外した欄へ当たる規則を入れたサイトで下書きの画面を開いて保存する。規則の例:

      mm_hideFields('alias,menuindex,pub_date');
      mm_requireFields('alias,pagetitle');
      mm_default('template', 2);
      mm_inherit('template');
      mm_synch_fields('pagetitle,longtitle,alias');
      mm_moveFieldsToTab('alias,parent', 'settings');
      mm_moveFieldsToTab('longtitle', 'settings');
      mm_renameField('alias', 'URL');
      mm_renameTab('settings', '公開');
      mm_hideTabs('settings');
      mm_renameSection('content', '本文');

- 観測: 下書きの画面に「一般」のタブ（と、設定によって TV のタブ）だけが出て、エイリアス・テンプレート・メニューの並び順・親・「設定」のタブ・アクセス権のタブが無い。リンク属性の欄が「一般」のタブの「メニュー」のまとまりに 1 つだけ出て、値を変えて保存・採用すると `site_content.link_attributes` に入る。通常の編集画面では、リンク属性の欄は「設定」のタブに 1 つだけ出る（「一般」のタブには出ない）。`mm_hideFields('link_attributes')` は、どちらの画面でも欄を隠す。ブラウザーのコンソールに JS のエラーが出ない。`mm_requireFields('alias,pagetitle')` のサイトで、題名を入れれば下書きを保存でき、題名を空にすると今までどおり保存が止まる。`mm_moveFieldsToTab('longtitle', 'settings')` のサイトでは、長い題名は「一般」のタブの元の位置に残り、保存できる。下書きの画面からのプレビューで、`[*pub_date*]`・`[*alias*]`・テンプレートが文書の今の値のまま、題名・本文・TV が編集中の値になる。通常の編集画面（a=27・4・72）の欄とタブは変わらない
- コミット案: `fix(draft): 下書きの画面から中身でない欄を外す`、`fix(managermanager): 画面に無い欄を必須の確かめから外す`

### M6: 予約の採用の失敗の状態

- 編集対象 `manager/includes/extenders/ex_revision.php`: 行の状態の切り替えと読み方をメソッドにする。
  - 予約する（文書の ID と日時を受け、`status='standby'`・`pub_date`＝日時・`description=''` にする。`publish_draft_content.processor.php` の関数 `setStandBy()` を置き換える）
  - 採用のために取る（`internalKey` を受け、`status='standby'` の行だけを `status='draft'`・`description='adopt_failed:interrupted'` にする 1 文の UPDATE。`db()->getAffectedRows()` が 1 なら真）
  - 失敗の理由を書く（`internalKey`・コード・詳細を受け、`description` を `adopt_failed:<コード>` か `adopt_failed:<コード>:<詳細>` にする。値は `db()->escape()` を通す）
  - 失敗の行の条件（`status='draft' AND element='resource' AND LEFT(description, 13) = 'adopt_failed:'`。LIKE の `_` を避ける。表の別名を受ける）
  - 行から失敗の理由を読む（`description` を分けて `['code' => …, 'detail' => …]` を返す。失敗でなければ `[]`）と、理由を出す文にする（言語ファイルのキーで作る。知らないコードは `interrupted` と同じ文）
  - 理由のコードは `too_long`（詳細は項目名）・`deleted`（文書がごみ箱にある）・`interrupted`（途中で止まった）・`unreadable`（下書きの行を読めない。シリアライズが壊れている）の 4 つ。`REVISION::getDraft()` の `unserialize()` は `['allowed_classes' => false]` を付け、失敗（`false`）を例外や通知にせず呼ぶ側へ返せる形にする。予約の採用は `unreadable` で失敗の印を付け、行は消さない
- 編集対象 `manager/includes/traits/document.parser.subparser.trait.php` の `updateDraft()`: 行ごとに、(1) 採用のために取る。偽なら飛ばす (2) 文書の `deleted` を読む（`db()->getValue(db()->select('deleted', '[+prefix+]site_content', where('id', '=', (int)$row['elmid'])))`）。1 なら失敗の理由 `deleted` を書いて `logEvent()`（レベル 2）して次の行へ。行が無いときは次の `doc_missing` に任せる (3) `draftForAdoption()`。理由が `doc_missing` なら行を消して `logEvent()`（レベル 2。文書の ID と行の `internalKey`）、ほかの理由なら失敗の理由を書いて `logEvent()`（レベル 3）して次の行へ (4) `updateFromDraft()`。偽が返ったら、失敗のまま（`interrupted`）にして `logEvent()`（レベル 3） (5) 成功したら行を `internalKey` で消し、文書の ID を返り値に足す。ログは `evo()->logEvent()` のコンテキスト配列の形にする
- 編集対象 `manager/processors/document/publish_draft_content.processor.php`: `setStandBy()` の関数を消し、`REVISION` の予約するメソッドを呼ぶ
- 編集対象 `manager/actions/report/site_schedule.static.php`: 予約の一覧の下に、失敗の行の一覧を足す（行があるときだけ見出しごと出す）。既存の 3 つの一覧と同じ `DataTable` で、列は ID・リソース（下書きの画面 a=131 へのリンク）・予約していた日時（`rv.pub_date`）・理由。絞り込みは既存の `$accessAnd` と、`REVISION` の失敗の行の条件
- 編集対象 `manager/frames/nodes.php`: `evo()->loadExtension('REVISION')` で読み込み、110 行付近の `rev.status AS status` を、`REVISION` の失敗の行の条件（別名 `rev`）を使った別の列 `REVISION::failedSelectExpr('sc')`（`adopt_failed`）を `status` の直後に足し、受ける配列にも足す（`status` は素の列のまま、`GROUP BY` は main のまま。Decision Log を参照）。200 行付近のアイコンの出し分けに `$hasDraft === 'failed'` の枝を足し、`style('tree_draft_failed')` の画像に `title`（言語ファイルの文。`hsc()` で出す）を付けて出す。`$ph['hasdraft']` は `!empty($hasDraft)` のままで、下書きありになる
- 編集対象 `manager/media/style/common/style.defaults.php`: `$_style['tree_draft_failed'] = $icon_path . 'error.png';` を足す（`icons_date` などと同じ並び。画像は既にある）
- 編集対象 `manager/actions/document/mutate_draft.dynamic.php`: 開いた下書きの行が失敗の状態なら、タブの上に理由を出す（予約していた日時・理由の文・「直してから、採用の日時を指定し直してください」）。行の値は、既に読んでいる `evo()->revisionObject`（`getRevisionObject()` が `description`・`pub_date` を含む行の列を返す）から取る。見た目は `manager/media/style/common/theme-base.css` の既存のクラス（`.warning` など）を使い、新しい部品は作らない（`assets/docs/manager-components.md`）。あとで `parseText()` を通るので、値は `hsc_for_tpl()` で出す
- 編集対象 言語ファイル（`manager/includes/lang/english.inc.php`・`japanese-utf8.inc.php`。ほかの言語ファイルの扱いと表記は `assets/docs/ui-wording.md` に従う）: 失敗の一覧の見出し、列の見出し（予約していた日時・理由）、下書きの画面の文、理由の文（`too_long`: 「%s」が長すぎます（%d 文字まで）／`deleted`: 文書がごみ箱にあるため、採用しませんでした。復元してから、採用の日時を指定し直してください／`interrupted`: 採用の処理が途中で止まりました。システムログを確かめてください。文書の一部だけが更新されていることがあります）、リソースツリーのアイコンの `title`（予約の採用に失敗した下書き）、長さの警告の文（M4 で足したものがあれば共用）
- 実行: 予約の失敗を 3 通り起こす。(a) M4 の検証用のスクリプトで、題名が 256 文字の古い形の下書きを `status='standby'`・`pub_date`＝1 分前で入れる (b) 同じく、要約（`introtext`）が 70,000 バイトの下書きを入れる（厳格な SQL モードで UPDATE がエラーになる） (c) 下書きの画面から題名を変えて 2 分後に予約し、文書をごみ箱へ移してから時刻を迎える。それぞれ、ログインしていないブラウザー（または `curl`）で公開側のページを 2 回開く。そのあと管理画面で予定の一覧（a=70）と下書きの画面（a=131）を開き、下書きを直して保存し、採用の画面（a=133）で日時を指定し直す。成功する予約（題名と本文だけを変えた下書き）も 1 件入れて、同じ要求で採用されることを確かめる
- 観測: (a) では、1 回目も 2 回目も公開側のページが 200 で出る。文書は変わらない。行は `status='draft'`・`description='adopt_failed:too_long:pagetitle'`。システムログに 1 件だけ残る（2 回目の要求では増えない）。(b) では、1 回目の要求は 500（システムログに SQL のエラー）、2 回目は 200。行は `status='draft'`・`description='adopt_failed:interrupted'`。(c) では、公開側のページは 200、文書の題名は変わらず、行は `status='draft'`・`description='adopt_failed:deleted'`。文書を復元して日時を指定し直すと、時刻が来て採用される。ごみ箱の文書の下書きを今すぐ採用すると、今までどおり採用される。3 通りとも、予定の一覧に「採用できなかった予約」として理由つきで出て、下書きの画面のタブの上に理由が出て、リソースツリーのその文書に失敗のアイコン（`error.png`）が出る（予約中は時計、ふつうの下書きは鉛筆のまま。ツリーの行の数と並び、右クリックのメニューの下書きの項目は main と同じ）。日時を指定し直すと `description` が空・`status='standby'` になり、一覧と画面から理由が消え、ツリーのアイコンが時計に戻る。直した下書きは、時刻が来ると採用される。成功する予約は、失敗の行と同じ要求で採用され、`OnDocPublished`（`draftScheduled`）が 1 回出る。採用のために取るメソッドを同じ `internalKey` で 2 回呼ぶと、2 回目は偽を返す
- コミット案: `fix(draft): 予約の採用が失敗したら試すのをやめ、理由を予定の一覧と下書きの画面に出す`、`feat(tree): 予約の採用に失敗した下書きをリソースツリーのアイコンで知らせる`

### M7: アップグレードの知らせと資料

- 編集対象: `manager/includes/migrations/` に、時刻つきの名前（`assets/docs/migrations.md` の決まり）のマイグレーションを足す。`site_revision` の `element='resource'`・`version=0` の行の `content` を `unserialize()` し、`alias`・`parent`・`template`・`menuindex`・`pub_date`・`unpub_date`・`type`・`contentType`・`content_dispo`・`isfolder`・`richtext`・`searchable`・`cacheable`・`hidemenu` のうち、キーがあって今の文書の値と違うもの（整数の列は整数にして比べる）を集め、1 件でもあれば `$m->log()` で文書の ID と項目名の一覧を残す。行も文書も書き換えない。表が無ければ何もしない。書き方は `20261201_180000_remove_orphan_resource_drafts.php` にそろえる
- 編集対象 `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」: 項「下書きで変えられる項目」を足す。書くこと: 下書きで変えられるのは題名・長い題名・説明・要約・本文・メニューの名前・リンク属性・TV だけになったこと。下書きの画面では、リンク属性の欄が「一般」のタブに出ること。エイリアス・親・テンプレート・メニューの並び順・公開日などは通常の保存で変えること。1.3 以前に保存した下書きを採用すると、中身の項目だけが反映されること（予約の下書きも同じ）。採用しても `publishedon` が変わらなくなったこと（新着の一覧で先頭に来ない）。下書きの画面に「設定」と「アクセス権」のタブが無くなったこと（`OnDocFormRender` でこれらのタブに欄を足すプラグインは、下書きの画面では足す先が無い）。`custom_tpl_dir` に前の版の `tab_general.tpl` を置いたサイトでは、下書きの画面にリンク属性の欄が出ない（`[+fieldLink_attributes+]` を足す。値は消えない）。下書きの画面で、ManagerManager の規則が外した欄に当たっても何も起きないこと（`mm_requireFields` は画面に無い欄を確かめない。これは通常の編集画面でも同じで、公開の権限の無い利用者に出ない `unpub_date` や今のテンプレートに無い TV を必須にした規則で、名前の空のダイアログで保存が止まっていたのが止まらなくなる、`mm_moveFieldsToTab` で「設定」のタブへ移す規則は下書きの画面では元の位置のまま）。予約の採用が失敗したときの扱い（ごみ箱の文書の予約は採用されず、失敗になること、リソースツリーにアイコンが出ることを含む）。`REVISION::getDraft()` が中身の項目だけを返すこと。`DocAPI::update()`・`updateFromDraft()` の末尾の `$clearCache`。`custom_tpl_dir` に前の版の `_template.tpl` を置いたサイトでは、下書きの画面に採用の失敗の知らせが出ない（`[+draftAdoptFailedNotice+]` を足す）。既知の制限: 予約の採用で、先に採用した行のあとで SQL のエラーで止まる行があると、先の分の `OnDocPublished` が出ず、並行の要求が重なると先に採用した文書のページのキャッシュが次の消去まで古いことがある。`DocAPI::draftForAdoption()` の引数と理由の形が変わったこと
- 編集対象 `assets/docs/method-index.md`: 「保存する値を整える」に、`draftFieldsForSave()`・`draftForAdoption()`・`updateFromDraft()`・長さの確かめのメソッドと、`REVISION` の状態のメソッドを載せる。M3 で足した `referenceContentForSave()`（ウェブリンクの本文を保存の形にする）・`shouldConvertDataUri()`（本文の Data URI をファイルにするか）も 1 行で載せる（同じ判定をもう一度書かせないため）
- 編集対象 `assets/docs/drafts.md`（新規）と `AGENTS.md` のドキュメントマップ: 下書きが持つ項目（`REVISION::DRAFT_FIELDS`）、行の状態（`draft`・`standby`・失敗）と切り替えるメソッド、採用の流れ（今すぐ・予約）、失敗の理由のコード、古い形の下書きの読み方を書く
- 実行: `/doc-audit` で変えた資料を確かめる。マイグレーションのひな形は `docker compose exec app php evo.php make:migration <名前>` で作る。古い形の下書き（M4 の検証用のスクリプト）がある DB で `docker compose exec app php evo.php migrate` を 2 回行う
- 観測: 1 回目に、中身以外の違いのある下書きの文書の ID と項目名がシステムログに 1 件残り、`site_revision`・`site_content` は変わらない。2 回目は、記録済みなので流れない（`php evo.php migrate:status`）
- コミット案: `feat(migration): 中身以外の変更を持つ下書きをアップグレードのログに残す`、`docs: 下書きが持つ項目と予約の失敗の扱いを書く`

### M8: 検証と PR

- 実行: PHP 8.4（標準の Docker の環境）と PHP 7.4（`php:7.4` の公式イメージ。`adaptive-validation-runner` の手順）で、下の Validation の表と smoke を通す。`.github/codex-pr-rules.md` に従って PR を作る（`Closes #1844`）。配布 zip の大きさを `build-release-zip.sh` で測り、main との差を PR に書く
- 観測: Validation の表のとおり
- 完了の扱い: 実装と検証が済んだら、まず「ExecPlan の実装と検証が完了した」と告げ、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」（アーカイブなど）に進む

## Validation and Acceptance

| 見るもの | 操作 | 期待する結果 |
| --- | --- | --- |
| 下書きの画面の欄 | 文書・ウェブリンクの下書きの画面（a=131）を開く | 題名・長い題名・説明・要約・メニューの名前・リンク属性・本文（ウェブリンクはリンク先）・TV だけが出る。エイリアス・テンプレート・メニューの並び順・親・「設定」のタブ・アクセス権のタブが無い |
| 今すぐ採用 | 下書きで題名・本文・リンク属性・TV を変えて保存し、今すぐ採用する | 文書の題名・本文・リンク属性・TV が下書きの値になる。`alias`・`parent`・`template`・`menuindex`・`published`・`pub_date`・`unpub_date`・`publishedon`・`publishedby`・`isfolder` は採用の前と同じ。`editedon` は採用の時刻、`editedby` は採用した利用者 |
| 下書きのあとの文書の変更 | 下書きを保存したあと、通常の保存で文書を別の親へ移し、エイリアスとテンプレートを変えてから、下書きを採用する | 親・エイリアス・テンプレートは変えたあとの値のまま。中身の項目は下書きの値。新しいテンプレートに無い TV の行はできない |
| 古い形の下書き | 22 項目の下書き（エイリアス・親が今と違い、`menuindex` が空文字）を今すぐ採用する／予約で採用する | SQL のエラーにならず、中身の項目だけが反映される |
| 予約の採用（成功） | 下書きを予約し、時刻のあとに、ログインしていない閲覧者の要求と、管理画面にログイン中の別の利用者の要求のそれぞれで迎える | どちらも中身の項目が反映され、`editedby` は下書きを最後に保存した利用者、`publishedby`・`publishedon` は変わらない。`OnDocPublished`（`draftScheduled`）が 1 回出る。予約の行が消える |
| 予約の採用（長さの失敗） | M6 の (a) | 公開側のページは 200。文書は変わらない。予定の一覧（a=70）と下書きの画面に理由が出る。次の要求で試さない（システムログが増えない） |
| 予約の採用（SQL のエラー） | M6 の (b) | 1 回目の要求だけ 500。2 回目からは 200。理由「途中で止まった」が一覧と下書きの画面に出る |
| 予約し直し | 失敗した下書きを直して保存し、採用の画面（a=133）で日時を指定する | 理由が一覧と画面から消え、時刻が来ると採用される |
| ごみ箱の文書の予約 | 予約のあと文書をごみ箱へ移し、時刻を迎える（M6 の (c)） | 採用されず、文書は変わらない。予定の一覧・下書きの画面に理由「ごみ箱にある」が出る。復元して予約し直すと採用される。ごみ箱の文書の今すぐ採用は、今までどおり通る |
| リソースツリー | 失敗した予約のある文書・予約中の文書・ふつうの下書きのある文書・下書きの無い文書を、同じ親の下に置いてツリーを開く。フォルダーだけを出す設定（`container_only`）でも開く | 失敗の文書だけに失敗のアイコンが出る。予約中は時計、下書きは鉛筆、下書き無しは何も出ない（main と同じ）。行の数・並び・右クリックのメニューは main と同じ。予約し直すと時計に戻る |
| ウェブリンクの下書き | リンク先に URL を入れて保存し、採用する | 通常の保存と同じ値（サイト内の URL は文書の ID、タグは除く）が `content` に入る |
| Data URI の画像 | 本文に貼り付けた画像つきの下書きを保存する | 画像がファイルになり、下書きの本文がそのパスになる（通常の保存と同じ） |
| 長さの差し戻し | 下書き・通常の保存で、題名を 256 文字にして保存する | どちらも警告が出て画面へ戻り、入力が残る（500 にならない） |
| 予約の権限 | 公開の権限の無い利用者が、a=128 に `after_save=save_standby` を送る | 権限のエラー。下書きの行の `status` は変わらない |
| 通常の保存（main と同じこと） | M2 の 12 ケース・188 手順の記録を、main と作業ブランチで比べる | 題名が 255 文字を超えるケース（500 → 警告）以外は一致 |
| 通常の編集画面（main と同じこと） | a=27・4・72 を開く。`mm_requireFields` の規則のあるサイトで保存する | 欄とタブは main と同じ（リンク属性は「設定」のタブに 1 つだけ）。必須の欄が空なら今までどおり保存が止まる |
| ManagerManager の規則 | M5 の規則を入れたサイトで、下書きの画面を開いて保存する | JS のエラーが出ず、保存できる。外した欄への規則は何もしない |
| プレビュー | 下書きの画面と通常の編集画面からプレビューする | 編集中の中身（題名・本文・TV）が出る。公開日・テンプレート・エイリアスは文書の今の値 |
| `DocumentAPI` | URL 型の TV（接頭辞つき）を持つ古い形の下書きを、`DocumentAPI` で下書きとして読む | TV の値が下書きの値（接頭辞だけにならない）。エイリアスなどは文書の値 |
| アップグレード | 古い形の下書きのある DB でマイグレーションを実行する | 中身以外の違いのある下書きがシステムログに 1 回残る。行は変わらない |
| smoke | `adaptive-validation-runner` の smoke を PHP 8.4・7.4 で実行する | 全 PASS |

## Idempotence and Recovery

- M3 の積み直しは、`backup/1844-m3-first-attempt` のブランチに元の 5 コミットが残るので、やり直せる（`git -C <作業ディレクトリ> reset --soft` の前に、ブランチができていることを `git -C <作業ディレクトリ> branch --list 'backup/*'` で確かめる）。退避のブランチは push しない。#2085 が済んだら消す
- M4 以降は、下書きの行の形を書き換えない。途中の版で保存した下書きも、古い形の下書きも、読むときに項目で絞るので採用できる。M4 だけが入った状態（画面に外す前の欄が残っている）では、それらの欄を変えて保存しても下書きに入らない（ブランチの中だけの途中の状態）
- 採用は上書きなので、途中で止まった採用（理由 `interrupted`）は、下書きを開いて予約し直すか今すぐ採用すれば、同じ値がもう一度書かれて揃う。失敗の行は消えないので、下書きの中身は失われない
- 検証用のスクリプト（`temp/`）と、検証で入れた `mm_rules`・下書きの行は、検証のあとに消す。コミットしない
- マイグレーション（M7）は読むだけで、流し直されても（アップデーターが途中で失敗したときなど）ログが増えるだけで、DB は変わらない

## Artifacts and Notes

- Issue: #1844（4。1・2・3・5 は #2003・#2004・#2008・#2010 で扱った）、#2082（M3。エイリアスの重複の確かめの順）、#2084（M4。長さの確かめ。通常の保存も同じメソッドで確かめる）。どれも `ex_docapi.php` の同じ整形を触るので、別の PR にせずこの PR で閉じる（1.3.x 向けは #2096・#2095）
- ブランチ: 差分が計画を除いて約 1,170 行になったので（Decision Log の 800 行の目安）、PR を 2 本に分けた。M3〜M5 は `fix/1844-draft-content-only`（Issue に紐づけない。main 宛て。544fcdea4 に 1f4d49eec を cherry-pick）、M6・M7 は `fix/1844-draft-save-normalization`（Issue に紐づけたもの。1 本目のブランチ宛て。PR は #2099（1 本目）と #2100（2 本目。#2099 のマージ後に base を main に切り替える）。紐づいたブランチはマージで Issue を閉じるので、最後の PR に使う）。M2 は `refactor/1844-m2-docapi-normalize`（PR #2081。マージ済み）。最初の M3 の退避は `backup/1844-m3-first-attempt`（ローカルだけ）
- 想定のコミット: Concrete Steps の各段の「コミット案」。順は、計画（このファイル）→ M3 の 2 つ → M4 の 3 つ → M5 の 2 つ → M6 の 2 つ → M7 の 2 つ
- 1.3.x への持ち込み（#2085）: 1.3.x は保守ブランチで、仕様の変更は持っていかない（`assets/docs/release-process.md` の「1.3 系へ持っていく範囲」）。下書きを中身だけにすること・画面から欄を外すこと・失敗の状態は、1.3.x へ持っていかない。1.3.x の下書きは全項目のままなので、#2085 の 4 点（採用でのエイリアスの重複、親のフォルダーの状態、整数の列、予約の権限）は、1.3.x だけの修正として要る。main はこの 4 点のうち前の 3 つを、直すのでなく、下書きが項目を持たないことで無くすので、main の PR を cherry-pick する形にはならない（予約の権限の 6 行だけが main と同じ）。元にするのは、退避した最初の M3 の実装（`draftForAdoption()` のエイリアスの重複と整数の列の整形、`updateFromDraft()` の親の `isfolder`）。#2085 の本文の「main では #1844 で、下書きの保存と採用を DocAPI の整形に通して直した」「決まりは main と同じにする」は、新しい仕様と合わなくなったので、Issue に経緯をコメントで残す（メインのセッションが行う）。直し方が main と大きく違う持ち込みは本人に返す決まりで、本人の決定（2026-12-06）は「1.3 だけの直しで進める」。1.3 の作り（全項目の下書き）のまま 4 点を直し、main と直し方が違うこと（main は下書きを中身だけにして、4 点のうち 3 点を無くした）を #2085 に書く。この計画の作り直しを待たずに進められる（1.3.1J は 2026-12-07）。#2085 はこの計画の `Issue:` に入れない（1.3.x 宛ての別の PR で閉じる）
- 別の Issue にする候補（設計の見直しで見つかり、この計画では扱わないもの）:
  - 予約中の下書きを、ふつうの保存の選択肢（「下書採用日時を再指定」以外）で保存し直すと、`status` が `draft` に戻り、予約が何も知らせずに消える（`save_draft_content.processor.php` が `REVISION::save($id, $fields, 'draft')` を呼ぶため）。予約を保つか、消えたことを知らせるかを決める必要がある
  - 予約を取り消しても（`chStandbytoDraft()`）、行の `pub_date` が残る。害は、採用の画面の日時の欄に古い日時が入ることだけ
  - `REVISION` の絞り込み（`getDraft()`・`save()`・`delete()`・`getRevisionStatus()`）に `element='resource'` が無い。今は文書の下書きしか無いので実害は無い
  - 通常の編集画面の `donthit` の hidden の値（`fieldDonthit()` の `!doc('donthit') ? 1 : 0`）が、保存のたびに反転する
  - 通常の保存の癖（Surprises の M2 の項。末尾 `/` のエイリアスの重複、`bar.html` の suffix を外す順、URL 型の TV の接頭辞だけの値）
  - `site_schedule.static.php`・`publish_draft.dynamic.php`・`action_buttons.php`・`unpublish_draft_content.processor.php` の、言語ファイルを通していない日本語の文
  - 失敗した予約を、ダッシュボードでも知らせるか（リソースツリーと子リソースの一覧は、この計画の M6 で出す）
  - 予定の一覧の「プレビュー」のリンク（`?revision=0`）は、`getDocumentObject()` が `get_strvar('revision')` を真偽で見ているので、値が `0` だと下書きのプレビューにならない見込み（コードを読んだだけで、動かして確かめていない）
- この計画に取り込んだもの（別の Issue の候補だったが、一緒に直すほうが筋がよいもの）: 予約の採用にロックが無い（失敗の状態への切り替えがそのままロックになる。M6）、`DocumentAPI` の下書きの読み込みが TV を接頭辞で上書きする（下書きを読む所を `getDraft()` の 1 つにする直しで消える。M4）
- リリースの告知に書くこと（1.4 のリリースノート。`deprecations.md` の項と同じ内容）: 下書きで変えられる項目が中身だけになったこと、予約の採用が失敗したときに理由が出るようになったこと

## Interfaces and Dependencies

- `REVISION`（`evo()->revision`）: `DRAFT_FIELDS` を足す。`getDraft($elmid)` は、中身の項目と `tv<数字>` だけを返す（前は 22 項目。`getDraft()` の `alias`・`template` などを読む外部のコードは、値を得られなくなる）。状態のメソッド（予約する・採用のために取る・失敗の理由を書く・失敗の行の条件・理由を読む）を足す。`save()`・`delete()`・`chStandbytoDraft()`・`getRevisionStatus()`・`getRevisionObject()` の引数は変えない
- `DocAPI`（`evo()->doc`）: `draftFieldsForSave($doc, $fields)` と長さの確かめのメソッドを足す。`draftForAdoption($docid, $draft)` は、3 つ目の引数 `$canPublish` を消し、理由を文字列から配列（`[]` か `['code' => …, 'message' => …]`）に変える（#2003 で足した public のメソッド。`deprecations.md` に書く）。`updateFromDraft()` は書くのが中身の項目と TV だけになり、末尾に `$clearCache = true` が増える。`normalizeForSave()` は理由に `too_long` が増える。`update()` は末尾に `$clearCache = true` が増える（既定は今までどおり）。`initValue()` は main のまま。`aliasForSave()` は引数と返り値を変えず、重複を確かめる前に保存する形にそろえる（M3、#2082）
- リソースツリー: `style.defaults.php` に `tree_draft_failed` のキーが増える。`nodes.php` と子リソースの一覧の問い合わせに、失敗の行かどうかの列 `adopt_failed` が増える（`site_revision.status` の値そのものは `draft` のまま）。`Filesystem::unlinkIfExists()` が増える
- `site_revision` の表は変えない。`description` の列に `adopt_failed:` で始まる値を入れる（この接頭辞で始まらない値は、失敗として扱わない）。`status` の値は増やさない
- イベント: 下書きの保存・採用で `OnBeforeDocFormSave`・`OnDocFormSave` は出さない（今と同じ）。採用の `OnDocPublished`（`type` は `draftManual`・`draftScheduled`）は今と同じ。失敗した予約では出ない。下書きの画面の `OnDocFormPrerender`・`OnDocFormRender`・`OnRichTextEditorInit` は今と同じ（画面に無い欄を JS で探すプラグインは、欄が無い場合を扱う必要がある）
- ManagerManager: `mm_requirefields.js` だけを直す。ほかの部品は変えない
- 予約の採用は公開側で動くので、`draftFieldsForSave()`・`draftForAdoption()`・`updateFromDraft()`・`REVISION` の状態のメソッドは、管理画面だけの関数（`webAlertAndQuit()`・`saveFormValues()`・`convertDataUriToFiles()`・`manager()`）を呼ばない。`updateFromDraft()` の `templateTmplvars($template, false)` は、`$checkAccess` が偽なら `manager()` を呼ばない
- DB の値は、既存の DBAPI の決まりどおり、渡す直前に `db()->escape()` か `(int)` で安全にする。新しく書く SQL の条件（`internalKey`・`elmid`）は整数にして渡す
- 動作要件: PHP 7.4 以上で動く書き方にする（main も 1.4 のリリースまでは 7.4 で確かめる）
