# ExecPlan: GET と POST の両方を読むヘルパーを、実際の入口に合わせて get_ / post_ に絞る（Issue #1070）

## Purpose / Big Picture

管理画面・同梱の部品・インストーラが受け取るリクエスト値を、その値が実際に届く場所（URL のクエリなら GET、フォームの本文なら POST）から読むようにする。コードを読めば「この値はどこから来るか」が分かり、別の場所に同じ名前の値を置いて処理を食い違わせる余地がなくなる。GET と POST の両方を読むのは本当に両方から届く値だけにし、その型つきヘルパーの名前を生の値の `anyv()` とそろえて `any_*var()` にする。

Issue: #1070

## Progress

- [x] (2026-12-06) M0: 全呼び出しの判定表を作り、修正前（main）の動きを記録する（コードは変えない）
  - (2026-12-06) 判定表まで済（基準 750453613。呼び出しのある 64 ファイル・213 か所と `helpers.php` の中の 2 か所で、計 215 か所・127 行）。判定は get 54 / post 38 / any 105 / `manager()->action` 17 / 呼び出し側へ移す 1。同じ日に #1844 が main に入り、下書きの画面の呼び出しが 4 つ減って 211 か所・any 101 になった（判定表の先頭）。仕様変更の印は 35 行（M2 1・M5 30・M6 3・M7 1）。要相談 3 件はメインが決めた（Decision Log）。修正前の動きの記録は 149 本のシナリオで済（Artifacts and Notes）
- [x] (2026-12-06) M1: `any_*var()` を足し、`abort_if_invalid_id()` が値を受け取る形にし、決まり（`assets/docs/request-input.md`・AGENTS.md）と security-lint をそろえる（動きは変えない）
  - (2026-12-06) 修正前の記録を f6499c503（main の取り込みのあと）で取り直してから実装。取り直した記録と比べて全 149 本の V1 が同じ（QuickManager 系の 4 本は出力の順の揺れで、流し直して一致。Surprises）。helpers の単体の確認 1012 件、security-lint 0 violations（PHP 7.4・8.4）、smoke 6/6。自己レビューの中 1（`abort_if_invalid_id()` は 1.3.0J で配布済みなのに変更の記録が無い）は、形を変えたまま `deprecations.md` に記録すると本人が決めた（Decision Log）
- [x] (2026-12-06) M2: 入口と共通の処理（`manager/index.php`・`manager/ajax.php`・`manager/includes/`・`manager/frames/`・`manager/actions/header.inc.php`。16 ファイル・37 か所。コメントだけの `export-site.php` と、`helpers.php` の 2 か所を含む）
  - (2026-12-06) 判定表の M2-01〜27 のとおり（get 11 行・post 2 行・`manager()->action` 2 行・any 12 行・コメント 1 行）。修正前のコードを同じ環境で流して比べ、全 149 本の V1 は差 0、V3 は V1 と同じ。m2-* の V2 の違いは、絞った値が「値を除いた要求」と同じになったもの 7 本、セーフモードの切り替えの値をクエリに移した要求が切り替わらなくなったもの、ツリーの V2a でイベントの配列から本文の値が外れたもの（Surprises）。自己レビューは高なし、中 1・低は判定表の理由と行番号・`manager-shell.md`・コメントの直しで済んだ
- [x] (2026-12-06) M3: 文書の画面（`manager/actions/document/`。7 ファイル・66 か所 → #1844 のあとは 62 か所）
  - (2026-12-06) 判定表の M3-01〜13 のとおり（get 4 か所＝移動の `id`・親を選ぶ画面の `id`・文書の情報の `id`、any 58 か所＝文書の編集画面の `id`・`pid`・`newtemplate` と移動の `batch`）。同じ環境で M2 の head（918ef0cc2）を流して比べ、全シナリオの V1 は差 0（記録のシナリオ 2 本を直したあと）、V3 は V1 と同じ。V2 の違いは、get に絞った 3 画面で `id` を本文へ移すと「id が無い」画面になるもの。自己レビューは高なし、中 1（記録のシナリオの作り）と低（判定表の行番号・使われていないコメントの行）を直した
- [x] (2026-12-06) M4: エレメントとユーザー・権限の画面（`manager/actions/element/`・`manager/actions/permission/`。14 ファイル・33 か所）
  - (2026-12-06) 判定表の M4-01〜27 のとおり（`manager()->action` 15・get 13・post 4・any 1）。同じ環境で M3 の head（1b8105c61）を流して比べ、全 149 本の V1 は差 0、V3 は V1 と同じ。違いは V2 の 9 本で、絞った値を移した要求の本文・フォームの欄が V0 と同じ（モジュールの依存関係の画面の 3 本は `db_hash` も同じ。ほかはアクティブユーザーの `id` の分だけ違う。M3 の Surprises と同じ）。自己レビューは問題なし
- [x] (2026-12-06) M5: 処理（`manager/processors/`。13 ファイル・40 か所）
  - (2026-12-06) 判定表の M5-01〜34 のとおり（get 14 行・post 17 行・any 4 行）と、ついでの修正 2 つ（ログインの成功の処理の `rememberme` を `input()` とそろえる、関連の解除で `coupling` が無いときは止める）。同じ環境で M4 の head（900f13844）を流して比べ、全 149 本の V1 は差 0、V3 は V1 と同じ（`m5-login-remember` の V3 に前のセッションの行が混ざる揺れがあり、流し直して一致）。V2 の 27 行は値が無いときの動きになった。関連の解除は、前は `coupling` が無くても止まらずに末尾の処理（`secureMgrDocument()`・`private_memgroup` の再計算・操作の記録）まで進んでいたので、絞ったあとに外部が本文で送ると気づけないまま成功として戻る。値が無ければ止めるようにした（自己レビューの低 1）。自動ログイン（`token_auth()`）は `rememberme` を自分で `get_strvar()` で読むので、M5-34 の影響を受けない
- [x] (2026-12-06) M6: ファイルブラウザ（`manager/media/`。3 ファイル・15 か所）
  - (2026-12-06) 判定表の M6-01〜15 のとおり（get 2・post 9・any 3・呼び出し側へ移す 1）。`dirOrFail()` は `folder` を引数で受け、readText は `getv('folder', '')`、saveText・newfile・unzip は `postv('folder', '')` を渡す。同じ環境で M5 の head（f66b3fa70）を流して比べ、全 149 本の V1 は差 0（貼り付けのアップロード `m6-picker-uploadpasted` を含む）。V2 の 17 本は値が無いときの動き（ルートのフォルダが対象）になった。本文が `post_max_size` を超えた管理モードの要求は、シナリオの外で確かめ、修正前と同じくピッカーとして扱われない。自己レビューは高・中なし。低 2 つ（M6-06 の行の欄の数え方、M6-01 の理由）は判定表を直した
- [x] (2026-12-06) M7: 同梱のプラグイン・スニペットとインストーラ（`assets/`・`install/`。13 ファイル・24 か所）
  - (2026-12-06) 判定表の M7-01〜21 のとおり（get 7・post 2・any 15。`anyv()` のままの 3 行はコードを変えない）。同じ環境で M6 の head（823866153）を流して比べ、全 149 本の V1 は差 0、V3 も差 0。V2 で変わった 5 本（Ditto の `jsonp`、mm_inherit の `parent`、QuickManager のログアウトと保存、WebLogin の有効化）は V0 と一致した。`m5-login-noremember` の V0 で `db_hash` が 1 回だけ違ったが、流し直して 2 回とも修正前と同じ（揺れ）。WebLogin の `id`（M7-19・20）は、V2 で `id` を本文へ移すと文書の特定ごと変わるので、読む場所の差（`active_users` の id の列だけ）はシナリオで見分けられない。自己レビューは高・中なし。低 3 つ（M7-06 の送り手の記述、M7-07 が公開側でも通ること、M7-10 の行番号）は判定表と下の記述を直した
- [x] (2026-12-07) M8: `request_*var()` を消し、文書・lint を仕上げ、PHP 7.4 を含めて横断で確かめる
  - (2026-12-07) `helpers.php` から 7 つを消し、security-lint の一覧から `request_*` を消した。`request-input.md` の経過の記述を消し、`deprecations.md` の 1.4 の節に置き換え先・ログでの見え方・M2〜M7 で狭めた読み方の一覧の置き場所（各段階の PR）を書いた（配布した版は release-1.2.0J・1.3.0J のタグで確かめた）。`request_[a-z]+var(` は manager・assets・install・.github で 0 件、`anyv(`・`any_*var(` の呼び出しは判定表の any の 101 か所と一致（ほかに `document.parser.class.inc.php` のコメント 2 行）。横断の検証は、着手前の f6499c503 と全段階を積んだ HEAD を PHP 8.4 と 7.4（php:7.4-apache）の同じ環境で全 149 本・537 要求流して比べた。不具合 0。V1 の差は #1070 と別に main に入った修正（日付欄の `data-clear-date`・datepicker の URL・TinyMCE7 の `modx_keep_untouched` と文言）だけで、それを打ち消すと差 0。V2 の違い 70 行は M2〜M7 の計画どおりの変化の和（M2 は `m2-entry-id-*` の 2 本を足して取り直した分で 9 行）。smoke 6/6、security-lint 0 violations（7.4・8.4）。自己レビューは高・中なし、低 3 つ（`deprecations.md` の止まり方の書き方・1.2 系の読み方・狭めた読み方の一覧）は直した
- [x] (2026-12-07) 完了処理: archive へ移した

## Surprises & Discoveries

計画時（2026-11-10、main 6ef1f76d3 で調査）に分かったこと:

