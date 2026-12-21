# ExecPlan: CLI のアップデートで .htaccess を置けるようにする（サイトの設置場所を CLI に明示で渡す）

## Purpose / Big Picture

ブラウザのアップデーター（`install/`）を開かずに、`php evo.php migrate`（と `php evo.php system:upgrade`）だけで、Web のアップデーターと同じく `.htaccess` を置く・書き換えの規則を足すところまで終えられるようにする。CLI はリクエストが無いので、サイトの設置場所（URL のパス。`/` や `/sub/`）を知らない。利用者が `--base-url=/sub/` のように明示で渡したときだけ使い、対話は出さない。

この計画の言葉:

- **設置場所**: サイトを置いた URL のパス。定数 `MODX_BASE_URL`（タグ `[(base_url)]`）。直下なら `/`、`https://example.com/sub/` に置いたら `/sub/`。Web はリクエストの `SCRIPT_NAME` から決める
- **サイトの URL**: 定数 `MODX_SITE_URL`（`[(site_url)]`）。スキーム・ホスト・ポートと設置場所をつないだもの。決まり方は `assets/docs/site-url.md`
- **.htaccess の状態**: `EvoHtaccess::state()` の 3 つ。`exists`（書き換えの規則 `RewriteEngine` がある）・`missing`（ファイルが無い）・`no_rewrite`（ファイルはあるが規則が無い）
- **RewriteBase**: `.htaccess` の書き換えの規則の基準のパス。設置場所と同じにしないと、フレンドリー URL のページが 404 になる

段階は Issue の案の 2 つを、CLI から通る道の洗い出し（Context and Orientation の表）で決め直した。

| 段階 | すること | 利用者から見た違い |
| --- | --- | --- |
| 1 | `migrate` と `system:upgrade` に `--base-url=<設置場所>` を足す。渡したときだけ、Web のアップデーターと同じ `.htaccess` の手順（`EvoSetup::ensureHtaccess()`）を通す。渡さないときは今までどおり書き換えずに警告し、警告の文でこのオプションを案内する | `.htaccess` が無い・規則が無いサイトも、CLI だけで Web のアップデーターと同じ状態にできる |
| 2 | CLI 全体が設置場所とサイトの URL を知る正本を決める | **やらない（推奨）**。CLI から通る道で設置場所が結果を変えるのは段階 1 の `.htaccess` だけで、ほかは既にオプションがある（`export:site --site-url`）か、使われない値・表示だけ。本人の確認待ち（Decision Log の Q2） |

## Progress

- [x] (2026-12-22) 調査（CLI のコマンドごとに、`MODX_BASE_URL`・`MODX_SITE_URL`・`base_url`・`site_url` が効く場所の洗い出し）、計画の作成
- [ ] 本人の答え（Decision Log の Q1〜Q4）。答えを「本人が決めたこと」に書き、違う選択なら Plan of Work・Concrete Steps・検証の表を直す
- [ ] 段階 1 の実装（Concrete Steps の 1〜6）
- [ ] 段階 1 の検証（Validation and Acceptance の表すべて）
- [ ] PR を出す（Artifacts and Notes のブランチ。Q2 が「やらない」なら #2353 を閉じる）

## Surprises & Discoveries

行番号は 85fe07bb5（main。#2362 の PR #2369 のマージ）のもの。

- **`.htaccess` が無い・規則が無いことは、アップデートの成否に関わらない。** CLI の `migrate` で警告になるのは、nginx・IIS のサイト（`.htaccess` を使わない）、フレンドリー URL をオフで使うサイト（`friendly_urls` を `0` で保存した行が残る。マイグレーションはこの設定を変えない。`grep -rn friendly_urls manager/includes/migrations/` は 0 件）、規則をバーチャルホストや親のフォルダに書いたサイト。どれも、アップデートの前から `.htaccess` の規則なしで動いている。Web のアップデーターが置くのは「フレンドリー URL は標準」という揃え（`assets/docs/global-settings.md` の「フレンドリー URL の `.htaccess`」）で、置かなくてもサイトは壊れない。段階 1 は「CLI だけで Web と同じ状態にできる」ための手段で、壊れたサイトを直すものではない。
- **Issue の段階 1 の案のままだと、警告を見てから渡し直しても何も起きない。** 警告はアップデートの最後（`EvoSetup::upgrade()` の `.htaccess` の手順。`setup.class.inc.php:640-645`）に出る。そのときにはアップデート待ちが済んでいるので、`php evo.php migrate --base-url=/sub/` をもう一度流すと `Nothing to migrate.`（`migrate.php:37-39`）で終わり、`.htaccess` の手順に届かない。`system:upgrade` も、同じ版なら差し替えるものが無い。警告の文でこのオプションを案内するなら、アップデート待ちでないときも `.htaccess` の手順だけを通す必要がある（Q1）。
- **グローバル設定の「ベースURL」（`base_url`）は、実行時に使われていない。** 設定の画面（`settings_form.definition.inc.php:134-139`）は DB の値を出して保存し（無ければ `default.config.php` の `MODX_BASE_URL`）、説明は「空なら自動で決めますが、値を書いておくことをおすすめします」。しかし `getSettings()` は、DB の値を読んだあと `config['base_url']` を必ず `MODX_BASE_URL` で上書きする（`document.parser.class.inc.php:1452-1454`）。`cache_sync.class.php:310-316` が `basicConfig.php` に書き出す `$base_url` も、読むところが無い（`grep -rn '\$base_url\b' index.php manager/index.php manager/includes` で書き出しの 1 か所だけ）。画面は DB の値を出して保存し直すので、サイトを動かすと古い値がそのまま残る。CLI の設置場所の正本にも既定にもできない（Decision Log の D8）。課題は `assets/docs/core-issues.md` に書いた。
- **`system:upgrade` は、`migrate` のオプションを引用符で囲まずにシェルのコマンドの文字列へつなぐ**（`cli-helpers.php` の `upgrade_migrate_command()` が `implode(' ', $options)`）。今のオプションは決まった文字列なので問題が無いが、`--base-url` は利用者の値を含む。値に使える文字を、シェル（sh と Windows の cmd）で特別な意味を持たないものに絞る（D2）。
- **CLI で `.htaccess` を置くと、作業ツリーの `sample.htaccess` が消える**（`EvoHtaccess::ensure()` は `missing` のとき `sample.htaccess` を `.htaccess` に名前を変える）。作業ツリーをマウントした検証環境では、確かめるたびに `git restore sample.htaccess` で戻す（Idempotence and Recovery）。`.claude/skills/adaptive-validation-runner/references/environment.md` の同じ注意（インストーラーと設定の保存）に CLI を足す。
- **CLI のサイトの URL を Web と同じ決まり（`.env` の `SITE_URL`・システム設定の「サイトのURL」）にすると、サブディレクトリのサイトでは別のサイトを取りに行く。** 「サイトのURL」はパスを持たない（`site-url.md`）ので、CLI はホストだけ正しく、設置場所は `/` のままになる。`export:site` を `--site-url` なしで動かすと、`/sub/` のサイトの文書を、同じホストの直下（親のサイト）の URL で取得し、相手が 200 を返せば、そのページを書き出してしまう。今の `http://localhost/` でも、本番のサーバーでは既定のバーチャルホスト（別のサイト）を取りに行くので、危うさの種類は変わらない。直下のサイトでは、設定の URL に届く環境なら `--site-url` が要らなくなる。Docker などで、設定の URL のポートにコンテナの中から届かない環境（ホストの 8181 番をコンテナの 80 番へつなぐ、など）では、今まで `--site-url` なしで動いていた取得が失敗するようになる（Q3）。
- **`content:extract-datauri` は、古い形の `rb_base_url` をサブディレクトリのサイトで使っていると、本文に入れる画像の URL が Web と変わる。** 画像の URL の頭は `BrowserConfig::urlPrefix()`（`manager/media/browser/evo/lib/BrowserConfig.php:77-95`）が `init::normalize_rb_base_url(rb_base_url, site_url, MODX_BASE_URL)` で決める。既定の `content/` のような相対の値は Web と CLI で同じ。`/sub/` のサイトで値が `/sub/content/` のとき、Web は `content/`、CLI は `sub/content/`（サイトの直下からの相対になり、画像が出ない）。`http://example.com/sub/content/` のときは、CLI はホストが違うのでそのまま絶対 URL で入れる（画像は出る）。設置パスを含む値は、1.2 系までの設定の保存がそのまま残したもの（1.0.0J のインストーラーの既定は `assets/`）で、狭い。段階 2 をやらないなら残る（D9）。
- **CLI は IIS を見分けられない。** Web は `SERVER_SOFTWARE` に `IIS` があれば `.htaccess` を置かない（`htaccess.class.inc.php:49-51`）。CLI には `SERVER_SOFTWARE` が無い。`--base-url` を渡した IIS のサイトには `.htaccess` が置かれるが、IIS は読まないので害は無い（D3）。

