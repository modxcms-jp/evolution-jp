# 修飾子の実装と PHP からの使い方

修飾子（`[*content:strip_tags:limit(100)*]` の `:strip_tags` など）の実装の分け方と、PHP から使う `evo()->filter()` の決まり。タグとしての書き方・解析の順・サイトで足す修飾子の置き場所は `assets/docs/template-system.md` の「要素種別」を参照する。

## 責務の分け方

| クラス | ファイル | 受け持つこと |
| --- | --- | --- |
| `ModifierSyntax` | `manager/includes/modifier_syntax.class.inc.php` | 修飾子の文字列を、名前と引数の組に分ける。`$modx` に触れない |
| `ModifierState` | 同上 | 修飾子を当てる間の処理状態（元の値・積んだ条件・値のタグを解析するか など） |
| `MODIFIERS` | `manager/includes/extenders/ex_modifiers.php` と分類ごとのトレイト | 実行。タグと PHP のどちらも、振り分けは `runModifier()` を通る。PHP から 2 個の引数か配列を渡す形だけは、文字列の引数を切り出さない `runWithArguments()` を通る |
| `FilterChain` | `manager/includes/filter_chain.class.inc.php` | PHP のメソッドチェーン。修飾子の実装は持たない |

## PHP での使い方

```php
$summary = evo()->filter($content)->stripTags()->limit(100, '…')->get();

// 条件
$label = evo()->filter($price)->gt(1000)->then('高い')->else('安い')->get();
if (evo()->filter($type)->in(['news', 'blog'])->get() === '1') { … }

// 文書の項目（値は文書の id）
$title = evo()->filter($id)->pagetitle()->get();

// 記号の修飾子、get・apply と重なる名前、変数に入れた名前
evo()->filter($n)->apply('%', 2)->then('偶数')->else('奇数')->get();
```

- `get()` が結果を返す。`echo` や文字列の連結では、`get()` を省ける
- 修飾子は、呼んだその場で当たる。チェーンは不変で、呼ぶたびに新しいチェーンを返す。途中のチェーンを変数に取り、2 つに分けて使ってもよい
- `filter()` に渡す値は文字列にする。null は空。配列も空とみなす（`?b[]=x` のようなリクエストの値で止めないため。タグの扱いと同じ）
- 結果は、修飾子を 1 つ当てるたびに文字列にする（`tobool()` の真は `'1'`、偽は空）。`json_decode` の配列・オブジェクトだけはそのままで、`get()` で受け取る

### filter() と applyFilter() の使い分け

| | `evo()->filter($value)->…` | `evo()->applyFilter($value, 'strip_tags:limit(100)')` |
| --- | --- | --- |
| 値・引数・名前の中のタグ | 解析しない | 解析する（スニペットも動く） |
| 使う場面 | 利用者の入力を含む値 | サイトの作り手が書いた値で、タグの展開が要るとき |
| 知らない名前 | 例外 | ログを残して値を返す |

`filter()` でも、独自の修飾子が自分で `parseDocumentSource()` などを呼べば、その中のタグは展開される。

### 名前

次の順に探す。大文字と小文字は区別しない。

1. 名前が一致する組み込み（`strip_tags`）
2. 独自の修飾子（DB のスニペット・`assets/modifiers/` のファイル・`addFilter()`・`[+value+]` を含むチャンク）
3. `_` を無視すると一致する組み込み（`stripTags` → `strip_tags`、`isNotEmpty` → `isnotempty`）

- 独自の修飾子は、小文字の名前で登録する。探す前に名前を小文字にするので、`addFilter()`・チャンク・ファイルの名前に大文字があると見つからない（DB のスニペットだけは、DB が大文字と小文字を区別せずに探すので見つかる）。タグと同じ。`_` を省けるのは組み込みだけで、`my_filter` は `myFilter()` では呼べない
- 見つかった名前と同じ独自の修飾子があれば、組み込みより先に動く（タグと同じ）
- `id()` と、その省略形の数字だけの名前は使えない。読む項目をタグの名前（`[*pagetitle:id(5)*]` の `pagetitle`）で決める修飾子なので、`evo()->filter(5)->pagetitle()` と書く
- `apply()` の名前に、利用者の入力を渡さない。サイトのどのスニペットでも呼べる

### 引数

引数は 0 個か 1 個で、タグの引数と同じ文字列として渡る（null は空の文字列）。1 個の文字列は、タグと同じく読む。`limit('5+…')`・`replace('a,b')`・`in('a,b')` も使える。

次の組み込みだけは、文字列から切り出さない形も受ける。値に `,` や `+` が入っても区切りとみなさない。

| 書き方 | 別名 |
| --- | --- |
| `limit($length, $suffix)` | `trim_to` |
| `substr($start, $length)` | |
| `replace($search, $replace)` | `str_replace` |
| `preg_replace($pattern, $replace)` | `regex_replace` |
| `in([...])` | `in_array`・`inarray` |
| `select(['値' => '結果'])` | `switch` |

- 配列の中の値も文字列にしてから比べる（`in([0])` は `'abc'` に当たらない）。`replace()` の検索と置換には、配列を渡せない
- 同じ名前の独自の修飾子が動くときは、この形を受けない
- `nl2br(false)`・`base64_decode(false)` の `false` は、タグの `false` という文字と同じ意味になる
- `math`・`calc` の式は、数・`+-*/%().`・空白と、値を差し込む記号（`?`・`%s`・`{value}`・`[+value+]`・`[+output+]`）だけを受ける。式は `eval` で計算するため。負の値は `(-5)` の形で差し込む
- `then`・`else`・`tpl`・`eachtpl`・`ifnotempty` の引数では、`%s`・`{value}`・`[+value+]`・`[+output+]` が値に置き換わる。これはタグの展開ではないので、`filter()` でも働く。置き換えは 1 回だけで、差し込んだ値の中の `%s` などはそのまま残る（タグでも同じ）。タグの `ifnotempty` だけは `evo()->parseText()` で差し込み、`[+value:ucase+]` のように修飾子を付けた記号も読む

