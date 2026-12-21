<?php

require_once __DIR__ . '/migration_helper.class.inc.php';

/**
 * マイグレーション（manager/includes/migrations/ の PHP ファイル）を、
 * 未適用のものだけファイル名の順に流して記録する。アップデート待ちの判定の正本（updatePending）でもある。
 *
 * マイグレーション 1 本は `return function (EvoMigrationHelper $m) { ... };` で関数を 1 つ返す。
 * 表を作るのは create_tables.sql だけで、マイグレーションは既にある表を変える。
 */
class EvoMigrator
{
    // ランナーを入れる前の DB を今の形にそろえる最初のマイグレーション
    const BASELINE_ID = '00000000_baseline';
    // 時刻の無い ID は baseline だけ
    const FILE_PATTERN = '/\A(' . self::BASELINE_ID . '|\d{8}_\d{6}_[a-z0-9_]+)\.php\z/';
    // 記録の表の id 列の長さ
    const MAX_ID_LENGTH = 100;
    const LOCK_WAIT = 30;

    public function dir(): string
    {
        return MODX_CORE_PATH . 'migrations/';
    }

    public function table(): string
    {
        return db()->getFullTableName('migrations');
    }

    /**
     * ロックの名前（GET_LOCK() の上限 64 文字に収まる 47 文字）
     */
    public function lockName(): string
    {
        return 'evo_migrations_' . md5(db()->config['dbase'] . db()->config['table_prefix']);
    }

