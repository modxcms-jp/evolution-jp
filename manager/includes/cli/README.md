# EVO CLI

Evolution CMS JP Edition の最小 CLI。コマンドは `manager/includes/cli/commands/` に配置されます。

## 使い方

```bash
php evo.php help
php evo.php db:query "SELECT 1"
php evo.php db:query SELECT * FROM modx_site_content
php evo.php config:show
php evo.php config:show site_name
php evo.php cache:clear
php evo.php db:tables
php evo.php db:tables --pattern=site_%
php evo.php db:describe site_content
php evo.php db:count site_content
php evo.php db:count site_content --where=published=1
php evo.php db:export --output=/tmp/backup.sql
php evo.php db:export --tables=site_content,site_templates --output=/tmp/content.sql
php evo.php db:export --driver=php --output=/tmp/backup.sql
EVO_CLI_IMPORT=1 php evo.php db:import /tmp/backup.sql
php evo.php db:snapshot
php evo.php db:snapshot --max=20
php evo.php db:snapshot --driver=php
php evo.php export:site
php evo.php export:site --target=allow --ids=1,2,3 --site-url=http://localhost:8080/
php evo.php content:extract-datauri --dry-run
php evo.php content:extract-datauri --ids=1,2,3 --limit=50
php evo.php health:check
php evo.php config:check
php evo.php log:tail --lines=20
php evo.php log:search "インストーラー" --level=error --limit=10
php evo.php log:tail --level=min:error
php evo.php log:clear --before=2026-01-01
php evo.php log:clear --keep-days=90
php evo.php login:history --limit=20
php evo.php login:history --result=failure --ip=203.0.113.10 --json
php evo.php login:places --user=1
php evo.php api-token:list --user=1
php evo.php api-token:issue --user=1 --name=batch --days=90
php evo.php api-token:revoke --id=1
php evo.php revision:list 12
php evo.php revision:show 345
php evo.php revision:restore 345 --fields=pagetitle,content
php evo.php user:password admin
php evo.php element:body snippet --name=TopicPath --source=db
php evo.php tag:survey
php evo.php tag:survey --rule=condition-unpaired
php evo.php db:console
php evo.php make:command cache:clear
php evo.php install --admin-user=admin --admin-email=admin@example.com --base-url=/
php evo.php install --check --admin-user=admin --admin-email=admin@example.com
php evo.php install --help
php evo.php update:check
php evo.php system:upgrade --help
php evo.php migrate
php evo.php migrate --base-url=/sub/
php evo.php migrate:status
php evo.php make:migration add_example_column
```

注意: シェル展開が必要な記号（`*` など）を含む場合は引用符で囲むことを推奨します。
`db:count`・`db:describe`・`db:export --tables=` の表の名前は、接頭辞の付いた名前でも、接頭辞を除いた名前でも渡せます。このサイトの表（接頭辞の付いた表）のうち、渡した名前のとおりの表があればそれを、無ければ接頭辞を付けた名前の表を使います。どちらも無ければエラーで終わります。

コマンドの途中で SQL のエラーなど、処理を止めるエラー（`messageQuit()`）に当たると、中身を文字で標準エラーに出して終了コード 1 で終わります（標準出力には何も足しません）。1 行目が `Error: <メッセージ>` で、続けて分かる項目だけを `Context:`（どこで起きたか）・`Query:`（失敗した SQL）・`Last query:`・`PHP error:`・`File:`（ファイルが分からず行だけのときは `Line:`）・`Source:`・`Trace ID:` の行で出します。同じ内容はシステムログにも残り、`php evo.php log:search <Trace ID>` で探せます。

`db:tables --pattern=` は `LIKE` で評価されます。`db:count --where=` は生 SQL をそのまま渡すため、条件に空白がある場合は引用符で囲んでください。
`db:export` はデフォルトで `mysqldump` を使用します。`mysqldump` が利用できない環境では `--driver=php` で組み込みの PHP ダンパーに切り替えられます。`--output` なしで実行すると SQL が標準出力へ流れるため、必要に応じてリダイレクトしてください。標準出力へは書きながら流すので、途中で失敗したときは途中までの SQL が出たあと、終了コード 1 で終わります（`mysqldump` と同じ）。
`db:snapshot` は管理画面のバックアップ管理と同じ保存先へ SQL スナップショットを保存します。中身は管理画面のスナップショットと同じです（ログの表は構造だけ）。保存先はシステム設定の「ファイル」の「スナップショットの保存先」（`snapshot_path`。既定は `temp/backup/`、相対パスはサイトのフォルダから）です。サイトのフォルダの外を指しているときや、作れない・書き込めないときは、別の場所に切り替えずにエラーで終わります（`db:import` も、復元の前の控えを取れないので何もしません）。
- 名前は `YYYY-MM-DD-HHMMSS-<バージョン>.sql` の自動の名前になります。保存先のファイルは `YYYY-MM-DD-HHMMSS-<バージョン>.<乱数>.php` で、1 行目が `<?php __halt_compiler(); ?>`、2 行目からが SQL です（URL で開かれても内容が表示されない形式にするため。`assets/docs/backup.md` の「スナップショットのファイルの形」）。`db:import` にはそのまま渡せます。`mysql` コマンドに流すときは、1 行目を除きます（`tail -n +2 <ファイル> | mysql ...`）。`Backup written:` にはファイルのパスを表示します。
- 書き出すのは、設定したプレフィックスの付いた表だけです。トリガーとストアドルーチンは含めません（管理画面から復元できる形にするため）。
- `--max`（既定は 10）を超えた世代は、自動の名前のファイルだけを古い順に削除します。利用者が名前を付けたファイルは消さず、`--max` の数え方にも含めません（`pre-restore-` は別に新しい 3 件だけ残します）。古い世代を消したときは、1 件ごとに `Removed old backup: <ファイル名>` の行を表示します（保存先のファイルの名前）。
- 世代の上限は管理画面と共有です。`--max` に 10 より大きい値を指定しても、次に管理画面でスナップショットを作ったり復元したりすると、10 件に戻ります。
- 最後に `Backups in <保存先>: auto-named N/M, other K` の行で、自動の名前のファイルの数（N、M は `--max`）とそれ以外の数（K）を表示します。