- Issue に書いた「`anyv()` は `$_REQUEST` を読むので cookie が混ざる」は、すでに解消している。`anyv()` は 08bf5f763（#1073、2026-11-07 に閉じた）から `array_replace_recursive($_GET, $_POST)` を読み、cookie を含まない（`manager/includes/helpers.php` の `anyv()`）。本体で `$_REQUEST` を読むのは、テンプレートの `[[$_REQUEST[...]]]` のタグ（`DocumentParser::getSuperGlobalSource()`。これも `anyv()` を返す）だけで、ほかは起動時の無害化（`sanitizeVars()`）と、プラグインのために `$_REQUEST['refurl']` を書く 1 か所（`manager/includes/traits/document.parser.subparser.trait.php`）。cookie が混ざらないことは、この計画では各段階の回帰の確認（Validation の V3）として残す。
- Issue にある `evo()->input_any()` は、#1059 の M6b で消えている。対象は `anyv()` と `request_*var()` と、`anyv()` を中で読む `abort_if_invalid_id()` の 3 つ。
- 呼び出しの数は Issue の「300 か所ほど」より少ない。2026-11-10 の main で、`helpers.php` の定義とコメントの行を除いて 64 ファイル・237 か所（`anyv(` 39、`request_intvar(` 149、`request_strvar(` 26、`request_choicevar(` 10、`request_idsvar(` 3、`request_uintvar(` 2、`request_textvar(` 1、`abort_if_invalid_id(` 7。`request_boolvar()` の呼び出しは 0）。#1059 で `getv()` / `postv()` に寄せた箇所が多かったため。
- 「リクエストのメソッド」と「値の置き場所」は一致しない。状態を変える操作（`csrfProtectedActions()`、`manager/includes/csrf_token.php`）は POST でしか受けないが、JS の `EvoCsrf.post(url)`（`manager/media/script/csrf.js`）は「id などのパラメータは url のクエリに残し、本文はトークンだけにする」。たとえば公開（`a=61`）は POST で届くが、`id` は `$_GET` に入る。`action` を書かないフォームは今の画面の URL へ送る（`manager/media/script/shell.js` の `EvoShell.submit()`）ので、URL のクエリの値は `$_GET`、欄の値は `$_POST` に入る。受け取り元は、メソッドではなく値の置き場所で決める必要がある。
- 振り分けの番号 `a` は本当に両方から届く。リンクや `EvoShell.go()` はクエリ、いくつかのフォームは hidden の `a` を本文で送る（`manager/actions/permission/access_permissions.dynamic.php` の `a=41`、`manager/actions/tool/bkmanager.static.php`・`import_site.static.php`・`mutate_settings.dynamic.php`、`manager/actions/element/mutate_module_resources.dynamic.php`、`manager/actions/document/move_document.dynamic.php`・`publish_draft.dynamic.php`、文書の編集画面のテンプレートの切り替え、セーフモードの切り替えのフォーム `manager_safe_mode_toggle_form()`）。`manager/index.php` の振り分けは両方を読むまま残す。一方、画面の側でも `request_intvar('a')` で `a` を読み直している（エレメントの 6 画面、ユーザー・Web ユーザー・ロールの画面、`resource_selector.static.php`、`manager.lockout.inc.php`、`log.class.inc.php`）。#1059 の M3b・M5a で「画面の判定は振り分けと同じ読み方にそろえる」と決めた理由（振り分けと画面で値が食い違うと権限の判定が働かない）からすると、画面は読み直さず、振り分けが決めた `manager()->action` を使うのが筋。
- 同じ処理でも、操作によって同じ名前の値が届く場所が違うものがある。アクセス権の処理（`a=41`・`a=92`）は、追加・名前の変更のフォームでは `operation` と値を本文で、削除・関連の解除のボタン（`data-evo-post`）ではクエリで受ける。`operation` は両方、各操作の値は操作ごとに片方になる。
- 文書の編集画面（`a=27`・`a=4`・`a=72`、下書きの `a=131`・`a=132`）は、リンクやリダイレクト（`?a=27&id=…`、`?a=4&pid=…&newtemplate=…`）と、テンプレートやエディターを切り替えたときに自分自身へ送るフォーム（`manager/media/style/common/jscripts.tpl` の `setMutateValue('newtemplate', …); submitMutate()`、hidden の `id`・`pid`・`newtemplate`）の両方で開く。`id`・`pid`・`newtemplate` は本当に両方から届く。保存後の行き先 `after_save` の既定を読む `EvoFormFlow::requestedAfterSave()` も、コメントのとおり GET（保存後の戻り）と POST（文書の再表示）の両方。
- `abort_if_invalid_id($key, $required)`（`manager/includes/helpers.php`）は中で `anyv($key)` を読む。エレメントの画面の `id` を GET に絞ると、確かめる値（両方）と使う値（GET）が食い違う。1.2 系には無い関数（1.2.4J に無い）なので、値を受け取る形に変えてよい。
- ログインの処理で「ログイン状態を保持」の読み方がそろっていない。`input()`（`manager/processors/login.processor.functions.php:152-175`）は `post_strvar('rememberme')` で読むが、ログインの成功の処理（同 553 行）は `request_strvar('rememberme')` で読む。画面（`manager/media/script/login.js`）は本文で送る。自動ログインのトークンの処理（`DocumentParser::token_auth()`）は `get_strvar('auth_token')` と同じリクエストで `request_strvar('rememberme')` を読む。
- 公開側では、`anyv()` と `postv()` で値の無害化が違う。システム設定 `sanitize_gpc`（既定 1）のとき、起動時の `sanitizeVars()`（`DocumentParser::executeParser()` からだけ呼ぶ）は `$_GET`・`$_COOKIE`・`$_REQUEST` を無害化し、公開側の `$_POST` は無害化しない。`anyv()` は無害化した値を返す。公開側の値を `any_` から `post_` に絞ると、`[[` や `<script` を含む値が無害化されずに届くようになる。`get_` に絞るなら変わらない。管理画面では `sanitizeVars()` が呼ばれないので、`anyv()` も無害化せず、絞っても値は変わらない。
- `ManagerAPI::isAllowed($id)`（`manager/includes/extenders/ex_managerapi.php:1007`）は、`$id` が 0 のとき中でリクエストの `pid` を読む。汎用の API がリクエストを読む形で、#1059 で DocAPI について決めた「汎用の API はリクエストを読まない」（#1059 の Decision Log、2026-11-06 の M5a の自己レビュー）に合わない。
- 今の main で、状態を変える操作を GET で受けているものは、調べた範囲では、一覧から意図して外したもの（モジュールの実行 `a=112`、ツリーの開閉・並び順をセッションに覚えること）だけだった。保存・削除などは `csrfProtectedActions()` で GET を 405 にしている。TV の並び順（`a=117`）・プラグインの優先順位（`a=100`）・設定の ajax（`a=118`）の更新も `postv()` で POST のときだけ動く。そのため、この計画で「GET で動いていた操作が受け付けられなくなる」ことは、画面の操作では起きない見込み。利用者から見て変わりうるのは「本来と違う場所に置いた値が読まれなくなる」ことで、外部の拡張がそう送っている場合に限られる。
- `request_intvar()` は 1.2.0J から配布している（`git grep "function request_intvar" release-1.2.0J -- manager/includes/helpers.php`）。ほかの `request_*var()` は #1059 で足したもので、まだ配布していない（1.2.4J に無い）。→ 2026-12-06 の M1 の自己レビューで、計画時より後の 1.3.0J（2026-11-28）に `request_*var()` の 7 つと `abort_if_invalid_id($key = 'id', $required = false)` が入っていると分かった（`git grep -nE "function (abort_if_invalid_id|request_[a-z]+var)\(" release-1.3.0J -- manager/includes/helpers.php`）。扱いは Decision Log の 2026-12-06 の項。

着手時（2026-12-06、main 750453613 で判定表を作ったとき）に分かったこと:

- 呼び出しは 213 か所に減っていた（計画時は 237 か所）。呼び出しのあるファイルは 63→64（計画時の「64 ファイル」は、コメントだけの `manager/includes/cli/commands/export-site.php` を含む数。同じ数え方なら今は 65）。関数ごとには `anyv(` 39、`request_intvar(` 128（−21）、`request_strvar(` 27（＋1）、`request_choicevar(` 10、`request_idsvar(` 3、`request_uintvar(` 2、`request_textvar(` 1、`request_boolvar(` 1（＋1）、`abort_if_invalid_id(` 2（−5）。段階ごとには M2 30→35、M3 67→66、M4 61→33、M5 40→40、M6 15→15、M7 24→24（ファイルは 12→13）。
- 減ったのはエレメントの編集画面。6 つの画面（`mutate_{module,htmlsnippet,templates,plugin,snippet,tmplvars}.dynamic.php`）にあった `abort_if_invalid_id('id', …)` と `request_intvar('id')` は、`ManagerAPI::openElementForm()`（`manager/includes/extenders/ex_managerapi.php:745`）の 1 か所にまとまった。画面に残るのは `request_intvar('a')` の読み直し（10 か所）だけ。新規か編集かは `EvoFormFlow::mode()` が `manager()->action` から決める。
- 増えたもの: `manager/index.php:416` の `request_strvar('f')`（`canOpenRoute()` へ渡す）、`manager/frames/nodes.php:41` の `request_boolvar('tree_trash_open')`（ゴミ箱の開閉）、`assets/plugins/tinymce7/src/TinyMCE7/Editor/EditorInitializer.php:240` の `request_intvar('id')`。WebLogin の呼び出しは `weblogin.install_base.tpl` から `snippet.weblogin.php` へ移った（インストール時に DB へ入る本文ではなくなった）。Ditto の `dbg` は機能ごと無くなった。
- Concrete Steps 2 の grep は `manager/includes/helpers.php` をファイルごと除くので、定義でない呼び出しが 2 か所漏れていた（計画時からあった）。`manager_is_safe_mode_request()`（:285-286）が `anyv('a')`・`anyv('f')` を読む。判定表に M2-26 として足した。
- チャンクの編集画面は、画面自身へフォームを送る。エディターを切り替えると `changeRTE()`（`manager/actions/element/mutate_htmlsnippet.dynamic.php:53-69`）が hidden の `a` を今の画面の番号（78・77）にして `index.php` へ POST するので、`id` は本文で届く。ほかの 5 種類のエレメントの画面には無い。`openElementForm()` は 6 種類で共通なので、`id` は K2 になる（見込みは get だった）。この画面で動く TinyMCE7 の `EditorInitializer` の `id` も同じ。
- ユーザー・Web ユーザー・ロールの編集画面には、画面自身へ送るフォームが無い（フォームの `action` は保存の処理 `index.php?a=32`・`a=89`・`a=36`）。`id` はクエリだけ（見込みどおり get）。
- `ManagerAPI::isAllowed()` は、本体に呼び出し元が無くなっていた（`grep -rn "isAllowed(" manager assets install` は定義の 1 行だけ。`assets/docs/permissions.md` の表は「外部のコードが使うことがあるので残している。新しいコードは `isInAllowedParents()`」）。Decision Log の「呼び出し側へ移す」は、移す先が無い（要相談 1）。
- 移動の画面（`a=51`）の `batch` は、本文だけではなかった。一覧のフォームは本文で送るが、移動を断ったあとの戻り（`manager/processors/document/move_document.processor.php:217-229` の `alertAndQuit()`）は `index.php?a=51&batch[]=…` のクエリで戻す。K2 になる（見込みは post だった）。
- 値が無いときの動きが「対象が広がる」になる行が 2 つある。完全な削除（`a=64`。`manager/processors/document/remove_content.processor.php:20`）は `id` が無ければゴミ箱の全件を消す。ファイルブラウザの書く操作は `folder` が無ければルートのフォルダを対象にする。絞ると、本来と違う場所に値を置いた要求がこの動きに進む（要相談 2・3）。M0 の V2 の記録でも、この 2 つは対象が広がる前提で DB・ファイルを用意する。
- ファイルブラウザの `type` は、URL に付かない送り手がある。TinyMCE7 の貼り付けのアップロード（`assets/plugins/tinymce7/js/mcpuk-picker.js:606-607`）は `action`・`type` を本文だけで送る。`scope` は、本体の JS がすべての要求の URL に付ける（書く操作は本文にも）。
- `ManageActions::dirOrFail()`（`manager/media/browser/evo/lib/ManageActions.php:212`）は、読む操作（readText。クエリ）と書く操作（saveText・newfile・unzip。本文）の 4 つが通る。操作ごとに絞るには、`folder` を引数で受ける形にする。
- 公開側で post に絞る行は無かった（公開側で絞るのは get だけ）。Decision Log の「無害化が外れても困らない理由を書く」に当たる行は無い。（2026-12-06 の M7 の自己レビューで訂正: M7-07 の `quickmanager` は、公開側の QuickManager の TV の保存でも `OnDocFormSave` から通る。int として読み、TV のフォームは送らないので、無害化の有無で結果は変わらない。理由は判定表の M7-07）
- QuickManager の `on_doc_form_prerender.php:10` は、すでに `get_intvar('a') === 4` で読んでいる（リンクで開いた新規のときだけ既定のテンプレートを決め、テンプレートの切り替えの再表示では決め直さない動きになっている）。この計画の対象の外（`get_` の呼び出し）なので変えない。
- `assets/docs/deprecations.md:200` が、`input_*()` の置き換え先として `request_` のヘルパーの名前を挙げている。M1 で `any_` を足すとき・M8 で `request_` を消すときに、ここも直す。（M1 で `any_` に直してあり、M8 の時点で残っていなかった）

