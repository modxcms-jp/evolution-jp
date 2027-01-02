# テスト

自動のテストは 2 種類ある。速さは、テストとは別のスクリプトで測る（「表示の速さの計測」）。確かめたいものが DB・`$modx` を使うかどうかで選ぶ。

| 種類 | 対象 | 置き場所 | 流れるとき |
| --- | --- | --- | --- |
| 単体テスト（PHPUnit） | グローバルの状態を持たないクラスと関数 | `tests/` | すべての PR と main への push |
| HTTP と DB の回帰テスト | DB と `$modx` を通る動き（タグの展開、`db()` の戻り値） | `.github/validation/` | 夜間の定期実行（`.github/workflows/nightly-validation.yml`） |

## 検証環境

動作確認はできるだけ Docker 環境（`compose.yml` / `manager/docker/Dockerfile`）で行う（決まりは `AGENTS.md` の「検証環境」）。

- `php evo.php` は、ホストから `docker compose exec <app-service> php evo.php ...` で実行する
- 関数単体の確認も、ホストの PHP ではなく検証用イメージの `php` で動かす（ホストには zip などの拡張が無いことがある）
- 「ホストで動かせないので未確認」で済ませない。Docker で確かめられないときだけ、その理由を書く
- 画面や DB を含む確認は `adaptive-validation-runner` スキルに従う
- 標準の環境は 1 つの版（PHP・DB）に固定されている。`README.md` の動作要件にある版との互換性に関わる変更（新しい PHP でしか使えない構文や関数、特定の DB に固有の SQL など）は、対象の版の公式イメージ（例: `php:7.4-cli`、`mysql:5.7`、`mysql:9.7`）を使い、これも Docker で確かめる
- MySQL 9.x は 9.7 LTS（`mysql:9.7`）で確かめる。MySQL 9.x につなぐときの PHP は 7.4.4 以上（`caching_sha2_password` のため）。9.6 以降は SQL の `MD5()`・`SHA1()` が既定で使えないので、検証のスクリプトで利用者を作るときは `lib.js` の `passwordHash()` を使う

## 不具合の修正とテスト

不具合を直す PR は、再発を防ぐテストを同じ PR に含める。種類は上の表で選び、書き方は以下の各節に従う。

- 単体テストか、タグの展開の回帰テストで書けるときは、修正の前に、修正前のコードで失敗するテストを先に書く。修正後に通ることも確かめ、PR の本文の `確認手順` に「修正前に失敗・修正後に通る」を書く
- 形式的にすべての不具合にテストを足すことは求めない。画面の見た目や、DB・`$modx` を使うがタグの展開ではないものなど、今の仕組みでテストにできない領域は、テストを足さず、`確認手順` に理由と代わりの確かめ方を書く
- 意図的な仕様変更・出力の変更では、既存のテスト（単体テスト・フィクスチャ）を直すことを変更の一部として扱う。PR の本文に、どのテストがなぜ変わるかを書く

## 単体テスト（PHPUnit）

グローバルの状態を持たないクラスと関数の単体テストを `tests/` に置く。DB・`$modx` を使うものはここでは確かめない（下の「タグの展開の回帰テスト」の仕組みで確かめる）。

### 実行

リポジトリの直下で、Docker の公式イメージを使う（ホストの PHP に頼らない）。

```
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
```

`php:7.4-cli` を `php:8.4-cli` などに替えれば、ほかの版でも動かせる。`php:8.6-cli` は mbstring を含まず PHPUnit が起動しないので、`manager/docker/Dockerfile` の `FROM` を変えてビルドしたイメージ（`.claude/skills/adaptive-validation-runner/references/environment.md` の「ほかの PHP の版で検証するとき」）を `--entrypoint php` で使う。