`export:site` は管理画面の「HTML エクスポート」（a=83）と同じジョブ（状態ファイル `temp/export_job.json`）で、静的 HTML を出力先（`export_dir`、`temp/` の中）へ書き出します。
- 引数: `--target=all|allow|ignore`（既定 all）、`--ids=1,2,3`（allow / ignore のとき必須）、`--include-noncache`、`--replace-before=` / `--replace-after=`（書き出す中身の置換。既定は置換なし）、`--site-url=`（ページを取得する先のサイトの URL）、`--restart`。
- CLI ではサイトの URL が `http://localhost/` になるため、コンテナの中などで取得できないときは `--site-url=` で取得先を指定します。ページを取得する URL の先頭（サイトの URL）と丸ごと入れ替えるので、サイトがサブディレクトリにあるときは、そのパスまで含めて指定します（例: `http://localhost:8080/sub/`）。書き出す中身は変えません（中身を替えるのは `--replace-*`）。取得先はジョブの状態には保存しないので、この CLI を止めて画面から再開したときは、画面の側の取得先（設定のサイトの URL）が使われます。
- 画面のジョブが途中のときは、`--restart` が無ければ始めずに終了コード 1 で終わります。`--restart` を付けると前のジョブを捨てて始めます。始めるときは出力先を空にします。
- 進み具合は、処理が戻るたびに 100 件の区切りを越えていれば `n / 全体 (success, skipped, failed)` で表示します（表示される件数は 100 ちょうどには揃いません）。最後にも表示し、最後に所要時間と失敗の一覧（ID・ページタイトル・理由）を表示します。失敗が 1 件でもあるか、始められなかった・途中で止まったときは終了コード 1、すべて成功なら 0 です。
- ページの取得でのリダイレクトは、curl の有無や `open_basedir` に関わらず、書き出し側が同じサイト（scheme・host・port が同じ）の中だけ最大 3 回辿ります。同じホスト・既定のポートでの http から https への切り替えも辿ります。`--site-url` で取得先を置き換えているときは、設定のサイトの URL へのリダイレクト（Web リンクのフォルダなど）も同じサイトとして、先頭を取得先に読み替えて辿ります。それ以外の別のサイトへのリダイレクトは失敗（`HTTP 302 → another site`。転送先に合わせて `--site-url`（画面ではシステム設定のサイトの URL）を直す案内を添えます）で、合言葉のヘッダー（`X-Evo-Export-Token`）と Basic 認証の ID・パスワードは元のサイトへの要求にしか付けません。
- 取得するのは、取得先のサイト（`--site-url`、無ければ設定のサイトの URL）の http・https の URL だけです。サイトの外の URL は取得しません（失敗の詳細は `not fetched: the URL is outside the site`）。Web リンクのフォルダは、リンク先の URL が取得先のサイトの中のときだけページを取得し、外部の URL などのときはフォルダだけを作ります。未公開のフォルダもフォルダだけを作り（ページは取得せず、スキップとして数えます）、下の公開のページは通常どおり書き出します。
- サイトが非公開（公開ステータスがオフ）のときは、続きを進めるたびに期限 10 分の合言葉（ベアラートークン）を発行し、ページの取得に専用のヘッダー `X-Evo-Export-Token` で付けます（`DocumentParser` が照合し、非公開の門を通します。`Authorization: Bearer` も受け付けます）。ジョブが終わると取り消します。
- 取得先が Basic 認証（HTTP ベーシック認証）の場所のときは、ID とパスワードを次のどちらかで渡します。引数では受けません（プロセスの一覧やシェルの履歴に残るため）。
  - 端末（STDIN が対話）で動かす: 401 に当たったところで ID とパスワードを聞きます（パスワードは表示しません）。いちばん安全なので、手で動かすときはこれを使います。違っていれば聞き直し、3 回通らなければエラーで止まります。`stty` で表示を止められない環境（Windows など）では聞かずに止まります。
  - 環境変数 `EVO_EXPORT_BASIC_AUTH=ID:パスワード`: 端末の無い自動の実行（CI のシークレットなど）向けです。コマンドの行に値を書くと、シェルの履歴やプロセスの一覧に残るので書きません。Docker では、ホストで `read -rs` などで変数に入れて `export` してから、`docker compose exec -e EVO_EXPORT_BASIC_AUTH app php evo.php export:site`（`-e` には名前だけを書き、値はホストの環境から渡す）のように動かします。読んだあとは、コマンドの中で消します（子のプロセスへ渡しません）。通らなければ聞き直さずに止まります。
  - どちらも無いまま 401 に当たったとき、ID を空や「:」を含むものにしたときは、ジョブを中止して終了コード 1 で止まります。
  - ID とパスワードは、ジョブの状態のファイル・ログには書きません。画面（a=83）では、401 に当たるとダイアログで聞き、そのジョブの間だけ PHP のセッションに持ちます（終わる・中止する・新しく始めると消します。途中で画面を離れたあとにジョブが終わったときは、次にエクスポートの画面を開いたときに消します）。
  - 3 回通らずに止まったときは、401 になったページを失敗の一覧に出します（サイトの一部だけ別の ID の場所があるときなどに、原因のページが分かるように）。
- 1 回の処理の持ち時間は 10 秒です（管理画面から進めるときは、進み具合を細かく更新するため 3 秒）。
- 同時に取得する 1 まとまりには 10 秒の締め切りがあります。過ぎると送り直しとリダイレクトの追跡を打ち切り、結果の無い件は通信の失敗にします（通信の失敗は、本文の途中の切断も含めて最大 2 回送り直します）。
- 開始は操作ログ（manager_log）に `HTML export: start (CLI)`（ユーザー名 `CLI`）として残ります。`OnExportPreExec` / `OnExportExec` は画面と同じく呼ばれます。
- ほかが処理中（画面のタブで進めているなど）で続きを進められないときは、1 秒おいて送り直します。
- 画面のタブで進めている間に `--restart` で始めると、画面のジョブは止まり、CLI のジョブが最初から進みます。
  - 始める側は、開始待ちの印 `temp/export_job.takeover.<ランダムな値>` を書いて待ちます。待つのは最大で、1 回の処理の持ち時間（10 秒）+ 1 まとまりの締め切り（10 秒）+ 3 秒です（PHP の制限時間の半分を超えない）。
  - 処理中の側は、同時に取得する 1 まとまり（最大 4 件）ごとに印を見て、印があれば処理の切れ目で譲ります。
  - 印の期限は、ファイルの更新時刻で決めます。始める側が途中で落ちて印が残っても、期限を過ぎたものは無視して消します。
  - 画面は、別の場所でやり直された旨を出して、今の状態の表示に切り替わります。
- CLI の処理中に画面から「最初からやり直す」を押したときも同じで、CLI は譲ります。CLI は自分が始めたジョブだけを進め、別のジョブに替わったと分かったら終了コード 1 で止まります。

`health:check` はシステム要件と主要設定の簡易健全性チェックを表示します。`Database migrations`（未適用のマイグレーション）と `Database upgraded to this version`（DB の `settings_version` と本体のバージョンの違い）のどちらかが `FAIL` なら、サイトはアップデート待ちです。`install/` が残っていると `[INFO] Install directory` を表示します（終了コードは 0 のまま。ページの URL とぶつかりうるため、不要なら消してください。アップデート待ちのあいだは表示しません）。

`config:check` は、ダッシュボードに出る設定の警告を、サイトの管理画面の言語で一覧にします。警告があれば終了コード 1、無ければ 0 です。

- ログイン中の利用者の権限で出し分ける警告も、すべて出します。「次からこの警告を表示しない」で消した警告は出しません
- Web サーバーの種類で結果が変わる `.env` の確認は飛ばし、`[SKIP]` と出します
- 書き込めるかの確認は、CLI を動かしたユーザーで行います。ウェブサーバーと違うユーザーで動かすと、ダッシュボードと結果が違うことがあります
- `config.inc.php` に書き込めるときは、ダッシュボードと同じく読み取り専用に変えてから確かめます

`install` は、新規インストールをブラウザーなしで行います。Web のインストーラー（`install/`）と同じ確かめ（`EvoInstallPreflight`）と手順の並び（`EvoSetup::install()`）を通るので、入る DB の中身・`config.inc.php`・作られるディレクトリは Web と同じです。対話の入力は無く、足りない値があれば名前を並べて止まります。`install/` を置かないサイトでも使えます。
- 使い方: `php evo.php install [--db-host=<host>] [--db-name=<name>] [--db-user=<user>] [--table-prefix=<prefix>] [--collation=<collation>] [--language=<code>] --admin-user=<name> --admin-email=<email> [--sample-data] [--site-url=<url>] [--base-url=<path>] [--check]`。ウェブサーバーと同じユーザー（`manager/` の持ち主）で、サイトの直下で動かします。持ち主と違うユーザー（`root` など）で動かすと、作った設定ファイルやキャッシュをウェブサーバーが書けなくなるので、`manager/ is owned by ...` で止まります。別のユーザーのシェルから動かすときは、`sudo` が環境変数を引き継がないので、パスワードの環境変数を渡します（`sudo -u www-data --preserve-env=DB_PASSWORD,EVO_ADMIN_PASSWORD php evo.php install ...`）。
- 値の渡し方は「オプション > 環境変数（`.env` を含む）> 既定値」の順です。DB の値の環境変数は、`config.inc.php` が実行のたびに読む名前と同じです。

  | 値 | オプション | 環境変数 | 既定 |
  | --- | --- | --- | --- |
  | DB のホスト | `--db-host` | `DB_HOST` | `localhost` |
  | DB の名前 | `--db-name` | `DB_DATABASE` | 必須 |
  | DB のユーザー | `--db-user` | `DB_USERNAME` | 必須 |
  | DB のパスワード | 受けない | `DB_PASSWORD` | 必須（パスワードの無いユーザーは空の値で置く） |
  | 接頭辞 | `--table-prefix` | `TABLE_PREFIX` | `modx_`（英数字と `_`。末尾の `_` は補う。空は使えない） |
  | 照合順序 | `--collation` | | `utf8mb4_general_ci`（Web の画面の選択肢と同じものだけ） |
  | 管理画面の言語 | `--language` | | `ja`（`manager/includes/lang/<コード>.php` がある言語） |
  | 管理者のログイン名・メール | `--admin-user`・`--admin-email` | | 必須 |
  | 管理者のパスワード | 受けない | `EVO_ADMIN_PASSWORD` | 必須（管理画面と同じ決まり。読んだら環境から消し、子のプロセスへ渡さない） |

