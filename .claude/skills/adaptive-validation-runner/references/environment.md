# 検証環境（Docker）

改修した作業ツリーをそのままマウントして動かす、使い捨ての検証環境。
`compose.yml` に `.github/validation/compose.validation.yml` を重ね、プロジェクト名 `${EVO_VALIDATE_NAME:-evo-validate}` で起動する。
ほかの案件や既存の開発環境（プロジェクト名・コンテナ名・ボリューム）とは分けてある。
複数のセッションが並走するときは、セッションごとに名前と公開先のアドレスを変える（「並走するとき」を参照）。

## 構成

| サービス | コンテナ名 | 公開ポート | 備考 |
| --- | --- | --- | --- |
| app | `<名前>-app` | `<アドレス>:80` → 8080 | php:8.4-apache（標準の版。ほかの版は「ほかの PHP の版で検証するとき」）。作業ツリーを `/var/www/html` にマウント |
| db | `<名前>-db` | なし | mariadb:11（DB `evodb`、ユーザー `user` / `password`。ほかの版は「DB の版を変える」） |
| mailpit | `<名前>-mailpit` | `<アドレス>:8025` → 8025 | app の mail() は msmtp 経由で mailpit へ届く |

`<アドレス>` は `EVO_BIND_IP`（既定 `127.0.0.1`）。既定の管理者パスワードを使うため、公開先はループバックアドレスに限定している。同じネットワーク上のほかの端末からはつながらない。
WSL2 では、`127.0.0.1` に公開したものは Windows 側のブラウザから `localhost` で開ける（localhostForwarding）。`127.0.0.2` などは WSL の中（Playwright・curl）からだけ開ける。
HTTP のポートは `EVO_HTTP_PORT`（既定 80）、mailpit のポートは `EVO_MAILPIT_PORT` で変えられる。80 以外にしたときは、URL にポートを付けて開く（例：`http://127.0.0.2:8181/manager/`）。80 番以外では、新規インストールでサイトのURL（`fixed_site_url`）にポート込みの URL が入る（`assets/docs/site-url.md`）。並走時は、ポートより `EVO_BIND_IP` で分けるほうが URL が変わらず扱いやすい。
`<名前>` は `EVO_VALIDATE_NAME`（既定 `evo-validate`）。ボリューム・ネットワーク・ビルドしたイメージにも compose がこの名前を付ける。
ほかの案件のコンテナを止めてよいかは、ユーザーに確認する。

## 並走するとき

コンテナ名は固定の規則で決まるため、同じ名前のまま別の作業ツリーから `up` すると、相手のコンテナを自分の作業ツリーをマウントする形で作り直してしまう。
`down -v` も相手の環境と DB を消す。並走中のほかのセッションがあり得るときは、起動する前に次を確かめる。

```bash
# 同じ名前の環境が無いか（compose のプロジェクト名で完全一致。3 列目がコンテナを作った作業ツリー）
docker ps -a --filter label=com.docker.compose.project=evo-validate-fix500 \
  --format '{{.Names}}\t{{.Status}}\t{{.Label "com.docker.compose.project.working_dir"}}'
```

- 何も出ないか、出ても 3 列目が自分の作業ツリーなら、そのまま使ってよい
- ほかの作業ツリーのものが出たら、それは別のセッションの環境。止めたり消したりせず、名前とアドレスを変えて起動する
- 使うアドレスとポートが空いているかも、`docker ps --format '{{.Names}}\t{{.Ports}}'` で確かめる。止まっていた環境を起動し直すとき・コードを入れ替えるときも同じ（止まっている間に、別のセッションが同じポートを使い始めることがある）。応答が 200 でも、別の環境が答えていることがある。本人に URL を渡す前に、そのポートを公開しているコンテナが自分の名前のものかを見る。ポートを変えたら、サイトのURL（`fixed_site_url`）も新しいポートに直してキャッシュを消す

