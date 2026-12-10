<?php
// パンくずリスト。&config=breadcrumb で読む。呼び出しに書いた引数が、ここの値に勝つ。
// [+home+]（トップへのリンクと区切り。トップのページでは空）と [+delim+]（&delim）は Wayfinder が置き換える
return [
    'hideSubMenus' => 1,
    'ignoreHidden' => true,
    'startId' => 0,
    'outerTpl' => (int) config('site_start') === (int) evo()->documentIdentifier
        ? '@CODE: '
        : '@CODE:<div id="breadcrumbnav">[+home+][+wf.wrapper+]</div>',
    'innerTpl' => '@CODE:[+wf.wrapper+]',
    'rowTpl' => '@CODE: ',
    'hereTpl' => '@CODE:[+wf.linktext+]',
    'activeParentRowTpl' => '@CODE:<a href="[+wf.link+]" title="[+wf.title+]">[+wf.linktext+]</a>[+delim+][+wf.wrapper+]',
];
