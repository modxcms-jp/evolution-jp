<?php
/**
 *  Tree Nodes
 *  Build and return document tree view nodes
 *
 */
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

if (evo()->getLoginUserType() !== 'manager') {
    exit('Not Logged In!');
}

include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';

// save folderstate

if (getv('savestateonly')) {
    // 開いているフォルダの ID（整数）だけを残す
    $opened = get_strvar('opened');
    sessionv(
        '*openedArray',
        $opened !== ''
            ? array_values(array_filter(array_map('intval', explode('|', $opened))))
            : []
    );
    exit('savestateonly');
}

// setup sorting
if (get_strvar('tree_sortby')) {
    sessionv('*tree_sortby', get_strvar('tree_sortby'));
}

if (get_strvar('tree_sortdir')) {
    sessionv('*tree_sortdir', get_strvar('tree_sortdir'));
}

// ゴミ箱のボタンで開け閉めした状態（tree.js の toggleTrash()）。ログアウトまで覚える
$trashOpen = get_boolvar('tree_trash_open', null);
if ($trashOpen !== null) {
    sessionv('*tree_trash_open', $trashOpen ? 1 : 0);
}

global $opened, $opened2, $shownRows;

if (sessionv('openedArray')) {
    $openedArray = sessionv('openedArray');
    foreach ($openedArray as $i => $v) {
        $openedArray[$i] = (int)$v;
    }
    $opened = array_filter($openedArray);
} else {
    $opened = [];
}
$opened2 = [];

$expandAll = get_intvar('expandAll');

if (get_strvar('offset') !== '') {
    // 件数超過で省略したリソースの続き
    echo getNodes(get_intvar('indent'), get_intvar('parent'), 0, '', get_intvar('offset'));
    exit;
}

// 「残り N 件を表示」で続きまで出していた親と、その件数（tree.js の refreshTreeInPlace()。形は <親の ID>:<件数>|…）。
// 描き直したときも、同じ件数の続きを出す
$shownRows = [];
foreach (explode('|', get_strvar('shown')) as $pair) {
    if (preg_match('/\A([1-9][0-9]{0,9}):([1-9][0-9]{0,9})\z/', $pair, $m)) {
        $shownRows[(int)$m[1]] = (int)$m[2];
    }
}

$output = getNodes(get_intvar('indent'), get_intvar('parent'), $expandAll);

// すべて展開したときは、開いたフォルダの ID を返す。tree.js の expandTree() が開閉状態（openedArray）に入れて保存する
if ($expandAll == 1) {
    $output .= sprintf(
        '<span hidden data-tree-opened="%s"></span>',
        implode(',', array_map('intval', $opened2))
    );
}

// ツリーの根を描くときは、並びとゴミ箱の件数の印を付ける。tree.js の rpcLoadData() が根を描き直すたびに
// この印でゴミ箱のボタンと帯を決めるので、すべて展開・折りたたむ・読み直しのどれでも付ける。
// 空になったら、開いていたゴミ箱も閉じる
if (get_intvar('parent') === 0) {
    // ツリーの並びの印。tree.js は、menuindex の順のときだけ、行の間に落とせるようにする
    $output .= sprintf('<span id="treeSortState" hidden data-sort="%s"></span>', hsc(ResourceTree::sortKey()));
    $trashCount = ResourceTree::trashCount();
    if ($trashCount > 0) {
        $output .= sprintf('<span id="binFull" hidden data-count="%d"></span>', $trashCount);
    } elseif (sessionv('tree_trash_open')) {
        sessionv('*tree_trash_open', 0);
    }
}

echo $output;

