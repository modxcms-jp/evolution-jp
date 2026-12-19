# ExecPlan: 言語ファイルの名前と言語の設定の値を言語のコード（ja・en）にする

## Purpose / Big Picture

管理画面・インストーラー・同梱の要素の言語ファイルの名前と、設定 `manager_language`・`fe_editor_lang` の値を、古い MODX の名前（`japanese-utf8`・`english`）から言語のコード（`ja`・`en`）に変える。HTML の `lang` 属性・ブラウザー・TinyMCE と同じ形になり、manifest.json の文言を言語ごとに書く #2143 が、管理画面の言語をそのままキーに使えるようになる。既存のサイトは、アップデートで設定値が `ja`・`en` に移り、古いファイルは消える。

## Progress

- [x] (2026-12-14) M1 本体: 管理画面の言語ファイルの改名・読み込み・設定の画面と保存・名前で分岐する所・設定値のマイグレーション
- [x] M2 インストーラー: `install/langs/` の改名・言語の選択・メールの文面の初期値
- [x] M3 同梱の要素: DocManager・Ditto・eForm・TinyMCE 7
- [x] M4 古いファイルの片付け: `EvoRetiredFiles` の一覧とマイグレーション
- [x] M5 CI・検証のフィクスチャ・docs
- [x] M6 検証（Docker。新規インストール 2 言語・1.3 系からのアップデート・PHP 7.4 と MySQL 5.7）

## Surprises & Discoveries

- `fe_editor_lang` を読む同梱のコードは無い（`git grep fe_editor_lang` は設定の定義・既定値・`default_settings.sql`・フィクスチャだけ）。読んでいたのは 1.2 系までの旧 TinyMCE 3（`assets/plugins/tinymce/functions.php` の `get_lang()` が `japanese-utf8`・`japanese-euc` を `ja` に写し、ほかは `en`）。TinyMCE 7 は `fe_editor_lang` を見ず、`manager_language`（ユーザーごとの設定が重なった値）から UI の言語を決める（`assets/plugins/tinymce7/src/TinyMCE7/Support/Language.php` の `detectUiLanguage()`）。
- TinyMCE 7 の `detectUiLanguage()` は、言語の名前を TinyMCE のコードへ写す表（`japanese` → `ja` など 38 件）と、`-utf8` などを外す正規化を持つ。値が `ja`・`en` になると、表に当たらず「2 文字ならそのまま返す」の分岐で `ja`・`en` が返る。改名のあとは表と正規化は使われない。
- 1.0.0J〜1.0.x の 15 のタグは `japanese-euc.inc.php` と `country/japanese-euc_country.inc.php` も配布していた（`git ls-tree` で全 `release-*` タグを数えた）。
- DocManager は、`config('manager_language')` を読んだあとに `user_settings` を自分で引き直している（`assets/modules/docmanager/classes/docmanager.class.php` の `getLang()`）。動きは変えずに名前だけ直す。
- 国名の言語ファイルの読み方が、ユーザーの編集画面 3 本（`mutate_user`・`mutate_user_pf`・`mutate_web_user`）で少しずつ違う（英語を先に読んで重ねるものと、どちらか一方だけ読むもの）。日本語と英語のファイルはどちらも 241 か国を持つので、結果は同じ。
- 1.3.1J の `manager/includes/lang/` は `return [...]` の形で、旧い `$_lang[...] =` の形ではない。外部のコードが `include` でこのファイルを直接読んで `$_lang` を得る書き方は、改名の前から効いていない。
- eForm は `eform.inc.php` が `$params['language']` を常に埋めていたので、`eForm()` の中で `&language` を書いたかを `isset($language)` では判別できなかった。書いたときだけ渡す形に直した（Decision Log）。
- システムログは、同じ要求の中で同じ文面を続けて出すと 1 件にまとまる。マイグレーションの `Updated the setting` は、`manager_language` と `fe_editor_lang` の両方を移しても 1 件しか出ない（値は両方移っている）。
- アップグレードのフィクスチャ（`upgrade-fixture.js load`）の DB には、パスワード再設定のプラグイン（FMP）が無いので、`smoke.js` のメールの項目はフィクスチャの `migrate` では PASS しない（言語とは無関係）。コードごと上げてアップデーターを通した環境では PASS する。
- 1 ページに eForm を 2 つ置くと、2 つめの出力が 1 つめの設定（formid）になる。`&language` の変更とは無関係で、main でも同じ（今回は調べていない）。
- 新規インストール（日本語・英語）・1.3.1J からのアップデーターのどれでも、ログイン画面の `<html lang>` は固定の `ja`（`manager/media/style/common/login.tpl`）。今回の変更の範囲外。

## Decision Log

