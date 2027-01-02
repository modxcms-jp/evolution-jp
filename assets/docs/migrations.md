# マイグレーション

DB のスキーマと、設定・データの移行（アップグレードの処理）の仕組みと書き方、アップグレードでサイト側のコードの書き換えが要る差。サイトを管理する人と、マイグレーションを書く開発者の両方が読む。

CLI の使い方の詳細は [`manager/includes/cli/README.md`](../../manager/includes/cli/README.md)、古い版の DB を作って確かめる道具は [`.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md`](../../.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md) を正とする。ここでは参照する。

## 仕組みの全体

用語:

- **マイグレーション**: DB を 1 段階だけ新しい形にする処理。1 本が PHP ファイル 1 つで、SQL だけでなく設定値の書き換えなども書ける。適用したものは記録の表に 1 行ずつ残り、2 回は流れない。
- **ランナー**: まだ適用していないマイグレーションを、ファイル名の順に流して記録する仕組み（`EvoMigrator`。`manager/includes/migrator.class.inc.php`）。
- **baseline**: ランナーを入れる前の DB を、今の最終形にそろえる最初のマイグレーション（`00000000_baseline.php`）。1.0.0J 以降のどの版の DB からでも、この 1 本で今の形になる。
- **最終形**: 今の版を新規インストールした直後の DB の形。

構成:

| 要素 | 場所 | 役割 |
| --- | --- | --- |
| マイグレーション | `manager/includes/migrations/` | 版依存のアップグレード処理の置き場所は、ここだけ |
| 記録の表 | `{prefix}migrations`（既定の接頭辞で `modx_migrations`） | 適用した ID と時刻（`id`・`applied_at`）。定義はランナーだけが持ち、`create_tables.sql` には書かない。文字セットと照合順序は `system_settings` にそろえて作る |
| ランナー | `manager/includes/migrator.class.inc.php` | 未適用を名前順に流して記録する。`GET_LOCK()` で同時に 2 回走らせない（30 秒待って取れなければ失敗）。アップデーターは、流してから記録するまでのあいだはロックを持たない（記録は重なっても壊れない） |
| 補助 | `manager/includes/migration_helper.class.inc.php` | マイグレーションの関数に渡される `EvoMigrationHelper` |
| CLI | `php evo.php migrate` / `migrate:status` / `make:migration` | 使い方は CLI の README |
| 最終形の定義 | `manager/includes/setup/create_tables.sql`、`manager/includes/setup/system_eventnames.sql` | 表の定義とイベント名。毎回そろえる。新規インストールもアップデートも、ここだけを読む |
| 新規インストールの初期データ | `manager/includes/setup/default_settings.sql`、`manager/includes/setup/default_settings_custom.sql`、`manager/includes/setup/sample_data.sql` | システム設定・管理者・ロール・最初の文書とテンプレートの初期値と、サンプルサイトの文書。新規インストールだけが読む（アップデートは読まない） |

`system_eventnames.sql` に同梱のイベントを足すときは、1000 より小さい空き番号を使う。1001 以上は AUTO_INCREMENT で利用者の独自イベントに割り当てられる領域なので、同梱では使わない。

既存のサイトを上げる手順の並びは `EvoSetup::upgrade()`（`manager/includes/setup.class.inc.php`）の 1 か所にあり、Web のアップデーター（`install/`）と CLI の `php evo.php migrate` が同じこの処理を呼ぶ。順序は次のとおり。

1. InnoDB でない本体の表の確かめ（残っていれば、何も変えずに中断する。変換はこの手順の外、その前に行う。Web はアップデーターの「変換の段」、CLI は `--convert-innodb`。下の「テーブルのエンジン（InnoDB）」）
2. 時差の直し方の適用（時差と PHP の時間帯から時間帯を決められないサイトで、直し方が渡されたときだけ。Web はオプション画面の選択、CLI は `--offset-timezone` の値を渡す（`manager/includes/cli/README.md`））
3. ランナー（未適用のマイグレーションを流す。この時点では記録しない）
4. `manager/includes/setup/create_tables.sql`（`CREATE TABLE IF NOT EXISTS`。新しい表を作る）
5. イベント名の同期（`manager/includes/setup/system_eventnames.sql`）
6. utf8mb4 への変換（Web はオプション画面の選択、CLI は `--convert-utf8mb4` / `--skip-utf8mb4`）。変換を選ばせるのは、文字セットが utf8mb4 でない本体の表（utf8・latin1 など）があるときだけ。変換すると、その表に加えて、照合順序が `utf8mb4_general_ci` でない本体の表もそろえ、すべて `utf8mb4_general_ci` にする（一部だけ変えると、表をまたいで比べる SQL が Illegal mix of collations になるため）。Web と CLI は、変換する表と、照合順序だけをそろえる表を分けて挙げる。文字セットがすでにすべて utf8mb4 で照合順序だけが違うサイト（MySQL 8 の既定の `utf8mb4_0900_ai_ci`、`utf8mb4_bin` など）は、選ばせず、表も DB の既定も変えない。日本語は正しく入り、変えると並び順や比較が変わって戻せないため。見立ての正本は `EvoMigrator::utf8mb4Plan()` の 1 か所で、Web の一覧・CLI の止まる条件・変換の処理が同じこれを使う
7. ここまでの SQL に失敗があれば、ここで終える
8. `config.inc.php` の書き直し
9. 同梱の要素の入れ直し
10. 全文書の非公開の印（`privateweb`・`privatemgr`）の計算し直し
11. エラーが無ければ、言語ごとに違う文面の設定の補い、管理画面のテーマの切り替え（下の「RevoStyle から AuroraFlow への切り替え」）、`settings_version` の更新、流したマイグレーションの記録（`recordApplied()`）。記録するまではアップデート待ちのままなので、公開側は止まったまま
12. エラーが無ければ、`.htaccess` の確かめ（Web は無ければ置き、規則が無ければ足す。CLI は `--base-url` でサイトの設置場所を渡したときだけ Web と同じ。渡さなければ書き換えずに、無い・規則が無いときに警告する）
13. キャッシュの後片付け

Web と CLI の違いは、`upgrade()` に渡すオプション（utf8mb4 への変換・時差の直し方・入れ直す要素の選択・`.htaccess` を書き換えるか・RevoStyle を切り替えるか）と、結果の出し方（画面か、1 行ずつの表示か）、ログの書き先（インストールのログか、システムログか）だけ。手順のメソッドは画面に何も出さず、セッションも読まない。手順が読む表の定義・イベント名・`config.inc.php` の雛形と、SQL を流すクラス（`EvoSqlParser`）・utf8mb4 と InnoDB への変換のクラス（`EvoUtf8mb4Converter`・`EvoInnodbConverter`）は `manager/includes/` にあるので、`install/` を消したサイトも CLI で上げられる。

### RevoStyle から AuroraFlow への切り替え

`settings_version` が 1.3.3 以前で、`manager_theme` が `RevoStyle` のサイト（システム設定か、ユーザーごとの設定（`user_settings`）のどちらか）は、管理画面のテーマを `AuroraFlow` に切り替える（#2358）。替えるのは、システム設定と、`RevoStyle` を選んでいるユーザーごとの設定の両方。判定は `EvoRevoStyleSwitch::pending()`（`manager/includes/revostyle_switch.class.inc.php`）の 1 か所で、オプションの画面の出し分けと `upgrade()` が使う。

