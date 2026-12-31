<?php

require_once __DIR__ . '/db_tables.class.inc.php';
require_once __DIR__ . '/sql_dump.class.inc.php';
require_once __DIR__ . '/snapshot_store.class.inc.php';
require_once __DIR__ . '/migrator.class.inc.php';

/**
 * スナップショットの作成と、ダンプの復元の手順を受け持つ。
 * 管理画面・CLI・$modx->snapshot() はこの手順を呼ぶ。
 * 保存先・名前・一覧・世代は EvoSnapshotStore（store()）、ダンプの形は EvoSqlDump が受け持つ。
 */
class EvoBackupManager
{
    private $store;
    private $pruned = [];

    public function __construct()
    {
        $this->store = new EvoSnapshotStore();
    }

    public function store()
    {
        return $this->store;
    }

    /**
     * スナップショットを作り、古い世代を消す。作ったファイルの名前を返す（作れなければ false）。
     * $name が空なら自動の名前にする。$options:
     * - contentsOnly: コンテンツの表だけを書く（管理画面の「コンテンツのみ」と $modx->snapshot() の target=c）
     * - writer: callable($path, array $tables, array $structureOnly): bool。書き手を替える（CLI の mysqldump）。
     *   $structureOnly の表（ログの表）は構造だけを書く。既定は EvoSqlDump
     * - keep: 残す自動の名前の世代の数（既定 EvoSnapshotStore::KEEP）。消した名前は pruned() で得る
     */
    public function createSnapshot($name = '', array $options = [])
    {
        $this->pruned = [];
        if ($name === '') {
            $name = $this->store->autoFilename();
        }
        if (!$this->store->isValidFilename($name)) {
            return false;
        }
        if (!$this->store->ensureDir()) {
            return false;
        }

        $this->extendTimeLimit();
        $tables = EvoDbTables::names();
        if (!empty($options['contentsOnly'])) {
            $tables = array_values(array_intersect($tables, self::contentTables()));
        }
        $path = $this->store->dir() . $name;
        // ログの表は、無ければ作るだけにし、データは入れない（戻した先の履歴を消さない）
        $structureOnly = self::logTables();
        if (isset($options['writer'])) {
            $written = (bool)call_user_func($options['writer'], $path, $tables, $structureOnly);
        } else {
            $written = EvoSqlDump::writeFile($path, $tables, ['drop' => true, 'structureOnly' => $structureOnly]);
        }
        if (!$written) {
            return false;
        }
        // スナップショットは FTP などで取り出すので、本体のほかのファイルと同じ権限にする（tempnam() は 0600 で作る）
        @chmod($path, evo()->newFilePermissions());

        $this->pruned = $this->store->prune($options['keep'] ?? EvoSnapshotStore::KEEP);
        return $name;
    }

    /**
     * 管理画面のダウンロード用のダンプを一時ファイルに書き、そのパスを返す。
     * このサイトの表を 1 つも選んでいなければ 'no_tables'、書けなければ 'failed' を返す（一時ファイルは残さない）。
     * 一時ファイルは、呼び出し側が送ったあとに消す（途中で止まったときは終わりの処理が消す）
     *
     * @return string 一時ファイルの絶対パス、または 'no_tables'・'failed'
     */
    public function writeDownload(array $requested, $drop)
    {
        $tables = EvoDbTables::own($requested);
        if (!$tables) {
            return 'no_tables';
        }
        $this->extendTimeLimit();
        $path = tempnam(MODX_CACHE_PATH, 'bktemp');
        if ($path === false) {
            return 'failed';
        }
        register_shutdown_function(function () use ($path) {
            if (is_file($path)) {
                @unlink($path);
            }
        });
        if (!EvoSqlDump::writeFile($path, $tables, ['drop' => (bool) $drop])) {
            if (is_file($path)) {
                unlink($path);
            }
            return 'failed';
        }
        return $path;
    }

    /**
     * ダウンロードのファイル名（日付と版）
     */
    public static function downloadName()
    {
        return sprintf(
            '%s-%s_database_backup.sql',
            strtolower(str_replace('/', '-', evo()->toDateFormat(time(), 'dateOnly'))),
            preg_replace('/[^0-9A-Za-z._-]/', '-', (string) evo()->getVersionData('version'))
        );
    }

    /**
     * 直前の createSnapshot() が世代の整理で消したファイルの名前
     */
    public function pruned()
    {
        return $this->pruned;
    }

