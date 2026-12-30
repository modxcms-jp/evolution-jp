# ExecPlan: サイトで作った要素を、選んだものだけファイルにも保存する

## Purpose / Big Picture

サイトで作ったスニペット・プラグイン・モジュール・チャンク・テンプレート・テンプレート変数を、選んだものだけ `assets/elements/` のファイルにも保存できるようにする。git で差分を見たり、エディターで編集したり、別のサイトへ持っていったりできる。#586 の最後の段階で、同梱の要素の段階（#2553）は終わっている。

利用者から見た約束は次の 3 つだけにする。

1. サイトは、いつもデータベースの内容で動く。
2. 「ファイルにも保存する」を選んだ要素は、管理画面で保存するたびに、同じ内容をファイルにも保存する。
3. ファイルを直接編集したときは、管理画面で「ファイルから読み込む」をクリックするまで反映されない。クリックを忘れても前の内容で動き続け、編集画面と一覧に「ファイルとデータベースの内容が違います」と表示される。

何も選ばないサイトは、今までどおり DB だけで動き、ファイルに触れない。

用語:

- 要素（画面では「エレメント」）: スニペット・プラグイン・モジュール・チャンク・テンプレート・テンプレート変数（TV）。コードの種類のキーは `snippet`・`plugin`・`module`・`chunk`・`template`・`tmplvar`。
- 本体: 要素の PHP コードか HTML。DB の列は `site_snippets.snippet`・`site_plugins.plugincode`・`site_modules.modulecode`・`site_htmlsnippets.snippet`・`site_templates.content`。TV には本体がない。
- manifest.json: 要素 1 つの名前・説明・カテゴリー・プロパティの定義などを書く JSON のファイル（`assets/docs/element-manifest.md`）。
- プロパティの定義: スニペット・プラグイン・モジュールに渡す既定の引数の、名前・ラベル・型・選択肢・既定値。DB では `properties` 列の JSON の `definitions`、サイトが選んだ値は同じ JSON の `values`。
- 対象の要素: DB の `manifest_path` が空か、`assets/elements/` の下を指す要素。チャンクとテンプレートは、同梱・外から入れたもの（`manifest_path` が `assets/chunks/` など）も対象にする（今も DB の本体で動いているため）。
- 対象にしない要素: `manifest_path` が `assets/elements/` 以外を指す、スニペット・プラグイン・モジュール・TV。この計画では動きを変えない。
- ファイルにも保存している要素: `manifest_path` が `assets/elements/` の下を指す要素。
- 守りの行: ファイルの 1 行目に置き、URL で直接開かれたときに何も出力せずに終わらせる行。

## Progress

- [x] (2026-12-30) 本体を読み書きする所、公開側の早い返し、manifest.json の生成、複製・名前の変更を調べる
- [x] (2026-12-30) 旧 M1: ファイルの形（守りの行）・書き込み・`PathGuard` の守りが main に入った（コミット 68f2f1691・31e559c17）
- [x] (2026-12-31) 旧 M2（PHP はファイルを実行する形）を実装したが、採用しない。ブランチ `backup/586-m2-run-from-file` に残す
- [x] (2026-12-31) メンテナーの決定を受けて、設計を作り直す（この計画）
- [x] (2026-12-31) ボタンの名前・違うときの保存・名前の変更・同梱のチャンクとテンプレートの扱いを本人が決める（Decision Log）
- [x] (2026-12-31) M1: DB を正本にそろえ、編集画面から「ファイルにも保存する」「ファイルから読み込む」「ファイルを上書きする」を使えるようにする（受け入れの 1〜13 を確認。ci-upgrade は全 20 タグ、smoke は PHP 7.4 と 8.4。PR #2599）
- [ ] M2: 内容が違う要素の一覧・一括の操作・CLI・文書

## Surprises & Discoveries

確かめた元は `origin/main` の 1ab5536d3。断りのないものは、コードを読んで確かめた（動かしていない）。

1. **サイトの要素の本体は、今も DB の列から実行される。** `EvoElementBody::code()`（`manager/includes/element_body.class.inc.php:49`）は `body_source` が `'file'` の行だけファイルを `include` し、それ以外は本体の列を返す。`'file'` にするのは同梱の要素だけ（`EvoElementInstaller::bodyFields()`）。この計画は、本体の実行に手を入れない。
2. **プロパティの定義は、今は manifest.json から要求のたびに読む。** `EvoElementProperties::resolve()`（`manager/includes/element_properties.class.inc.php:404`）は、`manifest_path` が空でなければ manifest.json を読み、DB の `definitions` を読まない。manifest.json を読めない要素は動かない（`runtimeValues()` が `null`）。
3. **今の「manifest.json を作成」（a=137）は、DB の `definitions` を削除する。** `EvoElementManifestWriter::run()`（`element_manifest_writer.class.inc.php:316`）が `EvoElementProperties::encode($keep, null)` を書く。manifest.json を失うと定義も失う。
4. **manifest.json の生成・`body_source`・`body_hash` は、どれも未リリース。** `origin/release/1.3.x` に `element_manifest*.php`・`element_body.class.inc.php`・`element_file.class.inc.php` はない。値が入っているのは、main を動かした開発サイトだけ。
5. **`body_hash`（5 表）と、チャンク・テンプレートの `body_source` は、main のどのコードも既定値以外を書かない。** 書くのは `EvoElementFile::sync()` だけで、呼び出し元がない。
6. **PHP の本体をそのまま置くと、URL で開いたときに実行される。HTML は中身が見える。** 守りの行で防ぐ（旧 M1 で、PHP 7.4・8.4 を動かして確かめた）。PHP は `<?php defined('MODX_BASE_PATH') || exit;`、HTML は `<?php __halt_compiler(); ?>`（`EvoGuardedFile::GUARD`）。`.htaccess` には頼らない（`file-storage.md` の決まり 5）。
7. **守りの行の後ろに置くと、コンパイルのエラーになる本体がある**（旧 M1 で動かして確かめた）。先頭の `<?php`（Parse error）、`namespace` の宣言と `declare` の `strict_types`・`encoding`（Fatal error）。PHP 7.4 で OPcache がないときだけ `namespace` はコンパイルを通るが、守りの行が先に動いて終わる。どの場合も、URL で開かれても本体は 1 行も実行されない。ファイルを実行しない設計では、これを断る理由がない（Decision Log）。
8. **複製は `manifest_path` を写す**（`EvoElementTypes` の `copy_fields`。`ManagerAPI::duplicateElement()`、`ex_managerapi.php:1009`）。このままだと、2 つの要素が同じファイルを使う。
9. **名前を変えたときのタグの書き換え**（`ManagerAPI::renameElementTags()`、`ex_managerapi.php:1096`）は、`site_templates.content`・`site_htmlsnippets.snippet` を SQL の `REPLACE` で直す。どの行が変わったかは分からない。
10. **ファイルブラウザーの守り**は旧 M1 で入った。`assets/elements/<種類>/` は、その種類の保存の権限がない人には開けない（`PathGuard::protectedPathsFor()`、`manager/media/browser/evo/lib/PathGuard.php:57`）。フォルダーの改名で外から中身を持ち込む経路（`assets/x/…` を作って `x` を `elements` に変える）も断る。
11. **`.gitignore` に `/assets/elements/` がある。** 本体のリポジトリのためのもので、配布 zip には入らない。サイトの git で追跡する妨げにはならない（本体のリポジトリを clone して作ったサイトだけは、自分で外す）。
12. **`EvoElementInstaller::install()` は、読み込みには使えない。** 行を名前で探し、同梱でないプラグインは同名の行を無効にして新しい行（別の id）を入れ、既存の行のカテゴリーを書かず、`definitions` を書かない（`element_installer.class.inc.php:472` 以降）。id を保ったまま 1 件を更新する処理は、別に書く。
13. **`EvoElementManifest::toArray()` は `$schema` のキーを除く**（`element_manifest.class.inc.php:515`）。サイトが書いたキーを残すには、`source()` の文字列を `json_decode()` したものを元にする。
14. **ゴミ箱から戻す処理は、ないカテゴリーと親を、聞かずに 0 にして戻す**（`EvoElementTrash::restore()`、`element_trash.class.inc.php:99`）。同じ形で `manifest_path` も外せる。
15. **`DataTable` の選択の帯は、値を整数として出力する**（`data-table.md` の「選択の帯」）。種類をまたぐ一覧では id が重なるので、そのままでは使えない。
16. **マイグレーションのファイルを削除しても、適用済みの記録は無視される。** 未適用は「ファイルの一覧 − 記録」で決まる（`EvoMigrator::pending()`、`migrator.class.inc.php:92`）。
17. **編集画面の保存は、改行をそろえない**（`post_textvar()` は文字列をそのまま返す）。ブラウザーは `textarea` の改行を CRLF で送る（HTML の仕様。**要確認**: M1 の最初に、保存したあとの DB の本体の改行を確かめる）。エディターや git のファイルは LF が多い。
18. **`rename()` は、フォルダーに書き込めれば、読み取り専用のファイルも置き換える**（**要確認**: M1 の単体テストで確かめる）。`EvoElementManifestWriter::replaceFile()`（`:477`）は、書く前にファイルの書き込みの可否を見ていない。
19. **先頭に UTF-8 の BOM があると、守りの行を見分けられない。** `EvoElementFile::decode()` は `\A` で守りの行を探す。Windows のエディターが BOM を付けることがある。

