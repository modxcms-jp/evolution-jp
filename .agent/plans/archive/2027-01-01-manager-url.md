# ExecPlan: 管理画面の URL を変えられるようにし、元の /manager/ を閉じる

## Purpose / Big Picture

システム設定の「管理画面の URL」か、サイトの `.env` の `MANAGER_URL_NAME` に `admin` と書くと、管理画面が `https://example.com/admin/` で開き、元の `/manager/` のログイン画面は 404 になる。どちらにも書かなければ、今までどおり `/manager/` で開く。

ログイン画面を狙う機械的なアクセスを減らすためのもの。ページのソースには `/manager/media/…`（CSS・JS・画像）が残るので、MODX で作ったサイトだと分からなくするものではない。

## Progress

- [x] (2026-12-31) 試作で、`index.php` の振り分けだけで成り立つことを確かめ、計画を書き直した
- [x] (2026-12-31) 段階 1: CSS・JS・画像の URL を、管理画面の URL に頼らない形にそろえた。52 画面で、読み込む素材が修正前後で一致した
- [x] (2026-12-31) 段階 2: システム設定と `.env` で URL を変え、元の入口を 404 にする

## Surprises & Discoveries

- `/admin/` のような実在しない URL は、今の `.htaccess` の規則で `index.php` に届く。`.htaccess` は変えなくてよい。
- `manager/` の画面のリンク（`index.php?a=…`）は相対パスなので、`/admin/` でもそのまま動く。壊れるのは `media/…` の相対パス。
- `.htaccess` は、`.png`・`.gif`・`.jpg`・`.ico` の URL を `index.php` に渡さない。`/admin/media/…` を `index.php` から転送する方法では、画像だけ 404 になる。
- `manager/` の中で直接開かれる PHP は、`index.php` のほかに 5 本ある: `processors/login.processor.php`・`session_keepalive.php`・`media/browser/evo/browser.php`・`media/browser/evo/api.php`・`processors/remove_installer.processor.php`。どれも `manager/includes/initialize.inc.php` を通るので、元の URL を閉じる判定は 1 か所で済む。
- 試作（ログインと 35 画面の巡回）では、上の 5 本のうち前の 4 本と `index.php` を振り分け、素材の URL を作る共通の関数を絶対パスにすると、残る 404 は素材 7 件（JS 5・CSS 1・`browser.js`）だけになった。元の入口はすべて 404、公開側のトップは 200。メニューの操作・保存・ログアウト・アップデートは試していない。
- `basicConfig.php` の作り直しは、予約の日時の列を読む。1.0 系の DB にはチャンクの `pub_date`・`unpub_date` が無く、アップデート待ちのサイトが 500 になった（自己レビューで見つけ、無い列を除いて直した）。

## Decision Log

- 2026-12-31 / 本人 / この計画で進める。設定は管理画面からも変えられるようにする（`.env` だけの案は採らない）。外部のプラグインには、転送せずに書き方を案内する。
- 2026-12-31 / AI / 決まる順は `fixed_site_url` と同じく、`.env`（またはサーバーの環境変数）の `MANAGER_URL_NAME`、システム設定の `manager_url_name`、どちらも無ければ `manager`。システム設定の値は `temp/cache/basicConfig.php` に書き出して、DB につなぐ前に読む。`.env` に `MANAGER_URL_NAME=manager` と書けば、システム設定の値によらず `/manager/` に戻るので、入れなくなっても DB を直さなくてよい。`define-path.php` はアップデートで上書きされるので使わない。
- 2026-12-31 / AI / 値は 1 段の名前（英小文字・数字・`-`・`_`）だけにする。`../` で始まる相対パス（トップへのリンク、キャプチャ）が、そのまま正しい場所を指すため。`assets`・`install`・`temp`・`api`・`content` と、実在するフォルダーの名前は使えない。
- 2026-12-31 / AI / 使えない値は、システム設定では保存を断る。`.env` に書いたときは `/manager/` で開き、管理画面の設定の確認（ダッシュボードの警告）で知らせる。
- 2026-12-31 / AI / CSS・JS・画像は `/manager/media/…` に固定する。画面の URL と素材の URL を別の定数にし、`MODX_MANAGER_URL` は画面の URL（変えた名前）、新しい `MODX_MANAGER_ASSET_URL` は素材の URL とする。代替案の転送は、画像が動かず、素材ごとに PHP が動くので採らない。
- 2026-12-31 / AI / `index.php` での振り分けは、条件付き GET（304）とページのキャッシュより前に置く。後ろだと、同じ URL で前に返した公開側の応答が 304 で使い回されうる。`.env` を読むのは、URL が「1 段の名前」か「1 段の名前 + 管理画面の入口」の形のときだけにし、ほかの公開側のページには読むファイルを足さない。
- 2026-12-31 / AI / 相対の `media/…` や `MODX_MANAGER_URL . 'media/…'` を書いている外部のプラグイン・モジュールは、URL を変えたサイトでだけ素材が読めなくなる。黙って転送せず、`MODX_MANAGER_ASSET_URL` を使うようリリースノートと文書で案内する。この書き方は、URL を変えないサイトには影響しない。
- 2026-12-31 / AI / 素材の関数（`manager_asset()` など）は `/manager/` から始まる URL を返す形に変えた。前置きを自分で付けている外部のコードは、URL を変えないサイトでも二重の URL になる。1.4 の管理画面は互換を保たない方針なので変え、`assets/docs/deprecations.md` とリリースノートで知らせる。