    /**
     * ファイルの ID（名前の順）。ディレクトリが無ければ 0 本
     */
    public function all(): array
    {
        $files = glob($this->dir() . '*.php');
        if (!$files) {
            return [];
        }
        $ids = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!preg_match(self::FILE_PATTERN, $name)) {
                continue;
            }
            $id = substr($name, 0, -4);
            if (strlen($id) > self::MAX_ID_LENGTH) {
                throw new RuntimeException(
                    sprintf('Migration ID is longer than %d characters: %s', self::MAX_ID_LENGTH, $id)
                );
            }
            $ids[] = $id;
        }
        sort($ids, SORT_STRING);
        return $ids;
    }

    /**
     * 適用済みの ID => applied_at。記録の表が無ければ空
     */
    public function applied(): array
    {
        $rs = db()->query("SELECT id, applied_at FROM {$this->table()} ORDER BY id", false);
        if ($rs === false) {
            if ((int)db()->getLastErrorNo() === 1146) {
                return [];
            }
            throw new RuntimeException(
                'Failed to read migrations: ' . db()->getLastError()
            );
        }
        $applied = [];
        while ($row = db()->getRow($rs, 'assoc')) {
            $applied[$row['id']] = (int)$row['applied_at'];
        }
        db()->freeResult($rs);
        return $applied;
    }

    /**
     * 未適用の ID（名前の順）
     */
    public function pending(): array
    {
        return array_values(array_diff($this->all(), array_keys($this->applied())));
    }

    /**
     * 未適用のマイグレーションがあるか。例外を投げない
     * （記録を読めないときは、確かめられないので待ちあり扱いにする）。
     * アップデート待ちの判定には updatePending() を使う
     */
    public function hasPending(): bool
    {
        try {
            return (bool)$this->pending();
        } catch (Throwable $e) {
            return true;
        }
    }

    /**
     * アップデート待ちの唯一の判定。未適用のマイグレーションがある、または DB の settings_version が本体のバージョンと違えば true。
     * バージョンの違いは「このコードのバージョンで、アップデートの手順（EvoSetup::upgrade()）が済んでいない」印になる
     * （settings_version を上げるのは、アップデートの手順とシステム設定の保存だけ）。
     * 例外を投げない（読めないときは、確かめられないので待ちあり扱いにする）。
     * 公開側のリクエストごとに走る。未適用があればそこで決まり、無いときだけ system_settings の 1 行を読む
     */
    public function updatePending(): bool
    {
        if ($this->hasPending()) {
            return true;
        }
        try {
            return self::settingsVersionDiffers($this->settingsVersion(), self::codeVersion());
        } catch (Throwable $e) {
            return true;
        }
    }

    /**
     * DB の settings_version と本体のバージョンが違うか。release- と末尾の J を外した文字列で比べ、大小は見ない
     * （保守ブランチとの行き来でも、違えばアップデートの手順を通す）。
     * settings_version が '0' か空（新規インストールのあと設定を保存していない、または行が無い）は、違いとして扱わない
     */
    public static function settingsVersionDiffers(string $settingsVersion, string $codeVersion): bool
    {
        if ($settingsVersion === '' || $settingsVersion === '0') {
            return false;
        }
        require_once __DIR__ . '/version_requirement.class.inc.php';
        return EvoVersionRequirement::withoutJ($settingsVersion) !== EvoVersionRequirement::withoutJ($codeVersion);
    }

    /**
     * DB の settings_version。行が無ければ空文字。読めないときは例外を投げる
     */
    public function settingsVersion(): string
    {
        $rs = db()->query(
            'SELECT setting_value FROM ' . db()->getFullTableName('system_settings')
            . " WHERE setting_name='settings_version'",
            false
        );
        if ($rs === false) {
            throw new RuntimeException('Failed to read settings_version: ' . db()->getLastError());
        }
        $row = db()->getRow($rs, 'assoc');
        db()->freeResult($rs);
        return (string) ($row['setting_value'] ?? '');
    }

    /**
     * 本体のバージョン（version.inc.php の $modx_version）。
     * 公開側ではシステム設定を読む前に呼ばれるので、設定を読む evo()->getVersionData() は使わない
     */
    public static function codeVersion(): string
    {
        include __DIR__ . '/version.inc.php';
        return (string) ($modx_version ?? '');
    }

    /**
     * baseline を通していない DB か。baseline のファイルがあり、まだ適用していなければ true
     * （記録の表が無い DB も baseline が未適用と見なす）。
     * CLI の migrate は、この DB では止まり、Web のアップデーター（install/）へ案内する。
     * CLI で上げて確かめた範囲が 1.3.0J からだけで、1.2 系以前の DB で要ることのある時差の直し方（EvoOffsetTimezone）も
     * CLI では選べないため。
     * 記録を読めないときは例外を投げる
     */
    public function requiresInstaller(): bool
    {
        if (!in_array(self::BASELINE_ID, $this->all(), true)) {
            return false;
        }
        return !isset($this->applied()[self::BASELINE_ID]);
    }

    /**
     * 本体の表の名前（接頭辞なし）。本体の表かどうかの判定の正本（拡張が作った表は含まない）。
     * アップデーターの utf8mb4・InnoDB への変換と、MyISAM の確かめが、この一覧を使う
     */
    public static function coreTables(): array
    {
        return [
            'active_users',
            'categories',
            'document_groups',
            'documentgroup_names',
            'manager_log',
            'manager_login_log',
            'manager_login_tokens',
            'manager_users',
            'member_groups',
            'membergroup_access',
            'membergroup_names',
            'site_content',
            'site_htmlsnippets',
            'site_module_access',
            'site_module_depobj',
            'site_modules',
            'site_plugin_events',
            'site_plugins',
            'site_revision',
            'site_snippets',
            'site_templates',
            'site_tmplvar_access',
            'site_tmplvar_contentvalues',
            'site_tmplvar_templates',
            'site_tmplvars',
            'system_cache',
            'system_eventnames',
            'system_settings',
            'user_attributes',
            'user_roles',
            'user_settings',
            'web_groups',
            'web_user_attributes',
            'web_user_settings',
            'web_users',
            'webgroup_access',
            'webgroup_names',
            'migrations',
        ];
    }

    /**
     * coreTables() の各名前に接頭辞を付け、エスケープして引用符で囲み、コンマでつないだもの（`IN (…)` の中身）
     */
    public static function coreTableNamesIn(string $prefix): string
    {
        $names = [];
        foreach (self::coreTables() as $table) {
            $names[] = "'" . db()->escape($prefix . $table) . "'";
        }
        return implode(',', $names);
    }

    /**
     * 本体の表のうち、エンジンが InnoDB でないもの（表名は接頭辞つき、bytes は DATA_LENGTH + INDEX_LENGTH）。
     * 本体の表は coreTables() の各名前に接頭辞を付けた完全一致で選ぶ（LIKE では接頭辞の「_」が任意の 1 文字に当たる）
     *
     * @return array|null [['name' => 表名, 'bytes' => int], ...]。読めなければ null
     */
    public static function nonInnodbCoreTables(string $prefix): ?array
    {
        // 開けない表（crashed など）は ENGINE が NULL になるので、InnoDB でないものとして含める
        $rs = db()->query(
            sprintf(
                "SELECT TABLE_NAME, DATA_LENGTH + INDEX_LENGTH AS BYTES FROM INFORMATION_SCHEMA.TABLES "
                . "WHERE TABLE_SCHEMA = '%s' AND TABLE_NAME IN (%s) AND (ENGINE IS NULL OR ENGINE <> 'InnoDB') "
                . "ORDER BY TABLE_NAME",
                db()->escape(db()->dbase),
                self::coreTableNamesIn($prefix)
            ),
            false
        );
        if (!$rs) {
            return null;
        }
        $tables = [];
        while ($row = db()->getRow($rs)) {
            $tables[] = ['name' => $row['TABLE_NAME'], 'bytes' => (int)$row['BYTES']];
        }
        return $tables;
    }

    /**
     * 本体の表の utf8mb4 への変換の見立て（表名は接頭辞つき、名前の順）。選び方は utf8mb4Plan()
     *
     * @return array|null ['convert' => string[], 'align' => string[]]。読めなければ null
     */
    public static function utf8mb4CorePlan(string $prefix): ?array
    {
        $rs = db()->query(
            EvoMigrationHelper::tableCharsetQuery(sprintf(
                "t.TABLE_SCHEMA = '%s' AND t.TABLE_NAME IN (%s)",
                db()->escape(db()->dbase),
                self::coreTableNamesIn($prefix)
            )) . ' ORDER BY t.TABLE_NAME',
            false
        );
        if (!$rs) {
            return null;
        }
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return self::utf8mb4Plan($rows);
    }

    /**
     * EvoMigrationHelper::tableCharsetQuery() の行から、utf8mb4 への変換で変える表を選ぶ。
     *
     * - convert: 文字セットが utf8mb4 でない表。変換が要る理由で、利用者に変換を選ばせるのはこれがあるときだけ
     * - align: 文字セットは utf8mb4 で、照合順序が utf8mb4_general_ci でない表。convert があるときだけ、
     *   変換で照合順序を utf8mb4_general_ci にそろえる（一部だけ変えると、表をまたいで比べる SQL が
     *   Illegal mix of collations になるため）。convert が無ければ空で、照合順序だけが違うサイトは何も変えない
     *
     * 照合順序の無い表（開けない表など）は選ばない。照合順序があって文字セットを求められない表は convert に入れる
     *
     * @return array{convert: string[], align: string[]}
     */
    public static function utf8mb4Plan(array $rows): array
    {
        $plan = ['convert' => [], 'align' => []];
        foreach ($rows as $row) {
            $collation = (string) $row['TABLE_COLLATION'];
            if ($collation === '') {
                continue;
            }
            if ($row['CHARACTER_SET_NAME'] !== 'utf8mb4') {
                $plan['convert'][] = $row['TABLE_NAME'];
            } elseif ($collation !== 'utf8mb4_general_ci') {
                $plan['align'][] = $row['TABLE_NAME'];
            }
        }
        if (!$plan['convert']) {
            $plan['align'] = [];
        }
        return $plan;
    }

    /**
     * InnoDB でない本体の表が残っているか。
     * 読めないときは、止めない側（false）に倒す
     */
    public static function hasMyisamCoreTables(string $prefix): bool
    {
        return (bool)self::nonInnodbCoreTables($prefix);
    }

    /**
     * 記録の表が無ければ作る。文字セットと照合順序は system_settings にそろえる
     * （ほかの表はインストール時に選んだ照合順序で作られる。指定しないと DB の既定になり、MySQL 8 では utf8mb4_0900_ai_ci になる）
     */
    public function ensureTable(): void
    {
        $collation = (new EvoMigrationHelper())->tableCollation('system_settings');
        if (!$collation) {
            throw new RuntimeException('Failed to create migrations table: the system_settings table was not found.');
        }
        $rs = db()->query(
            "CREATE TABLE IF NOT EXISTS {$this->table()} ("
            . 'id varchar(' . self::MAX_ID_LENGTH . ') NOT NULL, '
            . "applied_at int(20) NOT NULL DEFAULT '0', "
            . 'PRIMARY KEY (id)) '
            . "ENGINE=InnoDB ROW_FORMAT=DYNAMIC DEFAULT CHARSET={$collation['charset']} COLLATE={$collation['collation']}",
            false
        );
        if ($rs === false) {
            throw new RuntimeException(
                'Failed to create migrations table: ' . db()->getLastError()
            );
        }
    }

    /**
     * 未適用を順に流し、1 本終わるごとに記録する。途中で止まっても次はその続きから
     *
     * $record を false にすると、流すだけで記録しない（アップデーターが、あとの必須の処理もすべて済んでから
     * recordApplied() でまとめて記録するため。記録しないあいだは updatePending() が true のままで、公開側は止まる）。
     * 流し直しても同じ結果になるよう、マイグレーションは冪等に書く
     *
     * @param bool $record 1 本終わるごとに記録するか
     * @return array ['applied' => [ID...], 'failed' => ID か null, 'error' => 文か null]
     */
    public function run(bool $record = true): array
    {
        $result = ['applied' => [], 'failed' => null, 'error' => null];

        $lock = db()->escape($this->lockName());
        $rs = db()->query("SELECT GET_LOCK('{$lock}', " . self::LOCK_WAIT . ')', false);
        if ($rs === false) {
            $result['error'] = 'Failed to acquire the migration lock: ' . db()->getLastError();
        } else {
            $locked = db()->getValue($rs);
            if ($locked === null) {
                $result['error'] = 'Failed to acquire the migration lock: GET_LOCK() returned NULL.';
            } elseif ((int)$locked !== 1) {
                $result['error'] = 'Could not acquire the migration lock within ' . self::LOCK_WAIT
                    . ' seconds. Another migration may be running.';
            }
        }
        if ($result['error'] !== null) {
            evo()->logEvent(0, 3, $result['error'], 'Migration', ['lock' => $this->lockName()]);
            return $result;
        }

        try {
            $this->ensureTable();
            foreach ($this->pending() as $id) {
                try {
                    $this->runOne($id, $record);
                } catch (Throwable $e) {
                    $result['failed'] = $id;
                    $result['error'] = $e->getMessage();
                    $context = $e instanceof EvoMigrationException ? $e->context() : [];
                    evo()->logEvent(0, 3, $e->getMessage(), 'Migration', array_merge($context, [
                        'migration' => $id,
                        'exception' => get_class($e),
                    ]));
                    break;
                }
                $result['applied'][] = $id;
            }
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
            evo()->logEvent(0, 3, $e->getMessage(), 'Migration', ['exception' => get_class($e)]);
        } finally {
            db()->query("SELECT RELEASE_LOCK('{$lock}')", false);
        }

        // キャッシュは呼び出し側で消す（system_cache の無い古い DB では clearCache() が止まるため）
        return $result;
    }

    /**
     * 新規インストールだけで使う。すべてのマイグレーションを流さずに適用済みとして記録する
     */
    public function markAllApplied(): void
    {
        $this->ensureTable();
        $now = time();
        foreach ($this->all() as $id) {
            $this->record($id, $now, 'INSERT IGNORE');
        }
    }

    /**
     * run(false) で流したものなど、指定した ID を適用済みとして記録する。重ねて記録しても壊れない
     *
     * @param string[] $ids
     */
    public function recordApplied(array $ids): void
    {
        $this->ensureTable();
        $now = time();
        foreach ($ids as $id) {
            $this->record((string)$id, $now, 'INSERT IGNORE');
        }
    }

    private function runOne($id, bool $record = true): void
    {
        $migration = self::load($this->dir() . $id . '.php');
        if (!is_callable($migration)) {
            throw new RuntimeException("Migration {$id} must return a function.");
        }
        $migration(new EvoMigrationHelper());
        if ($record) {
            $this->record($id, time(), 'INSERT');
        }
    }

    /**
     * ファイルの変数がランナーの変数を書き換えたり、返した関数がランナーに結び付いたりしないよう、
     * 変数を持たない static な場所で読み込む
     */
    private static function load($file)
    {
        return require $file;
    }

    private function record($id, $time, $verb): void
    {
        $rs = db()->query(
            sprintf(
                "%s INTO %s (id, applied_at) VALUES ('%s', %d)",
                $verb,
                $this->table(),
                db()->escape($id),
                (int)$time
            ),
            false
        );
        if ($rs === false) {
            throw new RuntimeException(
                "Failed to record migration {$id}: " . db()->getLastError()
            );
        }
    }
}
