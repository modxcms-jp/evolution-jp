# ExecPlan: システム設定画面の刷新（検索・カテゴリ・既定値へのリセット・モーダル）

## Purpose / Big Picture

100 近い設定の中から、目的の設定を検索かカテゴリですぐに見つけられ、既定値から変えた設定がひと目で分かり、1 つずつ戻せるようにする。今の作業画面（書きかけの記事など）を残したまま、モーダルで設定を確認・変更できるようにする。

## Progress

- [x] (2027-01-01) 調査、利用者に見える動きの決定、計画の作成
- [x] (2027-01-01) M1: 縦並びのレイアウト、左のカテゴリ、検索（実装・検証・自己レビュー済み）
- [x] M2: 既定値へのリセット（2027-01-01）
- [x] M3: モーダル表示（2027-01-02）
- [x] 全体の検証と文書の仕上げ（2027-01-02）

## Surprises & Discoveries

- 設定の定義は `manager/includes/settings_form.definition.inc.php` に集約済み。定義の作り直しは要らない。
- 編集中の印（`active_users` テーブル）は利用者ごとに 1 行だけ。記事の編集中に設定画面（`a=17`）を開くと、その行が `a=17` に置き換わり、記事の編集中の印が消える。
- シェルのモーダルは、Esc・×・背景のクリックで、未保存でも確かめずに閉じる。未保存の印 `window.documentDirty` は本文の画面のものなので、モーダルでは使えない。
- 保存エラーの `webAlertAndQuit()` は完全な HTML を返す。モーダルの POST の応答がこれだと、`shell.js` の `request()` が `replaceDocument()` でページ全体を書き換え、背後の書きかけも消える。
- モーダルの POST の応答では、`applyModalFragment()` が `refresh` を処理しない（ツリーやメニューが読み直されない）。`refresh=reload` のときは、応答の URL ではなく今の URL を読み直す。管理画面の URL の名前を変えた保存では、今の URL はもう開けない。
- `manager/actions/main/welcome.static.php`（ダッシュボード、`a=2`）は、設定を一度も保存していないサイトで `a=17` へ転送する。`a=17` を `a=2` へ転送するだけだと無限に繰り返す。
- 定義の `default` は、値が空のときの補いにも使われる。`default.config.php` へ移すと、サイトが読む値まで変わる。
- M1 のレビューで、M3 で手を入れる点が分かった。(1) 表示中のカテゴリを覚える場所が Cookie だけで、`remember_last_tab` が 0 だと保存後に先頭へ戻る。(2) `navigation.js` の `scrollToTop()` は、検索欄が上に貼り付いたとき（`is-stuck`）だけ動くので、右の中身だけをスクロールする形では効かない。(3) 狭い幅の規則（`is-narrow`・`is-actions-below`・`body.is-phone #mainPane`）は、`#mainPane` の外のモーダルに当たらない。(4) 検索欄の地と高さ（`60vh`・`100vh`）は、ページの背景と画面の高さが基準。(5) 検索欄で未保存の印から除いているのは `change` だけで、`input` は除いていない。
- Chromium は、ブラウザの「戻る」で欄の値を `load` より後（`pageshow` の時点）に戻す。欄の値を見て表示を決める処理は `pageshow` で行う。
- `content/` の無いサイトでは、`rb_base_dir` の既定値だけが `assets/` になり、両方をリセットすると画像の URL が合わなくなった。
- ブラウザの「戻る」で欄の値が戻っても、条件の行（`data-show-if`）は追随しない（以前から）。M3 で `a=17` の開き方が変わるので、そのときに確かめる。
- 設定をモーダルにすると、背後の編集画面が残るので、画面を移っていたときには起きなかった失い方が出る。検証で見つかったのは、id の重複でラベルが背後の欄を指す、断片でない応答でページごと置き換わる、閉じたあとの取り直しで選択画面から入れた値が消える、の 3 つ。

## Decision Log

本人（yama）が 2027-01-01 に決めたこと:

- 保存したあとは、モーダルを開いたまま「保存しました」の知らせを出し、同じカテゴリを表示し続ける。管理画面の URL・言語・テーマなど、画面の枠に効く設定を変えたときは、管理画面ごと読み直す（モーダルは閉じる）。
- `index.php?a=17` を直接開いたとき・再読み込みしたときは、ダッシュボードの上にモーダルを出す。通常の画面としての表示は残さない。
- 縦並びのレイアウトはシステム設定だけに使う。ユーザー編集画面・プロフィール・Web ユーザーは今の表のまま。
- 1.4 に入れる。
- 全体の構成は VS Code の設定画面に合わせる（検索欄が上、カテゴリが左、項目が右）。
- （2027-01-02）設定を開いている間にほかの人が保存したときは、相手が変えた項目を新しい値で出し直し、項目名を知らせる。ほかの項目の入力は残す。全体を 1 つの値で照合するだけだと、もう一度保存したときに相手の変更を古い値に戻してしまうため。
- （2027-01-02）ブラウザの「戻る」は、設定のモーダルを閉じる。未保存なら確かめる。ほかのモーダルの動きは変えない。
- （2027-01-02）検索中は、VS Code と同じく、左の一覧も当たったカテゴリーと小見出しだけにして件数を添える。一覧を押しても検索は消さない。
- （2027-01-02）見出しの階層は、大見出しの下線と、中見出しの左の線（テーマの色）で示し、項目名には飾りを付けない。余白は内側ほど狭くする（値の正本は `assets/docs/theme-spacing.md` の `.settings-section`）。
- リセットのアイコンは、Windows Terminal の設定画面と同じ配置にする。項目名のすぐ右に戻る矢印を置き、ホバーで薄い地とツールチップを出す。

設計の判断（2027-01-01、Claude。根拠と、選ばなかった案）:

- 保存は今までどおり、全項目をまとめて 1 回で送る。リセットは欄の値を戻すだけで、保存するまで反映しない。項目ごとの自動保存は、組み合わせで確かめる設定（フレンドリー URL と `.htaccess` など）があるので選ばない。
- 検索とカテゴリの切り替えは、全項目を 1 つのフォームに置いたまま、JS で表示だけを切り替える。編集中の値が失われず、保存処理も変えずに済む。サーバーに問い合わせる検索は、項目の数に見合わないので選ばない。
- 既定値の正本は `default.config.php` のまま。無いキーだけ、定義の `default`、言語ファイルの文面の順に引く。定義の `default` を `default.config.php` へ移す案は、サイトの動きが変わるので選ばない。
- パスの既定値も `default.config.php` だけから出し、定義の `defaultPath` は 4 つとも消した（計画では `rb_base_dir` だけ残す予定だった）。`content/` の無いサイトでは、保存のときのフォルダーの確認で止まるので、食い違ったまま保存されない。
- ボタンの文言は、要素のプロパティの表の「既定値に戻す」（`element_prop_reset`）を共用する。
- モーダルの要素は `#mainPane` より前に置き、開いている間は背後を `inert` にする。id が重なっても中の要素が先に当たり、Tab も背後へ抜けない。全モーダルに効く。
- 設定のモーダルを閉じたとき、背後に POST のフォームがあれば取り直さない。入力の有無を見分ける形は、画面の JS が入れた値を見落とした。代わりに、一覧の画面では設定の変更が次に開くまで表示に出ない。
- 同時の編集の照合は、表示したときの値のハッシュをセッションに控え、HTML には番号だけを出す。
- リセットを付けない項目: `password`・`static` の型、押せない（disabled の）欄、既定値がどこにも無い項目、既定値が選択肢に無い項目（消したテンプレートなど）、プラグインの欄。
- 同時編集の防止は、編集中の印ではなく、表示したときの値との照合に変える。`active_users` は 1 行しか持てず、背後の記事の印と両立しないため。
- 段階ごとに PR を分け、M1 → M2 → M3 の順に出す（1 段階を 1 PR）。M1 と M2 は今の画面のままで使え、モーダル化で問題が出ても切り分けられるため。
- カテゴリーは 10 個に組み直した（2027-01-01、本人が決定）。サイト、URL、メール、ユーザーとログイン、管理画面、リソース、エディター、ファイル、キャッシュ、エラーとログ。9 個だったのは、横並びのタブがあふれないように抑えていたため。14 個に分ける案は、1〜2 項目だけの分類ができ、条件で一緒に出る項目（フレンドリー URL とエイリアス）が離れるので選ばなかった。項目の置き場所の正本は `settings_form.definition.inc.php`。
- 検索が条件で隠れた項目に当たったときは、表示させる元の項目に「どれを選ぶと何が表示されるか」の案内を添える。元の項目だけでは、結果に出た理由が分からないため。検索中は、左のカテゴリの選択の表示を外す。

