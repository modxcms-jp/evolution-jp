<?php
/**
 * Command: update:check
 * Description: 新しいバージョンが公開されているかを GitHub で確かめる（ファイルと DB は変えない）
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'update_check.class.inc.php';

$usage = <<<'TXT'
Usage: php evo.php update:check

Asks GitHub for the releases and tells whether a newer version is published.
The result is kept in temp/update_check.json, which the dashboard of the manager reads.
Set ONLINE_UPDATE=off in .env to turn the check off.
TXT;

foreach ($args as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        cli_out($usage);
        return;
    }
    cli_usage($usage);
}

// 別のユーザーで作った鍵と記録のファイルは、ウェブサーバーが書けなくなる
$ownerProblem = cli_owner_problem(MODX_BASE_PATH, 'update:check');
if ($ownerProblem !== null) {
    cli_usage($ownerProblem);
}

$check = new EvoUpdateCheck();
$result = $check->run(time(), true);
if ($result['state'] === 'off') {
    cli_usage('The update check is turned off (ONLINE_UPDATE=off).');
}
if ($result['state'] === 'invalid') {
    cli_usage('Unknown value of ONLINE_UPDATE: ' . getenv(EvoUpdateCheck::SETTING) . ' (use off, check or apply).');
}
if ($result['state'] === 'busy') {
    cli_usage('Another update check is running.');
}
if ($result['state'] === 'failed') {
    cli_usage('The update check failed: ' . $result['error']);
}

$currentVersion = EvoMigrator::codeVersion();
$notice = $check->notice($currentVersion);
$show = static function (string $label, string $tag, string $suffix = ''): void {
    cli_out("{$label}: " . EvoReleaseSource::tagVersion($tag) . $suffix);
    cli_out(EvoReleaseSource::notesUrl($tag));
};
if ($notice['same'] !== null) {
    $show('New version', $notice['same'], " (now {$currentVersion})");
} else {
    $series = EvoReleaseSource::series($currentVersion);
    cli_out("Already up to date: {$currentVersion} is the latest release in the {$series} series.");
}
if ($notice['other'] !== null) {
    $show('Newer series', $notice['other']);
}
