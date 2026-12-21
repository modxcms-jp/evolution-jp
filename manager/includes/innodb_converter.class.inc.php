<?php
require_once __DIR__ . '/migrator.class.inc.php';

/**
 * 本体の MyISAM の表を InnoDB に変換する（Web の変換の段と CLI が、1 表ずつ呼ぶ）。
 * 本体の表かどうかの判定は EvoMigrator::coreTables() が正本
 */
class EvoInnodbConverter {
    // ALTER の失敗の原因
    const CAUSE_DISK = 'disk';
    const CAUSE_PRIVILEGE = 'privilege';
    const CAUSE_ROW_SIZE = 'row_size';
    const CAUSE_CRASHED = 'crashed';
    const CAUSE_OTHER = 'other';

    // 表ごとの変換を 1 本に限る名前付きロック。ALTER の実行中に別の接続からも見える
    public static function lockName()
    {
        return 'evo_innodb_convert_' . md5(db()->dbase . '.' . db()->table_prefix);
    }

    public function isAvailable()
    {
        $rs = db()->query(
            "SELECT SUPPORT FROM INFORMATION_SCHEMA.ENGINES WHERE ENGINE = 'InnoDB'",
            false
        );
        if (!$rs) {
            return false;
        }
        return in_array(strtoupper((string) db()->getValue($rs)), ['YES', 'DEFAULT'], true);
    }

    /**
     * 本体の表（接頭辞つきの名前）か。InnoDB に変換済みの表も含む
     */
    public function isCoreTable($prefix, $table)
    {
        foreach (EvoMigrator::coreTables() as $name) {
            if ($prefix . $name === $table) {
                return true;
            }
        }
        return false;
    }

    /**
     * 1 つの本体の表を、ほかの変換と重ならないように変換する（Web の変換の段と CLI の migrate --convert-innodb が呼ぶ）。
     * ロック（lockName()）を待たずに取り、取れたら InnoDB でないかを読み直してから変換する。ログと利用者への文は呼ぶ側が持つ。
     * $beforeConvert は、ALTER を始める直前に表名を受け取って呼ぶ関数（経過の表示やログ）
     *
     * status: converted（already が真なら、もう InnoDB だった） / busy（ほかの変換が動いている。converting はその表名か null） /
     * failed（error と cause。cause は convertTable() と同じ） / invalid（本体の表でない）
     *
     * @return array ['status' => string, 'table' => string, 'seconds' => float, 'error' => string, 'cause' => string,
     *                'already' => bool, 'converting' => string|null]
     */
    public function convertExclusive(string $prefix, string $table, ?callable $beforeConvert = null): array
    {
        $result = function ($status, array $values = []) use ($table) {
            return $values + [
                'status' => $status,
                'table' => $table,
                'seconds' => 0,
                'error' => '',
                'cause' => '',
                'already' => false,
                'converting' => null,
            ];
        };

        $tables = EvoMigrator::nonInnodbCoreTables($prefix);
        if ($tables === null) {
            return $result('failed', ['error' => db()->getLastError(), 'cause' => self::CAUSE_OTHER]);
        }
        if (!in_array($table, array_column($tables, 'name'), true)) {
            // 本体の表で、もう InnoDB なら、時間切れのあとのやり直しなどなので変換済みとして返す
            if ($this->isCoreTable($prefix, $table)) {
                return $result('converted', ['already' => true]);
            }
            return $result('invalid', ['error' => 'Not a core table.']);
        }

        ignore_user_abort(true);
        @set_time_limit(0);

        // 変換を 1 本に限る。取れなければ、ほかの変換が動いている
        $lockName = db()->escape(self::lockName());
        // 1 = 取れた / 0 = ほかが持っている / NULL・問い合わせの失敗 = 判定できない（busy にせず失敗として返す）
        $locked = db()->query("SELECT GET_LOCK('{$lockName}', 0)", false);
        $got = $locked ? db()->getValue($locked) : null;
        if ($got === null || $got === false) {
            return $result('failed', [
                'error' => db()->getLastError() ?: 'GET_LOCK returned NULL.',
                'cause' => self::CAUSE_OTHER,
            ]);
        }
        if ((int) $got !== 1) {
            $running = $this->findRunning($prefix);
            return $result('busy', ['converting' => $running ? $running['table'] : null]);
        }

        // ロックを待つあいだに、ほかの変換が済ませていることがある
        $current = EvoMigrator::nonInnodbCoreTables($prefix);
        if ($current !== null && !in_array($table, array_column($current, 'name'), true)) {
            db()->query("SELECT RELEASE_LOCK('{$lockName}')", false);
            return $result('converted', ['already' => true]);
        }

        if ($beforeConvert !== null) {
            $beforeConvert($table);
        }
        $converted = $this->convertTable($table);
        db()->query("SELECT RELEASE_LOCK('{$lockName}')", false);

        if ($converted['ok']) {
            return $result('converted', ['seconds' => $converted['seconds']]);
        }
        return $result('failed', [
            'seconds' => $converted['seconds'],
            'error' => $converted['error'],
            'cause' => $converted['cause'],
        ]);
    }

