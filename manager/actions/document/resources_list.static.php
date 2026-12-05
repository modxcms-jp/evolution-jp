<?php
/** @var array $_lang
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!hasPermission('view_document')) {
    alert()->setError(3);
    alert()->dumpError();
}
include_once(MODX_CORE_PATH . 'controls/child_document_list_state.class.php');

$id = get_intvar('id');
if (!ChildDocumentListState::canOpen($id)) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}

// 一括の操作。ボタンは操作ごとの権限があるものだけ出し、チェックボックスと選択の部品はどれか 1 つの権限があれば出す
$canBatchMove = manager()->can('document.move');
$canBatchDelete = manager()->can('document.delete');
$canBatchPublish = manager()->can('document.publish');
$canBatch = $canBatchMove || $canBatchDelete || $canBatchPublish;

evo()->loadExtension('DocAPI');
evo()->loadExtension('REVISION');
evo()->updatePublishStatus();

if (!$id) {
    $current = [];
} else {
    $current = db()->getRow(
        db()->select('*', '[+prefix+]site_content', "id='" . $id . "'")
    );
    // 存在しない id は、リソースの表示（document_data.static.php）と同じく権限エラーの画面にする
    if (!$current) {
        alert()->setError(3);
        alert()->dumpError();
    }

    $_SESSION['itemname'] = $current['pagetitle'];

    foreach ($current as $k => $v) {
        $current[$k] = hsc($v);
    }
}

if (!isset($current['id'])) {
    $current['id'] = 0;
}

// 文書グループで絞る式（絞らない利用者・use_udperms=0 のときは空）。判定は ManagerAPI::documentAccessCondition()
$accessCond = manager()->documentAccessCondition('sc');

$keyword = ChildDocumentListState::keyword();
$keywordCondition = ChildDocumentListState::keywordCondition($keyword);
$where = [];
$where[] = "sc.parent='" . $id . "'";
// tree_show_protected は表示だけの設定。有効なら開けない文書も has_access=0 の印つきで出す
if ($accessCond !== '' && !config('tree_show_protected')) {
    $where[] = 'AND ' . $accessCond;
}
if ($keywordCondition !== null) {
    $where[] = $keywordCondition;
}
// 絞るときは、表の行と同じ has_access も取る（GROUP BY sc.id なので件数は DISTINCT sc.id と同じ）
if ($accessCond === '') {
    $countFields = 'DISTINCT sc.id';
} else {
    $countFields = sprintf('sc.id, MAX(IF(%s, 1, 0)) AS has_access', $accessCond);
    $where[] = 'GROUP BY sc.id';
}
$rs = db()->select(
    $countFields,
    "[+prefix+]site_content AS sc LEFT JOIN [+prefix+]document_groups AS dg ON dg.document = sc.id",
    $where
);
$numRecords = db()->count($rs);
// 「この一覧のすべてを選択」で使う全件の ID。件数を数えた問い合わせの結果を使い回す（DB の問い合わせは増やさない）。
// ID を data 属性に入れて、一括操作（移動の a=51・削除・公開・非公開の a=121）の batch[] はそのまま受ける形にした
// （「親の id と q」を送る方式は、受ける側で絞り込みを組み直す必要があり、一括操作と #1243 の絞り込みの両方に手が入る）。HTML の大きさは 1 件あたり数バイト。
// 表の行と同じく、一覧に見える（isContainAllowed()）ものだけを入れる。tree_show_protected=1 の絞る利用者には
// has_access=0 の子も一覧に出るが、一括操作の checkPermissions() で操作全体が止まるので、全件の ID からは外す
$allChildIds = [];
while ($row = db()->getRow($rs)) {
    if (isset($row['has_access']) && !(int) $row['has_access']) {
        continue;
    }
    if (manager()->isContainAllowed($row['id'])) {
        $allChildIds[] = (int) $row['id'];
    }
}

$links = ChildDocumentListState::links($id);

// 検索欄と、絞り込み・並べ替えの解除。ユーザー管理の一覧の検索欄と同じ作りで、表を包む POST のフォームの外に置く（フォームは入れ子にできない）
$kw = hsc(lang('search'));
$listTools = '<form class="child-list-tools" name="childsearch" method="get" action="index.php">'
    . '<input type="hidden" name="a" value="120">'
    . ($id ? '<input type="hidden" name="id" value="' . (int) $id . '">' : '');
if ($links->orderby() !== '') {
    $listTools .= '<input type="hidden" name="orderby" value="' . hsc($links->orderby()) . '">'
        . '<input type="hidden" name="orderdir" value="' . hsc($links->orderdir()) . '">';
}
// 見出しは置かない（入力欄の placeholder と aria-label で分かる）。送るのは本物の送信ボタン（Enter でも送れる）。
// 並びは shell.css の .child-list-tools（flex）。ボタンの見た目は各テーマの .actionButtons の規則に任せる
$listTools .= '<input class="searchtext" name="q" type="text" size="15" maxlength="'
    . ChildDocumentListState::KEYWORD_MAX_LENGTH . '" value="' . hsc($keyword) . '" placeholder="'
    . hsc(lang('resources_list_search_placeholder')) . '" aria-label="' . $kw . '">'
    . '<ul class="actionButtons"><li><button type="submit">' . $kw . '</button></li></ul>';
if ($keyword !== '') {
    $listTools .= '<a href="' . hsc($links->url(['q' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_search_clear')) . '"><img src="' . style('icons_refresh')
        . '" alt="' . hsc(lang('resources_list_search_clear')) . '"></a>';
}
if ($links->orderby() !== '') {
    $listTools .= '<a href="' . hsc($links->url(['orderby' => null, 'orderdir' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_reset_order')) . '"><img src="' . style('sort')
        . '" alt="' . hsc(lang('resources_list_reset_order')) . '"></a>';
}
$listTools .= '</form>';

// 表の上の行に出すページ送り（0 件のときは無い）
$navTop = '';

if (!$numRecords) {
    $children_output = "<p>" . ($keyword !== '' ? lang('resources_list_search_no_match') : lang('resources_in_container_no')) . "</p>";
} else {
    $children_output = '';
    $f = [];
    $f[] = 'DISTINCT sc.*';
    if ($accessCond !== '') {
        $f['has_access'] = sprintf('MAX(IF(%s, 1, 0))', $accessCond);
    }
    $f[] = 'rev.status';
    // 予約の採用に失敗した下書きかどうか（ツリー manager/frames/nodes.php と同じ。status は素の列のまま）
    $f[] = REVISION::failedSelectExpr('sc');
    $where = [];
    $where[] = "sc.parent='" . $id . "'";
    if ($accessCond !== '' && !config('tree_show_protected')) {
        $where[] = 'AND ' . $accessCond;
    }
    if ($keywordCondition !== null) {
        $where[] = $keywordCondition;
    }
    $where[] = 'GROUP BY sc.id,rev.status';
    $perPage = (int) evo()->config('number_of_results') ?: 20;
    $pager = new DataTablePager($numRecords, $perPage, $links->page());
    $orderBy = ChildDocumentListState::orderBy($links) ?? transformOrderBy(
        evo()->config('manager_docs_orderby') ?: 'isfolder desc, publishedon desc, editedon desc, id desc'
    );
    // 数字だけで探したときは、ID が一致した文書を 1 件目にする
    $orderBy = ChildDocumentListState::prependIdMatch($keyword, $orderBy);
    $rs = db()->select(
        $f,
        [
            '[+prefix+]site_content sc',
            'LEFT JOIN [+prefix+]document_groups dg ON dg.document=sc.id',
            "LEFT JOIN [+prefix+]site_revision rev on rev.elmid=sc.id AND (rev.status='draft' OR rev.status='pending' OR rev.status='standby') AND rev.element='resource'"
        ],
        $where,
        $orderBy,
        sprintf('%d,%d', $pager->offset(), $pager->limit())
    );
    $docs = [];
    while ($row = db()->getRow($rs)) {
        if ($row['adopt_failed']) {
            $row['status'] = 'failed';
        }
        $docs[$row['id']] = $row;
    }

    // 行メニューの確認に出す、操作に巻き込まれる子の有無。削除（ゴミ箱に無い行）では削除していない子、完全に削除（ゴミ箱の行）ではすべての子
    $trashedIds = array_keys(array_filter($docs, function ($doc) {
        return (int) $doc['deleted'] === 1;
    }));
    $withLiveChildren = evo()->doc->idsWithLiveChildren(array_merge(array_keys($docs), $allChildIds));
    $withAnyChildren = evo()->doc->idsWithChildren($trashedIds);

    $rows = [];
    $tpl = '<div class="title">[+icon+][+statusIcon+]</div><a href="[+link+]">[+title+][+description+]</a>';
    foreach ($docs as $docid => $doc) {
        if (!manager()->isContainAllowed($docid)) {
            continue;
        }

        if ($accessCond === '') {
            $doc['has_access'] = 1;
        }
        // 行メニューが開くときに読む行の状態（値は DataTable が出すときにエスケープする）。下書きの有無はツリー（nodes.php）と同じ見方
        $menuState = [
            'data-published' => (int) $doc['published'],
            'data-deleted' => (int) $doc['deleted'],
            'data-draft' => in_array($doc['status'], ['draft', 'standby', 'failed'], true) ? 1 : 0,
            'data-title' => $doc['pagetitle'],
            'data-preview-url' => evo()->makeUrl($docid, '', '', 'full'),
            'data-has-children' => in_array((int) $docid, (int) $doc['deleted'] ? $withAnyChildren : $withLiveChildren, true) ? 1 : 0,
        ];
        $doc = hsc($doc);

        $doc['icon'] = getIcon($doc);
        $doc['statusIcon'] = getStatusIcon($doc['status']);
        $doc['link'] = $doc['isfolder'] ? "index.php?a=120&amp;id=" . $docid : "index.php?a=27&amp;id={$docid}";
        $doc['title'] = getTitle($doc);
        $doc['description'] = getDescription($doc);

        $col = [];
        if ($canBatch) {
            $col['checkbox'] = sprintf('<input type="checkbox" name="batch[]" value="%d">', (int) $docid);
        }
        $col['docid'] = $docid;
        $col['title'] = parseText($tpl, $doc);
        $col['publishedon'] = getPublishedOn($doc);
        $col['editedon'] = getEditedon($doc['editedon']);
        $col['menuindex'] = (int) $doc['menuindex'];
        $col['status'] = getStatus($doc);
        $col['menuState'] = $menuState;
        $rows[] = $col;
    }

    $columns = [];
    if ($canBatch) {
        $columns[] = ['key' => 'checkbox', 'label' => '<input type="checkbox" data-select-all="batch[]" aria-label="' . hsc(lang('select_all')) . '">', 'labelHtml' => true, 'html' => true, 'class' => 'is-shrink'];
    }
    $columns = array_merge($columns, [
        ['key' => 'docid', 'label' => lang('id'), 'class' => 'is-shrink', 'sort' => 'id', 'sortFirst' => 'desc'],
        ['key' => 'title', 'label' => lang('resource_title'), 'html' => true, 'sort' => 'pagetitle'],
        ['key' => 'publishedon', 'label' => lang('publish_date'), 'html' => true, 'sort' => 'publishedon', 'sortFirst' => 'desc'],
        ['key' => 'editedon', 'label' => lang('editedon'), 'html' => true, 'sort' => 'editedon', 'sortFirst' => 'desc'],
        [
            'key' => 'menuindex',
            'label' => sprintf(
                '<span aria-hidden="true" title="%s (menuindex)">%s</span><span class="is-visually-hidden">%s</span>',
                hsc(lang('resource_opt_menu_index')),
                hsc(lang('resources_list_col_menuindex')),
                hsc(lang('resource_opt_menu_index'))
            ),
            'labelHtml' => true,
            'class' => 'is-shrink',
            'sort' => 'menuindex',
        ],
        ['key' => 'status', 'label' => lang('page_data_status'), 'html' => true, 'sort' => 'status'],
    ]);
    $table = new DataTable($columns, [
        'id' => 'children',
        'tableClass' => 'grid',
        'rowAttributes' => function (array $row) {
            return $row['menuState'];
        },
        'selection' => $canBatch ? [
            'name' => 'batch[]',
            'ids' => $allChildIds,
            // 全件を batch[] の hidden で送ると max_input_vars を超えたぶんを PHP が黙って切り捨てる。
            // 上限は ini の値から、フォームのほかの値（parent・csrf_token・送信ボタンなど）の余裕 50 を引いた数
            'max' => max(0, (int) ini_get('max_input_vars') - 50),
            'labels' => [
                'selected' => lang('data_table_selected'),
                'page' => lang('data_table_selected_page'),
                'all' => lang('data_table_select_all_in_list'),
                'allSelected' => lang('data_table_selected_all_in_list'),
                'clear' => lang('data_table_clear_selection'),
            ],
        ] : null,
    ]);
    $nav = $pager->render($links, [
        'label' => lang('pagination_label'),
        'first' => lang('pagination_table_first'),
        'last' => lang('pagination_table_last'),
    ]);
    // 上のページ送りは表の上の行（作成のボタンの右）に出し、下は右に寄せる
    $navTop = $nav;
    $children_output = $table->render($rows, $links)
        . ($nav !== '' ? '<div class="list-pager-bottom">' . $nav . '</div>' : '');
    if ($canBatch) {
        // ボタンごとの送り先は formaction（フォームに hidden の a を置くと、a の値が衝突する）。
        // 操作の種類は URL の op で渡し、今のページ・並べ替え・検索語（q）も同じ URL で引き継ぐ。削除は確認のダイアログを出す
        $returnQuery = ChildDocumentListState::returnQuery();
        // ボタンは選択件数の帯の隣に出す（data-table.js が data-selection-actions の欄を帯へ移す）。
        // 帯に「n 件を選択」と出るので、ボタンは短い文言にし、元の長い文言は title に残す
        // 確認は document-actions.js の operations の表から引く。ボタンは操作の名前（data-batch-op）だけ持つ
        $button = function ($label, $title, $a, $op = '', $class = '') use ($returnQuery) {
            $url = 'index.php?a=' . $a . ($op !== '' ? '&op=' . $op . $returnQuery : '');
            // 見た目は各テーマの .actionButtons の規則に任せる（リンクにはできないので button で formaction を使う）
            return sprintf(
                '<li%s><button type="submit" title="%s" formaction="%s"%s>%s</button></li>',
                $class !== '' ? ' class="' . hsc($class) . '"' : '',
                hsc($title),
                hsc($url),
                $op !== '' ? ' data-batch-op="' . hsc($op) . '"' : '',
                hsc($label)
            );
        };
        $buttons = '';
        if ($canBatchMove) {
            $buttons .= $button(lang('move'), lang('resources_list_move_checked'), 51);
        }
        if ($canBatchPublish) {
            $buttons .= $button(lang('publish_resource'), lang('resources_list_publish_checked'), 121, 'publish');
            $buttons .= $button(lang('unpublish_resource'), lang('resources_list_unpublish_checked'), 121, 'unpublish');
        }
        if ($canBatchDelete) {
            $buttons .= $button(lang('delete'), lang('resources_list_delete_checked'), 121, 'delete', 'is-danger');
        }
        $children_output .= '<div class="resources-batch-actions" data-selection-actions="batch[]"><ul class="actionButtons">' . $buttons . '</ul></div>';
    }
}

// context menu
include_once(MODX_CORE_PATH . 'controls/contextmenu.php');
$menuId = 'cntxm';
$cm = new ContextMenu($menuId, 180);
echo getContextMenu($cm);

echo get_jscript($menuId, $withLiveChildren ?? []);

?>
    <script type="text/javascript" src="<?= manager_asset('media/script/data-table.js') ?>"></script>
    <h1><?= lang('view_child_resources_in_container') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php
            $tpl = '<li id="%s" class="mutate"><a href="#" onclick="%s">%s</a></li>';
            $docButton = function ($buttonId, $action, $label) use ($id) {
                // 確認は document-actions.js の operations の表から引く。削除は、子があるかだけ渡す
                $attr = $action === 'delete'
                    ? ' data-has-children="' . (evo()->doc->hasLiveChildren($id) ? '1' : '0') . '"'
                    : '';
                return sprintf(
                    '<li id="%s" class="mutate"><a href="#" data-doc-action="%s" data-doc-id="%d"%s>%s</a></li>',
                    $buttonId,
                    $action,
                    (int) $id,
                    $attr,
                    $label
                );
            };
            if (manager()->can('document.edit') && $id != 0 && manager()->isInAllowedParents($id)) {
                echo $docButton('Button1', 'edit', lang('edit'));
            }
            if (manager()->can('document.move') && $id != 0 && manager()->isInAllowedParents($id)) {
                echo $docButton('Button2', 'move', lang('move'));
            }
            if (manager()->can('document.duplicate') && $id != 0 && manager()->isInAllowedParents($id)) {
                echo $docButton('Button4', 'duplicate', lang('duplicate'));
            }
            if (manager()->can('document.delete') && $id != 0 && manager()->isInAllowedParents($id)) {
                echo $docButton('Button3', 'delete', lang('delete'));
            }

            $prev = sprintf("window.open(%s,'previeWin')", hsc(js_literal(evo()->makeUrl($id))));
            echo sprintf($tpl, 'Button6', $prev,
                $id == 0 ? lang("view_site") : lang('view_resource'));
            $action = "EvoShell.go('" . getReturnAction($current) . "', {discard: true});";
            echo sprintf($tpl, 'Button5', $action, lang('cancel'));
            ?>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody">
            <!-- View Children -->
            <?php
            // 1 行目: パンくず（今どのフォルダか。0 件でも出す）と検索。検索は別のフォームなので、表のフォームの外に置く
            echo '<div class="resources-list-head">' . getTopicPath($id) . $listTools . '</div>';
            // チェックボックスなどでの Enter では送らない（既定の送信ボタンが無く、先頭の有効なボタン＝移動や公開が押されたことになるため）。
            // フォームの属性に置くので、シェルの画面遷移で要素が作り直されても重ならない。ボタン・リンクの Enter は通常どおり
            $enterGuard = hsc("if (event.key === 'Enter' && !event.target.closest('button, a, textarea, input[type=submit], input[type=button]')) { event.preventDefault(); }");
            // 2 行目: 作成のボタン（表に子を足す操作）とページ送り。0 件でも作成のボタンは出す
            $createButtons = '';
            if (manager()->canCreateDocumentUnder($id)) {
                $createButtons = sprintf(
                    '<ul class="actionButtons resources-list-create">'
                    . '<li class="mutate"><a href="index.php?a=4&amp;pid=%1$d">%2$s</a></li>'
                    . '<li class="mutate"><a href="index.php?a=72&amp;pid=%1$d">%3$s</a></li>'
                    . '</ul>',
                    $id,
                    lang('create_resource_here'),
                    lang('create_weblink_here')
                );
            }
            // 中身が無いとき（作成の権限が無く、ページ送りも無い）は出さない
            $toolbar = ($createButtons . $navTop) !== '' ? '<div class="list-toolbar">' . $createButtons . $navTop . '</div>' : '';
            echo <<< EOT
<form name="mutate" id="mutate" class="content" method="post" enctype="multipart/form-data" action="index.php" onkeydown="{$enterGuard}">
<input type="hidden" name="parent" value="{$id}" />
{$toolbar}
{$children_output}
</form>
EOT;
            ?>
            <style type="text/css">
                div.title {
                    float: left;
                }

                div.title a:link, div.title a:visited {
                    overflow: hidden;
                    display: block;
                    color: #333;
                }
            </style>

        </div>
    </div>

<?php
function getTitle($doc)
{
    $doc['class'] = _getClasses($doc);
    $tpl = '<span [+class+] data-row-menu="[+id+]">[+pagetitle+]</span>';
    $title = parseText($tpl, $doc);
    if ($doc['type'] === 'reference') {
        return sprintf('<img src="%s" /> ', style('tree_weblink')) . $title;
    }
    return $title;
}

function getIcon($doc)
{
    $doc['iconpath'] = _getIconPath($doc);

    $tpl = '<img src="[+iconpath+]" data-row-menu="[+id+]" />';
    return parseText($tpl, $doc);
}

function getDescription($doc)
{
    $len = mb_strlen($doc['pagetitle'] . $doc['description'], evo()->config('modx_charset'));
    $tpl = '<span class="resource-description">%s</span>';
    if ($len < 50) {
        if (empty($doc['description'])) {
            return '';
        }
        return sprintf(' ' . $tpl, $doc['description']);
    }
    return sprintf('<br />' . $tpl, $doc['description']);
}

function _getClasses($doc)
{
    $classes = [];
    $classes[] = 'withmenu';
    if ($doc['deleted'] === '1') {
        $classes[] = 'deletedNode';
    }
    if ($doc['has_access'] === '0') {
        $classes[] = 'protectedNode';
    }
    if ($doc['published'] === '0') {
        $classes[] = 'unpublishedNode';
    }
    return ' class="' . implode(' ', $classes) . '"';
}

function getPublishedOn($doc)
{
    global $modx;

    if ($doc['publishedon']) {
        return sprintf('<span class="nowrap">%s</span>', evo()->toDateFormat($doc['publishedon']));
    }

    if ($doc['pub_date']) {
        return sprintf('<span class="nowrap disable">%s</span>', evo()->toDateFormat($doc['pub_date']));
    }

    return '-';
}

function getEditedon($editedon)
{
    global $modx;

    if ($editedon) {
        return sprintf('<span class="nowrap">%s</span>', evo()->toDateFormat($editedon));
    }
    return '-';
}

function getStatusIcon($status)
{
    if (!config('enable_draft')) {
        return '';
    }

    $tpl = '&nbsp;<img src="%s">&nbsp;';
    switch ($status) {
        case 'draft'   :
            return sprintf($tpl, style('tree_draft'));
        case 'standby' :
            return sprintf($tpl, style('icons_date'));
        case 'failed'  :
            return sprintf(
                '&nbsp;<img src="%s" title="%s">&nbsp;',
                style('tree_draft_failed'),
                hsc(lang('tree_draft_adopt_failed'))
            );
        default        :
            return '';
    }
}

function getStatus($doc)
{
    global $_lang;

    if (empty($doc['published'])) {
        return parseText('<span class="unpublishedDoc">[+page_data_unpublished+]</span>', $_lang);
    }
    return parseText('<span class="publishedDoc">[+page_data_published+]</span>', $_lang);
}

function _getIconPath($doc)
{
    switch ($doc['id']) {
        case evo()->config('site_start')           :
            return style('tree_page_home');
        case evo()->config('error_page', evo()->config('site_start'))           :
            return style('tree_page_404');
        case evo()->config('unauthorized_page')    :
            return style('tree_page_info');
        case evo()->config('site_unavailable_page'):
            return style('tree_page_hourglass');
    }

    if (!$doc['isfolder']) {
        if ($doc['privatemgr'] == 1) {
            return style('tree_page_html_secure');
        }
        return style('tree_page_html');
    }
    if ($doc['privatemgr'] == 1) {
        return style('tree_folderopen_secure');
    }
    return style('tree_folder');
}

// $withLiveChildren: 一覧のリソース（ほかのページの分も含む）のうち、削除していない子を持つものの ID（一括の削除の確認に使う）
function get_jscript($menuId, array $withLiveChildren)
{
    global $modx_textdir;

    // メニューの操作後の戻り先に、今のページ・並べ替え・検索語（q）を残す
    $returnQuery = ChildDocumentListState::returnQuery();

    $config = sprintf(
        '{menuId:%s,rtl:%s,returnQuery:%s,withChildren:%s}',
        js_literal($menuId),
        $modx_textdir === 'rtl' ? 'true' : 'false',
        js_literal($returnQuery),
        js_value($withLiveChildren)
    );

    return sprintf(
        '<script type="text/javascript">EvoDocumentActions.initChildMenu(%s);</script>',
        $config
    );
}

function getReturnAction($current)
{
    if (!isset($current['parent'])) {
        return 'index.php?a=2';
    }

    if (!manager()->isInAllowedParents($current['parent'])) {
        return 'index.php?a=120';
    }

    if (!$current['parent']) {
        return 'index.php?a=120';
    }

    return ChildDocumentListState::listUrl((int) $current['parent']);
}

function getTopicPath($id)
{
    if ($id == 0) {
        return '';
    }

    $parents = array_merge(
        [evo()->config('site_start')],
        array_reverse(evo()->getParentIds($id))
    );
    $parents[] = $id;

    foreach ($parents as $topic) {
        $rs = db()->select(
            "IF(alias='', id, alias) AS alias",
            '[+prefix+]site_content',
            "id='" . $topic . "'"
        );
        $doc = db()->getRow($rs);
        if ($topic == evo()->config('site_start')) {
            $topics[] = sprintf('<a href="index.php?a=120">%s</a>', 'Home');
            continue;
        }
        if ($topic == $id) {
            $topics[] = hsc($doc['alias']);
            continue;
        }
        if (!evo()->checkPermissions($topic)) {
            // ツリーと同じく、アクセスできない文書は tree_show_protected が有効なら表示のみ（リンクなし）、無効なら出さない
            $topics[] = config('tree_show_protected') ? hsc($doc['alias']) : '…';
        } elseif (manager()->isInAllowedParents($topic)) {
            $topics[] = sprintf('<a href="index.php?a=120&id=%d">%s</a>', (int)$topic, hsc($doc['alias']));
        } else {
            $topics[] = hsc($doc['alias']);
        }
    }
    return sprintf(
        '<div class="resources-topic-path">%s</div>',
        implode(' / ', $topics)
    );
}

// 項目は DocumentMenu の表から描く（ツリーの右クリックメニューと同じ定義）。開くときに、行の状態で出し分ける
function getContextMenu($cm)
{
    include_once(MODX_CORE_PATH . 'controls/document_menu.class.php');
    foreach (DocumentMenu::items() as $item) {
        if ($item['separator']) {
            $cm->addSeparator();
        }
        $cm->addItem(
            $item['text'],
            sprintf("js:EvoDocumentActions.menu('%s')", $item['key']),
            $item['icon'],
            0,
            $item['key']
        );
    }
    return $cm->render();
}

// "field [asc|desc], ..." => "sc.field DESC, ..."; unknown fields are skipped (TVs can not be used)
function transformOrderBy($input) {
    $meta = db()->getTableMetaData(evo()->getFullTableName('site_content'));
    $columns = $meta ? array_keys($meta) : [];
    $parts = [];
    foreach (explode(',', $input) as $part) {
        $words = preg_split('/\s+/', trim($part));
        if (!in_array($words[0], $columns, true)) {
            continue;
        }
        $dir = strtoupper($words[1] ?? '') === 'ASC' ? 'ASC' : 'DESC';
        $parts[] = sprintf('sc.%s %s', $words[0], $dir);
    }
    return $parts ? implode(', ', $parts) : 'sc.isfolder DESC, sc.publishedon DESC, sc.editedon DESC, sc.id DESC';
}