## Outcomes & Retrospective

2027-01-02 に 3 段階とも main に入り、#2680 を閉じた。目的にした 3 つ（検索かカテゴリーで見つける、変えた設定が分かって 1 つずつ戻せる、作業画面を残したままモーダルで変える）は、どれもできるようになった。

計画に無く、本人がお試し環境で触ってから足したもの:

- カテゴリーを 10 個に組み直した（M1）
- 検索中は、左の一覧も当たったものだけに絞り、件数を添える（M3）
- 見出しに線を付け、余白を内側ほど狭くした（M3）

残したこと:

- 一覧など、POST のフォームがある画面の上で設定を変えると、背後の表示は開き直すまで変わらない
- Chrome で `a=17` を直接開き、何も操作せずに「戻る」を押すと、モーダルを閉じずに前のページへ移る
- 実機のスマートフォン・Safari・スクリーンリーダーでは確かめていない
- 項目名と説明の文言は #2706 で直す

## Context and Orientation

用語: 「シェル」は、ヘッダー・ツリー・本文を 1 ページに描き、本文（`#mainPane`）だけを入れ替える管理画面の枠（`manager/media/script/shell.js` の `EvoShell`）。「断片」は、シェルが差し込む本文だけの HTML（応答ヘッダー `X-Evo-Pane: 1`）。「シェルのモーダル」は、断片を重ねて表示する `#evoShellModal`。`a=17` などは管理画面の画面や処理の番号（アクション）で、`a=17` がシステム設定の表示、`a=30` が保存、`a=2` がダッシュボード。「差し戻し」は、保存エラーのときに入力を残して画面へ戻すこと。

関係するファイル:

- `manager/actions/tool/mutate_settings.dynamic.php`（画面）、`manager/actions/tool/mutate_settings/functions.js`（コンテンツタイプの追加、言語の文面の読み込み、条件の行 `data-show-if` の出し入れ）
- `manager/includes/settings_form.definition.inc.php`（タブ → 小見出し → 行の定義）、`manager/includes/settings_form.class.inc.php`（`EvoSettingsForm`。HTML にする。`scope` が `system`・`user`・`profile`・`web`）
- `manager/includes/field_row.class.inc.php`・`manager/media/style/common/field_row.tpl`（行の部品 `EvoFieldRow`。今は `tr` だけ）
- `manager/processors/save_settings.processor.php`（保存）、`manager/includes/default.config.php`（既定値の正本）
- `manager/media/style/common/shell.css`・`theme-base.css`・`narrow.css`
- `.github/validation/smoke-settings.js`（Playwright のスモーク）、`tests/Unit/SettingsFieldNamesTest.php`

着手の前に読む文書: `assets/docs/global-settings.md`、`manager-shell.md`、`manager-form-row.md`、`manager-components.md`、`manager-narrow.md`、`manager-notice.md`、`theme-variables.md`、`ui-wording.md`（いずれも `assets/docs/`）。

## Plan of Work

### M1: 縦並びのレイアウト、左のカテゴリ、検索

本文の画面のまま、中身を作り替える。

