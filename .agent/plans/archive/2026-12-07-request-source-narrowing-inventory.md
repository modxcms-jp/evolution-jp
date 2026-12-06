# 受け取り元の判定表（Issue #1070）

ExecPlan `.agent/plans/archive/2026-12-07-request-source-narrowing.md` の M0 で作った表。GET と POST の両方を読む呼び出し（`anyv()`・`request_*var()`・`abort_if_invalid_id()`）を 1 つずつ、値が実際に届く場所で判定した。各段階（M2〜M7）の PR は、この表の該当の行を写す。

- 基準のコミット: 7504536139d06465ea9a2a3eabe81e468363525a（origin/main、2026-12-05）。2026-12-06 に #1844（#2099・#2100）などが main に入り、下書きの画面（M3-04・M3-06）の呼び出しが 4 つ減ったので、その行と件数だけ合わせた（インストーラの `action` は選択肢が増えただけで、行は同じ）
- 対象: 64 ファイル・213 か所（ExecPlan の Concrete Steps 2 の grep。コメントの行を除く）と、grep が除いている `manager/includes/helpers.php` の中の 2 か所（M2-26）。計 211 か所・127 行（2026-12-06 の取り込みのあと）

## 表の読み方

- 1 行は「ファイル・キー・今の書き方」の組。同じファイルの同じキーはまとめ、行番号を並べる（`479×2` は 1 行に 2 回）。「数」は呼び出しの数。
- 送り手の「クエリ」は URL の `?key=value`（`$_GET`）、「本文」はフォームや `fetch` の本文（`$_POST`）。POST のリクエストでも、送り先の URL に付いた値はクエリ。
- 判定: get / post / any / `manager()->action` / 呼び出し側へ移す。any の理由は ExecPlan の Decision Log の K1〜K5。
- 外部: ● は、絞ったあと、外部の拡張（モジュール・プラグイン・サイトのスクリプト）が本来と違う場所で値を送っていると読まれなくなる行（PR に `仕様変更` と送り方を書く）。ー は、送り手が本体・同梱の画面だけの行と、絞らない行。
- 済: 書き換えた段階の PR 番号を書く。

## 件数

| 段階 | ファイル | 行 | 数 | get | post | any | `manager()->action` | 呼び出し側へ移す | ● の行 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M2 | 14（＋コメントだけの 1、＋helpers.php） | 26 | 37 | 14 | 3 | 18 | 2 | 0 | 1 |
| M3 | 7 | 13 | 62 | 4 | 0 | 58 | 0 | 0 | 0 |
| M4 | 14 | 27 | 33 | 13 | 4 | 1 | 15 | 0 | 0 |
| M5 | 13 | 34 | 40 | 14 | 20 | 6 | 0 | 0 | 30 |
| M6 | 3 | 6 | 15 | 2 | 9 | 3 | 0 | 1 | 3 |
| M7 | 13 | 21 | 24 | 7 | 2 | 15 | 0 | 0 | 1 |
| 計 | 64（＋2） | 127 | 211 | 54 | 38 | 101 | 17 | 1 | 35 |

any の 101 か所の内訳: K1 5、K2 81（うち文書の編集画面の `id`・`pid`・`newtemplate` が 66。M3 の 56 と、同じ値を読む M2 の 4・M7 の 6）、K3 4（M5-04 の 3 を含む）、K4 8、K5 3。

公開側（`DocumentParser::executeParser()` を通り、`sanitize_gpc` が働くリクエスト）で post に絞る行は無い。公開側で絞るのは get だけ（M2-15・M2-18・M7-13・M7-17〜20）で、無害化の有無は変わらない。post に絞る行はすべて管理画面・ログインの処理・ファイルブラウザの API で、どれも `sanitizeVars()` を通らない（`anyv()` も無害化していない）ので、絞っても値は変わらない。

## 要相談（2026-12-06 にメインが決めた。ExecPlan の Decision Log）

1. M2-14 `ManagerAPI::isAllowed()` の `pid`。Decision Log は「呼び出し側へ移す」だが、本体に呼び出し元が無くなっていた（`grep -rn "isAllowed(" manager assets install` は定義の 1 行だけ。`assets/docs/permissions.md` は「外部のコードが使うことがあるので残している」）。移す先が無い。
   - a. そのまま残し、`any_intvar('pid')` に改名するだけ（外部のコードの動きは変わらない。汎用の API がリクエストを読む形と any が 1 行残る）
   - b. `isAllowed($id, $pid = 0)` にしてリクエストを読まない（外部のコードが `isAllowed(0)` と呼んで `pid` の判定を当てにしていると、黙って「許可」に変わる）
   - c. メソッドごと消す（外部のコードが呼ぶと Fatal error。`assets/docs/deprecations.md` に載せる）
2. M5-04 完全な削除（`a=64`）の `id`。送り手はクエリだけなので get と判定したが、この処理は「`id` が無ければゴミ箱の全件を消す」。絞ると、本文に `id` を置いた要求は 1 件ではなく全件の削除に進む（今の画面は必ずクエリで送る。権限 `empty_trash` と CSRF トークンは要る）。
   - a. get に絞るだけ（V2 の期待が「全件の削除」になる）
   - b. 対象の広さを決める値なので、K3 に準じて any に残す
   - c. get に絞り、本文に `id` があれば止める（守りを 1 つ足す）
3. M6-05 ファイルブラウザの書く操作の `folder`。Decision Log（メイン）のとおり post と判定したが、`folder` が無いときの既定は `''`（ルートのフォルダ）なので、クエリで `folder` を送る外部の要求は、名前が同じファイルをルートで削除・改名・上書きしうる（今の JS は必ず本文で送る）。決定どおり絞るか、K5 として any に残すか。

## 送り手が本体に無いまま get と判定した行

次の 3 行は、送ってくる側が本体・同梱のコードに無い。入口が URL に限られることを根拠に get とした（根拠は各行の「送り手」）。メインで any に戻してよい。

- M2-15 自動ログイン（`token_auth()`）の `rememberme`
- M2-21 ツリーの `dt`
- M7-13 Ditto の JSON 形式の `jsonp`