### 条件

`is`・`gt`・`in` などの条件の修飾子で終わったチェーンは、`'1'` か `'0'` を返す。`and()`・`or()` のつなぎ方と、`then()`・`else()`・`show()` の働きは、タグと同じ（`assets/docs/template-system.md` の「要素種別」の、条件の修飾子の項目）。`show()` が返す元の値は、`filter()` に渡した値。

条件で終わったかは、最後の修飾子が条件を積んだか（`addCondition()` を通ったか）で見る。独自の修飾子が `$this->condition` に自分で積んだときは、タグと同じく、条件で終わったものとして扱わない。

### 例外

| 例外 | 投げるとき |
| --- | --- |
| `BadMethodCallException` | 知らない名前、`id` と数字だけの名前 |
| `InvalidArgumentException` | 受けない形の引数、文字列にできないオブジェクト、`math` の式に使えない文字 |
| `LogicException` | 配列・オブジェクトになった値（`json_decode` の結果）に続けて修飾子を当てた、または文字列にしようとした |
| `ParseError` | `math`・`calc` の式が正しくない（`?+` など） |
| `DivisionByZeroError` | `math`・`calc` の式で 0 で割った（`/` と `%`。どの PHP の版でも同じ） |

`BadMethodCallException` と `InvalidArgumentException` は `LogicException` の子なので、分けて捕まえるときは先に書く。`ParseError` と `DivisionByZeroError` は `Exception` ではなく `Error` の子。独自の修飾子が投げた例外はそのまま届く。独自の修飾子の中で PHP の通知が出たときは、システムログに残す。非推奨（`E_DEPRECATED`）と NOTICE なら結果をそのまま使い、WARNING 以上なら空文字にする（タグでも同じ）。捕まえたあとも、元のチェーンとページのタグの解析は続けて使える。

タグの `math`・`calc` は、式の誤りでも例外を投げず、結果を空にして、システムログに警告（`source` は `Modifier Execution Error`）を残す。

`readfile`・`is_file` などのファイル系の修飾子は、許さないファイルのとき `exit` で止まることがある。利用者の入力を値やパスとして渡さない。

### 出力のエスケープ

`filter()` の結果はエスケープされていない。

- ページの解析に戻らない場所（モジュールの画面、`exit` する前の出力など）の HTML に出すときは、最後に `hsc()` を当てる
- スニペットの戻り値・プレースホルダー・チャンクに入れる値など、あとでページの解析に戻る場所に出すときは、結果を `hsc_for_tpl()`（`manager/includes/helpers.php`）に通す（`hsc_for_tpl(evo()->filter($input)->limit(100)->get())`）。最後の修飾子に `esc()` を当てても同じで、こちらは `` ` `` も文字参照にする。`hsc()` ではタグの記号が残り、値に入っていたタグが展開される
- HTML を足す修飾子（`tpl`・`then`・`nl2br` など）を使うときは、結果に通すと足した HTML まで文字になるので、値を先に通す（`evo()->filter(hsc_for_tpl($input))->tpl('<b>%s</b>')->get()`）
- `setvar`・`csstohead`・`htmltohead`・`htmltobottom`・`jstohead`・`jstobottom` は、値をページへ渡す。渡した値のタグは、あとのページの解析で展開されうるので、利用者の入力は、渡す前に `hsc_for_tpl()` に通す

## 組み込みの修飾子を足す

1. 分類のトレイト（`manager/includes/traits/modifiers.<分類>.trait.php`。分類は `assets/docs/architecture.md` の「修飾子のファイル」）の `switch` に `case` を足す
2. `MODIFIERS::BUILTIN` に、名前と分類のメソッドを足す。片方だけだと、回帰テスト `filter-api.json` の `builtin-table` が失敗する
3. 当てはまるものがあれば、次も足す

| 修飾子の種類 | 足す場所 |
| --- | --- |
| ページの外を書き換える（返す値は空） | `MODIFIERS::PHX_UNCACHEABLE_MODIFIERS`（`parsePhx()` が結果を覚えない一覧） |
| 条件を積む | `addCondition()` を通す。タグで終わったとき `1`・`0` にする一覧は、コンストラクターの `condModifiers` |
| 空の値でも動かす | `isEmpty()` の一覧（条件の一覧の名前は入っている） |
| 2 個の引数や配列を PHP から受ける | `MODIFIERS::CHAIN_ARGUMENTS` と `runWithArguments()` |

- 値を解析してから加工するときは、`parseDocumentSource()` を直接呼ばず `expandValueTags()` を使う。値や引数を `evo()->parseText()` に渡すときは、`$this->parseValueTags` が偽のときに `insertValue()` か `strtr()` で差し込む（例: `ifnotempty`・`googlemap`）。値をファイルのパスとして読む部品には、読まない指定を渡す（例: `datagrid` の `readFile`）。忘れると、`filter()` に渡した利用者の入力で、タグが展開されたりファイルが読まれたりする
- 出力は回帰テスト（`assets/docs/testing.md` の「タグの展開の回帰テスト（HTTP と DB）」）の `modifier-builtin.json` に足す
