# ExecPlan: 同梱の要素の本体を、DB へ写さずファイルから実行する

## Purpose / Big Picture

同梱のスニペット・プラグイン・モジュール（10 件）の本体を `assets/<種類>/<名前>/` のファイルから直接実行し、アップデートのたびに DB へ写し直す作業と、写しが古いまま動く不具合をなくす。サイトで手直しした本体は DB のまま動かし続け、手直しがあることを画面に出す。

この計画は #586 の最初の段階で、対象は同梱の要素だけ。利用者が作った要素と、チャンク・テンプレート・TV は今のまま DB で動く。あわせて #2183（`assets/` の公開する素材と、サーバーの中のコードの置き場の分け方）の結論を出す。

用語:

- 本体: 要素の PHP コード。DB では `site_snippets.snippet`・`site_plugins.plugincode`・`site_modules.modulecode` の列、ファイルでは `snippet.php`・`plugin.php`・`module.php`。
- 同梱の要素: 配布 zip の `assets/` に入っている要素。この計画では、manifest.json の `name` が `modxcms-jp/` で始まるもの。
- 手直し: サイトの利用者が、管理画面で同梱の要素の本体を書き換えたもの。
- 指紋: 本体を PHP の字句に分け、コメント・空白・開始タグを除いて `sha1()` にした値。改行の種類やコメントだけの違いは同じとみなす。

## 本人に確かめる点

1 は A、3 は A に決まった（2026-12-29）。2 も A に決まった（2026-12-30）。

### 1. コードの置き場所（#2183）

- **A（勧める）: 今の場所のまま動かさない。** PHP は `assets/snippets/ditto/` など、テンプレートは HTML の元と素材を `assets/templates/<名前>/` に一緒に置く。決まりは「場所で隠すのでなく、URL で開かれても困らない形で置く」とし、文書に書く。
- B: PHP と定義を `manager/elements/` へ移し、`assets/` は CSS・JS・画像だけにする。
- 理由: レンタルサーバーではサイトの全部が公開フォルダーに入るので、`manager/` へ移しても隠れない。一方、手直しした本体や利用者の設定ファイルは `assets/snippets/...` を直接読んでいて、移すと止まる。素材の URL を出すタグ（`[(template_url)]` など）は別の Issue にする。

### 2. 手直しした本体の、アップデートでの扱い

- **A（勧める）: 上書きしない。** 更新の画面に「このサイトで手直しされています」と出し、初めはチェックを外す。チェックすれば同梱のものに替わる。CLI でも入れ直さず、名前を出力する。
- B: 今と同じく上書きし、元の本体を控えに残す。
- C: 今のまま（スニペットとモジュールは控えなしで上書き）。
- 理由: 今は、版が上がると手直しが上書きされる。A なら黙って動きが変わらない。代わりに、手直しした要素の本体には同梱の直しが届かない（本体が読む先のファイルの直しは届く）。

### 3. 同梱の要素の編集画面

- **A（勧める）: 本体は読むだけにし、「このサイトで手直しする」ボタンを置く。** 押すと本体が DB に切り替わり、今までどおり編集できる。「同梱のものに戻す」ボタンで戻せる。
- B: 今までどおりすぐ書き換えられ、保存したときに同梱と違えば自動で DB に切り替わる。
- C: 読むだけにし、手直しは複製して行う。
- 理由: 手直しを始めると同梱の直しが届かなくなるので、本人が選んで切り替える形がよい。FTP なしで直せる利点は残る。プロパティ・説明・カテゴリーなどは、どの案でも今までどおり編集できる。

## Progress

- [x] (2026-12-29) 実行の経路・キャッシュ・インストーラー・過去の版の本体を調べ、`eval()` と `include` の違いを PHP 7.4・8.5 で確かめる
- [x] (2026-12-30) 「本人に確かめる点」の 3 つを決める（すべて A。計画は変えない）
- [x] (2026-12-30) M1: 手直しを見分け、アップデートで黙って上書きしない
- [x] (2026-12-30) M2: 同梱の本体をファイルから実行する（編集画面の切り替えを含む）
- [x] (2026-12-30) M3: アップデートで、同梱の要素の行をその場で更新する（プラグインの控えを増やさない）
- [x] (2026-12-29) M4: 置き場所の決まりを文書にし、#2183 を閉じる

## Surprises & Discoveries

確かめた元は `origin/main` の 60e2c67ff（1.4.0-beta.2）。

