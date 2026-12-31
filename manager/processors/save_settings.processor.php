<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    alert()->setError(3);
    alert()->dumpError();
}

require_once MODX_CORE_PATH . 'special_pages.class.inc.php';
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

$warnings = warnings();
if ($warnings) {
    manager()->saveFormValues(17);
    evo()->webAlertAndQuit(implode("\n", $warnings), 'index.php?a=17');
    exit;
}

$managerPath = evo()->getManagerPath();

if (!save_settiongs()) {
    echo 'Failed to update setting value!';
    exit;
}

if (post_choicevar('reset_template', [1, 2], 0)) {
    reset_template();
}

cleanup_tv();
fix_pulishedon();
repairDocs();
evo()->clearCache();
setPermission();
EvoFormFlow::noticeSaved();

// 管理画面の URL の名前を変えたら、今の URL は開けなくなる。新しい URL の画面を、管理画面ごと読み直して開く
require_once MODX_CORE_PATH . 'manager_url.inc.php';
$newManagerPath = MODX_BASE_URL . EvoManagerUrl::resolveName(
    EvoManagerUrl::envName(),
    trim(post_strvar('manager_url_name', EvoManagerUrl::DEFAULT_NAME)),
    MODX_BASE_PATH
) . '/';
if ($newManagerPath !== $managerPath) {
    header("Location: {$newManagerPath}index.php?a=2&refresh=reload");
    return;
}
header("Location: index.php?a=7&refresh=page");


function setPermission()
{
    $rb_base_dir = str_replace('[(base_path)]', MODX_BASE_PATH, formv('rb_base_dir'));

    if (!is_dir($rb_base_dir . 'images')) {
        mkd($rb_base_dir . 'images');
    }
    if (!is_dir($rb_base_dir . 'files')) {
        mkd($rb_base_dir . 'files');
    }
    if (!is_dir($rb_base_dir . 'media')) {
        mkd($rb_base_dir . 'media');
    }
    $export_dir = str_replace('[(base_path)]', MODX_BASE_PATH, exportDirOrDefault(formv('export_dir')));
    if (!is_dir($export_dir)) {
        mkd($export_dir);
    }
    require_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
    $snapshotStore = new EvoSnapshotStore(formv('snapshot_path'));
    if ($snapshotStore->problem() === '') {
        $snapshotStore->ensureDir();
    }

    if (is_writable(MODX_CORE_PATH . 'config.inc.php')) {
        if (!chmod(MODX_CORE_PATH . 'config.inc.php', 0444)) {
            echo 'Failed to change permissions for config.inc.php';
        }
    }
}

function mkd($path)
{
    $rs = @mkdir($path, 0777, true);
    if ($rs) {
        $rs = @chmod($path, 0777);
    }
    return $rs;
}

// 空にされたらエクスポート先は既定値に戻す
function exportDirOrDefault($value)
{
    return trim((string)$value) === '' ? '[(base_path)]temp/export/' : $value;
}

function formv($key, $default = null)
{
    if (in_array($key, ['filemanager_path', 'rb_base_dir', 'export_dir', 'snapshot_path'])) {
        $value = postv($key, $default);
        if (!is_string($value)) {
            $value = '';
        }
        return str_replace(MODX_BASE_PATH, '[(base_path)]', $value);
    }
    return postv($key, $default);
}

function warnings()
{
    $warnings = EvoSettingsForm::problems(postv(), EvoSettingsForm::storedValues());
    if (!is_dir(str_replace('[(base_path)]', MODX_BASE_PATH, formv('filemanager_path')))) {
        $warnings[] = lang('configcheck_filemanager_path');
    }
    if (!is_dir(str_replace('[(base_path)]', MODX_BASE_PATH, formv('rb_base_dir')))) {
        $warnings[] = lang('configcheck_rb_base_dir');
    }
    // 変えた値はすべて確かめる。今の値のままなら、外を指す・専用でないフォルダのときだけ止める
    // （書き込めないだけなら、関係のない設定の保存は止めない。作成・復元のときに知らせる）
    require_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
    $snapshotStore = new EvoSnapshotStore(formv('snapshot_path'));
    $snapshotProblem = $snapshotStore->problem();
    $snapshotChanged = EvoSnapshotStore::normalizeValue(formv('snapshot_path'))
        !== EvoSnapshotStore::normalizeValue(config('snapshot_path'));
    if ($snapshotProblem !== '' && ($snapshotChanged || $snapshotProblem !== EvoSnapshotStore::UNWRITABLE)) {
        $warnings[] = evo()->parseText(lang('snapshot_path_invalid'), ['snapshot_path' => $snapshotStore->dir()]);
    }
    foreach (EvoSpecialPages::all() as $key => [$name, $titleKey]) {
        $warning = invalidPageWarning($key, lang($titleKey));
        if ($warning) {
            $warnings[] = $warning;
        }
    }
    $managerUrlWarning = managerUrlResourceWarning();
    if ($managerUrlWarning) {
        $warnings[] = $managerUrlWarning;
    }
    // 管理画面の URL を変えるときも、フレンドリー URL と同じ書き換えの規則が要る
    $managerRenamed = !in_array(trim(post_strvar('manager_url_name')), ['', 'manager'], true);
    if (post_strvar('friendly_urls') !== '1' && !$managerRenamed) {
        return $warnings;
    }

    require_once MODX_CORE_PATH . 'htaccess.class.inc.php';
    $result = EvoHtaccess::ensure(MODX_BASE_PATH, config('base_url'), true, serverv('SERVER_SOFTWARE', ''));
    if ($result === EvoHtaccess::FAILED_PLACE) {
        $warnings[] = lang('settings_friendlyurls_alert');
    } elseif (in_array($result, [EvoHtaccess::NO_REWRITE, EvoHtaccess::FAILED_WRITE], true)) {
        $warnings[] = lang('settings_friendlyurls_alert2');
    } elseif ($managerRenamed && $result === EvoHtaccess::NO_SAMPLE && preg_match('/Apache|LiteSpeed/i', serverv('SERVER_SOFTWARE', ''))) {
        $warnings[] = lang('settings_friendlyurls_alert');
    }
    return $warnings;
}