## Decision Log

### 本人に聞くこと（実装の前に。2026-12-22 時点で未回答）

**Q1. `.htaccess` を置かせるオプションの形と、アップデートが済んだあとの扱い**

名前はどれも `--base-url`（Issue の案。`MODX_BASE_URL`・`[(base_url)]`・設定の「ベースURL」と同じ言葉。`--base-path` は `MODX_BASE_PATH`（サーバーのフォルダのパス）と紛れ、`--rewrite-base` は `.htaccess` の外で使うときに意味が合わないので採らない）。値は `/`・`/sub/`・`/a/b/`（`sub`・`/sub` は `/sub/` にそろえる）。

- **(a) Issue の案のまま**: `migrate`・`system:upgrade` は、アップデート待ちのときだけ `--base-url` を使う。済んだあとに `.htaccess` を置きたいときは、管理画面でシステム設定を保存する（今の案内と同じ）。
  例: アップデートの最後に `Warning: .htaccess is missing ...` が出た → もう一度 `php evo.php migrate --base-url=/sub/` を流しても `Nothing to migrate.` だけで、`.htaccess` はできない。
- **(b) 済んだあとも効く（推奨）**: (a) に加えて、アップデート待ちでないときに `--base-url` を付けた `migrate` は、`Nothing to migrate.` のあと `.htaccess` の手順だけを行う。警告の文で `php evo.php migrate --base-url=<設置場所>` を案内でき、CLI だけで片付く。
  例: `php evo.php migrate --base-url=/sub/` → `Nothing to migrate.` に続けて `Placed .htaccess from sample.htaccess (RewriteBase /sub)`。
- **(c) `.htaccess` 専用のコマンド**: `php evo.php htaccess:ensure --base-url=/sub/` を足し、いつでも使えるようにする。`migrate`・`system:upgrade` は今までどおり書き換えず、警告の文でこのコマンドを案内する（アップデートの 1 回では片付かず、2 つ目のコマンドが要る）。管理画面の設定の保存と同じく、既にある `.htaccess` の `RewriteBase` を合わせることもできる（サイトを動かしたあとにも使える）。

推奨の理由: (b) はオプションの名前が 1 つで、Issue の案（`migrate` に渡す）と食い違わず、警告から CLI だけで片付く。(c) は役目が分かれてきれいだが、新しいコマンドの名前と動きを決めることになり、`system:upgrade` を 1 回で終えたい目標から遠い。

**Q2. 段階 2（CLI 全体が設置場所とサイトの URL を知る正本）をやるか**

- **(a) やらない（推奨）**: 洗い出しの表のとおり、CLI で設置場所が結果を変えるのは `.htaccess`（段階 1）だけ。`export:site` は `--site-url` があり、`content:extract-datauri` は古い形の値のときだけ、ほかは使われない値か表示だけ。Issue は段階 1 の PR で閉じる。
- **(b) `config.inc.php` に設置場所を持たせる（Issue のコメントの案）**: 雛形（`manager/includes/setup/config.inc.tpl`）に `$base_url = env('BASE_URL', '/sub/');` の行を足し、Web のインストーラー・アップデーターがそのときの `MODX_BASE_URL` を書く。`migrate --base-url` は値を書き込む（一度だけ渡せばよい）。CLI はこの値で設置場所を決め、サイトの URL も Web と同じ決まりで作る。
  要るもの: `EvoConfigFile::KEYS` に足す、CLI の起動（`manager/includes/cli/bootstrap.php`）で `.env` と `config.inc.php` を `MODX_BASE_URL` を決める前に読む（今は `DocumentParser` のコンストラクターで読む）、`config.inc.php` を書き直すと `$lastInstallTime` が変わり管理者がログインし直しになる（`migrate --base-url` を単独で流したときも）、サイトを動かすと古い値が残るので Web の設定の点検で食い違いを知らせる。
  例: `/sub/` から `/` へ動かしたサイトで、点検をしないまま CLI で `.htaccess` を置くと `RewriteBase /sub` になり、フレンドリー URL のページが 404 になる。
