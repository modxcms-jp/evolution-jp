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

$stored = EvoSettingsForm::storedValues();
// 画面を表示したあとに、ほかの人か別のタブが変えた項目。控えが無ければ（ログインし直したなど）分からないので null
$snapshot = EvoSettingsForm::recallSnapshot(post_strvar('settings_snapshot'));
$changed = $snapshot === null ? null : EvoSettingsForm::changedKeys($snapshot, $stored);

$warnings = warnings($stored, $changed);
if ($warnings) {
    // 入力を残して画面へ戻し、理由をダイアログで出す（画面は本文に重ねたモーダルなので、ページ全体の応答を返さない）
    keepInput((array)$changed);
    sessionv('*mgrFormValues.17.settings_snapshot', EvoSettingsForm::rememberSnapshot(
        EvoSettingsForm::snapshot($stored, (array)sessionv('pluginSettingNames.system', []))
    ));
    manager()->noticeDialog(implode('<br>', array_map(static function ($warning) {
        return nl2br(hsc($warning));
    }, $warnings)), lang('warning'));
    header('Location: index.php?a=17');
    exit;
}

$before = EvoSettingsForm::storedValues();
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
// 画面の枠（言語・テーマ・帯・ツリー）に効く設定を変えたときは、管理画面ごと読み直す
$after = EvoSettingsForm::storedValues();
foreach (['manager_language', 'manager_theme', 'manager_color_scheme', 'manager_direction', 'modx_charset', 'manager_activity_bar',
             'manager_tree_narrow', 'tree_pane_open_default'] as $key) {
    if ((string)($before[$key] ?? '') !== (string)($after[$key] ?? '')) {
        header('Location: index.php?a=2&refresh=reload');
        return;
    }
}
header('Location: index.php?a=17&refresh=all');


/**
 * 戻った画面に出す入力を残す。ほかで変わった項目は残さず、今の保存値を出す
 */
function keepInput(array $changed): void
{
    // 全部外したチェックボックスは届かないので、空として残す
    $unchecked = array_intersect(
        array_diff(EvoSettingsForm::checkboxNames(), array_keys(postv())),
        (array)sessionv('settingsScreenFields', [])
    );
    manager()->saveFormValues(17, array_fill_keys($unchecked, ''));

    // パスワードの欄は伏せ字で出し直すので、打った値をセッションに残さない
    $drop = array_merge($changed, ['smtppw']);
    // 既定のテンプレートがほかで変わったら、前の値を元にした一括変更の選択も残さない
    if (in_array('default_template', $changed, true)) {
        $drop[] = 'reset_template';
    }
    sessionv('*mgrFormValues.17', array_diff_key((array)sessionv('mgrFormValues.17', []), array_flip($drop)));
}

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

function warnings(array $stored, ?array $changed)
{
    // ほかで変わった項目は、届いた値を使わずに今の値を出すので、値の決まりを確かめない
    $warnings = EvoSettingsForm::problems(array_diff_key(postv(), array_flip((array)$changed)), $stored);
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
        $warning = in_array($key, (array)$changed, true) ? '' : invalidPageWarning($key, lang($titleKey));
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
        return withConflict($warnings, $changed);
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
    return withConflict($warnings, $changed);
}

/**
 * 入力の誤りの理由に、ほかで変わった項目の知らせを足す。保存しないときは、打ったパスワードが残らないことも知らせる
 */
function withConflict(array $warnings, ?array $changed): array
{
    if ($changed === null) {
        $warnings[] = lang('settings_changes_unknown');
    } elseif ($changed) {
        $warnings[] = sprintf(lang('settings_changed_by_others'), implode("\n", array_map(static function ($label) {
            return "・{$label}";
        }, EvoSettingsForm::labels($changed))));
    }
    if ($warnings && post_strvar('smtppw', EvoSettingsForm::PASSWORD_MASK) !== EvoSettingsForm::PASSWORD_MASK) {
        $warnings[] = lang('settings_password_not_kept');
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
 * 保存してよい設定名。本体の設定（定義と default.config.php）と、画面を表示したときに
 * プラグインのイベントの出力から覚えた欄の名前（セッション pluginSettingNames.system）
 */
function allowedSettingNames(array $default_config): array
{
    return array_merge(
        EvoSettingsForm::names('system'),
        array_map('strval', array_keys($default_config)),
        ['site_id'],
        (array)sessionv('pluginSettingNames.system', [])
    );
}

/**
 * 保存しないキーのうち、画面の HTML に無かったもの（プラグインが JS で足した欄など）をシステムログに残す。
 * 画面にある補助の欄（テンプレートの一括変更、言語ごとの初期文面など）は設定ではないので残さない
 */
function logUnknownKeys(array $allowed): void
{
    $unknown = array_diff(
        array_map('strval', array_keys(postv())),
        $allowed,
        (array)sessionv('settingsScreenFields', []),
        ['a', 'csrf_token', 'settings_snapshot']
    );
    if (!$unknown) {
        return;
    }
    evo()->logEvent(0, 2, 'Settings not saved because the settings screen did not output these fields', 'Settings', [
        'names' => array_values($unknown),
    ]);
}

// 文字列として加工してから保存する設定（配列は受け付けない）
function stringSettingKeys()
{
    return [
        'fixed_site_url', 'manager_url_name', 'rb_base_url', 'export_dir', 'snapshot_path', 'rb_base_dir', 'filemanager_path',
        'error_page', 'unauthorized_page', 'site_start', 'manager_language', 'new_file_permissions',
        'new_folder_permissions', 'smtppw',
    ];
}

function save_settiongs()
{
    $default_config = include(MODX_CORE_PATH . 'default.config.php');
    $allowed = allowedSettingNames($default_config);
    logUnknownKeys($allowed);
    $form_v = array_intersect_key(postv(), array_flip($allowed)) + $default_config;
    $form_v['settings_version'] = evo()->getVersionData('version');

    $savethese = [];
    foreach ($form_v as $k => $v) {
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
            case 'fixed_site_url':
                // スキーム・ホスト・ポートをそろえ、パスはサイトの設置場所に合わせる。形式が正しくなければ空（自動）にする
                $v = init::normalize_site_url($v, MODX_BASE_URL);
                break;
            case 'manager_url_name':
                // 使えるかは warnings() が確かめてある
                $v = trim($v);
                break;
            case 'site_url':
            case 'base_url':
                // 毎回自動で決まる値なので保存しない（site_url を固定するときは fixed_site_url）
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