- PHPUnit は 9.6 系。9.6 は Life Support（新しい PHP に合わせる変更だけ。バグ修正は 2024-02 で終了）で、PHP 7.3 以上が対象。`composer.json` の `config.platform.php` を 7.4.33 にして lock を作る。上げる先は 12（PHP 8.3 以上）で、そのとき `@dataProvider` を `#[DataProvider]` の属性に替える。1.4 も PHP 7.4 をサポートする（#2115）ので、動作要件の下限を PHP 8.3 以上に上げるまでは 9.6 系のまま使う
- テストのコードも PHP 7.4 で動く書き方にする（`match`・名前付き引数・属性など PHP 8 の構文は使わない）。data provider は `public static function`
- CI は `.github/workflows/phpunit.yml`。すべての PR と main への push で、下限（7.4）と上限（8.6）の 2 本を回す
- PHP の警告・非推奨・notice は例外になり、テストが失敗する（`phpunit.xml.dist` の `convert*ToExceptions`）

### 置き場所と書き方

- `tests/bootstrap.php`: 必要なファイルだけを `require_once` する。`$modx` を作らない。読むだけで DB・`$modx` に触れるファイルは足さない
- `tests/Unit/<対象>Test.php`: クラス名は `<対象>Test`、テストは `test…` のメソッド
- `exit` する関数（`base_path()` など）をテストしない。`exit` に当たると PHPUnit が黙って止まる。`tests/ExitGuard.php` が終わりの目印を立て、目印が無いまま終わると終了コード 1 にする。終了コードを確かめたいファイルは、`proc_open` で別のプロセスとして動かす（例: `DefinePathTest`）
- モック（DBAPI・DocumentParser など）は作らない。作り直しの予定がある部分に合わせると、後で無駄になる
- `$_SESSION` だけを使うクラスは、`setUp()`・`tearDown()` で退避して戻せば単体テストにしてよい（DB・`$modx` は使わない。例: `DocumentUndoTest`）
- ファイルを使う処理（`EvoHtaccess` など）は、`sys_get_temp_dir()` に一時のディレクトリを作り、`tearDown()` で消す
- 過去に直した不具合の再発を防ぐテストから足す。クラスのコメントに Issue 番号を書く（何が壊れていたかが分かる）

### 配布 zip に入れない

`/tests/`・`/vendor/`・`/composer.json`・`/composer.lock`・`/phpunit.xml.dist` は `.gitattributes` の `export-ignore` で配布 zip から外す。`composer.json` は開発用の依存だけを書く。

## タグの展開の回帰テスト（HTTP と DB）

タグの書き方（入れ子・循環・修飾子・閉じていない記号 など）と、その出力の組を、Docker の検証環境で繰り返し確かめる。期待値は「今の main の出力」で、正しい仕様を決めたものではない（今の挙動を記録するテスト。#2074 のパーサーの刷新と #2059 の分け直しで、意図しない変化に気づくためのもの）。不具合とわかっている出力も、直すまでは今の出力のまま記録する（ケースの `title` と `source` に、直す予定の Issue を書く）。

### 置き場所

- `.github/validation/tag-regression.js`: 流すスクリプト
- `.github/validation/tag-regression/*.json`: フィクスチャ。題材ごとに 1 ファイル（`pairing.json`: 記号の組み方、`cycle-modifier.json`・`cycle-plain.json`: 循環、`conditional.json`: 条件分岐の中のタグ、`placeholder-swap.json`: プレースホルダーの入れ替え、`modifier.json`: 修飾子、`modifier-builtin.json`: 組み込みと独自の修飾子の出力、`modifier-notice.json`: 独自の修飾子の中で PHP の通知が出たときの出力、`filter-api.json`: 修飾子を PHP から使う `evo()->filter()`、`eform.json`: eForm のスニペット、`language-param.json`: Ditto・eForm の &language、`datagrid.json`: 修飾子 :datagrid の件数、`server-value.json`: 起動時に整える `$_SERVER` の値、`order.json`: スニペットの実行の順序と回数、`placeholder-timing.json`: プレースホルダーの値が決まる時点、`uncached.json`: `[[ ]]` と `[! !]`、`params.json`: 引数の書き方、`undefined-literal.json`: 無いタグ・リテラル・コメント、`condition-value.json`: 条件分岐の条件の読み方、`parse-event.json`: `OnParseDocument` の回数、`parser-rules.json`: 見落としやすい規則と、直す候補の動き、`trace.json`: 動きの記録とキャッシュの方式、`bundled-elements.json`: 同梱の要素と管理画面がパーサーに頼っているところ。書き方と出力の決まりのまとめは `tag-syntax.md`）

