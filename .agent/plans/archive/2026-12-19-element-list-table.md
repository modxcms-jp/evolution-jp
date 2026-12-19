# ExecPlan: エレメントの一覧を表にし、検索・絞り込み・並べ替え・一覧からの削除を足す

## Purpose / Big Picture

テンプレート・テンプレート変数・チャンク・スニペット・プラグインの一覧（a=138〜142）は、いまカテゴリーごとにリンクを並べただけで、数が増えると目当てのものを探せず、消すには編集画面を開くしかない。これを表にして、名前・説明での検索、カテゴリー（カテゴリーなしを含む）での絞り込み、列での並べ替え、ページ送り、行ごとの削除ができるようにする。絞り込みとページ送りは SQL の側で行い、その種類の、そのページの行だけを取る。種類ごとの違いは `EvoElementTypes` の定義に置き、後続の #1513（管理画面の検索でエレメントの本文を探す）と #2091（最終更新日時）が同じ定義と取得の 1 か所を使えるようにする。

## Progress

- [x] (2026-12-19) 計画の作成（今の作りの調査・設計）
- [x] (2026-12-19) 本人の判断 4 つ（表の列・1 ページの件数・範囲外のページ番号・文言）を計画に反映。どれもおすすめの案（Decision Log の「決まったこと」）
- [x] (2026-12-19) M0: 検証環境・利用者・データの用意と、main の動きの記録
- [x] (2026-12-19) M1: 表・検索・絞り込み・並べ替え・ページ送り → PR 1（Issue に紐づけないブランチ）
- [x] (2026-12-19) M2: 一覧からの削除・削除のあとの戻り先・編集中の確かめ → PR 2（Issue に紐づけたブランチ）
- [x] (2026-12-19) M3: docs・smoke.js・通しの検証・お試し環境での本人の確認 → PR 2 の後半

## Surprises & Discoveries

- #2089 の計画（`.agent/plans/archive/2026-12-18-element-type-screens.md`）の「#2090 が使う前提」どおり、取得は `EvoElementList::rows()`、描画は `renderType()`（`manager/includes/element_list.class.inc.php`）、画面は `manager/actions/element/element_list.static.php` の 1 つが a=138〜142 を受けている。`rows()` と `renderType()` を呼ぶのはこの画面だけ（`grep -rn "renderType\|EvoElementList::rows" manager assets tests`）。
- Issue の「無効・非公開・ロック表示」のロックは、#1743 で `locked` の列ごと無くなった。残る種類固有の状態は、無効のプラグイン（`disabled=1`）と非公開のチャンク（`published=0`）の 2 つ（定義の `dim`）。
- 削除の処理（`manager/processors/element/delete_element.processor.php`）は、ほかの利用者が編集中かを確かめない。今は編集画面を開くときに `openElementForm()` がエラー 5 で止めるので、削除のボタンに届く前に守られている。一覧から削除できるようにすると、この守りを通らずに消せる。
- テンプレートの削除（`manager/processors/template/delete_template.processor.php`）は、使用中のときと既定のテンプレートのときに、画面の枠の無い英語の文（`This template is in use. ...`）を `echo` して止まる。シェルの中では、その文だけが `#mainPane` に入る。テンプレート変数（`manager/processors/tmplvars/delete_tmplvars.processor.php`）は、値があると確認の画面を出し、「削除」で `force=1` を付けて送り直す。確認の画面のキャンセルは編集画面へ戻る。どれも編集画面からの削除と同じ経路で、一覧から消しても同じものが出る。`assets/docs/core-issues.md` に書いた。
- `DataTablePager`（`manager/includes/controls/data_table.class.php` 111〜116 行）は、範囲外のページ番号（0・総ページ数より大きい）を 1 ページ目にする（`assets/docs/data-table.md` の「URL の引数」）。最後のページの最後の 1 件を消して同じページ番号で戻ると、1 ページ目に飛ぶ。子リソースの一覧（a=120）も今そうなっている。本人の判断 3 で、この部品の決まりを「最後のページを出す」に変える。呼び出し側は 9 か所で、どれも行とページ送りを pager の `offset()`・`limit()`・`render()` から作る（頼んだページ番号で別の計算をしない）ので、書き換えずに追随する。修飾子 `:datagrid`（`manager/includes/extenders/ex_modifiers.php` の `case 'datagrid'`）は、件数を書かなければ `pageSize` 0 で、ページ送りが無いので影響を受けない。件数を書いた `:datagrid(20)`（#2311、PR #2312 で追加）は同じ pager を通るので、ほかの表と同じく変わる。`tests/` に `DataTablePager` の単体テストは無い。
- `ChildDocumentListState`（`manager/includes/controls/child_document_list_state.class.php`）が、検索語 `q`・ページ・並べ替えの読み方と戻り先を 1 か所に持つ前例。数字だけの検索語は ID の一致も見て先頭に並べ、LIKE の `%`・`_`・`\` は `addcslashes()` で無害化してから `db()->escape()` する。
- モジュール管理（a=106、`modules.static.php`）は `DataTable` を使うが、検索語の引数は `search` で検索の欄は無く、並べ替えも無い。Issue の決まり（`q`・`orderby` の許可リスト・`orderdir`）に合う前例は a=120 とログイン履歴（a=136、`manager/actions/report/login_history.static.php`）。
- 一覧から POST で消す前例はカテゴリー一覧（a=143、`category_list.static.php` 48〜64 行）。`DataTable` の列に `<a href="index.php?a=501&amp;catId=…" data-evo-post data-evo-confirm="…" data-evo-confirm-title="…">` を出す。`EvoCsrf.post()` は URL のクエリを残したまま POST するので（`manager/media/script/csrf.js` の `post`）、処理の側は戻り先の状態を `getv()` で読める。
- カテゴリーの絞り込みの選択肢に使えるものがある: `EvoElementCategory::rows([$type])`（`manager/includes/element_category.class.inc.php` 50 行）が、全カテゴリーを名前の順に、種類ごとの件数つきで返す。
- 存在しないカテゴリーの id を持つエレメント（カテゴリーの行だけ消えたもの）は、今の一覧で「カテゴリーなし」に並ぶ（`LEFT JOIN` で `c.category` が NULL）。「カテゴリーなし」の絞り込みは `e.category = 0` ではなく `c.id IS NULL` にしないと、表示と食い違う。
- テンプレートの一覧の説明（言語キー `template_management_msg`）に「カッコ内の数字はテンプレートIDです。」とある。ID を列にすると合わなくなる。英語（`en.php`）も同じ。
- 検索の欄の並びの CSS（`manager/media/style/common/shell.css` 819〜840 行の `.child-list-tools`）は、入力欄の幅の規則だけが `.resources-list-head .child-list-tools > input.list-search` と子リソースの一覧に限ってある。`.child-list-tools` は 1.3.0J から配布している class なので、名前は変えない。
- `setup-site.js` の `admin` はロール 2（ウェブマスター）、`editor` はロール 3（`.claude/skills/adaptive-validation-runner/references/environment.md` の「ログイン情報」）。
- (M1) 一覧を表（`.grid`）にすると、SakuraFlow・AromaHop・RubberWhite の `.grid a { color }` が、非公開・無効の名前を薄く出す規則に勝ってしまう。`common/theme-base.css` に `.grid .unpublished a`・`.grid .disabledPlugin a` を足した。ユーザー管理（a=75）のブロック中のユーザーも、この 3 テーマでは main で薄く出ていなかったので、一緒に直る。
- (M1) M0 の記録は、実装と同時に進めるため、作業ツリーではなく main の写し（`evo-validate-2090m`）で取った。記録と道具は `<work>` の `README.txt` にまとめた。既定の並び・開ける画面・編集画面からの削除の着き先は、修正後も main と同じ。
- (M1) 発行した SQL 161 文は、MySQL 5.7・8.0・8.4、MariaDB 10.6・11.4 で同じ結果になった（`name`・`category` の別名の ORDER BY を含む）。
- (M2) 削除の処理（`delete_element.processor.php`）は表の部品（`controls/data_table.class.php`）を読んでおらず、戻り先を作るところで `Class "DataTableLinks" not found` になった。行は消えたあとなので、行だけを見る確かめでは分からない。単体テストは `tests/bootstrap.php` が部品を別に読んでいたので通っていた。`element_list.class.inc.php` が自分で読む形にし、bootstrap の読み込みは消した。
- (M2) モジュールの削除（a=110）も同じ処理を通る。計画は 5 種類の番号だけを挙げていて、見落としていた。一覧の定義（`list`）が無い種類は状態を持たず、戻り先は今までと同じ `index.php?a=106&refresh=menu`。編集中の確かめはモジュールにも効く。
- (M2) `smoke.js` の削除の確かめは、行が消えたことに加えて、応答の 302・着いた一覧の表・エラーの文字列が無いことを見る。シェルは、処理が途中で落ちた POST でも URL を元の画面のままにするため。
- (M2) 子リソースの一覧からの削除はごみ箱へ入れるだけで、行は一覧に残る。「最後のページの最後の 1 件を消すと 1 つ前のページ」は、この一覧では起きない。
- (M3) 配布 zip は main より 1,148 バイト増（1.749 MiB）。PHP 7.4 と MySQL 5.7 の環境でも `smoke.js` は 29 件すべて通る。

## Decision Log

- 2026-12-19 / Claude（planner）/ 決定: 種類ごとの違いは、今と同じ `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）の定義に置く。#1513・#2091 もここを読む。足す・変えるのは次のとおり。
    - `dim` を `inactive` に改名し、`label`（状態の文言の言語キー）を足す。プラグインは `['field' => 'disabled', 'value' => '1', 'class' => 'disabledPlugin', 'label' => 'disabled']`、チャンクは `['field' => 'published', 'value' => '0', 'class' => 'unpublished', 'label' => 'page_data_unpublished']`。根拠: 「薄く出す」は見た目の名前で、#1513 の「使っていないもの」の絞り込みと、この Issue の状態の列・並べ替えが同じ値を使う。使っているのは `EvoElementList` と `tests/Unit/ElementTypesTest.php` だけ。
    - `list.order` を、列の名前の文字列から `['field' => 'rank', 'label' => 'tmplvars_rank']` に替える（テンプレート変数だけ）。既定の並びに足す列と、表の列・並べ替えのキーを 1 つの値から作る。
    - `list.show_id` を消す。ID は 5 種類とも列で出す。
    - `list.confirm_delete`（削除の確認の文の言語キー。値は Decision Log の「判断 1・4 の中身」）を足す。
    - 検索する列（名前の列 `name_field` と `description`、数字だけなら id）と並べ替えのキーは、5 種類で同じ形なので定義に書かず、`EvoElementList` が `name_field`・`list.order`・`inactive` から作る。
    - 本文の列は足さない。この Issue では使わず、`manifest.body_field` に同じ値がある（テンプレート変数は null）。#1513 で要るときに、`manifest` の外へ出して 1 か所にする。