1. **本体を DB から読んで実行に渡す所は 7 か所。** スニペットは要求ごとに DB から全件を読み、ファイルには書き出さない。`snippet.siteCache.idx.php` はもう無い。

   | 経路 | 本体を読む所 | 実行する所 |
   | --- | --- | --- |
   | `[[名前]]`・`[!名前!]` | `DocumentParser::setSnippetCache()`（要求の始めとキャッシュの作り直しのあと） → `snippetCache` | `evalSnippet()` |
   | `runSnippet()` で `snippetCache` に無いとき | `runSnippet()` の中の `select` | `evalSnippet()` |
   | 修飾子 `[*pagetitle:名前*]` | `snippetCache`、無ければ `ex_modifiers.php` の `getSnippetFromDB()` | `executeEvalCode()` |
   | プラグイン | `synccache::_get_plugins()` → `temp/cache/plugin.siteCache.idx.php` → `pluginCache` | `evalPlugin()` |
   | プラグインで `pluginCache` に無いとき | `setPluginCache()` | `evalPlugin()` |
   | モジュール（a=112） | `execute_module.processor.php` の `select`（キャッシュなし） | `evalModule()` |
   | TV の入力欄 `input:<型>` という名前のスニペット | `document.parser.tv.trait.php` の `select` | その場の `eval()` |

   `siteCache.idx.php` に入るのは、イベントとプラグイン名の対応だけ。

2. **同梱の本体は、ほとんどが読み込みだけ。** 関数やクラスの定義、`__FILE__`・`__DIR__` を使うものは無い。

   | 要素 | 本体 | `return` |
   | --- | --- | --- |
   | Ditto・Wayfinder・WebLogin | `require`・`include` の 1 行だけ | あり |
   | eForm | 説明のコメントと `include` の 1 行 | あり |
   | TinyMCE 7（プラグイン） | `require` の 1 行だけ | **なし** |
   | Doc Manager（モジュール） | `include` の 1 行だけ | **なし** |
   | TopicPath | クラスを読み、`new` して `getTopicPath()` を返す 3 行 | あり |
   | Forgot Manager Login | クラスを読み、`new` して `run()` する 3 行 | **なし** |
   | ManagerManager | パスを変数に入れ、クラスを読んで `run()` する 4 行 | **なし** |
   | Quick Manager+ | 管理画面のセッションを見て、版を引数に足し、`run()` する | **なし**（途中に `return;`） |

   長い処理が本体に直接入っているものは無い（1.1.0J 以前の eForm・WebLogin・Forgot Manager Login などにはあった）。

3. **`eval()` と `include` の違い**（`php:7.4-cli`・`php:8.5-cli` で同じ結果）。

   | 点 | `eval()` | `include` |
   | --- | --- | --- |
   | 変数（`$modx`・展開した引数）、`$this`、非公開メソッド | 見える | 同じ |
   | `return` が無いとき | `null` | **整数の 1**。何もしないと画面に「1」が出る |
   | `return;`、`echo` した出力、例外 | — | 同じ |
   | 関数の定義を含む本体を 2 回実行 | Fatal error | 同じ |
   | `__FILE__`・`__DIR__`、エラーのファイルと行 | `... : eval()'d code` と、`<?php` を除いた行 | 実際のファイルと行 |
   | 先頭の `<?php` | 付けられない | 要る |
   | OPcache | 通らない | 通る（8.5 で一覧に載るのを確かめた） |
   | ファイルが無いとき | — | 警告を出して `false` |

   エラーの記録（`phpError()`）は、読めるファイルのときだけ、その行のコードを添える。`include` にすると添うようになる。

4. **1.3.0J から main まで、10 件の本体の指紋は全部同じ。** 1.3 系から上げるサイトでは、手直しの無い行をそのままファイルへ切り替えられる。1.2.6J では ManagerManager・Quick Manager+・WebLogin・eForm の 4 件だけが違う。`release-*` の全タグでは、今と違う古い本体が 68 種類ある。指紋は PHP 7.4・8.0・8.5 で同じ値になった。

5. **版の比較は、本体をファイルにしてもなくならない。** 説明・プラグインのイベントの紐付け・モジュールの `enable_sharedparams` も DB の行に写しているため。#586 の本文の「版の比較・入れ直しが要らなくなる」は、本体の分だけに当たる。

