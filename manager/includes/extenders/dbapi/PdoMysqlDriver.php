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
    // 最後の失敗。PDO の errorInfo() は quote() や lastInsertId() でも消えるので、SQL を流すたびに控える
    private $error = '';
    private $errorNo = 0;

    /**
     * サーバーへつなぐ（DB は選ばない）。
     * 文字セットは接続文字列に書かず、DBAPI::applyConnectionCharset() が接続のあとで設定する
     */
    public function connect(string $host, string $port, string $user, string $password, int $timeout = 0): bool
    {
        $this->close();
        $this->setError('', 0);
        // 接続文字列は ; で項目を区切るので、ホスト名やポートから項目を足せないようにする
        if (strpos($host . $port, ';') !== false) {
            $this->setError('Invalid host name', 0);
            return false;
        }
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
            // query() の SQL は組み立て済みのものをそのまま送る。値を分けて渡すのは execute()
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
            $this->setError(preg_replace('/\ASQLSTATE\[\w+\] (?:\[\d+\] )?/', '', $e->getMessage()), 0);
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
        $statement = $this->run($sql);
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
     * 値を SQL と分けてサーバーへ渡して実行する（プリペアドステートメント）
     *
     * @param array $values SQL の ? に、順に入れる値（文字列・整数・null）
     * @return array[]|int|false 行を返す文は行の配列、ほかの文は変わった行数、失敗は false
     */
    public function execute(string $sql, array $values)
    {
        $this->affectedRows = -1;
        // ほかの SQL は接続の設定（query() を参照）のままなので、この文を準備するあいだだけ切り替える
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $statement = $this->pdo->prepare($sql);
        // setAttribute() は errorInfo() を消すので、先に控える
        $info = $this->pdo->errorInfo();
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
        if ($statement === false) {
            $this->setErrorInfo($info);
            return false;
        }
        foreach (array_values($values) as $i => $value) {
            $type = $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            // 値が ? より多いと false になる。そのまま実行すると、余った値が黙って捨てられる
            if (!$statement->bindValue($i + 1, $value, $type)) {
                $this->setErrorInfo($statement->errorInfo());
                return false;
            }
        }
        if (!$statement->execute()) {
            $this->setErrorInfo($statement->errorInfo());
            return false;
        }
        $this->setError('', 0);
        $this->affectedRows = $statement->rowCount();
        return $statement->columnCount() === 0 ? $this->affectedRows : $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 結果をまとめて受け取らず、1 行ずつ読む。読み終えるまで、この接続でほかの SQL は実行できない。
     * 読み終えたら error() を確かめる（途中で切れたときも、行が終わったのと同じ形で終わる）
     */
    public function stream(string $sql): Generator
    {
        $buffered = self::mysqlAttribute('ATTR_USE_BUFFERED_QUERY');
        // PDO は、読んでいるあいだもこの設定が false のときだけ、途中の失敗を errorInfo() に入れる
        $this->pdo->setAttribute($buffered, false);
        $statement = false;
        try {
            $statement = $this->run($sql);
            if ($statement === false) {
                return;
            }
            // 途中で切れると Warning も出ることがあるので抑え、失敗は下で確かめる
            while (($row = @$statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                yield $row;
            }
            $info = $statement->errorInfo();
            $statement->closeCursor();
            // PHP 7.4.12 以前は、読んでいる途中で接続が切れても errorInfo() に出ない
            if ((int) ($info[1] ?? 0) === 0 && @$this->pdo->query('DO 1') === false) {
                $info = $this->pdo->errorInfo();
            }
            if ((int) ($info[1] ?? 0) !== 0) {
                $this->setErrorInfo($info);
            }
        } finally {
            if ($statement) {
                $statement->closeCursor();
            }
            $this->pdo->setAttribute($buffered, true);
        }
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
        return $this->run('USE `' . str_replace('`', '``', $name) . '`') !== false;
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
        return $this->error;
    }

    public function errorNo(): int
    {
        return $this->errorNo;
    }

    public function serverVersion(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    }

    public function hostInfo(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS);
    }

    /**
     * @return PDOStatement|false
     */
    private function run(string $sql)
    {
        $statement = $this->pdo->query($sql);
        $info = $statement === false ? $this->pdo->errorInfo() : [];
        $this->setError((string) ($info[2] ?? ''), (int) ($info[1] ?? 0));
        return $statement;
    }

    private function setErrorInfo(array $info): void
    {
        $this->setError((string) ($info[2] ?? 'SQLSTATE ' . ($info[0] ?? '')), (int) ($info[1] ?? 0));
    }

    private function setError(string $message, int $number): void
    {
        $this->error = $message;
        $this->errorNo = $number;
    }

    // MySQL 専用の定数。PDO::MYSQL_* は PHP 8.5 で非推奨になり、代わりの Pdo\Mysql は 8.4 からある
    private static function mysqlAttribute(string $name): int
    {
        return class_exists('Pdo\Mysql', false)
            ? constant('Pdo\Mysql::' . $name)
            : constant('PDO::MYSQL_' . $name);
    }
}
