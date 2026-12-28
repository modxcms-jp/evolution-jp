# ExecPlan: 修飾子の処理の分割と PHP API `evo()->filter()`

## Purpose / Big Picture

テンプレートのタグで使っている修飾子（`[*content:strip_tags:limit(100)*]` の `:strip_tags` などの値の加工）を、PHP からも `evo()->filter($content)->stripTags()->limit(100)->get()` とつなげて使えるようにする。タグと PHP が同じ実装を使い、既存のサイトの出力は変えない。

## Progress

- [x] (2026-12-28) 調査・設計・計画の作成
- [x] (2026-12-28) M1: 組み込みの修飾子の今の出力を回帰テストに記録した（73 ケース。既存の不具合は #2464）
- [x] (2026-12-28) M2: 構文の解析（`ModifierSyntax`）と処理状態（`ModifierState`・`withState()`）を分けた
- [x] (2026-12-28) M3: 組み込みの名前の表（`MODIFIERS::BUILTIN`）を作り、処理を 7 つのトレイトに分けた
- [x] (2026-12-28) M4: `evo()->filter()`（`FilterChain`）と文書（`assets/docs/modifiers.md`）を追加した

## Surprises & Discoveries

- 独自の修飾子は `MODIFIERS::executeEvalCode()` の中で `eval` される。クラスの中で動くので、`$this` と、private の `evo()->filter->substr()`・`strlen()` が使える（`manager/includes/extenders/modifiers/mdf_summary.inc.php` が使っている）。実行部分を別のクラスへ移すと壊れる。
- `phxFilter()` は、入れ子のときだけ処理状態を控えて戻す。入れ子かどうかは `filterTrail` の深さで決まる。PHP のチェーンがここに名前を積まないと、チェーンの中で解析されたタグが、自分をいちばん外側とみなして状態を上書きする。
- タグを解析する所は、値・引数・修飾子の名前のほかにもある。`summary`・`addbreak` は値を再び解析する。`ifnotempty`・`googlemap` は `DocumentParser::parseText()` を通り、引数の `[+value:ucase+]` で値のタグが展開され、先頭が `@` の引数はバインド（`@FILE` など、外から値を読む書き方）になる。
- `parsePhx()` は、修飾子の列の結果を 1 リクエストの間覚える。タグを解析するかどうかで結果が変わるので、PHP の呼び出しとは共有できない。
- 組み込みの修飾子は `getValueFromPreset()` の `switch` にだけ書かれ、名前の一覧が無い。`isgte` は、条件の名前の一覧（`condModifiers`）から漏れている。
- `summary`・`wordwrap`・`getimage` は、同名の部品（`extenders/modifiers/mdf_*.inc.php`）が先に見つかるので、タグからは `switch` の `case` に届かない。`smart_desc`・`smart_description` は届く。
- `getValueFromPreset()` の `url_decode` は、存在しない PHP の関数を呼ぶ。`urldecode` とは `_` の有無だけが違う。
- `.github/validation/tag-regression/modifier.json` は構文・条件・入れ子が中心で、組み込みの大半は記録が無い。
- M4: `esc` 修飾子は `[`・`]` だけを文字参照にし、`{`・`}` を残す。値に `{{チャンク}}` があると、`:esc` を当ててもページの解析で展開される。文書では `hsc_for_tpl()` を案内した。#2473 で `{`・`}` も文字参照にした。

## Decision Log

