<?php

trait DocumentParserMiscTrait
{
    // - deprecated db functions
    public function dbConnect()
    {
        db()->connect();
        $this->rs = $this->db->conn;
    }

    public function dbQuery($sql)
    {
        return db()->query($sql);
    }

    public function recordCount($rs)
    {
        return db()->count($rs);
    }

    public function fetchRow($rs, $mode = 'assoc')
    {
        return db()->getRow($rs, $mode);
    }

    public function affectedRows($rs)
    {
        return db()->getAffectedRows($rs);
    }

    public function insertId($rs)
    {
        return db()->getInsertId($rs);
    }

    public function dbClose()
    {
        db()->disconnect();
    }

    public function putChunk($chunkName)
    {
        return $this->getChunk($chunkName);
    }

    function snapshot($filename = '', $target = '')
    {
        if (is_array($filename)) {
            $target = $filename['target'] ?? '';
            $filename = $filename['filename'] ?? '';
        }
        $filename = (string)$filename;

        if (strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            return false;
        }
        $target = substr(strtolower((string)$target), 0, 1);

        include_once MODX_CORE_PATH . 'backup_manager.class.inc.php';
        $backup = new EvoBackupManager();
        $filename = $backup->store()->normalizeName($filename);
        if ($filename !== '' && !$backup->store()->isValidFilename($filename)) {
            return false;
        }

        // target が c のときはコンテンツのテーブルだけを書き出す
        if ($backup->createSnapshot($filename, ['contentsOnly' => $target === 'c']) === false) {
            return false;
        }
        return filesize($backup->createdPath());
    }

    /**
     * Returns the MODX version information as version, branch, release date and full application name.
     *
     * @return array
     */

    function getVersionData($data = null)
    {
        global $modx;
        if (!$modx->version || !is_array($modx->version)) {
            //include for compatibility modx version < 1.0.10
            include MODX_CORE_PATH . 'version.inc.php';
            $modx->version = [];
            $modx->version['version'] = $modx_version ?? '';
            $modx->version['branch'] = $modx_branch ?? '';
            $modx->version['release_date'] = $modx_release_date ?? '';
            $modx->version['full_appname'] = $modx_full_appname ?? '';
            $modx->version['new_version'] = evo()->config('newversiontext', '');
        }
        return ($data !== null && is_array($modx->version) && isset($modx->version[$data])) ? $modx->version[$data] : $modx->version;
    }
}