### いつ流すか

- CI では、`nightly-validation.yml` の `install-smoke` の 4 本（標準の組み合わせ、下限の PHP 7.4・MySQL 5.7、上限の PHP 8.6、MySQL 9.7 LTS）で、夜間に流れる。期待値は 1 つで、どの版でも同じ出力になることも確かめている
- パーサーの主なファイルを変えた PR でも流れる（ワークフローの `paths`。必須のチェックではない）。ほかの PR では流れない。パーサー（`manager/includes/document.parser.class.inc.php`・`manager/includes/extenders/ex_modifiers.php`・`manager/includes/traits/` など、タグの展開に関わるコード）を変える PR は、手元で流してから出す
- フィクスチャを `--update` で変えた PR は、ワークフローの `paths`（`.github/validation/**`）に当たるので、CI でも流れる

### 流し方

検証環境を起動してサイトを入れたあと（`.claude/skills/adaptive-validation-runner/references/environment.md` の「起動からスモークテストまで」）、リポジトリの直下で流す。Playwright は使わない。`EVO_VALIDATE_NAME`・`EVO_BIND_IP` などは、ほかの検証のスクリプトと同じ。

```
node .github/validation/tag-regression.js
node .github/validation/tag-regression.js --filter=cycle-plain/content-self
node .github/validation/tag-regression.js --keep
node .github/validation/tag-regression.js --clean
```

- フィクスチャの要素と文書を DB に入れ、`php evo.php cache:clear` のあと、ケースの文書を `index.php?id=<id>`（`url` を書いたケースは別名の URL）で 2 回ずつ取る。1 回めはページキャッシュを作る取得、2 回めはキャッシュから読む取得
- `cache:clear` のあと、入れた設定とプラグインの登録を確かめる文書（id 929999、流したあとに消える）で、両方が公開側に見えるまで、最大 5 秒待つ（CLI のキャッシュの作り直しは、公開側の OPcache に効かず、`opcache.revalidate_freq` の間は古いファイルが返るため）。見えなければ失敗にする
- 流したあと、入れたデータは残らない（成功でも失敗でも消して、キャッシュを作り直す）。入れるのは、名前が `tagreg_` で始まるテンプレート・チャンク・スニペット・プラグイン・テンプレート変数・設定と、id が 920000〜929999 で alias が `tagreg-` で始まる文書。消すのもこれだけ。文書を消したあと、`site_content` の AUTO_INCREMENT を、残っている最大の id の次に戻す（戻さないと、あとで管理画面から作る文書の id が 920000 番台になる）
- キャッシュの方式（設定 `cache_type`）は、流すあいだだけ 1 にし、`cacheType` を書いたケースのときは 2 にする。終わったら元の値に戻す（途中で強制終了したときは戻らない）
- `--keep` は、入れたデータを残す（出力をブラウザや curl で調べるとき）。調べ終わったら `--clean` で消す。残しているあいだに管理画面で文書を作ると、id が 920000 番台になり、次の実行が「このスクリプトが入れたものでない文書がある」で止まる（その文書は消さない）
- `--filter=<文字列>` は、名前（`<ファイル名>/<name>`）にその文字列を含むケースだけを流す
- 失敗したケースは、入力と、期待と実際の違う項目と、そのケースのシステムログのメッセージを出す。1 件でも失敗すれば終了コード 1

### フィクスチャの形

```json
{
  "description": "このファイルの題材",
  "source": "#2017（PR #2042）",
  "templates": { "tagreg_p_twice": "<!--tagreg:begin-->[*content*]|[*content*]<!--tagreg:end-->" },
  "chunks": { "tagreg_p_wrap": "<w>[+body+]</w>" },
  "snippets": { "tagreg_p_echo": "return isset($v) ? $v : '';" },
  "plugins": { "tagreg_p_count": { "events": ["OnParseDocument"], "code": "$GLOBALS['tagreg_p_n'] = 1;" } },
  "tvs": { "tagreg_p_tv1": "" },
  "settings": { "tagreg_p_set1": "s[(tagreg_p_set1)]" },
  "cases": [
    {
      "name": "content-self",
      "title": "本文に [*content*] を 1 つ",
      "doc": { "content": "A [*content*] B" },
      "expect": {
        "status": 200,
        "body": "A  B",
        "log": [
          {
            "level": "warning",
            "message": "タグの展開が循環しているため、その箇所を空にしました。文書ID: %id:self% / 展開の順: [*content*] → [*content*]",
            "chain": ["[*content*]", "[*content*]"]
          }
        ],
        "cached": { "log": [] }
      }
    }
  ]
}
```

