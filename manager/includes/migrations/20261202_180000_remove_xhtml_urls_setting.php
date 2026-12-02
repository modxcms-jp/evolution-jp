<?php

/**
 * 廃止した設定「XHTML形式のURL」（xhtml_urls）の行を消す。
 * makeUrl() はいつも生の URL を返し、[~ ~] の置き換えが HTML 用に & を &amp; にする（assets/docs/deprecations.md）。
 * 行が無ければ何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->hasSetting('xhtml_urls')) {
        return;
    }
    $m->log('Removing retired setting xhtml_urls', ['value' => (string)$m->setting('xhtml_urls')]);
    $m->deleteSetting('xhtml_urls');
};
