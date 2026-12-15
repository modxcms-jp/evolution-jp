# ExecPlan: 要素の引数の既定値を manifest.json に一本化し、default.config.php を廃止してプリセットの重なり方を決める

## Purpose / Big Picture

同梱のスニペット・プラグイン（Ditto・Wayfinder・eForm・TopicPath・WebLogin・QuickManager+・ManagerManager）の引数の既定値を、manifest.json の `default` の 1 か所に寄せる。サイトごとの既定値は、管理画面の「プロパティ」タブの設定値で決める。`configs/default.config.php` は読まなくなり、`&config=…` のプリセット（引数のまとまり）は「配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数」の順で重なるようになる。

これで次のことができるようになる。

- 既定値を直すときに、manifest.json の 1 か所を直せば、プロパティタブの表示と実行時の値の両方が変わる（今はコードの `?? 1` と manifest.json の `default` の 2 か所にある）。
- `&config=breadcrumb` のようなプリセットが、呼び出しに書いた引数に負け、サイトの既定値に勝つ、という決まった順で効く（今はプリセットの PHP が `isset` で自前に判定している）。
- 新しくスニペットを作る人が、既定値をどこに書くかで迷わない（`assets/docs/element-manifest.md` の規約）。
- manifest.json が壊れた要素は、既定値の無い引数で誤った動きをする代わりに、動かずにエラーをログに残す。

用語:

- 要素: スニペット・プラグイン・モジュールなど。種類の名前は `EvoElementTypes` のキー（`snippet`・`plugin`・`module`）。
- 引数: 要素に渡る値。スニペットでは `[[Ditto? &depth=`2`]]` の `depth`。プラグインではイベントの値とプロパティ。
- 配布の既定値: manifest.json の `properties` の `default`。
- サイトの既定値: 管理画面の「プロパティ」タブで、そのサイトが設定した値（DB の `properties` 列の `values`）。
- プリセット: `&config=breadcrumb` のように名前で読む、引数のまとまり。この計画のあとは「値の配列を返す PHP のファイル」（`return ['hideSubMenus' => 1, …];`）。
- 呼び出しの引数（`callParams`）: 呼び出した側が書いた引数だけ。サイトの既定値・配布の既定値・プリセットを含まない。この計画で `event()->callParams` として足す。
- `Props`: スニペット・プラグインのキャッシュ（`snippetCache`・`pluginCache`）の `名前Props`。既定値と設定値を合わせた配列。
- 入口の守り: 同梱の要素の処理のファイル（`snippet.ditto.php` など）の先頭で、既定値を持つ引数 1 つが渡っているかを見て、渡っていなければ止める数行。
- 複製の行: 同梱の要素と同じコードで、`manifest_path` が空の DB の行（1.3 で「複製」して作ったものなど）。

## Progress

- [x] (2026-12-09) ExecPlan を作る（このファイル）
- [x] (2026-12-10) M1: 本体と規約（`callParams`、読めない要素を実行しない、複製の行を結びつけるマイグレーション、規約の文書）
- [x] (2026-12-10) M2: Wayfinder
- [x] (2026-12-10) M3: Ditto
- [x] (2026-12-10) M4: eForm・TopicPath・WebLogin
- [x] (2026-12-10) M5: QuickManager+・ManagerManager（最後の PR で `Closes #2151`）

## Surprises & Discoveries

計画を作るとき（2026-12-09、main の 70c5e2201）に分かったこと。番号は本文から参照する。

1. スニペットの `Props` は、キャッシュのファイル（`temp/cache/snippet.siteCache.idx.php`）から読まれていない。`synccache::_get_snippets()`（`manager/includes/cache_sync.class.php` 614-630）が書き出すが、読む所が無い（`grep -rn "snippet.siteCache"` は書く所だけ）。実行時は `getSettings()`（`document.parser.class.inc.php` 1482）が要求ごとに `setSnippetCache()`（4016-4026）で DB から全部のスニペットを読み、`runtimeValues()` で `Props` を作る。プラグインはファイル（`plugin.siteCache.idx.php`）から読む（`getPluginCache()` 4028-4037）。`assets/docs/cache-mechanism.md` の「要素のプロパティ」はスニペットもファイルから読むように書いていて、今の動きと違う。
2. `Props` に `null` を入れると、`isset()` で見ている所が「無い」と読み違える。`_getSnippetObject()`（4005）は `properties` を持たずに返し、既定値なしで実行される。`getPluginProperties()`（5834）は `setPluginCache()` を呼び、プラグインのコードがキャッシュにあるので `Props` を `''` にして（5843）実行してしまう。`array_key_exists()` で見る形に直す必要がある。
3. `EvoElementProperties::manifest()`（`element_properties.class.inc.php` 744-765）は、manifest.json を読めないとき警告（type 2）を残す。スニペットは 1 の理由で要求ごとに読み直すので、今も壊れたスニペットの警告は要求ごとに 1 件出ている。プラグインはキャッシュを作るときだけ。
4. CI の `element-manifest-lint`（`.github/scripts/element-manifest-lint.php` 309）の自己確認 `runtime-unreadable-manifest` が、読めない manifest.json で「設定値だけの配列」が返ることを確かめている。M1 で `null` に変える。
5. QuickManager+ のクラスのプロパティの既定値（`assets/plugins/qm/qm.inc.php` 16-34）は、20 件のうち 12 件が manifest.json の `default` と違う（`loadtb` `'false'` と `"true"`、`tbwidth` `'600'` と `"90%"`、`editbclass` `'qm_edit'` と `"qm-edit"` など。M5 の表）。manifest.json を読めるときは使われない値なので、今の出力には効いていない（使われるのは manifest.json を読めないときだけ）。
6. ManagerManager のコードの既定値（`mm.inc.php` 35-37 の `$config_chunk = ''`）も manifest.json の `"mm_rules"` と違う。5 と同じく、manifest.json を読めないときだけ効く。
7. Ditto の manifest.json の `config` は `default: "default"`、Wayfinder は `placeholder: "default"`。互換の変更 7（`&config=default` で警告）と合わせると、Ditto は呼ぶたびに警告が出る。どちらも既定値なしに直す（Decision Log の D6）。
8. Wayfinder のプリセットの探し方は 3 通りある（`snippet.wayfinder.php` 30-36）: `configs/<名前>.config.php`、`configs/<名前>`（`&config=breadcrumb.config.php` のようにファイル名で書く）、サイトのルートからのパス（`@FILE` なし）。互換の変更 6 は後ろの 2 つを両方とも止める。
9. Wayfinder の `delim` の manifest.json の `placeholder` は `&raquo;` だが、breadcrumb の実際の既定値（`configs/breadcrumb.config.php` 18）は前後に空白のある `' &raquo; '`。
10. Ditto の README（`assets/snippets/ditto/README.md` 266-285「config・extender を書くとき」）は、config から `$orderBy['parsed'][] = …` で並び順を足せると書いているが、`snippet.ditto.php` 143 が config を読んだあとに `trim($orderBy ?? '')` するので、config で `$orderBy` を配列にすると PHP 8 では `TypeError` で止まる。extender（192 以降に読む）では動く。プリセットを値の配列にすると、この書き方は README から消える。
11. Ditto の `randomize` のクラスは、`isset($randomize)`（160）のときだけ読む。request extender（`extenders/request.extender.inc.php`。192 以降に読む）は URL から `randomize` を上書きできる。`&randomize=`0`` を書いた呼び出しで URL から列の名前を渡すと、今はクラスが読まれていて重み付きの並べ替えが動く。設計の「`!empty($randomize)` で読む」にすると、この組み合わせでクラスが無くなり止まる（D11 で、使う直前に読む形にする）。
12. Ditto の formats は `$tpl`・`$header`・`$footer`・`$noResults`・`$dateSource` を自前で決める（`formats/rss.format.inc.php` 16・71-99、`xml.format.inc.php` 58-86、`json.format.inc.php` 108、`html.format.inc.php` 3-4）。rss は `evo()->event->params['dateSource']` を直接読む。プリセットで値を足すときは `event()->setParam()` も要る（設計どおり）。formats の引数（`copyright`・`abbrLanguage`・`ttl`・`charset`）は manifest.json に宣言が無い。
13. TopicPath の `array_set()`（`topicpath.class.inc.php` 113-116）は、既定値を消すと `explode(',', null)` になり、PHP 8.1 以降で非推奨の知らせが出る。`(string)` を付ける。
14. スニペットを修飾子として呼ぶ経路（`manager/includes/extenders/ex_modifiers.php` の `getValueFromPHP()` 430-457）は `Props` を使わずにコードを動かす。読めない manifest.json の要素もここでは動く。同梱のスニペットは修飾子として使う作りではないので、この計画では触らない。
15. 1.3.1J の同梱のスニペット・プラグインの DB の本体は、DocBlock と `return require …snippet.ditto.php';` などの 1〜数行で、今の `snippet.php`・`plugin.php` とはコメントと空白を除けば同じ（Ditto・eForm・TopicPath・Wayfinder・WebLogin・QM・ManagerManager を `git show release-1.3.1J:…install_base.tpl` で確かめた）。1.3.0J は実装のときに確かめる。
16. Wayfinder の標準のテンプレート（`wayfinder.inc.php` 505-507 の `outerTpl`・`rowTpl`・`startItemTpl`）は、指定が無いときだけでなく、指定したテンプレートが読めないとき（`@FILE` のファイルが無い）の戻り先にもなっている。Ditto の `tplPaginate*` の 6 つ（`snippet.ditto.php` 374-386）は、指定が無いときだけの固定の HTML。どちらも manifest.json は `placeholder`（「標準のテンプレート」「既定のリンク」など）。
17. （M1）15 の続き。1.3.0J と 1.3.1J の `*.install_base.tpl` の違いは eForm・TopicPath のコメントだけで、1.3.0J の複製も今の比べ方で結びつく。1.2.6J とは、Ditto・Wayfinder・TopicPath・DocManager はコメントだけの違いだが、eForm・WebLogin・QM・ManagerManager は本体のコードが違う（eForm は本体で `eform.inc.php` を直接読む、QM は `$qm->jqpath` を書く など）。過去の本体を比べる先に足すと、指紋が PHP の版で変わるトークンの番号を含むので、本体の文字列を持って実行時に指紋にする必要がある。足さず、結びつけの対象を「1.3.0J 以降の同梱のコードと同じ複製」とした（D19）。
18. （M1）読めない要素の `Props` を `null` にすると、`_getSnippetObject()`・`getPluginProperties()`・`runSnippet()` の `isset()`・`??` は「無い」と読み違える。`array_key_exists()` に直した。
19. （M1）規約の文書のうち、M2 以降で入る動き（プリセット・入口の守り・`default.config.php` を読まない）を M1 で書くと、M1 だけの main で事実と違う。M1 から外し、外した文を Artifacts and Notes に控えた（D20）。
20. （M2）`[+delim+]`・`[+home+]` の置き換えを `checkTemplates()` のあとに置くと、`home`・`delim` が TV の候補に入り、breadcrumb で `getTVList()` の SELECT が増える。テンプレートを読んだ直後（`findTemplateVars()` の前）で置き換える形にした。区切りは、テンプレートに `[+delim+]` か `[+home+]` があるときだけ 1 回読む（普通のメニューで `OnCallChunk` を増やさない）。
21. （M2）`[+delim+]`・`[+home+]` が breadcrumb 以外でも置き換わる（D7）のは、既存のサイトの出力が警告なしで変わる互換の変更。`deprecations.md` に独立した項で書いた（互換の変更 13 の隣）。
22. （M3）これまでの Ditto のプリセット（変数への代入）は、呼び出しの引数も上書きしていた。値の配列にしたことで呼び出しの引数が勝つ（重なり方のとおり）。`deprecations.md` の Ditto の項に書いた。
23. （M3）プリセットを読む段が `$dittoID` の組み立てや `language`・`format` の確かめより後にあったため、プリセットに書いた `id` などが効かなかった。置き場所を決めた直後に移した。プリセットの `ditto_base` は警告して無視する。
24. （M3）`random` クラスを `isset($randomize)` のときだけ読むため、request extender で URL から `randomize` を変えると致命的エラーになる不具合が release/1.3.x と main にある。M3 で直る（使う直前に読む）。1.3.x へは #2164 で持っていく。
25. （M3）既定値のある引数をプロパティタブで空にすると空文字が渡り、Ditto の `display` では致命的エラーになる（M2 でも同じ）。空の意味は要素全体の決まりなので #2165 に分けた。
26. （M4）1.2.6J の eForm の本体は `snippet.eform.php` を通らず、`eform.inc.php` を読んで `eForm()` を直接呼ぶ。名前を変えた 1.2 系の複製は結びつかない（D19）ので、守りを `snippet.eform.php` に置くと既定値なしで動いてしまう（PHP 8 はエラー、7.4 はテキストのメールが HTML になるなど黙って変わる）。守りを関数の中へ移した（D22）。TopicPath の 1.2.6J の本体はクラスの守りを通る。WebLogin の 1.2.6J の本体は M4 の前から致命的エラー。M5 でも 1.2 の本体が守りを通るかを確かめる。
27. （M5）1.2 系の複製は、本体の `@internal @properties` の古い形式のプロパティを持ったまま残る。`decode()` がそれを `definitions` の `default` にするので、守りに使う引数を宣言している要素の複製は守りを通って動き続ける。1.2.6J の宣言: QM（`tbwidth` を含む 20 件）・MM（`config_chunk`）・TopicPath（`theme`）は通る。eForm（`sendAsText` だけ）・Ditto（無し）・Wayfinder（無し）・WebLogin（`expireTime` なし）は止まる。文書はこの区別で書き分けた。
28. （M5）QM の `if (!$params)`（「インストールし直してください」に置き換える）は、`plugin.php` も 1.2.6J の本体も `event()->params['version']` を書くので働かない死んだコードだった。M5 より前は、properties の無い行がクラスの既定値（manifest.json と違う値）で黙って動いていた。D13 の前提はこれに置き換わる。`init()` の版の確かめ（「アップデートしてください」）と、呼び出しの無い `Qm::conf()` も同じく実際には働かないが、M5 の範囲外として残した。