- 2026-12-06（M3 で分かったこと）: 記録のシナリオ `m2-entry-id-body` は、文書の情報の画面（a=3）へ本文で `id` を送る、同梱に無い形だった。M3-13 で a=3 の `id` を get にすると V1 が記録と違うので、実際にある形（`id` はクエリ、`a` は本文）に直し、`m2-entry-id-query` の絞る値も画面の判定に合わせ、2 本を修正前のコード（f6499c503）で取り直した（記録は 537 要求になった。2 本の `db_hash` は同じ a=3・id=5 の `m3-doc-data` との対応で記録の環境の値に換算した）。get に絞った画面の V2（値を本文へ移した形）は、本文とフォームの欄は V0（値が無い要求）と同じになるが、アクティブユーザーとログの `id`（M2-06・M2-11、K1 で any）が本文の値を読むので `db_hash` は V0 と違う。V2 の期待の「V0 と一致」は本文とフォームの欄について成り立つ
- 2026-12-06（M2 で分かったこと）: 記録の `db_hash` は、検証環境を新しく作り直すと全行ずれる（新規インストールで DB の中身が違う）。段階の確かめは、同じ環境で修正前のコード（前の段階の head）を流し直した結果と比べる（`git diff -- manager` を控えて戻し、流してから当て直す）。`db_hash` 以外の列は記録と比べられる。ツリー（`frames/tree.php`）は部分読み込みの GET だけでなく、画面全体の描画（`header.inc.php:219`）でも読み込まれるので、M2-20 でイベントに渡す配列を get にすると、画面全体へ POST した要求（同梱ではログアウトの `a=8` だけ）では本文の値が配列から外れる。V2a の「any に残した値は M0 と同じ」の例外になる（`f` は any のまま、配列だけ get）。V0（値を除いた要求）が V2 で移す値より多くの値を除くシナリオ（m2-safemode-toggle）では、V2 と V0 は一致しない
- 2026-12-06（M1 の前に記録を取り直して分かったこと）: 記録に検証環境のアドレスが入っていて（本文・`Location`・フォームの欄・DB の `fixed_site_url`）、アドレスが違うと全シナリオの `db_hash` が変わった。`1070-scenarios.js` で `<HOST>` に置き換え（scheme は残す）、fixture を流し込むときに今の環境のアドレスへ書き換える。`setup-site.js --editor` は editor のパスワードを MD5 で入れ、ログインのたびにランダムな salt の bcrypt に書き換わって `m5-login-*` の V3 が V1 と食い違ったので、`1070-seed.sql` で bcrypt にした。`OnDocFormPrerender` に Quick Manager+ と ManagerManager がともに優先順位 0 で登録されていて、同じ優先順位の並びが DB まかせのため、QuickManager 系のシナリオで本文の出力の順が入れ替わることがある（流し直すと一致する。以後の段階でも QuickManager 系だけ本文が違ったら `rerun-some.sh` で流し直す）。Concrete Steps 9 の行は、取り込みのあとは `functions.php:511`・`ex_managerapi.php:762`
- 2026-12-06（M0 の記録で分かったこと）: シナリオは計画の見込み（60 前後）の倍以上の 149 本になった。型に V2a（any に残す値をもう一方の場所へ移した形。M0 と同じ結果になること）を足した。各型の前に `a=76` を 1 回開く（セッションの `previous_request_uri` が前の要求で変わるため）・ログインし直したあとに DB を戻す（`user_attributes`・`manager_log` が変わるため）と、V3 の違いが 0 になった。管理画面の要求は、断片の要求（`X-Evo-Shell: 1`）と完全な HTML の要求を分ける（`header.inc.php` は完全な HTML のときだけ動く）。`baseTime` は保存されるだけで読まれず、結果に表れない。公開側の `err` は、外部が `sendRedirect($url, 1)` を呼んだときだけ付くので、確かめ用のスニペットと文書を seed に足した。`setup-site.js` は `temp/cache` が root の持ち物だと失敗する（`1070-README.md`）
- 2026-12-07（M8 の横断の検証で分かったこと）: シナリオ `m2-module-resources-csrf` の V2a（`op` をクエリへ移す）は、着手前は `op=add` が効いたが、全段階を積むと何も起きない。M4 で処理の `op` を post にした（M4-08）計画どおりの結果で、このシナリオの `narrow: {"op": "any"}` は守りの判定（`isCsrfProtectedAction()`。any のまま）の話。段階ごとの確認はその段階のシナリオだけで流したので見えていなかった。守りが処理より広く読むので安全側。PHP 7.4 では、`m5-login-*` の `db_hash`（ログインのたびに bcrypt が書き換わる）・`m6-manage-unzip` の zip の md5・QuickManager の出力の順が流すたびに揺れる。シナリオの前の DB の復元と、開いたままのページの `session_keepalive.php` が重なると、システムログに `modx_user_settings` が無い error が出る（コードと無関係）

## Decision Log

- 2026-11-10 / Claude（planner）: 受け取り元は「値の置き場所」で決める。URL のクエリに載る値は `get_*` / `getv()`、フォームや `fetch` の本文に載る値は `post_*` / `postv()`。リクエストのメソッドでは決めない（POST のリクエストでもクエリの値は `$_GET` に入る。Surprises）。`assets/docs/request-input.md` の「受け取り元の選び方」をこの形に書き直す。
  理由: `EvoCsrf.post(url)` がパラメータをクエリに残す作りなので、メソッドで決めると、状態を変える操作の `id` を `post_` で読んで壊す。
- 2026-11-10 / Claude（planner）: `any_*` / `anyv()` を残してよいのは、次の 5 つに当てはまる値だけにする。判定表の「理由」の欄にはこの記号を書く。
  - K1 入口の振り分けと、どの画面でも読む共通の値: `manager/index.php` の `a`、アクティブユーザーの記録とログの `id`（どの画面のリクエストでも読む）
  - K2 同じ処理が、クエリで届く入口と本文で届く入口の両方を持つもの: 文書の編集画面の `id`・`pid`・`newtemplate`、モジュールの依存関係の画面の `id`、アクセス権の処理の `operation`、インストーラの `action` など。判定表に両方の送り手を書く
  - K3 守りの判定: `isCsrfProtectedAction()` のように「この要求は守る対象か」を決める値。処理が読む場所を必ず含む広さで読む（処理より狭く読むと守りを抜けられる）
  - K4 入口を本体の外（サイトのテンプレート・モジュール・プラグイン）が決めるもの: テンプレートの `[[$_REQUEST]]` のタグ、Ditto の request extender、公開側のスニペットのフォームの値、モジュールの実行（`a=112`）の `id`、「GET・POST の」と書いて公開している `baseTime`
  - K5 API の作りとして、読む操作は GET、書く操作は POST で同じ名前を送るもの: ファイルブラウザの `scope`・`action`・`type`（本文が `post_max_size` を超えたときのために URL にも付けている。`manager/media/browser/evo/js/api.js` の `postUrl()`）
  代わりの案: 「メソッドが GET と POST の両方で来るもの」を残す基準は、上の理由で採らない。基準を書かずに 1 か所ずつ判断する案は、残したものの理由がそろわないので採らない。
- 2026-11-10 / Claude（planner）: 名前の変更は、最後にまとめてではなく、各段階で 1 か所ずつ決める。M1 で `any_*var()` を足し、M2〜M7 では、絞るものは `get_*` / `post_*` に、残すものは `any_*` に、同じ編集で書き換える。M8 で呼び出しが 0 件になった `request_*var()` を消す。
  理由: 1 つの行を 2 回書き換えない（Issue の「先に名前を変えると同じ箇所をもう一度書き換える」と同じ考え）。M2〜M7 の差分を見れば、その段階で残した `any_*` が理由つきで読める。
  代わりの案: 最後にまとめて `request_*` → `any_*` を置換する案は、残すと判断した行を M8 でもう一度触ることになり、判定表との照合も二度になるので採らない。
- 2026-11-10 / Claude（planner）: 画面の側で `a` を読み直している箇所（エレメントの 6 画面、ユーザー・Web ユーザー・ロールの画面、リソースの選択の画面の hidden、`manager.lockout.inc.php`、`log.class.inc.php`）は、`any_intvar('a')` にせず `manager()->action` を使う。`manager()->action` は `manager/index.php` が `request_intvar('a')` で 1 回だけ読んで決めた値（指定されていて正の整数ならその int、正の整数でなければ `''`）で、画面に入るのは `a` が指定されたときだけなので、`(int) manager()->action` は今の `request_intvar('a')` と同じ値になる。
  理由: 振り分けと画面で `a` の読み方が食い違わない形を、読み直しの書き方ではなく 1 つの値で保証できる（SSOT）。`any_` の残りも減る。
  代わりの案: `any_intvar('a')` に改名するだけの案は、同じ値を複数の場所で読む形が残るので採らない。
- 2026-11-10 / Claude（planner）: `abort_if_invalid_id()` は、キーではなく値を受け取る形（`abort_if_invalid_id($value, $required = false)`）にし、受け取り元は呼び出し側が `getv('id')` / `anyv('id')` で選ぶ。M1 では 7 か所の呼び出しを `anyv('id')` にして動きを変えず、M3・M4 で判定表どおりに絞る。
  理由: 確かめる値と使う値を同じ受け取り元にそろえる。関数の役目は確かめることで、取り出すことではない。1.2 系に無い関数なので、互換の手当ては要らない（→ 1.3.0J で配布済みと分かった。下の 2026-12-06 の項）。
  代わりの案: `get_` / `any_` を付けた 2 つの関数にする案は、取り出し口を増やすだけなので採らない。
