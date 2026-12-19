# ExecPlan: evo system:upgrade コマンド実装

## Purpose / Big Picture

サイトの管理者が `php evo.php system:upgrade` を 1 回実行すると、同じ系列の新しいリリースを GitHub から取得して検証する。続けて DB とファイルのバックアップを取り、`manager/`・`install/`・ルートのファイル・`assets/` を差し替え、`php evo.php migrate` と同じアップデートの手順（マイグレーション、表の作成、イベント名の同期、同梱の要素の入れ直し、キャッシュの削除）まで終える。ブラウザでの操作は要らない。差し替えの途中で失敗したときは、ファイルを実行前の状態に自動で戻す。

`assets/docs/migrations.md` の「利用者がアップデートするとき」に照らすと、手順 1（ファイルを差し替える）と手順 2（その代わりの `php evo.php migrate`）を 1 本にまとめる。

このコマンドを使えるのは、このコマンドを含む版（main の 1.4.0 の予定）が入ったサイトからである。

## Progress

- [x] (2026-10-31) 前提の誤り（install/ の差し替え漏れ、Latest によるダウングレード、配布 zip の構造、PHP 7.4 非対応の関数、#933 による更新の流れの変化）を受けて計画を作り直し、自己レビューの指摘（サイト固有のファイルの引き継ぎ、ジャーナルの記録の時点、入れ替えの順序、終了の経路、実行する利用者、検証手順）を反映した
- [x] (2026-12-19) 今の main に合わせて計画を直した（版と系列、`updatePending()`、#2277 の `EvoSetup::upgrade()` と `php evo.php migrate`、`withoutJ()`、`INSTALLER_FILES`、配布 zip の名前と作り、スナップショットの保存の形）
- [x] (2026-12-19) 本人の判断（DB の更新まで CLI で終える、系列をまたぐのは版を指定したときだけ、要素は DB への入れ直し、1.3 系には入れない、`--backup-zip` は #2310 に分ける）を計画に反映した
- [x] (2026-12-19) M1: 取得と確認（引数・事前確認・版の判定・リリースの選択・ダウンロード・検証・展開・確認の問い合わせ。サイトのファイルは変えない）
- [x] (2026-12-19) M2: バックアップと差し替え・自動ロールバック
- [x] (2026-12-19) M3: 差し替えのあとの DB の更新（新しいコードの `php evo.php migrate` を別のプロセスで動かす）と後片付け
- [x] (2026-12-19) M4: ドキュメントの更新と通しの検証
- [x] (2026-12-19) 検証 2 組と自己レビュー 2 回の指摘を直し、直した部分を確かめ直した

## Surprises & Discoveries

- 2026-10-31: GitHub の Latest は保守系列の `release-1.2.4J` を指す。main の版は `1.3.0rc2` で、1.3 系のリリースはまだ無い（`gh release list`）。旧計画のように Latest を取ると、1.3 のサイトが 1.2 に下がる。
- 2026-10-31: 公式の配布物は、リリースに添付された `evo-<tag>.zip` である。`.github/workflows/release.yml` が `git archive --format=zip "refs/tags/${GITHUB_REF_NAME}"` で作るので、zip の中にトップのディレクトリは無く、`manager/` などが直下にある。旧計画は、トップのディレクトリがある zipball を前提にしていた。リリースの API は、添付ファイルの `digest`（`sha256:<16 進>`）を返す。
- 2026-10-31: 配布 zip の直下にあるのは `assets/ content/ install/ manager/ temp/ index.php define-path.php evo sample.htaccess` である（`git archive origin/main | tar -t` で確認）。旧計画は `install/` を差し替えず、`content/` と `temp/` の扱いも決めていなかった。
- 2026-10-31: #933 のマージにより、未適用のマイグレーションがある間は、公開側が `manager/includes/update_guard.php` で HTTP 503 のメンテナンス表示を返す。管理画面も、settings 権限のある人をアップデーターへ案内する（`assets/docs/migrations.md`「アップデート待ちの判定」）。旧計画の「`.htaccess` を書き換えてメンテナンス化する」は、この仕組みと役割が重なる。
- 2026-10-31: `$modx_version` の書き方は系列で違う。1.2.4J では `1.2.4J`、main では `1.3.0rc2` である。PHP 7.4 の `version_compare('1.3.0J', '1.3.0rc2')` は `-1` を返すので、末尾の `J` を外さないと正しく比べられない。`version_compare('1.3.0', '1.3.0rc2')` と `version_compare('1.3.0rc2', '1.3.0rc1')` は、どちらも `1` を返す（`php:7.4-cli` で確認）。
- 2026-10-31: 旧計画のコード例にある `str_starts_with()` は PHP 8 の関数である。`manager/includes/helpers.php` に代わりの実装はあるが、既存のコマンド（`manager/includes/cli/commands/db-snapshot.php` など）にそろえて `strpos(...) === 0` を使う。
- 2026-10-31: CLI のコマンド名は、ファイル名の `-` を `:` に読み替えて一覧に出る（`manager/includes/cli/commands/help.php`）。`manager/includes/cli/commands/system-upgrade.php` は `system:upgrade` になる。既存のコマンドは、表示をすべて英語で出す。
- 2026-10-31: このコマンドを動かすのは、サイトに今入っている版のコードである。そのため、使えるのはこのコマンドを含む版（1.3.0 以降）からの更新に限られる。1.2 系のサイトは、今までどおり手で 1.3 へ上げる。
- 2026-10-31: 配布 zip の `manager/` には `.htaccess` の見本を置かない（2026-11-17 に古い `ht.access` を削除）。利用者は自分で `manager/.htaccess` を置いて、管理画面を保護することがある（Basic 認証や IP の制限）。テーマには `manager/media/style/common/config.php.sample` があり、テーマのフォルダに `config.php` を置いて使う。`manager/` を丸ごと入れ替えると、これらが知らせなく消える。
- 2026-10-31: CLI では `DocumentParser::phpError()` が `true` を返す（`manager/includes/document.parser.class.inc.php` の `phpError()`）。このため、警告のあとで `error_get_last()` を呼んでも `NULL` が返り、`rename()` や `copy()` が失敗した理由を取れない。
- 2026-10-31: `cli_export_database()` は、失敗すると `cli_usage()` を呼んで `exit` する（`manager/includes/cli/cli-helpers.php`）。呼んだ側の後片付けは飛ばされる。
- 2026-10-31: インストーラは、`manager/includes/config.inc.php` が無ければ新規インストールと判定し、アップデートのときの認証（管理者のログイン）を求めない（`install/index.php`、`install/functions.php` の `managerConfigExists()`）。`config.inc.php` が無い新しい `manager/` を先に置くと、`install/` が既にあるサイトでは、その間だけ認証なしで新規インストールに入れてしまう。
- 2026-10-31: アップデーターは `config.inc.php` を書き直し、権限を 0404 にする（`install/instprocessor.php`）。CLI を Web サーバーと別の利用者で動かすと、新しいファイルの持ち主が違ってしまい、アップデーターの書き込みや `install/` の削除に失敗する。開発用の Docker は UID を合わせているので、この問題は出ない。
- 2026-10-31: 開発用の検証環境は、作業ツリーを `/var/www/html` にマウントする。コマンドを動かすと、マウント元の作業ツリーの `manager/` が実際に移される。`manager/docker/` は配布 zip に入らない（`export-ignore`）ので、差し替えたあとの作業ツリーでは `compose.yml` が参照する `manager/docker/Dockerfile`・`php.ini` が無くなり、環境を作り直せない。
- 2026-10-31: PHP の `ZipArchive::extractTo()` は、項目の名前の `../` を自分で外して展開する。そのため、「`../` の項目で外にファイルができない」ことを確かめても、このコマンドの検査が働いたかどうかは分からない。また、`php:7.4-cli` の公式イメージには `zip` 拡張が無い。
- 2026-12-19: 版と系列が変わった。main の `version.inc.php` は `1.4.0`（`J` なし。`assets/docs/release-process.md` の「末尾の J」）。公開したリリースは `release-1.3.0J`・`1.3.1J`・`1.3.2J`（Latest、12-14）で、`release/1.3.x` の版は次の修正版の `1.3.3J`。1.4 系のリリースはまだ無い（`gh release list`）。正式版の前の版（rc など）は配布しない決まりになった。10-31 の「Latest を取ると 1.2 に下がる」「main は `1.3.0rc2`」「1.3.0 以降で使える」は、当時の事実として上に残す。
- 2026-12-19: #2277（閉）で、アップデートの手順が `EvoSetup::upgrade()`（`manager/includes/setup.class.inc.php`）の 1 か所になり、Web のアップデーターと `php evo.php migrate`（`manager/includes/cli/commands/migrate.php`）が同じ並びを呼ぶ。CLI の `migrate` は、アップデート待ちのサイトで、マイグレーション・表の作成・イベント名の同期・utf8mb4 への変換・`config.inc.php` の書き直し・同梱の要素の入れ直し・キャッシュの削除まで行う。`.htaccess` は書き換えず、状態だけを警告する。Issue #668 の 2026-12-03 のコメント「`php evo migrate` は同梱の要素を入れ直さない」は、#2277 で解消した。
- 2026-12-19: アップデート待ちの判定の正本は `EvoMigrator::updatePending()` である（`manager/includes/migrator.class.inc.php`）。未適用のマイグレーションがあるか、DB の `settings_version` が本体の版と違えば真。`update_guard.php`・管理画面・`migrate.php` がこれを使う。このため、マイグレーションの無い版へ差し替えても、`settings_version` が違うので、アップデートの手順が済むまで公開側は 503 になる（10-31 の「マイグレーションの無い版では公開側が止まらない」は、今は当たらない）。
- 2026-12-19: 同梱の要素の入れ直しは、版だけで比べる（`EvoElementInstaller::plan()` の `compare()`。状態は `new`・`update`・`same`・`user_disabled`）。利用者が本体を手で直したかを見分ける処理は無い。`EvoSetup::upgrade()` は、`elements` を渡さなければ `EvoSetup::selectedByDefault()`（利用者が無効にしたプラグインを除く）で、版の違う要素をすべて入れ直す。入れ直すと、スニペット・モジュールは本体と説明を書き換えて設定値を残し、プラグインは前の行を無効にして控えに残し、`upgrade: false` のチャンクは「名前-版」の別の行を足す（`manager/includes/element_installer.class.inc.php` の `install()` の DocBlock）。
- 2026-12-19: 差し替えを済ませたプロセスは、古い `manager/` のクラス（`EvoMigrator` など）を読み込んだままである。同じプロセスで `EvoSetup::upgrade()` を呼ぶと、新しい `setup.class.inc.php` の `require_once` が、読み込み済みの古いクラスをそのまま使い、古いコードと新しいコードが混ざる。新しいコードで手順を動かすには、別のプロセスで `evo.php` を起動し直すしかない。
- 2026-12-19: `release/1.3.x` には `setup.class.inc.php` と `version_requirement.class.inc.php` が無く、そこの `migrate` はマイグレーションを流すだけである（`git show origin/release/1.3.x:...` で確認）。このコマンドを 1.3 系に入れるには、#2277 などをまとめて持っていく必要がある。
- 2026-12-19: 配布 zip の名前は `evo-${GITHUB_REF_NAME}.zip`、つまり `evo-release-1.3.2J.zip` の形である（`release.yml`。`<tag>` はタグの名前の全体）。作り方は `.github/scripts/build-release-zip.sh` に移り、`git archive` のあとで JS・CSS のコメントと空白を落とし、フォルダーの項目（`*/`）を外す。直下は `assets content install manager temp` と `define-path.php evo.php index.php sample.htaccess`（10-31 の `evo` は今は `evo.php`）。`release-1.3.2J` の API は `digest: sha256:9e74…`、`size: 1802601` を返す（`gh api .../releases/tags/release-1.3.2J`）。
- 2026-12-19: スナップショットの保存の形が変わった。保存先のファイルは `<名前から .sql を除いたもの>.<乱数>.php` で、先頭にガードの行が付く（`EvoSnapshotStore`、`EvoGuardedFile`）。作るのは `EvoBackupManager::createSnapshot($name, ['writer' => ...])` で、CLI の `db:snapshot` は mysqldump の書き手（`cli_export_snapshot_mysqldump()`）を渡している。中身は管理画面のスナップショットと同じで、ログの表は構造だけを書く。`prune()` が消すのは自動の名前（`AUTO_NAME_PATTERN`。日付で始まる）と `pre-restore-` だけである。
- 2026-12-19: `define-path.php` は、サイトが `MODX_SITE_URL` を定義して URL を固定する場所でもある（`assets/docs/site-url.md` の「決まり方」の 1）。上書きすると、その定義が消える。
- 2026-12-19: 既存の CLI の確認は、標準入力が端末でなければ問い合わせずに止める（`log-clear.php` の `Refusing to delete without confirmation. Use --force ...`、判定は `cli_stdin_is_interactive()`）。10-31 の検証手順の `echo n | php evo.php system:upgrade ...` は、この作法では問い合わせまで届かない。
- 2026-12-19: 最低の PHP の版は `init::check_phpvar()`（`manager/includes/initialize.functions.inc.php`）に `7.4.0` と直に書いてあるだけで、配布物から機械的に読める場所が無い。1.4.0 で 8.3 へ上げる案（#2115、開）があり、要る PHP が上がった版へ差し替えると、そのサーバーではサイトが動かなくなる。
- 2026-12-19: Issue #668 の 10-18 のコメントで、「サイトのファイル一式の zip を `--backup-zip` を付けたときだけ作る」と決めてあるが、10-31 の計画に入っていなかった（#2310 に分けた）。
- 2026-12-19（実装）: `index.php` は、条件付き GET の判定のためにクロージャの中で `version.inc.php` を `include` する。そのため `initialize.inc.php` の `require_once` は公開側では読み直さず、`version.inc.php` の変数はグローバルに入らない。`$modx_php_min` を変数で受け取る形にすると、公開側だけ未定義の警告が出て、PHP の版の確認も効かなかった。
- 2026-12-19（実装）: `migrate` の事前の確かめのうち utf8mb4 の確かめは、`install/convert2utf8mb4.php` を読む。`install/` を消してあるサイトでは Fatal になる。
- 2026-12-19（実装）: 相対シンボリックリンクの `manager` を `rename()` で控えへ移すと、移した先でリンクが切れ、`is_dir()` が偽になる。
- 2026-12-19（検証）: 検証用のイメージには `mysqldump` も `pcntl` も無い。検証は `--driver=php` で行い、シグナルの確認は `pcntl` を足したコンテナで行った。
- 2026-12-19（検証）: `temp/upgrade-fixtures/` の zip を `git archive` から作ると `manager/docker/` などが無いので、引き継がないファイルが 15 件出る。配布物どうしの更新では出ない。