- 2026-12-31 / AI / `basicConfig.php` が消えたとき（FTP で `temp/cache/` を空にしたなど）は、次の要求で作り直す。作り直さないと、変えた URL が開かないまま、元の `/manager/` が開いたままになる。
- 2027-01-01 / AI / 名前を変えて保存するときは、フレンドリー URL が「いいえ」でも `.htaccess` の書き換えの規則を確かめる。規則が無いまま保存すると、新しい URL も元の URL も開かなくなるため。
- 2027-01-01 / AI / 名前を変えたサイトでは、ログインしていない人が下書きのプレビューの URL を開いても、ログイン画面へ転送せず 404 にする。転送先で、変えた URL が分かるため。
- 2026-12-31 / AI / `manager/.htaccess` のベーシック認証や接続元の制限は、変えた URL には効かない。設定の欄に注意を出す。正当な使い方もあるので、保存は断らない。

## Outcomes & Retrospective

2027-01-01 に段階 2 の PR #2645 を main へマージし、Issue #672 を閉じた。

段階 2 の受け入れ条件の結果（2027-01-01）:

- 設定なし・`admin` のどちらでも、回帰テストの全件を PHP 8.4 で流して通った。URL の変更の回帰テスト（`smoke-manager-url.js`）は PHP 7.4 でも通った
- `/admin/` から、画面のアップデート（取得・差し替え・DB の更新・インストーラーの削除）を最後まで行い、`/admin/` に戻った。リストアのあとも設定した名前が残る
- サブフォルダーのサイト（`/sub/admin/`）で、ログイン・移動・保存・元の入口の 404 を確かめた
- 304 とキャッシュの応答の速さは、変更の前後で測定のばらつきを超える差が無かった（各 1500 回を 3 往復）
- 確かめていないもの: nginx・IIS の実機、Firefox、https でのログイン状態の維持

## Context and Orientation

- `index.php`: 公開側の入口。`define-path.php` を読んだあと、API（`/api/v1/…`）を `api.php` へ渡し、条件付き GET、ページのキャッシュ、通常の処理の順に進む
- `manager/index.php`: 管理画面の入口。`a` の番号で画面を選ぶ。先頭の `include_once('../index.php')` は、今いるフォルダーからの相対パスなので、`index.php` から呼ぶときは `manager/` へ移ってから読む
- `manager/includes/initialize.inc.php`: `MODX_BASE_URL`・`MODX_MANAGER_URL` などを決める
- `manager/includes/helpers.php`: 素材の URL を作る関数（`manager_asset()`・`manager_style_image_path()`・`manager_style_image_file()`・`manager_theme_stylesheets()`）
- `manager/includes/remember_login.class.inc.php`: ログイン状態の維持の cookie。パスが `/manager/` に固定されている

素材のパスを書いているファイルは、`manager/` と同梱のプラグイン・モジュールで 67 本（`git grep` で数えた。DB やファイルを指すパスも含む）。

## Plan of Work

段階ごとに PR を 1 本にする。段階 1 は URL の書き方だけを変えるので、今の `/manager/` で見た目と動きが変わらないことを単独で確かめられる。段階 2 で設定・振り分け・404 をまとめて入れる。変えた URL だけを先に出しても、元の入口が開いたままでは目的を満たさないため。

## Concrete Steps

### 段階 1: 素材の URL をそろえる