- パスワードはオプションでは受けません（`--db-password=` などは、環境変数を案内して止まります）。シェルの履歴とプロセスの一覧に残るためです。手で動かすときは `read -rs EVO_ADMIN_PASSWORD; export EVO_ADMIN_PASSWORD` のように入れます。Docker では `docker compose exec -e EVO_ADMIN_PASSWORD app php evo.php install ...`（`-e` には名前だけを書く）。管理者のパスワードは `.env` に書かないでください（`.env` はサイトの直下にあり、Web から開けないことをサーバーの設定に頼るため）。
- オプションの値が同じ値の環境変数と違うときは、`Warning: DB_HOST is set to 'db' in the environment. The site will use it instead of --db-host=127.0.0.1 when it runs.` のように警告します（止めません）。`config.inc.php` は実行のたびに環境変数を優先するので、インストールだけが別の DB に向くためです。
- `--sample-data` でサンプルサイトを入れます。同梱の要素は、Web のオプションの画面の初めの選択と同じ（すべて）で、選ぶオプションはありません。
- `--site-url` を渡したときだけ、サイトの URL（`fixed_site_url`）に入れます（CLI はアクセスされたホストを知らないため。`.env` に `SITE_URL` があれば入れません）。`--base-url` を渡したときだけ、`migrate` と同じく `.htaccess` を置く・書き換えの規則を足します。渡さず `.htaccess` が無い・規則が無いときは、`php evo.php migrate --base-url=<path>` で置けることを警告で案内します。
- サイトの状態ごとの扱い（`config.inc.php` に `$lastInstallTime` があるかで分けます。どれも、止まるときは何も変えません）:

  | サイトの状態 | 扱い | 終了コード |
  | --- | --- | --- |
  | DB が無い | 作ってから入れる（`Created database evodb (utf8mb4_general_ci)`。DB のユーザーに作る権限が無ければ `Could not create database ...`） | 0 |
  | DB に接頭辞の表が無い、または接頭辞の表がどれも空（前のインストールが途中で止まった残り） | 入れる | 0 |
  | 接頭辞の表に行がある（`config.inc.php` は無い） | `Table prefix modx_ is already used in database evodb. ...` | 1 |
  | 入っている | `Already installed (database evodb, table prefix modx_). Nothing was changed.` | 0 |
  | 入っているがアップデート待ち | `... Run php evo.php migrate. Nothing was changed.` | 1 |
  | `config.inc.php` はあるが、DB につながらない・必須の表が欠ける | `manager/includes/config.inc.php exists, but ... Remove it to install again, or restore the database.` | 1 |

  入っているかを見る前に、値を読みます。入っているサイトでも、足りない値があれば `Missing values: ...` で止まります。
- `--check` は確かめだけを行い、DB もファイルも変えません。行ごとに `[OK]`（標準出力）か `[FAIL]`（標準エラー）を出し、すべて通れば `Ready to install.` で終了コード 0 です。インストールが作るディレクトリとキャッシュのファイル（`temp/export/` など）がまだ無いだけなら、作れるかを見て `will be created` の行で通します。`--check` を付けないときは、通らなかった行だけを出して終了コード 1 で止まります。

  ```
  [OK] PHP 8.4.27 (pdo_mysql, mbstring)
  [OK] Database server db (11.8.10-MariaDB-ubu2404)
  [OK] temp/cache/ is writable
  [OK] temp/export/ will be created
  ...
  [OK] manager/includes/config.inc.php can be written
  [OK] InnoDB is available
  [OK] Manager language ja
  [OK] Collation utf8mb4_general_ci
  [OK] Database evodb exists (table prefix modx_ is free)
  [OK] Administrator admin <admin@example.com>
  Ready to install.
  ```

- 入れるときは、手順ごとに 1 行ずつ出します（警告とエラーは標準エラー）。最後に `Installed MODX <バージョン> (database evodb, table prefix modx_). Log in to manager/ as admin.` を出し、`install/` が残っていれば `Note: install/ is still there. Remove it if you do not use the web installer.` を添えます（消しはしません）。

  ```
  Created database evodb (utf8mb4_general_ci)
  Created tables (manager/includes/setup/create_tables.sql)
  Installed default settings
  Synchronized event names
  Wrote manager/includes/config.inc.php
  Set fixed_site_url to https://example.com/
  Element snippet Ditto: installed (2.1.4+r2)
  ...
  Recalculated private flags of documents
  Added language-dependent text settings: site_slogan, site_unavailable_message, emailsubject, websignupemail_message, webpwdreminder_message
  Recorded all migrations as applied
  Placed .htaccess from sample.htaccess (RewriteBase /)
  Cleared cache
  Installed MODX 1.4.0 (database evodb, table prefix modx_). Log in to manager/ as admin.
  ```

- 途中で失敗したときは `Installation did not finish. See the install log: <パス>` を出して終了コード 1 です。SQL の失敗では、この実行で作った表だけを消し、`config.inc.php` は書きません（Web と同じ）。`config.inc.php` を書いたあとの失敗（要素・サンプル）は、マイグレーションが記録されずアップデート待ちのまま残るので、原因を直して `php evo.php migrate` で仕上げます。経過はインストールのログ（`temp/logs/install/`）に Web と同じ形で残ります。システム設定は保存しません（`settings_version` は `0` のまま。Web と同じく、初めのログインでシステム設定へ案内します）。
- 終了コードは 0（入れた・入っていた・`--check` が通った）と 1（それ以外）だけです。使い方の誤り（知らない引数・同じ指定の重ね・値の無いオプション・形の誤った `--base-url`・`--site-url`）も 1 です。`--force` のような入れ直しのオプションはありません（既存の表を消さない）。
- インストール前のサイト（`config.inc.php` が無い）でほかのコマンドを動かすと、`This site is not installed. Run php evo.php install (see php evo.php install --help).` を標準エラーに出して終了コード 1 で止まります。`config.inc.php` の DB につながらないときも、`Cannot access db` を標準エラーに出して終了コード 1 です。

`migrate` は、サイトがアップデート待ち（`manager/includes/migrations/` に未適用のマイグレーションがある、または DB の `settings_version` が本体のバージョンと違う）のときに、Web のアップデーター（`install/`）と同じ手順を最後まで行います。1.0.0J 以降のサイトは、ファイルを差し替えたあと、このコマンドだけで上げられます（`install/` を消したサイトも同じです）。開発中に足したマイグレーションを流すときも同じです。
- 使い方: `php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb] [--offset-timezone=keep|shift|tokyo|php] [--base-url=<path>]`。ウェブサーバーと同じユーザーで実行してください（`config.inc.php` を書き直し、キャッシュのファイルを消すため。別のユーザーで動かすと、書き直したファイルの所有者が変わり、ウェブ側から書けなくなることがあります）。
- アップデート待ちでなければ、`Nothing to migrate.` と表示して何もしません（終了コード 0）。`--base-url` を付けたときだけ、続けて `.htaccess` の手順（下の「`.htaccess`（`--base-url`）」）を行います。
- 行う手順は、マイグレーション → `manager/includes/setup/create_tables.sql`（足りない表を作る）→ イベント名の同期 → utf8mb4 への変換 → `config.inc.php` の書き直し → 同梱の要素の入れ直し → 非公開の印の計算し直し → 言語ごとに違う文面の補い・管理画面のテーマの切り替え・`settings_version` の更新・マイグレーションの記録 → キャッシュの後片付け、です（順序の正本は `EvoSetup::upgrade()`）。手順ごとに 1 行ずつ表示します。`--convert-innodb` を付けたときは、その前に InnoDB でない本体の表を 1 表ずつ InnoDB に変換し、表ごとに `Converting modx_site_content to InnoDB (1.2 MB) ...` と `Converted modx_site_content (3.41 s)` を表示します（下の「InnoDB への変換」）。

  ```
  Applied 20261214_120000_add_login_history_menu
  Created missing tables (manager/includes/setup/create_tables.sql)
  Synchronized event names
  Rewrote manager/includes/config.inc.php
  Element snippet eForm: upgraded (1.5.1)
  Recalculated private flags of documents
  Updated settings_version to 1.4.0
  Recorded 24 migrations
  Cleared cache
  ```