## Decision Log

- **決まったこと（2026-12-19、本人の判断）**
  - **DB の更新まで CLI で終える。** 差し替えのあと、新しいコードの `php evo.php migrate` を別のプロセスで動かす。`--convert-utf8mb4`・`--skip-utf8mb4` を受け取って渡し、`migrate` が止まる条件は差し替えの前に確かめる。`install/` は、実行前に無かったサイトでは終わったあとに消す。採らなかった案: 差し替えで止まり、ブラウザで `install/` を進めてもらう（進めるまで公開側が 503 のまま）。
  - **系列をまたぐ更新は、`--tag`・`--zip` で版を指定したときだけ行う。** 1.4.2 のサイトで引数なしなら 1.4 系の最新だけを選び、1.5.0 が出ていても選ばない。1.5.0 へは `--tag=release-1.5.0` で上げる。採らなかった案: 引数なしでも系列を問わず最新を選ぶ（大きい版に気づかず上がる）、系列をまたぐ更新を一切しない。
  - **同梱の要素は、ブラウザーのアップデーターと同じ既定で入れ直す。** 版の違う要素をすべて入れ直し、利用者が無効にしたプラグインは入れない。本人の確認は「ファイルの上書きではなく入れ直し（DB に登録した要素の入れ直し）なら OK」。ここで入れ直すのは DB の行（スニペットの本体など）で、処理は `migrate` が呼ぶ `EvoSetup::upgrade()` に任せる。`system:upgrade` には要素を扱う処理を足さない。DB で手直しした本体も、版が上がれば書き換わる（プラグインは前の行が無効の控えとして残る。どれも実行前のスナップショットから戻せる）。`assets/` のファイルの差し替えはこれとは別の段で、10-31 の決定のとおり、配布 zip と同じパスのファイルだけを、バックアップしてから上書きする。採らなかった案: 入れ直す要素の事前の一覧と `--dry-run`、手で直した要素を見分けて残す（見分ける処理が今は無く、作るならアップデーターの既定も変えることになる）。
  - **1.3 系（`release/1.3.x`）には入れない。** #2277 などをまとめて持っていく必要があるため（Surprises の 12-19）。1.3 のサイトは、今までどおり手で 1.4 へ上げる。
  - **`--backup-zip`（サイトのファイル一式の zip）は今回は入れない。** 10-18 のコメントの決定は #2310 に分けた（#668 のマージのあとに着手）。差し替えたファイルのバックアップと DB のスナップショットで、このコマンドが変えたものは戻せる。