- 2026-11-10 / Claude（planner）: 文書の編集画面（`mutate_content.dynamic.php`・`mutate_draft.dynamic.php`・`mutate_content/functions.php`・`mutate_content/fields.php`）の `id`・`pid`・`newtemplate` は K2 として `any_intvar()` に改めるだけにし、入口で 1 回だけ読んで変数で渡す作りへの組み替えはしない。
  理由: 受け取り元はすでに 1 つ（両方）にそろっていて、食い違いは起きない。組み替えは関数の引数を変える広い変更になり、この Issue の目的（受け取り元を絞る）から外れる。
- 2026-11-10 / Claude（planner）: 公開側の値は、`get_` に絞るのはよいが、`post_` に絞るのは、無害化が外れても困らないこと（出力やタグの解析に使わない、int や選択肢として読む）を判定表に書けたものだけにする。書けないものは K4 として `any_` に残す。
  理由: 公開側の `$_POST` は `sanitize_gpc` で無害化されない（Surprises）。受け取り元を絞る作業で、無害化の有無まで変えない。
- 2026-11-10 / Claude（planner）: M0 で全呼び出しの判定表を作る。置き場所は `.agent/plans/archive/2026-12-07-request-source-narrowing-inventory.md`（この ExecPlan と同じ所。完了したら一緒に archive へ移す）。1 行は「ファイル・キー・今の書き方」の組（同じファイルの同じキーの呼び出しはまとめ、行番号を並べる）。
  理由: Issue の完了条件「残したものは理由を PR に書く」の根拠を 1 か所に置き、各段階の PR はその表の該当の行を写す。ジョブの一時領域は消えることがあり、レビューする人からも見えない。
  代わりの案: ExecPlan の中に表を置く案は、表が 100 行を超え ExecPlan が読みにくくなるので採らない。（置き場所はメインの判断で変えてよい）
- 2026-11-10 / Claude（planner）: マイルストーンは、#1059 と同じくディレクトリで分ける（M2〜M7）。M2 を最初にするのは、振り分けの `a` と共通の処理の判断が、後の画面の段階の前提になるため。1 つのマイルストーンを 1 つの PR にし、後の段階は前の段階のブランチの上に積む（#1059 と、夜間は未レビューのマージができない運用に合わせる）。
- 2026-11-10 / Claude（planner）: `ManagerAPI::isAllowed()` の `pid` の読み込みは、M0 で呼び出し元を確かめたうえで M3 で呼び出し側へ移す（`isAllowed($id, $pid = 0)` のように受け取る）。呼び出し元で `$id` が 0 になりうるのが文書の編集画面だけなら、そこで `any_intvar('pid')` を渡す。ほかにもあれば、M0 の判定表に書いて同じ形にする。
  理由: 汎用の API はリクエストを読まない（#1059 の決定）。ここで `any_` を 1 つ残すより、呼び出し側の 1 か所にまとまる。
- 2026-11-10 / Claude（メイン）: `request_*var()` の古い名前は、M8 で 7 つとも消す（planner の推奨どおり）。互換のために古い名前を本体に残さない方針と、互換を気にする外部のプラグインは TinyMCE 7 だけ（同梱なので M7 で一緒に直る）という方針に照らして決めた。
  planner の推奨と理由: M8 で 7 つとも消す。`evo()->input_*()` を #1059 で 1.3 で消したのと同じ扱いで、古い作法のための互換を本体に重ねない方針に合う。`request_intvar()` 以外はまだ配布していない。PR とリリースノートに `仕様変更` として置き換え先を書く。
  代わりの案: 1.2.0J から配布している `request_intvar()` だけを 1.4 まで残す（`any_intvar()` を呼び、呼ばれたら `evo()->logEvent()` で非推奨を記録する）。外部のスニペット・プラグインが呼んでいても Fatal error にならないが、別名が 1 つ残る。
- 2026-11-10 / Claude（メイン）: ファイルブラウザ（`manager/media/browser/evo/`）の `folder`・`foldersOnly` は、操作ごとに絞る（planner の推奨どおり）。
  planner の推奨と理由: 操作ごとに、今の JS（`manager/media/browser/evo/js/api.js`）が送る場所に合わせる（読む操作の `apiUrl()` はクエリなので get、書く操作の `postForm()` は本文なので post）。`scope`・`action`・`type` は K5 で any に残す。今の画面からの操作（V1）は変わらない。ファイルブラウザの API は本体の画面専用で、外部から呼ぶ作りではない。
  代わりの案: API の作りとして、`folder` も K5 で any に残す。書く操作にクエリで `folder` を送っても今までどおり動くが、「この値はどこから来るか」がコードから読めないまま残る。
- 2026-11-10 / Claude（メイン）: 着手は 1.3 のリリース後にする（ユーザーさんの判断）。全体で 30〜40 時間ほどの見込みで、M8 で古い名前を消すのは外部の拡張に関わる変更なので、1.4 に向けて入れるほうがリリースノートで案内しやすい。調べた範囲では、GET のまま状態を変える操作や cookie が混ざる問題は無く、急ぐ理由が薄い。この計画は着手まで `.agent/plans/` に置いておき、着手時に main の変化（呼び出しの数・行番号）を確かめ直してから M0 に入る。
- 2026-11-10 / Claude（メイン）: 判定表は、planner の案どおり別ファイル（`.agent/plans/archive/2026-12-07-request-source-narrowing-inventory.md`）に置く。段階ごとのブランチ名も Artifacts の案どおり。
- 2026-12-06 / Claude（planner）: 判定表を正にする。Context の「見込み」の表は計画時の記録として残し、食い違う行は判定表に従う。見込みから変わったのは次の 4 つ（根拠は Surprises の着手時の項と、判定表の「送り手」）。
  - エレメントの編集画面の `id`（`openElementForm()`。判定表の M2-13）: get → any（K2）。チャンクの画面が、エディターの切り替えで `id` を本文で送る。
  - 移動の画面の `batch`（M3-11）: post → any（K2）。断ったあとの戻りがクエリで戻す。
  - `ManagerAPI::isAllowed()` の `pid`（M2-14）: 呼び出し側へ移す → any（本体に呼び出し元が無い。下のメインの決定）。
  - Ditto の `dbg`・`weblogin.install_base.tpl`: 呼び出しが無くなったので行が無い。
  代わりの案: チャンクの `changeRTE()` の送り先を `index.php?a=78&id=…` に変えて `id` を get にそろえる案は、送る側（JS）を変えることになり、この Issue の範囲（受け取り元を合わせる）を超えるので採らない。
- 2026-12-06 / Claude（planner）: `manager/includes/helpers.php` の `manager_is_safe_mode_request()` の `a`・`f`（M2-26）を判定表に足し、post にする。完了の確認の grep（Validation and Acceptance）は `helpers.php` の定義だけを除くので、この 2 か所も any の行と照合する対象に入る。
  理由: セーフモードのフォームが 3 つの値（`a`・`f`・`manager_safe_mode`）を同じ本文で送り、同じ判定がすでに `postv('manager_safe_mode')` を読んでいる。自分のフォームかどうかを見る判定で、振り分けの `a`（K1）とは役目が違う。絞ると切り替えが起きにくくなる側にしか変わらない。
- 2026-12-06 / Claude（planner）: 同じ画面の同じ値は、読む場所が分かれていても同じ受け取り元にそろえる。文書の編集画面の `id`・`pid` を読む QuickManager（M7-04・M7-05）・ManagerManager の `pid`（M7-01）・TV の `@INHERIT`（M2-19）・TinyMCE7（M7-10）は、画面と同じ any（K2）にする。QuickManager の `pid` の 2 か所（`on_doc_form_prerender.php:20, 35`）はリンクで開いたときだけ通る分岐だが、分けない。
  理由: `abort_if_invalid_id()` の決定と同じ考え（確かめる値と使う値の受け取り元をそろえる）。同じ要求の同じ値を、場所によって違う読み方にしない。
- 2026-12-06 / Claude（planner）: `ManageActions::dirOrFail()` の `folder`（M6-06）は「呼び出し側へ移す」にする。`dirOrFail(PathResolver $resolver, $folder)` にし、readText は `getv('folder', '')`、saveText・newfile・unzip は `postv('folder', '')` を渡す。
  理由: メインの決定（`folder` は操作ごとに絞る）を、4 つの操作が通る共通の関数でも守るため。関数の中で操作を見て分ける書き方は、受け取り元がコードから読めないので採らない。
- 2026-12-06 / Claude（planner）: 送り手が本体・同梱のコードに無い行のうち、入口が URL に限られると言える 3 行は get にする: 自動ログインの `rememberme`（M2-15。同じ関数が `auth_token` を `get_strvar()` で読む）、ツリーの `dt`（M2-21。ツリーの入口は `fetch` の GET だけ）、Ditto の `jsonp`（M7-13。JSONP は `<script src>` の GET）。言えないもの（QuickManager の `qmrefresh`＝M7-06）は any に残した（2026-12-06 の M7 の自己レビューで訂正: `qmrefresh` は同梱の公開側のツールバーの編集リンクがクエリで送り、テンプレートの切り替えで本文でも届く K2。any のまま）。判定表の先頭に一覧があり、メインで any に戻してよい。
- 2026-12-06 / Claude（planner）: 仕様変更の印（●）は、絞る行のうち、処理（M5）とファイルブラウザの API（M6）のすべてと、外部が URL を作る 2 行（M2-15・M7-13）に付ける。画面（M3・M4）と、送り手が同梱の画面だけの行（QuickManager のログアウト、WebLogin の有効化のリンクなど）には付けない。
  理由: Plan of Work の「外部の拡張が処理・ファイルブラウザの API・同梱のスニペットへ値を送っているとき」に合わせた。画面は、リンクで開くもので、外部のコードが本文で値を送る入口ではない。