// $offset を渡すと、件数超過で省略したリソースの続きを $offset 件目から返す。$length はその件数（省略時は limit_by_container）
function getNodes($indent, $parent = 0, $expandAll=null, $output = '', $offset = null, $length = null)
{
    global $modx;
    global $modx_textdir, $opened, $opened2, $shownRows;

    if ($parent == '') {
        $parent = 0;
    }

    $tree_orderby = ResourceTree::orderBy();
    $cond = manager()->documentAccessCondition('sc');

    $access = tree_visibility_condition();
    $field = [];
    $field[] = 'DISTINCT sc.id,pagetitle,menutitle,parent,isfolder,published,deleted';
    $field[] = 'type,menuindex,hidemenu,alias,contentType,privateweb, privatemgr';
    $field[] = $cond === ''
        ? '1 AS has_access'
        : sprintf('MAX(IF(%s, 1, 0)) AS has_access', $cond);
    $field[] = 'rev.status AS status';
    // 予約の採用に失敗した下書きかどうか（status は素の列のまま。式にすると ONLY_FULL_GROUP_BY で DISTINCT の ORDER BY が通らない）
    evo()->loadExtension('REVISION');
    $field[] = REVISION::failedSelectExpr('sc');
    // 右クリックメニューの確認に出す、操作に巻き込まれる子の有無を行ごとに 1 回の問い合わせで取る。
    // 条件の正本は DocAPI: 削除（ゴミ箱に無いリソース）では削除していない子（idsWithLiveChildren()）、
    // 完全に削除（ゴミ箱のリソース）ではすべての子（idsWithChildren()）
    $field[] = sprintf("EXISTS(SELECT 1 FROM %s AS ch WHERE ch.parent=sc.id AND (sc.deleted='1' OR ch.deleted='0')) AS has_affected_children", db()->getFullTableName('site_content'));
    // ノード名を日付にするときは、ツリーの行の問い合わせで日付も取る（文書ごとに getDocumentObject() を呼ばない）
    $date_field = get_node_date_field();
    if ($date_field !== null) {
        $field[] = sprintf('sc.%s AS node_date', $date_field);
    }
    $from = '[+prefix+]site_content AS sc';
    $from .= ' LEFT JOIN [+prefix+]document_groups dg on dg.document = sc.id';
    $from .= " LEFT JOIN [+prefix+]site_revision rev on rev.elmid = sc.id AND (rev.status='draft' OR rev.status='standby') AND rev.element='resource'";
    $where = sprintf("parent='%d' %s GROUP BY sc.id,rev.status", $parent, $access);

    if ($offset !== null) {
        // 省略した非コンテナを limit_by_container 件ずつ（$length があればその件数）返す
        $limit = (int)config('limit_by_container');
        if ($parent == 0 || $limit <= 0) {
            return '';
        }
        $limit = $length ?? $limit;
        $where = sprintf('isfolder=0 %s AND %s', allowed_docs_condition(), $where);
        $remaining = db()->count(db()->select('sc.id', $from, $where)) - $offset - $limit;
        $result = db()->select(
            implode(',', $field),
            $from,
            $where,
            $tree_orderby,
            sprintf('%d,%d', $offset, $limit)
        );
        $hasChild = db()->count($result);
        $container_status = 'more';
    } else {
        $result = db()->select(
            implode(',', $field),
            $from,
            $where,
            $tree_orderby
        );
        $hasChild = db()->count($result);
        $container_status = 'asis';
    }

    if ($offset === null && $modx->config('tree_page_click') != 27 && $parent != 0) {
        if ($modx->config('limit_by_container') === '') {
            $container_status = 'asis';
        } elseif ($modx->config('limit_by_container') == 0) {
            $container_status = 'container_only';
        } elseif ($modx->config('limit_by_container') < $hasChild) {
            $container_status = 'too_many';
        } else {
            $container_status = 'asis';
        }
        if ($container_status === 'too_many') {
            // 省略した非コンテナの件数。「残り N 件を表示」から続きを読み込む
            $remaining = db()->count(db()->select(
                'sc.id',
                $from,
                sprintf('isfolder=0 %s AND %s', allowed_docs_condition(), $where)
            ));
        }
        if ($container_status !== 'asis' && $parent != 0) {
            $where = "isfolder=1 AND " . $where;
            $result = db()->select($field, $from, $where, $tree_orderby);
            $hasChild = db()->count($result);
        }
    }

    if ($hasChild == 0 && $container_status === 'asis') {
        $tpl = tplEmptyFolder();
        $param = ['icon_deletedpage' => style('tree_deletedpage'), 'msg' => lang('empty_folder')];
        $output .= $modx->parseText($tpl, $param);
    }


    $node_name_source = evo()->config('resource_tree_node_name');
    global $privateweb, $privatemgr;
    while ($row = db()->getRow($result, 'num')):
        [$id, $pagetitle, $menutitle, $parent, $isfolder, $published, $deleted, $type, $menuindex, $hidemenu, $alias, $contenttype, $privateweb, $privatemgr, $hasAccess, $hasDraft, $adoptFailed, $hasAffectedChildren, $nodeDate] = array_pad($row, 19, null);
        if ($adoptFailed) {
            $hasDraft = 'failed';
        }
        $nodetitle = getNodeTitle($node_name_source, $id, $pagetitle, $menutitle, $alias, $isfolder, $nodeDate);

        $class = getClassName($published, $deleted, $hidemenu, $hasAccess);

        $ph['id'] = $id;
        $ph['hasdraft'] = !empty($hasDraft) ? 1 : 0;
        $ph['haschildren'] = (int)$hasAffectedChildren;
        // tree.js のドラッグが見る行の印。is-folder: フォルダー（子が無くて、ページと同じ形で出す行も）。
        // is-out-of-scope: 動かせない・移動先にできない行（文書グループで届かない、許可するリソースの範囲の外）
        $ph['rowclass'] = ($isfolder ? ' is-folder' : '')
            . ($hasAccess && manager()->isInAllowedDocs($id) ? '' : ' is-out-of-scope');

        $draftDisplay = '';
        if ($modx->config('enable_draft')) {
            $tpl = '&nbsp;<img src="%s">&nbsp;';
            if ($hasDraft === 'draft') {
                $draftDisplay = sprintf($tpl, style('tree_draft'));
            } elseif ($hasDraft === 'standby') {
                $draftDisplay = sprintf($tpl, style('icons_date'));
            } elseif ($hasDraft === 'failed') {
                $draftDisplay = sprintf(
                    '&nbsp;<img src="%s" title="%s">&nbsp;',
                    style('tree_draft_failed'),
                    hsc(lang('tree_draft_adopt_failed'))
                );
            }
        }

        $ph['alt'] = getAlt($id, $alias, $menuindex, $hidemenu, $privatemgr, $privateweb);
        $ph['parent'] = $parent;
        $ph['pagetitle'] = hsc(js_literal($pagetitle));
        $url = $modx->makeUrl($id, '', '', 'full');
        $ph['url'] = hsc(js_literal($url));
        $ph['published'] = $published;
        $ph['deleted'] = $deleted;
        $hankaku_title = mb_convert_kana($nodetitle, 'Kas');
        $ph['nodetitleDisplay'] = sessionv('tree_sortby')==='id'
            ? sprintf(
                '<span>[%s%s]</span> <span class="%s tree-node-title">%s</span>',
                $modx_textdir === 'rtl' ? '&rlm;' : '',
                $id,
                $class,
                $hankaku_title
            )
            : sprintf(
                '<span class="%s tree-node-title">%s</span> <span>[%s%s]</span>',
                $class,
                $hankaku_title,
                $modx_textdir === 'rtl' ? '&rlm;' : '',
                $id
            );
        $ph['pageIdDisplay'] = '';
        $ph['draftDisplay'] = $draftDisplay;
        $ph['_lang_click_to_context'] = lang('click_to_context');
        $ph['pid'] = "'p{$id}'";

        if (!$isfolder) {
            $ph['icon'] = getIcon($id, $contenttype, $isfolder);
            if ($type === 'reference') {
                $ph['icon'] = style("tree_linkgo");
            }
            switch ($modx->config('tree_page_click')) {
                case '27':
                    $ph['ca'] = 'open';
                    break;
                case '3' :
                    $ph['ca'] = 'docinfo';
                    break;
                default  :
                    $ph['ca'] = 'open';
            }
            $tpl = tplPageNode();
            $output .= parseNode($tpl, $ph, $id);
        } else {
            $ph['fid'] = "'f{$id}'";
            $ph['indent'] = $indent + 1;
            $hasChildren = hasChildren($id);
            switch ($modx->config('tree_page_click')) {
                case 27:
                    $ph['ca'] = 'open';
                    break;
                case 3 :
                    $ph['ca'] = 'docinfo';
                    break;
                default  :
                    $ph['ca'] = $hasChildren ? 'doclist' : 'open';
            }

            // 子コンテナの有無で開閉アイコンを決める。ループ中の $result を上書きしない
            $childFolderCount = 0;
            if ($container_status === 'container_only') {
                $childFolderCount = db()->count(db()->select(
                    'sc.id',
                    $from,
                    "parent='{$id}' AND isfolder=1 {$access} GROUP BY sc.id,rev.status"
                ));
            }

            $ph['icon'] = getIcon($id, $contenttype, $isfolder);
            if ($type === 'reference') {
                $ph['icon'] = style("tree_linkgo");
            }
            $ph['private_status'] = ($privateweb == 1 || $privatemgr == 1) ? '1' : '0';

            // expandAll: two type for partial expansion
            // 子の無いフォルダは開かない（開くと閉じタグが余って入れ子が崩れ、開いた状態として保存もされてしまう）
            if ($hasChildren && ($expandAll == 1 || ($expandAll == 2 && in_array($id, $opened)))) {
                if ($expandAll == 1) {
                    $opened2[] = $id;
                }
                if ($container_status === 'container_only' && $childFolderCount == 0) {
                    $ph['_style_tree_minusnode'] = style('tree_blanknode');
                } else {
                    $ph['_style_tree_minusnode'] = style('tree_minusnode');
                }
                $parseNode = parseNode(
                    tplFopenNode(),
                    $ph,
                    $id,
                    $parent
                );
                if ($parseNode) {
                    $output .= $parseNode;
                }
                $indent++;
                $output = getNodes($indent, $id, $expandAll, $output);
                $indent--;
                $output .= '</div></div>';
            } else {
                if ($container_status === 'container_only' && $childFolderCount == 0) {
                    $ph['_style_tree_plusnode'] = style('tree_blanknode');
                } else {
                    $ph['_style_tree_plusnode'] = style('tree_plusnode');
                }
                $output .= parseNode(
                    $hasChildren ? tplFcloseNode() : tplPageNode(),
                    $ph,
                    $id
                );
            }
        }
    endwhile;

    if ($container_status === 'too_many') {
        // フォルダーとページの境目の印。ここをまたぐと番号の順と画面の並びが合わないので、tree.js はそれぞれの中だけで並べ替えさせる
        $output .= '<span hidden data-tree-split></span>';
        $output .= empty($shownRows[$parent])
            ? moreNode($indent, $parent, 0, $remaining)
            : getNodes($indent, $parent, 0, '', 0, $shownRows[$parent]);
    } elseif ($container_status === 'more') {
        $output .= moreNode($indent, $parent, $offset + $hasChild, $remaining);
    }
    return $output;
}

