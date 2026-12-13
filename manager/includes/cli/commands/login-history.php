<?php

require_once MODX_CORE_PATH . 'login_log.class.inc.php';

$usage = 'Usage: php evo.php login:history [--user=ID] [--username=NAME] [--ip=IP] [--result=success|failure] [--limit=N] [--json]';
$filters = [];
$limit = 20;
$json = false;

foreach ($args as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $filters['user'] = (int) substr($arg, strlen('--user='));
        continue;
    }
    if (strpos($arg, '--username=') === 0) {
        $filters['username'] = substr($arg, strlen('--username='));
        continue;
    }
    if (strpos($arg, '--ip=') === 0) {
        $filters['ip'] = substr($arg, strlen('--ip='));
        continue;
    }
    if (strpos($arg, '--result=') === 0) {
        $filters['result'] = strtolower(substr($arg, strlen('--result=')));
        if (!in_array($filters['result'], [EvoLoginLog::RESULT_SUCCESS, EvoLoginLog::RESULT_FAILURE], true)) {
            cli_usage($usage);
        }
        continue;
    }
    if (strpos($arg, '--limit=') === 0) {
        $limit = max(1, min(1000, (int) substr($arg, strlen('--limit='))));
        continue;
    }
    if ($arg === '--json') {
        $json = true;
        continue;
    }

    cli_usage($usage);
}

if (!EvoLoginLog::tableReady()) {
    cli_err('The login history table does not exist. Run the updater (install/) first.');
    exit(1);
}

$rows = EvoLoginLog::rows($filters, 'logged_at DESC, id DESC', 0, $limit);
if (!$rows) {
    cli_out('(no login history)');
    exit(0);
}

// 端末を乱さないよう、制御文字（C0・C1）と双方向の制御文字は ? に置き換える
$printable = static function ($value) {
    return preg_replace(
        '/[\x00-\x1F\x7F\x{0080}-\x{009F}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',
        '?',
        mb_scrub((string) $value, 'UTF-8')
    );
};

foreach ($rows as $row) {
    if ($json) {
        cli_out(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        continue;
    }

    cli_out(sprintf(
        '%s  %s  %s  %s  %s (id %d)  %s',
        date('Y-m-d H:i:s', (int) $row['logged_at']),
        $row['result'],
        $row['reason'],
        $row['ip'] !== '' ? $row['ip'] : '-',
        $printable($row['username']),
        (int) $row['internalKey'],
        $printable($row['user_agent'])
    ));
}
