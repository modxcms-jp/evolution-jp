<?php

if (postv('chkagree') !== null) {
    sessionv('*chkagree', post_boolvar('chkagree') ? 1 : 0);
}

if (post_textvar('adminname') !== null) {
    sessionv('*adminname', post_textvar('adminname'));
}
if (post_textvar('adminemail') !== null) {
    sessionv('*adminemail', post_textvar('adminemail'));
}
// 管理者のパスワードは、確かめて通ればハッシュだけを持つ（管理画面で設定するときと同じ決まり）
$adminPasswordError = sessionv('is_upgradeable') ? '' : installerTakeAdminPassword(true);

if (!sessionv('is_upgradeable') && trim(sessionv('adminemail', '')) === '') {
    $ph['connection_error'] = lang('alert_enter_adminemail');
    include MODX_SETUP_PATH . 'actions/connection.php';
    return;
}

if ($adminPasswordError !== '') {
    $ph['adminpass_error'] = $adminPasswordError;
    include MODX_SETUP_PATH . 'actions/connection.php';
    return;
}

if (sessionv('convert_to_utf8mb4') === null) {
    sessionv('*convert_to_utf8mb4', 1);
}

sessionv('*managerlanguage', sessionv('install_language'));
include_once MODX_SETUP_PATH . 'setup.info.php';

$ph['is_upgradeable'] = sessionv('is_upgradeable');
if ($ph['is_upgradeable']) {
    $ph['optional_items'] = lang('optional_items_update');
    $ph['optional_items_note'] = lang('optional_items_upd_note');
} else {
    $ph['optional_items'] = lang('optional_items');
    $ph['optional_items_note'] = lang('optional_items_new_note');
}

if (sessionv('is_upgradeable')) {
    $ph['install_sample_site'] = '';
} else {
    $ph['install_sample_site'] = block_install_sample_site($ph) . "\n";
}
$elementBlocks = block_elements($elementPlan);

// InnoDB への変換は選べない（必ず行う）ので、変換するテーブルと時間の目安を知らせるだけにする
$ph['convert_innodb_notice'] = '';
if (sessionv('is_upgradeable')) {
    $ph['convert_innodb_notice'] = block_convert_innodb_notice($ph);
}
$ph['has_innodb_notice'] = $ph['convert_innodb_notice'] !== '' ? 1 : 0;

$ph['convert_utf8mb4_option'] = '';
$ph['has_utf8mb4_conversion_option'] = 0;
if (sessionv('is_upgradeable')) {
    $utf8mb4Details = get_utf8mb4_conversion_details();
    if (!empty($utf8mb4Details['has_tables'])) {
        $ph['convert_utf8mb4_option'] = block_convert_utf8mb4_option($ph, $utf8mb4Details) . "\n";
        $ph['has_utf8mb4_conversion_option'] = 1;
    }
}
$ph['offset_timezone_option'] = '';
$ph['has_offset_timezone_option'] = 0;
if (sessionv('is_upgradeable')) {
    require_once MODX_CORE_PATH . 'offset_timezone.class.inc.php';
    $offsetPending = EvoOffsetTimezone::pendingChoice();
    if ($offsetPending !== null) {
        $ph['offset_timezone_option'] = block_offset_timezone_option($ph, $offsetPending) . "\n";
        $ph['has_offset_timezone_option'] = 1;
    }
}
$ph['revostyle_switch_option'] = '';
$ph['has_revostyle_switch_option'] = 0;
if (sessionv('is_upgradeable')) {
    require_once MODX_CORE_PATH . 'revostyle_switch.class.inc.php';
    if (EvoRevoStyleSwitch::pending()) {
        $ph['revostyle_switch_option'] = block_revostyle_switch_option($ph) . "\n";
        $ph['has_revostyle_switch_option'] = 1;
    }
}
$ph['object_list'] = show_object_list($ph, $elementBlocks) . "\n";

echo evo()->parseText(
    file_get_contents(MODX_BASE_PATH . 'install/tpl/options.tpl'),
    $ph
);


