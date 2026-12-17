<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
?>
    <script type="text/javascript">
        function deleteCategory(catid) {
            jConfirm(<?= js_literal(lang('confirm_delete_category')) ?>, <?= js_literal(lang('delete_category')) ?>, function (r) {
                if (r) EvoCsrf.post("index.php?a=501&catId=" + catid);
                else return false;
            });
        }
    </script>

    <h1><?= lang('element_management') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><a href="#" onclick="EvoShell.go('index.php?a=2');"><?= lang('cancel') ?>
                </a></li>
        </ul>
    </div>

    <div class="sectionBody">
        <div class="tab-pane" id="elementsPane">

            <!-- Templates -->
            <?php if (manager()->canManageElement('template')) { ?>
                <div class="tab-page" id="tabTemplates">
                    <h2 class="tab"><?= lang("manage_templates") ?></h2>
                    <div><?= lang('template_management_msg') ?></div>
                    <ul class="actionButtons">
                        <li><a class="default" href="index.php?a=19"><?= lang('new_template') ?>
                            </a></li>
                    </ul>
                    <?= EvoElementList::renderType('template') ?>
                </div>
            <?php } ?>

            <!-- Template variables -->
            <?php if (manager()->canManageElement('template')) { ?>
                <div class="tab-page" id="tabVariables">
                    <h2 class="tab"><?= lang("tmplvars") ?></h2>
                    <!--//
                            Modified By Raymond for Template Variables
                            Added by Apodigm 09-06-2004- DocVars - web@apodigm.com
                        -->
                    <div><?= lang('tmplvars_management_msg') ?></div>
                    <ul class="actionButtons">
                        <li><a class="default" href="index.php?a=300"><?= lang('new_tmplvars') ?>
                            </a></li>
                    </ul>
                    <?= EvoElementList::renderType('tmplvar') ?>
                </div>
            <?php } ?>

            <!-- chunks -->
            <?php if (manager()->canManageElement('chunk')) { ?>
                <div class="tab-page" id="tabChunks">
                    <h2 class="tab"><?= lang("manage_htmlsnippets") ?></h2>
                    <div><?= lang('htmlsnippet_management_msg') ?></div>

                    <ul class="actionButtons">
                        <li><a class="default" href="index.php?a=77"><?= lang('new_htmlsnippet') ?>
                            </a></li>
                    </ul>
                    <?= EvoElementList::renderType('chunk') ?>
                </div>
            <?php } ?>

            <!-- snippets -->
            <?php if (manager()->canManageElement('snippet')) { ?>
                <div class="tab-page" id="tabSnippets">
                    <h2 class="tab"><?= lang("manage_snippets") ?></h2>
                    <div><?= lang('snippet_management_msg') ?></div>

                    <ul class="actionButtons">
                        <li><a class="default" href="index.php?a=23"><?= lang('new_snippet') ?>
                            </a></li>
                    </ul>
                    <?= EvoElementList::renderType('snippet') ?>
                </div>
            <?php } ?>

            <!-- plugins -->
            <?php if (manager()->canManageElement('plugin')) { ?>
                <div class="tab-page" id="tabPlugins">
                    <h2 class="tab"><?= lang("manage_plugins") ?></h2>
                    <div><?= lang('plugin_management_msg') ?></div>

                    <ul class="actionButtons">
                        <li><a class="default" href="index.php?a=101"><?= lang('new_plugin') ?>
                            </a></li>
                        <?php if (evo()->hasPermission('save_plugin')) { ?>
                            <li><a href="index.php?a=100" data-modal><?= lang('plugin_priority') ?>
                            </a></li><?php } ?>
                    </ul>
                    <?= EvoElementList::renderType('plugin') ?>
                </div>
            <?php } ?>

            <!-- category view -->
            <div class="tab-page" id="tabCategory">
                <h2 class="tab"><?= lang("element_categories") ?></h2>
                <div><?= lang('category_msg') ?></div>
                <br/>
                <ul>
                    <?= EvoElementList::renderCategories() ?>
                </ul>
            </div>
        </div>
    </div>
    <script type="text/javascript">
        var tpstatus = <?= config('remember_last_tab') == 0 ? 'false' : 'true' ?>;
        tpElements = new WebFXTabPane(document.getElementById("elementsPane"), tpstatus);
    </script>