## Decision Log

- 2026-12-09 / 本人（Issue のコメントの設計）: 配布の既定値は manifest.json の `default`、サイトの既定値はプロパティタブの設定値。要素のコードに既定値を書かない（スニペット・プラグイン・モジュール共通）。`configs/default.config.php` は非推奨の期間なしで廃止し、残っていればログで知らせる。重なり方は「配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数」。manifest.json を読めない要素（`manifest_path` があるのに読めない）は実行しない（スニペットは空を返し、プラグインは飛ばし、モジュールは画面にエラー。ログにエラー（type 3）を 1 回の要求につき要素ごとに 1 件）。Ditto の古い名前 14 個は呼び出しに書いたものだけ引き継ぐ。コードが同梱のものと同じで `manifest_path` が空の行は、マイグレーションで `manifest_path` を付けて結びつけ、設定値は `carryOverValues()` で引き継ぐ。互換の変更（下の表の 1〜8・12・13）はすべて進め、どれもログで知らせ、`assets/docs/deprecations.md` に移し方を書く。
- 2026-12-09 / 本人（同）: 本体の変更は `event()->callParams` を足すことだけ。プリセットは値の配列を返す PHP（JSON は採らない）。manifest.json にプリセットの宣言は足さない。`@FILE サイトのルートからのパス` は残す（`.php` だけ）。Wayfinder の `@CHUNK` は廃止。breadcrumb は値だけにし、`[+home+]`・`[+delim+]` の置き換えを Wayfinder の機能として `wayfinder.inc.php` へ移し、`breadcrumb.class.inc.php`（`WFBC`）は消す。出力の差が埋まらなければ、プリセットの配列に後処理のクロージャを許す案に切り替える（そのときは本人に聞く）。
- 2026-12-09 / Claude / D1 段階と PR: 1 段階を 1 PR にする（5 本、すべて 1.4）。段階ごとのブランチは main（前の段階のマージ後）から作り、Issue に紐づけない（紐づけたブランチの PR は Issue の Development に載り、途中の PR で Issue が閉じるおそれがあるため）。PR の本文は M1〜M4 が `Refs #2151`、M5 が `Closes #2151`。前の段階がマージされていないときは、前の段階のブランチを base にした PR で積む。計画は `refactor/2151-element-arg-defaults`（`gh issue develop` で作り、Issue に紐づけた）にコミットし、M1 のブランチに持ってきて M1 の PR に含める。各 PR は単独で main を壊さない（M1 は同梱の要素のコードを変えないので、M1 だけが入った main でも出力は変わらない）。
- 2026-12-09 / Claude / D2 `callParams` の入れ方:
  - `SystemEvent` に `public $callParams = [];`（`manager/includes/system.event.class.inc.php` 12 の `$params` の隣）。`_resetEventObject()` では消さない（入れた側が戻す）。
  - スニペット: `enterSnippet()`（`document.parser.class.inc.php` 3491）で前の値を `$previous['callParams']` に控えて `[]` にし、`leaveSnippet()`（3503）で戻す。入れるのは `runSnippet()` の 2 つの経路の `evalSnippet()` の直前（3525・3556。値は引数の `$params`）と、`_get_snip_result()` の `getParamsFromString()` のあと・既定値と合わせる前（3745 と 3747 の間）。`getParamsFromString()` の中の `OnParseDocument` のプラグインは、下のプラグインの扱いで入れて戻すので、外側の `[]` は崩れない。
  - 値は書かれたままの文字列（`evalSnippet()` の `'true'`・`'false'` の変換 3241-3250 を通らない）。規約は「キーがあるかを見るために使い、値は `params` か変数から読む」。
  - プラグイン: `invokeEvent()` のプラグインごとの繰り返しの中で、`evalPlugin()`（5791）の直前に前の値を控えて `$extParams` を入れ、直後に戻す。
  - モジュール: `execute_module.processor.php` の `evalModule()` で `[]` を入れる（モジュールの呼び出しに引数は無い）。
  - 入れ子の要素が外側の `event()->params` を消す件（#2155）は直さない。`callParams` は `leaveSnippet()` と `invokeEvent()` が戻すので、入れ子のあとも外側の値が残る。
- 2026-12-09 / Claude / D3 読めない要素を実行しない:
  - `EvoElementProperties::runtimeValues()` の戻り値を `?array` にし、`manifest_error` の状態なら `null` を返す。キャッシュ（`snippetCache`・`pluginCache`）の `名前Props` に `null` が入る（`var_export()` は `NULL` と書く）。
  - 見る所は 4 つ: `runSnippet()` の 2 つの経路、`_get_snip_result()`（`_getSnippetObject()` が `null` を運べるよう `array_key_exists()` にする）、`invokeEvent()`（`getPluginProperties()` も `array_key_exists()` にする。Surprises の 2）、`execute_module.processor.php` 64。
  - ログ: `DocumentParser` に private の `refuseUnreadableElement(string $type, string $name)` を足し、`evo()->logEvent(0, 3, …, 'Element manifest', ['type' => …, 'name' => …])` を、種類と名前の組ごとに 1 回の要求で 1 件だけ残す（同じ処理の中の配列で覚える）。文は「manifest.json を読めないため、〜を実行しませんでした。要素の編集画面の『プロパティ』タブで理由を確かめてください」。読めない理由は管理画面（`inspect()`）が出す。
  - `EvoElementProperties::manifest()` の警告（type 2）はやめる。実行時の type 3 と二重になり、スニペットでは要求ごとに出るため（Surprises の 3）。
  - モジュールは本文の欄にエラーの段落（言語ファイルの文言、`hsc()`）を出し、ヘッダーとフッターは今の断片の扱いのまま。
  - 代わりの案: キャッシュに理由ごと入れる（`['__error' => …]`）。実行時の配列に印のキーが混ざり、スニペットに渡るので採らない。
