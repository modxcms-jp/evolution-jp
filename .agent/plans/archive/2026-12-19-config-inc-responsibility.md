# ExecPlan: config.inc.php を設定値だけにし、初期化と追加の設定ファイルの読み込みをコアへ移す

## Purpose / Big Picture

インストーラーが作る `manager/includes/config.inc.php` は、DB の接続情報などの値に加えて、`setlocale()`・`extra.config.php` の読み込み・`initialize.inc.php` の読み込みを持っている。読み込みの順や初期化を変えたくても、すでに配られた設定ファイルに書かれているため、コアだけでは直せない。この計画では、設定ファイルを値だけにし、初期化と `extra.config.php` の読み込みをコアの 1 か所に移す。

終わったとき、新規インストールで作られる `config.inc.php` には値の行だけが並ぶ。1.0 系から 1.3 系までの古い `config.inc.php` が残ったサイトでも、公開側・管理画面・CLI・インストーラーが今までどおり動き、`extra.config.php` は 1 リクエストで 1 回だけ、DB に接続する前に読まれる。

## Progress

- [x] (2026-12-14) 調査と計画（読み込みの入口、テンプレートの変遷、古い設定ファイルとの組み合わせ、`include_once` の挙動の確認）
- [x] (2026-12-14) M1: main の動きを記録する（入口ごとの `extra.config.php` の実行回数・LC_TIME・値の上書き。古い形式 3 種と値だけの形）
- [x] (2026-12-14) M2: 読み込みを `EvoConfigFile` に集め、`setlocale()` を初期化の処理へ移す（テンプレートはまだ変えない）
- [x] (2026-12-14) M3: テンプレートを値だけにし、新規インストール・古い設定ファイルのまま・1.3.1J のコードからの更新・PHP 7.4 で確かめる
- [x] (2026-12-14) M4: ドキュメントと配布物の一覧を直し、lint と自己レビューを通す

## Surprises & Discoveries

- 2026-12-14: 本体のすべての入口は、`config.inc.php` より先に `initialize.inc.php` を読んでいる。`manager/includes/document.parser.class.inc.php` の 9 行目が `require_once(__DIR__ . '/initialize.inc.php')` で、`config.inc.php` を読むのは `DocumentParser` のコンストラクターの中（`loadExtension('DBAPI')` → `manager/includes/extenders/ex_dbapi.php`）とインストーラーの関数だけ。設定ファイルの末尾の `include_once __DIR__ . '/initialize.inc.php'` は、本体のどの経路でも何もしていない。根拠: `grep -rn "config\.inc\.php\|document\.parser\.class\.inc\.php"`（`index.php`・`manager/index.php`・`evo.php`（`manager/includes/cli/bootstrap.php`）・`install/index.php`・`install/connection.*.php`・`install/convert.innodb.php`・`manager/session_keepalive.php`・`manager/processors/login.processor.php`・`manager/processors/remove_installer.processor.php`・`manager/media/browser/evo/browser.php`・`api.php`・`manager/media/captcha/veriword.php`・`assets/plugins/tinymce7/link-list.php`・`tag-names.php`）。1.0.26J と 1.2.0J の `document.parser.class.inc.php` も同じ順。
- 2026-12-14: `config.inc.php` は、いつも関数かメソッドの中で読まれる（`ex_dbapi.php` は `loadExtension()` の中、`install/functions.php` の `managerConfigInstalled()`・`isUpGradeable()` は関数の中）。設定の変数は一度もグローバルにならない。そのため `init::is_ssl()`（`manager/includes/initialize.functions.inc.php` の 327 行目）の `global $https_port` は常に `null` で、`$https_port` は効いていない（`is_ssl()` は設定ファイルより前にも呼ばれる）。`assets/docs/core-issues.md` に記録した。
- 2026-12-14: 1.2.0J からのテンプレートは、先頭の値の行で `env()`（`manager/includes/helpers.php`）を呼ぶ。ヘルパーを読む前に `config.inc.php` を単独で読むと、関数が無くて止まる。古い MODX の外部スクリプトの書き方（最初に `config.inc.php` を読み、定数を作ってもらう）は、1.2.0J 以降に作られた設定ファイルではすでに動かない。
- 2026-12-14: インストーラーでは、1 リクエストで `config.inc.php`（と `extra.config.php`）が最大 3 回実行される。`install/index.php?action=mode` では、`DocumentParser` のコンストラクター・`isUpGradeable()`・`managerConfigInstalled()` の 3 回。既存のサイトの `extra.config.php` は、すでに繰り返しの実行に耐えている。`managerConfigInstalled()` は 1.2.6J から関数の中で読むので、`$this` を使う `extra.config.php` はアップデーターで止まる。今動いているサイトの `extra.config.php` は `$this` を使っていない、と見てよい。
- 2026-12-14: アップデーターは毎回 `config.inc.php` を書き直す（`install/instprocessor.php` の 277〜310 行目。新規インストールと同じテンプレート。書けないときは `install/actions/summary.php` が先に止める）。書き込む値は `isUpGradeable()` が読んだ値で、`.env`（`env()`）と `extra.config.php` で上書きしたあとの値が、テンプレートのリテラルとして固まる。`assets/docs/core-issues.md` に記録した（この計画では変えない）。
- 2026-12-14: アップデーターの `convert2utf8mb4()`（`install/convert2utf8mb4.php` の `updateConfigIncPhp()`）が書き換えた設定ファイルは、直後に `instprocessor.php` がテンプレートから書き直すので、変換の書き換えは残らない（害は無い。この計画では触らない）。
- 2026-12-14: PHP の `include_once` は、同じファイルが先に `include` で読まれていれば読まない。パスの文字列が違っても（`dir/./extra.config.php` など）実体で比べる。`php:7.4-cli` と `php:8.4-cli` で、`include` で読んだ `extra.config.php` に続けて `include_once` しても 1 回しか実行されず、上書きした値が残ることを確かめた（一時ディレクトリの試験スクリプト。リポジトリには残していない）。
- 2026-12-14: 標準の検証環境のイメージ（`manager/docker/Dockerfile`、`php:8.4-apache`）には `locales` が入っておらず、`ja_JP.UTF-8` が無い。`setlocale(LC_TIME, 'ja_JP.UTF-8')` は失敗して `C` のまま動く。LC_TIME を確かめるときは、コンテナにロケールを足す（Concrete Steps の M1）。
- 2026-12-14: 本体は LC_TIME に頼っていない。日付の文字列は `DocumentParser::mb_strftime()` が `DateTime` と言語ファイルの曜日名で作る。ほかに LC_TIME を読むのは `ex_modifiers.php` の `money_format` が LC_MONETARY へ写す所だけで、そのあと `NumberFormatter('ja_JP')` を使うので結果は変わらない。LC_TIME が効くのは、サイトのスニペットなどが PHP の `strftime()` を直接呼ぶときだけ（PHP 8.1 で非推奨）。
- 2026-12-14: `index.php` のページキャッシュの早い返し（`cache_type == 2`）は、`initialize.inc.php` も `config.inc.php` も読まない。この計画の変更の影響を受けない。
- 2026-12-14: テンプレート（`install/tpl/config.inc.tpl`）の変遷。値の行より後ろは次のとおり。値の行は 1.3.0J から今と同じ（`buildConfigFile()` の `var_export()`）、1.2 系は `'[+…+]'` の引用符つき、1.0 系・1.1 系は `env()` が無い。

  | 版 | `setlocale` | `date_default_timezone_set('Asia/Tokyo')` | `extra.config.php` | `initialize.inc.php` |
  | --- | --- | --- | --- | --- |
  | 1.0.26J まで | あり | あり | なし | `include_once(dirname(__FILE__) . …)` |
  | 1.1.0J〜1.3.0J | あり | あり | あり（`include`） | `include_once __DIR__ . …` |
  | 1.3.1J・main（a181bd7b1） | あり | なし | あり（`include`） | `include_once __DIR__ . …` |