- 2026-12-06 / Claude（planner）: 要相談（決めていない。メインの判断待ち。選択肢は判定表の「要相談」）: (1) 呼び出し元の無い `isAllowed()` の `pid` をどうするか、(2) 完全な削除（`a=64`）の `id` を get に絞るか（絞ると、本文に `id` を置いた要求は全件の削除に進む）、(3) ファイルブラウザの書く操作の `folder` を決定どおり post に絞るか（絞ると、クエリで `folder` を送る要求はルートのフォルダが対象になる）。
- 2026-12-06 / ユーザーさん: 1.3.0J で配布済みの `abort_if_invalid_id()` は、値を受け取る形に変えたまま、`assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に旧形で呼んだときの止まり方（`abort_if_invalid_id('id', true)` はエラー 2、引数なしは `ArgumentCountError`。PHP 7.4・8.4 で確かめた）と置き換えを書く。M1 の PR に `仕様変更` を付ける。
  代わりの案: 値を受け取る関数を別の名前で作り、旧形は非推奨の警告を出して残す案は、古い作法の関数を本体に残すので採らない。旧形の呼び出しは目に見えて止まるので、黙って壊れることはない。
- 2026-12-06 / ユーザーさん: 1.3.0J で 7 つとも配布済みの `request_*var()` も、計画どおり M8 で 7 つとも消す。`deprecations.md` とリリースノートの文案に 7 つの名前と置き換え先（`any_*var()`、多くは `get_*` / `post_*`）を書く。
  代わりの案: 呼ばれたら非推奨の警告を記録する別名として 1.4 では残し、次の版で消す案は採らない。
- 2026-12-06 / Claude（メイン）: 要相談の 3 件を、どれも今の動きを変えない側で決めた。(1) `isAllowed()` の `pid` は a（`any_intvar` に改名するだけ）。b は外部の `isAllowed(0)` の呼び出しを黙って「許可」に変え、c は Fatal error になるので、外部に影響する変更をこの Issue で入れない。(2) `a=64` の `id` は b（K3 に準じて any）。`id` が無いと全件の削除に進む処理なので、処理が読む場所を狭めない（M5-04 の get 3 か所を any にし、● を外した）。(3) ファイルブラウザの書く操作の `folder` は、2026-11-10 の決定どおり post（今の JS は必ず本文で送り、API は本体の画面専用）。送り手が本体に無いまま get とした 3 行（M2-15・M2-21・M7-13）は、planner の根拠（入口が URL に限られる）のとおり get のままにする
  planner の推奨: (1) は a（`any_intvar('pid')` に改名するだけ。消すなら別の Issue で、外部への影響として扱う）。(2) は b（K3 に準じて any に残す。値が無いと対象が広がる判定は、狭く読まない）。(3) は決定どおり post（今の JS は必ず本文で送り、API は本体の画面専用。V2 の記録ではルートに同じ名前のファイルを置かない）。

## Outcomes & Retrospective

## Context and Orientation

用語:

- **リクエスト値**: ブラウザが送ってくる値。URL の `?id=5` のようなクエリ（PHP では `$_GET`）と、フォームや `fetch` の本文（`$_POST`）がある。POST のリクエストでも、送り先の URL にクエリがあれば、その値は `$_GET` に入る。
- **生の値のヘルパー**: `getv()`（`$_GET`）・`postv()`（`$_POST`）・`anyv()`（両方をまとめたもの。同じ名前は POST を優先）。`manager/includes/helpers.php`。
- **型つきのヘルパー**: 決まった型の値だけを返し、それ以外は既定値を返す。`get_` / `post_` / `request_` の接頭辞 × `intvar`・`uintvar`・`strvar`・`textvar`・`boolvar`・`choicevar`・`idsvar`。戻り値の規則は `assets/docs/request-input.md` が正本。この計画で `request_` を `any_` に改める。
- **受け取り元**: ヘルパーが値を読む場所（`$_GET`・`$_POST`・両方）。
- **入口（送り手）**: その値を送ってくる側。リンク（`<a href>`、`EvoShell.go()` / `navigate()`）、フォーム（`method` と `action`、hidden の欄、`formaction`）、JS（`fetch` / `Evo.fetch` / `EvoCsrf.post()` / `loadTreeRequest()` / ファイルブラウザの `apiUrl()`・`postForm()`）、リダイレクト（`header('Location: …')`、`EvoFormFlow::afterSaveUrl()` / `formUrl()`）、ほかの処理からの `include`（保存の処理が `header.inc.php` を読むなど）。
- **振り分けの番号 `a`**: 管理画面の `manager/index.php` が、どの画面・処理を読むかを決める番号。`manager()->action` に入る。
- **状態を変える操作**: `csrfProtectedActions()`（`manager/includes/csrf_token.php`）に載った操作。POST でしか受けず（GET は `manager/includes/accesscontrol.inc.php` で 405）、POST はすべて CSRF トークンを確かめる。
- **シェル**: 管理画面の `#mainPane` だけを入れ替える仕組み（`manager/media/script/shell.js`）。リンクは `fetch` の GET、フォームは `method` のとおりに `fetch` で送る。`action` の無いフォームは今の画面の URL（モーダルならモーダルの URL）へ送る。

関係するファイル（行は 2026-12-06 の main 750453613）:

- `manager/includes/helpers.php`: 型つきヘルパー（685〜912 行）、`abort_if_invalid_id()`（722）、`getv()` / `postv()`（946〜954）、`anyv()`（990〜997）、`is_post()` / `is_get()`（1032・1042）、セーフモードの判定 `manager_is_safe_mode_request()`（281〜287）。
- `manager/index.php`: `a` を読んで `manager()->action` を決める（63〜72）。振り分けの `switch`（487〜）。
- `manager/includes/csrf_token.php`: `csrfProtectedActions()`（201〜265）と `isCsrfProtectedAction()`（273〜290、`a=113` の `op` を `anyv()` で読む）。
- `manager/media/script/csrf.js`（`EvoCsrf.post()`）、`manager/media/script/shell.js`（`EvoShell.submit()`、883〜930）。
- `manager/includes/extenders/ex_managerapi.php`: エレメントの編集画面を開く前の確かめ `openElementForm()`（745〜776。`id` を読む）、`isAllowed()`（1760〜1773。`pid` を読む）。
- `manager/includes/form_flow.class.inc.php`: 編集画面の戻り先を決める `EvoFormFlow`（`mode()` は `manager()->action` から新規・編集を決める。`afterSaveUrl()`・`formUrl()` は戻り先の URL＝クエリを作る）。
- `.github/scripts/security-lint.php`: `REQUEST_FUNCS`（237。SQL への埋め込みを見張る関数）と、型が決まっていて安全とみなす関数の一覧（244）に `request_*` の名前が入っている。
- 文書: `assets/docs/request-input.md`（「受け取り元の選び方」の節）、AGENTS.md（「スーパーグローバル変数の禁止」の `$_REQUEST → anyv()` と `request_boolvar()` の例）、`assets/docs/template-system.md`（`[[$_REQUEST]]` のタグは `anyv()` から読む。変えない）。

呼び出しの棚卸し（2026-12-06 の main 750453613。コメントの行を除く。計画時の数との差は Surprises）:

| 段階 | 範囲 | ファイル | 呼び出し |
| --- | --- | --- | --- |
| M2 | `manager/index.php`・`manager/ajax.php`・`manager/includes/`（11。コメントだけの `cli/commands/export-site.php` と、`helpers.php` の定義でない 2 か所を含む）・`manager/frames/`（2）・`manager/actions/header.inc.php` | 16 | 37 |
| M3 | `manager/actions/document/` | 7 | 66 |
| M4 | `manager/actions/element/`（10）・`manager/actions/permission/`（4） | 14 | 33 |
| M5 | `manager/processors/`（document 8・permission 2・db 1・module 1・login 1） | 13 | 40 |
| M6 | `manager/media/browser/evo/` | 3 | 15 |
| M7 | `assets/plugins/`（5）・`assets/snippets/`（7）・`install/`（1） | 13 | 24 |
| 計 | | 66 | 215 |

計画時（2026-11-10）に送り手を調べた範囲での見込み（「要確認」は送り手を全部は見ていないもの）。M0 で全行を確かめて判定表（`.agent/plans/archive/2026-12-07-request-source-narrowing-inventory.md`）に移したので、判定は判定表が正。下の表と食い違う行（エレメントの画面の `id`、移動の画面の `batch`、`isAllowed()` の `pid`、Ditto の `dbg`）は Decision Log の 2026-12-06 の項を参照:

| ファイル | キー | 送り手 | 見込み |
| --- | --- | --- | --- |
| `manager/index.php` | `a` | クエリと、hidden の `a`（Surprises） | any（K1） |
| `manager/index.php` | `f` | ツリー・メニューの再取得はクエリ、セーフモードのフォームは本文（`f=menu`） | any（K2） |
| `manager/index.php` | `ajaxa` | `Evo.fetch('index.php?a=1&ajaxa=16…')`（`mutate_templates.dynamic.php:318`） | get |
| `manager/index.php` | `manager_safe_mode_redirect` | セーフモードのフォームの hidden | post |
| `manager/ajax.php` | `ajaxa` | 同上 | get |
| `manager/includes/accesscontrol.inc.php` | `id` | すべての画面 | any（K1） |
| `manager/includes/accesscontrol-not-mgr.inc.php` | `a` | `is_get()` のときだけ読む | get（`$_POST` は空なので同じ値） |
| `manager/includes/csrf_token.php` | 一覧のパラメータ（`op`） | 守りの判定 | any（K3） |
| `manager/includes/manager.lockout.inc.php` | `a` | 振り分けと同じ値 | `manager()->action` |
| `manager/includes/log.class.inc.php` | `a` / `id` | すべての画面 | `manager()->action` / any（K1） |
| `manager/includes/form_flow.class.inc.php` | `after_save` | 保存後の戻り（クエリ）と文書の再表示（本文） | any（K2） |
| `manager/includes/extenders/ex_managerapi.php` | `pid` | `isAllowed()` の中（Decision Log） | 呼び出し側へ移す |
| `manager/includes/document.parser.class.inc.php` | `rememberme`（`token_auth()`） | 自動ログインの URL | get |
| 同上 | `baseTime` | 公開している仕様（GET・POST） | any（K4） |
| 同上 | `[[$_REQUEST]]` のタグ | サイトのテンプレート | any（K4。変えない） |
| `manager/includes/traits/document.parser.subparser.trait.php` | `err` | `sendRedirect()` が URL に付ける | get |
| 同上 | `pid`（`@INHERIT`） | 文書の編集画面で新規のとき | any（K2） |
| `manager/frames/tree.php` | イベントへ渡す全体・`dt` | ツリーの再取得（GET） | get |
| `manager/frames/nodes.php` | `tree_sortby`・`tree_sortdir` | `loadTreeRequest()`（`fetch` の GET） | get |
| `manager/actions/header.inc.php` | `quickmanager` | QuickManager のリンク（クエリ）と、編集フォームの hidden（本文） | any（K2） |
| `manager/actions/document/mutate_content*`・`mutate_draft.dynamic.php` | `id`・`pid`・`newtemplate` | リンク・リダイレクトと、自分自身へのフォーム | any（K2） |
| `manager/actions/document/move_document.dynamic.php` | `id` / `batch` | リンク（`?a=51&id=`）/ 一覧のフォームの本文（`formaction="index.php?a=51"`） | get / post |
| `manager/actions/document/parent_picker.dynamic.php` | `id` | `EvoShell.openPicker('index.php?a=135&id=…')` | get |
| `manager/actions/document/document_data.static.php` | `id` | リンク・リダイレクト | get |
| エレメントの画面（`mutate_*`） | `a` / `id` | 振り分け / リンク・保存後の戻り | `manager()->action` / get（要確認: 自分自身へ送るフォームが無いこと） |
| `manager/actions/element/mutate_module_resources.dynamic.php` | `id` / `op`・`type`・`newids`・`depid` | リンクと自分自身へのフォーム / フォームの本文 | any（K2） / post |
| `manager/actions/element/resource_selector.static.php` | すべて | `method="get"` のフォームと `window.open()` | get（`a` は `manager()->action`） |
| `manager/actions/element/mutate_template_tv_rank.dynamic.php` | `id` | 表示も送信も `index.php?a=117&id=` のクエリ | get |
| `manager/actions/element/ajax/mutate_templates.php` | `id` | `Evo.fetch` のクエリ | get |
| ユーザー・Web ユーザー・ロールの画面 | `a` / `id` | 振り分け / リンク | `manager()->action` / get（要確認） |
| `manager/processors/document/`（公開・非公開・復元・完全削除・下書きの公開予約の取り消し） | `id` | `EvoCsrf.post('index.php?a=61&id=…')` などのクエリ | get |
| `manager/processors/document/publish_draft_content.processor.php` | `id` | フォームの hidden（`publish_draft.dynamic.php:103`） | post |
| `manager/processors/document/move_document.processor.php` | `id`・`new_parent` | フォームの hidden（`move_document.dynamic.php:55-61`） | post |
| `manager/processors/document/batch_content.processor.php` | `op` | `formaction="index.php?a=121&op=…"` のクエリ | get |
| `manager/processors/permission/access_groups.processor.php`・`web_access_groups.processor.php` | `operation` / 各操作の値 | フォームの本文と `data-evo-post` のクエリ | any（K2） / 操作ごとに get か post |
| `manager/processors/db/optimize_table.processor.php` | `table`・`truncate`・`from` | `data-evo-post` のリンクのクエリ | get |
| `manager/processors/module/execute_module.processor.php` | `id` | 本体はリンク。モジュールのフォームは外部が決める | any（K4） |
| `manager/processors/login.processor.functions.php` | `rememberme` | ログインの画面の本文 | `input('rememberme')` にそろえる（post） |
| `manager/media/browser/evo/api.php` ほか | `scope`・`action`・`type` / `folder`・`foldersOnly` | 読む操作はクエリ、書く操作は本文 | any（K5） / 操作ごとに get か post（Decision Log） |
| `assets/plugins/qm/inc/on_doc_form_save.php` | `quickmanager` | 保存のフォームの hidden | post |
| `assets/plugins/qm/inc/on_doc_form_prerender.php` | `quickmanager`・`pid`・`id`・`qmrefresh` | リンクと編集フォームの hidden | any（K2） |
| `assets/plugins/qm/inc/on_manager_logout.php` | `quickmanager`・`logoutid` | ログアウトのフォームの `action` のクエリ（`on_web_page_prerender.php:146-154`） | get |
| `assets/plugins/managermanager/widgets/mm_inherit/mm_inherit.php` | `pid`・`parent` | 文書の編集画面 | any（K2。`parent` は要確認） |
| `assets/snippets/ditto/` | request extender の全体・`dateFilter` の値 / `jsonp`・`dbg` | サイトのリンクとフォーム / URL | any（K4） / get |
| `assets/snippets/weblogin/` | `uid`・`token`（有効化のリンク）/ `refurl`・`webloginmode`・`txtpwdrem` / `id` | URL / サイトのフォームと URL / 文書の URL | get / any（K4） / get（要確認） |
| `install/index.php` | `action` | フォームの hidden と「最初からやり直す」のリンク（`install/actions/install.php:36`） | any（K2） |