- 2026-12-19 / Claude（planner）/ 決定: 一覧の状態（`q`・`category`・`page`・`orderby`・`orderdir`）の読み方・件数・行の取得・表の列・戻り先の URL を `EvoElementList` の 1 か所に置き、画面（`element_list.static.php`）と削除の処理の両方が使う（`assets/docs/data-table.md` の「戻り先で状態を引き継ぐ」。前例は `ChildDocumentListState`）。新しいクラスは作らない（`EvoElementList` が「一覧の取得と描画の 1 か所」として #2089 で作られているため）。
- 2026-12-19 / Claude（planner）/ 決定: URL の引数とその読み方。
    - `q`: `get_strvar('q')` を 100 文字で切る（`ChildDocumentListState::KEYWORD_MAX_LENGTH` と同じ値。定数は `EvoElementList` に持つ）。名前の列と `description` の部分一致。半角数字だけなら `e.id` の一致も足し、ID の一致した行を先頭に並べる（a=120 と同じ）。空・配列は「検索しない」。
    - `category`: `get_uintvar('category')`。null（無い・空・数字でない）は「すべて」、0 は「カテゴリーなし」（`c.id IS NULL`）、1 以上はその id（`e.category = <int>`）。無いカテゴリーの id は 0 件の表になる（エラーにしない）。
    - `page`・`orderby`・`orderdir`: `DataTableLinks::fromRequest()`（`get_intvar('page')`・`get_choicevar('orderby', 許可リスト, '')`・`get_choicevar('orderdir', ['asc','desc'], 'asc')`）。
- 2026-12-19 / Claude（planner）/ 決定: 並べ替えのキー（許可リスト）と ORDER BY。キーが無い・許可リストに無いときは既定の並び（今の一覧と同じ: カテゴリー名・`list.order`・名前・id）。並べ替えの指定があっても、最後に `e.id` を足して順を決め切る。

    | キー | 種類 | ORDER BY |
    | --- | --- | --- |
    | `id` | 5 種類 | `e.id` |
    | `name` | 5 種類 | `name`（`e.<name_field>` の別名）, `e.id` |
    | `category` | 5 種類 | `category`（カテゴリー名。無ければ `no_category` の文言）, `list.order`, `name`, `e.id` |
    | `rank` | テンプレート変数 | `e.rank`, `name`, `e.id` |
    | `status` | プラグイン・チャンク | `e.<inactive.field>`, `name`, `e.id` |

    説明の列は並べ替えない（版と説明と「動かない」の知らせを合わせて出す列で、並べる意味が薄い）。
- 2026-12-19 / Claude（planner）/ 決定: カテゴリーの選択肢は、`EvoElementCategory::rows([$type])` の全カテゴリー（名前の順）に、その種類の件数を添えて出す（例: `Navigation (3)`）。先頭に「すべて」と「カテゴリーなし」。件数 0 のカテゴリーも出す（選んでいたカテゴリーが選択肢から消えて、表示と URL が食い違うのを防ぐ）。
- 2026-12-19 / Claude（planner）/ 決定: 検索の欄は a=120 と同じ部品で組む。表の上の行 `.list-toolbar` に、GET のフォーム（class `child-list-tools`。hidden の `a`、並べ替え中なら `orderby`・`orderdir`、カテゴリーの `select`、`input.list-search[name=q]`、送信ボタン）とページ送りを並べ、表の下に `.list-pager-bottom`。ページ番号は送らない（検索すると 1 ページ目）。絞り込み中は「絞り込みを解除」（`q`・`category`・`page` を外す）、並べ替え中は「既定の並び順に戻す」（`orderby`・`orderdir`・`page` を外す）を出す。文言は今のキー `resources_list_search_clear`・`resources_list_reset_order`（中身が一般の言葉なので使い回す）。`select` を変えただけでは送らない（インラインの `onchange` を書かない決まり。`data-table.md` の「JS の書き方」）。CSS は、入力欄の幅の規則の `.resources-list-head` の限定を外して `.list-toolbar` の中でも効かせる（`shell.css`）。`.child-list-tools` の名前は変えない（1.3.0J から配布している class）。
- 2026-12-19 / Claude（planner）/ 決定: 表の行の名前は編集画面へのリンク（`EvoFormFlow::screen($type, 'edit')`）。`inactive` に当たる行は、名前のリンクを今と同じ class（`disabledPlugin`・`unpublished`）の `span` で包み、テーマの今の見た目（薄く出す。`theme-base.css`・`tree.css`）をそのまま使う。説明の列は今と同じく `element_version_html()`・`element_description_html()`・`EvoElementPropertiesForm::unsupportedBadge()`。右から左の言語のときに名前のあとへ足していた `&rlm;` は、表のセルでは要らないのでやめる。
- 2026-12-19 / Claude（planner）/ 決定: 件数を数える SQL と、`LIMIT` を付けて 1 ページ分だけ取る SQL の 2 回にする（`data-table.md` の「ページ送り」）。どちらもその種類の表と `categories` の `LEFT JOIN` だけを読む。ほかの種類の表は読まない。
- 2026-12-19 / Claude（planner）/ 決定: 一括の操作（選択の帯）は付けない（Issue の対象外）。件数の表示（「全 N 件」）も付けない。
- 2026-12-19 / Claude（planner）/ 決定: 削除は、既存の削除の処理（a=21・303・80・25・104）をそのまま呼ぶ。新しい削除の入口は作らない。権限（`permissions.delete`）・使用中のテンプレートと既定のテンプレート・値のあるテンプレート変数の確認・削除の前後のイベント・関連の表・キャッシュの削除は、今の処理がそのまま行う。一覧は、`permissions.delete` がある人にだけ削除の列を出す（`assets/docs/permissions.md` の「押した先の処理が今求める権限に合わせて出し分ける」）。処理の先頭の権限の確かめは今のままなので、URL を直接送っても権限が無ければエラー 3。
- 2026-12-19 / Claude（planner）/ 決定: 削除の処理（`delete_element.processor.php`）に、ほかの利用者が編集中かの確かめを足す。`manager()->editLockedBy(EvoFormFlow::screen($type, 'edit'), $id)` が空でなければ、`openElementForm()` と同じエラー 5（`lock_msg`。種類の名前は `lang($def['title'])`）で止める。根拠: 一覧からの削除は、編集画面を開くときの守りを通らない。編集画面からの削除は、自分の行は `editLockedBy()` が除くので今と変わらない（ほかの人が同じものを開いていれば、もともと編集画面を開けない）。読み取り専用で開いている人は id 0 で記録されるので、止めない。代替案: 確かめない（今の処理のまま。編集中の人の保存が、消えた行への保存になる）。
- 2026-12-19 / Claude（planner）/ 決定: 一覧の削除のリンクの URL に、今の状態（`q`・`category`・`page`・`orderby`・`orderdir`）をクエリで付け、削除の処理の戻り先を `EvoElementList::returnUrl($type)`（`EvoFormFlow::closeUrl($type, refresh の引数 + 状態)`）にする。`EvoElementTypes::deletedUrl()` は、呼ぶのが削除の処理だけなので消す。編集画面からの削除は状態の引数を持たないので、戻り先は今と同じ（その種類の一覧の 1 ページ目。プラグインは `refresh=reload` 付き）。テンプレート変数の確認の画面の「削除」（`force=1` で送り直す URL）にも状態を付ける。確認の画面のキャンセルは、今と同じく編集画面へ戻す。
- 2026-12-19 / Claude（planner）/ 決定: テンプレートの一覧の説明 `template_management_msg` から「カッコ内の数字はテンプレートIDです。」を消す（英語も同じ文を消す）。ほかの 4 つの説明は、表に合わない文が無いかを M1 で読んで、あれば同じく直す。
- 2026-12-19 / Claude（planner）/ 決定: PR は 2 本。PR 1 は表・検索・絞り込み・並べ替え・ページ送り（削除はまだ編集画面から）。PR 2 は一覧からの削除と戻り先・編集中の確かめ・docs・smoke.js の残り。PR 1 だけでも使える形で、使い勝手の大きな変化（表になる）を先にお試し環境で見てもらえる。PR 1 は Issue に紐づけないブランチから出す（紐づいたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため。`.agent/agents/planner.md`）。
- 2026-12-19 / Claude（planner）/ 推奨（未決）: Issue #2090 のマイルストーンは付いていない。1.4 を推奨する（#2089 が 1.4 で、a=138〜142 は 1.3 系に無い）。
- 決まったこと（2026-12-19、本人の判断）: 計画のときに「要確認」として聞いた 4 つ。どれもおすすめの案。
    1. 表の列: 5 種類とも「ID・名前・カテゴリー・説明・削除」。テンプレート変数は説明のあとに「並べ替え順」、プラグインとチャンクは説明のあとに「状態」の列を足し、無効・非公開の行にだけ「無効」「非公開」と出す（名前は今と同じく薄く出す）。「状態」で並べ替えると、無効・非公開のものがまとまる。削除の列は「削除」の見出しに「削除」のリンク（カテゴリー一覧と同じ）で、削除の権限が無い人には列ごと出さない。
    2. 1 ページの件数: グローバル設定の「結果の件数」（`number_of_results`。既定 20。ユーザー管理・モジュール管理・子リソースの一覧と同じ）。
    3. 範囲外のページ番号: 表の部品の決まりを「総ページ数より大きいページ番号は最後のページを出す」に変える（`DataTablePager`。0 以下は今と同じく 1 ページ目）。エレメントの一覧で最後のページの最後の 1 件を消すと、1 つ前のページに戻る。同じ部品を使うほかの表（子リソースの一覧・ユーザー管理・Web ユーザー管理・モジュール管理・管理操作ログ・ログイン履歴・検索・リソースセレクター、サイト側の TV の表の出力・`getHTMLGrid()`）も、大きすぎるページ番号で最後のページを出す。修飾子 `:datagrid` は、件数を書いたもの（`:datagrid(20)`。#2311）だけが変わり、件数なしはページ送りが無い（`pageSize` 0）ので変わらない。
    4. 文言: 案のとおり。検索の欄の薄い字「名前・説明・IDで絞り込み」。カテゴリーの選択は先頭に「すべてのカテゴリー」「カテゴリーなし」、各カテゴリーは「Navigation (3)」のように件数つき。条件に合うものが無いときは「条件に合うチャンクはありません。」（種類の名前が入る。1 件も無い種類では今と同じ「何もありません」）。削除の確認は名前を入れて「「header」を削除しますか？」、テンプレート変数は「「price」と、保存されている値をすべて削除しますか？」、見出しは「削除」。状態の列の見出しは「状態」、値は「無効」（プラグイン）・「非公開」（チャンク）。
