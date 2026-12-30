# 要素の manifest.json

要素（スニペット・プラグイン・モジュール・チャンク・テンプレート・TV）の名前・説明・版・プロパティの定義を書く JSON のファイル `manifest.json` の決まり。DB にはサイトごとの状態（設定値・有効か無効か・イベントの紐付け）だけを残し、定義は manifest.json から読む。経緯と段階（M1〜M5）は ExecPlan `.agent/plans/archive/2026-12-16-element-manifest.md`（Issue #2075）。

この文書は仕様と、読み込み・検証のクラスの決まり。同梱の要素の登録（インストーラー）と実行時（DocumentParser・キャッシュ・モジュールの実行）は manifest.json を読む。管理画面が manifest.json を読む部分は、段階ごとに移している途中で、そのたびにこの文書へ足す（今は、スニペット・プラグイン・モジュールの編集画面がプロパティの表を出して設定値を保存し、6 種類すべての編集画面が manifest.json を生成できる。プラグインの編集画面は、貼り付けた DocBlock の `@properties` を定義として受ける）。

用語は `EvoElementTypes`（`manager/includes/element_types.class.inc.php`）のキーにそろえる。種類は `template`・`chunk`・`snippet`・`plugin`・`module`・`tmplvar`（インストーラーの `tv` は `tmplvar`）。

## 置き場所

PHP と素材を同じフォルダーに置く理由と、直接開かれたときの決まりは `file-storage.md` の「assets/ に置くコードと素材」。

1 つのディレクトリに 1 つの要素、ファイル名は `manifest.json` に固定する。

| 置き場所 | 用途 |
| --- | --- |
| `assets/<種類のディレクトリ>/<名前>/manifest.json` | 同梱・外から入れた要素。種類のディレクトリは `snippets`・`plugins`・`modules`・`chunks`・`templates`・`tvs`（`EvoElementTypes::manifest($type)['dir']`） |
| `assets/elements/<種類>/<ディレクトリ名>/manifest.json` | 管理画面で作った要素に生成するもの。配布 zip に `assets/elements/` は入れないので、上書きのアップデートで消えない |

- 生成するときの `<ディレクトリ名>` は、要素の名前が `[A-Za-z0-9][A-Za-z0-9_.-]{0,63}` に合えば名前そのまま。合わなければ（日本語など）`id-<id>`（例 `assets/elements/tmplvar/id-3/`）。`assets/<種類のディレクトリ>/<名前>/` のほうは、配る人が決める
- DB の `manifest_path` は、サイトのルートからの相対パス。`assets/` で始まり `/manifest.json` で終わり、区切り（`/`）ごとに空・`.`・`..` が無く、`\` と制御文字を含まないものだけを受ける（`EvoElementManifest::isValidPath()`）
- 読むときは実体のパス（`realpath()`）が `MODX_BASE_PATH . 'assets/'` の実体の中にあることも確かめる。リンクで外を指すものは読まない（`file-storage.md` の決まり 2）
- 大きさは 1 MiB まで

本体のファイルは、同じディレクトリに `snippet.php`・`plugin.php`・`module.php`（先頭に `<?php` の行を書く。DB に入れるときに外す）、`chunk.html`、`template.html` の名前で置く。TV には本体が無い。

サイトの要素（`name` が `modxcms-jp/` で始まらないもの）の本体をファイルに書くときは、5 種類とも `<種類>.php`（`chunk.php`・`template.php` など）にして、1 行目に守りの行を置く（URL で直接開かれても中身が出ないように。`file-storage.md` の決まり 5）。形と読み書きは `EvoElementFile`（`manager/includes/element_file.class.inc.php`）。

| 種類 | 1 行目 | 2 行目から |
| --- | --- | --- |
| スニペット・プラグイン・モジュール | `<?php defined('MODX_BASE_PATH') || exit;` | DB の本体と同じ PHP（`<?php` を書かない） |
| チャンク・テンプレート | `<?php __halt_compiler(); ?>`（`EvoGuardedFile::GUARD`） | HTML そのもの |

- 読むとき（`EvoElementManifest::body()`）は、1 行目がちょうど守りの行なら外す（行末は CRLF でもよい）。守りの行の無い PHP の本体は、先頭の `<?php` を外す。改行は変えない
- 守りの行の後ろに置くと動かない PHP の本体（先頭の開始タグは Parse error、`namespace` の宣言と `declare` の `strict_types`・`encoding` は Fatal error）は、ファイルにしない（`EvoElementFile::refusal()`）
- `assets/elements/<種類>/` は、その種類の要素を保存する権限が無い人には、ファイルブラウザーで開けない（`PathGuard::protectedPathsFor()`。テンプレート変数は `save_template`）
- DB の `body_hash` は、最後に同期したファイル全体の sha1。`EvoElementFile::sync()` は、`body_source` が `file` のサイトの要素で、ファイルがこれと違うときだけ、本体の列と `body_hash` を書く

## 書き方

キーの名前は camelCase。JSON Schema `manager/includes/schemas/element-manifest.schema.json` が形の正本で、ここにないキーは書けない（打ち間違いに気づけるように）。`$schema` だけは書いてよい（エディターの補完のため。読むときは使わない）。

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
        "events": ["OnParseDocument", "OnWebPagePrerender"],
        "legacyNames": ["QM+", "QuickEdit"],
        "properties": {
            "loadtb": {"label": "Load modal box in front-end", "type": "list", "options": ["true", "false"], "default": "true"},
            "tbwidth": {"label": "Modal box window width", "type": "string", "default": "90%"},
            "tplid": {"label": "New document template id", "type": "integer"}
        }
    }

| キー | 必須 | 内容 |
| --- | --- | --- |
| `schemaVersion` | 必須 | この定義の仕様の版。今は `1`。知らない値は読まずにエラー |
| `name` | 必須 | 識別子。`vendor/name` の形（`vendor` は `[a-z0-9][a-z0-9_.-]*`、`/` のあとは空でなく `/` と制御文字を含まない文字列）。MODX の中の呼び出し名（`elementName`）とは別。将来のパッケージ配布のためのもので、検証と表示にだけ使う。同梱は `modxcms-jp/<ディレクトリ名を小文字にして _ を - にしたもの>`、管理画面で作ったものは `local/<名前>` |
| `type` | 必須 | 種類（上の 6 つ） |
| `elementName` | 必須 | MODX の中の名前（DB の `name`・`templatename` に入る値）。50 文字まで |
| `version` | 任意 | 要素の版。書くなら SemVer（下の「版」） |
| `description` | 任意 | 説明。255 文字まで |
| `category` | 任意 | カテゴリーの名前。45 文字まで |
| `file` | 任意 | 本体のファイル。manifest.json のあるディレクトリからの相対パスで、`..` と絶対パスは不可。そのディレクトリの外を指すリンクも不可。TV には書けない |
| `installSet` | 任意 | `base`・`sample` の配列。書かなければどのインストールにも入れない |
| `upgrade` | 任意 | アップデートで入れ直すか。省くと種類ごとの既定（下の「`upgrade`」） |
| `license`・`authors`・`homepage` | 任意 | 配布の情報。`authors` は `name`（必須）と `homepage` の配列。`homepage` は `http://` か `https://` の URL |
| `properties` | 任意 | プロパティの定義（スニペット・プラグイン・モジュール）。下の「プロパティ」 |
| `requires` | 任意 | 動くのに要る本体（`evo`）と PHP（`php`）のバージョン（スニペット・プラグイン・モジュール）。下の「動くのに要るバージョン」 |

種類ごとに書けるキー（`EvoElementTypes::manifest($type)['keys']`。それ以外の種類で書くとエラー）:

- スニペット: `properties`・`requires`
- プラグイン: `properties`・`requires`・`events`（イベント名の配列。`On` で始まる）・`legacyNames`（置き換える旧い名前の配列）
- モジュール: `properties`・`requires`・`guid`・`sharedParams`（設定の共有）
- TV: `caption`・`inputType`・`inputOptions`・`default`・`outputWidget`・`outputWidgetParams`・`templateAssignments`（テンプレート名の配列）

ロック（`locked`）の項目は無い。ロック自体が廃止された（#1743）。

## プロパティ

スニペット・プラグイン・モジュールに渡る既定の引数の定義。`[[Ditto? &tpl=...]]` の呼び出しで渡した引数がこれより優先される。1 項目は次のキー。

| キー | 内容 |
| --- | --- |
| `label` | 必須。管理画面に出す名前 |
| `description` | 説明 |
| `type` | `string`（省くとこれ）・`textarea`・`integer`・`list`（1 つ選ぶ）・`list-multi`（いくつか選ぶ） |
| `options` | 選択肢の文字列の配列。`list`・`list-multi` には必須、ほかには置けない |
| `default` | 既定値。`string`・`textarea` は文字列、`integer` は整数、`list` は `options` のどれか、`list-multi` は `options` から選んだ文字列の配列。配布物としての既定値で、サイトごとの既定値は管理画面の「プロパティ」の設定値で決める |
| `placeholder` | 管理画面の空の入力欄に薄く出す文字列。表示だけで、実行時には何も渡さない。`string`・`textarea`・`integer` だけに置け、`list`・`list-multi` と、`default` があるプロパティには置けない（誤り）。DB の `definitions` にも同じ項目を書ける |
| `group` | 管理画面で行をまとめる小見出しの文字列（1〜100 字）。プロパティの並び順のまま、前の行と `group` が変わったところで小見出しを出す。`group` の無い行は小見出しを出さない。実行時は見ない。型を問わず置ける。DB の `definitions` にも書ける |
| `required` | 管理画面で印を出すだけ。実行時は見ない |

