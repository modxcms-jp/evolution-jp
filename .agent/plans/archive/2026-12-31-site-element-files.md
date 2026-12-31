# ExecPlan: サイトで作った要素の本体を、選んだものだけファイルで管理する

> **保留（2026-12-31 メンテナーの決定）。** サイトで作った要素を 1 つずつファイルで管理する計画は進めない。将来は、要素をパッケージにまとめ、マーケットや zip ファイルからインストールする形を考えているので（#2602）、要素とファイルを 1 つずつ結びつける仕組みを先に入れると二重になる。再開するときは、パッケージの単位で考え直す。
>
> DB を正本にして作り直した設計と実装は、マージせずに閉じた PR #2599（ブランチ `feat/586-save-elements-to-files`）にある。この計画は、作り直す前の設計のまま残している。main に入っていた M1（PR #2590）と、管理画面の「manifest.json を作成」は取り除いた。

## Purpose / Big Picture

サイトで作ったスニペット・プラグイン・モジュール・チャンク・テンプレートの本体を、選んだものだけ `assets/elements/` のファイルで管理できるようにする。git や FTP で直したファイルがサイトに反映され、変更の差分を PR で見たり、`git revert` で戻したりできる。管理画面の編集画面からも今までどおり直せる。

何も選ばないサイトは、今までどおり DB の本体で動く。#586 の最後の段階で、同梱の要素の段階（#2553）は終わっている。

用語:

- 要素（画面では「エレメント」）: スニペット・プラグイン・モジュール・チャンク・テンプレート・テンプレート変数（TV）。TV には本体が無いので対象にしない。
- 本体: 要素の PHP コードか HTML。DB の列は `site_snippets.snippet`・`site_plugins.plugincode`・`site_modules.modulecode`・`site_htmlsnippets.snippet`（チャンク）・`site_templates.content`。
- サイトの要素: 同梱でない要素。manifest.json の `name` が `modxcms-jp/` で始まらないもの。
- 写し: ファイルを正本にした要素の、DB の本体の列。ファイルから同期する。
- 同期: ファイルの本体を写しへ書き、キャッシュを消すこと。
- 守りの行: ファイルの 1 行目に置き、URL で直接開かれたときに何も出さずに終わらせる行。

## Progress

- [x] (2026-12-30) 本体を読み書きする所、公開側の早い返し、manifest.json の書き出し、複製・名前の変更を調べる
- [x] (2026-12-30) 切り替え方と画面での編集を本人が決める（Decision Log）
- [x] (2026-12-30) M1: ファイルの形・読み書き・同期の土台を作る（画面からは使えない）
- [ ] M2: 編集画面と CLI から、ファイルでの管理に切り替えて編集できるようにする
- [ ] M3: ファイルの変更に気づいて反映する
- [ ] M4: 複製・名前の変更・削除・ゴミ箱をそろえ、文書を仕上げる

## Surprises & Discoveries

確かめた元は `origin/main` の 8ceb59b3b（コードを読んで確かめた。動かしてはいない）。