- 2026-12-14（M3 の検証）: 検証環境のコンテナにロケール（`locales`）を入れても、起動済みの Apache は `ja_JP.UTF-8` を読めず `setlocale()` が `C` を返したままになる（CLI は読める）。`docker restart <名前>-app` をしてから公開側を叩く。入れる前に一度 `setlocale()` を呼んだプロセスだけの話で、コードの問題ではない。
- 2026-12-14（M3 の検証）: 1.3.1J のコードにこの計画の変更を `overlay` した直後（アップデーターの前）は、公開側が 503（アップデート待ち）、管理画面・`session_keepalive.php`・インストーラー・`health:check` は通り、`extra.config.php` はどの入口も 1 回。アップデーターのあと、設定ファイルは値だけになり（`setlocale|extra\.config|initialize\.inc` が 0）、公開側 200、`smoke.js` 6/6、`extra.config.php` は各 1 回。`install/tpl/config.inc.tpl` は `[+…+]` を含むので `php -l` は通らない（PHP ファイルではない）。

## Decision Log

- 2026-12-14 / planner（Claude、内部の判断）: `setlocale(LC_TIME, …)` は `manager/includes/initialize.inc.php` へ移す。理由: `initialize.inc.php` はどの入口でも設定ファイルより前に動く。古い設定ファイルが自分で呼ぶ `setlocale()` も、`extra.config.php` の中の `setlocale()` も、そのあとに動くので、古い形式かどうかを見分けなくても今と同じ結果になる（古い設定ファイルを手で別のロケールに書き換えていても、その値が残る）。代替案の「設定ファイルを読んだ直後にローダーで呼ぶ」は、古い形式では `extra.config.php` のあとにもう一度呼ぶことになり、`extra.config.php` で変えたロケールを戻してしまうので、形式を見分ける処理が要る。値そのもの（残すか、消すか）は「本人に確かめること」の 1。
- 2026-12-14 / planner（内部の判断）: `config.inc.php` を読む処理を、新しいクラス `EvoConfigFile`（`manager/includes/config_file.class.inc.php`）の 1 か所に集める。`ex_dbapi.php`・`install/functions.php` の `managerConfigExists()`・`managerConfigInstalled()`・`isUpGradeable()` がこれを使う。`EvoConfigFile` は、設定ファイルを読んだ同じ変数の範囲で、`extra.config.php` を `include_once` で読む。古い設定ファイルが先に `include` していれば、`include_once` は読まない（Surprises の確認）。形式を見分ける目印（変数や中身の文字列の検索）は足さない。代替案: (a) 新しいテンプレートに `$config_format = 2;` のような目印を書く（設定ファイルに値以外の取り決めが増える）、(b) ファイルの中身を `strpos()` で調べる（毎回の読み込みと、手で直した設定ファイルでの誤判定）、(c) `get_included_files()` で調べる（`include_once` と同じことを手で書くだけ）。
- 2026-12-14 / planner（内部の判断）: 読み込む時点は今と同じ、`DocumentParser` のコンストラクターの `loadExtension('DBAPI')`（`ex_dbapi.php`）のままにする。`extra.config.php` が動く時点（`initialize.inc.php` と `.env` の読み込みのあと、DB の接続と `getSettings()` の前）が変わらない。代替案の「`initialize.inc.php` で読む」は、`DocumentParser` を作る前に `extra.config.php` が動くようになり、エラーの扱い（`set_error_handler`）の前後も変わるので採らない。
- 2026-12-14 / planner（内部の判断）: `EvoConfigFile::load()` は、1 リクエストで最初に読めた値を覚えて返す。`extra.config.php` の実行は、インストーラーでも 1 リクエストに 1 回になる（今は最大 3 回）。ファイルが無いとき・読めなかったときは覚えない（新規インストールで、あとから書かれる設定ファイルを読めるように）。同じリクエストの中で設定ファイルを書き直してから読み直す処理は、調べた範囲に無い（`install/actions/install.php` の 6 行目のコメントのとおり、インストーラーの判定も最初の結果を使っている）。
- 2026-12-14 / planner（内部の判断）: 設定ファイルと `extra.config.php` を読む関数の中には、設定の変数（`$database_type`・`$database_server`・`$database_user`・`$database_password`・`$database_connection_charset`・`$dbase`・`$table_prefix`・`$https_port`・`$lastInstallTime`）のほかにローカル変数を置かない。`$this`・`$modx` も渡さない。根拠は Surprises のインストーラーの件（`$this` を使う `extra.config.php` は今もアップデーターで止まる）。`extra.config.php` がほかの名前の変数を作っても、戻り値には入らない（今も `ex_dbapi.php` の外へは出ない）。
- 2026-12-14 / planner（内部の判断）: 古い形式の設定ファイルへの手当て（見分ける処理や警告）は足さない。上の 2 つの判断で、古い形式のまま追加の処理なしに同じ結果になるため。古い形式が残るのは、ファイルを差し替えてからアップデーターを流すまでのあいだで、アップデーターが新しいテンプレートで書き直す。1.0 系の形（`extra.config.php` の行が無い）だけは、置いてある `extra.config.php` が新しく読まれるようになる。1.0 系に `extra.config.php` の仕組みは無かったので、置いてあるならサイトが今の版のために置いたものとみなす。
- 2026-12-14 / planner（内部の判断）: 設定ファイルのパスは、今の `ex_dbapi.php`・インストーラーと同じ `MODX_BASE_PATH . 'manager/includes/config.inc.php'` を `EvoConfigFile::path()` に置く。権限やファイルの有無だけを見る所（`config_check.inc.php`・`save_settings.processor.php`・`health-check.php`・`init::is_installing()`・`install/actions/summary.php`・`install/instprocessor.php`・`install/convert2utf8mb4.php`）は、この計画では書き換えない（読み込みの責務とは別で、差分を小さく保つ）。
- 2026-12-14 / planner（内部の判断）: `$https_port` が効いていない件と、アップデーターが上書き後の値を固めて書く件は、動きが変わるので別の課題にする（`assets/docs/core-issues.md` に記録。Issue にするかはメインのセッションで決める）。この計画ではテンプレートの値の行を変えない。
- 2026-12-14 / planner（内部の判断）: `EvoConfigFile` の読み込みの部分（パスを受け取って値を返す `read()`）は、一時ディレクトリのファイルで単体テストを書く（`assets/docs/testing.md`。グローバルの状態を持たない部分だけ）。1 リクエストで覚える `load()` は、検証環境の入口ごとの確認で見る。