- `list-multi` の `options` に空文字は置けない（誤り。送信で「何も選ばない」を知らせる空の項目と区別できなくなるため。旧形式の選択肢は空を除いて読むので、移した定義には出ない）
- 名前は `[A-Za-z_][A-Za-z0-9_.-]*`
- `group` の無い行は、先頭にまとめて並べる（小見出しの付いた行のあいだに置くと、見出しなしの表がその位置で挟まる）
- DB の `definitions` では、不正な組み合わせ（`list` の `placeholder`、`default` と `placeholder` の併記など）を誤りにせず、読むときに外す
- `default` を書かないプロパティは、未設定のとき実行時に渡さない（スニペットの中の `isset($tpl)` が偽になる）
- 既定値を書けない引数（値がページや言語で変わるもの。例: Ditto の `parents` は今のリソース、`dateFormat` は言語ごとの書式）には、`default` の代わりに `placeholder` で、空のときに何が使われるかを書く（「今のリソース」など）。`default` を書くと実行時に値が渡って挙動が変わるため、書けない引数だけに使う。欄は空のままで、触らずに保存しても値は入らない。`placeholder` が無い既定値の無い欄は、「未設定」と出る
- 真偽の型は無い。2 択は `list` の `true,false` で書く
- 多言語のラベルは今は無い

## プロパティの設定値（DB の properties 列）

サイトの利用者が管理画面の表で選んだ値は、定義とは別に DB の `properties` 列へ JSON で入れる。

    {"values": {"tbwidth": "80%"}}
    {"values": {}, "definitions": {"a": {"label": "A", "type": "string", "default": "x"}}}

- `values`: 設定値。キーがあれば設定済み（`""`・`0`・`"0"` も設定値）、無ければ未設定。実行時は既定値の代わりに設定値を使う。`list-multi` は文字列の配列、`integer` は整数、ほかは文字列
- `definitions`: manifest.json の無い要素の定義（上のプロパティと同じ形）。旧形式から移した要素や、旧 DocBlock から取り込んだ要素だけが持つ。`manifest_path` があるときは書かず、あっても読まない（定義の正本は要素ごとに 1 つ）
- 両方が空なら、列は空文字。`NULL` と空文字は同じに扱う
- 実行時に渡す値は文字列にそろえる（`integer` は 10 進、`list-multi` はカンマでつなぐ）。スニペットの中の `=== '1'` のような比べ方を壊さないため

読み書きは `EvoElementProperties`（`manager/includes/element_properties.class.inc.php`）。

| メソッド | 役目 |
| --- | --- |
| `decode($stored)` / `encode($values, $definitions)` | 列の文字列と配列の変換。`decode` は旧形式の文字列も読む |
| `effective($definitions, $values)` | 既定値と設定値を合わせた、実行時に渡す文字列の配列 |
| `runtimeValues($row)` | DB の行（`properties`・`manifest_path`）から実行時の値を作る。manifest.json は 1 回の処理で 1 度だけ読む。読めないとき、`requires` を満たさないときは `null` を返す（その要素は動かさない。「読めない manifest.json」「動くのに要るバージョン」）。ログは呼び出し側が残す |
| `inspect($row)` | 管理画面のために、行の状態（`none`・`manifest`・`manifest_error`・`definitions`）と定義・設定値・定義の無い設定値（`unknown`）・読めない理由・`requires` を満たさないもの（`unmet`。空なら満たす）を返す。ログは残さない |
| `valuesFromForm(...)` | 管理画面のフォームから設定値を作る。定義の無い今の設定値と足す組は、この中で「既定値の無い textarea の定義」に足す。合わない値は `errors` の `code`（`not_integer`・`not_option`・`not_text`・`bad_name`・`duplicate`・`empty_name`）で返す |
| `sameValue($type, $a, $b)` | 2 つの値が同じか。保存と、表の「既定値と違う行」の出し分けの、比べ方の正本 |
| `fromLegacy($legacy, $manifestDefinitions)` / `definitionsFromLegacy($legacy)` | 旧形式から読む（次の節） |

## 引数の既定値の置き場所

要素に渡る引数の既定値は、置き場所を 1 つにする。配布の既定値は manifest.json の `default`、サイトごとの既定値は管理画面の「プロパティ」タブの設定値（DB の `properties` 列の `values`）で、要素のコードには既定値を書かない（スニペット・プラグイン・モジュール共通）。実行時には、本体が「配布の既定値 < サイトの既定値」を合わせた配列（`Props`）を作り、呼び出しの引数がそれを上書きする。`&config=名前` で読むプリセット（引数のまとまり。同梱の Ditto・Wayfinder が持つ）は、サイトの既定値と呼び出しの引数のあいだに入る。重なり方は次の順（右ほど強い）。

    配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数

引数は、既定値の持ち方で 3 種類に分ける。

| 種類 | manifest.json | コード |
| --- | --- | --- |
| 1. 固定の既定値がある | `default` を書く | `$x` をそのまま読む（`??` を書かない） |
| 2. ページ・言語・形式・サイトの設定で変わる | `placeholder` を書く（何が使われるかの説明） | `$x ?? 計算した値`（または `isset($x) ? … : …`） |
| 3. 指定があるかが意味を持つ | `default` も `placeholder` も書かない | `isset($x)` |

- 引数が渡らないときに変数が未定義にならないよう、未指定を表す値（`''`・`0`・`false`・`null`・`[]`）を `??` で書くのは、既定値に数えない（例: `$where ?? ''`）。manifest.json にも書かない。意味のある値（`1`・`'all'`・`'menuindex'`・`'Login'` など）だけが既定値で、manifest.json の `default` に書き、コードからは消す
- manifest.json の無い自作の要素は、DB の `definitions` があればそこが、無ければコードが唯一の置き場所になる（`??` に既定値を書いてよい。同じ値を 2 か所に書くことにならない）
- 引数は、`default` があると、いつも渡る（プロパティタブで空にしても空文字が渡る。`event()->params` と変数に入る）。`isset($depth)` で「指定したか」を見るコードは、いつも真になる。呼び出しに書いたかを知りたいときは、次の `callParams` を見る

### callParams

`event()->callParams` は、要素を呼び出した側が書いた引数だけの配列（既定値・サイトの設定値・プリセットを含まない）。キーがあるかを見るために使い、値は `event()->params` か変数から読む。

| 要素 | 入るもの |
| --- | --- |
| スニペット | `[[Ditto? &depth=`2`]]` のタグに書いた引数、または `runSnippet()` の第 2 引数 |
| 修飾子として呼んだ DB のスニペット | 空（`` :cut=`10` `` のオプションは `$opt` で読む） |
| プラグイン | `invokeEvent()` の `$extParams`（イベントが渡した値） |
| モジュール | 空（モジュールの呼び出しに引数は無い） |

- タグの引数は書かれたままの文字列。`runSnippet()` の引数と `invokeEvent()` の `$extParams` は、渡した値のまま
- 入れ子のスニペット・プラグインが動いたあとは、外側の値に戻る（`enterSnippet()`・`leaveSnippet()` と、修飾子の `MODIFIERS::getValueFromPHP()` が `SystemEvent::saveParams()`・`restoreParams()`、`invokeEvent()` が `saveState()`・`restoreState()` で控えて戻す）。`event()->params` も同じで、プラグインの中で `setParam()` した値は外側へ漏れない
- 例: `array_key_exists('depth', event()->callParams)` は、呼び出しに `&depth` を書いたときだけ真

### プリセット

`&config=名前` で、引数のまとまりを読む。同梱の Ditto と Wayfinder が持つ（`[[Wayfinder? &config=`breadcrumb`]]`）。

- 形は、引数の名前と値の配列を返す PHP（`return ['hideSubMenus' => 1, 'level' => 2];`）。値は文字列・数のほか、配列・関数の名前・クロージャも書ける（Ditto の `filters`・`placeholders`・`extenders` など）。JSON は使わない。manifest.json にプリセットの宣言は足さない
- 置き場所は、同梱のものが `assets/snippets/<スニペット>/configs/<プリセットの名前>.config.php`（`&config=breadcrumb`）。サイトが作るものは、スニペットのディレクトリの外（`assets/` の下の自分のフォルダーなど）に置き、`&config=@FILE サイトのルートからのパス`（`.php` だけ）で指定することを勧める（スニペットの更新で消えない）。`&config=breadcrumb.config.php` のようにファイル名で書いたり、`@FILE` を付けずにパスを書いたりすることはできない
- 関数の中で読むので、`$modx` やスニペットの変数は見えない（`evo()` を使う）
- 重なり方は、配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数。呼び出しに書いた引数（`callParams` にあるキー）は、プリセットの値に勝つ。プリセットの値は変数と `event()->params` に入る
- 配列でない値を返す PHP（変数に代入するだけの古い形）と、見つからないプリセットは、エラー（type 3）をログに残し、プリセットの名前を入れた 1 行の文を出力する
- `&config=default` は廃止した。警告をログに残し、プリセットなしで続ける。Wayfinder の `@CHUNK`（チャンクの PHP を実行する指定）も同じ（Ditto の `@CHUNK` は 1.3 で廃止済みで、警告を残して読まない）
- `configs/default.config.php` は読まない（Ditto・Wayfinder）。残っていれば警告をログに残す。サイトの既定値は、要素の「プロパティ」タブに移す

