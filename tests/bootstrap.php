<?php

// 単体テスト用。グローバルの状態を持たないファイルだけを読む。$modx は作らず、DB にも触れない。
// DB・$modx を使うものはここで読まない（assets/docs/testing.md）
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';

$includes = __DIR__ . '/../manager/includes/';
require_once $includes . 'helpers.php';
require_once $includes . 'password_policy.class.inc.php';
require_once $includes . 'json_schema_lite.class.inc.php';
require_once $includes . 'role_permissions.class.inc.php';
require_once $includes . 'manager_actions.class.inc.php';
require_once $includes . 'settings_form.class.inc.php';
require_once $includes . 'element_manifest.class.inc.php';
require_once $includes . 'element_body.class.inc.php';
require_once $includes . 'form_flow.class.inc.php';
require_once $includes . 'element_category.class.inc.php';
require_once $includes . 'element_types.class.inc.php';
require_once $includes . 'element_trash.class.inc.php';
require_once $includes . 'element_trash_list.class.inc.php';
require_once $includes . 'element_list.class.inc.php';
require_once $includes . 'element_operation.class.inc.php';
require_once $includes . 'publish_schedule.class.inc.php';
require_once $includes . 'draft_adoption.class.inc.php';
require_once $includes . 'controls/list_selection.class.php';
require_once $includes . 'controls/resource_icon.class.php';
require_once $includes . 'controls/command_palette.class.php';
require_once $includes . 'controls/resource_search.class.php';
require_once $includes . 'controls/dashboard.class.php';
require_once $includes . 'controls/dashboard_chart.class.php';
require_once $includes . 'manager_log_reader.class.inc.php';
require_once $includes . 'htaccess.class.inc.php';
require_once $includes . 'extenders/dbapi/Query.php';
require_once $includes . 'config_file.class.inc.php';
require_once $includes . 'migrator.class.inc.php';
require_once $includes . 'cookie_token.class.inc.php';
require_once $includes . 'api_token.class.inc.php';
require_once $includes . 'snapshot_store.class.inc.php';
require_once $includes . 'system_log.viewer.inc.php';
require_once $includes . 'undo_store.class.inc.php';
require_once $includes . 'document_undo.class.inc.php';
require_once $includes . 'sibling_order.class.inc.php';
require_once $includes . 'modifier_syntax.class.inc.php';
require_once $includes . 'tag_survey.class.inc.php';
require_once $includes . 'release_source.class.inc.php';
require_once $includes . 'update_check.class.inc.php';
require_once $includes . 'upgrade_files.class.inc.php';
require_once $includes . 'upgrade_backup_zip.class.inc.php';

require_once __DIR__ . '/ExitGuard.php';

register_shutdown_function(static function () {
    // @runInSeparateProcess の子のプロセスは、親が結果を受け取る。ここでは何もしない
    if (function_exists('__phpunit_run_isolated_test')) {
        return;
    }
    // --list-tests などはテストを走らせずに終わる
    foreach (globalv('argv', []) as $arg) {
        if (strpos((string) $arg, '--list-') === 0) {
            return;
        }
    }
    if (\Evo\Tests\ExitGuard::$finished) {
        return;
    }
    // 構文エラーなどの fatal は PHP 自身が文を出す
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
        return;
    }
    fwrite(STDERR, "\nテストが最後まで終わる前に PHP が終了しました。テスト対象が exit() していないか確かめてください（assets/docs/testing.md）\n");
    exit(1);
});