- 2026-12-19 / Claude（planner）/ 決定（判断 1・4 の中身）: 言語キー。新しいキーは 6 つで、日本語と英語の両方に足す。

    | 用途 | キー | 日本語 | 英語 |
    | --- | --- | --- | --- |
    | 検索の欄の薄い字 | `element_list_search_placeholder` | 名前・説明・IDで絞り込み | Filter by name, description or ID |
    | カテゴリーの「すべて」 | `element_list_category_all` | すべてのカテゴリー | All categories |
    | 条件に合わない | `element_list_no_match` | 条件に合う%sはありません。 | No %s match the filter. |
    | 状態の列の見出し | `element_list_status` | 状態 | Status |
    | 削除の確認 | `element_list_confirm_delete` | 「%s」を削除しますか？ | Delete "%s"? |
    | 削除の確認（TV） | `element_list_confirm_delete_tmplvar` | 「%s」と、保存されている値をすべて削除しますか？ | Delete "%s" and all of its saved values? |

    `%s` には、条件に合わないときは種類の名前（`lang($def['title'])`）、削除の確認では `hsc()` した名前を入れる。今あるキーを使うもの: 列の見出しの `id`・`name`・`categories`・`description`・`tmplvars_rank`・`delete`、「カテゴリーなし」の `no_category`、状態の値の `disabled`・`page_data_unpublished`（定義の `inactive.label`）、1 件も無いときの `no_results`、確認の見出しの `delete`。`list.confirm_delete` は、テンプレート変数が `element_list_confirm_delete_tmplvar`、ほかの 4 種類が `element_list_confirm_delete`。
- 2026-12-19 / Claude（planner）/ 決定（判断 3 の中身）: ページ番号を直すのは `DataTablePager::__construct()` の 1 か所だけにする。呼び出し側 9 か所（`grep -rn "new DataTablePager" manager assets`）は、どれも `offset()`・`limit()`・`page()`・`render()` を pager から取るので、書き換えずに最後のページの行とページ送りを出す（2026-12-19 に読んで確かめた）。URL に載ったページ番号（`DataTableLinks::page()`）は今と同じく頼まれた値のままで、子リソースの一覧の戻り先（`ChildDocumentListState::returnParams()`）もそのまま引き継ぐ。行き先の画面で pager が直す。
- 2026-12-19 / 本人 / 決定（PR 1 を触っての依頼）: 一覧の検索は、名前・説明・ID に加えて内容も探す。内容は、テンプレート・チャンク・スニペット・プラグインは本体、テンプレート変数は見出し・既定値・入力時のオプション値。チェックボックスは付けずいつも探し、並べ替えの指定が無いときは名前に当たったものを先に出す（#1513 の試作の決まりと同じ）。探す列は `EvoElementTypes::contentFields()` の 1 か所で、#1513 もこれを使う。上の「本文の列は足さない」はこの決定で置き換える。
- 2026-12-19 / 本人 / 決定: 登録日時・更新日時の列はこの計画に入れず、#2091 で扱う（DB に列が無い）。既存のエレメントの日時は補わない。

## Outcomes & Retrospective

2026-12-19 に 2 本の PR（#2316・#2318）で main に入った。5 種類の一覧が表になり、名前・説明・内容・ID での検索、カテゴリーでの絞り込み、並べ替え、ページ送り、1 件ずつの削除ができる。表の部品は、大きすぎるページ番号で最後のページを出すようになった（ほかの一覧とサイト側の表も同じ）。

- 残り:
  - 複数選択・まとめての操作・行のメニューを、リソースの一覧と同じにする（#2319）。
  - 登録日時・更新日時の記録と表示（#2091）。
  - モジュール管理の右クリックのメニューからの削除は、画面上のクリックでは確かめていない（メニューが呼ぶ処理を直接動かして確かめた）。
- 振り返り:
  - 削除の処理を変える計画で、同じ処理を通るモジュールの削除（a=110）を挙げていなかった。変える処理の呼び出し元を `manager/index.php` から引いて、すべて表に入れておけば気づけた。
  - 削除のあとに一覧へ戻れない不具合を、単体テストと `smoke.js` の両方が見逃す作りだった。単体テストは bootstrap が部品を先に読んでいて、`smoke.js` は行が消えたことしか見ていなかった。見つけたのは、push の前の自己レビュー。

## Context and Orientation

### 用語

- エレメント: テンプレート・テンプレート変数（TV）・チャンク・スニペット・プラグイン・モジュールの総称。表は `site_templates`・`site_tmplvars`・`site_htmlsnippets`・`site_snippets`・`site_plugins`・`site_modules`、カテゴリーは `categories`（`install/sql/create_tables.sql`）。この計画で扱うのはモジュールを除く 5 種類。
- 画面の番号（`a`）: 管理画面の URL `manager/index.php?a=<番号>`。種類ごとの一覧は a=138（テンプレート）・139（TV）・140（チャンク）・141（スニペット）・142（プラグイン）。番号の正は `EvoFormFlow::SCREENS` の `close`（`manager/includes/form_flow.class.inc.php`）。
- シェル・断片・全体の読み込み: 管理画面はメニュー・ツリー・本文を 1 ページに描くシェルで、リンクで移るときは本文（`#mainPane`）だけを取り直す（要求に `X-Evo-Shell: 1`、応答に `X-Evo-Pane: 1`。これを断片と呼ぶ）。URL を直接開く・F5 は全体の読み込み（`assets/docs/manager-shell.md`）。
- `DataTable`・`DataTablePager`・`DataTableLinks`: 表・ページ送り・URL と並べ替えの状態の部品（`manager/includes/controls/data_table.class.php`、決まりは `assets/docs/data-table.md`）。
- 許可リスト（ホワイトリスト）: URL の `orderby` として受ける値の一覧。これに無い値は「並べ替えの指定なし」として捨て、SQL には許可リストの対応する列名だけを入れる。
- 編集中（エラー 5）: ほかの管理者がその要素の編集画面を開いているあいだ、`active_users` にその人の行がある。`openElementForm()` は、保存できる人が開こうとすると「〜さんが〜を編集中です」で止める。

### 今の作り