### 同梱の要素の入口の守り

同梱の Ditto・Wayfinder・eForm・TopicPath・WebLogin・QuickManager+・ManagerManager の処理のファイル（`snippet.ditto.php`・`snippet.wayfinder.php`・`eform.functions.inc.php` の `eForm()`・`topicpath.class.inc.php` の `getTopicPath()`・`snippet.weblogin.php`・`qm.inc.php` の `Qm::Run()`・`mm.inc.php` の `run()`）は、manifest.json に結びついた行から呼ばれる前提で、既定値を持たない。先頭で、既定値を持つ引数が 1 つ渡っているかを見て、渡っていなければ止める。見る引数は、manifest.json に `default` があり、プロパティタブで消せないもの（Ditto は `format`、Wayfinder は `sortBy`、eForm は `formid`、TopicPath は `theme`、WebLogin は `expireTime`、QuickManager+ は `tbwidth`、ManagerManager は `config_chunk`）。入口は、DB に入る本体（`snippet.php`・`plugin.php`）でなく、本体が読むファイルの関数・クラスの中に置く（eForm・TopicPath・QuickManager+・ManagerManager）。同梱の要素の `version` を上げない（本体は変えない）ので、`snippet.php`・`plugin.php` に足した守りは、既存のサイトの DB の本体に入らない。1.2 系（1.2.6J）の本体は、eForm が `snippet.eform.php` を通らず `eform.inc.php` を読んで `eForm()` を直接呼び、QuickManager+・ManagerManager が同じ `qm.inc.php`・`mm.inc.php` を読んでクラスを呼ぶので、関数・クラスの中に置けば、名前を変えた 1.2 系の複製も守りを通る。止まるかどうかは、行のプロパティに、守りに使う引数の既定値があるかで決まる。1.2.6J の雛形は、QuickManager+（`tbwidth` など 20 件）・ManagerManager（`config_chunk`）・TopicPath（`theme`）を古い形式のプロパティ（`&名前=ラベル;型;既定値`）で宣言していて、複製した行はこれを持つ。この既定値が渡るので、守りを通り、これまでどおり動く。Ditto・Wayfinder（プロパティの宣言なし）・eForm（`sendAsText` だけ）・WebLogin（`expireTime` なし）の複製と、本体だけを貼ってプロパティの無い行は、守りに使う引数が渡らず止まる。プラグインは、ログを 1 回の要求に 1 件残して何もせず戻る（イベントごとに呼ばれるため。QuickManager+ はページの出力を置き換えない）。

    if (!array_key_exists('format', (array) event()->params)) {
        evo()->logEvent(0, 3, '同梱の Ditto の既定値が渡っていません。…', 'Ditto');
        return '';
    }

- スニペットは空の文字列を返し、ログにエラー（type 3）を残す。止まるのは、`manifest_path` の無い行（コードを変えた複製など）から同梱のファイルを読んだとき、または `runSnippet()` を通さずに処理のファイルを読んだとき
- 自作のスニペットから同梱のスニペットを使うときは、ファイルを読まずに `return evo()->runSnippet('Ditto', $params);` で呼ぶ。同じコードの複製は、アップデートのマイグレーションが manifest.json に結びつける（`migrations.md`）

### 本体の実行（`body_source`）

`site_snippets`・`site_plugins`・`site_modules` の `body_source` は、実行する本体の置き場所を持つ。`site_htmlsnippets`・`site_templates` にも列はあるが、まだ使わない（#586）。

| 値 | 実行するもの | 使う行 |
| --- | --- | --- |
| `file` | 同梱のファイル（manifest.json の `file`） | 同梱の要素の既定。インストーラーが入れた行と、本体が今の同梱と同じ行 |
| `db`（列の無い行も） | DB の本体の列 | 利用者の要素と、同梱の要素をサイトで手直しする行 |

- 実行に渡す本体は、どの経路も `EvoElementBody::code($type, $row)` が決める。`file` の行は `return evo()->canRunElementFile('…') ? evo()->elementFileResult(include MODX_BASE_PATH . '…') : '';` の 1 行で、`snippetCache`・`pluginCache` にもこの 1 行が入る。本体の列は実行に使わない（手直しした本体を残しておく場所）
- 本体のファイルを書き換えると、プラグインもキャッシュを消さずに次の実行から変わる（OPcache の確認の間隔だけ遅れることがある）。作成済みのページのキャッシュは残る
- manifest.json や本体のファイルが無い・読めないときは、DB の本体で代わりに動かさず、次の「読めない manifest.json」の扱いになる。プラグインのキャッシュを作ったあとで本体のファイルが無くなったときは、`canRunElementFile()` がその要素だけを飛ばし、ファイルごとに 1 回の要求で 1 件のエラー（タイトル `Element body`）を残す
- **`return` と整数の 1**: `include` は `return` の無いファイルで整数の 1 を返すので、`elementFileResult()` は整数の 1 を `null` にする。整数の 1 を返したい本体は `return '1';` と書く
- **本体に関数やクラスを直接書かない**: 同じ本体を 1 回の要求で 2 度実行すると Fatal error になる。別のファイルに書いて `include_once`・`require_once` で読む
- 同梱の要素の本体を `snippetCache` や DB の列から文字列として読むコードは、`snippetCache` では呼び出しの 1 行を、列では古いかもしれない本体を見る。DB の列を書き換えても、`file` の行の動きは変わらない

### 読めない manifest.json

`manifest_path` がある行で manifest.json を読めないとき（ファイルが無い・壊れている・本体のファイルを読めない）、その要素は動かさない。

- スニペットは空を返し、プラグインは飛ばし（ほかのプラグインは動く）、モジュールは画面の本文の欄にエラーの文を出す
- ログにエラー（type 3。タイトル `Element manifest`、コンテキストに `type` と `name`）を、1 回の要求につき要素ごとに 1 件だけ残す。読めない理由は、要素の編集画面の「プロパティ」タブが出す（`EvoElementProperties::inspect()`）
- スニペットを修飾子として呼んだとき（`[*pagetitle:mySnippet*]`）も同じで、動かさずに空を返す
- 既定値の無いまま動かすと、引数の抜けで誤った出力になるため。キャッシュの `名前Props` には `null` が入り、実行側は `array_key_exists()` で見る（`cache-mechanism.md`）

### 動くのに要るバージョン

`requires` に、要素が動く本体と PHP のバージョンを書く。キーは `evo` と `php` の 2 つで、どちらも省ける。

    "requires": {"evo": ">=1.4.0 <2.0.0", "php": ">=8.0"}

- 値は、比べる式（`>=`・`>`・`<=`・`<`・`=`・`!=`）とバージョンの組を、半角空白 1 つで区切って並べる。すべて満たすときに満たすとみなす。組の中に空白は置かない（`>= 1.4.0` は誤り）。バージョンは数を 1〜3 個 `.` でつなげたもので、足りない桁は 0 とみなす（`8.0` は `8.0.0`）
- `^`・`~`・`||` は使えない（誤り。`element-manifest-lint` が見つける）。キーが `evo`・`php` 以外、式やバージョンの書き方の誤りも同じ
- 本体のバージョンは、末尾の `J`（1.3 系の `1.3.2J`）の有無のどちらでも比べられる。`1.3.2J` は `1.3.2` として比べる。`J` を外す所は `EvoVersionRequirement::withoutJ()`（`manager/includes/version_requirement.class.inc.php`）の 1 か所で、比べるのは `EvoVersionRequirement::satisfies($version, $requirement)`。`.github/scripts/element-version-lint.php` もこのファイルを読み込んで使う（`release-process.md` の「末尾の J」）
- 数字のあとの文字（`1.4.0rc2` の `rc2`・`8.4.1-1ubuntu`）は比べない。`1.4.0rc2` は `1.4.0` として比べる
- 同梱の要素には書かない（本体と一緒に配るため）。書くのは、外から入れる要素や、manifest.json を本体と別に配る要素
- `chunk`・`template`・`tmplvar` には書けない（実行する本体がないため）

満たさない要素は動かさない。扱いは、読めない manifest.json（上の「読めない manifest.json」）と同じで、スニペットは空を返し、プラグインは飛ばし、モジュールは画面の本文の欄にエラーの文を出す。確かめるのはキャッシュを作るとき（`EvoElementProperties::runtimeValues()` が `null` を返す所）で、要求ごとに確かめる処理は無い。プラグインはキャッシュのファイルから読むので、PHP のバージョンを上げたあとは、サイトのキャッシュを消すまで反映されない（本体のバージョンが変わるアップデートはキャッシュを消す）。スニペットは要求ごとに DB から読み直して確かめるので、すぐ反映される。