function tplPageNode()
{
    $src = <<< EOT
<div
	id="node[+id+]"
	p="[+parent+]"
	style="white-space: nowrap;"
><div class="tree-row is-leaf[+rowclass+]"><img
	id="p[+id+]"
	title="[+_lang_click_to_context+]"
	class="tree-node-icon"
	src="[+icon+]"
	onclick="showPopup([+id+],[+pagetitle+],[+published+],[+deleted+],[+hasdraft+],[+haschildren+],event);return false;"
	oncontextmenu="this.onclick(event);return false;"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+]"
/><span
	p="[+parent+]"
	onclick="if(parent.tree.ca=='open'||parent.tree.ca=='docinfo'||parent.tree.ca=='doclist') parent.tree.ca='[+ca+]';treeAction([+id+], [+pagetitle+]); setSelected(this);"
	class="treeNode"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
	oncontextmenu="document.getElementById([+pid+]).onclick(event);return false;"
	title="[+alt+]">[+draftDisplay+][+nodetitleDisplay+]</span>[+pageIdDisplay+]</div></div>

EOT;
    return $src;
}

function tplFopenNode()
{
    $src = <<< EOT
<div id="node[+id+]" p="[+parent+]" style="white-space: nowrap;"><div class="tree-row[+rowclass+]"><img
	id="s[+id+]"
	style="cursor:pointer;"
	src="[+_style_tree_minusnode+]"
	onclick="toggleNode(this,[+indent+],[+id+],0,[+private_status+]); return false;"
	oncontextmenu="this.onclick(event); return false;"
/>&nbsp;<img
	id="f[+id+]"
	title="[+_lang_click_to_context+]"
	class="tree-node-icon"
	src="[+icon+]"
	onclick="showPopup([+id+],[+pagetitle+],[+published+],[+deleted+],[+hasdraft+],[+haschildren+],event);return false;"
	oncontextmenu="this.onclick(event);return false;"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
/><span
	onclick="if(parent.tree.ca=='open'||parent.tree.ca=='docinfo'||parent.tree.ca=='doclist') parent.tree.ca='[+ca+]';treeAction([+id+], [+pagetitle+]); setSelected(this);"
	class="treeNode"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
	oncontextmenu="document.getElementById([+fid+]).onclick(event);return false;"
	title="[+alt+]"
>[+draftDisplay+][+nodetitleDisplay+]</span>[+pageIdDisplay+]</div><div id="c[+id+]" class="tree-children" style="display:block;">

EOT;
    return $src;
}