1. **実行の側はほぼそのまま使える。** `EvoElementBody::code()` は `body_source` の列だけを見て、同梱かどうかを見ない。切り替えの入口（`bundledManifest()`）と、編集画面・インストーラーが `isBundled()` で同梱だけに絞っている。
2. **`body_source` の列は、チャンクとテンプレートの表に無い。**
3. **本体のファイルを書く処理は無い。** `EvoElementManifestWriter` は manifest.json だけを書き、`file` のキーも入れない。
4. **PHP をそのまま置くと、URL で開いたときに実行される。** 同梱の本体は読み込みの 1 行がほとんどだが、サイトの本体には何が書いてあるか分からない。HTML も、非公開のチャンクの中身がそのまま見える。
5. **複製は `manifest_path` と `body_source` を写す**（`EvoElementTypes` の `copy_fields`）。このままだと、2 つの要素が同じファイルを共有し、片方を直すともう片方も変わる。
6. **名前を変えたときのタグの書き換え**（`ManagerAPI::renameElementTags()`）は、`site_templates.content`・`site_htmlsnippets.snippet` を SQL の `REPLACE` で直す。ファイルには届かない。
7. **チャンクは要求ごとに公開中の全件**（`hasChunk()`）、**テンプレートはキャッシュの無い要求ごとに全件**（`_getTemplateCode()`）を DB から読む。`$modx->chunkCache` は公開のプロパティで、外部のコードが直接読むことがある。
8. **管理画面にログイン中の人は、公開側の早い返しを通らない。** `evo_is_full_page_cache_request()` と `conditional_get.inc.php` は、`$_SESSION['mgrValidated']` があれば通常の処理に回す。早い返しに手を入れずに、変更を調べられる。
9. **ファイルブラウザーの守る場所**（`PathGuard::protectedPathsFor()`）に `assets/elements/` が無い。`file_edit` だけを持ち `save_snippet` を持たない人が、スニペットの PHP を書き換えられることになる。
10. **`.gitignore` に `/assets/elements/` がある。** 本体のリポジトリのためのもので、`.gitattributes` の `export-ignore` により配布 zip には入らない。サイトの git で追跡する妨げにはならない（本体のリポジトリを clone して作ったサイトだけは、自分で外す）。
11. **本体の構文エラーは、実行の側で受け止められる**（`document.parser.element-exec.trait.php` の `catch (\Throwable)`）。DB のスナップショットを戻したあとは、`backup_manager.class.inc.php` が `clearCache()` を呼ぶので、M3 の同期が動く。
12. **守りの行の後ろに置けない本体は 3 通り**（M1 で PHP 7.4・8.4 を動かして確かめた）。先頭の開始タグ（Parse error）、`namespace` の宣言、`declare` の `strict_types`・`encoding`（Fatal error）。`namespace\foo()` の呼び出しと `declare(ticks=1)` は動く。PHP 7.4 で OPcache が無いときだけ `namespace` が動くが、一律に断る。
13. **この Fatal error は、実行の側で受け止められない。** FTP や git で直接 `namespace` などを書いたファイルは、その要素を使うページを止める。M3 で扱う。
14. **フォルダーの改名で、守る場所の外から中身を持ち込めた**（M1 の自己レビューで見つけ、再現した）。`assets/elements/` がまだ無いサイトで、`assets/x/snippet/…` を作って `x` を `elements` に変えると通った。改名先が守る場所の親になるときも断る形にした。

## Decision Log

- 2026-12-30 本人: **選んだものだけをファイルにする。** 編集画面のボタンか CLI の一括変換で選ぶ。既存の要素も新しく作る要素も、既定は DB のまま。
- 2026-12-30 本人: **ファイルにした要素も、編集画面から書き換えられる。** 権限は今の保存と同じ。開いているあいだにファイルが変わっていたら、上書きせずに知らせる。
- 2026-12-30 Claude: **DB だけで動く要素を廃止しない。** 切り替えが任意なので、2 通りが並ぶ。どちらが正本かは `body_source` の 1 か所で決まり、編集画面と一覧に出す。
- 2026-12-30 Claude: **ファイルに書けないときは、切り替えない・保存しない。** 理由を出し、DB だけを変えて済ませない。書けないサイトは DB のまま使える。
- 2026-12-30 Claude: **ファイルの名前は `snippet.php`・`plugin.php`・`module.php`・`chunk.php`・`template.php`。** 置き場所は今の manifest.json と同じ `assets/elements/<種類>/<ディレクトリ名>/`。
  - PHP の本体の 1 行目は `<?php defined('MODX_BASE_PATH') || exit;`。続きが DB の本体と同じになる。
  - HTML の本体の 1 行目は `EvoGuardedFile::GUARD`（`<?php __halt_compiler(); ?>`）。続きが HTML そのもの。
  - 代案の `chunk.html` は、URL で中身が見える。`.htaccess` で守る案は、効かないサーバーがあるので採らない（`file-storage.md` の決まり 5）。
  - 同梱のものと外から入れた要素の `chunk.html`・`template.html` は今のまま読む。