- 2026-12-14 夜 / 本人の答え（「本人に確かめること」）: 1 `setlocale()` は本体に残す（推奨どおり）。2 `extra.config.php` は今の時点では読み続ける（推奨どおり。非推奨にしない）。3 案 A（テンプレートは値の行だけ。自作スクリプトが `config.inc.php` を直接読む場合は `migrations.md` で「`EvoConfigFile::load()` か `db()` から読む」と案内する）。4 アップデーターが `config.inc.php` を書き直す動きは続ける。あわせて、`extra.config.php` の中の `$this` はどの入口でも使えなくなってよい（`architecture.md`・`migrations.md`・`deprecations.md` で、`extra.config.php`・`.env` への書き方を案内する）。

### 本人に確かめること

1. **`setlocale(LC_TIME, 'ja_JP.UTF-8')` を本体に残すか**（M2 の前に決める）
   - 残す（推奨）: 本体の初期化（`initialize.inc.php`）で、今と同じ値を設定する。動きは変わらない。
   - 消す: 本体の表示（日付・曜日）は変わらない（Surprises の LC_TIME の件）。変わるのは、サイトのスニペットなどが PHP の `strftime()` を直接呼んでいる場合だけ。例: `ja_JP.UTF-8` が入ったサーバーで `strftime('%B %A')` が「12月 月曜日」から「December Monday」になる。必要なサイトは `extra.config.php` に `setlocale()` を書く。
   - どちらでも、アップデーターを流すまでのあいだは古い設定ファイルが自分で設定する。
2. **`extra.config.php` をこれからも使える仕組みとして残すか**（M2 の前に決める）
   - 残す（推奨）: 今と同じく、設定ファイルの値を読んだ直後・DB に接続する前に読み、値を上書きできる。置いているサイトの動きは変わらない（実行は 1 リクエスト 1 回になる）。
   - 非推奨にする: 読み込みは続けるが、置いてあればログに警告を出し、DB の接続情報は `.env`（`DB_HOST` など）へ移すよう `assets/docs/deprecations.md` で案内する。例: ローカルの環境だけ `$database_server = '127.0.0.1';` と書いているサイトは、そのまま動くがログに 1 行ずつ残る。
3. **サイトのスクリプトが `config.inc.php` を直接 `include` して DB の値を得ている場合の扱い**（M3 の前に決める）
   - 新しい設定ファイルは `extra.config.php` を読まないので、そうしたスクリプトは `extra.config.php` の上書きを受けなくなる。例: 自作のバックアップのスクリプトが `include 'manager/includes/config.inc.php'; new mysqli($database_server, …)` としていて、検証用の環境では `extra.config.php` で別の DB に向けている場合、アップデーターを流したあとは `config.inc.php` に書かれた DB へつなぐ。ただしアップデーターは上書き後の値を設定ファイルに書くので（Surprises）、その環境で流したなら同じ DB のままになる。
   - 案 A（推奨）: テンプレートは値だけにし、`assets/docs/migrations.md` の「サイトのコードの書き換えが要る差」に、`EvoConfigFile::load()` か `db()` から値を読むよう書く。
   - 案 B: テンプレートに `extra.config.php` を読む行だけ残す（設定ファイルに処理が 1 つ残る。コアの `include_once` と重なっても実行は 1 回）。
4. **アップデーターが `config.inc.php` を書き直す今の動きを続けるか**（M3 の前に決める）
   - 続ける（推奨）: 何もしなくても、更新したサイトの設定ファイルは値だけの形になる。今と同じく、設定ファイルに手で足した行（例: 末尾の `ini_set('display_errors', 0);`）は消える。手で足すものは `extra.config.php` に書くよう、M4 のドキュメントで案内する。
   - 書き直さない: 古い形式のまま残る（この計画の作りで、そのままでも動く）。ただし DB の接続の文字セットを utf8mb4 にする書き換え（`convert2utf8mb4`）と `$lastInstallTime` の更新は、今は書き直しで行っているので、書き直さないなら別の書き換えの仕組みが要る。