- 2026-12-14 / 本人: ファイル名と `manager_language`・`fe_editor_lang` の値を `ja`・`en` にする。ファイルの形は `ja.php`・`en.php`（同梱の fmp の `assets/plugins/fmp/lang/en.php` とそろう）。
- 2026-12-14 / 本人: 既存のサイトの値（`system_settings`・`user_settings`）はマイグレーションで移す（`assets/docs/migrations.md` の「名前だけが変わった値は移してよい」。先例 `manager/includes/migrations/20261107_130000_rename_tinymce_editor_setting.php`）。
- 2026-12-14 / 本人: 古い名前は残さない。古いファイルは `EvoRetiredFiles` で消し、読み替えの互換も置かない。効かなくなるものと書き換え方は `assets/docs/deprecations.md` に書く。
- 2026-12-14 / 本人: 設定の選択肢は「日本語」「English」。各言語ファイルに表示名を持たせる。
- 2026-12-14 / 本人: #2143 より先に行い、manifest のキーも `ja`・`en` にそろえる。
- 2026-12-14 / planner: 表示名のキーは `language_name`。管理画面（`manager/includes/lang/*.php`）とインストーラー（`install/langs/*.php`）の両方に置く。値はその言語での名前（自称）。キーが無いファイルはコードをそのまま出す。代わりに本体に「コード → 名前」の表を持つ案は、言語を足すたびに本体を直すことになるので採らない。
- 2026-12-14 / planner: 言語のコードの形は `/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/`（BCP 47 のハイフン区切り。`ja`・`en`・`pt-BR`・`zh-Hant`）。HTML の `lang` 属性と同じ書き方にし、TinyMCE へ渡すときだけ `-` を `_` にする（TinyMCE の言語ファイルは `pt_BR.js` の形）。地域つきを許しても同梱は `ja`・`en` だけで、形の判定が 1 つ増えるだけ。旧い名前（`english`・`japanese-utf8`）はこの形に合わないので、どこで渡されても言語として扱われない。
- 2026-12-14 / planner: コードの判定とファイルのパスは、`DocumentParser` のトレイト（`manager/includes/traits/document.parser.subparser.trait.php`。`getLexicon()` と同じ場所）に 2 つのメソッドを足して 1 か所にする: `isLanguageCode($code): bool` と `languageFile($dir, $code): string`（`{$dir}{$code}.php` が形に合い実在すればそのパス、ほかは `''`）。今は `preg_match('/^[\w\-]+$/')` と `is_file()` の組み合わせが 7 か所に別々にある（トレイト・`mutate_settings.ajax.php`・`save_user.functions.php`・`save_settings.processor.php`（形の判定なし）・DocManager・Ditto・eForm）。新しいクラスのファイルを作る案は、公開側の要求のたびに読むファイルが増えるので採らない。インストーラーは、選べる言語が `install/langs/` のファイルなので、`get_langs()`（`install/langs/*.php` の一覧）に含まれるかで判定する（形の判定より狭く、一覧にある名前だけを通す）。
- 2026-12-14 / planner: 英語（基準の言語）のコード `en` は、今の `'english'` の書き方と同じく、使う所に文字で書く（定数は作らない）。
- 2026-12-14 / planner: 言語ファイルの中の `lang_attribute`（ja・en）とインストーラーの `language_code` は残す。ファイル名と同じ値になるが、`$modx_lang_attribute`・`[+language_code+]` を読む所が多く（`git grep lang_attribute` で 17 行）、消すのはこの Issue の目的の外。
- 2026-12-14 / planner: マイグレーションで移す値は `japanese-utf8` → `ja`、`japanese-euc` → `ja`、`english` → `en`（大文字・小文字を区別しない）。`japanese-euc` は 1.0.x が配布した日本語で、今は読めずに英語になっている。同じ選択を新しい名前に移す扱いに含める。そのほかの値（外から入れた `german` など）は書き換えず、警告のログを残す（管理画面は英語になる。選び直すよう知らせる）。
- 2026-12-14 / planner: 移す表は `system_settings` と `user_settings`。`web_user_settings` は設定の定義の scope `web` に `manager_language` が無く（`EvoSettingsForm::names('web')`）、行が入らないので見ない。`fe_editor_lang` はグローバル設定だけの項目だが、`user_settings` も同じ文で見る（行が無ければ何も変わらない）。
- 2026-12-14 / planner: TinyMCE 7 の `detectUiLanguage()` の名前の表と正規化は消し、`manager_language` が言語のコードなら `-` を `_` にして返し、そうでなければ `en` にする。`lexicon()` の基準は `english` から `en` にする。プラグインの言語ファイル（`src/TinyMCE7/lang/`）も `en.php`・`ja.php` にし、`.inc.php` の候補を探す所も外す。
- 2026-12-14 / planner: Ditto と eForm で、呼び出しに `&language` を書いたのにその言語のファイルが無いときは、今と同じく英語で出し、加えてシステムログに警告（type 2）を 1 件残す。`&language` を書かずに管理画面の言語を使うときは、ファイルが無くても警告しない（ほかの言語の管理画面で Ditto の訳が無いのは、ふつうのこと）。改名で `` &language=`japanese-utf8` `` の呼び出しが黙って英語になるのを、ログで気づけるようにする。本人に確かめること 2 を見る。
- 2026-12-14 / planner: 国名の言語ファイルの読み方は、`manager/actions/permission/mutate_user/user_form_rows.php` に `userFormCountries(): array` を足して 1 か所にする（英語を読み、言語のファイルがあれば重ねる）。3 本の画面はこの戻り値を `$_country_lang` に入れる。
- 2026-12-14 / planner: 古いファイルの片付けは M4 で 1 本のマイグレーションにまとめる。値のマイグレーションは M1。ファイルの一覧のグループは、フォルダーごとに 3 つ（`manager/includes/lang/`・`install/langs/`・`assets/`）。
- 2026-12-14 / planner: 改名は `git mv` で行い、中身の直しは別のコミットに分けない（同じコミットで `language_name` と先頭のコメントの名前を直す）。git の改名の検出（類似度 50% 以上）で履歴を追える。
- 2026-12-14 / planner: `install/index.php` の mbstring の確認の `<html lang="ja">` は、日本語と英語を並べた固定の文で、言語ファイルを読む前に出す。言語の名前の問題ではないので変えない。
- 2026-12-14 / planner: 同梱の要素の `version` は上げない。変えるファイルはどれも manifest.json の `file`（`snippet.php`・`module.php`・`plugin.php` の 1〜2 行の入口）ではなく、manifest.json は `properties` の説明だけを変える（`assets/docs/migrations.md` の「同梱の要素の manifest.json」）。`element-version-lint.php` で確かめる。
- 2026-12-14 夜 / 本人（「本人に確かめること」1）: アップデートの途中の 2 画面（公開側の「アップデート中」503 と、管理画面のアップデート待ちの画面）だけ、旧い名前（`japanese-utf8`・`japanese-euc` → `ja`、`english` → `en`）を読み替えて日本語のまま出す。読み替えは `manager/includes/update_guard.php` の `evo_update_pending_lexicon()` に置き、この 2 画面の中だけ（互換を重ねない方針。広げない）。マイグレーションのあとは使われない。上の「古い名前は残さない」の、この 2 画面だけの例外。
- 2026-12-14 夜 / 本人（「本人に確かめること」2）: 文書・チャンクに書いた `` &language=`japanese-utf8` `` やプロパティの値は書き換えない。ファイルが無いとき英語で出し、システムログに警告を残す。書き換え方は `deprecations.md` の「言語の名前」。
- 2026-12-14 夜 / 本人（「本人に確かめること」3）: `fe_editor_lang` は値を `ja`・`en` に移すだけ。廃止は別の Issue で決める（メインが起票する）。
- 2026-12-14 / worker: eForm の `&language` を書いたかどうかの判定は、`eform.inc.php` が `$language` を書いたときだけ `$params['language']` に渡す形にした（今までは書かなくても管理画面の言語を `$params['language']` に入れていたので、`eForm()` の中で書いたかが分からない）。値が空文字でも、書いたものとして扱う（ファイルが無ければ英語と警告）。

## Outcomes & Retrospective

- (2026-12-14) M1〜M6 を PR #2244 で入れ、#2144 はそのマージで閉じた。言語ファイルの名前と言語の設定の値を、言語のコード（ja・en）にした。
- 関連して、ログイン画面とロックアウトの画面の html の lang（#2254）と、使われていない設定 `fe_editor_lang` の削除（#2259）を別の PR で入れた。

## Context and Orientation

用語:

- **言語ファイル**: 画面の文言をキーと値の配列で持つ PHP ファイル。管理画面は `manager/includes/lang/<名前>.inc.php`（`return [...]` の形）、インストーラーは `install/langs/<名前>.inc.php`（`$_lang['キー'] = ...` の形）。
- **`manager_language`**: 管理画面の言語の設定。グローバル設定（`system_settings`）と、ユーザーごとの設定（`user_settings`。ユーザーの編集画面・プロフィールの画面）にある。`evo()->config('manager_language')` は、ログインしている管理画面のユーザーの値が重なった値を返す。
- **`fe_editor_lang`**: グローバル設定の「フロントエンドエディターの言語」。選択肢は管理画面の言語と同じ。
- **マイグレーション**: アップデートのときに DB を 1 段だけ新しい形にする PHP ファイル（`manager/includes/migrations/`。`assets/docs/migrations.md`）。アップデーター（`install/`）と `php evo.php migrate` の両方から流れ、終わるとキャッシュを消す。
- **`EvoRetiredFiles`**: 配布から外したファイルの一覧（`manager/includes/retired_files.class.inc.php`）。マイグレーションの `removeRetiredFiles($group)` が一覧のファイルだけを消し、残っていればダッシュボードの設定の確認が知らせる。

今の読み込みの流れ（`manager/includes/traits/document.parser.subparser.trait.php`）:

- `loadLexicon('manager')`（`manager/index.php` が呼ぶ）: `getLexicon(manager_language)` の結果を `global $_lang` に入れ、`$modx_lang_attribute`・`$modx_textdir` を決める。
- `getLexicon($name)`: `english.inc.php` を読み、`$name` が `english` 以外で `^[\w\-]+$` に合えば `{$name}.inc.php` を重ねる。ヘルパーの `lang()` もこれを使う。
- `loadLexicon('locale')`: `lang/locale/{$name}.inc.php` を `include_once`（`$_lc` に曜日の名前）。`DocumentParser::mb_strftime()` が `%a`・`%A` を含む書式で呼ぶ。日付の修飾子は `parseDocumentSource()` の中で動くので、公開側の表示にも効く。
- `loadLexicon($path)`: 外部の拡張のために残っている形。`{$path}{$name}.inc.php` を `include_once`。本体の呼び出しは無い。

DocumentParser の処理への影響: `parseDocumentSource()` の日付の修飾子（`mb_strftime()` の曜日の名前）だけが公開側で言語のファイルを読む。`executeParser()` より前の `manager/includes/update_guard.php`（アップデート待ちの 503）も `getLexicon()` を読む。`prepareResponse()`・`postProcess()` は触らない。キャッシュ: ページのキャッシュの鍵は変わらない。設定のキャッシュ（`system_settings` の写し）は、マイグレーションのあとのキャッシュの消去で作り直される。

言語の名前が出てくる場所（2026-12-14、`git grep` で数えた。`manager_language` を読む PHP は言語ファイルを除いて 19 本）:

| 段 | 場所 | 今 | 直し |
| --- | --- | --- | --- |
| M1 | `manager/includes/lang/japanese-utf8.inc.php`・`english.inc.php` | 名前 | `ja.php`・`en.php`。`language_name` を足す |
| M1 | `manager/includes/lang/country/japanese-utf8_country.inc.php`・`english_country.inc.php` | 名前 | `country/ja.php`・`country/en.php`（中身の形は `$_country_lang[...]` のまま） |
| M1 | `manager/includes/lang/locale/japanese-utf8.inc.php` | 名前 | `locale/ja.php` |
| M1 | トレイトの `loadLexicon()`・`getLexicon()` | `english`・`.inc.php` | `en`・`.php`、`isLanguageCode()`・`languageFile()` を足す |
| M1 | `manager/includes/update_guard.php:16` | `getLexicon('english')` | `getLexicon('en')` |
| M1 | `manager/includes/settings_form.class.inc.php` の `languages()`・`languagesHavingKey()` | `*.inc.php` を数え、表示は `ucwords` | `*.php` のうちコードの形のもの。表示は `language_name` |
| M1 | `manager/includes/mutate_settings.ajax.php` の `getStringFromLangFile()` | 形と `is_file` | `evo()->languageFile()` |
| M1 | `manager/processors/save_settings.processor.php:261` | `is_file`、無ければ `english` | `languageFile()`、無ければ `en` |
| M1 | `manager/processors/permission/save_user.functions.php:136` | 形と `is_file` | 言語は `languageFile()`、テーマは今のまま |
| M1 | `manager/actions/permission/mutate_user.dynamic.php:69`・`mutate_user_pf.dynamic.php:82`・`mutate_web_user.dynamic.php:123` | `!== 'english'` と `_country.inc.php` | `userFormCountries()` |
| M1 | `manager/includes/extenders/ex_modifiers.php:1064`（`wrap_text`） | `!== 'japanese-utf8'` | `!== 'ja'` |
| M1 | `manager/includes/extenders/ex_modxmailer.php:60` | 先頭 8 文字が `japanese` | `=== 'ja'` |
| M1 | `manager/includes/default.config.php:31`・`:40` | `japanese-utf8` | `ja` |
| M2 | `install/langs/japanese-utf8.inc.php`・`english.inc.php` | 名前 | `ja.php`・`en.php`。`language_name` を足す |
| M2 | `install/functions.php` の `browser_lang()`・`includeLang()`・`get_langs()`・`get_lang_options()`・`lang_name()` | 名前・`.inc.php`・`ucwords` | コード・`.php`・`language_name` |
| M2 | `install/connection.servertest.php:8`・`install/sqlParser.class.php:16` | `english` | `en` |
| M2 | `install/instprocessor.php` の `seed_mail_text_settings()` | ファイルを直接 `include` | `evo()->getLexicon($language)` |
| M3 | `assets/modules/docmanager/classes/docmanager.class.php`・`lang/` | `english` | `en`・`languageFile()` |
| M3 | `assets/snippets/ditto/snippet.ditto.php`・`lang/`（`$_lang['language']`）・`README.md`・`manifest.json` の `language` の説明 | `english`・`.inc.php` | `en`・`.php` |
| M3 | `assets/snippets/eform/eform.functions.inc.php`・`eform.inc.php`・`lang/`・`manifest.json` の `language` の説明 | `english`・`.inc.php` | `en`・`.php` |
| M3 | `assets/plugins/tinymce7/src/TinyMCE7/Support/Language.php`・`src/TinyMCE7/lang/`・`docs/TECHNICAL.md` | 名前の表・`english` | コード |
| M4 | `manager/includes/retired_files.class.inc.php`・新しいマイグレーション | — | 古いファイルを消す |
| M5 | `.github/scripts/lang-key-lint.php`・`.github/scripts/tests/lint-selftest.php` | ファイル名 | `ja.php`・`en.php` |
| M5 | `.github/validation/upgrade-fixture-data.sql`・`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` | `japanese-utf8` | 古い値のまま（移すことを確かめる）。ユーザーごとの値を足す |
| M5 | `assets/docs/ui-wording.md:3`・`global-settings.md:19`・`datauri-conversion.md:45`・`migrations.md`・`deprecations.md`・`method-index.md` | 名前 | 新しい名前と変わったこと |