- 2026-12-30 Claude: **先頭に置くしかない `namespace` と `declare(strict_types=1)` を含む PHP の本体は、切り替えを断る。** 守りの行の後ろに置くと Fatal error になる。字句（`T_NAMESPACE`・`T_DECLARE`）で見分け、理由を出す。
- 2026-12-30 Claude: **PHP はファイルを実行し、チャンクとテンプレートは写しを表示する。**
  - PHP は #2553 の仕組みがそのまま使え、エラーの行が実際のファイルを指し、OPcache も効く。
  - HTML は、写しを読めば公開側の経路・`chunkCache` の形・表示の速さが変わらず、検索とバックアップもそのまま動く。
  - 代償として、FTP や git で変えた HTML は、同期するまで表示に出ない。ページのキャッシュが有効なら PHP も同じなので、「反映の条件」は 1 つにそろう。
  - 代案: 公開側でファイルを毎回読む。チャンクの数だけファイルを読むことになるので採らない。
- 2026-12-30 Claude: **写しは 5 種類とも同期する。** PHP の写しは実行に使わないが、検索と、ファイルを失ったときに DB へ戻すために要る。
- 2026-12-30 Claude: **最後に同期した中身を、新しい列 `body_hash`（`char(40)`、ファイル全体の `sha1`）に持つ。** 変更に気づくことと、編集中の衝突の両方に使う。更新日時だけでは、FTP ソフトが元の日時を保つときに見落とす。
- 2026-12-30 Claude: **変更を調べるのは、管理画面を開いたときと、管理画面にログイン中の人が公開側のページを開いたときだけ。** #586 の案のとおり。一般の訪問者の要求では調べない。`php evo.php element:sync` と `cache:clear` でも同期する。
- 2026-12-30 Claude: **「DB で管理する」に戻すときは、ファイルの中身を写しに入れてから切り替える。** 同梱の要素（カスタマイズした本体を列に残す）とは違い、サイトの要素では 2 つの中身を持たない。ファイルが読めなければ、写しで続けることを確認で知らせてから切り替える。ファイルは消さない。
- 2026-12-30 本人: **切り替え先に中身の違う本体のファイルがすでにあるときは、確認のうえでファイルの内容を採用できる。** 開発環境で切り替えて直したファイルを git で本番へ送ると、本番の DB とは必ず中身が違うため。確認では、DB の本体が上書きされることを知らせる。CLI は、採用を明示する指定（`--use-file`）があるときだけ採用し、無ければ何も変えずに終わる。削除した要素のファイルが残っていることもあるので、確認なしの採用も上書きもしない。中身が同じならそのままつなぐ。
- 2026-12-30 本人: **どちらが正本かは、manifest.json でなく DB（`body_source`）に持つ。** 同梱の要素のカスタマイズが配布物の書き換えにならず、ファイルに書けないサーバーでも切り替えられ、manifest.json を失ってもどちらが正本だったか分かる。代償として、切り替えた状態は git で運ばれず、サイトごとに 1 回の切り替えが必要になる。
- 2026-12-30 本人: **manifest.json だけを失ったときは、作り直しで残っている本体のファイルにつなぎ直し、ファイルでの管理を続ける。** 今の `EvoElementManifestWriter` は `body_source` を `'db'` に戻すので、サイトの要素では戻さない。見つからないことは編集画面と一覧に出し、その場で作り直せるようにする。manifest.json にだけあったプロパティの定義は戻らないので、そのことも画面に出す。
- 2026-12-30 Claude: **複製は DB の要素として作る。** `manifest_path`・`body_hash` を空、`body_source` を `'db'` にし、本体には元のファイルの中身を入れる。プロパティの定義が manifest.json にだけある要素は、複製の `properties` の列に定義を書き戻す。同梱の要素の複製は、今の動きを変えない。
- 2026-12-30 Claude: **名前を変えても、ディレクトリ名は変えない。** `manifest_path` でつながっているので動きに影響せず、git の履歴も続く。manifest.json の `elementName` は合わせて書き換える。
- 2026-12-30 Claude: **ファイルにしかない要素を、DB に登録する機能は作らない。** 新しい要素を git だけで別のサイトへ配ることは、この計画の外。要望があれば別の Issue にする。