1. `manager/includes/initialize.inc.php` に `MODX_MANAGER_ASSET_URL`（`MODX_BASE_URL . 'manager/'`）を足す。
2. `manager/includes/helpers.php` の素材の関数が、この定数から始まる URL を返すようにする。`MODX_MANAGER_URL . manager_asset(…)` のように前置きを付けている呼び出しから、前置きを外す。返り値をファイルのパスとして使っている呼び出し（`MODX_MANAGER_PATH . …`）が無いかも確かめる。
3. `media/…` を直接書いている所を直す: `manager/actions/`・`manager/frames/`・`manager/includes/`・`manager/media/`（`login.tpl`・JS を含む）、同梱の `docmanager`・`managermanager`・`qm`・`tinymce7`。
4. 相対の `media/`（`manager/` で始まらないもの）が新しく入ったら落ちる検査を、既存の lint かスモークに足す。
   - 期待: `node .github/validation/smoke.js` が全件 PASS。巡回で 4xx と JS のエラーが修正前から増えない

### 段階 2: URL を変え、元の入口を閉じる

1. `manager/includes/manager_url.inc.php`（新規）に、名前の決まりの確かめと、URL から入口のファイルを選ぶ処理を置く。単体テストを `tests/Unit/` に足す。
2. `index.php` の、API を `api.php` へ渡す所の隣（`basicConfig.php` を読んだあと、条件付き GET の前）で、入口に当たれば `manager/` の中のファイルを動かして終える。`/admin` は `/admin/` へ転送する。
3. `initialize.inc.php`: `MODX_MANAGER_URL` を設定した名前にする。設定があり、`SCRIPT_NAME` が `/manager/` の下なら 404 で終える（`assets/` の下から管理画面を起動する TinyMCE の一覧は対象外）。
4. ファイルピッカーの URL を直書きしている所（`mutate_content/functions.php`・`mutate_module.dynamic.php`・`user_form_rows.php`・`docmanager`・`qm`）と、`qm` の管理画面へのリンクを `MODX_MANAGER_URL` から作る。
5. ログイン状態の維持の cookie のパスを、設定した名前にする。名前を変えた直後は、ログインし直しになる。
6. インストーラー（`install/actions/install.php`）の戻り先と `remove_installer.processor.php` の送り先を、設定した名前にする。
7. システム設定に「管理画面の URL」の欄を足す（`assets/docs/global-settings.md`）。`cache_sync.class.php` で `basicConfig.php` に書き出す。保存すると URL が変わるので、保存後の戻り先は新しい URL にする。`.env` の値があるときは、そちらが使われることを欄に出す。`basicConfig.php` がまだ無いときに、どちらの URL でも入れなくなる状態を作らない。別のサイトのダンプを取り込んだときの扱いは、`fixed_site_url` にそろえる。
8. 設定した名前と同じ URL のリソースを保存したら警告する。使えない値は設定の確認で知らせる。
9. 利用者が DB に保存した素材の相対パス（モジュールのアイコンの `media/style/…` など）が、URL を変えたサイトでも読めるようにする。
10. 文書: `assets/docs/site-url.md` に、設定・戻し方・URL の書き換えが要ること（nginx では `.php` で終わる URL も `index.php` へ渡す設定）を書く。`architecture.md` に入口を足す。

## Validation and Acceptance

- 設定なし: 今の回帰テストが全件通り、`/manager/` の画面が変わらない
- `MANAGER_URL_NAME=admin`: `/admin/` でログイン・画面の移動・保存・ファイルの選択・画像のアップロード・ログアウト・リストア・アップデートができ、元の `/manager/` への要求が素材だけになる
- 同じ設定で、`/manager/` と、直接開く PHP 5 本が 404 になる
- サブフォルダーに置いたサイト（`/sub/admin/`）でも同じ
- 設定の場所は `.env` とシステム設定の両方で確かめる。両方にあれば `.env` が使われる
- システム設定で変えたあと、`.env` に `MANAGER_URL_NAME=manager` と書くと、すぐ `/manager/` で開ける
- スモーク全体を、`/admin/` でも流して通る
- PHP 7.4 と、今の対象の一番新しい版で動く
- 公開側: 304 とキャッシュの応答の速さを、変更の前後で測って比べる

## Idempotence and Recovery

段階 1 は動きを変えないので、単独で戻せる。段階 2 の設定で管理画面に入れなくなったときは、`.env` に `MANAGER_URL_NAME=manager` と書く。DB やキャッシュは触らない。

## Artifacts and Notes

- Issue: #672
- 段階 1: ブランチ `refactor/672-manager-asset-url`、PR #2630（マージ済み）
- 段階 2: ブランチ `feat/672-manager-url`、PR #2645（マージ済み）
- 前の計画 2 つ（URL の変更と、`/manager/` の廃止）は、この計画にまとめて消した

## Interfaces and Dependencies

- 外部のプラグイン・モジュール: `MODX_MANAGER_URL` は画面の URL、素材は `MODX_MANAGER_ASSET_URL`
- ウェブサーバー: 実在しない URL を `index.php` へ渡す設定（標準の `.htaccess`）
