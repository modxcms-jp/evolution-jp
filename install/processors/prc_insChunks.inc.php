<?php
global $errors, $tplChunks, $modx_version;
$selectedChunks = sessionv('chunk');
$installSampleData = sessionv('installdata') == 1;
if (!hasInstallableElement($tplChunks, $selectedChunks, $installSampleData)) {
    return;
}

echo sprintf('<h3>%s:</h3>', lang('chunks'));
foreach ($tplChunks as $i => $tplInfo) {
    if (!shouldInstallElement($i, $tplInfo['installset'], $selectedChunks, $installSampleData)) {
        continue;
    }
    if (!is_file($tplInfo['tpl_file_path'])) {
        echo ng(
            $tplInfo['name'],
            sprintf(
                "%s '%s' %s",
                lang('unable_install_chunk'),
                $tplInfo['tpl_file_path'],
                lang('not_found')
            )
        );
        continue;
    }
    $entry = $tplInfo['entry'];
    $field = [
        'name' => $tplInfo['name'],
        'description' => $entry['manifest']->description(),
        'snippet' => element_body($entry),
        'category' => getCreateDbCategory($tplInfo['category'])
    ];
    if ($field['category'] === false) {
        $errors++;
        showError();
        return;
    }

    $rs = db()->select(
        '*',
        '[+prefix+]site_htmlsnippets',
        sprintf(
            "name='%s'",
            db()->escape($tplInfo['name'])
        )
    );
    if (!db()->count($rs)) {
        $rs = db()->insert(db()->escape(array_merge(nullToEmpty($field), element_meta_fields($entry))), '[+prefix+]site_htmlsnippets');
        if (dbWriteFailed($rs)) {
            $errors++;
            showError();
            return;
        }
        echo ok($tplInfo['name'], lang('installed'));
        continue;
    }
    if ($tplInfo['overwrite'] !== 'false') {
        $updated = db()->update(
            db()->escape(array_merge(nullToEmpty($field), element_meta_fields($entry))),
            '[+prefix+]site_htmlsnippets',
            sprintf("name='%s'", db()->escape($tplInfo['name']))
        );
        if (dbWriteFailed($updated)) {
            $errors++;
            showError();
            return;
        }
        echo ok($tplInfo['name'], lang('upgraded'));
        continue;
    }
    $swap_name = $tplInfo['name'] . '-' . str_replace('.', '_', $modx_version);
    $i = 0;
    while ($i < 100) {
        $field['name'] = $i ? sprintf('%s(%s)', $swap_name, $i) : $swap_name;
        $rs = db()->select(
            '*',
            '[+prefix+]site_htmlsnippets',
            sprintf(
                "name='%s'",
                db()->escape($field['name'])
            )
        );
        if (!db()->count($rs)) {
            break;
        }
        $i++;
    }
    $rs = db()->insert(db()->escape(array_merge(nullToEmpty($field), element_meta_fields($entry))), '[+prefix+]site_htmlsnippets');
    if (dbWriteFailed($rs)) {
        $errors++;
        showError();
        return;
    }
    echo ok($tplInfo['name'], lang('upgraded'));
}
