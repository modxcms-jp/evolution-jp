# ExecPlan: PDO移行（DBAPI改修 フェーズ1）

## Purpose / Big Picture

`db()` の中身を mysqli の直接の呼び出しから PDO（PHP の標準の DB 接続の部品）に替える。`db()->select()` などの書き方と結果は変えない。値を内部で無害化する新しい API（フェーズ2）を載せる土台にする。

## Progress

- [x] (2026-12-28) M1: 本体から mysqli の直接の利用を無くし、今の `db()` の結果を回帰テストに記録する（PR 1）
- [x] (2026-12-28) M2: `db()` の内部を PDO に切り替え、必須の拡張を `pdo_mysql` にする（PR 2）

## Surprises & Discoveries

- 2026-07-08 の版の計画は、次の点が今の main か PDO の仕様と合わなかったので書き直した
  - `$conn` を直接使う場所は `install/connection.*test.php` から `install_preflight.class.inc.php`・`setup.class.inc.php`・`cli/commands/install.php` に移っている
  - `escape(null)` は `'NULL'` ではなく `null` を返す
  - `PDO::FETCH_BOTH` の並びは mysqli の `MYSQLI_BOTH` と違うと見込まれ、`getXML()` が並びに頼っている
- `EvoSqlDump::write()` は、表の全行を 1 つの結果で読む。全行を PHP の配列にする作りだと、メモリが倍近く要る見込み
- PDO の `errorInfo()` は `lastInsertId()`・`quote()` でも消える。mysqli では消えないので、ドライバーが失敗の番号と文を控える
- mysqli の結果は `foreach` で回せる。PDO 版の結果では黙って 0 件になっていたので、例外にした

## Decision Log

- 2026-12-28 / 本人: 1.4 に入れる。1.3.x には入れない（必須の拡張が変わるため）
- 2026-12-28 / 本人: mysqli を直接触る外部のコード（`$modx->db->conn`・`mysqli_fetch_assoc($rs)`・`$rs->num_rows`・`$rs->fetch_assoc()`）の互換は残さない。使われたらエラーにして気づけるようにし、リリースノートで置き換え方を案内する
- 2026-12-28 / 本人: Eloquent のような ORM を意識した API は将来の話。今回は作らず、「接続と実行」「結果」「既存の DBAPI」を分けて、上に載せられる形にするだけにとどめる
- 2026-12-28 / 計画: `DriverInterface` と SQL の方言のメソッドは作らない。実装が 1 つしか無く、使う予定も決まっていないため
- 2026-12-28 / 計画: 値を内部で無害化する方式（プレースホルダー）は今回入れない。呼び出し側がエスケープ済みの値を渡す取り決めなので、二重エスケープになるため
- 2026-12-28 / 計画: 1 マイルストーンを 1 PR にする
- 2026-12-28 / 実装: 読んだ行を全部持つ作りをやめ、8MB までにする。1 万件・6KB の本文を 1 行ずつ読むと、最大のメモリが 84MB から 176MB に増え、上限 128MB で止まったため（mysqli の版は通る）。`dataSeek()` を使う箇所は本体に無い

## Outcomes & Retrospective

- `db()` の内部は PDO になり、`connect()` を除く公開メソッドの使い方と戻り値は変わっていない。38 件の回帰テストを、3 組の PHP と DB で確かめた
- 1 万件（約 63MB）の最大メモリは、ダンプが 96MB から 106MB、1 行ずつの読み出しが 84MB から 94MB に増えた。時間は同程度
- 検証中のスモークの失敗は、ホストのほかのコンテナの起動・停止で通信が打ち切られるためだった（#2482）。検証用のスクリプトが理由を出すようにした
- フェーズ2（値を SQL と分けて渡す新しい API）は #2484 に引き継いだ

## Context and Orientation

- `manager/includes/extenders/dbapi/mysqli.inc.php`: `DBAPI` クラス。読み込むのは `manager/includes/extenders/ex_dbapi.php` だけ
- 公開メソッドの名前・引数・戻り値の意味は変えない
- `connectError` は `ex_dbapi.php` が公開側の画面に出す。接続に失敗した理由（DB のユーザー名を含む）は、ここに入れない

## Plan of Work

`manager/includes/extenders/dbapi/` を次の 3 つにする。

- `DBAPI.php`: 既存の公開メソッド。SQL の組み立ては今のコードを移す
- `PdoMysqlDriver.php`: 接続・実行・エスケープ・エラー・挿入 ID・影響行数
- `Result.php`: 結果の読み出し

PDO への切り替えで守ること:

1. 複文（`;` でつないだ 2 つ以上の文）を無効にする。mysqli の `query()` は 1 文しか通さない
2. `PDO::ATTR_STRINGIFY_FETCHES` で、数値を今までどおり文字列で返す（PHP 8.1 以降は指定が無いと int・float になる）
3. MySQL 専用の定数は、`Pdo\Mysql`（PHP 8.4 以降）と `PDO::MYSQL_ATTR_*`（8.5 で非推奨）を 1 か所で選ぶ
4. 接続文字列に文字セットを書かない。文字セットは今の `applyConnectionCharset()` で設定する
5. `both` の並びは「番号 → 名前」にする
6. 行が尽きたら `null` を返す
7. INSERT・UPDATE・DDL は `true` を返し、`getInsertId()` は int にする
8. 結果は 1 行ずつ読む。`dataSeek()` で戻れるように読んだ行を 8MB まで持ち、超えたら手放す（そのあと前に戻ろうとしたら例外）
9. 接続に失敗した理由は `getLastError()` で返す。例外のトレースは残さない（パスワードを含みうる）
10. `Result` と `DBAPI` の `__get()` で、廃止した名前が使われたら代わりの書き方を示す例外を投げる

## Concrete Steps

### M1（PR 1）

- `manager/includes/extenders/dbapi/mysqli.inc.php`: 接続に失敗した理由を `getLastError()` で返せるようにする
- `manager/includes/install_preflight.class.inc.php`・`manager/includes/setup.class.inc.php`・`manager/includes/cli/commands/install.php`・`manager/includes/traits/document.parser.misc.trait.php`: `$conn` と `mysqli_connect_error()` を公開メソッドに替える
- `tests/Unit/InstallPreflightTest.php`: 仮の `db()` を合わせる
- `manager/docker/Dockerfile`: `pdo_mysql` を足す
- `.github/validation/db-regression.php`・`.github/validation/db-regression/expected.json`: `db()` の結果の回帰テスト。`.github/workflows/nightly-validation.yml` で流し、`assets/docs/testing.md` に書く

期待: `grep -rnE -e '->conn\b|mysqli_' manager install --include=*.php` に、`mysqli.inc.php` 以外が出ない。

### M2（PR 2）

- 上の 3 ファイルを作り、`ex_dbapi.php` の読み込み先を替え、`mysqli.inc.php` を消す
- 拡張の確認を `pdo_mysql` に替える: `manager/includes/cli/bootstrap.php`・`manager/includes/cli/commands/health-check.php`・`manager/includes/cli/commands/install.php`・`install/index.php`・`ex_dbapi.php`
- `manager/includes/setup.class.inc.php` の `database_type` を `pdo_mysql` にする
- `manager/docker/Dockerfile` から `mysqli` を外す
- `README.md`・`assets/docs/architecture.md`・`assets/docs/data-table.md`・`assets/docs/core-issues.md`・`manager/includes/cli/README.md` を直す

期待: 回帰テストが、期待値を変えずに通る。

## Validation and Acceptance

Docker で確かめる。

1. `docker exec -w /var/www/html <名前>-app php .github/validation/db-regression.php` が、PHP 7.4＋MySQL 5.7、PHP 8.4＋MariaDB 11、PHP 8.5＋MySQL 8.0 で通る
2. PHPUnit が 7.4 と 8.5 で通り、`node .github/validation/tag-regression.js` と `smoke.js` が通る
3. Web と CLI の新規インストール（接続の失敗、DB の新規作成を含む）、1.3 系からのアップデートが通る
4. 管理画面で文書の作成・更新・削除、スナップショットと復元ができる
5. 大きい `site_content` のダンプの最大メモリと、トップページの応答時間が、mysqli 版と比べて目立って悪くならない
6. `pdo_mysql` の無い環境で、公開側・CLI・インストーラーが理由を出して止まる

## Idempotence and Recovery

DB の構造は変えない。M2 の PR を revert すれば mysqli に戻る。

## Artifacts and Notes

- Issue: #677
- PR 1 のブランチ: `refactor/677-dbapi-drop-conn`
- PR 1: https://github.com/modxcms-jp/evolution-jp/pull/2469
- PR 2 のブランチ: `refactor/677-dbapi-pdo`
- PR 2: https://github.com/modxcms-jp/evolution-jp/pull/2472
- `assets/docs/core-issues.md` の「PHP のダンプの書き出し（EvoSqlDump）の設計上の制約」は、この計画では扱わない
- フェーズ2（新しい API。ORM を意識した設計）: #2484

## Interfaces and Dependencies

- PHP の拡張: `mysqli` から `pdo_mysql` に替わる
- PHP 7.4〜8.5、MySQL 5.7 以上、MariaDB で動くこと