- **(c) どのコマンドでも `--base-url`・`--site-url` を受け取る**: 正本は作らず、要るときに毎回渡す。今要るコマンドは `migrate`（段階 1）と `export:site`（`--site-url` が既にある）だけなので、(a) と実質同じになる。

**Q3. CLI のサイトの URL を、Web と同じ決まり（`.env` の `SITE_URL`・システム設定の「サイトのURL」）で決めるか（Q2 が (a) のとき）**

今は CLI だけ `http://localhost/` に決め打ち（`bootstrap.php:56-58`）で、Issue のコメントでは不具合として直してよいとしている。

- **(a) 今のまま（推奨）**: `config:show site_url` は `http://localhost/`。`export:site` の取得先は今までどおり `--site-url` で明示する（README の記述のまま）。
- **(b) ホストだけ Web と同じにする**: `bootstrap.php` の `MODX_SITE_URL` の決め打ちを外し、Web と同じ `init::get_site_url()` で決める（設置場所は `/` のまま）。
  例: 「サイトのURL」が `https://example.com/` の直下のサイトは、`export:site` を `--site-url` なしで `https://example.com/...` から取得できる。`/sub/` のサイトは `https://example.com/...`（親のサイト）を取りに行くので、今までどおり `--site-url=https://example.com/sub/` が要る。サイトのURL が `http://localhost:8181/` で、コンテナの中の 80 番で動かしている Docker の環境では、今まで `--site-url` なしで動いていた取得が失敗する。

推奨の理由: 直したときの得は直下のサイトの `export:site` の既定だけで、サブディレクトリのサイトが黙って別のサイトを書き出す危うさと、今動いている Docker の手順が壊れることのほうが重い。CLI は明示のオプションで渡す方針にも合う。

**Q4. 出力の文（Q1 が (b) のとき）**

標準出力（成功）:

- 置いた: `Placed .htaccess from sample.htaccess (RewriteBase /sub)`
- 足した: `Added the rewrite rules to .htaccess (RewriteBase /sub)`
- 既に規則がある（`--base-url` を渡したときだけ出す）: `.htaccess already has the rewrite rules (not changed)`

標準エラー（警告。終了コードは 0 のまま。今と同じ）:

- `--base-url` なしで、無い・規則が無い: `Warning: .htaccess is missing. To place it, run php evo.php migrate --base-url=<URL path of this site, e.g. / or /sub/>. Ignore this on nginx or IIS, which do not use .htaccess.`（規則が無いときは `has no rewrite rules. To add them, ...`）
- `sample.htaccess` も無い: `Warning: .htaccess is missing and sample.htaccess was not found. Put sample.htaccess from the release and run php evo.php migrate --base-url=/sub/ again.`
- 規則を足せない（書き込めない、`sample.htaccess` が無い）: `Warning: could not add the rewrite rules to .htaccess. Add the lines from # BEGIN MODX to # END MODX of sample.htaccess with RewriteBase /sub.`
- 名前を変えられない: `Warning: could not rename sample.htaccess to .htaccess.`
- `RewriteBase` を書けない: `Warning: placed .htaccess but could not set RewriteBase /sub in it. Set it yourself.`

選択肢: (a) この文でよい（推奨）／(b) 直すところを指示する。今の警告にある「管理画面でフレンドリー URL をオンにしてシステム設定を保存」の案内は、CLI で片付く道ができるので外した（残すなら (b) で）。

### 内部の判断（2026-12-22、計画の作成時）

- **D1. 段階 1 は 1 つの PR にする。** `--base-url` の読み取り・`migrate` と `system:upgrade` の受け渡し・出力・docs は互いに依存し、分けると途中の版で `system:upgrade` が知らないオプションを `migrate` に渡せない。
- **D2. `--base-url` の値の決まり。** 前後の `/` を補って `/` か `/<区切り>/.../` にそろえる（`save_settings.processor.php:209-213` の `base_url` と同じそろえ方）。区切りは `[A-Za-z0-9._~-]+` だけで、`.`・`..` の区切り、空の区切り（`//`）、スキームやホスト（`http://`）、空の値（`--base-url=`）は使い方の誤りとして終了コード 1（何も変えない）。理由: 値は `.htaccess` の `RewriteBase` の行に書くので改行などを入れさせない。`system:upgrade` はシェルの文字列で `migrate` に渡す（Surprises）ので、sh と cmd で特別な意味の無い文字に絞る（Windows の `escapeshellarg()` は `%`・`!` を空白に替えるので `%` も外す）。日本語などのフォルダ名に置いたサイトは使えないが、管理画面の設定の保存で置ける（README に書く）。同じ指定を 2 回付けたら誤り（ほかのオプションと同じ）。
- **D3. CLI では `server_software` を空で渡す。** IIS を見分けられないが、置かれた `.htaccess` を IIS は読まないので害が無い。見分けるためのオプションは足さない。
- **D4. 既にある `.htaccess` の `RewriteBase` は合わせない**（`EvoHtaccess::ensure()` の `$rewrite_base = false`。Web のアップデーターと同じ）。渡した値と違っても触らず、比べる処理も足さない。合わせるのは今までどおり管理画面の設定の保存。
- **D5. 値はどこにも残さない**（DB・`config.inc.php`・ファイル）。残すのは Q2 の (b) を選んだときだけ。
- **D6. 値の読み取りとそろえ方は `cli-helpers.php` の 1 つの関数に置き、`migrate` と `system:upgrade` が共有する。** CLI の入力の決まりなので `EvoHtaccess` には置かない。`upgrade_migrate_command()` の引用はそのまま（値を D2 で絞るので要らない。変えると既存のテストの期待が変わるだけ）。
- **D7. `ensureHtaccess()` の出来事とログに渡した設置場所を足す**（`data` と `Checked .htaccess` のログの文脈に `base_url`）。Web のインストーラー（`install/instprocessor.php:308-333`）は `data['result']` だけを読むので影響しない。
- **D8. 設定の「ベースURL」（DB の `base_url`）を CLI の既定にしない。** 実行時に使われず、サイトを動かすと古い値が残る（Surprises）。
- **D9. `content:extract-datauri` の古い形の `rb_base_url` は、この計画では直さない。** 起きる条件が狭く、直すには CLI が設置場所を知る必要がある（Q2 の (b)）。Q2 で (a) なら、Issue は起こさず Surprises の記録に留める（外から入らない値への守りを足さない）。
- **D10. `--base-url` は `.htaccess` の手順にだけ使う。** CLI の `MODX_BASE_URL`（`bootstrap.php:53-55`）は `/` のまま。起動の前に引数を読む作りにすると、全コマンドの起動の順が変わる（段階 2 の範囲）。
- **D11. `upgrade()` の中では、今までどおりエラーが無いときだけ `.htaccess` の手順を通す**（Web と同じ。`setup.class.inc.php:640`）。