変えないもの: QuickManager+（`assets/plugins/qm/inc/on_web_page_prerender.php` は `getLexicon($manager_language)` を呼ぶだけ）、fmp（`assets/plugins/fmp/lang/en.php` は既に新しい形）、`assets/docs/element-manifest.md` の「多言語のラベルは今は無い」（#2143 で書き換える）。

## Plan of Work

1 本の PR にまとめ、段ごとにコミットを切る。M1 から M3 の途中の段では、改名した側と読む側を同じコミットで直すので、どのコミットでも管理画面は開く（M2 の前は、インストーラーだけが古い名前のまま動く）。M4 は M1〜M3 で改名したファイルの古い名前をまとめて一覧に入れるので、最後に置く。

M1 本体。トレイトに `isLanguageCode()` と `languageFile()` を足し、`getLexicon()` は `en.php` を読んでから `languageFile(MODX_CORE_PATH . 'lang/', $code)` を重ねる（`$code === 'en'` か `''` なら重ねない）。`loadLexicon('locale')` と `loadLexicon($path)` も `languageFile()` で `{$dir}{$code}.php` を読む。言語ファイルを `git mv` で改名し、`language_name`（`日本語`・`English`）を `lang_attribute` の下に足す。`EvoSettingsForm` は、ファイルを 1 度だけ読む静的なキャッシュ（`[コード => 配列]`）を持ち、`languages()` は `[コード => language_name]`、`languagesHavingKey()` は同じキャッシュのキーを見る。保存の検査（`save_settings`・`save_user`・`mutate_settings.ajax`）を `languageFile()` にそろえる。名前で分岐する 3 か所（修飾子・メール・国名）を直す。値のマイグレーション（下の Concrete Steps）を足す。

M2 インストーラー。`install/langs/` を改名し `language_name` を足す。`get_langs()` は `langs/*.php` のファイル名（拡張子を除く）の一覧。`includeLang($code)` は `get_langs()` に含まれるときだけ `langs/{$code}.php` を読み、ほかは `en.php`。`browser_lang()` は `Accept-Language` の先頭の 2 文字が `get_langs()` にあればそれ、無ければ `en`（`ru` → `russian-utf8` の分岐は、ファイルが無く働いていないので消す）。`lang_name()` はセッションに残る値も `get_langs()` で確かめる（古い名前のセッションのまま `manager_language` に入らないように）。`get_lang_options()` は各ファイルの `language_name` を出す（ファイルを関数の中で `include` して `$_lang` を読む）。`seed_mail_text_settings()` は `evo()->getLexicon($language ?: 'en')` で文面を引く。

M3 同梱の要素。各要素の `lang/` を改名する（DocManager・Ditto・eForm は `$_lang[...]` の形のまま）。読む側は `evo()->languageFile($dir, $code)` で探し、無ければ `en.php`。Ditto と eForm は、`&language` を明示したのにファイルが無いとき警告を残す。TinyMCE 7 は Decision Log のとおり。

M4 古いファイルの片付け。`EvoRetiredFiles::groups()` にグループを足し（manager・install と、同梱の要素ごとの 4 つ。計 6）、1 本のマイグレーションからすべて呼ぶ。

M5 CI と docs。lint の対象のファイル名を変え、自己確認の期待値を直す。フィクスチャにユーザーごとの値を足す。docs は表の M5 の行。

## Concrete Steps

作業ディレクトリはリポジトリのルート。PHP は検証用のコンテナで動かす（下の Validation の「準備」で `DC` を定義する）。

### M1 本体

1. 改名:

        git mv manager/includes/lang/japanese-utf8.inc.php manager/includes/lang/ja.php
        git mv manager/includes/lang/english.inc.php manager/includes/lang/en.php
        git mv manager/includes/lang/country/japanese-utf8_country.inc.php manager/includes/lang/country/ja.php
        git mv manager/includes/lang/country/english_country.inc.php manager/includes/lang/country/en.php
        git mv manager/includes/lang/locale/japanese-utf8.inc.php manager/includes/lang/locale/ja.php

   `ja.php`・`en.php` の先頭の DocBlock の `Filename:` を新しい名前にし、`'lang_attribute'` の行の下に `'language_name' => '日本語',`（`en.php` は `'English'`）を足す。

2. `manager/includes/traits/document.parser.subparser.trait.php`:
   - `isLanguageCode($code): bool` — 文字列で `/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/` に合うか。docblock に「言語ファイルの名前と `manager_language` の値の形。旧い名前（`japanese-utf8` など）は合わない」と書く。
   - `languageFile($dir, $code): string` — `isLanguageCode($code)` で、`rtrim($dir, '/') . '/' . $code . '.php'` が `is_file` ならそのパス、ほかは `''`。
   - `loadLexicon()`: 既定を `'en'` に。`locale` とパスの形は `languageFile($path, $langname)` が `''` でなければ `include_once`。
   - `getLexicon()`: 既定を `'en'` に。`readLexiconFile($path . 'en.php')` のあと、`$langname !== 'en'` で `languageFile($path, $langname)` が `''` でなければ重ねる。docblock の「言語の名前」を「言語のコード（`ja` など）」に。
3. `manager/includes/update_guard.php:16` を `getLexicon('en')` に。
4. `manager/includes/settings_form.class.inc.php`:
   - `private static function lexicons(): array` — `scandir(MODX_CORE_PATH . 'lang')` のうち `.php` で終わり、拡張子を除いた名前が `evo()->isLanguageCode()` に合うものを、`readLexiconFile()` で読んで `[コード => 配列]` にし、静的に持つ。コードで `sort` する。
   - `languages()`: `[コード => (string)($lexicon['language_name'] ?? コード)]`。docblock を「lang フォルダの `<コード>.php`。表示名は各ファイルの `language_name`」に。
   - `languagesHavingKey()`: `lexicons()` のキーで判定し、自前の `static $keysByLanguage` と `readLexiconFile` の呼び出しを消す。
