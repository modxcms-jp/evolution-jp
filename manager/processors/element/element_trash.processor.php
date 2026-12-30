<?php
// エレメントのゴミ箱（a=149）の操作と、削除の知らせの「元に戻す」（a=150）。
// URL: index.php?a=150&type=<種類>&op=<restore・purge・empty>&<画面の状態（q・page・orderby・orderdir）>
// POST: batch[]（ゴミ箱の行の id。empty では使わず、その種類の全部）。
// op=undo は token（削除のときにセッションへ控えた番号。1 回だけ使える）の控えの行を restore と同じに戻し、
// 削除した一覧（<一覧の状態（q・category・page・orderby・orderdir）>）へ移る。
// 戻せるものだけを戻し、戻せなかったもの（名前と理由）と、戻さなかった関連の行・親は、移った先のダイアログで知らせる。
// ほかの人が先に戻した・消した行は、何も変えずに件数で知らせる。
// op=undo に format=json を付けると、画面を移らずに結果を JSON で返す（エレメントツリーの削除の「元に戻す」。element-tree.js）。
// ok・message・reload・title と、戻せたときは id（戻したエレメント）・warning（知らせておく理由。無ければ空文字）
// 管理操作ログは 1 件ごとに書くので、index.php の末尾の ID の無い 1 行は書かない（index.php の記録しない番号）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
require_once MODX_CORE_PATH . 'controls/list_selection.class.php';
include_once MODX_CORE_PATH . 'log.class.inc.php';

$type = get_choicevar('type', EvoElementTrashList::TYPES, '');
$op = get_choicevar('op', ['restore', 'purge', 'empty', 'undo'], '');
if ($type === '' || $op === '') {
    alert()->setError(2);
    alert()->dumpError();
}
$asJson = $op === 'undo' && get_choicevar('format', ['json'], '') === 'json';
if (!in_array($type, EvoElementTrashList::types(), true)) {
    if ($asJson) {
        elementTrashJson(false, lang('access_permission_denied'));
        return;
    }
    alert()->setError(3);
    alert()->dumpError();
}

if ($op === 'undo') {
    $ids = EvoElementTrashList::takeUndo(get_strvar('token'));
    if ($ids === null) {
        if ($asJson) {
            elementTrashJson(false, lang('notice_undo_expired'));
            return;
        }
        manager()->noticeDialog(hsc(lang('notice_undo_expired')), lang('notice_undo_failed_title'));
        header('Location: ' . EvoElementList::returnUrl($type, false));
        return;
    }
}

$entries = [];
foreach (EvoElementTrash::rows($type) as $entry) {
    $entries[(int) $entry['id']] = $entry;
}
if ($op === 'empty') {
    $ids = array_keys($entries);
} elseif ($op !== 'undo') {
    $ids = EvoListSelection::postedIds('batch[]');
    if (!$ids) {
        alert()->setError(2);
        alert()->dumpError();
    }
}

$definition = EvoElementTypes::get($type);
$noun = lang($definition['title']);
$targets = array_intersect_key($entries, array_flip($ids));
$missing = count($ids) - count($targets);
$log = new logHandler;
$done = 0;
$lines = [];
$message = '';
$restoredId = 0;

$restoring = $op === 'restore' || $op === 'undo';
if ($restoring) {
    $failures = [];
    $notes = [];
    foreach (EvoElementTrash::restoreOrder(array_values($targets)) as $trashId) {
        $result = EvoElementTrash::restore($trashId);
        if (!$result['ok']) {
            $failures[] = sprintf('%s: %s', $targets[$trashId]['name'], $result['error']);
            continue;
        }
        $done++;
        $restoredId = (int) $result['id'];
        $log->initAndWriteLog(
            sprintf('Restoring element from the trash (%s)', $type),
            '',
            '',
            EvoElementTrashList::PROCESSOR,
            (string) $result['id'],
            $result['name']
        );
        if ($result['detached']) {
            $notes[] = sprintf(lang('element_trash_detached'), $result['name']);
        }
        if ($result['unlinked']) {
            $notes[] = sprintf(lang('element_trash_unlinked'), $result['name']);
        }
        if ($result['skipped']) {
            $notes[] = sprintf(lang('element_trash_skipped'), $result['name'], $result['skipped']);
        }
    }
    if ($done) {
        evo()->clearCache();
        $message = sprintf(lang('notice_element_restored'), $done, $noun);
        if (!$asJson) {
            manager()->notice($message);
        }
    }
    if ($failures) {
        $lines = array_merge([sprintf(lang('element_trash_not_restored'), $noun)], $failures);
    }
    $lines = array_merge($lines, $notes);
    $title = lang('element_trash_restore');
} else {
    foreach ($targets as $trashId => $entry) {
        if (!EvoElementTrash::purge([$trashId])) {
            $lines[] = sprintf(lang('element_op_stopped'), count($targets), $done);
            break;
        }
        $done++;
        // 完全な削除は、種類ごとの削除の番号で記録する
        $log->initAndWriteLog(
            sprintf('Purging element from the trash (%s)', $type),
            '',
            '',
            $definition['actions']['delete'],
            (string) $entry['element_id'],
            $entry['name']
        );
    }
    if ($done) {
        manager()->notice(sprintf(lang('notice_element_purged'), $done, $noun));
    }
    $title = lang('element_trash_purge');
}

if ($missing) {
    $lines[] = sprintf(lang('element_trash_missing'), $missing);
}
if ($asJson) {
    if (!$done) {
        elementTrashJson(false, implode("\n", $lines));
        return;
    }
    elementTrashJson(true, $message, [
        'reload' => (EvoElementTypes::refreshQuery($type)['refresh'] ?? '') === 'reload',
        'title' => $title,
        'id' => $restoredId,
        'warning' => implode("\n", $lines),
    ]);
    return;
}
if ($lines) {
    manager()->noticeDialog(implode('<br>', array_map('hsc', $lines)), $title);
}
header('Location: ' . (
    $op === 'undo'
        ? EvoElementList::returnUrl($type, $done > 0)
        : EvoElementTrashList::returnUrl($type, $restoring && $done > 0)
));

function elementTrashJson(bool $ok, string $message, array $extra = []): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo js_value($extra + ['ok' => $ok, 'message' => $message, 'reload' => false, 'title' => lang('notice_undo_failed_title')]);
}