function tplFcloseNode()
{
    $src = <<< EOT
<div id="node[+id+]" p="[+parent+]" style="white-space: nowrap;"><div class="tree-row[+rowclass+]"><img
	id="s[+id+]"
	style="cursor: pointer"
	src="[+_style_tree_plusnode+]"
	onclick="toggleNode(this,[+indent+],[+id+],0,[+private_status+]); return false;"
	oncontextmenu="this.onclick(event); return false;"
/>&nbsp;<img
	id="f[+id+]"
	title="[+_lang_click_to_context+]"
	class="tree-node-icon"
	src="[+icon+]"
	onclick="showPopup([+id+],[+pagetitle+],[+published+],[+deleted+],[+hasdraft+],[+haschildren+],event);return false;"
	oncontextmenu="this.onclick(event);return false;"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
/><span
	onclick="if(parent.tree.ca=='open'||parent.tree.ca=='docinfo'||parent.tree.ca=='doclist') parent.tree.ca='[+ca+]';treeAction([+id+], [+pagetitle+]); setSelected(this);"
	class="treeNode"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
	oncontextmenu="document.getElementById([+fid+]).onclick(event);return false;"
	title="[+alt+]"
>[+draftDisplay+][+nodetitleDisplay+]</span>[+pageIdDisplay+]</div><div id="c[+id+]" class="tree-children" style="display:none;"></div></div>

EOT;
    return $src;
}

