# ExecPlan: 下書きの保存も通常の保存と同じ整形を通す

## Purpose / Big Picture

文書の下書き（今すぐ採用・予約の採用で文書へ反映する、保存前の版）を保存するとき、通常の保存がかける整形（エイリアスの自動の付与と重複の確かめ、表示順、URL 型の TV、親の `isfolder`、`publishedon`）を通らないため、下書きを採用すると、通常の保存では起きない値（重複したエイリアス、空のエイリアスのまま、親がフォルダにならない など）が文書に入る。通常の保存の整形を DocAPI の共通のメソッドに寄せ、下書きの保存も同じメソッドを通すことで、どちらから保存しても同じ値になるようにする（#1844 の 4。1.4 で進め、1.3.1J には入れない）。

## Progress

- [x] (2026-12-01) ExecPlan を作る（このファイル）
- [x] (2026-12-05) M1: 通常の保存・下書きの保存・採用の整形を棚卸しし、Context に差の表を足した。Plan of Work・Concrete Steps を表に合わせて直し、未決の判断を Decision Log に書いた
- [x] (2026-12-05) M2: 整形を DocAPI の共通のメソッド（`normalizeForSave()`・`aliasForSave()`・`findDuplicateAlias()`・`publishFieldsForUpdate()`・`isfolderForSave()`・`markAsFolder()`・`unmarkEmptyFolder()` など。`method-index.md` の「保存する値を整える」）へ寄せ、`save_resource.processor.php` の整形の関数と `DocAPI::setValue()` を消した。通常の保存を 12 ケース・188 手順で記録し、修正前後で一致（差はアドレスと CSS の更新時刻だけ。PHP 8.4・7.4）
- [ ] M3: 下書きの保存と採用が共通のメソッドを通るようにする
- [ ] M4: Docker（PHP 8.4・7.4）で通常の保存・下書きの保存・今すぐ採用・予約の採用を比べる

## Surprises & Discoveries