- `templates`・`chunks`・`snippets`・`plugins`（`events` に登録するイベント名の配列、`code` に `<?php` を付けない PHP のコード。流しているあいだはサイトのすべての要求で動くので、ほかのケースの出力を変えないように書く）・`tvs`（値は型 text の既定値の文字列。型や出力ウィジェットを指定するときは `type`・`default_text`・`display`・`display_params` を持つオブジェクト。例は `tv-select.json`）・`settings` は、すべてのファイルのものを 1 つのサイトに入れる。`templates` の値は中身の文字列で、親のテンプレートを持つものは `content` と `parent`（同じファイルのテンプレートの名前）を持つオブジェクト。名前は `tagreg_` で始め、ファイルをまたいで重ならないようにする（ファイルごとに `tagreg_p_` のような接頭辞を決めている）。スニペットは `<?php` を付けない PHP のコード。テンプレート変数は、フィクスチャのすべてのテンプレートに割り当てる
- ケースの `name` は、英小文字・数字・ハイフンで書く（リクエストの User-Agent に入れて、システムログの行と突き合わせる）
- 1 ケースは 1 つの文書（`doc`）。書ける項目は `content`・`pagetitle`・`longtitle`・`description`・`introtext`（文字列）、`menuindex`（整数）、`template`（フィクスチャのテンプレートの名前）、`tv`（テンプレート変数の名前と値）、`cacheable`（`0` でキャッシュしない文書。書かなければキャッシュする）、`parent`（同じケースの親の文書のキー。書かなければ最上位）。型が違う・ほかの項目があるときは、流す前に止まる
- ケースに `referer` を書くと、その値をリクエストの Referer にして取る（`doc` の外に書く。ASCII の文字だけ）
- ケースに `"url": "alias"` を書くと、別名の URL（`/tagreg-<id>.html`）で取る。`"cacheType": 2` を書くと、キャッシュの方式 2（フルページキャッシュ）で取る。方式 2 はクエリの付いた URL に効かないので、ふつうは `url` と一緒に書く
- ケースに `"trace": true` を書くと、出力に加えて動きを記録する（下の「動きの記録」）
- `pagetitle` を書かないと、`<ファイル名>/<name> <文書のキー>`（例: `cycle-plain/content-self self`）が入る。`[*pagetitle*]` の出力を比べるケースでは、`pagetitle` を書く
- ほかの文書が要るときは、`docs` にキーを付けて書く（`"docs": { "b": { "content": "…" } }`）。文書の値の中の `%id:self%`・`%id:b%` は、その文書の id に置き換わる
- 比べるのは、テンプレートに書いた目印 `<!--tagreg:begin-->` と `<!--tagreg:end-->` の間の断片。`template` を書かないケースは、本文だけを目印で囲んだテンプレート（`tagreg_default`）を使う。テンプレートを足すときは、目印を自分で書く
- `expect` の項目
  - `status`: HTTP のステータス。500 番台のときは、断片を比べない（エラーの画面にはパスや行番号が入る）
  - `body`: 目印の間の断片。出力の中の文書の id は `%id:self%` などに、サイトの URL は `%base%` に戻して比べる
  - `unmarked`: 目印が出力に無いときの、本文の全体（`body` の代わり）
  - `log`: 1 回めの取得でシステムログ（`temp/logs/system/`）に足された行。無ければ書かない。1 行は `level`・`message`（文書の id は `%id:self%` などに戻す）と、循環を止めたときの展開の順 `chain`（context の `chain`）。`message` に含まれるその要求の User-Agent は `%ua%` に置き換える。PHP の例外の記録は、`message` の代わりに例外のクラス `exception`（例: `ParseError`）を持つ（メッセージの言い回しが PHP の版で違うため）。本体が古いログを自動で消したときの記録（`Automatically cleared old system logs`）は数えない
  - `trace`: `"trace": true` のケースの動き（下の「動きの記録」）
  - `cached`: 2 回めの取得が 1 回めと違う項目だけ。断片が違えば 2 回めの `status` と `body`、ログが違えば 2 回めの `log`、動きが違えば 2 回めの `trace`。キャッシュする文書で循環を止めたケースは、2 回めはキャッシュから読むので警告が出ず、`"cached": { "log": [] }` になる