- 2026-12-09 / Claude / D4 「未指定を表す値」: 引数が渡らないときに変数が未定義にならないよう、`''`・`0`・`false`・`null`・`[]` を `??` で書くのは既定値に数えない（例 `$where ?? ''`、`$includeDocs ?? 0`）。manifest.json にも書かない。意味のある値（`1`・`'all'`・`'menuindex'`・`'Login'`）だけが既定値で、manifest.json の `default` に書き、コードからは消す。`element-manifest.md` の規約に書く。今の値を変えないため、`?? 0` を `?? ''` にそろえることもしない。
- 2026-12-09 / Claude / D5 標準のテンプレート（要確認。下の「決めてほしい点」）: Wayfinder の `outerTpl`・`rowTpl`・`startItemTpl` と、Ditto の `tplPaginate*` の 6 つの HTML は、コードに残し、manifest.json は今の `placeholder` のままにする（引数の 2 種類目とみなす）。理由は、Wayfinder は読めないテンプレートの戻り先にも使う（Surprises の 16）、Ditto の既定の 1 件のテンプレートは言語ファイルの文言でもともとコードにある、テンプレートは要素の版と一緒に変わる部品の中身で、プロパティタブに長い HTML が並ぶと見通しが悪い、の 3 つ。本人が「固定の値は全部 `default`」を選んだら、M2・M3 で `default` に移し、Wayfinder の戻り先は `@FILE` が読めないときにエラーをログに残す形にする。
- 2026-12-09 / Claude / D6 `config` の既定値: Ditto の manifest.json の `config` の `default: "default"` を消し、Wayfinder の `placeholder: "default"` も消す（Surprises の 7）。どちらも「指定があるかが意味を持つ」3 種類目にする。`&config=default` と書いた呼び出しは、どちらのスニペットでも廃止の知らせを出し、プリセットなしで続ける（互換の変更 7 を Ditto にも当てる）。
- 2026-12-09 / Claude / D7 Wayfinder の `delim`・`[+home+]`: `delim` は Wayfinder の引数として manifest.json に `default: " &raquo; "`（前後の空白を含む。Surprises の 9）を書き、breadcrumb のプリセットには入れない（サイトがプロパティタブで変えられるように）。`wayfinder.inc.php` は、テンプレートを読んだあと（`checkTemplates()`）、すべてのテンプレートの `[+delim+]` を `delim`（`fetch()` で読んだもの）に、`outerTpl` の `[+home+]` を「今のリソースがサイトのトップでなければトップへのリンクと `delim`、トップなら空」に置き換える。リンクの作り方は今の breadcrumb（`configs/breadcrumb.config.php` 25-33。`fullLink` で URL の形を選び、文字はメニューのタイトルかページのタイトル）と同じにする。breadcrumb 以外の Wayfinder の呼び出しでも、テンプレートに `[+delim+]`・`[+home+]` を書けば置き換わる。
- 2026-12-09 / Claude / D8 プリセットを読む処理は、Ditto と Wayfinder のそれぞれに置く（本体には置かない）。本体の変更は `callParams` だけ、という本人の決定に合わせる。どちらも 15 行ほどで、形は同じにする: 名前か `@FILE` からパスを決める → 変数の見えない関数（`static function (string $__file) { return include $__file; }`）で読む → 配列でなければエラー（type 3）を残して文を返す → `array_diff_key($preset, event()->callParams)` を `extract()` と `event()->setParam()` で上書きする。3 つ目のスニペットが要るようになったら本体の補助に移す（そのときに Issue を起こす）。代わりの案: `DocumentParser` に `applySnippetPreset()` を足す（本体の変更が増え、本人の決定から外れる）。
- 2026-12-09 / Claude / D9 入口の守りに使う引数（manifest.json に `default` があり、プロパティタブで消せないもの）: Ditto `format`、Wayfinder `sortBy`、eForm `formid`、TopicPath `theme`、WebLogin `expireTime`、QuickManager+ `tbwidth`、ManagerManager `config_chunk`。`array_key_exists('<名前>', (array) event()->params)` が偽なら `evo()->logEvent(0, 3, …)` で「同梱の〜の既定値が渡っていません。`manifest_path` の無い行から同梱のファイルを読んでいるか、`runSnippet()` を通さずに呼んでいます」と残し、スニペットは `''` を返し、プラグインは何もせず戻る。文は 7 つで同じ形にする。同梱のファイルを自作のスニペットから使うときの移し方（`return evo()->runSnippet('Ditto', $params);` で呼ぶ）は `deprecations.md` に書く。
- 2026-12-09 / Claude / D10 複製の行の結びつけ（M1 のマイグレーション）: 対象は `site_snippets`・`site_plugins`・`site_modules` の `manifest_path` が空の行。本体を `'<?php ' . 本体` として `token_get_all()` で読み、コメント・DocBlock・空白・開始タグを除いたトークンの並びを、同じ種類の同梱の manifest.json の `body()` の同じ並びと比べ、同じなら `manifest_path` を入れ、`properties` を `EvoElementProperties::carryOverValues($row['properties'], $manifest->properties())` の結果にする。比べるのは今の同梱の本体だけ（Surprises の 15。1.3.0J の本体が違えば、その並びの sha1 を定数で足す）。名前は比べない（複製は名前が違う）。`version` は変えない。結びつけた行の種類と名前をログに残す（値は入れない）。2 回目は `manifest_path` が空の行が無いので何もしない。
- 2026-12-09 / Claude / D11 Ditto の `randomize`: manifest.json に `default: "0"` を書き、`snippet.ditto.php` 160-162 の `isset($randomize)` でクラスを読む所と 313 の `?? 0` を消す。クラス（`classes/random.class.inc.php`）は、使う直前（439 の `weightedRandom()` の前）に `include_once` する。設計の「`!empty($randomize)` で読む」より、request extender で URL から変えた場合も含めて今と同じに動く（Surprises の 11）。
- 2026-12-09 / Claude / D12 TopicPath の `theme`: `?: 'simple'`（57）を消す。プロパティタブで空にしたときは、今の「設定にないテーマ名」の経路（81-84。警告を残して simple）を通る。出力は今と同じで、警告が 1 件増えるだけ。
- 2026-12-09 / Claude / D13 QuickManager+ の `if (!$params)`（`qm.inc.php` 91-94。ページ全体を「QuickManagerをインストールし直してください。」に置き換える）は、入口の守り（D9）に置き換える。manifest.json を読めないときは本体が飛ばす（D3）ので、ここに来るのは同梱のファイルを別の行から読んだときだけ。ページを置き換えずにログに残す。
- 2026-12-09 / Claude / D14 配布から外すファイル（`assets/snippets/ditto/configs/default.config.php.blank`・`assets/snippets/wayfinder/configs/default.config.php.blank`・`assets/snippets/wayfinder/configs/breadcrumb.class.inc.php`）は、`EvoRetiredFiles::groups()` にグループを足し、その段階のマイグレーションの `removeRetiredFiles()` で消す（`assets/docs/migrations.md` の決まり）。サイトが作った `default.config.php` は消さない。
- 2026-12-09 / Claude / D15 manifest.json の表示の直し: Ditto の `sortBy` に `placeholder`（「createdon（sortDir だけを指定したとき）」。`sortDir` は `list` で `placeholder` を書けない）、`header`・`footer` に `placeholder`（「形式による（html は空）」）。`properties` だけの変更なので `version` は上げない。
- 2026-12-09 / Claude / D16 知らせの出し方: `default.config.php` が残っている、`&config=default`、Wayfinder の `@CHUNK` は `logDeprecated()`（type 2。同じ名前は 1 回の要求に 1 件）。見つからないプリセット・配列を返さないプリセット・入口の守り・読めない manifest.json はエラー（type 3）。Ditto の古い名前は今の `logEvent()`（type 2）のまま、`ignored` に「呼び出しに書いていない古い名前」も入れる。
- 2026-12-09 / Claude / D17 同梱の要素の `version` は上げない。本体のファイル（`snippet.php`・`plugin.php`）は変えず、変えるのは本体が読むファイルと manifest.json の `properties` だけのため（`assets/docs/migrations.md` の「同梱の要素の manifest.json」）。
- 2026-12-10 / 本人 / 決定（計画の「決めてほしい点」）: D5（標準のテンプレートはコードに残し `placeholder` のまま）、D6（Ditto の `&config=default` も警告してプリセットなしで続ける）、Wayfinder の `&config=breadcrumb.config.php`（ファイル名の指定）はエラーにしてログで `&config=breadcrumb` と書くよう案内する（互換の変更 6）、D7（`[+delim+]`・`[+home+]` の置き換えを Wayfinder 全体の機能にする）。どれも計画の案のとおり。
- 2026-12-10 / Claude / D19 複製の結びつけの対象: 1.3.0J 以降の同梱のコードと同じ複製に限る。1.2.x の本体は比べる先に足さない（配布物が膨らむ、プラグインの複製はまれ、結びつかない複製は M4・M5 の入口の守りのログで気づける）。Surprises の 17。
- 2026-12-10 / Claude / D20 規約の文書は、その動きを入れる段階の PR で書く。M1 の文書は 3 種類の規約・`callParams`・読めない manifest.json・結びつけだけ。外した文は Artifacts and Notes の「M2・M3 で戻す文書」。
- 2026-12-10 / Claude / D21 読めない要素のログは本体の `refuseUnreadableElement()`（public）1 か所で組み立て、モジュールの処理からも呼ぶ。修飾子として呼ぶ経路（Surprises の 14）は例外として文書に 1 文で書き、コードは変えない。
- 2026-12-10 / Claude / D22 入口の守りは、DB に入る本体（`snippet.php`）ではなく、本体が読むファイルの関数・クラスに置く。`version` を上げない（D17）ので本体に足した守りは既存のサイトに届かず、結びつけの比べる先も変わるため。1.2 系の本体も通る。eForm は `eForm()` の先頭でログを残し、`eform.inc.php` の先頭は `$params` を空にして戻るだけにする。
- 2026-12-10 / Claude / D23 プラグインの守りはイベントごとに呼ばれるので、ログを「プラグインの名前ごとに 1 回の要求で 1 件」にする控え（`private static $refused`）を QM・MM のクラスに置き、context に `plugin`（`event()->activePlugin`）を入れる。本体の `refuseElement()`（#2153）は manifest.json を読めない・要件を満たさない行を調べて報告するもので、`manifest_path` の無い行に当てると理由を誤るので寄せない。使う所が 3 つになったら、本体に「名前ごとに 1 件」のエラーの補助を置くかを考える。
- 2026-12-09 / Claude / D18 宣言の無い引数は今回触らない: Ditto の formats の引数（Surprises の 12）と extender の引数（`trunc` など）、Ditto の `outerTpl`（`tplOuter` の別名）、eForm の `category`・`keywords`。宣言していない引数はコードが置き場所（規約）。

## Outcomes & Retrospective

- 2026-12-10 M1〜M5 を 5 本の PR（#2156・#2159・#2166・#2167・#2171）で main に入れ、#2151 を閉じた。同梱の 7 つの要素（Ditto・Wayfinder・eForm・TopicPath・WebLogin・QuickManager+・ManagerManager）の引数の既定値は manifest.json だけに置かれ、コードの既定値は消えた。Issue の「整理すること」1〜3（`default.config.php` の廃止、プリセットの重なり方、既定値の規約）は `element-manifest.md`・`deprecations.md` にそろった。
- 比べた結果: 各段階で前の段階と出力を比べ、違いは計画どおりのもの（入口の守り、`&config` の扱い、Ditto の `randomize` の致命的エラーが直ること、Ditto の古い名前の判定）だけだった。PHP 7.4 と 8.4 の両方で同じ。
- 計画で見落としていたこと: 1.2 系の本体の経路（eForm は `eForm()` を直接呼ぶ、複製は古い形式のプロパティを持つ）。守りの置き場所（D22）と文書の書き分け（Surprises の 26・27）で手当てした。次に同じ種類の整理をするときは、計画の段階で、過去の配布の本体（`install_base.tpl`）と `@properties` を要素ごとに読む。
- 別に分けたもの: #2155（入れ子のあとの `params`）、#2157、#2164（1.3.x の Ditto の `randomize`）、#2165（空の値の意味）、#2168（スニペットのキャッシュのファイル）、#2169（修飾子の経路）、#2170（WebLogin の `require_once`）。
- 配布 zip: `git archive` の zip で、main より約 4.4 KiB 増（ほとんどが文書）。

## Context and Orientation

パスはリポジトリのルートからの相対パス。行番号は main の 70c5e2201（2026-12-09）のもの。実装のときは、前の段階のマージで行がずれるので、grep で確かめ直す。

関係する Issue・PR:

- #2075（要素の manifest.json。ExecPlan `.agent/plans/archive/2026-12-16-element-manifest.md`）: プロパティの定義と設定値の作り（`EvoElementProperties`・`runtimeValues()`・`carryOverValues()`・`inspect()`）。
- #2138・PR #2152: 同梱のスニペットの引数を manifest.json の `properties` に宣言した。この計画の突き合わせの表は、その宣言を正にする。
- #2155: 入れ子のスニペット・プラグインのあと、外側の `event()->params` が消える（`evalSnippet()` の `unset($modx->event->params)` 3281、`invokeEvent()` の `_resetEventObject()` 5772）。この計画の範囲外として分け、#2155 で直した（`SystemEvent::saveParams()`・`restoreParams()` で `params` と `callParams` を控えて戻す）。
- #1881: スニペットの引数の宣言。この計画の規約の上に作る。

本体（`manager/includes/document.parser.class.inc.php`）:

- `evalSnippet()`（3229-3301）: `'true'`・`'false'` を真偽に変え（3241-3250）、`event()->params` に入れ（3253）、`extract()` で変数にする。外側の `params`・`callParams` は `enterSnippet()`・`leaveSnippet()` が控えて戻す（#2155）。
- `enterSnippet()`・`leaveSnippet()`（3491-3508）: 今のスニペットの名前などを控えて戻す。
- `runSnippet()`（3510-3559）: キャッシュにあれば `Props` と引数を合わせて動かす（3514-3532）。無ければ DB から読み（3536-3549）、同じく動かす（3551-3558）。
- `_get_snip_result()`（3726-3786）: `[[名前? &…]]` の呼び出し。引数を読み（3745）、`Props` と合わせて（3747-3753）動かす。
- `_getSnippetObject()`（3997-4014）・`setSnippetCache()`（4016-4026。要求ごとに DB から読む。Surprises の 1）。
- `invokeEvent()`（5733-5822）: プラグインごとに、`Props` にイベントの値（`$extParams`）を重ねて（5782-5787）`evalPlugin()`（3187-3221）で動かす。`getPluginProperties()`（5832-5838）・`setPluginCache()`（5840-5870）・`runtimeProperties()`（5877-5881）。
- `parseProperties()`（5888-5928）: 配列ならそのまま、JSON・旧形式の文字列なら読む。

そのほかの本体:

- `manager/includes/system.event.class.inc.php`: `SystemEvent`（`$params` 12、`_resetEventObject()`、`getParam()`・`setParam()`・`param()`）。
- `manager/includes/element_properties.class.inc.php`: `effective()`（262）・`runtimeValues()`（286）・`inspect()`（309）・`resolve()`（322。`manifest_error` の状態は 348）・`carryOverValues()`（202）・`manifest()`（744）。
- `manager/includes/cache_sync.class.php`: `_get_snippets()`（614-630）・`_get_plugins()`（632-650）。
- `manager/processors/module/execute_module.processor.php`: 63-64 で `runtimeValues()`、`evalModule()`（92-）で `event()->params` に入れる。モジュールを動かす所はここだけ（`grep -rn evalModule manager`）。
- `manager/includes/helpers.php`: `logDeprecated()`（1800）、`event()`（1004）。
- `manager/includes/migration_helper.class.inc.php`・`manager/includes/retired_files.class.inc.php`、前の段のマイグレーション `manager/includes/migrations/20261207_170000_element_manifest_properties.php`（`manifest_path` のつなぎ方 95-120 の書き方を写す）。

同梱の要素（突き合わせの表は各マイルストーン）:

- Ditto: `assets/snippets/ditto/`（`snippet.php` → `snippet.ditto.php`。`classes/`・`formats/`・`extenders/`・`configs/`（`default.config.php.blank` と `index.html` だけ。同梱のプリセットは無い）・`README.md`）。
- Wayfinder: `assets/snippets/wayfinder/`（`snippet.php` → `snippet.wayfinder.php`、`wayfinder.inc.php`、`configs/breadcrumb.config.php`・`breadcrumb.class.inc.php`・`default.config.php.blank`）。
- eForm: `assets/snippets/eform/`（`snippet.php` → `snippet.eform.php` → `eform.inc.php`・`eform.functions.inc.php`）。
- TopicPath: `assets/snippets/topicpath/`（`snippet.php`、`topicpath.class.inc.php`、`config/default.php`（テーマの書式。プリセットではない））。
- WebLogin: `assets/snippets/weblogin/`（`snippet.php` → `snippet.weblogin.php`、`weblogin.inc.php`・`weblogin.processor.inc.php`）。
- QuickManager+: `assets/plugins/qm/`（`plugin.php`、`qm.inc.php`、`inc/*.php`）。
- ManagerManager: `assets/plugins/managermanager/`（`plugin.php`、`mm.inc.php`）。