## M2 入口と共通の処理

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M2-01 | `manager/index.php` | 66, 68, 69 | `a` | `request_intvar` ×1、`anyv` ×2 | 3 | クエリ: リンクと `EvoShell.go()` の `index.php?a=…`（例 `manager/frames/tree.php:296`）。本文: フォームの hidden の `a`（例 `manager/actions/document/mutate_content/_template.tpl:12`、`manager/actions/permission/access_permissions.inc.php:43`、`manager/includes/helpers.php:328`） | any | K1 | ー | M2 |
| M2-02 | `manager/index.php` | 81 | `manager_safe_mode_redirect` | `anyv` | 1 | 本文: セーフモードの切り替えのフォームの hidden（`manager/includes/helpers.php:331`。`method="post"`、`action` は `index.php` でクエリ無し） | post | | ー | M2 |
| M2-03 | `manager/index.php` | 416, 489 | `f` | `request_strvar` ×1、`anyv` ×1 | 2 | クエリ: ツリー・メニューの再取得（`manager/media/script/shell.js:967, 976`）、ノードの取得（`manager/media/script/tree.js:65` ほかの `loadTreeRequest()`、`manager/frames/tree.php:254`）。本文: セーフモードのフォームの hidden の `f=menu`（`manager/includes/helpers.php:329`。切り替えが通らなかったときに `case 1` がこの値でトップへ転送する） | any | K2 | ー | M2 |
| M2-04 | `manager/index.php` | 501 | `ajaxa` | `anyv` | 1 | クエリ: `Evo.fetch('index.php?a=1&ajaxa=16…')`（`manager/actions/element/mutate_templates.dynamic.php:298-303`。GET） | get | | ー | M2 |
| M2-05 | `manager/ajax.php` | 9 | `ajaxa` | `request_intvar` | 1 | M2-04 と同じ | get | | ー | M2 |
| M2-06 | `manager/includes/accesscontrol.inc.php` | 103 | `id` | `request_intvar` | 1 | どの画面の要求でも読む（アクティブユーザーの記録）。クエリの `id`（リンク）も本文の `id`（保存のフォームの hidden）もある | any | K1 | ー | M2 |
| M2-07 | `manager/includes/accesscontrol-not-mgr.inc.php` | 19 | `a` | `anyv` | 1 | クエリ: `is_get()` のときだけ読む（本文は無い）。ログイン後に戻る画面を、クエリから決める | get | | ー | M2 |
| M2-08 | `manager/includes/csrf_token.php` | 284 | 一覧のパラメータ（今は `a=113` の `op`） | `anyv($param)` | 1 | 守りの判定。処理（M4-08）は本文の `op` を読む。判定は処理より広く読む | any | K3 | ー | M2 |
| M2-09 | `manager/includes/manager.lockout.inc.php` | 6 | `a` | `request_intvar` | 1 | `manager/index.php:128` が、`manager()->action` を決めたあとで読み込む | `manager()->action` | `(int) manager()->action === 8` は、今と同じく `a=8` を指定したときだけ真 | ー | M2 |
| M2-10 | `manager/includes/log.class.inc.php` | 32 | `a` | `request_intvar` | 1 | `$action` を渡さない呼び出しは `manager/index.php:869`、`manager/processors/export_site.processor.php:135`、`assets/modules/docmanager/classes/dm_backend.class.php:943-976`。どれも `manager/index.php` が `a` を決めたあと | `manager()->action` | 画面に入るのは `a` を指定したときだけなので同じ値。公開側から引数なしで呼ぶ外部のコードは、公開側の URL の `a` ではなく 0 を記録するようになる | ー | M2 |
| M2-11 | `manager/includes/log.class.inc.php` | 33 | `id` | `request_textvar` | 1 | M2-10 と同じ呼び出し。どの画面でも読む | any | K1 | ー | M2 |
| M2-12 | `manager/includes/form_flow.class.inc.php` | 124 | `after_save` | `request_choicevar` | 1 | クエリ: 保存後の戻りと入力エラーの差し戻し（同ファイル `afterSaveUrl()` :205、`formUrl()` :240、`manager/processors/document/save_draft_content.processor.php:102`）。本文: 編集フォームの `<select name="after_save">`（`manager/actions/document/mutate_content/action_buttons.php:92`、`manager/actions/element/mutate_htmlsnippet.dynamic.php:122`）を、テンプレート・エディターの切り替えで画面自身へ送るとき | any | K2 | ー | M2 |
| M2-13 | `manager/includes/extenders/ex_managerapi.php` | 762, 763 | `id`（`openElementForm()`） | `abort_if_invalid_id('id', true)` ×1、`request_intvar` ×1 | 2 | クエリ: エレメントの編集画面へのリンクと保存後の戻り（`EvoFormFlow::afterSaveUrl()`）。本文: チャンクのエディターの切り替え `changeRTE()`（`manager/actions/element/mutate_htmlsnippet.dynamic.php:65-68` が hidden の `a` を 78 にして `index.php` へ POST。`id` は hidden :108） | any | K2。6 種類のエレメントが同じ関数を通り、本文で届くのはチャンクだけ | ー | M2 |
| M2-14 | `manager/includes/extenders/ex_managerapi.php` | 1764, 1769 | `pid`（`isAllowed()`） | `anyv` ×1、`request_intvar` ×1 | 2 | 本体に呼び出し元が無い（定義だけ）。値は文書の編集画面の `pid`（M3-02 と同じ送り手） | any | K2（要相談 1 は a に決定） | ー | M2 |
| M2-15 | `manager/includes/document.parser.class.inc.php` | 1332, 1340 | `rememberme`（`token_auth()`） | `request_strvar` ×2 | 2 | 本体に送り手は無い（自動ログインの URL はサイトの運用者が作る）。同じ関数が `auth_token` を `get_strvar()` で読む（:1268）ので、入口は URL | get | 公開側でも get なので無害化は変わらない | ● | M2 |
| M2-16 | `manager/includes/document.parser.class.inc.php` | 3714 | `[[$_REQUEST…]]` のタグの全体 | `anyv()` | 1 | サイトのテンプレート | any | K4（変えない） | ー | M2 |
| M2-17 | `manager/includes/document.parser.class.inc.php` | 6436 | `baseTime` | `anyv` | 1 | 公開している仕様（:6423「GET・POST の baseTime」） | any | K4 | ー | M2 |
| M2-18 | `manager/includes/traits/document.parser.subparser.trait.php` | 756 | `err` | `request_uintvar` | 1 | クエリ: `sendRedirect()` 自身が転送先の URL に付ける（:764-770） | get | 公開側でも get なので無害化は変わらない | ー | M2 |
| M2-19 | `manager/includes/traits/document.parser.subparser.trait.php` | 1280, 1281 | `pid`（TV の `@INHERIT`） | `anyv` ×2 | 2 | 文書の新規の画面（M3-02 と同じ送り手） | any | K2 | ー | M2 |
| M2-20 | `manager/frames/tree.php` | 6×2 | 全体（イベント `OnManagerTreeInit`・`OnManagerTreePrerender`・`OnManagerTreeRender` に渡す） | `anyv()` ×2 | 2 | クエリ: ツリーの再取得 `reloadPartial('index.php?a=1&f=tree')`（`manager/media/script/shell.js:967`。`fetch` の GET）。画面全体の描画（`manager/actions/header.inc.php:219` が読み込む。値はその画面の URL のクエリ） | get | 部分読み込みは GET。画面全体の描画では、その画面の URL のクエリを渡す。画面全体へ POST した要求（同梱の画面からはログアウトの `a=8` だけ）では、本文の値が配列から外れる | ー | M2 |
| M2-21 | `manager/frames/tree.php` | 452 | `dt` | `request_strvar` | 1 | 送り手なし（ツリーの取得の URL に `dt` は付かない。hidden に出した値を `manager/media/script/tree.js:513` が読んでノードの取得へ渡すだけ）。ツリーの入口（M2-20）は部分読み込みの GET と画面全体の描画で、どちらも `dt` を送らない | get | | ー | M2 |
| M2-22 | `manager/frames/nodes.php` | 32, 33 | `tree_sortby` | `request_strvar` ×2 | 2 | クエリ: `loadTreeRequest()`（`manager/media/script/tree.js:517-526`。`fetch` の GET） | get | | ー | M2 |
| M2-23 | `manager/frames/nodes.php` | 36, 37 | `tree_sortdir` | `request_strvar` ×2 | 2 | M2-22 と同じ | get | | ー | M2 |
| M2-24 | `manager/frames/nodes.php` | 41 | `tree_trash_open` | `request_boolvar` | 1 | クエリ: `loadTreeRequest()`（`manager/media/script/tree.js:567-574`） | get | | ー | M2 |
| M2-25 | `manager/actions/header.inc.php` | 187 | `quickmanager` | `anyv` | 1 | クエリ: QuickManager のリンク（`assets/plugins/qm/inc/on_web_page_prerender.php:34, 50, 113`）。本文: 編集フォームの hidden（`assets/plugins/qm/inc/on_doc_form_prerender.php:110`）を、テンプレートの切り替えや保存のエラー表示で POST するとき | any | K2 | ー | M2 |
| M2-26 | `manager/includes/helpers.php`（grep の外） | 285, 286 | `a`・`f`（`manager_is_safe_mode_request()`） | `anyv` ×2 | 2 | 本文: セーフモードのフォームの hidden（同ファイル :328-329）。同じ判定が `postv('manager_safe_mode')` を読む | post | 自分のフォームかどうかの判定で、3 つの値を同じ本文から読む。絞ると切り替えが起きにくくなる側 | ー | M2 |
| M2-27 | `manager/includes/cli/commands/export-site.php` | 97 | （コメント） | — | 0 | コメントの中の `request_intvar('a')` | コメントを `manager()->action` に書き直す | | ー | M2 |
| M2-28 | `manager/includes/helpers.php`（grep の外。#2101 で足された） | 307 | `a`（`manager_is_logout_without_plugins_request()`） | `anyv` | 1 | 本文: エラーの案内のログアウトのボタン（同ファイル `manager_error_guide_html()` が `manager_error_post_button_html()` で、`a=8`・`manager_logout_without_plugins=1` をクエリの無い `index.php` へ本文で POST）。同じ判定が `postv('manager_logout_without_plugins')` を読む | post | 自分のボタンかどうかの判定で、2 つの値を同じ本文から読む（M2-26 と同じ）。絞るとプラグインを止める要求になりにくくなる側 | ー | M2 |

