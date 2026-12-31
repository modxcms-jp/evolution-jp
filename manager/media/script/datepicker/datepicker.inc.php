<?php

class DATEPICKER
{
    public function getDP()
    {
        global $modx_lang_attribute;

        return parseText(
            file_get_contents(__DIR__ . '/datepicker.tpl'),
            [
                'manager_asset_url' => MODX_MANAGER_ASSET_URL,
                'format' => js_literal(evo()->config('datetime_format', 'YYYY/mm/dd')),
                'datepicker_css_ver' => asset_version(MODX_MANAGER_PATH . 'media/script/datepicker/datepicker.css'),
                'datepicker_js_ver' => asset_version(MODX_MANAGER_PATH . 'media/script/datepicker/datepicker.js'),
                'lang' => js_literal($modx_lang_attribute === 'ja' ? 'ja' : 'en'),
            ]
        );
    }
}