/**
 * allowed_parents があるとき、表示を許可されたリソースだけに絞る条件
 * 非コンテナは parseNode() の isContainAllowed() と同じ判定になる。0 を含む設定では SQL では絞らず、表示は isContainAllowed() が決める（判定の正は ManagerAPI::allowedDocsCondition()）
 */
function allowed_docs_condition()
{
    $cond = manager()->allowedDocsCondition('sc');
    return $cond === '' ? '' : 'AND ' . $cond;
}

function get_node_date_field()
{
    $source = evo()->config('resource_tree_node_name');
    return in_array($source, ['createdon', 'editedon', 'publishedon', 'pub_date', 'unpub_date'], true)
        ? $source
        : null;
}

function getNodeTitle($node_name_source, $id, $pagetitle, $menutitle, $alias, $isfolder, $nodeDate = null)
{
    global $modx;

    switch ($node_name_source) {
        case 'menutitle':
            $rs = !empty($menutitle) ? $menutitle : $pagetitle;
            break;
        case 'alias':
            $nodetitle = $alias ? $alias : $id;
            if ((strpos($alias, '.') === false) || ($modx->config('suffix_mode') !== '1')) {
                if ($isfolder != 1 || $modx->config('make_folders') !== '1') {
                    $nodetitle .= $modx->config('friendly_url_suffix');
                }
            }
            $rs = $modx->config('friendly_url_prefix') . $nodetitle;
            break;
        case 'pagetitle':
            $rs = $pagetitle;
            break;
        case 'createdon':
        case 'editedon':
        case 'publishedon':
        case 'pub_date':
        case 'unpub_date':
            if (!empty($nodeDate)) {
                $rs = $modx->toDateFormat($nodeDate);
            } else {
                $rs = '- - -';
            }
            break;
        default:
            $rs = $pagetitle;
    }

    return evo()->hsc(str_replace(["\r\n", "\n", "\r"], ' ', $rs));
}