M1 の実装で確かめたこと（2026-12-31、Docker の PHP 7.4・8.4）:

- textarea の改行は、画面で保存すると DB に CRLF で入る（17 の要確認）。比較は改行をそろえるので「同じ」になる。
- `rename()` は、読み取り専用のファイルも置き換える（18 の要確認）。`replaceFile()` が書く前に断る。
- 全部のプロパティのキーは、DB の `definitions` を通しても `compose()` で元と同じになる。`compactDefinition()` は直していない。
- `namespace` で始まるスニペットのファイルを URL で開くと、コンパイルのエラーで 500（本文は 0 バイト）になり、PHP のエラーログに 1 行残る。本体は実行されない。
- インストーラーは、`upgrade` でないチャンク（`mm_rules`）を上書きせず、別の行として入れる。受け入れ 13 の「上書きすると内容が違う」は、テンプレートだけに当たる。
- `EvoElementManifest::fromFile()` は `file` の実在を確かめるので、`<種類>.php` がない状態を見分けるために、第 3 引数 `$checkFile` を追加した。

- 観察: 本体のファイルを、要素のディレクトリの外を指すシンボリックリンクに差し替えた直後は、「ファイルから読み込む」がリンク先を読む。
  根拠: PHP の realpath キャッシュ（120 秒）が古いパスを返す。サーバーを操作できる人にしか起こせないので、処理は足さない。

## Decision Log

### メンテナーの決定

- 2026-12-31 本人: 「穴を片っ端からふさぐ」より、シンプルで副作用が起きにくいモダンな規約に寄せる。規約は利用者にも理解を求める。例外の使い方には、処理を足す前に、規約として文書に書けば済むかを考える（内容を失う・情報が漏れるものは処理で守る）。
- 2026-12-30 本人: **選んだ要素だけが対象。** 編集画面のボタンか CLI の一括の操作で選ぶ。既定は DB だけ。
- 2026-12-30 本人: **管理画面からも編集できる。** 権限は今の保存と同じ。ファイルが変わっていたら、上書きせずに知らせる。
- 2026-12-30 本人: **ファイルにも保存しているかは、DB に持つ**（manifest.json には持たない）。代償として、サイトごとに 1 回の操作が必要になる。
- 2026-12-31 Claude: 「内容が違う」の知らせとボタンは、2 つ目のタブの行でなく、タブの上に出す（`fileNotice()`）。根拠: 保存を止めて戻した画面は最初のタブで開き、行にあると、止まった理由もボタンも見えない。
- 2026-12-31 本人: **サイトは常に DB の内容で動く。** 画面で保存するとファイルにも書く。ファイルを直接編集したら、管理画面で読み込む。忘れても前の内容で動き、画面の印で気づける。
- 2026-12-31 本人: **manifest.json もコードと同じ扱いにする。** プロパティの定義も DB に持ち、サイトは DB だけで動く。manifest.json がなくなっても動き続け、DB から作り直せる。
- 2026-12-31 本人: **利用者に短い約束を求めてよい。** ただし SSH や CLI でしかできない必須の操作は作らない。
- 2026-12-31 本人: **ボタンの名前は「ファイルにも保存する」と「ファイルへの保存をやめる」。**
- 2026-12-31 本人: **内容が違うあいだは保存を止め、選んでもらう。** 入力した内容は画面に残し、「ファイルを上書きする」をクリックすれば保存できる。
- 2026-12-31 本人: **内容が違うときに上書きする操作は「ファイルを上書きする」ボタン 1 つにする。** このボタンは、この画面の内容を DB に保存し、続けてファイルに書く（編集していなければ、今の DB の内容がファイルに入る）。保存のときに選ぶチェックボックスは作らない。
- 2026-12-31 本人: **名前の変更で DB の中のタグが書き換わったら、ファイルも書き換える。** 変更の前から内容が違っていたファイルと、書き込めないファイルは変えず、「内容が違う」と表示する。
- 2026-12-31 本人: **同梱のチャンク（`mm_rules`）とテンプレート（Bootstrap）も対象にする。** `assets/elements/` に新しくファイルを作り、配布されたファイルは変えない。同梱のスニペット・プラグイン・モジュールは対象にしない。
- 前提: `.htaccess` などサーバーの設定に頼らない。PHP 7.4 で動く。黙って別の動きに切り替えない。

### 設計の決定（2026-12-31 Claude）

