# ExecPlan: 管理画面の言語ファイルを機能ごとに分ける

## Purpose / Big Picture

約 2,000 の文言が 1 つのファイルに並んでいる管理画面の言語ファイルを機能ごとに分け、文言を探しやすく、直しやすくする。画面に出る文言と、文言を引くコード（`lang()`・`$_lang`）は変えない。

## Progress

- [x] (2026-12-31) 読み込みの経路の調査、読み込み時間の計測
- [x] (2026-12-31) M1: 分けたファイルをまとめて読む仕組みと、ファイルブラウザ（`fb_`）の切り出し
- [x] (2026-12-31) M2: 要素・ロール・変更履歴の切り出し
- [x] (2026-12-31) M3: 静的書き出し・検索・ログイン・設定の診断の切り出し
- [x] (2026-12-31) M4: アップデート・ダッシュボード・グローバル設定の切り出し
- [x] (2026-12-31) M5: 国名（`lang/country/`）と曜日（`lang/locale/`）を同じ形にそろえる

## Surprises & Discoveries

- 用途ごとのファイルは、すでに `lang/ja/validation.php` がある。キー `email` が全体の `ja.php` と重なり、意味も違うので、`$_lang` へまとめてはいけない。同じフォルダーには、TinyMCE 7 が読むサイト独自の `tinymce7.php` も置かれうる。このため、フォルダーの中身を全部読む形にはできない
- `EvoSettingsForm::lexicons()` は `lang/*.php` を言語の一覧として読む。`lang/` の直下に言語以外の PHP を置くと、言語の選択肢に混ざる
- 同じ `lexicons()` は、英語で補わない「その言語だけの文言」も使う（`languagesHavingKey()`）。設定の文言を分けるときは、ここも分けたファイルを含めて読む必要がある
- 読み込み時間（PHP 7.4.33、OPcache 有効、日本語と英語を読んで重ねる、500 回の中央値）は、今の形が 0.026 ms、1 つ分けると 0.016 ms、15 個に分けると 0.064 ms。CLI で測った値で、Web サーバーでは測っていない
- 曜日の英語の既定値が `Sun, Mon, …` と空白入りで、日本語以外のサイトでは `%a` の前に余分な空白が出ていた。M5 で英語の曜日のファイルを作り、空白を無くした
- `array_merge()` は数字のキーを振り直す。国名のキーは国の番号なので、`getLexicon()` にそのまま載せると番号が壊れる
- `.github/validation/smoke.js` の「元に戻す」（ツリーでの移動）の 3 件は、環境が遅いと落ちることがある。知らせが 10 秒で消えるのに、最長 15 秒待ってからボタンを読むため。main でも、読むのを 11 秒遅らせると同じ 3 件が落ちる

## Decision Log

- 2026-12-31 / 本人: #2530 に着手する。まずファイルブラウザの文言から始める
- 2026-12-31 / AI: 分けたファイルは、`getLexicon()` が読むときに 1 つの配列へまとめる。`lang('fb_…')` の呼び出しも、外部のプラグインが `$_lang` を直接読むコードも、そのまま動く。代替案の「使うときだけ、キーの先頭の語でファイルを選んで読む」は、`$_lang` の直読みで文言が欠け、読む時期の管理も要る。「`getLexicon(null, 'fb')` に書き換える」は、呼び出し側をすべて直すことになる。どちらも、減らせる時間が 0.1 ms に届かず見合わない
- 2026-12-31 / AI: まとめるファイルの名前は、コードに一覧で持つ。フォルダーを探す形は、`validation.php`・`tinymce7.php` を巻き込むため採らない
- 2026-12-31 / AI: ファイルの名前は機能の名前にし、キーの名前は変えない（`fb_` は `filebrowser.php`）
- 2026-12-31 / AI: いくつもの画面で使う文言、キーが 40 前後までで機能のまとまりがはっきりしないもの（`user_`・`password_`・`resource_` など）は `ja.php`・`en.php` に残す
- 2026-12-31 / 本人: M5 で `lang/country/`・`lang/locale/` の場所も移す。旧い場所の互換の読み込みは残さず、`assets/docs/deprecations.md` に書く。サイトが足したほかの言語の国名のファイル（例: `lang/country/de.php`）は読まれなくなり、国名が英語で出る。`ja`・`en` のサイトには影響しない
- 2026-12-31 / 本人: M1 を PR まで進める
- 2026-12-31 / 本人: ダッシュボードの文言は PR #2611 と重なるので、M3 から外す（M4 で分ける）