- 2026-12-19 / Claude: 版の比べは、既存の `EvoVersionRequirement::withoutJ()`（`manager/includes/version_requirement.class.inc.php`）で先頭の `release-` と末尾の `J` を外してから `version_compare()` で行う。系列は `EvoVersionRequirement::coreVersion()` の先頭の 2 つの数とする。10-31 の `upgrade_normalize_version()` は作らない（`J` を外す所は 1 か所の決まり）。`php:7.4-cli` 相当（`qa-c-php74`）で、`withoutJ('release-1.3.2J')` が `1.3.2`、`version_compare('1.3.10', '1.3.9')` が `1`、`coreVersion('1.3.2J')` が `1.3.2` を返すことを確かめた。
- 2026-12-19 / Claude: 事前の確認の「アップデート待ちでない」は `EvoMigrator::updatePending()` で判定する（10-31 の `hasPending()` は取り消す）。`hasPending()` だけでは、`settings_version` の違いを見落とす。
- 2026-12-19 / Claude: `migrate.php` が `upgrade()` の前に行う「何も変えない確かめ」のうち、サイトの今の状態で決まる 4 つ（`requiresInstaller()`、`EvoSetup::nonInnodbTables()`、`EvoSetup::utf8mb4Targets()` と `--convert-utf8mb4`・`--skip-utf8mb4` の選択、`EvoSetup::configWritable()`）を、`cli-helpers.php` の 1 つの関数に移し、`migrate.php` と `system:upgrade` の両方から呼ぶ。表示の文は今の `migrate.php` のまま変えない。時差の直し方の確かめは、新しい版のマイグレーションの一覧で決まるので `migrate.php` に残す（子のプロセスが止める）。`install/` の要るファイルの確かめは、`system:upgrade` では展開した配布物の `install/` に対して、`EvoSetup::INSTALLER_FILES` の 5 つで行う。
- 2026-12-19 / Claude: 子のプロセスは `passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(MODX_BASE_PATH . 'evo.php') . ' migrate <選択>', $code)` で動かし、出力はそのまま利用者に見せる。`passthru` が使えない（`function_exists()` が偽か、`disable_functions` に入っている）か `PHP_BINARY` が空なら、事前の確認で止める。子が失敗したとき（終了コードが 0 でない）は、ファイルを自動では戻さない。`migrate` が途中まで DB を変えていることがあり、古いファイルに戻すと、古いコードが新しくなりかけた DB で動くためである。かわりに、原因を直して `php evo.php migrate` をやり直すか、ブラウザのアップデーターで進めるよう案内し、戻すときのファイルとスナップショットの場所を示す。
- 2026-12-19 / Claude: DB のバックアップは、`EvoBackupManager::createSnapshot($store->autoFilename('pre-upgrade-'), ['writer' => <db:snapshot と同じ書き手>])` で作る。管理画面のスナップショットと同じ中身・同じ保存の形になり、管理画面からそのまま戻せる。名前が日付で始まらないので `prune()` で消えない。書き手は `db-snapshot.php` の中のクロージャと同じものなので、`cli-helpers.php` に `cli_snapshot_writer($driver)` として移し、両方から使う。10-31 の `cli_export_database_file()` で `.sql` を直に書く案は取り消す（今の保存の形と合わず、ログの表のデータまで入るのは管理画面のスナップショットと違う）。
- 2026-12-19 / Claude: 確認の問い合わせは既存の作法に合わせる。`--yes` が無く、標準入力が端末でなければ（`cli_stdin_is_interactive()` が偽）、確認の内容を表示したあと `Refusing to continue without confirmation. Use --yes when STDIN is not interactive.` と出して終了コード 1 で終わり、作業用のディレクトリを消す。
- 2026-12-19 / Claude: ルートのファイルと `assets/` のファイルは、サイトのものと中身が同じ（`hash_file('sha256')` が同じ）なら書かない。バックアップとジャーナルが減り、`define-path.php` のように手を入れていることがあるファイルも、版で変わっていなければ触れない。中身が違って上書きするルートのファイルは、確認の画面に並べる。`define-path.php` には「`MODX_SITE_URL` などを足していたら、`backup/root/define-path.php` から書き戻す」と添える。
- 2026-12-19 / Claude: 新しい版が要る PHP の版を、差し替えの前に確かめる。要る版は `manager/includes/version.inc.php` の `$modx_php_min`（新設。値は `7.4.0`）の 1 か所に置き、`init::check_phpvar()` もそれを読む（`initialize.inc.php` では `check_phpvar()` が `version.inc.php` の読み込みより前にあるので、読み込みを前に移すか `check_phpvar()` の中で読む）。`system:upgrade` は、展開した配布物の `version.inc.php` から正規表現で読み、`PHP_VERSION` が下回れば止める。差し替える先は今の版より新しい版だけで、それはこの変数を足した版より新しいので、読めないときは配布物の作りが違うとして止める。#2115 で要る版を上げるときは、この変数を変える。
- 2026-12-19 / Claude: 作業用のディレクトリの名前の乱数は、10-31 の 8 文字から `EvoGuardedFile::token()`（16 バイトの 16 進、32 文字）に替え、`temp/upgrade/` に空の `index.html` も置く。`assets/docs/file-storage.md` の決まり 5 は、`.htaccess` が効かないサーバーを前提に、推測できない名前で守ることを求めるため（バックアップには `config.inc.php`・`manager/.htaccess`・前の `install/` が入る）。中のファイルは元の名前のまま置く。`config.inc.php` は `.php` なので、URL で開かれても中身は表示されない。
- 2026-10-31 / yamamoto: 引数なしで選ぶリリースは、今の版と同じ系列（`X.Y`）にある、今より新しい正式版（プレリリースを除く）のうち最も新しいものとする。系列をまたぐ更新は、利用者が版を明示したとき（`--tag`、`--zip`）だけ行う。どの経路でも、今の版以下への差し替えは中止する。代替案の「`--tag` を必須にする」は、日常の小さな更新でタグを調べる手間が増えるので採らない。「系列を問わず最新を取る」は、意図しない大きな更新が起きるので採らない。（2026-12-19: 本人が同じ内容で決め直した）
- 2026-10-31 / yamamoto: メンテナンス表示は `manager/includes/update_guard.php` に任せ、`.htaccess` には触れない。Apache 以外のサーバーやサブディレクトリのサイトでも同じように動き、解除を忘れることもない。マイグレーションの無い版へ上げるときは公開側が止まらないが、その版のコードは今の DB でそのまま動くので、止めなくてよい。旧計画の `.htaccess` の書き換えは取り消す。（2026-12-19: 今は `settings_version` の違いでも止まる。Surprises の 12-19）
- 2026-10-31 / yamamoto: ExecPlan は同じファイルを書き直す。Issue #668 からの参照はそのままにし、旧版は git の履歴に残す。
- 2026-10-31 / yamamoto（Claude が起案）: 取得するのは、リリースに添付された `evo-<tag>.zip`（利用者が手で入れるときと同じ配布物。例 `evo-release-1.3.2J.zip`）とする。API が返す `digest` の sha256 と一致しなければ中止する。zipball は使わない。
- 2026-10-31 / yamamoto（Claude が起案）: `--zip=<パス>` で、手元の配布 zip を使えるようにする。外へ通信できないサーバーで使うためと、まだ存在しない版を作って検証するためである。このときは sha256 を表示するだけで、照合はしない（照合する相手が無い）。利用者が版を明示したものとして、`--tag` と同じく系列をまたいでよい。
- 2026-10-31 / yamamoto（Claude が起案）: 差し替えの対象は次の 4 つとする。`content/` と `temp/` は利用者のデータと作業用の領域なので、触れない。配布 zip の直下にこの 5 つのディレクトリ（`assets content install manager temp`）以外のディレクトリがあれば、想定外の構成として止める（配布物の作りが変わったら、このコマンドも合わせて直す）。
  - `manager/`: 丸ごと入れ替える。古い版にだけあるファイルが残ると、読み込みの順によっては古いコードが動くため。
  - `install/`: 丸ごと入れ替える。無ければ置く。
  - 配布 zip の直下にあるファイル: 上書きする。`.htaccess` という名前のものは扱わない。
  - `assets/`: 配布 zip にあるファイルだけを上書きし、利用者が足したファイルは残す。テンプレートやスニペットなど、利用者のファイルが同じ場所にあるため。インストーラは、同梱の要素を `assets/` の各ディレクトリから読む（`EvoElementInstaller::catalog()`）。
- 2026-10-31 / yamamoto（Claude が起案）: 新しい `manager/`・`install/` へ引き継ぐサイト固有のファイルは、決まった一覧で持つ。一覧は `manager/includes/config.inc.php`、`manager/includes/extra.config.php`、`manager/.htaccess`、`manager/.user.ini`、`manager/media/style/*/config.php`、`install/install-config.php` で、あるものだけをコピーする。一覧に無く、新しい版にも無い古い `manager/`・`install/` のファイルは引き継がない。かわりに、確認の画面と完了の表示で一覧にして、バックアップの場所を示す。代替案の「新しい版に無いファイルをすべて引き継ぐ」は、古い版のコアのファイルが残り、丸ごと入れ替える意味が無くなるので採らない。
- 2026-10-31 / yamamoto（Claude が起案）: 引き継ぐファイルは、サイトへ移す前に、展開先（`package/manager/`・`package/install/`）へコピーしておく。サイトに `config.inc.php` の無い `manager/` が置かれる時間を作らないためである。展開先での準備はサイトを変えないので、ジャーナルにも記録しない。入れ替えは `manager/` を先に、`install/` を後に行う。
- 2026-10-31 / yamamoto（Claude が起案）: ディレクトリの入れ替えは、コピーではなく同じファイルシステム内の `rename()` で行う。入れ替えが一瞬で済み、戻すときも `rename()` を逆にたどるだけで済む。作業用の領域（`temp/upgrade/`）がサイトと別のファイルシステムにあると `rename()` が失敗するので、事前の確認で `stat()` の `dev` を比べて止める。
- 2026-10-31 / yamamoto（Claude が起案）: DB のバックアップは、`EvoSnapshotStore` の保存先へ `pre-upgrade-<自動の名前>.sql` として書く。（2026-12-19: 書き方は上の 12-19 の決定に置き換えた。名前と保存先はそのまま）
- 2026-10-31 / yamamoto（Claude が起案）: ファイルのバックアップ・ダウンロードした zip・展開先は、すべて `temp/upgrade/<YYYYmmdd-HHMMSS>-<乱数>/` の下に置く（2026-12-19: 乱数の長さを改めた）。`temp/upgrade/.htaccess` には `EvoSnapshotStore::HTACCESS` と同じ内容を書く（`EvoSnapshotStore::protect()` が使える）。`temp/.htaccess` とあわせて二重に守り、名前を推測しにくくする。`assets/` のバックアップは、上書きするファイルだけを取る。旧計画の「`assets/images/`・`assets/files/` を除いて丸ごと複写」は取り消す。
- 2026-10-31 / yamamoto（Claude が起案）: ロールバックはジャーナル方式とする。操作は `dir_moved`・`file_overwritten`・`file_created`・`dir_created` の 4 種で、戻し方は各操作の逆に限る。記録する時点は次のとおり。DB は自動では戻さない（ファイルを戻せば、古いコードは古い DB でそのまま動くため。差し替えの段では DB をまだ変えていない）。
  - `rename()` は一度で終わるので、成功したあとに記録する。
  - ファイルの上書きと作成は、途中まで書かれたファイルも戻せるように、操作の前に記録する。そのため戻し方は冪等にする。`file_overwritten` はバックアップから書き戻し、`file_created` はファイルがあれば消す。
- 2026-10-31 / yamamoto（Claude が起案）: 実行中のコマンドのファイルは `manager/` の中にある。入れ替えのあとに古いファイルを遅れて読み込みに行かないよう、入れ替えの処理は PHP の組み込み関数とこのファイルの関数だけで書く。`evo()->logEvent()` を呼ぶのは 2 か所だけにする。1 つは入れ替えの前の開始で、もう 1 つは、ロールバックで古い `manager/` がすべて戻ったときの失敗の記録である。戻しきれなかったときは記録しない（`send_errormail` が有効だと、メールの処理を遅れて読み込むため）。成功の記録は、このあと新しいコードの `migrate` が残す（出どころ `Upgrade`）。
- 2026-10-31 / yamamoto（Claude が起案）: 終了の経路をすべて押さえる。入れ替えの最中は `cli_usage()` も `exit` も呼ばない。最初に `register_shutdown_function()` で終了時の処理を登録し、状態の変数で次のように分ける。
  - 入れ替えの前に終わった（`exit` を含む）: 作業用のディレクトリを消す。
  - 入れ替えの最中に終わった（Fatal を含む）: ジャーナルで戻す。
  - 入れ替えが済んだ（`migrate` の実行中と完了を含む）: 何もしない。
  - 例外は `Throwable` で捕まえる。
  - 取得と入れ替えの間だけ、警告を `ErrorException` に変えるエラーハンドラを `set_error_handler()` で置き、失敗の理由を表示する。終わったら `restore_error_handler()` で戻す。
