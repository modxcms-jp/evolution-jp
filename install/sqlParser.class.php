<?php

// MySQL Dump Parser
// SNUFFKIN/ Alex 2004

class SqlParser
{
    public $prefix, $mysqlErrors;
    public $installFailed = false;
    public $adminname;
    public $adminemail = 'example@example.com';
    /** 管理者のパスワードのハッシュ（インストーラーが確かめて作ったもの。平文は受け取らない） */
    public $adminpassHash = '';
    public $connection_charset = 'utf8mb4';
    public $connection_collation = 'utf8mb4_general_ci';
    public $managerlanguage = 'english';

    public function __construct()
    {
    }

    private function file_get_sql_contents($filename)
    {
        $path = strpos($filename, '/') === false
            ? MODX_BASE_PATH . 'install/sql/' . $filename
            : MODX_BASE_PATH . $filename;
        if (!is_file($path)) {
            $this->mysqlErrors[] = [
                'error' => sprintf("File '%s' not found", $path)
            ];
            $this->installFailed = true;
            return false;
        }
        return file_get_contents($path);
    }

    public function intoDB($filename)
    {
        $idata = $this->file_get_sql_contents($filename);
        if (!$idata) {
            return false;
        }

        if (version_compare((float)db()->getVersion(), '5.0.0', '<')) {
            exit('DBのバージョンが古いためインストールできません。');
        }

        $tableOption = vsprintf(
            'ENGINE=InnoDB ROW_FORMAT=DYNAMIC CHARSET=%s COLLATE %s',
            [$this->connection_charset, $this->connection_collation]
        );
        $sql_array = preg_split(
            '@;[ \t]*\n@',
            evo()->parseText(
                str_replace('{TABLE_OPTION}', $tableOption, $idata),
                [
                    'PREFIX' => $this->prefix,
                    'ADMINNAME' => db()->escape($this->adminname),
                    'ADMINPASS' => db()->escape($this->adminpassHash),
                    'ADMINEMAIL' => db()->escape($this->adminemail),
                    'ADMINFULLNAME' => db()->escape(
                        ($atPos = strpos($this->adminemail, '@')) !== false
                            ? substr($this->adminemail, 0, $atPos)
                            : $this->adminemail
                    ),
                    'MANAGERLANGUAGE' => db()->escape($this->managerlanguage),
                    'DATE_NOW' => time()
                ],
                '{',
                '}',
                false
            )
        );

        foreach ($sql_array as $sql) {
            $sql = trim($sql, "\r\n; ");
            if (!$sql) {
                continue;
            }
            db()->query($sql, false);
            $error_no = db()->getLastErrorNo();
            if (!$error_no) {
                continue;
            }
            // 同梱 SQL は IF NOT EXISTS / IF EXISTS でやり直しに耐えるため、エラーはすべて失敗として扱う
            $this->mysqlErrors[] = [
                'error' => db()->getLastError(),
                'sql' => $sql
            ];
            $this->installFailed = true;
        }
        return !$this->installFailed;
    }
}