5. `manager/includes/mutate_settings.ajax.php` の `getStringFromLangFile()`: `evo()->languageFile(MODX_CORE_PATH . 'lang/', $lang) === ''` なら `''`。
6. `manager/processors/save_settings.processor.php` の `case 'manager_language':` を `if (evo()->languageFile(MODX_CORE_PATH . 'lang/', $v) === '') { $v = 'en'; }` に。
7. `manager/processors/permission/save_user.functions.php`: `$files` から `manager_language` を外し、`if (isset($settings['manager_language']) && evo()->languageFile(MODX_CORE_PATH . 'lang/', $settings['manager_language']) === '') { unset(...); }` を前に置く。コメントは「言語とテーマは読み込むファイルのパスになるので、実在する名前だけを保存する」を残す。
8. `manager/actions/permission/mutate_user/user_form_rows.php` に `userFormCountries(): array` を足す: `$_country_lang = []; include MODX_CORE_PATH . 'lang/country/en.php';` のあと、`$code = (string) evo()->config('manager_language')` が `en` でなく `evo()->languageFile(MODX_CORE_PATH . 'lang/country/', $code)` があれば `include` して重ね、`return $_country_lang;`。3 本の画面の国名の読み込みの塊を `$_country_lang = userFormCountries();` の 1 行にする（`mutate_user.dynamic.php:67-76`・`mutate_user_pf.dynamic.php:79-86`・`mutate_web_user.dynamic.php:120-127`）。
9. `ex_modifiers.php:1064` を `!== 'ja'`、`ex_modxmailer.php:60` を `$is_japanese = evo()->config('manager_language') === 'ja';` に。
10. `default.config.php` の `fe_editor_lang`・`manager_language` を `'ja'` に。
11. 値のマイグレーション: `$DC exec app php evo.php make:migration rename_language_setting_values` で雛形を作り、次を書く（先例 `20261107_130000_rename_tinymce_editor_setting.php` と同じ書き方）。
    - 先頭の docblock: 何を移すか、ほかの値は触らず警告を残すこと。
    - `$map = ['japanese-utf8' => 'ja', 'japanese-euc' => 'ja', 'english' => 'en'];`、`$names = ['manager_language', 'fe_editor_lang'];`。
    - `system_settings`: 名前ごとに `$m->setting($name)` を読み、`strtolower` が `$map` にあれば `$m->saveSetting($name, 新しい値)` と `log('Updated the setting', ['setting' => …, 'old' => …, 'new' => …])`。値が空でも `null` でもなく、マイグレーションの中に書いた同じ形（`/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/`。トレイトを呼ばずにファイルに書く。流れた時点の判定を固定するため）に合わなければ、`log('The setting is not a language code. The manager shows English until it is chosen again', ['setting' => …, 'value' => …], 2)`。
    - `user_settings`（`$m->tableExists('user_settings')` のときだけ）: 新しい値ごとに `UPDATE … SET setting_value='<新>' WHERE setting_name IN ('manager_language','fe_editor_lang') AND LOWER(setting_value) IN ('<古>', …)` を `$m->exec($sql, '<要約>')` で流し、`db()->getAffectedRows()` が 1 以上なら件数をログに。値はすべて固定の文字列だが、組み立ては `db()->escape()` を通す（AGENTS.md）。そのあと `SELECT user, setting_name, setting_value … WHERE setting_name IN (…)` を読み、空でなく形に合わない行があれば、ユーザー ID の一覧を警告のログに。
    - 2 回目は、移す値が無く、警告だけが同じ内容で出る（値を変えないので冪等）。

    期待: `$DC exec app php evo.php migrate:status` に新しい ID が未適用で出て、`migrate` のあとは出ない。

M1 の推奨コミット: `refactor(lang): 管理画面の言語ファイルと言語の設定の値を言語のコードにする`（本文に `Refs #2144`）。

### M2 インストーラー

1. `git mv install/langs/japanese-utf8.inc.php install/langs/ja.php`、`git mv install/langs/english.inc.php install/langs/en.php`。先頭の `Filename:` を直し、`$_lang["language_code"]` の行の下に `$_lang["language_name"] = '日本語';`（`en.php` は `'English'`）。
2. `install/functions.php`: Plan of Work の M2 のとおり `browser_lang()`・`includeLang()`・`get_langs()`・`get_lang_options()`・`lang_name()` を直す。`includeLang()` の第 2 引数 `$dir` は呼び出しが無いので消してよいか `git grep -n "includeLang("` で確かめ、無ければ消す。
3. `install/connection.servertest.php:8` の既定を `'en'`、`install/sqlParser.class.php:16` を `'en'` に。
4. `install/instprocessor.php` の `seed_mail_text_settings()`: `preg_match` と `include $langFile` の 6 行を、`$messages = evo()->getLexicon($language ?: 'en');` にする（コードの形でなければ英語になる）。

   期待: `git grep -n "inc.php" -- install/functions.php` にインストーラーの言語ファイルの行が出ない。

M2 の推奨コミット: `refactor(install): インストーラーの言語ファイルを言語のコードにする`。

### M3 同梱の要素

1. 改名（各 2 ファイル）: `assets/modules/docmanager/lang/`・`assets/snippets/ditto/lang/`・`assets/snippets/eform/lang/`・`assets/plugins/tinymce7/src/TinyMCE7/lang/` の `japanese-utf8.inc.php` → `ja.php`、`english.inc.php` → `en.php`。先頭のコメントのファイル名を直す。Ditto の `$_lang['language']` を `"ja"`・`"en"` に。
2. DocManager `getLang()`: 既定を `'en'`、`preg_match` の守りを `evo()->isLanguageCode()` に（合わなければ `'en'`）、`include $dir . 'en.php'` のあと、`'en'` でなく `evo()->languageFile($dir, $managerLanguage)` があれば `include`。
3. Ditto `snippet.ditto.php:127-132`: `$languageGiven = isset($language);`、`$language = $language ?? evo()->config('manager_language');`。`evo()->languageFile($ditto_base . 'lang/', (string) $language) === ''` なら、`$languageGiven` のとき `evo()->logEvent(0, 2, …, 'Ditto')`（文: 指定した言語のファイルが無いので英語で出したこと、値と `lang/<コード>.php` の場所。ログの context は配列の形）を残し、`$language = 'en'`。`$files['language']` を `sprintf('%slang/%s.php', …)` に。
4. eForm `eform.functions.inc.php:36-49`: `include($snipPath . 'lang/en.php')`。`$languageGiven = isset($language)`、`$form_language = $language ?? config('manager_language', 'en')`。`'en'` でなく `evo()->languageFile($snipPath . 'lang/', $form_language)` があれば読む。無く `$languageGiven` なら警告のログ（Ditto と同じ形、ソース名 `eForm`）。`$isDebug` の文はファイル名を `{$form_language}.php` に。`eform.inc.php:63` の既定を `'en'`。
5. Ditto `README.md:11` の `lang/<language>.inc.php` を `lang/<language>.php`、`:19` の `language` の行を「言語のコード（`ja`・`en`。`lang/` の `<コード>.php`）」「管理画面の言語（`manager_language`）。そのファイルが無ければ `en`」に。Ditto・eForm の `manifest.json` の `language` の `description` を「言語のコード（`ja`・`en` など）。`lang/` にある `<コード>.php` を読みます。」の趣旨に（Ditto と eForm で場所の書き方は今のものに合わせる）。
6. TinyMCE 7 `Language.php`:
   - `detectUiLanguage()`: `manager_language` を読み、`evo()->isLanguageCode()` に合えば `str_replace('-', '_', $code)`、ほかは `'en'`。`$languageMap` と正規化を消す。
   - `lexicon()`: `$languageKeys = ['en']`。`manager_language` が `en` でなく言語のコードなら、`-` の前（`pt`）が `en` 以外ならそれを、続けてコードそのものを足す。
   - `loadLexiconFor()`: 候補から `.inc.php` の 3 行を外す（`{$variant}.php` の 3 か所は残す）。
   - `docs/TECHNICAL.md:71` の「EVO の manager_language を判定」を「`manager_language`（`ja` などの言語のコード。地域つきの `pt-BR` は `pt_BR` にする）」に。

   期待: `$DC exec app php .github/scripts/element-version-lint.php` が `0 violations`。