    // 「コンテンツのみ」のスナップショットに入れる表
    private static function contentTables(): array
    {
        return array_map([EvoDbTables::class, 'name'], [
            'site_content',
            'site_htmlsnippets',
            'site_templates',
            'system_settings',
            'site_tmplvars',
            'site_tmplvar_access',
            'site_tmplvar_contentvalues',
            'site_tmplvar_templates',
        ]);
    }

    // スナップショットに構造だけを入れる表。event_log は今は作らないが、古い版から上げたサイトには残っている
    private static function logTables(): array
    {
        return array_map([EvoDbTables::class, 'name'], ['event_log', 'manager_log', 'system_cache']);
    }

    /**
     * ダンプのファイルを 1 文ずつ流して読んで戻す（ファイル全体をメモリに読まない）。
     * 書き換える前に今の DB を復元の前の控えとして保存する。$preRestore は控えの書き手（callable($path): bool。
     * 既定は createSnapshot() と同じ PHP の書き手）。環境ごとの設定（site_url など）は取り込み先の値を残し、
     * 最後にキャッシュを作り直す。ファイルを開けなければ、何もせずに read_failed を true にして返す。
     * 書き換える前にファイルを下読みし、このサイトの接頭辞で始まらない表を含むダンプ（refused = 'prefix'）と、
     * DELIMITER を含むダンプ（refused = 'delimiter'）、このサイトの DB 以外の DB を指すダンプ（refused = 'database'）は、
     * 控えも作らず何も書き換えずに断る
     */
    public function restoreFile($path, $preRestore = null)
    {
        $result = [
            'ok'                 => false,
            'executed'           => 0,
            'skipped'            => 0,
            'error'              => '',
            'failed_at'          => 0,
            'pre_restore'        => '',
            'pre_restore_failed' => false,
            'read_failed'        => false,
            'refused'            => '',
            'dump_prefix'        => null,
            'foreign_tables'     => [],
            'foreign_databases'  => [],
        ];

        // 控えを作る前に開く（世代の整理が、戻すファイルそのもの（古い控えなど）を消しても読めるように）
        $stream = is_readable($path) ? fopen($path, 'rb') : false;
        if ($stream === false) {
            $result['read_failed'] = true;
            return $result;
        }

        $this->extendTimeLimit();
        $inspected = EvoSqlDump::inspect($stream);
        if ($inspected['delimiter']) {
            fclose($stream);
            $result['refused'] = 'delimiter';
            return $result;
        }
        $foreignDatabases = self::foreignDatabases($inspected['databases']);
        if ($foreignDatabases) {
            fclose($stream);
            $result['refused'] = 'database';
            $result['foreign_databases'] = $foreignDatabases;
            return $result;
        }
        $foreign = self::foreignTables($inspected['tables']);
        if ($foreign) {
            fclose($stream);
            $result['refused'] = 'prefix';
            $result['foreign_tables'] = $foreign;
            $result['dump_prefix'] = self::dumpPrefix($foreign);
            return $result;
        }
        if (!rewind($stream)) {
            fclose($stream);
            $result['read_failed'] = true;
            return $result;
        }

        // 失敗したときに戻せるよう、書き換える前に今の DB を保存する
        $name = $this->store->autoFilename(EvoSnapshotStore::PRE_RESTORE_PREFIX);
        if ($preRestore === null) {
            $saved = $this->createSnapshot($name) !== false;
        } else {
            $saved = $this->store->ensureDir() && call_user_func($preRestore, $this->store->dir() . $name);
        }
        if (!$saved) {
            fclose($stream);
            self::reconnectIfLost();
            $result['pre_restore_failed'] = true;
            return $result;
        }
        $result['pre_restore'] = $name;
        $this->store->prune();

        $cacheTable = EvoDbTables::name('system_cache');
        if (EvoDbTables::exists($cacheTable)) {
            db()->query('TRUNCATE TABLE `' . $cacheTable . '`');
        }

        $keep = $this->getKeptSettings();
        $this->extendTimeLimit();

        if (!$this->runStatements($stream, $cacheTable, $result)) {
            // 途中で止まった DB ではキャッシュの再生成が止まりうるので、設定だけ戻す
            // （LOCK TABLES が残っていると、ロックしていない表に触れない）。つながらなければ何もできないので、控えの名前だけ返す
            if (!self::reconnectIfLost() || db()->query('UNLOCK TABLES', false) === false) {
                fclose($stream);
                return $result;
            }
            if (EvoDbTables::exists(EvoDbTables::name('system_settings'))) {
                $this->restoreSettings($keep);
                // SET AUTOCOMMIT=0 のダンプで、戻した設定が確定されずに消えないようにする
                db()->query('COMMIT', false);
            }
            fclose($stream);
            return $result;
        }
        fclose($stream);
        db()->query('UNLOCK TABLES', false);

        $this->forgetStaleMigrations($inspected['tables']);

        if (!$this->finish($keep)) {
            $result['error'] = 'system_settings or system_cache is missing; cache was not rebuilt';
        }
        $result['ok'] = true;
        return $result;
    }

