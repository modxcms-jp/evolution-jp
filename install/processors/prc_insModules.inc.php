<?php
global $errors, $tplModules;
$selectedModules = sessionv('module');
$installSampleData = sessionv('installdata') == 1;
if (!hasInstallableElement($tplModules, $selectedModules, $installSampleData)) {
    return;
}

echo '<h3>' . lang('modules') . ':</h3>';

foreach ($tplModules as $k => $tplInfo) {
    if (!shouldInstallElement($k, $tplInfo['installset'], $selectedModules, $installSampleData)) {
        continue;
    }

    if (!is_file($tplInfo['tpl_file_path'])) {
        echo ng($tplInfo['name'], sprintf(
            "%s '%s' %s",
            lang('unable_install_module'),
            $tplInfo['tpl_file_path'],
            lang('not_found')
        ));
        continue;
    }

    $entry = $tplInfo['entry'];
    $f = [
        'modulecode' => element_body($entry),
        'description' => $entry['manifest']->description(),
        'enable_sharedparams' => $tplInfo['shareparams'],
    ];

    $dbv_module = db()->getObject('site_modules', "name='" . db()->escape($tplInfo['name']) . "'");
    if (!$dbv_module) {
        $f['name'] = $tplInfo['name'];
        $f['guid'] = $tplInfo['guid'];
        $f['category'] = getCreateDbCategory($tplInfo['category']);
        if ($f['category'] === false) {
            $errors += 1;
            showError();
            return;
        }
        $f = array_merge(nullToEmpty($f), element_meta_fields($entry), [
            'properties' => element_properties_json($entry, null),
        ]);
        if (dbWriteFailed(db()->insert(db()->escape($f), '[+prefix+]site_modules'))) {
            $errors += 1;
            showError();
            return;
        }
        echo ok($tplInfo['name'], lang('installed'));
        continue;
    }
    $f = array_merge(nullToEmpty($f), element_meta_fields($entry), [
        'properties' => element_properties_json($entry, $dbv_module->properties),
    ]);
    $rs = db()->update(
        db()->escape($f),
        '[+prefix+]site_modules',
        "name='" . db()->escape($tplInfo['name']) . "'"
    );
    if (dbWriteFailed($rs)) {
        $errors += 1;
        showError();
        return;
    }
    echo ok($tplInfo['name'], lang('upgraded'));
}