function getIcon($id, $contenttype, $isfolder = '0')
{
    global $modx, $privateweb, $privatemgr;

    // icons by content type
    $icons = [
        'application/rss+xml' => style("tree_page_rss"),
        'application/pdf' => style("tree_page_pdf"),
        'application/vnd.ms-word' => style("tree_page_word"),
        'application/vnd.ms-excel' => style("tree_page_excel"),
        'text/css' => style("tree_page_css"),
        'text/html' => style("tree_page_html"),
        'text/plain' => style("tree_page"),
        'text/xml' => style("tree_page_xml"),
        'text/javascript' => style("tree_page_js"),
        'image/gif' => style("tree_page_gif"),
        'image/jpg' => style("tree_page_jpg"),
        'image/png' => style("tree_page_png")
    ];
    $iconsPrivate = [
        'application/rss+xml' => style("tree_page_rss_secure"),
        'application/pdf' => style("tree_page_pdf_secure"),
        'application/vnd.ms-word' => style("tree_page_word_secure"),
        'application/vnd.ms-excel' => style("tree_page_excel_secure"),
        'text/css' => style("tree_page_css_secure"),
        'text/html' => style("tree_page_html_secure"),
        'text/plain' => style("tree_page_secure"),
        'text/xml' => style("tree_page_xml_secure"),
        'text/javascript' => style("tree_page_js_secure"),
        'image/gif' => style("tree_page_gif"),
        'image/jpg' => style("tree_page_jpg"),
        'image/png' => style("tree_page_png")
    ];

    if ($id == $modx->config('site_start')) {
        $rs = style("tree_page_home");
    } elseif ($id == $modx->config('error_page')) {
        $rs = style("tree_page_404");
    } elseif ($id == $modx->config('site_unavailable_page')) {
        $rs = style("tree_page_hourglass");
    } elseif ($id == $modx->config('unauthorized_page')) {
        $rs = style("tree_page_info");
    } else {
        if (!$privateweb && !$privatemgr) :
            if ($isfolder) {
                $rs = style('tree_folder');
            } elseif (isset($icons[$contenttype])) {
                $rs = $icons[$contenttype];
            } else {
                $rs = style('tree_page');
            }
        else :
            if ($isfolder) {
                $rs = style('tree_folderopen_secure');
            } elseif (isset($iconsPrivate[$contenttype])) {
                $rs = $iconsPrivate[$contenttype];
            } else {
                $rs = style('tree_page_secure');
            }
        endif;
    }

    return $rs;
}

function getClassName($published, $deleted, $hidemenu, $hasAccess)
{
    $protectedClass = $hasAccess == 0 ? ' protectedNode' : '';
    if ($deleted == 1) {
        $rs = 'deletedNode';
    } elseif ($published == 0) {
        $rs = 'unpublishedNode';
    } elseif ($hidemenu == 1) {
        $rs = "notInMenuNode{$protectedClass}";
    } else {
        $rs = "publishedNode{$protectedClass}";
    }
    return $rs;
}