- **状態は「`manifest_path` が `assets/elements/` の下か」の 1 つだけを DB に持つ。** 新しい列を追加しない。「内容が違う」は保存せず、開くたびにファイルと DB を比べて決める。サイトの要素の `body_source` は常に `'db'`。
- **本体のファイルは、manifest.json と同じフォルダーの `<種類>.php` に固定する**（`snippet.php`・`plugin.php`・`module.php`・`chunk.php`・`template.php`）。manifest.json の `file` には、いつもこの名前を書く。別の名前が書かれたファイルでも、読むのは `<種類>.php`。
- **TV も同じ仕組みに入れる。** 本体がないので、manifest.json だけを保存する。6 種類が 1 つのボタンと 1 つの決まりになる。
- **比べる・読み込む・書くの対象を、1 つの一覧で決める**（Context の「行き来する項目」）。一覧にないキー（`license`・`authors`・`homepage`・`requires`・`installSet`・`upgrade`・`legacyNames`・`$schema`・`name`）は、ファイルを書くときに元の値を残し、比べず、読み込まない。
- **ファイルの中身は、いつも DB から作る。** 保存の処理は「DB に書く → 保存後のイベント → DB の行から manifest.json と本体を作って書く」の順にする。フォームの値からは作らない。プラグインが保存後に書き換えた内容も、DB と同じものがファイルに入る。
- **ファイルに書けなかったときは、DB の保存を取り消さず、ダイアログで知らせる。** 要素は「内容が違う」になり、あとで「ファイルを上書きする」で直せる。書く前の確かめを別に持たない（確かめを通っても書き込みは失敗しうるので、失敗したあとの経路はどのみち必要になる）。
- **内容が違うあいだは、編集画面の保存を止める。** 保存の直前に 1 回だけ比べ、違えば入力を残して編集画面へ戻す（`redirectToElementForm()`）。「ファイルを上書きする」は、編集フォームを `element_file_overwrite=1` つきで送るボタンで、今の保存と同じ経路を通る。フォームに sha1 を持たせない。
- **ファイルが先にある場所につなぐときも、同じ状態で扱う。** ファイルを書かずにつなぎ、違えば「内容が違う」になる。どちらを使うかは、利用者が 2 つのボタンで選ぶ。採用の確認という別の仕組みを作らない。DB の復元、ファイルの消失、カテゴリーの名前の変更も、同じ状態になる。
- **サイトの値を manifest.json に書かない決まりは、つなぐときの 1 回で守る。** つなぐときに `EvoElementManifestWriter::prepare()` を通し、空でない既定値を `values` へ移す。移したあとの定義を、DB の `definitions` と manifest.json の両方に書く。そのあと DB の定義に既定値が入るのは、ファイルから読み込んだとき（配った人が書いた既定値）だけなので（プラグインの DocBlock の取り込みは、`manifest_path` が空の要素だけ。manifest.json には守りの行が無く、既定値が URL で読めてしまうため）、ファイルを書くときは DB の定義をそのまま書く。
- **読み込みは、設定値（`values`）を変えない。** 定義だけをファイルのものに替える。
- **`requires`（動作に必要なバージョン）は、読み込むときにだけ確かめる。** 満たさなければ読み込みを断る。サイトの要素では、実行のたびには確かめない（DB だけで動く決まりのため）。同梱の要素・外から入れた要素は、今までどおり実行時に確かめる。
- **名前は、読み込みで変えない。** `elementName` は、つなぐときに DB の名前と同じことを確かめ、そのあとは比べない。ファイルを書くたびに、DB の名前を書く。読み込んだファイルの `elementName` が違ったら、知らせに「名前は変更していません」を添える。名前の変更は、文書の中のタグの書き換えを伴うので、それぞれのサイトの管理画面で行う。
- **名前を変えても、フォルダー名は変えない。** `manifest_path` でつながっているので動きに影響しない。フォルダー名をそろえたいときは、「ファイルへの保存をやめる」→ フォルダーを改名 → 「ファイルにも保存する」の順に行う（文書に書く）。
- **モジュールの `guid` は、書くだけで読み込まない。** ファイルに書かれていない `guid` で DB の値を空にすると、モジュールの依存が切れる。インストーラーも新しい行にしか書かない。
- **複製では、同じ `manifest_path` を 2 つの行に持たせない。** 複製は、複製元が `assets/elements/` の下なら `manifest_path` を空にする（定義は DB にあるので、そのまま動く）。ゴミ箱からの復元には、特別な処理を置かない（重なるのは、削除した要素と同じ名前で作り直して改名したときだけで、「内容が違う」になって気づける）。つなぐときも、ほかの行が使っている場所は断る。
- **ファイルの改行は LF で書き、比べるときは改行の種類の違いを見ない。** 画面で保存するたびに、git の差分が全行になるのを防ぐ（Surprises の 17）。DB の本体の改行は変えない。
- **`EvoElementFile::refusal()` を削除する。** ファイルを実行しないので、`namespace` などの本体もファイルに保存してよい（Surprises の 7）。URL で開かれたときにコンパイルのエラーになるのは、構文エラーのある本体と同じで、字句の判定では防げない。
- **読み取り専用のファイルは、書く前に確かめて断る**（`replaceFile()`）。
- **ファイルにしかない要素を、DB に登録する機能は作らない。** 新しい要素は管理画面で作ってから「ファイルにも保存する」をクリックする。要望があれば別の Issue にする。
- **一覧の画面では、行ごとの選択を作らない。** 表示している全部に対して「すべて読み込む」「すべて上書きする」を行い、向きが混ざるときは、行のリンクから編集画面で 1 件ずつ選ぶ（Surprises の 15）。
- **編集画面の保存のほかに DB を変える処理は、ファイルに書かない。** カテゴリーやテンプレートの名前そのものの変更・API・DB を直接変える外部のコードのあとは「内容が違う」になり、一覧からまとめて上書きする。ファイルのことを知らない処理が増えても、データは失われない。名前の変更（その要素自身と、`renameElementTags()` でタグが書き換わった要素）とカテゴリーの一括の変更だけは、M2 で、変える前に内容が同じだった要素のファイルも書く（M1 の時点では、これらも「内容が違う」になる。自分自身の名前の変更は `elementName` を比べないので、違いにはならない）。

### 仮に決めた点（PR で本人に見てもらう）

- **ボタン以外の画面の文言**は、Context の「画面の文言の案」で進める。
- **内容が違う要素の一覧の画面**は、名前を「エレメントファイル」、入口を種類ごとの一覧とモジュール管理の右上のボタンにする。メニューには追加しない。

### 取り下げた決定

| 取り下げた決定 | 理由 |
| --- | --- |
| PHP はファイルを実行し、チャンクとテンプレートは DB の写しを表示する | 種類で正本が違い、その差を埋める仕組みが増えた。常に DB で動かす |
| `body_hash` の列と `EvoElementFile::sync()` | 写しの同期がなくなった。比べるのは、その場のファイルと DB |
| 管理画面を開いたときなどに、変更を調べて自動で反映する（旧 M3） | 反映は、利用者がボタンをクリックしたときだけ |
| サイトの要素の PHP を、ファイルを読んで `eval` する | ファイルを実行しない |
| `namespace`・`declare`・「;」も改行もない本体を断る | ファイルを実行しないので、断る理由がない |
| 「DB で管理する」に戻すとき、ファイルの中身を写しに入れる | 「やめる」は `manifest_path` を空にするだけ。DB が正本なので、入れるものがない |
| 中身の違うファイルがある場所への切り替えは、確認のうえで採用する（CLI は `--use-file`） | 「内容が違う」の状態と 2 つのボタンで同じことができる |
| manifest.json だけを失ったときは、作り直しで本体のファイルにつなぎ直す | 定義が DB にあるので、「ファイルを上書きする」で作り直せる |
| ファイルに書けないときは保存しない | DB に保存して知らせる（上の決定） |
| 複製のとき、manifest.json にだけある定義を `properties` の列に書き戻す | 定義は DB にある |
| 名前の変更で、ファイルの中のタグを書き換え、書けないファイルがあれば名前の変更ごと断る（旧 M4） | 書けないファイルがあっても名前は変える。書けたファイルは DB と同じになり、残りは「内容が違う」になる |

## Outcomes & Retrospective

## Context and Orientation

### 状態

DB に持つ状態は 1 つ（`manifest_path` が `assets/elements/` の下か）。画面に表示する状態は 3 つ。

| 状態 | 条件 | サイトが使うもの | 編集画面 |
| --- | --- | --- | --- |
| DB だけ | `manifest_path` が空 | DB | 「ファイルにも保存する」 |
| ファイルにも保存している（同じ） | `manifest_path` が `assets/elements/` の下で、ファイルと DB が同じ | DB | 保存先のフォルダー、「ファイルへの保存をやめる」 |
| ファイルにも保存している（内容が違う） | 同じく `assets/elements/` の下で、違う・ファイルがない・読めない | DB | 違う項目、「ファイルから読み込む」「ファイルを上書きする」「ファイルへの保存をやめる」、保存は「ファイルを上書きする」で行う |

前の設計で持っていた状態と、この設計での扱い:

| 前の設計 | この設計 |
| --- | --- |
| `body_source` が `'file'` か `'db'`（5 種類） | サイトの要素は常に `'db'`。チャンクとテンプレートの列は削除する |
| `body_hash`（最後に同期した sha1）と、前回の更新日時・大きさの記録 | なし |
| manifest.json がない（PHP は動かない、HTML は写しで動く） | 「内容が違う」。動きは変わらない |
| 本体のファイルがない・読めない | 「内容が違う」。動きは変わらない |
| ファイルにできない本体（`refusal()` の 4 通り） | なし |
| 切り替え先に中身の違うファイルがある（採用の確認） | 「内容が違う」 |
| 編集中にファイルが変わった（フォームの sha1） | 「内容が違う」 |

同梱の要素の `body_source`（`'file'`: 同梱のファイルを `include`、`'db'`: サイトでカスタマイズした本体）は、#2553 のまま変えない。

### 行き来する項目

比べる・読み込む・書くの対象。`EvoElementManifestWriter` に定数として 1 か所に持ち、3 つの処理がこの一覧を回す。