## Outcomes & Retrospective

- (2026-12-14) M1〜M4 を PR #2238 で入れ、#2130 はそのマージで閉じた。`config.inc.php` の読み込みを `EvoConfigFile` に集め、テンプレートを値だけにした。
- 見つかった `$https_port` が効いていない件（Surprises）は、PR #2252 で消した。

## Context and Orientation

用語:

- **設定ファイル**: `manager/includes/config.inc.php`。インストーラーが `install/tpl/config.inc.tpl` の `[+キー+]` を `buildConfigFile()`（`install/functions.php`）で値に置き換えて書く。git の管理の外（`.gitignore`）。中の変数は 9 つ（Decision Log の一覧）。`$lastInstallTime` が空ならインストールされていないとみなす。
- **追加の設定ファイル**: `manager/includes/extra.config.php`。サイトが任意に置く PHP のファイルで、設定ファイルの値を環境ごとに上書きするために 1.1.0J で足された（コミット f0a6d80c6）。git の管理の外。
- **初期化の処理**: `manager/includes/initialize.inc.php`。ヘルパーの読み込み、`$_SERVER` の補正、`.env` の読み込み、`MODX_BASE_URL` などの定数、管理画面のヘッダー、セッションの開始。
- **アップデーター**: `install/` のインストーラーを、既存のサイトに対して流すこと。DB を上げ、設定ファイルを書き直す（`assets/docs/migrations.md`「利用者がアップデートするとき」）。
- **古い形式**: 値の行のあとに、`setlocale()`・`extra.config.php`・`initialize.inc.php` の行がある設定ファイル（1.0.x〜1.3.1J と、今の main が作るもの）。**新しい形式**: 値の行だけの設定ファイル（M3 から）。
- **ローダー**: この計画で足す `EvoConfigFile`。設定ファイルと追加の設定ファイルを読んで、値の配列を返す。

読み込みの経路（main a181bd7b1）:

| 入口 | 初期化の処理を読む所 | 設定ファイルを読む所 | 1 リクエストの実行回数 |
| --- | --- | --- | --- |
| 公開側（`index.php`） | `document.parser.class.inc.php` 9 行目 | `new DocumentParser` → `ex_dbapi.php` 12 行目 | 1（ページキャッシュの早い返しでは 0） |
| 管理画面（`manager/index.php`。`../index.php` を経由） | 同上 | 同上 | 1 |
| API モードのスクリプト（`session_keepalive.php`・ピッカー・TinyMCE 7 の補助・ログインの処理など） | 同上 | 同上 | 1 |
| CLI（`evo.php` → `cli/bootstrap.php`） | 同上 | 同上 | 1 |
| インストーラー（`install/index.php`） | 同上 | 同上、加えて `isUpGradeable()`（`action=mode`）・`managerConfigInstalled()`（入口の保護） | 最大 3 |
| インストーラーの接続の確認（`install/connection.*.php`・`convert.innodb.php`） | 同上 | 同上、加えて `managerConfigInstalled()` | 2 |

`ex_dbapi.php` は、設定ファイルが無い・`$lastInstallTime` が空のとき `gotoSetup()` を呼ぶ（インストーラーの中なら `false` を返して DB に接続せずに戻り、ほかではインストーラーへ転送するか `Not installed.` で止まる）。この分岐は変えない。

同梱の `assets/` の下に、設定ファイルを直接 `include` するものは無い（`assets/snippets/ditto/classes/template.class.inc.php` の 225 行目は、テンプレートの指定にこのパスが入っていないかを調べる守りで、読まない）。

`DocumentParser` のうち影響するのはコンストラクター（`loadExtension('DBAPI')`）だけで、`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` は変わらない。キャッシュ（ページキャッシュ・`basicConfig.php`・`siteCache.idx.php`）は設定ファイルを含まないので、無効化の条件は変わらない。

関連する計画: `.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`（`extra.config.php` を引き継ぐファイルの一覧に持つ。この計画の後でも置き場所は同じ）、`.agent/plans/2026-07-08-pdo-migration-dbapi-refactor.md`（`ex_dbapi.php` と `$database_type` に触れる。先にこの計画が入ったら、`EvoConfigFile::load()` の値を使う形に合わせる）。

## Plan of Work

M1 では、コードを変えずに main の動きを測って記録する。入口ごとに `extra.config.php` が何回動くか、LC_TIME の値、`extra.config.php` の上書きが DB の接続に効くかを、古い形式 3 種（1.3.1J・1.2.6J・1.0.26J のテンプレートの後半）と値だけの形で見る。値だけの形では、main は `extra.config.php` を読まない（直す対象の「読み込み漏れ」）ことも記録する。以後の段の期待値はこの表から決める。

M2 では、読み込みを `EvoConfigFile` に集め、`setlocale()` を `initialize.inc.php` に移す。テンプレートはまだ古い形式のままなので、M2 の検証は「新しいコアと古い形式の設定ファイル」の組み合わせそのものになる。インストーラーの実行回数が 3 から 1 に減るほかは、M1 と同じ結果になることを確かめる。

M3 では、テンプレートから値の行以外を消す。新規インストール、古い形式の設定ファイルへの差し替え、1.3.1J のコードからの実際の更新（アップデーターが新しい形式に書き直すこと）、PHP 7.4 の環境で確かめる。

M4 では、設定ファイルの役割と読み込みの順を `assets/docs/architecture.md` に書き、「本人に確かめること」の答えに応じて `migrations.md`・`deprecations.md` を直す。配布物の必須ファイルの一覧に新しいクラスを足し、lint を流す。