M3 の推奨コミット: `refactor(elements): 同梱の要素の言語ファイルを言語のコードにする`。

### M4 古いファイルの片付け

1. `manager/includes/retired_files.class.inc.php` の `groups()` の末尾に足す（コメントに、1.0.0J〜1.3.x が配布し、言語のコードへの改名（#2144）で使わなくなったこと）:
   - `'lang_names_2144_manager'`: `dir` `manager/includes/lang/`、`files` `english.inc.php`・`japanese-utf8.inc.php`・`japanese-euc.inc.php`・`country/english_country.inc.php`・`country/japanese-utf8_country.inc.php`・`country/japanese-euc_country.inc.php`・`locale/japanese-utf8.inc.php`
   - `'lang_names_2144_install'`: `dir` `install/langs/`、`files` `english.inc.php`・`japanese-utf8.inc.php`
   - `'lang_names_2144_elements'`: `dir` `assets/`、`files` `modules/docmanager/lang/english.inc.php`・`modules/docmanager/lang/japanese-utf8.inc.php`・`snippets/ditto/lang/english.inc.php`・`snippets/ditto/lang/japanese-utf8.inc.php`・`snippets/eform/lang/english.inc.php`・`snippets/eform/lang/japanese-utf8.inc.php`・`plugins/tinymce7/src/TinyMCE7/lang/english.inc.php`・`plugins/tinymce7/src/TinyMCE7/lang/japanese-utf8.inc.php`

   一覧が全タグの和集合と合うことを確かめる:

        for t in $(git tag | grep -E '^release-1\.[0-9]+\.[0-9]+J(-r[0-9]+)?$'); do git ls-tree -r --name-only $t -- manager/includes/lang install/langs assets/modules/docmanager/lang assets/snippets/ditto/lang assets/snippets/eform/lang assets/plugins/tinymce7/src/TinyMCE7/lang; done | sort -u | grep -E 'english|japanese'

   期待: 17 行（上の 3 グループの合計）。

2. `$DC exec app php evo.php make:migration remove_old_language_files` で作り、`$m->removeRetiredFiles('lang_names_2144_manager'); …install; …elements;` の 3 行と docblock（先例 `20261209_130000_remove_wayfinder_retired_files.php`）。ID は M1 の値のマイグレーションより後。

M4 の推奨コミット: `chore(migration): 言語のコードへの改名で使わなくなった言語ファイルを消す`。

### M5 CI・フィクスチャ・docs

1. `.github/scripts/lang-key-lint.php`: 先頭の説明と、`['japanese-utf8.inc.php', 'english.inc.php']`・`$files[...]` のキーを `ja.php`・`en.php` に。`lint-selftest.php` の `langTree()` のパスと、期待の正規表現（`english\.inc\.php` → `en\.php`、`japanese-utf8\.inc\.php` → `ja\.php`）を直す。
2. `.github/validation/upgrade-fixture-data.sql`: `manager_language` は `japanese-utf8` のまま、`fe_editor_lang` を `english` にし（英語の写しも確かめる。同梱で読むものが無いので smoke.js に影響しない）、`user_settings` に `(1, 'manager_language', 'japanese-utf8')` を足す。上のコメントを「古い名前のまま入れ、マイグレーションが `ja`・`en` に移すことを確かめる」に。`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md` の「フィクスチャのデータ」のシステム設定とユーザー設定の行に同じことを足す。
3. docs:
   - `assets/docs/ui-wording.md:3`、`assets/docs/global-settings.md:19`、`assets/docs/datauri-conversion.md:45` のファイル名を新しい名前に。
   - `assets/docs/migrations.md` の「利用者の設定を上書きしない」の例外の例に、言語の名前（`japanese-utf8` → `ja`）のマイグレーションを足す。「サイトのコードの書き換えが要る差」に、言語の名前の変更で書き換えが要ることを 1 行で書き、詳細は `deprecations.md` の節へ案内する。
   - `assets/docs/deprecations.md`: 一覧の表に行（機能: 言語の名前 `japanese-utf8`・`english`（言語ファイルの名前と `manager_language`・`fe_editor_lang` の値）、非推奨: なし（警告なしで 1.4 で変更）、消す版: 1.4、代わり: 言語のコード `ja`・`en`）。「1.4 で消した・変えたもの」に節を足し、次を書く: 変わったこと（ファイルの場所と名前の新旧の表）、アップデートで移すもの（マイグレーション 2 本）と移さないもの、効かなくなる書き方と書き換え方（`=== 'japanese-utf8'`・`== 'english'`・`strpos(…, 'japanese')` の分岐 → `'ja'`・`'en'`（新旧の両方で動かすなら `in_array($lang, ['ja', 'japanese-utf8'], true)`）／本体の言語ファイルを直接 `include` → `evo()->getLexicon()` か `lang()`／拡張の言語ファイルを `manager_language` で探す（`lang/japanese-utf8.inc.php`）→ `ja.php` などに改名するか `evo()->languageFile($dir, $code)`。`evo()->loadLexicon($path)` は `{$path}<コード>.php` を読む／`lang/country/<名前>_country.inc.php` → `lang/country/<コード>.php`／外から入れた言語ファイル（`german.inc.php` など）→ `de.php` に改名して `language_name` を足し、設定で選び直す（マイグレーションは書き換えずに警告を残す）／Ditto・eForm の呼び出しの `` &language=`japanese-utf8` `` とプロパティの設定値 → `ja`（書き換えなければ英語で出て警告が残る）／旧 TinyMCE 3 → エディターの表示と設定の文言が英語になる）。アップデートの途中（新しいファイルを置いてから移し終わるまで）の表示が英語になることも書く（本人に確かめること 1 の結論に合わせる）。
   - `assets/docs/method-index.md` に節「言語ファイルを読む」を足す: 管理画面の文言を 1 つ（`lang($key)`）、言語の配列（`evo()->getLexicon($code)`。英語で補う）、ファイル 1 つだけ（`evo()->readLexiconFile($path)`。補わない）、言語のコードか（`evo()->isLanguageCode($code)`）、拡張の言語ファイルを探す（`evo()->languageFile($dir, $code)`）、管理画面の言語の一覧（`EvoSettingsForm::languages()`）。`getLexicon()` と `readLexiconFile()` の docblock に、互いとこの節への案内を書く（method-index の「足すときの決まり」）。
