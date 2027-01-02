# タグの構文と評価の決まり

公開側のタグパーサーが、本文・テンプレート・チャンクの文字列をどう読み、どの順で展開するかの決まり。今の動きの記録で、正しい仕様を決めたものではない。パーサーを作り直すとき（#2074）の元にする。決め直す候補は、末尾の一覧にまとめる。

## この文書の読み方

- 構文と評価の順の正本はこの文書。展開の循環・差し込む値の中のタグ・`[[$_GET[...]]]`・修飾子の引数・リンクタグの出力形式は `template-system.md`、修飾子の実装と `evo()->filter()` は `modifiers.md`、ページキャッシュの保存と失効は `cache-mechanism.md` が正本で、ここには要点だけを書く
- 根拠は、関数名か、回帰テストのケース名（`order/document-order` は `.github/validation/tag-regression/order.json` の `document-order`。流し方は `testing.md`）
- 「未確認」は、コードを読んだだけか、読んでもいないことで、出力を確かめていない
- 関数の置き場所は、特に書かなければ `manager/includes/traits/` の `document.parser.tag-parse.trait.php`（解析）・`document.parser.element-exec.trait.php`（スニペット・引数・イベント）・`document.parser.request-response.trait.php`（ページの組み立て）。`rewriteUrls()` は `document.parser.url-alias.trait.php`

サイトの中で、思わぬ動きになりやすい書き方のある場所は、CLI の `php evo.php tag:survey` で調べられる（`manager/includes/cli/README.md`）。調べるのは、公開側のパーサーとは別の構文解析（`EvoTagSyntax`。`manager/includes/tag_syntax.class.inc.php`）で、公開側の出力には関わらない。

## タグの種類

| 書き方 | 種類 | 読む関数 | 無いとき |
| --- | --- | --- | --- |
| `[*name*]` | 文書の項目・テンプレート変数 | `mergeDocumentContent()` | 仕上げで消える |
| `[(name)]` | システム設定 | `mergeSettingsContent()` | 仕上げで消える |
| `{{name}}` | チャンク（公開中のもの。`{{@FILE:パス}}` はファイル） | `mergeChunkContent()` | その場で空 |
| `[[name]]` | スニペット | `evalSnippets()` | その場で空 |
| `[!name!]` | キャッシュしないスニペット | `parseNonCachedSnippets()` | 空 |
| `[+name+]` | プレースホルダー | `mergePlaceholderContent()` | 仕上げで消える |
| `[+@値:修飾子+]` | 値を直接書いて修飾子にかける | `mergeInlineFilter()` | （値を直接書くので無い場合は無い。修飾子が無ければ値がそのまま出る） |
| `[~id~]` | リンクタグ | `rewriteUrls()` | 空 |
| `[^q^]` など | ベンチマーク（`q`・`qt`・`p`・`t`・`s`・`m`・`f`） | `mergeBenchmarkContent()` | ほかの名前は文字のまま |
| `<@IF:条件>`〜`<@ENDIF>` | 条件分岐 | `mergeConditionalTagsContent()` | — |
| `<@LITERAL>`〜`<@ENDLITERAL>` | 展開しない範囲 | `escapeLiteralTagsContent()` | — |

- スニペットの `[[...]]` には、特別な書き方が 2 つある。`[[$_GET['key']]]` のように `$_` で始まるものはリクエストなどの値（`_getSGVar()`。`template-system.md` の「要素種別」）、`[[@include:パス]]` はファイルの読み込み（`atBindInclude()`。未確認）
- キャッシュしない書き方は `[!name!]` だけ。`[[!name]]` は `!name` という名前のスニペットを探し、無いので空になる（`undefined-literal/bang-inside-brackets`）
- 仕上げ（`finishTags()` の `cleanUpMODXTags()`）は、残った `[* *]`・`[( )]`・`{{ }}`・`[[ ]]`・`[+ +]` の組を消す。タグのつもりでない文字も、組になれば消える（`undefined-literal/not-a-tag`）
- `[~数字~]` の文書が無いときは空になり、システムログに info（`Can not parse linktag`）が残る（`rewriteUrls()`。フィクスチャなし。ログの文が環境の URL を含むため）。無い別名と空の `[~~]` は、ログ無しで空になる（`undefined-literal/undefined-link`）
- `[~別名~]` は、URL でなく文書の ID の数字になる（`parser-rules/link-alias`）