## Outcomes & Retrospective

2026-12-31 に保留で終えた。サイトで作った要素は、今までのリリースと同じく DB だけで動く。

- 作り直した設計は、実装・検証・レビューまで終えてから、必要性を見直して取り下げた。サイトを DB で動かすと決めた時点で、チャンクなどを 1 つずつファイルにも保存する利点は、Git で管理する人だけのものになっていた。
- 学び: 実装を始める前に「だれが、どの場面で使うか」を確かめる。仕組みを大きく変えたときは、元の目的がまだ成り立つかも見直す。

実装後に記載。

## Context and Orientation

- `manager/includes/element_body.class.inc.php`（`EvoElementBody`）: 実行する本体の決定（`code()`）、切り替え（`switchSource()`）、同梱かの判定（`isBundled()`）。
- `manager/includes/element_manifest.class.inc.php`（`EvoElementManifest`）: manifest.json の読み込み。`file()` が本体のファイル名、`body()` が中身。PHP の本体は先頭の `<?php` を外して返す。
- `manager/includes/element_manifest_writer.class.inc.php`（`EvoElementManifestWriter`）: `assets/elements/` に manifest.json を書く。一時ファイルに書いてから `rename` し、`assets/` の外へ出ないことを確かめる。編集画面のボタン（`a=137`）から呼ぶ。
- `manager/includes/guarded_file.class.inc.php`（`EvoGuardedFile`）: 守りの行の定数と、読み飛ばす処理。
- `manager/includes/element_types.class.inc.php`（`EvoElementTypes`）: 種類ごとの表・列・`copy_fields`・`manifest.body_field`・`manifest.body_php`。
- `manager/includes/extenders/ex_managerapi.php`: `duplicateElement()`・`renameElementTags()`。
- 保存の処理: `manager/processors/<種類>/save_*.processor.php`（チャンクは `chunk/save_htmlsnippet.processor.php`）。順番は、保存前のイベント → 名前の重複の確認 → DB → タグの書き換え → 保存後のイベント → `clearCache()`。
- 編集画面のボタンと知らせ: `manager/includes/element_properties_form.class.inc.php`、`manager/processors/element/element_body.processor.php`（`a=153`）。CLI は `manager/includes/cli/commands/element-body.php`。
- 公開側の早い返し: `index.php` と `manager/includes/conditional_get.inc.php`。この計画では触らない。
- DocumentParser への影響: `executeParser()` に、管理画面へのログイン中だけ動く確認を 1 つ足す（M3）。`prepareResponse()`・`parseDocumentSource()`・`postProcess()` は変えない。

## Plan of Work

ファイルの形と同期を先に 1 つのクラスにまとめ（M1）、画面と CLI をその上に載せる（M2）。M2 の時点では、画面で保存した内容はすぐ反映され、FTP や git の変更は CLI の `element:sync` で反映する。自動で気づく仕組み（M3）は、公開側の処理に触れる唯一の段階なので分ける。複製や名前の変更（M4）が終わるまで、`copy_fields` による共有が起きないように、複製の修正だけは M2 に入れる。

新しいクラスは `EvoElementFile`（`manager/includes/element_file.class.inc.php`）1 つ。サイトの要素の本体のファイルについて、読む・書く・同期する・変更を調べることを受け持つ。`EvoElementBody` は、同梱の要素の見分けと、実行する本体の決定を続けて受け持つ。

書く順番は、ファイル → DB にそろえる。途中で止まってもファイルが正本なので、次の同期で DB が追いつく。