## Outcomes & Retrospective

2026-12-31 に M1〜M5 の PR をすべて main へマージし、Issue #2530 を閉じた。

- 11 の機能（ファイルブラウザ・要素・ロール・変更履歴・静的書き出し・検索・ログイン・設定の診断・ダッシュボード・グローバル設定・システムアップデート）の文言を、日英それぞれ `lang/<コード>/` の別のファイルに分けた。国名と曜日も同じフォルダーへ移した
- どの段階でも、まとめた後の配列は分ける前と完全に一致した。日英で画面を操作し、キー名がそのまま出ないことも確かめた
- 画面に出る変化は、日本語以外のサイトで日付の書式 `%a` の前の余分な空白が無くなったことだけ
- `smoke.js` の全体は最後まで流していない（M1 で途中まで）。段階ごとに、対象の画面を選んで確かめた
- 途中で見つけた別の不具合は #2623（設定の診断の画面が開けない）で直し、#2629（ManagerManager の公開日の既定値）は Issue に残した

## Context and Orientation

パスはリポジトリのルートから。言語のコードは `ja`・`en` のような値で、設定 `manager_language` に入る。

- `manager/includes/lang/ja.php`・`en.php`: 管理画面の全体の文言。`return ['キー' => '文言', …]` の形で、分ける前はそれぞれ 2,002 キー
- `manager/includes/lang/ja/validation.php`・`en/validation.php`: 入力の検証の文言。`evo()->getLexicon(null, 'validation')` で読む
- `manager/includes/traits/document.parser.utility.trait.php`: `loadLexicon()` が管理画面の起動時に `$_lang` を作る。`getLexicon($langname, $group)` は英語を読んでから指定した言語で上書きする。`readLexiconFile($path)` はファイル 1 つを配列で返す
- `manager/includes/helpers.php` の `lang($key)`: グローバルの `$_lang` から引く。無ければ `getLexicon()` で作る
- `manager/includes/settings_form.class.inc.php` の `lexicons()`: 言語ごとの文言を英語で補わずに読む
- `manager/includes/update_guard.php`: アップデート待ちの画面。公開側でも出るので、`update_in_progress_` のキーは `ja.php`・`en.php` に残す
- `.github/scripts/lang-key-lint.php`: 日英のキーの過不足と、1 ファイルの中の二重定義を調べる。`lang/ja/`・`lang/en/` のファイルも対象
- `tests/Unit/SystemUpdateMessageTest.php`: `ja.php`・`en.php` を直接読むので、対象のキーを移す M4 で読むファイルも変える

## Plan of Work

`getLexicon()` をグループ無しで呼んだときに、`en.php` と英語の分けたファイルをまとめ、その上に、指定した言語の `<コード>.php` と分けたファイルを重ねる。英語をすべて読んでから重ねるので、分ける前の形のまま全部の文言を持つほかの言語のファイル（例: `de.php`）も、今までどおり効く。無いファイルは `readLexiconFile()` が空の配列を返すので、分けたファイルを持たない言語も動く。グループを指定した呼び出しは変えない。

「ある言語の文言を、英語で補わず、分けたファイルも含めて読む」処理を 1 つのメソッドにし、`getLexicon()` と `EvoSettingsForm::lexicons()` の両方で使う。

文言を移すときは、値を書き直さず、元の行をそのまま移す。全体の配列が移す前後で完全に同じことを、日英それぞれで確かめる。

M1〜M5 は 1 つずつ PR を分ける。言語ファイルはほかの作業とも重なりやすいので、前の PR のマージ後に main から次を始める。

## Concrete Steps

M1（コミット案: `refactor(lang): ファイルブラウザの文言を別のファイルに分ける`）。
編集: `document.parser.utility.trait.php`、`settings_form.class.inc.php`、`lang/ja.php`・`en.php`、`lang/ja/filebrowser.php`・`lang/en/filebrowser.php`（新規）、`lang-key-lint.php`、`.github/scripts/tests/lint-selftest.php`、`tests/Unit/`（`getLexicon()` のテスト）、`assets/docs/method-index.md`・`ui-wording.md`・`global-settings.md`。

