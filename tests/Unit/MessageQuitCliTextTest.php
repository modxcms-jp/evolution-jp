<?php

use PHPUnit\Framework\TestCase;

/**
 * #2368: CLI で messageQuit() に入ったときに標準エラーへ出す文。
 * HTML の表でなく文字だけで、システムログの error と同じ値（メッセージ・SQL・場所）と、ログと突き合わせる trace_id を出す
 */
final class MessageQuitCliTextTest extends TestCase
{
    private function error(array $values): array
    {
        return array_merge([
            'type' => '',
            'number' => 0,
            'message' => '',
            'file' => '',
            'line' => 0,
            'source' => '',
            'query' => '',
            'last_query' => '',
        ], $values);
    }

    public function testSqlErrorShowsMessageAndQueryOnce(): void
    {
        $sql = 'SELECT * FROM `evo`.`modx_missing`';
        $text = message_quit_cli_text('SQL Query', $this->error([
            'message' => "Execution of a query to the database failed - Table 'evo.modx_missing' doesn't exist",
            'query' => $sql,
            'last_query' => $sql,
        ]), 'abc123');

        $this->assertSame(
            "Error: Execution of a query to the database failed - Table 'evo.modx_missing' doesn't exist\n"
            . "Context: SQL Query\n"
            . "Query: {$sql}\n"
            . "Trace ID: abc123 (see the system log)\n",
            $text
        );
    }

    public function testPhpErrorShowsTypeLocationSourceAndLastQuery(): void
    {
        $text = message_quit_cli_text('Snippet - Foo line:12', $this->error([
            'type' => 'WARNING',
            'number' => E_WARNING,
            'message' => 'Undefined variable $x',
            'file' => '/var/www/html/assets/snippets/foo.php',
            'line' => 12,
            'source' => "echo \$x;\n",
            'last_query' => 'SELECT 1',
        ]), 'abc123');

        $this->assertSame(
            "Error: Undefined variable \$x\n"
            . "Context: Snippet - Foo line:12\n"
            . "Last query: SELECT 1\n"
            . "PHP error: WARNING[2]\n"
            . "File: /var/www/html/assets/snippets/foo.php:12\n"
            . "Source: echo \$x;\n"
            . "Trace ID: abc123 (see the system log)\n",
            $text
        );
    }

    public function testEmptyValuesAreOmitted(): void
    {
        $text = message_quit_cli_text('', $this->error(['message' => 'Empty $from parameters in DBAPI::select().']), '');

        $this->assertSame("Error: Empty \$from parameters in DBAPI::select().\n", $text);
    }
}