| 何 | 場所 | 内容 |
| --- | --- | --- |
| 一覧の画面 | `manager/actions/element/element_list.static.php` | `EvoElementTypes::typeByListAction()` で番号から種類を引く。見出し・「〜を作成」（`permissions.new` のとき）・定義の `extra_actions`（プラグインの実行順）・キャンセル・説明・`EvoElementList::renderType($type)` |
| 入口の権限 | `manager/includes/extenders/ex_managerapi.php` 153〜163 行 `ROUTE_OPERATIONS` | 138〜142 は `element.<種類>.manage`（new か edit）。`manager/index.php` が振り分けの前に `canOpenRoute()` で確かめる |
| 種類の定義 | `manager/includes/element_types.class.inc.php` | `table`・`name_field`・`title`・`dim`・`list`（`show_id`・`order`・`title`・`intro`・`new_label`・`icon`・`extra_actions`）・`permissions`・`events`・`actions`・`relations` など |
| 取得と描画 | `manager/includes/element_list.class.inc.php` | `rows($type)` は全件（カテゴリーと LEFT JOIN、並びはカテゴリー名・`list.order`・名前・id）、`renderType()` はカテゴリーごとの入れ子の `ul`、`entrances()` はメニューとダッシュボードの入口 |
| 削除の処理 | `manager/processors/element/delete_element.processor.php` | 種類を番号から引く → `permissions.delete` → `get_intvar('id')` → `manager()->deleteElement()`（前後のイベント・関連の表）→ `evo()->clearCache()` → `EvoElementTypes::deletedUrl($type)` へ |
| テンプレートの削除 | `manager/processors/template/delete_template.processor.php` | 使用中・既定なら英語の文を出して止まる。そうでなければ上の処理を `include` |
| TV の削除 | `manager/processors/tmplvars/delete_tmplvars.processor.php` | `force` が無く値があれば確認の画面（「削除」は `EvoCsrf.post("index.php?id=…&a=303&force=1")`、キャンセルは編集画面）。そうでなければ上の処理を `include` |
| 削除は POST だけ | `manager/includes/csrf_token.php` `csrfProtectedActions()` | 21・25・80・104・303 は GET・HEAD で 405、POST はトークンを確かめる |
| 編集画面からの削除 | `mutate_templates.dynamic.php` 24 行ほか 4 つ | ブラウザの `confirm()` のあと `EvoCsrf.post('index.php?id=…&a=<削除の番号>')` |
| 子リソースの一覧の状態 | `manager/includes/controls/child_document_list_state.class.php` | `q` の読み方・LIKE の無害化・ID の一致を先頭に・許可リスト・戻り先の引数（`returnParams()`） |
| 検索の欄の見た目 | `manager/media/style/common/shell.css` 776〜850 行 | `.list-toolbar`・`.child-list-tools`・`.list-pager-bottom` |
| スモークテスト | `.github/validation/smoke.js` 37〜42 行 | a=138〜143 をシェルの移動と全体の読み込みで開き、`[data-element-list="<種類>"]` を見る |
| 単体テスト | `tests/Unit/ElementTypesTest.php` | `dim`・`list.show_id`・`list.order` の形を確かめている（この計画で直す） |

### 関連する決まり

- 表の部品の決まり（`q`・`page`・`orderby` の許可リスト・`orderdir`、サーバー側のページ送り、状態を 1 か所に）: `assets/docs/data-table.md`。
- リクエストの値は型つきヘルパー（`get_strvar()`・`get_uintvar()`・`get_choicevar()`）で読む: `assets/docs/request-input.md`。DB へ渡す値は直前に `db()->escape()` か `(int)`（AGENTS.md）。
- 出力は出す直前に `hsc()`。`data-evo-confirm` の値は HTML なので、名前を入れるときは名前を `hsc()` してから文に入れ、文全体を属性として `hsc()` する（`csrf.js` の先頭）。
- 確認は `EvoDialog`（`data-evo-confirm`）。自前のダイアログを作らない（`assets/docs/manager-dialog.md`）。
- 新しい言語キーは日本語と英語の両方（`assets/docs/ui-wording.md`。CI の `.github/scripts/lang-key-lint.php`）。
- PHP は 7.4 で動く書き方（`match`・名前付き引数・`str_contains()` を使わない）。`rank` は MySQL 8 の予約語なので `e.rank` と書く。

## Plan of Work

### 定義（`EvoElementTypes`）

Decision Log の 1 つ目のとおり、`dim` → `inactive`（`label` を足す）、`list.order` を配列に、`list.show_id` を消し、`list.confirm_delete` を足す。docblock の説明も直す。`listTypes()`・`typeByListAction()`・`get()` は変えない。`deletedUrl()` は M2 で消す。

### 一覧の 1 か所（`EvoElementList`）

足すもの（どれも静的メソッド。値は出す直前に `hsc()`）。

- `KEYWORD_MAX_LENGTH = 100`。
- `filters(): array`: `['q' => string, 'category' => ?int]` を今のリクエストから読む。
- `sortColumns(string $type): array`: 許可リストのキー => ORDER BY の式（Decision Log の表）。`orderBy(string $type, string $orderby, string $orderdir, string $q): string`: 許可リストに無ければ既定の並び。数字だけの `q` なら先頭に `e.id=<int> DESC`。この 2 つは DB に触れない（単体テストで確かめる）。
- `links(string $type, array $filters): DataTableLinks`: `DataTableLinks::fromRequest('index.php', ['a' => <一覧の番号>] + 空でない filters, array_keys(sortColumns($type)))`。
- `count(string $type, array $filters): int` と `rows(string $type, array $filters, string $orderBy, int $offset, int $limit): array`: 共通の FROM（`[+prefix+]<表> e LEFT JOIN [+prefix+]categories c ON e.category = c.id`）と WHERE（`where(string $type, array $filters): string`。`q` は `addcslashes($q, '\\%_')` を `db()->escape()`、`category` は `(int)`）。列は今の `rows()` と同じ（`inactive.field`・`list.order.field`・`manifest_path` を含む）。`limit` が 0 なら LIMIT を付けない。
- `columns(string $type, DataTableLinks $links): array`: `DataTable` の列の定義（判断 1 の列。ID・名前・カテゴリー・説明、TV は並べ替え順、プラグインとチャンクは状態。見出しは並べ替えのキーと合わせて `sort` を付ける）。名前の列は編集画面へのリンクと `inactive` の class、説明の列は今と同じ 3 つの関数、削除の列は M2。
- `returnParams(string $type): array`: 今のリクエストの `q`・`category`・`page`（1 以上）・`orderby`（許可リスト）・`orderdir` のうち、値のあるもの。`returnUrl(string $type): string`: `EvoFormFlow::closeUrl($type, EvoElementTypes::refreshQuery($type) + returnParams($type))`（M2）。
- `renderType()` と今の `rows(string $type)` は消す（使うのは一覧の画面だけ）。

### 画面（`element_list.static.php`）

見出し・`#actions`（作成・プラグインの実行順・キャンセル）・説明は今のまま。`<div class="sectionBody" data-element-list="<種類>">` の中を次にする。

    説明
    <div class="list-toolbar"> 検索のフォーム（.child-list-tools） + 上のページ送り </div>
    表（DataTable、id は "element-list"。0 件の文言は、絞り込み中なら「条件に合う…」、そうでなければ no_results）
    <div class="list-pager-bottom"> 下のページ送り </div>（ページ送りがあるときだけ）

ページ送りの文言は a=106 と同じ（`pagination_label`・`pagination_table_first`・`pagination_table_last`）。1 ページの件数は `(int) evo()->config('number_of_results') ?: 20`（判断 2。a=106 と同じ読み方）。

### 削除（M2）

- 列: `permissions.delete` がある人にだけ、`<a href="<削除の番号の URL + id + returnParams>" data-evo-post data-evo-confirm="<list.confirm_delete の文>" data-evo-confirm-title="<delete>">削除</a>`。URL は `EvoFormFlow::url(['a' => $def['actions']['delete'], 'id' => (int) $id] + returnParams)` を `hsc()`。
- 処理: `delete_element.processor.php` に編集中の確かめ（Decision Log）を足し、戻り先を `EvoElementList::returnUrl($type)` にする。`delete_tmplvars.processor.php` の確認の画面の `force=1` の URL に `EvoElementList::returnParams('tmplvar')` を足す（`EvoFormFlow::url()` で組み、`js_literal()` で JS に入れる）。
- ページ（判断 3）: `DataTablePager` の constructor で、総ページ数より大きい番号を最後のページにする。削除の処理は頼まれたページ番号のまま戻し、一覧の pager が最後のページに直す（削除の処理で数え直さない）。`data-table.md` の決まりと、同じ部品を使うほかの表の確かめは M2・M3。

### PR の分け方

- PR 1（M1。ブランチ `feat/2090-element-table-search`。Issue に紐づけない。`feat/2090-element-list-table` の計画のコミットから切る。base は `main`。本文に `Refs #2090`）: 定義・`EvoElementList` の取得と状態・画面の表と検索・CSS・言語ファイル・単体テスト・smoke.js の表の項目。
- PR 2（M2・M3。Issue に紐づけた `feat/2090-element-list-table`。PR 1 のコミットを含め、base は PR 1 のブランチ。PR 1 のマージ後に base を `main` へ替える。本文に `Closes #2090`）: 削除の列・削除の処理・ページの決まり・docs・smoke.js の削除の項目・通しの検証。
- PR のタイトルと本文は `.github/codex-pr-rules.md` に従う。互換に関わる変更（判断 3 のページ送りの決まりの変更。管理画面のほかの一覧とサイト側の表にも効く）を PR 2 の本文の `備考` に書く。`dim` の改名は内部のもので、外には出ない。

## Concrete Steps