`EvoFieldRow` に、`div` で「項目名（と `label_extra`）→ 説明 → 入力欄」の順に縦に並べる形を足す。tpl を `field_row_stacked.tpl` に分け、`render()` の引数のキー `stacked` で選ぶ。`data-field`・`data-field-part` は今の行と同じに付ける。`EvoSettingsForm` は `system` のときだけこの形を使い、`user`・`profile`・`web` の HTML は 1 バイトも変えない。

システム設定のタブは、`tabpane.js` をやめて `<section class="settings-category" id="settingsTab…">` にする。左の `<nav>` は同じ定義から作り、タブを大分類、小見出しをその下の項目にする。大分類を押すとそのカテゴリだけを表示し、小見出しを押すとその位置へ移る。選択中の項目には `aria-current` を付ける。最後に見ていたカテゴリは、設定 `remember_last_tab` が 0 でなければ、今のタブと同じ期間（ブラウザのセッション）覚える。カテゴリの分け方は Decision Log の 10 個にする。

プラグインの欄は、各イベントの出力を今と同じカテゴリの末尾に、今の表で包んだまま出す。`OnSystemSettingsRender` の出力は、出力があるときだけ、最後のカテゴリ「プラグイン」に置く。タブの JS の変数 `tpSettings` は無くなるので、`assets/docs/deprecations.md` に書く。

検索欄はカテゴリと中身の上に固定する。項目名・説明・設定キーに加え、カテゴリ名と小見出しも対象にする。NFKC でそろえて小文字にし、空白で区切った語をすべて含む項目を、全カテゴリからカテゴリ名付きで表示する。条件で隠れている項目（例: SMTP を選んでいないときの `smtp_host`）に当たったときは、それを表示させる元の項目（`email_method`）を結果に出す。件数を `aria-live` で知らせ、0 件のときはその旨を出す。検索欄には `name` を付けず、Enter で送信しない。IME の変換中は絞り込まない。Esc は、語があれば検索を消すだけにして `preventDefault()` する（M3 でモーダルが閉じないように）。

表示の切り替えには専用の属性 `data-search-miss` と CSS を使い、`data-show-if` が書き換える `style.display` とは混ぜない。JS は `manager/actions/tool/mutate_settings/` に `navigation.js` として分ける。

狭い幅では、左のカテゴリを検索欄の下の `<select>` に替える。見た目は VS Code の設定画面（2027-01-01 に本人が示した画面）に合わせる。

- 検索欄は、カテゴリと中身の両方にまたがる全幅で、いちばん上に置く。
- 左のカテゴリと右の中身は、細い縦線 1 本で分ける。大分類は開閉の矢印を持ち、選んだ大分類だけ小見出しを開く。選択中は文字の太さで示す。
- 右の先頭に、カテゴリ名を大きな見出しで出す。
- 項目は、太字の項目名、説明、入力欄の順に左をそろえて縦に並べる。項目の間は罫線ではなく広めの余白で分け、ホバーとフォーカスのある項目だけに薄い地を敷く。
- 入力欄は中身に合う幅にとどめ、全幅に広げない。

VS Code にある「よく使用するもの」・対象の切り替え（ユーザー／ワークスペース）・検索の履歴や絞り込みのボタンは、要件に無いので作らない。変更済みを示す左の縦線も付けない（M2 の戻る矢印が同じ役割を持つ）。はい／いいえは、送る値を変えないよう今のラジオのままにし、横に並べる。

説明の字は小さくしない。色と余白はテーマの変数を使う。

### M2: 既定値へのリセット

`EvoSettingsForm` に、行の既定値を保存の形で返すメソッドを 1 つ作る。引く順は `default.config.php` → 定義の `default` → `lang_text` の言語の文面。パスは `[(base_path)]` の形にそろえる。欄の形への変換は、今ある `toInput` を使う。行に `data-default` として出し、`label_extra` の位置にリセットのボタンを置く。

`path` の型が持つ独自のリセットボタンは、共通のリセットに置き換える。既定値の表示は残し、`default.config.php` の値を出す。