- 予約の採用（`DocumentParser::updateDraft()`）は、`executeParser()` の始めの `updatePublishStatus()` から公開側で動く（ほかに `manager/session_keepalive.php`・`resources_list.static.php`・`document_data.static.php`）。管理画面の関数（`webAlertAndQuit()`・`saveFormValues()`・`convertDataUriToFiles()`）や ManagerAPI のエイリアスの関数（`get_alias_from_title()`・`get_alias_num_in_folder()`）を前提にした整形は、そのままでは予約の採用から呼べない
- `DocAPI::setValue()` は、処理のファイルの関数 `get_alias()` を呼んでいる（`get_alias()` → `_check_duplicate_alias()` → `formReturnUrl()`・`postedScreen()` も処理のファイルの関数）。`setValue()` が `save_resource.processor.php` の外から使えない根はここ
- 採用の `DocAPI::update()` は、`fieldsForUpdate()` で `published` が 1 なら `publishedon` をいつも今の時刻にし、`publishedby` が空なら `editedby` を入れる。非公開になっても `publishedon` を 0 にしない。通常の保存（`checkPublishedon()`）は公開のままなら今の値を保ち、非公開なら 0 にする
- 「表示順」の差は整数化だけだった。通常の保存も `menuindex` を `initValue()` で整数にするだけで、親が変わっても振り直さない（振り直すのは新規の画面の既定値 `getMenuIndexAtNew()` と移動の処理 `move_document.processor.php`）
- 採用は下書きの `published` を使わない。`draftForAdoption()` が今の文書の `published` を起点に `setPubStatus()` をかけ直す（#2003 で決めた形）
- 下書きの画面（`mutate_draft.dynamic.php`）は、`use_udperms` ならアクセス権のタブを出し、`donthit` の欄も出すが、下書きの保存（`REVISION::convertData()`）はどちらも入れない。画面で変えても採用で反映されない
- ウェブリンクの画面は `content_dispo` を送らないので、下書きには `content_dispo` が空文字で入り（`convertData()` の既定）、採用の UPDATE に `content_dispo=''` が渡る。厳格な SQL モード（MySQL 5.7 以降の既定）では整数の列に空文字を入れられず、採用が失敗するおそれがある（要確認。M3 の Docker で確かめる）
- 通常の保存（更新）は、`friendly_url_suffix` を外す処理が `get_alias()` の重複の確かめのあとにある。`foo.html` と入れると `foo.html` で重複を確かめ、`foo` で保存する。新規では外さない。通常の保存の癖なので M2 では変えない（直すなら別の Issue）
- 範囲の見立て: M2・M3 で 8〜11 ファイル・400〜600 行ほど（`ex_docapi.php`・`save_resource.processor.php`・`save_draft_content.processor.php`・`publish_draft_content.processor.php`・`document.parser.subparser.trait.php`・`ex_revision.php`・`ex_managerapi.php`（エイリアスの関数を公開側で使う形にするなら）・言語ファイル 2 つ・`assets/docs/method-index.md`・`deprecations.md`）。この計画を書いたときの想定（4 ファイル）より明らかに大きい。採用の側の書く処理（親・前の親の `isfolder`、`publishedon`）と、公開側で止めずに理由を返す形が増えた分。M2 と M3 は別の PR に分ける
- M2 の記録で分かった通常の保存の癖（M2 では変えていない。直すなら別の Issue）: 末尾 `/` のエイリアスは `/` を付けたまま重複を確かめるので、既にある `exists` と同じ `exists/` が警告なしで保存される。更新で `bar` がある状態で別の文書を `bar.html` にすると、重複の確かめのあとで suffix を外すので `bar` の重複が生まれる。URL 型の TV は値が空でも接頭辞が `http://` なら `http://` だけが保存される。題名が 255 文字を超えると 500 になる
- 新規の `publishedon` を決める規則が 2 か所にある（`normalizeForSave()` の `published ? 今 : 0` と、そのあと `getInputValues()` が上書きする `publishedonForSave()` の「過去の公開日ならその日」）。保存されるのは後者。M3 で採用の `publishedon` を決めるときに、片方に寄せる
- `DocAPI::correctResourceFields()`・`_fieldsForCreate()` は、`editedby`・`createdby` が空のとき中で `getLoginUserID()` を読む。M3 で予約の採用（公開側）から `update()` を通すなら、下書きの `editedby` を必ず渡すか、引数で受ける形にする（閲覧者のセッションの ID を入れないため）

## Decision Log