function show_object_list($ph, $objects)
{
    if (trim($objects) === '') {
        // 「$lastInstallTime だけを更新する」の文は、下に選ぶ欄があるときは出さない（選ぶ欄と食い違う）
        // InnoDB への変換の知らせが出るときも、同じ（実際には変換するので、「だけを更新する」とは言えない）
        if (empty($ph['has_utf8mb4_conversion_option'])
            && (!empty($ph['has_offset_timezone_option'])
                || !empty($ph['has_revostyle_switch_option'])
                || !empty($ph['has_innodb_notice']))) {
            return '';
        }
        $langKey = !empty($ph['has_utf8mb4_conversion_option']) ? 'no_update_options_with_utf8mb4' : 'no_update_options';
        return evo()->parseText(sprintf('<strong>[+%s+]</strong>', $langKey), $ph);
    }

    $tpl = <<< TPL
<p>[+optional_items_note+]</p>
<p class="actions">
    <button type="button" id="toggle_check_all" class="action-button" data-action="all">[+all+]</button>
    <button type="button" id="toggle_check_none" class="action-button" data-action="none">[+none+]</button>
    <button type="button" id="toggle_check_toggle" class="action-button" data-action="toggle">[+toggle+]</button>
</p>
<div id="installChoices">
[+objects+]
</div>
TPL;
    $ph['objects'] = $objects;
    return evo()->parseText($tpl, $ph);
}

function block_install_sample_site($ph)
{
    $tpl = <<< TPL
<img src="img/sample_site.png" class="options" alt="Sample Data" />
<h3>[+sample_web_site+]</h3>
<p>
<input type="checkbox" name="installdata" id="installdata_field" value="1" [+checked+] />&nbsp;
<label for="installdata_field">[+install_overwrite+] <span class="comname">[+sample_web_site+]</span></label>
</p>
<p>[+sample_web_site_note+]</p>
TPL;
    $ph['checked'] = sessionv('installdata', false) == 1 ? 'checked' : '';
    return evo()->parseText($tpl, $ph);
}

function get_utf8mb4_conversion_details()
{
    $details = [
        'tables' => [],
        'table_list_html' => '',
        'has_tables' => false,
    ];

    include_once MODX_SETUP_PATH . 'convert2utf8mb4.php';

    if (class_exists('convert2utf8mb4')) {
        $tables = [];
        $prefix = sessionv('table_prefix', '');
        $converter = new convert2utf8mb4();
        $canDetermine = false;

        if ($prefix !== '' && method_exists($converter, 'getTablesToConvert')) {
            $result = $converter->getTablesToConvert($prefix);
            if ($result !== null) {
                $tables = $result;
                $canDetermine = true;
            }
        }

        if (!$tables && !$canDetermine && method_exists('convert2utf8mb4', 'getTargetTables')) {
            $tables = convert2utf8mb4::getTargetTables();
            if ($prefix !== '') {
                $tables = array_map(function ($table) use ($prefix) {
                    return $prefix . $table;
                }, $tables);
            }
        }

        if ($tables) {
            $items = [];
            foreach ($tables as $table) {
                $items[] = sprintf(
                    '<li>%s</li>',
                    htmlspecialchars($table, ENT_QUOTES, 'UTF-8')
                );
            }
            $details['table_list_html'] = sprintf(
                '<p>%s</p><ul class="utf8mb4-table-list">%s</ul>',
                lang('utf8mb4_conversion_tables_intro'),
                implode('', $items)
            );
            $details['has_tables'] = true;
        }

        $details['tables'] = $tables;
    }

    return $details;
}

function block_convert_innodb_notice($ph)
{
    require_once MODX_SETUP_PATH . 'convert2innodb.php';
    $tables = (new convert2innodb())->getTablesToConvert((string) sessionv('table_prefix', ''));
    if (!$tables) {
        return '';
    }

    $total = 0;
    $items = [];
    foreach ($tables as $table) {
        $total += $table['bytes'];
        $items[] = sprintf('<li>%s (%s)</li>', hsc_for_tpl($table['name']), hsc_for_tpl(evo()->nicesize($table['bytes'])));
    }

    if ($total < 100 * 1024 * 1024) {
        $estimateKey = 'innodb_conversion_estimate_short';
    } elseif ($total < 1024 * 1024 * 1024) {
        $estimateKey = 'innodb_conversion_estimate_middle';
    } else {
        $estimateKey = 'innodb_conversion_estimate_long';
    }

    $ph['innodb_conversion_summary'] = hsc_for_tpl(sprintf(
        lang('innodb_conversion_summary'),
        count($tables),
        evo()->nicesize($total)
    ));
    $ph['innodb_conversion_estimate'] = hsc_for_tpl(lang($estimateKey));
    $ph['innodb_conversion_table_list'] = implode('', $items);
    $tpl = <<< TPL
<h3>[+convert_title+]</h3>
<p>[+innodb_conversion_intro+]</p>
<p>[+innodb_conversion_summary+]</p>
<ul class="innodb-table-list">[+innodb_conversion_table_list+]</ul>
<p>[+innodb_conversion_estimate+]</p>

TPL;
    return evo()->parseText($tpl, $ph);
}