## M3 文書の画面

文書の編集画面（`a=27`・`a=4`・`a=72`、下書きの `a=131`・`a=132`）の `id`・`pid`・`newtemplate` の送り手（M3-01〜09 で共通。2 回目からは `_template.tpl`・`jscripts.tpl` とファイル名だけで書く）:

- `id`: クエリは、リンク `index.php?a=27&id=…`（`manager/frames/tree.php:296, 506`、`manager/actions/document/resources_list.static.php:203`）、下書きの `a=131`・`a=132`（`manager/frames/tree.php:510, 514`、`manager/media/style/common/jscripts.tpl:44, 47`）、入力エラーの戻り（`manager/includes/extenders/ex_managerapi.php:237-246` の `formReturnUrl()`）。本文は、フォーム（`manager/actions/document/mutate_content/_template.tpl:2-17`。`method="post"`、`action="index.php"`）の hidden（:13）で、テンプレート・エディターの切り替え（`manager/media/style/common/jscripts.tpl:416-436` が hidden の `a` を画面の番号にして送る）と ManagerManager（`assets/plugins/managermanager/widgets/mm_default/mm_default.php:37-45`）が送る。
- `pid`: クエリは `index.php?a=4&pid=…`・`a=72&pid=…`（`manager/frames/tree.php:518, 526`、`manager/actions/document/resources_list.static.php:374-375`、`manager/media/script/document-actions.js:230`、`assets/plugins/qm/inc/on_web_page_prerender.php:50`）。本文は同じフォームの hidden（`_template.tpl:17`）。
- `newtemplate`: クエリは入力エラーの戻りの `&newtemplate=…`（`manager/includes/extenders/ex_managerapi.php:245`）。本文は同じフォームの hidden（`_template.tpl:16`）に `setMutateValue('newtemplate', …)`（`jscripts.tpl:422, 433`）が入れる。

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M3-01 | `manager/actions/document/mutate_content.dynamic.php` | 16, 17, 18, 25, 26, 32, 34, 47, 58, 67, 81, 93, 97, 112, 136 | `id` | `request_intvar` ×15 | 15 | 上の `id` | any | K2 | ー | M3 |
| M3-02 | `manager/actions/document/mutate_content.dynamic.php` | 28, 132 | `pid` | `request_intvar` ×2 | 2 | 上の `pid` | any | K2 | ー | M3 |
| M3-03 | `manager/actions/document/mutate_content.dynamic.php` | 28, 42, 43 | `newtemplate` | `request_intvar` ×3 | 3 | 上の `newtemplate` | any | K2 | ー | M3 |
| M3-04 | `manager/actions/document/mutate_draft.dynamic.php` | 16, 17, 18, 25, 26, 32, 34, 41, 43, 46, 61, 75, 86, 110 | `id` | `request_intvar` ×14 | 14 | 上の `id` | any | K2 | ー | M3 |
| M3-05 | `manager/actions/document/mutate_draft.dynamic.php` | 28, 106 | `pid` | `request_intvar` ×2 | 2 | 上の `pid` | any | K2 | ー | M3 |
| M3-06 | `manager/actions/document/mutate_draft.dynamic.php` | 28 | `newtemplate` | `request_intvar` ×1 | 1 | 上の `newtemplate` | any | K2 | ー | M3 |
| M3-07 | `manager/actions/document/mutate_content/functions.php` | 162, 511, 637, 642 | `id` | `request_intvar` ×3、`abort_if_invalid_id(anyv('id'), true)` ×1（:511） | 4 | 上の `id` | any | K2 | ー | M3 |
| M3-08 | `manager/actions/document/mutate_content/functions.php` | 191, 192, 371, 467, 478, 487, 538, 539, 642, 643, 698, 816 | `pid` | `request_intvar` ×12 | 12 | 上の `pid` | any | K2 | ー | M3 |
| M3-09 | `manager/actions/document/mutate_content/fields.php` | 404, 478×2 | `id` | `request_intvar` ×3 | 3 | 上の `id` | any | K2 | ー | M3 |
| M3-10 | `manager/actions/document/move_document.dynamic.php` | 12, 13 | `id` | `anyv` ×1、`request_intvar` ×1 | 2 | クエリ: リンク `index.php?a=51&id=…`（`manager/frames/tree.php:522`、`manager/media/style/common/jscripts.tpl:67`、`manager/media/script/document-actions.js:177, 225-227`）と、移動を断ったあとの戻り（`manager/processors/document/move_document.processor.php:222, 228`） | get | 絞ったあと、本文の `id` は無いものとして `batch` を見る（無ければエラー 2） | ー | M3 |
| M3-11 | `manager/actions/document/move_document.dynamic.php` | 14, 15 | `batch` | `anyv` ×2 | 2 | 本文: 一覧のフォーム（`manager/actions/document/resources_list.static.php:385`。`method="post"`）のチェックボックス（:209）を、ボタンの `formaction="index.php?a=51"`（:285 前後）で送る。クエリ: 移動を断ったあとの戻り `index.php?a=51&batch[]=…`（`manager/processors/document/move_document.processor.php:224-228`） | any | K2 | ー | M3 |
| M3-12 | `manager/actions/document/parent_picker.dynamic.php` | 23 | `id` | `request_idsvar` | 1 | クエリ: `EvoShell.openPicker('index.php?a=135&id=…')`（`manager/media/style/common/jscripts.tpl:558`、`manager/media/script/move-document.js:67`）と、検索の `fetch`（同ファイル :34, 174） | get | | ー | M3 |
| M3-13 | `manager/actions/document/document_data.static.php` | 14 | `id` | `request_intvar` | 1 | クエリ: リンク `index.php?a=3&id=…`（`manager/frames/tree.php:292, 502` ほか）と、保存・公開のあとの転送（`manager/processors/document/save_draft_content.processor.php:112` ほか）。この画面へ送るフォームは無い | get | | ー | M3 |