### 文書の項目の書き方

`mergeDocumentContent()` が読む（`undefined-literal/field-syntax`）。

- `[*#pagetitle*]` は `[*pagetitle*]` と同じ
- `[*longtitle|pagetitle*]` は、左から見て最初の空でない項目。ただし、テンプレート変数は空でもそこで止まり、次へ進まない（`parser-rules/field-fallback-tv`）
- `[*pagetitle@3*]` は文書 3 の項目。`@parent`・`@alias(名前)`・`@prev`・`@next`・`@uparent`・`@inherit`・`@site_start` もある（`_contextValue()`。`@3` のほかは未確認）
- 値が `@` で始まり、設定 `enable_bindings` が有効なら、バインディングとして読む（`atBind()`。未確認）
- 修飾子の無い日時の項目は書式を整え、ユーザーの項目はユーザー名にする（`getReadableValue()`。未確認）

## 記号の組み方・空白・文字として書く方法

- 閉じ記号は、直前の組になっていない開きと組になる。組にならない開きは文字として残り、後ろのタグは展開される（`_getTagsFromContent()`、`pairing.json`）
- `[[ ]]`・`{{ }}` は、`]]]`・`]]]]`・`;}}`・`{{}}` の並びを特別に扱う（`escaped_content()`、`pairing.json`）
- `<![CDATA[`〜`]]>` の記号は、タグの記号の一部として読まない。中のタグは展開する（`escaped_content()`、`parser-rules/cdata-first`・`cdata-second`・`cdata-param`・`cdata-kinds`）
- `{{ 名前` のように開きの後ろに空白を書くと、チャンクにならず文字のまま出る（`mergeChunkContent()` が `{{ ` と ` }}` を `\{\{ ` ` \}\}` に置き換える。`undefined-literal/spaces-inside`）。この置き換えは文字列の全体にかかるので、どこかに `{{ ` があると、別の場所の `{{name }}` もチャンクにならない（`undefined-literal/space-close-side-effect`・`space-close-alone`）
- `[* pagetitle *]`・`[( site_start )]` は空白を除いて読む。`[[ name]]` は空になる。`[[name ]]` は動く（`_get_snip_result()`、`undefined-literal/spaces-inside`、`params/name-with-space`）
- `\[\[`・`\{\{`・`\[\*` などは展開せず、仕上げで記号に戻る（`RecoveryEscapedTags()`、`undefined-literal/escape`）
- `<@LITERAL>` の中は、記号をエスケープした形に変えるので展開しない。チャンクの中に書いても同じ（`undefined-literal/literal`・`literal-in-chunk`）。`parseDocumentSource()` が、スニペットを動かす前に必ず守る（`parser-rules/literal-snippet-only`・`literal-uncached-snippet`）。中の条件分岐だけは守られず、前処理が先に評価する（`parser-rules/literal-if`）

### コメント

周回の前処理（`PASS_PREPROCESSES`。`document.parser.class.inc.php`）が読む。

| 書き方 | 動き | ケース |
| --- | --- | --- |
| `<!--@IGNORE:BEGIN-->`〜`<!--@IGNORE:END-->`、`<!--@IGNORE-->`〜`<!--@ENDIGNORE-->` | 中身ごと消す | `undefined-literal/ignore-comment` |
| `<!--@MODX: … -->` | コメントの記号を外して展開する | `undefined-literal/modx-comment` |
| `<!--@IF:…>` などの条件分岐の書き方 | `<@IF:…>` と同じ（`_prepareCTag()`） | `conditional.json` |
| ほかの HTML のコメント（`<!--@-` を含む） | コメントのまま、中のタグは展開する | `undefined-literal/html-comment`・`dash-comment` |