// 管理画面の URL の名前を変えるとき、同じ URL になるリソースがあれば保存しない（そのリソースのページが開けなくなる）
function managerUrlResourceWarning(): string
{
    require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
    $name = trim(post_strvar('manager_url_name'));
    if ($name === '' || $name === trim((string) config('manager_url_name'))) {
        return '';
    }
    // リソースの URL は「接頭辞 + 別名」になる
    $prefix = (string) config('friendly_url_prefix');
    $alias = $prefix !== '' && strpos($name, $prefix) === 0 ? substr($name, strlen($prefix)) : $name;
    $rows = db()->table('site_content')->where('alias', $alias)->where('deleted', 0)->get(['id']);
    foreach ($rows as $row) {
        $conflict = EvoUrlPathConflict::detectForDocument((int) $row['id'], $name);
        if ($conflict && $conflict['kind'] === 'manager') {
            return sprintf(lang('manager_url_resource_exists'), (int) $row['id']);
        }
    }
    return '';
}

// 今の設定値から変えた項目だけを確かめる（既にある値は設定の点検で知らせる）
function invalidPageWarning($key, $name)
{
    $value = formv($key, '');
    $value = is_string($value) ? trim($value) : '';
    if ($value === trim((string) config($key)) || !ctype_digit($value) || (int) $value === 0) {
        return '';
    }
    $id = (int) $value;
    if (EvoSpecialPages::problem($id) === '') {
        return '';
    }
    return sprintf(lang('settings_page_invalid_msg'), $name, $id);
}

/**
 * フォームから送られてくるが、設定ではないキー（保存しない）
 */
function nonSettingKeys()
{
    return [
        'a',
        'csrf_token',
        'reload_site_unavailable',
        'reload_captcha_words',
        'reload_emailsubject',
        'reload_websignupemail_message',
        'reload_system_email_webreminder_message',
        // 設定画面の補助項目（テンプレートの一括変更、言語ごとの初期文面）
        'reset_template',
        'old_template',
        'captcha_words_default',
        'emailsubject_default',
        'siteunavailable_message_default',
        'system_email_websignup_default',
        'system_email_webreminder_default',
    ];
}

// 文字列として加工してから保存する設定（配列は受け付けない）
function stringSettingKeys()
{
    return [
        'base_url', 'fixed_site_url', 'manager_url_name', 'rb_base_url', 'export_dir', 'snapshot_path', 'rb_base_dir', 'filemanager_path',
        'error_page', 'unauthorized_page', 'site_start', 'manager_language', 'new_file_permissions',
        'new_folder_permissions', 'smtppw',
    ];
}