## Concrete Steps

### M1: 土台

1. マイグレーション `manager/includes/migrations/2026…_add_element_file_columns.php` を作る。
   - `site_htmlsnippets`・`site_templates` に `body_source varchar(8) NOT NULL DEFAULT 'db'` を足す。
   - 5 つの表に `body_hash char(40) NOT NULL DEFAULT ''` を足す。
   - 新規インストールの表の定義（`manager/includes/setup/create_tables.sql`）も同じにする。実行を 2 回繰り返しても変わらない。
2. `manager/includes/element_file.class.inc.php` を作る。
   - `encode(string $type, string $body): string` と `decode(string $type, string $source): string`: 守りの行を付ける・外す。手で消された守りの行が無いファイルも読む。改行は変えない。
   - `refusal(string $type, string $body): ?string`: `namespace`・`declare` を含むときの理由のキー。
   - `write(string $relative, string $type, string $body): string`: 一時ファイル → `rename`。書いた中身の `sha1` を返す。確認と例外は `EvoElementManifestWriter::write()` と同じ決まりにし、重なる部分は共通のメソッドに出す。
   - `sync(string $type, array $row): bool`: ファイルの `sha1` が `body_hash` と違えば、写しと `body_hash` を書く。キャッシュは呼び出し側が最後に 1 回だけ消す。
3. `EvoElementManifest::body()` が、守りの行も外すようにする。
4. `PathGuard::protectedPathsFor()` に、`assets/elements/<種類>` を種類ごとの `save_*` の権限で足す。チャンクは `save_chunk`。TV の権限は `EvoElementTypes` の定義に合わせる。
5. 単体テスト `tests/Unit/ElementFileTest.php`: 往復して同じになる（CRLF・`?>` で終わる・空・HTML の中に `<?xml` がある）、断る字句、守りの行の無いファイル。

期待する結果: PHPUnit が PHP 7.4 と 8.4 で通る。画面と公開側の動きは変わらない。

### M2: 切り替えと編集

1. `EvoElementFile::switchToFile()`・`switchToDb()` を作る。`switchToFile()` は、manifest.json が無ければ `EvoElementManifestWriter` で作り、`file` のキーを足し、本体を書き、最後に DB の `manifest_path`・`body_source`・`body_hash` を書く。違う中身のファイルがあるときは例外で知らせ、採用を指定した呼び出しだけが、ファイルの中身を写しに入れて切り替える。
2. 編集画面の「コード」の行に、サイトの要素ではボタン「ファイルで管理する」・「DB で管理する」と、ファイルの場所を出す。チャンクとテンプレートの編集画面にも同じ行を出す。画面の値を確認なしに失わないように、`a=153` と同じ確認を使う。
   - 新しく作るファイルとフォルダーのパーミッションは、設定（`evo()->newFilePermissions()`・`newFolderPermissions()`）に合わせる。
   - `<?php` で始まる DB の本体（プラグインとモジュールは、実行の側が外すので今も動く）は、開始タグを外してからファイルに書く。外しても `refusal()` に当たるものは断り、理由を出す。保存でも同じにする。
3. 5 つの保存の処理で、`body_source` が `'file'` のサイトの要素は、DB より先にファイルへ書く。
   - フォームに `body_hash` を入れておき、送られた値と今のファイルの `sha1` が違えば、保存せずに差し戻す。送られた本体は画面に残す。
   - 共通の処理は `EvoElementFile` に置き、保存の処理ごとの分岐は 1 か所の呼び出しだけにする。
4. `EvoElementManifestWriter` の作り直しで、`'file'` のサイトの要素は、残っている本体のファイルを `file` に書いてつなぎ直す。編集画面には、manifest.json が見つからないことと、作り直すボタンを出す。
5. `duplicateElement()` を、Decision Log の「複製」のとおりに直す。
6. CLI: `element:body` でサイトの要素とチャンク・テンプレートも切り替えられるようにし、`--all` で種類ごとにまとめて切り替える。違う中身のファイルを採用するのは `--use-file` があるときだけ。`element:sync [--dry-run]` を足す。
7. 言語ファイルに `ja`・`en` の文言を足す（`assets/docs/ui-wording.md`）。