文書: `assets/docs/element-manifest.md`（規約の正本）、`deprecations.md`（「1.4 で消した・変えたもの」と「1.3 で消した・変えたもの」の「同梱のスニペット」の表 346-358）、`cache-mechanism.md`（「要素のプロパティ」）、`events-and-plugins.md`（9 行目のディスパッチ）、`migrations.md`、`assets/snippets/ditto/README.md`（15-26・266-285）。

検証の環境: Docker（`compose.yml`、`.claude/skills/adaptive-validation-runner/` の `references/environment.md`・`upgrade-fixtures.md`）。`<uf>` は `upgrade-fixtures.md` の「環境変数をまとめるラッパー」。PHP 7.4 は `environment.md` の「PHP 7.4（`php:7.4-apache`、Debian 11）」の手順で立てる。メールは mailpit（`http://<アドレス>:8025/`、API は `/api/v1/messages`）。

## Plan of Work

### 互換に関わる変更（本人が進めると決めたもの。番号は Validation と deprecations.md で使う）

| # | 変更 | サイトに起きること | 段階 |
| --- | --- | --- | --- |
| 1 | `configs/default.config.php` を読まない | `$tpl = 'news';` と書いていたサイトで、既定のテンプレートで出る。警告がログに出る | M2・M3 |
| 2 | 変数に代入する古い形のプリセットが動かない | `&config=mynews`（中身が `$display = 5;`）がエラーをログに残して出力を止める | M2・M3 |
| 3 | プリセットがサイトの既定値に勝つ | プロパティタブに `outerTpl` を入れたサイトで、`&config=breadcrumb` のとき breadcrumb の `outerTpl` が使われる | M2・M3 |
| 4 | 見つからないプリセットがエラー | `&config=typo` が今は黙って普通の出力、変更後はエラーで止まる | M2・M3 |
| 5 | Wayfinder の `@CHUNK` の廃止 | チャンクの PHP を実行しない。警告 | M2 |
| 6 | Wayfinder の探し方を 2 つに | `&config=assets/my/wf.php`（`@FILE` なし）と `&config=breadcrumb.config.php`（ファイル名）がエラー。`@FILE assets/my/wf.php`・`&config=breadcrumb` と書く（Surprises の 8） | M2 |
| 7 | `&config=default` | 警告を出し、プリセットなしで続ける（Ditto も。D6） | M2・M3 |
| 8 | `event()->params` と変数の中身が増える | `depth`・`display`・`hideSubMenus` などがいつも渡る。自作の extender やプリセットの `isset($depth)` がいつも真 | M2〜M5 |
| 9 | Ditto の古い名前は呼び出しだけ引き継ぐ | プロパティタブの追加のパラメーターに `startID=5` と入れたサイトで効かなくなる。警告の `ignored` に出る | M3 |
| 10 | 読めない manifest.json の要素を実行しない | Ditto の manifest.json が壊れると Ditto の出力が空になる | M1 |
| 11 | `manifest_path` の無い行から同梱のファイルを読むと止まる | コードを変えた複製や、`require …snippet.ditto.php` を書いた自作のスニペットがエラーで止まる。完全な複製はマイグレーションで動き続ける | M1（結びつけ）・M2〜M5（守り） |
| 12 | `breadcrumb.class.inc.php`（`WFBC`）を消す | 自作のコードが `WFBC` を使っているとエラー | M2 |
| 13 | breadcrumb のホームでの出力 | 自分の `outerTpl` を指定しているサイトで、ホームの出力が変わるかもしれない（M2 で確かめて、変わるなら deprecations.md に書く） | M2 |

### 引数の 3 種類（M1 で `element-manifest.md` に規約として書く）

1. 固定の既定値がある → manifest.json に `default`。コードは `$x` をそのまま読む（`??` を書かない）。
2. ページ・言語・形式・サイトの設定で変わる → manifest.json に `placeholder`（何が使われるかを書く）。コードは `$x ?? 計算した値`（または `isset($x) ? … : …`）。
3. 指定があるかが意味を持つ → manifest.json に `default` も `placeholder` も書かない。コードは `isset($x)`。

加えて、未指定を表す値（`''`・`0`・`false`・`null`・`[]`）を `??` で書くのは既定値に数えない（D4）。manifest.json の無い自作の要素は、DB の `definitions` があればそこ、無ければコードが唯一の置き場所で、`??` に既定値を書いてよい（フォールバックではない）。

### M1: 本体と規約

目標: 本体が「呼び出しの引数」を区別して渡し、読めない manifest.json の要素を動かさない。複製の行を同梱の manifest.json に結びつけ、M2 以降でコードから既定値を消しても複製が動き続けるようにする。同梱の要素のコードは変えないので、出力は main と同じ。

- `callParams` を足す（D2）。
- 読めない要素を実行しない（D3）。`runtimeValues()` の型、`DocumentParser` の 4 か所、`execute_module.processor.php`、`element-manifest-lint.php` の自己確認（Surprises の 4。`null` を期待する形に直し、`runtimeValues()` が `manifest_error` で `null` を返すことを確かめる例にする）。
- マイグレーション `manager/includes/migrations/20261209_120000_link_bundled_element_copies.php`（D10）。比べる処理（トークンの並びを作る関数）は、マイグレーションのファイルの中の static な無名関数に置く（ほかから使わないため）。
- 文書:
  - `assets/docs/element-manifest.md`: 新しい節「引数の既定値の置き場所」（上の 3 種類と D4、`callParams` の使い方（キーがあるかを見るだけ。値は書かれたままの文字列）、プリセットの形（値の配列を返す PHP。関数の中で読むので `$modx` やスニペットの変数は見えない。`evo()` を使う）と重なり方、同梱の要素の入口の守り（D9）、manifest.json の無い自作の要素）。「プロパティの設定値」の表の `runtimeValues()` の行を「読めなければ `null`」に直す。
  - `assets/docs/cache-mechanism.md` の「要素のプロパティ」: スニペットは要求ごとに DB から作ること（Surprises の 1）、`Props` が `null` なら実行しないこと、manifest.json を直したらキャッシュを消すまでプラグインは飛ばされ続けること、その間に作られたページのキャッシュには空の出力が残ること。
  - `assets/docs/events-and-plugins.md` 9: `callParams` にイベントの値が入ること、`Props` が `null` のプラグインは飛ばすこと。
  - `assets/docs/deprecations.md` の「1.4 で消した・変えたもの」に節「要素の引数の既定値とプリセット」を作り、M1 では 10・11 を書く（11 は結びつけのマイグレーションと、`runSnippet()` で呼ぶ移し方）。M2〜M5 がこの節に足す。
- 言語ファイル: モジュールの画面のエラーの文言（`manager/includes/lang/` の日本語と英語。キーは `module_manifest_unreadable` など、`assets/docs/ui-wording.md`）。

### M2: Wayfinder

目標: Wayfinder のコードから既定値を消し、`default.config.php` を読まなくし、プリセットを値の配列にして決めた順で重ねる。breadcrumb の出力を main と同じに保つ。

既定値の突き合わせ（行は `assets/snippets/wayfinder/snippet.wayfinder.php`。種類は上の 3 種類、「未指定」は D4。印「※」は食い違い）:

| 引数 | 今のコードの既定値（行） | manifest.json（#2152） | 種類 | 直すこと |
| --- | --- | --- | --- | --- |
| `config` | `'default'`（20） | `placeholder: "default"` | 3 | ※ D6。`placeholder` を消す。`&config=default` は知らせ |
| `startId` | 今のリソース（67-68） | `placeholder` | 2 | そのまま |
| `level` | `0`（80） | `default: 0` | 1 | `??` を消す |
| `includeDocs`・`excludeDocs` | `0`（81-82） | 無し | 未指定 | ※ コードだけ（`0` は「無し」）。そのまま |
| `where` | `''`（83） | 無し | 未指定 | そのまま |
| `ph` | `false`（84） | 無し | 未指定 | そのまま |
| `ignoreHidden` | `false`（85） | 無し | 1 | ※ コードだけ。`default: "0"` を足し `??` を消す |
| `hideSubMenus` | `false`（86） | 無し | 1 | ※ コードだけ。`default: "0"` を足し `??` を消す |
| `useWeblinkUrl` | `true`（87） | `default: "1"` | 1 | 型だけ違う（真偽にすると同じ）。`??` を消す |
| `fullLink` | `false`（89） | `default: "0"` | 1 | 同上 |
| `removeNewLines` | `isset`（90） | 無し | 3 | そのまま |
| `sortOrder` | `'ASC'`（93、`isset ? strtoupper : 'ASC'`） | `default: "ASC"` | 1 | `strtoupper($sortOrder)` だけにする |
| `sortBy` | `'menuindex'`（94） | `default: "menuindex"` | 1 | `??` を消す（入口の守りに使う） |
| `limit` | `0`（95） | `default: 0` | 1 | `??` を消す |
| `cssTpl`・`jsTpl`・`rowIdPrefix` | `false`（96-98） | 無し | 未指定 | そのまま |
| `textOfLinks` | `'menutitle'`（99） | `default: "menutitle"` | 1 | `??` を消す |
| `titleOfLinks` | `'pagetitle'`（100） | `default: "pagetitle"` | 1 | `??` を消す |
| `displayStart`・`showPrivate`・`entityEncode` | `false`（101-103） | `default: "0"` | 1 | 型だけ違う。`??` を消す |
| `useReferenced` | `"id"`（105） | `default: "id"` | 1 | `??` を消す |
| `hereId` | 今のリソース（106） | `placeholder` | 2 | そのまま |
| `lastClass` | `'last'`（111） | `default: "last"` | 1 | `??` を消す |
| `hereClass` | `'active'`（112） | `default: "active"` | 1 | `??` を消す |
| ほかの `*Class` 9 個 | `''`（110・113-120） | 無し | 未指定 | そのまま |
| `outerTpl`・`rowTpl`・`startItemTpl` | `''`（124-135）、標準のテンプレートは `wayfinder.inc.php` 505-507 | `placeholder: "標準のテンプレート"` | 2 | ※ D5（要確認）。そのまま |
| ほかのテンプレート 9 個 | `''`（124-135） | 無し | 未指定 | そのまま |
| `delim` | `' &raquo; '`（`configs/breadcrumb.config.php` 18） | `placeholder: "&raquo;"` | 1 | ※ 値が違う（空白）・コードはプリセットの中だけ。D7 で `default: " &raquo; "` |
| breadcrumb の `hideSubMenus`・`ignoreHidden`・`startId` | `1`・`true`・`0`（`breadcrumb.config.php` 3-5、`isset` で未指定のときだけ） | — | プリセット | 値の配列に（型も今のまま） |
| breadcrumb のテンプレート 5 つ | `breadcrumb.config.php` 10-21・35-38 | — | プリセット | 値の配列に（`@CODE:` を付けた形。ホームの `outerTpl` は `'@CODE: '`） |

作業:

- `snippet.wayfinder.php`:
  - 先頭で `include_once wayfinder.inc.php`（今は 51。プリセットより前に移す）と入口の守り（D9、`sortBy`）。
  - `default.config.php` が `is_file()` なら `logDeprecated('Wayfinder configs/default.config.php', …)`（文はパス・読まなくなったこと・プロパティタブへ移すこと・移したら消すこと）。読まない。
  - `&config`: `isset($config)` のときだけ。`@CHUNK` で始まれば `logDeprecated()` してプリセットなし（`eval` を消す）。`default` なら `logDeprecated()` してプリセットなし。`@FILE` は `resolveBindFilePath()`（`.php` だけ）、それ以外は `resolveFileUnderDir($conf_path . $config . '.config.php', $conf_path)` だけ（Surprises の 8 の残り 2 つを消す）。見つからない・配列でないときは `evo()->logEvent(0, 3, …, 'Wayfinder')` を残してその文を返す（D8）。
  - 表のとおり `??` を消す。
