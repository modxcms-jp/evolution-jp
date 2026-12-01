# ExecPlan: 下書きの保存も通常の保存と同じ整形を通す

## Purpose / Big Picture

文書の下書き（今すぐ採用・予約の採用で文書へ反映する、保存前の版）を保存するとき、通常の保存がかける整形（エイリアスの自動の付与と重複の確かめ、表示順、URL 型の TV、親の `isfolder`、`publishedon`）を通らないため、下書きを採用すると、通常の保存では起きない値（重複したエイリアス、空のエイリアスのまま、親がフォルダにならない など）が文書に入る。通常の保存の整形を DocAPI の共通のメソッドに寄せ、下書きの保存も同じメソッドを通すことで、どちらから保存しても同じ値になるようにする（#1844 の 4。1.4 で進め、1.3.1J には入れない）。

## Progress

- [ ] (2026-12-01) ExecPlan を作る（このファイル）
- [ ] M1: 通常の保存の整形の棚卸しと、下書きの保存との差の表を作る
- [ ] M2: 整形を DocAPI の共通のメソッドへ寄せる（通常の保存の動きは変えない）
- [ ] M3: 下書きの保存と採用が共通のメソッドを通るようにする
- [ ] M4: Docker（PHP 8.4・7.4）で通常の保存・下書きの保存・今すぐ採用・予約の採用を比べる

## Surprises & Discoveries

## Decision Log

- 2026-12-01（Claude）: #1844 の 2・3・1・5 は先に別の PR で直した（#2003・#2004・告知・`@@EVAL` を公開側で評価しない）。4 は整形の場所が保存の処理のファイルの関数・`DocAPI::initValue()`・`setValue()` に分かれていて、下書きの保存（`save_draft_content.processor.php`）からは使えない形のため、寄せる作業が大きく、ExecPlan にした。ユーザーの決定（Issue #1844 のコメント）で 1.4 で進める

## Outcomes & Retrospective

## Context and Orientation

用語:
- 通常の保存: 文書の編集画面（a=27・a=4）の保存。処理は `manager/processors/document/save_resource.processor.php`（a=5）
- 下書きの保存: 下書きの画面（a=131）の保存。処理は `manager/processors/document/save_draft_content.processor.php`（a=128）。値は `site_revision` の `content` にシリアライズして入る（`manager/includes/extenders/ex_revision.php` の `REVISION::save()`・`convertData()`）
- 採用: 下書きを文書へ反映すること。今すぐ採用は `manager/processors/document/publish_draft_content.processor.php`、予約の採用は `DocumentParser::updateDraft()`（`manager/includes/traits/document.parser.subparser.trait.php`）。どちらも `DocAPI::draftForAdoption()` で公開の状態を決め、`DocAPI::updateFromDraft()` で `update()` と TV の保存をする

通常の保存の整形の今の置き場所（main の 2026-12-01 時点）:
- `DocAPI::initValue()`（`manager/includes/extenders/ex_docapi.php`）: 項目ごとの型と既定値（整数・真偽・日付・文字）
- `DocAPI::setValue()`: エイリアス（`get_alias()` を呼ぶ）、拡張子から contentType、weblink の本文、空の題名、末尾が `/` のエイリアスでフォルダにする、日付の解釈、`setPubStatus()`、公開の権限、`publishedon`・`publishedby`、`createdby`・`createdon`
- `save_resource.processor.php` の関数: `get_alias()`・`_check_duplicate_alias()`（エイリアスの自動の付与と重複）、`checkFolderStatus()`（子があればフォルダ）、`checkPublished()`・`checkPub_date()`・`checkUnpub_date()`・`checkPublishedon()`・`checkPublishedby()`（公開の権限と既存の値）、`updateParentStatus()`（親を `isfolder=1` にする）、`get_tmplvars()`（URL 型の TV の `normalize_url_tv_value()`）、親が変わったときのエイリアスの振り直し（`renumberAliasAfterParentChange()`・`recheckAliasAfterParentChange()`）
- 下書きの保存が今かけているもの: 日付の解釈、`setPubStatus()`、公開の権限が無いときの値の保持、`limitDraftTmplvars()`（TV の範囲と既定値と同じ値を空にする）、親の整数化と `parentChangeDeniedMessage()`、URL 型の TV（`REVISION::convertData()` の `normalize_url_tv_value()`）

## Plan of Work

