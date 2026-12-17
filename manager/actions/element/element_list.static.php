<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_list.class.inc.php';

// 種類ごとの一覧（テンプレート・テンプレート変数・チャンク・スニペット・プラグイン）。画面の番号から種類を引く。
// 入口の権限は manager/index.php が ManagerAPI::ROUTE_OPERATIONS で確かめている
$type = EvoElementTypes::typeByListAction((int) manager()->action);
if ($type === null) {
    exit;
}
$definition = EvoElementTypes::get($type);
$list = $definition['list'];
?>
    <h1><?= hsc(lang($list['title'])) ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if (evo()->hasPermission($definition['permissions']['new'])) { ?>
                <li><a class="default" href="<?= hsc(EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'new')])) ?>"><?= lang($list['new_label']) ?></a></li>
            <?php } ?>
            <?php foreach ($list['extra_actions'] ?? [] as $extra) { ?>
                <?php if (evo()->hasPermission($extra['permission'])) { ?>
                    <li><a href="<?= hsc(EvoFormFlow::url(['a' => $extra['action']])) ?>"<?= $extra['modal'] ? ' data-modal' : '' ?>><?= lang($extra['label']) ?></a></li>
                <?php } ?>
            <?php } ?>
            <li><a href="#" onclick="EvoShell.go('index.php?a=2');"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody" data-element-list="<?= hsc($type) ?>">
            <div><?= lang($list['intro']) ?></div>
            <?= EvoElementList::renderType($type) ?>
        </div>
    </div>