- `configs/breadcrumb.config.php`: `return [ … ];` の値の配列にする。ホームかどうか（`(int) config('site_start') === (int) evo()->documentIdentifier`）で `outerTpl` を `'@CODE: '` と `'@CODE:<div id="breadcrumbnav">[+home+][+wf.wrapper+]</div>'` から選ぶ。`[+home+]`・`[+delim+]` の置き換えと `WFBC` は使わない。
- `wayfinder.inc.php`: D7 の置き換え（`checkTemplates()` のあと）。
- `assets/snippets/wayfinder/manifest.json`: `ignoreHidden`・`hideSubMenus` に `default: "0"`、`delim` に `default: " &raquo; "`（`placeholder` を消す）、`config` の `placeholder` を消し、説明を「`configs/<名前>.config.php` の名前か `@FILE サイトのルートからのパス`」に直す。
- 消す: `configs/breadcrumb.class.inc.php`・`configs/default.config.php.blank`。`EvoRetiredFiles::groups()` に `wayfinder_2151`（`dir` は `assets/snippets/wayfinder/configs/`、`files` は 2 つ）、マイグレーション `20261209_130000_remove_wayfinder_retired_files.php`（D14）。
- 文書: `deprecations.md` の節に 1〜8・12・13 の Wayfinder の分と移し方（`$hideSubMenus = 1;` → プロパティタブ、宣言の無い名前 → 追加のパラメーター、プリセット → `return [...]` にして `&config=@FILE …`、`WFBC::fetch()` → Wayfinder のテンプレートの指定（チャンク名・`@CODE:`・`@FILE`）をそのまま使う）。「1.3 で消した・変えたもの」の Wayfinder の行（357-358）は変えない。

### M3: Ditto

目標: Ditto のコードから既定値を消し、`default.config.php` を読まなくし、プリセットを値の配列にし、古い名前の引き継ぎを `callParams` で決める。`depth`・`display` を `default` に戻す。

既定値の突き合わせ（行は `assets/snippets/ditto/snippet.ditto.php`）:

| 引数 | 今のコードの既定値（行） | manifest.json（#2152） | 種類 | 直すこと |
| --- | --- | --- | --- | --- |
| `ditto_base` | 同梱の場所（20-27） | `placeholder` | 2 | そのまま |
| `id` | `isset`（29） | 無し | 3 | そのまま |
| `language` | `manager_language`（32） | `placeholder` | 2 | そのまま |
| `format` | `'html'`（39、`isset ? strtolower : 'html'`） | `default: "html"` | 1 | `strtolower($format)` だけ（形の確かめ 40-42 は残す）。入口の守りに使う |
| `config` | `'default'`（44） | `default: "default"` | 3 | ※ D6。`default` を消し、`isset($config)` で分ける |
| `extenders` | `isset`（131-135） | 無し | 3 | そのまま |
| `orderBy` | `''`（143）、rss は `dateSource DESC`（formats/rss 18-19） | `placeholder` | 2 | そのまま |
| `sortBy`・`sortDir` | `isset`（241）、中の `'createdon'`・`'DESC'`（242-246） | `sortBy` 無し・`sortDir` は `list` | 3 | そのまま。`sortBy` に `placeholder`（D15） |
| `documents` | `isset`（250・254-256） | 無し | 3 | そのまま |
| `parents` | 今のリソース（251-253） | `placeholder` | 2 | そのまま |
| `depth` | `1`（259） | `placeholder: "1"` | 1 | ※ `placeholder` → `default: 1`。`??` を消す |
| `paginate` | `0`（260） | `default: "0"` | 1 | `??` を消す |
| `dateSource` | `'createdon'`（261）、rss は `'publishedon'`（formats/rss 16） | `placeholder` | 2 | そのまま |
| `dateFormat` | 言語ファイル（262） | `placeholder` | 2 | そのまま |
| `display` | `'all'`（263） | `placeholder: "all"` | 1 | ※ `placeholder` → `default: "all"`。`??` を消す |
| `total` | `'all'`（264） | `default: "all"` | 1 | `??` を消す |
| `showPublishedOnly` | `1`（265） | `default: "1"` | 1 | `??` を消す |
| `showInMenuOnly` | `0`（266） | `default: "0"` | 1 | `??` を消す |
| `hideFolders` | `0`（267） | `default: "0"` | 1 | `??` を消す |
| `hidePrivate` | `1`（268） | `default: "1"` | 1 | `??` を消す |
| `seeThruUnpub` | `1`（269） | `default: "1"` | 1 | `??` を消す |
| `queryLimit` | `null`（270） | 無し | 未指定 | そのまま |
| `where` | `''`（271） | 無し | 未指定 | そのまま |
| `noResults` | 言語ファイル（273。形式が先に入れた値を残す） | `placeholder` | 2 | そのまま |
| `removeChunk`・`hiddenFields` | `isset`（274-275） | 無し | 3 | そのまま |
| `start` | `0`（277、`$offset = $start ?? 0`） | `default: 0` | 1 | `??` を消す |
| `globalFilterDelimiter` | `'|'`（282） | `default: "|"` | 1 | `??` を消す |
| `localFilterDelimiter` | `','`（283） | `default: ","` | 1 | `??` を消す |
| `filter` | `''`（300） | 無し | 未指定 | そのまま |
| `randomize` | `isset`（160）と `0`（313） | 無し | 1 | ※ コードだけ。D11 で `default: "0"`、クラスは使う直前に読む |
| `save` | `0`（314） | `default: "0"` | 1 | `??` を消す |
| `tpl`・`tplAlt`・`tplFirst`・`tplLast`・`tplCurrentDocument` | `''`（318-322）、標準は言語ファイル（317）と formats | `placeholder` | 2 | そのまま |
| `paginateAlwaysShowLinks` | `0`（371） | `default: "0"` | 1 | `??` を消す |
| `paginateSplitterCharacter` | 言語ファイル（372） | `placeholder` | 2 | そのまま |
| `tplPaginate*` 6 個 | 固定の HTML（374-386、`isset`） | `placeholder: "既定のリンク"`・`"既定の span"` | 2 | ※ コードだけの固定値。D5（要確認）。そのまま |
| `tplOuter` | `!empty`（483-486） | 無し | 3 | そのまま（`outerTpl` は宣言の無い別名。D18） |
| `header`・`footer` | `''`（formats/html 3-4）、rss・xml・json は形式の既定 | 無し | 2 | ※ 形式で変わるのに宣言に何も無い。`placeholder`（D15） |

作業:

- `snippet.ditto.php`:
  - 入口の守り（D9、`format`）を `$ditto_version` のあとに。
  - `default.config.php`（46-47）: `is_file()` なら `logDeprecated()`、読まない。
  - `&config`（44・49-79）: `isset($config)` のときだけ。`@CHUNK` と `compatibility` は今のまま（警告して続ける・`summary` を足す）。`default` は `logDeprecated()` してプリセットなし。`@FILE` と名前は今の探し方のまま、見つからない・配列でないときは `logEvent(1, 3, …)` を残してその文を返す。読めたら D8 の重ね方。
  - 古い名前（90-128）: 引き継ぐのは `array_key_exists($oldName, event()->callParams)` のものだけ。新しい名前も `callParams` にあれば `ignored`。`event()->params` にあって `callParams` に無い古い名前（プロパティタブ・プリセット）も `ignored` に入れて引き継がない。引き継いだ値は今と同じく変数と `event()->setParam()` の両方に入れる（`depth` などはいつも `params` にあるので、`params` ではなく `callParams` で判定するのが要点）。
  - 表のとおり `??` を消す。`randomize` は D11。
- `classes/`・`formats/`・`extenders/`: `isset()` で既定値の有無を見ている所が無いかを grep で確かめる（`grep -n "isset(\$\(depth\|display\|total\|paginate\|randomize\|save\|start\)" assets/snippets/ditto -r`）。互換の変更 8 のとおり、同梱の中は今の値と同じ結果になることを確かめる。
- `assets/snippets/ditto/manifest.json`: `depth` `default: 1`、`display` `default: "all"`（どちらも `placeholder` を消す）、`randomize` `default: "0"`、`config` の `default` を消して説明を直す、`sortBy`・`header`・`footer` の `placeholder`（D15）。
- 消す: `configs/default.config.php.blank`（`EvoRetiredFiles` の `ditto_2151`、マイグレーション `20261209_140000_remove_ditto_default_config_blank.php`）。
- `README.md`: 21-24 の `config` の行と「`configs/default.config.php` があれば…」を直す（既定値なし、`configs/<名前>.config.php` と `@FILE`、プリセットは `return [...]`、重なり方）。266-285 の「config・extender を書くとき」を、プリセット（値の配列。配列・関数の名前も値として書ける。足すのではなく置き換わる）と extender（今のまま変数を読み書きできる）に分けて書き直す（Surprises の 10）。古い名前の節（240-264）に「呼び出しに書いたものだけ」を足す。
- 文書: `deprecations.md` の節に 1〜4・7〜9 の Ditto の分と移し方。「1.3 で消した・変えたもの」の Ditto の古い名前の行（354）を「呼び出しに書いたものだけ」に直す。

### M4: eForm・TopicPath・WebLogin

目標: 3 つのスニペットのコードの既定値を消し、入口の守りを足す。出力・送信・メールは main と同じ。

eForm（行は `assets/snippets/eform/eform.inc.php`）:

| 引数 | 今のコードの既定値（行） | manifest.json（#2152） | 種類 | 直すこと |
| --- | --- | --- | --- | --- |
| `snip_dir` | `'eform'`（`snippet.eform.php` 7、形を確かめて外れたら戻す） | `placeholder: "eform"` | 2 | そのまま（自分の置き場所。不正な値の戻り先） |
| `from` | `emailsender`（17） | `placeholder` | 2 | そのまま |
| `formid` | `'eform'`（18） | `default: "eform"` | 1 | `??` を消す。入口の守りに使う |
| `vericode` | `''`（19） | 無し | 未指定 | そのまま |
| `fromname` | `site_name`（36） | `placeholder` | 2 | そのまま |
| `to` | `emailsender`（37） | `placeholder` | 2 | そのまま |
| `cc`・`bcc`・`subject` | `''`（38-40） | 無し | 未指定 | そのまま |
| `ccsender` | `0`（41） | `default: "0"` | 1 | `isset ? : ` を消す |
| `mailselector` | `0`（42） | 無し | 未指定 | ※ コードだけ（`0` は「使わない」）。そのまま |
| `autosender` | `$from`（43） | `placeholder` | 2 | そのまま |
| `automessage` | `''`（44） | 無し | 未指定 | そのまま |
| `gotoid` | 今のリソース（47） | `placeholder` | 2 | そのまま |
| `noemail` | `false`（48） | `default: "0"` | 1 | 型だけ違う。消す |
| `saveform` | `true`（49、`isset ? (bool) : true`） | `default: "1"` | 1 | `(bool) $saveform` だけにする |
| `tpl`・`thankyou`・`disclaimer`・`replyto` | `''`（50・53・55・57） | 無し | 未指定 | そのまま |
| `report` | `''`（51）、標準のレポートは `eform.functions.inc.php` 94-98 | `placeholder` | 2 | そのまま |
| `allowhtml` | `0`（52） | `default: "0"` | 1 | 消す |
| `language` | `manager_language`（54） | `placeholder` | 2 | そのまま |
| `debug` | `0`（56） | `default: "0"` | 1 | 消す |
| `sendAsText` | `1`（59） | `default: "1"` | 1 | 消す（58 のコメントも直す） |
| `sessionVars` | `false`（60） | 無し | 未指定 | そのまま |
| `postOverides` | `0`（61） | `default: "0"` | 1 | 消す |
| `eFormOn*` 5 個・`cssStyle`・`jScript`・`runSnippet` | `''`（62-68・73） | 無し | 未指定 | そのまま |
| `submitLimit` | `0`（69、数でなければ 0） | `default: 0` | 1 | `isset` を外し、`is_numeric()` の確かめは残す |
| `protectSubmit` | `1`（70） | `default: "1"` | 1 | 消す |
| `requiredClass`・`invalidClass` | `'required'`・`'invalid'`（71-72） | 同じ | 1 | 消す |
| `autoSenderName` | `''`（74）、`fromname` に寄せるのは送信の処理 | `placeholder` | 2 | そのまま |
| `category`・`keywords` | `0`・`''`（45-46） | 宣言なし | — | 触らない（D18） |

TopicPath（行は `assets/snippets/topicpath/topicpath.class.inc.php`。`set()`・`array_set()` の第 2 引数が既定値）:

| 引数 | 今のコードの既定値（行） | manifest.json（#2152） | 種類 | 直すこと |
| --- | --- | --- | --- | --- |
| `showTopicsAtHome`・`showAtLeastOneTopic`・`jsonld` | `'0'`（28-30） | `default: "0"` | 1 | 第 2 引数を消す |
| `ignoreIDs`・`disabledOn` | `''`（31-32、`array_set`） | 無し | 未指定 | 第 2 引数を消し、`array_set()` に `(string)` を足す（Surprises の 13） |
| `disabledUnder` | `''`（33） | 無し | 未指定 | 第 2 引数を消す |
| `menuItemOnly`・`showUnpublished` | `'1'`（34-35） | `default: "1"` | 1 | 消す |
| `limit` | `100`（36） | `default: 100` | 1 | 消す |
| `topicGap` | `'...'`（37） | `default: "..."` | 1 | 消す |
| `titleField` | `'menutitle,pagetitle'`（38） | 同じ | 1 | 消す |
| `descField` | `'description,longtitle,pagetitle'`（39） | 同じ | 1 | 消す |
| `homeId` | `site_start`（40） | `placeholder` | 2 | そのまま |
| `stopIds` | `''`（41） | 無し | 未指定 | 第 2 引数を消す |
| `order` | `''`（48） | 無し | 未指定 | 第 2 引数を消す |
| `homeTopicTitle`・`homeTopicDesc` | `null`（49-50） | 無し | 3 | そのまま |
| `theme` | `'simple'`（56-57、`?: 'simple'`） | `default: "simple"` | 1 | D12。入口の守りに使う |
| `tplOuter` など 6 個 | テーマの書式（`config/default.php`） | `placeholder` | 2 | そのまま |

WebLogin（行は `assets/snippets/weblogin/snippet.weblogin.php`）:

| 引数 | 今のコードの既定値（行） | manifest.json（#2152） | 種類 | 直すこと |
| --- | --- | --- | --- | --- |
| `loginhomeid` | グローバル設定と今のリソース（33-37） | `placeholder` | 2 | そのまま |
| `logouthomeid` | 今のリソース（39） | `placeholder` | 2 | そのまま |
| `pwdreqid`・`pwdactid` | `0`（40-41） | 無し | 未指定 | ※ コードだけ（`0` は「無し」）。そのまま |
| `logintext` | `'Login'`（42） | `placeholder: "Login"` | 1 | ※ `placeholder` → `default: "Login"`。`??` を消す |
| `logouttext` | `'Logout'`（43） | `placeholder: "Logout"` | 1 | ※ 同上 `"Logout"` |
| `tpl` | `''`（44）、標準は `weblogin.inc.php` | `placeholder` | 2 | そのまま |
| `tplLogin`・`tplReminder`・`tplLogout` | `tpl` から切り出す（`weblogin.inc.php` 28-30） | 無し | 2 | そのまま |
| `expireTime` | `86400`（`weblogin.processor.inc.php` 28-30） | `default: 86400` | 1 | 消す。入口の守りに使う |
| `emailsubject` | `'パスワード再設定'`（`weblogin.processor.inc.php` 152） | 同じ | 1 | 消す |
| `reminder_message`・`reminder_from`・`reminder_fromname` | グローバル設定・サイト名（`weblogin.processor.inc.php` 95-104） | `placeholder` | 2 | そのまま |
| `actUserNotFound`・`actInvalidKey`・`actExpire` | `empty()`（`weblogin.processor.inc.php` 40-50・114） | 無し | 未指定 | そのまま |

作業: 表のとおり消し、入口の守り（D9）を足す（eForm は `eForm()` の先頭と `eform.inc.php` の先頭、TopicPath は `getTopicPath()` の先頭、WebLogin は 11-13 のあと。D22）。WebLogin の manifest.json の `logintext`・`logouttext` を `default` に変える。`deprecations.md` の節に 8・11 の 3 つの分を足す。

### M5: QuickManager+・ManagerManager

目標: 2 つのプラグインのコードの既定値を消し、入口の守りを足す。管理画面と公開側の QM のツールバー、ManagerManager の規則の効き方は main と同じ。

QuickManager+（行は `assets/plugins/qm/qm.inc.php`。クラスのプロパティの既定値は、渡された値があれば 104-114 で上書きされる）:

| 引数 | 今のコードの既定値（行） | manifest.json | 直すこと |
| --- | --- | --- | --- |
| `loadtb` | `'false'`（16） | `default: "true"` | ※ 値が違う |
| `tbwidth` | `'600'`（17） | `default: "90%"` | ※ 値が違う。入口の守りに使う |
| `tbheight` | `'400'`（18） | `default: "100%"` | ※ 値が違う |
| `hidefields` | `''`（19） | `default: "parent"` | ※ 値が違う |
| `hidetabs`・`hidesections` | `''`（20-21） | 無し | 未指定 |
| `addbutton` | `'false'`（22） | `default: "true"` | ※ 値が違う |
| `tpltype` | `'0'`（23） | `default: "config"` | ※ 値が違う |
| `tplid`・`custombutton` | `''`（24-25） | 無し | 未指定 |
| `managerbutton` | `'false'`（26） | `default: "true"` | ※ 値が違う |
| `logout` | `'false'`（27） | `default: "front-end"` | ※ 値が違う |
| `autohide` | `'false'`（28） | `default: "true"` | ※ 値が違う |
| `editbuttons`・`newbuttons`・`tvbuttons` | `'false'`（29・31・33） | `default: "false"` | 同じ |
| `editbclass` | `'qm_edit'`（30） | `default: "qm-edit"` | ※ 値が違う |
| `newbclass` | `'qm_new'`（32） | `default: "qm-new"` | ※ 値が違う |
| `tvbclass` | `'qm_tv'`（34） | `default: "qm-tv"` | ※ 値が違う |
| `disabled` | `config('disabled')` の `null`（95-100） | 無し | 3 |

※ の値は、manifest.json を読めるときは使われていない（Surprises の 5）。クラスのプロパティは既定値なしで宣言し（`public $loadtb;`）、104-114 は `$this->$name = $params[$name] ?? '';`（未指定）にする。`$jqpath`（15）は旧版のコードのための宣言なので残す。103 のコメント（「値が空のプロパティは parseProperties() が渡さない」）は M3 の決定で古いので消す。91-94 は D13 で入口の守りに置き換える。

ManagerManager（`assets/plugins/managermanager/mm.inc.php`）: `config_chunk` は `''`（35-37）と manifest.json の `"mm_rules"` が違う（Surprises の 6）。35-37 を消し、`extract()`（33）の前に入口の守り（`config_chunk`）。

作業: 上のとおり直し、`deprecations.md` の節に 8・11 の 2 つの分を足す。最後の PR なので、`element-manifest.md`・`deprecations.md` の節を通して読み直し、Issue の「整理すること」1〜3 がそろったかを確かめる。

### DocumentParser への影響

- `executeParser()`: 流れは変えない。中で起きる `OnWebPageInit` などのプラグインは、`invokeEvent()` の中で `callParams` にイベントの値が入り、`Props` が `null` のプラグインは飛ばされる（M1）。
- `prepareResponse()`: 同じく `OnLoadWebDocument` などのプラグインに M1 の扱いが効く。ページのキャッシュの判定は変えない。
- `parseDocumentSource()`: スニペットの呼び出し（`evalSnippets()` → `_get_snip_result()`、`runSnippet()`）で、`callParams` が入り、`Props` が `null` のスニペットは空を返す（M1）。`OnParseDocument` のプラグイン（QM の `tv_buttons()` など）にも M1 の扱いが効く。M2〜M4 のスニペットに渡る値は、既定値の出どころがコードから `Props` に移るだけで、同じ。
- `postProcess()`: 流れは変えない。`OnWebPageComplete` のプラグインに M1 の扱いが効く。書き出すページのキャッシュは、出力が変わらないので同じ（読めない要素があるときは、その空の出力がキャッシュに残る）。

### キャッシュへの影響

- `pluginCache` の `名前Props`（`temp/cache/plugin.siteCache.idx.php`）と `snippetCache` の `名前Props`（要求ごとに DB から作る。Surprises の 1）に、読めない manifest.json の要素は `null` が入る（M1）。`var_export()` で `NULL` と書かれ、読み戻しても `null`。アップデーターと `php evo.php migrate` はキャッシュを消すので、M1 の前に作ったキャッシュ（配列）は残らない。
- manifest.json を直しても、プラグインはサイトのキャッシュを消すまで `null` のまま飛ばされる（今の「直したらキャッシュを消すまで反映されない」と同じ）。その間に作られたページのキャッシュには、スニペットの空の出力が残る。直したらキャッシュを消す、を `cache-mechanism.md` に書く。
- M2〜M5 で manifest.json の `default` を足す・変えると、`Props` の中身が変わる。スニペットは要求ごとに作るのですぐ効き、プラグインはキャッシュを消すと効く。アップデートはキャッシュを消す。
- ページのキャッシュの鍵は変えない。`default.config.php` の知らせとプリセットのエラーは、ページを作るときだけ出る（キャッシュから返すページでは出ない）。

## Concrete Steps

検証の環境は Docker。以下の `<work>` は作業用のディレクトリ（リポジトリの外）、`<addr-main>`・`<addr-branch>` は 2 つの検証環境のアドレス。

### 共通の準備（各マイルストーンの検証で使う）

1. 2 つの検証環境を `references/environment.md` の手順で立てる。1 つは main（`git -C <repo> worktree add --detach <work>/main origin/main` をマウント）、もう 1 つはその段階のブランチの作業ツリー。どちらも `setup-site.js --sample --editor` で入れる。
2. 比べるページを作るスクリプト `<work>/pages-2151.php` を書く（コミットしない）。`manager/includes/cli/bootstrap.php` を読み、`evo()->loadExtension('DocAPI')` のあと `evo()->doc->create(['pagetitle' => …, 'content' => …, 'parent' => …, 'template' => …, 'published' => 1])` でページを作り、`id<TAB>名前` を出す。両方の環境で同じ順に流すので id がそろう。中身は下の「比べるページ」。流し方: `docker compose -p <名前> exec -T app php < <work>/pages-2151.php > <work>/<名前>-ids.tsv`（`-p` の名前は `environment.md` の決まり）。
3. 取り出し: ページごとに `curl -s -H 'Accept-Language: ja' "http://<addr>/index.php?id=<id>"` を `<work>/<名前>/<id>.html` に保存し、アドレスを `HOST` に置き換えてから `diff -r <work>/main <work>/branch`。
4. ログ: `docker compose -p <名前> exec app php evo.php log:search "<語>" --level=error --limit=20`（警告は `--level=warning`）。

比べるページ（#2152 の検証を下敷きにし、各段階で対象のスニペットの分を足す）:

- サンプルのページ全部（サンプルのテンプレートの Wayfinder・Ditto・TopicPath・eForm・WebLogin を含む）。
- Ditto（M3）: 引数なし、`&parents` と `&depth=2`、`&documents`、`&display=3 &paginate=1 &id=a`（2 ページ目も `?a_start=3` で取る）、`&total=5`、`&orderBy=pagetitle ASC`、`&sortBy=pagetitle`・`&sortDir=ASC`・両方、`&randomize=1`（出力は並びが毎回変わるので件数だけ比べる）、`&filter`、`&where`、`&tplAlt`・`&tplFirst`・`&tplLast`・`&tplOuter`、0 件の `&noResults`、`&save=1`、`&hideFolders=1`・`&showInMenuOnly=1`、`&format` の json・xml・atom・rss、`&extenders` の summary・request（URL で `display` と `randomize` を変える）・tagging・dateFilter、古い名前 6 通り（`&startID`・`&summarize`・`&descendentDepth`・`&emptyText`・`&tplAltRows`・`&limit`）と、古い名前と新しい名前を両方書いたもの。プロパティタブで `depth=2`・`display=5` を入れた状態でも同じ一式。
- Wayfinder（M2）: 引数なし、`&startId=0 &level=1`、`&startId=p`・`i`、`&hideSubMenus=1`、`&ignoreHidden=1`、`&displayStart=1`、`&includeDocs`・`&excludeDocs`、`&sortBy=pagetitle &sortOrder=desc`、`&outerTpl` のチャンク名と `@CODE:`、`&removeNewLines=1`、`&config=breadcrumb`（トップ・1 段目・3 段目、`&fullLink=1`、`&delim=` に `@CODE: / `、チャンク名の `&outerTpl`、トップで `&outerTpl` を書いたもの）。
- TopicPath（M4）: テーマ 6 つ（simple・list・ol・bootstrap5・microdata・raw）、`&showTopicsAtHome=1`（トップで）、`&limit=2`、`&order=r`、`&jsonld=1`、`&stopIds`、`&stopIDs`（旧表記）。
- eForm・WebLogin（M4）: フォームの表示、送信（誤り・正常）、mailpit のメール（eForm の通知・控え・`&sendAsText=0`、WebLogin のパスワードの再設定）。ログイン・ログアウトの応答。
- QuickManager+・ManagerManager（M5）: 管理者でログインした公開側のページ（QM のツールバーの HTML）、文書の編集画面（QM の `OnDocFormPrerender`、ManagerManager の `mm_rules` の規則が効いた画面。`form-snapshot.js` で取る）。