6. **今の手直しの扱い。** 版が同じなら残る。版が違うと、スニペットとモジュールは控えなしで上書きされ、プラグインは前の行が無効の控えになる（`EvoElementInstaller`）。手直しを見分ける処理は無い。名前が同じ行は、本体が違っても `20261207_170000_element_manifest_properties` が manifest.json につなぐ。このため `manifest_path` では手直しを見分けられない。

7. **`EvoSetup::upgrade()` の順番**は、入れ直しの見立て（`elementPlan()`）→ マイグレーション → 要素の入れ直し。見立ての時点では、マイグレーションで足す列がまだ無い。

8. **反映の条件。** キャッシュにプラグインの本体が入っているので、今は本体を直してもキャッシュを消すまで届かない。`include` にすれば、本体の変更は次の実行から効く（OPcache の確認の間隔だけ遅れることがある）。作成済みのページのキャッシュは今と同じく残る。アップデーター・`php evo.php migrate`・管理画面の保存・`cache:clear` は消すが、FTP や `git pull` だけでは消えない。

9. **`assets/` の PHP を直接開いたとき。** 同梱のスニペット・プラグイン・モジュール・テンプレートなどの PHP 107 ファイル（TinyMCE 本体を除く）を、1 つずつ `php:8.4-cli` で実行した。文字を出したのは 5 ファイルで、どれも 40 バイトに満たない。29 ファイルは定数や関数が無くてエラーか警告になる。`display_errors` が有効なサーバーでは、エラーの文にパスが出る。

10. **M1 の手順 1 の前提は成り立った（2026-12-30）。** 1.2.6J と 1.3.4J を新規にインストールした DB の本体は、タグの雛形から取り出したものと 10 件ともバイト単位で同じ。過去の本体は、今の本体を除いて 68 件。

11. **1.2 系の手直しした本体は、WebLogin だけ、フォルダーを入れ替えて上げると動かない（2026-12-30）。** 1.2.6J の本体が読む `weblogin/crypt.class.inc.php` が今の版に無いため、そのページが 500 になる（システムログにファイル名が残る）。ファイルを上書きして上げたときは古いファイルが残るので動く。手直しした eForm は、どちらの上げ方でも表示と送信が動く。戻すには、更新の画面で WebLogin をチェックして同梱のものに替えるか、編集画面で `require_once` の行を消す。M2 の「同梱のものに戻す」があれば、`install/` を使わずに戻せる。

12. **WebLogin のボタンの文字が、上げると空になる（2026-12-30）。** 手直しの有無によらず main でも起きる。プロパティの移行が原因で、#2556 で直す。

13. **プラグインは、キャッシュを作ったあとで本体のファイルが消えると、ページと管理画面が 500 になった（2026-12-30）。** キャッシュには include の 1 行と読めた時点のプロパティが入るので、実行のときにファイルを確かめていなかった。`include` の前に `DocumentParser::canRunElementFile()` で確かめ、その要素だけを飛ばしてログに理由を残す形にした。

14. **バージョンが同じ要素は、手直ししていても更新の画面に出ない（2026-12-30）。** 入れ直しの対象でないため。同梱のものにするには、編集画面の「同梱のものに戻す」を使う。

15. **重なった有効な行や旧名の行があると、手直しが黙って同梱のファイルに替わった（2026-12-30）。** 整理のための `update` を、手直しを見る前に返していた。決定 2 の「上書きしない」に合わないので、この場合も `user_modified` にした。見る行も、実行される最新の行にそろえた。

16. **無効な行しか無いプラグインを選んだとき、設定値は引き継がれていなかった（2026-12-30）。** M3 の手順 3 の「今と同じ」は誤り。設定値が失われない側を選び、無効な最新の行を有効にして使う。

## Decision Log

- 2026-12-29 Claude: **本体は `include` し、呼び出しの 1 行だけを今の `eval()` に渡す。** `file` の行では、本体の代わりに次の 1 行を `snippetCache`・`pluginCache` に入れる。

      return evo()->elementFileResult(include MODX_BASE_PATH . 'assets/snippets/ditto/snippet.php');

  7 つの経路の実行側・エラーの扱い・変数の渡し方を変えずに済む。`$modx->snippetCache` の中身を自分で `eval()` する外部のコードも、同じファイルを実行する。代案: `evalSnippet()` などにファイル用の分岐を足す。公開のメソッドの引数が変わり、4 か所に同じ分岐ができるので採らない。ファイルを読んで `eval('?>' . …)` する案は、行番号と OPcache の利点が無いので採らない。DB で動く要素が残るあいだは、`eval()` 自体は要る。