- 2026-12-01（Claude）: #1844 の 2・3・1・5 は先に別の PR で直した（#2003・#2004・告知・`@@EVAL` を公開側で評価しない）。4 は整形の場所が保存の処理のファイルの関数・`DocAPI::initValue()`・`setValue()` に分かれていて、下書きの保存（`save_draft_content.processor.php`）からは使えない形のため、寄せる作業が大きく、ExecPlan にした。ユーザーの決定（Issue #1844 のコメント）で 1.4 で進める
- 2026-12-05（Claude）: 共通のメソッドは、エラーで止めず理由を返す（`draftForAdoption()` と同じ `[値, 理由]` の形）。差し戻し（`saveFormValues()`・`webAlertAndQuit()`）は呼ぶ側の処理のファイルで行う。予約の採用が公開側で動くため
- 2026-12-05（Claude）: 下書きの保存の時点で決められる整形（型と既定値、エイリアスの整形と自動の付与、末尾 `/`、拡張子から contentType、`richtext`、ウェブリンクの本文と空の題名）は下書きの保存でかけ、下書きの画面にも整えた値が出るようにする。DB の今の状態で決まるもの（エイリアスの重複、子があれば `isfolder`、親・前の親の `isfolder`）は採用のときに通常の保存と同じメソッドで決める
- 2026-12-05（Claude）: M2 は通常の保存の動きを変えない。`friendly_url_suffix` を外す順（重複の確かめのあと・更新だけ）も今のまま移す
- 2026-12-05（ユーザー決定）: 採用のときにエイリアスの重複が見つかったら。選択肢: (1) 採用しない。今すぐ採用は警告を出して下書きの画面へ戻し、予約は反映せずにログを残して予約を残す（今の、設定で使っているページの `protectedPubError()` と同じ扱い） (2) 連番（`_2` など）を付けて採用する (3) エイリアスだけ今の文書の値のままにして採用する。推奨は (1)（通常の保存も重複なら保存しない） → 決定: (1)
- 2026-12-05（ユーザー決定）: 下書きの保存・採用で `OnBeforeDocFormSave`・`OnDocFormSave` を出すか。選択肢: (1) 今のまま出さない（採用は `OnDocPublished` の `draftManual`・`draftScheduled` だけ） (2) 今すぐ採用だけで出す (3) 予約の採用も含めて出す。推奨は (1)（予約の採用は公開側で動き、管理画面を前提にしたプラグインが壊れうる。イベントの引数を変えない Interfaces の決まりにも合う） → 決定: (1)
- 2026-12-05（ユーザー決定）: 採用のときの `publishedon`・`publishedby`。選択肢: (1) 通常の保存と同じ（公開のままなら今の値を保ち、過去の公開日ならその日、非公開になれば 0） (2) 今のまま（公開なら採用のたびに今の時刻、非公開でも残す）。(1) にすると、`publishedon` の新しい順で並べる一覧（新着など）で、採用した文書が先頭に来なくなる。実装は `updateFromDraft()` で値を決めて渡し、`DocAPI::update()` の `fieldsForUpdate()` は渡された `publishedon` を上書きしない形にする（外部のコードが `update()` に `publishedon` を渡したときの動きも変わる） → 決定: (1)
- 2026-12-05（ユーザー決定）: 下書きの画面の文書グループ。選択肢: (1) 下書きの画面にアクセス権のタブを出さない (2) 下書きに入れて、採用で文書グループに反映する（下書きの形が変わる） (3) この計画では扱わず、別の Issue にする。推奨は (1)（画面で変えたのに消える状態をなくし、下書きの形も変えない） → 決定: (1)
- 2026-12-05（Claude 決定）: `donthit` を下書きに入れるか。選択肢: (1) 入れる（`convertData()` で、項目があるときだけ足す。古い下書きは項目が無いので、採用で変えない） (2) 今のまま。推奨は (1) → 決定: (1)
- 2026-12-05（Claude 決定）: 下書きの本文の Data URI の画像。選択肢: (1) 下書きの保存で通常の保存と同じくファイルにする（下書きを捨ててもファイルは残る） (2) 今すぐ採用のときだけファイルにし、予約の採用は CLI の移行に任せる (3) この計画では扱わない。推奨は (1)（`convertDataUriToFiles()` は管理画面の関数で、下書きの保存は管理画面で動く） → 決定: (1)
- 2026-12-05（Claude）: 整形のメソッドは `normalizeForSave($form_v, $mode, $canPublish = null, $userId = null)` にし、今の文書の値は引数にしない。今の文書の値で公開の項目を決める部分は `publishFieldsForUpdate($f, $existing, $canPublish = null, $userId = null)` に分けた。保護ページの確かめが、公開の権限で上書きする前の値を見る必要があるため。理由は配列（`[]` か `['code' => …, 'message' => …]`）で返す（`draftForAdoption()` の理由は文字列で、型が違う）
- 2026-12-05（Claude）: 公開の権限と利用者 ID は引数で受け、`null` のときだけ `hasPermission('publish_document')`・`getLoginUserID()` で補う。権限を引数で受ける点は `draftForAdoption()` と同じだが、既定は逆（`draftForAdoption()` の既定は権限あり。こちらは通常の保存の動きを変えないため、ログイン中の利用者で補う）。M3 で渡し忘れると閲覧者のセッションで判定するので、採用からは必ず渡す。予約の採用は公開側で動き、閲覧者のセッションで判定させないため。M3 の予約の採用では、権限ありと下書きの `editedby` を渡す
- 2026-12-05（Claude）: `get_alias_from_title()`・`get_alias_num_in_folder()` は ManagerAPI に残し、DocAPI からは `manager()` で呼ぶ（`manager()` が ManagerAPI を読み込む）。新規の画面（`mutate_content/functions.php`）と処理のファイルからも呼ばれているため
- 2026-12-05（ユーザー決定）: `DocAPI::setValue()`（public）は、非推奨の期間を置かずに消す（警告なし）。処理のファイルの関数を呼んでいて保存の画面の外からは動かず、本体にも呼び出しが無かった。`deprecations.md` の「1.4 で消した・変えたもの」に書いた