整形の規則を「入力（フォームの値）と既存の文書の値から、保存する値を決める」純粋に近い DocAPI のメソッド（例: `DocAPI::normalizeForSave($form_v, $existing, $mode)`）にまとめ、通常の保存の処理と下書きの保存の処理の両方がそれを呼ぶ。DB を書く副作用（親の `isfolder` の更新、文書グループ、キャッシュ）は、採用と通常の保存の「書くとき」の側に置き、整形のメソッドには入れない。

下書きでは、保存の時点で整形を通した値を下書きに入れ、採用のとき（`updateFromDraft()`）に、書く側の副作用（親の `isfolder` の更新など）を通常の保存と同じメソッドで行う。エイリアスの重複は、採用のときの状態で確かめ直す（下書きの保存のあとにほかの文書が同じエイリアスを使った場合に備える）。

`save_resource.processor.php` の関数は、整形の部分をメソッドへ移したあと、メソッドを呼ぶだけにするか消す。処理のファイルには、権限の確かめ・リクエストの受け取り・戻り先・イベントだけを残す（#1914 の作りと同じ考え方）。共通化で複雑な分岐を書かない（新規・更新・下書きの違いは引数の `$mode` と小さな表で表す）。

## Concrete Steps

M1（棚卸し）:
- 編集対象: このファイルの Context に、整形の 1 項目ごとに「通常の保存」「下書きの保存」「採用」でかかるかの表を足す
- 実行: `grep -n "^function \|validated('\*" manager/processors/document/save_resource.processor.php`、`grep -n "public function initValue\|public function setValue" -A120 manager/includes/extenders/ex_docapi.php`
- 観測: 表の差がこの ExecPlan の対象になる

M2（DocAPI へ寄せる）:
- 編集対象: `manager/includes/extenders/ex_docapi.php`（新しいメソッド）、`manager/processors/document/save_resource.processor.php`（呼ぶ側）
- 実行: Docker（`adaptive-validation-runner`）で、通常の保存の新規・更新・エイリアスの自動の付与・重複・フォルダ化・公開の権限の無い利用者を、修正前後で比べる
- 観測: 保存された `site_content` の値が修正前後で同じ

M3（下書きの保存と採用）:
- 編集対象: `manager/processors/document/save_draft_content.processor.php`、`DocAPI::updateFromDraft()`
- 実行: 下書きの保存（エイリアス空・重複・末尾 `/`・URL 型の TV・親の変更）→ 今すぐ採用・予約の採用
- 観測: 採用後の `site_content` が、同じ入力を通常の保存でしたときと同じ。親の `isfolder` が 1 になる

M4（検証）:
- 実行: PHP 8.4・7.4 の Docker で M2・M3 の比較と smoke
- 観測: 下の Validation の表のとおり

## Validation and Acceptance

- 同じ入力（エイリアス空、重複するエイリアス、末尾 `/`、URL 型の TV、親の変更、公開の権限の無い利用者）を、通常の保存と「下書きの保存 → 今すぐ採用」「下書きの保存 → 予約の採用」で入れ、`site_content`（`alias`・`menuindex`・`isfolder`・`published`・`publishedon`・`contentType`）と親の `isfolder`、TV の行が同じになる
- 通常の保存の結果は、修正前後で変わらない
- smoke が PHP 8.4・7.4 とも全 PASS

## Idempotence and Recovery

M2 は通常の保存の動きを変えない置き換えなので、途中で止めても main と同じ動きのまま戻せる（メソッドを足して呼ぶ側を 1 か所ずつ移す）。M3 は下書きの中身の形を変えないので、途中の版で保存した下書きも採用できる。

## Artifacts and Notes

- Issue: #1844（4。1・2・3・5 は #2003・#2004・#2008・#2010 で扱った）
- ブランチ: `plan/1844-draft-save-normalization`（この ExecPlan だけ。実装は着手の指示のあとで切る）
- 想定のコミット: M2（`refactor(docapi): 通常の保存の整形を DocAPI に寄せる`）、M3（`fix(draft): 下書きの保存と採用も通常の保存と同じ整形を通す`）

## Interfaces and Dependencies

- `get_alias()` などを直接呼ぶ外部のコードがあれば影響する（処理のファイルの中の関数なので、外から読み込む作りはまれ。消す前に `grep` で確かめ、`assets/docs/deprecations.md` の決まりで扱う）
- `OnBeforeDocFormSave`・`OnDocFormSave` のイベントの引数（`doc_vars` など）の中身が変わらないこと
- 下書きの中身の形（`site_revision.content`）は変えない