- ログは、読めない場合と同じ 1 回の要求につき要素ごとに 1 件のエラー（type 3、タイトル `Element manifest`）で、文を理由で分ける（読めない・要件を満たさない・プラグインのキャッシュが古い。最後は、読めて要件も満たしているのにキャッシュでは動かさない状態で、キャッシュを消すよう伝える）。コンテキストは `type`・`name` に、`required`（例: `evo >=9.0.0`）と `current`（例: `evo 1.3.2J`）を足す。組み立ては `DocumentParser::refuseElement($type, $name, $row)` の 1 か所で、戻り値が満たさなかった要件の配列（それ以外の理由のときは空）。`$row` は呼び出し元が持つ DB の行で、持たないキャッシュの経路だけ名前で引き直す（プラグインは有効な行だけ）
- 満たしているかは `EvoElementProperties::unmetRequirements($manifest)`（満たさない要件の配列。空なら満たす）で、`inspect()` の戻り値の `unmet` も同じもの。画面の文は `describeUnmet()` が作る

## 管理画面

同梱の要素の編集画面は、「メイン」タブの本体の欄の上に「本体」の行（`EvoElementPropertiesForm::bodyRow()`）を出す。`file` の行は、本体の欄にファイルの中身を読み取り専用で出し（`name` を付けないので送らない）、「カスタマイズする」で `db` に切り替える。`db` の行は「手直しの見分け」の判定と「標準のコードに戻す」を出す。一覧（スニペット・プラグイン・モジュール）の説明の欄には、同梱の要素が `db` で動いているときの印が出る。

- 切り替えは `manager/processors/element/element_body.processor.php`（a=153。POST だけで、要素の保存の権限が必要）。`db` への切り替えは、本体の列が空か過去のバージョンの同梱の本体なら今のファイルの本体を列に入れ、違えば（前の手直しと、今の同梱の本体にコメントだけを足したもの）列の本体を使う。`file` への切り替えは列を変えない
- CLI は `php evo.php element:body snippet --name=TopicPath --source=db`（`--source` を省くと今の状態を出す）。切り替えの判断は、画面と同じ `EvoElementBody::switchSource()`
- 保存の処理は、`file` の行の本体の列を書かない。本体が送られてきたら（切り替える前に開いた画面など）何も保存せず、編集画面へ戻して理由を出す（`ManagerAPI::elementBodyIsSaved()`）

スニペット・プラグイン・モジュールの編集画面は、専用の「プロパティ」タブを持つ。タブは PHP が組む（`EvoElementPropertiesForm::tab()`。行は `EvoFieldRow`。行の `data-field` は `prop-<名前>`）。カテゴリー・説明・PHP エラーの検出レベルなどの既存の欄は、もう 1 つのタブ（「設定」。モジュールは今の「設定」、スニペットとプラグインは名前を変えた）に残る。定義は manifest.json、manifest.json が無い要素は DB の `definitions`。

プロパティは「要素に毎回渡る既定の引数」で、名前は要素のコードが決める。manifest.json の `properties` は、その一部にラベル・型・既定値などの説明を付けたものにすぎない。名前と値の置き場所は `values` の 1 つで、定義の編集画面と、サイト側が定義を重ねる仕組みは持たない。定義の無い設定値は、正式な機能として「追加のパラメーター」で扱う。

作成日時・更新日時（`createdon`・`editedon`。行の `data-field` も同じ）の行も `EvoElementPropertiesForm::render()` が出す（`timestamps` のある種類で、保存済みの要素だけ。作成日時が 0 なら行ごと出さず、更新日時は 0 なら「-」。読み取り専用の画面にも出す）。

識別子・バージョン・manifest.json の場所は、要素そのものの情報なので、「プロパティ」タブではなく「設定」タブの説明の下に、読むだけの行で出す（`EvoElementPropertiesForm::render()`。manifest.json と結びついているか、バージョンがあるときだけ。manifest.json が読めたときは、場所の文字を押すと中身をダイアログ（`EvoDialog`、等幅の `<pre>`）で見せる。中身は画面を出すときに `EvoElementManifest::source()`（`fromFile()` が確かめて読んだ文字列。`manifest_path` を解いたファイルだけ）を `<template data-manifest-source>` に `hsc()` して埋め込み、`element-manifest-view.js`（`EvoElementManifestView.init(form)`）が `textContent` で `<pre>` に入れる。この JS は、要素の 6 画面（テンプレート・チャンク・スニペット・プラグイン・モジュール・テンプレート変数）すべてが読む（`render()` を呼ぶ画面）。読めないとき（`manifest_error`）はリンクにしない。画面の文言は「バージョン」＝言語ファイルの `element_manifest_version`）。

「プロパティ」タブは、新規作成の画面を含めて、いつも出す（`prop_form` の印も）。中身は、`manifest_error` のときだけ、先頭の知らせ（表の外の段落。下の表の「画面」）と、設定値を名前と値で出す読むだけの行。それ以外は、プロパティの行（定義のある行）と「追加のパラメーター」を置く。表の組み方はシステム設定（`EvoSettingsForm::renderTab()`）と同じで、表は `table.settings-table`、まとまりの見出しは `h3.settings-section`。定義の `group` が前の行と変わったところで見出しと表を分け、`group` の無い行は見出しなし。「追加のパラメーター」も、見出し（`h3.settings-section`）の下に説明の文（`.form-text`）を置き、そのあとに表を置く。スニペットとプラグインは、表の先頭に「パラメーターの関連付け」の行（`import_params`）を置く。

1 行に、ラベル・説明（`hsc()` を通す）・型に合った入力欄を置く。`required` は `*` の印だけ。入力欄はいつも触れる（「既定値を使う」のチェックは無い）。ラベルとマニフェストの名前が違う行は、ラベルの横に名前を、灰色の等幅の字で添える（`日付の書式 dateFormat`。`.evo-prop-name`）。既定値が無く空の入力欄には、「未設定」と薄く出して、何も渡さないことを示す（言語ファイルの `element_prop_unset`）。

| 型 | 入力欄 |
| --- | --- |
| `string` | 1 行のテキスト欄。値か既定値に改行があるときだけ、複数行のテキスト欄にする（改行を壊さないため） |
| `textarea` | 複数行のテキスト欄（開始タグの直後に改行を 1 つ足し、先頭の改行が消えないようにする） |
| `integer` | テキスト欄（数字だけ受ける。サーバーが確かめる） |
| `list` | 選択肢が 3 つ以下ならラジオボタン（`EvoSettingsForm::radio()` と同じ形。横に並べる）、4 つ以上ならドロップダウン。既定値が無いときは、未設定に戻せるように「未設定」（空の値）を先頭に置く（選択肢に空があるときは置かない）。今の値が選択肢に無いときは、「（選択肢にありません）」の付いた項目を足して選んだままにする（どちらの形も同じ） |
| `list-multi` | チェックボックス |

- 既定値と違う値の行だけ、ラベルの横に「既定値に戻す」ボタン（`↺` の形のアイコン。`title` と `aria-label` は言語ファイルの `element_prop_reset`）と、欄の下に灰色の「既定値: …」（`.form-text`。説明と同じ大きさ）を出す。押すと入力欄を既定値（無ければ空）に戻し、ボタンと既定値の表示が消える。入力して既定値と違えば出し、同じに戻れば消す。比べ方は保存と同じ `EvoElementProperties::sameValue()`（list-multi は並びを問わず集合で、integer は前後の空白を除いて整数にそろえ（`05` と `5` は同じ）、ほかは改行を LF にそろえた文字列で）。JS は同じ比べ方を書き写している。切り替えの JS は `manager/media/script/element-properties.js`（`EvoPropertyDefaults.init(form)`）。画面を開いた時点の出し分けは PHP が決める。アイコンは `manager/media/style/common/images/icons/restore.svg` を CSS の mask で塗る（`.icon-button` に `forms.css` の `.evo-prop-reset` を重ねる）。押して値を戻したときは、`change` を（バブリングして）発火する。読み取り専用の画面（`EvoElementReadonly`）では、ボタンも押せない
- 今の設定値が、選択肢に無い値のとき（QM の `loadtb` のように、旧形式の値が空だったものや、manifest.json の選択肢を変えたあと）は、その値を「（選択肢にありません）」の付いた選択肢として足して選んだままにする。保存しても値は変わらない。既定値の無い `list` で、今の値が選択肢に無いときは、空の選択肢（「未設定」）と、この足した選択肢の両方を置く（触らずに保存すると、値が消えない）。別の選択肢に変えると、そのあとは元の値を選べない
- manifest.json の無い要素の、DB の `definitions` の行には「削除」のチェックを付ける。保存すると、定義ごと（値も）なくなる。定義を画面で行えるのは削除だけ
- 「追加のパラメーター」: 小見出しと説明を 1 つ置く（種類ごとの文。言語ファイルの `element_prop_extra_help_<種類>`）。説明は、スニペットは「呼び出しに同じ名前を書いたときは、呼び出しの値が使われる」（`runSnippet()` が `array_merge(設定値, 呼び出しのパラメーター)`）、プラグインは「イベントが同じ名前の値を渡したときは、イベントの値が使われる」（`invokeEvent()` が設定値のあとに `$extParams` で上書き）、モジュールは「そのまま渡る」（`execute_module.processor.php` が設定値をそのまま渡す）。続けて、定義の無い設定値の行（名前は読むだけ。値はいつも小さな textarea。「削除」のチェックは付けず、空にして保存すると消える）と、名前と値を追加する行（空の組が 1 つ。「行を追加する」で組を増やす）。旧形式から移った、名前の形に合わない既存の値（日本語の名前など）も、そのまま編集できる。ただし名前に `]` を含むものは `prop_value[名前]` の形で送れないので、読むだけの行にする（送らない。保存しても値は残る）
- 保存の決まり: 送られた値が既定値と同じなら未設定、違えば設定値にする。今の設定値と同じ値が送られたら、今の値（形も）をそのまま残す（触らずに保存しても設定値は変わらない。ただし既定値と同じ値は未設定になる）。`list-multi` は選択肢の順にそろえて保存する。`textarea` は改行を LF にそろえて保存する。空の扱い: 既定値の無い項目（定義のある行と追加のパラメーター）を空にして送ると、今の値が空文字でも未設定にする（空は渡さない。「今の値と同じなら残す」より先に決まる）。既定値のある `string`・`textarea` を空にして既定値が空でなければ、空文字を設定値にする（空文字を渡す）。`integer` を空にすると未設定。`list-multi` を何も選ばないと、既定値が空でなければ空の配列（何も選ばない設定。空文字を渡す）、既定値が空か無ければ未設定。既定値の無い `list` を空の選択肢にすると未設定。整数にできない文字、選択肢に無い値（今の設定値と同じものは除く）は保存せず、編集画面へ戻して理由を知らせる（送った入力が残る）