| manifest.json のキー | DB | 種類 |
| --- | --- | --- |
| `version` | `version` 列（SemVer に直せる値だけ。`normalizeVersion()`） | 全部 |
| `description` | `description` 列 | 全部 |
| `category` | `category` 列（id）↔ `categories.category`（名前）。読み込みで名前がなければ作る | 全部 |
| `properties` | `properties` 列の JSON の `definitions` | snippet・plugin・module |
| `events` | `site_plugin_events`（イベント名。並びは見ない） | plugin |
| `sharedParams` | `enable_sharedparams` 列 | module |
| `caption`・`inputType`・`inputOptions`・`default`・`outputWidget`・`outputWidgetParams` | `caption`・`type`・`elements`・`default_text`・`display`・`display_params` 列 | tmplvar |
| `templateAssignments` | `site_tmplvar_templates`（テンプレートの名前。並びは見ない） | tmplvar |
| （本体のファイル `<種類>.php`） | 本体の列 | tmplvar 以外 |

- ファイルにキーがないときは、空の値として扱う（読み込むと、説明は空、カテゴリーは未分類、イベントは 0 件になる）。
- 見出しのキー（比べず、読み込まず、manifest.json を書くたびに DB から書く）: `schemaVersion`（1）・`type`・`elementName`・`file`（`<種類>.php`。TV は書かない）・`guid`（モジュール）。`name`（識別子）は、ファイルにあれば残し、なければ `local/<名前>`。
- 残すキー（上の Decision Log）。
- DB にだけ持つもの（今までどおり manifest.json に書かない）: 有効・無効、公開・非公開と日付、プラグインの実行順、`error_reporting`、テンプレートの親、モジュールのアイコンとアクセス権、TV の並び順とアクセス権、プロパティの設定値（`values`）。
- 本体のファイルが DB と同じとは、「1 行目が守りの行（行末は LF か CRLF）で、2 行目からが DB の本体と、改行の種類を除いて同じ」こと。BOM のあるファイル・守りの行のないファイルは、違うものとして扱う。

### 読む所と書く所

読む所（公開側と管理画面の実行）。変えるのは 1 つ目だけ。

| 場所 | 読むもの | 変更 |
| --- | --- | --- |
| `EvoElementProperties::resolve()`（`element_properties.class.inc.php:404`） | 定義と設定値。`runtimeValues()`（`:321`）と `inspect()`（`:391`）の共通の読み方 | `manifest_path` が `assets/elements/` の下の行は、manifest.json を読まず、DB の `definitions` を使う |
| `DocumentParser::runtimeProperties()`（`traits/document.parser.element-exec.trait.php:946`） | スニペットの実行のたびに `runtimeValues()` | なし |
| `synccache::_get_plugins()`（`cache_sync.class.php:681`） | プラグインのキャッシュを作るときに `code()` と `runtimeValues()` | なし |
| `ex_modifiers.php:677`・`:888` | 修飾子として呼んだスニペット | なし |
| `execute_module.processor.php:64`・`:82` | モジュールの実行 | なし |
| `traits/document.parser.tv.trait.php:683` | TV の入力欄のスニペット | なし |
| `EvoElementBody::code()`（`element_body.class.inc.php:49`） | 実行する本体 | なし（サイトの要素は本体の列） |
| チャンク（`hasChunk()`）・テンプレート（`_getTemplateCode()`） | DB の列 | なし |

書く所（管理画面）。

| 場所 | 今 | 変更 |
| --- | --- | --- |
| 保存の処理 6 本（`processors/snippet/save_snippet.processor.php:47`・`:109`、`chunk/save_htmlsnippet.processor.php:79`・`:136`、`plugin/save_plugin.processor.php:39`・`:105`、`module/save_module.processor.php:41`・`:115`、`template/save_template.processor.php:43`・`:80`、`tmplvars/save_tmplvars.processor.php:44`・`:109`） | DB だけ | 保存前のイベントの前に 1 行（内容が違えば戻す）、`redirectAfterSave()` の前に 1 行（ファイルを書く） |
| `processors/element/generate_manifest.processor.php`（a=137。`manager/index.php:569`） | manifest.json の生成 | `element_file.processor.php` に改名し、`op` で 4 つの操作を受ける |
| `EvoElementManifestWriter::generate()`・`run()`（`:292`・`:316`） | 生成して `definitions` を削除 | `EvoElementFile` へ移し、`definitions` を残す |
| `ManagerAPI::duplicateElement()`（`ex_managerapi.php:1009`） | `manifest_path` を写す | `assets/elements/` の下なら空にする |
| `EvoElementTrash::restore()`（`element_trash.class.inc.php:99`。呼ぶのは `element_trash.processor.php:78` と `setup.class.inc.php:397`） | `manifest_path` を戻す | 同じ値の行がほかにあれば空にする |
| `EvoElementOperation::rename()`（`element_operation.class.inc.php:166`）・`run()`（`:118`） | DB だけ | M2: 内容が同じだった要素だけ、ファイルも書く |
| `ManagerAPI::renameElementTags()`（`ex_managerapi.php:1096`） | SQL の `REPLACE` | M2: 旧名のタグを含み、変える前に内容が同じだった要素だけ、ファイルも書く |
| `EvoElementInstaller::install()` | 名前の同じ行を更新し、`manifest_path` を書く | なし。ただし、チャンクとテンプレートの行の `manifest_path` が `assets/elements/` の下なら書き換えない（同梱のものを上書きしたとき、ファイルへの保存が知らせなしに終わらず、「内容が違う」になる）。スニペット・プラグイン・モジュールは、同じ名前のものを利用者が選んで上書きすると、ファイルへの保存は終わる（ファイルは残る） |

### DocumentParser への影響

DocumentParser のファイルは変えない。変わるのは `EvoElementProperties::resolve()` の 1 か所で、`assets/elements/` の下を指す行だけが別の読み方になる。

- `executeParser()`・`prepareResponse()`: 影響なし。
- `parseDocumentSource()`: スニペットのタグの実行が `runtimeProperties()` を通る。ファイルにも保存している要素は、manifest.json を読まなくなる（要求ごとのファイルの読み込みが減る）。manifest.json が読めないために動かない、ということがなくなる。
- `postProcess()`: `OnWebPagePrerender` などのプラグインは、キャッシュの `名前Props` を使う。作るのは `_get_plugins()` で、同じ読み方になる。
- キャッシュ: 「ファイルから読み込む」「ファイルにも保存する」は `evo()->clearCache()` を呼ぶ。ファイルを書くだけの操作は呼ばない（DB が変わらない）。
- 公開側の早い返し（`index.php`・`conditional_get.inc.php`）: 触らない。

### 旧 M1 で main に入ったもの

| 残す | 削除する |
| --- | --- |
| `EvoElementFile::encode()`・`decode()`・`PHP_GUARD`（守りの行の付け外し。BOM と改行の扱いを直す） | `EvoElementFile::refusal()`・`sync()` |
| `EvoElementFile::write()`（`refusal()` の呼び出し・sha1 の戻り値・`opcache_invalidate()` を除く） | マイグレーション `20261230_230000_add_element_file_columns.php` |
| `EvoElementManifestWriter::replaceFile()`・`isInsideAssets()` | `create_tables.sql` の `body_hash`（5 表）と、`site_htmlsnippets`・`site_templates` の `body_source` |
| `EvoElementManifest::body()` が守りの行を外すこと（外から入れた要素でも使う） | `element-manifest.md` の `body_hash`・`refusal()`・`sync()` の説明 |
| `PathGuard` の守りと、フォルダーの改名の守り | `tests/Unit/ElementFileTest.php` の `refusal()` のテスト |

### 画面の文言の案

編集画面の行の名前は「ファイルへの保存」（`data-field="element-file"`。今の `manifest-generate` の行を置き換える）。