DocumentParser への影響: `executeParser()` の中の `setBaseTime()`（`baseTime`。K4 で残す）と、`parseDocumentSource()` の中の `[[$_REQUEST]]` のタグ（変えない）、`sendRedirect()` の `err`（get に絞る）、TV の `@INHERIT` の `pid`（any に改名）。`prepareResponse()` と `postProcess()` には影響しない。キャッシュ: 公開側のキャッシュのキー（`genQsHash()`）は `$_GET` から作っていて、この計画では変えない。

## Plan of Work

M0 で、全呼び出し（着手時は 215 か所。Context の表）を 1 行ずつ判定する。判定は「値の置き場所」（Decision Log）で行い、`any` に残すものには K1〜K5 のどれかを書く。あわせて、各画面・各操作を、今の画面が送るのと同じ形のリクエストで main に送った結果を記録する。以後の段階は、この記録と比べて「画面からの操作の結果が変わらない」ことを確かめる。コードは変えない。

M1 で、名前の変更と決まりの土台を作る。`any_*var()` を足し（中身は `request_*var()` と同じ）、`request_*var()` は M8 で消すまで `any_*var()` を呼ぶだけにする。`abort_if_invalid_id()` を値を受け取る形にする。`assets/docs/request-input.md` と AGENTS.md に、受け取り元の選び方（値の置き場所で選ぶ、`any_` を残す 5 つの理由）と名前の対応（`getv`/`get_*`・`postv`/`post_*`・`anyv`/`any_*`、`$_REQUEST` を読みたいときは `anyv()`）を書く。security-lint の関数の一覧に `any_*` を足す（`any_strvar()` を足さないと、SQL への埋め込みが検出から外れる）。動きは変えない。

M2〜M7 で、判定表のとおりにディレクトリごとに書き換える。絞るものは `get_*` / `post_*` / `getv()` / `postv()` に、残すものは `any_*` / `anyv()` に、画面で `a` を読み直しているものは `manager()->action` にする。確かめることは各段階で同じで、画面からの操作（V1）は M0 と同じ結果、値を本来と違う場所に置いた要求（V2）は判定表どおり「無いもの」として扱われ、同じ名前の cookie（V3）は結果を変えない。ついでに直すもの（ログインの `rememberme`。`isAllowed()` の `pid` は要相談 1 の結論による）は、該当する段階で同じ形にそろえる。

M8 で、呼び出しが 0 件になった `request_*var()` を `helpers.php` から消し、security-lint の一覧からも消す。文書の経過の記述を仕上げ、標準の PHP と PHP 7.4 で全段階を積んだ状態を横断で確かめる。

仕様変更の扱い: 画面の操作で受け付けられなくなるものは無い見込み（Surprises）。変わるのは「本来と違う場所に置いた値が読まれなくなる」ことで、外部の拡張（モジュール・プラグイン・サイトのスクリプト）が処理（M5）・ファイルブラウザの API（M6）・同梱のスニペット（M7）へ値を送っているときに影響しうる。M0 の判定表で、絞る行のうち外部から呼ばれうるものに印を付け、その段階の PR に `仕様変更` を付けて、送り方（クエリか本文か）を本文に書く。`request_*var()` を消す M8 も、`request_intvar()` を 1.2.0J から配布しているので `仕様変更` にし、置き換え先（`any_intvar()`、多くは `get_intvar()` / `post_intvar()`）をリリースノートの文案に書く。画面の操作（V1）が M0 と変わったら、判定の誤りとして判定表を直す（仕様変更として受け入れない）。

## Concrete Steps

作業ディレクトリはリポジトリのルート。git はワークツリーの隔離のため 1 コマンドずつ実行する（`cd` や `&&` でつながない）。検証環境は `adaptive-validation-runner` スキルの手順で立てる（`setup-site.js --sample --editor`、`smoke.js` が全 PASS）。以下の `<dc>` は `docker compose -f compose.yml -f .claude/skills/adaptive-validation-runner/scripts/compose.validation.yml`。管理画面へ curl するときは `Accept-Language` を必ず付ける。`<work>` はリポジトリの外の作業用ディレクトリ（ジョブの一時領域など）。

M0 判定表と修正前の記録

1. 基準を決める。`git log -1 --format=%H origin/main` を Artifacts and Notes に書き、ブランチを最新の main に合わせる。`gh issue view 1059 -R modxcms-jp/evolution-jp --json state` が CLOSED であることを確かめる。
2. 呼び出しを一覧にする。

       grep -rnE '\banyv\(|\brequest_[a-z]+var\(|\babort_if_invalid_id\(' --include=*.php --include=*.tpl --include=*.inc manager assets install | grep -v '/tinymce/' | grep -v '^manager/includes/helpers.php:'

   期待: 2026-12-06 の main（750453613）で 209 行・65 ファイル。コメントの 4 行を除くと 64 ファイル・213 か所（1 行に 2 回の呼び出しがあるので、行の数より多い）。数が違えば、main で増減した行を判定表の対象に足す。この grep は `helpers.php` をファイルごと除くので、定義でない呼び出しは別に確かめる（`grep -nE '\banyv\(' manager/includes/helpers.php` のうち、`request_*var()`・`abort_if_invalid_id()`・`anyv()` の定義の中でない行。着手時は 285・286 行の 2 か所）。
3. 送り手を調べる。1 行ごとに、次を grep して、値がクエリと本文のどちらに載るかを決める。
   - 画面の番号（`a=<番号>` と `name="a" value="<番号>"`）と、キーの名前（`name="<キー>"`・`<キー>=`・JS のオブジェクトの `<キー>:`）を `manager assets install` の `*.php`・`*.tpl`・`*.js`・`*.html` で探す。
   - フォームは `method` と `action`（クエリがあればその値は GET）、ボタンの `formaction`、`action` が無ければ今の画面の URL（`shell.js` の `EvoShell.submit()`）を見る。
   - JS は `EvoCsrf.post(`（クエリ）、`data-evo-post`（`href` / `data-href` のクエリ）、`EvoShell.go(` / `navigate(` / `openPicker(` / `openModal(`（クエリ）、`Evo.fetch(` / `fetch(`（`method` と `body`）、`loadTreeRequest(`、ファイルブラウザの `apiUrl(`（クエリ）と `postForm(`（本文と、URL の `apiParams`）。
   - リダイレクトは `header('Location:` と `EvoFormFlow::afterSaveUrl(` / `formUrl(`、`webAlertAndQuit(` の戻り先。
   - ほかの処理からの `include`（保存の処理が `actions/header.inc.php` を読む、`header.inc.php` は POST のリクエストでも動く）。
   - CLI（`manager/includes/cli/commands/`）から通る経路が無いこと。
