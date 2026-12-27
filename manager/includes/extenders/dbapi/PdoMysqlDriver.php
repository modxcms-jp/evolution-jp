<?php

require_once __DIR__ . '/Result.php';

/**
 * MySQL・MariaDB への接続と SQL の実行（PDO）。DBAPI だけが使う。
 * 失敗は例外ではなく false で返し、理由は error()・errorNo() で読む
 */
final class EvoPdoMysqlDriver
{
    /** @var PDO|null */
    private $pdo;
    private $affectedRows = 0;
    private $connectFailure = '';

    /**
     * サーバーへつなぐ（DB は選ばない）。
     * 文字セットは接続文字列に書かず、DBAPI::applyConnectionCharset() が接続のあとで設定する
     */
    public function connect(string $host, string $port, string $user, string $password, int $timeout = 0): bool
    {
        $this->close();
        $this->connectFailure = '';
        // 接続文字列は ; で項目を区切るので、ホスト名やポートから項目を足せないようにする
        if (strpos($host . $port, ';') !== false) {
            $this->connectFailure = 'Invalid host name';
            return false;
        }
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
            // SQL は組み立て済みのものをそのまま送る
            PDO::ATTR_EMULATE_PREPARES => true,
            // PHP 8.1 以降も、数値を文字列で返す
            PDO::ATTR_STRINGIFY_FETCHES => true,
            // 1 回の query() で実行するのは 1 文だけにする（PDO の既定では、; でつないだ文がすべて実行される）
            self::mysqlAttribute('ATTR_MULTI_STATEMENTS') => false,
            self::mysqlAttribute('ATTR_USE_BUFFERED_QUERY') => true,
        ];
        if ($timeout > 0) {
            $options[PDO::ATTR_TIMEOUT] = $timeout;
        }
        try {
            $this->pdo = @new PDO(
                'mysql:host=' . $host . ($port !== '' ? ';port=' . $port : ''),
                $user,
                $password,
                $options
            );
        } catch (PDOException $e) {
            // 例外は、トレースにパスワードが入ることがあるので、外へ渡さず文だけを残す
            $this->connectFailure = preg_replace('/\ASQLSTATE\[\w+\] (?:\[\d+\] )?/', '', $e->getMessage());
            return false;
        }
        return true;
    }

    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }

    public function close(): void
    {
        $this->pdo = null;
    }

    /**
     * @return EvoDbResult|bool 行を返す文は EvoDbResult、ほかの文は true、失敗は false
     */
    public function query(string $sql)
    {
        $statement = $this->pdo->query($sql);
        if ($statement === false) {
            $this->affectedRows = -1;
            return false;
        }
        $this->affectedRows = $statement->rowCount();
        if ($statement->columnCount() === 0) {
            return true;
        }
        return new EvoDbResult($statement);
    }

    /**
     * SQL の引用符の中に入れられる形にする（前後の引用符は付けない）
     */
    public function escape(string $value): string
    {
        return substr($this->pdo->quote($value), 1, -1);
    }

    public function selectDb(string $name): bool
    {
        return $this->pdo->query('USE `' . str_replace('`', '``', $name) . '`') !== false;
    }

    public function insertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function affectedRows(): int
    {
        return $this->affectedRows;
    }

    /**
     * 最後の失敗の文。無ければ空。つながっていないときは、つながらなかった理由
     */
    public function error(): string
    {
        if (!$this->pdo) {
            return $this->connectFailure;
        }
        return (string) ($this->pdo->errorInfo()[2] ?? '');
    }

    public function errorNo(): int
    {
        return $this->pdo ? (int) ($this->pdo->errorInfo()[1] ?? 0) : 0;
    }

    public function serverVersion(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    }

    public function hostInfo(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS);
    }

    // MySQL 専用の定数。PDO::MYSQL_* は PHP 8.5 で非推奨になり、代わりの Pdo\Mysql は 8.4 からある
    private static function mysqlAttribute(string $name): int
    {
        return class_exists('Pdo\Mysql', false)
            ? constant('Pdo\Mysql::' . $name)
            : constant('PDO::MYSQL_' . $name);
    }
}
