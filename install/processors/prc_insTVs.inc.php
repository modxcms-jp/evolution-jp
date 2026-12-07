<?php
global $errors, $tplTVs;
if (sessionv('is_upgradeable')) {
    return;
}

$selectedTVs = sessionv('tv');
$installSampleData = sessionv('installdata') == 1;
if (!hasInstallableElement($tplTVs, $selectedTVs, $installSampleData)) {
    return;
}

echo "<h3>" . lang('tvs') . ":</h3> ";
foreach ($tplTVs as $i => $tplInfo) {
    if (!shouldInstallElement($i, $tplInfo['installset'], $selectedTVs, $installSampleData)) {
        continue;
    }

    $name = $tplInfo['name'];
    $f = [];
    $f['type'] = $tplInfo['input_type'];
    $f['caption'] = $tplInfo['caption'];
    $entry = $tplInfo['entry'];
    $f['description'] = $entry['manifest']->description();
    $f['category'] = getCreateDbCategory($tplInfo['category']);
    if ($f['category'] === false) {
        $errors += 1;
        showError();
        return;
    }
    $f['elements'] = $tplInfo['elements'];
    $f['default_text'] = $tplInfo['default_text'];
    $f['display'] = $tplInfo['display'];
    $f['display_params'] = $tplInfo['display_params'];

    $dbv_tmplvar = db()->getObject('site_tmplvars', "name='" . $name . "'");
    if (!$dbv_tmplvar) {
        $f['name'] = $name;
        $tmplvarid = db()->insert(
            db()->escape(array_merge(nullToEmpty($f), element_meta_fields($entry))),
            '[+prefix+]site_tmplvars'
        );
        if (dbWriteFailed($tmplvarid)) {
            $errors += 1;
            showError();
            return;
        }
        echo ok($name, lang('installed'));
    } else {
        $tmplvarid = $dbv_tmplvar->id;
        $rs = db()->update(
            db()->escape(array_merge(nullToEmpty($f), element_meta_fields($entry))),
            '[+prefix+]site_tmplvars',
            "id='" . $tmplvarid . "'"
        );
        if (dbWriteFailed($rs)) {
            $errors += 1;
            showError();
            return;
        }
        if (dbWriteFailed(db()->delete('[+prefix+]site_tmplvar_templates', "tmplvarid='" . $dbv_tmplvar->id . "'"))) {
            $errors += 1;
            showError();
            return;
        }
        echo ok($name, lang('upgraded'));
    }

    // add template assignments
    $templatenames = explode(',', $tplInfo['template_assignments']);
    if (empty($templatenames)) {
        continue;
    }

    // add tv -> template assignments
    foreach ($templatenames as $templatename) {
        $dbv_template = db()->getObject(
            'site_templates',
            "templatename='" . db()->escape($templatename) . "'"
        );
        if (!$dbv_template) {
            continue;
        }
        db()->insert(
            ['tmplvarid' => $tmplvarid, 'templateid' => $dbv_template->id],
            '[+prefix+]site_tmplvar_templates'
        );
        // この表には AUTO_INCREMENT の列が無く、成功しても insert() は 0 を返すので、エラー番号だけで確かめる
        if (db()->getLastErrorNo()) {
            $errors += 1;
            showError();
            return;
        }
    }
}