### 動きの記録

出力が同じでも、スニペットの動く順や回数、キャッシュに入る中身が変わることがある。`"trace": true` のケースは、それも期待値と比べる。

- `run`: スニペットが動いた順。スニペットのコードが自分で残す（`evo()->logEvent(0, 1, '<記録する文字>', 'tagreg_trace')`。例は `trace.json`）。書いていないスニペット（同梱のものを含む）は出ない
- `events`: イベントの順と回数（`OnLoadWebPageCache`・`OnLoadWebDocument`・`OnParseDocument`・`OnCallChunk`・`OnWebPagePrerender`・`OnBeforeSaveWebPageCache`・`OnWebPageComplete`）。続けて起きた同じイベントは `OnParseDocument x3` とまとめる。スクリプトが入れるプラグイン `tagreg_trace` が残す
- `saved`: 1 回めのあとに保存されていたページキャッシュ。`to` は `row`（表 `page_cache` の行）・`id`（文書の ID だけの行）・`file`（方式 2 のファイル）・`none`（無し）、`body` は保存された文字列の目印の間

記録はシステムログを通す（`source` が `tagreg_trace` の行）。`log` には数えない。

### ケースを足す・期待値を直す

- ケースを足すときは、`expect` を書かずに `cases` へ足し、`--update` で今の出力を書き込む。書き込まれた値を、意図した出力かどうか読んで確かめてからコミットする
- 出力を変える PR（意図した仕様の変更・不具合の修正）では、`--update` でフィクスチャを書き直し、同じ PR に含める。PR の本文に、どのケースの出力がなぜ変わるかを書く。レビューでは、フィクスチャの差分が、変えるつもりの出力だけかを見る

  ```
  node .github/validation/tag-regression.js --update
  git diff .github/validation/tag-regression/
  ```

- `--update` は、期待値の違うケースの `expect` だけを書き直す（ファイルは `JSON.stringify` のインデント 2 の形で書き出す。手で直すときも同じ形にする）
- ケースは、ほかのケースの結果に頼らないように書く。値を数えるスニペットは、リクエストの中だけで数える（プレースホルダーに持つ）。日時・乱数・サンプルサイトの文書に左右される出力は入れない
- 止まらない再帰（メモリの上限まで続くもの）は入れない。PHP の版で結果が変わる

## `db()` の戻り値の回帰テスト（DB）

`db()`（`DBAPI`）の戻り値の型・列の並び・行が尽きたときの値・エスケープ・エラー番号を、記録した期待値と比べる。DB につなぐ部品を替えても、呼び出し側から見た結果が変わらないことを確かめるためのもの。

- `.github/validation/db-regression.php`: 流すスクリプト。ケースもここに書く
- `.github/validation/db-regression/expected.json`: 期待値。1 行が 1 ケース

検証環境にサイトを入れたあと、app コンテナの中で流す。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる。`manager/includes/extenders/dbapi/` を変える PR は、手元で流してから出す。

```
docker exec -w /var/www/html <名前>-app php .github/validation/db-regression.php
docker exec -w /var/www/html <名前>-app php .github/validation/db-regression.php --update
```

- 名前が `dbreg_` で始まる表を作り、終わったら消す
- 期待値は PHP と DB の版によらず 1 つ。エラーの文のように版で変わる値は記録しない
- `--update` は期待値を今の結果で書き直す。差分が、変えるつもりの結果だけかを確かめてからコミットする

## ダンプと復元の回帰テスト（DB）