| 場所 | 文言 |
| --- | --- |
| DB だけ | 「データベースだけに保存しています」＋ボタン「ファイルにも保存する」。説明「%s に保存します。この画面で保存するたびに、ファイルにも同じ内容を保存します。」 |
| 同じ | 「%s にも保存しています」＋ボタン「ファイルへの保存をやめる」。説明「ファイルを直接編集すると、この画面の上部に「ファイルから読み込む」が表示されます。クリックするまで反映されません。」 |
| 内容が違う（タブの上の知らせ。`data-field="element-file-differs"`） | 「ファイルとデータベースの内容が違います（%s）」＋ボタン「ファイルから読み込む」「ファイルを上書きする」。行は「同じ」と同じ表示。説明「サイトはデータベースの内容で動作しています。」 |
| 確認（読み込む） | 「ファイルの内容をデータベースに読み込みますか？\nデータベースの内容は上書きされます。保存していない変更は失われます。」 |
| 確認（上書き） | 「この画面の内容を保存し、ファイルを上書きしますか？\nファイルに加えた変更は失われます。」 |
| 確認（やめる） | 「ファイルへの保存をやめますか？\nファイルは削除されません。」 |
| 保存を戻したとき | 「保存していません。ファイルとデータベースの内容が違います。画面の上部の「ファイルから読み込む」か「ファイルを上書きする」をクリックしてください。入力した内容は残っています。」 |
| 保存でファイルに書けなかったとき（ダイアログ） | 「データベースには保存しましたが、ファイルに保存できませんでした。%s」 |
| 一覧の印 | 「ファイルと内容が違います」 |

`%s` の違う項目は、実際の名前で並べる（例: `chunk.php`・`description`・`category`、`manifest.json がありません`）。

## Plan of Work

DB を正本にする変更と、編集画面の 1 件の操作を M1 に、まとめて扱う場所（一覧・CLI）と文書を M2 に分ける。

- **M1 だけで main に入れても、データは失われない。** ファイルを書くのは、利用者が選んだ要素だけ。先にあるファイルは、利用者が「ファイルを上書きする」をクリックするまで書き換えない。DB の内容は、「ファイルから読み込む」を確認のうえでクリックするまで書き換えない。定義を DB へ写すマイグレーションは、値を追加するだけで削除しない。
- **M2 は、M1 の関数を呼ぶ入口を追加するだけ**で、保存の形を変えない。

新しい処理は `EvoElementFile`（`manager/includes/element_file.class.inc.php`）にまとめる。`EvoElementManifestWriter` は、manifest.json の中身の組み立て（`compose()`・`prepare()`）とファイルの置き換え（`replaceFile()`）だけを受け持つ。`EvoElementBody` は同梱の要素のままで、触らない。

コードの量の見積もり（実装の前の概算）:

| 段階 | 追加 | 削除 |
| --- | --- | --- |
| M1 | 約 900 行（`EvoElementFile` 約 250、画面と処理 約 150、マイグレーション 2 本 約 60、言語ファイル 2 つ 約 60、単体テストと smoke 約 300、文書 約 80） | 約 450 行（`refusal()`・`sync()` とテスト 約 200、`generate()` まわり 約 120、マイグレーションと SQL 約 25、文言と文書 約 100） |
| M2 | 約 550 行（一覧の画面と処理 約 200、CLI 約 130、一覧の印と 2 か所の書き込み 約 40、smoke と文書 約 180） | 少し |

前の設計は、旧 M2 だけで追加 1461 行・削除 166 行（`git diff --stat origin/main...backup/586-m2-run-from-file` の実測）で、旧 M3・旧 M4 が残っていた。

## Concrete Steps

### M1: DB を正本にそろえ、編集画面から使えるようにする

1. **使わないものを削除する。**
   - `manager/includes/migrations/20261230_230000_add_element_file_columns.php` を削除する。
   - `manager/includes/setup/create_tables.sql` から、`body_hash` の 5 行（221・248・285・314・334 行）と、`site_htmlsnippets`・`site_templates` の `body_source` の 2 行（220・333 行）を削除する。
   - `manager/includes/migrations/20261231_100000_drop_element_file_columns.php` を作る。`site_snippets`・`site_plugins`・`site_modules`・`site_htmlsnippets`・`site_templates` の `body_hash` と、`site_htmlsnippets`・`site_templates` の `body_source` を、既定値（`''`・`'db'`）以外の行がないときだけ `dropColumnIfExists()` で削除する。あれば残して `log()` に表と列の名前を書く（`migrations.md` の「利用者のデータを消さない」）。
   - `EvoElementFile` から `refusal()`・`sync()` を削除し、`write()` から `refusal()` の呼び出し・sha1 の戻り値・`opcache_invalidate()` を除く。
2. **「サイトの要素のパスか」の判定を 1 か所に置く。** `EvoElementManifest::isSitePath(string $path): bool`（`assets/elements/` で始まり、`isValidPath()` を通る）を追加し、置き場所の文字列は `EvoElementManifest::SITE_DIRECTORY` の 1 か所だけにする。
3. **`EvoElementProperties::resolve()` を変える。** `manifest_path` が `isSitePath()` の行は manifest.json を読まず、`manifest_path` が空の行と同じ読み方（`definitions` があれば `definitions`、なければ `none`）にする。戻り値の `path` は今までどおり返す。`decode()`・`encode()` のコメントの「`manifest_path` があるときは `definitions` を読まない」を直す。
4. **定義を DB へ写すマイグレーション** `20261231_110000_keep_site_element_definitions.php`。`site_snippets`・`site_plugins`・`site_modules` の、`manifest_path` が `assets/elements/` で始まる行について、manifest.json を読めれば、`properties` を `EvoElementProperties::encode(今の values, manifest の properties())` で書く。読めない行は変えずに `log()` に残す。何度実行しても同じ結果になる。
5. **`EvoElementManifestWriter` を直す。**
   - 「行き来する項目」の一覧を定数にし、`compose()` がこの一覧と見出しのキーだけを返すようにする（TV の対応表 `tvFields()` も一覧に寄せる）。`file` を書く。
   - `properties()` は、定義の `default` をそのまま書く（空でない既定値を除くのは、つなぐときの `prepare()` の役目にする）。
   - `merge(array $existing, array $composed): array` を追加する。元のファイルのキーの順を保ち、見出しと一覧のキーを `$composed` の値に替え（`$composed` にない一覧のキーは削除）、ほかのキーは残す。`name` は `$existing` にあれば残す。
   - `replaceFile()`: 置き換える先のファイルがあって `is_writable()` でなければ、`not_writable` で断る。新しく作るフォルダーとファイルは、`evo()->newFolderPermissions()`・`newFilePermissions()` に合わせる（元のファイルがあれば、今までどおりそのパーミッションを引き継ぐ）。
   - `generate()`・`run()`・`checkExisting()`・`write()` は `EvoElementFile` へ移して削除する。
6. **`EvoElementFile` を作り直す**（署名は Interfaces）。
   - `encode()`: 守りの行 ＋ 本体。本体の CRLF・CR を LF にする。`decode()`: 先頭の BOM を外してから、守りの行（なければ PHP の種類だけ先頭の `<?php`）を外す。
   - `differences()`: manifest.json を `EvoElementManifest::fromFile()` で読み、読めなければ理由を 1 項目で返す。`type` が違えば 1 項目。一覧のキーごとに、DB から `compose()` した値とファイルの値を比べ（文字列は改行を LF にそろえ、`events`・`templateAssignments` は並べ替え、`properties` は `normalizeProperty()` を通す）、違うキーの名前を返す。本体のファイルは「行き来する項目」の決まりで比べる。本体のファイルの実体（`realpath()`）が manifest.json のフォルダーの外なら、読めないものとして扱う。
   - `startMirror()`: 行を読み、`prepare()` を通す。置き場所（`EvoElementManifestWriter::relativePath()`）の状態で分ける（Validation の表 2）。DB には `manifest_path`、`properties`（`encode($keep, $prepared['definitions'])`）、`body_source` が `'file'` の行は `'db'`（同梱のファイルを失った行をつなぎ直すときの今の決まり）、`stampFields()` を書く。`evo()->clearCache()` と `logEvent()` は今の `generate()` と同じ。今の `run()` の確かめ（`assets/elements/` 以外を指す `manifest_path` の先にファイルがあるのに読めない行は、`broken_existing` で断る）は残す。チャンクとテンプレートで、読める manifest.json が `assets/elements/` の外にある行は、断らずに `assets/elements/` に新しく作ってつなぐ（識別子は `local/<名前>`。元の manifest.json は変えない）。
   - `stopMirror()`: `manifest_path` を空にする。ファイルは削除しない。
   - `export()`: DB の行と関連の行から `compose()` → 元の manifest.json が読めれば `merge()` → `EvoElementManifest::fromArray()` で確かめる → 本体のファイル、manifest.json の順に `replaceFile()` で書く。DB は書かない。
   - `import()`: manifest.json を読む（読めなければ断る）。`type` が違う、`requires` を満たさない（`EvoElementProperties::unmetRequirements()`）、`events` に `system_eventnames` にない名前がある、`templateAssignments` に `site_templates` にない名前がある、本体のファイルがない・読めない、のどれかなら、何も変えずに理由を返す。通れば、一覧の項目をすべて DB に書く（`db()->table()`・`db()->run()`。プラグインは行とイベントを 1 つのトランザクションで。イベントの実行順は、残る行はそのまま、新しい行は末尾）。`properties` は `encode(今の values, manifest の properties())`。`stampFields()`、`clearCache()`、`logEvent()`。最後に、本体のファイルが DB と同じでなければ（守りの行がない・BOM がある）、本体のファイルを書き直す。
   - 失敗は、今の `EvoElementManifestWriteException`（言語キー `notice_manifest_error_<key>`）を使う。追加するキー: `shared`・`unreadable`・`wrong_type`・`requires_unmet`・`unknown_events`・`unknown_templates`・`body_missing`。