保存は `prop_value[名前]`（`list-multi` は `prop_value[名前][]`。何も選ばなかったことを送るため空の hidden が先に付き、`EvoElementPropertiesForm::cleanPosted()` が取り除く。差し戻しの表示も同じ関数を通す。追加のパラメーターの値も同じ名前）・`prop_remove[名前]`（`definitions` の行を消す）・`prop_new_name[]`・`prop_new_value[]`（足す組）・`prop_form`（表を出した印）を `postv()` で受け、`EvoElementProperties::valuesFromForm()` で設定値を作る（`EvoElementPropertiesForm::fromPost()`）。定義の無い今の設定値と足す組は、`valuesFromForm()` の中で「既定値の無い textarea の定義（ラベルは名前）」として、定義の行と同じ経路に通す（今の値と同じなら、形（整数・配列）ごと残す。改行は LF にそろえて比べる）。足す名前の形は、スキーマの `propertyNames` が正本（`EvoElementManifest::isPropertyName()`）。形に合わない・定義や今の設定値やほかの組や「削除」にした名前と重なる・名前が空で値だけがある組は、保存せず差し戻す（入力は残る）。名前も値も空の組は無視する。`prop_form` が無い送信は `properties` を変えない。新規作成でも保存する（定義も設定値も空として扱う）。`manifest_path` はフォームから受けず、DB の値を使う。

状態は `EvoElementProperties::inspect()` が決める。

| 状態 | 条件 | 画面 | 保存 |
| --- | --- | --- | --- |
| `none` | `manifest_path` が空で、DB の `definitions`（または旧形式）が無い。設定値だけがあっても同じ（定義の無い設定値は追加のパラメーター） | 追加のパラメーターだけ | 設定値を書く |
| `manifest` | `manifest_path` があり、読めて正しい | 表と追加のパラメーター（識別子・バージョン・パスは「設定」タブ） | 設定値を書く（`definitions` は書かない） |
| `manifest_error` | `manifest_path` があるが、ファイルが無い・読めない・空・JSON として壊れている・スキーマに合わない | 警告（場所と理由、設定値は保存しても消えないこと）。設定値を名前と値で出す | 変えない |
| `definitions` | `manifest_path` が空で、DB の `definitions`（または旧形式）がある | `definitions` からの表（各行に「削除」）と追加のパラメーター。「設定」タブの生成ボタンの近くに、定義が今は DB にあり、作成すると manifest.json に移ることを書く（下の「管理画面からの生成」） | 設定値と `definitions` を書く（旧形式は JSON になる。「削除」の行は定義ごと除く） |

`requires` を満たさないとき（`inspect()` の `unmet` が空でない）は、「設定」タブの識別子・バージョンの下に「動作の要件」の行（`data-field` は `manifest-requires`）を、「プロパティ」タブの先頭に同じ文の知らせを出す（どちらも `.warning`）。要素の一覧（スニペット一覧 a=141・プラグイン一覧 a=142、モジュールの管理）は、説明のあとに「このバージョンでは動きません」を出す（`EvoElementPropertiesForm::unsupportedBadge()`。文字を指すと要るバージョンと今のバージョンが出る）。プロパティの表の編集と保存は、満たしていても満たさなくても変わらない。

manifest.json を読めない（`manifest_error`）ことの知らせは、タブの先頭に `role="status"` の段落で出す（画面の中の知らせの共通の部品は無いので、`.warning` の段落）。

チャンク・テンプレート・TV の編集画面も、`manifest_path` か `version` があるとき、同じ行を今の場所に出す（`EvoElementPropertiesForm::render()`）。

一覧（種類ごとの一覧 a=138〜142・モジュールの管理 a=106）は、`version` の列を、説明の前に `<strong>` で出す（`element_version_html()`）。

## 管理画面からの生成

管理画面で作った要素（DB にしかない要素）は、編集画面の「設定」タブの「manifest.json の作成」の行のボタンで、manifest.json を作って要素とつなげる（`EvoElementPropertiesForm::render()` が行を出す。`data-field` は `manifest-generate`）。6 種類すべての編集画面で出す。ボタンは次のとき出さない: 新規の画面、読み取り専用の画面（`isElementFormReadOnly()`）、すでに manifest.json とつながっていて読める要素（状態 `manifest`）。`none`・`definitions`・`manifest_error` では出す。行の説明に作成先のパスを出し、`definitions` の状態では「定義は今 DB にあり、作成すると manifest.json に移る」を足す。

押すと確認のダイアログ（`data-evo-confirm`）のあと、`index.php?a=137&element_type=<種類>&id=<id>` へ POST する（`data-evo-post`。アクション番号 137 は `csrfProtectedActions()` に載せてあるので GET は 405）。処理は `manager/processors/element/generate_manifest.processor.php` で、`manager()->canSaveElement($type, 'edit')`（保存と同じ権限）を確かめてから `EvoElementManifestWriter::generate($type, $id)` を呼ぶ。入口の権限の表（`ROUTE_OPERATIONS`）には載せず、処理の中で確かめる。成功は `manager()->notice()`（トースト）、失敗は `manager()->noticeDialog()`（ダイアログ）を積んで、その要素の編集画面へ戻る。

書く先は `assets/elements/<種類>/<ディレクトリ名>/manifest.json`（「置き場所」。`.gitignore` の `/assets/elements/` で、開発の作業ツリーに未追跡で出ないようにしてある）。

- 書く先にファイルがあるとき: 正しい manifest.json で、`type` と `elementName` がこの要素と同じなら、書かずにつなぐ。違う・壊れている・読めないなら、何も変えずにエラー（上書きしない）。`manifest_path` が既にあって、そのファイルがあるのに読めない（`manifest_error`）ときも、壊れたファイルは上書きせず、何も変えずにエラーにする。ファイルが無い `manifest_path` は、書く先に作り直す
- 書くとき: 同じディレクトリの一時ファイルに書いてから `rename()` で置き換える。書く前に、組み立てた中身を `EvoElementManifest::fromArray()` で確かめ、DB に書く値と組み立てた定義で、実行時に渡る値が今と同じになることも確かめる（違えば何も作らずにエラー）。書く先のディレクトリが `assets/` の外を指すシンボリックリンクでないことも、書く前に `realpath()` で確かめる（外なら何も書かない。`file-storage.md` の決まり 4）。書いたあと `EvoElementManifest::fromFile()` で読み直してから、DB を更新する: `manifest_path` を入れ、`definitions` を消し、サイトの今の値を `values` に入れる（下の「`properties`」）。DB の更新に失敗したときは、既存の保存と同じく `DBAPI` が処理を止める（ファイルは残り、もう一度押すと「つなぐ」になる）。成功したときだけキャッシュを消す（`evo()->clearCache()`）
- 書けないとき（ディレクトリを作れない・書き込めない）: 作ろうとしたディレクトリと、`assets/elements/` に書き込めるようにする直し方を出し、DB は変えない
- 中身: `schemaVersion: 1`、`name: local/<名前>`（名前に `/` や制御文字があれば `local/id-<id>`）、`type`、`elementName`、`version`（列に値があり、SemVer に直せるとき）、`description`、`category`（名前）、プラグインは `events`、モジュールは `guid`・`sharedParams`、TV は `caption`・`inputType`・`inputOptions`・`default`・`outputWidget`・`outputWidgetParams`・`templateAssignments`（テンプレートの名前）、`properties`（定義）。`file` は書かない（本体は DB のまま）。`disabled` など DB の状態は書かない
- `properties`: 定義（`label`・`description`・`type`・`options`・`required`・`placeholder`・`group`）だけを書き、`default` は書かない（例外は、今の値が空（`''`、`list-multi` は `[]`）の欄で、その空を `default` に書く。空は秘密にならず、`values` に残すと、生成のあと何も触らずに保存したときに「既定値の無い欄の空は未設定」で消え、実行時に渡らなくなるため。`list-multi` の `''` も `[]` と同じ空として扱う（DocBlock の貼り直しのあとに起きうる）。空を `default` にできない欄（`integer` の `''`、`options` に `''` の無い `list` の `''`。どちらも DocBlock の貼り直しのあとに起きうる）があるときは、生成を止めて理由を出す）。生成した manifest.json は `assets/elements/` に置かれ、Web からそのまま開けるので、サイトの値（もとは設定値だった既定値に入れていた SMTP のパスワード・API キーなど）を入れない。`definitions` の既定値も、旧形式から移したサイトの値なので書かない。サイトの今の値（生成の前に実行時に渡っていた値。既定値だったものも含む）は、すべて DB の `values` に残す（`EvoElementManifestWriter::prepare()`）ので、実行時に渡る値は生成の前と変わらない。定義の無い設定値も `values` に残す。配るときは、既定値を手で書く。既にある manifest.json につなぐときは、そのファイルをサイトが置いたものとして、つなぐ先の既定値と同じ値を未設定にする（`EvoElementProperties::adaptValues()`）。名前の形に合わない定義が 1 つでもあれば、生成せずにエラーにし、その名前を挙げる（黙って捨てない）
- TV の `default`（`default_text`）・`inputOptions`・`outputWidgetParams` は、今どおり manifest.json に書く。作り手が決めた値で、公開ページにも出るものだから（`@EVAL` などのバインディングを書いていれば、そのコードが見えることになる）。秘密を入れる場所ではない
- JSON は読みやすい形（`JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`、末尾に改行）
- 成功・失敗は `evo()->logEvent()`（コンテキストは `type`・`id`・`path`・失敗の `reason`）に残す。ログの種類は、利用者が直せる失敗（上書きしない・名前の形）が警告、ファイル・DB の失敗がエラー