## Outcomes & Retrospective

実装後に記載。

## Context and Orientation

### 設置場所とサイトの URL の決まり方

- Web: `manager/includes/initialize.inc.php:23-28` が、定義されていなければ `MODX_BASE_URL` を `init::get_base_url()`（`SCRIPT_NAME` から）、`MODX_SITE_URL` を `init::get_site_url()`（`.env` の `SITE_URL` → `basicConfig.php` の `$fixed_site_url` → リクエストのホスト）で決める。`define-path.php` で先に定義すれば、それが使われる。
- CLI: `evo.php` → `manager/includes/cli/bootstrap.php`。`define-path.php` を読んだあと、`MODX_BASE_URL` を `/`、`MODX_SITE_URL` を `http://localhost/` に決め打ちする（`bootstrap.php:53-58`）。そのあと `document.parser.class.inc.php` が `initialize.inc.php` を読む（`.env` もここで読む）が、定数は定義済みなので Web の決まりは通らない。`$_SERVER` の `SERVER_NAME`・`HTTP_HOST` も `localhost` に補う（`bootstrap.php:26-31`）。
- `getSettings()`（`document.parser.class.inc.php:1428`）は、DB の設定を読んだあと `config['base_url']`・`config['site_url']` を定数で上書きする（1452-1457）。

### アップデートの .htaccess の手順

- `EvoSetup::upgrade(array $options)`（`manager/includes/setup.class.inc.php:548`）が Web のアップデーターと CLI の `migrate` の共通の並び。最後のほうで、エラーが無ければ `$options['htaccess']`（`['base_url' => ..., 'server_software' => ...]`）があるとき `ensureHtaccess()`、無いとき `htaccessState()`（書き換えずに状態だけ）を出来事にする（640-645）。
- `ensureHtaccess(string $baseUrl, string $serverSoftware)`（456-462）は `EvoHtaccess::ensure(MODX_BASE_PATH, $baseUrl, false, $serverSoftware)` を呼び、結果を `data['result']` に入れる。`placed`・`exists`・`skipped`・`added` は `ok`、ほかは `warning`。
- `EvoHtaccess::ensure()`（`manager/includes/htaccess.class.inc.php:46`）: `missing` なら `sample.htaccess` を `.htaccess` に名前を変え、設置場所が `/` でなければ `RewriteBase` を書き換える（`placed`・`no_sample`・`failed_place`・`failed_write`）。`no_rewrite` なら `sample.htaccess` の目印（`# BEGIN MODX`〜`# END MODX`）の部分を、`RewriteBase` を設置場所にして末尾に足す（`added`、足せなければ `no_rewrite`）。`exists` で `$rewrite_base` が偽なら何もしない。
- Web のアップデーター: `install/instprocessor.php:138` が `['base_url' => MODX_BASE_URL, 'server_software' => serverv('SERVER_SOFTWARE', '')]` を渡す。新規インストールは 308 で `ensureHtaccess()` を直接呼ぶ。
- CLI: `manager/includes/cli/commands/migrate.php` は `htaccess` を渡さない（62-78）。出来事の表示は `migrate_print_event()` の `case 'htaccess'`（294-300）で、警告の文は `... Save the system settings with friendly URLs on in the manager, or run the updater (install/).`。
- 引数: `cli_migrate_args()`（`manager/includes/cli/cli-helpers.php:429`）が `convert_utf8mb4`・`convert_innodb`・`offset_timezone` を返し、知らない引数は `InvalidArgumentException`。`system:upgrade`（`manager/includes/cli/commands/system-upgrade.php:41-94`）は自分で引数を読み、差し替えのあと `upgrade_run_migrate()` → `upgrade_migrate_command()`（`cli-helpers.php:1031`）→ `upgrade_migrate_options()`（1041）で新しいコードの `migrate` を別のプロセスで動かす。やり直しの案内は `cli_migrate_rerun()`（1061）。
- 単体テスト: `tests/Unit/UpgradeHelpersTest.php`（`testMigrateCommand`・`testMigrateRerunCarriesTheGivenOptions`・`testMigrateArgsReadsTheOptions`・`testMigrateArgsRejectsInvalidArguments`）、`tests/Unit/HtaccessTest.php`。
- `system:upgrade` はまだどのリリースにも入っていない（`.agent/plans/2026-12-21-setup-files-to-core.md` の Surprises）。古い `system:upgrade` が `--base-url` を知らない問題は、このコマンドを含む最初のリリースより前に入れれば起きない。

### CLI から通る道の洗い出し（2026-12-22）