「本人に確かめること」の 1・2 は M2 の前に、3・4 は M3 の前に答えが要る。M1 は答えを待たずに進めてよい。答えが推奨と違うときは、M2・M3 の該当の手順を次のように置き換える。1 で「消す」なら M2 で `initialize.inc.php` に足さない。2 で「非推奨」なら M2 で `EvoConfigFile` が `extra.config.php` を読んだときに `evo()->logEvent()` で警告を残す（コンテキストの配列に `path`）。3 で案 B なら M3 でテンプレートに `extra.config.php` の行を残す。4 で「書き直さない」なら、M3 の前に計画を見直す。

M4 まで終わったら、実装と検証が完了したことを先に告げ、完了処理（アーカイブなど）はユーザーの確認を取ってから `.agent/PLANS.md` の「完了処理プロトコル」に従って行う。

## Concrete Steps

作業はすべて作業ツリー `/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/issue-2130`（以下「ルート」）で行う。`<work>` は `/tmp/evo-2130`（リポジトリの外）。検証環境は `.claude/skills/adaptive-validation-runner/references/environment.md` に従い、名前 `evo-validate-2130`・アドレス `127.0.0.130` を使う（使う前に `ss -ltn | grep -E '127\.0\.0\.130:80\b'` で空きを確かめ、埋まっていれば別のアドレスにする）。docker compose と同梱のスクリプトを動かすたびに、先頭に `EVO_VALIDATE_NAME=evo-validate-2130 EVO_BIND_IP=127.0.0.130` を付ける。git はワークツリーで 1 コマンドずつ、`git -C <ルート>` で動かす。

### M1: main の動きを記録する

1. 検証環境を立て、サンプルサイトを入れ、スモークテストを通す（environment.md の「起動からスモークテストまで」の 1〜4）。期待: `setup-site.js` が `installer: 完了` を出し、`smoke.js` が失敗 0。
2. コンテナに日本語のロケールを足す（コンテナを作り直すと消える）。

       docker exec -u root evo-validate-2130-app bash -c 'apt-get update -qq && apt-get install -y -qq locales && sed -i "s/^# *ja_JP.UTF-8/ja_JP.UTF-8/" /etc/locale.gen && locale-gen'
       docker exec evo-validate-2130-app locale -a

   期待: 一覧に `ja_JP.utf8` がある。入れられないときは止まって報告する（LC_TIME の確認を飛ばさない）。
3. 設定ファイルの形を作る。インストールで作られた設定ファイルを控え、値の行（`$lastInstallTime` の行まで）と、各版のテンプレートの後半をつなぐ。

       mkdir -p /tmp/evo-2130
       cp manager/includes/config.inc.php /tmp/evo-2130/config.installed.php
       n=$(grep -n '^\$lastInstallTime' /tmp/evo-2130/config.installed.php | cut -d: -f1); head -n "$n" /tmp/evo-2130/config.installed.php > /tmp/evo-2130/config.values.php
       git -C <ルート> show release-1.3.1J:install/tpl/config.inc.tpl | sed -n '/^setlocale/,$p' > /tmp/evo-2130/tail-1.3.1J
       （1.2.6J・1.0.26J も同じ）
       { cat /tmp/evo-2130/config.values.php; echo; cat /tmp/evo-2130/tail-1.3.1J; } > /tmp/evo-2130/config-1.3.1J.php

   期待: `config-1.3.1J.php` は main の設定ファイルと同じ中身（main のテンプレートは 1.3.1J と同じ）。`config-1.2.6J.php` には `date_default_timezone_set` の塊が、`config-1.0.26J.php` には `dirname(__FILE__)` の行があり、`extra.config.php` の行が無い。`config.values.php` は値だけの形。
4. 調べるための `extra.config.php`（git の管理の外）を置く。中身は、リクエストの時刻（`$_SERVER['REQUEST_TIME_FLOAT']`）・`SCRIPT_NAME`・`setlocale(LC_TIME, 0)`・`$database_server` を空白区切りの 1 行にして `temp/extra-probe.log` に追記するだけにする（パスは `dirname(__DIR__, 2) . '/temp/extra-probe.log'`）。
5. 形ごとに、設定ファイルを差し替えて入口を叩く。差し替えは `chmod u+w manager/includes/config.inc.php` のあと `cp /tmp/evo-2130/config-<形>.php manager/includes/config.inc.php`、そのあと 3 秒待つ（OPcache の `revalidate_freq=2`）。ログを空にしてから、次を 1 回ずつ流す。

       curl -s -o /dev/null -w '%{http_code}\n' 'http://127.0.0.130/index.php?id=1'
       curl -s -o /dev/null -w '%{http_code}\n' -H 'Accept-Language: ja' http://127.0.0.130/manager/
       curl -s http://127.0.0.130/manager/session_keepalive.php
       curl -s -o /dev/null -w '%{http_code}\n' -H 'Accept-Language: ja' 'http://127.0.0.130/install/index.php?action=mode'
       docker exec -w /var/www/html evo-validate-2130-app php evo.php health:check
       docker exec -w /var/www/html evo-validate-2130-app php -r 'require "manager/includes/cli/bootstrap.php"; echo setlocale(LC_TIME, 0), PHP_EOL;'
       cut -d' ' -f1,2 temp/extra-probe.log | sort | uniq -c

   期待（main）: 公開側・管理画面は 200、`session_keepalive.php` は `{"status":null}`、インストーラーはログインを求める表示で 200、`health:check` は通る。1.3.1J・1.2.6J の形では、`extra-probe.log` の回数が公開側・管理画面・API・CLI で 1、インストーラーで 3、LC_TIME は `ja_JP.UTF-8`。1.0.26J の形（`extra.config.php` の行が無い）では、どの入口も 0 行で、LC_TIME は `ja_JP.UTF-8`。値だけの形では、どの入口も 0 行（`extra.config.php` が読まれない）で、CLI の LC_TIME は `C`。1.3.1J の形で公開側が 0 行なら、ページキャッシュの早い返しを通っている。`php evo.php cache:clear` をしてから叩き直し、どちらだったかを記録する。