- 2026-12-28 / Claude（計画を本人が承認）: 実行は `MODIFIERS` に残し、構文の解析だけを別のクラスにする。独自の修飾子が `$this` を使えることを保つため。修飾子ごとにクラスを作る案は、ファイルと抽象が増えるだけなので採らない。
- 2026-12-28 / 同: `FilterChain` は不変（メソッドが複製を返す）にする。途中のチェーンを 2 つに分けても干渉しない。
- 2026-12-28 / 同: PHP の値・引数・名前はタグとして解析しない。利用者の入力を渡しても、スニペットなどが動かないようにするため。展開が要るときは `applyFilter()` を使う。
- 2026-12-28 / 同: PHP から未知の名前を呼んだら `BadMethodCallException`。綴りの誤りに気づけるようにする。タグは今までどおり、ログを残して値を返す。
- 2026-12-28 / 同: 配列を `filter()` に渡したら空の文字列とみなす。`?b[]=x` のようなリクエストで 500 にしないためで、タグの扱い（`assets/docs/template-system.md` の「修飾子と配列の値」）とそろえる。
- 2026-12-28 / 同: 既存の public なメソッドとプロパティはすべて残す。
- 2026-12-28 / Claude（M1 の自己レビューを受けて）: 名前の照合は完全一致（小文字にしたもの）を先にする。`_` を除いた名前が重なる `urldecode`・`url_decode` は `urldecode` に当てる。
- 2026-12-28 / 同: チェーンが条件で終わったかは、名前の一覧ではなく「直前の修飾子が条件を積んだか」で見る。一覧から漏れている `isGte()` も `'1'`・`'0'` になる。
- 2026-12-28 / 同: `id` は、読む項目をタグの名前（`[*pagetitle:id(5)*]` の `pagetitle`）で決めるので、名前の無い PHP のチェーンでは使えないものとし、例外にする。PHP では `filter(5)->pagetitle()` と書く。
- 2026-12-28 / 本人: マージを待たずに M4 まで進め、前の段階のブランチを base にした PR を 4 本積む。main へのマージはしない。
- 2026-12-28 / 本人: M1 で見つけた既存の不具合は、今の出力のまま記録し、別の Issue にする。
- 2026-12-28 / Claude（M3 の自己レビューを受けて）: 名前は「完全一致の組み込み → 独自の修飾子 → `_` を無視した組み込み」の順に解決する。独自の `striptags` も呼べるようにするため。PHP の `url_decode()` は `urldecode` に当てる（タグの `:url_decode` は #2464 で直す）。
- 2026-12-28 / 同: 複数の引数と配列は、組み込みだけが受ける。同じ名前の独自の修飾子が動くときは、受け取り側が文字列を前提にしているので `InvalidArgumentException` にする。
- 2026-12-28 / 同: `in([...])`・`select([...])` の値は文字列にしてから比べる。PHP の版で結果が変わらないようにするため。`nl2br(false)`・`base64Decode(false)` の `false` は、タグの `false` と同じ意味にする。
- 2026-12-28 / 同: `json_decode` の結果（配列・オブジェクト）は `get()` で受け取る。さらに修飾子を続けたら `LogicException`。
- 2026-12-28 / 同: `getValueFromPHP()` の出力バッファは、例外のときも片付ける。PHP の呼び出し元は例外を捕まえて続けられるため。
- 2026-12-28 / Claude（M4 の自己レビューを受けて）: PHP のチェーンでは、値の差し込みは 1 回だけにし（値の中の `%s` などを置き換えない）、`math` の負の値は括弧つきで差し込み、`datagrid` は値をファイルのパスとして読まない。利用者の入力を渡せる API にするため。タグの側の同じ動きは、出力が変わるので変えない。

## Outcomes & Retrospective

2026-12-28 に完了した。PR は 4 本（#2465・#2466・#2468・#2470）で、Issue #2461 は閉じた。途中で見つけた `:esc` の漏れは、#2473（PR #2474）で直した。

- できたこと: `evo()->filter($value)->stripTags()->limit(100)->get()` のように、組み込みと独自の修飾子を PHP からつなげて使える。タグと PHP は同じ実装で動く。渡した値と引数のタグは解析しない。
- 構成: 構文の解析は `ModifierSyntax`、処理状態は `ModifierState`、実行は `MODIFIERS` と 7 つのトレイトに分かれ、組み込みの 266 個の名前は `BUILTIN` の表で引ける。
- タグの出力は、記録した範囲で変えていない。例外は、`:templatename` に小数の形の文字列を渡したときと、#2473 の `:esc`。回帰テストは PHP 8.4 + MariaDB 11 と PHP 7.4 + MySQL 5.7 で 330 件とも通った。
- 配布 zip は約 12 KB 増えた。修飾子の速さは変わらない。
- 残り: 前からある不具合は #2464 にまとめた。タグ側の `math` の `eval` と、ファイル系の修飾子の `exit()` は範囲外のまま。
- 学び: 値を安全に渡せるかは、タグの解析を止めるだけでは足りなかった。値をファイルのパスとして読む `datagrid` と、差し込んだ値の中の記号をもう一度置き換える `tpl`・`then` は、自己レビューで見つかった。組み込みを足すときの注意は `assets/docs/modifiers.md` に書いた。

## Context and Orientation

用語: 「チャンク」は再利用する HTML の断片（`{{名前}}`）、「スニペット」は DB に置く PHP のコード（`[[名前]]`）、「プレースホルダー」は値の差し込み口（`[+名前+]`）。「条件の修飾子」は `:is`・`:gt` など真偽を積むもので、`:then`・`:else`・`:show` がその結果を使う。

タグの修飾子は、`manager/includes/traits/document.parser.tag-parse.trait.php` の `applyFilter()` から `manager/includes/extenders/ex_modifiers.php` の `MODIFIERS::phxFilter()` に入る。`mergeInlineFilter()` だけは `phxFilter()` を直接呼ぶ。その先は次の順に動く。