調べ方: 定数と設定を使う場所を `grep -rnE "MODX_(BASE|SITE|MANAGER)_URL|config\('(base|site)_url'|\['(base|site)_url'\]|\bsite_url\b|\bbase_url\b" manager/includes manager/processors evo.php index.php` で挙げ、各コマンドのファイルが呼ぶ処理を `grep -ohE "evo\(\)->[a-zA-Z_]+|new [A-Z][A-Za-z_]+|Evo[A-Za-z]+::[a-zA-Z_]+|config\('[a-z_]+'" manager/includes/cli/commands/<コマンド>.php` で挙げて突き合わせた。CLI で起きるイベントのうち `OnGetConfig`（起動のたび）・`OnBeforeCacheUpdate`・`OnCacheUpdate`（キャッシュの作り直し）・`OnExportPreExec`・`OnExportExec`（`export:site`）を使う同梱のプラグインは無い（`grep -rlE "OnGetConfig|OnBeforeCacheUpdate|OnCacheUpdate|OnExportPreExec|OnExportExec" assets/plugins` が 0 件。サイトが足したプラグインは対象外）。

| コマンド | 設置場所・サイトの URL が効く所 | CLI での結果 | 判定 |
| --- | --- | --- | --- |
| `migrate`、`system:upgrade`（差し替えのあとの `migrate`） | `.htaccess` の手順（`setup.class.inc.php:640-645`） | 書き換えず、無い・規則が無いときに警告 | **段階 1 で直す** |
| 同上 | `upgrade()` の残り（マイグレーション、`create_tables.sql`、要素、`config.inc.php`、メールの文面、後片付けの `clearCache()` → `publishBasicConfig()`） | 効かない。`basicConfig.php` の `$fixed_site_url`・`$base_url` は DB の値、セッションの cookie の `path` は書き出さない（`cache_sync.class.php:256-258, 303-316`）、セッション名は前の値を引き継ぐ（324-342）。マイグレーションに定数・`init::`・`makeUrl` を使うものは無い（`grep -rlnE "init::|makeUrl|MODX_SITE|MODX_BASE_URL" manager/includes/migrations` はコメントの 1 件だけ） | 影響なし |
| `cache:clear`、`content:extract-datauri`・`db:import` の後片付け | 同上の `clearCache()` | 同上 | 影響なし |
| `export:site` | 取得する URL `makeUrl($id, '', '', 'full')` = `config('site_url')` + パス（`site_exporter.class.inc.php:344, 356`、`document.parser.class.inc.php:4931-4932`）、同じサイトかの判定（558） | 既定の取得先が `http://localhost/`。`--site-url` で替える（README に記載済み） | オプションあり。直さない（Q3） |
| `content:extract-datauri` | 本文に入れる画像の URL の頭（`BrowserConfig::urlPrefix()` → `init::normalize_rb_base_url()`。`datauri_store.class.inc.php:136`） | 相対の `rb_base_url`（既定の `content/`）では Web と同じ。設置パスを含む古い値をサブディレクトリのサイトで使うときだけ違う（Surprises） | 狭い。直さない（D9） |
| `db:import` | `restoreSettings()` の `[(site_url)]`・`[(base_url)]` の置き換え（`backup_manager.class.inc.php:383-406`） | 取り込み先にその行が無いときだけ、CLI の値（`http://localhost/`・`/`）が入る | 実行時に使われない値（`site_url` の行は baseline が消す。`base_url` は Surprises）。影響なし |
| `db:export --driver=php`、`db:snapshot --driver=php` | `EvoSqlDump::portableSetting()`（`sql_dump.class.inc.php:335-352`） | DB の `base_url` が `/` と違えば `[(base_url)]` に替えずに書く | 同上。影響なし |
| `config:show` | `config()` の `base_url`・`site_url` の表示 | `/`・`http://localhost/` | 表示だけ（Q3） |
| どのコマンドも | `logEvent()` のエラーメール（`send_errormail`）の本文の URL の行（`traits/document.parser.subparser.trait.php:176`）、PHPMailer の `Hostname`（`SERVER_NAME`） | `http://localhost/evo.php`、`localhost` | 表示だけ。影響なし |
| `db:query`・`db:tables`・`db:count`・`db:describe`・`db:console`・`db:export`（mysqldump）・`health:check`・`log:*`・`login:*`・`make:*`・`migrate:status`・`skill:*`・`help` | なし（上の 2 つの grep で、呼ぶ処理に定数・設定の URL を使う所が無い） | — | 影響なし |

Web と共有するが CLI から通らない所（判定から外した根拠）: 文書ごとのキャッシュの消去（`clearCache($docid)`。`cache_type` が 2 のとき `config('base_url')` を使う。`subparser.trait.php:205-208`。CLI のコマンドは `clearCache()`・`clearCache('full')`・`clearCache([...])` だけを呼ぶ）、セッションの cookie（`init::session_set_cookie_params()`。CLI はセッションを始めない。`initialize.inc.php:56`）、ログイン状態の維持（`remember_login.class.inc.php:195`。cookie が無いので `getSettings()` の `rememberLogin()` が先で戻る）、管理画面の検索（`resource_search_query.class.inc.php:247-259`）、管理画面の資源の URL（`helpers.php:1519-1586`）、修飾子（`ex_modifiers.php:1594`。CLI は文書を解析しない）。

## Plan of Work

段階 1 だけを行う（Q2 が (a) の前提。(b) を選んだら、この計画に段階 2 を足して直す）。

`--base-url` の値は `cli-helpers.php` の新しい関数 1 つ（`cli_base_url_value()`）で読み、`migrate` の引数（`cli_migrate_args()`）と `system:upgrade` の引数の両方がそれを使う。`migrate` は値があれば `upgrade()` に `htaccess` を渡し（Web のアップデーターと同じ手順を通る）、アップデート待ちでないときも値があれば `ensureHtaccess()` だけを呼ぶ（Q1 の (b)）。`system:upgrade` は値を `upgrade_migrate_options()` に渡し、差し替えのあとの `migrate` とやり直しの案内に付ける。出力は `migrate_print_event()` の `case 'htaccess'` の 1 か所で、`data['base_url']` があるか（渡したか）で文を分ける。

選んだ理由: 手順の本体（`ensureHtaccess()`・`EvoHtaccess::ensure()`）は Web と CLI ですでに共通で、CLI に欠けていたのは設置場所の値だけ。新しい部品を作らずに、値の入口だけを足せば、Web と CLI が同じ処理を通る（SSOT）。値を残さないので、サイトを動かしたときに古い値が残る問題も起きない。

## Concrete Steps

作業はワークツリー `/home/yamamoto/ghq/github.com/modxcms-jp/evolution-jp/.claude/worktrees/<名前>`（ブランチ `feat/2353-cli-base-url`）で行う。