- 2026-12-29 Claude: **`elementFileResult()` は整数の 1 だけを `null` にする。** `include` では「`return` が無い」と「`return 1;`」を区別できない。同梱の本体に `return 1;` は無い。整数の 1 を返したい本体は `return '1';` と書く決まりを文書に書く。代案: `return` の無い 5 件に `return` を足す。1.3 系の本体と指紋が変わり（Surprises の 4）、版も上げることになるので採らない。
- 2026-12-29 Claude: **この計画では、同梱の本体のファイルを変えない。** 理由は同じ。
- 2026-12-29 Claude: **どちらを実行するかは、新しい列 `body_source`（`'file'` か `'db'`。既定は `'db'`）に持つ。** 実行のたびに比べると遅く、切り替わったことに気づけない。列の無い行（古いバックアップ・ゴミ箱の行）は `'db'` とみなし、今までの本体で動く。
- 2026-12-29 Claude: **ファイルを読めないとき、DB の本体で代わりに動かさない。** 今の「読めない manifest.json」と同じく動かさず、ログにエラーを残す。
- 2026-12-29 Claude: **DB の本体の列は消さず、`file` の行では実行に使わない。** 前の版のファイルへ戻したときに動くこと、一覧の「内容」の検索、手直しの保管のため。「同梱のものに戻す」では `body_source` だけを変え、手直しした本体を列に残す。もう一度「手直しする」を押すと、残した本体から続けられる。
- 2026-12-29 Claude: **手直しの判定は指紋で行う。** 今の同梱の本体か、過去の版の本体のどれかと同じなら手直しなし。過去の指紋は `manager/includes/setup/bundled_element_bodies.php` に置き、`release-*` タグからスクリプトで作る。版の列だけでは、手直しと古い本体を区別できない。
- 2026-12-30 本人: **手直しした本体は、アップデートで上書きしない**（確かめる点の 2 の A）。
- 2026-12-29 Claude: **チャンク・テンプレート・TV は対象にしない。** 同梱の `mm_rules`・`Bootstrap` は、利用者が書き換えて使うひな形で、アップデートでも上書きしない（`upgrade` の既定が `false`）。TV に本体は無い。
- 2026-12-29 Claude: **ファイルの変更を調べてページのキャッシュを消す仕組みは入れない。** 同梱のファイルが変わるのはアップデートのときで、キャッシュはそこで消える。本体が読む先のファイルは、今も同じ条件で動いている。#586 の案（管理画面を開いたときに比べる）は、利用者の要素を扱う段階で入れる。
- 2026-12-29 Claude: **公開側の早い返し（`index.php` のフルページキャッシュと条件付き GET）には触れない。** 本体のファイルは、その要素を実行するときだけ読む。
- 2026-12-29 Claude: **本体を変えたら `version` を上げる決まりは残す。** 説明・イベントの更新と、1.3 系からの直接のアップデートに要る。
- 2026-12-29 Claude: **利用者の要素の置き場所は方向だけ決める。** `assets/elements/`（決定済み）に置き、PHP は `.php`、HTML も URL で中身が出ない形（`EvoGuardedFile` と同じ考え方）にする。次の段階の計画で確かめる。

## Outcomes & Retrospective

M1（#2557）・M2（#2571）・M3（#2585）・M4 を終え、#2553 を閉じた（2026-12-30）。同梱のスニペット・プラグイン・モジュールはファイルから実行され、サイトで変えたコードはアップデートで上書きされない。関連して、WebLogin の文字が消える不具合を #2561 で直した。

- 画面の文言は、レビューで「手直しする」を「カスタマイズする」、「同梱のもの」を「標準のコード」に変えた。この計画の本文は、書いたときの言葉のまま残す
- 切り替えは CLI（`php evo.php element:body`）でもできるようにした
- 利用者が作った要素とチャンク・テンプレートは、#586 に残る

## Context and Orientation

manifest.json と `manifest_path` の列は 1.4 からで、1.3 系には無い。仕様は `assets/docs/element-manifest.md`、キャッシュは `assets/docs/cache-mechanism.md` の「要素のプロパティ」、アップデートの決まりは `assets/docs/migrations.md` の「同梱の要素の manifest.json」。