4. `/doc-audit` で変えた docs を確かめる（AGENTS.md の「コミット前（ドキュメント変更時）」）。

M5 の推奨コミット: `docs(lang): 言語のコードへの改名と書き換え方を書く`（lint とフィクスチャは `ci(lang): …` に分けてもよい）。

## Validation and Acceptance

準備（`adaptive-validation-runner` スキルの手順。名前とアドレスはほかの環境と重ならないものにする）:

    export EVO_VALIDATE_NAME=evo-validate-2144 EVO_BIND_IP=127.0.0.4
    DC="docker compose -f compose.yml -f .github/validation/compose.validation.yml"
    $DC up -d --build
    NODE_PATH=<work>/pw/node_modules node .github/validation/setup-site.js --sample --editor
    NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js     # 全 PASS

完了の条件（すべて観察できる結果で判定する）:

1. 古い名前が残っていない:

        git grep -n -E "japanese-(utf8|euc)|english(\.inc|_country)|'english'|\"english\"" -- . ':!assets/plugins/tinymce7/tinymce/' ':!.agent/' ':!manager/includes/retired_files.class.inc.php' ':!manager/includes/migrations/' ':!assets/docs/deprecations.md' ':!assets/docs/migrations.md' ':!.github/validation/upgrade-fixture-data.sql' ':!.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md'

   期待: 出力なし（`ex_modxmailer.php` の `mb_language = 'English'` は大文字で別物なので当たらない）。

2. CI の lint（コンテナの PHP で）: `$DC exec app php .github/scripts/lang-key-lint.php` → `scanned: 4 files, …` と `0 violations`。`lint-selftest.php`・`doc-ref-lint.php`・`element-version-lint.php`・`element-manifest-lint.php`・`security-lint.php` も `0 violations`（自己確認はすべて PASS）。`$DC exec app vendor/bin/phpunit` が通る（vendor が無ければ composer で入れる）。

3. 新規インストール（日本語。上の準備のまま）:
   - `$DC exec app php evo.php config:show manager_language fe_editor_lang` → `manager_language="ja"`、`fe_editor_lang="ja"`。
   - `$DC exec app php evo.php db:query "SELECT setting_value FROM modx_system_settings WHERE setting_name='webpwdreminder_message'"` → 日本語の文面。
   - 管理画面の HTML が `<html lang="ja"`。グローバル設定の「言語」の `<select name="manager_language">` の選択肢が `<option value="en">English</option>`・`<option value="ja" selected…>日本語</option>`。「フロントエンドエディターの言語」も同じ。メールの文面の欄の「言語から読み込む」の選択肢も「日本語」「English」で、English を選ぶと英語の文面が入る。
   - ユーザーの編集画面の国の選択肢が日本語（「日本」）。
   - TinyMCE 7 の編集画面で、`tinymce.init` の設定に `language: "ja"` と `language_url`（`…/langs/ja.js?v=…`）が出て、ツールバーが日本語。グローバル設定の TinyMCE 7 の欄の見出しが「ツールバー構成」。

4. 新規インストール（英語）: `$DC down -v` で作り直し、`setup-site.js` を作業用ディレクトリに写して、言語選択の画面で `await page.selectOption('select[name=install_language]', 'en')` を足したもので入れる。インストーラーの最初の画面の選択肢が「English」「日本語」。期待: `manager_language="en"`、`webpwdreminder_message` が英語、管理画面が `<html lang="en"` で英語。`smoke.js` はメールの日本語を見るので、メールの項目だけ FAIL になってよい（ほかは PASS）。

5. 英語に切り替えた表示（日本語のサイトで）: 管理者のユーザー設定の言語を English にして保存 → その管理者の画面だけ英語（`editor` は日本語のまま）、国の選択肢が英語。グローバル設定を English → ログイン画面が英語。`user_settings` に `manager_language` の行が `en` で入り、グローバルと同じ値のときは入らない（今の決まりのまま）。不正な値（`japanese-utf8` や `../x`）を POST しても保存されない（`save_user` は捨て、`save_settings` は `en`）。

6. 同梱の要素の言語（サンプルサイト）: 文書を 1 つ作り（`$DC exec db mariadb -uuser -ppassword evodb -e "INSERT …"` か管理画面）、本文に `[[Ditto? &parents=`99999`]]`・`[[Ditto? &parents=`99999` &language=`en`]]`・`[[Ditto? &parents=`99999` &language=`japanese-utf8`]]`・`[!eForm? &formid=`f` &debug=`1` &tpl=`@CODE:<form id="f" method="post"></form>`!]`・`[!eForm? &formid=`g` &debug=`1` &language=`en` &tpl=`@CODE:<form id="g" method="post"></form>`!]` を置いて公開側を開く。期待: 1 つめは「記事はありません。」、2 つめと 3 つめは英語（3 つめはシステムログに Ditto の警告が 1 件。`$DC exec app php evo.php log:search "Ditto" --level=warning`）、eForm は「警告 - デバッグモードが有効」と英語の「Warning」。DocManager のモジュールの画面が日本語。日付の修飾子 `[*createdon:date=`%a`*]` が曜日の漢字（`locale/ja.php`）。

