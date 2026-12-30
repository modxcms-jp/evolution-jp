<?php
// document-save-regression.js の道具。コンテナの中で動かし、標準入力の JSON の命令を実行して結果を JSON で返す
define('BASE', '/var/www/html/');
$db = new PDO('mysql:host=db;dbname=evodb;charset=utf8mb4', 'user', 'password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$prefix = getenv('TABLE_PREFIX') ?: 'modx_';

function rows(string $sql): array
{
    global $db, $prefix;
    $result = $db->query(str_replace('{p}', $prefix, $sql));
    return $result->columnCount() ? $result->fetchAll(PDO::FETCH_ASSOC) : [];
}

function systemLogs(): array
{
    return glob(BASE . 'temp/logs/system/*/*/*.php') ?: [];
}

function uploadedFiles(): array
{
    return preg_grep('@/pasted-doc-9\d{3}-\d+\.png$@', glob(BASE . 'content/images/*/*/*.png') ?: []);
}

$command = json_decode(stream_get_contents(STDIN), true);
$out = [];
switch ($command['op']) {
    case 'sql':
        foreach ($command['sql'] as $sql) {
            $out[] = rows($sql);
        }
        break;
    case 'reset':
        foreach ($command['sql'] as $sql) {
            rows($sql);
        }
        foreach (uploadedFiles() as $file) {
            unlink($file);
        }
        @mkdir(BASE . 'temp/dsr', 0777, true);
        file_put_contents(BASE . 'temp/dsr/mode.json', json_encode($command['mode']));
        shell_exec('php ' . BASE . 'evo.php cache:clear');
        @unlink(BASE . 'temp/dsr/events.jsonl');
        break;
    case 'before':
        clearstatcache();
        $out['log'] = (int)rows('SELECT COALESCE(MAX(id),0) AS id FROM {p}manager_log')[0]['id'];
        $out['system'] = [];
        foreach (systemLogs() as $file) {
            $out['system'][$file] = filesize($file);
        }
        foreach (['siteCache.idx.php', 'config.siteCache.idx.php', 'basicConfig.php'] as $name) {
            touch(BASE . 'temp/cache/' . $name, 946684800);
        }
        file_put_contents(BASE . 'temp/cache/dsr.pageCache.php', 'dsr');
        rows("REPLACE INTO {p}page_cache (cache_key, url, document_id) VALUES (REPEAT('d',64), 'dsr', 1)");
        break;
    case 'after':
        clearstatcache();
        $state = $command['state'];
        foreach (['siteCache.idx.php', 'config.siteCache.idx.php', 'basicConfig.php'] as $name) {
            $out['cache'][$name] = filemtime(BASE . 'temp/cache/' . $name) === 946684800 ? 'kept' : 'rewritten';
        }
        $out['cache']['pageCacheFile'] = is_file(BASE . 'temp/cache/dsr.pageCache.php');
        $out['cache']['pageCacheRow'] = count(rows("SELECT cache_key FROM {p}page_cache WHERE url='dsr'"));
        preg_match('/\$cacheRefreshTime = (\d+)/', file_get_contents(BASE . 'temp/cache/basicConfig.php'), $m);
        $out['cache']['refreshTime'] = $m[1] ?? null;
        $out['content'] = rows('SELECT * FROM {p}site_content WHERE id>=9000 ORDER BY id');
        $out['tv'] = rows('SELECT contentid, tmplvarid, value FROM {p}site_tmplvar_contentvalues WHERE contentid>=9000 ORDER BY contentid, tmplvarid');
        $out['groups'] = rows('SELECT document, document_group FROM {p}document_groups WHERE document>=9000 ORDER BY document, document_group');
        $out['revisions'] = rows("SELECT target_id, source, restored_from, createdby, content FROM {p}site_revisions WHERE type='document' AND target_id>=9000 ORDER BY id");
        $out['managerLog'] = rows(sprintf('SELECT internalKey, username, action, itemid, itemname, message FROM {p}manager_log WHERE id>%d ORDER BY id', $state['log']));
        $out['systemLog'] = [];
        foreach (systemLogs() as $file) {
            $added = (string)file_get_contents($file, false, null, $state['system'][$file] ?? 0);
            foreach (array_filter(explode("\n", $added)) as $line) {
                $entry = json_decode($line, true);
                if ($entry) {
                    $out['systemLog'][] = [$entry['level'], $entry['message'], $entry['context']['source'] ?? ''];
                }
            }
        }
        $out['files'] = array_values(preg_replace('@/\d{4}/\d{2}/@', '/Y/m/', uploadedFiles()));
        $events = @file(BASE . 'temp/dsr/events.jsonl', FILE_IGNORE_NEW_LINES) ?: [];
        $out['events'] = array_map(static function ($line) {
            return json_decode($line, true);
        }, $events);
        break;
    case 'cleanup':
        foreach ($command['sql'] as $sql) {
            rows($sql);
        }
        foreach (uploadedFiles() as $file) {
            unlink($file);
        }
        foreach (glob(BASE . 'temp/dsr/*') as $file) {
            unlink($file);
        }
        @rmdir(BASE . 'temp/dsr');
        @unlink(BASE . 'temp/cache/dsr.pageCache.php');
        shell_exec('php ' . BASE . 'evo.php cache:clear');
        break;
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