- 2026-10-31 / yamamoto（Claude が起案）: POSIX 関数が使えるサーバーでは、実行する利用者（`posix_geteuid()`）が `manager/` の持ち主（`fileowner()`）と違えば止める。新しいファイルの持ち主がずれると、`config.inc.php` を書き直せず、Web から `install/` も消せなくなるためである。止めるときは、`sudo -u <持ち主> php evo.php system:upgrade` のように持ち主で実行するよう案内する。POSIX 関数が無い環境（Windows など）では、この確認を飛ばす。引き継ぐファイルは、コピーしたあと元の権限（`fileperms()`）にそろえる。
- 2026-10-31 / yamamoto（Claude が起案）: 前回のアップデートが済んでいないときは止める。前の更新を終えてから次へ進むようにするためである。（2026-12-19: 判定は `hasPending()` から `updatePending()` に改めた）
- 2026-10-31 / yamamoto（Claude が起案）: 表示は、既存の CLI にそろえて英語にする。ブラウザのアップデーターへ案内するとき（`migrate` が失敗したとき）は、サイトの URL を決め打ちせず、「サイトの URL の後ろに `install/?action=mode`」と書く。CLI の `MODX_SITE_URL` は `http://localhost/` の仮の値であるため。
- 2026-05-06 / yamamoto: ブラウザでのアップデーター（`install/`）の操作は自動化しない（引き続き有効。`migrate` で済ませるので、画面の自動化は要らない）。
- 2026-05-06 / yamamoto: 旧計画で決めた `.htaccess.maintenance` の生成、`temp/backup/migrate/` の構成、`assets/images/`・`assets/files/` の除外、ルートの除外リスト `$rootExclude` は、2026-10-31 の判断で取り消した。
- 2026-12-19 / Claude（実装と自己レビューで、計画から変えた点）:
  - 関数は、単体テストから読めるように `cli-helpers.php` に置く。コマンドのファイルは読み込むと実行されるため。
  - `migrate` と共通の事前の確かめは、zip の展開のあとに行う。`install/` の無いサイトでは、配布物の `convert2utf8mb4.php` を読み込む必要があるため。
  - `check_phpvar()` は、`version.inc.php` の中身から `$modx_php_min` を読む（`include` しない）。
  - `manager/`・`install/` がシンボリックリンクのサイト、書き換えるファイルがリンクか書き込めないサイトは、確認の問い合わせの前に理由を出して止める。`assets/` 自体のリンクは許す。
  - 引き継ぐファイルに、phpmailer の `config.inc.php`、`manager/.htpasswd`、`manager/php.ini`、配布物に無いテーマのフォルダを足す。引き継がなかったファイルの一覧は `backup/not-carried-over.txt` に書く。
  - 差し替えるファイルは 0644、ディレクトリは 0755 を土台にし、グループは今の `manager/` に合わせる。今のモードを写すと、`manager/index.php` だけを絞ったサイトで CSS・JS が読めなくなるため。
  - 差し替えの最中は、`pcntl` があれば SIGINT・SIGTERM・SIGHUP を無視する。`pcntl` が無い環境のために、手で戻す手順を README に書く。
  - 巻き戻せたときは、作業用のディレクトリを消す。`backup/` の無い古い作業用のディレクトリは、次の実行が消す。
  - ファイルマネージャーの守る場所に `temp/upgrade` を足す（控えに `config.inc.php` が入るため）。
- 2026-12-19 / 本人: 差し替え前のファイルの控えは、`.htpasswd`・`php.ini`・`.user.ini` も含めて元の形のまま残す（PR #2313 のレビューの指摘）。フォルダーの名前が推測できず、フォルダーを移すだけで戻せるため。`assets/docs/file-storage.md` の決まり 5 に例外として書く。採らなかった案: 3 種類だけ `EvoGuardedFile` の形に変える（手で戻す手順が増える）。

## Outcomes & Retrospective

2026-12-19 に PR #2313 で main に入った。`php evo.php system:upgrade` の 1 回で、リリースの取得から DB の更新と同梱の要素の入れ直しまでを終えられる。失敗したときの自動の巻き戻し、強制終了のあとに手で戻す手順、PHP 7.4 での動作まで、使い捨ての環境で確かめた。

- 残り:
  - 1.4 系のリリースがまだ無いので、実際のリリースの zip での差し替えは確かめていない。次の版を出すときに確かめる。
  - Windows のサーバーでは確かめていない。
  - サイトのファイル一式の zip（`--backup-zip`）は #2310。
- 振り返り:
  - 引き継ぐファイルの漏れ、シンボリックリンク、権限とグループ、書き込めないファイルは、計画に表が無く、自己レビューで見つかった。サイト側の状態の違いを計画の段階で表にしておけば、直しの往復を減らせた。
  - 起動の処理（`check_phpvar()`）の変更で、公開側だけに警告が出た。公開側は `index.php` が先に `version.inc.php` を読むので、管理画面・CLI と経路が違う。worker の確認は CLI とページの応答だけで、サーバーのログを見ていなかった。

## Context and Orientation

### 用語

- **リリース**: GitHub の Releases に公開した版。タグは `release-<版>`（例 `release-1.3.2J`、1.4 からは `release-1.4.0`）。下書き（draft）は、認証なしの API には出てこない。プレリリースには `prerelease: true` が付く（今は配布しない決まり）。
- **配布 zip**: リリースに添付された `evo-<タグの名前>.zip`（例 `evo-release-1.3.2J.zip`）。`.github/scripts/build-release-zip.sh` が作り、`.gitattributes` の `export-ignore` に挙げたもの（`.github/`・`.agent/`・`.claude/`・`compose.yml`・`manager/docker/`・`README*`・`docs/`・`tests/`・`vendor/` など）は入っていない。フォルダーの項目は無く、ファイルの項目だけが並ぶ。
- **版**: `manager/includes/version.inc.php` の `$modx_version`（例 `1.4.0`、`1.3.2J`）。比べるときは `EvoVersionRequirement::withoutJ()` で `J` を外す。
- **系列**: 版の先頭 2 つの数（`1.3.2J` なら `1.3`）。
- **アップデートの手順**: `EvoSetup::upgrade()`。マイグレーション、表の作成、イベント名の同期、utf8mb4 への変換、`config.inc.php` の書き直し、同梱の要素の入れ直し、`settings_version` の更新、キャッシュの削除を行う。Web のアップデーター（管理者でログインして `/install/?action=mode`）と `php evo.php migrate` が呼ぶ。
- **アップデート待ち**: `EvoMigrator::updatePending()` が真の状態。未適用のマイグレーションがあるか、`settings_version` が本体の版と違う。この間、公開側は `update_guard.php` で 503 を返す。
- **マイグレーション**: DB を 1 段階新しくする処理（`manager/includes/migrations/`）。仕組みは `assets/docs/migrations.md` に書いてある。
- **ジャーナル**: 差し替えで行った操作を、順に記録した配列。失敗したら逆順にたどって元に戻す。
- **子のプロセス**: このコマンドの中から `passthru()` で起動する、別の `php evo.php migrate`。差し替えたあとの新しいコードで動く。
- **使い捨てのワークツリー**: 検証のためだけに作る git のワークツリー。コマンドが中のファイルを差し替えるので、検証が終わったら捨てる。

### 関係するファイル（リポジトリのルートから）

- `evo.php`: CLI の入口。`php evo.php system:upgrade` は `manager/includes/cli/commands/system-upgrade.php` を読み込む（`:` を `-` に読み替える）。コマンドのファイルでは `$args`（コマンド名より後の引数の配列）が使える。コマンドのファイルが戻ると終了コード 0 になる。
- `manager/includes/cli/bootstrap.php`: `define-path.php` で `MODX_BASE_PATH`（サイトのルート、末尾 `/` 付き）を定義し、`DocumentParser` を作って設定を読む。
- `manager/includes/cli/cli-helpers.php`: `cli_out()`・`cli_err()`・`cli_usage($message, $code = 1)`（表示して `exit`）・`cli_stdin_is_interactive()`・`cli_export_snapshot_mysqldump()`。
- `manager/includes/cli/commands/migrate.php`: CLI のアップデート。`upgrade()` の前の確かめと、出来事の表示（`migrate_print_event()`）。
- `manager/includes/cli/commands/db-snapshot.php`: スナップショットの書き手（mysqldump・php）。
- `manager/includes/setup.class.inc.php`: `EvoSetup`。`upgrade()`、`INSTALLER_FILES`、`installerFilesMissing()`、`nonInnodbTables()`、`utf8mb4Targets()`、`configWritable()`、`selectedByDefault()`、`elementPlan()`。
- `manager/includes/element_installer.class.inc.php`: `EvoElementInstaller`。`catalog()`・`plan()`・`install()`。
- `manager/includes/migrator.class.inc.php`: `EvoMigrator`。`updatePending()`・`requiresInstaller()`・`codeVersion()`。
- `manager/includes/version_requirement.class.inc.php`: `EvoVersionRequirement::withoutJ()`・`coreVersion()`。
- `manager/includes/backup_manager.class.inc.php`・`manager/includes/snapshot_store.class.inc.php`: `EvoBackupManager::createSnapshot()`・`createdPath()`、`EvoSnapshotStore::autoFilename()`・`protect()`・`HTACCESS`。
- `manager/includes/version.inc.php`: 版。
- `manager/includes/initialize.functions.inc.php`: `init::check_phpvar()`（最低の PHP の版）。
- `manager/includes/update_guard.php`: アップデート待ちのときの 503。
- `manager/includes/traits/document.parser.subparser.trait.php`: `logEvent($evtid, $type, $msg, $title = 'Parser', array $context = [])`。
- `assets/docs/migrations.md`: 利用者がアップデートするときの手順の正本（「利用者がアップデートするとき」）。
- `assets/docs/release-process.md`: 「末尾の J」。
- `assets/docs/site-url.md`: `define-path.php` の `MODX_SITE_URL`。
- `manager/includes/cli/README.md`: CLI のコマンドの説明。
- `.github/workflows/release.yml`・`.github/scripts/build-release-zip.sh`・`.github/scripts/release-required-files.txt`: 配布 zip の作り方と、必ず入るファイル。
- `.claude/skills/adaptive-validation-runner/references/environment.md`: 検証環境の立て方。