7. 1.3 系の DB からのアップデート（マイグレーション）:
   - CLI: `<uf> build 1.3.0J && <uf> load <work>/fixture-1.3.0J.sql`（`upgrade-fixtures.md`）、`$DC exec app php evo.php migrate`。期待: `config:show` で `manager_language="ja"`・`fe_editor_lang="en"`、`db:query "SELECT setting_value FROM modx_user_settings WHERE user=1 AND setting_name='manager_language'"` → `ja`。2 回目の `migrate` は `Nothing to migrate.`。`smoke.js` のメールの項目（日本語の件名）が PASS。
   - 知らない値: 流す前に `user_settings` へ `(2,'manager_language','german')` を入れておくと、流したあとも `german` のままで、システムログに警告（ユーザー 2）が 1 件。
   - コードごと上げる（古いファイルが消えること）: `upgrade-fixtures.md` の「古い版のコードから上げる」で `release-1.3.1J` を入れ、`<uf> overlay <このブランチの ref>` で上書きしてアップデーターを最後まで進める。期待: `manager/includes/lang/` に `en.php`・`ja.php`・`index.html`・`country/`（`en.php`・`ja.php`）・`locale/`（`ja.php`）だけが残り、`install/langs/`・各要素の `lang/` も新しい名前だけ。システムログに `Removed files that are no longer distributed` が 3 グループ分。ダッシュボードの設定の確認に、配布から外したファイルの知らせが出ない。管理画面とメールが日本語。
   - アップデートの途中（overlay のあと、アップデーターを流す前）: 公開側は 503 の表示が日本語のまま、管理画面のアップデート待ちの表示も日本語のまま（本人に確かめること 1 の答えで決定済み。51 行）。

8. PHP 7.4 と MySQL 5.7: `EVO_DB_IMAGE=mysql:5.7` と PHP 7.4 の Dockerfile（`environment.md` の「ほかの PHP の版で検証するとき」）で作り直し、3 と 7 の CLI の確認（新規インストール・フィクスチャの `migrate`・2 回目の `migrate`）を繰り返す。DB のクライアントは `mysql`。期待は同じ。

main との比較: 3 と 5 の画面の動き（言語の切り替え・国の選択肢・メールの文面の読み込み）は、選択肢の表示名とコードのほかは main と同じであること（表示の文言・選ばれる値）を、同じ操作を main の環境でも行って表にする。

1〜8 がそろったら、ExecPlan の実装と検証が完了したことを先に告げる。アーカイブなどの完了処理は、本人の確認のあとに `.agent/PLANS.md` の「完了処理プロトコル」に従って行う。

## Idempotence and Recovery

- 改名は `git mv` なので、途中で止まっても `git status` で残りが分かる。コミットの単位（M1〜M5）ごとに管理画面が開く状態を保つ。M1 のあとで止まったときは、インストーラーだけが古い名前のまま（新規インストールは `manager_language` に `japanese-utf8` を入れるので、M2 まで進めてから確かめる）。
- 2 本のマイグレーションはどちらも冪等（値は古い名前のときだけ書き換え、ファイルは一覧にあって残っているものだけ消す）。失敗したら記録されず、次の `migrate` かアップデーターで流し直される。
- 検証の環境は `EVO_VALIDATE_NAME=evo-validate-2144` で分けてあり、`$DC down -v` で消して作り直せる。フィクスチャの `load` が途中で止まったときは `upgrade-fixtures.md` の手順（`admin-password.hex` の控え）で続ける。

## Artifacts and Notes

- Issue: #2144
- 関係: #2143（manifest.json の文言を言語ごとに書く。この計画のあとに行い、言語のキーに `evo()->config('manager_language')` の `ja`・`en` をそのまま使う）
- 計画のブランチ: `docs/2144-lang-file-names`（main a181bd7b1 から）。実装のブランチは着手のときに決める（`gh issue develop 2144` で切るか、このブランチに積む）
- 想定のコミット（1 本の PR）: M1 `refactor(lang): 管理画面の言語ファイルと言語の設定の値を言語のコードにする` → M2 `refactor(install): インストーラーの言語ファイルを言語のコードにする` → M3 `refactor(elements): 同梱の要素の言語ファイルを言語のコードにする` → M4 `chore(migration): 言語のコードへの改名で使わなくなった言語ファイルを消す` → M5 `ci(lang): …`・`docs(lang): 言語のコードへの改名と書き換え方を書く`
- 本人に確かめること（実装の前に。答えで M3・M5 の書き方が変わる）:
  1. アップデートの途中の表示: 新しいファイルを置いてから、アップデーター（か `php evo.php migrate`）を流し終わるまでの間、公開側の「アップデート中」（503）の画面と、管理画面のアップデート待ちの画面が英語になる（DB の値がまだ `japanese-utf8` で、その名前のファイルが無いため）。計画は、数分のことで、読み替えを置かない決定に合わせて「英語になってよい」としている。日本語のままにしたいなら、この 2 つの画面だけ古い名前を `ja` に読み替える（互換を 1 か所だけ置く）ことになる。（51 行で決定済み）
  2. サイトに書いたスニペットの呼び出しとプロパティの値: 文書・チャンク・テンプレートの中の `[[Ditto? &language=`japanese-utf8`]]`、eForm の同じ書き方、要素の「プロパティ」タブで選んだ `language` の値は、マイグレーションで書き換えない。計画では、英語で出したうえで、システムログに警告を残す（呼び出しに言語を書いたのに、そのファイルが無いとき）。利用者のコンテンツの文字列を書き換える案は、ほかの文字列を誤って変えるおそれがあるので採らない予定。プロパティの値（DB の `properties` 列）だけは設定値に近いので移すこともできるが、選ぶ人がまれなので計画には入れていない。（52 行で決定済み）
  3. `fe_editor_lang` の扱い: 同梱で読むものが無い（読んでいたのは旧 TinyMCE 3 だけ。TinyMCE 7 は管理画面の言語を使う）。この計画では値を `ja`・`en` に移すだけにする。設定ごと廃止するかは、別の Issue で決めてよいか。（53 行で決定済み）

## Interfaces and Dependencies

- 足す公開のメソッド（`DocumentParser`。`evo()` から呼ぶ）: `isLanguageCode($code): bool`、`languageFile(string $dir, $code): string`。
- 引数の意味が変わるメソッド: `getLexicon($code = null)`・`loadLexicon($target)` は言語のコード（`ja`・`en`）を受け、`{dir}<コード>.php` を読む。旧い名前を渡すと英語になる。
- 言語ファイルに足すキー: `language_name`（管理画面・インストーラー）。`lang-key-lint` の日本語と英語の対応の検査に入る。
- 設定の値: `manager_language`・`fe_editor_lang` は言語のコード。既定は `ja`（`default.config.php`）、新規インストールはインストーラーで選んだ言語（`install/sql/default_settings.sql` の `{MANAGERLANGUAGE}`）。
- 外部の拡張への影響は `assets/docs/deprecations.md` に書く（M5）。旧 TinyMCE 3 の文言が英語になるのは許す（互換を気にするエディターは TinyMCE 7 だけ）。
- 同梱の要素の `version` は変えない（Decision Log）。保守ブランチ `release/1.3.x` には持っていかない（1.4 の変更）。
