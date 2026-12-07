<?php
global $errors, $tplSnippets;
$selectedSnippets = sessionv('snippet');
$installSampleData = sessionv('installdata') == 1;
if (!hasInstallableElement($tplSnippets, $selectedSnippets, $installSampleData)) {
    return;
}

echo '<h3>' . lang('snippets') . ':</h3>';

foreach ($tplSnippets as $k => $tplInfo) {
    if (!shouldInstallElement($k, $tplInfo['installset'], $selectedSnippets, $installSampleData)) {
        continue;
    }

    if (!is_file($tplInfo['tpl_file_path'])) {
        echo ng($tplInfo['name'], sprintf(
            "%s '%s' %s",
            lang('unable_install_snippet'),
            $tplInfo['tpl_file_path'],
            lang('not_found')
        ));
        continue;
    }

    $entry = $tplInfo['entry'];
    $f = [
        'snippet' => element_body($entry),
        'description' => $entry['manifest']->description(),
    ];
    $dbv_snippet = db()->getObject('site_snippets', "name='" . db()->escape($tplInfo['name']) . "'");
    if (!$dbv_snippet) {
        $f['name'] = $tplInfo['name'];
        $f['category'] = getCreateDbCategory($tplInfo['category']);
        if ($f['category'] === false) {
            $errors += 1;
            showError();
            return;
        }
        $f = array_merge(nullToEmpty($f), element_meta_fields($entry), [
            'properties' => element_properties_json($entry, null),
        ]);
        $rs = db()->insert(
            db()->escape($f),
            '[+prefix+]site_snippets'
        );
        if (dbWriteFailed($rs)) {
            $errors += 1;
            showError();
            return;
        }
        echo ok($tplInfo['name'], lang('installed'));
        continue;
    }
    $f = array_merge(nullToEmpty($f), element_meta_fields($entry), [
        'properties' => element_properties_json($entry, $dbv_snippet->properties),
    ]);
    if (dbWriteFailed(db()->update(db()->escape($f), '[+prefix+]site_snippets', "name='" . db()->escape($tplInfo['name']) . "'"))) {
        $errors += 1;
        showError();
        return;
    }
    echo ok($tplInfo['name'], lang('upgraded'));
}