1. まとめるファイルの一覧（はじめは `filebrowser` だけ）と、1 つの言語を読むメソッドを足し、`getLexicon()` と `lexicons()` から使う。
2. `fb_` で始まる 172 キーを、日英それぞれ移す。
3. lint に、まとめるファイルどうし・全体のファイルとの間で同じキーが定義されていれば違反にする検査を足す（後に読んだ値で黙って上書きされるため）。一覧にあるファイルが日英そろっていることも調べる。まとめない `validation.php` は対象にしない。
4. 文書に、文言を足す場所の選び方と、`lang()` で引けるファイル・引けないファイルの違いを書く。

M2（コミット案: `refactor(lang): 要素・ロール・変更履歴の文言を分ける`）は `element_`（125）・`role_`（90）・`revision_`（69）。M3（同: `refactor(lang): 書き出し・検索・ログインなどの文言を分ける`）は `export_`（77）・`search_`（62）・`login_`（58）・`configcheck_`（56）。M4（同: `refactor(lang): アップデート・ダッシュボード・設定の文言を分ける`）は `system_update`（45。`update_` で始まる残りの 6 キーは、アップデート待ちの画面と別の機能の文言なので移さない）・`dashboard_`（52）・`settings_`・`setting_`（81。ほかに 8 キーあるが、要素・リソースの編集画面のタブの名前と、システム情報の画面の文言なので移さない）。キーの数は 2026-12-31 のもの。どれも、一覧に名前を足し、行を移し、キーを直接読むテストを直す。先頭の語が同じでも別の機能の文言なら移さない。

M5（コミット案: `refactor(lang): 国名と曜日の言語ファイルの置き場所をそろえる`）は、`lang/country/<コード>.php` を `lang/<コード>/country.php`、`lang/locale/ja.php` を `lang/ja/locale.php` へ移す。読むのは `manager/actions/permission/mutate_user/user_form_rows.php` の `userFormCountries()` と、`loadLexicon('locale')`。国の番号を保つため、`array_merge()` ではなく `array_replace()` で重ねる。`lang/country/ja.php` などの名前は公開済みのバージョンに無い（1.3 系までは `japanese-utf8_country.inc.php`）ので、`retired_files.class.inc.php` に足すものは無い。`assets/docs/deprecations.md` の「言語の名前」に置き場所を書く。

各段階で次を流す（PHP は Docker の中で動かす）。

    php .github/scripts/lang-key-lint.php        → 0 violations
    php .github/scripts/tests/lint-selftest.php  → すべて通る
    PHPUnit（assets/docs/testing.md の手順）     → すべて通る

## Validation and Acceptance

- 各段階の前後で、`getLexicon('ja')`・`getLexicon('en')` の結果をキーの順にそろえて比べ、違いが無い
- 分ける前の形の仮の言語ファイル（`fb_` のキーも持つ `de.php`）を置くと、その文言が英語より優先される
- 管理画面を日本語と英語で開き、移した文言の画面（M1 ではファイルブラウザの一覧・アップロード・名前の変更・エラーの表示、ファイルピッカー、ツリーの「ファイル」）に、キー名がそのまま出ない
- グローバル設定の言語の選択肢が「日本語」「English」のままである
- M5 では、ユーザーの編集画面の国の選択肢の番号と名前、曜日の表示が変わらない

すべての段階のマージと検証が終わったら、完了を本人に伝え、確認を得てからアーカイブする。

## Idempotence and Recovery

各段階は独立している。途中でやめても、分けた分とまだ分けていない分の両方が読める。DB と設定は変えないので、PR を revert すれば元に戻る。main と言語ファイルが衝突したら、main の行を正とし、移す対象のキーをもう一度移して、配列の比較をやり直す。

## Artifacts and Notes

- Issue: #2530
- ブランチ: `refactor/2530-lang-filebrowser`（M1、PR #2617）・`refactor/2530-lang-elements`（M2、PR #2618）・`refactor/2530-lang-tools`（M3、PR #2622）・`refactor/2530-lang-settings`（M4、PR #2627）・`refactor/2530-lang-country`（M5、PR #2633）。段階ごとに main から作り、Issue には紐づけない。紐づけると、途中の段階のマージで Issue が閉じる
- 関連: #1151（`lang/ja/validation.php` を作った）
- 並行する作業: PR #2611 が `update_diagnosis_` を `system_update_` に改名した（2026-12-31 にマージ済み）

## Interfaces and Dependencies

`lang()`・`getLexicon()`・`loadLexicon()`・`$_lang` の使い方は変わらない。`manager/includes/lang/ja.php` を直接 `include` するコードからは、移した文言が見えなくなる（リポジトリの中ではテストと lint だけ）。外部のライブラリは足さない。