期待する結果: チャンクをファイルに切り替えて編集画面で保存すると、`assets/elements/chunk/<名前>/chunk.php` と公開側の表示が変わる。

### M3: 変更に気づく

1. `EvoElementFile::checkChanges()` を作る。`body_source` が `'file'` のサイトの要素について、更新日時・大きさ・DB の `body_hash` を前回の記録と比べ、違うものだけ `sha1` を調べて同期する（`body_hash` も比べるのは、DB だけが古い状態に戻ったときに気づくため）。1 件でも同期したら `clearCache()` を 1 回呼ぶ。
   - 前回の記録は `temp/cache/` の PHP のファイルに置く。消えていたら全件の `sha1` を調べ直すだけで、結果は変わらない。
   - ファイルが無い・読めないものは写しを変えず、ログに 1 回残し、編集画面と一覧に出す。
2. 呼ぶ所は 3 つ: 管理画面のシェルを開いたとき、`executeParser()` で `$_SESSION['mgrValidated']` があるとき（`sessionv()` で読む）、`clearCache()` の中（CLI の `cache:clear` を含む。再帰しないようにする）。
   - PHP の本体が `refusal()` に当たる形に変わっていたら、同期せず、その要素を実行しないようにして、理由をログと編集画面に出す（Surprises の 13）。
   - 先頭の UTF-8 の BOM は、守りの行を見分ける前に外す（Windows のエディターが付けることがある）。
3. ファイルで管理する要素が 1 つも無いサイトでは、ファイルに触れずに終わる。

期待する結果: チャンクのファイルを直接書き換え、管理画面を開いてから公開側を見ると、新しい内容になっている。

### M4: 残りの操作と文書

1. `renameElementTags()`: ファイルで管理するチャンクとテンプレートで、旧名のタグを含むものを先に調べ、書けないファイルが 1 つでもあれば、名前の変更ごと断ってファイルの名前を出す。すべて書ければ、ファイルと写しを直す。
2. 名前を変えたら、サイトの要素の manifest.json の `elementName` を合わせる。
3. 削除とゴミ箱: ファイルは残す（今の manifest.json と同じ）。ゴミ箱から戻したときは `body_source`・`body_hash` も戻り、次の確認で同期される。
4. 一覧（`EvoElementList`）に「ファイル」の印と、manifest.json か本体のファイルが見つからない印を出す。
5. サイトで `assets/elements/` を git に入れる手順を文書に書く。
6. `assets/docs/element-manifest.md`・`file-storage.md`・`cache-mechanism.md`・`deprecations.md`・`manager/includes/cli/README.md` を直す。

## Validation and Acceptance

検証は `adaptive-validation-runner` スキルの Docker 環境で行う。PHP は 7.4 と 8.4。