要素を削除しても `assets/elements/` の manifest.json は残る。同じ名前で作り直して生成すると、そのファイルにつながる（正しく、種類と名前が同じなら）。

プラグインの DocBlock の貼り付け（`mutate_plugin.dynamic.php`）は、名前・説明・イベント・カテゴリーを埋めるのは今のままで、`@properties` の行をそのまま hidden の `legacy_properties` に入れる（JS は旧形式を読まない）。保存の処理（`EvoElementPropertiesForm::fromPost()`）が、manifest.json とつながっていない要素（`manifest_path` が空。`manifest_error` と、`prop_form` の無い送信を除く）のときだけ、`EvoElementProperties::definitionsFromLegacy()` で `definitions` にする。定義が取り出せなければ何も変えない。同じ画面で送られた値は、`EvoElementProperties::adaptValues()`（`carryOverValues()` で新しい定義に合わせ、既定値と同じものを未設定にする）で合わせる。入力エラーで編集画面へ戻したときは、送った `legacy_properties` を hidden に戻す。旧形式の読み方は `EvoElementProperties` の 1 か所で、`@version` は使わず、説明にバージョンを付けない。

## 旧形式からの読み方

旧形式は、`properties` 列に入っていた文字列 `&名前=ラベル;型;値 &名前2=…`（`list` 系は `&名前=ラベル;list;選択肢1,選択肢2;値`）。`EvoElementProperties::fromLegacy()` が、マイグレーション・旧 DocBlock の取り込み・実行時の旧形式の読み取りで同じ読み方をする。

- 切り方は `DocumentParser::parseProperties()` と同じ（`&` で分け、最初の `=` で名前と残りに分け、`;` で 4 つに分ける。`%3D`・`%26` を `=`・`&` に戻す）。値の中の `;` は守られず、その手前で切れる。型は大文字小文字を変えずに比べる。同じ名前が重なったときは、値のある後ろのものが勝つ
- 型の対応: `text`・`string` → `string`、`int`・`integer` → `integer`、`menu`・`list` → `list`、`list-multi` → `list-multi`、`textarea` → `textarea`。知らない型（大文字小文字違いを含む）は `string`（`notes` の `unknown_type`）。選択肢が空の `list` 系も `string`（`list_without_options`）
- 値は、`list`・`menu`・`list-multi` は 4 番目の欄、ほかは 3 番目の欄。`parseProperties()` は `menu`・`list-multi` に 3 番目の欄（選択肢の並び）を渡していたが、管理画面で選んだ値（4 番目の欄）にそろえる（`notes` の `menu_value` に名前を残す）。`menu` で 4 番目の欄が無いときは、画面が選んでいるように見せる先頭の選択肢にする。`list` の値は空白を除かず、選択肢とそのまま比べる（`light, dark; dark` のように空白つきの値は選択肢に合わず `string` になる）。`list-multi` の値はカンマで分けた項目ごとに空白を除く
- 空の値は未設定。ただし manifest.json のある要素で、`default` が空でないプロパティの空の値は、空にしていた設定なので `""` を設定値にする（既定値に戻さない。移行のログに要素とプロパティの名前を残し、値は残さない）。`integer` は、`(string)(int) $値 === $値`（`+5`・`1.0`・`007` は不可）のときだけ整数にし、読めなければ文字列のまま残す
- manifest.json の無い要素の定義は、`EvoElementManifest::propertyErrors()` を通る形にする。そのため、整数として読めない `int`（`int_not_integer`）と、選択肢に無い値を持つ `list` 系（`value_not_in_options`）は `string` にする（実行時に渡る値は変わらない）。名前の形（`[A-Za-z_][A-Za-z0-9_.-]*`）に合わないものは直さず、そのまま残る
- manifest.json のある要素: manifest.json の定義にあるプロパティで、値が `default` と同じ（文字列にそろえて比べる）なら未設定、違えば設定値。定義に無い名前の値も捨てずに `values` に残す。旧形式の定義（ラベル・型・選択肢）は捨てる
- manifest.json の無い要素: 旧形式の定義を `definitions` へ移し、旧形式の値をその `default` にする。`values` は空

## 旧 DocBlock の読み取り

外から入れる要素の旧い雛形（`*.install_base.tpl` の先頭の DocBlock）は、`EvoLegacyDocblock::parseFile()`・`parseSource()`（`manager/includes/element_legacy_docblock.class.inc.php`）が読む。読むだけで、DB にもファイルにも書かない。manifest.json と同じ形の配列を返し、`EvoElementManifest::fromArray()` に渡せば manifest.json から読んだ要素と同じに扱える。DocBlock が無ければ `null`。第 2 引数に種類（置き場所で決まるとき）を渡すと `@category` より優先する（`@category` の無い雛形でも、その種類のキー（`properties`・`events` など）を読む）。第 3 引数（参照渡し）に、読み替えたものを移行のログ用の `notes` として受け取れる（`fromLegacy()` の `notes` と同じ形）。返した配列を `EvoElementManifest::fromArray($data, '', true)` に渡すと（第 3 引数 `$fromLegacy`）、旧形式から移したプロパティの名前の形（`[A-Za-z_][A-Za-z0-9_.-]*`）を確かめない（`1st`・`my param`・`日本語` のような名前も捨てない）。manifest.json を書くときの名前の決まりは変わらない。

読み方: `/**` の次の `@` で始まらない行が名前、その次が説明、`@internal @タグ 値` は `@タグ 値`。値の無いタグは無いものとして読む。

| タグ | 行き先 |
| --- | --- |
| 最初の行（`@name` があればそれ） | `elementName`。識別子 `name` は `local/<名前>` |
| `@category` | `type`（`tv` は `tmplvar`） |
| `@internal @modx_category` | `category` |
| `@version` | `version`（下の「版」の直し方） |
| `@license`・`@link` | `license`・`homepage`（URL のとき） |
| `@author` | `authors`（名前のあとの URL は `homepage`） |
| `@internal @installset` | `installSet`（`base`・`sample` だけ） |
| `@internal @properties` | `properties`（`fromLegacy($旧形式, null)` の定義。旧形式の値が `default` になり、定義の形に合わない `int`・`list` 系は `string` に読み替える） |
| `@internal @events`・`@legacy_names` | `events`・`legacyNames`（プラグイン） |
| `@internal @guid`・`@shareparams` | `guid`・`sharedParams`（モジュール。`@shareparams 1` が真） |
| `@internal @overwrite false` | チャンクだけ `upgrade: false`。書かなければ `upgrade: true`（旧い雛形のチャンクは、書かなければアップデートで上書きする） |
| TV の `@caption`・`@input_type`・`@input_options`・`@input_default`・`@output_widget`・`@output_widget_params`・`@template_assignments` | TV のキー |

`@dependencies`・`@copyright`・`@type`・`@lock_template`・`@lock_tv` は読まれているが使われていないので移さない。プラグインの `@disabled` は manifest.json に項目が無く、旧い雛形の経路でだけ、読み替えの記録（`notes` の `legacy_disabled`。`value` が `@disabled` の値）としてインストーラーに渡り、そのとき入るプラグインの `disabled` になる（今どおり）。

## 版

要素の版は `version`。DB には 6 つの要素の表に専用の列 `version`（登録したときの定義の版。`varchar(64)`）を持ち、説明文の先頭の `<strong>版</strong>` では持たない。マイグレーションが、既存の行の説明文の先頭にある版（数字で始まるものだけ）を `version` の列へ移し、説明から外す。直せる版は `normalizeVersion()` で直し、直せない版（`1.2b`・`1.5.0.1`）は元の文字列のまま入れる（列は SemVer に限らない）。