4. 判定表を書く。`.agent/plans/archive/2026-12-07-request-source-narrowing-inventory.md` に、次の列の表を段階ごとに作る: 番号・ファイル・行・キー・今の書き方・送り手（ファイル:行と、クエリか本文か）・判定（get / post / any / `manager()->action` / 呼び出し側へ移す）・理由（any なら K1〜K5、ほかは空）・外部から呼ばれうるか（仕様変更の印）・済（段階の PR 番号）。Context の「見込み」の表から始め、「要確認」をすべて解く。公開側の行で post に絞るものは、無害化が外れても困らない理由を書く（Decision Log）。
5. シナリオを決める。判定表の行を「画面・操作」でまとめ、1 つの画面・操作を 1 つのシナリオにする（見込みは 60 前後）。シナリオごとに、今の画面が送るのと同じ形のリクエスト（メソッド・クエリ・本文。状態を変える操作は CSRF トークン付き）と、ログインするユーザー（`admin`、権限で分かれる画面は `editor` も）を JSON に書く。置き場所は `<work>/1070-scenarios.json`。
6. 修正前の動きを記録する。main の検証環境で、DB をシナリオの前の状態に戻してから（セットアップ直後に `<dc> exec db mariadb-dump -uuser -ppassword evodb > <work>/1070-fixture.sql` で控え、各シナリオの前に流し込む）、各シナリオを 3 通りで送る。
   - V1: 画面と同じ形。
   - V2: 判定表で get / post に絞る値を、もう一方の場所へ移した形（クエリの値を本文へ、本文の値をクエリへ）。GET の画面の値を本文へ移すときは、POST（CSRF トークン付き）で送る。main では値そのものは今と同じく読まれるが、POST のときだけ通る分岐（`!postv()` の判定など）で V1 と結果が違うことがある。その違いもそのまま記録する。
   - V3: V1 に、シナリオのすべてのキーと同じ名前で別の値の cookie を足した形。
   記録するもの: HTTP の状態・`Location`・本文を正規化したもの（`csrf_token` などの値、時刻、セッション名を伏せる）と、`<form>` の欄の一覧（`.claude/skills/adaptive-validation-runner/scripts/form-snapshot.js` と同じ形）、状態を変える操作は対象の表の行（`<dc> exec app php evo.php db:query "SELECT …"`）。スクリプトは `<work>/1070-scenarios.js`（`scripts/lib.js` の `login()` を使い、`page.request` で送る。リダイレクトは追わずに `Location` を控える）。結果は `<work>/1070-m0.tsv`（シナリオ・型・状態・Location・本文の要約のハッシュ・DB の行のハッシュ）。
   期待: main では V3 が V1 と同じ結果（`anyv()` が cookie を読まないため）。V3 が違えば Surprises に書く。V2 の記録は、後の段階で「値が無いときの動き」に変わったことを確かめるための比較の元にする。あわせて、絞る値を除いた要求（値が無いとき）も 1 回送って記録し、後の段階の V2 の期待値にする。
   注意: 値が無いと対象が広がる操作が 2 つある（Surprises の着手時の項）。完全な削除（`a=64`）は `id` が無いとゴミ箱の全件を消すので、ゴミ箱に対象のほかの文書も入れた状態で送り、消えた行をすべて控える。ファイルブラウザの書く操作は `folder` が無いとルートのフォルダが対象になるので、対象のフォルダとルートの両方のファイルの一覧を控える（ルートに同じ名前のファイルを置く場合と置かない場合を分ける）。
7. 判定表の件数（get / post / any / `manager()->action` / 呼び出し側へ移す）と、仕様変更の印の付いた行を、Progress の M0 の行に書く。基準のコミットとシナリオの数を Artifacts and Notes に書く。

M1 `any_*var()` と決まりの土台（動きは変えない）

8. `manager/includes/helpers.php`:
   - `any_intvar` / `any_uintvar` / `any_strvar` / `any_textvar` / `any_boolvar` / `any_choicevar` / `any_idsvar` を足す（`to_*(anyv($key), …)` を呼ぶ形。既定値と引数の並びは `request_*` と同じ）。コメントは「GET と POST の両方から届く値だけに使う（理由は request-input.md の K1〜K5）」。
   - `request_*var()` の中身を、対応する `any_*var()` を呼ぶだけにし、「#1070 の M8 で消す」とコメントを書く。
   - `abort_if_invalid_id($value, $required = false)` にする（`$value === null || '' || '0'` で `$required` が false なら通す、`to_intvar($value)` が 0 ならエラー。今の判定と同じ）。コメントに「受け取り元は呼び出し側で選ぶ」と書く。
9. 呼び出しを書き換える（動きは変えない）: `manager/actions/document/mutate_content/functions.php:514` と `manager/includes/extenders/ex_managerapi.php:762`（`openElementForm()`。エレメントの 6 つの画面の確かめは、ここにまとまっている）の `abort_if_invalid_id('id', true)` を `abort_if_invalid_id(anyv('id'), true)` にする。呼び出しはこの 2 か所だけで、判定表ではどちらも any（K2）なので、M2・M3 でも `anyv('id')` のまま残る。
10. `.github/scripts/security-lint.php`: `REQUEST_FUNCS`（237 行）に `any_strvar`・`any_textvar` を、244 行の一覧に `any_intvar`・`any_uintvar` を足す。先頭のコメントの関数の名前もそろえる。
11. `assets/docs/request-input.md`:
    - 「2 種類のヘルパー」と「受け取り元の選び方」の表の `request_` を `any_` にし、「`request_*var()` は #1070 で `any_*var()` に改めた（M8 で消す）」と書く。
    - 「受け取り元の選び方」を書き直す: 値の置き場所で選ぶ（URL のクエリは `get_`、本文は `post_`）。POST のリクエストでもクエリの値は `get_` で読む（`EvoCsrf.post(url)`・`data-evo-post`・`formaction` のクエリ・`action` の無いフォームの今の URL）。`any_` / `anyv()` を残してよいのは K1〜K5 だけ（Decision Log の 5 つを、例のファイルとともに書く）。守りの判定（K3）は処理より狭く読まない。画面の側で振り分けの番号 `a` を読み直さず `manager()->action` を使う。公開側で `post_` に絞ると `sanitize_gpc` の無害化が外れる。
    - 名前の対応の表: `$_GET`→`getv()`/`get_*`、`$_POST`→`postv()`/`post_*`、`$_REQUEST`→`anyv()`/`any_*`（GET と POST だけ、cookie は読まない。cookie は `cookiev()`）。
    - 「置き換えの表」の `request_idsvar('depid')` の例を、判定どおりの名前（`post_idsvar('depid')`）に直す。
    - 「関連」に、この ExecPlan のパスを足す。
    - `assets/docs/deprecations.md` の `input_*()` の行（200 行）が置き換え先に挙げている `request_` のヘルパーの名前を、`any_` にする。
12. AGENTS.md の「スーパーグローバル変数の禁止」: `$_REQUEST` の行を「`anyv()`（GET と POST の両方から届く値だけ。多くは `getv()` / `postv()` を選ぶ。cookie は含まない）」にし、型つきの例を `get_intvar()` / `post_strvar()` / `any_boolvar()` にする。選び方の詳細は `assets/docs/request-input.md` を参照、と書く（詳細は書き写さない）。
13. 確かめる。
    - `docker run --rm -v "$PWD":/app -w /app php:7.4-cli php <work>/1070-m1-helpers.php` と、標準の版の `<dc> exec app php <work の写し>` で、`any_*var()` と `request_*var()` が同じ入力（`null`・`''`・`'0'`・`'abc'`・配列・正常な値・GET だけ・POST だけ・両方）で同じ値を返し、`abort_if_invalid_id()` が今と同じ値で止まる・通ることを確かめる（`error_reporting(E_ALL)` で警告も FAIL）。期待: すべて PASS。
    - `php .github/scripts/security-lint.php` が `0 violations`。`any_strvar()` を SQL に埋め込んだ一時ファイルで sql-embed の違反が出ることを確かめ、消す。
    - M0 のシナリオを V1 だけ流し、M0 と同じ結果。`smoke.js` が全 PASS。
    - `doc-maintainer` の手順（`/doc-audit`）で、変えた文書に無効な参照やパスの表記ゆれが無いことを確かめる。

M2〜M7 ディレクトリごとの書き換え（各段階で同じ手順）

14. 判定表のその段階の行を、上から順に書き換える。
    - get / post: `request_intvar('x')` → `get_intvar('x')` など、`anyv('x')` → `getv('x')` / `postv('x')`。
    - any: `request_*` → `any_*`。`anyv()` はそのまま。
    - `manager()->action`: `request_intvar('a')` → `(int) manager()->action`（`switch` や `===` で比べている箇所。hidden の値に出すものも同じ）。
    - 呼び出し側へ移す: `ManageActions::dirOrFail()`（M6。判定表の M6-06）。`ManagerAPI::isAllowed()` は要相談 1 の結論による。
    書き換えた行の「済」に段階の名前を書き、PR の本文に、その段階で any に残した行と理由（K1〜K5）、仕様変更の印の付いた行を表で写す。
15. 段階ごとの注意（判定表に無い作業）:
    - M2: `manager/includes/cli/commands/export-site.php:97` のコメントの `request_intvar('a')` を `manager()->action` に直す。`log.class.inc.php` は、引数で `$action` が渡らないときに `manager()->action` を使う。`manager/includes/helpers.php:285-286`（`manager_is_safe_mode_request()`。Concrete Steps 2 の grep の外）を `postv()` にする。`ManagerAPI::openElementForm()` の `id`（`ex_managerapi.php:762-763`）は any（K2）で、`request_intvar('id')` を `any_intvar('id')` に改めるだけ。`ManagerAPI::isAllowed()` の `pid`（`ex_managerapi.php:1764, 1769`）は、要相談 1 の結論のとおりにする。
    - M3: 文書の編集画面の 4 ファイルは `any_intvar()` への改名が大半なので、grep で 1 行も取りこぼしていないことを確かめる。`fields.php:315` のコメントの中の名前もそろえる。移動の画面は、`id` を get に、`batch` を any（`anyv('batch')` のまま）にする。
    - M4: エレメントの 6 つの画面は、`request_intvar('a')` を `(int) manager()->action` にするだけ（`id` は M2 の `openElementForm()` が読む）。モジュールの依存関係の画面（`a=113`）は `id` を any に残し、`op`・`type`・`newids`・`depid` を post にする。守りの判定（`isCsrfProtectedAction()` の `op`）は any のままで、処理より広い。
    - M5: `login.processor.functions.php:586` を `input('rememberme')` にする（`input()` と同じく本文から読む）。アクセス権の 2 つの処理は、`operation` を `any_choicevar()` で読み、各 `case` の中の値を判定表のとおり get / post で読む。完全な削除（`remove_content.processor.php`）の `id` は、要相談 2 の結論のとおりにする。
    - M6: `PickerScope.php` の `type` と `api.php` の `scope`・`action` は K5 で残す。`folder`・`foldersOnly` は操作ごとに、今の JS が送る場所に合わせて get か post に絞る（Decision Log。書く操作の `folder` は要相談 3 の結論のとおり）。`ManageActions::dirOrFail()` は `folder` を引数で受ける形にし、readText は `getv('folder', '')`、saveText・newfile・unzip は `postv('folder', '')` を渡す。本文が `post_max_size` を超えたとき（`api.php` の `too_large` の分岐）に、管理モードの要求がピッカーとして扱われないこと（`scope` を URL から読めること）も V1 に入れる。TinyMCE7 の貼り付けのアップロード（`type` を本文だけで送る）も V1 に入れる。
    - M7: 公開側で post に絞る行は、公開側の QuickManager の TV の保存でも通る M7-07 だけ（int として読むので、無害化の有無で結果は変わらない）。ほかに公開側で絞るのは get だけなので、無害化の有無は変わらない。WebLogin の呼び出しは `assets/snippets/weblogin/snippet.weblogin.php` ほかのファイルにあり、既存のサイトにもそのまま反映される。