## 引数

`[[名前?&a=`1`&b=`2`]]` と `{{名前?&a=`1`}}` は、同じ関数で分ける。名前と引数の境目は `_split_snip_call()`（`_getSplitPosition()`）、引数は `getParamsFromString()`。

### 名前と引数の境目

- `?` の後ろが引数。`?` を書かず、空白の後ろの `&`、`&`、改行の後ろを引数にしてもよい。`?` の前後に空白があってもよい（`params/without-question`・`space-before-question`）
- 修飾子は名前の後ろ、`?` の前に書く。`[[name:lcase?&a=`1`]]`（`params/snippet-modifier`）

### 値の書き方

| 書き方 | 受け取る値 | ケース（`params/`） |
| --- | --- | --- |
| `` &a=`1 2` ``・`&b="3 4"`・`&c='5 6'` | 引用符の中。区切りでない引用符はそのまま | `quotes`・`other-quotes-inside` |
| `&d=7 8` | 次の `&` まで。前後の空白は除く（引用符の中の空白は残る） | `quotes`・`spaces-in-quotes` |
| `&a` | `1` | `flag-and-empty` |
| `` &b=`` ``、`&c=` | 空 | `flag-and-empty` |
| `true`・`false`（大文字小文字を問わない） | 真偽値（スニペットだけ。`castBooleanParams()`） | `boolean` |
| `a[]`・`k[x]` | 配列。同じ名前は後の値が残る | `array` |
| 改行・`&amp;`・`//` の行末コメント | 区切り・`&`・読み飛ばす。`//` で始まる行の引数は読まない | `separators`・`commented-out` |
| 1 行に 1 つの `` a=`1` `` | `&` を省いた引数 | `without-ampersand` |
| `"1", &b="2"` | 引用符の後ろのカンマは区切り | `comma-after-quote` |
| `` `1`, &b=`2` `` | バッククォートの後ろにカンマを書くと、`` 1`, &b=`2 `` という 1 つの値になる | `comma-after-backtick` |
| `` `{{c? &x=`1`}}` `` | バッククォートは入れ子にできる | `nested-backticks` |

- バッククォートの入れ子は、閉じの後ろが `&` でなく、バッククォートが 2 つ以上残っていると、値の続きとして読む。20 段を超えると、処理を打ち切る（`exit()`。未確認）
- スニペットの引数は、プロパティの既定値に、呼び出しに書いた値を上書きして渡す（`_get_snip_result()`。既定値との合成は未確認）
- チャンクの引数は、チャンクの中の `[+名前+]` に入る。配列の引数は入らない（`params/chunk-params`・`chunk-array-params`）

### 引数の中のタグ

引数は、分けたあとで 1 つずつ `[* *]` → `[( )]` → `{{ }}` → `[[ ]]`（`[! !]` も `[[ ]]` として）→ `[+ +]` の順に展開してから渡す（`getParamsFromString()`、`params/tags-in-params`）。どの引用符で囲んでも同じで、`'[*pagetitle*]'` も展開する（`single-quote-tags`。文字のまま渡していたのは 1.0.5J のころの仕様）。

- 無いもの: チャンクとスニペットは空、項目・設定・プレースホルダーは文字のまま渡る。`[~id~]` は引数の中では展開しない（`params/undefined-in-params`・`tags-in-params`）
- 本文に書いた呼び出しの引数の条件分岐は、文字のまま渡る。値に `[+` があるときだけ、評価してから渡す（`parser-rules/if-in-param`）。テンプレートとチャンクに書いた呼び出しでは、引数を分ける前に評価する（`if-in-param-template`・`if-in-param-chunk`）
- 無いスニペットの呼び出しは、引数を読まない（中のスニペットは動かない）。無いチャンクの呼び出しは、引数を読む（中のスニペットは動く）。受け取らない引数も展開する（`order/missing-snippet-param-skipped`・`missing-chunk-param-runs`・`unused-param-runs`）
- 引数を分ける前に、周回の順で先に展開されるタグがある。その値にバッククォートがあると、区切りが変わる。どのタグが先かは、書いた場所で違う