名前とアドレスは、作業ツリー名などから決める（例: `evo-validate-fix500` と `127.0.0.2`）。
ただし、人が Windows 側のブラウザで目視する環境は、`EVO_BIND_IP` を `127.0.0.1` のままにする（`127.0.0.2` などは WSL の中からしか開けない）。80 番が埋まっていれば `EVO_HTTP_PORT` でポートを変える（例: `127.0.0.1:8087`）。サイトの URL はインストールのときに固まるので、アドレスとポートはインストールの前に決める（あとで変えるときは環境を作り直す）。
`EVO_BIND_IP` で分けられるのは、相手も特定のアドレスで待ち受けているときだけ。ほかのコンテナが `0.0.0.0` で同じポート（80・8025 など）を使っていると、アドレスを変えても `port is already allocated` で起動に失敗する。起動の前に `docker ps --format '{{.Names}} {{.Ports}}'` で `0.0.0.0:80`・`0.0.0.0:8025` が無いかを見て、あれば `EVO_HTTP_PORT`・`EVO_MAILPIT_PORT` も変える（例: `EVO_MAILPIT_PORT=18025`）。
AI のエージェントではシェルの状態がコマンドごとに引き継がれないことが多いため、`export` に頼らず、**docker compose と同梱スクリプトを実行するたびに、コマンドの先頭に付ける**。
付け忘れると既定の名前 `evo-validate` で動き、その名前の環境が別のセッションのものなら、作り直したり消したりしてしまう。

```bash
EVO_VALIDATE_NAME=evo-validate-fix500 EVO_BIND_IP=127.0.0.2 docker compose -f compose.yml \
  -f .github/validation/compose.validation.yml up -d --build
EVO_VALIDATE_NAME=evo-validate-fix500 EVO_BIND_IP=127.0.0.2 NODE_PATH=<work>/pw/node_modules \
  node .github/validation/setup-site.js --sample --editor
```

`docker exec` で直接コンテナを指定するときは、コンテナ名（`evo-validate-fix500-app` など）をそのまま書く。

アドレスが使われていないかは `ss -ltn | grep -E '(127\.0\.0\.2|0\.0\.0\.0|\*|\[::\]):(80|8025)\b'` で確かめる（何も出なければ空いている）。
`0.0.0.0:80` で待ち受けているもの（`compose.yml` だけで起動した開発環境など）があると、どのアドレスでも 80 番は使えない。

## 起動からスモークテストまで

リポジトリ（作業ツリー）のルートで実行する。`<work>` は作業用ディレクトリ（リポジトリの外）。

```bash
# 1. 起動
#    プロジェクト名は compose.validation.yml の name（EVO_VALIDATE_NAME）で決まるので -p は付けない
docker compose -f compose.yml \
  -f .github/validation/compose.validation.yml up -d --build

# 2. Playwright（リポジトリには入れない。<版> は .github/validation/ci-setup.sh の playwright_version と同じにする）
mkdir -p <work>/pw && cd <work>/pw && npm init -y && npm install playwright@<版> && npx playwright install chromium
cd -   # リポジトリのルートへ戻る

# 3. インストールと初期設定（サンプルサイトと権限の弱いユーザー付き）
#    DB が空なのに manager/includes/config.inc.php が残っていると止まる。検証用に作られたものなら --reinstall を付ける
NODE_PATH=<work>/pw/node_modules node .github/validation/setup-site.js --sample --editor

# 4. スモークテスト
NODE_PATH=<work>/pw/node_modules node .github/validation/smoke.js
```

ログイン情報（既定。`EVO_ADMIN_USER` / `EVO_ADMIN_PASSWORD` で変えられる）:

- 管理画面: `http://localhost/manager/`（`EVO_BIND_IP` を変えたときは `http://<アドレス>/manager/`）。curl で開くときは `-H 'Accept-Language: ja'` を付ける（無いと本文なしの 404 になる。ブラウザと同梱のスクリプトは送るので要らない）
- 管理者: `admin` / `Passw0rd!2026`（ロール2 ウェブマスター）
- 権限の弱いユーザー（`--editor`）: `editor` / 管理者と同じパスワード（ロール3 投稿担当者、`save_role` なし）
- mailpit: `http://localhost:8025/`（`EVO_BIND_IP` を変えたときは `http://<アドレス>:8025/`。API は `/api/v1/messages`）

## 設定を変えて確かめる

システム設定は DB を直接書き換え、キャッシュを作り直す（`docker exec -w /var/www/html <名前>-app php evo.php cache:clear`、または管理画面の「サイトをリフレッシュ」。`lib.js` の `sql()` と `refreshCache()`）。

```bash
docker exec <名前>-db mariadb -uuser -ppassword evodb -e \
  "REPLACE INTO modx_system_settings (setting_name,setting_value) VALUES ('email_method','smtp'),('smtp_host','mailpit'),('smtp_port','1025'),('smtp_auth','0'),('smtp_secure','')"
```