1. **値の読み取り**（`manager/includes/cli/cli-helpers.php`）
   - `cli_base_url_value(string $value): ?string` を足す。D2 の決まりでそろえた値（`/` か `/a/b/`）を返し、使えない値は `null`。
   - `cli_migrate_args()` に `--base-url=` を足し、戻り値に `base_url`（`?string`）を加える。値が `null`（使えない）・2 回目の指定は `InvalidArgumentException`。docblock を直す。
   - `upgrade_migrate_options()`・`cli_migrate_rerun()`・`upgrade_migrate_command()` に引数 `?string $baseUrl = null` を最後に足し、値があれば `--base-url=<値>` を最後に付ける。
   - 確かめ: `docker run --rm -v "$PWD":/w -w /w php:7.4-cli php -l manager/includes/cli/cli-helpers.php` → `No syntax errors detected`。

2. **単体テスト**（`tests/Unit/UpgradeHelpersTest.php`）
   - `cli_base_url_value()`: `/`→`/`、`/sub/`→`/sub/`、`sub`→`/sub/`、`/sub`→`/sub/`、`/a/b/`→`/a/b/`、`/~user/`→`/~user/` が通り、`''`・`//`・`/a//b/`・`/a/../b/`・`/./`・`http://example.com/sub/`・`/a b/`・`/a;b/`・`/a$b/`・`/a%20b/`・`/a'b/`・`"/a\nb/"`・`/日本/` が `null`。
   - `cli_migrate_args(['--base-url=/sub/'])['base_url']` が `/sub/`、`cli_migrate_args([])['base_url']` が `null`、`['--base-url=/a/', '--base-url=/b/']`・`['--base-url=']`・`['--base-url=http://x/']` が例外（`testMigrateArgsRejectsInvalidArguments` の data provider に足す）。
   - `cli_migrate_rerun(null, false, null, '/sub/')` が `php evo.php migrate --base-url=/sub/`、`upgrade_migrate_command('php', 'evo.php', true, true, '/sub/')` が ` migrate --convert-utf8mb4 --convert-innodb --base-url=/sub/` で終わる。
   - 実行: `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/w -w /w php:7.4-cli vendor/bin/phpunit`（`vendor/` が無ければ `assets/docs/testing.md` の `composer:2 install` を先に）→ すべて通る。8.5 も `php:8.5-cli` で同じ。

3. **`ensureHtaccess()` の出来事に設置場所を入れる**（`manager/includes/setup.class.inc.php:456-462`）
   - `data` を `['result' => $result, 'base_url' => $baseUrl]` にし、ログの文脈にも `base_url` を足す（D7）。`upgrade()` の docblock の `htaccess` の説明に「CLI は `--base-url` の値を渡す（D3: `server_software` は空）」を足す。
   - 確かめ: `grep -n "htaccessEvent\|htaccessResult" install/instprocessor.php` で、Web が `data['result']` だけを読むことを見る。

4. **`migrate`**（`manager/includes/cli/commands/migrate.php`）
   - `$usage` に `[--base-url=<path>]` を足す。`$baseUrl = $parsedArgs['base_url'];`。
   - アップデート待ちでないとき（37-39）: `Nothing to migrate.` のあと、`$baseUrl !== null` なら `EvoSetup`（ログの関数は 57-59 と同じ）の `ensureHtaccess($baseUrl, '')` を呼び、`migrate_print_event()` で出して終える。
   - `upgrade()` の呼び出し（62-78）: 62 のコメントを直し、`'htaccess' => $baseUrl !== null ? ['base_url' => $baseUrl, 'server_software' => ''] : null` を渡す。
   - やり直しの案内（`cli_migrate_rerun($convertUtf8mb4, true, $offsetTimezone)`。54）に `$baseUrl` を渡す。
   - `migrate_print_event()` の `case 'htaccess'`: `isset($data['base_url'])` なら Q4 の結果ごとの文（`ok` は標準出力、`warning` は `cli_err()`）。`RewriteBase` の値は `'/' . trim($data['base_url'], '/')`（`EvoHtaccess::ensure()` と同じ形）。無ければ今までどおり `warning` のときだけ、Q4 の案内の文。
   - 確かめ: `docker exec -w /var/www/html <app> php evo.php migrate --base-url=` → 使い方の文と終了コード 1。

5. **`system:upgrade`**（`manager/includes/cli/commands/system-upgrade.php`）
   - 使い方（15-28）に `[--base-url=<path>]` と `--base-url=<path>     Passed to php evo.php migrate (places .htaccess with this RewriteBase)` を足す。
   - 引数の読み取り（48-89）に `--base-url=` を足す（`cli_base_url_value()` が `null`・2 回目は `cli_usage($usage)`）。
   - `upgrade_run_migrate()`（626-）と最後のやり直しの案内（566 の `cli_migrate_rerun()`）に値を渡す。
   - 確かめ: `php evo.php system:upgrade --help` に `--base-url` が出る。`php evo.php system:upgrade --base-url='/a b/'` が使い方で終了コード 1（何も取得しない）。

6. **docs**
   - `manager/includes/cli/README.md`: `migrate` の使い方の行（93）に `[--base-url=<path>]`。`.htaccess` の項（119）を、渡したときの動き（Web のアップデーターと同じ。既にある規則は変えない。アップデート待ちでなくても `.htaccess` の手順だけ行う）、渡さないときの警告、値の決まり（D2。日本語などのフォルダ名は管理画面の設定の保存で）、nginx・IIS では警告を無視してよいことに書き直す。`system:upgrade` の使い方（135）に `--base-url` を足す。先頭の例の一覧に `php evo.php migrate --base-url=/sub/` を足す。
   - `assets/docs/migrations.md`: 手順 12（42）の「CLI は書き換えずに…」を「CLI は `--base-url` を渡したときだけ Web と同じ。渡さなければ書き換えずに警告する」に。213 の段落も同じ趣旨に直す。
   - `assets/docs/global-settings.md:82` の「CLI の `php evo.php migrate` は書き換えず…」を同じ趣旨に直す。
   - `.claude/skills/adaptive-validation-runner/references/environment.md:124` の「インストーラーもシステム設定の保存も…」に「CLI の `migrate --base-url` も」を足す。
   - 確かめ: `docker run --rm -v "$PWD":/w -w /w php:8.4-cli php .github/scripts/doc-ref-lint.php`（`lang-key-lint.php`・`security-lint.php` も同じ形）が `0 violations` などで通る。ドキュメントの変更なので `/doc-audit` を通す。