## Outcomes & Retrospective

## Context and Orientation

用語:
- 通常の保存: 文書の編集画面（a=27・a=4・a=72）の保存。処理は `manager/processors/document/save_resource.processor.php`（a=5）
- 下書きの保存: 下書きの画面（a=131。`manager/actions/document/mutate_draft.dynamic.php`。通常の編集画面と同じ欄を出す）の保存。処理は `manager/processors/document/save_draft_content.processor.php`（a=128）。下書きは既存の文書にだけ作れる（新規の整形は対象外）。値は `site_revision` の `content` にシリアライズして入る（`manager/includes/extenders/ex_revision.php` の `REVISION::save()`・`convertData()`。`getDraft()` も読むときに `convertData()` を通す）
- 採用: 下書きを文書へ反映すること。今すぐ採用は `manager/processors/document/publish_draft_content.processor.php`（a=129。予約の受け付けもここ）、予約の採用は `DocumentParser::updateDraft()`（`manager/includes/traits/document.parser.subparser.trait.php`）。予約の採用は `DocumentParser::updatePublishStatus()` から呼ばれ、公開側では `executeParser()` の始めで動く。どちらも `DocAPI::draftForAdoption()` で公開の状態を決め、`DocAPI::updateFromDraft($draft, $docid, $evaluateEvalDefault)` で `update()` と TV の保存をする（予約の採用は `$evaluateEvalDefault` を偽にし、`@@EVAL` の既定値を評価しない）

通常の保存の整形の今の置き場所（main の 2026-12-05 時点）:
- `DocAPI::initValue()`（`manager/includes/extenders/ex_docapi.php`）: 項目ごとの型と既定値（整数・0/1・日付・文字。`editedon`・`editedby` もここ）
- `DocAPI::setValue()`: エイリアス（処理のファイルの `get_alias()` を呼ぶ）、HTML でなければ `richtext=0`、拡張子から contentType、ウェブリンクの本文、空の題名、末尾が `/` のエイリアスでフォルダにする、日付の解釈と拒否、`setPubStatus()`。新規（a=27 以外）だけ、公開の権限、`publishedon`・`publishedby`、`createdby`・`createdon`
- `save_resource.processor.php` の関数: `get_alias()`・`_check_duplicate_alias()`（エイリアスの自動の付与と重複）、`getInputValues()`（保存する列の一覧、本文の Data URI、ウェブリンクの本文を ID に、`editedby`、新規の `createdon`・`createdby`・`publishedon`）、`checkFolderStatus()`（子があればフォルダ）、`checkPublished()`・`checkPub_date()`・`checkUnpub_date()`・`checkPublishedon()`・`checkPublishedby()`（公開の権限と既存の値）、`checkProtectedPage()`、`updateParentStatus()`（親を `isfolder=1` にする）、`folder2doc()`（前の親の子が無くなれば `isfolder=0`）、`get_tmplvars()`（URL 型の TV の `normalize_url_tv_value()`）、`setDocPermissionsEdit()`（文書グループ）、`syncParentAfterEvent()`・`renumberAliasAfterParentChange()`・`recheckAliasAfterParentChange()`（`OnBeforeDocFormSave` で親が変わったときのエイリアスの振り直しと確かめ直し）。更新では、本体で `friendly_url_suffix` を外す
- 下書きの保存が今かけているもの: `fixTvNest()`、日付の空白の除去と拒否、`setPubStatus()`、公開の権限が無いときの値の保持、`limitDraftTmplvars()`（TV の範囲、変えられない TV の値の引き継ぎ、既定値と同じ値を空にする。URL 型は接頭辞をつないだ値で比べ、`@@EVAL` はここで評価する）、親の整数化と `parentChangeDeniedMessage()`、URL 型の TV（`REVISION::convertData()` の `normalize_url_tv_value()`）
- 採用が今かけているもの: `draftForAdoption()`（今の `published` を起点の `setPubStatus()`、権限が無ければ日付を保つ、`protectedPubError()`）、`update()` の `correctResourceFields()`・`fieldsForUpdate()`（列でないキーを落とす、`editedon`・`editedby`、空の題名、`publishedon`・`publishedby`）、`updateFromDraft()` の TV の保存（`tmplvarValueForSave()`）