JS は `reset.js` に分ける。欄の種類ごとの「今の値を読む・値を入れる」は、表（種類 → 関数）で持つ。欄が変わるたびに既定値と比べ、違うときだけボタンを表示する。戻したあとは `change` イベントを発火させ、条件の行・未保存の印・テンプレートの一括変更の選択を追随させる。コンテンツタイプは並びを無視して比べ、戻すときは一覧も作り直す。`functions.js` の `updateContentType()` は、`documentDirty` を直接立てずに `change` を発火する形に直す。

ボタンは `<button type="button">`、ツールチップと `aria-label` は「既定値に戻す」（英語は Restore the default value）。矢印は SVG、色はリンクの色の変数（`--color-link`）を使い、ホバーとフォーカスで薄い地を出す。隠れるときにフォーカスを失わないよう、押したあとは入力欄へフォーカスを移す。

### M3: モーダル表示

開く入口は `EvoShell.navigate()` の 1 か所で受ける。モーダルで開く画面の番号（17）はサーバー側の定数を正本にし、`header.inc.php` が JS に渡す。未保存の確認より前に `openModal()` へ振り分けるので、書きかけの記事があっても確認は出ない。メニュー・ダッシュボード・コマンドパレット・文言の中のリンクは、そのまま使える。

シェルの外から `a=17` を開いたとき（`isEvoPaneRequest()` が false）は、権限を確かめてから `index.php?a=2&open=settings` へ転送する。ダッシュボードは `open=settings` を受けるとモーダルを開き、閉じたら `history.replaceState()` で `open` を消す。受ける値は `settings` だけ。ダッシュボードの新規インストール直後の転送は、`open=settings` が付いていないときだけ行い、転送先も `a=2&open=settings` にする。

モーダルの大きさは、断片の側で選べるようにする（フォームの `data-modal-size="large"`）。large は幅 `min(1200px, 90vw)`・高さ `85vh` の固定とし、カテゴリや検索で高さが変わらないようにする。スクロールは右の中身だけにする。スマートフォンでは全画面にする。狭い幅の判定は今 `#mainPane.is-narrow` なので、モーダルにも同じ判定を付ける。フォーカスはモーダルの中で循環させ、開いたら検索欄に置く。

未保存の確認は、フォームに `data-unsaved-guard` を付けたモーダルだけで行う（検索欄しかないピッカーなどで確認を出さないため）。中の `input`・`change` で、モーダル専用の印を立てる。検索欄は数えない。×・Esc・背景のクリック・キャンセル・モーダルの中から別の画面へのリンクは、すべて同じ閉じる処理を通し、印があれば `EvoDialog.confirm()` で確かめる。差し戻しの画面は、初めから印を立てる。印があるあいだは `beforeunload` でも確認を出す。

保存の応答は次の形にする。

- エラー: `webAlertAndQuit()` をやめ、入力を残して `manager()->noticeDialog()` で理由を積み、`a=17` へ移る。理由は HTML として出るので、値は `hsc()` する。
- 通常の保存: 知らせを積み、`a=17&refresh=all` へ移る。`shell.js` は、モーダルの最新の応答でも `refresh` を処理するように直す。
- 画面の枠に効く設定（`manager_language`・`manager_theme`・`manager_direction`・`modx_charset`・`manager_activity_bar`・`manager_tree_narrow`・`tree_pane_open_default`）が変わったとき: `a=2&refresh=reload` へ移る。背後に書きかけがあれば、ブラウザが読み直しの確認を出す。
- 管理画面の URL の名前が変わったとき: 今の URL は開けないので、応答の URL（新しい管理画面）へ移る。`shell.js` の読み直しは、応答の管理画面のフォルダーが今と違うときだけ応答の URL を使う。

