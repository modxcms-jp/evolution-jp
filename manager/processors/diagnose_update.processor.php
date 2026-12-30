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

/** 一覧に出すファイルの数。超える分は件数だけ出す */
const UPDATE_DIAGNOSIS_LIST_LIMIT = 20;

// 通信と展開の間、同じ利用者のほかの画面の要求を待たせない
session_write_close();

$upgrade = new EvoSystemUpgrade(MODX_BASE_PATH);
$state = 'blocked';
// 止まった理由。['reason' => 理由の種類, 'values' => 文に差し込む値, 'items' => 並べるもの]
$problem = null;
$groupFailed = false;
$plan = null;

if (EvoUpdateCheck::mode() !== 'check') {
    $problem = ['reason' => 'setting', 'values' => [getenv(EvoUpdateCheck::SETTING)]];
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
    // 取得から展開までのあいだは true。ここで起きた理由の無い失敗は、取得の失敗にする
    $downloading = false;
    try {
        $upgrade->checkZipExtension();
        $upgrade->checkSite();
        $upgrade->lock();
        $downloading = true;
        if (!$upgrade->chooseRelease(null)) {
            $state = 'latest';
        } else {
            if (!$upgrade->fetch(static function () {
            })['verified']) {
                throw new RuntimeException('The release has no sha256 digest, so the download cannot be verified.');
            }
            $upgrade->extract(static function () use (&$groupFailed) {
                $groupFailed = true;
            });
            $downloading = false;
            $plan = $upgrade->inspect();
            $state = 'ready';
        }
    } catch (Throwable $e) {
        $reason = $e instanceof EvoUpgradeFailure ? $e->reason() : '';
        $values = $e instanceof EvoUpgradeFailure ? $e->values() : [];
        if ($reason === '') {
            $reason = $downloading ? 'download' : 'unexpected';
        }
        // 場所の空文字はサイトのルート
        $problem = ['reason' => $reason, 'items' => array_map(static function (string $path): string {
            return $path === '' ? lang('update_diagnosis_site_root') : $path;
        }, $values['files'] ?? [])];
        if ($reason === 'disk_space') {
            $problem['values'] = [evo()->nicesize($values['bytes'])];
        } elseif ($reason === 'php_version') {
            $problem['values'] = [$values['version'], $values['required'], PHP_VERSION];
        } elseif ($reason === 'unsupported') {
            $problem['items'] = [lang("update_diagnosis_need_{$values['need']}")];
        }
        $plan = $values['plan'] ?? null;
        evo()->logEvent(0, $reason === 'unexpected' ? 3 : 2, 'The update diagnosis stopped', 'Update diagnosis', [
            'reason' => $reason,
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
    $heading = vsprintf(lang("update_diagnosis_reason_{$problem['reason']}"), $problem['values'] ?? []);
}
// 結果の箱と、変わるファイルの箱に分ける
$result = sprintf('<div class="%s">%s</div>', $state === 'blocked' ? 'errmsg' : 'okmsg', hsc($heading));
if ($problem !== null) {
    $result .= sprintf(
        '<div><p>%s</p>%s</div>',
        hsc(lang("update_diagnosis_reason_{$problem['reason']}_next")),
        $list($problem['items'] ?? [])
    );
}
if ($groupFailed) {
    $result .= '<p class="warning">' . hsc(lang('update_diagnosis_group_note')) . '</p>';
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