    // ダンプの文を順に実行する（system_cache の表への文は飛ばす）。失敗した文があれば、そこで止めて false を返す
    // （$result に実行した数・飛ばした数・失敗の内容を入れる）
    private function runStatements($stream, string $cacheTable, array &$result): bool
    {
        // ダンプに指定が無くても、AUTO_INCREMENT の列の 0 に新しい番号が付かないようにする
        $sqlMode = (string) db()->getValue('SELECT @@SESSION.sql_mode');
        // ダンプの SET NAMES が、途中で失敗したときに残らないようにする
        $charset = db()->getRow(db()->query('SELECT @@character_set_client AS client, @@character_set_results AS results, @@collation_connection AS collation'), 'assoc');
        db()->query("SET SESSION sql_mode=TRIM(BOTH ',' FROM CONCAT(@@SESSION.sql_mode, ',NO_AUTO_VALUE_ON_ZERO'))");
        try {
            foreach (EvoSqlDump::statements($stream) as $number => $statement) {
                if (EvoSqlDump::tableOf($statement) === $cacheTable) {
                    $result['skipped']++;
                    continue;
                }
                if (db()->query($statement, false) === false) {
                    $result['error'] = db()->getLastError();
                    $result['failed_at'] = $number;
                    return false;
                }
                $result['executed']++;
            }
            return true;
        } finally {
            db()->query(sprintf("SET SESSION sql_mode='%s'", db()->escape($sqlMode)), false);
            db()->query(sprintf(
                "SET character_set_client='%s', character_set_results='%s', collation_connection='%s'",
                $charset['client'],
                $charset['results'],
                $charset['collation']
            ), false);
        }
    }

    /**
     * このサイトの DB 以外の DB を指す名前（USE・DB 名付きの表など）。このサイトの DB 名と同じものは、
     * 別の DB へ向かわないので許す（mysqldump --databases でこのサイトだけを書き出したダンプ）。DB 名は大文字小文字を区別して比べる
     */
    private static function foreignDatabases(array $databases): array
    {
        $own = (string) db()->dbname;
        return array_values(array_filter($databases, function ($database) use ($own) {
            return (string) $database !== $own;
        }));
    }

    // 途中で接続が切れていれば（1 つの文が max_allowed_packet を超えたときなど）、つなぎ直す。
    // 切れたままだと、操作ログを書けずにエラー画面になり、失敗と控えの名前を知らせられない
    private static function reconnectIfLost(): bool
    {
        if (db()->query('DO 1', false) !== false) {
            return true;
        }
        db()->disconnect();
        return (bool) db()->connect();
    }

    // 本体の表の名前（接頭辞を除いたもの）。ダンプの接頭辞を見分けるのに使う
    private const CORE_TABLES = ['system_settings', 'site_content', 'manager_users', 'site_templates'];

    // サイト全体のダンプなら必ずある表（1.2 系以前のどの版にもある、設定・コンテンツ・要素・管理ユーザーの表）。
    // ログのように、外して書き出しても、マイグレーションの流し直しで値の変わらない表は入れない
    private const WHOLE_DUMP_TABLES = [
        'system_settings', 'site_content', 'document_groups',
        'site_templates', 'site_tmplvars', 'site_tmplvar_contentvalues',
        'site_htmlsnippets', 'site_snippets', 'site_plugins', 'site_modules',
        'manager_users', 'user_attributes', 'user_roles', 'user_settings',
    ];

    /**
     * このサイトの表でない表の名前。このサイトの接頭辞で始まらない表と（大文字小文字は問わない）、
     * 本体の表の名前で終わるのに「このサイトの接頭辞 + 本体の表の名前」でない表
     * （接頭辞が重なるダンプ、例えばこのサイトが modx_ でダンプが modx_old_。接頭辞が空のサイトへの modx_ のダンプ）
     */
    private static function foreignTables(array $tables): array
    {
        $prefix = (string) db()->table_prefix;
        return array_values(array_filter($tables, function ($table) use ($prefix) {
            if (strncasecmp($table, $prefix, strlen($prefix)) !== 0) {
                return true;
            }
            foreach (self::CORE_TABLES as $core) {
                if (strcasecmp(substr($table, -strlen($core)), $core) === 0 && strcasecmp($table, $prefix . $core) !== 0) {
                    return true;
                }
            }
            return false;
        }));
    }