| 引数に書いたもの | 呼び出しを本文に書いた | テンプレートに直接書いた | ケース（`params/`） |
| --- | --- | --- | --- |
| `[*項目*]` | 1 つの値 | 区切りが変わる | `value-with-backtick-from-field`・`-field-template` |
| `[(設定)]` | 区切りが変わる | 区切りが変わる | `value-with-backtick-from-setting`・`-setting-template` |
| `{{チャンク}}` | 区切りが変わる | 区切りが変わる | `value-with-backtick-from-chunk`・`-chunk-template` |
| `[[スニペット]]` | 1 つの値 | 1 つの値 | `value-with-backtick-from-snippet`・`-snippet-template` |

## 修飾子

- `名前:修飾子:修飾子=`引数`` の形で、項目・設定・チャンク・スニペット・プレースホルダーに付けられる。左から順に当てる。書き方と引数の区切りは `template-system.md` の「要素種別」、PHP から使う形は `modifiers.md`
- 値の中のタグは、修飾子を当てる前に展開し切る（`MODIFIERS::expandTags()`）。項目の値の中の `[+ +]` は展開せず、修飾子はタグの文字列にかかる。`:ucase` は名前を大文字に変えるので値が入らず消え、`:trim` のようにタグの文字を変えない修飾子なら、あとで値が入る（`parser-rules/placeholder-in-modified`・`placeholder-in-trimmed`）
- 無い名前に修飾子を付けたときの扱いは、種類で違う（`undefined-literal/undefined-modifier`）

| 書き方 | `:ifempty=`x`` の結果 |
| --- | --- |
| `[*nofield:ifempty=`x`*]`・`{{nochunk:ifempty=`x`}}` | `x` |
| `[(nosetting:ifempty=`x`)]`・`[[nosnippet:ifempty=`x`]]`・`[+noph:ifempty=`x`+]` | 空 |

## 条件分岐

`<@IF:条件>` … `<@ELSEIF:条件>` … `<@ELSE>` … `<@ENDIF>`。入れ子にできる。`mergeConditionalTagsContent()` が PHP の `if` に置き換えて実行し、条件は `_parseCTagCMD()` が読む。

### 条件の読み方

条件の中のタグを展開し（`[!` は `[[` として）、残ったタグを消してから、`and`・`or`・`&&`・`||` で分けて、1 つずつ次のように読む（`condition-value.json`）。

| 条件 | 真偽 |
| --- | --- |
| 整数 | 1 以上が真。0 と負の数は偽 |
| 空・空白だけ・`''`・`""` | 偽 |
| 数と `< > = / - + * ( ) %` だけの式 | PHP の式として計算し、0 より大きければ真 |
| 先頭の `!` | 否定 |
| ほかの文字 | 中身に関わらず真（`false`・`a=b`・`0.0` も真） |

- 条件は、最初の `>` で終わる。`<@IF:1>2>` の条件は `1` で、`2>` は本体に出る（`condition-value/greater-than`）
- 計算できない式（`<@IF:1+>`・`<@IF:5%0>`）は、ほかの文字と同じく真にし、システムログに警告を残す（`_parseCTagCMD()` が呼ぶ `calcCondition()`。`condition-value/broken-expression`）
- 電話番号や日付も、数と記号だけなら式として計算する。`090-1234-5678` は計算できないので真、`03-1234-5678` は負の数になるので偽（`condition-value/phone-and-date`）。値があるかどうかは `[*tel:isnotempty*]` のように修飾子で確かめる（`condition-value/filled-field`）
- 小文字だけの `<@if:…>` は条件として読まず、文字のまま出る（`parser-rules/if-lower`）。同じ文字列に大文字の `<@IF:` があれば、小文字も条件として読む（`if-lower-with-upper`）
- `<@ENDIF>` は、直前の組になっていない `<@IF:…>` と組になる。組にならない条件分岐のタグと、条件の閉じの `>` が無いタグは文字のまま出て、システムログに警告が残る（同じ文字列に `<@IF:…>` が 1 つも無いときは、警告は残らない）。ほかの組は評価する（`markUnpairedCTags()`。`parser-rules/if-unclosed`・`if-unclosed-with-pair`・`if-extra-end`・`if-extra-else`・`if-no-condition-end`）。組は、まずチャンクなどのそれぞれの中で作る。残ったタグは、差し込んだあとの周回で、外側のタグと組になることがある（`if-unclosed-chunk`）