### DocumentParser とキャッシュへの影響

CLI だけの変更で、`executeParser()`・`prepareResponse()`・`parseDocumentSource()`・`postProcess()` のどこも変えない。差し替えたあとは版が変わるのでアップデート待ちになり、子のプロセスの `migrate` が終わるまで、公開側は 503 を返す。キャッシュは `EvoSetup::upgrade()` の最後の `cleanupCaches()` が消すので、このコマンドでは消さない。

### 前提

- PHP 7.4 以上で動くこと。`str_starts_with()`・`str_contains()`・`match`・名前付き引数など PHP 8 の書き方は使わない（オプションの判定は `strpos($arg, '--tag=') === 0`）。
- 必要な拡張は `zip`（`ZipArchive`）。GitHub から取るときは、さらに `allow_url_fopen=On` と、`https` のストリーム（`openssl`）が要る。開発用の Docker イメージ（`manager/docker/Dockerfile`）には、どちらも入っている。
- 子のプロセスのため、`passthru()` が使え、`PHP_BINARY` が CLI の PHP を指すこと。
- 認証なしの GitHub API は、1 時間に 60 回まで呼べる。1 回の実行で呼ぶのは 1〜2 回である。

## Plan of Work

1 つのコマンドファイル `manager/includes/cli/commands/system-upgrade.php` に、処理とその関数（`upgrade_` で始める）をまとめる。ほかのコマンドと同じく、手続きを上から順に書き、関数はファイルの末尾に置く。`migrate.php` と共有する確かめとスナップショットの書き手は `cli-helpers.php` へ移す。

実行の流れは次のとおり。サイトのファイルを変えるのは 9 からである。それより前に終わったときは、終了時の処理が作業用のディレクトリを消すだけで済む。

1. **引数を読む。** オプションは次のとおり。知らない引数は使い方を出して止める。
   - `--tag=<tag>`: 値は `^release-[0-9A-Za-z.]+$` に合わなければ止める（URL に埋め込むため）。
   - `--zip=<パス>`: `--tag` と同時には使えない。
   - `--yes`
   - `--driver=mysqldump|php`: `db:snapshot` と同じ。
   - `--convert-utf8mb4`・`--skip-utf8mb4`: 子のプロセスの `migrate` へそのまま渡す。同時には使えない。
   - `--help`: 使い方、差し替えの対象、戻し方を表示する。README は配布 zip に入らないので、ここで戻し方まで分かるようにする。
2. **終了時の処理を登録する。** `register_shutdown_function()` に、このファイルで定義した関数を渡す。状態の変数（`prepare`・`swapping`・`swapped`）で、作業用のディレクトリを消すか、ジャーナルで戻すか、何もしないかを分ける。
3. **事前に確かめる（サイトの状態）。** どれか 1 つでも満たさなければ止める。
   - サイトがインストール済みであること（`manager/includes/config.inc.php` がある）。
   - アップデート待ちでないこと（`(new EvoMigrator())->updatePending()` が偽）。真なら `This site has an unfinished update. Finish it with php evo.php migrate (or the updater, install/) first.` と出す。
   - `migrate` が止まる条件に当たらないこと（`cli-helpers.php` に移した共通の確かめ。baseline が未記録、InnoDB でない表、utf8mb4 の選択が要るのに引数が無い、`config.inc.php` に書けない）。
   - `passthru()` が使え、`PHP_BINARY` が空でないこと。
   - `ZipArchive` があること。GitHub から取るなら、`allow_url_fopen` が有効で、`stream_get_wrappers()` に `https` があること。
   - POSIX 関数があるときは、実行する利用者が `manager/` の持ち主と同じであること。
   - サイトのルート、`manager/`、`install/`（あれば）、それぞれの親に書き込めること。
   - `temp/upgrade/` を作れること（`.htaccess` と空の `index.html` を置く）。作業用の領域がサイトと同じファイルシステムにあること（`stat()` の `dev`）。
   - 同時に 2 つ動かさないよう、`temp/upgrade/.lock` を `flock(LOCK_EX | LOCK_NB)` で取れること。
4. **今の版を読む。** `EvoMigrator::codeVersion()` を使う。比べるのは `version_compare(EvoVersionRequirement::withoutJ($a), EvoVersionRequirement::withoutJ($b))`、系列は `upgrade_series($v)`（`coreVersion()` の先頭の 2 つの数）。
5. **配布 zip を手に入れる。** 取り方は引数で 3 通りに分かれる。
   - `--zip` のとき: そのファイルを作業用のディレクトリへコピーし、sha256 を表示する。
   - `--tag` のとき: タグから分かる版が今の版以下なら、通信の前に止める。そのあと `GET /repos/modxcms-jp/evolution-jp/releases/tags/<tag>` で取る。
   - どちらも無いとき: `GET /repos/modxcms-jp/evolution-jp/releases?per_page=100` から選ぶ。タグが `release-` で始まり、`prerelease` が偽で、今の版と系列が同じで、今の版より新しいもののうち、版が最も新しいものを取る。無ければ `Already up to date: <今の版> is the latest release in the <系列> series.` と表示して、終了コード 0 で終わる。
   - GitHub から取ったときは、添付ファイルのうち名前が `evo-<tag_name>.zip` のものをダウンロードする（無ければ止める）。`digest` が `sha256:` で始まれば、`hash_file('sha256')` と比べる。合えば `SHA-256 verified.` と表示し、違えば止める。`digest` が無いときは、警告を出して続ける。
   - 通信は、`file_get_contents()` と `fopen()` にストリームのコンテキストを付けて行う。付けるのは `User-Agent`、`Accept: application/vnd.github+json`、`timeout`、`ignore_errors`。応答の状態は、`$http_response_header` のうち最後の `HTTP/` 行で判定する（リダイレクトのあとの行）。
   - ダウンロードは `stream_copy_to_stream()` でファイルへ直接書き、メモリに載せない。書く前に、`disk_free_space()` で、添付ファイルの大きさの 4 倍（zip・展開先・バックアップ）が空いていることを確かめる。