`<work>` は作業用ディレクトリ（リポジトリの外）。検証環境の名前は `evo-validate-2090`。`docker compose` と同梱スクリプトの先頭に毎回 `EVO_VALIDATE_NAME=evo-validate-2090`（と、`environment.md` の「並走するとき」で決めたアドレス・ポート）を付ける。起動・Playwright・後片付けは `.claude/skills/adaptive-validation-runner/SKILL.md` と `references/environment.md` に従う。

### M0: 検証環境と main の記録

1. 検証環境を立てる（作業ブランチは計画のコミットだけで、コードは main と同じ）。
    - 実行: `environment.md` の「起動からスモークテストまで」の 1〜4（`setup-site.js --sample --editor`）。
    - 期待: `.github/validation/smoke.js` が全部 PASS。
2. 利用者を作る（#2089 の M0 の 2 と同じ手順。ロール 3 の行を写して id と名前を替え、エレメントの 21 列を 0 にしてから下の列だけ 1 にする）。ユーザーグループ `G1` を 1 つ作り、文書グループ `D1` と結び、サンプルの文書のうち 1 つを `D1` に入れる。

    | 利用者 | ロール（id） | 1 にする列 | ユーザーグループ |
    | --- | --- | --- | --- |
    | `u_tpl` | 101 | `edit_template`・`new_template`・`save_template`・`delete_template` | `G1` |
    | `u_chunk_ro` | 102 | `edit_chunk` だけ | `G1` |
    | `u_snip_nodel` | 103 | `edit_snippet`・`new_snippet`・`save_snippet`（削除なし） | `G1` |
    | `u_plugin` | 104 | `edit_plugin`・`new_plugin`・`save_plugin`・`delete_plugin` | `G1` |
    | `u_nogroup` | 105 | 5 種類の `edit_*`・`new_*`・`save_*`・`delete_*` | なし |
    | `u_none` | 106 | なし | なし |

    - 期待: 6 人ともログインできる。`admin`・`editor` と合わせて 8 人。`admin`（ロール 2）と `editor`（ロール 3）のエレメントの権限を `docker exec -w /var/www/html evo-validate-2090-app php evo.php db:query "SELECT * FROM modx_user_roles WHERE id IN (2,3)"` で読んで `<work>/roles.txt` に控える。
3. データを足し、`<work>/fixture.sql` に残す。
    - チャンク: 45 件（20 件ずつで 3 ページ）。うち 1 件は非公開、1 件は名前に `100%_off`、1 件は名前に `<b>&"'`、1 件は説明だけに `header` を含む。カテゴリー `A` に 30 件、`B` に 10 件、カテゴリーなし 4 件、存在しないカテゴリー id `9999` が 1 件。
    - テンプレート: サンプルのもの（使用中・既定のものを含む）に、使っていないもの 1 件（カテゴリーなし）。
    - TV: 同じカテゴリーに 3 件、`rank` を名前の順と逆に。うち 1 件は値あり（文書 1 つに値）。
    - プラグイン: 1 件を無効に。
    - スニペット: 0 件の確かめは、スニペットを全部消した DB で行う（手順 5 の控えから戻せるので、消すのは確かめの直前）。
4. main の動きを記録する。
    - 編集: `<work>/capture-main.js`（`.github/validation/lib.js` の `login()`・`shellState()` を使う）。8 人それぞれで、a=138〜142 を全体の読み込みで開き、開けたか（エラー 3 か）・`#actions` のリンクの `href` と文言・一覧の行の名前と順を JSON にする。`admin` で、5 種類の編集画面からの削除の着き先（応答の `Location` と、着いた画面の URL）を記録する（使っていないものを 1 件ずつ作って消す）。使用中のテンプレート・既定のテンプレート・値のある TV の削除の画面の本文も記録する。
    - 実行: `EVO_VALIDATE_NAME=evo-validate-2090 NODE_PATH=<work>/pw/node_modules node <work>/capture-main.js > <work>/main.json`
5. ほかの表のページ送りを記録する（判断 3 の比べる基準）。Validation and Acceptance の「範囲外のページ番号（ほかの表）」の表のデータ（Web ユーザー 4 人・モジュール 4 つ・子が 7 件以上ある文書・`datagrid` の TV と値・`:datagrid(2)` を付けた TV と値・`gridtest` のスニペットと文書）を足して `<work>/fixture.sql` に追記し、`number_of_results`・`number_of_logs` を 3 にして、表の各行の URL（範囲の中の `page=2` と範囲外の `page=999`）の行の 1 列目とページ送りの `aria-current` を `<work>/pager-main.json` に取る（main では `page=999` が 1 ページ目になることも記録に残る）。設定を戻す。
6. DB を控える: `docker exec -w /var/www/html evo-validate-2090-app php evo.php db:export > <work>/db-main.sql`（引数は `manager/includes/cli/README.md` で確かめる）。

### M1: 表・検索・絞り込み・並べ替え・ページ送り（PR 1）

1. ブランチ: `git -C <worktree> switch -c feat/2090-element-table-search`（`feat/2090-element-list-table` の計画のコミットから。Issue に紐づけない）。
2. 編集: `manager/includes/element_types.class.inc.php`。Plan of Work の「定義」。`list.confirm_delete` の値は Decision Log の「判断 1・4 の中身」のキー。
3. 編集: `manager/includes/element_list.class.inc.php`。Plan of Work の「一覧の 1 か所」のうち、`returnUrl()` と削除の列を除く全部。`renderType()` と旧 `rows()` を消す。docblock の「1 か所」の一覧を直す。
4. 編集: `manager/actions/element/element_list.static.php`。Plan of Work の「画面」。`include_once MODX_CORE_PATH . 'controls/data_table.class.php'` を足す。
5. 編集: `manager/media/style/common/shell.css`。入力欄の幅の規則（828 行の `.resources-list-head .child-list-tools > input.list-search`）を `.child-list-tools > input.list-search` でも効くようにし（詳細度が下がってテーマの `:has(+ …)` の規則に負けないかを、7 テーマで見る）、`select` の高さを入力欄にそろえる規則を足す。注釈の「子リソースの一覧と検索結果」の一覧にエレメントの一覧を足す。
6. 編集: `manager/includes/lang/ja.php`・`en.php`。Decision Log の「判断 1・4 の中身」の表の 6 つのキーを足し、`template_management_msg` の ID の文を消す。
    - 実行: `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/lang-key-lint.php` → 違反なし。
7. 編集: `tests/Unit/ElementTypesTest.php`。`dim` の確かめを `inactive`（`field`・`value`・`class`・`label` がそろう、プラグインとチャンクだけ）に、`show_id` の確かめを消し、`list.order` が TV だけで `field`・`label` を持つことに直す。新規: `tests/Unit/ElementListTest.php`。`sortColumns()` が 5 種類とも `id`・`name`・`category` を持ち、`rank` は TV だけ、`status` はプラグインとチャンクだけ。`orderBy()` が、許可リストに無い値・空文字で既定の並びを返し、`desc` で向きが変わり、どの場合も最後が `e.id`、`q` が `12` なら先頭が `e.id=12 DESC`、`12a` なら付かない。`tests/bootstrap.php` に `element_list.class.inc.php` の読み込みが要れば足す（クラスの先頭の `require_once` が `lang()` などを呼ばないことを確かめる）。
    - 実行: `assets/docs/testing.md` の「実行」の 2 行（`composer:2 install` と `php:7.4-cli vendor/bin/phpunit`）→ 全部通る。`php:8.5-cli` でも通る。
8. 実行: `docker run --rm -v "$PWD":/w -w /w php:7.4-cli sh -c 'for f in manager/includes/element_list.class.inc.php manager/includes/element_types.class.inc.php manager/actions/element/element_list.static.php; do php -l $f; done'` → 3 つとも `No syntax errors detected`。
9. 編集: `.github/validation/smoke.js` の 2-2 に足す。a=140 を `?a=140&q=zzz-not-found&category=0&orderby=bogus&orderdir=sideways&page=abc` で、シェルの移動と全体の読み込みの両方で開き、200・`[data-element-list="chunk"] table` があり、本文に `Fatal error`・`Parse error`・`SQL syntax` が無い。main のコードで流すと FAIL になる（表が無い）ことを確かめる。
10. Validation and Acceptance の「表と検索」「取得の範囲」「不正な値」「権限（開く）」「テーマ」を検証環境で確かめる。
11. 編集: docs（PR 1 の分）。`assets/docs/data-table.md` の「戻り先で状態を引き継ぐ」に、エレメントの一覧（`EvoElementList`。`q`・`category`・ページ・並べ替え）を前例として足す。`assets/docs/method-index.md` に一覧の取得（`EvoElementList::count()`・`rows()`・`links()`）を足す。`assets/docs/deprecations.md` 554 行の「表の属性で選ぶ」の段に、中身が `DataTable` の表（`[data-table="element-list"]`）になったことを足す。実行: `/doc-audit` と `docker run --rm -v "$PWD":/w -w /w php:8.3-cli php .github/scripts/doc-ref-lint.php` → `0 violations`。
12. コミットと PR 1。お試し環境（M3 の「お試し環境」）を PR 1 のブランチで立て、本人に表を見てもらう。直しは PR 1 に積む。

### M2: 一覧からの削除（PR 2 の前半）