- `config.inc.php` を書き直すと `$lastInstallTime` が変わるので、ログイン中の管理者はログインし直しになります。開発中にマイグレーションを 1 本足して流すだけでも起きます。
- 次のときは、何も変えずに、理由を標準エラーに表示して終了コード 1 で終わります。
  - 1.0.0J より古い DB（`site_plugin_events` に `priority` の列が無い）: `This database is from a version older than 1.0.0J and cannot be upgraded to this version. ...`。Web のアップデーターと同じ確かめで、このバージョンへは上げられません。前のサイトのファイルに戻してください。キャッシュの索引（`temp/cache/siteCache.idx.php`）が無いときは、この確かめに届く前に起動処理の SQL のエラー（`Error: Execution of a query to the database failed - Unknown column 'pe.priority' ...` のような文）を標準エラーに出して終了コード 1 で止まります（DB は変わりません）。
  - InnoDB でない本体の表が残っているのに、`--convert-innodb` を付けていない: `These core tables are not InnoDB: ...` と、表ごとの大きさと合計、`--convert-innodb` の案内を表示します。変換は省けません（変換しないで進むオプションはありません）。
  - `--convert-innodb` を付けたが、DB で InnoDB が使えない: `InnoDB is not available on this database server. ...`。
  - 時差（`server_offset_time`）と PHP の時間帯から時間帯を決められない（時差を時間帯へ移し替えるマイグレーションが未適用のサイトだけ）のに、`--offset-timezone` を付けていない: `Cannot decide site_timezone ...` と、判定に使った時差と PHP の時間帯、そのサイトで選べる `--offset-timezone` の値を表示します（下の「時差の直し方（`--offset-timezone`）」）。そのサイトで選べない値を付けたときは、`--offset-timezone=<値> does not apply to this site.` に続けて同じ文を表示します。
  - 文字セットが utf8mb4 でない本体の表（utf8・latin1 など）があるのに、`--convert-utf8mb4` も `--skip-utf8mb4` も付けていない: `These core tables are not utf8mb4: ...` と、2 つの選択肢を表示します。照合順序が `utf8mb4_general_ci` でない utf8mb4 の表もあれば、変換でそろえる表として `Converting also changes the collation of these utf8mb4 core tables to utf8mb4_general_ci: ...` も表示します。`--convert-utf8mb4` は変換します（大きなサイトでは時間がかかり、text 系の列の型が広がって戻せません）。`--skip-utf8mb4` は変換せずに進みます。対象の表が無ければ、どちらも付けずに進みます。本体の表の文字セットがすべて utf8mb4 で照合順序だけが違うサイト（MySQL 8 の既定の `utf8mb4_0900_ai_ci`、`utf8mb4_bin` など）は止まらず、`--convert-utf8mb4` を付けても表を変えません（[`assets/docs/migrations.md`](../../../assets/docs/migrations.md) の「仕組みの全体」の手順 6）。2 つを同時に付けたとき・知らない引数は、使い方を表示して終了コード 1 です。
  - `manager/includes/config.inc.php` を書けない: `manager/includes/config.inc.php is not writable by this user. ...`。
  - 記録や一覧を読めない（マイグレーションの ID が 100 文字を超えるなど）: `Error: ...`。
- マイグレーションは、すべての手順が済んでからまとめて記録します。途中で失敗したら（マイグレーションの失敗は `Migration <ID> failed: <エラー>`）、標準エラーに表示して終了コード 1 で終わり、何も記録しません。公開側はアップデート待ち（503）のままです。原因を直してもう一度流すと、最初からやり直します（マイグレーションは何度流してもよいように書かれています）。
- `.htaccess`（`--base-url`）: CLI はサイトの設置場所（URL のパス。直下なら `/`、`https://example.com/sub/` に置いたら `/sub/`）を知らないので、`--base-url=<設置場所>` を付けたときだけ、Web のアップデーターと同じく `.htaccess` を置く・書き換えの規則を足します。アップデート待ちでなくても、この手順だけを行います（警告を見てから付け直したときに置けるように）。
  - `.htaccess` が無いときは `sample.htaccess` の名前を `.htaccess` に変え、`RewriteBase` を設置場所にして `Placed .htaccess from sample.htaccess (RewriteBase /sub)` を表示します。書き換えの規則（`RewriteEngine`）が無い `.htaccess` には、`sample.htaccess` の `# BEGIN MODX`〜`# END MODX` の部分を末尾に足して `Added the rewrite rules to .htaccess (RewriteBase /sub)` を表示します。
  - 規則が既にある `.htaccess` は変えず、`.htaccess already has the rewrite rules (not changed)` を表示します。`RewriteBase` が渡した値と違っても合わせません（合わせるのは管理画面のシステム設定の保存です。Web のアップデーターと同じ）。
  - 置けない・足せないとき（`sample.htaccess` が無い、書き込めない）は `Warning: ...` と直し方を標準エラーに表示します（終了コードは 0 のまま。アップデートは済みます）。
  - 値は `/`・`/sub/`・`/a/b/` の形です（`sub`・`/sub` は `/sub/` にそろえます）。フォルダの名前に使えるのは英数字と `.`・`_`・`~`・`-` だけです。`.`・`..`・空の区切り（`//`）・`http://` などのスキームやホスト・空の値・2 回付けたときは、何も変えずに使い方を表示して終了コード 1 です。日本語などの名前のフォルダに置いたサイトは、管理画面でフレンドリー URL をオンにしてシステム設定を保存すると置けます。
  - 値は設定やファイルには保存しません。CLI は IIS を見分けられないので、IIS のサイトにも `.htaccess` を置きます（IIS は読まないので害はありません）。
  - 付けないときは書き換えず、無い・書き換えの規則が無いときに `Warning: .htaccess is missing. To place it, run php evo.php migrate --base-url=<URL path of this site, e.g. / or /sub/>. ...` を標準エラーに表示します（終了コードは 0 のまま）。nginx・IIS のサイト（`.htaccess` を使わない）や、書き換えの規則をバーチャルホストなどに書いたサイトでは無視してかまいません。