1. `phxFilter()`: 状態を控え、値のタグを `parseDocumentSource()` で展開する
2. `splitEachModifiers()`: 修飾子の列を、名前（`cmd`）と引数（`opt`）の組に分け、引数のタグを展開する
3. `parsePhx()`: 覚えた結果を探し、無ければ組を順に `Filter()` へ渡す。最後が条件の修飾子なら `then=1`・`else=0` を足す
4. `Filter()`: DB・ファイルのスニペット → チャンク → 組み込み（`getValueFromPreset()`）の順に探して当てる

処理状態は `MODIFIERS` のプロパティにある（`srcValue`: `:show` が返す元の値、`condition`: 積んだ条件、`conditionUsed`: 条件を使い終えたか、`vars`: スニペットが書き換えられる参照）。インスタンスは `$modx->filter` の 1 つだけ。

`evo()->filter`（プロパティ）と `evo()->filter()`（メソッド）は、PHP では別のものとして共存できる。動作要件は PHP 7.4〜8.5 なので、`match`・名前付き引数・union 型は使わない。

## Plan of Work

責務は次の 4 つに分ける。

- `ModifierSyntax`（新規 `manager/includes/modifier_syntax.class.inc.php`）: 修飾子の文字列を組の配列にする。引数の外に書いたタグの展開と、その回数の上限（`maxParserPasses`）はコンストラクターで受け取り、`$modx` に触れない。#2074 で構文側だけを差し替えるときの境目にもなる。
- `ModifierState`（同じファイルに置く小さな値のクラス）: 上の処理状態と、値のタグを解析してよいかを表す `parseValueTags`（既定は真）。
- `MODIFIERS`（場所と名前はそのまま）: 実行。振り分けを `runModifier($key, $value, $cmd, $opt)` の 1 か所にまとめ、タグと PHP の両方が呼ぶ。
- `FilterChain`（新規 `manager/includes/filter_chain.class.inc.php`）: PHP のメソッドチェーン。修飾子の実装は持たない。

処理状態は `withState(ModifierState $state, callable $fn)` で入れ替え、`finally` で外側の値に戻す。`phxFilter()` とチェーンの両方が使う。控えは深さによらず行い、引数用の `placeholders` を空にするかどうかだけを「タグとしていちばん外側か」で決める。

影響するのは、`parseDocumentSource()` の中の修飾子の適用だけ。`executeParser()`・`prepareResponse()`・`postProcess()` と、ページキャッシュの形式・無効化の条件は変えない。

先に今の出力を記録し（M1）、出力を変えない組み替え（M2・M3）をしてから、API を足す（M4）。マイルストーンごとに PR を 1 本出し、それだけで main に入れられる形にする。

## Concrete Steps

検証環境の起動と後片付けは `adaptive-validation-runner` スキルに従う。どのマイルストーンでも、最後に次を流して全件が通ることを確かめる。

    node .github/validation/tag-regression.js

### M1: 今の出力を記録する

編集: `.github/validation/tag-regression/modifier-builtin.json`（新規。名前の接頭辞は `tagreg_mb_`）、`assets/docs/testing.md`（フィクスチャの一覧に 1 行）。

`getValueFromPreset()` の各 `case` を、別名も含めて 1 つ以上のケースで使う。空の値・引数なし・日本語の値を入れる。独自の修飾子は、DB のスニペット、スニペットの中で `addFilter()` したもの、`[+value+]` を含むチャンク、`$this` と `$modx->filter->strlen()` を使うスニペット、`$this->condition[]` に積むスニペットを入れる。乱数・今の時刻・拡張の版で結果が変わるもの（`shuffle`・`money_format`）と、`exit` に入る書き方は入れない。

    node .github/validation/tag-regression.js --filter=modifier-builtin --update
    git diff .github/validation/tag-regression/

期待: 新しいファイルに `expect` が書き込まれ、`modifier.json` などは変わらない。書き込まれた値を読んで確かめる。`assets/modifiers/` のファイルはフィクスチャで置けないので、検証環境に `mdf_test.inc.php` を置いて手で確かめ、結果を PR に書く。

### M2: 構文の解析と処理状態を分ける

編集: `manager/includes/modifier_syntax.class.inc.php`（新規）、`manager/includes/extenders/ex_modifiers.php`、`tests/Unit/ModifierSyntaxTest.php`（新規）、`tests/bootstrap.php`。