6. **展開して確かめる。**
   - 展開の前に、すべての項目の名前を調べる。先頭が `/`、`\` を含む、NUL を含む、区切りに `..` がある、ドライブ名で始まる、のどれかに当たれば `Unsafe entry in zip: <名前>` と表示して止める。
   - 展開したあと、`manager/includes/version.inc.php`、`index.php`、`evo.php`、`install/index.php`、`assets/` と、`EvoSetup::INSTALLER_FILES` の 5 つ（`install/` の下）があることを確かめる。直下に、`assets content install manager temp` 以外のディレクトリがあれば止める（zip にフォルダーの項目は無いので、項目のパスの先頭から数える）。
   - 新しい版を、展開した `version.inc.php` から `upgrade_read_version()`（`$modx_version = '...'` を正規表現で取り出す。`include` しない）で読む。今の版より新しくなければ止める。`--tag` も `--zip` も無いときは、さらに系列が同じであることを確かめる。GitHub から取ったときは、タグの版と zip の中の版が同じでなければ止める。
   - 新しい版の `$modx_php_min` を同じく正規表現で読み、読めないか、`PHP_VERSION` が下回れば止める。
7. **準備する。**
   - 引き継ぐファイルを `package/manager/`・`package/install/` へコピーし、元の権限にそろえる。
   - 今の `manager/`・`install/` にあって、新しい版にも引き継ぐ一覧にも無いファイルを数える。
   - 直下のファイルと `assets/` のファイルのうち、サイトのものと中身が違うもの・サイトに無いものを数える（同じものは書かない）。
8. **確認を取る。**
   - 次を表示する。今の版 → 新しい版、取得元、差し替えの対象、上書きするルートのファイル（`define-path.php` には書き戻しの注意を添える）、引き継ぐファイル、引き継がないファイル（多ければ先頭の 20 件と件数）、`assets/` で書くファイルの数、バックアップの置き場所、このあと `php evo.php migrate` を続けて動かすこと。
   - `--yes` があれば進む。無くて、標準入力が端末でなければ、`Refusing to continue without confirmation. Use --yes when STDIN is not interactive.` と出して終了コード 1 で終わる。端末なら `Continue? [y/N]` と聞き、`y`・`yes` 以外（入力の終わりを含む）なら、`Aborted.` と表示して終了コード 1 で終わる。
9. **DB のバックアップを取る。** `EvoBackupManager::createSnapshot($store->autoFilename('pre-upgrade-'), ['writer' => cli_snapshot_writer($driver)])` で作り、`createdPath()` を控える。続けて、開始を記録する。
   - 形は `evo()->logEvent(0, 1, 'system:upgrade started', 'system:upgrade', ['from' => <今の版>, 'to' => <新しい版>, 'source' => <取得元>, 'db_backup' => <パス>, 'backup_dir' => <パス>])`。
   - ここで状態を `swapping` にする。
10. **差し替える。** ここから先の操作は、すべてジャーナルに記録する。`cli_usage()` と `exit` は呼ばない。失敗は返り値で確かめ、`RuntimeException` を投げる。
    - `manager/`: 今の `manager/` を `backup/manager/` へ移し（成功したら `dir_moved` を記録）、準備した `package/manager/` をサイトへ移す（`dir_moved`）。
    - `install/`: 今の `install/` があれば `backup/install/` へ移し（`dir_moved`）、準備した `package/install/` をサイトへ移す（`dir_moved`）。実行前に `install/` があったかを控える。
    - 配布 zip の直下にあるファイル（`.htaccess` は飛ばす。中身が同じものも飛ばす）: サイトに同じ名前のファイルがあれば、`backup/root/` へコピーする。そのあと `file_overwritten` を記録してから上書きする。サイトに無ければ、`file_created` を記録してから作る。
    - `assets/`: 展開した `assets/` の下のファイルを 1 つずつ、直下のファイルと同じ手順で扱う（バックアップは `backup/assets/<相対パス>`）。途中のディレクトリが無ければ、作る前に `dir_created` を記録する。同じパスにファイル以外のもの（ディレクトリなど）があれば失敗とする。
11. **差し替えに失敗したら戻す。** `Throwable` を捕まえる。Fatal のときは、終了時の処理が同じことを行う。
    - ジャーナルを逆順にたどる。`dir_moved` は `to` から `from` へ移す（`to` が無ければ飛ばす）。`file_overwritten` はバックアップから書き戻す。`file_created` は、ファイルがあれば消す。`dir_created` は、空なら消す。
    - 戻せなかった項目は、パスを添えて 1 つずつ表示する。
    - すべて戻せたときだけ、失敗を記録する。形は開始と同じで、`$type` は 3、`$msg` は `system:upgrade failed`、文脈に例外のメッセージを足す。
    - `Rolled back. The site files are back to <今の版>.`（戻しきれなければ `Rollback incomplete.` と、手で戻す場所）を表示し、DB のスナップショットの名前を添えて、終了コード 1 で終わる。DB はまだ変えていないので戻さない。
12. **新しいコードで DB を上げる。** 状態を `swapped` にし、展開の残り（zip と `package/`）を消して、`backup/` は残す。`Files replaced. Running php evo.php migrate with <新しい版> ...` と出して、子のプロセスで `migrate` を動かす（utf8mb4 の選択を渡す）。子の出力はそのまま出る。親はこのあと `evo()` も `logEvent()` も呼ばない。
13. **結果を出して終える。**
    - 子の終了コードが 0: 実行前に `install/` が無かったなら、置いた `install/` を消す（消せなければ、消すよう案内する）。`Upgrade finished: <今の版> -> <新しい版>.` と、戻すときのファイルの場所（`temp/upgrade/<名前>/backup/`）・DB のスナップショット（管理画面のバックアップ管理から復元できる）・問題が無ければ `temp/upgrade/<名前>/` とスナップショットは消してよいことを表示し、終了コード 0 で終わる。
    - 0 でない: ファイルは新しい版のまま残し、公開側はアップデート待ち（503）のままになる。`The files were replaced, but the database update did not finish.` と、原因を直して `php evo.php migrate` をやり直すか、サイトの URL の後ろに `install/?action=mode` を付けて開きアップデーターで進めること、元へ戻すときは `backup/` のファイルとスナップショットの両方を戻すことを表示し、終了コード 1 で終わる。

入れ替えの間（数秒）は、古いファイルと新しいファイルが混ざった状態でリクエストを受けることがある。入れ替えのあとは版が変わるので、`update_guard.php` が公開側を止める。混ざる時間を短くするため、`manager/` と `install/` は準備を済ませてから `rename()` で入れ替え、時間のかかる `assets/` は最後に回す。

Windows のサーバーでは、開いているファイルがあるとディレクトリの `rename()` が失敗することがある。その場合も、失敗としてロールバックする。Windows での動作確認は、この計画の範囲に含めない。

### この計画の範囲外

- サイトのファイル一式の zip（`--backup-zip`）: #2310（#668 のマージのあとに着手）
- `release/1.3.x` への取り込みと、1.3 系以前のサイトからの更新
- 入れ直す要素の事前の一覧・`--dry-run`・手で直した要素の見分け
- ブラウザの画面の自動化、無人での自動更新

## Concrete Steps

コマンドの検証は、必ず使い捨てのワークツリーで行う（Validation and Acceptance の「検証用の場所」）。実装のワークツリーで `--yes` を付けて実行すると、作業中の `manager/` が移されてしまう。確かめるコマンドは、使い捨てのワークツリーの検証環境で `docker compose exec -T app ...` を使って動かす。

### PR の分け方

PR は 1 本にし、Issue に紐づけた `feat/668-system-upgrade` から `main` へ出す（本文に `Closes #668`）。M1〜M4 はコミットで分ける。途中の段だけを `main` に入れると、差し替えまで進めないコマンドや、公開側を 503 のまま残すコマンドが入るためである。`migrate.php`・`db-snapshot.php` からの切り出しは動きを変えないので、最初のコミットに分けて、レビューで見分けられるようにする。

レビューの都合で分けるときは、切り出しのコミットだけを先の PR にする。その PR は Issue に紐づけないブランチ（例 `refactor/cli-upgrade-preflight`）から `Refs #668` で出す。紐づいたブランチの PR は、マージで Issue を閉じるためである。

### M1: 取得と確認

編集するファイル:

- `manager/includes/cli/commands/system-upgrade.php`（新規）
- `manager/includes/cli/cli-helpers.php`: `migrate.php` の 4 つの確かめを `cli_upgrade_preflight(?bool $convertUtf8mb4): ?string`（最初に当たった問題の文を返す。無ければ null）として移し、`db-snapshot.php` の書き手を `cli_snapshot_writer(string $driver): callable` として移す。
- `manager/includes/cli/commands/migrate.php`・`db-snapshot.php`: 移した関数を呼ぶ形にする。表示の文と終了コードは変えない。
- `manager/includes/version.inc.php`: `$modx_php_min = '7.4.0';` を足す。
- `manager/includes/initialize.functions.inc.php`（と、要るなら `initialize.inc.php`）: `check_phpvar()` が `$modx_php_min` を読むようにする。

上の流れの 1〜8 を作る。M1 の時点では、確認で進むと答えると `Swap is not implemented yet.` と表示して終わる（M2 でこの分岐を置き換える）。ここで作る関数は次のとおり。

- `upgrade_read_version($file, $name = 'modx_version')`: `$<name> = '...'` を読む。読めなければ空文字を返す。
- `upgrade_series($v)`: `X.Y` を返す。
- `upgrade_http_get($url, $saveTo = null)`: 本文を返すか、ファイルへ保存する。状態が 200 でなければ、状態の行と本文の先頭 200 文字を添えて `RuntimeException` を投げる。
- `upgrade_pick_release(array $releases, $current)`
- `upgrade_check_zip_entries(ZipArchive $zip)`
- `upgrade_site_files($managerDir, $installDir)`: 引き継ぐファイルの一覧を返す。
- `upgrade_rmdir($path)`
- `upgrade_on_shutdown()`

確かめるコマンド:

    php -l manager/includes/cli/commands/system-upgrade.php
    php evo.php system:upgrade --help
      → 使い方を表示する
    php evo.php system:upgrade
      → 1.4 系のリリースが無いあいだは "Already up to date: 1.4.0 is the latest release in the 1.4 series." と出て、終了コード 0
    php evo.php system:upgrade --tag=release-1.3.2J
      → 通信の前に、新しい版ではないとして止まる（終了コード 1）
    php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip < /dev/null
      → 1.4.0 → 1.4.1、差し替えの対象、引き継ぐファイルを表示し、"Refusing to continue without confirmation. ..." で終了コード 1。temp/upgrade/ の下に作業用のディレクトリが残らない
    php evo.php system:upgrade --zip=temp/upgrade-fixtures/evil.zip
      → "Unsafe entry in zip: ../escape.txt" と出て止まる
    php evo.php migrate
      → アップデート待ちでなければ "Nothing to migrate."（移す前と同じ）

コミット（2 つ）:

- `refactor(cli): migrate の事前の確かめとスナップショットの書き手を共通の関数に移す`（`cli-helpers.php`・`migrate.php`・`db-snapshot.php`）
- `feat(cli): system:upgrade でリリースの取得と確認までを行う`（残り）

### M2: バックアップと差し替え・自動ロールバック

編集するファイル: `manager/includes/cli/commands/system-upgrade.php`。

上の流れの 9〜11 を作る。足す関数は `upgrade_put_file($src, $dst, $backupDir, $rel, array &$journal)`（同じ中身なら何もしない → バックアップ → 記録 → 書き込み）、`upgrade_move_dir($from, $to, array &$journal)`、`upgrade_overlay_dir($srcDir, $dstDir, $backupDir, array &$journal)`、`upgrade_rollback(array $journal)`（戻せなかったパスの配列を返す）。M2 の時点では、差し替えが済んだら `Files replaced. Run php evo.php migrate next.` と出して終了コード 0 で終わる（M3 でこの分岐を置き換える）。

確かめるコマンド（使い捨てのワークツリーで）:

    php -l manager/includes/cli/commands/system-upgrade.php
    php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip --yes
      → 版・バックアップ・差し替えの経過を表示し、"Files replaced. ..."。終了コード 0
    （失敗を起こした別の使い捨てのワークツリーで同じコマンド）
      → "Rolled back. ..." と表示し、終了コード 1

コミット: `feat(cli): system:upgrade でバックアップと差し替え、失敗時の巻き戻しを行う`

### M3: 新しいコードでの DB の更新と後片付け

編集するファイル: `manager/includes/cli/commands/system-upgrade.php`。

上の流れの 12〜13 を作る。足す関数は `upgrade_run_migrate(?bool $convertUtf8mb4): int`（子のプロセスの終了コードを返す）。

確かめるコマンド（使い捨てのワークツリーで）:

    php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip --yes
      → 差し替えの経過のあと、子の "Applied 20991231_000000_upgrade_probe"・"Updated settings_version to 1.4.1"・"Cleared cache" が出て、"Upgrade finished: 1.4.0 -> 1.4.1."。終了コード 0
    php evo.php migrate:status
      → 最後の行が "<N> applied, 0 pending"