- 管理画面のテーマが RevoStyle のサイト（`settings_version` が 1.3.3 以前。システム設定かユーザーごとの設定）は、聞かずに AuroraFlow に変更し、`Switched the manager theme from RevoStyle to AuroraFlow (system setting: yes, users: 2)` を表示します（Web のアップデーターはオプション画面で選べます）。AuroraFlow のフォルダーがないとき・設定を読み書きできないときは変更せず、`Warning: did not switch the manager theme ...` を標準エラーに表示します（終了コードは 0 のまま）。条件は [`assets/docs/migrations.md`](../../../assets/docs/migrations.md) の「RevoStyle から AuroraFlow への切り替え」です。
- 同梱の要素は、Web のアップデーターのオプション画面の初めの選択と同じものを入れ直します（利用者が無効にしたプラグインは入れません）。
- 時差の直し方（`--offset-timezone`）: 時差と PHP の時間帯から時間帯を決められないサイトで、Web のアップデーターのオプション画面と同じ直し方を選びます。値は Web の選択肢と同じで、選べるものはサイトで決まります（手順の中の位置は [`assets/docs/migrations.md`](../../../assets/docs/migrations.md) の「仕組みの全体」の「時差の直し方の適用」）。選んだ直し方を当てると `Applied the fix for server_offset_time (shift, site_timezone: Asia/Tokyo)` を表示します。DB に書けずに当てられなかったときは `Warning: could not apply the fix for server_offset_time ...` を標準エラーに表示します。移し替えのマイグレーションが済んだサイトでは、値を渡しません。
  - 時差があり、PHP の時間帯と足すと時間帯として表せない（例: PHP の時間帯が Asia/Tokyo で時差が +9 時間）: `keep`（予約の日時を動かさず、時差を 0 にする）か `shift`（予約の日時から時差を引く）。どちらも `site_timezone` は PHP の時間帯です。止まるときは、直し方ごとに、いちばん近い予約がアップデートのあとに動く日時も `Nearest scheduled publishing after the update: keep 2026/12/23 10:00, shift 2026/12/23 01:00` の形で表示します。
  - 時差が 0 で、PHP の時間帯が Asia/Tokyo でない: `tokyo`（`site_timezone` を Asia/Tokyo にする）か `php`（PHP の時間帯にする）。
  - 判定に使う PHP の時間帯は、CLI の PHP のものです。`config.inc.php` に時間帯の行が無いサイトでは php.ini で決まるので、Web と CLI で php.ini が違うと結果が変わることがあります。止まる文に出る時間帯を確かめてください。
  - 選ぶ必要の無いサイト（時差から時間帯を決められる、移し替えが済んでいる）で付けても何もしません。`keep`・`shift`・`tokyo`・`php` のどれでもない値・値が無い・2 回付けたときは、使い方を表示して終了コード 1 です。
- 進行はシステムログ（出どころ `Upgrade`）に残ります。`config.inc.php` を書けなかったときも、中身（DB のパスワードを含む）は表示しません。
- マイグレーションの部分は、同時に 2 回走らないよう `GET_LOCK()` を使い、30 秒待っても取れなければ失敗にします（そのあとの手順のあいだはロックを持ちません）。
- InnoDB への変換（`--convert-innodb`）: 上の確かめ（時差の直し方・utf8mb4 の選択・`config.inc.php` への書き込み）がすべて通ってから変換します（確かめで止まるときは、表を変えません）。変換の要らないサイトで付けても何もしません。表の変換には時間がかかり、その表と同じ大きさの空きが要ります。先にバックアップ（`php evo.php db:snapshot`）を取ってください。中身と、Web のアップデーターの変換の段との関係は [`assets/docs/migrations.md`](../../../assets/docs/migrations.md) の「テーブルのエンジン（InnoDB）」です。
  - ほかの変換（Web の変換の段や、別の `migrate --convert-innodb`）が動いていると、`Another conversion to InnoDB is running ...` と表示して終了コード 1 で止まります。済んでからやり直してください。
  - 変換に失敗すると、`Failed to convert <表> to InnoDB: <エラー>` と原因ごとの直し方を標準エラーに表示して終了コード 1 で止まり、マイグレーションは流しません。それまでに済んだ表は InnoDB のまま残り、失敗した表は元のままです。原因を直して `php evo.php migrate --convert-innodb` をやり直すと、残りの表から続きます。
  - 変換した表は、システムログ（出どころ `Upgrade`）に `Converted table to InnoDB`、失敗は `Failed to convert table to InnoDB` で残ります。

`update:check` は、新しいバージョンが公開されているかを GitHub で確かめます（サイトのファイルと DB は変えません）。
- 新しいものがあれば `New version: 1.4.1 (now 1.4.0)` とリリースノートの URL、なければ `Already up to date: ...` を表示します。別の系列に新しいものがあれば `Newer series: ...` を足します。どれも終了コード 0 です。
- 結果は `temp/update_check.json` に残り、ダッシュボードの知らせに使います。ダッシュボードからの確認は 24 時間に 1 回までですが、このコマンドは毎回確かめます。
- `ONLINE_UPDATE=off`・知らない値・ほかの確認の実行中・取得の失敗は、理由を標準エラーに出して終了コード 1 です（`assets/docs/online-update.md` の「新しいバージョンの知らせ」）。
- 通信できるのは、`allow_url_fopen` と https のストリーム、または curl がある環境です。
- ウェブサーバーと同じユーザーで実行してください（`manager/` の持ち主と違うと止まります）。

`system:upgrade` は、リリースの取得からファイルの差し替え、`migrate` まで、本体のアップデートを 1 回で終えます。このコマンドを含む版（1.4 以降）が入ったサイトから使えます（1.3 系以前のサイトは、手で 1.4 へ上げてください）。手順の位置づけは [`assets/docs/migrations.md`](../../../assets/docs/migrations.md) の「利用者がアップデートするとき」です。
- 使い方: `php evo.php system:upgrade [--tag=<tag> | --zip=<path>] [--yes] [--driver=mysqldump|php] [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb] [--base-url=<path>] [--backup-zip]`。`--help` で、使い方と差し替えの対象を表示します。`migrate` と同じく、ウェブサーバーと同じユーザーで実行してください（`manager/` の持ち主と違うと止まります）。
- 取るリリース: 引数なしは、GitHub のリリースのうち、今の版と同じ系列（`X.Y`）で今より新しい最新の正式版です。無ければ `Already up to date: ...` と表示して終了コード 0 です。系列をまたぐ更新は、版を指定したとき（`--tag=release-1.5.0`、または `--zip`）だけ行います。今の版以下には差し替えません。`--zip` は、手元の配布 zip を使います（通信しません。`SHA-256:` を表示するだけで照合はしません）。GitHub から取ったときは、リリースの sha256 と照合します。
- 次のときは、何も変えずに、理由を表示して終了コード 1 で止まります（確認の問い合わせより前）。
  - アップデート待ち（未適用のマイグレーションがある、`settings_version` が本体の版と違う。`php evo.php migrate` で終えるよう案内し、`install/` のあるサイトにはアップデーターも添えます）、`migrate` が止まる条件（InnoDB でない表があるのに `--convert-innodb` が無い・`--convert-innodb` を付けたが InnoDB が使えない・utf8mb4 の選択が要る・`config.inc.php` に書けない）。案内は `php evo.php system:upgrade` で書かれます。
  - `manager/`・`install/` がシンボリックリンク（`rename()` で入れ替えるため。実ディレクトリにしてから）。
  - 書き換えるルートのファイルと `assets/` のファイルが書けない、またはその新規の親が書けない。
  - 書き換えるファイルが、またはその親（`assets/` 自体を除く）がシンボリックリンク。
  - 展開した配布物が壊れている（項目の名前が危ない、大きさが zip と合わない）、要る PHP の版に足りない、空き容量が足りない、`mysqldump` が無い（`--driver=php` を案内します）。