`splitEachModifiers()` の分割のループと、`findClosure()`・`isTagNameChar()`・`tagLengthAt()`・`bareArgLength()`・`_getDelim()`・`_getOpt()`・`_getRemainModifiers()` を `ModifierSyntax` へ移す。引数の展開（`splitEachModifiers()` の最後のループ）は `MODIFIERS` に残す。public だったメソッドは、同じ名前で委譲する。続けて `ModifierState`・`withState()`・`runModifier()` を入れる。

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit

期待: 両方の版で全件が通る。回帰テストは、フィクスチャを書き換えずに全件が通る。

### M3: 組み込みの一覧と分類

編集: `manager/includes/extenders/ex_modifiers.php`、`manager/includes/traits/modifiers.*.trait.php`（新規。`condition`・`string`・`calc`・`document`・`file`・`user`・`misc`）。

トレイトを使うクラスは、ファイルの読み込みと同時には宣言されない。今の `ex_modifiers.php` はクラスの宣言より前で `new MODIFIERS` しているので、トレイトの `require_once` を先頭に置き、`$this->filter = new MODIFIERS;` をファイルの末尾へ移す。名前の表の定数はクラスの側に置く（トレイトの定数は PHP 8.2 以上）。

名前 → 分類の定数の表を作り、`getValueFromPreset()` は表を引いて分類のメソッドを呼ぶ。`case` の中身は移すだけで書き換えない。表に無い名前は、今の `default` と同じくログを残して値を返す。例外は次の 2 つ。

- `replace`・`limit`・`substr`・`preg_replace`・`in`・`select`（別名を含む）は、引数の文字列を分ける部分と、分けたあとの処理に分ける。処理のほうは M4 で配列の引数からも呼ぶ
- `templatename` の条件は、ほかの DB 操作とそろえて `(int)` にする。`children` は渡し先が `%d` で受け、`getfield` は alias も受けて渡し先でエスケープしているので、変えない

期待: 回帰テストは、フィクスチャを書き換えずに全件が通る。`assets/docs/architecture.md` のファイルの一覧も直す。

### M4: PHP API

編集: `manager/includes/filter_chain.class.inc.php`（新規）、`manager/includes/traits/document.parser.tag-parse.trait.php`（`applyFilter()` の隣に `filter($value)`）、`manager/includes/extenders/ex_modifiers.php`、`manager/includes/extenders/modifiers/mdf_summary.inc.php`・`mdf_addbreak.inc.php`、`.github/validation/tag-regression/filter-api.json`（新規）、`assets/docs/modifiers.md`（新規）、`assets/docs/template-system.md`・`method-index.md`・`architecture.md`・`testing.md`、`AGENTS.md`（ドキュメントマップ）。

仕様は Interfaces and Dependencies のとおり。`ModifierState` に `parseValueTags` を足し、`phxFilter()` は真に戻してから始める（チェーンから呼んだ独自の修飾子が解析したタグでは、今までどおり展開する）。`withState()` は渡した状態を書き換えるので、`FilterChain` は複製を渡す。部品の 2 ファイルは、値の解析を `$this->expandValueTags($value)` に替える（`parseValueTags` が偽なら値をそのまま返す）。`ifnotempty`・`googlemap` は、`parseValueTags` が偽のとき `parseText()` を使わず、`[+value+]` を置き換えるだけにする。独自の修飾子が自分で `parseDocumentSource()` を呼んだときは、今までどおり解析する。文書は `/doc-audit` を通す。

## Validation and Acceptance

M4 の終わりに、`filter-api.json` のスニペットから `evo()->filter()` を呼び、ページの出力で次を確かめる。

- 同じ修飾子の列を、タグと PHP で書いた結果が一致する
- 値と引数に `[[snippet]]`・`{{chunk}}`・`[+key+]` を入れても展開されない。`summary`・`addbreak`・`ifNotEmpty('[+value:ucase+]')` でも同じ。結果は、ページの解析に戻らないように記号を文字参照にして出力する
- `is`・`gt`・`and`・`or`・`then`・`else`・`show` がタグと同じ結果になり、条件で終えた `get()` が `1` か `0` になる
- DB・`addFilter()`・チャンクの独自の修飾子を呼べる
- タグの修飾子のスニペットの中でチェーンを使っても、続く `:show`・`:then` が外側の値と条件で動く。チェーンから呼んだ独自の修飾子がタグを解析しても、チェーンの条件と元の値が残る
- 1 つのチェーンを 2 つに分けた結果と、例外のあとに解析したタグの結果が、互いに影響しない
- 未知の名前は `BadMethodCallException`、対応しない複数の引数と `math` の使えない文字は `InvalidArgumentException` になる