1. ブランチ: `feat/2090-element-list-table` に PR 1 のブランチを取り込む（`git -C <worktree> merge --ff-only feat/2090-element-table-search`）。
2. 編集: `manager/includes/element_list.class.inc.php`。`returnParams()`・`returnUrl()` と削除の列（Plan of Work の「削除」）。
3. 編集: `manager/processors/element/delete_element.processor.php`。id の確かめのあとに編集中の確かめ、戻り先を `EvoElementList::returnUrl($type)` に。先頭で `element_list.class.inc.php` を `require_once`。
4. 編集: `manager/includes/element_types.class.inc.php`。`deletedUrl()` を消す（`grep -rn deletedUrl manager assets tests` で呼び出しが無いことを確かめる）。
5. 編集: `manager/processors/tmplvars/delete_tmplvars.processor.php`。確認の画面の `force=1` の URL を `EvoFormFlow::url(['id' => $id, 'a' => 303, 'force' => 1] + EvoElementList::returnParams('tmplvar'))` にし、`js_literal()` で JS に入れる。
6. 判断 3（大きすぎるページ番号は最後のページ）。
    - 編集: `manager/includes/controls/data_table.class.php` の `DataTablePager::__construct()`。`$requestedPage < 1` は 1、`$requestedPage > pageCount()` は `pageCount()`、それ以外はそのまま。`DataTablePager` の docblock に決まりを 1 行書く。
    - 編集（新規）: `tests/Unit/DataTablePagerTest.php`（`tests/bootstrap.php` に `controls/data_table.class.php` の読み込みが無ければ足す）。45 件・20 件ずつで、頼んだページ 0・-1・1・2・3・4・999 が 1・1・1・2・3・3・3、`offset()` が 0・0・0・20・40・40・40。0 件では 999 も 1（`pageCount()` が 1）。`perPage` 0 では 999 も 1 で `limit()` が 0。
    - 確かめ: 呼び出し側 9 か所（`grep -rn "new DataTablePager" manager assets`。`resources_list.static.php`・`user_management.static.php`・`web_user_management.static.php`・`modules.static.php`・`search.static.php`・`logging.static.php`・`login_history.static.php`・`resource_selector.static.php`・`data_table.class.php` の `DataTableSettings::render()`）を読み直し、どれも行の取得とページ送りを pager の `offset()`・`limit()`・`render()` から作っていて、頼んだページ番号で別の計算をしていないことを確かめる（計画の時点では 9 か所ともそうなっている）。増えた呼び出しがあれば、同じく確かめて Validation の「範囲外のページ番号（ほかの表）」に行を足す。
7. 実行: `php -l`（触った PHP 全部）と PHPUnit（7.4 と 8.5）が通る。
8. Validation and Acceptance の「削除」「削除のあとのページ」「範囲外のページ番号（ほかの表）」「編集画面からの削除（main と同じ）」「権限（削除）」を確かめる。ほかの表の範囲の中のページは `<work>/pager-main.json` と比べる。

### M3: docs・smoke.js・通しの検証・お試し環境（PR 2 の後半）

1. 編集: `.github/validation/smoke.js`。`admin` で、チャンクを 1 つ作り（`EvoCsrf.post` ではなく SQL で入れてよい）、a=140 の一覧から削除のリンクを押して `EvoDialog` の OK を押し、a=140 に戻って行が無いことを見る。全体の読み込みでも 1 回。main のコードでは FAIL になることを確かめる。
2. 編集: docs。
    - `assets/docs/permissions.md` 174 行の段に、一覧の削除の列が `permissions.delete`（`delete_template` など。TV はテンプレートの権限）の人にだけ出ること、削除の処理が先頭で同じ権限と、ほかの利用者の編集中を確かめることを足す。
    - `assets/docs/data-table.md`（判断 3）: 「URL の引数」の表の `page` を「ページ番号。0 以下・読めない値は 1 ページ目、総ページ数より大きいものは最後のページ（一覧の最後の行を消して同じページ番号で戻ったときに、1 つ前のページを出すため）」に直す。「サイト側の表」の「ページ送り」の段に、`{$id}_page` も同じ決まりで、総ページ数より大きい番号は最後のページを出すこと、件数を書いた修飾子 `:datagrid(20)` も同じであることを足す（件数なしの `:datagrid` はページ送りが無い）。「戻り先で状態を引き継ぐ」の段に、処理の側でページ番号を数え直さず、行き先の一覧の pager が直すことを足す。
    - `assets/docs/deprecations.md`（判断 3）: 「1.4 で消した・変えたもの」に節「表のページ番号の範囲」を足す。管理画面の一覧（子リソース・ユーザー管理・Web ユーザー管理・モジュール管理・管理操作ログ・ログイン履歴・検索・リソースセレクター・エレメントの一覧）とサイト側の表（TV の出力ウィジェット `datagrid`・件数を書いた修飾子 `:datagrid(20)`・`getHTMLGrid()`）で、総ページ数より大きいページ番号は 1 ページ目でなく最後のページを出すようになったこと。警告: なし。
    - `assets/docs/method-index.md`: 削除のあとの戻り先（`EvoElementList::returnUrl()`）を足す。
    - 実行: `/doc-audit` と `doc-ref-lint.php` → `0 violations`。
3. 通しの検証（Validation and Acceptance の全部）。PHP 7.4 の環境と `EVO_DB_IMAGE=mysql:5.7` の環境で、`smoke.js` と「表と検索」の a=140 の行を 1 回ずつ通す（`environment.md` の「ほかの PHP の版で検証するとき」「DB の版を変える」）。結果は PR 2 の本文の `確認手順` に表で書く。
4. 配布 zip の大きさを main と比べる（`.github/scripts/build-release-zip.sh`）。差を PR の本文に書く。
5. お試し環境で本人に削除を見てもらい、済んでから PR 2 をレビューに出す。
6. Issue の完了条件の 5 つを 1 つずつ確かめ、「ExecPlan の実装と検証が完了した」ことを告げて本人の確認を待つ（完了処理はそのあと）。

### お試し環境

1. 検証の環境とは別に立てる（名前 `evo-try-2090`。本人のブラウザから開くので `EVO_BIND_IP` は `127.0.0.1` のまま、ポートは空きを使う。例 8090）。アドレスとポートはインストールの前に決める（`environment.md` の「並走するとき」）。
2. PR のブランチのコードで `setup-site.js --sample --editor` を流し、M0 の 2・3 の利用者とデータを入れる。
3. 渡す前に、curl でログインして応答の `Location` がそのポートのままかを確かめる（`environment.md` の「既知の落とし穴」）。
4. 本人に伝えること: URL、利用者とパスワード、見てほしい所（5 つの一覧の表の列と並び、検索・カテゴリーの選択・並べ替え・ページ送り、無効・非公開の見え方、テーマを替えたときの検索の欄の並び。PR 2 では削除の確認の文と、削除のあとに戻るページ）。
5. 本人の確認が済むまで残す。済んだら `environment.md` の「後片付け」で消す。

## Validation and Acceptance

確かめる利用者は M0 の 8 人。URL を開く確かめは、どれも「シェルの移動（`EvoShell.navigate()`）」と「全体の読み込み（`page.goto()`）」の 2 通りで行う。

### 表と検索（M1。5 種類それぞれ、`admin`）

| 操作 | 期待 |
| --- | --- |
| 一覧を開く | 表に、ID・名前・カテゴリー・説明の列（TV は並べ替え順、プラグインとチャンクは状態も）が出る。並びは今の一覧と同じ（カテゴリー名・TV は並べ替え順・名前・id）。`main.json` の行の名前の順と同じ |
| 無効のプラグイン・非公開のチャンク | 名前が薄く出る（今と同じ class）。「状態」に「無効」「非公開」。ほかの行の「状態」は空 |
| 説明 | 版・説明・「動かない」の知らせが今と同じ |
| `q=header`（チャンク） | 名前か説明に `header` を含むものだけ。検索の欄に `header` が残る。ページ送りのリンクと並べ替えのリンクに `q=header` が付く |
| `q=100%_off` | その名前の 1 件だけ（`%`・`_` が文字として扱われる） |
| `q=<b>&"'` | その名前の 1 件。表・検索の欄のどこにも生のタグが出ない（`hsc()`） |
| `q=` に ID の数字（例 `q=5`） | ID 5 が先頭。名前・説明に `5` を含むものも続く |
| `category=<A の id>` | A のものだけ。選択欄で A が選ばれている |
| `category=0` | カテゴリーなしと、存在しないカテゴリー id のものだけ |
| `category=99999` | 0 件。「条件に合う…」の文言 |
| 見出し「名前」を押す | 名前の昇順、もう一度で降順。`th[aria-sort]` が付く。`q`・`category` は残り、ページは 1 |
| 見出し「並べ替え順」（TV）・「状態」（プラグイン・チャンク） | その値の順。同じ値の中は名前の順 |
| チャンクの 2 ページ目・3 ページ目 | 20 件・20 件・5 件（「結果の件数」が既定の 20 のとき）。上下のページ送りが同じ。「結果の件数」を 10 にすると 5 ページになる |
| 検索してから「絞り込みを解除」 | `q`・`category` が外れ、並べ替えは残る |
| 並べ替えてから「既定の並び順に戻す」 | `orderby`・`orderdir` が外れ、`q` は残る |
| スニペットを全部消した DB | 表に「何もありません」。エラーにならない |

### 不正な値・空文字（M1。a=140、`admin`）