    /**
     * 1 つの表を変換し、エンジンを読み直して確かめる
     *
     * @return array ['ok' => bool, 'seconds' => float, 'error' => string, 'cause' => 'disk'|'privilege'|'row_size'|'crashed'|'other']
     */
    public function convertTable($table)
    {
        $start = microtime(true);
        $rs = db()->query(
            sprintf('ALTER TABLE `%s` ENGINE=InnoDB ROW_FORMAT=DYNAMIC', str_replace('`', '``', $table)),
            false
        );
        $seconds = round(microtime(true) - $start, 2);

        if (!$rs) {
            $error = db()->getLastError();
            return [
                'ok' => false,
                'seconds' => $seconds,
                'error' => $error,
                'cause' => self::classifyError(db()->getLastErrorNo(), $error),
            ];
        }

        // NO_ENGINE_SUBSTITUTION が無いサーバーは、使えないエンジンを指定しても警告だけで元のエンジンのまま進む
        $engine = $this->getEngine($table);
        if ($engine !== 'INNODB') {
            return [
                'ok' => false,
                'seconds' => $seconds,
                'error' => sprintf('The engine of %s is still %s after ALTER TABLE.', $table, $engine ?: 'unknown'),
                'cause' => self::CAUSE_OTHER,
            ];
        }

        return ['ok' => true, 'seconds' => $seconds, 'error' => '', 'cause' => ''];
    }

    private function getEngine($table)
    {
        $rs = db()->query(
            sprintf(
                "SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '%s' AND TABLE_NAME = '%s'",
                db()->escape(db()->dbase),
                db()->escape($table)
            ),
            false
        );
        return $rs ? strtoupper((string) db()->getValue($rs)) : '';
    }

    /**
     * DB のエラーから原因を見分ける（直し方の文言を選ぶため）
     */
    public static function classifyError($errno, $message = '')
    {
        $errno = (int) $errno;
        // 1021 ディスクの空き容量不足 / 1114 表がいっぱい / 28 OS のエラー（空き容量なし） / 3 ファイルの書き込みエラー
        // 1030 は「Got error 28 from storage engine」のとき空き容量不足
        if (in_array($errno, [1021, 1114, 28, 3], true)
            || stripos($message, 'no space left') !== false
            || ($errno === 1030 && preg_match('/\\berror 28\\b/i', $message))) {
            return self::CAUSE_DISK;
        }
        // 壊れた MyISAM の表。ストレージエンジンのエラー番号（126 索引ファイルが壊れている / 127 データファイルが壊れている /
        // 130 索引ファイルのヘッダーが壊れている / 144・145 壊れている印が付いている）は、そのままの番号か、
        // 1030「Got error N from storage engine」の N で届く。1034・1035 は索引ファイルが壊れている・古い形式で、修復を求められる。
        // 1194・1195 は壊れていて修復が要る・自動修復に失敗
        if (in_array($errno, [126, 127, 130, 144, 145, 1034, 1035, 1194, 1195], true)
            || ($errno === 1030 && preg_match('/\\berror (126|127|130|144|145)\\b/i', $message))
            || stripos($message, 'crashed') !== false) {
            return self::CAUSE_CRASHED;
        }
        // 1044 DB へのアクセス拒否 / 1142 表への権限なし / 1227 権限不足 / 1045 ログイン拒否
        if (in_array($errno, [1044, 1142, 1227, 1045], true)) {
            return self::CAUSE_PRIVILEGE;
        }
        // 1118 行が大きすぎる / 1071 索引のキーが長すぎる / 1074 列が大きすぎる / 1069 索引が多すぎる / 1070 索引の列が多すぎる
        // 1709 索引の列が大きすぎる / 1478 この行の形式では使えない（索引の長さ）
        if (in_array($errno, [1118, 1071, 1074, 1069, 1070, 1709, 1478], true)) {
            return self::CAUSE_ROW_SIZE;
        }
        return self::CAUSE_OTHER;
    }

