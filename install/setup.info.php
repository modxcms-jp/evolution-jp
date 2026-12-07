<?php

// 同梱の要素（assets/ の manifest.json と、外から入れた旧い雛形）を集める（collect_elements() は install/functions.php）。
// 作る配列の形は、DB に入れる処理（install/processors/prc_ins*.inc.php）とオプション画面（install/actions/options.php）が読む。
// アップデートでは、upgrade が偽の要素（既定はテンプレート・TV・チャンク）は集めない

$isUpgrade = (bool)sessionv('is_upgradeable');
$blankToNull = static function ($value) {
    return $value === '' ? null : $value;
};

// setup Template template files - array : name, description, type - 0:file or 1:content, parameters, category
$tplTemplates = [];
foreach (collect_elements('template') as $entry) {
    $manifest = $entry['manifest'];
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    $tplTemplates[] = [
        'templatename'  => $manifest->elementName(),
        'description'   => element_description_with_version($entry),
        'type'          => null,
        'tpl_file_path' => $entry['tpl_file_path'],
        'entry'         => $entry,
        'category'      => $manifest->category() ?: null,
        'installset'    => $manifest->installSet()
    ];
}

// setup Template Variable template files
$tplTVs = [];
foreach (collect_elements('tv') as $entry) {
    $manifest = $entry['manifest'];
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    $tv = $manifest->tv();
    $tplTVs[] = [
        'name'                 => $manifest->elementName(),
        'caption'              => $blankToNull($tv['caption']),
        'description'          => element_description_with_version($entry),
        'input_type'           => $blankToNull($tv['inputType']),
        'elements'             => $blankToNull($tv['inputOptions']),
        'default_text'         => $blankToNull($tv['default']),
        'display'              => $blankToNull($tv['outputWidget']),
        'display_params'       => $blankToNull($tv['outputWidgetParams']),
        'tpl_file_path'        => $entry['tpl_file_path'] /* not currently used */,
        'entry'                => $entry,
        'category'             => $manifest->category() ?: null,
        'installset'           => $manifest->installSet(),
        'template_assignments' => implode(',', $tv['templateAssignments'])
    ];
}

// setup chunks template files - array : name, description, type - 0:file or 1:content, file or content
$tplChunks = [];
foreach (collect_elements('chunk') as $entry) {
    $manifest = $entry['manifest'];
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    $tplChunks[] = [
        'name'          => $manifest->elementName(),
        'description'   => $manifest->description(),
        'tpl_file_path' => $entry['tpl_file_path'],
        'entry'         => $entry,
        'category'      => $manifest->category() ?: null,
        'overwrite'     => $manifest->upgrade() ? 'true' : 'false',
        'installset'    => $manifest->installSet()
    ];
}

// setup snippets template files - array : name, description, type - 0:file or 1:content, file or content,properties
$tplSnippets = [];
foreach (collect_elements('snippet') as $entry) {
    $manifest = $entry['manifest'];
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    $compareParams = [
        'name'     => $manifest->elementName(),
        'category' => 'snippet',
        'version'  => element_display_version($entry),
    ];
    if ($isUpgrade && compare_check($compareParams) === 'same') {
        continue;
    }
    $tplSnippets[] = [
        'name'          => $manifest->elementName(),
        'description'   => element_description_with_version($entry),
        'tpl_file_path' => $entry['tpl_file_path'],
        'entry'         => $entry,
        'properties'    => EvoElementProperties::toLegacyString($manifest->properties()) ?: null,
        'category'      => $manifest->category() ?: null,
        'installset'    => $manifest->installSet()
    ];
}

// setup plugins template files - array : name, description, type - 0:file or 1:content, file or content,properties
$tplPlugins = [];
$pluginEntries = collect_elements('plugin');

// 後継のプラグインが旧名（legacyNames）として持つプラグインは候補に出さない。
// 古いファイルが残っていると、後継が止めるはずの旧プラグインを入れ直してしまう。
// 後継が「同じ版」で候補に出ない場合も含めるため、版の比較より前に集める
// （管理画面で旧プラグインを有効にするのは利用者の自由なので、インストーラーが入れないだけにする）
$supersededNames = [];
foreach ($pluginEntries as $entry) {
    foreach ($entry['manifest']->legacyNames() as $legacyName) {
        $supersededNames[$legacyName] = true;
    }
}

foreach ($pluginEntries as $entry) {
    $manifest = $entry['manifest'];
    if (isset($supersededNames[$manifest->elementName()])) {
        continue;
    }
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    $compare = $isUpgrade ? compare_check([
        'name'         => $manifest->elementName(),
        'category'     => 'plugin',
        'version'      => element_display_version($entry),
        'legacy_names' => implode(',', $manifest->legacyNames()),
    ]) : '';
    if ($compare === 'same') {
        continue;
    }
    $tplPlugins[] = [
        'name'          => $manifest->elementName(),
        'description'   => element_description_with_version($entry),
        'tpl_file_path' => $entry['tpl_file_path'],
        'entry'         => $entry,
        'properties'    => EvoElementProperties::toLegacyString($manifest->properties()) ?: null,
        'events'        => implode(',', $manifest->events()),
        'guid'          => $manifest->guid() ?: null,
        'category'      => $manifest->category() ?: null,
        'legacy_names'  => implode(',', $manifest->legacyNames()),
        'user_disabled' => $compare === 'disabled',
        'disabled'      => '0',
        'installset'    => $manifest->installSet()
    ];
}

// setup modules - array : name, description, type - 0:file or 1:content, file or content,properties, guid,enable_sharedparams
$tplModules = [];
foreach (collect_elements('module') as $entry) {
    $manifest = $entry['manifest'];
    if ($isUpgrade && !$manifest->upgrade()) {
        continue;
    }
    if ($isUpgrade && compare_check([
        'name'     => $manifest->elementName(),
        'category' => 'module',
        'version'  => element_display_version($entry),
    ]) === 'same') {
        continue;
    }
    $tplModules[] = [
        'name'          => $manifest->elementName(),
        'description'   => element_description_with_version($entry),
        'tpl_file_path' => $entry['tpl_file_path'],
        'entry'         => $entry,
        'properties'    => EvoElementProperties::toLegacyString($manifest->properties()) ?: null,
        'guid'          => $manifest->guid() ?: null,
        'shareparams'   => (int)$manifest->sharedParams(),
        'category'      => $manifest->category() ?: null,
        'installset'    => $manifest->installSet()
    ];
}