| 確かめたいこと | 設定 |
| --- | --- |
| SMTP 送信（アップデートしたサイトに多い） | 上の `email_method=smtp` 一式 |
| mail() 送信（クリーンインストールの既定） | `email_method=mail`、または行を消す |
| ドキュメントグループによる権限 | `use_udperms=1`、`udperms_allowroot=0` |
| PHP と DB のタイムゾーンのずれ | `SET GLOBAL time_zone='+13:00'`（root で実行。PHP は Asia/Tokyo）。終わったら `'SYSTEM'` に戻す |
| 編集ロック | `modx_active_users` に別ユーザーの行（`action='27'`、`id=<リソース>`、`lasthit=UNIX_TIMESTAMP()`）を入れる |

DB の `time_zone` は `+14:00` を受け付けない（MariaDB の上限は `+13:00`）。

## 既知の落とし穴

- **80 番以外のポートでは、サイトのURLにポートが要る**: サイトのURL（`fixed_site_url` / `.env` の `SITE_URL`）が無いと、アプリはポートを含まない `SERVER_NAME` で URL を組み立てる（`get_host_name()`）。
  新規インストールでは自動で入るが、80 番で入れたサイトをポートを変えて開き直すと、リダイレクト先が元のホストになる。システム設定か `.env` でポート込みの URL にする。
  ユーザーに目視してもらう環境を 80 番以外のポートで渡すときは、サイトのURLを空にしない（空にすると、ログイン後に 80 番の別の環境へ飛ぶ）。渡す前に、curl でログインして応答の `Location` がそのポートのままかを確かめる。
  HTML エクスポートなど、コンテナの中からサイトの URL で自サイトを取りに行く処理は、ホストのポートが 80 以外だと失敗する（コンテナが待ち受けるのは 80 と 8080 だけ）。確かめるときは 80 番の環境か、CLI の `php evo.php export:site` を使う
- **入れ直しても `temp/cache/` は残る**: `down -v` は DB だけを消す。インストール中は `basicConfig.php` の `$fixed_site_url` を読まないので、入れ直しには支障はない
- **MySQL 公式イメージが取得できない**: Docker Engine 29 系では `failed to register layer: openat dev/ptmx: no such file or directory` で失敗する。
  MySQL 公式イメージ（8.3 / 8.4 とも）は Oracle Linux が土台で、最初のレイヤーにキャラクタデバイス `dev/ptmx`（5,2）を含む。
  ptmx のデバイスファイルを普通に開くと、カーネルは同じディレクトリの `pts`（devpts）を探して端末を割り当てようとし、見つからなければ ENOENT を返す。
  Docker が展開時に、作ったデバイスファイルを開き直しているためと見られる（`docker import` で、置き場所に関係なく 5,2 のデバイスだけが失敗し、`dev/null` などほかのデバイスや FIFO は成功することを確かめた）。
  MariaDB 公式イメージは Ubuntu が土台で、このデバイスを含まないため問題ない。
  `mysql:5.7`・`mysql:8.0` は、Docker Engine 29.8.1 で取得でき、検証環境（「DB の版を変える」）も動いた
- **Chromium が `libnss3.so: cannot open shared object file` で起動しない**: ホストに Chromium の動作に要る OS のライブラリが無い。ヘッドレスでも同じで、`npx playwright install chromium` はブラウザ本体しか入れない。
  `<work>/pw` で `sudo env "PATH=$PATH" npx playwright install-deps chromium` を一度実行する（apt でホストに入れる）。`env "PATH=$PATH"` が無いと、sudo が PATH を初期化し、ユーザーの環境に入れた `npx` が見つからない（`sudo: 'npx': command not found`）。
  sudo はユーザーが実行する。Playwright のイメージの中で動かして避ける方法は、`lib.js` の `docker exec` のために `docker.sock` を渡すことになる（ホストの Docker を何でも操作できる）ので使わない