## M4 エレメントとユーザー・権限の画面

エレメントの編集画面の `id` は、`ManagerAPI::openElementForm()`（M2-13）が読む。画面のファイルに残るのは `a` の読み直しだけ。

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M4-01 | `manager/actions/element/mutate_htmlsnippet.dynamic.php` | 128 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-02 | `manager/actions/element/mutate_module.dynamic.php` | 136, 308, 310 | `a` | `request_intvar` ×3 | 3 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-03 | `manager/actions/element/mutate_plugin.dynamic.php` | 254 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-04 | `manager/actions/element/mutate_snippet.dynamic.php` | 82 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-05 | `manager/actions/element/mutate_templates.dynamic.php` | 55, 202 | `a` | `request_intvar` ×2 | 2 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-06 | `manager/actions/element/mutate_tmplvars.dynamic.php` | 300, 530 | `a` | `request_intvar` ×2 | 2 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-07 | `manager/actions/element/mutate_module_resources.dynamic.php` | 11 | `id` | `request_intvar` | 1 | クエリ: `EvoShell.go("index.php?id=…&a=113")`（`manager/actions/element/mutate_module.dynamic.php:61`）。本文: 画面自身へ送るフォーム（同ファイル :173-178）の hidden | any | K2 | ー | M4 |
| M4-08 | `manager/actions/element/mutate_module_resources.dynamic.php` | 35 | `op` | `request_choicevar` | 1 | 本文: hidden の `op`（:175）に `removeDependencies()`（:117）・`setResource()`（:148）が入れて送る | post | 守りの判定（M2-08）は any のまま、処理より広く読む | ー | M4 |
| M4-09 | `manager/actions/element/mutate_module_resources.dynamic.php` | 38 | `type` | `request_choicevar` | 1 | 本文: hidden（:176） | post | | ー | M4 |
| M4-10 | `manager/actions/element/mutate_module_resources.dynamic.php` | 37 | `newids` | `request_idsvar` | 1 | 本文: hidden（:177） | post | | ー | M4 |
| M4-11 | `manager/actions/element/mutate_module_resources.dynamic.php` | 57 | `depid` | `request_idsvar` | 1 | 本文: チェックボックス `name="depid[]"`（:221） | post | | ー | M4 |
| M4-12 | `manager/actions/element/mutate_template_tv_rank.dynamic.php` | 10 | `id` | `request_intvar` | 1 | クエリ: リンク（`manager/actions/element/mutate_templates.dynamic.php:260`）と、並べ替えのフォームの `action="index.php?a=117&id=…"`（同ファイル :146。POST でも `id` はクエリ） | get | | ー | M4 |
| M4-13 | `manager/actions/element/ajax/mutate_templates.php` | 6, 7 | `id` | `request_intvar` ×2 | 2 | クエリ: `Evo.fetch()`（`manager/actions/element/mutate_templates.dynamic.php:298-303`） | get | | ー | M4 |
| M4-14 | `manager/actions/element/resource_selector.static.php` | 23 | `callback` | `request_strvar` | 1 | クエリ: `window.open("index.php?a=84&select=…&type=…&callback=…")`（`manager/actions/element/mutate_module_resources.dynamic.php:158`）、画面自身への `method="get"` のフォーム（同ファイル :188、hidden :195）、ページ送りのリンク（:246） | get | | ー | M4 |
| M4-15 | `manager/actions/element/resource_selector.static.php` | 29 | `type` | `request_choicevar` | 1 | M4-14 と同じ（hidden :193） | get | | ー | M4 |
| M4-16 | `manager/actions/element/resource_selector.static.php` | 32 | `select` | `request_choicevar` | 1 | M4-14 と同じ（hidden :194） | get | | ー | M4 |
| M4-17 | `manager/actions/element/resource_selector.static.php` | 35 | `search` | `request_strvar` | 1 | クエリ: `method="get"` のフォームの入力欄と、ページ送りのリンク（:248） | get | | ー | M4 |
| M4-18 | `manager/actions/element/resource_selector.static.php` | 189 | `id` | `request_intvar` | 1 | クエリ: `method="get"` のフォームの hidden に出し直すだけ（開く URL に `id` は無い） | get | | ー | M4 |
| M4-19 | `manager/actions/element/resource_selector.static.php` | 190 | `a` | `request_intvar` | 1 | 振り分けと同じ値（hidden に出す） | `manager()->action` | | ー | M4 |
| M4-20 | `manager/actions/element/resource_selector.static.php` | 191, 245 | `listmode` | `request_strvar` ×1、`request_intvar` ×1 | 2 | クエリ: `method="get"` のフォームの hidden（:191。`changeListMode()` :143-148 が切り替える）と、ページ送りのリンク（:251） | get | | ー | M4 |
| M4-21 | `manager/actions/permission/mutate_user.dynamic.php` | 9 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-22 | `manager/actions/permission/mutate_user.dynamic.php` | 17 | `id` | `request_intvar` | 1 | クエリ: `EvoShell.go('index.php?a=12&id=…')`（`manager/actions/permission/user_management.static.php:65`）と保存後の戻り（`EvoFormFlow::afterSaveUrl()`・`formUrl()`）。フォーム（`manager/actions/permission/mutate_user/tpl/form.php:11`）は `action="index.php?a=32"` へ送り、画面自身へは送らない | get | | ー | M4 |
| M4-23 | `manager/actions/permission/mutate_user_pf.dynamic.php` | 5 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-24 | `manager/actions/permission/mutate_web_user.dynamic.php` | 11 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-25 | `manager/actions/permission/mutate_web_user.dynamic.php` | 31 | `id` | `request_intvar` | 1 | クエリ: `EvoShell.go('index.php?a=88&id=…')`（`manager/actions/permission/web_user_management.static.php:67`）と保存後の戻り。フォーム（同ファイル :139）は `action="index.php?a=89"` | get | | ー | M4 |
| M4-26 | `manager/actions/permission/mutate_role.dynamic.php` | 6 | `a` | `request_intvar` | 1 | 振り分けと同じ値 | `manager()->action` | | ー | M4 |
| M4-27 | `manager/actions/permission/mutate_role.dynamic.php` | 26 | `id` | `request_intvar` | 1 | クエリ: リンク `index.php?id=…&a=35`（`manager/actions/permission/role_management.static.php:54`）と保存後の戻り。フォーム（同ファイル :97）は `action="index.php?a=36"` | get | | ー | M4 |

