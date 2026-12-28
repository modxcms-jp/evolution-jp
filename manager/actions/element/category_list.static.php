<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_category.class.inc.php';
include_once MODX_CORE_PATH . 'controls/data_table.class.php';

// カテゴリー一覧（a=143）。入口の権限は manager/index.php が ManagerAPI::ROUTE_OPERATIONS で確かめている。
// 名前の変更（a=502）・削除（a=501）は、いずれかのエレメントを保存できる人だけ
$types = array_values(array_filter(
    EvoElementCategory::TYPES,
    static function ($type) {
        return manager()->canManageElement($type);
    }
));
$editable = manager()->canSaveAnyElement();

$columns = [
    [
        'key' => 'name',
        'label' => lang('name'),
        'html' => true,
        'format' => static function ($value, array $row) use ($editable) {
            if (!$editable) {
                return hsc($row['name']);
            }
            return sprintf(
                '<form method="post" action="index.php?a=502" class="category-rename">'
                . '<input type="hidden" name="id" value="%d">'
                . '<input type="text" name="category" value="%s" maxlength="%d" aria-label="%s" required>'
                . ' <button type="submit">%s</button></form>',
                $row['id'],
                hsc($row['name']),
                EvoElementCategory::NAME_MAX_LENGTH,
                hsc(lang('category_rename')),
                hsc(lang('rename'))
            );
        },
    ],
];
foreach ($types as $type) {
    $columns[] = [
        'key' => "count_{$type}",
        'label' => lang(EvoElementTypes::get($type)['title']),
        'class' => 'is-shrink is-center',
    ];
}
if ($editable) {
    $columns[] = [
        'key' => 'delete',
        'label' => lang('delete'),
        'cardLabel' => '',
        'html' => true,
        'class' => 'is-shrink',
        'format' => static function ($value, array $row) {
            return sprintf(
                '<a href="index.php?a=501&amp;catId=%d" data-evo-post data-evo-confirm="%s" data-evo-confirm-title="%s">%s</a>',
                $row['id'],
                hsc(lang('confirm_delete_category')),
                hsc(lang('delete_category')),
                hsc(lang('delete'))
            );
        },
    ];
}

$rows = [];
foreach (EvoElementCategory::rows($types) as $category) {
    $row = ['id' => $category['id'], 'name' => $category['name'], 'delete' => ''];
    foreach ($types as $type) {
        $row["count_{$type}"] = $category['counts'][$type];
    }
    $rows[] = $row;
}

$table = new DataTable($columns, [
    'id' => 'category-list',
    'emptyMessage' => lang('category_list_empty'),
]);
?>
    <h1><?= lang('category_list') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><a href="#" onclick="EvoShell.go('index.php?a=2');"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody" data-element-categories>
            <div><?= lang('category_list_msg') ?></div>
            <?= $table->render($rows) ?>
        </div>
    </div>