| URL に足す引数 | 期待 |
| --- | --- |
| `orderby=bogus`・`orderby=`・`orderby[]=x`・`orderby=name;DROP` | 既定の並び。見出しに `aria-sort` が無い。SQL のエラーが無い |
| `orderdir=sideways`・`orderdir=`（`orderby=name` と一緒に） | 昇順 |
| `orderby=rank`（チャンク）・`orderby=status`（テンプレート） | 既定の並び（その種類の許可リストに無い） |
| `page=0`・`page=-1`・`page=abc`・`page=` | 1 ページ目 |
| `page=999`（M2 で確かめる。M1 の時点では 1 ページ目） | 最後のページ（3 ページ目）。ページ送りの「3」に `aria-current="page"` |
| `category=abc`・`category=-1`・`category=`・`category[]=1` | すべてのカテゴリー |
| `q=`・`q[]=x` | 絞り込みなし |
| `q=' OR 1=1 -- ` | 0 件（文字として探す）。SQL のエラーが無い |
| 101 文字以上の `q` | 先頭の 100 文字で探す。検索の欄にも 100 文字 |

どの行も、応答に `Fatal error`・`Warning`・`SQL syntax` が無く、システムログ（`php evo.php log:search "SQL" --level=error --limit=5`）に新しいエラーが無い。

### 取得の範囲（M1）

DB の一般ログを表に取り（`docker exec evo-validate-2090-db mariadb -uroot -ppassword -e "SET GLOBAL log_output='TABLE'; SET GLOBAL general_log=1"`）、a=140 を `page=2&category=<A>&q=a` で開いて `SELECT argument FROM mysql.general_log WHERE argument LIKE '%site_%' OR argument LIKE '%categories%'` を読み、`general_log=0` に戻す。期待: `site_htmlsnippets` の `COUNT` が 1 回と、`LIMIT 20,20` 付きの SELECT が 1 回。`site_templates`・`site_tmplvars`・`site_snippets`・`site_plugins`・`site_modules` の一覧の SELECT が無い（どの要求でも出る本体の `SELECT * FROM modx_site_snippets` は除く。#2089 の Surprises）。カテゴリーの選択肢の `categories` と `site_htmlsnippets` の `GROUP BY category` は出てよい。a=138・139・141・142 も同じく、その種類の表だけ。

### 権限（開く・作成・削除の列。M1・M2）

| 利用者 | a=138 | a=139 | a=140 | a=141 | a=142 |
| --- | --- | --- | --- | --- | --- |
| `admin` | 開く・削除の列あり | 同左 | 同左 | 同左 | 同左（実行順のボタンあり） |
| `u_tpl` | 開く・削除の列あり | 開く・削除の列あり | エラー 3 | エラー 3 | エラー 3 |
| `u_chunk_ro` | エラー 3 | エラー 3 | 開く・「チャンクを作成」なし・削除の列なし | エラー 3 | エラー 3 |
| `u_snip_nodel` | エラー 3 | エラー 3 | エラー 3 | 開く・削除の列なし | エラー 3 |
| `u_plugin` | エラー 3 | エラー 3 | エラー 3 | エラー 3 | 開く・削除の列あり |
| `u_nogroup` | 開く・削除の列あり | 同左 | 同左 | 同左 | 同左 |
| `u_none` | エラー 3 | エラー 3 | エラー 3 | エラー 3 | エラー 3 |
| `editor` | `roles.txt` の権限のとおり | 同左 | 同左 | 同左 | 同左 |

開けるかと「〜を作成」・実行順のボタンは、`main.json` と同じ。`u_nogroup` と、`G1` に入っている利用者で、同じ権限なら同じ表になる（ユーザーグループは一覧に影響しない）。グローバル設定の `use_udperms` を 1 にしても、この表は変わらない。

直接の要求（`admin` 以外。トークンは画面の `<meta name="csrf-token">` から取り、`page.request.post()` で送る）:

| 要求 | 期待 |
| --- | --- |
| `u_snip_nodel` が `POST index.php?a=25&id=<スニペット>` | エラー 3。行は残る |
| `u_chunk_ro` が `POST index.php?a=80&id=<チャンク>` | エラー 3。行は残る |
| `u_tpl` が `POST index.php?a=104&id=<プラグイン>` | エラー 3。行は残る |
| `admin` が `GET index.php?a=80&id=<チャンク>` | 405。行は残る |
| `admin` が トークン無しで `POST index.php?a=80&id=<チャンク>` | 403。行は残る |
| `admin` が `POST index.php?a=80`（id なし）・`id=abc` | エラー 2 |

### 削除（M2。5 種類それぞれ、`admin`）

| 操作 | 期待 |
| --- | --- |
| 削除のリンクを押す | `EvoDialog` の確認（見出し「削除」、本文「「<名前>」を削除しますか？」、TV は「「<名前>」と、保存されている値をすべて削除しますか？」。名前に `<b>` を含むものでもタグにならない）。キャンセルでは何も起きない |
| OK | 行が消え、同じ一覧に戻る。`q`・`category`・`orderby`・`orderdir`・`page` が残る。関連の表の行も消える（TV は `site_tmplvar_contentvalues`・`site_tmplvar_templates`・`site_tmplvar_access`、テンプレートは `site_tmplvar_templates`、プラグインは `site_plugin_events`）。削除の前後のイベント（`OnBefore…FormDelete`・`On…FormDelete`）が 1 回ずつ動く（テスト用のプラグインでシステムログに書いて確かめる） |
| プラグインを消す | 管理画面ごと読み直され（`refresh=reload`）、一覧の状態は残る |
| 使用中のテンプレート・既定のテンプレート | 今と同じ文で止まり、行は残る（`main.json` と同じ本文） |
| 値のある TV | 今と同じ確認の画面。「削除」で消えて、一覧の状態のまま一覧に戻る。キャンセルは編集画面（今と同じ） |
| ほかの利用者（`u_nogroup`）がそのチャンクの編集画面を開いているあいだに、`admin` が一覧から消す | エラー 5（「u_nogroup さんが チャンク を編集中です。」）。行は残る。`u_nogroup` が画面を閉じたあと（`active_users` の行が消えたあと）は消せる |
| 同じ利用者が別のタブで編集画面を開いたまま、一覧から消す | 消せる（自分は除く） |

### 範囲外のページ番号（ほかの表。M2。判断 3 の影響）

`DataTablePager` を使うほかの表が、大きすぎるページ番号で最後のページを出し、範囲の中のページ番号では main と同じであることを確かめる。件数を少なくして複数ページにするため、`number_of_results` と `number_of_logs` を一時的に 3 にする（`environment.md` の「設定を変えて確かめる」。終わったら戻す）。`admin` で開く。範囲の中のページの比べる基準は、M0 の 5 で main のコードから取った `<work>/pager-main.json`。

| 表 | 開く URL（範囲外） | 期待（範囲外） | 範囲の中（`page=2`） |
| --- | --- | --- | --- |
| 子リソースの一覧（a=120） | `index.php?a=120&id=<子が 7 件以上ある文書>&page=999` | 最後のページの行。ページ送りの最後の番号に `aria-current` | main と同じ行 |
| 子リソースの一覧で、最後のページの最後の 1 件を一覧から削除（ごみ箱へ） | 削除の確認で OK | 1 つ前のページ（main は 1 ページ目） | — |
| 検索の結果を絞った子リソースの一覧 | `…&q=<語>&page=999` | 絞った結果の最後のページ。`q` は残る | main と同じ |
| ユーザー管理（a=75） | `index.php?a=75&page=999` | 最後のページ（利用者 8 人・3 件ずつで 3 ページ目） | main と同じ |
| Web ユーザー管理（a=99） | `index.php?a=99&page=999`（Web ユーザーを 4 人以上入れておく） | 最後のページ | main と同じ |
| モジュール管理（a=106） | `index.php?a=106&page=999`（モジュールを 4 つ以上） | 最後のページ。`listmode=1`（全件）では 1 ページで、ページ送りが無い（main と同じ） | main と同じ |
| 管理操作ログ（a=13） | 検索してから `page=999` を足す | 最後のページ | main と同じ |
| ログイン履歴（a=136） | `index.php?a=136&page=999` | 最後のページ | main と同じ |
| 検索（a=71） | 何件も当たる語で検索してから `page=999` を足す | 最後のページ | main と同じ |
| リソースセレクター（a=84。TV の「リソースの選択」から開く別窓） | 一覧の URL に `page=999` を足す | 最後のページ | main と同じ |
| エレメントの一覧（a=138〜142） | `page=999` | 最後のページ（「不正な値・空文字」の表） | — |
| サイト側: TV の出力ウィジェット `datagrid`（ページの行数 `psize` を 2、5 行以上の値） | 文書の URL に `?tv<TV 名>_page=999` | 最後のページの行 | main と同じ |
| サイト側: `getHTMLGrid()`（検証用のスニペット `gridtest`: `return db()->getHTMLGrid('SELECT id, pagetitle FROM ' . db()->getFullTableName('site_content') . ' ORDER BY id', ['id' => 'g', 'pageSize' => 2]);` を置いた文書） | `?g_page=999` | 最後のページの行 | main と同じ |
| サイト側: 修飾子 `:datagrid(2)`（#2311。5 行以上の値） | 文書の URL に `?mdf_<TV 名>_page=999` | 最後のページの行 | main（#2312 のマージ後）と同じ |
| サイト側: 修飾子 `:datagrid`（`pageSize` 0。ページ送りなし） | `?mdf_page=999` | 全件の表。ページ送りが無い（main と同じ。この変更の影響を受けない） | — |