コミット: `feat(cli): system:upgrade で差し替えのあと新しいコードの migrate まで行う`

### M4: ドキュメントと通しの検証

編集するファイル: `manager/includes/cli/README.md`、`assets/docs/migrations.md`。

- CLI の README に、`system:upgrade` の使い方、オプション、差し替えの対象と引き継ぐファイル、続けて `migrate` を動かすこと、戻し方、後片付けを書く。
- `assets/docs/migrations.md` の「利用者がアップデートするとき」に、このコマンドを含む版からは `php evo.php system:upgrade` で手順 1 と、手順 2 の代わりの `php evo.php migrate` をまとめて行えることを足し、詳しくは CLI の README を参照するよう書く。手順の正本は `migrations.md` に残す。
- 利用者向けの手順（modx.jp の[アップデート方法](https://modx.jp/docs/update.html)）は、リリースのときに `release-process.md` のチェックリストで照合する。この PR では変えない。
- `/doc-audit` で、変えたドキュメントを確かめる。
- Validation and Acceptance のすべてを通す。

コミット: `docs(cli): system:upgrade の使い方とアップデートの手順を書く`

## Validation and Acceptance

### 検証用の場所

コマンドは、マウント元の作業ツリーのファイルを実際に差し替える。差し替えたあとの作業ツリーでは `manager/docker/` が無くなり、検証環境を作り直せない。そのため、場面ごとに新しい使い捨てのワークツリーを作り、終わったら環境ごと捨てる。

    ROOT=$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")
    git worktree add --detach "$ROOT/.claude/worktrees/upgrade-sandbox-<場面>" <実装のブランチ>

検証環境の立て方とインストールは、`.claude/skills/adaptive-validation-runner/references/environment.md` に従う。そのワークツリーのルートをカレントにして実行し、`EVO_VALIDATE_NAME` と `EVO_BIND_IP` は、場面ごとに、ほかのセッションと重ならない値にする。終わったら `down -v --rmi local` で環境を片付け、`git worktree remove --force` でワークツリーを消す。

### 検証用の配布 zip

まだ無い版を作る。場面ごとの使い捨てのワークツリーで、app コンテナの PHP（`zip` 拡張あり）を使って、`temp/upgrade-fixtures/`（`temp/upgrade/` とは別の場所）に作る。

1. ホストで `git archive --format=tar <実装のブランチ> | tar -x -C <使い捨てのワークツリー>/temp/upgrade-fixtures/pkg` を実行し、中身を取り出す。`.gitattributes` の `export-ignore` が効くので、配布 zip と同じファイルの並びになる（JS・CSS のコメントを落とす処理は通さないが、このコマンドの検証には関わらない）。
2. `pkg/manager/includes/version.inc.php` の版を `1.4.1` に変える。
3. 何もしないマイグレーション `pkg/manager/includes/migrations/20991231_000000_upgrade_probe.php` を置く。中身は `<?php return static function (EvoMigrationHelper $m) {};` とする。
4. 新しいファイル `pkg/assets/snippets/upgrade_probe.txt` を置く。
5. app コンテナで、`pkg` の中身を zip の直下に入れた `evo-test-1.4.1.zip` を `ZipArchive` で作る。コードは `RecursiveDirectoryIterator` で `pkg` をたどり、ファイルだけを `addFile($path, <pkg からの相対パス>)` で足していく、20 行ほどの `php -r` で書ける（配布 zip と同じく、フォルダーの項目は入れない）。
6. 悪い例として、`ZipArchive::addFromString('../escape.txt', 'x')` の 1 項目だけを入れた `evil.zip` を作る。
7. `migrate` の失敗の場面のため、3 のマイグレーションを `throw new RuntimeException('upgrade probe failed');` に変えた `evo-test-1.4.1-fail.zip` も作る。

### 成功すること（場面: success）

使い捨てのワークツリーに今の版（1.4.0）をインストールし、次の 3 つを置く。`install/` は消しておく（実行前に無いサイトの再現）。

- 利用者のファイル `assets/snippets/my_snippet.txt`
- 管理画面の保護 `manager/.htaccess`（中身は `# site protection` の 1 行）
- テーマの設定 `manager/media/style/<既定のテーマ>/config.php`

置いたら、`php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip --yes` を実行する。次のことを確かめる。

- 終了コードが 0 で、最後に `Upgrade finished: 1.4.0 -> 1.4.1.` と、戻し方・後片付けが表示される。その前に、子の `Applied 20991231_000000_upgrade_probe` と `Updated settings_version to 1.4.1` が出ている。
- 版と引き継いだファイル:
  - `manager/includes/version.inc.php` が `1.4.1` になっている。
  - `manager/.htaccess` とテーマの `config.php` が、実行前と同じ内容（`cmp` で一致）で、権限も同じ（`stat -c %a`）である。`manager/includes/config.inc.php` は、子の `migrate` が書き直すので、DB の接続の値が実行前と同じであることを確かめる。
- `assets/` と、触れないもの:
  - `assets/snippets/upgrade_probe.txt` ができていて、`assets/snippets/my_snippet.txt` が残っている。
  - `content/` と `.htaccess` は、実行前と変わらない（`sha256sum` で一致）。
  - `install/` が無い（実行前に無かったため）。
- バックアップと片付け:
  - `temp/upgrade/<名前>/backup/` に、`manager/` と、上書きした `root/`・`assets/` のファイルがある。中身が同じだったファイル（`define-path.php` など、版で変えていないもの）は `backup/root/` に無い。
  - 展開の残り（zip と `package/`）は無い。
  - `temp/upgrade/.htaccess` がある。
  - スナップショットの保存先に `pre-upgrade-` で始まるスナップショットがあり、管理画面のバックアップ管理の一覧に出る。
- 公開側と DB:
  - `curl -s -o /dev/null -w '%{http_code}' http://<サイト>/` が `200` を返す。
  - `php evo.php migrate:status` の最後の行が `<N> applied, 0 pending`。
  - `php evo.php db:query "SELECT setting_value FROM modx_system_settings WHERE setting_name='settings_version'"` が `1.4.1`。
  - `php evo.php log:search "system:upgrade"` で開始の記録が、`log:search "Upgrade path selected"` で子の記録が出る。
- 繰り返したとき: 同じ zip でもう一度実行すると、版が新しくないので止まる（終了コード 1）。

### 失敗したら戻ること

実行の前に、`find manager install assets index.php define-path.php evo.php sample.htaccess -type f -print0 | sort -z | xargs -0 sha256sum > <一時ファイル>` で一覧を取っておく。実行のあとに同じ一覧を取り、`diff` が空であること、終了コードが 1 で `Rolled back.` が表示されることを確かめる。場面は次の 2 つで、それぞれ新しい使い捨てのワークツリーで行う。

- **場面 rollback-assets（最後の段階で失敗）**: 配布 zip にある `assets/snippets/upgrade_probe.txt` と同じパスに、ディレクトリを作っておく（root でも書き込みに失敗させられる）。`manager/` と `install/` の入れ替えのあとで失敗するので、ディレクトリの入れ替えを戻せることが分かる。公開側が `200` を返すこと（`manager/` が戻り、アップデート待ちでない）と、`php evo.php log:search "system:upgrade"` で開始と失敗の記録が出ることも確かめる。子の `migrate` は動かない（`Applied` の行が出ない）。
- **場面 rollback-manager（早い段階で失敗）**: サイトの `install` を、ディレクトリではなく同じ名前の空のファイルにしておく。`manager/` を入れ替えた直後、`install/` を移すところで失敗するので、`manager/` の入れ替えを戻せることが分かる。実行の前に `manager/includes/config.inc.php` が置かれたままであることも、一覧の比較で確かめられる。

途中まで書かれたファイルを戻す動き（容量不足などで `copy()` が途中で止まる）は、実機で確実に起こす方法が無い（`ulimit -f` は PHP ごと SIGXFSZ で終わらせ、終了時の処理も走らない）。そのため、自己レビューで、`file_overwritten`・`file_created` の記録が書き込みより前にあること、戻し方が冪等であることを、コードで確かめる。

### DB の更新に失敗したとき（場面: migrate-fail）

`php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1-fail.zip --yes` を実行する。

- 子の `Migration 20991231_000000_upgrade_probe failed: upgrade probe failed` のあと、`The files were replaced, but the database update did not finish.` と、やり直し・戻し方の案内が出て、終了コード 1。
- `manager/includes/version.inc.php` は `1.4.1` のまま、`install/` は残っている。公開側は `503`。`backup/` とスナップショットは残っている。
- 案内のとおり、`backup/` のファイルを戻し、`pre-upgrade-` のスナップショットを管理画面のバックアップ管理で復元すると、公開側が `200` に戻る（戻し方の案内が足りているかを見る）。

### 事前の確認で止まること（場面: preflight）

どれも、サイトのファイルが変わらない（上の一覧の `diff` が空）ことと、作業用のディレクトリが残らないことを確かめる。

- `php evo.php db:query "UPDATE modx_system_settings SET setting_value='1.3.2J' WHERE setting_name='settings_version'"` のあとで実行すると、`This site has an unfinished update. ...` で止まる。戻すときは値を `1.4.0` にする。
- `php evo.php db:query "ALTER TABLE modx_site_htmlsnippets ENGINE=MyISAM"` のあとで実行すると、`migrate` と同じ `These core tables are not InnoDB: ...` の文で止まる。戻すときは `ENGINE=InnoDB` にする（`config.inc.php` の権限を落とす確かめ方は使えない。`EvoSetup::configWritable()` が持ち主として `0666` に変えて試すため）。
- `migrate` の確かめを移したあと、`php evo.php migrate` が、アップデート待ちのときに移す前と同じ表示と終了コードを返す（`settings_version` を上と同じく変えて流し、移す前の main と出力を比べる）。

### 取得の経路（場面: fetch）

- 引数なしでは `Already up to date` を表示する。`--tag=release-1.3.2J` では、通信の前に止まる。
- ダウンロード・選択・sha256 の照合は、使い捨てのワークツリーで版を 1.3 系に見せて確かめる。`manager/includes/version.inc.php` の版と、DB の `settings_version` の両方を `1.3.1J` にしてから（片方だけだとアップデート待ちで止まる）、`php evo.php system:upgrade < /dev/null` を実行する。`release-1.3.2J` が選ばれ、`SHA-256 verified.` が表示され、`Refusing to continue ...` のあと作業用のディレクトリが残らなければ合格とする。
- 端末での問い合わせは、`script -qc "php evo.php system:upgrade --zip=temp/upgrade-fixtures/evo-test-1.4.1.zip" /dev/null <<< n` で `Continue? [y/N]` に `n` と答え、`Aborted.` と終了コード 1、作業用のディレクトリが残らないことを見る（`script` が無いイメージでは、`docker compose exec app ...`（`-T` なし）で手で答える）。
- `evil.zip` では `Unsafe entry in zip: ../escape.txt` を表示して止まる。判定はこの表示で行う（`extractTo()` は自分で `../` を外すので、ファイルができないことだけでは判定できない）。
- 要る PHP の版: 検証用の zip の `version.inc.php` の `$modx_php_min` を `99.0.0` にした zip で、差し替えの前に止まる。

### 版の互換

成功の場面を、PHP 7.4 でも実際に動かす。手順は `.claude/skills/adaptive-validation-runner/references/environment.md` の「ほかの PHP の版で検証するとき」に従う。`php -l` だけでは、PHP 8 でしか使えない関数の混入を見つけられないためである。

## Idempotence and Recovery

- 作業用のディレクトリは、実行ごとに `temp/upgrade/<日時>-<乱数>/` で分かれる。実行を重ねても、前のバックアップを上書きしない。
- 差し替えの前（流れの 1〜9）で終わったときは、終了時の処理が作業用のディレクトリを消すので、サイトは変わらない。DB のスナップショットは残る（害は無い）。
- 差し替えの途中で終わったときは、自動で戻す。戻しきれなかった項目は、パスが表示される。そのときは、`temp/upgrade/<名前>/backup/` から手で戻す。
  - `manager/` が欠けていれば、`backup/manager/` を戻す。
  - 上書きしたファイルは、`backup/root/`・`backup/assets/` の同じ相対パスのものを、元の場所へ戻す。
- プロセスが強制終了されて（`kill -9` など）ジャーナルごと失われたときも、`backup/` を見れば、どこまで進んだかが分かる。`manager/includes/version.inc.php` の版で、入れ替えが済んだかを判断する。
- `temp/upgrade/.lock` はロックのためのファイルで、プロセスが終われば OS がロックを外す。ファイルが残っていても、次の実行の妨げにはならない。
- 差し替えのあと `migrate` が止まったり失敗したりしたときは、サイトはアップデート待ちのまま残る。原因を直して `php evo.php migrate` を流し直せば続きから進む（マイグレーションは、すべて済むまで記録しないので、流し直しで頭から当たる）。元の版へ戻すときは、`backup/` のファイルと `pre-upgrade-` のスナップショットの両方を戻す。
- `migrate` まで済んだあとに戻すときも同じく、ファイルとスナップショットの両方を戻す。

## Artifacts and Notes

- Issue: #668
- ブランチ: `feat/668-system-upgrade`（`gh issue develop` で Issue に紐づけ済み）
- PR: #2313
- 親: #2076（インストール・アップデート・要素管理基盤の再整備）
- 実装: `manager/includes/cli/commands/system-upgrade.php`（新規）、`manager/includes/cli/cli-helpers.php`、`manager/includes/cli/commands/migrate.php`、`manager/includes/cli/commands/db-snapshot.php`、`manager/includes/version.inc.php`、`manager/includes/initialize.functions.inc.php`
- ドキュメント: `manager/includes/cli/README.md`、`assets/docs/migrations.md`
- 後続: 「オンラインアップデート機構（基本設計）」（#669。#668 に依存）は、この計画の取得・検証・差し替え・ロールバックの作りを、設計の入力にする。`--backup-zip` は #2310（#668 に blocked by）
- 想定するコミット: M1〜M4 の各節に書いた 5 つ（M1 が 2 つ）

### Issue #668 の書き換え案

Issue の更新はメインのセッションが行う。題名は `evo system:upgrade コマンドで、本体のアップデートを CLI だけで終えられるようにする`。本文は次のコマンドで取り出せる（4 文字の字下げを外して出す）。

    awk '/^#### 本文/{f=1;next} /^## /{f=0} f' .agent/plans/archive/2026-12-19-evo-system-upgrade-command.md | sed 's/^    //' | sed '/./,$!d'

#### 本文

    ## 概要
    本体のアップデート（リリースの取得、DB とファイルのバックアップ、ファイルの差し替え、DB の更新、同梱の要素の入れ直し）を、`php evo.php system:upgrade` の 1 回で終えられるようにする。

    正本はこの Issue と ExecPlan（`.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`）。

    ## 背景
    更新の作業が手作業に頼っていて手順のミスが起きやすく、元に戻す手段もはっきりしていなかった。

    ## 到達条件
    - 引数なしなら、今の版と同じ系列の新しいリリースを GitHub から取得し、sha256 で照合する。系列をまたぐ更新は、`--tag` か `--zip`（手元の配布 zip）で版を指定したときだけ行う。今の版以下には差し替えない
    - 差し替えの前に、DB のスナップショットと、差し替えるファイルのバックアップを取る
    - `manager/`・`install/`・ルートのファイル・`assets/` を差し替える。`config.inc.php` などサイト固有のファイルと、利用者が `assets/` に足したファイルは残す
    - 差し替えの途中で失敗したら、ファイルを自動で元に戻す
    - 差し替えのあと、新しいコードの `php evo.php migrate` を続けて動かし、DB の更新まで終える。ブラウザでの操作は要らない
    - DB に登録された同梱の要素は、ブラウザーのアップデーターと同じ既定で入れ直す（版の違う要素が対象。利用者が無効にしたプラグインは入れない）
    - DB の更新に失敗したら、ファイルは新しい版のまま止まり、やり直し方と、ファイル・DB の戻し方を表示する

    ## やらないこと
    - ブラウザの画面の自動化、無人での自動更新
    - 1.3 系以前のサイトからの更新（コマンドが入っていないため。`release/1.3.x` にも入れない）
    - サイトのファイル一式の zip（`--backup-zip`）。#2310 で行う
    - 手で直した同梱の要素を見分けて残すこと

    ## ExecPlan
    `.agent/plans/archive/2026-12-19-evo-system-upgrade-command.md`

    ## メモ
    - 2026-10-31: 前提の誤りを受けて ExecPlan を作り直した（#980）。GitHub の Latest は使わず、同じ系列から選ぶ。`install/` も差し替える。公開側のメンテナンス表示は `update_guard.php` に任せる
    - 2026-12-19: #2277 でアップデートの手順が CLI と共通になったので、到達条件を「DB の更新まで CLI で終える」に改めた。[2026-10-18](https://github.com/modxcms-jp/evolution-jp/issues/668#issuecomment-6249047965) と [2026-12-03](https://github.com/modxcms-jp/evolution-jp/issues/668#issuecomment-7378353777) のコメントのうち、`--backup-zip` は #2310 に分け、手で直した要素の見分けは行わないと決めた

    ## 関係する Issue
    - 親: #2076
    - 依存（blocked by）: #667・#2075（どちらも閉）
    - 土台: #2277（閉。アップデートの手順の共通化）
    - 後続: #2310（`--backup-zip`）、#669（オンラインアップデート機構の基本設計）

    🤖 Generated with [Claude Code](https://claude.com/claude-code)

## Interfaces and Dependencies

- GitHub REST API: `GET https://api.github.com/repos/modxcms-jp/evolution-jp/releases?per_page=100` と `GET .../releases/tags/<tag>`。使う項目は `tag_name`・`prerelease`・`assets[].name`・`assets[].size`・`assets[].browser_download_url`・`assets[].digest`。`User-Agent` が要る。
- 配布 zip: `.github/workflows/release.yml` と `.github/scripts/build-release-zip.sh` の作り（トップのディレクトリ無し、フォルダーの項目無し、名前は `evo-<タグの名前>.zip`）。作り方が変わったら、このコマンドの展開の確認も合わせて変える。
- `EvoSetup`（`manager/includes/setup.class.inc.php`）: `INSTALLER_FILES` を展開の確認で、`nonInnodbTables()`・`utf8mb4Targets()`・`configWritable()` を事前の確認（`cli_upgrade_preflight()`）で使う。`upgrade()` は、このコマンドからは直接呼ばず、子のプロセスの `migrate` が呼ぶ。
- `manager/includes/cli/commands/migrate.php`: 子のプロセスで動かす。引数は `--convert-utf8mb4`・`--skip-utf8mb4` だけを渡す。終了コード 0 で成功とみなす。出力の形を変えるときは、このコマンドの案内も見直す。
- `EvoMigrator`（`manager/includes/migrator.class.inc.php`）: `updatePending()`・`requiresInstaller()`・`codeVersion()`。
- `EvoVersionRequirement`（`manager/includes/version_requirement.class.inc.php`）: `withoutJ()`・`coreVersion()`。`J` を外す所はここだけ。
- `EvoBackupManager`・`EvoSnapshotStore`: DB のスナップショットの作成・保存先・名前・保護の `.htaccess`。
- `manager/includes/update_guard.php`: 差し替えてから `migrate` が終わるまで公開側を止める役割。このコマンドからは呼ばない。
- インストーラ（`install/`）: `config.inc.php` の有無で新規とアップデートを分ける。引き継ぐファイルを先に置く順序は、これに合わせたもの。
- `$modx_php_min`（`manager/includes/version.inc.php`）: #2115 で最低の PHP の版を上げるときは、ここを変える。
- PHP: 7.4 以上、`zip` 拡張、`allow_url_fopen` と `openssl`（GitHub から取るとき）、`passthru()`、POSIX 関数（あれば利用者の確認に使う）。