- Web: オプションの画面で、変更するか・しないかを 1 つの問いで選ぶ（既定は変更する）。オプションの画面を通らずに処理の画面へ来たときは変更しない
- CLI: 聞かずに変更し、`Switched the manager theme from RevoStyle to AuroraFlow (system setting: yes, users: 2)` のように、システム設定を替えたかと替えたユーザーの数を表示して、システムログに残す

`AuroraFlow` のフォルダー（`style.php`）がないとき、設定を読み書きできないときは変更せず、警告を表示して先へ進む。上げたあとは `settings_version` が上がるので、変更しないを選んだサイトにも二度は聞かない。

ランナーを先に流すのは、列の長さを縮める処理（`alias` 245、`name` 191）を utf8mb4 への変換より前に済ませないと、索引の長さの上限で変換が失敗するため、また、古い形の `site_revision` を baseline が消してから `create_tables.sql` が今の形（`site_drafts`）で作るため。

新規インストールでは、ランナーでマイグレーションを流さず、すべてを適用済みとして記録する（`markAllApplied()`）。記録は既存のサイトを上げるときと同じく、エラーが無いときだけ行う。新規インストールの DB は最初から最終形なので、流す必要がない。新規インストールの手順の並びは `EvoSetup::install()` の 1 か所にあり、Web のインストーラーの実行の段が画面で選んだ値を、CLI の `php evo.php install` がオプションと環境変数の値を渡して呼ぶ（CLI の使い方は `manager/includes/cli/README.md` の `install` の段落）。その前の確かめ（DB への接続・DB 名と接頭辞・事前の確かめの行・管理者の値）も、どちらも `EvoInstallPreflight` を通る。順序は次のとおり。

1. 同梱の要素の見立て
2. DB の既定の文字セット（下の「DB の既定の文字セット」）
3. `manager/includes/setup/create_tables.sql`
4. 初期設定（`default_settings.sql`、あれば `default_settings_custom.sql`）
5. ここまでに失敗が無ければ、イベント名の同期
6. ここまでの SQL に失敗があれば、この実行で作った表だけを消して終える（前からあった表には触れない。表の一覧を読めなければ何も消さない）。`config.inc.php` は書かない
7. `config.inc.php` を書く（書けなければエラーに数えて先へ進む）
8. `site_id` と、呼ぶ側が渡したときだけサイトの URL（`fixed_site_url`。Web はインストールしたときの URL、CLI は `--site-url` の値。どちらも `.env` で `SITE_URL` を決めているときは渡さない）
9. 同梱の要素
10. サンプルサイトを選んだときは `sample_data.sql`。失敗したら、ここで終える
11. 全文書の非公開の印の計算し直し
12. エラーが無ければ、言語ごとに違う文面の設定の補いと、すべてのマイグレーションの記録（`markAllApplied()`）。`settings_version` は `'0'`（未保存）のまま
13. エラーが無ければ、`.htaccess` の確かめ（Web はアップデートと同じく、無ければ置き、規則が無ければ足す。CLI は `--base-url` を渡したときだけ同じことをし、渡さなければ書き換えずに状態を知らせる）
14. キャッシュの後片付け

途中で終えたとき（手順 6・10・12 の記録の失敗）は、後片付けをしない。手順 10 と 12 で終えたサイトは、マイグレーションが記録されずアップデート待ちのまま残る（手順 7 で書けていれば `config.inc.php` も残る）。

ランナーは、キャッシュを消さない。消すのは `EvoSetup` の後片付け（`cleanupCaches()`。Web のインストーラー・アップデーターも CLI の `migrate` も、最後に通る）。時刻を過ぎた予約を次の公開側のリクエストで反映させる形で消す（`clearCache(['reflectDueSchedules' => true])`。`assets/docs/cache-mechanism.md` の「TTL と失効」）。

### テーブルのエンジン（InnoDB）

本体のテーブル（`EvoMigrator::coreTables()` に並ぶもの。接頭辞つき）は InnoDB（`ROW_FORMAT=DYNAMIC`）にそろえる。新規インストールは、`create_tables.sql` の各表を `EvoSqlParser` が InnoDB で作り、記録の表（`ensureTable()`）も InnoDB で作る。MyISAM の表が残る古いサイトは、アップデーター（変換の段）か CLI の `php evo.php migrate --convert-innodb` が、マイグレーションを流す前に InnoDB に変換する。そのため、マイグレーションは必ず InnoDB の本体の表の上で流れる。

- **変換の段**: アップデーターの状態確認（summary）と実行（install）のあいだに、InnoDB でない本体の表があるときだけ入る専用の段（`action=convert`）。オプションの画面には、変換する表の数・表ごとの大きさと合計・時間の目安が知らせとして出る（選ぶ欄は無い。変換は省けない）。画面は表を 1 つずつ `install/convert.innodb.php`（JSON の入口。`op=convert` で 1 表を変換、`op=status` で残りと進みを読む）に送り、プログレスバー（済んだ表の大きさの割合）と、済んだ表・残りの表を出す。全部済むと実行の段へ自動で進む。ブラウザを閉じても、アップデーターを開き直せば残りの表から続く。
- **表の中の進み**: 変換中の表の進みは、読める DB だけ出る。全体のバーは済んだ表の大きさの割合なので、大きな表を変換しているあいだは止まって見える。その間の進みは、別の「このテーブルの中の進み」で出る（MariaDB は段階が変わると 0% に戻ることがある）。
  - MariaDB は `INFORMATION_SCHEMA.PROCESSLIST` の `PROGRESS` を読む。
  - MySQL は `performance_schema` の `stage/sql/copy to tmp table` を読む。出すには、DB のユーザーが `performance_schema` を読めること（`GRANT SELECT ON performance_schema.*`）と、段階の記録が有効なこと（`setup_instruments` の `stage/sql/copy to tmp table` と、`setup_consumers` の `events_stages_current`）が要る。MySQL 5.7 の既定では有効でないので、表の中の進みの代わりに、出ない理由を 1 行出す（表ごとの進みは出る）。サーバーの設定は変えない。