どの表でも、`page=0`・`page=-1`・`page=abc` は 1 ページ目（main と同じ）、0 件のときは今と同じ空の表示で、ページ送りが無い。サイト側の 3 つは、ページのキャッシュを消してから（`php evo.php cache:clear`）確かめる。応答とシステムログに PHP の警告・SQL のエラーが無い。

### 削除のあとのページ（M2。チャンク 45 件、20 件ずつ）

| 操作 | 期待 |
| --- | --- |
| 3 ページ目（5 件）の 1 件を消す | 3 ページ目（4 件） |
| 3 ページ目が 1 件だけのとき、その 1 件を消す | 2 ページ目（戻り先の URL は `page=3` のままで、一覧の pager が 2 ページ目に直す） |
| `q=header&page=1` で、当たる 1 件だけを消す | 「条件に合う…」の 0 件の表。`q` は残る |
| 1 件しか無い種類で、その 1 件を消す | 「何もありません」 |

### 編集画面からの削除（M2。今の経路が main と同じであること）

5 種類で、編集画面の削除（ブラウザの `confirm()` を受ける）の着き先が `main.json` と同じ: その種類の一覧の 1 ページ目（`index.php?a=<138〜142>`。プラグインは `&refresh=reload`）。応答の `Location` に `q`・`page` などが付かない。使用中のテンプレート・既定のテンプレート・値のある TV は、`main.json` と同じ画面。保存して閉じる・キャンセル・複製の行き先も `main.json` と同じ（この計画では変えない）。

### テーマ（M1・M3）

7 つのテーマ（`manager_theme` を `AromaHop`・`AuroraFlow`・`RevoClassic`・`RevoStyle`・`RubberWhite`・`SakuraFlow`・`SoftSlate` に替え、`php evo.php cache:clear`）で、a=140 の 2 ページ目を `q` と `category` 付きで、幅 1280px と 1024px で撮る。検索の欄（選択・入力欄・ボタンの高さがそろう）・上のページ送り（右寄せ、狭いと下に回り込む）・表・下のページ送り・薄く出る行・並べ替えの印が崩れない。RevoStyle は凍結のテーマなので、崩れが無いことだけを見る。M2 のあとに、削除の確認の `EvoDialog` を 1 テーマで撮る。

### Issue の完了条件との対応

- 5 種類すべてで検索・絞り込み・ソート・ページ移動ができる → 「表と検索」「不正な値・空文字」。
- 絞り込みやページ移動で不要な種類・全件を取得しない → 「取得の範囲」。
- 一覧から削除でき、権限のない操作や不正なリクエストは拒否される → 「削除」「削除のあとのページ」「権限」の直接の要求。削除のあとのページの決まりを変えたことで、ほかの表が壊れていないこと → 「範囲外のページ番号（ほかの表）」。
- 既存の作成・編集・保存・削除の導線、種類固有の表示を維持する → 「編集画面からの削除」「権限」の作成・実行順のボタン、「表と検索」の無効・非公開。
- 管理者・制限付きロール、データなし・複数ページ、各テーマで動作を確認する → 「権限」「表と検索」のスニペット 0 件とチャンクのページ送り、「テーマ」。

## Idempotence and Recovery

- PR 1 と PR 2 は別のブランチなので、M2 で詰まっても PR 1 はそのまま出せる。
- 検証環境の DB は `<work>/db-main.sql` を戻せば M0 の直後に戻る（`docker exec -i evo-validate-2090-db mariadb -uuser -ppassword evodb < <work>/db-main.sql`。利用者と足したデータを含む）。削除の確かめは何度でもやり直せる。
- ほかの表の確かめで `number_of_results`・`number_of_logs` を 3 にしたら、終わったあと元の値に戻す（`REPLACE INTO modx_system_settings …` のあと `php evo.php cache:clear`）。
- 編集中の確かめのあと `active_users` に行が残ったら、`DELETE FROM modx_active_users WHERE internalKey=<u_nogroup の id>` で消す。
- 途中で止めるときは、Progress と Decision Log を更新し、どの手順まで済んだかを書く。ブランチを切り替えたあとは数秒待つ（OPcache が古いコードを返すことがある）。
- 実装と検証が済んだら、完了を告げて本人の確認を待つ。アーカイブなどの完了処理は、`.agent/PLANS.md` の「完了処理プロトコル」に従い、Issue が閉じて本人の確認が取れてから行う。

## Artifacts and Notes

- Issue: #2090
- ブランチ: `feat/2090-element-list-table`（`gh issue develop` で Issue に紐づけ済み。計画の記録と最後の PR に使う。PR 1 は紐づけないブランチ `feat/2090-element-table-search` から出す）
- 先行: #2089（閉じている。計画は `.agent/plans/archive/2026-12-18-element-type-screens.md`）。後続: #2091（最終更新日時。この計画の `EvoElementList` の列と並べ替えのキーに足す）。
- 関連: #1513（エレメントの本文の検索。`EvoElementTypes` の定義と `inactive` を使う。本文の列はそちらで 1 か所にする）、#1911（使われていないエレメント）、#1622・#1624（削除・保存の共通化。閉じている）、#1743（ロックの廃止。閉じている）。
- マイルストーン: 未決（1.4 を推奨。Decision Log）。
- PR 1: #2316、PR 2: #2318（どちらも 2026-12-19 に main へマージ済み）。
- ブランチ: `feat/2090-element-table-search`（PR 1。Issue に紐づけない）、`feat/2090-element-list-table`（PR 2。Issue に紐づけ済み。この計画のコミットがある）。
- 主なファイル: `manager/includes/element_types.class.inc.php`、`manager/includes/element_list.class.inc.php`、`manager/actions/element/element_list.static.php`、`manager/processors/element/delete_element.processor.php`、`manager/processors/tmplvars/delete_tmplvars.processor.php`、`manager/includes/controls/data_table.class.php`、`manager/media/style/common/shell.css`、`manager/includes/lang/ja.php`・`en.php`、`tests/Unit/ElementTypesTest.php`、`tests/Unit/ElementListTest.php`（新規）、`tests/Unit/DataTablePagerTest.php`（新規）、`.github/validation/smoke.js`、`assets/docs/data-table.md`・`permissions.md`・`method-index.md`・`deprecations.md`。
- 想定するコミットの単位:
    - M1: `feat(element): エレメントの一覧を表にし、検索・絞り込み・並べ替え・ページ送りを足す`（`element_types`・`element_list`・`element_list.static.php`・`shell.css`・言語ファイル）／`test(element): 一覧の並べ替えの許可リストと定義の形を確かめる`（`tests/`）／`test(validation): スモークテストにエレメントの一覧の不正な引数を足す`／`docs: エレメントの一覧の状態の読み方を表の部品の資料に足す`
    - M2: `feat(element): エレメントの一覧から削除できるようにする`（`element_list`・`delete_element`・`delete_tmplvars`・`element_types`）／`fix(element): ほかの利用者が編集中のエレメントを削除しない`（`delete_element`）／`feat(data-table): 大きすぎるページ番号は最後のページを出す`（`data_table.class.php`・`tests/`）
    - M3: `test(validation): スモークテストに一覧からの削除を足す`／`docs: エレメントの一覧からの削除を権限の資料に反映する`

## Interfaces and Dependencies

- 足すもの: `EvoElementList::KEYWORD_MAX_LENGTH`・`filters()`・`sortColumns()`・`orderBy()`・`links()`・`count()`・`rows()`（引数が変わる）・`columns()`・`returnParams()`・`returnUrl()`、定義のキー `inactive`（`dim` の改名と `label`）・`list.confirm_delete`、URL の引数 `q`・`category`・`page`・`orderby`・`orderdir`（a=138〜142）、言語キー 6 つ（`element_list_*`。Decision Log の表）。
- 無くなるもの: `EvoElementList::renderType()`、`EvoElementTypes::deletedUrl()`、定義のキー `dim`・`list.show_id`、一覧の `ul` の入れ子の HTML（中身は `DataTable` の表。外側の `[data-element-list="<種類>"]` は残る）。
- 変わるもの: `list.order` の形（文字列 → `field`・`label`）、削除の処理の戻り先（状態を引き継ぐ）と編集中の確かめ、テンプレートの一覧の説明の文、`DataTablePager` の大きすぎるページ番号の扱い（1 ページ目 → 最後のページ。管理画面とサイト側の全部の表）。
- 変えないもの: 画面の番号と入口の権限（`ROUTE_OPERATIONS`）、メニュー・ダッシュボード（`entrances()`）、新規・編集・保存・複製の画面と処理、削除の処理の番号・権限・イベント・関連の表・キャッシュの削除、カテゴリー一覧（a=143）、モジュール管理（a=106）、DB のスキーマ。
- DocumentParser（`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()`）には影響しない。管理画面の一覧と削除の処理だけを変える。キャッシュは、削除の処理が今と同じく `evo()->clearCache()` する。
- 外部への影響: 一覧の中の HTML（`ul` → `table`）は 1.4 で新しく作った画面のもので、1.3 系には無い。サイト側の表（TV の出力ウィジェット `datagrid`・`getHTMLGrid()`。件数を書いた修飾子 `:datagrid(20)`。件数なしの `:datagrid` はページ送りが無いので変わらない）で、大きすぎるページ番号（`<id>_page`）の URL が、1 ページ目でなく最後のページを出す。ページのキャッシュは引数ごとに別なので、古いキャッシュは次の更新まで前の中身のまま。`deprecations.md` に書く。