## M5 処理

アクセス権の処理（`a=41` と `a=92`）は、同じ画面（`manager/actions/permission/access_permissions.inc.php`。表の中では `access_permissions.inc.php`）から届く。追加・名前の変更・関連づけはフォームの本文、削除・関連の解除はボタンとリンクの `data-evo-post`（クエリ）。

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M5-01 | `manager/processors/document/publish_content.processor.php` | 10 | `id` | `request_intvar` | 1 | クエリ: `EvoCsrf.post("index.php?a=61&id=…")`（`manager/frames/tree.php:565`、`manager/media/script/document-actions.js:213`） | get | | ● | M5 |
| M5-02 | `manager/processors/document/unpublish_content.processor.php` | 10 | `id` | `request_intvar` | 1 | クエリ: `EvoCsrf.post()`（`manager/frames/tree.php:571`、`manager/media/script/document-actions.js:213`） | get | | ● | M5 |
| M5-03 | `manager/processors/document/undelete_content.processor.php` | 10 | `id` | `request_intvar` | 1 | クエリ: `EvoCsrf.post()`（`manager/frames/tree.php:548`、`manager/media/style/common/jscripts.tpl:56`、`manager/media/script/document-actions.js:213`） | get | | ● | M5 |
| M5-04 | `manager/processors/document/remove_content.processor.php` | 20×2, 22 | `id` | `anyv` ×2、`request_intvar` ×1 | 3 | クエリ: `EvoCsrf.post("index.php?a=64&id=…")`（`manager/frames/tree.php:556`、`manager/media/script/document-actions.js:213`）。`id` なし（ゴミ箱を空にする）は `manager/frames/tree.php:263` | any | K3（要相談 2 は b に決定。`id` が無いと全件の削除に進むので、処理が読む場所を狭めない） | ー | M5 |
| M5-05 | `manager/processors/document/unpublish_draft_content.processor.php` | 11 | `id` | `request_intvar` | 1 | クエリ: `data-evo-post` のリンク `index.php?a=134&id=…&back=publist`（`manager/actions/report/site_schedule.static.php:165-167`） | get | | ● | M5 |
| M5-06 | `manager/processors/document/publish_draft_content.processor.php` | 12 | `id` | `request_intvar` | 1 | 本文: フォームの hidden（`manager/actions/document/publish_draft.dynamic.php:76-78`。`action="index.php"`） | post | | ● | M5 |
| M5-07 | `manager/processors/document/move_document.processor.php` | 15 | `id` | `request_strvar` | 1 | 本文: フォームの hidden（`manager/actions/document/move_document.dynamic.php:63-65`） | post | | ● | M5 |
| M5-08 | `manager/processors/document/move_document.processor.php` | 34 | `new_parent` | `request_uintvar` | 1 | 本文: 同じフォームの hidden（`manager/actions/document/move_document.dynamic.php:68`） | post | | ● | M5 |
| M5-09 | `manager/processors/document/batch_content.processor.php` | 9 | `op` | `request_choicevar` | 1 | クエリ: ボタンの `formaction="index.php?a=121&op=…"`（`manager/actions/document/resources_list.static.php:276-279`。POST でも `op` はクエリ） | get | | ● | M5 |
| M5-10 | `manager/processors/permission/access_groups.processor.php` | 21 | `operation` | `request_choicevar` | 1 | 本文: フォームの hidden（`access_permissions.inc.php:45, 86, 133, 196`）。クエリ: `data-evo-post` の `data-href`・`href`（:40, 218） | any | K2 | ー | M5 |
| M5-11 | `manager/processors/permission/access_groups.processor.php` | 23 | `newusergroup` | `request_strvar` | 1 | 本文: 入力欄（`access_permissions.inc.php:87`） | post | | ● | M5 |
| M5-12 | `manager/processors/permission/access_groups.processor.php` | 41 | `newdocgroup` | `request_strvar` | 1 | 本文: 入力欄（:134） | post | | ● | M5 |
| M5-13 | `manager/processors/permission/access_groups.processor.php` | 61 | `user_group`（`delete_user_group`） | `request_intvar` | 1 | クエリ: 削除のボタンの `data-href`（:40） | get | | ● | M5 |
| M5-14 | `manager/processors/permission/access_groups.processor.php` | 77 | `document_group`（`delete_document_group`） | `request_intvar` | 1 | クエリ: 削除のボタンの `data-href`（:40） | get | | ● | M5 |
| M5-15 | `manager/processors/permission/access_groups.processor.php` | 91, 107 | `newgroupname` | `request_strvar` ×2 | 2 | 本文: 名前の変更のフォームの入力欄（:46） | post | | ● | M5 |
| M5-16 | `manager/processors/permission/access_groups.processor.php` | 96 | `user_group`（`rename_user_group`） | `request_intvar` | 1 | 本文: 名前の変更のフォームの hidden（:44） | post | | ● | M5 |
| M5-17 | `manager/processors/permission/access_groups.processor.php` | 112 | `document_group`（`rename_document_group`） | `request_intvar` | 1 | 本文: 名前の変更のフォームの hidden（:44） | post | | ● | M5 |
| M5-18 | `manager/processors/permission/access_groups.processor.php` | 123, 124 | `user_group`・`document_group`（`add_document_group_to_user_group`） | `request_intvar` ×2 | 2 | 本文: 関連づけのフォームの select（:197-198、作るのは :26） | post | | ● | M5 |
| M5-19 | `manager/processors/permission/access_groups.processor.php` | 143 | `coupling` | `request_intvar` | 1 | クエリ: 関連の解除のリンク（:218） | get | | ● | M5 |
| M5-20 | `manager/processors/permission/web_access_groups.processor.php` | 18 | `operation` | `request_choicevar` | 1 | M5-10 と同じ | any | K2 | ー | M5 |
| M5-21 | `manager/processors/permission/web_access_groups.processor.php` | 22 | `newusergroup` | `request_strvar` | 1 | M5-11 と同じ | post | | ● | M5 |
| M5-22 | `manager/processors/permission/web_access_groups.processor.php` | 40 | `newdocgroup` | `request_strvar` | 1 | M5-12 と同じ | post | | ● | M5 |
| M5-23 | `manager/processors/permission/web_access_groups.processor.php` | 59 | `user_group`（`delete_user_group`） | `request_intvar` | 1 | M5-13 と同じ | get | | ● | M5 |
| M5-24 | `manager/processors/permission/web_access_groups.processor.php` | 75 | `document_group`（`delete_document_group`） | `request_intvar` | 1 | M5-14 と同じ | get | | ● | M5 |
| M5-25 | `manager/processors/permission/web_access_groups.processor.php` | 89, 103 | `newgroupname` | `request_strvar` ×2 | 2 | M5-15 と同じ | post | | ● | M5 |
| M5-26 | `manager/processors/permission/web_access_groups.processor.php` | 93 | `user_group`（`rename_user_group`） | `request_intvar` | 1 | M5-16 と同じ | post | | ● | M5 |
| M5-27 | `manager/processors/permission/web_access_groups.processor.php` | 107 | `document_group`（`rename_document_group`） | `request_intvar` | 1 | M5-17 と同じ | post | | ● | M5 |
| M5-28 | `manager/processors/permission/web_access_groups.processor.php` | 118, 119 | `user_group`・`document_group`（`add_document_group_to_user_group`） | `request_intvar` ×2 | 2 | M5-18 と同じ | post | | ● | M5 |
| M5-29 | `manager/processors/permission/web_access_groups.processor.php` | 135 | `coupling` | `request_intvar` | 1 | M5-19 と同じ | get | | ● | M5 |
| M5-30 | `manager/processors/db/optimize_table.processor.php` | 10 | `table` | `request_strvar` | 1 | クエリ: `data-evo-post` のリンク `index.php?a=54&from=…&table=…`（`manager/actions/tool/bkmanager.static.php:282`、`manager/actions/report/sysinfo.static.php:272`） | get | | ● | M5 |
| M5-31 | `manager/processors/db/optimize_table.processor.php` | 11 | `truncate` | `request_strvar` | 1 | クエリ: `data-evo-post` のリンク（`manager/actions/tool/bkmanager.static.php:267`、`manager/actions/report/logging.static.php:264`） | get | | ● | M5 |
| M5-32 | `manager/processors/db/optimize_table.processor.php` | 47 | `from` | `request_choicevar` | 1 | クエリ: M5-30・M5-31 と同じリンク | get | | ● | M5 |
| M5-33 | `manager/processors/module/execute_module.processor.php` | 10 | `id` | `request_intvar` | 1 | クエリ: 本体のリンク `index.php?a=112&id=…`（`manager/actions/element/modules.static.php:83`、`manager/frames/menu.php:297`、`manager/actions/main/welcome.static.php:136`）。モジュールが出すフォームの送り先と値の置き場所は外部が決める（hidden の `a=112`・`id` を本文で送る作りのモジュールがある） | any | K4 | ー | M5 |
| M5-34 | `manager/processors/login.processor.functions.php` | 586 | `rememberme` | `request_strvar` | 1 | 本文: `manager/media/script/login.js:51-54`（`fetch` の本文）と、ログイン画面のチェックボックス（`manager/media/style/common/login.tpl:79`）。同ファイルの `input()`（:201）は `post_strvar()` で読む | post（`input('rememberme')` にそろえる） | ログインの処理は `executeParser()` を通らないので、無害化は関係ない | ● | M5 |