### 評価する時点

条件分岐は、読む場所によって評価する時点が違う。

| 書いた場所 | 評価する時点 | 偽の枝のスニペット | ケース（`order/`） |
| --- | --- | --- | --- |
| テンプレート | テンプレートを読むとき、または周回の前処理 | 動かない | `branch-in-template` |
| チャンク | チャンクを差し込むとき（`mergeChunkContent()`） | 動かない | `branch-in-chunk`・`condition-in-chunk` |
| 本文など `[*項目*]` の値 | 次の周回の前処理 | **動く**（出力は消える） | `branch-in-content`・`condition-in-content` |

本文に書いた条件は、本文を差し込んだ周回では前処理が済んでいるので、同じ周回の `evalSnippets()` が、枝と条件の中のスニペットをすべて動かす。条件の評価は次の周回になる。

チャンクの条件は、チャンクに渡した引数を差し込む前に評価する。`` {{c?&a=`1`}} `` の `c` に書いた `<@IF:[+a+]>` は、渡した `1` でなく、ページ全体のプレースホルダー `a` で決まり、無ければ偽になる（`parser-rules/cond-chunk-param`）。

## 解析の周回と実行順序

### ページを組み立てる順

`prepareResponse()` と `outputContent()`。

1. ページキャッシュがあれば、それを使う（2〜4 を飛ばす）
2. テンプレートをつなぐ（`_getTemplateCode()`。いちばん親の `<@IF:` はここで評価する。親の `[*content*]` に子のテンプレートを差し込む。付けた修飾子は、親に書けば子のテンプレートに、子に書けば本文にかかる。`parser-rules/inherit`・`inherit-parent-modifier`）
3. `OnLoadWebDocument`
4. `parseDocumentSource()`（`[! !]` は残る）。この結果がページキャッシュに入る
5. `[! !]` を展開する（`parseNonCachedSnippets()`）
6. 登録されたスクリプトを差し込む
7. 仕上げ（`finishTags()`: 残ったタグを消す → `[~id~]` を URL にする → エスケープを戻す）
8. `OnWebPagePrerender`
9. `[^ ^]` を置き換える

### 1 回の周回の中の順

`parseDocumentSource()` は、次の順にひと通り展開する。文字列が変わらなくなるか、10 回（`maxParserPasses`）で終わる。

1. `OnParseDocument`
2. 前処理（条件分岐 → `@IGNORE` → `@MODX`）
3. `[+@ +]`
4. `[* *]`
5. `[( )]`
6. `{{ }}`（中身を展開し切ってから差し込む）
7. `[[ ]]`（書いてある順に 1 つずつ）
8. `[+ +]`（`[[ ]]` が残っていないときだけ）
9. `[~ ~]`（`[~[+` が残っていないときだけ）

- スニペットは、書いた順に動く。チャンクの中のスニペットは、チャンクを置いた位置の順（`order/document-order`・`chunk-snippet-order`）
- 出力に書かれたスニペットは、次の周回で動く（`order/output-snippet-later`）
- 引数の中のスニペットは、外側のスニペットより先に動く（`order/param-snippet-first`）
- チャンクの引数の中のスニペットは、チャンクを差し込むときに動くので、前に書いた本文のスニペットより先に動く（`order/chunk-param-before-document`）
- 項目と設定はスニペットより先に差し込む。スニペットが設定や項目を書き換えても、差し込み済みの位置は変わらない（`order/snippet-cannot-change-merged`）
- 出力が毎回変わる再帰は、10 回で止まる（`order/loop-limit`）
- 戻り値は、`echo` した分と `return` を続けた文字列。`false` は空。配列はタグの出力としては空（`order/return-values`）