- **変換の中身**: `ALTER TABLE <表> ENGINE=InnoDB ROW_FORMAT=DYNAMIC`。ALTER のあとにエンジンを読み直し、InnoDB になっていなければ失敗とする（`sql_mode` に `NO_ENGINE_SUBSTITUTION` が無いサーバーは、使えないエンジンを指定しても警告だけで進むため）。変換は `GET_LOCK()` で 1 本に限り、取れなければ `busy` を返す（別のタブや、時間切れのあとのやり直しで ALTER を重ねない）。ほかが変換している表は、画面がその表が済むまで待つ。ロックの取得・確かめ直し・ALTER は `EvoInnodbConverter::convertExclusive()` の 1 か所にあり、Web の変換の段と CLI が同じこれを使うので、両方を同時に動かしても重ならない。
- **CLI の変換**: `php evo.php migrate` は、InnoDB でない本体の表があると、`--convert-innodb` が無ければ、何も変えずに止まり、表ごとの大きさと合計、付けるオプションを出す（変換は省けないので、`--skip-` のオプションは無い）。付けると、ほかの確かめ（時差の直し方・utf8mb4 の選択・`config.inc.php` への書き込み）がすべて通ってから、`upgrade()` の前に 1 表ずつ変換し、表ごとに `Converting <表> to InnoDB (<大きさ>) ...` と `Converted <表> (<秒> s)` を出す（記録はシステムログ）。ほかの変換が動いていれば止まる。失敗すると、エラーと原因ごとの直し方を出して止まる。変換の要らないサイトで付けても何もしない。`php evo.php system:upgrade --convert-innodb` は、差し替えの前には InnoDB が使えるかだけを確かめ、変換は差し替えのあとの `migrate` に渡す。
- **変換の段を通らずに実行の段へ来たとき**: 実行の段は、InnoDB でない本体の表が残っていると、何も変更せずに中断し、表名を出す（マイグレーションにも、時差の直しにも進まない）。アップデーターを最初からやり直す。
- **InnoDB が使えない DB**: 状態確認の点検（「InnoDB が使えるか」）で止まる。新規インストールも同じ。CLI は `--convert-innodb` を付けたとき、変換の前に止まる。
- **拡張のテーブル**: 拡張が作った表（接頭辞つきだが本体の一覧に無い表）は変換しない。MyISAM のまま残る。手で変換するときは、DB の道具で次を流す（`modx_ext_table` は実際の表名に置き換える）。MyISAM でしか作れない形の表では失敗することがあるので、バックアップを取ってから行う。

  ```sql
  ALTER TABLE modx_ext_table ENGINE=InnoDB ROW_FORMAT=DYNAMIC;
  ```

マイグレーションがトランザクションを使えるのは、この変換のあとだけ。複数の `INSERT`・`UPDATE`・`DELETE`（DML）を 1 つにまとめたいときは、`START TRANSACTION` から `COMMIT` までで囲み、失敗したら `ROLLBACK` してよい（補助の `exec()` で発行する。例は `manager/includes/migration_helper.class.inc.php` の `START TRANSACTION`）。`CREATE`・`ALTER`・`DROP` などの DDL は、InnoDB でも暗黙のコミットが起きて戻せない。DDL は、冪等に書いて流し直せるようにする（下の「決まり」）。

### DB の既定の文字セット

接続の `SET CHARACTER SET utf8mb4` は、`character_set_connection` を DB の既定の文字セットにする。DB の既定が latin1 などのままだと、表が utf8mb4 でも日本語が `?` で保存される。そのため、DB の既定を utf8mb4 にする処理を `EvoUtf8mb4Converter::convertDb()` の 1 つに置き、2 か所から呼ぶ。

- 既存のサイトを上げるときの変換（上の手順 6。`EvoSetup::convertToUtf8mb4()`）: 利用者が変換を選び、表を 1 つでも変えたとき（DB の既定がすでに `utf8mb4_general_ci` なら何もしない）、`ALTER DATABASE ... COLLATE utf8mb4_general_ci` にする
- 新規インストール: 選んだ文字セットが utf8mb4 で、DB の既定がそうでないとき、表を作る前に、選んだ照合順序で既定を utf8mb4 にする（`EvoSetup::prepareDatabaseDefault()`）。既定がすでに utf8mb4 なら何もしない（照合順序も変えない）。この変更は既存の表に影響せず、これから作る表の既定だけが変わる

`convertDb()` は `ALTER DATABASE` だけを行い、成否を返す。接続の文字セットには触れない。更新の変換では、接続は `config.inc.php` の文字セットで済んでいて、`db()->charset` はセッションの値（表の照合順序から割り出した値）なので、ここで接続をやり直すと、接続が途中から別の文字セットになりうる。新規インストールだけが、変更が成功したあとに `DBAPI::applyConnectionCharset()`（`connect()` と同じ処理）で `SET CHARACTER SET` をやり直し、`character_set_connection` を新しい既定にそろえる。変更の前後の既定はインストールのログに残る。`ALTER DATABASE` の権限が無いなど変更できないときは、インストールを止めず、結果の画面とログで知らせる。

既定を変えると、この DB に `SET CHARACTER SET` でつなぐ接続の文字セットも変わる（同じ DB を共用している別のサイトを含む）。既存の表の中身は変わらない。

アップデートで変換を断ったサイトや、権限が無くて変えられなかったサイトは、ダッシュボードの設定チェック（`config_check.inc.php`）が、`config.inc.php` で Unicode の接続を指定しているのに `@@character_set_connection` が Unicode でないときに警告する。直し方は、DB の管理者が `ALTER DATABASE` を実行すること。表がすでに utf8mb4 のサイト（1.2 で新規インストールしたもの、照合順序だけが違うものなど）は、更新の変換で表を変えないので DB の既定も変わらず、この警告が残りうる。接続の方法（`SET NAMES` への変更など）は、今動いているサイトの動きが変わるため変えない。

## マイグレーションの書き方

### 作り方

```bash
php evo.php make:migration add_example_column
```

`manager/includes/migrations/<YYYYMMDD_HHMMSS>_<説明>.php` に雛形ができる。

- ID は `YYYYMMDD_HHMMSS_説明` で、ファイル名から `.php` を除いたもの。説明は英小文字・数字・`_`（`make:migration` の説明は 84 文字まで）。ID の上限は 100 文字（記録の表の列と同じ）。超える ID があるとランナーは流す前に止まる。
- ランナーが読むファイルは `00000000_baseline.php` か、`\d{8}_\d{6}_[a-z0-9_]+.php`（日付・時刻・説明）に合うものだけ。時刻の無い ID は `00000000_baseline` だけに使う。
- 適用の順は ID の名前順。同じ日に 2 本足したときの順は、時刻が決める。
- ロールバック（down）は作らない。上げる方向だけ。

ファイルは、関数を 1 つ返す。

```php
<?php

return static function (EvoMigrationHelper $m) {
    // ...
};
```

`static` にするのは、関数が `$this` に結び付いたり、ファイルの変数がランナーの変数を書き換えたりしないようにするため。

### 決まり