- `manager/includes/traits/document.parser.element-exec.trait.php`: スニペットとプラグインの読み込みと実行。
- `manager/includes/cache_sync.class.php`: `_get_plugins()` がプラグインのキャッシュを書く。
- `manager/includes/extenders/ex_modifiers.php`: スニペットを修飾子として呼ぶ経路。
- `manager/processors/module/execute_module.processor.php`: モジュールの実行。
- `manager/includes/element_installer.class.inc.php`: `compare()` が入れ直すかを見立て、`install()` が DB に書く。
- `manager/includes/setup.class.inc.php`: `EvoSetup::upgrade()`・`selectedByDefault()`。Web と CLI の両方が通る。
- `manager/includes/element_manifest.class.inc.php`: `fromFile()`・`file()`・`directoryPath()`・`body()`。
- `manager/includes/element_properties.class.inc.php`: `runtimeValues()` が manifest.json を 1 回の要求で 1 度だけ読む。読めなければ `null` を返し、要素は動かない。
- `manager/includes/migrations/20261209_120000_link_bundled_element_copies.php`: 指紋の作り方の先例。

影響する処理: `parseDocumentSource()` のスニペットの展開と、`invokeEvent()` を通る全部のプラグイン。`executeParser()`・`prepareResponse()`・`postProcess()` の流れと、ページのキャッシュの形は変えない。

## Plan of Work

先に手直しを守る（M1）。これが無いと、ファイルからの実行に切り替えたときに手直しが消える。次に実行を切り替える（M2）。編集画面を同じ PR に入れるのは、画面で直しても動きが変わらない状態を作らないため。最後に、切り替えで要らなくなった入れ直しを減らす（M3）。M4 は文書だけで、ほかの段階を待たない。

段階ごとに 1 つの PR にし、それぞれ単独で main に入れられる。M1 だけでも、手直しがアップデートで消えなくなる。

## Concrete Steps

ブランチは段階ごとに `origin/main` から切る。最後の PR だけを `gh issue develop` で Issue に紐づけ、ほかは紐づけず本文に `Refs` と書く。

### M1: 手直しを見分け、アップデートで黙って上書きしない

1. 前提を確かめる。1.2.6J と 1.3.4J をそれぞれ Docker で新規にインストールし、DB の本体の指紋を、タグのファイルから作った指紋と比べる。期待: 10 件とも一致。違えば、インストーラーが本体を変える所を調べ、指紋の作り方を直してから進む。
2. `manager/includes/element_body.class.inc.php` を新しく作り、`EvoElementBody` を置く。
   - `fingerprint(string $body): string`: 先頭の `<?php` を外して `token_get_all()` に通し、開始タグ・空白・コメント・DocBlock を除いた字句の文字列を `"\x1f"` でつないで `sha1()` にする。字句の番号は PHP の版で変わるので入れない。
   - `isBundled(EvoElementManifest $manifest): bool`: 種類がスニペット・プラグイン・モジュールで、`name` が `modxcms-jp/` で始まり、`file` がある。
   - `isBundledBody(EvoElementManifest $manifest, string $body): bool`: 今の本体か、過去の本体の指紋と同じ。
3. `.github/scripts/bundled-element-bodies.php` を作り、`release-*` タグの本体（古いタグは `install/assets/<種類>/*.tpl`、1.0.7J-r1 から 1.3 系は `assets/` の `*.install_base.tpl`、1.4 からは manifest.json の `file`）から指紋を集めて `manager/includes/setup/bundled_element_bodies.php` に書く。古い雛形の本体は `EvoElementInstaller::legacyBody()` で取り出す。期待: 今の本体を除いて 68 件。
4. `.github/scripts/element-version-lint.php` に、比べるタグの本体の指紋が今の本体とも一覧とも違えば違反にする確かめを足す。
5. `EvoElementInstaller::compare()`: 版が違い、有効な行の本体が `isBundledBody()` でなければ `user_modified` を返す。版が同じときは今までどおり `same`。同名の有効なプラグインが 2 件以上あるとき・旧名の有効なプラグインがあるときも、手直しされていれば `user_modified`（M3 で直した。それまでは `update`）。同梱でない要素は今までどおり。
6. `EvoSetup::selectedByDefault()` に `user_modified` を足す。`installElements()` は、入れなかった手直しの要素の名前を、ゴミ箱の要素（`trashed`）と同じ形で返す。`install/actions/options.php` の理由の表に文言を足し、結果の画面と `php evo.php migrate` の出力に名前を出す。
7. スニペット・プラグイン・モジュールの編集画面の「設定」タブ（`EvoElementPropertiesForm::render()`）に、同梱の要素のときだけ「本体」の行を出す。値は「同梱のものと同じ」「以前のバージョンのもの」「このサイトで手直しあり」。
8. 文言は `manager/includes/lang/` と `install/langs/` の日本語・英語に足す。