M2〜M4 の PR では、標準の組み合わせと PHP 7.4・MySQL 5.7 の両方で回帰テストの全件が通ること、修飾子の多いページの生成時間が前後で目立って増えないこと、配布 zip（`.github/scripts/build-release-zip.sh`。基準 1.9 MiB）の差を確かめ、PR に書く。

実装と検証が終わったら、まずそのことを伝え、本人の確認を得てから `.agent/PLANS.md` の「完了処理プロトコル」に従ってアーカイブする。

## Idempotence and Recovery

DB の構造と設定は変えないので、どのマイルストーンも、PR を戻せば元に戻る。回帰テストは、流したあとに入れたデータを消す。途中で止まったときは `node .github/validation/tag-regression.js --clean` で消してから流し直す。M2・M3 で出力が変わったときは、`--update` で合わせず、コードを直す。

## Artifacts and Notes

- Issue: #2461
- 関連: #2074（タグのパーサーの刷新。この計画には含まない）、#2180・#2211・#2228・#2234・#2235（修飾子の過去の修正）
- 範囲外: タグ側の `math` の計算の置き換え、ファイル系の修飾子の `exit()` の見直し、`addFilter()` でのクロージャの登録、1.3.x への取り込み
- ブランチ（1 段階を 1 PR）: M1 `test/2461-modifier-builtin`（#2465）、M2 `refactor/2461-modifier-syntax`（#2466）、M3 `refactor/2461-modifier-groups`（#2468）、M4 `feat/2461-filter-api`（#2470）。Issue には紐づけない（紐づけると、途中の PR のマージで Issue が閉じるため）

想定するコミット（目的と範囲は各マイルストーンのとおり）:

- M1: `test(parser): 組み込みの修飾子の出力を回帰テストに記録`
- M2: `refactor(parser): 修飾子の構文の解析を実行から分ける`、`refactor(parser): 修飾子の処理状態の控えと復元を 1 か所にまとめる`
- M3: `refactor(parser): 組み込みの修飾子を一覧の表と分類ごとの処理に分ける`、`fix(parser): templatename 修飾子の条件を整数にそろえる`
- M4: `feat(parser): 修飾子を PHP からメソッドチェーンで使える evo()->filter() を追加`、`docs(parser): 修飾子の PHP API の文書を追加`

## Interfaces and Dependencies

外部の依存は足さない。

- `DocumentParser::filter($value): FilterChain`: `loadExtension('MODIFIERS')` のあと、`FilterChain` のファイルを読んで返す。
- `FilterChain::apply($name, ...$args): FilterChain`: 修飾子を 1 つ、その場で当てる。`__call()` も同じ処理に入る。`=`・`%` などの記号、`get` と重なる名前、変数に入れた名前は `apply()` で呼ぶ。
- `FilterChain::get()`・`__toString()`: 結果を返す。数・真偽値・null は文字列にする。`json_decode` の配列とオブジェクトは `get()` でそのまま返す（文字列にはできない）。直前が条件の修飾子なら `'1'` か `'0'`。エスケープはしない。

`[+key+]` の置き換えは `Filter()` に残し、`runModifier()` には入れない。数・真偽値・null を文字列にするのは、タグと同じく修飾子を 1 つ当てるたびに行う（`tobool` のあとの `cat` の結果をそろえるため）。

名前は、小文字にして組み込みの一覧と照合し、無ければ独自の修飾子を探し、それも無ければ `_` を無視して組み込みと照合する（`stripTags` → `strip_tags`、`isNotEmpty` → `isnotempty`）。同じ名前なら、独自のものが組み込みより優先される順は、タグと同じ。

引数は、0 個なら空の文字列、1 個なら文字列にして、タグの引数と同じように渡す。次だけは、複数の引数か配列を受ける: `replace($search, $replace)`・`pregReplace($pattern, $replace)`・`limit($length, $suffix)`・`substr($start, $length)`・`in([...])`・`select([...])`。`math` は、PHP からは数字・`+-*/%().`・空白と、値を差し込む記号だけを受ける。

チェーンは、当てる間だけ `filterTrail` に `filter():名前` を積む。タグの循環の警告にも、この名前が出る。

`setvar`・`cssToHead`・`jsToBottom` などは、値をページへ渡す。渡した値のタグは、あとのページの解析で展開される。

使い分け: 利用者の入力を含む値は `filter()`、タグの展開が要る値は `applyFilter()`。結果を HTML に出すときは `hsc()`、ページの解析に戻る場所に出すときは `hsc_for_tpl()` に通す（`esc()` は `{`・`}` を残すので、`{{チャンク}}` が展開される）。