- **冪等に書く**: 何度流しても、1 回目のあとは何も変わらないようにする。`INFORMATION_SCHEMA`・`SHOW INDEX`・`IF NOT EXISTS` などの存在確認や、最終形との比較を省かない。Web のアップデーターでも CLI の `migrate` でも、あとの手順（`create_tables.sql`・utf8mb4 への変換など）が失敗すると、その回に流したマイグレーションも記録されず、次の実行で全部流し直されるため。
- **どこで止まっても流し直せるように書く**: 時間切れや強制終了で、どの SQL の直後で止まってもよいようにする。「列を足せたときだけ値を入れる」のように、前の SQL の結果を次の SQL の実行の条件にしない（列だけができて、流し直しても値が入らない）。済んだかは DB の今の状態で決める。ロールの権限の列は `addRolePermissionColumn()` で足す（NULL 可で足し、NULL の行だけに値を入れてから `NOT NULL` にする）。
- **表を作るのは `create_tables.sql` だけ**: マイグレーションは既にある表を変えるだけにする。表が無ければ何もしない。新しい表の定義が 1 か所で済み、ランナーが先に動いても問題にならない。表の名前を変えるときは、前の表を最終形にして改名する。新しい形に入らない行を残す表は、`CREATE TABLE … LIKE` で作ってよい（例: `20261230_200000_convert_site_revision_to_site_drafts.php`）。
- **同じ変更を両方に書く**: 列や索引を変えるときは、マイグレーション（既存のサイトを上げる）と `create_tables.sql`（新規インストール）の両方に同じ変更を入れる。上げたあとの DB と新規インストールの DB が同じ形になることが、この仕組みの前提。
- **ゴミ箱の行も直す**: エレメントのゴミ箱（`element_trash`・`element_trash_relations`）は、元の行と関連の行を JSON で持つ。戻すときは今ある列だけを書き、増えた列は既定値になる。エレメントの表と関連の表の、列や表の名前・値の意味を変えるマイグレーションは、ゴミ箱の行も同じように直す。
- **版の条件を書かない**: 「1.2.0 より古ければ」のような版の比較は置かない。条件は DB とファイルの状態（列があるか、値が古い既定値と同じか）で決める。前の版が分からないサイトも同じに扱える。
- **利用者の設定を上書きしない**: 利用者が選んだ値（テーマ・エディタ・外した権限など）は、書き換えない。直すときは、古い既定値のままの行だけを対象にする。例外として、同梱物の入れ替えで名前だけが変わった値は、同じ選択として新しい名前に移してよい（例: `20261107_130000_rename_tinymce_editor_setting.php` の使用エディター `TinyMCE` → `TinyMCE7`、`20261214_100000_rename_language_setting_values.php` の言語 `japanese-utf8` → `ja`・`english` → `en`。移さない値は書き換えずに警告を残す）。もう 1 つの例外は、廃止した設定の行を値を問わず消すこと（例: `20261219_100000_retire_topmenu_settings.php`。これまでの既定値と同じなら情報のログ、利用者が変えた値は元の値を警告のログに残す。行は、どのコードも読まないので残さない）。さらにもう 1 つは、権限の依存に合わないロールの権限を外すこと（`20261207_140000_normalize_role_permission_dependencies.php`。要る権限の無い権限だけを 0 にし、足さない。全ロールを回して外し、ロールごとにログへ書く処理は `EvoMigrationHelper::removeUnmetRolePermissions()`。依存の表に辺を足したら、`20261207_150000_normalize_role_permission_dependencies_empty_trash.php` の形で 1 本足す。流れた時点の表で外すので、辺を足す前に直したい配布の値は、`20261207_140000` より前の ID のマイグレーションで直す。例: `20261207_135900`）。利用者の値を変えるので、外したロールと権限を `log()`（警告）と設定の確認で知らせる。
- **利用者のデータを消さない**: 機能を廃止して表が要らなくなっても、利用者が入れたデータ（行）が残っていれば、表を消さずに残し、要らなければ削除してよいことを `log()` で書く。消すのは空のときだけにする。アップグレードでは利用者に確認できない（CLI の `migrate` には画面が無い）ため。列も同じで、利用者が入れた値（既定値以外）がある列は残す。ただし、廃止した機能の権限の列（ロールの印）は利用者のデータとは見なさず、値を問わず消す（例: `20261207_120000_drop_retired_metatag_columns.php` の `manage_metatags`）。残した表はどのコードも読まないので、上の「同じ変更を両方に書く」の前提の例外として、上げたあとの DB にだけ残ってよい（例: `20261107_112600_retire_manager_messages.php` の `user_messages`）。
- **配布から外したファイルは、一覧に足して消す**: 上書きで更新したサイトには、配布から外したファイルが残る。`EvoRetiredFiles::groups()` に、過去の版が配布していたファイルを足し、新しいマイグレーションから `removeRetiredFiles()` を呼ぶ。消すのは一覧のファイルと空になったフォルダーだけで、利用者が足したファイルは消さない（その場合フォルダーは残る）。フォルダーやファイルがシンボリックリンクなら触らない（`file-storage.md`）。一覧のファイルが残っていれば、設定の確認の画面（`config_check.inc.php`）が同じ一覧で知らせる。既に配った一覧の中身は変えない（例: `20261126_120000_remove_old_file_browser.php` の `mcpuk`）。同梱の要素（`assets/snippets/`・`plugins/`・`modules/` の下で、今も同梱しているもの）のファイルを配布から外すと、一覧にも `.github/scripts/retired-files-keep.php`（残すものと理由）にも無い間は `retired-files-lint.php`（CI）が失敗する。利用者が名前で呼べる設定・拡張と、過去の同梱の本体が読むファイルは、残すほうに書く。要素ごと外すときと、ほかの場所のファイルは検査しないので、自分で確かめる。
- **ログは補助の `log()` で**: 値に秘密（パスワード、SMTP の設定など）や利用者のデータを入れない。
- **失敗は `EvoMigrationException` で投げる**: ログは取らず投げるだけ。ランナーが ID を足して 1 回だけ記録し、そのマイグレーションを記録せずに止める。補助の `exec()` は、エラーがあれば例外を投げる。
- **DB にある同梱物の入れ替えが要る版**: 同梱プラグインのコードなど、DB に入っている同梱物を入れ替える必要がある版は、その版のマイグレーションに入れ替えを書く。マイグレーションがあれば未適用として数えられ、アップデーターへ送られる。入れ替えは `EvoElementInstaller`（`manager/includes/element_installer.class.inc.php`）を呼ぶ: `EvoElementManifest::fromFile()` で各要素のディレクトリの `manifest.json` を読み、`install($manifest)` に渡す（`install()` が書く列 `body_source` は `20261230_210000_run_bundled_elements_from_files` が足すので、`install()` を呼ぶマイグレーションの ID はそれより後にする。同梱のプラグインは、同名の有効な行を同じ ID のまま更新する。`install()` は `plan()` の見立てを見ないので、有効な行の無いプラグイン（利用者が無効にしたもの）も有効にする。足したくなければ、先に `plan()` の `status` が `user_disabled` でないことを確かめる。手直しした要素も同梱のファイルの実行に切り替える（手直しした本体は列に残る）ので、同じく `user_modified` でないことを確かめる。`assets/docs/element-manifest.md` の「インストーラー」）。`version` を上げるだけの入れ替えは任意の更新で、この決まりの代わりにはならない（[同梱の要素の manifest.json](#同梱の要素の-manifestjson)を見る）。
- **大きな表の `ALTER` は時間がかかる**: 列の型の変更や索引の追加は、行の多い表で時間がかかる。時間のかかる処理は、かかった秒数を `log()` に残す。

SQL の値は、実行の直前に `db()->escape()` か `(int)` で安全化する（`database.md` の「以前からある API のエスケープ」）。補助の中で値を無害化しているのは `setting()` などの設定の読み書きで、それ以外の `exec()` に渡す SQL は呼ぶ側が安全化する。

### 補助の主な API

`EvoMigrationHelper` の主なものを挙げる。全部の引数は `manager/includes/migration_helper.class.inc.php` を見る。

| 分類 | メソッド |
| --- | --- |
| 実行 | `exec($sql, $summary = null)`（失敗で例外。`$summary` を渡すと SQL の代わりにそれをログと例外に出す。値を含む SQL に使う）、`rows($sql, $summary = null)`、`table($name)`（接頭辞つきの表名） |
| 存在確認 | `tableExists`・`columnExists`・`column`・`index`・`indexExists`・`indexColumns`・`primaryKey` |
| 列・索引 | `addColumn`（足したら true）、`addRolePermissionColumn($column, $after, $value)`（ロールの権限の列を足し、今あるロールに `$value` の値を入れる。列が `NOT NULL` なら何もしない）、`modifyColumn`（最終形と違うときだけ変える）、`syncPrimaryKey`、`addIndex`、`dropIndexIfExists`・`dropColumnIfExists`・`dropTableIfExists` |
| 文字セット | `tableCharsetQuery($where)`（静的。表の名前・照合順序・文字セットを引く SELECT）、`tableCollation`（表の文字セットと照合順序。表が無ければ null、表があるのに文字セットを求められなければ例外）、`matchTableCollation($table, $source)`（`$source` の表にそろえる。変えたら true） |
| データ | `removeDuplicates($table, $keyColumns, $keepRule)`（主キー・UNIQUE を付ける前に重複行を消す） |
| ファイル | `removeRetiredFiles($group)`（配布から外したファイルを消す。一覧は `EvoRetiredFiles::groups()`。消せなければ警告のログを残し、残っているあいだは設定の確認の画面も知らせる） |
| 設定 | `setting`・`hasSetting`・`saveSetting`・`deleteSetting` |
| ログ | `log($message, array $context = [], $type = 1)` |

## アップデート待ちの判定

「アップデートが済んでいないか」の判定は `EvoMigrator::updatePending()` の 1 つだけ。次のどちらかに当たれば、アップデート待ちになる。

- 未適用のマイグレーションがある（`hasPending()`）
- DB の `settings_version` が本体のバージョン（`version.inc.php` の `$modx_version`）と違う。`release-` と末尾の `J` を外した文字列で比べ、大小は見ない（保守ブランチとの行き来でも、違えば上げる手順を通す）。`settings_version` が `'0'` か空（新規インストールのあと設定を保存していない、または行が無い）は、違いとして扱わない

バージョンの違いは、「このコードのバージョンで、上げる手順（`EvoSetup::upgrade()`）が済んでいない」印になる。マイグレーションが無いリリースでも、バージョンが上がれば、アップデーターか `php evo.php migrate` を通すまでアップデート待ちになる（公開側は 503）。リリースのたびにバージョンは上がるので、ファイルを上書きした直後から、上げる手順を通すまで公開側は 503 になる。マイグレーションだけを流して残りの手順を行わなかったサイト（#2277 より前の CLI の `migrate` で上げたサイト）も、これで見分けて上げ直せる。

この判定で拾えないサイトが 2 つある。`settings_version` が `'0'` か空のまま（新規インストールのあと一度も設定を保存していない）のサイトは、マイグレーションの無いリリースでは待ちにならない。#2277 より前の CLI の `migrate` で上げたあとにシステム設定を保存したサイトは、`settings_version` が上がっているので待ちにならない（足りない表などを直すには、Web のアップデーターを直接開いて通す）。

次の場所が同じ判定を使う。以下の「未適用があれば」は、この判定が真のときを指す。

- 公開側（`manager/includes/update_guard.php`）: 未適用があればメンテナンスの表示（HTTP 503）を返す。呼ぶ位置は `index.php` の `executeParser()` より前。表示の文言は、管理画面の表示と同じく管理画面の言語の設定（`manager_language`）の言語ファイルから引く（`update_in_progress_title`・`update_in_progress_site_message`）。言語の名前が言語のコードに変わった（#2144）あとも、マイグレーションが設定値を移し終わるまでは旧い名前が残るので、この表示と管理画面のアップデート待ちの表示の 2 つだけは、`evo_update_pending_lexicon()` が旧い名前を読み替える。設定を読めないときは英語
- 管理画面の入口（`manager()->isUpdatePending()`）: 未適用があればアップデーター（`install/`）へ送る。settings 権限のある人は、`install/` があればアップデーターへ送られ、無ければアップデーターを置いて実行するよう案内される。ほかの人には、`install/` の有無に関わらずメンテナンスの表示を出す。
- 管理画面のプラグイン: 未適用があっても自動では止めない。ログイン画面とログインの処理で動かすのは、画面に欄を足してログインの処理で確かめるプラグイン（2 段階認証・パスワードの再設定など）を、待ちの間も通すため。旧版のプラグインが壊れていてアップデーターへ進めないときの抜け方は、`events-and-plugins.md` の「プラグインが失敗したとき」を参照する（ログイン後はセーフモード、ログインする前に止まるときは DB でそのプラグインを無効にしてからアップデーターを流す）。
- `php evo.php health:check`: 未適用の件数（`Database migrations`）と、`settings_version` と本体のバージョンの違い（`Database upgraded to this version`）を表示する。
- `php evo.php migrate`: アップデート待ちのときだけ、上げる手順を行う。

記録の表や `settings_version` が読めないときは、止める側に倒す（待ちあり、として扱う）。公開側のリクエストごとに、ファイルの一覧（`glob()` 1 回）と記録の表の SELECT 1 回を行い、未適用が無いときだけ `system_settings` の 1 行を読む SELECT が 1 回加わる。公開側ではこの時点でシステム設定をまだ読んでいないので、本体のバージョンは `EvoMigrator::codeVersion()` が `version.inc.php` から読む。

`index.php` の先頭近くにある、コードとキャッシュの版が同じなら DB を見ずにページのキャッシュを返す早い返し方は、ページのキャッシュの互換のための判定で、アップデート待ちの判定ではない。未適用があっても、アップデートの前に作られたページが返ることがある。

`settings_version`（システム設定）は、「システム設定を保存した版、または上げる手順を通した版」。上のアップデート待ちの判定と、新規インストール後にまだ保存していない（`'0'` か空）サイトの初回に設定画面へ案内する判定に使う。版の表示（メニュー・システム情報・バックアップの名前・`health:check`）はコードの版（`$modx_version`）を使う。上げる手順（`EvoSetup::updateSettingsVersion()`）が、マイグレーションの記録の直前に `settings_version` をコードの版へ上げる。新規インストールは `'0'` のまま残す。

## 同梱の要素の manifest.json

同梱のスニペット・プラグイン・モジュール・チャンク・テンプレート・TV は、`assets/<種類のディレクトリ>/<名前>/manifest.json`（`assets/snippets/ditto/manifest.json` など）と、その `file` の本体（`snippet.php`・`plugin.php`・`module.php`・`chunk.html`・`template.html`。TV は本体なし）から DB に入る。書き方は `element-manifest.md`。アップデーターは、manifest.json の `version` が DB の版と同じなら、その要素を入れ直さない。違えば入れ直す（同梱の要素は同じ行を更新し、本体の列は書かない。同梱でない要素は、スニペット・モジュールは同名の行を上書きし、プラグインは有効な同名の行を無効にして控えとして残し、新しい行を入れる）。ただし、同梱のスニペット・プラグイン・モジュールで DB の本体が手直しされたものは、利用者が選ばない限り入れ直さない。

- 本体のファイルは、処理をファイルに置いてよい。スニペットなら `snippet.php` に `return include MODX_BASE_PATH . 'assets/snippets/<名前>/snippet.<名前>.php';` の 1 行だけを書き、処理は別のファイルに置く。直しがファイルの置き換えで届き、DB の入れ直しを待たない（例: `assets/snippets/eform/`、`assets/snippets/weblogin/`）
- `version` は要素自身の版（SemVer）にする。本体のファイルか manifest.json（`version`・`properties`・`eventsSince` を除く）を変えたら上げる（アップデーターに DB を作り直させる印にもなる）。処理を別のファイルに置いた要素は、そのファイルだけの直しでは本体のファイルを変えなくてよい。そのため `version` はファイルの版より古いことがある。要素の今の版はファイル側で分かる。`properties`（プロパティの定義）は、実行時に manifest.json から読むので、変えても入れ直しは要らない（キャッシュを消すと反映される。`cache-mechanism.md`）
- アップデーターは、入れ直すかを、DB の版（`version` の列）と manifest.json の `version` の文字列が同じかで決める（`EvoElementInstaller::plan()`。違うときの手直しの扱いは下の項目）。大小では比べない。旧い書き方の版（`2.1.4r2`・`1.3`）は、マイグレーション（`20261207_170000_element_manifest_properties`）が説明文の先頭から `version` の列へ `normalizeVersion()` で直して移すので、直した版（`2.1.4+r2`・`1.3.0`）と同じになる（アップデーターはマイグレーションより先に比べるため、`version` の列が空の行は説明文の先頭から読む）。保守ブランチ（1.2 系など）で manifest.json を変えるときは、`main` と同じ文字列を使わない（同じだと、どちらかで入れ直しが起きない）。例: `main` の eForm が `1.4.5` なら、1.2 系で直した版に `1.4.5` を使わず、`main` が次に使う版（`1.4.6` など）とも重ならない版にする
- 本体のファイルや manifest.json を変えたのに `version` が同じだと、`.github/scripts/element-version-lint.php`（CI の Element version lint）が、`release-*` タグのうち今の版以下で一番新しいものと比べて落とす。タグに manifest.json が無い要素は、manifest.json が main に入った時点（マージコミット）の中身と比べる。比べる側の manifest.json が無い（まだコミットしていない・取り出せない）、JSON が壊れている、`version` が無い要素は飛ばし、比べた数と飛ばした数・一覧を出力する。基準にする `release-*` タグが無いときは、検査を飛ばさず終了コード 2 で落とす
- 同梱のスニペット・プラグイン・モジュールは、入れ直す前に DB の本体を見る。同梱のどのバージョンとも違えば手直しとみなし（`user_modified`）、利用者が選ばない限り上書きしない（`element-manifest.md` の「手直しの見分け」）。`body_source` が `file` の行は本体の列を実行しないので、見ない。入れ直すかを決める比較は `version` だけで、本体が違っても `version` が同じなら入れ直さない
- 同梱の要素の本体を変えたときと、本体の違う `release-*` タグを足したときは、`php .github/scripts/bundled-element-bodies.php` を流して `manager/includes/setup/bundled_element_bodies.php` を作り直す。`element-version-lint.php` は、比べるタグの本体が今の本体にも一覧にも無ければ落とす
- `version` での入れ替えは、利用者が `/install/` を通したときにだけ起きる任意の更新で、未適用のマイグレーションが無ければアップデーターへ送られない。通さないサイトでは、古い DB のコードが動き続ける。そのため `snippet.*.php` などが読むファイルの入口（関数の名前と引数、前提にする変数）は保つ。保てない変更は、上の「DB にある同梱物の入れ替えが要る版」の決まりに従い、マイグレーションで入れ替える
- テンプレート・TV・チャンクは、既定ではアップデートで入れ直さない（`upgrade` が `false`。新規インストールだけ入れる）。要素ごとに manifest.json の `upgrade` で変えられる。`upgrade: false` の要素は、アップデーターのオプション画面にも出さない。チャンクで `upgrade: true` のものは、スニペットなどと同じく `version` の列と manifest.json の版を比べ、同じなら入れ直さない。テンプレート・TV も、`upgrade: true` と書いたものは同じ扱いになる（同梱のテンプレート・TV は書いていないので、入れ直さない）。
- コードが 1.3.0J 以降の同梱のものと同じで `manifest_path` が空の行（1.3 で「複製」して作ったものなど）は、マイグレーション（`20261209_120000_link_bundled_element_copies`）が、同じ種類の同梱の manifest.json に結びつける。本体を PHP のトークンにし、コメント・DocBlock・空白・開始タグを除いた並びを、manifest.json の本体（`body()`）の並びと比べる（名前は比べない）。同じなら `manifest_path` を入れ、`properties` を `carryOverValues()` で作り直して設定値を引き継ぐ。`version` は変えない。コードを変えた行・自作の要素・1.3.0J より前の同梱のコードの複製は触らない。結びつかない複製は、既定値が渡らず、入口の守りで止まる（Ditto・Wayfinder・eForm・TopicPath・WebLogin・QuickManager+・ManagerManager。`element-manifest.md`）
- アップグレードで要素を入れ直すかどうかは、インストーラーのオプション画面のチェックでも決まる（既定はチェックあり。利用者が無効にしたプラグイン・ゴミ箱にある要素・手直しされた要素は、はじめから外す。`install/actions/options.php`、`EvoElementInstaller::isSelected()`）。チェックを外した要素は、上の「`version` が違う」「上書きする」場合でも入れ直さない
- 外から入れた旧い雛形（`assets/<種類のディレクトリ>/` の `*.install_base.tpl`。先頭の DocBlock に定義を書いたもの）も、インストーラーは `EvoLegacyDocblock` で読んで入れる。同じ種類・同じ `elementName` の manifest.json があるとき、manifest.json のあるディレクトリにあるときは、雛形のほうを使わない。同梱の旧い雛形 13 件は配布から外したので、上書きで更新したサイトからは `manager/includes/migrations/20261207_160000_remove_element_install_base_files.php` が消す
- 同梱の要素の行は、`body_source` が `file` なら DB の本体でなく同梱のファイルを実行する（`element-manifest.md` の「本体の実行」）。`20261230_210000_run_bundled_elements_from_files` は、同梱の manifest.json につながる行のうち、本体が今の同梱と同じものだけを `file` にする（過去のバージョンの本体と手直しは `db` のまま）。ゴミ箱の行は直さない（`body_source` の無い行は `db` として戻り、今の本体の列で動く）

## 利用者がアップデートするとき

1. ファイルを差し替える。`manager/` だけでなく、ルートの `index.php` も必ず差し替える。1.2 系と未リリースの `main` の古い `index.php` は、今は無い `manager/includes/version_mismatch_guard.php` を読み込むため、`manager/` だけを新しくして古い `index.php` が残ると、公開側が HTTP 500 になる（古いガードのファイルが残っていれば読み込めるが、今の判定は使われず、未適用があっても公開側は止まらない）。
2. `install/` を置いて、アップデーターで上げる。settings 権限のある人が管理画面にログインした状態で、`/install/?action=mode` から最後まで進める（ログインしていないとログインを求める表示、権限が無いと権限が無い旨の表示になり、アップデーターは動かない）。
3. アップデーターは、InnoDB への変換（InnoDB でない本体の表があるときだけ、変換の段を通る）のあと、上の「仕組みの全体」の順に処理し、最後にキャッシュを消す。

ファイルだけを差し替えて `install/` を置かないと、未適用があるあいだ、公開側はメンテナンスの表示になる。管理画面では、settings 権限のある人に、アップデーター（`install/`）を置くか `php evo.php migrate` を実行するよう案内が出る（`update_upload_installer_message`）。

settings 権限のある人がいないと、管理画面からはアップデーターへ案内されず、`/install/` を直接開いてもアップデーターは動かない。DB でロールに `settings` の権限を戻してから管理画面を開き直すと、アップデーターへ送られる（権限は管理画面を開くたびに読み直される）。

手順 2 の代わりに、CLI の `php evo.php migrate` でも上げられる。アップデート待ちのときに、アップデーターと同じ手順を最後まで行う（使い方と表示は CLI の README）。Web のアップデーターと同じく 1.0.0J 以降の DB が対象で（baseline を通していない 1.2 系以前の DB も、Web と同じ `EvoSetup::upgrade()` の中で baseline から流す）、開発中に足したマイグレーションを流すときも同じコマンドを使う。次のときは、何も変えずに止まる。

- 1.0.0J より古い DB: 上げない（`EvoMigrator::isUnsupportedOldDb()`。Web のアップデーターの入口も同じ確かめで止める）。今のコードの起動時のクエリが止まるため
- InnoDB でない本体の表が残っているのに、`--convert-innodb` を付けていない: 表ごとの大きさと合計を出す。付けると変換してから上げる（上の「テーブルのエンジン（InnoDB）」の「CLI の変換」）
- 時差と PHP の時間帯から時間帯を決められない（移し替えのマイグレーションが未適用のサイトだけ）のに、`--offset-timezone` を付けていない、またはそのサイトで選べない値を付けた: 判定に使った時差と PHP の時間帯、選べる値、時差があるときは直し方ごとのいちばん近い予約が動く日時を出す（`EvoOffsetTimezone::failureMessage()`・`scheduleHint()`）。値を付けて流し直す。既定の直し方を黙って当てない
- utf8mb4 への変換の対象の表（文字セットが utf8mb4 でない本体の表。上の手順 6）があるのに、`--convert-utf8mb4` も `--skip-utf8mb4` も付けていない: 変換は時間がかかり、text 系の列の型が広がって戻せない（下の「既知の差」）ので、選ばせる。対象が無ければ何も付けずに進む
- `config.inc.php` を書けない: ウェブサーバーと同じユーザーで実行する

手順 1 と 2 は、`php evo.php system:upgrade` でまとめて行える（このコマンドを含む版、1.4 以降が入ったサイトから）。リリースの取得、DB とファイルのバックアップ、`manager/`・`install/`・ルートのファイル・`assets/` の差し替え、続けて新しいコードの `php evo.php migrate`（手順 2 の代わり）まで行い、途中で失敗したらファイルを自動で戻す。`install/` は、サイトにあるときだけ差し替える（無いサイトには置かない）。使い方・オプション・戻し方は CLI の README（`manager/includes/cli/README.md`）を参照する。手順の正本はこの節に残し、README には繰り返さない。

`ONLINE_UPDATE=apply` のサイトでは、管理画面の「システムアップデート」からも手順 1 を行える。DB とファイルの控えを取って差し替え、手順 2 のアップデーターを開く（`install/` の無いサイトには置く）。対象のサーバー・失敗したとき・残る控えは `online-update.md` の「画面からのアップデート」、FTP だけで元に戻す手順は `manager/includes/lang/ja/update_recovery.txt` を参照する。

CLI はサイトの設置場所を知らないので、`--base-url=<設置場所>`（`/` や `/sub/`）を渡したときだけ、Web のアップデーターと同じく `.htaccess` を置く・規則を足す（渡さないと `RewriteBase` を誤るため、書き換えない）。渡さなければ、無い・書き換えの規則が無いときに、このオプションを案内する警告を出す。アップデート待ちでないときも、渡せば `.htaccess` の手順だけを行うので、警告を見てから付け直せばよい。管理画面のテーマが RevoStyle のサイトは、聞かずに AuroraFlow に変更する（上の「RevoStyle から AuroraFlow への切り替え」）。入れ直す要素は選べない（Web のオプション画面の既定と同じで、利用者が無効にしたプラグインは入れない）。時差の直し方は `--offset-timezone` で選ぶ（上の止まる条件）。

## 止まったとき

ログの場所:

- システムログ: `temp/logs/system/YYYY/MM/`（JSONLines。`php evo.php log:tail` / `log:search` で読める。ファイルの形は `file-storage.md` の「ログのファイルの形」）。マイグレーションの失敗は、ID とエラーがここに残る。
- インストールのログ: `temp/logs/install/YYYY/MM/`。アップデーターの進行と、適用したマイグレーションの ID（`Migrations applied`）が残る。CLI の `migrate` は、同じ文をシステムログ（出どころ `Upgrade`）に残す。

よくある止まり方:

- **長い値で止まる**: 列を縮めるとき（`site_content.alias` を 245 文字、`documentgroup_names`・`membergroup_names`・`webgroup_names` の `name` を 191 文字）に、収まらない値があると、何も変えずに止まる。該当する行の一覧（表・列・上限・行の ID・今の長さ）が、アップデーターの画面とシステムログに出る。DB の道具か `php evo.php db:query` で値を短くしてから、アップデーターをやり直す。
- **新規インストールの途中の失敗**: 新規インストールが途中で失敗したときは、アップデーター（`install/`）をもう一度通す。
- **ロック**: ほかの処理が走っていて 30 秒待っても取れないと、失敗になる。ほかのアップデーターや `migrate` が走っていないか確かめて、やり直す。
- **途中の失敗**: あとの手順が失敗すると、その回に流したマイグレーションも記録されず、次の実行で全部流し直される。原因を直して、アップデーターか `php evo.php migrate` をやり直せばよい（どちらで止まっても、どちらでもやり直せる）。冪等に書いてあるので、途中まで進んだ変更があっても流し直せる。ただし DDL（`ALTER` など）は暗黙のコミットで戻せない（上の「テーブルのエンジン（InnoDB）」）。
- **InnoDB への変換で止まる**: 変換の段が、失敗したテーブル・データベースのエラー・原因ごとの直し方を出して止まる（次のテーブルには進まず、実行の段にも進まない。同じ内容がインストールのログにも残る）。ALTER は新しい表へ写してから入れ替えるので、失敗したテーブルは元の MyISAM のまま残る。原因を直して、アップデーターをやり直すか、変換の段の「やり直す」を押すと、MyISAM のまま残っているテーブルから続く。CLI の `--convert-innodb` も、失敗したテーブル・エラー・直し方を出して止まり（記録はシステムログ）、`php evo.php migrate --convert-innodb` をやり直すと残りのテーブルから続く。原因と直し方は次のとおり。
  - 空き容量（`disk`）: テーブルの変換には、そのテーブルと同じ大きさの空きが要る。データベースのあるディスクの空きを増やす。
  - 権限（`privilege`）: データベースのユーザーに、そのデータベースの `ALTER`（と `CREATE`・`INSERT`・`DROP`）の権限を与える。
  - 行や索引の大きさ（`row_size`）: エラーの文で対象の列や索引を確かめて小さくする。キーや索引の長さのエラー（1071・1709・1478）は、サーバーの設定（`innodb_large_prefix`・`innodb_default_row_format` など）が原因のこともある。
  - テーブルが壊れている（`crashed`）: 開けないテーブルは、エンジンが読めないまま対象に含まれる。そのテーブルに `REPAIR TABLE` を実行してからやり直す。
  - そのほか（`other`）: エラーの文とインストールのログ（`temp/logs/install/`。CLI はシステムログ）を確かめる。
- **以前の版の一時ロックで管理画面にログインできない**: 以前の版は、ログインの失敗回数が上限に達すると `blocked` も 1 にしていた。この形の行の `blocked` は、マイグレーション `20261107_180000_unblock_legacy_temporary_login_locks` で外れる。マイグレーションの前でも、期限が過ぎていれば、正しいパスワードでログインした本人の行はその場で外れる（ログインの処理が、このマイグレーションの記録が無いあいだだけ同じ条件で外す）。このあいだにパスワードかキャプチャを 1 回間違えると、失敗回数を数え直さないので、また期限まで待つことになる。期限内なら、期限が過ぎてからログインし直す。それでもログインできないときは、念のための戻し方として、DB の道具か `php evo.php db:query` で次を流してからログインし直す。`modx_` は実際の表の接頭辞に、`5` はシステム設定の `failed_login_attempts` の値（0 か空なら 1）に置き換える。条件はマイグレーションと同じで、管理者が付けたブロックがたまたま同じ形のときは、それも外れる。

  ```sql
  UPDATE modx_user_attributes SET blocked=0
  WHERE blocked=1 AND blockeduntil<>0 AND failedlogincount>=5;
  ```

## 既知の差

- **MariaDB 11 以外で text 系の型が 1 段広がる**: MariaDB 10.4・MySQL 5.7・8.0 で、utf8mb3 のサイトを上げると、utf8mb4 への変換（`EvoSetup::convertToUtf8mb4()`。版によらない既存の処理）が、text 系の列の型を 1 段広げる（`text` → `mediumtext`、`mediumtext` → `longtext`）。新規インストールと型が違う列が 11 列残る。4 バイトの文字で容量が足りなくならないための DB の動きで、戻すと値が切れるおそれがあるので戻さない。読み書きには支障が無い。MariaDB 11 では広がらない。
- **`alias` の索引**: InnoDB の古い表（行形式が COMPACT・REDUNDANT）では、索引の長さの上限が 767 バイトで、`alias`（245 文字）全体の索引を utf8mb4 で作れない。baseline は、まず `ROW_FORMAT=DYNAMIC` にして作れるか確かめる。`DYNAMIC` にできない環境や、`DYNAMIC` にしても上限が 767 バイトの環境（MySQL 5.6 の Antelope、`innodb_large_prefix=OFF` など）では、`alias` の索引を前置き長のまま残し、ログ（種別 2）で知らせる。最終形との差になるが、動作には支障が無い。
- **`site_tmplvar_contentvalues` の FULLTEXT 索引（`value_ft_idx`）**: 新規インストールでも baseline でも作らない（最終形に無い）。MySQL の標準のパーサーは空白で語を区切るので日本語の文では働かず、コアも同梱の拡張も `MATCH ... AGAINST` を使っていない。TV の値の保存のたびに索引の更新がかかり、InnoDB の FULLTEXT に対応していない DB（MySQL 5.5 など）では `create_tables.sql` でアップデートも止まっていた。すでに作られているサイトの索引は、外部の処理が使っているかもしれないので消さない（残っていても動作には支障が無い）。

## サイトのコードの書き換えが要る差

アップデーターでは直らず、テンプレート・スニペット・プラグインなどサイト側のコードを書き換える必要がある差。

- **`doc('TV名')` が TV の値の文字列を返す**: 1.0.24J〜1.0.26J と、2024 年 2 月 11 日より前の 1.1.0J の開発版（版の表示は `1.1.0J`）の関数 `doc()`（`manager/includes/helpers.php`）は、TV のときに TV の配列（`name`・`value` など）を返していた。リリースされた 1.1.0J から後は、値の文字列を返す。古い版に合わせて `doc('TV名')['value']` と書いたコードは、文字列に添字を付けることになり、PHP 8 では `Cannot access offset of type string on string` で止まってページが HTTP 500 になる（PHP 7.4 では警告が出て、値の 1 文字めだけが返る）。
  - `doc('TV名')['value']` は `doc('TV名.value')` に書き換える。古い版でも新しい版でも値の文字列を返す。新しい版だけで動かすなら `doc('TV名')` でもよい。`value` 以外も `doc('TV名.caption')` のようにドットでつないで取れる。
  - 対象は関数の `doc()` だけ。`evo()->doc('TV名')` と `$modx->documentObject['TV名']` は今も TV の配列を返すので、`['value']` を付けたままでよい。
- **言語の名前（`japanese-utf8`・`english`）が言語のコード（`ja`・`en`）になった**: 言語ファイルの名前と `manager_language` の値（`fe_editor_lang` は消した。`deprecations.md`）。設定の値はマイグレーションが移すが、サイトのコード（`=== 'japanese-utf8'` の分岐、拡張の `lang/` の `japanese-utf8.inc.php`、Ditto・eForm の `` &language=`japanese-utf8` ``）は書き換える必要がある（Ditto・eForm の `&language` だけは、読み替えて警告で書き換えを促す。`deprecations.md` の「言語の名前」）。書き換え方は `deprecations.md` の「言語の名前」。
- **`config.inc.php` を直接読むスクリプトと、`extra.config.php` の `$this`・`$modx`**: 新しい `config.inc.php` は 8 つの値の行だけで、`setlocale()`・`extra.config.php` の読み込み・`initialize.inc.php` の読み込みを持たない（アップデーターが書き直す）。`extra.config.php` と `initialize.inc.php` は本体が読む。
  - 自作のスクリプトが `include 'manager/includes/config.inc.php';` で DB の値を得ているなら、`extra.config.php` の上書きを受けなくなり、`initialize.inc.php` も読まれない。API モードで CMS を起動して（`define('MODX_API_MODE', true); include 'index.php';`）、`db()->hostname` などから読む（`architecture.md` の「設定ファイル（config.inc.php）と起動の順」）。
  - `extra.config.php` の中の `$this`・`$modx`（`DocumentParser`）は使えない。値の上書きは変数への代入で足りる。ほかの処理は `evo()`（か `global $modx;` のあとの `$modx`）で書く。
  - 設定ファイルに手で足していた行（`ini_set()` など）は、アップデーターが書き直すときに消える。`extra.config.php` に移す。
