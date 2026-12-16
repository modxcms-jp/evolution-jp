# ExecPlan: 要素の定義を manifest.json にまとめ、プロパティの設定値と分ける

## Purpose / Big Picture

同梱の要素（スニペット・プラグイン・モジュール・チャンク・テンプレート・TV）の名前・説明・版・プロパティの定義を、独自の DocBlock（`*.install_base.tpl` の先頭のコメント）から、標準の JSON の `manifest.json` へ移す。DB にはサイトごとの状態（設定値・有効か無効か・イベントの紐付け）だけを残す。

これで次のことができるようになる。

- 同梱の要素の既定値やラベルを直すと、アップデートしたサイトにもその直しが届く。今は DB の古い定義が優先され、ラベル・型・既定値の直しも、消したプロパティの削除も届かない（下の Surprises の 1）。
- 「既定値を使う（未設定）」と「空文字・0 を設定した」を区別して保存できる。
- インストーラーの要素の登録・更新を、画面やセッションに頼らない 1 つのクラスにまとめ、#485（CLI のインストーラー）・#668（system:upgrade）・マイグレーションから同じものを呼べる。
- 版は説明文の先頭の `<strong>版</strong>` ではなく、専用の列で比べる。

`return date('Y');` だけのスニペットのような簡単な要素は、これまでどおり manifest.json なしで管理画面から作って動かせる。

用語:

- 要素: テンプレート・チャンク・スニペット・プラグイン・モジュール・TV（テンプレート変数）。コードの中の種類の名前は `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）のキー（`template`・`chunk`・`snippet`・`plugin`・`module`・`tmplvar`）にそろえる。
- 同梱の要素: 配布 zip の `assets/` に入っていて、インストーラーが DB に登録する要素（今は 13 件）。
- manifest.json（マニフェスト）: 要素 1 つの定義を書いた JSON のファイル。1 つのディレクトリに 1 つの要素、ファイル名は固定。
- 定義: プロパティの名前・ラベル・型・選択肢・既定値など、要素の作り手が決めるもの。
- 設定値: サイトの利用者が管理画面のプロパティの表で選んだ値。定義の既定値を上書きする。
- 未設定: 設定値が無い状態。実行時は定義の既定値を使う（既定値も無ければ、その引数を渡さない）。
- プロパティ: スニペット・プラグイン・モジュールに渡る既定の引数。`[[Ditto? &tpl=...]]` の呼び出しで渡した引数がこれより優先される。
- 旧形式: 今の DB の `properties` 列の文字列 `&名前=ラベル;型;値 &名前2=…`（list 系は `&名前=ラベル;list;選択肢1,選択肢2;値`）。
- 識別子: manifest.json の `name`。`vendor/name` の形（例 `modxcms-jp/ditto`）。MODX の中の呼び出し名（`Ditto`）とは別。
- アップデーター: `install/` の画面で既存のサイトを上げる経路（`sessionv('is_upgradeable')` が真）。
- 控え: プラグインを入れ直すときに、前の行を無効にして残したもの（今の `install/processors/prc_insPlugins.inc.php` の動き）。

## Progress

- [x] (2026-12-07) ExecPlan を作る（このファイル）
- [x] (2026-12-07) M1: manifest.json の仕様（JSON Schema と文書）、検証のクラス、読み込みのクラス、旧 DocBlock の読み取り、プロパティの値のモデル、CI の検査。今の処理からは呼ばない。同梱 13 件の旧 DocBlock は `parse_docblock()` と、プロパティは `parseProperties()` と、20,000 件の組み合わせで結果が一致した
- [x] (2026-12-07) M2: 同梱の 13 件を manifest.json と本体のファイルへ分け、インストーラーが manifest.json を読む。版の検査（CI）を新しい形にする。古い `*.install_base.tpl` を消すマイグレーション。新規インストール（サンプルあり・なし）は main と比べて計画どおりの違いだけ、1.3.1J からのアップデートで同梱の要素が 1 回ずつ並び 13 件の雛形が消えることを確かめた
- [x] (2026-12-07) M3: DB に `manifest_path`・`version` の列を足し、`properties` を JSON へ移すマイグレーション。実行時（DocumentParser・キャッシュ・モジュールの実行）とインストーラーの書き込みを新しい形にする。1.3.1J からのアップデートで、渡る値は決めた `menu`・`list-multi` の差だけ、ページの HTML とプラグインの実行順は同じ、再実行と途中の失敗からの再開で同じ結果、MySQL 5.7 でも通ることを確かめた
- [x] (2026-12-15) M4: 管理画面（プロパティの表示・編集・保存、manifest.json の生成、異常時の警告、プラグインの貼り付け、版の表示）。M4a と M4b の 2 本に分けた（Decision Log）
  - [x] (2026-12-08) M4a: プロパティの表の表示・編集・保存、状態ごとの知らせ（生成ボタンを除く）、版の表示、M3 の一時の扱いを消す、M3 から回した 2 件。本人の目視を経て、専用の「プロパティ」タブ・いつも編集できる行・追加のパラメーターの形にした（Decision Log の M4a）。1.3.1J から上げた同梱の 6 要素を触らずに保存して `properties` が変わらないことを確かめた
  - [x] (2026-12-15) M4b: manifest.json の生成（a=137 と 6 種類の編集画面のボタン）、プラグインの DocBlock の貼り付けで `@properties` を定義として受ける。自己レビューで、生成した manifest.json に既定値を書かずサイトの値を DB の `values` に残す形に改めた（Decision Log の 2026-12-15）。生成の前後で実行時に渡る値が変わらないことと、外を指すリンクの先に書かないことを確かめた
- [x] (2026-12-16) M5: 要素の登録・更新の共通の処理（Web・CLI 共通）。インストーラーの選択を添字でなく名前にする。`prc_ins*.inc.php` と古い関数を消す
- [x] (2026-12-16) 検証（Validation and Acceptance の表）と文書の仕上げ（表の各行は、段階ごとの PR で確かめた: M3 #2131 が新規・1.3.1J と 1.0.0J からのアップデート・途中の失敗・`migrate`・MySQL 5.7、M4a #2139 が編集と保存、M4b #2263 が生成と貼り付け、M5 #2265 がインストーラー・外部の雛形・壊れた manifest.json、CI の lint は各 PR）

## Surprises & Discoveries

下調べ（2026-12-07、explorer の棚卸しと planner の読み直し）で分かったこと。番号は本文から参照する。

1. 更新でプロパティを合わせる `propUpdate()`（`install/functions.php` 285-307）は、雛形の定義のあとに DB の定義を重ねるので DB が勝つ。ラベル・型・既定値・選択肢の直しは既存のサイトに届かず、雛形から消したプロパティも DB に残り続ける。
2. 旧形式の 3 番目（list 系は 4 番目）の欄は、既定値ではなく「今の値」。管理画面の表（`manager/media/script/element-properties.js` の `set()` 198-226）で選ぶと、この欄が書き換わる。既定値は雛形の DocBlock にしか無い。
3. 値の中の `;` は守られない。`=` と `&` は `%3D`・`%26` に置き換える（`element-properties.js` の `encode()` 26-32）が、`;` は置き換えないので、読むとき（`DocumentParser::parseProperties()` 5868-5898 の `explode(';')`）に `;` の手前で切れる。ManagerManager の雛形は `&config_chunk=Configuration Chunk;text;mm_rules;` と末尾に `;` があり、切れることを前提にした書き方になっている。
4. `DocumentParser::parseProperties()` は `list` だけを特別に扱い（4 番目の欄を値にする）、`menu` と `list-multi` は 3 番目の欄（選択肢の並び）を値として返す。管理画面の表は `menu`・`list-multi` の選択を 4 番目の欄に書く（`element-properties.js` 209-219）。つまり今は、`menu`・`list-multi` のプロパティには選んだ値ではなく選択肢の全部がスニペットに渡っている。
5. 値が空のプロパティは、実行時に渡らない（`parseProperties()` の `$pvTmp[2] !== ''`）。スニペットの中の `isset($tpl)` は偽になる。JSON に移すとき、空を「空文字を設定した」に移すと動きが変わる。
6. プラグインは、アップデーターで入れ直すたびに id が変わる（同名の有効な行を無効にして新しい行を insert する。`prc_insPlugins.inc.php` 84-100）。イベントの実行順は前の行から引き継ぐ（119-129）。
7. 同名の有効なプラグインが 2 行あると、DB から読む経路（`setPluginCache()` 5834-5865 の `db()->count($result) == 1`）ではプラグインが動かない（`return false;` になる）。キャッシュを作る経路（`manager/includes/cache_sync.class.php` の `_get_plugins()` 631-648）は後の行で上書きして動かす。経路で結果が違う。
8. インストーラーのオプションの画面の選択の値は、配列の添字（`install/actions/options.php` 326-446 の `block_*()`、`install/functions.php` 879 の `shouldInstallElement()`）。画面を出したあとにファイルが変わると、別の要素を入れる。
9. 文字列をエスケープせずに SQL に入れている所がある: `prc_insTVs.inc.php` 36（`name='` . $name . `'`）、`compare_check()` 103（`$params['name']`）。どちらも値は同梱のファイルから来るので今は壊れていないが、M5 で共通の処理に置き換えるときに直る。
10. `options.php` の `is_check()`（456-467）と 30-34 行が `$_SESSION` を直接読み書きしている。
11. 本体から DocBlock を外すかどうかが種類で違う。スニペットは DocBlock ごと DB に入れ（`prc_insSnippets.inc.php` 27）、プラグイン・モジュール・テンプレート・チャンクは最初の DocBlock を外す（`preg_replace("@^.*?/\*\*.*?\*/\s+@s", …)`）。
12. 版は DB の説明文の先頭の `<strong>版</strong>` にしか無い（`install/setup.info.php` 206-211 の `add_version_strings()`、比べるのは `compare_check()` 151-160）。プラグインの編集画面の DocBlock の貼り付け（`mutate_plugin.dynamic.php` 153-155）も説明に `<strong>版</strong>` を付ける。
13. モジュールの実行（`manager/processors/module/execute_module.processor.php` 57-80）は、`parseProperties()` と同じ処理を自前で持っていて、`%3D`・`%26` を戻さない。
14. `install/functions.php` の `parseProperties()`（574-597）はどこからも呼ばれていない。
15. チャンクの `@overwrite false` のときに名前を変えて入れる処理（`prc_insChunks.inc.php` 75-98）には届かない。アップデートでは `setup.info.php` 69-71 が一覧から外し、新規インストールでは同名の行が無いため。
16. TV（documentTags）の `@template_assignments xRay` に当たるテンプレートは、同梱にもサンプルにも無い（同梱のテンプレートは Bootstrap）。紐付けは一度も起きていない。
17. `parse_docblock()`（190-263）は、値の無いタグ（`@internal @guid` のあとが空）を `$params['internal'] = '@guid'` として読む。DocManager の `@guid` は実際には読まれていない。
18. モジュールの「設定の共有」（`enable_sharedparams`）とスニペット・プラグインの `moduleguid` は、保存はされるが、DocumentParser のどこからも読まれていない（`grep -rn moduleguid manager install assets`）。今は働いていない機能。
19. 前からあるマイグレーションが `properties` を `evo()->parseProperties()` で読んでいる（`00000000_baseline.php` 447-452、`20261107_120000_carry_over_tinymce_body_attributes.php` 36）。アップデーターで後の手順が失敗すると、次の回にマイグレーションが全部流し直される（`assets/docs/migrations.md` の「決まり」）ので、JSON に移したあとの `properties` をこれらが読むことがある。`parseProperties()` は JSON も読めないといけない。
20. アップデーターは、マイグレーションより前に `setup.info.php` を読む（`install/instprocessor.php` 123。マイグレーションは 141 以降）。オプションの画面はさらに前。上書きで上げたサイトには古い `*.install_base.tpl` が残っているので、最初のアップデートの間は、新しい manifest.json と古い雛形の両方が見える。
21. 要素の名前は `varchar(50)` で、日本語も入る（同梱の TV の名前は「キーワード」）。そのままディレクトリ名にはできないことがある。
22. インストーラーは TV を `tv` と呼び、`EvoElementTypes` は `tmplvar` と呼ぶ。
23. PHP の `json_encode()` は空の配列を `[]` にする。値の入れ物は `(object)` にしてから書かないと、`{}` と `[]` が混ざる。

M1 の実装（2026-12-07）で分かったこと:

24. u フラグの無い PCRE では `\R` が 0x85 のバイトにも合い、UTF-8 の日本語（「歴」など）の途中で行が切れる。DocBlock の読み取りで Ditto と DocManager の説明が欠けて見つかった。`\r\n|\r|\n` と書く。M2 以降も `preg_split` に `\R` を使わない。
25. Surprises の 4 の「`menu` の選択は 4 番目の欄に書く」は、選んだその回だけ成り立つ。編集画面を開いたとき `element-properties.js`（187-188）は 4 番目の欄を `list`・`list-multi` だけ覚え、保存で textarea を書き直すので、選び直さずに保存すると `menu` の 4 番目の欄は消える。4 番目の欄の無い `menu` が多いはず。そのとき画面は先頭の選択肢を選んだように見える。
26. 今の画面は選択肢を trim せずに分けるので、選択肢を `light, dark` と書いた `list` で 2 番目を選ぶと、値は ` dark`（先頭に空白）で保存され、そのまま渡っている。
27. 旧 DocBlock の型は `@category` ではなく置き場所で決まる（`install/setup.info.php` 84-93）。チャンク・テンプレート・TV は `@category` を書かない。
28. 管理画面の JS のグローバル `EvoElementProperties`（`manager/media/script/element-properties.js`）と、PHP のクラス `EvoElementProperties` は別物。M4 で JS を置き換えるときに名前を見直す。
29. 名前と説明の行の判定（`parse_docblock()` の `[^@].+`）は 1 文字だけの行を読めない。`EvoLegacyDocblock` も同じ癖を保っている。

M2 の実装（2026-12-07）で分かったこと:

30. release-1.3.1J の eForm・TopicPath の版は `1.5.0.1`・`2.3.0.1`（4 桁）で、`normalizeVersion()` では直せない。今の `1.5.1`・`2.3.1` と違うので、1.3.1J から上げると一度入れ直しの候補に出る（意図どおり）。
31. D2 で「使われていない」とした `@disabled` は、プラグインでは使われていた（`prc_insPlugins.inc.php` が `disabled` に書く）。外部の雛形のために、旧 DocBlock の経路では `notes` の `legacy_disabled` で今どおり渡す。
32. 版の検査（`element-version-lint.php`）は、タグに manifest.json が無いと比べる相手が無い。1.4.0J のタグができるまでの間は、manifest.json が main に入った時点（`git log --first-parent -m --diff-filter=A`）の中身と比べる。
33. テンプレート・TV の処理（`prc_insTemplates`・`prc_insTVs`）はアップデートでは何もしない。`upgrade: true` を書いても入らないので、M5 までは集める側でも外す。
34. `assets/*/<名前>/manifest.json` は URL から直に開ける。中身は版・名前・プロパティの定義だけで、旧い `*.install_base.tpl` も同じく開けた。
35. 本体を直に開くと、PHP の本体は 500 か空の 200 で止まり、副作用は無い（`chunk.html`・`template.html` は静的な 200）。
36. 検証の環境: `build-release-zip.sh` は `zip` コマンドを使うが、ホストにも検証環境にも無い。PHP のコンテナに git が無く、`php:7.4-cli` は古い Debian で apt から git も入らない（版の検査は `php:8.4-cli` に git を入れて走らせる）。

M3 の実装（2026-12-07）で分かったこと:

37. `setup.info.php`（`compare_check()` を含む）はマイグレーションより先に読まれるので、旧い DB には `version` の列がまだ無い。そのときは説明文の先頭から版を読む（`installed_element_version()`・`EvoElementManifest::splitDescriptionVersion()`）。
38. 失敗したアップデーターは、マイグレーションを 1 本も記録しない（`instprocessor.php` が最後にまとめて記録する）。止まっている間、公開側は 503 のまま。
39. 旧形式で値が空のプロパティは、今は実行時に渡らない。同梱の要素で、manifest.json に既定値があるもの（ManagerManager の `config_chunk`、QM の `hidefields` など）を空にしていたサイトがあり、未設定に移すと既定値が渡って動きが変わる（Decision Log の M3 の決定で、空文字を残す）。
40. 前のインストーラー（`propUpdate()`）は DB の値が勝つ作りだった。JSON に移したあとに外部の雛形の要素を入れ直すと、`definitions` が雛形のもので置き換わり、旧形式から移した値（`definitions` の既定値に入っている）が消えていた。
41. 4 番目の欄の無い `list`（QM の `&loadtb=…;list;true,false;`）は、M3 の決定で `""` が残る。選択肢に無い値なので、M4 の表で扱いが要る。
42. `setup-site.js` のサンプルなしは、オプションの画面の選択を変えないので、要素はサンプルあり・なしで同じになる。要素の違いを比べるならサンプルありだけでよい。

M4a の実装（2026-12-07〜08）で分かったこと:

43. 同梱のスニペットの多くは、作者の宣言が無い（Ditto・Wayfinder・eForm は `properties` が 0、Ditto は 40 前後の引数を読む）。スニペットのプロパティは「サイト全体の既定の引数」として使われてきた。旧形式では値を足すのにラベルと型も書くしかなかった。
44. スニペットは `runSnippet()` が設定値に呼び出しのパラメーターを重ね（呼び出しが勝つ）、プラグインは `invokeEvent()` がイベントの値を重ね（イベントが勝つ）、モジュールは設定値をそのまま渡す。
45. `<input type="text">` は改行を落とし、`<textarea>` は開始タグ直後の改行を捨て、送信時に改行を CRLF にする。触らずに保存して値が変わらないようにするには、比べ方（LF にそろえる）と出し方（改行を含む値は textarea、開始タグの後に改行）の両方が要る。
46. lint の自己確認は `valuesFromForm()` だけを見ていて、HTML を出して送り返す往復の不具合（既定値の無い list で選択肢に無い今の値が消える）をすり抜けた。往復の確認を足した。
47. 画面の中に置く知らせの共通の部品は無い（`manager-notice.md` はトーストとダイアログだけ）。M4a は既存の `.warning` の段落を使った。
48. `EvoElementManifest`・`EvoJsonSchemaLite` の例外の文は日本語の直書きで、英語の画面にも日本語で出る（M1 からの作り）。
49. Ditto の引数を宣言した試作（49 件）で、既定値を書かない形にすると、説明に毎回「未設定のときは〜」が要り、不自然になった。固定の既定値は `default`、ページや言語で変わるものは `placeholder` に分けると、説明は何に効くかだけで済む。Ditto は `isset()` で分岐する引数（sortBy・sortDir・randomize・id など）があり、そこには既定値を書けない。
50. 要素の編集画面は `form#mutate` なので、各テーマの `form#mutate input`（300px、層の外）が共通の `.settings td input[type=text]`（250px）に勝つ。プロパティの文字の欄はグローバル設定より 50px 広い（#2150）。
51. 旧形式のプロパティにも manifest.json にも、もともと多言語の文言は無い（ラベルは書いた言語のまま出る）。

M4b の実装（2026-12-15）で分かったこと:

52. 自己レビューで、D16 のとおり既定値にサイトの今の値を入れると、生成した manifest.json にサイトの設定値（SMTP のパスワード・API キーなど）が入り、`assets/elements/` の URL からログインなしに読めることが分かった。Surprises の 34（同梱の manifest.json は中身が定義だけなので URL から開けてよい）は、生成したものには当てはまらない。
53. DBAPI の `exec()` は、失敗すると処理を止める（`evo()->messageQuit()`）。生成の処理に書いた「DB の更新に失敗したとき」の分岐は通らないので消した。そのときファイルは残り、もう一度押すと「つなぐ」になる。
54. tester の確かめで、サンプルの同梱の要素はほぼすべて manifest.json とつながっていて、つながっていないのは Minimal Template だけだった。生成の検証に使う要素は、DB に直接作る（`INSERT` か管理画面の新規作成）。
55. 生成した manifest.json の TV の `templateAssignments` とプラグインの `events` は、名前の順に並ぶ（DB から読むときに名前で並べるため。プラグインのイベントの実行順は manifest.json ではなく DB の `priority` が持つ）。
56. M5 の写しの元の処理（`prc_ins*.inc.php`）の動きのうち、そのまま保ったもの: `upgrade: false` のチャンクに同名の行があると「名前-版」の別の行を入れる（Surprises の 15。`install()` を直接呼ぶと既存のサイトでも届く）、スニペット・モジュールの更新は `name` で絞る（同名の行がすべて書き換わる）、DB の書き込みに失敗するとその種類の残りを飛ばす（DBAPI が先に止めるので実際は届かない）、利用者が無効にしたプラグインにチェックを入れると無効の行を残して有効な行を足す。写すときに、プラグインのイベント名と TV の名前をエスケープした（Surprises の 9）。
57. 壊れた manifest.json・本体のファイルが無い要素は、M5 の前は `catalog` の段階でインストールのログにだけ残り、画面には何も出なかった（検証の表の「その要素だけ `ng`」と食い違っていた）。M5 で結果の画面に理由つきの `ng` で出すようにした（エラー数には入れない）。外した要素の文と例外の文は日本語の直書きで、英語のインストーラーでも日本語で出る（Surprises の 48 と同じ種類）。
58. `upgrade: true` の TV を入れ直すと、id と文書ごとの値は保たれるが、既定値（`default_text`）などの列は manifest の値で書き換わり、テンプレートの紐付けは `templateAssignments` で作り直される（「TV は同名の行を書き換える」の決まりどおり。同梱の TV は `upgrade: false`）。

## Decision Log

- 2026-12-07 / ユーザー: 既存の DB のプロパティを移すとき、同梱の要素の既定値と同じ値は「未設定」として移す。既定値と違う値は設定値として残す。今の表示は変わらず、あとで同梱の既定値を変えたときにそのサイトにも届く。
- 2026-12-07 / ユーザー: 同梱のテンプレート（Bootstrap）と TV（documentTags）は、今どおりアップデートで中身を更新しない（新規インストールのときだけ入れる）。
- 2026-12-07 / ユーザー: 管理画面で作った要素に manifest.json を生成するときの識別子は `local/<名前>` を自動で付ける。配布するときに利用者が書き換える。

以下は planner（Claude）が決めた内部の点。根拠と代わりの案を添える。

- D1 版の置き場所: 6 つの表に `version varchar(64) NOT NULL DEFAULT ''` を足す。意味は「この行を登録したときの定義の版」。manifest.json の無い要素でも、旧 DocBlock から入れたもの（外部の雛形）は版を持てる。M3 のマイグレーションで、説明文の先頭の `<strong>版</strong> ` を、版らしい文字列（数字で始まる）のときだけ `version` へ移し、説明文から外す（「注意」などの強調は動かさない）。
  - 比べ方: アップデーターは「両方が空でなく、文字列が同じ」なら同じとみなし、それ以外は入れ直しの候補にする（今の `compare_check()` と同じ考え）。版の大小では比べない。保守ブランチ（release/1.3.x）で上げた版と main の版の大小が逆になっても、入れ直しが起きるようにするため（今の「保守ブランチでは main と同じ文字列を使わない」の決まりをそのまま使える）。
  - 代わりの案: `manifest_path` の列に `パス@版` の形で一緒に入れる（1 つの列が 2 つの意味を持ち、読む側で毎回分ける必要がある。とらない）。JSON の列にまとめる（Issue の「nullable な manifest_path」に合わない。とらない）。
- D2 manifest.json の書き方（キーの名前は camelCase）:
  - 識別子は `name`（Issue の例と同じ。Composer の `vendor/name` と同じ考え）、MODX の中の名前は `elementName`（DB の `name`・`templatename` に入る値）。DB に識別子の列は作らず、行と manifest.json は `manifest_path` でつなぐ。識別子は将来のパッケージ・マーケットプレイスのためのもので、今は検証と表示にだけ使う。
  - 識別子の形: `vendor` は `[a-z0-9][a-z0-9_.-]*`、`/` のあとは空でなく `/` と制御文字を含まない文字列（`local/キーワード` も通す）。同梱は `modxcms-jp/<ディレクトリ名を小文字にし、_ を - にしたもの>`: `modxcms-jp/ditto`・`eform`・`topicpath`・`wayfinder`・`weblogin`・`fmp`・`managermanager`・`qm`・`tinymce7`・`docmanager`・`mm-rules`・`bootstrap`・`document-tags`。
  - `type` は `EvoElementTypes` のキー（`snippet`・`plugin`・`module`・`chunk`・`template`・`tmplvar`）。インストーラーの `tv` は M5 で `tmplvar` にそろえる。
  - `schemaVersion`（定義の仕様の版。今は 1）と `version`（要素の版。任意。書くなら SemVer）は別。知らない `schemaVersion` は読まずにエラーにする。
  - そのほかのキー: `description`・`category`（カテゴリーの名前）・`file`（本体のファイル。manifest.json のあるディレクトリからの相対パス。`..` と絶対パスは不可）・`installSet`（`base`・`sample` の配列）・`upgrade`（アップデートで入れ直すか。省くと種類ごとの既定）・`license`・`authors`（`name`・`homepage` の配列）・`homepage`・`properties`。プラグインは `events`（イベント名の配列）・`legacyNames`。モジュールは `guid`・`sharedParams`。TV は `caption`・`inputType`・`inputOptions`・`default`・`outputWidget`・`outputWidgetParams`・`templateAssignments`。ほかのキーは不可（打ち間違いに気づけるように）。`$schema` だけは書いてよい（エディターの補完のため。読むときは使わない）。
  - 旧 DocBlock のタグの行き先: `@category` → `type`、`@internal @modx_category` → `category`、`@version` → `version`（次の D9 で直す）、`@license` → `license`、`@author` → `authors`、`@link` → `homepage`、`@installset` → `installSet`、`@properties` → `properties`、`@events` → `events`、`@legacy_names` → `legacyNames`、`@guid` → `guid`、`@shareparams` → `sharedParams`、`@overwrite false` → `upgrade: false`、TV のタグ → 上の TV のキー。`@lock_template`・`@lock_tv`（#1743・PR #2116 で `locked` 列ごと消す）、`@dependencies`・`@copyright`・`@type`（読まれているが使われていない）は移さない。`@disabled` は manifest.json には移さず、旧 DocBlock の経路でだけ今どおり効かせる（Surprises の 31）。
- D3 置き場所:
  - 同梱は各要素のディレクトリに置く（`assets/snippets/ditto/manifest.json` など）。いま 1 つのディレクトリに直に置かれている 2 件は、自分のディレクトリへ移す: `assets/chunks/mm_rules/manifest.json`、`assets/tvs/documentTags/manifest.json`。
  - 本体のファイル名は種類で決める: `snippet.php`・`plugin.php`・`module.php`（先頭に `<?php` の行。DB に入れるときに外す）、`chunk.html`、`template.html`。TV は本体が無いので `file` を書かない。直に開かれても、どの本体も `MODX_BASE_PATH` などが無くてエラーで止まるだけで、副作用は無い（M2 で curl で確かめる）。
  - 管理画面で生成するものは `assets/elements/<種類>/<ディレクトリ名>/manifest.json`。配布 zip に `assets/elements/` は入れないので、上書きのアップデートで消えない（#586 の「同梱と利用者を置き場所で分ける」に合う）。ディレクトリ名は、要素の名前が `[A-Za-z0-9][A-Za-z0-9_.-]{0,63}` に合えば名前そのまま、合わなければ `id-<id>`（例 `assets/elements/tmplvar/id-3/`）。
  - `manifest_path` はサイトのルートからの相対パス。`assets/` で始まり `/manifest.json` で終わり、`..`・`\`・先頭の `/` を含まないものだけ受ける。読むときは実体のパス（`realpath()`）が `MODX_BASE_PATH . 'assets/'` の実体の中にあることも確かめる（`assets/docs/file-storage.md` の決まり 2）。
  - 代わりの案: `temp/elements/`（必ず書き込めるが、一時領域の扱いで消されやすく、バックアップの対象からも外れやすい。とらない）、`content/elements/`（メディアの置き場で、外の置き場所や CDN にしているサイトがある。とらない）。`assets/` が書き込めないサーバーでは生成ボタンがエラーで止まる（M4 で直し方を出す）。
- D4 プロパティの定義の形（manifest.json の `properties` の 1 項目）: `label`（必須）・`description`・`type`・`options`・`default`・`required`。
  - `type` は今の棚卸しから決める: `string`・`textarea`・`integer`・`list`（1 つ選ぶ）・`list-multi`（いくつか選ぶ）。旧形式の `text`・`string` → `string`、`int` → `integer`、`menu`・`list` → `list`、`list-multi` → `list-multi`、`textarea` → `textarea`、知らない型 → `string`（マイグレーションのログに残す）。真偽の型は今は作らない（同梱にも旧形式にも無い。QM は `list` の `true,false`）。
  - `options` は `list`・`list-multi` だけ。文字列の配列（値と表示が同じ。今と同じ）。
  - `default` を書かないプロパティは、未設定のとき実行時に渡さない（今の「空は渡さない」と同じ動き。Surprises の 5）。旧形式で値が空だった同梱のプロパティ（WebLogin の `&tpl` など）は `default` を書かない。
  - `required` は管理画面で印を出すだけで、実行時は見ない。
  - 名前は `[A-Za-z_][A-Za-z0-9_.-]*`（manifest.json を書くとき）。旧形式から移した名前は、この形に合わなくても捨てない。
  - 多言語のラベルは今は作らない（棚卸しで使っている所が無い）。将来 `label` にオブジェクトを許す余地を残す。
- D5 設定値の保存の形（`properties` 列）: JSON のオブジェクト `{"values": {...}, "definitions": {...}}`。
  - `values`: 設定値。キーがあれば設定済み（`""`・`0`・`"0"` も設定値として残る）、無ければ未設定。`list-multi` は文字列の配列、`integer` は整数、ほかは文字列。
  - `definitions`: manifest.json の無い要素の定義（D4 と同じ形）。旧形式から移した要素と、旧 DocBlock を貼り付けた・外部の雛形から入れた要素だけが持つ。manifest.json を生成すると、ここは消えて manifest.json へ移る。`manifest_path` があるときは書かない（あっても読まない）。定義の正本が要素ごとに必ず 1 つになる。
  - 両方とも空なら、列は空文字（今の「プロパティの無い簡単な要素」と同じ）。`NULL` と空文字は同じに扱う。
  - 書くときは `json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)`、`values`・`definitions` は `(object)` にしてから（Surprises の 23）。DB へは `db()->escape()` を通して書く。
  - 実行時に渡す値は、今と同じく文字列にそろえる（`integer` は 10 進の文字列、`list-multi` はカンマでつないだ文字列）。スニペットの中の `=== '1'` のような比べ方を壊さないため。
  - 代わりの案: 値だけの平らなオブジェクト `{"limit": 10}` にして、定義を持つ要素は必ず manifest.json を書き出す（マイグレーションでファイルを書くことになり、書き込めないサイトでは定義が消える。Issue の「manifest_path が空で properties に値がある場合は警告と生成ボタン」の状態も作れない。とらない）。
- D6 旧形式から JSON へ移すときの読み方（`EvoElementProperties::fromLegacy()`。マイグレーション・旧 DocBlock の取り込み・実行時の旧形式の読み取りで同じものを使う）:
  - 値は、今の実行時（`parseProperties()`）と同じ取り出し方にする（`list` は 4 番目、ほかは 3 番目の欄、`;` の手前で切る、`%3D`・`%26` を戻す）。今と同じ値がスニペットに渡ることを優先する（Surprises の 3）。ただし `menu`・`list-multi` は「未決 2」のとおり。
  - 空の値は未設定にする（Surprises の 5）。
  - `integer` の値は、整数として読めるときだけ整数にし、読めなければ文字列のまま残す（管理画面で警告を出す）。
  - manifest.json がある要素（同梱）: manifest.json の定義にあるプロパティで、値が `default` と同じ（文字列にそろえて比べる）なら未設定、違えば設定値。manifest.json に無いプロパティの値も捨てずに `values` に残す（管理画面では「定義に無い設定」として出し、消せるようにする）。旧形式の定義（ラベル・型・選択肢）は捨てる（正本は manifest.json）。
  - manifest.json が無い要素: 旧形式の定義を `definitions` へ移し、旧形式の値を `default` にする。`values` は空。実行時に渡る値は今と同じで、manifest.json を生成するとそのまま既定値として書き出せる。
- D7 JSON の検証: JSON Schema のファイル `manager/includes/schemas/element-manifest.schema.json` を仕様の正本にする。ライブラリは入れず（composer が無く、配布 zip の大きさを保つ）、使うキーワードだけを読む小さなクラス `EvoJsonSchemaLite` で検証する。読めるのは `type`・`required`・`properties`・`additionalProperties`・`propertyNames`・`enum`・`pattern`・`minLength`・`maxLength`・`items`・`minItems`・`uniqueItems`・`$ref`（同じファイルの `#/$defs/...` だけ）・`$defs`・`description`・`title`。知らないキーワードがスキーマにあれば、黙って飛ばさず例外にする（スキーマを直したのに検証が効かない、を防ぐ）。項目どうしの決まり（`list` には `options` が要る、`default` が型と選択肢に合う、`file` が manifest.json のディレクトリの中にある、など）は `EvoElementManifest` が確かめ、`assets/docs/element-manifest.md` に書く。
- D8 旧 DocBlock の読み取りは `manager/includes/element_legacy_docblock.class.inc.php` の `EvoLegacyDocblock` に置く（読むだけ）。読んだものを manifest.json と同じ配列の形に変えて `EvoElementManifest::fromArray()` に渡すので、そのあとの登録の処理は 1 つで済む。`install/functions.php` の `parse_docblock()` は M5 で消す（`assets/docs/migrations.md` 115 の「manager/includes/ へ移す」予定は、これで置き換わる）。
- D9 旧い版の文字列は SemVer に直す: `1.2` → `1.2.0`（足りない桁を 0 で埋める）、`2.1.4r2` → `2.1.4+r2`（`r` 以降をビルドの印にする）。新しい版を作らない（Issue の「不明な版は捏造しない」）。マイグレーションも DB の旧い版に同じ直し方を当てるので、M3 のあと同梱の要素が版の違いで入れ直しの候補に出ることはない。
- D10 アップデートで入れ直すか（`upgrade`）は manifest.json ごとに書けて、省くと種類ごとの既定を使う。既定は `EvoElementTypes` に足す: スニペット・プラグイン・モジュールは入れ直す、チャンク・テンプレート・TV は入れ直さない。`upgrade: false` の要素は、アップデートでは一覧にも出さない（今のテンプレート・TV・`@overwrite false` のチャンクと同じ）。外部の雛形のチャンクは、旧 DocBlock の読み取りで `@overwrite false` が無ければ `upgrade: true` にして今の動きを保つ。チャンクで `upgrade: true` のものは、今は版を見ずに毎回上書きしているのを、ほかと同じく版で比べる形にそろえる（同梱のチャンクは mm_rules だけで `upgrade: false` なので、同梱の動きは変わらない）。
- D11 プラグインの入れ直しは、今の控えの作り方（同名の有効な行を無効にして新しい行を入れる。イベントの実行順を引き継ぐ）を変えない。新しい行に `values`・`manifest_path`・`version` を引き継ぐ。`assets/docs/migrations.md` の「DB にある同梱物の入れ替えが要る版」の決まりもこの作りを前提にしている。
- D12 インストーラーの選択の値は、配列の添字ではなく要素の名前（`elementName`）にする。種類ごとの欄（`snippet[]` など）は今のままなので、名前は種類の中で一意。
- D13 `DocumentParser::parseProperties()` は、配列ならそのまま、JSON の文字列なら `definitions` の既定値と `values` を合わせたもの、旧形式の文字列なら今の読み方で返す。外部のコードと前からあるマイグレーション（Surprises の 19）が呼ぶ公開の関数なので、旧形式も読み続ける。DB に書くのは JSON だけにする。
- D14 実行時に manifest.json を毎回読まないよう、スニペット・プラグインのキャッシュ（`temp/cache/snippet.siteCache.idx.php`・`plugin.siteCache.idx.php`）には、既定値と設定値を合わせた配列を入れる。manifest.json を直したら、キャッシュを消すまで反映されない（文書に書く。アップデーター・`php evo.php migrate`・管理画面の保存はキャッシュを消す）。
- D15 CLI のコマンドは足さない。共通の処理は CLI の `bootstrap.php` を読み込めば呼べることを、検証で `php -r` から確かめる。コマンドは #485・#668 が作る（同梱の要素の同期のコマンド #2065 は対応しないで閉じている）。
- D16 2026-12-15 に改めた（下の決定）。生成した manifest.json の既定値は、その要素の今の実際の値にする（D6 の「manifest.json が無い要素」と同じ考え）。生成したあと、既定値と同じになった設定値は未設定にする（ユーザーの決定と同じ決まり）。実行時に渡る値は変わらない。
- D17 管理画面の `list` は、今の「全部の選択肢を並べた枠（`size` 付きの select）」ではなく、普通のドロップダウンにする（`menu` と `list` を 1 つの型にまとめるため）。
- D18 PR #2116（#1743。要素の `locked` 列を消す）を先に取り込んでから M2・M3 に入る。manifest.json にロックの項目は作らない。
- D19 `assets/elements/` の生成の処理の権限は、その種類の要素の保存と同じ（`manager()->canSaveElement($type, 'edit')`）。新しいアクションの番号は `manager/index.php` の switch と CSRF の一覧（`manager/includes/csrf_token.php` の `csrfProtectedActions()`）に足す。ManagerAPI の `ROUTE_OPERATIONS`（入口の権限の表）は別の作業（#1357）が直している最中なので、その取り込みのあとに足す（表に無い入口は通るので、処理の中で必ず `canSaveElement()` を確かめる）。

- 2026-12-07 / 本人 / 決定: 下の未決 1〜3 は、どれも (a)。管理画面ではプロパティの定義を書かず、manifest.json に書く（未決 1）。`menu`・`list-multi` の値は、移すときに管理画面で選んだ値に直し、直した要素の名前をログに残す（未決 2）。説明文の先頭の版は版の列へ移す（未決 3）。

決めたときの選択肢（本人が (a) を選んだ）:

- 未決 1: 管理画面でプロパティの定義を書けなくなる。今はスニペット・プラグイン・モジュールの編集画面に「プロパティ」の欄（`&limit=表示件数;int;10` を書く textarea）があり、自分で作ったスニペットに定義を足せる。Issue は「定義そのものは管理画面から編集不可」としている。
  - (a) 推奨: Issue どおり。欄をなくし、値の表だけにする。自作のスニペット MyList に `&limit` を足したいときは、「manifest.json を生成する」で `assets/elements/snippet/MyList/manifest.json` を作り、そのファイル（FTP かファイルブラウザ）に定義を書く。定義の正本が 1 か所になり、この計画の範囲に収まる。
  - (b) manifest.json の無い要素に限り、管理画面の表で定義（名前・ラベル・型・選択肢・既定値）も足せる（DB の `definitions` に入る）。「FTP なしで直せる」は保てるが、定義の編集の画面を新しく作る分だけ M4 が大きくなる。(a) で進めて、要望があれば別の Issue で足すこともできる。
- 未決 2: `menu`・`list-multi` のプロパティの値（Surprises の 4）。たとえば `&color=色;menu;red,blue;blue` は、管理画面では blue を選んだように見えるが、今はスニペットに `red,blue` が渡っている。
  - (a) 推奨: 移すときに、管理画面で選んだ値（blue）にする。不具合が直る。今の値（`red,blue`）を前提に書いたスニペットがあれば動きが変わるので、該当する要素の名前をマイグレーションのログに残す。同梱の要素には `menu`・`list-multi` は無い。
  - (b) 今の値（`red,blue`）のまま移す。動きは変わらないが、管理画面で選んだ値と渡る値の食い違いが JSON に残る。
- 未決 3: 説明文の先頭の版（`<strong>1.5.7</strong> 管理画面へのアクセス不要…`）を版の列へ移すと、編集画面の「説明」欄から版が消える。一覧（要素の管理・モジュールの管理）では、版の列の値を説明の前に今と同じ見た目で出す。対象は同梱に限らず、この書き方の行すべて（外部の雛形やプラグインの貼り付けで入ったものも同じ書き方）。
  - (a) 推奨: 移す（D1）。版が 1 か所になり、説明の書き換えで版の比べ方が狂わなくなる。
  - (b) 説明文はそのまま残し、版の列にも写す。見た目は変わらないが、版が 2 か所になり、説明を直すとずれる。

- 2026-12-07 / Claude / M1 の実装で決めたこと（自己レビューの指摘を受けたものを含む）:
  - D7 の読めるキーワードに `$schema`・`$comment` を足す（メモとして読み飛ばす）。`type` は配列でも書ける。SemVer の正規表現とプロパティの型の一覧はスキーマから取り、コードに写さない。`pattern` は `~uD` で読む（末尾の改行を通さない）。
  - `EvoElementManifest::fromFile()`・`EvoElementProperties::runtimeValues()` に、テストのための基準のパスの引数を足す。`propertyErrors()`・`normalizeProperty()` は公開し、DB の `definitions` も同じ決まりで確かめる。
  - `manifest_path` は区切りごとに空・`.`・`..` を断る（`//` と `./` も不可）。
  - `EvoLegacyDocblock::parseFile()`・`parseSource()` は種類を引数で受け、`@category` より優先する（Surprises の 27）。知らない種類は例外にする。M2 のインストーラーは置き場所から種類を渡す（`tv` ではなく `tmplvar`）。
  - 旧形式の定義が D4 の決まりに合わないときは `string` に読み替え、渡る値は変えない: 整数として往復できない `int`（`+5`・`007`・`abc`）は `int_not_integer`、選択肢に無い値の `list` 系は `value_not_in_options` を `notes` に残す。`list` の値は trim せずに比べる（Surprises の 26 の ` dark` は `string` になり、今と同じく ` dark` が渡る）。代わりに M4 の表では、その項目はドロップダウンでなくテキスト欄になる。
  - 4 番目の欄の無い `menu` は、画面が見せている先頭の選択肢を値にする（Surprises の 25。未決 2 の「管理画面で選んだ値」をこの場合に当てたもの。M3 のマイグレーションのログに `menu_value` で残る）。2026-12-07 に本人が「先頭の選択肢にする」に決めた。
  - 直せない版（`1.2b`・`1.0 RC`・`1.2.3.4` など）は `version` に書かず、`notes` に `legacy_version` として元の文字列を残す。M2・M3 の扱い: アップデーターの比べ方（D1）は、manifest の版が無いとき `notes` の元の文字列で比べる（毎回入れ直しの候補にしない）。M3 の版の移し替えでは、直せない版も元の文字列のまま `version` の列へ移す（列は SemVer に限らない）。
  - 名前が D4 の形に合わない旧形式のプロパティ（`1st`・`my param`・`日本語`）は、M1 では `propertyErrors()` で落ちる。D4 の「捨てない」を守るため、M2 で旧 DocBlock の経路の定義の名前の検査をゆるめるか、`values` にだけ残すかを決める。
  - `EvoElementProperties::toLegacyString()` は M2 で足す（M3 で消すつなぎのため）。`EvoElementTypes` の `body_file` は読む所ができる段階で足す。
  - 管理画面の `valuesFromForm()` で `list-multi` と `integer` を空にする扱いは M4 で決める。

- 2026-12-07 / Claude / M2 の実装で決めたこと:
  - アップデーターの版の比べ方（`compare_check()`）: DB の版（説明文の先頭）に `normalizeVersion()` を当ててから manifest の版と比べる。manifest の版が無い旧雛形は `notes` の `legacy_version`（元の文字列）と比べる。どちらも無ければ入れ直しの候補（今と同じ）。説明文に付ける版も同じ順で選ぶ。
  - 名前が D4 の形に合わない旧形式のプロパティ: `EvoElementManifest::fromArray($data, $relativePath, $fromLegacy = true)` のときだけスキーマの `propertyNames` を外して検証し、インストーラーは旧 DocBlock の経路でだけ使う。manifest.json を書くときの決まりは変えない。
  - `toLegacyString()` は `string` → `text`、`integer` → `int` に写す（WebLogin の DB の型が `string` から `text` になるが、渡る値は同じ）。
  - D10 のチャンクの版比較は、版の列が入る M3 に回す。M2 のチャンクは今と同じ（`upgrade: true` は毎回入れ直し、`false` は一覧に出さない）。
  - テンプレート・TV は、M5 まで `upgrade: true` でもアップデートで集めない（Surprises の 33）。
  - 旧雛形の本体は、今の種類ごとの読み方（DocBlock を外す）のまま。manifest の要素は `body()`（先頭の `<?php` の行を外す）。
  - 本体のある種類で `file` の無い manifest は、ログに残して一覧から外す（空の本体で上書きしない）。旧雛形の読み替えの `notes` はインストールのログに残す（オプションの画面とインストールで 2 回出るが、直さない）。
  - 旧雛形の、使わない項目の違反（名前に `/`・長すぎる `@author`・`On` で始まらないイベント名など）で要素ごと外れる件は、ログに残るので、実害が出てから直す。
  - 同梱 13 件の `license` は `GPL` にそろえた。`compare_check()` の名前は SQL の直前でエスケープする。

- 2026-12-07 / 本人 / 決定: 同梱の要素で、manifest.json に空でない既定値のあるプロパティを旧形式で空にしていた行は、既定値に戻さず、空文字を設定値として残す（`values` に `""`）。既定値が無い・空のプロパティは今どおり未設定（渡らない）。該当した要素とプロパティの名前はマイグレーションのログに残す（Surprises の 39）。外部の雛形の入れ直しでも同じ決まりを通す。
- 2026-12-07 / Claude / M3 の実装で決めたこと:
  - 入れ直しで設定値を残す処理は `EvoElementProperties::carryOverValues($stored, $newDefs)` の 1 つにする。旧形式は `fromLegacy()` で読み、`definitions` を持つ JSON は今の実効値を新しい定義の既定値と比べて違う値だけを残す（実効値が空で新しい既定値が空でなければ `""`）。新しい定義に無い名前も残す。`definitions` の無い JSON は値をそのまま残す（Surprises の 40）。
  - 明示の `""` が、新しい定義に `default` が無いと残らない（`carryOverValues()` の比べ方）。M3 ではそこに至る経路がほぼ無いので、M4 で `values` にキーがあるものは `default` があるときだけ比べる形にする。
  - 複製の項目（`EvoElementTypes` の `copy_fields`）に `manifest_path`・`version` を、計画の M4 から前倒しで足す（複製で manifest.json とのつながりが切れ、既定値が消えるのを防ぐ）。
  - 3 つの編集画面の読むだけの表は、新しいファイル `manager/actions/element/properties_readonly.inc.php` に置く（M4 で置き換える）。保存に失敗して戻したフォームの値が表に混ざる件は、M4 で `manifest_path` をフォームから受けない形にするときに消す。
  - オプションの画面（`setup.info.php` の `description`）は、版を見せるために版つきの説明を残す（DB には使わない）。M5 の `options.php` の置き換えで消える。
  - プラグインの DocBlock の貼り付けは、M4 まで `@properties` と版を取り込まない（名前・説明・イベント・カテゴリーは今のまま）。要素の一覧から版が見えないのも、M4 の版の表示まで。
  - `manifest.json` を読めない行は、値を設定値としてそのまま残し、`definitions` は書かず、警告のログに残す。
  - `toLegacyString()`・`mode()`・`propUpdate()`・説明文での版の比べ方は消す。`manager/media/script/element-properties.js` は M4 で置き換えるまで、どこからも読まれないまま残す。

- 2026-12-07 / Claude / 決定: M4 を M4a（プロパティの表・保存・状態ごとの知らせ・版の表示）と M4b（manifest.json の生成・DocBlock の貼り付け）の 2 本に分ける。表と保存だけで 3 つの編集画面・保存の処理・JS・言語ファイルに広がり、生成は新しいアクションとファイルの書き込みを足す別の性質の変更のため。M4a の状態ごとの知らせは、生成ボタンを M4b まで出さない。
- 2026-12-07〜08 / 本人 / 決定（M4a の画面。目視で「分かりにくい」とされ、作り直した）:
  - プロパティは専用の「プロパティ」タブに置く。元の「プロパティ」タブ（カテゴリー・説明など）は「設定」にする。識別子・バージョン・manifest.json の場所は「設定」タブの説明の下に置く（要素そのものの情報のため）。
  - 行はいつでも編集できる。「既定値を使う」のチェックと `prop_default[]` はやめる。既定値と違う行だけ、ラベルの横に ↺（既定値に戻す。Windows Terminal の設定画面と同じ見せ方）と「既定値: …」を出す。既定値と同じ値で保存すると未設定。
  - 画面では「版」でなく「バージョン」と書く（`ui-wording.md`。main の #2136 で既存の文言も直した）。
  - 知らせは、manifest.json の無い状態（`definitions`）では出さない。`manifest_error` のときだけ、何が起きていて何ができるかを書く。
  - プロパティは「要素に毎回渡る既定の引数」とし、定義の無い名前と値を「追加のパラメーター」として正式な機能にする（足す・直す・空にして消す。新規作成でも使える。タブはいつも出す）。定義の編集画面と、サイト側の定義の重ね合わせは作らない。fable の設計の意見を経た判断。
  - 既定値の無い欄は、空で保存すると未設定（何も渡らない）。既定値のある欄を空にすると `""`。
  - manifest.json の無い要素の `definitions` の行は「消す」で定義ごと消せる（画面で定義に対してできるのは削除だけ）。
  - 引数の多いスニペット（Ditto など）は、manifest.json の `properties` に既定値なしで宣言すれば、今の動きを変えずに全部を行として見渡せる。同梱のスニペットへの宣言は #2138（1.4）。M4a では、既定値の無い空の欄に「未設定」を出し、ラベルの横に名前を出す。
- 2026-12-08 / Claude / M4a の実装で決めたこと（計画の M4 の節と違う所）:
  - 状態は `none`・`manifest`・`manifest_error`・`definitions` の 4 つ（値だけの状態は `none` に入れた）。表の部品は `manager/includes/element_properties_form.class.inc.php` の `EvoElementPropertiesForm`。保存のエラーは `redirectToElementForm()` で戻す。
  - `valuesFromForm($definitions, $current, $posted, $remove, $added)`。エラーは `code`（`not_integer`・`not_option`・`not_text`・`bad_name`・`duplicate`・`empty_name`）。追加のパラメーターは「既定値の無い textarea」とみなして同じ経路に通す。比べ方は `EvoElementProperties::sameValue()` の 1 つ（JS は ↺ の出し分けのために同じ決まりで持つ）。
  - 空の扱い: 既定値の無い欄は未設定、既定値のある `string`・`textarea` は `""`、`integer` は未設定、`list-multi` は既定値が空でなければ `[]`。今の値と同じ送信は形ごと残す（ただし既定値の無い欄の空は未設定が勝つ）。選択肢に無い今の値は「（選択肢にありません）」の選択肢として受ける。`list-multi` は選択肢の順、`textarea` は LF で保存する。
  - 名前の形はスキーマの `propertyNames` を `EvoJsonSchemaLite` で当てる（`EvoElementManifest::isPropertyName()`）。名前に `]` を含む旧形式の値は、フォームの名前が壊れるので読むだけの行にする。
  - JS は `EvoPropertyDefaults`（Surprises の 28）で、↺ の出し分けと「行を足す」だけ。↺ のアイコンは Silk に「戻す」系が無いので `undo.svg` を描き、`.icon-button` に重ねて mask でテーマのリンクの色に塗る。
  - 版の表示は a=76 と a=106 の一覧だけ。要素の選択画面・テンプレートの割り当て済み TV・DocManager の一覧は説明だけを出す今のままにする（どれも要素を選ぶ・並べる画面で、バージョンは要らない）。
  - 使わなくなった言語キー `snippet_properties`・`plugin_config`・`module_config` は消す（リポジトリ全体で未使用を確かめた）。言語ファイルは日本語と英語の 2 つだけ。
  - M4b に渡すこと: 生成で、定義の無い設定値は `properties` に入れず `values` に残す（計画の M4 の節の「values だけ → string とみなす」は採らない）。名前の形に合わない `definitions` の扱い。生成ボタンの近くに `definitions` の状態の説明を置く。DocBlock の貼り付けの定義と `prop_value` の合流の順、`@version` の扱い。`manifest_error` の生成ボタンは壊れたファイルを上書きしない。
  - Concrete Steps と Validation の M4 の手順（「既定値を使う」を外す、など）は、M4b のときに今の UI に合わせて書き直す。
- 2026-12-08〜09 / 本人 / 決定（M4a の 2 回目の目視。Ditto の引数の試作を見て）:
  - 引数の多いスニペットは、manifest.json に引数を宣言して全部を行として並べる。同梱のスニペットへの宣言は #2138（日本語の文字列で先に行う）。
  - 固定の既定値は `default` に書いて欄に出す。ページや言語で変わる引数は `default` を書かず、表示だけの `placeholder`（例: 今のリソース）で示す。説明は何に効くかだけにし、「未設定のときは〜」は書かない。
  - プロパティのタブはグローバル設定と同じ見せ方にする: `table.settings`、`group` ごとの見出し（`h3.settings-section`）、選択肢が 3 つ以下の list はラジオ。
  - 「設定」タブの manifest.json の場所を押すと、中身をダイアログで見せる。
  - 文言の多言語化は新しい機能として #2143 で扱う（言語のキーは言語ファイルの名前の検討 #2144 と合わせる）。#2138 はその前に行う。
- 2026-12-09 / Claude / M4a の 2 回目の目視のあとに決めたこと:
  - `placeholder`: 1〜200 字。`string`・`textarea`・`integer` だけ。`list`・`list-multi` と、`default` との同時の指定は誤り（判定は `EvoElementManifest::allowsPlaceholder()` の 1 か所）。実行時は渡さない。無ければ「未設定」。
  - `group`: 1〜100 字、型を問わない。並び順のまま変わったところで見出しと表を分ける。`group` の無い行は先頭にまとめる。実行時は見ない。
  - DB の `definitions` も `placeholder`・`group` を同じ形で通す。不正な組み合わせは誤りにせず読むときに外す（DB の定義は `propertyErrors()` を通さない既存の作り）。
  - ラジオ: `RADIO_MAX_OPTIONS`（3。「未設定」と「選択肢にありません」は数えない）、判定は `usesRadio()`。既定値が無ければ先頭に「未設定」。空文字の選択肢は「空」と出す。
  - `list-multi` の `options` の空文字は誤り（送信の「何も選ばない」の空の項目と区別できない。Codex の指摘）。`list` の空文字は置ける。
  - manifest.json の中身: 画面を出すときに `EvoElementManifest::source()` を `<template>` に `hsc()` で埋め込み、`element-manifest-view.js`（`EvoElementManifestView`）が `textContent` で `<pre>` に移して `EvoDialog` で見せる。要素の 6 画面すべて。`EvoDialog` に `options.node`・`options.wide` を足した。ボタンをリンクの見た目にする共通の部品 `.evo-link-button` を新設した。
  - 入力欄の幅はテーマの `form#mutate input` が決めていて、グローバル設定より 50px 広い。テーマの規則を寄せるのは #2150 に分けた。

- 2026-12-15 / 本人 / 決定: 生成した manifest.json に既定値（`default`）を書かない。サイトの今の値（それまでの既定値と設定値）は、すべて DB の `values` に残す。実行時に渡る値は変わらない。D16 はこれで改める。
  - 理由: `assets/elements/` は Web から開け、既定値に入るサイトの設定値（SMTP のパスワード・API キーなど）がログインなしに読める（Surprises の 52）。この CMS は非エンジニアがレンタルサーバーに置くことが多いので、`.htaccess` などサーバーの設定に頼らない（WordPress も同じ事情で、秘密は DB と `wp-config.php` に置く）。
  - 選ばなかった案: `.htaccess` で `assets/elements/` を読ませない（`.htaccess` を読まないサーバー・規則を足せない環境で効かない）。置き場所を Web の外へ移す（レンタルサーバーではサイトのルートの外に書ける場所がサーバーごとに違い、D3 の置き場所の決まりを作り直すことになる。planner の見立て）。
  - 決まりは `assets/docs/file-storage.md` の決まり 5（Web からそのまま開ける場所に、秘密になりうる値を書かない）に書いた。配るときは、作り手が既定値を手で書く。
  - 2026-12-15 / Claude / 補い（見直しのレビューの指摘）: 値が空（`''`・`[]`）の欄だけは、その空を `default` に書く。`values` に残すと、生成のあと何も触らずに保存したとき「既定値の無い欄の空は未設定」で消え、実行時に渡らなくなるため。空は秘密にならないので本人の決定に反しない。空を `default` にできない欄（integer の `''`、`options` に `''` の無い list の `''`。DocBlock の貼り直しのあとに起きうる）は生成を止める。list-multi の `''` は `[]` と同じ空として `default: []` にする。決まり 5 は、本体が `assets/`・`content/` に書くものに絞った（スナップショットの `temp/backup/` の守りは #2262 で扱う）。
- 2026-12-15 / Claude / M4b の実装で決めたこと:
  - 生成のアクションは 137（`element_type` と `id` を URL のクエリで受ける。`EvoCsrf.post()` は本文にトークンだけを送るため）。`manager/index.php` の switch・`csrfProtectedActions()`・`actionlist.inc.php` に足した。`ROUTE_OPERATIONS` には足さず、処理（`generate_manifest.processor.php`）の中で `canSaveElement($type, 'edit')` を確かめる（D19）。
  - 成功はトースト（`manager()->notice()`）、失敗はダイアログ（`manager()->noticeDialog()`）で、要素の編集画面へ戻る。文言のキーは `notice_manifest_*`（失敗の理由は `notice_manifest_error_<理由>`）。
  - ボタンは 6 種類の編集画面の「設定」タブの「manifest.json の作成」の行（`data-field="manifest-generate"`）。新規・読み取り専用・状態 `manifest` では出さない。`manifest_error` では出すが、つながった先のファイルがあるのに読めないときは上書きせずにエラー（ファイルが無いときは作り直す）。`definitions` の状態では、行の説明に「定義は今 DB にあり、作成すると manifest.json に移る」を足す（M4a から渡した「生成ボタンの近くに説明」）。
  - 書く前に、組み立てた中身を `EvoElementManifest::fromArray()` で確かめ、生成の前の実行時の値（`effective()` に今の定義と設定値）と、生成のあとの値（書く manifest.json の定義と、DB に書く最終の `values`）が同じかを確かめる。違えば何も書かない（`verify_before`）。
  - `properties` の列を書くのはスニペット・プラグイン・モジュールだけ（ほかの 3 種類は列が無い）。`version` は、列の値が `normalizeVersion()` で SemVer に直せたときだけ書く。名前の形に合わない定義が 1 つでもあれば、生成せずにエラーにし、名前を挙げる（黙って捨てない。M4a から渡した点）。定義の無い設定値は `properties` に入れず `values` に残す。
  - 書く先のディレクトリが `assets/` の外を指すリンクなら書かない。`mkdir()` の前に、すでにある一番近い祖先の `realpath()` で確かめ（`isInsideAssets()`。外のリンクの先に空のディレクトリも作らない）、作ったあとにもう一度確かめる（`file-storage.md` の決まり 4）。
  - 書く先にサイトが置いた正しい manifest.json があれば、書かずにつなぎ、値は `adaptValues()`（`carryOverValues()` のあと `withoutDefaultValues()`）でつなぐ先の既定値と同じものを未設定にする。貼り付けた DocBlock の定義に替えるときも同じ関数で合わせる（値の合わせ方を 1 か所にする）。
  - プラグインの DocBlock の貼り付け: JS は `@properties` の行を旧形式のまま hidden の `legacy_properties` に入れるだけで、読まない。保存の `fromPost()` が、状態 `manifest` でないとき（`manifest_error` と `prop_form` の無い送信を除く）だけ `definitionsFromLegacy()` で新しい `definitions` にする。`@version` は使わず、説明にバージョンを付けない。入力エラーで編集画面へ戻したときは、送った `legacy_properties` を hidden に戻す。
  - 貼り付けた DocBlock は、テキストエリアの blur のたびに読み直され、保存すると DB の `definitions` が貼り付けたもので置き換わる。名前・説明・イベント・カテゴリーも blur で上書きする今の動きにそろえた。管理画面で定義に対してできるのは削除だけなので、置き換えで失う編集は無い。
  - DB の更新の失敗は DBAPI が止める（Surprises の 53）。ファイルは残り、もう一度押すとつなぐ。要素を消しても `assets/elements/` の manifest.json は残り、同じ名前で作り直して生成するとそのファイルにつながる（種類と名前が同じとき）。
  - `.gitignore` に `/assets/elements/` を足した（開発の作業ツリーで生成したファイルが未追跡で出ないように）。

- 2026-12-16 / Claude / M5 の作り:
  - `catalog()`・`plan()` の各項目に `options`（旧い雛形だけが持つ値: 雛形のパス・SemVer に直せない版・`@disabled`）を足し、`install($manifest, $options)` へそのまま渡す。クラスはログを書かず、外した要素と注記を `notices()`（`kind` が `SKIPPED` か `NOTE`）で返し、インストーラーがログと結果の画面に出す。
  - テンプレート・TV も manifest の `upgrade` に従う（M5 までの「アップデートで集めない」を解消。同梱は false）。
  - オプション画面の値は `parseText()` を通るので、`hsc()` でなく `hsc_for_tpl()` で出す。チャンク・TV にも版を出す。インストーラーのセッションのキーは `tv` から `tmplvar` に（D2）。
  - `site_plugin_events.priority` の無い DB の分岐は写さない（`isUnsupportedOldDb()` が先に止める）。旧い雛形の `@disabled` は `(bool)(int)` で読む。

計画の分け方（提案）: 1 つの ExecPlan で、1 マイルストーン = 1 PR にする（5 本）。M1 → M2 → M3 の順に積み、M4 と M5 は M3 のあとならどちらが先でもよい（並べて進めてもよい）。M4 が大きくなりそうなら、M4a（プロパティの表示・編集・保存・版の表示）と M4b（生成・警告・貼り付け）に分ける。どれも 1.4 のリリースの前にそろえる（途中の main は、各 PR が単独で壊れない形にする。M3 の「管理画面の一時の扱い」を参照）。

## Outcomes & Retrospective

- 2026-12-16 に完了。PR は 6 本（M1 #2121、M2 #2122、M3 #2131、M4a #2139、M4b #2263、M5 #2265）。#2075 は M5 のマージで閉じた。
- 達成したこと: 同梱の 13 件の要素のメタ情報とプロパティの定義を `manifest.json` へ移し、スキーマと lint で守る。DB は `manifest_path`・`version` と JSON の `properties`（`definitions`・`values`）を持ち、実行時は定義の既定値とサイトの値を重ねて渡す。管理画面はプロパティを表で編集し、manifest.json の無い要素から作れる（空でない既定値は書かない。サイトの値は DB に残す）。インストーラーの要素の登録・更新は `EvoElementInstaller` 1 つになり、Web と CLI から同じ処理を呼べる。
- 計画から変えたこと: D16（生成する manifest.json の既定値はサイトの今の値）を、自己レビューで見つかった「設定値が URL から読める」問題を受けて、本人の決定で「空でない既定値は書かない」に改めた。この決定は `assets/docs/file-storage.md` の決まり 5 として、ほかの場所（スナップショット #2262、システムログ #2266）にも広げた。M4 は大きくなったので M4a・M4b に分けた。
- 学び: 写し替え（M5）では、元の処理にあった癖（同名のチャンクの別名の行など）を保ったまま写し、直すかは別に決めた（Surprises の 56）。修正前と修正後を、9 表の中身・公開側の HTML・ログで並べて比べる検証が、取りこぼしの発見に効いた。黙って外れる経路（壊れた manifest.json）は、計画の検証の表と実装を突き合わせる自己レビューで見つかった。
- 残したこと（別の Issue）: #2138（同梱のスニペットの引数の宣言）、#2143（manifest.json の文言を言語ごとに）、#2144、#2150。Surprises の 7・16・18 は Artifacts の「別の Issue の候補」。

## Context and Orientation

パスはリポジトリのルートからの相対パス。行番号は 2026-12-07 の main（2614cb348）のもの。

同梱の雛形（`*.install_base.tpl`、13 件）:

- スニペット 5: `assets/snippets/ditto/ditto.install_base.tpl`・`eform/eform.install_base.tpl`・`topicpath/topicpath.install_base.tpl`・`wayfinder/wayfinder.install_base.tpl`・`weblogin/weblogin.install_base.tpl`
- プラグイン 4: `assets/plugins/fmp/fmp.install_base.tpl`・`managermanager/mm.install_base.tpl`・`qm/qm.install_base.tpl`・`tinymce7/tinymce.install_base.tpl`
- モジュール 1: `assets/modules/docmanager/docmanager.install_base.tpl`
- チャンク 1: `assets/chunks/mm_rules.install_base.tpl`（ディレクトリ無し。`@overwrite false`）
- テンプレート 1: `assets/templates/bootstrap/bootstrap.install_base.tpl`
- TV 1: `assets/tvs/documentTags.install_base.tpl`（ディレクトリ無し。DB の名前は「キーワード」）
- 修飾子（`assets/modifiers/`）には定義のファイルが無い（スニペットとして扱われる）。今回は種類に足さないが、`type` の値を足せば載せられる形にしておく。

プロパティを持つ同梱の要素は、QM（list・text・int・textarea が 20 個）、TopicPath（`&theme` の list）、WebLogin（string が 5 個、値は空）、ManagerManager（`&config_chunk`）。Ditto・Wayfinder・DocManager の `@properties` は空。eForm と TopicPath の DocBlock には、引数の使い方の説明（`&sendAsText`・`&jsonld` など）が書かれている。これはプロパティではないので、本体のファイルの普通のコメントとして残す（#1881 で引数の宣言に移す）。

DocBlock の読み方（`install/functions.php` の `parse_docblock()` 190-263）: `/**` の次の `@` で始まらない行が名前、その次が説明。`@internal @タグ 値` は `@タグ 値` として読む。

インストーラーの流れ:

- `install/setup.info.php`: 種類ごとに `collectTpls()`（`install/functions.php` 644-652。`assets/<種類>/*.install_base.tpl` と `assets/<種類>/*/*.install_base.tpl`）で雛形を集め、`parse_docblock()` で読み、`$tplTemplates`・`$tplTVs`・`$tplChunks`・`$tplSnippets`・`$tplPlugins`・`$tplModules` を作る。アップデートでは、テンプレート・TV は集めない（6・31）、`@overwrite false` のチャンクは外す（69-71）、スニペット・プラグイン・モジュールは `compare_check()` が `same` なら外す（94・144・179）。プラグインは `@legacy_names` に載った旧名のものを外す（132-142）。版は説明の先頭に付ける（206-211）。
- `install/functions.php`: `compare_check()`（92-173。`mode()` 78-90 で比べ方を選ぶ。プラグインは有効な同名の行が 2 つ以上・旧名の有効な行がある・無効な行だけ、を見分ける）、`legacy_names()`（178-188）、`propUpdate()`（285-307）、`nullToEmpty()`（275-283）、`dbWriteFailed()`（311-314）、`getCreateDbCategory()`（317-338）、`shouldInstallElement()`（879-896）、`hasInstallableElement()`（898-912）、`saveInstallSelection()`（15-23）。
- `install/actions/options.php`: 種類ごとの `block_*()`（326-446。ほぼ同じ関数が 6 つ）でチェックボックスを出す。値は添字、名前と説明はそのまま出している（説明に `<strong>` を含むため）。
- `install/instprocessor.php`: `setup.info.php` を読む（123）→ アップデートならマイグレーション（141-203）→ `create_tables.sql`（215）→ … → 要素の登録（331-336。テンプレート → TV → チャンク → モジュール → プラグイン → スニペットの順）→ マイグレーションの記録（434・437）→ キャッシュを消す（482）。
- `install/processors/prc_ins*.inc.php`: 上の Surprises の 6・9・11・15 のとおり。スニペット・モジュールは同名の行を上書き（モジュールの `guid` は新規のときだけ書く）、プラグインは控えを残して入れ直し、テンプレート・TV はアップデートでは何もしない、チャンクは `overwrite` が false でなければ上書き。
- CLI には要素の登録が無い（`manager/includes/cli/README.md` 90。古い版の DB はアップデーターで上げる。同梱の要素の入れ直しはアップデーターだけが行う）。

プロパティを読む所:

- `manager/includes/document.parser.class.inc.php`: `runSnippet()`（3510-3559）、`_get_snip_result()`（3726-。`properties` が配列ならそのまま使う 3747-3752）、`_getSnippetObject()`（3997-4013）と `setSnippetCache()`（4016-4025）、`invokeEvent()`（5727-。5776 で `parseProperties()`）、`getPluginCode()`（5818）・`getPluginProperties()`（5826）・`setPluginCache()`（5834-5865）、`parseProperties()`（5868-5898）、`addSnippet()`（6029-6036。配列のプロパティを入れる）。
- `manager/includes/cache_sync.class.php`: `_get_snippets()`（613-628）・`_get_plugins()`（631-648）が `snippet.siteCache.idx.php`・`plugin.siteCache.idx.php`（489-491）に `名前Props` として入れる。
- `manager/processors/module/execute_module.processor.php` 57-80（自前の読み方。Surprises の 13）。
- マイグレーション `00000000_baseline.php` 447-452・505-515、`20261107_120000_carry_over_tinymce_body_attributes.php` 27-36（Surprises の 19）。

プロパティを書く所:

- 編集画面: `manager/actions/element/mutate_snippet.dynamic.php`（textarea 223-225、表 43-49）、`mutate_plugin.dynamic.php`（textarea 343-345、DocBlock の貼り付け 62-200）、`mutate_module.dynamic.php`（textarea 285-289、表 84-96）。表は `manager/media/script/element-properties.js`（`EvoElementProperties`）。
- 保存: `manager/processors/snippet/save_snippet.processor.php`（20・71・97 で `clearCache()`）、`plugin/save_plugin.processor.php`（22・64・93）、`module/save_module.processor.php`（23・72・103。設定の共有があるときだけキャッシュを消す）。
- 複製: `EvoElementTypes::all()` の `copy_fields`（`properties` を写す）。

表の定義（`install/sql/create_tables.sql`）: `site_htmlsnippets` 133、`site_modules` 149、`site_plugins` 188、`site_snippets` 213、`site_templates` 229、`site_tmplvars` 287。`properties` は `text`（スニペット・プラグイン・モジュールだけ）。名前は `varchar(50)`。

版の検査（CI）: `.github/scripts/element-version-lint.php` が `assets/{snippets,plugins,modules}/` の `*.install_base.tpl` を、今の版以下で一番新しい `release-*` のタグと比べ、中身が違うのに `@version` が同じなら落とす（`.github/workflows/element-version-lint.yml`）。決まりは `assets/docs/migrations.md` の「同梱の要素の雛形」（150-161）。

マイグレーションの決まり（`assets/docs/migrations.md` 77-118）: 冪等に書く、表を作るのは `create_tables.sql` だけ、同じ変更をマイグレーションと `create_tables.sql` の両方に入れる、版の条件を書かない、利用者の設定を上書きしない、配布から外したファイルは `EvoRetiredFiles::groups()`（`manager/includes/retired_files.class.inc.php`）に足して `removeRetiredFiles()` で消す、失敗は `EvoMigrationException`。補助は `EvoMigrationHelper`（`manager/includes/migration_helper.class.inc.php`。`addColumn()`・`columnExists()`・`rows()`・`exec()`・`log()` など）。

そのほかの前提:

- 自動の読み込み（autoload）は無い。`manager/includes/*.class.inc.php` は使う所で `require_once MODX_CORE_PATH . '…'` する（例 `ex_managerapi.php` 6）。
- PHP は 7.4 以上で動かす（`match`・`str_contains()`・名前付き引数・nullsafe 演算子は使わない）。DB に固有の SQL・JSON の関数は使わない（JSON は PHP で読み書きし、DB には文字列で入れる）。
- 配布 zip は `.github/scripts/build-release-zip.sh` で作る（`.github/` は入らない）。大きさの基準は 1.7 MiB。
- 管理画面のリクエストの値は `assets/docs/request-input.md` の型つきのヘルパーで読む。配列だけを受ける欄は `postv()` で受けて `is_array()` で確かめる（`saveInstallSelection()` と同じ形）。
- 条件付き GET の早い返し方（`index.php` の先頭近く）は読むファイルを増やさない。この計画のクラスは、キャッシュを作るときと DB から読み直すときにだけ読み込む。

## Plan of Work

### M1: 仕様・検証・読み込み（動きは変えない）

新しいファイルを足すだけで、今の処理からはまだ呼ばない。

- `manager/includes/schemas/element-manifest.schema.json`: D2・D4 の形を JSON Schema（draft 2020-12 の書き方の一部）で書く。プロパティの定義は `$defs/property` に置き、manifest.json の `properties` と、DB の `definitions` の検証の両方から参照する。
- `manager/includes/json_schema_lite.class.inc.php`: `EvoJsonSchemaLite::validate($data, array $schema): array`（エラーの配列。各エラーは `/properties/limit/default` のような場所と文）。D7 のキーワードだけを読み、知らないキーワードは `InvalidArgumentException`。
- `manager/includes/element_manifest.class.inc.php`: `EvoElementManifest`。ファイルか配列から作り、スキーマと項目どうしの決まりで確かめ、正規化した値を返す（下の Interfaces）。`EvoElementManifestException` はエラーの配列を持つ。
- `manager/includes/element_legacy_docblock.class.inc.php`: `EvoLegacyDocblock::parseFile($path)`・`parseSource($source)` が、今の `parse_docblock()` と同じ読み方（Surprises の 17 の癖は再現しない。値の無いタグは無いものとする）で読み、D2 の行き先に移した manifest.json の形の配列を返す。旧形式の `@properties` は `EvoElementProperties::definitionsFromLegacy()` に渡す。
- `manager/includes/element_properties.class.inc.php`: `EvoElementProperties`。D5・D6 の読み書きと、実行時に渡す値の計算、管理画面のフォームから設定値を作る処理。
- `manager/includes/element_types.class.inc.php`: 種類ごとの `manifest` の項目を足す（`upgrade_default`、本体の列（`snippet`・`plugincode`・`modulecode`・`snippet`（チャンク）・`content`・無し）、本体のファイル名の決まり、`assets/` の下のディレクトリ名（`snippets`・`plugins`・`modules`・`chunks`・`templates`・`tvs`））。種類ごとの違いは分岐でなくこの表で持つ。
- `.github/scripts/element-manifest-lint.php` と `.github/workflows/element-manifest-lint.yml`: `assets/` の下の manifest.json を全部 `EvoElementManifest` で確かめる。加えて、スクリプトの中の小さな例（正しいもの 1 つ・壊れたもの数個）で、検証が通すもの・落とすものが期待どおりかを確かめる（検証のクラスの自己確認）。この時点では manifest.json が 0 件なので、例の確認だけが走る。
- `assets/docs/element-manifest.md`（新規）: manifest.json の書き方、置き場所（D3）、プロパティの定義と設定値（D4・D5）、旧形式からの読み方（D6）、版（D1・D9）、`upgrade`（D10）、キャッシュとの関係（D14）。`AGENTS.md` のドキュメントマップに 1 行足す（「要素の manifest.json」）。

### M2: 同梱の 13 件を移す

- 各要素のディレクトリに `manifest.json` と本体のファイル（D3）を作り、`*.install_base.tpl` を消す。チャンクと TV は自分のディレクトリへ移す（`assets/chunks/mm_rules/`・`assets/tvs/documentTags/`）。
  - 版は D9 で直す: ditto `2.1.4+r2`、eform `1.5.1`、topicpath `2.3.1`、wayfinder `2.1.0`、weblogin `1.3.0`、fmp `1.3.0`、managermanager `0.4.1`、qm `1.5.7`、tinymce7 `1.0.1`、docmanager `1.2.0`、mm_rules `1.0.5+r2`、bootstrap `1.0.0`、documentTags は書かない。
  - プロパティは旧 `@properties` を D4 の形に写す。既定値は旧形式の 3 番目（list は 4 番目）の欄。空なら `default` を書かない。ManagerManager の末尾の `;` は落とす（値は `mm_rules`）。
  - documentTags の `templateAssignments` は今の `["xRay"]` のまま写す（Surprises の 16。直すなら別の Issue）。
  - eForm・TopicPath の使い方の説明は、本体のファイルの先頭の普通のコメント（`/* … */`）に移す。
- インストーラーが manifest.json を読むようにする（M5 まではつなぎの形）:
  - `install/setup.info.php`: 雛形を集める所を、`assets/<種類のディレクトリ>/*/manifest.json` を `EvoElementManifest::fromFile()` で読む形に変える。外部の雛形のために `*.install_base.tpl` も `EvoLegacyDocblock` で読むが、同じ種類・同じ `elementName` の manifest.json があれば、雛形のほうは使わない（Surprises の 20）。manifest.json のあるディレクトリの雛形も使わない。読めない manifest.json は、その要素だけ一覧から外し、インストールのログ（`log_install_event()`）に場所とエラーを残す。
  - 作る配列の形（`$tplSnippets` など）は今のまま。`properties` は `EvoElementProperties::toLegacyString($definitions)` で旧形式の文字列にする（つなぎ。M3 で消す）。`tpl_file_path` は本体のファイルを指す。
  - `prc_ins*.inc.php` の本体の読み方を「ファイルの中身から先頭の `<?php` の行を外したもの」にそろえる（DocBlock を外す `preg_replace` をやめる。本体のファイルには旧 DocBlock が無い）。
- `.github/scripts/element-version-lint.php`: 対象を `assets/{snippets,plugins,modules}/*/manifest.json` と、その `file` の本体に変える。タグの中身と比べて、本体か manifest.json（`version` と `properties` を除く。プロパティの定義は実行時に manifest.json から読むので、DB の入れ直しは要らない）が違うのに `version` が同じなら落とす。タグに manifest.json が無ければ飛ばす（最初の版）。
- 古い雛形を消すマイグレーション（`manager/includes/migrations/<日時>_remove_element_install_base_files.php`）: `EvoRetiredFiles::groups()` に `element_install_base` を足し（`dir` は `assets/`、`files` は上の 13 件の `assets/` からの相対パス）、`removeRetiredFiles('element_install_base')` を呼ぶ。
- 文書: `assets/docs/migrations.md` の「同梱の要素の雛形」を「同梱の要素の manifest.json」に書き直す（版の上げ方・保守ブランチの決まり・CI・テンプレートと TV と チャンクの扱い）。`assets/plugins/tinymce7/README.md` 26、`assets/snippets/weblogin/snippet.weblogin.php` 3、`assets/snippets/eform/snippet.eform.php` 3・12、マイグレーション 2 本のコメント（`20261107_120000_…` 23、`20261107_130000_…` 35）の雛形のパスを manifest.json に直す。

### M3: DB と実行時

- 列: 6 つの表に `manifest_path varchar(255) NULL DEFAULT NULL` と `version varchar(64) NOT NULL DEFAULT ''` を足す（`create_tables.sql` とマイグレーションの両方）。
- マイグレーション（`manager/includes/migrations/<日時>_element_manifest_properties.php`）。順に、どれも何度流しても同じ結果になる形で:
  1. 列を足す（`addColumn()`。あれば何もしない）。
  2. 版を移す: `version` が空で、説明が `^<strong>(\d[0-9A-Za-z.+-]{0,62})</strong>\s*` に合う行の版を D9 で直して `version` へ入れ、説明からその部分を外す（未決 3）。
  3. 同梱の要素をつなぐ: `assets/` の下の manifest.json（同梱の 13 件）を読み、種類の表で `name`（テンプレートは `templatename`）が `elementName` と同じで `manifest_path` が空の行に `manifest_path` を入れる。プラグインの控え（無効の同名の行）も同じ要素なので入れる。
  4. `properties` を移す: スニペット・プラグイン・モジュールで、`properties` が空でなく、まだ JSON の形（`{` で始まり、読めて `values` か `definitions` を持つ）でない行を、D6 で JSON にして id で書き換える。1 行ずつ書き換えるので、途中で止まっても、次に流したときは残りの行だけを移す。
  5. ログ: 移した行の数（種類ごと）、manifest.json を読めずに定義なしで移した行、`menu`・`list-multi` を持っていた要素の名前（未決 2）、知らない型を `string` にしたプロパティ。値そのものはログに入れない（利用者のデータのため）。
- 実行時:
  - `DocumentParser::parseProperties()` を D13 の形にする。
  - `setSnippetCache()`・`runSnippet()` の DB から読む所・`setPluginCache()` と、`cache_sync.class.php` の `_get_snippets()`・`_get_plugins()` で、`名前Props` に `EvoElementProperties::runtimeValues($row)`（manifest.json を読み、既定値と設定値を合わせた配列。同じ manifest.json は 1 回の処理で 1 度だけ読む）を入れる。manifest.json を読めなかったときは、設定値だけで動かし、`evo()->logEvent()` で警告を残す（キャッシュを作るたびに要素ごとに 1 回）。
  - `execute_module.processor.php` の自前の読み方を `EvoElementProperties::runtimeValues()` に置き換える。
- インストーラー（M5 で置き換えるまでの最小の手直し）:
  - `setup.info.php` のつなぎ（`toLegacyString()`）と説明への版の付け足しをやめ、配列に `definitions`・`manifest_path`・`version` を持たせる。
  - `compare_check()` は説明ではなく `version` の列で比べる（D1）。
  - `prc_insSnippets`・`prc_insPlugins`・`prc_insModules` は `propUpdate()` の代わりに、DB の今の `values` を残して JSON を書く（manifest.json のある要素は `definitions` を書かない。外部の雛形の要素は `definitions` を書く）。6 つの処理とも `manifest_path`・`version` を書き、説明に版を付けない。
- 管理画面の一時の扱い（M4 までのあいだ main を壊さないため）: 3 つの編集画面の textarea と `EvoElementProperties`（JS）の表を、読むだけの表（名前と今の値）に替え、3 つの保存の処理は `properties` を書かない。M4 で消す。
- 文書: `assets/docs/deprecations.md`（`properties` 列が JSON になること、旧形式の文字列を DB から直接読んでいる拡張への影響、`parseProperties()` は両方読むこと）、`assets/docs/cache-mechanism.md`（D14）、`assets/docs/events-and-plugins.md` 9-11（プロパティの出どころ）。

### M4: 管理画面

M4a（表・保存・状態ごとの知らせ・版の表示）と M4b（生成・貼り付け）の 2 本に分けた。画面の形は本人の目視で決めた（Decision Log の M4a）。

- プロパティのタブ（スニペット・プラグイン・モジュール。M4a）: 専用の「プロパティ」タブに置く（元の「プロパティ」タブは「設定」にした）。部品は `EvoElementPropertiesForm`（`manager/includes/element_properties_form.class.inc.php`）の `tab()`。定義（manifest.json か `definitions`）からサーバー側で行を組み、グローバル設定と同じ `table.settings-table` で、`group` ごとに見出し（`h3.settings-section`）を分ける。
  - 行はいつでも編集できる。「既定値を使う」のチェックと `prop_default[]` は作らない。既定値と違う行だけ、ラベルの横に ↺（既定値に戻す）と「既定値: …」を出す。既定値と同じ値で保存すると未設定。既定値の無い欄は空で保存すると未設定、既定値のある欄を空にすると `""`。
  - 入力欄は型で決める: `string`・`integer` は文字の欄、`textarea`（と改行を含む値）は textarea、`list` は選択肢が 3 つ以下ならラジオでほかはドロップダウン（D17）、`list-multi` はチェックボックス。選択肢に無い今の値は「（選択肢にありません）」として残す。`placeholder` があれば空の欄に出す。`required` は印だけ。
  - 定義の無い名前と値は「追加のパラメーター」（足す・直す・空にして消す。新規作成でも使える）。`definitions` の状態の行には「消す」（定義ごと消す。画面で定義に対してできるのは削除だけ）。
  - JS は `manager/media/script/element-properties.js` の `EvoPropertyDefaults`（↺ の出し分けと「行を足す」だけ）。
- 保存（M4a）: `EvoElementPropertiesForm::fromPost()` が `prop_value[名前]`・`prop_remove[名前]`・`prop_new_name[]`・`prop_new_value[]`・`prop_form`（表を出した印。無ければプロパティを変えない）を受け、`EvoElementProperties::valuesFromForm()` で設定値を作る。型と選択肢に合わない値は保存せずに編集画面へ戻して知らせる（`redirectToElementForm()`）。`manifest_path` はフォームから受けない。M3 の一時の扱い（`properties_readonly.inc.php`）は消した。
- 状態は `EvoElementProperties::inspect()` の `none`・`manifest`・`manifest_error`・`definitions` の 4 つ（値だけの行は `none`。定義の無い値は追加のパラメーター）。知らせは `manifest_error` のときだけ、タブの先頭に `.warning` の段落で、場所と理由と「保存しても設定値は消えない」を出す。識別子・バージョン・manifest.json の場所は「設定」タブの説明の下の行に出し、場所を押すと中身を `EvoDialog` で見せる（`element-manifest-view.js`）。チャンク・テンプレート・TV も同じ行を出す（`EvoElementPropertiesForm::render()`）。
- manifest.json の生成（M4b。アクション 137。D19）: 6 種類の編集画面の「設定」タブに「manifest.json の作成」の行（`data-field="manifest-generate"`）を出す。新規・読み取り専用・状態 `manifest` では出さない。行の説明に作成先のパスを出し、`definitions` の状態では「定義は今 DB にあり、作成すると manifest.json に移る」を足す。押すと確認のあと `index.php?a=137&element_type=<種類>&id=<id>` へ POST する（CSRF の一覧に載せるので GET は 405）。処理（`manager/processors/element/generate_manifest.processor.php`）は `canSaveElement($type, 'edit')` を確かめてから `EvoElementManifestWriter::generate($type, $id)` を呼び、成功はトースト、失敗はダイアログを積んで編集画面へ戻る。
  - 書く先は D3 の `assets/elements/<種類>/<ディレクトリ名>/manifest.json`。
  - 書く先にファイルがあり、正しい manifest.json で `type` と `elementName` がこの要素と同じなら、書かずにつなぐ。値は `adaptValues()` で、つなぐ先の既定値と同じものを未設定にする。違う・壊れている・読めないなら、何も変えずにエラー（上書きしない）。`manifest_error` で、つながった先のファイルがあるのに読めないときも同じ。
  - 中身: `schemaVersion: 1`、`name: "local/<名前>"`（ユーザーの決定。名前に `/` や制御文字があれば `local/id-<id>`）、`type`、`elementName`、`version`（列の値が SemVer に直せるとき）、`description`、`category`（カテゴリーの名前）、プラグインは `events`、モジュールは `guid`・`sharedParams`、TV は `caption` などと `templateAssignments`、`properties`（定義だけ。空でない `default` は書かない。空の値の欄だけ空を `default` に書く）。`file` は書かない（本体は DB のまま。#586 で扱う）。
  - 値: サイトの今の値（定義の既定値と設定値。設定値が勝つ。定義の無い設定値も）は、すべて DB の `values` に残す（`prepare()`）。例外は値が空（string・textarea・list の `''`、list-multi の `[]`）の欄で、その空を `default` に書いて `values` から外す（空は秘密にならない。`values` に残すと、生成のあと何も触らずに保存したとき「既定値の無い欄の空は未設定」で消える）。空を `default` にできない欄（integer の `''`、`options` に `''` の無い list の `''`）は、生成を止める（`empty_not_representable`）。生成した manifest.json は URL で開けるので、サイトの値を書かない（Decision Log の 2026-12-15、`file-storage.md` の決まり 5）。実行時に渡る値は変わらない。名前の形に合わない定義があれば、生成せずにエラー。
  - 書く前に、中身を `EvoElementManifest::fromArray()` で確かめ、前後の実行時の値（`effective()`）が同じかを確かめる。書く先のディレクトリが `assets/` の外を指すリンクなら、`mkdir()` の前に止める（`isInsideAssets()`）。同じディレクトリの一時ファイルに書いて `rename()` で置き換え、`fromFile()` で読み直してから、DB の `manifest_path` を入れ、`properties` を `values` だけにする（`definitions` を消す。列があるスニペット・プラグイン・モジュールだけ）。DB の更新の失敗は DBAPI が止める（ファイルは残り、もう一度押すとつなぐ）。
  - 書けない（ディレクトリを作れない・権限が無い）ときは、パスと「`assets/elements/` に書き込めるようにする」直し方を出し、DB は変えない。
  - 成功・失敗は `evo()->logEvent()` に残し、成功したときだけキャッシュを消す。
- プラグインの DocBlock の貼り付け（M4b。`mutate_plugin.dynamic.php`）: 名前・説明・イベント・カテゴリーを埋めるのは今のまま（テキストエリアの blur で読む）。説明にバージョンを付けず、`@version` は使わない。`@properties` の行はそのまま hidden の `legacy_properties` に入れ（JS は読まない）、保存の `fromPost()` が、状態 `manifest` でないとき（`manifest_error` を除く）だけ `definitionsFromLegacy()` で `definitions` にし、同じ画面で送った値を `adaptValues()` で合わせる。入力エラーで戻したときは `legacy_properties` を戻す。
- 版の表示（M4a）: 要素の管理（`resources.static.php`、a=76）とモジュールの管理（`modules.static.php`、a=106）の一覧で、`version` の列を説明の前に `<strong>`（`hsc()` を通す）で出す。要素を選ぶ・並べる画面（要素の選択画面・テンプレートの割り当て済み TV・DocManager の一覧）は説明だけのまま。
- 複製: `EvoElementTypes::all()` の `copy_fields` の `manifest_path`・`version` は M3 で足した。
- 言語ファイル: `manager/includes/lang/` の日本語と英語に文言を足す（`assets/docs/ui-wording.md`。画面では「版」でなく「バージョン」）。
- 文書: `assets/docs/element-manifest.md` の「管理画面」と「管理画面からの生成」、`assets/docs/manager-components.md`（`element-properties.js` の役目）、`assets/docs/method-index.md`。M4b で `assets/docs/file-storage.md` の決まり 5 と、`AGENTS.md` の「AIが誤りやすいポイント」の 1 行を足した。

### M5: 共通の登録・更新の処理

- `manager/includes/element_installer.class.inc.php`: `EvoElementInstaller`（下の Interfaces）。画面に何も出さず、セッションも読まない。結果（状態・id・文）を配列で返し、失敗は `EvoElementInstallException`。SQL に入れる値は、実行の直前に `db()->escape()` か `(int)` を通す（Surprises の 9 が直る）。
  - `catalog()`: `assets/` の下の manifest.json と外部の雛形（M2 の決まり）を集め、旧名で置き換えられたプラグインを外す。
  - `plan($catalog, $isUpgrade)`: 要素ごとに `new`・`update`・`same`・`user_disabled` を決める（今の `compare_check()` と `setup.info.php` の外し方を 1 か所に。`upgrade: false` の要素はアップデートでは出さない）。
  - `install($manifest, $options)`: 種類ごとの登録（今の 6 つの処理の動きを保つ。プラグインの控え・イベントの実行順の引き継ぎ・旧名の停止、モジュールの `guid` は新規のときだけ、TV のテンプレートの紐付け、カテゴリーを作る）。
- インストーラー: `setup.info.php` は `catalog()` と `plan()` を呼ぶだけにする。`options.php` の 6 つの `block_*()` を、種類の表で回す 1 つの関数にまとめ、値を名前にし（D12）、名前・版・説明を `hsc()` で出し、`is_check()` と 30-34 行の `$_SESSION` を `sessionv()` に替える（Surprises の 10）。`instprocessor.php` 331-336 を、種類の順に `install()` を呼んで結果を `ok()`・`ng()` で出す形にする。
- 消す: `install/processors/prc_ins*.inc.php`、`install/functions.php` の `key_field()`・`table_name()`・`mode()`・`compare_check()`・`legacy_names()`（マイグレーション 2 本はコメントで名前を挙げているだけなので、コメントを直す）・`parse_docblock()`・`getString()`・`propUpdate()`・`parseProperties()`・`collectTpls()`・`shouldInstallElement()`・`hasInstallableElement()`、`setup.info.php` の `get_installset()`・`add_version_strings()`。`getCreateDbCategory()`・`nullToEmpty()`・`dbWriteFailed()` は、ほかで使っていなければクラスの中へ移す。
- 文書: `assets/docs/migrations.md` 115（同梱物の入れ替えが要る版のマイグレーションは `EvoElementInstaller` を呼ぶ）、`manager/includes/cli/README.md` 90 の「同梱の要素の入れ直しはアップデーターだけ」はそのまま（コマンドは足さない）、`assets/docs/architecture.md` にインストーラーの要素の登録の流れがあれば直す、`assets/docs/method-index.md`。

### DocumentParser への影響

- `executeParser()`・`prepareResponse()`・`postProcess()`: 流れは変えない。これらの中で起きるイベント（`OnWebPageInit`・`OnLoadWebDocument`・`OnWebPagePrerender`・`OnWebPageComplete` など）で動くプラグインに渡すプロパティの出どころが、`invokeEvent()` → `getPluginProperties()`・`setPluginCache()` の中で変わる（M3）。
- `parseDocumentSource()`: スニペットの呼び出し（`evalSnippets()` → `_get_snip_result()`・`runSnippet()`）で渡す既定の引数の出どころが変わる（M3）。呼び出しで渡した引数が既定の引数より優先されるのは変わらない。
- 渡る値は、移したあとも今と同じ（未決 2 で直す `menu`・`list-multi` を除く）。

### キャッシュへの影響

- `temp/cache/snippet.siteCache.idx.php`・`plugin.siteCache.idx.php` の `名前Props` が、文字列から配列になる（M3）。古いキャッシュの文字列も `parseProperties()` が読めるので、消す前でも動く。アップデーター（`instprocessor.php` 482）と `php evo.php migrate` はキャッシュを消す。
- manifest.json を直したら、キャッシュを消すまで実行時の既定値は変わらない（D14）。管理画面の保存と生成はキャッシュを消す。モジュールの保存（`save_module.processor.php` 103）は設定の共有があるときだけ消しているが、モジュールのプロパティはキャッシュに入らないので変えない。
- ページのキャッシュ（`temp/cache/` の `*.pageCache.php`）は、出力が変わらないので触らない。

## Concrete Steps

検証の環境は `assets/docs/` と `.claude/skills/adaptive-validation-runner/` に従い、Docker（`compose.yml` の `app`・`db`）で動かす。以下の `<uf>` は `references/upgrade-fixtures.md` の「環境変数をまとめるラッパー」。

1. M1
   - 編集: `manager/includes/schemas/element-manifest.schema.json`・`json_schema_lite.class.inc.php`・`element_manifest.class.inc.php`・`element_legacy_docblock.class.inc.php`・`element_properties.class.inc.php`（新規）、`manager/includes/element_types.class.inc.php`、`.github/scripts/element-manifest-lint.php`・`.github/workflows/element-manifest-lint.yml`（新規）、`assets/docs/element-manifest.md`（新規）、`AGENTS.md`（ドキュメントマップ）
   - 実行: `docker compose exec app php .github/scripts/element-manifest-lint.php`
   - 期待: `0 manifests scanned, self-check ok`（壊れた例が全部落ち、正しい例が通る）。スキーマに知らないキーワードを 1 つ足すと例外で止まる
   - 実行（旧 DocBlock の読み取りが今と同じに読むか）: 作業用ディレクトリに比べるスクリプトを置き、`docker compose exec app php <スクリプト>` で動かす（スクリプトは `manager/includes/cli/bootstrap.php` と `install/functions.php` を読み込む）。13 件の雛形を `parse_docblock()` と `EvoLegacyDocblock::parseFile()` の両方で読み、名前・説明・版・カテゴリー・installset・events・legacy_names・プロパティ（`parseProperties()` の結果と、`EvoElementProperties::effective()` に `fromLegacy()` の結果を渡したもの）を並べる（スクリプトはコミットしない）
   - 期待: 13 件とも一致（Surprises の 17 の DocManager の `@guid` だけが「無い」で一致）
   - 実行（PHP 7.4）: `docker run --rm -v "$PWD":/app -w /app php:7.4-cli sh -c 'for f in manager/includes/json_schema_lite.class.inc.php manager/includes/element_*.class.inc.php; do php -l $f; done && php .github/scripts/element-manifest-lint.php'`
   - 期待: 構文エラーなし、lint の結果が 8.4 と同じ
   - コミットの案: `feat(element): manifest.json の仕様と読み込み・検証のクラスを足す`
2. M2
   - 編集: 13 件の `assets/**/manifest.json` と本体のファイル（新規）、13 件の `*.install_base.tpl`（削除）、`install/setup.info.php`、`install/processors/prc_ins*.inc.php`（本体の読み方）、`.github/scripts/element-version-lint.php`、`manager/includes/retired_files.class.inc.php`、`manager/includes/migrations/<日時>_remove_element_install_base_files.php`（新規）、`assets/docs/migrations.md`、上の Plan of Work のコメント・README
   - 実行: `docker compose exec app php .github/scripts/element-manifest-lint.php` → `13 manifests scanned, self-check ok`。`git fetch --tags && php .github/scripts/element-version-lint.php` → `0 violations`。落ちることの確かめ: M2 のコミットに一時的なタグ（`git tag tmp-m2`）を付け、`assets/snippets/ditto/snippet.php` を 1 文字変えて `version` を変えずに `php .github/scripts/element-version-lint.php tmp-m2` を流すと `1 violations`（確かめたらタグと変更を消す）
   - 実行: 本体のファイルを直に開く `curl -s -o /dev/null -w '%{http_code}\n' http://<アドレス>/assets/snippets/ditto/snippet.php`（13 件のうち本体のある 12 件）
   - 期待: 500 か空の 200 で、ログイン・DB の書き込み・メールなどの副作用が無い（`temp/logs/` に新しい記録が増えない）
   - 実行: 新規インストール（`setup-site.js --sample` と、サンプルなし）を main と並べ、要素の表を `SELECT name, description, category, properties, disabled FROM modx_site_snippets ORDER BY name` など 6 表と `site_plugin_events` で取り出して比べる
   - 期待: 違いは、スニペットの本体から旧 DocBlock が無くなったこと、eForm・TopicPath の本体の先頭のコメントの形、ManagerManager の `&config_chunk` の末尾の `;` が無いことだけ（実行時の値は同じ）
   - 実行: 1.3.1J のコードと DB に、このブランチを `<uf> overlay <ref>` で上書きし、アップデーターのオプションの画面を開く
   - 期待: 同梱の要素が 1 回ずつ並ぶ（古い雛形と二重にならない）。アップデートのあと 13 件の `*.install_base.tpl` が消えている（`ls assets/**/*.install_base.tpl` が空）
   - コミットの案: `refactor(install): 同梱の要素の定義を manifest.json に移す`、`ci(element): 版の検査を manifest.json に合わせる`
3. M3
   - 編集: `install/sql/create_tables.sql`、`manager/includes/migrations/<日時>_element_manifest_properties.php`（新規）、`manager/includes/document.parser.class.inc.php`、`manager/includes/cache_sync.class.php`、`manager/processors/module/execute_module.processor.php`、`install/setup.info.php`・`install/functions.php`（`compare_check()`）・`install/processors/prc_ins*.inc.php`、3 つの編集画面と 3 つの保存の処理（一時の扱い）、`assets/docs/deprecations.md`・`cache-mechanism.md`・`events-and-plugins.md`
   - 準備（1.3.1J のサイト）: `git worktree add --detach <work>/old release-1.3.1J` で立ち上げ、`setup-site.js --sample --editor` で入れ、管理画面で次を作る: QM の `tbwidth` を `80%`、TopicPath の `theme` を `bootstrap5`、新しいスニペット `PropDump`（本体 `ksort($params); return '<pre>' . htmlspecialchars(var_export($params, true)) . '</pre>';`、プロパティ `&a=A;string;x &b=B;int;0 &c=C;list;p,q;q &d=D;menu;r,s;s &e=E;list-multi;u,v,w;u,w &f=F;string; &g=G;textarea;1%3D2%261`）、`[[PropDump]]` だけを本文に書いた文書。その文書の出力を保存しておく。`php evo.php db:snapshot` で控えを取る
   - 実行: `<uf> overlay <このブランチ>` → アップデーターを最後まで進める → 同じ文書の出力を取る → `SELECT name, manifest_path, version, description, properties FROM modx_site_snippets` と `modx_site_plugins`
   - 期待: `PropDump` の出力が前と同じ（`d`・`e` は未決 2 で決めた値。(a) なら `d` が `s`、`e` が `u,w`、ほかは同じ。`f` は渡らない）。同梱の要素に `manifest_path` と `version`（`2.1.4+r2` など）が入り、説明から `<strong>…</strong>` が消える。QM の `properties` は `{"values":{"tbwidth":"80%"}}` だけ（既定値と同じ値は未設定）。TopicPath は `{"values":{"theme":"bootstrap5"}}`。`PropDump` は `definitions` を持ち、`values` は空。QM のツールバーの幅が 80% のまま、TopicPath の出力が bootstrap5 の形のまま。プラグインのイベントの実行順（`site_plugin_events.priority`）が前と同じ
   - 実行（再実行）: アップデーターをもう一度通す。前後で `SELECT id, properties, manifest_path, version, description FROM …` の 3 表の内容の `md5` を比べる
   - 期待: 同じ（マイグレーションは未適用が無く、インストーラーは全部 `same`）
   - 実行（途中の失敗）: 控えに戻し、`site_plugins` の特定の id の更新を断るトリガー（`CREATE TRIGGER … BEFORE UPDATE … SIGNAL SQLSTATE '45000'`）を作ってからアップデーターを流す → 止まったのを見て、トリガーを消し、もう一度流す
   - 期待: 1 回目はマイグレーションの ID とエラーが出て止まり、それまでの行は JSON、残りは旧形式のまま、公開側は動く（`parseProperties()` が両方読む）。2 回目で残りが移り、最後の状態が失敗しなかったときと同じ（上と同じ `md5` の比べ方）
   - 実行（スキーマの比べ方）: `<uf> snapshot ref.tsv`（新規インストール）と、1.3.1J と 1.0.0J のフィクスチャを `<uf> build`・`load`・`migrate`・`create-tables` してからの `snapshot`、`<uf> diff`
   - 期待: 違いなし（新しい 2 列が両方に同じ定義である）
   - 実行（CLI の経路）: 1.3.1J をアップデーターで上げたあとに、このブランチのマイグレーションだけを未適用にした状態（M3 のマイグレーションの記録の行を消す）で `docker compose exec app php evo.php migrate`
   - 期待: `Applied <ID>`、内容は上と同じ
   - コミットの案: `feat(db): 要素の manifest_path と版の列を足し、プロパティを JSON に移す`、`refactor(parser): プロパティの既定値を manifest.json から読む`
4. M4
   - 編集（M4a）: 6 つの編集画面（`manager/actions/element/mutate_*.dynamic.php`）と 3 つの保存の処理、`manager/includes/element_properties_form.class.inc.php`（新規）、`manager/includes/element_properties.class.inc.php`、`manager/media/script/element-properties.js`（置き換え）・`element-manifest-view.js`（新規）・`evo-dialog.js`、`manager/media/style/common/forms.css`、`resources.static.php`・`modules.static.php`、`manager/actions/element/properties_readonly.inc.php`（削除）、言語ファイル、文書
   - 編集（M4b）: `manager/includes/element_manifest_writer.class.inc.php`・`manager/processors/element/generate_manifest.processor.php`・`tests/Unit/ElementManifestWriterTest.php`（新規）、`manager/index.php`・`manager/includes/csrf_token.php`・`manager/includes/actionlist.inc.php`（a=137）、`element_properties.class.inc.php`（`withoutDefaultValues()`・`adaptValues()`）、`element_properties_form.class.inc.php`（生成の行・貼り付け）、`mutate_plugin.dynamic.php`（貼り付け）、言語ファイル、`.gitignore`、`assets/docs/element-manifest.md`・`file-storage.md`・`method-index.md`、`AGENTS.md`
   - 実行（単体）: `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit --filter ElementManifestWriter`
   - 期待: 通る（空でない `default` を書かないこと、`prepare()` で実行時の値が変わらないこと、生成のあと何も変えずに保存する往復で実行時の値が変わらないこと、名前の形に合わない定義のエラー、種類ごとの項目、外を指すリンクの判定）
   - 実行（Playwright、`adaptive-validation-runner` の手順）: M3 のあとのサイトで、QM の編集画面の「プロパティ」タブを開き、`tbwidth` の欄を空にして保存 → DB と出力を見る。↺ を押して（欄が既定値の `90%` に戻る）保存
   - 期待: 空にしたときは `{"values":{"tbwidth":""}}` で、ラベルの横に ↺ と「既定値: 90%」が出て、QM に空の幅が渡る。↺ のあとの保存で `values` から消え、既定値の `90%` が渡る
   - 実行（生成）: `PropDump` の編集画面の「設定」タブで、「manifest.json の作成」の行の説明（作成先のパスと、定義が DB から移ること）を見てから、ボタンを押して確認に答える
   - 期待: 成功のトーストが出て、`assets/elements/snippet/PropDump/manifest.json` ができる。`name` は `local/PropDump`、`properties` の各項目に `default` が無い。DB の `manifest_path` が入り、`properties` は `definitions` が消えて `values` に `a=x`・`b=0`・`c=q`・`d=s`・`e=[u,w]`・`g=1=2&1` が入る（`f` は既定値が無かったので入らない）。文書の出力は前と同じ。「設定」タブに生成の行は出なくなる
   - 実行（ほかの種類）: TV とプラグイン（つながっていないもの。サンプルではつながっていないのは Minimal Template だけなので、DB に直接作る。Surprises の 54）で生成する
   - 期待: TV は `caption`・`inputType` などと `templateAssignments`（テンプレートの名前の順）、プラグインは `events`（名前の順）。イベントの実行順（`site_plugin_events.priority`）は変わらない
   - 実行（権限不足）: `assets/elements/snippet` を作って `chmod 555` にしてから、別のスニペットで生成を押す
   - 期待: パスと直し方のエラーのダイアログ。DB は変わらず、`assets/elements/` に一時ファイル（`manifest.json.tmp*`）も残らない
   - 実行（外を指すリンク）: `assets/elements` を消し、`ln -s /tmp/outside assets/elements`（`/tmp/outside` は空のディレクトリ）にしてから生成を押す
   - 期待: `assets/` の外を指しているエラー。`/tmp/outside` の中に何もできず（空のディレクトリも作られない）、DB は変わらない
   - 実行（既にあるファイル）: 生成した `PropDump` の manifest.json を壊した JSON（`{`）に書き換え、編集画面で生成を押す（状態 `manifest_error`）。次に `manifest_path` を空に戻してから押す
   - 期待: どちらも上書きせずにエラー（ファイルの中身は `{` のまま）。正しい manifest.json に戻してから押すと、書かずにつなぐ（「つなぎました」のトースト）。つなぐ先に既定値があれば、それと同じ値は `values` から消える
   - 実行（壊れた manifest.json）: `assets/snippets/topicpath/manifest.json` を壊して、TopicPath の編集画面を開いて保存し、公開側の出力とシステムログを見る
   - 期待: 「プロパティ」タブに警告、設定値（`theme`）は保存のあとも残る。公開側は `theme` の設定値だけで動き、システムログに manifest.json を読めない警告が残る
   - 実行（簡単な要素）: 新しいスニペット `return date('Y');` を作って保存し、`[[Year]]` を出す
   - 期待: 警告は出ず、年が出る。`properties` は空、`manifest_path` は NULL。新規の画面には生成の行が出ず、保存のあとの編集画面に出る
   - 実行（貼り付け）: 新しいプラグインに、M2 より前の `qm.install_base.tpl` の中身（`git show release-1.3.1J:assets/plugins/qm/qm.install_base.tpl`）を貼って保存する。名前は同梱の QM と同じ `Quick Manager+` になるので、重複で編集画面へ戻される。戻った画面で名前を `QM copy` に変えて保存
   - 期待: 名前・イベント・カテゴリーが埋まり（今と同じ）、説明にバージョンが付かず、`version` も空のまま。戻された画面でも `legacy_properties` が残り、2 回目の保存で「プロパティ」タブに QM の 20 個が出る（`definitions`。`values` は空）。「設定」タブの生成の行に、定義が DB にあることの説明が出る
   - 実行: 権限のない人（スニペットの保存の権限を外したロール）で生成の処理に POST を直接送る。CSRF のトークンなしでも送る。GET でも開く
   - 期待: どれも断られ（GET は 405）、ファイルも DB も変わらない
   - コミットの案: `feat(manager): プロパティの表を manifest.json の定義から組み立てる`、`feat(manager): manifest.json を生成するボタンを足す`、`feat(manager): プラグインの DocBlock の貼り付けでプロパティの定義を受ける`、`fix(manager): 生成した manifest.json に既定値を書かず、サイトの値を DB に残す`
5. M5
   - 編集: `manager/includes/element_installer.class.inc.php`（新規）、`install/setup.info.php`・`install/actions/options.php`・`install/instprocessor.php`・`install/functions.php`、`install/processors/`（削除）、マイグレーションのコメント、文書
   - 実行（CLI から呼べるか）: 新規インストールした直後の DB で、要素の表を空にしてから `docker compose exec app php -r 'require "manager/includes/cli/bootstrap.php"; require_once MODX_CORE_PATH."element_installer.class.inc.php"; $i = new EvoElementInstaller(); foreach ($i->plan($i->catalog(), false) as $p) { if (in_array("base", $p["manifest"]->installSet(), true)) { $r = $i->install($p["manifest"]); echo $p["key"], " ", $r["status"], "\n"; } }'`
   - 期待: `installSet` に `base` のある要素が `installed` で並び、セッションの警告が出ない。表の中身が Web のインストーラーで入れたものと同じ
   - 実行: Web の新規インストール（サンプルあり・なし）とアップデート（1.3.1J から、M3 と同じ準備）を、M4 の後の状態と並べて、6 表と `site_plugin_events` を比べる。オプションの画面で 1 件だけチェックを外して進める
   - 期待: 表の中身が同じ。チェックを外した要素だけ入れ直されない。利用者が無効にしたプラグイン（FMP を無効にしておく）は、チェックが外れた状態で「サイトで無効」の印つきで出る
   - コミットの案: `refactor(install): 要素の登録・更新を EvoElementInstaller にまとめる`

各マイルストーンの PR の前に、`/doc-audit` で文書を確かめ、`bash .github/scripts/build-release-zip.sh HEAD <work>/after.zip` と `bash .github/scripts/build-release-zip.sh origin/main <work>/before.zip` で大きさを比べる。

## Validation and Acceptance

完了の条件は、次の表の動きが Docker（PHP 8.4・MariaDB 11、標準の環境）で確かめられること。PHP 7.4 は `php:7.4-cli` で、新しいクラスの構文・lint・旧 DocBlock の読み比べ・プロパティの変換（M3 のマイグレーションの変換の関数を、旧形式の例の表で回すスクリプト）を確かめる。DB に固有の SQL と JSON の関数は使わないので、MySQL 5.7 の確かめは、列を足すマイグレーションを `mysql:5.7` のフィクスチャで 1 回流すだけにする。

| 経路 | 確かめること | main と同じであるべきこと |
| --- | --- | --- |
| 新規インストール（サンプルなし・あり） | 同梱の要素が入り、`manifest_path`・`version` が入る。`properties` は設定値が無いので空 | 入る要素・カテゴリー・イベントと実行順・TV のテンプレートの紐付け（紐付かないことも含む）・公開側のサンプルのページの HTML |
| 1.3.1J からのアップデート（`upgrade-fixture.js` の `overlay`） | プロパティの設定値が残り、既定値と同じ値は未設定になる。版が列へ移る。古い雛形が消える | 実行時に渡る値（`PropDump` の出力。未決 2 を除く）、QM・TopicPath・ManagerManager の動き、プラグインの実行順、利用者が無効にしたプラグインの扱い、mm_rules のチャンクを上書きしないこと、テンプレート・TV を触らないこと |
| 1.0.0J のフィクスチャから | スキーマが新規インストールと同じ（`<uf> diff`） | — |
| アップデーターの再実行 | 何も変わらない（`md5` が同じ） | — |
| マイグレーションの途中の失敗 | 2 回目で残りだけ移り、最後の状態が同じ | 失敗している間も公開側が動く |
| `php evo.php migrate` | アップデーターと同じに移る | — |
| 管理画面の編集・保存 | 行の値を空にして保存すると `""`（既定値の無い欄は未設定）、↺ で戻して保存すると未設定、追加のパラメーターの追加と削除、型に合わない値で戻される | 簡単な要素（manifest.json なし）の作成・保存・実行、複製、名前の変更 |
| manifest.json の生成 | 成功すると manifest.json の `properties` に `default` が無く、DB の `values` にサイトの今の値がすべて入り、出力が同じ。既にある正しいファイルにつなぐ、壊れたファイルを上書きしない、書き込めないときと `assets/` の外を指すリンクのときは何も書かず DB を変えない、権限と CSRF | 生成の前後の公開側の出力 |
| 壊れた manifest.json（同梱） | 管理画面の警告、設定値を失わない、公開側はログに警告を残して動く、インストーラーはその要素だけ `ng` で残りを入れる | — |
| 外部の雛形（`assets/snippets/foo/foo.install_base.tpl` を置く） | インストーラーが一覧に出して入れ、`definitions` を持つ | 今と同じ名前・説明・カテゴリー・プロパティの値で入る |
| プラグインの DocBlock の貼り付け | 名前・イベント・カテゴリー・プロパティの定義（説明にバージョンを付けない。入力エラーで戻しても定義を失わない） | 名前・イベント・カテゴリーの埋まり方 |
| CI | `element-manifest-lint`・`element-version-lint` が通る。壊すと落ちる | ほかの CI |
| 配布 zip | 大きさの差が +30 KiB 以内（雛形の DocBlock が減り、manifest.json・スキーマ・クラスが増える） | 1.7 MiB の基準を超えない |

Issue の完了条件との対応: 仕様・スキーマ・共通の読み込みと検証（M1）、同梱の移行と新規・更新での登録（M2・M3・M5）、外部の旧形式の読み取り（M1・M2・M4 の貼り付け）、既存の DB の移行（M3）、管理画面（M4）、簡単な要素（M4 の表の行）、Web・CLI 共通（M5）、CI と `migrations.md`（M2）、テスト（この表）。

## Idempotence and Recovery

- マイグレーションは、列の追加は `addColumn()`（あれば何もしない）、版の移し替えは `version` が空の行だけ、つなぎは `manifest_path` が空の行だけ、`properties` はまだ JSON でない行だけを対象にするので、何度流しても 1 回目のあとは変わらない。1 行ずつ書き換えるので、途中で止まっても次に流せば残りから続く。止まっている間は、未適用のマイグレーションがあるので公開側は `update_guard` の 503 になる（前からの作り）。マイグレーションの記録が済んだあとは、`parseProperties()` と `runtimeValues()` が旧形式と JSON の両方を読むので、行が混ざっていても動く。
- 古い雛形の削除は `removeRetiredFiles()` で、消せなければ設定の確認の画面が知らせ続ける。
- manifest.json の生成は、書いてから DB を変える順で、DB の書き換えに失敗してももう一度押せば「つなぐ」になる。ファイルは一時ファイルから `rename()` で置き換えるので、半端な manifest.json は残らない。既にあるファイルは上書きしない。
- インストーラーは、`plan()` が `same` を返す要素を入れ直さないので、何度通しても同じ。
- 作業を中断したときは、このファイルの Progress を見て、終わっていないマイルストーンから続ける。検証で DB を壊したときは、`php evo.php db:snapshot` の控えから戻す（`assets/docs/backup.md`）か、`setup-site.js --reinstall` で入れ直す。

## Artifacts and Notes

- Issue: #2075
- 親: #2076
- ブランチ: `docs/2075-element-manifest-plan`（`gh issue develop 2075` で作った。計画だけをコミット。実装の段階ごとのブランチは、計画の確認後に main から作る）
- M1: ブランチ `refactor/2075-m1-element-manifest`（2026-12-07、origin/main から。Issue に紐づけない。計画のコミットを持ってきて、M1 の PR に含める。PR の本文は `Refs #2075`）。PR #2121（マージ済み）
- M2: ブランチ `refactor/2075-m2-element-manifest`（2026-12-07、M1 のマージ後の origin/main から。Issue に紐づけない。PR の本文は `Refs #2075`）。PR #2122（マージ済み）
- M3: ブランチ `refactor/2075-m3-element-manifest`（2026-12-07、M2 のマージ後の origin/main から。Issue に紐づけない。PR の本文は `Refs #2075`）。PR #2131（マージ済み）
- M4a: ブランチ `refactor/2075-m4-element-manifest`（2026-12-07、M3 のマージ後の origin/main から。Issue に紐づけない。PR の本文は `Refs #2075`）。PR #2139（マージ済み）
- M4b: ブランチ `refactor/2075-m4b-element-manifest`（2026-12-15、origin/main 76fd417cc から。Issue に紐づけない。PR の本文は `Refs #2075`）。PR #2263
- M5: ブランチ `refactor/2075-m5-element-manifest`（2026-12-16、M4b のマージ後の origin/main 0bfc41e6f から。Issue に紐づけない。最後の段階なので PR の本文は `Closes #2075`）。PR #2265
- 関係する Issue: #2138（同梱のスニペットの引数を `properties` に宣言する。M4a のあと）、#2143（manifest.json の文言を言語ごとに書く）、#2144（言語ファイルの名前を言語のコードにするかの検討）、#2150（要素の編集画面の入力欄の幅をテーマの規則から共通の規則へ）
- 関係する Issue・PR: #586（要素の正本をファイルへ。この計画は規約とメタ情報の先行）、#485（CLI のインストーラー。M5 の `EvoElementInstaller` を呼ぶ側）、#668（system:upgrade。同じく呼ぶ側）、#1881（スニペットの引数の宣言。manifest.json の `properties` の上に作る）、#2065（同梱の要素の同期のコマンド。対応しないで閉じた）、#1743・PR #2116（`locked` 列の削除。先に取り込む）、#1357（ManagerAPI の権限の表。M4 の入口の権限の表への追加はこの取り込みのあと）
- 別の Issue の候補（この計画では直さない）: documentTags の紐付け先 `xRay` が無い（Surprises の 16）、モジュールの設定の共有が働いていない（Surprises の 18）、同名の有効なプラグインが 2 行あるときに経路で動きが違う（Surprises の 7）
- 想定のコミットの分け方は Concrete Steps の各マイルストーンの「コミットの案」。PR は 1 マイルストーンにつき 1 本

## Interfaces and Dependencies

外部のライブラリは足さない（JSON Schema の検証は自前の `EvoJsonSchemaLite`）。PHP 7.4 で動く書き方にする。

manifest.json の例（同梱の QM。キーの名前は D2）:

    {
        "schemaVersion": 1,
        "name": "modxcms-jp/qm",
        "type": "plugin",
        "elementName": "Quick Manager+",
        "version": "1.5.7",
        "description": "管理画面へのアクセス不要。今開いているページから編集ウィンドウを開きます",
        "category": "Manager and Admin",
        "file": "plugin.php",
        "installSet": ["base"],
        "license": "GPL",
        "events": ["OnParseDocument", "OnWebPagePrerender", "OnDocFormPrerender", "OnDocFormSave", "OnManagerLogout"],
        "legacyNames": ["QM+", "QuickEdit"],
        "properties": {
            "loadtb": {"label": "Load modal box in front-end", "type": "list", "options": ["true", "false"], "default": "true"},
            "tbwidth": {"label": "Modal box window width", "type": "string", "default": "90%"},
            "tplid": {"label": "New document template id", "type": "integer"},
            "custombutton": {"label": "Custom buttons", "type": "textarea"}
        }
    }

DB の `properties` の例: `{"values":{"tbwidth":"80%"}}`（manifest.json のある要素）、`{"values":{},"definitions":{"a":{"label":"A","type":"string","default":"x"}}}`（manifest.json の無い要素）。

クラス（名前と主な引数。細部は実装で決めてよいが、呼ぶ側の形は変えない）:

- `EvoJsonSchemaLite::validate($data, array $schema, string $path = ''): array` — エラーの配列（`['path' => '/properties/a/type', 'message' => '…']`）。知らないキーワードは `InvalidArgumentException`。
- `EvoElementManifest::fromFile(string $relativePath): self` / `fromArray(array $data, string $relativePath = ''): self` — 失敗は `EvoElementManifestException`（`errors(): array`）。読むのは `manifest_path` の決まり（D3）に合うパスだけ。
- `EvoElementManifest` の読み出し: `identifier()`・`type()`・`elementName()`・`version()`・`description()`・`category()`・`installSet()`・`upgrade()`（省いたときは `EvoElementTypes` の既定）・`properties()`（正規化した定義の配列）・`events()`・`legacyNames()`・`guid()`・`sharedParams()`・`tv()`（TV の項目の配列）・`relativePath()`・`body(): ?string`（`file` の中身から先頭の `<?php` を外したもの。`file` が無ければ null）。
- `EvoElementManifest::normalizeVersion(string $legacy): string` — D9。
- `EvoLegacyDocblock::parseFile(string $path): ?array` / `parseSource(string $source): ?array` — manifest.json の形の配列。DocBlock が無ければ null。
- `EvoElementProperties::decode(?string $stored): array` — `['values' => [], 'definitions' => null|array, 'legacy' => bool]`。旧形式の文字列は `fromLegacy()` で読んで `legacy` を真にする。
- `EvoElementProperties::encode(array $values, ?array $definitions): string` — D5。両方空なら `''`。
- `EvoElementProperties::fromLegacy(string $legacy, ?array $manifestDefinitions): array` — D6。`['values' => …, 'definitions' => …, 'notes' => [...]]`（`notes` は `menu`・知らない型などのログ用）。
- `EvoElementProperties::definitionsFromLegacy(string $legacy): array` — 旧形式の `@properties` から定義（既定値つき）。
- `EvoElementProperties::withoutDefaultValues(array $values, array $definitions): array` — 設定値から、定義の既定値と同じもの（比べ方は `sameValue()`）を除く。定義に無い名前と、既定値の無い定義の値は残す。
- `EvoElementProperties::adaptValues(string $stored, array $newDefinitions): array` — 今の `properties` 列の文字列から、新しい定義のもとで残す設定値（`carryOverValues()` のあと `withoutDefaultValues()`）。既存の manifest.json につなぐ生成と、貼り付けた DocBlock の定義に替える保存が使う。
- `EvoElementProperties::runtimeValues(array $row): array` — DB の行（`properties`・`manifest_path`）から、実行時に渡す文字列の配列。manifest.json は 1 回の処理で 1 度だけ読む（静的なキャッシュ）。読めなければ設定値だけを返し、`evo()->logEvent()` で警告。
- `EvoElementProperties::effective(array $definitions, array $values): array` — 既定値と設定値を合わせて文字列にそろえる。
- `EvoElementProperties::valuesFromForm(array $definitions, array $current, array $posted, array $remove, array $added = []): array` — `['values' => …, 'errors' => [['name', 'path', 'code'], …]]`（`$added` は追加のパラメーターの `['name' => …, 'value' => …]` の組）。
- `EvoElementProperties::toLegacyString(array $definitions): string` — M2 のつなぎ。M3 で消す。
- `EvoElementManifestWriter::generate(string $type, int $id): array` — `['path' => サイトのルートからの相対パス, 'created' => bool]`（`created` が偽なら、ある manifest.json に書かずにつないだ）。失敗は `EvoElementManifestWriteException`（`key()` は言語のキー `notice_manifest_error_<key>` の後ろ、`args()` は文に差し込む値、`level()` はログの種類（2 は利用者が直せるもの、3 はファイル・DB の失敗）、`userMessage()` は画面に出す文）。ログ（`evo()->logEvent()`）は成功も失敗も中で残し、成功したときだけキャッシュを消す。権限は呼ぶ側が確かめる。
- `EvoElementManifestWriter::compose(string $type, int $id, array $row, array $definitions, array $related = []): array` — manifest.json の中身（DB に触れない。`properties` に空でない `default` を書かない）。`$related` は `category`・`events`・`templates`。`relativePath($type, $name, $id)`・`directoryName($name, $id)` は書く先。
- `EvoElementManifestWriter::prepare(array $definitions, array $values): array` — 生成する定義（空の値だけ `default` に書く）と、DB の `values` に残すサイトの今の値（定義の既定値に設定値を重ねたもの）を `['definitions' => …, 'keep' => …]` で返す。空を `default` にできない欄があれば `EvoElementManifestWriteException`（`empty_not_representable`）。
- `EvoElementManifestWriter::isInsideAssets(string $base, string $directory): bool` — `$directory`（まだ無くてもよい）が `$base` の `assets/` の実体の中にあるか。すでにある一番近い祖先の `realpath()` で比べ、切れたリンクは外とみなす。
- `EvoElementInstaller::catalog(): array` / `plan(array $catalog, bool $isUpgrade): array`（各要素 `['key' => 種類:名前, 'manifest' => EvoElementManifest, 'status' => 'new'|'update'|'same'|'user_disabled', 'options' => 旧い雛形だけの値]`）/ `notices(): array`（外した要素と注記。`kind` が `SKIPPED` か `NOTE`）/ `install(EvoElementManifest $m, array $options = []): array`（`['status' => 'installed'|'upgraded', 'id' => int]`）。失敗は `EvoElementInstallException`。セッションと出力を使わない。
- `DocumentParser::parseProperties($properties): array` — D13。

ほかの部品とのつながり:

- `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）に種類ごとの manifest の項目を足す。権限の項目は別の作業（#1357）が触る可能性があるので、足すのはキーだけにし、取り込みの順を確かめる。
- `EvoMigrationHelper` と `EvoRetiredFiles`（M2・M3 のマイグレーション）。
- `manager()->canSaveElement()`・`manager()->notice()`・`EvoFieldRow`・`EvoFormFlow`（M4）。
- #1881 は、manifest.json に引数の宣言のキー（プロパティの表には出さないもの）を足すことになりうる。足すときは、スキーマ・`EvoElementManifest`・`assets/docs/element-manifest.md` を同じ PR で直す（`schemaVersion` は、読めない古い本体があるときだけ上げる）。