### M1

- 編集: `manager/includes/system.event.class.inc.php`、`manager/includes/document.parser.class.inc.php`、`manager/includes/element_properties.class.inc.php`、`manager/processors/module/execute_module.processor.php`、`manager/includes/migrations/20261209_120000_link_bundled_element_copies.php`（新規）、`.github/scripts/element-manifest-lint.php`、`manager/includes/lang/`（日本語・英語）、`assets/docs/element-manifest.md`・`cache-mechanism.md`・`events-and-plugins.md`・`deprecations.md`。
- 実行: `docker compose exec app php .github/scripts/element-manifest-lint.php`
- 期待: `13 manifests, self-check ok`（`runtime-unreadable-manifest` が `null` を確かめる形で通る）。
- 実行（比べる本体の確かめ。コミットしないスクリプト）: `git -C <repo> show release-1.3.0J:assets/snippets/<名前>/<名前>.install_base.tpl` と 1.3.1J の同じもの（プラグインは `assets/plugins/qm/qm.install_base.tpl`・`managermanager/mm.install_base.tpl`）を、マイグレーションと同じトークンの並びにして、今の `snippet.php`・`plugin.php` の並びと比べる。
- 期待: 1.3.1J は 7 件とも同じ（Surprises の 15）。1.3.0J で違うものがあれば、その並びの sha1 をマイグレーションの比べる先に足す（D10）。
- 実行（`callParams`）: 検証用のスニペット `ArgDump`（本体 `return hsc(json_encode(['call' => event()->callParams, 'params' => array_keys(event()->params)]));`、プロパティタブの追加のパラメーターに `site=1`）を作り、`[[ArgDump? &a=`true` &b=`x`]]` と、チャンクの中の入れ子（`[[ArgDump? &outer=`1`]]` の出力の中で別の `[[ArgDump? &inner=`1`]]` を呼ぶスニペット）と、`$modx->runSnippet('ArgDump', ['p' => 1])` を書いたページを開く。
- 期待: `call` は呼び出しに書いたものだけ（`{"a":"true","b":"x"}`。`true` は文字列のまま）、`params` には `site` も入る。入れ子のあとも外側の `call` が `{"outer":"1"}`。`runSnippet()` は `{"p":1}`。
- 実行（読めない要素）: `assets/snippets/topicpath/manifest.json` の先頭を `{` だけにして、TopicPath のあるページを 2 回開く。`assets/plugins/qm/manifest.json` も同じに壊し、キャッシュを消して管理者でページを開く。`assets/modules/docmanager/manifest.json` を壊して DocManager を開く。確かめたら `git checkout -- assets/` で戻してキャッシュを消す。
- 期待: TopicPath の所が空で、ページはほかの部分が出る。エラー（type 3）がスニペットごとに 1 回の要求で 1 件（2 回開けば 2 件）。QM のツールバーが出ず、ほかのプラグインは動く。DocManager は本文の欄にエラーの文が出て、ログに 1 件。manifest.json の警告（type 2）は出ない。
- 実行（複製の行。1.3.1J から上げる）: `git -C <repo> worktree add --detach <work>/old release-1.3.1J` をマウントした環境で `setup-site.js --sample --editor`。管理画面で Ditto を複製して `DittoCopy`（そのまま）、もう 1 つ複製して `DittoMod`（本体の先頭に `$x = 1;` を足す）、TopicPath を複製して `TopicPathCopy`（プロパティの `theme` を `bootstrap5`）、QM を複製して無効のまま `QMCopy`、自作の `Year`（`return date('Y');`）を作る。`php evo.php db:snapshot` で控える。`<uf> overlay <M1 のブランチ>` → アップデーターを最後まで進める。`SELECT name, manifest_path, properties FROM modx_site_snippets` と `modx_site_plugins`。
- 期待: `DittoCopy`・`TopicPathCopy`・`QMCopy` に同梱の `manifest_path` が入り、`TopicPathCopy` の `properties` は `{"values":{"theme":"bootstrap5"}}`。`DittoMod`・`Year` は `manifest_path` が空のまま。マイグレーションのログに結びつけた 3 件の種類と名前。もう一度アップデーターを通しても行が変わらない（前後の `md5`）。
- 実行（PHP 7.4）: 上の比べるページ一式を、PHP 7.4 の環境でも main と比べる。
- 期待: どのページも main と同じ（M1 は同梱の要素の出力を変えない）。PHP のエラーがログに無い。
- コミットの案: `feat(parser): 呼び出しの引数を event()->callParams で渡す`、`feat(element): manifest.json を読めない要素を実行しない`、`feat(db): 同梱の要素と同じコードの行を manifest.json に結びつける`、`docs(element): 引数の既定値の置き場所の規約を書く`

### M2

- 編集: `assets/snippets/wayfinder/snippet.wayfinder.php`・`wayfinder.inc.php`・`configs/breadcrumb.config.php`・`manifest.json`、`configs/breadcrumb.class.inc.php`・`configs/default.config.php.blank`（削除）、`manager/includes/retired_files.class.inc.php`、`manager/includes/migrations/20261209_130000_remove_wayfinder_retired_files.php`（新規）、`assets/docs/deprecations.md`。
- 実行: Wayfinder の比べるページ一式を main と比べる（8.4 と 7.4）。
- 期待: 違いなし。違いが出たら、breadcrumb のホーム（互換の変更 13）だけかを確かめ、それ以外は直す。breadcrumb の差が値の配列で埋まらなければ、手を止めて Decision Log の「後処理のクロージャ」の案を本人に聞く。
- 実行（互換の変更）: Validation の表の 1〜8・11〜13 の Wayfinder の分。
- コミットの案: `refactor(wayfinder): 引数の既定値を manifest.json に寄せる`、`feat(wayfinder): プリセットを値の配列にして重なり方を決める`、`refactor(wayfinder): breadcrumb の置き換えを Wayfinder に移し WFBC を消す`

### M3

- 編集: `assets/snippets/ditto/snippet.ditto.php`・`manifest.json`・`README.md`、`configs/default.config.php.blank`（削除）、`manager/includes/retired_files.class.inc.php`、`manager/includes/migrations/20261209_140000_remove_ditto_default_config_blank.php`（新規）、`assets/docs/deprecations.md`。
- 実行: Ditto の比べるページ一式を main と比べる（8.4 と 7.4。プロパティタブに値を入れた状態も）。
- 期待: 違いなし（`randomize=1` は件数だけ）。古い名前のページのログの `renamed` が main と同じ。
- 実行（互換の変更）: Validation の表の 1〜4・7〜9・11 の Ditto の分。
- コミットの案: `refactor(ditto): 引数の既定値を manifest.json に寄せる`、`feat(ditto): プリセットを値の配列にし、古い名前は呼び出しだけ引き継ぐ`、`docs(ditto): README の config の書き方を直す`

### M4

- 編集: `assets/snippets/eform/snippet.eform.php`・`eform.inc.php`・`eform.functions.inc.php`、`assets/snippets/topicpath/topicpath.class.inc.php`、`assets/snippets/weblogin/snippet.weblogin.php`・`weblogin.processor.inc.php`・`manifest.json`、`assets/docs/deprecations.md`。
- 実行: eForm・TopicPath・WebLogin の比べるページ一式と送信・メールを main と比べる（8.4 と 7.4）。メールは mailpit の API（`curl -s http://<addr>:8025/api/v1/messages`）で件名・宛先・本文を取り出して比べる。
- 期待: 違いなし（日時と Message-ID を除く）。
- コミットの案: `refactor(eform): 引数の既定値を manifest.json に寄せる`、`refactor(topicpath): 引数の既定値を manifest.json に寄せる`、`refactor(weblogin): 引数の既定値を manifest.json に寄せる`

### M5

- 編集: `assets/plugins/qm/qm.inc.php`、`assets/plugins/managermanager/mm.inc.php`、`assets/docs/deprecations.md`・`element-manifest.md`。
- 実行: QM・ManagerManager の比べるページと編集画面を main と比べる（8.4 と 7.4）。QM の `tbwidth` をプロパティタブで `80%` にした状態でも比べる。
- 期待: 違いなし。
- コミットの案: `refactor(qm): 引数の既定値を manifest.json に寄せる`、`refactor(mm): 引数の既定値を manifest.json に寄せる`

各 PR の前に、`/doc-audit` で文書を確かめ、`bash .github/scripts/build-release-zip.sh HEAD <work>/after.zip` と `bash .github/scripts/build-release-zip.sh origin/main <work>/before.zip` で大きさを比べる（減るか、数 KiB の増え）。

## Validation and Acceptance

完了の条件は、次の表の動きが Docker（PHP 8.4・MariaDB 11、標準の環境）と PHP 7.4 の環境で確かめられること。DB に固有の SQL は足さない（マイグレーションは今の補助と `UPDATE` だけ）ので、MySQL 5.7 は M1 のマイグレーションを `mysql:5.7` の環境で 1 回流すだけにする。

main と同じであるべき経路:

| 経路 | 確かめること |
| --- | --- |
| サンプルのページと比べるページ一式（各段階の対象） | 出力が main と同じ（`randomize` の並びを除く） |
| プロパティタブに値を入れたサイト | その値が効き、出力が main と同じ |
| 呼び出しの引数（`&depth` など） | サイトの既定値・プリセットより優先され、main と同じ |
| `runSnippet()` で呼ぶ自作のスニペット（eForm の `&runSnippet` を含む） | 引数と出力が main と同じ |
| eForm・WebLogin の送信とメール | 応答とメールが main と同じ |
| QM・ManagerManager の管理画面 | 画面が main と同じ |
| 1.3.1J から上げたサイト | 複製の行（`DittoCopy` など）が結びつき、設定値（`theme=bootstrap5`）が残り、出力が main（同じ設定の 1.3.1J から上げたもの）と同じ。自作の `Year` は今のまま動く |
| manifest.json の無い自作の要素 | 今のまま動く（`??` の既定値も効く） |

互換の変更ごとの確かめ方（どれも、知らせがログに出ること、`deprecations.md` の移し方の通りに直すと main と同じ出力になること）:

| # | 確かめ方 | 期待 |
| --- | --- | --- |
| 1 | `assets/snippets/ditto/configs/default.config.php` に `<?php $tpl = '@CODE:[+pagetitle+]<br>';`、Wayfinder にも `<?php $hideSubMenus = 1;` を置いて開く。次に同じ値をプロパティタブへ移してファイルを消す | 置いた時は既定のテンプレート・既定の `hideSubMenus` で出て、警告（type 2）にパスが入る（1 回の要求に 1 件）。移したあとは、main でファイルを置いたときと同じ出力 |
| 2 | `assets/snippets/ditto/configs/mynews.config.php` に `<?php $display = 5;`、`&config=mynews`。次に `<?php return ['display' => 5];` に直す | 前者はエラー（type 3）と文の出力。後者は main で前者を使ったときと同じ |
| 3 | Wayfinder のプロパティタブに `outerTpl` を入れて `&config=breadcrumb`。次に呼び出しに `&outerTpl` を書く | 前者は breadcrumb の `outerTpl` で出る。後者は書いた `outerTpl` で出て、main と同じ |
| 4 | `&config=typo`（Ditto・Wayfinder） | エラー（type 3）と文の出力。`&config` を外すと main と同じ |
| 5 | チャンク `wfconf`（中身に `<?php file_put_contents(MODX_BASE_PATH . 'temp/wf-chunk-ran', '1');`）を作り `&config=@CHUNK wfconf` | 警告が出て、`temp/wf-chunk-ran` ができず、プリセットなしの出力。中身を `return [...]` のファイルに移して `@FILE` で指定すると、効く |
| 6 | `assets/my/wf.php`（`return ['level' => 1];`）を `&config=assets/my/wf.php`、`&config=breadcrumb.config.php` | どちらもエラー。`&config=@FILE assets/my/wf.php`・`&config=breadcrumb` で main と同じ |
| 7 | `&config=default`（Ditto・Wayfinder） | 警告が出て、`&config` を外したときと同じ出力 |
| 8 | `@FILE` の extender `assets/my/isset.extender.php`（`<?php evo()->logEvent(0, 1, isset($depth) ? 'set' : 'unset', 'check');`）と `ArgDump` で Ditto・Wayfinder の `params` を見る | `isset($depth)` が真、`params` に `depth`・`display`・`hideSubMenus` などが入る。`deprecations.md` の移し方（`isset` でなく `callParams` を見る）に直した extender は、main と同じ判定 |
| 9 | プロパティタブの追加のパラメーターに `startID=5`、`[[Ditto]]`。次に呼び出しに `&startID=`5``。古い名前と新しい名前を両方書いた呼び出しも | 前者は引き継がず、警告の `ignored` に `startID`。後者は引き継いで main と同じ。両方は新しい名前が使われ `ignored` |
| 10 | M1 の「読めない要素」の手順 | 空の出力・プラグインを飛ばす・モジュールのエラー、ログにエラー |
| 11 | M1 で作った `DittoMod` と、自作のスニペット `MyDitto`（`return require MODX_BASE_PATH . 'assets/snippets/ditto/snippet.ditto.php';`）を M3 のあとに呼ぶ。次に `MyDitto` を `return evo()->runSnippet('Ditto', $params);` に直す | 前者はどちらもエラー（type 3）と空。後者は main の `MyDitto` と同じ出力。`DittoCopy` は動く |
| 12 | 自作のスニペット `return (new WFBC())->fetch('@CODE:x');`（`include_once` で `breadcrumb.class.inc.php` を読む形） | ファイルが無いエラーがログに出る（M2 のマイグレーションで同梱のファイルが消えている）。Wayfinder のテンプレートの指定に書き換えると同じ出力 |
| 13 | トップで `[[Wayfinder? &config=`breadcrumb` &outerTpl=`@CODE:<nav>[+wf.wrapper+]</nav>`]]` と、`&outerTpl` なし | `&outerTpl` なしは main と同じ（空の出力）。書いたほうは main と違えば、その出力を `deprecations.md` に書く（変えたくなければ呼び出しから `&outerTpl` を外すか、プリセットのファイルを作る） |

CI: `element-manifest-lint`・`element-version-lint`（`version` を上げないので、本体のファイルを変えていないことの確かめにもなる）・`lang-key-lint`・ほかの CI が通る。

配布 zip: 1.7 MiB の基準を超えない。

Issue の「整理すること」との対応: 1（`default.config.php` の廃止）は M2・M3、2（プリセットの重なり方・本体の受け渡し・PHP のコードを持つプリセット）は M1・M2・M3、3（既定値は manifest.json の規約・同梱の 5 つのスニペット）は M1 の規約と M2〜M4、範囲を広げたプラグイン（Issue のコメント）は M5。

## Idempotence and Recovery

- M1 の結びつけのマイグレーションは `manifest_path` が空の行だけを見るので、2 回目は何もしない。1 行ずつ書き換えるので、途中で止まっても次に流せば残りから続く。止まっている間は、未適用のマイグレーションがあるので公開側は 503（前からの作り）。
- 配布から外すファイルのマイグレーションは `removeRetiredFiles()` で、何度流しても同じ。消せなければ設定の確認の画面が知らせ続ける。
- M2〜M5 の段階は、その段階のブランチを捨てれば main に戻る（DB を変えるのは M1・M2・M3 のマイグレーションだけで、どれもファイルを消すか `manifest_path` を入れるだけ。入れた `manifest_path` は、同じコードの行を同梱の manifest.json に結びつけたもので、後の段階が無くても正しい）。
- 検証で壊した manifest.json は `git checkout -- assets/` で戻し、キャッシュを消す（`docker compose exec app php evo.php cache:clear`）。DB は `php evo.php db:snapshot` の控えから戻す（`assets/docs/backup.md`）か、`setup-site.js --reinstall` で入れ直す。
- 作業を中断したときは、このファイルの Progress を見て、終わっていないマイルストーンから続ける。

## Artifacts and Notes

- Issue: #2151
- 計画のブランチ: `refactor/2151-element-arg-defaults`（`gh issue develop 2151` で作り、Issue に紐づけた。計画だけをコミットする。push したあと、Issue にこの計画のパスとブランチ名を 1 回だけコメントする）
- 段階のブランチ（D1。Issue に紐づけない）: `refactor/2151-m1-element-arg-defaults`（計画のコミットを持ってきて M1 の PR に含める）・`refactor/2151-m2-element-arg-defaults`・`refactor/2151-m3-element-arg-defaults`・`refactor/2151-m4-element-arg-defaults`・`refactor/2151-m5-element-arg-defaults`。PR の本文は M1〜M4 が `Refs #2151`、M5 が `Closes #2151`
- 別の Issue の候補（この計画では直さない。#2168・#2169・#2170 に起票した）: スニペットのキャッシュのファイルが書かれるだけで読まれない（Surprises の 1）、修飾子の経路が `Props` を使わない（Surprises の 14）、WebLogin が処理のファイルを `require_once` で読むため 1 ページで 2 回呼ぶと 2 回目が何も出さない
- 関係する Issue・PR: #2075（要素の manifest.json。`.agent/plans/archive/2026-12-16-element-manifest.md`）、#2138・PR #2152（引数の宣言。突き合わせの表の正）、#2155（入れ子で外側の `params` が消える。この計画とは別に直した）、#2157（入れ子のイベントで外側のイベントの状態の一部が戻らない）、#1881（スニペットの引数の宣言）
- 想定のコミットの分け方は Concrete Steps の各マイルストーンの「コミットの案」
- 終わり方: M5 の PR がマージされて #2151 が閉じたら、「ExecPlan の実装と検証が完了した」ことを先に告げ、本人の確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」（アーカイブへ移す・日付を完了日にする・スキル成長ループ）に進む
- M1 の PR: #2156（`refactor/2151-m1-element-arg-defaults`）
- M2 の PR: #2159（`refactor/2151-m2-element-arg-defaults`）。M2 で戻した文書は Wayfinder に限って書いた（「今は Wayfinder」「Wayfinder では」）。M3 で Ditto が入ったら、一般の書き方に戻す: `element-manifest.md` の「### プリセット」の「今は Wayfinder が持つ」・「Wayfinder では、」（エラー・`&config=default`・`@CHUNK`）・「Wayfinder は」（`default.config.php`）・入口の守りの「今は Wayfinder の処理のファイル」、外した「値は、配列・関数の名前・クロージャも書ける」、`migrations.md` の「結びつかない Wayfinder の複製」
- M5 の PR: #2171（`refactor/2151-m5-element-arg-defaults`、#2167 の上に積んだ。`Closes #2151`）。
- M4 の PR: #2167（`refactor/2151-m4-element-arg-defaults`、#2166 の上に積んだ）。
- M3 の PR: #2166（`refactor/2151-m3-element-arg-defaults`、#2159 の上に積んだ）。M2 で Wayfinder に限った文書は「Ditto・Wayfinder」に戻した。`migrations.md` の複製の文は M4・M5 の入口の守りが入るまで「今は Ditto・Wayfinder」。
- M2・M3 で戻す文書（D20。M1 の自己レビューで外したもの。そのまま戻さず、その段階の実装に合わせて直す）:
  - `element-manifest.md` の「引数の既定値の置き場所」の冒頭: 「同梱のスニペットが `&config=名前` で読むプリセット（引数のまとまり）は、サイトの既定値と呼び出しの引数のあいだに入る。重なり方は 配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数」。`callParams` の説明の「（既定値・サイトの設定値・プリセットを含まない）」の「プリセット」（`system.event.class.inc.php` の `$callParams` の docblock も）
  - `element-manifest.md` の「### プリセット」: `&config=名前` で引数のまとまりを読む。形は値の配列を返す PHP（`return ['hideSubMenus' => 1, 'level' => 2];`）、JSON は使わない、manifest.json にプリセットの宣言は足さない。置き場所は同梱が `assets/snippets/<名前>/configs/<名前>.config.php`、サイトが作るものは `@FILE サイトのルートからのパス`（`.php` だけ、スニペットのディレクトリの外）。関数の中で読むので `$modx` やスニペットの変数は見えない（`evo()` を使う）。配列でない値を返す・見つからないプリセットはエラー（type 3）をログに残し、出力を返さない。`configs/default.config.php` は読まず、残っていればログで知らせる（サイトの既定値はプロパティタブへ）
  - `element-manifest.md` の「### 同梱の要素の入口の守り」: 処理のファイルは manifest.json に結びついた行から呼ばれる前提で既定値を持たない。先頭で `if (!array_key_exists('format', (array) event()->params)) { evo()->logEvent(0, 3, '…既定値が渡っていません…', 'Ditto'); return ''; }`。見る引数は Ditto `format`・Wayfinder `sortBy`・eForm `formid`・TopicPath `theme`・WebLogin `expireTime`・QuickManager+ `tbwidth`・ManagerManager `config_chunk`。スニペットは `''`、プラグインは何もせず戻る。自作のスニペットから使うときは `return evo()->runSnippet('Ditto', $params);`。同じコードの複製はマイグレーションが結びつける
  - `deprecations.md` の 11 の続き: コードを変えた複製や、同梱の処理のファイルを直接 `require` する自作のスニペットは既定値が渡らなくなり、エラー（type 3）で止まる。直し方は、変えた部分を同梱のスニペットを呼ぶ自作のスニペットか extender・プリセットへ移す。複製を使い続けるなら既定値をその複製のプロパティタブ（追加のパラメーター）に書く
  - `migrations.md`: 「manifest.json につながらない複製は、既定値が渡らず止まる」

## Interfaces and Dependencies

外部のライブラリは足さない。PHP 7.4 で動く書き方にする（`match`・名前付き引数・nullsafe 演算子・`str_contains()` を使わない。`str_starts_with()` は `helpers.php` 89 に代わりがある）。

本体（M1）:

- `SystemEvent::$callParams`（`array`。既定 `[]`）: 今の要素を呼び出した側が書いた引数だけ。スニペットは呼び出しのタグの引数か `runSnippet()` の第 2 引数、プラグインは `invokeEvent()` の `$extParams`、モジュールは `[]`。値は書かれたまま（`'true'` は文字列）。キーがあるかを見るために使う。
- `EvoElementProperties::runtimeValues(array $row, ?string $basePath = null): ?array`: 読めない manifest.json（`manifest_error`）なら `null`。それ以外は今と同じ配列。警告のログは残さない。
- `DocumentParser::refuseElement(string $type, string $name, ?array $row = null)`（public。#2153 で改名し、要件を満たさない理由も扱う）: エラー（type 3）を種類と名前の組ごとに 1 回の要求で 1 件。
- キャッシュの `名前Props`: `array` か `null`（読めない）。見る所は `array_key_exists()` で見る。

同梱の要素:

- プリセットのファイル: `assets/snippets/<名前>/configs/<名前>.config.php`、またはサイトの中の `.php`（`@FILE サイトのルートからのパス`）。`return [引数の名前 => 値, …];` だけを返す。関数の中で読むので、スニペットの変数と `$modx` は見えない（`evo()` を使う）。配列・関数の名前・クロージャも値にできる（Ditto の `filters`・`placeholders`・`extenders` など）。重なり方は「配布の既定値 < サイトの既定値 < プリセット < 呼び出しの引数」。
- 入口の守り（D9）: 同梱の処理のファイルの先頭の数行。名前は D9 の表。

ほかの部品とのつながり:

- `EvoElementProperties::carryOverValues()`（M1 のマイグレーション）、`EvoElementManifest::fromFile()`・`body()`・`properties()`。
- `EvoMigrationHelper`（`rows()`・`exec()`・`log()`）と `EvoRetiredFiles`（M1〜M3 のマイグレーション）。
- `logDeprecated()`（`manager/includes/helpers.php` 1800）・`evo()->logEvent()`。
- `evo()->resolveBindFilePath()`・`resolveFileUnderDir()`（プリセットのパスの確かめ）。