## M6 ファイルブラウザ

送り手は `manager/media/browser/evo/js/api.js`（表の中では `api.js`）。読む操作は `apiUrl()`（:7-13。クエリ）、書く操作は `postForm()`（:84-99）などが本文で送る。`apiParams`（ピッカーは `type`、管理モードは `scope`）は、`postUrl()`（:17-19）で URL に、`withApiParams()`（:22-28）で本文にも付く。表の中の `filebrowser.js` と `js/…` は `manager/media/browser/evo/` の下のファイル。

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M6-01 | `manager/media/browser/evo/api.php` | 110 | `scope` | `anyv` | 1 | クエリ: すべての要求の URL（`api.js:7-19`）。本文: 書く操作の本文にも付く（`api.js:22-28`）。同梱では POST でも URL に必ず付くが、本文だけに置く外部の要求の互換のため any | any | K5 | ー | M6 |
| M6-02 | `manager/media/browser/evo/api.php` | 116 | `action` | `anyv` | 1 | クエリ: 読む操作（`manager/media/browser/evo/filebrowser.js:352, 556`、`js/grid.js:103`、`js/textEditor.js:121`）。本文: 書く操作（`api.js:86`、`js/upload.js:121`、`js/imageEditor.js:720`、`js/download.js:72`、`assets/plugins/tinymce7/js/mcpuk-picker.js:606`） | any | K5 | ー | M6 |
| M6-03 | `manager/media/browser/evo/lib/PickerScope.php` | 40 | `type` | `anyv` | 1 | クエリ: ピッカーのすべての要求の URL（`manager/media/browser/evo/browser.php:55` の `apiParams`）。本文だけ: TinyMCE7 の貼り付けのアップロード（`assets/plugins/tinymce7/js/mcpuk-picker.js:607`。URL に `type` を付けない） | any | K5 | ー | M6 |
| M6-04 | `manager/media/browser/evo/api.php` | 242, 295 | `foldersOnly` | `anyv` ×2 | 2 | クエリ: `apiUrl(config, { action: 'list', …, foldersOnly: '1' })`（`manager/media/browser/evo/filebrowser.js:352`）。同じ関数の `folder` はすでに `getv()`（:240, 294） | get | | ● | M6 |
| M6-05 | `manager/media/browser/evo/api.php` | 447, 515, 615, 636, 689, 763, 829, 921, 1099 | `folder`（書く操作） | `anyv` ×9 | 9 | 本文: upload（:447 ピッカー、:515 管理モード。`js/upload.js:122`）、mkdir（:615。`filebrowser.js:666`）、rename（:636。`filebrowser.js:177`）、delete（:689。`filebrowser.js:208, 692`）、move（:763。`filebrowser.js:154`）、copy（:829。`filebrowser.js:223, 297`）、saveImage（:921。`js/imageEditor.js:721`）、download（:1099。`js/download.js:73`）。`postForm()` は `api.js:87` で `folder` を本文に入れる | post | （要相談 3 は決定どおり post） | ● | M6 |
| M6-06 | `manager/media/browser/evo/lib/ManageActions.php` | 214 | `folder`（`dirOrFail()`） | `anyv` | 1 | readText はクエリ（`js/textEditor.js:121`、`js/manage.js:96`）、saveText・newfile・unzip は本文（`js/textEditor.js:161`、`js/manage.js:44, 61`）。4 つの操作が同じ関数を通る | 呼び出し側へ移す | `dirOrFail()` が `folder` を引数で受け、readText（:26）は `getv('folder', '')`、ほかの 3 つ（:69, 125, 166）は `postv('folder', '')` を渡す | ● | M6 |