- 書き方は SemVer（`1.2.3`、`1.0.0-beta.1`、`2.1.4+r2`）
- 旧い版の文字列は `EvoElementManifest::normalizeVersion()` で直す。`1.2` → `1.2.0`（足りない桁を 0 で埋める）、`2.1.4r2` → `2.1.4+r2`（`r` 以降をビルドの印にする）。直せない文字列（`beta`、`1.2.3.4`）は空文字で、新しい版を作らない（旧 DocBlock の読み取りは `version` を書かず、元の文字列を `notes` の `legacy_version`（`value`。`type` は null）に残す。`notes` の各項目は `name`・`kind`・`type`・`value` のキーを持つ）
- アップデーターは、DB の `version` の列と、manifest.json の `version`（旧い雛形で直せない版は元の文字列）の文字列が、両方空でなく同じなら同じ要素とみなし、それ以外は入れ直しの候補にする（`EvoElementInstaller::plan()`。マイグレーションより先に比べるため、`version` の列が空の行は説明文の先頭から読む）。大小では比べない。保守ブランチ（release/1.3.x）と main で版の大小が逆になっても入れ直しが起きるようにするため。保守ブランチで直すときは main と同じ文字列を使わない決まりは変わらない（`migrations.md` の「同梱の要素の manifest.json」）
- 要素の版は manifest.json の `version` で、`schemaVersion`（この定義の仕様の版）とは別

## upgrade

アップデートで入れ直すかどうか。manifest.json の `upgrade` に書き、省くと種類ごとの既定（`EvoElementTypes::manifest($type)['upgrade_default']`）を使う。

| 種類 | 既定 |
| --- | --- |
| スニペット・プラグイン・モジュール | `true`（版が違えば入れ直す） |
| チャンク・テンプレート・TV | `false` |

`upgrade: false` の要素は、アップデートでは一覧にも出さない。新規インストールでは入れる。どの種類も同じ決まりで、テンプレート・TV も `upgrade: true` と書けば、版が違うときに入れ直しの候補に出る。

## インストーラー

要素を集めて DB に登録・更新する処理は `EvoElementInstaller`（`manager/includes/element_installer.class.inc.php`）にある。画面に何も出さず、セッションも読まないので、Web のインストーラー・CLI・マイグレーションから同じように呼べる。新しい行を入れるときは作成日時（`createdon`）だけを記録し、更新日時は 0 のまま（`insertElement()`。アップデーターの上書き・無効化は日時を変えない）。

    $installer = new EvoElementInstaller();
    foreach ($installer->plan($installer->catalog(), $isUpgrade) as $item) {
        // same（版が同じ）・user_disabled（利用者が無効にしたプラグイン）・user_trashed（ゴミ箱にある）・
        // user_modified（本体がサイトで手直しされている）は入れない
        if (!in_array($item['status'], ['new', 'update'], true)) {
            continue;
        }
        // 新規インストールでは installSet で絞る（base は必ず、sample は $withSample のときだけ）
        if (!$isUpgrade && !EvoElementInstaller::isSelected($item['manifest'], [], false, $withSample)) {
            continue;
        }
        $installer->install($item['manifest'], $item['options']);
    }

`catalog()`（入れられる要素を集める。DB を見ない）:

- `assets/<種類のディレクトリ>/*/manifest.json` を `EvoElementManifest::fromFile()` で読む。`type` が置き場所の種類と違うもの、読めないものは、その要素だけ外す
- 外から入れた旧い雛形（`*.install_base.tpl`）は `EvoLegacyDocblock::parseFile($path, $種類)` で読む。種類は置き場所から渡す。同じ種類・同じ `elementName` の manifest.json があるときと、manifest.json のあるディレクトリの雛形は使わない（上書きで上げたサイトには旧い雛形が残る）
- 本体のある種類（スニペット・プラグイン・モジュール・チャンク・テンプレート）で `file` の無い manifest.json は、空の本体で上書きしないよう、その要素だけ外す
- ほかのプラグインが `legacyNames` に持つ名前のプラグインは外す（後継が止めるはずの旧プラグインを入れ直さない）
- 外した要素と旧い雛形の読み替え（`notes`）は `notices()` で取り出せる。各項目の `kind` が `EvoElementInstaller::SKIPPED` なら外した要素（入らない）、`NOTE` なら注記（要素は入る）。Web のインストーラーはどちらもインストールのログ（`temp/logs/install/`）に残し、外した要素は結果の画面にも、パスと理由を添えて出す（エラーの数には入れない）
- 返す並びは登録の順（`EvoElementInstaller::TYPES`: テンプレート → TV → チャンク → モジュール → プラグイン → スニペット）。各項目は `key`（`種類:elementName`）・`manifest`・`options`（旧い雛形だけが持つ、`install()` に渡す値: 雛形のパス・SemVer に直せなかった版・`@disabled`）

`plan($catalog, $isUpgrade)`（要素ごとに `status` を付ける）:

- 新規インストール（`$isUpgrade` が偽）は、DB を見ずにすべて `new`
- アップデートでは、`upgrade` が偽の要素を返さない。DB に行が無ければ `new`（同じ種類・名前がゴミ箱にあれば `user_trashed`）、`version` の列と今の版が同じなら `same`、違う・どちらかの版が無いなら `update`
- プラグインは有効な行だけを比べる。同名の有効な行が 2 つ以上ある・旧名の有効な行があるときは、版が同じでも `update`。有効な行が無く無効な同名の行だけがあれば `user_disabled`（利用者が無効にしたもの）。有効な行が無く、有効なまま削除したものがゴミ箱にあれば、無効な同名の行（入れ直しで残った控え）があっても `user_trashed`
- ゴミ箱の表がまだ無いサイト（初めて 1.4 に上げるとき。見立ては表を作る前に行う）は、`user_trashed` にならない
- `update` になる同梱の要素で、DB の本体が手直しされたものは `user_modified`（下の「手直しの見分け」）。同名の有効なプラグインが 2 つ以上ある・旧名の有効なプラグインがあるときも、最新の有効な行（実行される行）が手直しされていれば `user_modified` で、選ばない限り重なった行を整理しない

`install($manifest, $options)`（1 つを登録・更新する。同名の行があるかは、ここで DB を見て決める）:

- 返すのは `['status' => 'installed' | 'upgraded', 'id' => 行の id]`。失敗は `EvoElementInstallException`。`reason()` が `BODY`（本体のファイルが無い・読めない。DB には何も書いていない）か `DATABASE`（DB の読み書きの失敗）
- 同梱の要素（`EvoElementBody::isBundled()`）の行は `body_source` を `file` にし、ほかは `db` にする。本体の写しは新しい行にだけ入れる。ある行の更新では本体の列を書かないので、`db` の行を同梱のものに替えても、手直しした本体は列に残り、「カスタマイズする」で戻せる（列が空か過去のバージョンの本体なら、今の同梱の本体から始まる）
- DB に入れる本体は `EvoElementManifest::body()`（先頭の `<?php` の行を外したもの）。旧い雛形は `EvoElementInstaller::legacyBody()`（スニペットは DocBlock ごと、ほかは最初の DocBlock を外す）
- DB に書くのは `manifest_path`（manifest.json から読んだ要素だけ。旧い雛形は NULL）・`version`（manifest.json の `version`、無ければ旧い雛形の元の版）・`properties`（スニペット・プラグイン・モジュール）。説明文には版を付けない
- `properties` 列は JSON（`EvoElementProperties::encode()`）。DB の今の設定値（`values`）を残し、manifest.json のある要素は `definitions` を書かない。旧い雛形から入れる要素だけが、旧い雛形の定義を `definitions` に持つ。残す設定値は `EvoElementProperties::carryOverValues()` が決める: 今の行が旧形式の文字列なら、移行と同じ読み方（`fromLegacy()`）。今の行が `definitions` を持つ JSON（旧い雛形から入れた行）なら、今の実効値（既定値と設定値を合わせたもの）のうち、新しい定義の既定値と違うものだけを残し、実効値が空で新しい既定値が空でないものは空文字で残す。設定値にキーがある名前（明示の空文字を含む）は、新しい定義に `default` があるときだけ比べ、`default` が無い定義ではそのまま残す（空文字を渡す設定が消えない）。旧い雛形から manifest.json に替えて入れ直しても同じ。`definitions` の無い JSON は設定値をそのまま残す
- スニペット・モジュールは、同名の行の説明・版（同梱でない要素は本体も）を書き換える。カテゴリーは新しい行のときだけ書く（利用者が移したカテゴリーを戻さない）。モジュールの `guid` も新しい行のときだけ
- プラグインは、`legacyNames` の名前のプラグインを無効にする。そのあとは、同梱の要素かどうかで分かれる
  - 同梱の要素: 同名の有効な最新の行を、同じ ID のまま更新する。有効な行が無ければ、ゴミ箱から戻した行、それも無ければ無効な最新の行を更新して有効にする。ほかの同名の有効な行は無効にする。無効な行（以前のアップデートで残った控え）には触れない。カテゴリー・`error_reporting`・`moduleguid`・`editor_type`・`cache_type`・作成日時・更新日時は書かない
  - 同梱でない要素と旧い雛形: 同名の有効な行をすべて無効にして控えとして残し、新しい行を入れる。新しい行に設定値とカテゴリーを引き継ぐ
  - どちらも、イベントの紐付けは manifest.json の `events` にそろえ（サイトで足したイベントは外れ、外したイベントは戻る）、実行順（`site_plugin_events.priority`）は前の行から引き継ぐ
  - プラグインの書き込みは 1 つのトランザクションで行う。途中で失敗したら、有効な行と紐付けは元のまま残る