整形の項目ごとの表（更新の保存と比べる。「—」はかからない。関数名だけのものは `save_resource.processor.php` の関数）:

| 項目 | 通常の保存（更新） | 下書きの保存 | 採用（今すぐ・予約） |
| --- | --- | --- | --- |
| 型と既定値（整数・0/1・`type`・`contentType` の既定） | `DocAPI::initValue()` | `parent` だけ整数にする。ほかは `convertData()` が項目の無いときに既定値を入れるだけ（不正な値・空文字はそのまま。`content_dispo`・`hidemenu` の既定は空文字） | — |
| 保存する項目の範囲 | `getInputValues()` の一覧 | `convertData()` の一覧（`donthit` が無い） | 下書きにある項目だけ（`update()`） |
| エイリアスの整形（`stripAlias()`・`OnStripAlias`） | `get_alias()`（`setValue()` から） | — | — |
| エイリアスの自動の付与（`automatic_alias`。ManagerAPI の `get_alias_from_title()`・`get_alias_num_in_folder()`） | `get_alias()` | — | — |
| エイリアスの重複（`allow_duplicate_alias`・`use_alias_path`） | `_check_duplicate_alias()`（見つかれば編集画面へ戻す） | — | — |
| 末尾 `/` のエイリアスでフォルダにする | `setValue()` | — | — |
| `friendly_url_suffix` を外す | 処理のファイルの本体（重複の確かめのあと） | — | — |
| 親が変わったときのエイリアスの振り直し・確かめ直し | `syncParentAfterEvent()`（`OnBeforeDocFormSave` で親が変わったときだけ） | — | — |
| URL と実在のファイルの衝突の警告 | `noticeUrlPathConflict()` | — | — |
| 拡張子から contentType | `setValue()` | — | — |
| HTML でなければ `richtext=0` | `setValue()` | — | — |
| ウェブリンクの本文（改行・`<` で空、URL を ID に、`strip_tags`） | `setValue()`・`getInputValues()` | — | — |
| 空の題名 | `setValue()`（ウェブリンクは `untitled_weblink`） | — | `fieldsForUpdate()`（いつも `untitled_resource`） |
| 本文の Data URI をファイルにする | `getInputValues()`・`finishDataUriFiles()` | — | —（CLI の移行だけが下書きも対象） |
| 日付の解釈と拒否 | `initValue()`・`setValue()` | 処理のファイル（同じ規則） | — |
| `published` と日付（`setPubStatus()`） | `setValue()` | 処理のファイル | `draftForAdoption()`（今の文書の `published` を起点にかけ直す。下書きの `published` は使わない） |
| 公開の権限が無い利用者 | `checkPublished()`・`checkPub_date()`・`checkUnpub_date()`（今の値を保つ） | 処理のファイル（今の値で上書き） | `draftForAdoption($canPublish)`（今すぐは権限で、予約はいつも真） |
| `auto_pub_date` | `checkPub_date()` | — | — |
| 設定で使っているページ | `checkProtectedPage()` | — | `draftForAdoption()` の `protectedPubError()`（同じ規則） |
| `publishedon` | `checkPublishedon()`（公開のままなら保つ、過去の公開日ならその日、非公開なら 0） | — | `fieldsForUpdate()`（公開ならいつも今の時刻、非公開でも残す） |
| `publishedby` | `checkPublishedby()` | — | `fieldsForUpdate()`（公開なら `editedby`） |
| `editedon`・`editedby` | `initValue()`（今・ログイン中の利用者） | `site_revision` の行に入る | 今すぐは `correctResourceFields()`（今・ログイン中の利用者）、予約は `updateDraft()` が下書きの行の値 |
| `createdon`・`createdby` | 更新では書かない（`getInputValues()`） | 入れない | 書かない（同じ） |
| `menuindex`（表示順） | `initValue()` の整数化だけ（親が変わっても振り直さない） | 整数にしない | — |
| `isfolder`（子があれば 1） | `checkFolderStatus()` | — | —（下書きの値をそのまま書く） |
| 親の `isfolder=1` | `updateParentStatus()` | — | — |
| 前の親の `isfolder=0`（子が無くなったら） | `folder2doc()` | — | — |
| TV の範囲（変えられる TV、送られない複数選択は空） | `get_tmplvars()` | `limitDraftTmplvars()` | `updateFromDraft()`（下書きにある TV だけ）。そろっている |
| URL 型の TV | `get_tmplvars()` の `normalize_url_tv_value()` | `convertData()`・`limitDraftTmplvars()` | —（整えた値が入っている）。そろっている |
| 既定値と同じ TV の値 | `tmplvarValueForSave()` | `limitDraftTmplvars()` が空にする | `tmplvarValueForSave()`（予約は `@@EVAL` を評価しない）。そろっている |
| 文書グループ | `setDocPermissionsEdit()`・`setWebDocsAsPrivate()`・`setMgrDocsAsPrivate()`・`checkDocumentGroupsOpenable()` | —（画面にタブを出すが、送られた `document_groups` は捨てる） | — |
| イベント | `OnBeforeDocFormSave`（`doc_vars`・`tv_vars` を変えられる）・`OnDocFormSave` | —（画面を開くときの `OnDocFormPrerender`・`OnDocFormRender` だけ） | `OnDocPublished`（`type` は `draftManual`・`draftScheduled`） |
| キャッシュ | `syncsite` なら `clearCache()`（`sitecache` か `pagecache`）、無ければ `registerSchedule()` | — | 今すぐは `update()`・`updateFromDraft()`・`publishDraft()`・処理の最後で `clearCache()` を重ねて呼ぶ。予約の受け付けは `setCacheRefreshTime()`。予約の採用は `update()` と `updatePublishStatus()` の `clearCache()` |