    /**
     * 変換中の ALTER を探す。見つからなければ null
     *
     * @return array|null ['table' => 表名, 'id' => 接続の ID, 'progress' => MariaDB の PROGRESS（無ければ null）]
     */
    public function findRunning($prefix)
    {
        $isMariaDb = $this->isMariaDb();
        // 同じサーバーの別の DB（別のサイト）の ALTER を拾わないよう、DB で絞る
        $rs = db()->query(
            sprintf(
                "SELECT ID, INFO%s FROM INFORMATION_SCHEMA.PROCESSLIST "
                . "WHERE DB = '%s' AND INFO LIKE 'ALTER TABLE %%ENGINE=InnoDB%%'",
                $isMariaDb ? ', PROGRESS' : '',
                db()->escape(db()->dbase)
            ),
            false
        );
        if (!$rs) {
            return null;
        }
        while ($row = db()->getRow($rs)) {
            if (!preg_match('/^ALTER TABLE `((?:[^`]|``)+)`/', (string) $row['INFO'], $m)) {
                continue;
            }
            $table = str_replace('``', '`', $m[1]);
            if (!$this->isCoreTable($prefix, $table)) {
                continue;
            }
            return [
                'table' => $table,
                'id' => (int) $row['ID'],
                'progress' => $isMariaDb && $row['PROGRESS'] !== null ? (float) $row['PROGRESS'] : null,
            ];
        }
        return null;
    }

    /**
     * 変換中の表の中の進み。読めないときは percent が null で、理由のコード（privilege・disabled・stages）を unavailable_reason に入れる
     *
     * @param array|null $running findRunning() の結果
     * @return array ['percent' => float|null, 'unavailable_reason' => string]
     */
    public function tableProgress($running)
    {
        if (!$running) {
            return ['percent' => null, 'unavailable_reason' => ''];
        }
        if ($this->isMariaDb()) {
            return ['percent' => $running['progress'], 'unavailable_reason' => ''];
        }
        return $this->mysqlStageProgress($running['id']);
    }

    private function mysqlStageProgress($processId)
    {
        $unavailable = function ($reason) {
            return ['percent' => null, 'unavailable_reason' => $reason];
        };

        $enabled = db()->query("SELECT @@performance_schema AS ps", false);
        if (!$enabled) {
            return $unavailable('privilege');
        }
        if (!(int) db()->getValue($enabled)) {
            return $unavailable('disabled');
        }

        $rs = db()->query(
            sprintf(
                "SELECT e.WORK_COMPLETED, e.WORK_ESTIMATED FROM performance_schema.events_stages_current e "
                . "JOIN performance_schema.threads t ON t.THREAD_ID = e.THREAD_ID "
                . "WHERE t.PROCESSLIST_ID = %d AND e.EVENT_NAME = 'stage/sql/copy to tmp table' "
                . "AND e.WORK_ESTIMATED > 0",
                (int) $processId
            ),
            false
        );
        if (!$rs) {
            return $unavailable('privilege');
        }
        $row = db()->getRow($rs);
        if ($row) {
            return [
                'percent' => round(min(100, $row['WORK_COMPLETED'] / $row['WORK_ESTIMATED'] * 100), 1),
                'unavailable_reason' => '',
            ];
        }

        // 段階の記録が有効でないと、行が出ない（MyISAM から InnoDB への変換は、表を写す stage/sql/copy to tmp table で進む）
        $rs = db()->query(
            "SELECT COUNT(*) FROM performance_schema.setup_instruments "
            . "WHERE NAME = 'stage/sql/copy to tmp table' AND ENABLED = 'YES'",
            false
        );
        if (!$rs) {
            return $unavailable('privilege');
        }
        if (!(int) db()->getValue($rs)) {
            return $unavailable('stages');
        }
        $rs = db()->query(
            "SELECT COUNT(*) FROM performance_schema.setup_consumers "
            . "WHERE NAME = 'events_stages_current' AND ENABLED = 'YES'",
            false
        );
        if (!$rs) {
            return $unavailable('privilege');
        }
        if (!(int) db()->getValue($rs)) {
            return $unavailable('stages');
        }
        // 記録は有効だが、まだ見積もりが出ていない
        return ['percent' => null, 'unavailable_reason' => ''];
    }

    private function isMariaDb()
    {
        static $isMariaDb = null;
        if ($isMariaDb === null) {
            $rs = db()->query('SELECT VERSION()', false);
            $isMariaDb = $rs && stripos((string) db()->getValue($rs), 'mariadb') !== false;
        }
        return $isMariaDb;
    }
}