function getAlt($id, $alias, $menuindex, $hidemenu, $privatemgr, $privateweb)
{
    global $modx;

    $_ = [];
    $_[] = "[{$id}] ";
    $_[] = lang('alias') . ': ' . (!empty($alias) ? $alias : '-');
    $_[] = lang('resource_opt_menu_index') . ': ' . $menuindex;
    $_[] = lang('resource_opt_show_menu') . ': ' . ($hidemenu == 1 ? lang('no') : lang('yes'));
    $_[] = lang('page_data_web_access') . ': ' . ($privateweb ? lang('private') : lang('public'));
    $_[] = lang('page_data_mgr_access') . ': ' . ($privatemgr ? lang('private') : lang('public'));
    $alt = implode("\n", $_);
    return hsc($alt);
}

function moreNode($indent, $parent, $offset, $remaining)
{
    if ($remaining <= 0) {
        return '';
    }
    return evo()->parseText(
        tplMoreNode(),
        [
            'icon' => style('tree_deletedpage'),
            'indent' => (int)$indent,
            'parent' => (int)$parent,
            'offset' => (int)$offset,
            'msg' => str_replace('[+count+]', (int)$remaining, lang('tree_show_more'))
        ]
    );
}

function tplMoreNode()
{
    return '<div class="moreNode tree-row is-leaf" style="white-space:nowrap;"><img src="[+icon+]">&nbsp;<span class="emptyNode" style="cursor:pointer;" onclick="loadMoreNodes(this,[+indent+],[+parent+],[+offset+]);">[+msg+]</span></div>';
}

function tplEmptyFolder()
{
    return '<div class="tree-row is-leaf" style="white-space:nowrap;"><img src="[+icon_deletedpage+]">&nbsp;<span class="emptyNode">[+msg+]</span></div>';

}

function parseNode($tpl, $param, $id)
{
    global $modx;

    $_tmp = $modx->config('limit_by_container');
    $modx->config['limit_by_container'] = '';
    $allowed = manager()->isContainAllowed($id);
    $modx->config['limit_by_container'] = $_tmp;
    if ($allowed === false) {
        return;
    }
    $modx->event->vars = [];
    $modx->event->vars = &$param;
    $modx->event->vars['tpl'] = &$tpl;
    $evtOut = evo()->invokeEvent('OnManagerNodePrerender', $param);
    if (is_array($evtOut)) {
        $evtOut = implode("\n", $evtOut);
    } else {
        $evtOut = '';
    }

    $node = $modx->parseText($tpl, $param);
    $node = "{$evtOut}{$node}";

    $param['node'] = $node;
    $evtOut = evo()->invokeEvent('OnManagerNodeRender', $param);
    $modx->event->vars = [];
    if (is_array($evtOut)) {
        $evtOut = implode("\n", $evtOut);
    } else {
        $evtOut = '';
    }

    if ($evtOut !== '') {
        $node = $evtOut;
    }

    return $node;
}

/**
 * ツリーに表示するリソースだけに絞る条件（getNodes() と hasChildren() で共通）
 * 文書グループで絞らない利用者と tree_show_protected が有効なときは権限では絞らない
 * （判定は ManagerAPI::documentAccessCondition()。tree_show_protected は表示だけの設定で、
 * 開けない文書は has_access=0 の印つきで出す）。削除済みは ResourceTree::showsDeleted() のときだけ含める
 */
function tree_visibility_condition()
{
    $condition = '';
    if (!config('tree_show_protected')) {
        $cond = manager()->documentAccessCondition('sc');
        if ($cond !== '') {
            $condition = 'AND ' . $cond;
        }
    }
    if (!ResourceTree::showsDeleted()) {
        $condition .= ' AND sc.deleted=0';
    }
    return $condition;
}

function hasChildren($id) {
    $result = db()->select(
        'sc.id',
        '[+prefix+]site_content AS sc',
        sprintf('sc.parent=%d %s', (int)$id, tree_visibility_condition()),
        '',
        '1'
    );
    return db()->count($result) ? true : false;
}