function block_convert_utf8mb4_option($ph, array $utf8mb4Details)
{
    $convert = sessionv('convert_to_utf8mb4', 1);

    $tpl = <<< TPL
<h3>[+utf8mb4_conversion_title+]</h3>
<p>
    <label><input type="radio" name="convert_to_utf8mb4" value="1" [+convert_checked+] />&nbsp;[+utf8mb4_conversion_enable+]</label><br />
    <label><input type="radio" name="convert_to_utf8mb4" value="0" [+skip_checked+] />&nbsp;[+utf8mb4_conversion_skip+]</label>
</p>
[+utf8mb4_conversion_table_list+]
TPL;
    $ph['convert_checked'] = $convert ? 'checked' : '';
    $ph['skip_checked'] = $convert ? '' : 'checked';
    $ph['utf8mb4_conversion_table_list'] = $utf8mb4Details['table_list_html'];
    return evo()->parseText($tpl, $ph);
}

// 管理画面のテーマが RevoStyle のサイト（EvoRevoStyleSwitch::pending()）だけ、AuroraFlow に切り替えるかを聞く（#2358）。既定は切り替える
function block_revostyle_switch_option($ph)
{
    $switch = sessionv('switch_revostyle', 1);

    $tpl = <<< TPL
<h3>[+revostyle_switch_title+]</h3>
<p>[+revostyle_switch_explain+]</p>
<p>
    <label><input type="radio" name="switch_revostyle" value="1" [+switch_checked+] />&nbsp;[+revostyle_switch_enable+]</label><br />
    <label><input type="radio" name="switch_revostyle" value="0" [+keep_checked+] />&nbsp;[+revostyle_switch_keep+]</label>
</p>
TPL;
    $ph['switch_checked'] = $switch ? 'checked' : '';
    $ph['keep_checked'] = $switch ? '' : 'checked';
    return evo()->parseText($tpl, $ph);
}

// 時差の移し替え（#2025・#2048）で、時差と PHP の時間帯から時間帯を決められない組み合わせのときだけ、直し方を選ばせる。
// 選ぶものは EvoOffsetTimezone::choices()（先頭が既定）。説明と例の文は、時差 0 かどうかで違う
function block_offset_timezone_option($ph, array $pending)
{
    $offset = (int)$pending['offset'];
    $tz = (string)$pending['timezone'];
    $choice = EvoOffsetTimezone::chosen($pending, (string)sessionv('offset_timezone_choice', ''));

    $radios = [];
    foreach (EvoOffsetTimezone::choices($pending) as $value) {
        $radios[] = sprintf(
            '<label><input type="radio" name="offset_timezone_choice" value="%s" %s />&nbsp;%s</label>',
            hsc_for_tpl($value),
            $value === $choice ? 'checked' : '',
            hsc_for_tpl(sprintf(lang('offset_timezone_' . $value), $tz))
        );
    }
    $tpl = <<< TPL
<h3>[+offset_timezone_title+]</h3>
<p>[+offset_timezone_explain+]</p>
<p>
    [+offset_timezone_radios+]
</p>
<p>[+offset_timezone_example+]</p>
TPL;
    $ph['offset_timezone_radios'] = implode("<br />\n    ", $radios);
    // 値はこのあと parseText() を通るので hsc_for_tpl()
    if ($offset === 0) {
        $now = static function ($name) {
            return (new DateTime('now', new DateTimeZone($name)))->format('Y/m/d H:i');
        };
        $ph['offset_timezone_explain'] = hsc_for_tpl(sprintf(lang('offset_timezone_zero_explain'), $tz));
        $ph['offset_timezone_example'] = hsc_for_tpl(sprintf(
            lang('offset_timezone_zero_example'),
            EvoOffsetTimezone::DEFAULT_TIMEZONE,
            $now(EvoOffsetTimezone::DEFAULT_TIMEZONE),
            $tz,
            $now($tz)
        ));
        return evo()->parseText($tpl, $ph);
    }

    $phpOffset = EvoOffsetTimezone::phpOffsetSeconds($tz);
    $ph['offset_timezone_explain'] = hsc_for_tpl(sprintf(
        lang('offset_timezone_explain'),
        EvoOffsetTimezone::formatOffset($offset),
        $tz,
        EvoOffsetTimezone::formatOffset($phpOffset),
        EvoOffsetTimezone::formatOffset($phpOffset + $offset)
    ));
    $nearest = EvoOffsetTimezone::nearestSchedules($offset);
    if ($nearest[EvoOffsetTimezone::KEEP] === null && $nearest[EvoOffsetTimezone::SHIFT] === null) {
        $ph['offset_timezone_example'] = hsc_for_tpl(lang('offset_timezone_no_schedule'));
    } else {
        // 今以前になる予約は、アップデートのあと最初のアクセスで動く
        $format = static function ($time) use ($tz) {
            if ($time === null) {
                return lang('offset_timezone_none');
            }
            if ($time <= time()) {
                return lang('offset_timezone_right_after');
            }
            return (new DateTime('@' . $time))->setTimezone(new DateTimeZone($tz))->format('Y/m/d H:i');
        };
        $ph['offset_timezone_example'] = hsc_for_tpl(sprintf(
            lang('offset_timezone_example'),
            $format($nearest[EvoOffsetTimezone::KEEP]),
            $format($nearest[EvoOffsetTimezone::SHIFT])
        ));
    }
    return evo()->parseText($tpl, $ph);
}