### スニペットが動く回数

- 呼び出しを書いた数だけ動く。書き方が同じ 2 つは 2 回動き、どちらの位置にも 1 回めの結果が入る（`order/same-tag-twice`）
- 例外: スニペットの出力が、後ろに書いた呼び出しと同じ文字列なら、後ろの呼び出しの結果が両方に入り、1 回しか動かない（`parser-rules/same-string`。並びが逆なら 2 回。`same-string-reverse`）
- 本文に書いた条件の、偽の枝の分も動く（上の「評価する時点」）
- `[[ ]]` はキャッシュを作るときだけ、`[! !]` は毎回

## プレースホルダーの値が決まる時点

本文のプレースホルダーは、`[[ ]]` が残っていない周回でまとめて差し込むので、後ろに書いたスニペットが設定した値も入る。何度も設定すれば、最後の値がすべての位置に入る（`placeholder-timing/defined-after`・`last-wins`・`set-in-output`）。それより早く値が決まる場所がある。

| 場所 | 値が決まる時点 | 値が無いとき | ケース（`placeholder-timing/`） |
| --- | --- | --- | --- |
| 本文・テンプレート | `[[ ]]` が無くなった周回 | 仕上げで消える | `defined-after` |
| チャンクの中 | チャンクを差し込むとき | 残り、本文と同じ扱い | `chunk-takes-value-at-merge`・`chunk-before-set` |
| チャンクの中で、引数にある名前 | 引数の値 | — | `chunk-param-and-global` |
| スニペット・チャンクの引数の中 | 呼び出しを読むとき | 文字のまま渡る | `param-undefined`・`param-defined` |
| 条件の中 | 条件を評価するとき（本文に書いた条件は次の周回、チャンクの条件は差し込むとき） | 偽 | `in-condition`・`in-condition-chunk` |

- チャンクに引数を書いたときは、その引数だけを先に差し込み、残りのプレースホルダーにはあとでグローバルの値が入る。引数は、中のチャンクには渡らない（`placeholder-timing/chunk-param-and-global`・`chunk-param-not-inherited`）
- 値に書かれたタグは、差し込んだあとの周回で展開する（`placeholder-timing/value-with-tags`）

## キャッシュする・しない

- `[[ ]]` はページキャッシュを作るときに 1 回動き、`[! !]` は毎回動く（`uncached/basic`）。`cacheable` を外した文書は、毎回すべて動く（`uncached/not-cacheable`）
- キャッシュに入るのは、`[! !]` を残した展開の途中の文字列。項目・設定・チャンクは差し込み済み（`uncached/document-values-cached`）
- `[! !]` は、`[[ ]]` がすべて動いたあとに展開する。後ろに書いた `[[ ]]` より後になる（`order/uncached-after-cached`）
- `[! !]` の展開は、ページ全体の `[!` と `!]` を `[[`・`]]` に置き換えて、`parseDocumentSource()` をもう一度かける（`parseNonCachedSnippets()`）。ページに `[!` が 1 つでもあると、タグでない `[!`・`!]` も書き換わり、組になれば消える（`uncached/bang-brackets-rewritten`・`bang-bracket-unpaired`）

### `[[ ]]` と `[! !]` を重ねたとき