編集中の印は、`ManagerAPI::PANE_KEEPING_ACTIONS` に 17 と 30 を足して、背後の画面のものを残す。代わりに、画面を表示したときの保存値と今の値を項目ごとに照らし、違えば保存せずに戻す。相手が変えた項目は今の値で出し直して項目名を知らせ、ほかの入力は残す。照らすのは画面で扱う項目だけ（`recent_update` のように画面の外で変わる値は除く）。`a=17` の `editLockedBy()` と文言 `lock_settings_msg` は、使う場所が無くなれば消す。ハッシュの欄の名前は、保存もログへの記録もされない補助の欄として扱う。

## Concrete Steps

検証は Docker で行う。環境の立て方と変数は `.claude/skills/adaptive-validation-runner/references/environment.md` に従う。PHP は 7.4 でも動かす。

M1:

1. 編集: `manager/includes/field_row.class.inc.php`、`manager/media/style/common/field_row_stacked.tpl`（新規）、`manager/includes/settings_form.class.inc.php`、`manager/actions/tool/mutate_settings.dynamic.php`、`manager/actions/tool/mutate_settings/navigation.js`（新規）、`manager/media/style/common/` の CSS、`manager/includes/lang/{ja,en}/settings.php`。
2. テスト: `tests/Unit/SettingsFormTest.php`（新規）で、`system` の HTML に全項目の欄が 1 回ずつ出ること、ほかの 3 つの scope が表のままであることを確かめる。`.github/validation/smoke-settings.js` に検索とカテゴリの切り替えを足す。
3. 実行: PHPUnit とスモーク（コマンドは `assets/docs/testing.md`）。期待: すべて PASS。
4. 変更の前後で、何も変えずに保存したときの `system_settings` を比べる。期待: `settings_version` のほかに差が無い。
5. 文書: `global-settings.md`、`manager-form-row.md`、`manager-components.md`、`manager-narrow.md`、`deprecations.md`。

M2:

1. 編集: `settings_form.class.inc.php`、`settings_form.definition.inc.php`、`mutate_settings/reset.js`（新規）、`mutate_settings/functions.js`、CSS、言語ファイル。
2. テスト: 既定値を引く順、パスの形、MB とバイトの変換（`upload_maxsize`）を単体テストで確かめる。スモークで、`site_name` を変える → ボタンが出る → 押すと既定値に戻りボタンが消える → 保存して DB が既定値になることを確かめる。
3. 型ごと（text・textarea・radio・select・checkboxes・path・content_types・lang_text・template）に 1 項目ずつ、変更とリセットを確かめる。期待: どの型でも、表示と値が一致する。
4. 文書: `global-settings.md`（`data-default` と、リセットを付けない条件）。

M3:

1. 編集: `manager/media/script/shell.js`、`manager/actions/header.inc.php`、`manager/actions/tool/mutate_settings.dynamic.php`、`manager/actions/main/welcome.static.php`、`manager/processors/save_settings.processor.php`、`manager/includes/extenders/ex_managerapi.php`、`manager/media/style/common/shell.css`・`narrow.css`、言語ファイル。
2. 着手の前に、今のモーダル（TV の並び順 `a=117`、親リソースの選択、ファイルピッカー）の開閉・保存・Esc の動きを記録し、変更後と比べる。期待: 差が無い。
3. スモークを、モーダルで開いて保存する形に直し、下の受け入れ条件のうち機械で確かめられるものを足す。`a=17` を開くほかのスモーク（`smoke-manager-url.js` など）も洗い出して直す。
4. 文書: `manager-shell.md`（モーダルの大きさ・未保存の確認・振り分け）、`manager-dialog.md`、`global-settings.md`。

## Validation and Acceptance

Chromium と Firefox で、次を確かめる。

