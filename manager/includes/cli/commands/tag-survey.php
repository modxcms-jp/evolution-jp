<?php
/**
 * Command: tag:survey
 * Description: 本文・テンプレート・チャンクのタグの書き方を調べ、思わぬ動きになりやすい所を件数と場所で出す。何も書き換えない
 */

require_once MODX_CORE_PATH . 'tag_survey.class.inc.php';

$usage = implode("\n", [
    'Usage: php evo.php tag:survey [--rule=RULE] [--limit=N] [--json]',
    '  Reads the resources, templates and chunks, and counts the tags that may not work as expected. Nothing is changed.',
    '  --rule=RULE  List where the rule was found.',
    '  --limit=N    Number of places to list (default: 50).',
    '  --json       Print every place as one JSON object per line.',
]);

$rule = '';
$limit = 50;
$json = false;
foreach ($args as $arg) {
    if ($arg === '--help') {
        cli_out($usage);
        return;
    }
    if (strpos($arg, '--rule=') === 0 && isset(EvoTagSurvey::RULES[substr($arg, strlen('--rule='))])) {
        $rule = substr($arg, strlen('--rule='));
    } elseif (preg_match('/^--limit=([1-9]\d{0,5})$/', $arg, $m)) {
        $limit = (int) $m[1];
    } elseif ($arg === '--json') {
        $json = true;
    } else {
        cli_usage($usage . "\n\nRules:\n  " . implode("\n  ", array_keys(EvoTagSurvey::RULES)));
    }
}

$sources = [
    ['resource', 'site_content', 'pagetitle', 'content'],
    ['template', 'site_templates', 'templatename', 'content'],
    ['chunk', 'site_htmlsnippets', 'name', 'snippet'],
];
$places = array_fill_keys(array_keys(EvoTagSurvey::RULES), 0);
$items = $places;
$read = [];
$listed = 0;
foreach ($sources as [$type, $table, $nameColumn, $column]) {
    $read[$type] = 0;
    $lastId = 0;
    // 本文をまとめて読むとメモリーが足りなくなるので、少しずつ読む
    while (true) {
        $query = db()->table($table)->where('id', '>', $lastId);
        if ($type === 'resource') {
            $query->where('deleted', 0);
        }
        $rows = $query->orderBy('id')->limit(100)->get(['id', $nameColumn, $column]);
        if (!$rows) {
            break;
        }
        foreach ($rows as $row) {
            $lastId = (int) $row['id'];
            $read[$type]++;
            $seen = [];
            foreach (EvoTagSurvey::inspect((string) $row[$column], $type === 'resource') as $finding) {
                $places[$finding['rule']]++;
                $seen[$finding['rule']] = true;
                if ($rule !== '' && $finding['rule'] !== $rule) {
                    continue;
                }
                if ($json) {
                    cli_out(json_encode(
                        ['type' => $type, 'id' => $lastId, 'name' => $row[$nameColumn]] + $finding,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                    ));
                } elseif ($rule !== '' && $listed++ < $limit) {
                    cli_out(cli_printable("{$type} {$lastId} \"{$row[$nameColumn]}\" line {$finding['line']}: {$finding['excerpt']}"));
                }
            }
            foreach ($seen as $name => $unused) {
                $items[$name]++;
            }
        }
    }
}
if ($json) {
    return;
}

if ($rule !== '') {
    if ($listed > $limit) {
        cli_out('... and ' . ($listed - $limit) . ' more. Use --limit=N to list them.');
    }
    cli_out("{$rule}: {$places[$rule]} place(s) in {$items[$rule]} item(s). " . EvoTagSurvey::RULES[$rule]);
    return;
}

cli_out("Read {$read['resource']} resource(s), {$read['template']} template(s), {$read['chunk']} chunk(s).");
arsort($places);
foreach (array_filter($places) as $name => $count) {
    cli_out(sprintf('%6d in %5d  %-22s %s', $count, $items[$name], $name, EvoTagSurvey::RULES[$name]));
}
if (!array_filter($places)) {
    cli_out('Nothing was found.');
    return;
}
cli_out('Use --rule=RULE to list the places. Tags in values and in the output of snippets are not read.');