整形ではないが、保存を止める確かめ（参考）: 通常の保存は `checkDocPermission()`・`checkParent()`・`checkAllowedParents()`・`checkDocumentGroupsOpenable()`。下書きの保存は `checkPermissions()`・`isInAllowedParents()`・親が変わるときの `parentChangeDeniedMessage()`。今すぐ採用も同じ確かめをし、予約の採用は確かめない。この計画では変えない。

## Plan of Work

整形の規則を「入力（フォームの値）と既存の文書の値から、保存する値を決める」純粋に近い DocAPI のメソッド（`DocAPI::normalizeForSave($form_v, $mode, $canPublish, $userId)` と、今の文書の値で公開の項目を決める `publishFieldsForUpdate()`）にまとめ、通常の保存の処理と下書きの保存の処理の両方がそれを呼ぶ。メソッドは止めずに `[値, 理由]` を返し、差し戻しは呼ぶ側で行う。DB を書く副作用（親・前の親の `isfolder` の更新、文書グループ、キャッシュ）は、採用と通常の保存の「書くとき」の側に置き、整形のメソッドには入れない。

`DocAPI::setValue()` が処理のファイルの `get_alias()` に頼っている形をやめ、エイリアスの整形・自動の付与・重複の確かめを DocAPI のメソッドにする。重複は、見つかった文書の ID を返すだけにする。自動の付与に使う `get_alias_from_title()`・`get_alias_num_in_folder()` は ManagerAPI にあり、予約の採用（公開側）では読み込まれていないことがあるので、DocAPI から呼ぶときは ManagerAPI を読み込むか、DocAPI へ移して ManagerAPI は委ねるだけにする。M2 で ManagerAPI に残し、DocAPI から `manager()` で呼ぶ形に決めた（Decision Log）。