/**
 * 入れる要素を選ぶチェックボックス。種類ごとに見出しを付けて並べる。値は要素の名前（種類の中で一意）。
 * サンプルの要素（installSet に sample）は class に demo を付け、サンプルを入れるときに画面の JS が必ず選ぶ。
 * 利用者が無効にしたプラグイン（status が user_disabled）は、初めて開いたときはチェックを外し、理由を添える。
 * 返す HTML はこのあと parseText() を通るので、値は hsc_for_tpl()
 *
 * @param array<int, array{key: string, manifest: EvoElementManifest, options: array, status: string}> $plan
 */
function block_elements(array $plan)
{
    $byType = [];
    foreach ($plan as $item) {
        $byType[$item['manifest']->type()][] = $item;
    }

    $blocks = [];
    foreach (installElementHeadings() as $type => $heading) {
        if (empty($byType[$type])) {
            continue;
        }
        $selected = sessionv($type);
        $rows = [sprintf('<h3>%s</h3>', lang($heading))];
        foreach ($byType[$type] as $item) {
            $manifest = $item['manifest'];
            $name = $manifest->elementName();
            $version = EvoElementInstaller::version($manifest, $item['options']);
            $userDisabled = $item['status'] === 'user_disabled';
            $rows[] = sprintf(
                '<label><input type="checkbox" name="%s[]" value="%s" class="%s" %s /><span class="comname">%s</span> - %s%s%s</label>',
                $type,
                hsc_for_tpl($name),
                in_array('sample', $manifest->installSet(), true) ? 'toggle demo' : 'toggle',
                is_check($selected, $name, EvoSetup::selectedByDefault($item)) ? 'checked' : '',
                hsc_for_tpl($name),
                $version !== '' ? sprintf('<strong>%s</strong> ', hsc_for_tpl($version)) : '',
                hsc_for_tpl($manifest->description()),
                $userDisabled ? ' <em class="user-disabled">' . hsc_for_tpl(lang('plugin_disabled_in_site')) . '</em>' : ''
            );
        }
        $blocks[] = implode("<br />\n", $rows);
    }
    return implode("\n", $blocks);
}

// 接続・モードの画面から初めて来たとき（選択をまだ保存していない）は $checkedFirst、そのあとは保存した選択に従う
function is_check($selected, $name, $checkedFirst = true)
{
    if (in_array(sessionv('prevAction'), ['connection', 'mode'], true) && sessionv('installdata') === null) {
        return $checkedFirst;
    }
    return is_array($selected) && in_array($name, $selected, true);
}