| 書き方 | 内側が動く時点 | ケース（`uncached/`） |
| --- | --- | --- |
| `` [[a?&v=`[!b!]`]] `` | キャッシュを作るとき（固定） | `uncached-param-in-cached` |
| `` [!a?&v=`[[b]]`!] `` | キャッシュを作るとき（固定） | `cached-param-in-uncached` |
| `` [!a?&v=`{{c}}`!] `` で `c` に `[[ ]]` と `[! !]` | チャンクと `[[ ]]` は固定、`[! !]` は毎回 | `values-in-uncached-param` |
| `` {{c?&v=`[!b!]`}} `` | キャッシュを作るとき（固定） | `uncached-in-chunk-param` |
| `<@IF:[!b!]>` | 条件を評価するとき（固定） | `uncached-in-condition` |
| `[[a]]` の出力の `[!b!]`、`[!a!]` の出力の `[[b]]` | 毎回 | `uncached-from-cached`・`cached-from-uncached` |
| 修飾子を付けた値の中の `[!b!]`（`[[a:trim]]`・`[*x:trim*]`） | キャッシュを作るとき（固定） | `uncached-in-modified-value` |

### プレースホルダーとの組み合わせ

| 設定する側 | 読む側 | キャッシュから読む要求の出力 | ケース（`uncached/`） |
| --- | --- | --- | --- |
| `[! !]` | 本文の `[+x+]` | 毎回の値 | `ph-set-uncached` |
| `[[ ]]` | 本文の `[+x+]` | キャッシュに入った値 | `ph-set-cached` |
| `[[ ]]` | `[! !]` の引数の `[+x+]` | 作ったときの値（引数に差し込み済み） | `ph-set-cached-read-uncached` |
| `[[ ]]` | `[! !]` の中の `getPlaceholder()` | 空 | `ph-set-cached-get-uncached` |
| `[! !]` | `[[ ]]` の引数の `[+x+]` | 引数には文字のまま渡り、出力に残れば毎回の値 | `ph-set-uncached-read-cached` |

### スニペットが書き換えた状態

- スニペットが書き換えた `documentObject` は、ページキャッシュに入り、次の表示に持ち越す（`[! !]` の中でも同じ）。設定の書き換えは持ち越さない（`parser-rules/state-cached`）
- `[[ ]]` と `[! !]` が `regClientScript()` で同じスクリプトを登録すると、キャッシュから読む要求でだけ 2 つ出る（`parser-rules/script-dup`）。登録した HTML の中の `[* *]`・`[( )]`・`{{ }}`・`[[ ]]`・`[+ +]` は展開されず、消える。`[~id~]` は URL になる（`parser-rules/script-tags`・`script-link-tag`）

### キャッシュの方式 2（フルページキャッシュ）

- 2 回めからはファイルをそのまま返し、イベントもスニペットも動かない（`trace/full-page`）
- `[! !]` のあるページはファイルを作らず、毎回すべて動く（`trace/full-page-uncached`）。クエリの付いた URL は方式 1 で扱う（`trace/full-page-query`）

## 無いタグ・閉じていないタグ・循環

- 無いタグは、出力から消える。エラーの画面にはならず、リンクタグのほかはログも残らない（`undefined-literal/undefined`、「タグの種類」の表）
- 閉じていない開きは、文字のまま残る（`pairing.json`）
- 循環は、その箇所を空にして止め、システムログに警告を残す。見分け方と止められない形は `template-system.md` の「展開の循環」（`cycle-plain.json`・`cycle-modifier.json`）

## `OnParseDocument` が発火する回数

次のたびに 1 回ずつ発火する（`parse-event.json`。プラグインで回数を数えている）。

- `parseDocumentSource()` の周回ごと（変化が無いことを確かめる最後の周回を含む）
- 引数のあるスニペット・チャンクの呼び出しごと（`getParamsFromString()`。`documentOutput` には引数の文字列が入る）

| ページ | キャッシュを作る要求 | キャッシュから読む要求 | ケース |
| --- | --- | --- | --- |
| `[*content*]` だけ | 2 | 0 | `plain` |
| チャンク・引数の無いスニペットを足す | 2 | 0 | `chunk`・`snippet` |
| 本文に `[*pagetitle*]` を書く（次の周回で展開する。修飾子を付けても同じ） | 3 | 0 | `field`・`modifier` |
| 引数のある呼び出しを 3 つ | 5 | 0 | `params` |
| 出力にタグのあるスニペット | 3 | 0 | `nested-output` |
| `[! !]` が 1 つ | 4 | 2 | `uncached` |