7. **a=137 の処理を広げる。** `manager/processors/element/generate_manifest.processor.php` を `element_file.processor.php` に改名し、`manager/index.php:570` を直す。`element_type`・`id` は今までどおり URL のクエリで受け（`get_choicevar()`・`get_intvar()`）、`op` を `get_choicevar('op', ['start', 'stop', 'import'], 'start')` で受ける（上書きは保存の処理が行うので、M1 では `export` の入口を作らない）。権限は今と同じ `manager()->canSaveElement($type, 'edit')`。成功は `manager()->notice()`、失敗は `manager()->noticeDialog()` で、要素の編集画面へ戻る。a=137 は `csrfProtectedActions()` に載っている（`csrf_token.php:240`）。
8. **編集画面の行を置き換える。** `EvoElementPropertiesForm::generateRow()`（`element_properties_form.class.inc.php:74`）を `fileRow()` にし、Context の「画面の文言の案」の 3 つの状態を出力する。行は `EvoFieldRow`、ボタンは今と同じ `data-evo-post`・`data-href`・`data-evo-confirm`、「ファイルを上書きする」だけは a=137 へ送らず、確認（`EvoDialog`）のあと、編集フォームに `element_file_overwrite=1` を足して画面の保存ボタンを押す（`element-manifest-view.js`）。新規の画面・読み取り専用の画面（`isElementFormReadOnly()`）・`assets/elements/` の外の manifest.json が読める行（状態 `manifest`。チャンクとテンプレートを除く）には、ボタンを出力しない。`manifest_path` が `assets/elements/` 以外を指していて読めない行（`manifest_error`）には、今と同じく「ファイルにも保存する」を出力する。`metaRows()`（`:372`）の識別子と「manifest.json の場所」は、ファイルにも保存している要素では、`differences()` と一緒に読んだ manifest.json から出力する（読めなければパスの文字だけ）。
9. **保存の処理 6 本に 2 行ずつ追加する。** `ManagerAPI`（`ex_managerapi.php`）に 2 つのメソッドを追加する。
   - `requireElementFileInSync(string $type, int $id): bool`: 新規・ファイルにも保存していない行は `false`。保存している行は、`differences()` が空か、`post_boolvar('element_file_overwrite')`（「ファイルを上書きする」）が真なら `true`。どちらでもなければ `redirectToElementForm()` で戻す。置く場所は、保存前のイベント（`OnBefore*FormSave`）の前。
   - `exportElementFile(string $type, int $id): void`: `EvoElementFile::export()` を呼び、失敗したら `noticeDialog()` を積む（保存は取り消さない）。置く場所は、保存後のイベントと `clearCache()` のあと、`EvoFormFlow::redirectAfterSave()` の前。1 つ目が `true` を返したときだけ呼ぶ。
10. **複製とゴミ箱。** `duplicateElement()` は、複製元の `manifest_path` が `isSitePath()` なら、複製の `manifest_path` を空にする。`EvoElementTrash` は変えない。`EvoElementInstaller` のチャンクとテンプレートの上書きは、行の `manifest_path` が `isSitePath()` なら書き換えない。
11. **言語ファイル**（`manager/includes/lang/ja.php`・`en.php`）。本人に確かめた文言で追加し、使わなくなったキー（`element_manifest_generate*`・`confirm_generate_manifest`・`notice_manifest_generated`・`notice_manifest_linked` など）は、grep で使用箇所がないことを確かめてから削除する。`notice_manifest_error_*` の「作成しませんでした」は、保存にも使うので言い回しを直す。
12. **文書。** `assets/docs/element-manifest.md` の「置き場所」「プロパティの設定値」「読めない manifest.json」「動くのに要るバージョン」「管理画面からの生成」「検証とクラス」を直す。`method-index.md`・`migrations.md`（マイグレーションの例の ID）に触れていれば直す。
13. **テスト。** `tests/Unit/ElementFileTest.php` を作り直し、`ElementManifestWriterTest.php` の `compose()` の既定値のテストを直す。`.github/validation/smoke.js` に M1 の受け入れの 1〜6 を追加する。

期待する結果: チャンクの編集画面で「ファイルにも保存する」をクリックすると、`assets/elements/chunk/<名前>/manifest.json` と `chunk.php` ができ、保存するたびに両方が変わる。公開側の表示は、どの操作でも DB の内容のまま。

コミットの案:

1. `refactor(element): 使わない body_hash と refusal を取り除く`（手順 1）
2. `feat(element): サイトの要素のプロパティの定義を DB から読む`（手順 2〜4）
3. `feat(element): 選んだ要素をファイルにも保存する`（手順 5〜11、13）
4. `docs(element): ファイルへの保存の決まりを書く`（手順 12）

### M2: 一覧・一括の操作・CLI・文書

1. **一覧の印。** `EvoElementPropertiesForm::fileBadge(string $type, array $row): string` を追加し、`element_list.class.inc.php:403` と `actions/element/modules.static.php:204` の、今の印（`unsupportedBadge()`・`bodySourceBadge()`）の並びに追加する。ファイルにも保存している行だけ `differences()` を呼ぶ。`EvoElementList::rows()`（`:282`）は、6 種類とも `manifest_path` を読むようにする。印は、一覧の画面へのリンクにする。
2. **一覧の画面**（番号は空いているもの。今は 156 が空き。着手のときに `grep -o "case 15[0-9]:" manager/index.php` で確かめる）。`manager/actions/element/element_files.static.php`。保存の権限がある種類の、ファイルにも保存している要素のうち、内容が違うものを `DataTable`（`data-table.md`）で表示する。列は、種類・名前（編集画面へのリンク）・違う項目・保存先。ボタンは「すべて読み込む」「すべて上書きする」の 2 つで、`data-evo-post` と `data-evo-confirm`（件数を入れる）。0 件のときは、その文だけを表示する。入口は、種類ごとの一覧（`EvoElementList::extraLinks()`、`element_list.class.inc.php:71`）とモジュール管理の右上のボタン。
3. **一括の処理。** a=137 に `op=export` と `scope=all` を追加する。表示と同じ条件の要素を順に `import()`・`export()` し、成功の件数を `notice()`、失敗した要素の名前と理由を `noticeDialog()` で知らせる。1 件の失敗で残りを止めない。
4. **名前の変更とカテゴリーの一括の変更。** `EvoElementOperation::rename()` と `run()` の `category` で、変える前に内容が同じだった要素だけ、変えたあとに `export()` する。`renameElementTags()` も、旧名のタグを含む、ファイルにも保存しているチャンクとテンプレートを `REPLACE` の前に調べ、内容が同じだったものだけを `export()` する。失敗は `noticeDialog()` で、要素の名前と理由を出す。名前の変更は取り消さない。
5. **CLI** `manager/includes/cli/commands/element-file.php`（`php evo.php element:file`）。
   - `status [<種類>]`: ファイルにも保存している要素と状態を 1 行ずつ出力する。内容が違うものがあれば終了コード 1。
   - `start <種類> (--name=NAME | --id=ID | --all)`: `--all` は、その種類の `manifest_path` が空の要素すべて。
   - `stop`・`import`・`export`: 同じ指定。`import`・`export` の `--all` は、内容が違うものすべて。種類を省くと 6 種類。
   - 引数の読み方と、同じ名前の行が 2 つ以上あるときの扱いは `element-body.php` に合わせる。`manager/includes/cli/README.md` に追加する。
