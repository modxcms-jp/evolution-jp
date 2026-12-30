<?php
/**
 * アップデート診断の JSON の窓口（a=312）。POST のみ。
 * 同じ系列の新しいバージョンを GitHub から取得して検証し、このサーバーでアップデートできるかを調べる。
 * サイトのファイルは変えず、temp/upgrade/ の作業用のディレクトリは、どの終わり方でも消す。
 * サーバーに強制終了されて残ったものは、次の診断か system:upgrade が消す。
 *
 * 応答: {"state":"ready|blocked|latest","html":"結果"}
 * GitHub の応答の本文やサーバーのパスは画面に出さず、システムログに残す
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!is_post()) {
    http_response_code(405);
    exit;
}
if (!evo()->hasPermission('settings')) {
    http_response_code(403);
    exit;
}

require_once MODX_CORE_PATH . 'update_check.class.inc.php';
require_once MODX_CORE_PATH . 'system_upgrade.class.inc.php';
require_once MODX_CORE_PATH . 'upgrade_db_check.class.inc.php';

/** 一覧に出すファイルの数。超える分は件数だけ出す */
const UPDATE_DIAGNOSIS_LIST_LIMIT = 20;

// 通信と展開の間、同じ利用者のほかの画面の要求を待たせない
session_write_close();

$upgrade = new EvoSystemUpgrade(MODX_BASE_PATH);
$state = 'blocked';
// 1 件は ['reason' => 理由の種類, 'values' => 文に差し込む値, 'items' => 並べるもの]
$problems = [];
$notes = [];
$plan = null;