- **利用者に目視で渡している環境で、速さを測らない**: 利用者の操作（エクスポートの開始やキャッシュの削除など）と重なると、所要時間が倍近くぶれる。速さを比べるときは、利用者に操作を控えてもらうか別の環境を立て、同じ条件（`cache:clear` のあと全件など）で交互に測ってから判断する
- **利用者の目視のために別の PR の修正を重ねるときは、作業ブランチに重ねない**: `git merge --no-commit` で作業ブランチに一時的に重ねると、その間は修正をコミットできず（マージのコミットになる）、外す・重ねるを繰り返すことになる。確認用のブランチ（例: `check/<名前>`）を作業ブランチから切って重ね、環境はそのブランチで動かす。作業ブランチの修正は、確認用のブランチに取り込み直して見せる
- **インストール直後は `settings_version` が `0` のまま**: システム設定（`a=17`）を一度保存すると現在の版に更新される。`settings_version` は「システム設定を保存した版、またはアップデーターで上げた版」（アップデーターは更新のときに現在の版へ上げる）で、`0` か空のあいだは、ログインすると管理画面がシステム設定へ案内する（設定画面の案内文もこのときだけ出る）。`0` か空は、アップデート待ちの判定では違いとして扱わない。公開側（503）と管理画面の入口（アップデーターへ送る）の判定は `EvoMigrator::updatePending()` の 1 つだけで、未適用のマイグレーションがあるか、`settings_version`（`0`・空を除く）が本体のバージョンと違えば待ちになる（`assets/docs/migrations.md` の「アップデート待ちの判定」）。新規インストール直後も、アップデーターか `php evo.php migrate` で上げた直後も、設定を保存しなくても公開側は 200 になる。DB を別の版の状態に戻したとき（古い版のフィクスチャの load、版の違うスナップショットの復元）は、待ちになる。`setup-site.js` は保存まで済ませる
- **`setup-site.js` は `php evo.php install` で入れる**: 管理者の値は `lib.js` の既定（パスワードは `docker exec -e EVO_ADMIN_PASSWORD` に名前だけを渡し、値は環境から）、DB の値は app コンテナの環境変数（`DB_HOST` など）、サイトの URL は検証環境のアドレス、`--base-url=/`（`.htaccess` を置く）。`--web` を付けると Web のインストーラー（`install/`）を Playwright で通す（Web のインストーラーを確かめるとき、Web の結果と比べるとき）。`php evo.php install` が無い版（古い版を比べるために入れるとき）では、黙って Web に切り替えず、`--web` を付けるよう案内して止まる
- **Web のインストーラーには `install/install-config.php` が要る**: `setup-site.js --web` は一時的に置き、終わったら消す（CLI のときは置かない）
- **インストール直後の状態を比べるときは `setup-site.js --no-settings`**: インストール（CLI か `--web`）のあと、システム設定の保存（`settings_version` などが変わる）・`--editor`・公開側の確かめをせずに終える。インストール済みのサイトでは止まり（終了コード 1）、`--editor` と一緒には使えない。行の中身は `upgrade-fixture.js data-snapshot`（`upgrade-fixtures.md`）で書き出す
- **インストールすると作業ツリーに `manager/includes/config.inc.php` ができる**（git の無視対象）。`down -v` で DB だけ消すと、設定ファイルだけが残ってサイトが 500 になる。`setup-site.js` は DB のテーブルでインストール済みかを判定し、この状態なら止まる。開発者自身の設定ファイルを消さないよう、`--reinstall` を付けたときだけ退避（`config.inc.php.bak-<時刻>`）して入れ直す
- **インストーラーも `php evo.php install --base-url` も、システム設定の保存も CLI の `migrate --base-url` も、`sample.htaccess` を `.htaccess` に名前を変える**（`EvoHtaccess::ensure()`。フレンドリーURLのため）。作業ツリーに削除差分が残る。`setup-site.js` を通さずに CLI で置いたときは書き戻されないので、`git restore sample.htaccess` で戻す。`setup-site.js` は開始時（インストーラーより前）に中身と `git status --porcelain -- sample.htaccess` の値を控え、終わり（失敗したときも）に書き戻して、`git status` の値が開始時と同じか確かめる（違えば失敗にする。開始時に手元の変更があっても、それは残る）。対象の作業ツリー（`config.inc.php` の確認も同じ）は、カレントやスクリプトの場所でなく、app コンテナが `/var/www/html` にマウントしている場所（`docker inspect`）から決めるので、どのディレクトリのスクリプトをどこから動かしてもよい。コンテナが立っていなければ止まる。開始時に `sample.htaccess` が無ければ書き戻さず、`git restore` で戻す手を添えて警告する。書き戻しや確認の失敗が、インストールなど元のエラーを隠すことはない（元のエラーを投げ、書き戻し側は別に出す）。`git checkout` で戻すと作業中の未コミットの変更が失われるため使わない。`.htaccess` は git の無視対象
- **キャッシュは `php evo.php cache:clear` か「サイトをリフレッシュ」（`a=26`）で作り直す**: どちらもその場で作り直す。`temp/cache/*.php` を直接消しても、`siteCache.idx.php`（プラグインのイベント表）が無ければ次のアクセスで作り直す（#501 より前の版は作り直さず、FMP などのプラグインが動かなくなる。表側は 200 のままなので気づきにくい）
- **ブランチを切り替えた直後は古いコードが動くことがある**: OPcache は `revalidate_freq=2`。切り替えてから数秒待ってから確かめる
- **管理画面は `Accept-Language` が無いと 404**: curl でも Playwright でも付ける（`lib.js` の `newPage()` は付けている）
- **検証を並べて流すと、画面の JS が読み込まれずに失敗することがある**: 同じホストでほかのコンテナが起動・停止すると、Chromium が読み込み中の通信を打ち切る（`net::ERR_NETWORK_CHANGED`）。`EvoShell is not defined` のような失敗になり、画面の不具合に見える。`smoke.js` は、失敗したときに打ち切りがあったことを `[warn]` で出す。出ていたら、ほかのコンテナの起動・停止が無いときに、環境を入れ直して流し直す
- **`networkidle` で待たない**: 本文を読まない `fetch`（リソースの編集画面がツリーの開閉を保存する通信など）は、Playwright の上では終わった扱いにならず、`networkidle` を待つといつも 30 秒の時間切れになる。`lib.js` の `waitForIdle(page)`（応答が届いたら終わりと数える。待ちきれなければ残りの URL を出して `false` を返す）か、`waitForURL`・`waitForSelector` で待つ。時間切れを `.catch(() => {})` で握りつぶさない
- **セーフモードのログイン画面の見分け方**: `manager/media/style/common/login.tpl` はテーマの `style.css` を読み込まない。`.loginLicense` は両方にあるので目印にならない（`lib.js` の `isSafeModeLogin()`）
- **jAlert / jConfirm は `<dialog>`**: `dialog.evo-dialog[open]` の `.evo-dialog-ok` / `.evo-dialog-cancel` を押す（`lib.js` の `clickAlertOk()`）。本文は `.evo-dialog-message`。ダイアログが出たかは、この要素で判定する。応答の本文に `alert(` があるかでは判定しない（ツリーなどの共通の JS にも含まれるので、出ていなくても当たる）
- **シェルの断片かどうかは応答ヘッダーで見る**: shell.js は `X-Evo-Pane: 1` の有無だけで、断片として差し込むかを決める。fetch の応答を記録して確かめる（`lib.js` の `watchFetch()`）
- **フォームの欄は `form.elements.<名前>` で取らない**: フォームに `name="elements"` の欄（テンプレート変数の編集画面の選択肢の欄）があると、`form.elements` がその欄を指し、ほかの欄を取れない。`form.querySelector('[name="disabled"]')` のように名前で探す
- **2 枚目以降のタブの中身は、タブを押してから測る**: 編集画面を開いた直後は、最初のタブ以外の中身は表示されていない。`isVisible()` は false になり、`getBoundingClientRect()` も 0 を返す。DOM の中身（文言・属性）は表示に関係なく取れる

