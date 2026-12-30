<?php

// 復元（EvoBackupManager::restoreFile()）のあとの、適用済みのマイグレーションの記録の回帰テスト。
//   docker exec -w /var/www/html <名前>-app php .github/validation/restore-migrations.php
// サイトの DB に小さなダンプを戻し、終わったら元に戻す（検証環境でだけ流す）。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';
require_once MODX_CORE_PATH . 'migrator.class.inc.php';

$table = function (string $name): string {
    return '`' . db()->table_prefix . $name . '`';
};
$records = function (): array {
    return array_column(db()->run('SELECT id FROM [+prefix+]migrations ORDER BY id'), 'id');
};
$manager = new EvoBackupManager();
$snapshots = [];
$restore = function (string $sql) use ($manager, &$snapshots) {
    $file = tempnam(sys_get_temp_dir(), 'restore');
    file_put_contents($file, $sql);
    $result = $manager->restoreFile($file);
    unlink($file);
    if ($result['pre_restore_file'] !== '') {
        $snapshots[] = rtrim($manager->store()->dir(), '/') . '/' . $result['pre_restore_file'];
    }
    if (!$result['ok']) {
        throw new RuntimeException('restore failed: ' . json_encode($result));
    }
};
$setVersion = function (string $version) use ($table): string {
    return "REPLACE INTO {$table('system_settings')} (setting_name, setting_value) VALUES ('settings_version', '{$version}');\n";
};

// サイト全体のダンプに見えるよう、$except のほかの表への INSERT を足す（行は入らない）
$whole = function (string $sql, string $except = '') use ($table): string {
    $names = [
        'site_content', 'document_groups', 'site_templates', 'site_tmplvars', 'site_tmplvar_contentvalues', 'site_htmlsnippets',
        'site_snippets', 'site_plugins', 'site_modules', 'manager_users', 'user_attributes', 'user_roles', 'user_settings',
    ];
    foreach (array_diff($names, [$except]) as $name) {
        $sql .= "INSERT INTO {$table($name)} SELECT * FROM {$table($name)} WHERE 1=0;\n";
    }
    return $sql;
};

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};

$rows = db()->run('SELECT * FROM [+prefix+]migrations');
$version = (new EvoMigrator())->settingsVersion();
$before = $records();
$reset = function () use ($rows, $version, $setVersion) {
    db()->run('DELETE FROM [+prefix+]migrations');
    foreach ($rows as $row) {
        db()->run('INSERT INTO [+prefix+]migrations (id, applied_at) VALUES (?, ?)', [$row['id'], $row['applied_at']]);
    }
    db()->query(rtrim($setVersion(db()->escape($version)), ";\n"));
};

try {
    $restore($whole($setVersion($version)));
    $check('同じバージョンのダンプに記録が無ければ、今の記録を残す', $records(), $before);

    db()->query(rtrim($setVersion('0'), ";\n"));
    $restore($whole($setVersion($version)));
    $check('新規インストールの直後（settings_version が 0）に、同じバージョンのダンプを戻しても、今の記録を残す', $records(), $before);

    $restore($whole($setVersion('0')));
    $check('settings_version が 0 のダンプでも、今の記録を残す', $records(), $before);

    // 途中で失敗した復元のあとは、DB のバージョンだけが古く、記録が残っている
    db()->query(rtrim($setVersion('1.2.6J'), ";\n"));
    $restore($setVersion('1.2.6J'));
    $check('ほかのバージョンでも、一部の表だけのダンプでは、今の記録を残す', $records(), $before);
    $restore($whole($setVersion('1.2.6J'), 'site_htmlsnippets'));
    $check('チャンクの表だけを外したダンプでも、今の記録を残す（戻していないチャンクの予約の日時が二重に変わらない）', $records(), $before);
    $restore($whole($setVersion('1.2.6J')));
    $check('古いダンプを戻し直したときも、記録を空にする', $records(), []);
    $reset();

    $restore($whole($setVersion('1.2.6J')));
    $check('ほかのバージョンのダンプに記録が無ければ、記録を空にする', $records(), []);
    $check('記録を空にすると、すべてのマイグレーションが待ちになる', (new EvoMigrator())->pending(), (new EvoMigrator())->all());
    $reset();

    // 変更履歴（文書と片方だけがダンプにあるとき）
    $revisions = function (): array {
        return array_column(db()->run('SELECT target_id FROM [+prefix+]site_revisions ORDER BY id'), 'target_id');
    };
    $document = "INSERT INTO {$table('site_content')} SELECT * FROM {$table('site_content')} WHERE 1=0;\n";
    $history = "DELETE FROM {$table('site_revisions')};\n"
        . "INSERT INTO {$table('site_revisions')} (type, target_id, content, source) VALUES ('document', 1, '{}', 'edit'), ('document', 999999, '{}', 'edit');\n";
    $restore($document . $history);
    $check('文書と変更履歴のあるダンプでは、ダンプの履歴になる', $revisions(), ['1', '999999']);
    $restore($setVersion($version));
    $check('文書も変更履歴も無いダンプでは、履歴は変わらない', $revisions(), ['1', '999999']);
    $restore($history);
    $check('変更履歴だけのダンプでは、履歴が戻り、文書の無い履歴だけが消える', $revisions(), ['1']);
    $restore($document . "CREATE TABLE IF NOT EXISTS {$table('site_revision')} (id int);\nDROP TABLE {$table('site_revision')};\n");
    $check('変更履歴の無いダンプ（前の下書きの表がある）では、履歴を空にする', $revisions(), []);

    $restore($setVersion('1.3.0J') . "DELETE FROM {$table('migrations')};\nINSERT INTO {$table('migrations')} (id, applied_at) VALUES ('{$before[0]}', 1);\n");
    $check('ダンプに記録があれば、ダンプの記録になる', $records(), [$before[0]]);
} finally {
    $reset();
    foreach ($snapshots as $snapshot) {
        is_file($snapshot) && unlink($snapshot);
    }
    evo()->clearCache();
}
$check('サイトを元に戻した', [$records(), (new EvoMigrator())->settingsVersion()], [$before, $version]);
exit($failed ? 1 : 0);