6. **文書。** `element-manifest.md` に「サイトで git に入れる手順」（`.gitignore`、最初の 1 回の `start`、ファイルを送ったあとの `import`、名前の変更とフォルダー名、新しい要素は管理画面で作ること、SemVer に直せないバージョンは manifest.json に書けないこと）を書く。`file-storage.md`・`cache-mechanism.md`・`deprecations.md`（今の main の「manifest.json を作成」からの違い）・`method-index.md` を直す。`/doc-audit` を実行する。
7. **smoke** に M2 の受け入れを追加する。

コミットの案:

1. `feat(element): ファイルと内容が違う要素を一覧で扱う`（手順 1〜3）
2. `feat(element): 名前とカテゴリーの変更をファイルにも保存する`（手順 4）
3. `feat(cli): element:file を追加する`（手順 5）
4. `docs(element): 要素のファイルを git で扱う手順を書く`（手順 6）

M1 は #586 に紐づけないブランチ `feat/586-save-elements-to-files` から、M2 の PR は `gh issue develop 586` で作ったブランチから作成する（紐づいたブランチの PR は、マージで Issue を閉じるため）。

## Validation and Acceptance

検証は `adaptive-validation-runner` スキルの Docker 環境で行う。PHP は 7.4 と 8.4。

    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
    docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.4-cli vendor/bin/phpunit
    php .github/scripts/element-manifest-lint.php
    php .github/scripts/lang-key-lint.php

### M1 の受け入れ

1. チャンク `footer` の編集画面で「ファイルにも保存する」をクリックすると、`assets/elements/chunk/footer/manifest.json` と `chunk.php` ができる。`head -1 chunk.php` は `<?php __halt_compiler(); ?>`。スニペットでは `<?php defined('MODX_BASE_PATH') || exit;`。
2. `curl -s -o /dev/null -w '%{http_code} %{size_download}' <サイト>/assets/elements/chunk/footer/chunk.php` が `200 0`。スニペットの本体に書いた `echo` も出力されない。`namespace Foo;` で始まるスニペットも保存でき、URL で開いても本体は実行されない。
3. 編集画面で本文と説明を変えて保存すると、`chunk.php` と manifest.json の `description` が変わり、公開側の表示も変わる。
4. `chunk.php` を直接書き換える。公開側の表示は変わらない。編集画面に「ファイルとデータベースの内容が違います（chunk.php）」が表示される。そのまま保存すると、保存されずに編集画面へ戻り、入力した本文が残っている。「ファイルを上書きする」をクリックすると、DB とファイルが入力の内容になる。
5. もう一度 `chunk.php` を書き換えて「ファイルから読み込む」をクリックすると、DB と公開側の表示がファイルの内容になる。manifest.json の `description`・`category` を書き換えて読み込むと、説明とカテゴリーが変わる（カテゴリーは、なければ作られる）。
6. プロパティを持つスニペットで、manifest.json を削除する。公開側の出力は変わらない（既定値も渡る）。編集画面は「内容が違います（manifest.json がありません）」になり、「ファイルを上書きする」で作り直せる。
7. manifest.json に `"license": "MIT"` と `"requires": {"php": ">=7.4"}` を手で追加して読み込み、編集画面で保存しても、2 つのキーが残っている。`"requires": {"php": ">=99"}` に変えると、読み込みが理由つきで断られ、DB は変わらない。
8. 「ファイルへの保存をやめる」をクリックすると、ファイルは残り、編集画面が「データベースだけに保存しています」になる。公開側の出力は変わらない。
9. 複製した要素の `manifest_path` は空で、複製を保存しても元のファイルは変わらない。削除してゴミ箱から戻すと、元の `manifest_path` に戻る。
10. プラグインで、manifest.json の `events` を 1 つ増やして読み込むと、そのイベントで動く。`system_eventnames` にない名前を書くと、読み込みが断られる。TV で、`caption` と `templateAssignments` を書き換えて読み込むと、見出しとテンプレートの割り当てが変わる。
11. 何も選んでいないサイトで smoke がすべて通り、PHP のエラーログに新しい警告がない。`ci-upgrade` の全タグが通り、アップデートのあと `body_hash` の列がない。
12. main で「manifest.json を作成」をクリックしてあるスニペット（開発サイトの状態）をアップデートすると、公開側に渡る引数が前と同じで、編集画面は「内容が違います（snippet.php がありません）」になる。
13. `mm_rules` と Bootstrap を「ファイルにも保存する」にすると `assets/elements/` にファイルができ、`assets/` の配布されたファイルは変わらない。アップデートで同梱のテンプレートを上書きすると、「内容が違う」になる。

### 表 1: `resolve()` を通る行（main と同じかを確かめる）

| 行 | 定義の元 | 期待 |
| --- | --- | --- |
| `manifest_path` が空、`definitions` なし | なし | main と同じ |
| `manifest_path` が空、`definitions` あり・旧形式の文字列 | DB | main と同じ |
| 同梱の要素（`assets/snippets/ditto/manifest.json` など。`body_source` が `'file'` と `'db'`） | manifest.json | main と同じ。`element-manifest-lint.php` の `runtime-*` が通る |
| 外から入れた要素（`assets/snippets/<名前>/manifest.json`）。読めない・`requires` を満たさない場合を含む | manifest.json | main と同じ（動かない） |
| `manifest_path` が `assets/elements/` の下 | DB | manifest.json の有無・中身にかかわらず、DB の定義と設定値で動く |

### 表 2: 「ファイルにも保存する」をクリックしたときの、置き場所の状態

| 置き場所の状態 | 結果 |
| --- | --- |
| フォルダーがない、または manifest.json も `<種類>.php` もない | 2 つのファイルを作る。「同じ」になる |
| manifest.json があり、`type` と `elementName` がこの要素と同じ | 書かずにつなぐ。比べて「同じ」か「内容が違う」 |
| manifest.json がなく、`<種類>.php` だけがある | 書かずにつなぐ。「内容が違う（manifest.json がありません）」 |
| manifest.json が別の要素のもの（`type` か `elementName` が違う） | 断る（`other_element`）。何も変えない |
| manifest.json が読めない・壊れている | 断る（`broken_existing`）。何も変えない |
| ほかの行が同じ `manifest_path` を持つ | 断る（`shared`）。何も変えない |
| フォルダーが `assets/` の外を指すシンボリックリンク | 断る（`outside_assets`）。何も変えない |
| フォルダーを作れない・書き込めない | 断る（`not_writable`）。DB も変えない |
| プロパティの名前が manifest.json の形に合わない・空を既定値にできない | 断る（今の `bad_property_names`・`empty_not_representable`） |

### 表 3: ファイルにも保存している要素の、ファイルの状態

| ファイルの状態 | 表示 | 保存 | 「ファイルから読み込む」 | 「ファイルを上書きする」 |
| --- | --- | --- | --- | --- |
| DB と同じ | 同じ | DB とファイルに保存 | （ボタンなし） | （ボタンなし） |
| 本体か manifest.json の項目が違う | 内容が違う | 戻す | DB がファイルの内容になる | ファイルが DB の内容になる。残すキーは残る |
| manifest.json がない | 内容が違う | 戻す | 断る | 2 つとも作り直す |
| manifest.json が壊れている・1 MiB を超える | 内容が違う | 戻す | 断る | 新しく書く（残すキーは引き継げない） |
| `<種類>.php` がない | 内容が違う | 戻す | 断る | 作り直す |
| `<種類>.php` に守りの行がない・BOM がある | 内容が違う | 戻す | 読み込み、本体のファイルを守りの行つきで書き直す | 守りの行つきで書く |
| `<種類>.php` の改行が CRLF（中身は同じ） | 同じ | DB とファイルに保存（ファイルは LF になる） | （ボタンなし） | （ボタンなし） |
| ファイルが読み取り専用、またはフォルダーに書き込めない | 中身による | 同じなら DB に保存し、ダイアログで知らせて「内容が違う」になる | 読み込める（守りの行の書き直しが必要なら、その失敗を知らせる） | 断る。ファイルは変わらない |
| `<種類>.php` が、フォルダーの外を指すシンボリックリンク | 内容が違う | 戻す | 断る | 断る（リンクを通して書かない） |
| manifest.json の `type` が違う | 内容が違う | 戻す | 断る | DB の内容で書く |