7. **検証**（Validation and Acceptance の表）。

8. **配布 zip の大きさ**: `bash .github/scripts/build-release-zip.sh HEAD <work>/branch.zip` と `bash .github/scripts/build-release-zip.sh origin/main <work>/main.zip` を作り、`stat -c %s` の差を PR に書く。`bash .github/scripts/release-archive-check.sh` が 0 件。

想定のコミット（意味の閉じた単位）:

- `feat(cli): migrate と system:upgrade に --base-url を足し、.htaccess を置けるようにする`（手順 1〜5 とテスト）
- `docs(cli): migrate の --base-url と .htaccess の扱いを書く`（手順 6）

## Validation and Acceptance

標準の環境は Docker（`.claude/skills/adaptive-validation-runner/references/environment.md`）。直下のサイトの環境 A と、サブディレクトリのサイトの環境 B の 2 つを使う。`<A>`・`<B>` はコンテナの名前の頭（`EVO_VALIDATE_NAME`）。

環境の作り方:

- **A（直下。作業ツリーをマウント）**: `EVO_VALIDATE_NAME=evo-2353-root EVO_BIND_IP=127.0.0.53 docker compose -f compose.yml -f .github/validation/compose.validation.yml up -d --build` → `EVO_VALIDATE_NAME=evo-2353-root EVO_BIND_IP=127.0.0.53 node .github/validation/setup-site.js --sample`。CLI は `docker exec -w /var/www/html evo-2353-root-app php evo.php ...`。
- **B（`/sub/`）**: 実装をコミットしたあと、`W=$(mktemp -d)`、`mkdir -p $W/www/sub`、`git archive HEAD | tar -x -C $W/www/sub`、`cp manager/includes/config.inc.php $W/www/sub/manager/includes/`（A のもの。DB の接続は環境変数で B の DB を指す）。A の DB を `docker exec -w /var/www/html evo-2353-root-app php evo.php db:export --output=temp/2353.sql` で書き出し、`EVO_SITE_DIR=$W/www EVO_VALIDATE_NAME=evo-2353-sub EVO_BIND_IP=127.0.0.54 docker compose -f compose.yml -f .github/validation/compose.validation.yml up -d --build` で起こし、`docker exec -i evo-2353-sub-db mariadb -uuser -ppassword evodb < temp/2353.sql` で入れる。`fixed_site_url` を B に直す（`docker exec -w /var/www/html/sub evo-2353-sub-app php evo.php db:query "UPDATE modx_system_settings SET setting_value='http://127.0.0.54/' WHERE setting_name='fixed_site_url'"` → `cache:clear`）。CLI は `docker exec -w /var/www/html/sub evo-2353-sub-app php evo.php ...`。`curl -s -o /dev/null -w '%{http_code}' -H 'Accept-Language: ja' http://127.0.0.54/sub/` が 200。
- 起動の前に `docker ps --format '{{.Names}} {{.Ports}}'` で `0.0.0.0:80` が無いことと、アドレスが空いていることを見る。
- **アップデート待ちにする**: `db:query "UPDATE modx_system_settings SET setting_value='1.3.9' WHERE setting_name='settings_version'"` → `cache:clear`（`settings_version` が本体の版と違えば `migrate` が `upgrade()` を通す。`1.3.9` は RevoStyle の切り替えの対象（1.3.3 以前）に入らない）。
- **`.htaccess` の状態を作る**: `missing` は `.htaccess` を消し、`sample.htaccess` を置く（A は `git restore sample.htaccess`、B は `git show HEAD:sample.htaccess > $W/www/sub/sample.htaccess`）。`no_rewrite` は `.htaccess` を `Options -Indexes` の 1 行にする。
- **フレンドリー URL のページ**: `config:show friendly_urls` が `1` であること。公開の文書を `db:query "SELECT id, alias FROM modx_site_content WHERE published=1 AND deleted=0 AND alias<>'' AND isfolder=0 LIMIT 1"` で選び、`config:show friendly_url_suffix` の値を付けた URL を curl する。