## M7 同梱のプラグイン・スニペットとインストーラ

| 番号 | ファイル | 行 | キー | 今の書き方 | 数 | 送り手 | 判定 | 理由 | 外部 | 済 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| M7-01 | `assets/plugins/managermanager/widgets/mm_inherit/mm_inherit.php` | 30 | `pid` | `request_intvar` | 1 | 文書の新規の画面（M3-02 と同じ送り手） | any | K2 | ー | M7 |
| M7-02 | `assets/plugins/managermanager/widgets/mm_inherit/mm_inherit.php` | 30 | `parent` | `request_intvar` | 1 | 本文: 文書のフォームの hidden の `parent`（`manager/actions/document/mutate_content/field_parent_form.tpl:7`）を、テンプレートの切り替えで POST したとき。`parent` をクエリで送る所は無い | post | 管理画面のイベント（`OnDocFormRender`）で、無害化は関係ない | ー | M7 |
| M7-03 | `assets/plugins/qm/inc/on_doc_form_prerender.php` | 3 | `quickmanager` | `request_intvar` | 1 | M2-25 と同じ（クエリ: QuickManager のリンク。本文: :110 の hidden） | any | K2 | ー | M7 |
| M7-04 | `assets/plugins/qm/inc/on_doc_form_prerender.php` | 20, 35, 72 | `pid` | `request_intvar` ×3 | 3 | 文書の新規の画面（M3-02 と同じ送り手） | any | K2。:20・:35 は `get_intvar('a') === 4` の中（リンクで開いたとき）だが、同じ画面の同じ値なので読み方をそろえる | ー | M7 |
| M7-05 | `assets/plugins/qm/inc/on_doc_form_prerender.php` | 72 | `id` | `request_intvar` | 1 | 文書の編集画面（M3-01 と同じ送り手） | any | K2 | ー | M7 |
| M7-06 | `assets/plugins/qm/inc/on_doc_form_prerender.php` | 113, 114 | `qmrefresh` | `request_intvar` ×2 | 2 | クエリ: 公開側のツールバーの編集リンク（`on_web_page_prerender.php:205` の `a=27&id=…&quickmanager=1&qmrefresh=…`）。本文: 受けた値を :114 が hidden に出し直すので、テンプレートの切り替えでは本文で届く | any | K2 | ー | M7 |
| M7-07 | `assets/plugins/qm/inc/on_doc_form_save.php` | 2 | `quickmanager` | `request_intvar` | 1 | 本文: 保存（`a=5`）のフォームの hidden（`on_doc_form_prerender.php:110`）。フォームの `action` は `index.php` でクエリ無し（`manager/actions/document/mutate_content/_template.tpl:8`）。同ファイル :15 の `qmrefresh` はすでに `post_intvar()` | post | 管理画面の保存のほか、公開側の QuickManager の TV の保存（`qm.inc.php:464` が `OnDocFormSave` を呼ぶ）でも通る。int として読み、TV のフォーム（`edit_tv.inc.php:99`）は `quickmanager` を送らないので、無害化の有無で結果は変わらない | ー | M7 |
| M7-08 | `assets/plugins/qm/inc/on_manager_logout.php` | 2 | `quickmanager` | `anyv` | 1 | クエリ: ログアウトのフォームの `action`（`assets/plugins/qm/inc/on_web_page_prerender.php:147, 154`。`manager/index.php?a=8&quickmanager=logout&logoutid=…` へ POST。値はクエリ） | get | | ー | M7 |
| M7-09 | `assets/plugins/qm/inc/on_manager_logout.php` | 8 | `logoutid` | `request_intvar` | 1 | M7-08 と同じ | get | | ー | M7 |
| M7-10 | `assets/plugins/tinymce7/src/TinyMCE7/Editor/EditorInitializer.php` | 246 | `id` | `request_intvar` | 1 | 文書の編集画面（27・131・132。M3-01）と、チャンクの編集画面（78。M2-13）の `id`。どちらもクエリと本文の両方 | any | K2 | ー | M7 |
| M7-11 | `assets/snippets/ditto/extenders/request.extender.inc.php` | 21 | 全体（`ditto_` で始まる名前） | `anyv()` | 1 | サイトのリンクとフォーム | any | K4 | ー | M7 |
| M7-12 | `assets/snippets/ditto/extenders/dateFilter.extender.inc.php` | 79 | `$dittoID . $source`（引数 `dateFilterSource` が決める名前） | `request_strvar` | 1 | サイトのリンクとフォーム | any | K4 | ー | M7 |
| M7-13 | `assets/snippets/ditto/formats/json.format.inc.php` | 28 | `$dittoID . 'jsonp'` | `request_strvar` | 1 | 本体に送り手は無い。JSONP は `<script src="…?jsonp=…">` の GET で読む仕組みなので、値は URL に載る | get | 公開側でも get なので無害化は変わらない | ● | M7 |
| M7-14 | `assets/snippets/weblogin/snippet.weblogin.php` | 49 | `webloginmode` | `anyv` | 1 | クエリ: ログアウトのリンク（`assets/snippets/weblogin/weblogin.inc.php:80`）と有効化のリンク（`weblogin.processor.inc.php:133`）。フォームとリンクはサイトのテンプレート（`&tpl`）で差し替えられる | any | K4 | ー | M7 |
| M7-15 | `assets/snippets/weblogin/snippet.weblogin.php` | 57 | `txtpwdrem` | `anyv` | 1 | 本文: 既定のテンプレートの hidden（`assets/snippets/weblogin/weblogin.inc.php:122`）。フォームはサイトのテンプレートで差し替えられる | any | K4 | ー | M7 |
| M7-16 | `assets/snippets/weblogin/weblogin.common.inc.php` | 72 | `refurl` | `request_strvar` | 1 | クエリ: ログインのフォームの `action` に付ける（`assets/snippets/weblogin/weblogin.inc.php:46-48`）。フォームとリンクはサイトのテンプレートで差し替えられる | any | K4 | ー | M7 |
| M7-17 | `assets/snippets/weblogin/weblogin.processor.inc.php` | 14 | `uid` | `request_intvar` | 1 | クエリ: 有効化のリンク（同ファイル :133 が `makeURL(…, "webloginmode=actp&uid=…&token=…")` で作り、メールに書く） | get | 公開側でも get なので無害化は変わらない | ー | M7 |
| M7-18 | `assets/snippets/weblogin/weblogin.processor.inc.php` | 39 | `token` | `request_strvar` | 1 | M7-17 と同じ | get | 公開側でも get なので無害化は変わらない | ー | M7 |
| M7-19 | `assets/snippets/weblogin/weblogin.processor.inc.php` | 451 | `id` | `request_intvar` | 1 | クエリ: 表示している文書の `id`。本体の文書の特定（`DocumentParser::getDocumentIdentifier()`、`manager/includes/document.parser.class.inc.php:458`）が `get_intvar('id')` で読む値 | get | 公開側でも get なので無害化は変わらない | ー | M7 |
| M7-20 | `assets/snippets/weblogin/weblogin.inc.php` | 64 | `id` | `request_intvar` | 1 | M7-19 と同じ | get | 公開側でも get なので無害化は変わらない | ー | M7 |
| M7-21 | `install/index.php` | 55 | `action` | `request_choicevar` | 1 | 本文: 各画面のフォームの hidden（`install/tpl/mode.tpl:2`、`connection.tpl:2`、`options.tpl:2`、`install/actions/summary.php:249`。`method="POST"`）。クエリ: 「最初からやり直す」のリンク（`install/actions/install.php:45`） | any | K2 | ー | M7 |