16. 確かめる（各段階）。
    - M0 のシナリオのうち、その段階で触れた画面・操作のものを V1・V2・V3 で流し、`<work>/1070-<段階>.tsv` に書く。期待は Validation and Acceptance の表のとおり。前の段階で触れたシナリオも V1 だけ流し直し、変わっていないことを確かめる。
    - 変えたファイルを `docker run --rm -v "$PWD":/app -w /app php:7.4-cli php -l <ファイル>` で構文チェックする。
    - `php .github/scripts/security-lint.php` が `0 violations`、`smoke.js` が全 PASS、システムログ（`temp/logs/system/`）に `error` 以上の行が増えていない。
17. コミットして PR を作る（前の段階のブランチを base にする）。PR の本文に判定表のその段階の行を写す。外部から呼ばれうる行を絞った段階は `仕様変更` を付ける。

M8 `request_*var()` を消して仕上げる

18. `grep -rnE '\brequest_[a-z]+var\(' --include=*.php --include=*.tpl --include=*.inc manager assets install` が 0 件であることを確かめ、`helpers.php` から `request_*var()` の 7 つを消す。`.github/scripts/security-lint.php` の一覧から `request_*` を消す。
19. `assets/docs/request-input.md` から「M8 で消す」などの経過の記述を消し、`any_` の説明だけにする。AGENTS.md に `request_` が残っていないことを確かめる。
20. 横断で確かめる。標準の PHP と PHP 7.4（`references/environment.md` の「ほかの PHP の版で検証するとき」のとおり `FROM php:7.4-apache` にしたイメージ）で、M0 の全シナリオを V1・V2・V3 で流す。PR の本文に、`仕様変更` の項目（外部から本来と違う場所に送っていた値が読まれなくなる箇所の一覧と、`request_*var()` の置き換え先）と、リリースノートの文案を書く。

想定のコミット（Conventional Commits、日本語）:

- M0: `docs(plan): #1070 の受け取り元の判定表を足す`
- M1: `feat(helpers): GET と POST の両方を読む型つきヘルパーを any_*var() として足す`、`refactor(helpers): abort_if_invalid_id() が確かめる値を受け取るようにする`、`ci(security-lint): any_*var() を検出の対象に入れる`、`docs(request): 受け取り元を値の置き場所で選ぶ決まりにする`
- M2〜M7: `refactor(<範囲>): リクエスト値を実際の入口に合わせて GET か POST から読む`（範囲は `manager`・`document`・`element`・`processors`・`filepicker`・`assets` など）。ついでの修正は別のコミット（例: `fix(login): ログイン状態の保持を入力の読み方とそろえる`、`refactor(manager): isAllowed() がリクエストを読まないようにする`）
- M8: `refactor(helpers): request_*var() を消し、名前を any_*var() にそろえる`

## Validation and Acceptance

検証環境は `adaptive-validation-runner` スキルの手順で立てる。比べる相手は M0 の記録（main）で、同じ DB の状態（`<work>/1070-fixture.sql`）から流す。

各段階で観察する結果:

| 型 | 送り方 | 期待（M2〜M8） |
| --- | --- | --- |
| V1 | 今の画面と同じ形（リンク・フォーム・JS が送るのと同じメソッド・クエリ・本文） | M0 と同じ状態・`Location`・本文の要約・フォームの欄・DB の行。違えば判定の誤りとして直す |
| V2（any に残した値） | 値をもう一方の場所へ移す | M0 と同じ（両方から読む） |
| V2（get / post に絞った値） | 値をもう一方の場所へ移す | 値が無いときの動き（既定値・「id が無い」のエラー・新規の画面など）になる。M0 で記録した「値を除いた要求」の結果と一致すること |
| V3 | V1 に同じ名前の cookie を足す | V1 と同じ（cookie の値で結果が変わらない） |

V1 には、絞った経路だけでなく、同じ処理を通る今の経路を必ず含める。例: 文書の編集画面はリンクで開く・新規（`a=4&pid=`）・テンプレートの切り替えで自分自身へ送る・保存に失敗して戻る、の 4 通り。アクセス権の処理はフォームの追加・名前の変更と、ボタンの削除・関連の解除の両方。ファイルブラウザはピッカーと管理モード（`scope=manage`）の両方で、読む操作と書く操作。QuickManager は公開側からの編集・新規・ログアウト。

完了とみなす観察結果:

- `grep -rnE '\brequest_[a-z]+var\(' --include=*.php --include=*.tpl --include=*.inc manager assets install .github` が 0 件。
- `grep -rnE '\banyv\(|\bany_[a-z]+var\(' --include=*.php --include=*.tpl --include=*.inc manager assets install`（`helpers.php` の定義を除く）の行が、判定表で any にした行とちょうど一致する。
- M0 の全シナリオが、標準の PHP と PHP 7.4 で上の表のとおり。`smoke.js` が全 PASS。システムログに `error` 以上の行が増えていない。
- `php .github/scripts/security-lint.php` が `0 violations`。
- `assets/docs/request-input.md` に受け取り元の選び方（値の置き場所、K1〜K5）と名前の対応（`getv`/`get_*`・`postv`/`post_*`・`anyv`/`any_*`・`$_REQUEST`）があり、AGENTS.md の「スーパーグローバル変数の禁止」が同じ名前で書かれ、request-input.md を参照している。

## Idempotence and Recovery

各段階は独立した PR にし、判定表の「済」の列で進み具合を残す。中断したら、Progress の未完了の段階と、判定表の「済」が空の行から再開する。M1 から M7 までは `request_*var()` が `any_*var()` の別名として残るので、途中の段階で止まっても動きは壊れない。M8 は、M2〜M7 がすべて済んで grep が 0 件になってから行う。ある段階で V1 が M0 と違ったら、その段階の PR を戻せば元に戻る（前の段階には影響しない）。

M0 の記録（`<work>/1070-*.json`・`*.tsv`・`*.sql`・`*.js`）はジョブの一時領域にあり、消えることがある。消えていたら、Artifacts and Notes の基準のコミットで検証環境を立て、`1070-scenarios.json` から取り直す（シナリオの定義も消えていたら、判定表からもう一度作る）。

## Artifacts and Notes

- Issue: #1070（ラベル `refactor`・`仕様変更`）
- 判定表: `.agent/plans/archive/2026-12-07-request-source-narrowing-inventory.md`（2026-12-06 に作った。先頭に件数・要相談・送り手が本体に無い行の一覧）
- 前段: #1059（`.agent/plans/archive/2026-11-07-typed-request-helpers.md`）、#1073（`anyv()` が cookie を読まないようにした。08bf5f763）
- 参考にした進め方: `.agent/plans/archive/2026-11-09-user-settings-allowlist.md`（M0 で修正前の結果を記録して完全一致で比べる）
- 基準のコミット: f6499c503（main の取り込みのあと、判定表を合わせたコミット。M1 の前に修正前の記録をここで取り直した。詳しくは `1070-README.md`）。判定表を作ったときは 7504536139d06465ea9a2a3eabe81e468363525a（origin/main、2026-12-05 のコミット）。計画時は 6ef1f76d3（2026-11-10）。#1059 は CLOSED（2026-11-06）
- シナリオ: 149 本（M2 36・M3 16・M4 21・M5 33・M6 20・M7 23。1 回で 533 要求、約 13 分）。判定表の 128 行のうち 126 行を網羅（外れたのは、本体に呼び出し元の無い M2-14 と、コメントだけの M2-27）。シナリオ・流すスクリプト・DB の控え・M0 の結果は `.agent/plans/archive/2026-12-07-request-source-narrowing-m0/`（使い方は同じ所の `1070-README.md`。結果の中身の出力はリポジトリの外に置く）。M0 は main 750453613 で 2 回流して差 0（f6499c503 で取り直したときも 2 回流して差 0）、V3 は全シナリオで V1 と同じ、V1 がエラーになるのは CSRF のトークンが無いことを確かめるシナリオ（403）だけ
- 計画を置いた PR のブランチ: `docs/plan-1070-request-source-narrowing`（Issue に紐づけない。計画だけを置くもの）
- ブランチ: M0・M1 は、着手時に `gh issue develop 1070 --name refactor/1070-request-source-narrowing` で作る（計画時に一度作ったが、着手を 1.3 リリース後に回したので消した）。M0・M1 の PR は、紐づいたブランチの PR がマージで Issue を閉じるのを避けるため、同じコミットを紐づけないブランチ `refactor/1070-m1-helpers` に push して出す（2026-12-06）。M2 以降は `refactor/1070-m<番号>-<範囲>`（例: `refactor/1070-m2-entry`）を前の段階のブランチから作り、PR の base も前の段階のブランチにする

## Interfaces and Dependencies

- 足す関数（`manager/includes/helpers.php`）: `any_intvar($key)`・`any_uintvar($key, $default = null)`・`any_strvar($key, $default = '')`・`any_textvar($key, $default = null)`・`any_boolvar($key, $default = false)`・`any_choicevar($key, array $choices, $default)`・`any_idsvar($key)`。戻り値は今の `request_*var()` と同じ。
- 変える関数: `abort_if_invalid_id($value, $required = false)`（キーではなく値を受け取る。1.3.0J で配布済みなので `仕様変更`。`deprecations.md` に記録）、`ManageActions::dirOrFail(PathResolver $resolver, $folder)`（M6。private。`folder` を引数で受け取る）。`ManagerAPI::isAllowed()` は、本体に呼び出し元が無いので、形を変えるか・残すか・消すかを要相談 1 で決める（計画時の案は `isAllowed($id, $pid = 0)`）。
- 消す関数（M8）: `request_intvar`・`request_uintvar`・`request_strvar`・`request_textvar`・`request_boolvar`・`request_choicevar`・`request_idsvar`。`request_intvar()` は 1.2.0J から、ほかの 6 つは 1.3.0J から配布しているので、外部の拡張が呼んでいると Fatal error になる（`仕様変更`。7 つとも消すと決めた。Decision Log）。
- 変えないもの: `anyv()` の中身（GET と POST をまとめ、cookie を読まない。公開側では無害化する）、`getv()` / `postv()`、テンプレートの `[[$_REQUEST]]` のタグ、`csrfProtectedActions()` の一覧。
- 外部の拡張への影響: 処理（`manager/processors/`）・ファイルブラウザの API・同梱のスニペットに、本来と違う場所（クエリのはずを本文、本文のはずをクエリ）で値を送っている外部のコードは、その値が読まれなくなる。各段階の PR の `仕様変更` の欄に、送り方を書く。
- 依存: なし（#1059 は完了済み）。同じファイルを触る作業（`manager/processors/permission/` の #1076 など）と並行するときは、段階の範囲が重ならないようにする。
