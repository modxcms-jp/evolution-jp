<?php
require_once MODX_CORE_PATH . 'migrator.class.inc.php';

/**
 * 本体の MyISAM の表を InnoDB に変換する（アップデーターの変換の段が、1 表ずつ convert.innodb.php 経由で呼ぶ）。
 * 本体の表かどうかの判定は EvoMigrator::coreTables() が正本
 */
class convert2innodb {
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
     * 本体の表のうち InnoDB でないもの。[['name' => 接頭辞つきの表名, 'bytes' => DATA_LENGTH + INDEX_LENGTH], ...]
     * 読めなければ null
     */
    public function getTablesToConvert($prefix)
    {
        return EvoMigrator::nonInnodbCoreTables($prefix);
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
     * 変換中の表の中の進み。読めないときは percent が null で、理由の文を unavailable_reason に入れる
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
        $unavailable = function ($key) {
            return ['percent' => null, 'unavailable_reason' => lang($key)];
        };

        $enabled = db()->query("SELECT @@performance_schema AS ps", false);
        if (!$enabled) {
            return $unavailable('innodb_progress_unavailable_privilege');
        }
        if (!(int) db()->getValue($enabled)) {
            return $unavailable('innodb_progress_unavailable_disabled');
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
            return $unavailable('innodb_progress_unavailable_privilege');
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
            return $unavailable('innodb_progress_unavailable_privilege');
        }
        if (!(int) db()->getValue($rs)) {
            return $unavailable('innodb_progress_unavailable_stages');
        }
        $rs = db()->query(
            "SELECT COUNT(*) FROM performance_schema.setup_consumers "
            . "WHERE NAME = 'events_stages_current' AND ENABLED = 'YES'",
            false
        );
        if (!$rs) {
            return $unavailable('innodb_progress_unavailable_privilege');
        }
        if (!(int) db()->getValue($rs)) {
            return $unavailable('innodb_progress_unavailable_stages');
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