$mode = EvoUpdateCheck::mode();
if ($mode === 'off') {
    $problems[] = ['reason' => 'setting_off'];
} elseif ($mode === 'invalid') {
    $problems[] = ['reason' => 'setting_invalid', 'values' => [getenv(EvoUpdateCheck::SETTING)]];
} else {
    // 画面が閉じられても片付けまで進める。時間切れの Fatal では、終了時の処理が片付ける
    ignore_user_abort(true);
    @set_time_limit(300);
    register_shutdown_function([$upgrade, 'cleanup']);
    // EvoSystemUpgrade は、呼ぶ側が警告を例外に変えている前提で書かれている
    set_error_handler(static function ($severity, $message, $file, $line) {
        if (!(error_reporting() & $severity) || in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        $upgrade->checkZipExtension();
        $upgrade->checkSite();
        $upgrade->lock();
        if (!$upgrade->chooseRelease(null)) {
            $state = 'latest';
        } elseif (!$upgrade->fetch(static function () {
        })['verified']) {
            $problems[] = ['reason' => 'digest_missing'];
        } else {
            $upgrade->extract(static function () use (&$notes) {
                $notes[] = 'update_diagnosis_group_note';
            });
            foreach (EvoUpgradeDbCheck::problems(null, false) as $problem) {
                $items = [];
                if ($problem['kind'] === 'innodb') {
                    $items = array_column($problem['tables'], 'name');
                } elseif ($problem['kind'] === 'utf8mb4') {
                    $items = $problem['convert'];
                } elseif ($problem['kind'] === 'utf8mb4_unknown') {
                    evo()->logEvent(0, 2, 'Could not list the tables to convert to utf8mb4', 'Update diagnosis', ['error' => $problem['error']]);
                }
                $problems[] = ['reason' => $problem['kind'], 'items' => $items];
            }
            $plan = $upgrade->inspect();
            $state = $problems ? 'blocked' : 'ready';
        }
    } catch (EvoUpgradeFailure $e) {
        $values = $e->values();
        $problem = ['reason' => $e->reason(), 'items' => $values['files'] ?? []];
        if ($problem['reason'] === 'link_dir') {
            $problem['values'] = [$values['dir']];
        } elseif ($problem['reason'] === 'not_writable') {
            if ($values['dir'] === '') {
                $problem['reason'] = 'root_not_writable';
            } else {
                $problem['values'] = [$values['dir'] . '/'];
            }
        } elseif ($problem['reason'] === 'disk_space') {
            $problem['values'] = [evo()->nicesize($values['bytes'])];
        } elseif ($problem['reason'] === 'php_version') {
            $problem['values'] = [$values['version'], $values['required'], PHP_VERSION];
        }
        $problems[] = $problem;
        $plan = $values['plan'] ?? null;
        evo()->logEvent(0, 2, 'The update diagnosis stopped', 'Update diagnosis', ['reason' => $e->reason(), 'error' => $e->getMessage()]);
    } catch (Throwable $e) {
        $problems[] = ['reason' => 'unexpected'];
        evo()->logEvent(0, 3, 'The update diagnosis failed', 'Update diagnosis', [
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);
    } finally {
        restore_error_handler();
        $upgrade->cleanup();
    }
}

$list = static function (array $items): string {
    $html = '';
    foreach (array_slice($items, 0, UPDATE_DIAGNOSIS_LIST_LIMIT) as $item) {
        $html .= '<li>' . hsc($item) . '</li>';
    }
    if (count($items) > UPDATE_DIAGNOSIS_LIST_LIMIT) {
        $html .= '<li>' . hsc(sprintf(lang('update_diagnosis_more'), count($items) - UPDATE_DIAGNOSIS_LIST_LIMIT)) . '</li>';
    }
    return $html === '' ? '' : "<ul class=\"wrap-anywhere\">{$html}</ul>";
};

if ($state === 'ready') {
    $heading = sprintf(lang('update_diagnosis_ready'), $upgrade->newVersion());
} elseif ($state === 'latest') {
    $version = $upgrade->currentVersion();
    $heading = sprintf(lang('update_diagnosis_latest'), $version, EvoReleaseSource::series($version));
} else {
    $heading = lang('update_diagnosis_blocked');
}
// 結果と確認することの箱と、変わるファイルの箱に分ける。箱の中の 1 件ごとの div が、まとまりの間を空ける
$result = sprintf('<div class="%s">%s</div>', $state === 'blocked' ? 'errmsg' : 'okmsg', hsc($heading));
foreach ($problems as $problem) {
    $key = 'update_diagnosis_reason_' . $problem['reason'];
    $result .= sprintf(
        '<div><h3>%s</h3><p>%s</p>%s</div>',
        hsc(vsprintf(lang($key), $problem['values'] ?? [])),
        hsc(lang("{$key}_next")),
        $list($problem['items'] ?? [])
    );
}
foreach ($notes as $note) {
    $result .= '<p class="warning">' . hsc(lang($note)) . '</p>';
}
if ($state === 'ready') {
    $result .= '<p>' . hsc(lang('update_diagnosis_manual')) . '</p>';
}
if ($state !== 'latest') {
    $result .= sprintf(
        '<p><a href="https://modx.jp/docs/update.html" target="_blank" rel="noopener">%s</a></p>',
        hsc(lang('dashboard_update_howto'))
    );
}
$html = "<div class=\"section\"><div class=\"sectionBody\">{$result}</div></div>";

if ($plan !== null) {
    $files = '<p>' . hsc(lang('update_diagnosis_files_note')) . '</p>';
    foreach ([
        'update_diagnosis_changed_root' => $plan['changed_root'],
        'update_diagnosis_changed_assets' => $plan['changed_assets'],
        'update_diagnosis_carried' => $plan['carried'],
        'update_diagnosis_dropped' => $plan['dropped'],
    ] as $label => $names) {
        // assets/ は配布物のファイルが並ぶだけなので、数だけを出す
        $body = $label === 'update_diagnosis_changed_assets' ? '' : $list($names);
        $files .= sprintf('<div><h3>%s</h3>%s</div>', hsc(sprintf(lang($label), count($names))), $body);
    }
    $html .= sprintf(
        '<div class="section"><div class="sectionHeader">%s</div><div class="sectionBody">%s</div></div>',
        hsc(lang('update_diagnosis_files')),
        $files
    );
}

header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['state' => $state, 'html' => $html]);
