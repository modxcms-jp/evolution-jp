<?php
require_once MODX_CORE_PATH . 'migrator.class.inc.php';

class convert2utf8mb4 {
    private $config_path;

    public function __construct()
    {
        $this->config_path = MODX_CORE_PATH . 'config.inc.php';
    }

    public function getConfigContent()
    {
        static $content = null;
        if (!$content) {
            $content = file_get_contents($this->config_path);
        }
        return $content;
    }

    public function isAvailable()
    {
        $rs = db()->exec("SHOW CHARACTER SET LIKE 'utf8mb4'");
        return db()->count($rs);
    }

    public function updateConfigIncPhp()
    {
        if ($this->isUtf8mb4Configured()) {
            return false;
        }

        @chmod($this->config_path, 0666);
        return file_put_contents(
            $this->config_path,
            str_replace(["'utf8'", "'utf8mb3'"], "'utf8mb4'", $this->getConfigContent())
        );
    }

    public function isUtf8mb4Configured() {
        return strpos($this->getConfigContent(), "'utf8mb4'") !== false;
    }

    /**
     * DB の既定の文字セットを utf8mb4 にする（既存の表は変わらず、これから作る表の既定だけが変わる）。
     * 変更できなければ false。接続の文字セットには触れない（呼び出し側が必要なら applyConnectionCharset() を呼ぶ）
     */
    public function convertDb($collation = 'utf8mb4_general_ci')
    {
        return (bool) db()->exec(
            sprintf(
                "ALTER DATABASE `%s` CHARACTER SET = utf8mb4 COLLATE = %s",
                str_replace('`', '``', db()->dbase),
                db()->escape($collation)
            ),
            false
        );
    }

    public function getDefaultCharset() {
        return $this->getSchemaDefault('DEFAULT_CHARACTER_SET_NAME');
    }

    public function getDefaultCollation() {
        return $this->getSchemaDefault('DEFAULT_COLLATION_NAME');
    }

    private function getSchemaDefault($column) {
        $rs = db()->select(
            $column,
            'INFORMATION_SCHEMA.SCHEMATA',
            sprintf("SCHEMA_NAME = '%s'", db()->escape(db()->dbase))
        );
        return db()->getValue($rs);
    }

    public static function getTargetTables()
    {
        return EvoMigrator::coreTables();
    }

    /**
     * utf8mb4 への変換の見立て（EvoMigrator::utf8mb4Plan()）。読めなければ null
     *
     * @return array|null ['convert' => 文字セットが utf8mb4 でない表, 'align' => 照合順序だけをそろえる表]
     */
    public function getPlan($prefix)
    {
        return EvoMigrator::utf8mb4CorePlan((string) $prefix);
    }

    /**
     * 変換が要る理由の表（文字セットが utf8mb4 でない本体の表）。読めなければ null
     *
     * @return string[]|null
     */
    public function getTablesToConvert($prefix)
    {
        $plan = $this->getPlan($prefix);
        return $plan === null ? null : $plan['convert'];
    }

    /**
     * getPlan() の convert と align の表を utf8mb4_general_ci に変換する（convert が無ければ何もしない）
     *
     * @return string[] 変換した表の名前（対象の一覧を読めなければ空）
     */
    public function convertTablesWithPrefix($prefix)
    {
        $plan = $this->getPlan($prefix);

        if ($plan === null) {
            return [];
        }

        $tables = array_merge($plan['convert'], $plan['align']);
        sort($tables);
        foreach ($tables as $tableName) {
            db()->exec(
                sprintf(
                    "ALTER TABLE %s CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci",
                    $tableName
                )
            );
        }

        return $tables;
    }
}