`.github/validation/backup-regression.php` は、AUTO_INCREMENT の列が 0 の行と日本語の行のある表を、PHP の書き手のダンプと復元で往復して中身を比べる。`sql_mode` の指定の無いダンプの復元、ダンプの文だけを latin1 の接続で順に実行する場合、途中で失敗する復元も流し、接続の `sql_mode` と文字コードが元の値のままかを確かめる。書き出しの途中で接続を切り、失敗が返るかも確かめる（行を読んでいる途中と、表と表の間）。

検証環境にサイトを入れたあと、app コンテナの中で流す。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる。ダンプと復元の処理を変える PR は、手元で流してから出す。

```
docker exec -w /var/www/html <名前>-app php .github/validation/backup-regression.php
```

- 名前が `dbreg_` で始まる表を作り、復元の前の控えと一緒に終わったら消す
- 復元は、サイトの環境ごとの設定を書き戻してキャッシュを作り直し、控えの古い世代を消すので、検証環境でだけ流す

## 要素の更新の回帰テスト（DB）

`.github/validation/element-upgrade-regression.php` は、プラグインと TV を `EvoElementInstaller::install()` で入れて更新し、利用者が変えたイベントの紐付け・実行順・テンプレートの割り当てが残ることと、`eventsSince` のイベントだけが足されることを確かめる。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる。

```
docker exec -w /var/www/html <名前>-app php .github/validation/element-upgrade-regression.php
```

- 名前が `element_upgrade_regression` で始まる要素を作り、終わったら消す

## 下書きの行とマイグレーションの回帰テスト

- `.github/validation/draft-regression.php`: 採用と編集がぶつかったときの、下書きの行の結果。`smoke-drafts.js` が呼ぶ
- `.github/validation/revision-regression.php`: 変更履歴の記録と件数。`smoke-revisions.js` が呼ぶ
- `.github/validation/draft-migration.php`: `site_revision` から `site_drafts` への変換。移した行・残した行・表の形と、1 文ごとに止めて流し直しても同じ結果になることを確かめる。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる
- `.github/validation/permission-columns.php`: ロールの権限の列（`file_upload`・`file_edit`・`issue_api_token`）の追加。入る値と、1 文ごとに止めて流し直しても同じ結果になること、外した権限が戻らないことを確かめる。流し方と CI は上と同じ

検証環境にサイトを入れたあと、app コンテナの中で流す。後の 2 つは、名前が `dmtest_`・`pctest_` で始まる表を作り、終わったら消す。

```
docker exec -w /var/www/html <名前>-app php .github/validation/draft-migration.php
```

## リソースの保存の回帰テスト（管理画面）

`.github/validation/document-save-regression.js`（コンテナの中で動く道具は `document-save-regression.php`）は、編集画面の保存（a=5）を場面ごとに送り、残ったもの（行・TV・文書グループ・イベントと渡った値・キャッシュ・ログ・変更履歴・応答・差し戻した画面の値）を JSON に書き出す。保存の処理を作り替えるときに、変更の前と後で流して、差が無いことを確かめる。CI では流さない。

```
NODE_PATH=<作業用>/node_modules node .github/validation/document-save-regression.js <出力.json> [比べる控え.json]
DSR_ONLY=<名前の一部> NODE_PATH=<作業用>/node_modules node .github/validation/document-save-regression.js <出力.json>
```

- 検証環境でだけ流す（`EVO_VALIDATE_NAME` などの指定は `lib.js`）。差があれば終了コード 1
- ID 9000 以上の文書・テンプレート・TV・プラグイン・文書グループと、ID 9900 以上の利用者・ロールを作って消す。ID 9000 以上に検証用でない題名の文書があれば、何もせずに止まる。`site_content` の連番は 1 に戻す
- システム設定を書き換え、終わったら元に戻す
- `DSR_ONLY` は、名前にその文字列を含むシナリオだけを流す。比べる控えも、同じ指定で作る
- Ctrl+C で止めても後片付けをする。強制終了などで残ったときは、検証環境を作り直す

## リソースを作成・更新する API の回帰テスト

`.github/validation/api-write-regression.js` は、`POST`・`PATCH /api/v1/manager/documents` を場面ごとに送り、送っていない項目が変わらないこと、画面の保存と残るものが同じこと、権限が画面と同じであること、エラーの応答を確かめる。データと記録用のプラグインは、上の `document-save-regression.js` のものを使う。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる。