6. 上書きが効くかを見る。1.3.1J の形と値だけの形で、`extra.config.php` の末尾に `$database_password = 'wrong';` を足して公開側を叩く。期待（main）: 1.3.1J の形では本文が `Cannot access db` で始まり、値だけの形では 200（読まれない）。CLI のロケールは、`extra.config.php` に `setlocale(LC_TIME, 'C.UTF-8');` を足して手順 5 の `php -r` を流す。期待（main）: 1.3.1J の形で `C.UTF-8`。どちらも確かめたら行を消す。
7. 結果を、入口×形の表にして Surprises & Discoveries に書く。設定ファイルを `config.installed.php` に戻し、`chmod 0404` する。

止まる条件: 手順 5 の回数が上の期待と違う（設定ファイルを読む経路が調査の表のほかにある）とき。その経路を調べて Context and Orientation の表を直してから M2 に進む。

### M2: 読み込みを集め、setlocale を初期化へ移す

1. `manager/includes/config_file.class.inc.php` を作り、クラス `EvoConfigFile` を置く（形は Interfaces and Dependencies）。クラスのコメントに `#2130` と、設定ファイルと追加の設定ファイルの読み込みの決まり（読む時点、`include_once`、1 リクエストで覚える）を短く書く。読み込みの関数は static なクロージャにし、パスは `func_get_arg()` で受け、設定の 9 つの変数を `null` にしてから `include` する（Decision Log の変数の範囲）。PHP 7.4 で動く書き方にする。
2. `manager/includes/extenders/ex_dbapi.php`: `$config_path` と `include` をやめ、`require_once MODX_CORE_PATH . 'config_file.class.inc.php';` のあと `EvoConfigFile::exists()` と `EvoConfigFile::load()` で読む。`gotoSetup()` を呼ぶ条件（ファイルが無い・読めない・`lastInstallTime` が空）と、`$this->lastInstallTime`・`$this->db->…` への代入は今と同じにする。
3. `install/functions.php`: `managerConfigExists()` は `EvoConfigFile::exists()` を返す。`managerConfigInstalled()` は、読めないとき（`is_readable(EvoConfigFile::path())` が false）と `load()` が `null` のときにインストール済みとみなす今の扱いを保つ。`isUpGradeable()` は変数を `null` にして `include` する部分を `load()` の値に置き換える。
4. `manager/includes/initialize.inc.php`: `setlocale(LC_TIME, 'ja_JP.UTF-8');` を足す（`DocumentParser` を作る前に必ず通る位置。「本人に確かめること」の 1 が「消す」なら足さない）。
5. 単体テスト `tests/Unit/ConfigFileTest.php` を足し、`tests/bootstrap.php` に `require_once $includes . 'config_file.class.inc.php';` を足す。テストごとに `sys_get_temp_dir()` に別のディレクトリを作り（`include_once` はパスで覚えるので、テストどうしでパスを分ける）、`tearDown()` で消す。ケース: 値だけの設定ファイルと、値を上書きする `extra.config.php` → 上書きした値が返り、`extra.config.php` は 1 回だけ動く（`$GLOBALS` の数で見る）。1.3.1J の形（自分で `extra.config.php` を `include` し、同じディレクトリの空の `initialize.inc.php` を `include_once` する）→ 同じく 1 回。`extra.config.php` が無い → 設定ファイルの値。`extra.config.php` が未知の変数を作る → 戻り値は 9 つのキーだけ。1.3.1J の形は `setlocale()` を呼ぶので、`setUp()` で `setlocale(LC_TIME, 0)` を控え、`tearDown()` で戻す。

       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:2 install
       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit
       docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:8.5-cli vendor/bin/phpunit

   期待: どちらも失敗 0。
6. `.github/scripts/release-required-files.txt` に `manager/includes/config_file.class.inc.php` を足す（起動に欠かせないため）。
7. M1 の手順 4〜6 を、古い形式 3 種と値だけの形で流し直す。期待: どの形でも、どの入口でも 1 回、LC_TIME は `ja_JP.UTF-8`、上書きが効く。M1 との違いは、インストーラーの回数が 3 から 1 になること、1.0.26J の形と値だけの形で `extra.config.php` が読まれるようになることだけ。`temp/logs/system/` に、設定ファイルの読み込みにかかわる新しいエラーが無い（`php evo.php log:search "config" --level=error --limit=10`）。
8. 新規インストールの経路を確かめる。`setup-site.js --reinstall`（設定ファイルを退避して入れ直す）が完了し、`smoke.js` が失敗 0。

推奨コミット: `refactor(config): config.inc.php の読み込みを EvoConfigFile に集める`（手順 1〜3・5・6）と `refactor(init): LC_TIME の設定を初期化の処理へ移す`（手順 4）。本文に `Refs #2130`。

止まる条件: 手順 7 で、どれかの入口の回数が 1 でない、ロケールか上書きの結果が M1 と違う、HTTP の状態が変わったとき。手順 8 でインストーラーへの転送や `Not installed.` の動きが変わったとき。PHPUnit が 7.4 か 8.5 で失敗したとき。

### M3: テンプレートを値だけにする