下書きでは、保存の時点で整形を通した値を下書きに入れる（型と既定値、エイリアスの整形と自動の付与、末尾 `/`、拡張子から contentType、`richtext`、ウェブリンクの本文と空の題名、`menuindex` などの整数化）。採用のとき（`updateFromDraft()`）に、DB の今の状態で決まるもの（エイリアスの重複、子があれば `isfolder`、親の `isfolder=1`、前の親の `isfolder=0`）を通常の保存と同じメソッドで決めて書く。エイリアスの重複は、採用のときの状態で確かめ直す（下書きの保存のあとにほかの文書が同じエイリアスを使った場合に備える）。見つかったときの扱い、`publishedon`、イベント、文書グループ、`donthit`、Data URI は Decision Log の決定に従う。

`save_resource.processor.php` の関数は、整形の部分をメソッドへ移したあと、メソッドを呼ぶだけにするか消す。処理のファイルには、権限の確かめ・リクエストの受け取り・戻り先・イベントだけを残す（#1914 の作りと同じ考え方）。共通化で複雑な分岐を書かない（新規・更新・下書きの違いは引数の `$mode` と小さな表で表す）。

DocumentParser への影響: `updatePublishStatus()` → `updateDraft()`（`executeParser()` の始め）が `updateFromDraft()` を通して新しいメソッドを呼ぶ。`prepareResponse()`・`parseDocumentSource()`・`postProcess()` には触れない。

## Concrete Steps

M1（棚卸し）: 済み。表は Context にある。

M2（DocAPI へ寄せる）:
- 編集対象: `manager/includes/extenders/ex_docapi.php`（新しいメソッド。`setValue()` が `get_alias()` に頼らない形にする）、`manager/processors/document/save_resource.processor.php`（呼ぶ側）、エイリアスの関数を移すなら `manager/includes/extenders/ex_managerapi.php`、`assets/docs/method-index.md`（新しいメソッドを載せる）、処理のファイルのグローバルの関数を消すなら `assets/docs/deprecations.md`
- 実行: 消す前に `grep -rn "get_alias(\|_check_duplicate_alias(\|checkFolderStatus(\|updateParentStatus(\|checkPublishedon(" --include=*.php .` で外部の呼び出しを確かめる（2026-12-05 時点では `DocAPI::setValue()` の `get_alias()` だけ）。Docker（`adaptive-validation-runner`）で、通常の保存の新規・更新・エイリアスの自動の付与（`automatic_alias` 1・2）・重複・末尾 `/`・`foo.html` と入れたとき・ウェブリンク・公開の権限の無い利用者・`OnBeforeDocFormSave` で親を変えるプラグインを、修正前後で比べる
- 観測: 保存された `site_content` の値と、重複のときの警告と戻り先が修正前後で同じ

M3（下書きの保存と採用）:
- 編集対象: `manager/processors/document/save_draft_content.processor.php`、`manager/processors/document/publish_draft_content.processor.php`（採用で理由が返ったときの警告と戻り先）、`DocAPI::updateFromDraft()`・`update()`（`publishedon` を通常の保存と同じにする）、`manager/includes/traits/document.parser.subparser.trait.php` の `updateDraft()`（理由が返ったときはログを残して予約を残す）、`manager/includes/extenders/ex_revision.php`（`donthit`）・`manager/actions/document/mutate_draft.dynamic.php`（アクセス権のタブ）・言語ファイル（`manager/includes/lang/english.inc.php`・`japanese-utf8.inc.php`。採用での重複の文が `duplicate_alias_found` で足りないとき）
- 実行: 下書きの保存（エイリアス空・重複・末尾 `/`・`foo.xml`・URL 型の TV・親の変更・子のある文書の `isfolder` を外す・ウェブリンク・`menuindex` に文字）→ 今すぐ採用・予約の採用。予約は、下書きの保存のあとにほかの文書へ同じエイリアスを付けてから時刻を迎える場合も試す。予約の採用は、ログインしていない閲覧者の要求と、管理画面にログイン中の別の利用者の要求の両方で時刻を迎えさせ、`published`・`publishedon`・`publishedby`・`editedby` が閲覧者によらず同じ（下書きの `editedby` に基づく）になることを確かめる。`automatic_alias` 1・2 でエイリアス空の下書きを予約で採用し、公開側から `aliasForSave()` が `manager()` を読み込んで動くことも確かめる
- 観測: 採用後の `site_content` が、同じ入力を通常の保存でしたときと同じ。親の `isfolder` が 1、前の親は子が無ければ 0。ウェブリンクの下書きの採用が失敗しない（`content_dispo` が 0 で入る）。予約の採用で重複が見つかったら、決定どおり（(1) なら、文書は変わらず予約が残り、システムログに残る）