1. 記事の本文を書きかけにしてメニューからシステム設定を開くと、確認なしにモーダルが出る。閉じると書きかけが残っている。別の利用者がその記事を開くと、編集中と知らせて断る。
2. 検索欄に「キャッシュ」「smtp_host」「site_name」を入れると、項目名・説明・設定キーのどれに当たっても出る。カテゴリを切り替え、検索を消しても、変えた値が残る。
3. 既定値から変えた項目だけに戻る矢印が出て、ホバーで「既定値に戻す」と出る。押すと値が戻り、矢印が消える。保存せずに閉じて開き直すと、元の値のまま。
4. 保存すると、モーダルが開いたまま「保存しました」と出て、同じカテゴリが表示されている。テーマを変えて保存すると、管理画面ごと新しいテーマになる。管理画面の URL の名前を変えて保存すると、新しい URL で開く。
5. メールアドレスの欄に不正な値を入れて保存すると、理由のダイアログが出て、入力と背後の書きかけが残る。
6. 未保存で ×・Esc・背景のクリック・キャンセルを行うと確認が出る。やめると入力が残る。何も変えていなければ確認は出ない。
7. 2 人が設定を開き、1 人が保存したあとにもう 1 人が保存すると、上書きせずに、変わった項目の名前を知らせる。続けて保存すると、両方の変更が残る。
8. `index.php?a=17` を直接開いても再読み込みしても、ダッシュボードの上にモーダルが出る。設定の権限が無い人には、今と同じ権限エラーが出る。設定を一度も保存していないサイトでも、転送を繰り返さない。
9. ブラウザの「戻る」でモーダルが閉じ、背後の画面と書きかけは変わらない。未保存なら確認が出る。閉じたあとの「戻る」は、1 回で前の画面へ移る。幅 375px で全画面になり、カテゴリの選択・検索・リセット・保存ができる。Tab の移動はモーダルの中で循環する。
10. 全テーマのライトとダークで、文字・矢印・選択中のカテゴリが読める。ユーザー編集画面・プロフィール・Web ユーザーの設定欄は、変更前と同じ。
11. TinyMCE 7 の設定欄が表示・保存でき、「エディターを使う」を「いいえ」にすると隠れる。

## Idempotence and Recovery

DB のスキーマも既存の設定値も変えないので、マイグレーションは無い。どの段階も、PR を取り消せば前の画面に戻る。中断したときは Progress の最初の未完了のマイルストーンから再開し、`git log` と PR で済んだ範囲を確かめる。検証では設定を書き換えるので、検証環境の DB だけを使い、終わったら環境を片付ける。

実装と検証が終わったら、その完了を告げ、本人の確認を得てから `.agent/PLANS.md` の完了処理プロトコルに進む。

## Artifacts and Notes

- Issue: #2680
- マイルストーン: 1.4
- ブランチ: `feat/2680-settings-modal`（M1 で使う。Issue に紐づくので、M1 の PR をマージして Issue が閉じたら開き直す）。M2 と M3 は、前の PR のマージ後に main から `feat/2680-settings-reset`・`feat/2680-settings-modal-view` を作る
- PR: M1 は #2697、M2 は #2718、M3 は #2720（すべてマージ済み）。1 段階を 1 PR。M1 と M2 は `Refs #2680`、M3 で `Closes #2680`
- M1 と M3 は使い勝手が変わるので、マージの前に本人がお試し環境で触る

想定するコミット:

- M1: `feat(settings): システム設定を縦並びにし、カテゴリと検索で探せるようにする`
- M2: `feat(settings): 設定を 1 つずつ既定値に戻せるようにする`
- M3: `feat(shell): モーダルの大きさと、未保存の確認を選べるようにする`、`feat(settings): システム設定をモーダルで開く`

## Interfaces and Dependencies

外部のライブラリは足さない。変わる接点は次のとおり。

- `EvoFieldRow::render()`: 引数のキー `stacked` を足す（既定は今の `tr`）
- フォームの属性 `data-modal-size`・`data-unsaved-guard`: シェルのモーダルの共通の仕組み。付けないモーダルの動きは変えない
- プラグインのイベント（`OnSiteSettingsRender`・`OnFriendlyURLSettingsRender`・`OnUserSettingsRender`・`OnInterfaceSettingsRender`・`OnMiscSettingsRender`・`OnSystemSettingsRender`）: 発火の順と、欄の保存のしかた（セッションの `pluginSettingNames.system`）は変えない
- `POST a=30` の欄の名前は変えない