    // 知らせに出すダンプの接頭辞。本体の表の名前から推し量れなければ null
    private static function dumpPrefix(array $tables)
    {
        foreach (self::CORE_TABLES as $core) {
            foreach ($tables as $table) {
                if (strcasecmp(substr($table, -strlen($core)), $core) === 0) {
                    return substr($table, 0, -strlen($core));
                }
            }
        }
        return null;
    }

    /**
     * 本体とバージョンの違うサイト全体のダンプに、適用済みのマイグレーションの記録が無ければ（1.2 系以前のダンプ）、戻す前の DB の記録を消す。
     * 残すと、戻した古い表が適用済みとみなされ、アップデートで新しい形にならない。
     * 一部の表だけのダンプでは消さない。戻していない表は変換が済んでいて、流し直すと二重に変わる（予約の日時から時差を引くなど）
     */
    private function forgetStaleMigrations(array $dumpedTables): void
    {
        $dumped = array_map('strtolower', $dumpedTables);
        $records = EvoDbTables::name('migrations');
        if (in_array(strtolower($records), $dumped, true)
            || array_diff(array_map('strtolower', array_map([EvoDbTables::class, 'name'], self::WHOLE_DUMP_TABLES)), $dumped)
            || !EvoDbTables::exists($records)
            || !EvoMigrator::settingsVersionDiffers((new EvoMigrator())->settingsVersion(), EvoMigrator::codeVersion())
        ) {
            return;
        }
        db()->query('DELETE FROM `' . $records . '`');
        // SET AUTOCOMMIT=0 のダンプでも確定する
        db()->query('COMMIT', false);
        evo()->logEvent(0, 1, 'The restored dump has no migration records. Cleared the records so that the next update runs all migrations', 'Backup');
    }

    // system_settings が在るときだけ設定を戻してキャッシュを作り直す（無い DB では clearCache() が止まる）
    private function finish($keep)
    {
        if (!EvoDbTables::exists(EvoDbTables::name('system_settings'))) {
            return false;
        }
        $this->restoreSettings($keep);
        if (!EvoDbTables::exists(EvoDbTables::name('system_cache'))) {
            return false;
        }
        evo()->clearCache();
        return true;
    }

    // 制限時間は延ばすだけにする（残り時間を縮めない）
    private function extendTimeLimit()
    {
        $limit = (int)ini_get('max_execution_time');
        if ($limit !== 0 && $limit < 120) {
            @set_time_limit(120);
        }
    }

    // 取り込み先にある、環境ごとに違う設定の値
    private function getKeptSettings()
    {
        $keep = [];
        if (!EvoDbTables::exists(EvoDbTables::name('system_settings'))) {
            return $keep;
        }
        $keys = ['site_url', 'base_url', 'filemanager_path', 'rb_base_dir', 'fixed_site_url'];
        foreach ($keys as $key) {
            $value = db()->getValue(
                'setting_value',
                '[+prefix+]system_settings',
                sprintf("setting_name='%s'", db()->escape($key))
            );
            if ($value !== null) {
                $keep[$key] = $value;
            }
        }
        return $keep;
    }

    private function restoreSettings($keep)
    {
        $placeholders = [
            'site_url'         => ['[(site_url)]', MODX_SITE_URL],
            'base_url'         => ['[(base_url)]', MODX_BASE_URL],
            'filemanager_path' => ['[(base_path)]', MODX_BASE_PATH],
            'rb_base_dir'      => ['[(base_path)]', MODX_BASE_PATH],
        ];

        foreach ($placeholders as $key => $replace) {
            $where = sprintf("setting_name='%s'", db()->escape($key));
            if (isset($keep[$key])) {
                $value = $keep[$key];
            } else {
                $value = db()->getValue('setting_value', '[+prefix+]system_settings', $where);
                if ($value === null || strpos($value, $replace[0]) === false) {
                    continue;
                }
                $value = str_replace($replace[0], $replace[1], $value);
            }
            db()->update(
                db()->escape(['setting_value' => $value]),
                '[+prefix+]system_settings',
                $where
            );
        }

        // 取り込み先の値に戻す。ダンプに行が無くても戻し、取り込み先に無ければ消す
        db()->delete('[+prefix+]system_settings', "setting_name='fixed_site_url'");
        if (isset($keep['fixed_site_url'])) {
            db()->insert(
                db()->escape(['setting_name' => 'fixed_site_url', 'setting_value' => $keep['fixed_site_url']]),
                '[+prefix+]system_settings'
            );
        }
    }
}