コミットの案: `feat(element): 同梱の要素の手直しを見分け、アップデートで上書きしない`

### M2: 同梱の本体をファイルから実行する

1. `manager/includes/setup/create_tables.sql` の `site_snippets`・`site_plugins`・`site_modules` に、`body_source varchar(8) NOT NULL DEFAULT 'db'` を `manifest_path` の次に足す。
2. マイグレーション `<日時>_run_bundled_elements_from_files.php` を作る。列を足し、`isBundled()` の manifest.json につながる行のうち、本体の指紋が**今の**同梱の本体と同じ行だけを `'file'` にする。無効なプラグインの控えと複製も含む。過去の版の本体は切り替えない（更新の画面でチェックを外した人の行を変えないため）。ログには、切り替えた行と、手直しなどで残した行の種類・名前だけを書く。
3. `DocumentParser` に `elementFileResult($value)` を足す（整数の 1 なら `null`、ほかはそのまま）。
4. `EvoElementBody::code(string $type, array $row): string` を作る。`($row['body_source'] ?? 'db')` が `'file'` でなければ本体の列を返す。`'file'` なら、manifest.json の場所と `file` から上の 1 行を作る。パスは `var_export()` で入れる。manifest.json を読めないときは `return '';` を返す（`runtimeValues()` が `null` なので実行されず、理由はログに残る）。manifest.json の読み込みは `EvoElementProperties` の要求ごとの控えを使う。
5. Surprises の 1 の 7 か所で、本体の列の代わりに `code()` を使う。`document.parser.tv.trait.php` は、`snippet` の列だけでなく行全体を読む。
6. `EvoElementInstaller`: 同梱の要素を入れるときに `body_source` を `'file'` にする。新しい行には本体の写しも入れる。すでに `'file'` の行では本体の列を書かない（保管した手直しを消さないため）。`compare()` は、`'file'` の行なら本体を見ずに版だけを比べる（列に手直しが残っていても `user_modified` にしない）。
7. `EvoElementTypes` の 3 種類の `copy_fields` に `body_source` を足す。
8. 編集画面: `'file'` の行では、本体の欄にファイルの中身を読み取り専用で出し、`name` を付けない。3 つの保存の処理は、保存する行が `'file'` なら本体の列を書かない。本体が送られてきたら（切り替える前に開いた画面など）、保存せず理由を出して編集画面へ戻す。
9. 切り替えの処理 `manager/processors/element/element_body.processor.php` を作る。
   - アクション番号 153 を使い（151・152 は #674、310 は #2532 が使う）、`manager/index.php`・`csrfProtectedActions()`・`actionlist.inc.php` に足す。形は a=137 の `generate_manifest.processor.php` に合わせ、`canSaveElement($type, 'edit')` を確かめる。
   - 「手直しする」: 列の本体が `isBundledBody()` なら今のファイルの本体を列に入れ、違えば（前の手直し）列の本体を使う。`'db'` にする。
   - 「同梱のものに戻す」: `'file'` にする。列は変えない。
   - どちらも管理操作ログに残し、`evo()->clearCache()` を呼び、知らせを出す。ボタンは `data-evo-post` と `data-evo-confirm` を使う。
10. `EvoElementList::rows()` とモジュールの一覧に、同梱の要素が `'db'` で動いているときの印を足す。
11. 文書: `element-manifest.md`（実行の決まり、`return` と整数の 1、本体に関数を直接書かないこと、`body_source`）、`cache-mechanism.md`、`events-and-plugins.md`、`migrations.md`。

コミットの案: `feat(element): 同梱の要素の本体をファイルから実行する` と `feat(manager): 同梱の要素の本体を手直しに切り替えるボタンを足す`

### M3: 同梱の要素の行をその場で更新する