| # | 環境・状態 | 操作 | 期待する結果 |
| --- | --- | --- | --- |
| R1 | A・待ち・`exists` | `migrate` | main と同じ出力（`.htaccess` の行は無い）。終了コード 0。`.htaccess` の `sha256sum` が前と同じ |
| R2 | A・待ち・`missing` | `migrate` | 標準エラーに Q4 の案内の文。終了コード 0。`.htaccess` はできず、`sample.htaccess` は残る |
| R3 | A・待ち・`missing` | `migrate --base-url=/` | `Placed .htaccess from sample.htaccess (RewriteBase /)`。`.htaccess` の中身が `sample.htaccess` と同じ。フレンドリー URL のページが 200。そのあと `git restore sample.htaccess` |
| R4 | A・待ち・`no_rewrite` | `migrate --base-url=/` | `Added the rewrite rules to .htaccess (RewriteBase /)`。1 行目の `Options -Indexes` が残り、末尾に目印で囲んだ規則。ページが 200 |
| R5 | A・待ち・`exists`（`RewriteBase /` の目印つき） | `migrate --base-url=/other/` | `.htaccess already has the rewrite rules (not changed)`。`.htaccess` の `sha256sum` が前と同じ（D4） |
| R6 | A・待ちでない・`missing` | `migrate --base-url=/` | `Nothing to migrate.` に続けて `Placed ...`。終了コード 0。DB の `settings_version` は変わらない |
| R7 | A・待ちでない・`exists` | `migrate` | `Nothing to migrate.` だけ（main と同じ） |
| R8 | A・待ち | `migrate --base-url=http://x/`、`--base-url=/a/../b/`、`--base-url='/a b/'`、`--base-url=`、`--base-url=/a/ --base-url=/b/` | どれも使い方の文で終了コード 1。`settings_version` は `1.3.9` のまま、`.htaccess` も変わらない |
| R9 | A・待ち・`missing`・`sample.htaccess` も無い | `migrate --base-url=/` | 標準エラーに `sample.htaccess was not found` の文。終了コード 0。アップデートは済む（`settings_version` が `1.4.0`） |
| R10 | A・待ち・`no_rewrite`・`.htaccess` を `chmod 0444` | `migrate --base-url=/` | 標準エラーに `could not add the rewrite rules` の文。`.htaccess` は変わらない。終わったら `chmod 0644` |
| S1 | B・待ち・`missing` | `migrate --base-url=/sub/` | `Placed .htaccess from sample.htaccess (RewriteBase /sub)`。`grep RewriteBase $W/www/sub/.htaccess` が `RewriteBase /sub`。`http://127.0.0.54/sub/<alias><suffix>` が 200 |
| S2 | B・待ち・`missing` | `migrate` | 案内の文。`.htaccess` はできない。同じページが 404（`.htaccess` が要る理由の確かめ） |
| S3 | B・待ち・`no_rewrite` | `migrate --base-url=sub` | `Added ... (RewriteBase /sub)`（`sub` を `/sub/` にそろえる）。ページが 200 |
| S4 | B・待ちでない・`missing` | `migrate --base-url=/sub/` | `Nothing to migrate.` に続けて `Placed ...`。ページが 200 |
| U1 | B・待ちでない・`missing` | `bash .github/scripts/build-release-zip.sh HEAD $W/branch.zip` → `system:upgrade --zip=$W/branch.zip --yes --base-url=/sub/`（zip は B のコンテナから見える場所に置く） | 差し替えのあとの `migrate` が `Nothing to migrate.` と `Placed ... (RewriteBase /sub)` を出す。終了コード 0 |
| U2 | B | `system:upgrade --help`、`system:upgrade --base-url='/a b/'` | 使い方に `--base-url`。後者は使い方で終了コード 1、取得も差し替えもしない |
| W1 | A・Web のアップデーター（今の経路） | 待ち・`missing` にして、`/install/` を開いてアップデーターを既定のまま最後まで進める | main と同じく `.htaccess` が置かれる（`RewriteBase /`）。結果の画面に警告が無い（`ensureHtaccess()` の出来事に `base_url` を足しても Web の表示は変わらない） |
| L1 | A・B | R3・S1 のあと `php evo.php log:search "Checked .htaccess" --limit=3` | 文脈に `result` と `base_url` がある |
| L2 | A・B | 表の操作のあと `docker logs <A>-app 2>&1`・`docker logs <B>-app 2>&1` | `PHP Warning`・`PHP Notice`・`PHP Deprecated` が新しく出ていない |

あわせて: PHPUnit（7.4・8.5）がすべて通る。変えた PHP のファイルが `php:7.4-cli` と `php:8.5-cli` の `php -l` で通る。lint（手順 6）が通る。配布 zip の大きさの差を PR に書く（手順 8）。

完了の条件: 上の表がすべて期待どおり。

## Idempotence and Recovery

- 実装の手順はどれも、やり直しても同じ結果になる（関数とテストを足すだけ）。
- 検証で作業ツリーの `sample.htaccess` が消えたら `git restore sample.htaccess`。作業ツリーの `.htaccess` は git の無視対象なので、ほかの状態を作るときは消して作り直してよい。
- `settings_version` を書き換えたまま止まったら、`migrate`（`--base-url` なしでよい）を流せば今の版に戻る。
- `chmod 0444` した `.htaccess` は `chmod 0644` で戻す。
- 環境の片付け: `EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> docker compose -f compose.yml -f .github/validation/compose.validation.yml down -v --rmi local`（B は `EVO_SITE_DIR=$W/www` も付ける）。`rm -rf $W`。作業ツリーの `temp/2353.sql` を消す。

## Artifacts and Notes

- Issue: #2353
- 親の流れ: CLI のアップデートの Issue の順 #2351 → #2352 → #2362（済み）→ #2353 → #2310 → #485 → #669
- ブランチ: `feat/2353-cli-base-url`（`gh issue develop` で Issue に紐づけ済み）。Q2 が (a) なら、段階 1 の PR をこのブランチから出し、#2353 を閉じる。Q2 で (b) を選んだら、段階 1 は紐づけないブランチ（例 `feat/2353-cli-htaccess-base-url`）から出し、最後の段をこのブランチから出す（紐づいたブランチの PR は、本文が `Refs` でもマージで Issue を閉じるため）
- 課題の記録: `assets/docs/core-issues.md` の「グローバル設定の「ベースURL」（base_url）が実行時に使われない」
- 関わるファイル: `manager/includes/cli/cli-helpers.php`・`manager/includes/cli/commands/migrate.php`・`manager/includes/cli/commands/system-upgrade.php`・`manager/includes/setup.class.inc.php`・`tests/Unit/UpgradeHelpersTest.php`・`manager/includes/cli/README.md`・`assets/docs/migrations.md`・`assets/docs/global-settings.md`・`.claude/skills/adaptive-validation-runner/references/environment.md`

## Interfaces and Dependencies

- 足す関数: `cli_base_url_value(string $value): ?string`（`cli-helpers.php`）
- 変える関数（引数を最後に足す。既定は今と同じ動き）: `upgrade_migrate_options($convertUtf8mb4, bool $convertInnodb, ?string $offsetTimezone = null, ?string $baseUrl = null): array`、`cli_migrate_rerun($convertUtf8mb4, bool $convertInnodb, ?string $offsetTimezone = null, ?string $baseUrl = null): string`、`upgrade_migrate_command($php, $evo, $convertUtf8mb4, bool $convertInnodb = false, ?string $baseUrl = null)`
- `cli_migrate_args()` の戻り値に `base_url`（`?string`）が増える
- `EvoSetup::ensureHtaccess()` の出来事の `data` に `base_url` が増える。引数と `result` は変えない（Web のインストーラーとアップデーターはそのまま）
- `EvoSetup::upgrade()` の `htaccess` のオプションは今の形のまま。CLI から `['base_url' => <そろえた値>, 'server_software' => '']` を渡す
- `EvoHtaccess`（`state()`・`ensure()`）は変えない
- 外部への依存は増えない。DB の構造・設定・`config.inc.php` の形も変えない
