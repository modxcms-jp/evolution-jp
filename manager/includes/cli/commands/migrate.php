<?php
/**
 * Command: migrate
 * Description: 未適用のマイグレーションを順に適用する
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'revostyle_switch.class.inc.php';

$migrator = new EvoMigrator();

// baseline を通していない DB は、アップデーター（install/）で上げる
// （イベント名の同期・utf8mb4 への変換・同梱の要素の入れ直しはアップデーターだけが行う）
try {
    $requiresInstaller = $migrator->requiresInstaller();
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}
if ($requiresInstaller) {
    cli_usage(
        'This database has not been upgraded with the installer yet. '
        . 'Upgrade it with the installer (install/) instead of php evo.php migrate.'
    );
}

$result = $migrator->run();

foreach ($result['applied'] as $id) {
    cli_out("Applied {$id}");
}

// キャッシュを消す処理が失敗の出力を潰さないよう、失敗の文を先に出す
if ($result['error'] !== null) {
    $target = $result['failed'] !== null ? "Migration {$result['failed']} failed" : 'Migration failed';
    cli_err("{$target}: {$result['error']}");
}

// 管理画面のテーマが RevoStyle のサイトは、聞かずに AuroraFlow に切り替える（Web のアップデーターはオプションの画面で聞く）。
// 切り替えたら、Web と同じく settings_version を今の版にする。上げないと、あとで RevoStyle を選び直した人のテーマも次の migrate で替わる
$themeSwitch = $result['error'] === null ? EvoRevoStyleSwitch::run(true) : ['result' => 'skipped'];
if ($themeSwitch['result'] === 'switched') {
    $message = sprintf(
        'Switched the manager theme from RevoStyle to AuroraFlow (system setting: %s, users: %d)',
        $themeSwitch['system'] ? 'yes' : 'no',
        $themeSwitch['users']
    );
    cli_out($message);
    evo()->logEvent(0, 1, $message, 'Upgrade');
    // テーマはもう替わっているので、ここで失敗しても止めずに、下のキャッシュの削除まで進める
    try {
        (new EvoMigrationHelper())->saveSetting('settings_version', (string) evo()->getVersionData('version'));
    } catch (Throwable $e) {
        cli_err('Warning: could not update settings_version: ' . $e->getMessage());
    }
} elseif ($themeSwitch['result'] === 'missing' || $themeSwitch['result'] === 'failed') {
    cli_err(
        'Warning: did not switch the manager theme from RevoStyle to AuroraFlow: '
        . ($themeSwitch['result'] === 'missing' ? 'manager/media/style/AuroraFlow/ is missing' : $themeSwitch['error'])
    );
}

// 適用の途中で止まった場合も、済んだ分は反映されているのでキャッシュを消す。
// テーマの切り替えに失敗したときも消す（トランザクションの効かない MyISAM の表では、一部だけ替わっていることがある。もう一度実行すれば残りも替わる）。
// 時刻を過ぎた予約は、アップデーターと同じく、次のアクセスで反映させる
if ($result['applied'] || $result['failed'] !== null || in_array($themeSwitch['result'], ['switched', 'failed'], true)) {
    evo()->clearCache(['reflectDueSchedules' => true]);
}

if ($result['error'] !== null) {
    exit(1);
}

if (!$result['applied'] && $themeSwitch['result'] !== 'switched') {
    cli_out('Nothing to migrate.');
}