1. `EvoElementInstaller::install()` で、同名の行がある同梱の要素は、種類によらず同じ行を更新する。書くのは説明・`version`・`manifest_path`・`properties`（今の引き継ぎ方のまま）・`enable_sharedparams`・`body_source='file'`。`'db'` の行を同梱のものに替えるときも本体の列は書かないので、手直しした本体が残る（M2 までは、選んで更新すると列が上書きされる）。
2. プラグインは、有効な最新の行を同じ ID のまま更新する。同名の有効な行がほかにあれば無効にし、`legacyNames` の扱いは今のまま。イベントは manifest.json のものにそろえ、実行順を引き継ぐ。`bindEvents()` は、前の実行順を読み終えてから古い紐付けを消す順にする。
3. 無効な行しか無いとき（`user_disabled`）に選んだ場合と、ゴミ箱から戻した場合も、結果が今と同じ（有効になり、設定値と実行順を引き継ぐ）になるようにする。
4. 同梱でない要素と古い雛形は、今の書き方のまま残す。
5. `migrations.md` と `element-manifest.md` の「インストーラー」を直す。

コミットの案: `refactor(element): 同梱の要素のアップデートを同じ行の更新にする`

### M4: 置き場所の決まり（#2183）

1. `assets/docs/file-storage.md` に、確かめる点の 1 で決めた決まりを書く。A の場合: 同梱のコード・定義・素材は `assets/<種類>/<名前>/` に一緒に置く。`assets/` に置く PHP は、直接開かれても処理を始めない（クラスや関数の定義だけにするか、`MODX_BASE_PATH` が無ければ終わる）。秘密の値は書かない。
2. `element-manifest.md` の「置き場所」から参照する。
3. `[(template_url)]` と、標準テンプレートの `<base>` を外すかは、別の Issue を起票する。

コミットの案: `docs(storage): assets に置くコードと素材の決まりを書く`

### 各段階で共通のコマンド

リポジトリのルートで動かす。

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.4-cli vendor/bin/phpunit
    php .github/scripts/element-manifest-lint.php
    php .github/scripts/element-version-lint.php

期待: テストは全部通り、lint は違反なし。lint も検証用イメージの `php` で動かす。画面と DB の確認は `adaptive-validation-runner` スキルに従う。配布 zip の大きさを `build-release-zip.sh` で測り、PR に前後の差を書く。

## Validation and Acceptance

### 手直しとアップデート（M1〜M3）

| 上げる前のサイト | 期待する結果 |
| --- | --- |
| 新規インストール | 10 件とも `file`。ページと管理画面が今と同じに動く |
| 1.3.4J・手直しなし | 10 件とも `file`。Ditto・Wayfinder・eForm・TopicPath・WebLogin の出力が、上げる前と同じ |
| 1.3.4J・Ditto を手直し（版は同じ） | `db` のまま手直しで動く。編集画面に「手直しあり」 |
| 1.3.4J・eForm を手直し（版が違う） | 更新の画面で理由つきでチェックが外れ、上げたあとも手直しで動く。CLI でも同じで、名前が出力される |
| 同じサイトで eForm をチェックして更新 | 同梱のものになる。M3 のあとは「手直しする」で元の手直しに戻せる |
| コメントだけの変更、CRLF の改行 | 手直しなしとみなし、`file` |
| 1.2.6J・手直しなし | 過去の本体と分かり、4 件（ManagerManager・Quick Manager+・WebLogin・eForm）も入れ直されて `file` |
| 1.2.6J・eForm を手直し | `db` のまま動く。動かないときはログに理由が残る。結果を PR に書く |
| 複製した Ditto、無効なプラグインの控え | 本体が同じなら `file`。複製も今と同じ出力 |
| 名前が同梱と同じ自作の要素 | 手直しと同じ扱い。動きが変わらない |
| 1.4.0-beta.2 から | 1.3.4J と同じ結果 |
| マイグレーションを 2 回流す | 2 回目は何も変わらない |

### 実行（M2）

| 経路・状態 | 期待する結果 |
| --- | --- |
| Surprises の 1 の 7 つの経路（`file` の行と `db` の行） | main と同じ出力。TV の経路は、`input:` で始まる名前にした複製で確かめる |
| `return` の無い 5 件 | 画面にもプラグインの出力にも「1」が出ない |
| 本体のファイルで警告・例外 | システムログに実際のファイルと行が残る |
| 本体のファイルを消す・読めない権限にする | その要素だけ動かず、エラーがログに残る。DB の本体では動かない。ほかのプラグインは動く |
| キャッシュを作ったあとでファイルを消す | ページは出て、警告がログに残る |
| `assets/` がサイトの外を指すリンクの下にある | manifest.json の今の決まりと同じ |
| 本体のファイルを書き換える | プラグインもキャッシュを消さずに次の実行から変わる（OPcache の間隔のあと） |
| `cache_type` 2 と条件付き GET | 早い返しで読むファイルの一覧（`get_included_files()`）が main と同じ |