- 前の実行が確認の問い合わせの途中で終わって残した作業用のディレクトリ（`backup/` が無いもの）は、次の実行が消します。`backup/` があるものには触れません。
- 確認: 差し替えの対象・上書きするファイル・引き継ぐファイル・引き継がないファイルを表示して、`Continue? [y/N]` と聞きます。`--yes` で省けます。標準入力が端末でなければ、`--yes` が無いと `Refusing to continue without confirmation. ...` と表示して終了コード 1 で止まります。
- バックアップ: DB は、管理画面のバックアップ管理と同じ形のスナップショット `pre-upgrade-...` に取ります。`--driver=mysqldump`（既定）は `mysqldump` が要ります。無い環境では、確認の前に止まるので、`--driver=php` を付けてください。ファイルは `temp/upgrade/<名前>/backup/` に取ります。`pre-upgrade-` のスナップショットは、新しい 3 つだけを残し、古いものを消します。
- サイトのファイル一式の zip（`--backup-zip`）: 付けたときだけ、確認のあと、DB のスナップショットより前に `temp/upgrade/<名前>/site-files-<今の版>.zip` を作ります。手元に残す、差し替える前のファイル一式です（zip の中は、配布 zip と同じくサイトのフォルダーからの相対パスで、上にフォルダーを置きません。ファイルの権限も入ります）。作った zip の権限は `0600` にします（変えられなければ警告して続けます）。
  - 戻すときは、下の「途中で強制終了したとき」の `backup/` の手順を正とします。zip から戻すときは、先に今の `manager/includes/config.inc.php`（と、あれば `manager/includes/extra.config.php`・`manager/includes/controls/phpmailer/config.inc.php`）を取り出しておき、`manager/`（と `install/`）を消してから zip の中身を置き、取り出したファイルを同じ場所へ戻します（zip には入っていません。`system:upgrade` はこれらを差し替えずに引き継ぐので、今のものがそのまま使えます）。上書きするだけだと、新しい版にだけあるファイル（マイグレーションなど）が残り、古いコードで動かしたときにアップデート待ちになるためです。DB はスナップショットから戻します。
  - 入れないもの: `temp/`、`content/`、`assets/cache/`（古い版のキャッシュの置き場所）、ファイルピッカーの置き場所（`rb_base_dir`）と `assets/` の下の `images/`・`media/`・`files/`、DB のスナップショットの置き場所（`snapshot_path`・`temp/backup/`・`assets/backup/`）、パスワードの入る設定のファイル（`manager/includes/config.inc.php`・`manager/includes/extra.config.php`・`manager/includes/controls/phpmailer/config.inc.php`・サイトの直下の `.env`。一覧は `EvoUpgradeBackupZip::SECRET_FILES`）。サイトの外を指す設定は見ません。確認の画面に、入れないもののうちサイトにあるものと、ファイルの数・圧縮前の大きさを出します。
  - シンボリックリンク（と、ふつうのファイルでないもの）はたどらず、入れません。あれば件数と先頭の 20 件を警告に出して続けます。
  - 次のときは、確認の前に、何も変えずに終了コード 1 で止まります: `zip` 拡張が無い、読めないファイル・フォルダーがある（先頭の 20 件を出します）、空きが足りない。作っている最中に失敗したとき（書けない、空きが尽きたなど）も、DB のスナップショットを取らず、差し替えに進まずに終了コード 1 で止まり、作業用のディレクトリは消えます。
  - zip には、パスワードの入る設定のファイルは入れません。PHP のソースと、利用者が置いたファイル（`manager/.htpasswd` など）は入るので、推測できないフォルダーの名前とファイルの権限で守り、`.htaccess` を前提にしません（[`assets/docs/file-storage.md`](../../../assets/docs/file-storage.md) の決まり 5）。確認の画面・完了時・`migrate` の失敗時に、取り出したらサーバーから消すよう案内します。新しい版が無いとき（`Already up to date`）や、差し替えの前に止まったときは作りません。
- 差し替える物: `manager/` と `install/`（丸ごと入れ替え。`install/` はサイトにあるときだけ）、配布物の直下のファイル、配布物の `assets/` のファイル。`content/`・`temp/`・`.htaccess`、利用者が `assets/` に足したファイルには触れません。
- 引き継ぐファイル（新しい `manager/`・`install/`（サイトにあるときだけ）へコピーします。モードとグループは元のまま。ほかの新しいファイルは、ファイル 0644・ディレクトリ 0755 を土台に、今の `manager/` がグループ書き込み可ならグループの書き込みを足し、グループを今の `manager/` に合わせます。合わせられなければ警告して続けます）: `manager/includes/config.inc.php`・`extra.config.php`・`manager/includes/controls/phpmailer/config.inc.php`・`manager/.htaccess`・`manager/.htpasswd`・`manager/php.ini`・`manager/.user.ini`・各テーマの `config.php`・`install/install-config.php`、配布物に同名のフォルダが無い独自のテーマ（`manager/media/style/<名前>/` をフォルダごと）。これ以外で、新しい版に無い古い `manager/`・`install/` のファイルは引き継ぎません。確認の画面に先頭の 20 件と件数を出し、全件を `backup/not-carried-over.txt` に書きます。完了時に件数と場所を表示します。`install/` の無いサイトでは、差し替えの対象・引き継ぐ先・引き継がないファイルの文に `install/` を出しません。
- `install/` が無いサイトでも動きます。`install/` は置きません（`migrate` は `install/` を読みません）。
- 差し替えが終わると、新しいコードの `php evo.php migrate` を別のプロセスで続けて動かします（`--convert-utf8mb4`・`--skip-utf8mb4`・`--convert-innodb`・`--base-url` を渡せます。`--base-url` を付けると、差し替えのあとの `migrate` が `.htaccess` を置く・規則を足します。値の決まりは `migrate` と同じで、使えない値は何も取得せずに使い方を表示して終了コード 1 です。新しい版が無いとき（`Already up to date`）とアップデート待ちで止まるときは、`.htaccess` を置くために流す `php evo.php migrate --base-url=<値>` を案内します）。`migrate` が止まる条件は、差し替えの前に確かめます。InnoDB への変換は、差し替えのあとの `migrate` が行います（変換に失敗したときは、下の「`migrate` の失敗」と同じで、原因を直して `php evo.php migrate --convert-innodb` をやり直します）。
- 差し替えの最中（数秒）は、Ctrl+C・切断・`kill` で止めないでください。`pcntl` 拡張があれば、この間だけ `SIGINT`・`SIGTERM`・`SIGHUP` を無視します。
- 失敗したとき:
  - 差し替えの前（取得・確認・バックアップ）: サイトのファイルは変わりません。作業用のディレクトリは消えます。
  - 差し替えの最中: ファイルを自動で元に戻し、`Rolled back. ...` と表示して終了コード 1 で終わります（DB はまだ変えていません）。戻し終えると、作業用のディレクトリは消えます。戻しきれなかった項目はパスを表示し、作業用のディレクトリを残します。
  - `migrate` の失敗: ファイルは新しい版のまま止まり、公開側はアップデート待ち（503）です。原因を直して `php evo.php migrate` をやり直してください（`install/` のあるサイトは、サイトの URL の後ろに `install/?action=mode` を付けて開いて、アップデーターで進めることもできます）。元の版へ戻すときは、`backup/` のファイル（下の手順 1・2）と、バックアップ管理の「スナップショット」タブからの復元（手順 4）の両方を行います。
  - 成功したときと `migrate` に失敗したときは、`temp/upgrade/<名前>/backup/` を残します。問題が無ければ、その `temp/upgrade/<名前>/` と `pre-upgrade-` のスナップショットは消してかまいません。
- 途中で強制終了したとき（`kill -9`、電源断など）の戻し方（FTP だけで戻すときは `manager/includes/lang/ja/update_recovery.txt`）: `temp/upgrade/<名前>/backup/` を見ます。DB は、`migrate` が始まる前なら変わっていません。サイトのルートで、次のように戻します（`<名前>` は実際の名前）。
  1. `manager/` と `install/`。新しい版へ入れ替わっていたら、新しい方をどけて、控えを戻します。入れ替えの前で止まったときは、`backup/manager/` が無いので何もしません。

     ```
     B=temp/upgrade/<名前>/backup
     if [ -d $B/manager ]; then
       if [ -e manager ]; then mv manager manager.new; fi
       mv $B/manager manager
     fi
     if [ -d $B/install ]; then
       if [ -e install ]; then mv install install.new; fi
       mv $B/install install
     fi
     ```

     実行前に `install/` が無かったサイトは `$B/install` が無いので、新しい `install/` を `rm -r install` で消します。戻せたら `manager.new`・`install.new`（あれば）は消します。
  2. ルートと `assets/` の上書きしたファイル。`backup/root/`・`backup/assets/` の下を、同じ相対パスで元に戻します。`cp -p` で元のモードを保ちます。

     ```
     if [ -d $B/root ]; then cp -pR $B/root/. .; fi
     if [ -d $B/assets ]; then cp -pR $B/assets/. assets/; fi
     ```

     `define-path.php` に `MODX_SITE_URL` などを足していたサイトは、`$B/root/define-path.php` がその控えです。
  3. 新しい版で足されたファイル（控えが無い）は、戻しても残ります。古いコードは読まないので、動きには影響しません。気になるときは、新しい版の配布 zip の一覧と見比べて消してください（`assets/` の新しいファイルは、利用者が足したファイルと区別がつかないので、残して問題ありません）。
  4. `migrate` が途中まで進んでいたときは、DB を戻します。管理画面のバックアップ管理の「スナップショット」タブで、`pre-upgrade-` で始まるスナップショットを復元します。`migrate` が削除した、配布をやめた `assets/` のファイルは `backup/` に入っていないので、前の版の配布 zip から、サーバーに無いファイルだけを足します（`cp -rn` のように上書きしない方法で）。
  5. 戻したら、`temp/upgrade/<名前>/` を消します。