M4（検証）:
- 実行: PHP 8.4・7.4 の Docker で M2・M3 の比較と smoke
- 観測: 下の Validation の表のとおり

## Validation and Acceptance

- 同じ入力（エイリアス空、重複するエイリアス、末尾 `/`、拡張子つきのエイリアス、URL 型の TV、親の変更、子のある文書、ウェブリンク、公開の権限の無い利用者）を、通常の保存と「下書きの保存 → 今すぐ採用」「下書きの保存 → 予約の採用」で入れ、`site_content`（`alias`・`menuindex`・`isfolder`・`published`・`publishedon`・`contentType`・`richtext`・`pagetitle`・`content_dispo`）と親・前の親の `isfolder`、TV の行が同じになる（`publishedon` も、通常の保存と同じ値になる）
- 通常の保存の結果は、修正前後で変わらない（重複の警告と戻り先を含む）
- 予約の採用は公開側のリクエストで動き、エラーの画面を出さない（理由はシステムログへ）
- smoke が PHP 8.4・7.4 とも全 PASS

## Idempotence and Recovery

M2 は通常の保存の動きを変えない置き換えなので、途中で止めても main と同じ動きのまま戻せる（メソッドを足して呼ぶ側を 1 か所ずつ移す）。M3 は下書きの中身の形を変えないので、途中の版で保存した下書きも採用できる（`donthit` を足すときも、項目の無い古い下書きは採用で変えない）。

## Artifacts and Notes

- Issue: #1844（4。1・2・3・5 は #2003・#2004・#2008・#2010 で扱った）
- ブランチ: `fix/1844-draft-save-normalization`（Issue に紐づけたもの。最後の M3 の PR に使う）、M2 は `refactor/1844-m2-docapi-normalize`（紐づけない。PR は `Refs #1844`）
- 想定のコミット: M2（`refactor(docapi): 通常の保存の整形を DocAPI に寄せる`）、M3（`fix(draft): 下書きの保存と採用も通常の保存と同じ整形を通す`）。規模の見立ては Surprises の「範囲の見立て」の項。M2 と M3 は別の PR にする

## Interfaces and Dependencies

- `get_alias()` などを直接呼ぶ外部のコードがあれば影響する（処理のファイルの中の関数なので、外から読み込む作りはまれ。消す前に `grep` で確かめ、`assets/docs/deprecations.md` の決まりで扱う）
- `OnBeforeDocFormSave`・`OnDocFormSave` のイベントの引数（`doc_vars` など）の中身が変わらないこと。`OnStripAlias` は下書きの保存でも出るようになる（エイリアスの整形を通すため）
- 下書きの中身の形（`site_revision.content`）は変えない（`donthit` は、項目があるときだけ足す）
- `DocAPI::update()` は外部のコードも使う。`publishedon` の扱いを変えるなら `deprecations.md` か告知で知らせる
- 予約の採用は公開側で動くので、整形のメソッドは管理画面だけの関数（`webAlertAndQuit()`・`saveFormValues()`・`convertDataUriToFiles()`）を呼ばない