function save_settiongs()
{
    $default_config = include(MODX_CORE_PATH . 'default.config.php');
    $form_v = postv() + $default_config;
    $form_v['settings_version'] = evo()->getVersionData('version');

    $savethese = [];
    $non_settings = nonSettingKeys();
    foreach ($form_v as $k => $v) {
        if (in_array($k, $non_settings, true)) {
            continue;
        }
        // 空のキーと 0 のキー（'0' は整数 0 として届く）は設定名にならないので保存しない
        if ($k === '' || $k === 0 || $k === '0') {
            continue;
        }
        // 文字列として扱う設定は、配列で送られたら保存しない（今の値のまま）
        if (is_array($v) && in_array($k, stringSettingKeys(), true)) {
            continue;
        }
        // 欄の形（upload_maxsize の MB など）を保存の形にする。読めない値は保存せず、今の値を残す
        $v = EvoSettingsForm::storedValue((string)$k, $v);
        if ($v === null) {
            continue;
        }
        switch ($k) {
            case 'base_url':
                if ($v !== '' && $v !== '/') {
                    $v = '/' . trim($v, '/') . '/';
                }
                break;
            case 'fixed_site_url':
                // スキーム・ホスト・ポートをそろえ、パスはサイトの設置場所に合わせる。形式が正しくなければ空（自動）にする
                $v = init::normalize_site_url($v, MODX_BASE_URL);
                break;
            case 'manager_url_name':
                // 使えるかは warnings() が確かめてある
                $v = trim($v);
                break;
            case 'site_url':
                // 毎回自動で決まる値なので保存しない（固定するときは fixed_site_url）
                continue 2;
            case 'use_udperms':
                // 管理者だけが変える。飛ばさないと、押せない欄の既定値（0）が保存される
                if (!manager()->isAdmin()) {
                    continue 2;
                }
                break;
            case 'rb_base_url':
                $v = init::normalize_rb_base_url($v, config('site_url'), MODX_BASE_URL);
                break;
            case 'snapshot_path':
                // 読むとき（EvoSnapshotStore::dir()）と同じ規則で保存する
                $v = EvoSnapshotStore::normalizeValue($v);
                break;
            case 'export_dir':
                $v = exportDirOrDefault($v);
                // no break
            case 'rb_base_dir':
            case 'filemanager_path':
                if ($v !== '[(base_path)]') {
                    $v = rtrim($v, '/') . '/';
                }
                if (strpos($v, MODX_BASE_PATH) === 0) {
                    $v = '[(base_path)]' . substr($v, strlen(MODX_BASE_PATH));
                }
                break;
            case 'error_page':
            case 'unauthorized_page':
                if (trim($v) !== '' && !is_numeric($v)) {
                    $v = post_strvar('site_start');
                }
                break;

            case 'lst_custom_contenttype':
            case 'txt_custom_contenttype':
                // Skip these
                continue 2;
                break;
            case 'manager_language':
                if (evo()->languageFile(MODX_CORE_PATH . 'lang/', $v) === '') {
                    $v = 'en';
                }
                break;
            case 'new_file_permissions':
            case 'new_folder_permissions':
                if (strlen($v) == 3) {
                    $v = '0' . $v;
                }
                break;
            case 'smtppw':
                if ($v === '********************') {
                    continue 2;
                }
                $v = trim($v);
                $v = base64_encode($v) . substr(str_shuffle('abcdefghjkmnpqrstuvxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'),
                        0, 7);
                $v = str_replace('=', '%', $v);
                break;
        }
        $v = is_array($v) ? implode(',', $v) : $v;

        $savethese[] = sprintf(
            "('%s', '%s')",
            db()->escape($k),
            db()->escape($v)
        );
    }
    // Run a single query to save all the values
    return db()->query(
        sprintf(
            "REPLACE INTO %s (setting_name, setting_value) VALUES %s",
            evo()->getFullTableName('system_settings'),
            implode(', ', $savethese)
        )
    );
}

function reset_template()
{
    $mode = post_choicevar('reset_template', [1, 2], 0);
    // テンプレートの id。0（テンプレートなし）も正しい値。設定画面の「(blank)」は value="" で送られるので 0 とする。読めなければ null
    $defaultTemplate = postv('default_template') === '' ? 0 : post_uintvar('default_template');
    if ($defaultTemplate === null) {
        return;
    }
    if ($mode === 1) {
        db()->update(
            ['template' => $defaultTemplate],
            '[+prefix+]site_content',
            where('type', 'document')
        );
        return;
    }
    $oldTemplate = post_uintvar('old_template');
    if ($mode === 2 && $oldTemplate !== null) {
        db()->update(
            ['template' => $defaultTemplate],
            '[+prefix+]site_content',
            where('template', $oldTemplate)
        );
    }
}

function cleanup_tv()
{
    $rs = db()->select(
        'DISTINCT contentid',
        [
            '[+prefix+]site_tmplvar_contentvalues tvc',
            'LEFT JOIN [+prefix+]site_content doc ON doc.id=tvc.contentid'
        ],
        'doc.id IS NULL'
    );
    if (!db()->count($rs)) {
        return;
    }
    $docs = [];
    while ($row = db()->getRow($rs)) {
        $docs[] = $row['contentid'];
    }
    db()->delete(
        '[+prefix+]site_tmplvar_contentvalues',
        where_in('contentid', $docs)
    );
}

function fix_pulishedon() {
    db()->update(
        'publishedon=editedon',
        '[+prefix+]site_content',
        [
            "published=1 AND deleted=0 AND publishedon=0",
            "AND pub_date<".request_time(),
            sprintf(
                "AND (unpub_date=0 OR unpub_date>'%s')",
                request_time()
            )
        ]
    );
}

function repairDocs() {
    db()->update(
        'editedon=createdon',
        '[+prefix+]site_content',
        'editedon=0'
    );
}
