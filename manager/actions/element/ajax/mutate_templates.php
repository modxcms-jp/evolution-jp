<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (get_intvar('id')) {
    return get_resources_byajax(get_intvar('id'));
}

function get_resources_byajax($id)
{
    // 利用者が扱える範囲（文書グループと許可する範囲）による絞り込み（判定は ManagerAPI::documentScopeCondition()）
    $where = "template='" . $id . "'";
    $accessCond = manager()->documentScopeCondition('');
    if ($accessCond !== '') {
        $where .= ' AND ' . $accessCond;
    }
    $rs = db()->select(
        'pagetitle,id',
        '[+prefix+]site_content',
        $where
    );
    $total = db()->count($rs);
    // 絞る前の件数。絞った結果が 0 件でも、使われているテンプレートを未使用と読ませない
    $hidden = (int)db()->getValue(
        db()->select('COUNT(*)', '[+prefix+]site_content', "template='" . $id . "'")
    ) - $total;
    if (config('limit_by_container') < $total) {
        return sprintf('<p>%s</p>', lang('a16_many_resources'));
    }
    if ($total === 0) {
        return sprintf(
            '<p>%s</p>',
            $hidden > 0 ? sprintf(lang('resources_hidden_by_permission'), $hidden) : lang('a16_no_resource')
        );
    }

    $items = [];
    while ($ph = db()->getRow($rs)) {
        $ph['id'] = (int)$ph['id'];
        $ph['pagetitle'] = hsc($ph['pagetitle']);
        $items[] = evo()->parseText(
            '<a href="index.php?a=27&id=[+id+]">[+pagetitle+]([+id+])</a>',
            $ph
        );
    }
    $html = sprintf('<p>%s</p>', implode(', ', $items));
    if ($hidden > 0) {
        $html .= sprintf('<p>%s</p>', sprintf(lang('resources_hidden_by_permission'), $hidden));
    }
    return $html;
}