## 後片付け

```bash
# コンテナ・ボリューム・ネットワーク・ビルドしたイメージを消す（ベースイメージは残す）
# 名前を変えて起動したときは、起動時と同じ EVO_VALIDATE_NAME をコマンドの先頭に付ける。消す前に「並走するとき」の確認で、自分の作業ツリーの環境かを確かめる
docker compose -f compose.yml \
  -f .github/validation/compose.validation.yml down -v --rmi local

# 作業ツリーに残ったものを確かめる（manager/includes/config.inc.php と .htaccess は無視対象で、表示されない。sample.htaccess は setup-site.js が書き戻すので、開始時に存在していれば差分に出ない）
git status --short
```

- 検証用のインストールで作られた `manager/includes/config.inc.php`（と `--reinstall` の退避ファイル）は、`down -v` と一緒に消す。残すと、次に起動したとき空の DB に対して動いてしまう。開発者自身の設定ファイルを使っている作業ツリーでは消さない

- 確認のために止めたほかのコンテナは、ユーザーの指示に従って戻すか止めたままにする
- 作業用ディレクトリ（Playwright・確認スクリプト）は、リポジトリの外なので PR には入らない。不要なら消す
- ユーザーが目視で確かめたい場合は、`down` せずにログイン情報と URL を伝える