マイグレーションの仕組みと書き方は [`assets/docs/migrations.md`](../../../assets/docs/migrations.md) を参照してください。
`migrate:status` は `applied <ID> <日時>` と `pending <ID>` を並べ、最後に `N applied, M pending` を表示します。記録の表がまだ無いときは、先頭に `Migrations table not found (every migration is pending).` を表示します。記録はあるのにファイルが無いマイグレーションは `applied <ID> <日時> (file missing)` と表示します。
`make:migration <説明>` は `manager/includes/migrations/<YYYYMMDD_HHMMSS>_<説明>.php` に雛形を作ります。説明は `a-z`・`0-9`・`_` だけで、合わなければ終了コード 1 です。
`content:extract-datauri` は、本文などに入っている `data:` 画像（`<img>` の `src` の Data URI）を、ファイルピッカーの置き場所 `{rb_base_dir}/images/年/月/` にファイルとして書き、その URL に書き換えます。保存時の変換（`convert_datauri_to_file`）と同じ処理を使います（`assets/docs/datauri-conversion.md`）。ウェブサーバーと同じユーザーで実行してください（別のユーザーで動かすと、作られた `images/年/月/` の所有者が変わり、ウェブ側から書けなくなることがあります）。
- 引数: `--dry-run`（移すものを、文書の ID・欄・大きさ・MIME の一覧にして出す。何も変えず、控えも取らない）、`--ids=1,2,3`（対象の文書の ID。`export:site` と同じ書き方）、`--limit=N`（移す画像のある文書を、ID の小さい順に N 件まで）。
- 対象: `site_content` の `content`・`introtext`、`site_tmplvar_contentvalues` の `value`、`site_drafts`（下書き）の本文・要約・TV。スニペット・テンプレートなどのコードの表は対象外です。TV の値は、`<img>` の `src` に加えて、値そのものが `data:image/...` のとき（画像の TV）も URL に書き換えます。下書きの中身は、シリアライズされた配列の本文・要約・`tv` の値を直します。
- 置き場所と名前: `images/年/月/pasted-doc-{文書ID}-{連番}.拡張子`。年月は、その文書の更新日時（`editedon`。下書きは下書きの更新日時）で決めるので、何度流しても同じ場所になります。連番は、そのフォルダで同じ ID の最大の番号 + 1（1 から。消えた番号は使い回しません）です。
- 移さずに残すもの: 復号後に 50MB を超えるもの、壊れた base64、ピッカーの「アップロードできる画像」（`upload_images`。既定では webp は入っていません）にない拡張子。一覧に理由を出し、本文はそのままです。`<img>` の `width`・`height` 属性が元の画像より小さいときは、保存時の変換と同じに縮小します。
- 書き換えの前に、DB の控え（スナップショット。管理画面のスナップショットと同じ PHP の書き手で、このサイトの表の全部）を自動で取り、`Backup written: <パス>` を出します。取れなければ、何もせずに終了コード 1 です。控えの世代の上限（既定 10）を超えると、古い自動の名前の控えが消えます（`Removed old backup: <名前>` を表示）。
- 文書の更新日時（`editedon`）は変えません。直したあとに、ページキャッシュを消します（サイト全体）。
- 書き戻しの UPDATE は、読んだときの値を条件に入れます（本文・要約は `id` と `editedon`、TV は `id`・`contentid`・`tmplvarid` と元の値、下書きは文書の ID と元の中身のハッシュ）。実行中に管理画面などで同じ値が書き換えられていたら、0 件の更新として競合とみなし、そのとき書いたファイルを消して、一覧に `skipped: it was changed while this command was running` と出します（別の書き換えはそのまま残ります。もう一度流せば移せます）。競合があると終了コードは 1 です。
- ファイルを書いてから DB を直します。DB の更新に失敗したら、そのファイルを消し、終了コード 1 で終わります。2 回目は何も変わりません（移せずに残したものは、毎回一覧に出ます）。
- 終了時の出力は `Moved N image(s) in M document(s), K left as is, F failed.` です。

