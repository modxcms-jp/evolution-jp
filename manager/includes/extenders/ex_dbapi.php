<?php
include_once __DIR__ . '/dbapi/mysqli.inc.php';

global $modx;
$modx = $this;
$this->db = new DBAPI;
$config_path = 'manager/includes/config.inc.php';

if (!is_file(MODX_BASE_PATH . $config_path)) {
    $rs = $this->gotoSetup();
} else {
    $rs = include(MODX_BASE_PATH . $config_path);
}

if (!isset($lastInstallTime) || !$lastInstallTime) {
    $rs = $this->gotoSetup();
}
if (!$rs) {
    return true;
}

// config.inc.php の $lastInstallTime。getSettings() が config['lastInstallTime'] に入れ、管理画面は config('lastInstallTime') で読む
$this->lastInstallTime = (int) $lastInstallTime;

$this->db->hostname = $database_server;
$this->db->username = $database_user;
$this->db->password = $database_password;
$this->db->dbname = $dbase;
$this->db->charset = $database_connection_charset;
$this->db->table_prefix = $table_prefix;

$rs = $this->db->connect();
if (!$rs) {
    // 200 で返すと、検索エンジンや監視がこの文を正常なページとして扱う
    http_response_code(503);
    exit_with_error(
        'Cannot access db' . ($this->db->connectError ? ': ' . $this->db->connectError : ''),
        'Cannot access db' . ($this->db->connectError ? ': ' . hsc($this->db->connectError) : '')
    );
}
// alias for backward compatibility
$this->dbConfig = &$this->db->config;

// 値はエスケープしない（DBAPI 共通の取り決め）。呼び出し側で db()->escape() または (int) してから渡すこと。
// $field と $op も SQL としてそのまま埋め込むので、リクエストの値を渡さないこと
function where($field, $op, $value = null)
{
    if ($value === null) {
        $value = $op;
        $op = '=';
    }
    return sprintf(
        strpos($field, '`') === false ? '`%s` %s "%s"' : '%s %s "%s"',
        $field, $op, $value
    );
}

function and_where($field, $op, $value = null)
{
    return 'AND ' . where($field, $op, $value);
}

function where_in($field, $values = [])
{
    if (!$values) {
        return null;
    }
    foreach ($values as $i => $v) {
        $values[$i] = "'" . db()->escape($v) . "'";
    }
    return sprintf(
        strpos($field, '`') === false ? '`%s` IN (%s)' : '%s IN (%s)',
        $field,
        implode(',', $values)
    );
}

function and_where_in($field, $values = [])
{
    if (!$values) {
        return null;
    }
    return 'AND ' . where_in($field, $values);
}