## DB の版を変える

標準は mariadb:11。DB の版の互換に関わる変更（SQL の書き方・索引・文字セット・マイグレーション）や、アップデートの通し確認では、動作要件（`README.md`）の下限の MySQL 5.7 でも確かめる。MySQL 9.x は `mysql:9.7`（LTS）で確かめる（注意点は `assets/docs/testing.md` の「検証環境」）。古い MariaDB（`mariadb:10.4` など）も同じ手順で使える。`EVO_DB_IMAGE` に公式イメージを渡し、ボリュームごと作り直す。

```bash
# down のときも、起動時と同じ EVO_VALIDATE_NAME を付ける
EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> docker compose -f compose.yml \
  -f .github/validation/compose.validation.yml down -v
rm -f manager/includes/config.inc.php   # 開発者自身の設定ファイルを使っている作業ツリーでは消さない
EVO_DB_IMAGE=mysql:5.7 EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> docker compose -f compose.yml \
  -f .github/validation/compose.validation.yml up -d --build
EVO_VALIDATE_NAME=<名前> EVO_BIND_IP=<アドレス> NODE_PATH=<work>/pw/node_modules \
  node .github/validation/setup-site.js --sample --editor
```

- `down -v` に加えて `config.inc.php` を消すのは、残すと空の DB に対してサイトが動いてしまい、`setup-site.js` が止まるため
- DB の環境変数は、MariaDB のイメージが読む `MARIADB_*` と MySQL のイメージが読む `MYSQL_*` を、`compose.validation.yml` が同じ値で並べて渡す。イメージを変えるだけでよい
- 同梱のスクリプト（`lib.js` の `sql()`、`upgrade-fixture.js`）が使うクライアントのコマンドは、`lib.js` の `dbClient()` が DB コンテナを見て決める（`mariadb` が無ければ `mysql`）。DB を直接叩くときも、MySQL のイメージでは `mariadb` の代わりに `mysql` を使う（`docker exec <名前>-db mysql -uuser -ppassword evodb -e "…"`）
- MySQL 5.7 は最初の起動で DB の初期化に 1 分ほどかかる。`setup-site.js` はつながるまで待つ（2 分まで）
- MySQL の公式イメージは、Docker Engine 29 系では取得できないことがある（「既知の落とし穴」）。取れなかったときは、MySQL で確かめられない部分と理由を検証の記録に書く

## ほかの PHP の版で検証するとき

標準の版（`manager/docker/Dockerfile` の `FROM`）以外で確かめるときは、Dockerfile を作業用ディレクトリ（リポジトリの外）へコピーし、`FROM` だけ変えてビルドする。関数単体の確認なら、公式イメージ（`php:<版>-cli`）で足りる。ただし `php:8.6-cli` は mbstring を含まないので、`mb_*` を使う確認と PHPUnit は、下の手順でビルドしたイメージで行う。

```bash
sed '1s/.*/FROM php:8.5-apache/' manager/docker/Dockerfile > <work>/Dockerfile.8.5
docker build -t <イメージ名> -f <work>/Dockerfile.8.5 .   # リポジトリのルートで実行する（COPY の基準）
docker run --rm --entrypoint php <イメージ名> -m          # 拡張がそろっているか
```

検証環境（compose）をその版で立てるときは、Dockerfile を作業ツリーの `temp/`（git の管理の外）に作り、そのパスを `EVO_DOCKERFILE` に渡す（`EVO_DOCKERFILE=temp/Dockerfile.8.5 docker compose -f compose.yml -f .github/validation/compose.validation.yml up -d --build`）。ビルドの基準（リポジトリのルート）の外に置くと、新しい Docker Compose はビルドの途中で読み込みの許可を求めて止まる（`additional privileges requested: pass "--allow=fs.read=…"`）。

夜間の CI（`.github/workflows/nightly-validation.yml`）は、同じ仕組みで、下限（PHP 7.4・MySQL 5.7）と上限（PHP 8.6）、MySQL 9.7 LTS を確かめる。ビルド引数のユーザー ID・グループ ID は `EVO_UID`・`EVO_GID`、マウントするディレクトリは `EVO_SITE_DIR`（配布 zip を展開した場所など）で変えられる（`.github/validation/compose.validation.yml` の冒頭）。