修飾子が値を展開する処理（`MODIFIERS::parseDocumentSource()`）とチャンクの中身の展開では発火しない。スニペットやプラグインが `parseDocumentSource()` を呼べば、その周回の分だけ増える（未確認）。

## #2074 で決め直す候補

| # | 入力 | 今の出力・動き | ケース |
| --- | --- | --- | --- |
| 1 | 本文の `<@IF:0>[[a]]<@ENDIF>` | `a` が動く（出力は消える）。テンプレートとチャンクでは動かない | `order/branch-in-content` |
| 2 | `<@IF:03-1234-5678>`・`<@IF:090-1234-5678>` | 引き算として計算し、前は偽、後ろは真 | `condition-value/phone-and-date` |
| 3 | `<@IF:1>2>T<@ENDIF>` | `2>T` | `condition-value/greater-than` |
| 4 | `<@IF:false>`・`<@IF:0.0>`・`<@IF:a=b>` | 真 | `condition-value/text` |
| 5 | `a[!b] [done!] [!s!]` | `a` と `s` の出力だけ（間の文字が消える） | `uncached/bang-brackets-rewritten` |
| 6 | `if (a[!b]) {}` | `if (a[[b]) {}` | `uncached/bang-bracket-unpaired` |
| 7 | `n=[[1,2],[3]];`・`{"a":{{"b":1}}}` | `n=;`・`{"a":}` | `undefined-literal/not-a-tag` |
| 8 | `{{ msg }} {{c }}` | どちらも文字のまま（`{{c }}` だけなら展開する） | `undefined-literal/space-close-side-effect` |
| 9 | `[[ a]]`（`[* a *]`・`[( a )]` は読む） | 空 | `params/name-with-space` |
| 10 | `` [[a?&x=`1`, &y=`2`]] `` | `x` が `` 1`, &y=`2 ``、`y` は無い | `params/comma-after-backtick` |
| 11 | 項目・設定・チャンクの値にバッククォート | 書いた場所と種類で、区切りになったりならなかったりする | `params/value-with-backtick-*` |
| 12 | `` [[a?&v=`[!b!]`]] ``・`` [!a?&v=`[[b]]`!] `` | 内側はキャッシュを作ったときの値で固定 | `uncached/uncached-param-in-cached`・`cached-param-in-uncached` |
| 13 | `[[a:trim]]`・`[*x:trim*]` の値の中の `[!b!]` | 固定される（修飾子が無ければ毎回動く） | `uncached/uncached-in-modified-value` |
| 14 | `{{nochunk?&x=`[[a]]`}}` | `a` が動く（無いスニペットの引数は動かない） | `order/missing-chunk-param-runs` |
| 15 | `[[a?&A]] {{c?&x=`[[a?&B]]`}}` | B が先に動く | `order/chunk-param-before-document` |
| 16 | `[[a]] [[a]]` | `a` は 2 回動き、両方に 1 回めの結果 | `order/same-tag-twice` |
| 17 | チャンクの中の `[+x+]` と本文の `[+x+]` | 同じページで違う値になりうる | `placeholder-timing/chunk-takes-value-at-merge` |
| 18 | `[(nosetting:ifempty=`x`)]`・`[+noph:ifempty=`x`+]` | 空（項目とチャンクは `x`） | `undefined-literal/undefined-modifier` |
| 19 | `[[a?&x=`1`]]` のあるページ | 引数を読むたびに `OnParseDocument` が発火する | `parse-event/params` |
| 20 | バッククォートの入れ子が 20 段を超える引数 | 処理を打ち切る（未確認） | — |

## 未確認のこと

- `[[@include:]]`、`@` バインディングの値、`[*項目@…*]` の `@数字` のほかの指定
- スニペットの名前の大文字と小文字、プロパティの既定値と引数の合成
- POST・プレビューなど、ページキャッシュを使わない要求