- テンプレートは同名の行の本体・説明を書き換える。TV は同名の行を書き換え、テンプレートの紐付けを `templateAssignments` で作り直す
- チャンクは、同名の行があるとき、`upgrade` が真なら書き換え、偽なら元の行に触れずに「名前-本体の版」の名前の別の行を入れる（アップデーターは `upgrade` が偽の要素を `plan()` で外すので、ここには来ない）
- カテゴリーは、同名の行が無いときだけ manifest.json の名前で決める（`newRowCategory()`。名前の行が無ければ作る）。同名の行を上書きするときは触れず、カテゴリーの名前を変えた・要素を別のカテゴリーへ移したサイトでも、アップデートで戻らず、古い名前のカテゴリーが作り直されない。プラグインは、行を更新するときは書かず、入れ直すときは前の行から引き継ぐ。`upgrade` が偽のチャンクの別の行は、元の行と同じカテゴリーに置く

Web のインストーラー（`install/`）は、`install/setup.info.php` で `EvoSetup::elementPlan()`（`catalog()` と `plan()` を呼び、`same` を除く）の見立てを作り、オプション画面（`install/actions/options.php`）に並べる。オプション画面には、名前・版・説明を出す。チェックボックスの値は要素の名前で、種類ごとの欄（`template[]`・`tmplvar[]`・`chunk[]`・`module[]`・`plugin[]`・`snippet[]`）で送る。`user_disabled` のプラグインは、チェックを外した状態で「このサイトでは無効にしてあります」を、`user_trashed` の要素は同じくチェックを外した状態で「ゴミ箱にあります」を、`user_modified` の要素は「カスタマイズされています」を添えて出す。チェックすれば同梱のものに替わる。実行の段は、`EvoElementInstaller::isSelected()` で選ばれた要素（名前で選んだもの、サンプルを入れるときの `sample` の要素、新規インストールの `base` の要素。アップデートでは選んだものだけ）を、`EvoSetup::installElements()` が種類の順に `install()` へ渡す（新規インストールは `EvoSetup::install()`、アップデートは `EvoSetup::upgrade()` の中で）。CLI の `php evo.php migrate` も同じ `upgrade()` を呼び、オプション画面の初めのチェックと同じ要素（`EvoSetup::selectedByDefault()`。`user_disabled` のプラグインと `user_trashed`・`user_modified` の要素は入れない）を入れ直す。ゴミ箱にあるので入れなかった要素と、手直しされているので入れなかった要素は、名前を出力する。手直しされているので入れなかった要素は、Web の結果の画面にも名前を出す。本体のファイルが無い要素はその要素だけ飛ばして結果に理由を出し（エラーの数には入れない）、DB の書き込みに失敗したらエラーとして数えて、その種類の残りを入れない。

選ばれた `user_trashed` の要素は、`EvoSetup::installElements()` が、入れる直前に 1 件ずつゴミ箱から戻す（`EvoElementTrash::restore()`。DB の書き込みの失敗でその種類の残りを入れないとき、残りはゴミ箱に残る）。そのあと、ある行の更新と同じように入れる（同梱のプラグインは、戻した行を更新して有効にする。無効にして削除した行も同じ。同梱でないプラグインは、戻した行を無効の控えにして新しい行を入れ、設定値・カテゴリー・実行順を引き継ぐ）。戻すのは、同じ名前のうち新しく削除した 1 件で、プラグインは有効なまま削除した行を優先する（`EvoElementTrash::find()`）。戻せないもの（ID が使われている、親のテンプレートがゴミ箱にあるなど）は入れずに理由を結果に出し、エラーの数には入れない。理由の文は言語キーで引くので、`install/langs/` にも同じキーを持つ。

### 手直しの見分け

`EvoElementBody`（`manager/includes/element_body.class.inc.php`）の 1 か所で決める。インストーラーの見立て、編集画面の「本体」の行、CI の検査が使う。

- 対象（`isBundled()`）: `name` が `modxcms-jp/` で始まり、`file` を持つスニペット・プラグイン・モジュール。ほかの要素は手直しを見ず、版だけで決める
- 指紋（`fingerprint()`）: 本体を PHP の字句に分け、開始タグ・空白・コメント・DocBlock を除いた並びの SHA-1。改行の種類とコメントだけの違いは同じとみなす。同梱の本体には `\Foo\Bar` のような名前空間つきの名前と `#[...]` を書かない（PHP 7.4 と 8 で字句の分かれ方が違い、指紋が変わるため）
- 判定（`state()`）: 今の同梱の本体と同じ（`current`）、過去のバージョンの本体と同じ（`past`）、どちらとも違う＝手直し（`modified`）。手直しでないかは `isBundledBody()`
- 過去の本体の指紋は `manager/includes/setup/bundled_element_bodies.php`。`release-*` タグから `php .github/scripts/bundled-element-bodies.php` で作る生成物で、手で書き換えない
- 編集画面の「本体」の行（「メイン」タブ）は、`db` の行に判定を出す
- `file` の行は本体の列を実行しないので、列に手直しが残っていても `user_modified` にしない

## 検証とクラス

| クラス | ファイル | 役目 |
| --- | --- | --- |
| `EvoJsonSchemaLite` | `manager/includes/json_schema_lite.class.inc.php` | JSON Schema の最小の検証。ライブラリは入れない（配布 zip の大きさを保つ） |
| `EvoElementManifest` | `manager/includes/element_manifest.class.inc.php` | `fromFile($relativePath)`・`fromArray($data)`。スキーマと項目どうしの決まりで確かめ、正規化した値を返す。失敗は `EvoElementManifestException`（`errors()` に場所と文の配列） |
| `EvoElementProperties` | `manager/includes/element_properties.class.inc.php` | プロパティの設定値のモデル |
| `EvoLegacyDocblock` | `manager/includes/element_legacy_docblock.class.inc.php` | 旧 DocBlock の読み取り |
| `EvoElementPropertiesForm` | `manager/includes/element_properties_form.class.inc.php` | 編集画面の「プロパティ」タブ（`tab()`）・チャンクなどの識別子とバージョンの行（`render()`）・保存のフォームの読み取り（`fromPost()`）。「管理画面」の節 |
| `EvoElementInstaller` | `manager/includes/element_installer.class.inc.php` | 要素を集めて（`catalog()`）、入れるかどうかの見立てを付け（`plan()`）、DB に登録・更新する（`install()`）。失敗は `EvoElementInstallException`。「インストーラー」の節 |
| `EvoElementManifestWriter` | `manager/includes/element_manifest_writer.class.inc.php` | manifest.json の生成（`generate($type, $id)`）。中身の組み立て（`compose()`）は DB に触れない。`assets/` の下のファイルを置き換える `replaceFile()` は、本体のファイルの書き込みも使う。失敗は `EvoElementManifestWriteException`。「管理画面からの生成」の節 |
| `EvoElementFile` | `manager/includes/element_file.class.inc.php` | サイトの要素の本体のファイル。守りの行の付け外し（`encode()`・`decode()`）・ファイルにできない本体の判定（`refusal()`）・書き込み（`write()`）・DB の写しの同期（`sync()`）。「置き場所」の節 |

`EvoJsonSchemaLite` が読むキーワードは `type`・`required`・`properties`・`additionalProperties`・`propertyNames`・`enum`・`pattern`・`minLength`・`maxLength`・`items`・`minItems`・`uniqueItems`・`$ref`（同じファイルの `#/$defs/名前` だけ）・`$defs`・`description`・`title`（`$schema`・`$comment` はメモとして許す）。スキーマに知らないキーワードがあれば、黙って飛ばさず `InvalidArgumentException` にする。スキーマにキーワードを足すときは、先にここへ足す。

項目どうしの決まり（スキーマでは書けないもの）は `EvoElementManifest` が確かめる: 種類ごとに書けるキー、`list`・`list-multi` の `options` と `default`、`placeholder` は `string`・`textarea`・`integer` だけで、`default` と一緒には置けないこと、`list-multi` の `options` に空文字を置けないこと、`file` が manifest.json のあるディレクトリの中の実在するファイルであること。`EvoElementManifest::propertyErrors()` は、DB の `definitions` の 1 項目も同じ決まりで確かめる。

CI の `Element manifest lint`（`.github/scripts/element-manifest-lint.php`）が、`assets/` の下の manifest.json を全部読んで確かめる（種類のディレクトリと `type` が合うか、識別子と `elementName` が重ならないか）。あわせて、検証のクラスの自己確認（正しい例が通り、壊れた例が落ちること）を走らせる。

    php .github/scripts/element-manifest-lint.php

## キャッシュとの関係

プラグインのキャッシュ（`temp/cache/plugin.siteCache.idx.php`）の `名前Props` には、既定値と設定値を合わせた配列を入れ、実行時に manifest.json を毎回読まない。プラグインの manifest.json を直したら、キャッシュを消すまで実行時の既定値は変わらない（アップデーター・`php evo.php migrate`・管理画面の保存はキャッシュを消す。スニペットは要求ごとに DB から作るので、すぐ変わる）。manifest.json を読めない要素は `null` で、キャッシュを消すまでプラグインは飛ばされ続ける。詳しくは `cache-mechanism.md` の「要素のプロパティ」。