- **PHP 8.5 以降**: OPcache は PHP 本体に組み込まれ、`docker-php-ext-install opcache` は失敗する（`cp: cannot stat 'modules/*'`）。Dockerfile は OPcache が読み込まれていないときだけビルドするので、`FROM` を変えるだけで通る
- **PHP 7.4（`php:7.4-apache`、Debian 11）**: apt のリポジトリがアーカイブへ移り、`deb.debian.org` のままでは `apt-get install` が 404 で止まる。コピーした Dockerfile の `FROM` の直後に、取得先をアーカイブへ向ける行を足す

  ```dockerfile
  RUN sed -i 's|deb.debian.org|archive.debian.org|' /etc/apt/sources.list
  ```
- **PHP 7.4 で流すたびに揺れるもの**: 違いが出たら、流し直して揺れかを確かめてから不具合と判断する。
  - ログインのたびに bcrypt のハッシュが書き換わる（fixture の cost と既定の cost の違いによると推定。未確認）
  - zip の md5
  - 同じ優先順位のプラグインの出力の順
  - シナリオ前の DB の復元と、開いたままのページの `session_keepalive.php` が重なると出る error

## 1.2 系（保守ブランチ・リリースタグ）で検証するとき

1.2 系の作業ツリーには、検証の道具（`.github/validation/`）もこのスキルも含まれていない。main の `.github/validation/` と `.claude/skills/adaptive-validation-runner/scripts/smoke-1.2.js` を、同じ相対パスのまま作業用ディレクトリ（リポジトリの外）へ取り出し、1.2 系の作業ツリーのルートで実行する（`git show origin/main:<path> > <work>/<path>` で 1 ファイルずつ取り出す。`git archive` は `.github/`・`.claude/` が export-ignore のため空になる）。`smoke-1.2.js` は `../../../../.github/validation/lib` を読むので、`<work>` の下の配置を変えない。

```bash
docker compose -f compose.yml -f <work>/.github/validation/compose.validation.yml up -d --build
NODE_PATH=<work>/pw/node_modules node <work>/.github/validation/setup-site.js --web --sample --editor
NODE_PATH=<work>/pw/node_modules node <work>/.claude/skills/adaptive-validation-runner/scripts/smoke-1.2.js
```

1.2 系には `php evo.php install` が無いので、`setup-site.js` には `--web` を付ける（Web のインストーラーで入れる）。

- **管理画面はフレームセット**: ログイン後は `frame[name="main"]` などのフレームセットで、シェル（`#mainPane`）は無い。`lib.js` の `login()` はどちらでも通る。`smoke.js` と `shellState()` はシェル前提なので使えず、代わりに `smoke-1.2.js` を使う
- **バージョンを切り替えたら、システム設定を保存し直す**（1.2 系のコードの話。main は上の項のとおり `settings_version` で止めない）: DB の `settings_version` とコードの版が食い違うと、表側がメンテナンス画面（503）になる。修正前（1.2.xJ のタグ）と修正後を行き来するたびに、`setup-site.js`（インストール済みなら設定の保存だけ行う）を流し直す
- **auth_token は表側の入口でだけ効く**: 1.2 系では `token_auth()` が `getSettings()` から呼ばれるため、`/manager/?auth_token=` ではログインにならない。`/?auth_token=` で確かめる
- **手で組み立てた POST は 403 になる**: 管理画面の POST には CSRF トークン（`csrf_token`、または `X-CSRF-Token` ヘッダー）が要る。画面のフォームから送るか、別の画面のフォームにある `input[name="csrf_token"]` の値を付けて送る
- **メッセージ画面（a=10）は表示できない**: 1.2.1J 以前は `$pager` の未初期化の警告で止まる（main では直っている）。メッセージの送信・削除は、画面を経由せずに `a=66` / `a=65` へ送って確かめる
- **スモークテストの既知差**: 1.2 系（1.2.1J・1.2.2J とも）では、パスワード再設定メールが ISO-2022-JP で届き、再設定リンクが a=28 へ進まない。`smoke-1.2.js` ではこの 2 件を合否判定から外し、参考（`(参考)` 行）として表示する。回帰判定には使わない
- **配布 ZIP**: 1.2 系の `release.yml` は rsync で除外しながら zip にする方式（main の `git archive` とは違う）。手元で再現するときは、`git ls-files` の一覧をコピーしてから、同じ除外指定で rsync する