1. `install/tpl/config.inc.tpl`: `$lastInstallTime` の行より後ろ（`setlocale`・`extra.config.php`・`initialize.inc.php`）を消す。「本人に確かめること」の 3 が案 B なら、`extra.config.php` の行だけ残す。先頭のコメントに、同じディレクトリの `extra.config.php` があればこのファイルの直後に読まれることを 1 行書いてよい（サイトの管理者向けの決まりの説明。経緯は書かない）。
2. 新規インストール: `setup-site.js --reinstall --sample --editor` → `smoke.js`。期待: 完了し失敗 0。`grep -cE 'setlocale|extra\.config|initialize\.inc' manager/includes/config.inc.php` が 0。
3. 新しい形式と古い形式 3 種で、M1 の手順 4〜6 を流す（新しい形式は手順 2 で作られた設定ファイル）。期待: M2 の手順 7 と同じ。
4. 1.3.1J のコードからの更新（`references/upgrade-fixtures.md` の「古い版のコードから上げる」）。名前 `evo-validate-2130u`・アドレス `127.0.0.131` の別の環境で行う。M3 の変更をコミットしてから、そのコミットを `overlay` する。

       git -C <ルート> worktree add --detach /tmp/evo-2130/old release-1.3.1J
       EVO_VALIDATE_NAME=evo-validate-2130u EVO_BIND_IP=127.0.0.131 docker compose -f /tmp/evo-2130/old/compose.yml -f .github/validation/compose.validation.yml up -d --build
       EVO_VALIDATE_NAME=evo-validate-2130u EVO_BIND_IP=127.0.0.131 NODE_PATH=/tmp/evo-2130/pw/node_modules node .github/validation/setup-site.js --sample --editor
       （/tmp/evo-2130/old/manager/includes/ に M1 の調べるための extra.config.php を置く）
       EVO_VALIDATE_NAME=evo-validate-2130u EVO_BIND_IP=127.0.0.131 EVO_WORK_DIR=/tmp/evo-2130 node .github/validation/upgrade-fixture.js overlay refactor/2130-config-responsibility

   上書きのあと、アップデーターを流す前に、M1 の手順 5 の入口を `127.0.0.131` で叩く。期待: 公開側は 503 のアップデート待ちの表示（1.3.1J のあとのマイグレーションが未適用のため。500 にならない）、管理画面はログイン画面、`health:check` は未適用の件数を出す。`extra-probe.log` の回数は各 1。続けて、管理者でログインしてアップデーター（`/install/index.php?action=mode`）を最後まで進める（Playwright のスクリプトを `/tmp/evo-2130` に置く。進め方は `setup-site.js` の `runInstaller()` にならい、成功の文言で判定する）。期待: アップデートが成功し、`/tmp/evo-2130/old/manager/includes/config.inc.php` の `grep -cE 'setlocale|extra\.config|initialize\.inc'` が 0、公開側が 200、`smoke.js`（`EVO_BIND_IP=127.0.0.131`）が失敗 0、`extra-probe.log` の回数は各 1。
5. PHP 7.4 の環境で確かめる（environment.md の「ほかの PHP の版で検証するとき」。Dockerfile は `temp/Dockerfile.7.4` に作り、`FROM php:7.4-apache` とアーカイブへの取得先の行を入れて `EVO_DOCKERFILE` に渡す）。M3 の手順 2 と、手順 3 の新しい形式・1.3.1J の形を流す。期待: 8.4 と同じ。
6. `docker run --rm -v "$PWD":/w -w /w php:7.4-cli php -l` を、変えた PHP のファイル（`config_file.class.inc.php`・`ex_dbapi.php`・`install/functions.php`・`initialize.inc.php`・`tests/Unit/ConfigFileTest.php`）に流す。期待: すべて `No syntax errors detected`。

推奨コミット: `refactor(install): config.inc.php のテンプレートを設定値だけにする`（本文に `Refs #2130`）。

止まる条件: 手順 4 で、上書きのあと・アップデーターの前にどこかの入口が 500 になる、アップデーターが設定ファイルを書き直せない、書き直したあとに入口の動きが変わるとき。手順 5 で 7.4 だけ違う結果になるとき。

### M4: ドキュメントと仕上げ

1. `assets/docs/architecture.md` に節「設定ファイル（config.inc.php）と起動の順」を足す。書くこと: 設定ファイルは値だけ（9 つの変数）で、インストーラーが作りアップデーターが書き直す。初期化（`initialize.inc.php`。ロケールを含む）は `document.parser.class.inc.php` が先に読む。設定ファイルは `DocumentParser` のコンストラクターで `EvoConfigFile::load()` が読み、同じ変数の範囲で `extra.config.php` を続けて読む（値を上書きできる。1 リクエストに 1 回。`$this` は使えない）。古い形式の設定ファイルも、そのまま同じ結果になる。設定ファイルに手で行を足さず、`extra.config.php` に書く。
2. 「本人に確かめること」の答えに応じて: 3 が案 A なら `assets/docs/migrations.md` の「サイトのコードの書き換えが要る差」に、設定ファイルを直接読むスクリプトの書き換え（`EvoConfigFile::load()` か `db()`）を足す。2 が「非推奨」なら `assets/docs/deprecations.md` に節を足す。1 が「消す」なら、`strftime()` を直接使うサイトへの案内を `migrations.md` の同じ節に足す。
3. `/doc-audit` で変えたドキュメントを確かめ、見つかったものを `/doc-fix` で直す。
4. lint を流す。

       docker run --rm -v "$PWD":/w -w /w php:8.4-cli php .github/scripts/security-lint.php
       docker run --rm -v "$PWD":/w -w /w php:8.4-cli php .github/scripts/doc-ref-lint.php
       bash .github/scripts/release-archive-check.sh

   期待: どれも失敗 0（`release-archive-check.sh` は足したファイルを含めて通る）。
5. 配布 zip の大きさを `.github/scripts/build-release-zip.sh` で作って main と比べる。期待: 増えるのは数 KB 以内。
6. `/review-diff` で差分を見直す。

推奨コミット: `docs: config.inc.php と extra.config.php の読み込みの順を書く`（本文に `Refs #2130`）。

止まる条件: lint か `/doc-audit` の指摘が、この計画の範囲の外の変更を求めるとき（範囲を広げずに報告する）。

## Validation and Acceptance

入口×設定ファイルの形の表を、M1（main）・M2・M3 で同じ手順で埋め、次を満たせば完了とする。回数は `extra-probe.log` の、1 リクエストあたりの行の数。