```
NODE_PATH=<作業用>/node_modules node .github/validation/api-write-regression.js
```

- 検証環境でだけ流す。作るデータと後片付けは上と同じで、API トークンと下書きも作って消す
- 5 分ほど。ほかの処理が動いていると 15 分近くまで延びる

## 復元とマイグレーションの記録の回帰テスト（DB）

`.github/validation/restore-migrations.php` は、小さなダンプを戻し、適用済みのマイグレーションの記録が残る場合と空になる場合と、変更履歴の扱い（`assets/docs/backup.md` の「復元で残すもの」）を確かめる。CI では `nightly-validation.yml` の `install-smoke` の 4 本で流れる。サイトの DB を書き換え、終わったら戻すので、検証環境でだけ流す。

```
docker exec -w /var/www/html <名前>-app php .github/validation/restore-migrations.php
```

## `system:upgrade` の場面ごとの比較（ファイルと DB）

`.github/validation/system-upgrade-scenarios.sh` は、`php evo.php system:upgrade` の成功・失敗・巻き戻し・中断を場面ごとに流し、出力・終了コード・残るファイル・DB を書き出す。`system:upgrade` の処理を移す・分け直すときに、変更の前と後で流して、動きが変わっていないことを確かめる。CI では流さない。

場面ごとにサイトを消して作り直すので、使い捨ての clone で流す（用意のしかたと引数は、スクリプトの先頭のコメント）。

```
bash .github/validation/system-upgrade-scenarios.sh <サイト> <名前> <作業用>/before --fetch
git -C <サイト> checkout --detach <変更後のコミット>
bash .github/validation/system-upgrade-scenarios.sh <サイト> <名前> <作業用>/after --fetch
diff -r <作業用>/before <作業用>/after
```

- 差が無ければ、動きは同じ。期待と違う場面があれば NG を出して終了コード 1
- 1 回は 5 分ほど。ほかの処理が動いていると延びる
- `--fetch` は GitHub から取得する場面も流す。途中でリリースが増えると結果が変わるので、そのときは before から流し直す
- 信号の場面は、差し替えの途中でプロセスを止めて信号を送る。pcntl を足した使い捨てのイメージ `<名前>-pcntl` を作る。使い終わったら `docker image ls <名前>-pcntl` で出るタグを `docker image rm` で消す
- PHP の版を替えて流すときは、app コンテナをその版で作り直す（`.claude/skills/adaptive-validation-runner/references/environment.md` の「ほかの PHP の版で検証するとき」）

## 表示の速さの計測

公開側の表示とキャッシュの消去にかかる時間を測り、改善の前後を比べる。合否は判定しない。時間は環境で変わるので、CI では流さない。

- `.github/validation/benchmark.js`: 流すスクリプト

表示の流れやキャッシュを変える PR では、変更の前と後のコードで流し、`--compare` の表を PR の本文に載せる。サンプルサイトを入れた検証環境に流す。

```
node .github/validation/benchmark.js --save=<作業用>/before.json
（コードを変更後のものに入れ替える）
node .github/validation/benchmark.js --compare=<作業用>/before.json
```

- 1 つのフォルダーに 100 ページを置いたときと、1 万ページを置いたときを測る（`--pages` で変えられる）。ページはメニューに出さない。入れたページは終わりに消す（`--keep` で残せる）
- 表示の時間は、リクエストを送ってから応答を受け取り終えるまで。何度も測り、速いほうから 4 分の 1 の値を取る。キャッシュなしは、毎回違うページを開いて測る
- 「うち」で始まる項目は、サーバーの中で測った内訳。もっと細かい内訳が要るときは、検証用のコピーに `microtime()` を書き足して測る
- 問い合わせの回数と時間は、DB の `slow_log` にすべての問い合わせを書かせて数える。キャッシュなしで時間のかかった 3 つを、途中の出力に出す
- キャッシュの消去は 1 回だけ測る。1 万ページでは、全ページを開いてキャッシュを作ってから消すので、数分かかる
- 比べる 2 回は、同じパソコンで続けて流す。ほかの処理が動いていると値が倍ほど変わるので、差が小さいときは流し直して確かめる