`log:tail` / `log:search` は `temp/logs/system/` 配下のJSONLines形式システムログを表示・検索します。ログのファイルは `system-日付.<乱数>.php`（1 行目は `<?php __halt_compiler(); ?>`、2 行目からが記録）で、以前の形の `system-日付.log` も読みます（`assets/docs/file-storage.md` の「ログのファイルの形」）。`--level=error` はその重さだけ、`--level=min:error` はその重さ以上（error・critical・alert・emergency）を出します。
`log:clear` は `temp/logs/system/` 配下のシステムログ（`system-日付.<乱数>.php` とローテーション分。以前の形の `system-日付.log` も）を削除し、空になった `YYYY/MM`・`YYYY` のフォルダも消します。実行前に `[y/N]` で確認し、STDIN が対話でないとき（対話かどうかを判定できない環境も含む）は `--force` がなければ終了コード 1 で拒否します。`n` などで取り消したときも終了コード 1 です。`--before=YYYY-MM-DD` はファイル名の日付がその日より前のものだけを消します（値が空・日付の形が不正なら、何も消さず終了コード 1）。`Deleted: N` と `Failed: M` を表示し、消せなかったパス（読めないフォルダを含む。読めるところは消します）は標準エラーへ出して終了コード 1 にします。`--keep-days=N` は今日から N 日より前（ファイル名の日付が、N 日前の日付より前のもの）を消します（N は 1〜999999 の整数。0・負の数・数字以外は何も消さず終了コード 1。`--before` とは同時に使えず、使い方のエラーで終了コード 1。「0 ならずっと残す」はシステム設定 `system_log_keep_days` の意味なので、コマンドでは受けません）。消したもの・消せなかったものが 1 件でもあったときだけ、システムログに「Cleared system logs」を 1 件記録します（0 件のときは書きません）。その日のファイルがまだ無い状態で手動の削除（`log:clear`・画面の「すべて削除」）をすると、その記録が当日最初の書き込みになり、続けて自動の片付けも走ります。保存日数より古いログを残したいときは、保存日数の設定を長くするか 0 にしてください。ウェブサーバーと同じユーザーで実行してください（別のユーザーで動かすと、作り直されたログのフォルダとファイルの所有者が変わり、ウェブ側から書けなくなることがあります）。
システムログは、システム設定「システムログの保存日数」（`system_log_keep_days`。「エラーとログ」の「ログ」。既定 90 日、0 で消さない）に従って、本体が自動でも古いファイルを消します。日付が変わって最初のログを書いたあとに 1 日 1 回、`log:clear --keep-days=N` と同じ処理で消します（cron は要りません）。同時の要求で重ならないよう、`temp/logs/system/.purged-YYYY-MM-DD` という目印のファイルを作れた要求だけが片付け、前の日の目印は消します。目印を先に作るので、失敗した日は翌日まで再試行しません（翌日に続きから消します）。アップデーター（`install/`）の中では片付けません。片付けに失敗してもログの書き込みは止めません。ファイル単位の失敗は次の記録に含め、それ以外の例外は PHP のエラーログに出ます。消したもの・失敗があったときだけ、システムログに「Automatically cleared old system logs」（context に `auto: true`）を 1 件残します。
`login:history` は、管理画面へのログインの記録（ログイン履歴。表 `manager_login_log`）を新しい順に表示します。`--user=<ID>`・`--username=<名前>`・`--ip=<IP>`・`--result=success|failure` で絞り込み（画面「ログイン履歴」と同じ条件）、`--limit=N`（既定 20、1〜1000）で件数を決め、`--json` で 1 行 1 件の JSON にします。名前とブラウザーの情報の制御文字は `?` に置き換えて表示します。0 件のときは `(no login history)` です。`login:places --user=<ID>` は、そのユーザーのログインに成功した IP アドレスごとの初回・最終・回数を、最終の新しい順に表示します（`--user` は必須。`--limit=N` の既定は 20）。どちらも、アップデーターを実行する前で表がないときは、案内を標準エラーに表示して終了コード 1 になります。
`api-token:list [--user=ID]` は、API トークンの ID・ユーザー・名前・発行・最後の使用・期限を新しい順に表示します（値は表示しません。0 件のときは `(no API tokens)`）。`api-token:issue --user=ID --name=NAME [--days=30|90|365|0]` は、そのユーザーのトークンを 1 つ発行します（`--days` の既定は 365、0 は無期限。名前は 1〜100 文字）。標準出力は値の 1 行だけで、値は 2 度と表示できません（知らせは標準エラー）。ユーザーが無いときと、ロールに「API トークンの発行」が無いときは、発行せずに終了コード 1 です。`api-token:revoke --id=ID` は 1 つ取り消し、無い ID は終了コード 1 です。発行と取り消しはシステムログに残ります。3 つとも、アップデーターを実行する前で表がないときは、案内を標準エラーに表示して終了コード 1 になります。
`revision:list <文書の ID>` は、リソースの変更履歴を新しい順に表示します（リビジョンの ID・記録した日時・きっかけ・変更者・1 つ前から変わった項目。0 件のときは `(no revisions)`）。`revision:show <リビジョンの ID>` は、その記録の内容を項目ごとに表示します（既定値のままの TV は `(default)`）。どちらも `--json` で JSON にします（`list` は 1 行 1 件）。`revision:restore <リビジョンの ID> [--fields=pagetitle,content,tv12]` は、過去の内容へ戻します。`--fields` を省くと、今の内容と違う項目のうち、戻せるものすべてです。戻せない項目を指定すると、何も変えずに終了コード 1 です。公開中のページへすぐ反映し、戻したことも履歴に残ります（変更者は不明）。利用者の権限では絞らず、ほかの人が管理画面で編集中でも止まりません。決まりは `assets/docs/revisions.md` の「復元」です。
`element:body <snippet|plugin|module> (--name=名前 | --id=ID) [--source=file|db]` は、同梱の要素の本体を、同梱のファイル（`file`）とこのサイトの DB（`db`）のどちらから実行するかを切り替えます。編集画面の「カスタマイズする」「標準のコードに戻す」と同じ処理です。`--source` を省くと、今の状態だけを表示します。同梱の要素でないとき、要素が無いとき、同梱のファイルを読めないとき、同じ名前の要素が 2 つ以上あるとき（`--id` で指定してください）は、何も変えずに終了コード 1 です。
`tag:survey [--rule=規則] [--limit=N] [--json]` は、リソースの本文（ゴミ箱のものを除く）・テンプレート・チャンクのタグの書き方を調べ、思わぬ動きになりやすい所を数えます。読むだけで、何も書き換えません。
- 何も付けなければ、規則ごとの件数と、見つかった要素の数を表示します。`--rule` を付けると、その規則の場所（種類・ID・名前・行・書かれている文字）を `--limit` 件（既定 50）まで表示します。`--json` は、すべての場所を 1 行 1 件の JSON にします。
- 規則の一覧は `manager/includes/tag_survey.class.inc.php` の `EvoTagSurvey::RULES`、それぞれの動きは `assets/docs/tag-syntax.md` にあります。見つかったものがすべて誤りとは限りません（キャッシュしたときの値で固定されても困らない書き方など）。
- テンプレート変数の値、スニペットの出力、ファイルから読むテンプレートに書かれたタグは調べません。
`user:password <ログイン名>` は、管理ユーザーのパスワードを設定し直します（`--help` で使い方を表示します）。ログイン名の照合はログイン画面と同じで、メールアドレスでも指定できます。SSH などでサーバーのコマンドを使えるときの復旧の方法です。Web ユーザーは対象外です（管理画面で変えます）。
- パスワードは引数で受けません（シェルの履歴やプロセスの一覧に残るため）。
  - 端末（STDIN が対話）で動かす: 表示せずに 2 回聞きます。手で動かすときはこれを使います。
  - 環境変数 `EVO_ADMIN_PASSWORD`: 端末の無い自動の実行向けです。設定してあれば聞かずに使います（空なら、エラーで終わります）。コマンドの行に値を書くと履歴に残るので、次のように渡します。読んだあとは、コマンドの中で消します。

    ```bash
    IFS= read -rs EVO_ADMIN_PASSWORD && export EVO_ADMIN_PASSWORD
    php evo.php user:password admin
    # Docker では -e に名前だけを書き、値はホストの環境から渡す
    docker compose exec -e EVO_ADMIN_PASSWORD app php evo.php user:password admin
    unset EVO_ADMIN_PASSWORD
    ```
  - `stty` で表示を止められない環境（Windows など）や端末の無い実行で、環境変数も無ければ、エラーで終わります。
- パスワードの決まりは管理画面と同じです（`assets/docs/password-policy.md`）。ユーザーが存在しない・決まりに合わないときは、理由を標準エラーに出して終了コード 1 で終わり、何も変えません。
- 変えると、管理画面で変えたときと同じく、そのユーザーの「ログイン状態を維持」のトークンと API トークンをすべて取り消し、イベント `OnManagerChangePassword` を発火します。
- ログインの失敗による一時ロックは解き、失敗回数を 0 に戻します。管理者が付けたブロックは解きません。ブロックが残っているときは `Warning:` を標準エラーに出します（パスワードは変わっているので、終了コードは 0）。
- `Password changed for ...` が出たあとにエラーで終わったとき（プラグインの失敗など）は、終了コードは 1 ですが、パスワードは変わっています。
- ウェブサーバーと同じユーザーで実行してください（別のユーザーで動かすと、ログなどのファイルの所有者が変わり、ウェブ側から書けなくなることがあります）。

`db:import` は `EVO_CLI_IMPORT=1` を付けたときだけ実行します。SQL のファイルのほか、スナップショットのファイル（1 行目が `<?php __halt_compiler(); ?>` のもの）も渡せます。このサイトの接頭辞で始まらない表を含むダンプと、`DELIMITER`（トリガー・ストアドプロシージャー）を含むダンプは、何も変えずに終了コード 1 で断ります（`DELIMITER` を含むダンプは `mysql` コマンドで戻します）。
- 取り込みの前に、今の DB を `pre-restore-<自動の名前>.sql` の名前のスナップショットとして保存先へ保存します（ファイルは `db:snapshot` と同じ形。`mysqldump` を使い、`db:snapshot` と同じくプレフィックスの表だけ、トリガーなし）。保存できなければ、何も取り込まずに終了コード 1 で終わります。プレフィックスの表がまだ無い DB（空の DB への取り込み）では保存するものが無いので、このスナップショットは作りません（`Pre-restore snapshot: skipped (...)` と表示）。
- 出力は `Pre-restore snapshot: <ファイル名>`（保存先のファイルの名前）と、完了時の `Import completed. Executed: N` です。
- 途中の文が失敗したら、`Error: statement N failed: ...` と実行した文の数を表示して終了コード 1 で終わり、復元前のスナップショットから戻すよう案内します。
- `system_settings` はインポートした上で、`site_url` / `base_url` / `filemanager_path` / `rb_base_dir` / `fixed_site_url` / `manager_url_name` の 6 つを取り込み先の値に戻します。
- 成功したが注意があるとき（設定のテーブルが無く、キャッシュを作り直さなかったとき）は、`Import completed...` の後に `Warning: <内容>` の行を標準エラーに表示します。終了コードは 0 です。
- 以前の `Preserved ...` の行は表示しません。
- `mysqldump` が必要です。

ホスト側で `php evo.php` が `pdo_mysql` 不在になる環境では、`docker compose exec <app-service> php evo.php ...` を使ってください。

## 追加したコマンドの場所

`manager/includes/cli/commands/` 配下に `command-name.php` が生成されます。