| 入口 | 形 | main（M1 で記録） | M2・M3 の期待 |
| --- | --- | --- | --- |
| 公開側 `index.php?id=1` | 1.3.1J・1.2.6J | 200・1 回・LC_TIME `ja_JP.UTF-8` | main と同じ |
| 公開側 | 1.0.26J | 200・0 回・`ja_JP.UTF-8` | 200・1 回・`ja_JP.UTF-8` |
| 公開側 | 値だけ | 200・0 回（読み込み漏れ） | 200・1 回・`ja_JP.UTF-8` |
| 管理画面 `/manager/` | 1.3.1J・1.2.6J | 200・1 回 | main と同じ |
| 管理画面 | 1.0.26J・値だけ | 200・0 回 | 200・1 回 |
| `session_keepalive.php` | すべて | `{"status":null}`・1.3.1J・1.2.6J で 1 回、ほかは 0 回 | `{"status":null}`・1 回 |
| CLI `health:check` と LC_TIME | 1.3.1J・1.2.6J・1.0.26J | 通る・`ja_JP.UTF-8`（回数は公開側と同じ） | 通る・1 回・`ja_JP.UTF-8` |
| CLI | 値だけ | 通る・0 回・`C` | 通る・1 回・`ja_JP.UTF-8` |
| インストーラー `action=mode`（ログインなし） | 1.3.1J・1.2.6J | 200・3 回 | 200・1 回 |
| `extra.config.php` で `$database_password` を上書き | 1.3.1J・値だけ | 1.3.1J で `Cannot access db`、値だけで 200 | どちらも `Cannot access db` |
| `extra.config.php` で LC_TIME を `C.UTF-8` に | 1.3.1J・値だけ | 1.3.1J で `C.UTF-8`、値だけで `C` | どちらも `C.UTF-8` |

あわせて、次を観察できること。

- 新規インストールで作られた設定ファイルに、値の行のほかの処理が無い（M3 の手順 2）。
- 1.3.1J のコードと DB のサイトに新しいファイルを上書きすると、アップデーターを流す前も入口が 500 にならず、アップデーターのあとは設定ファイルが新しい形式になり、スモークテストが通る（M3 の手順 4）。
- PHP 7.4 と 8.4 の両方で、新規インストールと 1.3.1J の形の設定ファイルが同じ結果になる（M3 の手順 5）。単体テストが 7.4 と 8.5 で通る（M2 の手順 5）。

## Idempotence and Recovery

- 調べるための `extra.config.php` と `temp/extra-probe.log` は git の管理の外。各段の終わりに消す（`rm -f manager/includes/extra.config.php temp/extra-probe.log`）。消し忘れても動作には影響しないが、ログが増え続ける。
- 設定ファイルを差し替えたあとは、`/tmp/evo-2130/config.installed.php`（M3 からは新規インストールで作られたもの）を戻して `chmod 0404` する。戻し忘れて入口が 500 になったら、まずこれを戻す。
- コンテナを作り直すと、M1 の手順 2 のロケールは消える。叩き直す前に手順 2 をもう一度流す。
- 1.3.1J の環境は、`EVO_VALIDATE_NAME=evo-validate-2130u EVO_BIND_IP=127.0.0.131 docker compose -f /tmp/evo-2130/old/compose.yml -f .github/validation/compose.validation.yml down -v --rmi local` のあと `git -C <ルート> worktree remove --force /tmp/evo-2130/old` で片付ける。
- M2 の途中で止まったら、`git -C <ルート> status` で変えたファイルを確かめる。M2 は設定ファイルの形を問わず動く作りなので、コミット済みの段までは、どの設定ファイルのままでもサイトは動く。
- 片付けの最後に `git -C <ルート> status --short` で、`sample.htaccess` などの追跡しているファイルに差分が残っていないことを確かめる（environment.md の既知の落とし穴）。

## Artifacts and Notes

- Issue: #2130
- ブランチ: `refactor/2130-config-responsibility`（main a181bd7b1 から）
- 関連ファイル: `install/tpl/config.inc.tpl`、`manager/includes/initialize.inc.php`、`manager/includes/extenders/ex_dbapi.php`、`manager/includes/document.parser.class.inc.php`（読み込みの順の確認だけ。変えない）、`install/functions.php`、`manager/includes/config_file.class.inc.php`（新規）、`tests/Unit/ConfigFileTest.php`（新規）、`tests/bootstrap.php`、`.github/scripts/release-required-files.txt`、`assets/docs/architecture.md`
- 想定するコミットの単位（いずれも本文に `Refs #2130`）:
  1. `refactor(config): config.inc.php の読み込みを EvoConfigFile に集める`（M2）
  2. `refactor(init): LC_TIME の設定を初期化の処理へ移す`（M2）
  3. `refactor(install): config.inc.php のテンプレートを設定値だけにする`（M3）
  4. `docs: config.inc.php と extra.config.php の読み込みの順を書く`（M4）
- `assets/docs/core-issues.md` に、`$https_port` が `init::is_ssl()` に届かない件と、アップデーターが上書き後の値を設定ファイルに固める件を記録した（2026-12-14）。

## Interfaces and Dependencies

`EvoConfigFile`（`manager/includes/config_file.class.inc.php`）。読み込むだけでグローバルの状態に触れない（単体テストで `require_once` できる）。

    final class EvoConfigFile
    {
        // 設定ファイルの変数の名前（9 つ）。戻り値の配列のキー
        const KEYS = ['database_type', 'database_server', 'database_user', 'database_password',
            'database_connection_charset', 'dbase', 'table_prefix', 'https_port', 'lastInstallTime'];

        // MODX_BASE_PATH . 'manager/includes/config.inc.php'
        public static function path(): string;

        public static function exists(): bool;

        // 1 リクエストで最初に読めた値を返す。ファイルが無い・include が false のときは null（覚えない）
        public static function load(): ?array;

        // パスの設定ファイルを読み、同じディレクトリの extra.config.php を include_once で続けて読む。
        // KEYS のキーの配列（無い変数は null）か、include が false のとき null。覚えない
        public static function read(string $configPath): ?array;
    }

呼ぶ側: `ex_dbapi.php`（`DocumentParser` のコンストラクター）、`install/functions.php` の `managerConfigExists()`・`managerConfigInstalled()`・`isUpGradeable()`。M4 の答え次第で、サイトのスクリプト向けの読み方として `migrations.md` に載る。

依存: PHP 7.4 以上（README の動作要件）。新しいイベント・設定・DB の変更は無い。キャッシュの無効化の条件は変わらない。`DocumentParser` で影響するのはコンストラクターだけ。PDO の計画（`.agent/plans/2026-07-08-pdo-migration-dbapi-refactor.md`、#677）が `ex_dbapi.php` を書き換えるときは、設定の値を `EvoConfigFile::load()` から受け取る形を保つ。