表 2・3 のうち、ファイルだけで決まる行（`differences()`・`export()`・`replaceFile()`）は単体テストで、DB を使う行は smoke で確かめる。

単体テスト（`tests/Unit/ElementFileTest.php`）で確かめること:

- `decode(encode($body))` が、改行の種類を除いて元と同じ（CRLF・末尾が `?>`・空・`<?php` で始まる本体・HTML の中の `<?xml`）。BOM つき・守りの行なし・`<?php` で始まるファイルも読める。
- 全部のプロパティのキー（`label`・`description`・5 つの型・`options`・`default`・`placeholder`・`group`・`required`）を使った manifest.json を、DB の `definitions` に入れて `compose()` すると、元と同じになる（**要確認**: 同じにならないキーがあれば、`EvoElementProperties::compactDefinition()` を直す。M1 の最初に確かめる）。
- 6 種類それぞれで、`compose()` が返すキーが、見出しのキーと「行き来する項目」の一覧に入っている。
- `merge()` が、キーの順と残すキー（`$schema` を含む）を保ち、空になった一覧のキーを削除する。
- 読み取り専用のファイルを `replaceFile()` が置き換えない。

### M2 の受け入れ

1. チャンク 2 件とスニペット 1 件のファイルを書き換えると、3 つの一覧の行に「ファイルと内容が違います」が表示され、一覧の画面に 3 件が並ぶ。「すべて読み込む」で 3 件とも DB に入り、一覧の画面が 0 件になる。
2. 1 件のファイルを読み取り専用にして「すべて上書きする」をクリックすると、ほかの要素は上書きされ、その 1 件の名前と理由がダイアログに表示される。
3. チャンクの名前をツリーで変えると、そのチャンクの manifest.json の `elementName` が新しい名前になる。そのチャンクを `{{旧名}}` で呼んでいたテンプレート（ファイルにも保存している）は、`template.php` の中も `{{新名}}` になり、「同じ」のまま。先に `template.php` を直接書き換えてあった場合は、ファイルは変わらず「内容が違う」になる。どちらも公開側は新しい名前で表示される。
4. `php evo.php element:file status` が、内容が違う要素を出力して終了コード 1 を返す。`import --all` のあとは終了コード 0。`start chunk --all` で、ファイルにしていないチャンクすべてにファイルができる。
5. 保存の権限がない種類は、一覧の画面に表示されず、一括の操作の対象にもならない。

## Idempotence and Recovery

- マイグレーション 2 本と、4 つの操作（`start`・`stop`・`import`・`export`）は、何度実行しても結果が同じ。
- 保存の途中で止まったとき（DB に書いたあと、ファイルを書く前）: DB が新しく、要素は「内容が違う」になる。「ファイルを上書きする」で直る。
- `export()` の途中で止まったとき（本体のファイルを書いたあと、manifest.json を書く前）: 「内容が違う」になり、もう一度上書きすれば直る。一時ファイルは `.php` で終わる名前なので、残っても URL で中身は見えない。
- `import()` は、確かめを全部通してから DB に書く。途中で止まったときは、もう一度読み込む。
- ファイルを失ったとき: サイトは DB で動き続ける。「ファイルを上書きする」で作り直す。
- DB を前の状態に戻したとき: 「内容が違う」になり、どちらを使うかを選ぶ。
- 前のバージョンのファイルに戻したとき（M1 の前の main）: `manifest_path` が `assets/elements/` を指す行は、manifest.json から定義を読む動きに戻る。DB の `definitions` は読まれないだけで、残る。
- M1 と M2 は、それぞれの終わりで止められる。

## Artifacts and Notes

- Issue: #586
- 前の段階: `.agent/plans/archive/2026-12-30-element-file-source.md`（#2553）
- 置き場所の決定: #2183（閉じた）
- 採用しなかった実装: ブランチ `backup/586-m2-run-from-file`。使える部品は、`EvoElementManifestWriter::replaceFile()` のパーミッションの扱い（`newFolderPermissions()`・`newFilePermissions()`）と、smoke の要素の作り方。
- 並走中の作業との重なり: #676（API の書き込み）が要素の保存を扱うなら、保存のあとに `EvoElementFile::export()` を呼ぶ。呼ばなくても、その要素が「内容が違う」になるだけで、データは失われない。
- 今は直さないもの:
  - スニペットの保存は本体を `trim()` する。末尾に改行のあるファイルを読み込んだあとに画面で保存すると、ファイルの末尾の改行がなくなる（git の差分に 1 行表示される）。
  - SemVer に直せないバージョン（`1.2b` など）は manifest.json に書けないので、読み込むと `version` の列が空になる。
  - manifest.json を書くと、字下げは 4 つのスペースにそろう（手で整えた字下げは残らない。キーの順と、一覧にないキーは残る）。
  - 「ファイルから読み込む」で上書きした DB の内容は、元に戻せない（要素には変更履歴がない）。確認のダイアログで知らせる。
  - 違いの中身（差分）を画面で見る機能は作らない。git か、編集画面とファイルを見比べる。

実装と検証が終わったら、その完了を伝え、本人の確認を取ってからアーカイブする（`.agent/PLANS.md` の「完了処理プロトコル」）。

## Interfaces and Dependencies

`EvoElementFile`（`manager/includes/element_file.class.inc.php`）。外部のライブラリは使わない。

    public const PHP_GUARD = "<?php defined('MODX_BASE_PATH') || exit;\n";
    public static function encode(string $type, string $body): string
    public static function decode(string $type, string $source): string
    public static function isMirrored(array $row): bool            // manifest_path が assets/elements/ の下か
    public static function differences(string $type, array $row): array   // 違う所の名前の配列。空なら同じ
    public static function startMirror(string $type, int $id): array      // ['path' => string, 'created' => bool]
    public static function stopMirror(string $type, int $id): void
    public static function export(string $type, int $id): void            // DB → ファイル。DB は書かない
    public static function import(string $type, int $id): array           // ['file_name' => ファイルの elementName が DB と違うときの名前。同じなら null]

- 失敗はどれも `EvoElementManifestWriteException`（`key()`・`args()`・`level()`・`userMessage()`）。権限は呼び出し側が `manager()->canSaveElement($type, 'edit')` で確かめる。
- `EvoElementManifest::isSitePath(string $path): bool`、`EvoElementManifestWriter::merge(array $existing, array $composed): array`。
- `ManagerAPI::requireElementFileInSync(string $type, int $id): bool`、`ManagerAPI::exportElementFile(string $type, int $id): void`。
- 入口: a=137（`op` は `start`・`stop`・`import`。M2 で `export` と `scope=all`）、M2 の一覧の画面、CLI の `element:file`。
- DB: 列を追加しない。`body_hash`（5 表）と、`site_htmlsnippets`・`site_templates` の `body_source` を削除する。`properties` 列の `definitions` を、ファイルにも保存している要素でも使う。
- イベント: 今の `OnBefore*FormSave`・`On*FormSave` の順を変えない。新しいイベントは追加しない。読み込みでは保存のイベントを呼ばない（インストーラーの上書きと同じ）。
- 互換: 何も選んでいない要素、同梱の要素、外から入れた要素は変わらない。今の main との違いは、`assets/elements/` の manifest.json を直接書き換えても、読み込むまで反映されないこと、`requires` を実行時に確かめないこと（未リリースの動きなので、`deprecations.md` には main を使っているサイト向けに 1 項目だけ書く）。