どれも PHP 7.4 と 8.4 で確かめ、PHP のエラーログに新しい警告が無いこと。

### 画面（M2）

- 保存の権限がある人は「手直しする」→ 編集 → 保存 → 「同梱のものに戻す」→ もう一度「手直しする」と進めて、手直しが残っている。
- 保存の権限が無い人にはボタンが出ず、URL を直接送っても断られる。GET では動かない（405）。
- 手直しに切り替える前に開いた画面から保存しても、本体は変わらず、理由が出る。
- `file` の行で、プロパティ・説明・カテゴリーを保存できる。

### アップデート（M3）

- プラグインの版を試しに上げて更新すると、ID・設定値・カテゴリー・実行順が同じで、行が増えない。
- 同じ名前の有効なプラグインが 2 件あるサイトと、旧名の TinyMCE が有効なサイトで、有効な行が 1 件になる。
- 同梱でない要素と古い雛形の結果が main と同じ。

### 置き場所（M4）

`/doc-audit` で問題が無く、#2183 の「考えること」の 3 点に、文書か新しい Issue で答えがある。

## Idempotence and Recovery

- マイグレーションは、`body_source` が `'db'` で本体が今の同梱と同じ行だけを変える。途中で止まっても、流し直せば残りから続く。あとで「手直しする」に切り替えた行は、マイグレーションが記録済みなので戻らない。
- M2 で問題が出たサイトは、その要素を「手直しする」に切り替えれば、同梱の本体のまま DB から動く。
- 前の版へ戻すときは、ファイルと DB のスナップショットを戻す。ファイルだけを戻しても、本体の列が残っているので前の版で動き、`body_source` の列は使われない。
- PR を取り消すときは、列を残したままコードだけを戻してよい。

## Artifacts and Notes

- Issue: #2553（M1〜M3。#586 の子）、#2183（M4。閉じた）
- 親: #586（利用者の要素の段階が残るので、この計画では閉じない）、#2076
- 前の計画: `.agent/plans/archive/2026-12-16-element-manifest.md`（#2075）、`.agent/plans/archive/2026-12-10-element-arg-defaults.md`
- ブランチ・PR: M1 は `feat/2553-element-body-m1`（#2557。マージ済み）、M2 は `feat/2553-element-body-m2`（#2571）、M3 は `feat/2553-element-body-m3`（M2 の上に積む。#2585）。#2556 は #2561 で直した

まだ確かめていないこと:

- 読み取り専用の本体の欄が、コードの色分けのプラグインを入れたサイトでも書き換えられないか
- 本体の実行を `include` に変えたときの、実際のサイトでのログの形（関数だけの実験では確かめた）

次の段階（この計画の外）: 利用者が作った要素、チャンク・テンプレート、管理画面からファイルへの書き込み、名前の変更に伴うファイルの中のタグの書き換え、ファイルの変更に気づく仕組み、外から入れた manifest.json つきの要素。

## Interfaces and Dependencies

- 新しいクラス `EvoElementBody`: `fingerprint()`・`isBundled()`・`isBundledBody()`（M1）、`code()`（M2）。
- 新しいメソッド `DocumentParser::canRunElementFile($file)`・`elementFileResult($value)`（M2）。
- 新しい列 `body_source`（`site_snippets`・`site_plugins`・`site_modules`。M2）。
- 見立ての新しい値 `user_modified`（`EvoElementInstaller::plan()`。M1）。
- 変えないもの: `evalSnippet()`・`evalPlugin()`・`runSnippet()`・`invokeEvent()` の引数と戻り値、`snippetCache`・`pluginCache` の形（本体の文字列、`名前Props`、`名前ErrorReporting`）、イベントの一覧、manifest.json の書式。
- 外部のコードへの影響: 同梱の要素の本体を `snippetCache` や DB の列から読んで文字列として調べるコードは、`snippetCache` では呼び出しの 1 行を、列では古いかもしれない本体を見る。DB の列を直接書き換えても、`file` の行の動きは変わらない。文書に書く。
- 新しいライブラリと、必須の CLI は無い。