1. 何も切り替えないサイトで、smoke がすべて通り、表示の速さが main と変わらない（`testing.md` の計測の手順）。
2. 5 種類それぞれで、切り替え → 編集画面で保存 → 公開側（モジュールは管理画面）に反映 → DB に戻す、ができる。戻したあとの本体は、最後にファイルにあった中身と同じ。
3. 切り替えたファイルを URL で直接開くと、本文が空で返る。PHP の本体に書いた `echo` も動かない。
4. 編集画面を開いたままファイルを書き換えて保存すると、保存されずに知らせが出る。ファイルは書き換えた内容のまま、入力した本体は画面に残る。
5. `assets/elements/` を書けない状態にすると、切り替えも保存も断られ、DB も変わらない。
6. ファイルを直接書き換えたとき: 未ログインで開いても変わらず、管理画面を開いたあとは変わる。更新日時を元に戻しても、大きさが違えば気づく。`element:sync` は大きさも同じ変更に気づく。
7. 複製した要素を直しても、元のファイルが変わらない。
8. チャンクの名前を変えると、ファイルにしたテンプレートの中の `{{旧名}}` が新しい名前に変わる。
9. `save_snippet` の無い人は、ファイルブラウザーで `assets/elements/snippet/` を開けない。
10. 構文エラーのある PHP のファイルを置いても、その要素だけが動かず、ログに理由が残り、管理画面を開いて直せる（プラグインを含む）。
11. `ci-upgrade` の全タグが通り、アップデートでも `assets/elements/` のファイルと `body_source` が残る。
12. DB のスナップショットを戻したあと、ファイルの本体で動き、次の確認で写しが追いつく。
13. manifest.json だけを消すと、PHP の要素は動かず、チャンクとテンプレートは表示が続き、編集画面に見つからないことが出る。作り直すと、本体のファイルの中身のまま、ファイルでの管理に戻る。
14. 本体の違う同じ名前の要素があるサイトに `assets/elements/` のファイルを置いて切り替えると、確認が出て、採用するとファイルの内容になる。CLI は `--use-file` が無ければ何も変えずに終わる。

6 の「更新日時も大きさも同じ変更」は、自動では気づかない。限界として文書に書く。

## Idempotence and Recovery

- マイグレーション・切り替え・同期は、何度実行しても結果が同じ。
- ファイルを書いたあと DB の書き込みで止まったとき: 切り替えなら、もう一度実行すると中身が同じなのでつながる。保存なら、次の同期で DB が追いつく。
- ファイルを失ったとき: PHP の要素は動かず、チャンクとテンプレートは写しで表示が続く。「DB で管理する」で写しに切り替えれば戻る。
- 前のバージョンのファイルに戻したとき: 前のバージョンは、チャンクとテンプレートの `body_source` を見ずに写しで動く。
- 途中でやめるとき: どの段階も、切り替えていないサイトの動きを変えないので、段階の終わりで止められる。

## Artifacts and Notes

- Issue: #586
- 前の段階: `.agent/plans/archive/2026-12-30-element-file-source.md`（#2553）
- 置き場所の決定: #2183（閉じた）
- 並走中の作業との重なり: #676（API の書き込み）が要素の保存を扱う段階に入るなら、M2 の「ファイル → DB」の共通の処理を通す必要がある。着手の前に担当のセッションに確かめる。
- ブランチ（予定）: `gh issue develop 586` で段階ごとに作る。M1 は `feat/586-element-file-m1`。

想定するコミット:

1. `feat(element): サイトの要素の本体をファイルに読み書きする土台を足す`（M1）
2. `fix(browser): assets/elements を要素の保存の権限で守る`（M1 の手順 4）
3. `feat(element): 要素の本体をファイルで管理できるようにする`（M2 の画面と保存）
4. `feat(cli): 要素の本体の一括の切り替えと同期を足す`（M2 の CLI）
5. `feat(element): 要素のファイルの変更に気づいて反映する`（M3）
6. `feat(element): 名前の変更を要素のファイルにも反映する`（M4）
7. `docs: 要素をファイルで管理する手順を書く`（M4）

実装と検証が終わったら、その完了を伝え、本人の確認を取ってからアーカイブする（`.agent/PLANS.md` の「完了処理プロトコル」）。

## Interfaces and Dependencies

- 新しいクラス: `EvoElementFile`。外部のライブラリは使わない。
- DB: `site_htmlsnippets.body_source`・`site_templates.body_source`、5 つの表の `body_hash`。
- CLI: `element:body`（種類と `--all` を足す）、`element:sync`。
- 互換: 切り替えていない要素は変わらない。切り替えた要素の DB の本体の列を直接書き換えても、次の同期でファイルの中身に戻る。`deprecations.md` に書く。
- イベント: 今の `OnBefore*FormSave`・`On*FormSave` の順を変えない。新しいイベントは足さない。
