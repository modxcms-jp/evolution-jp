<!-- Doc Manager: シェル(メニュー/ツリー)内に表示される断片テンプレート。
     evo.js/tabpane/CSSはシェル(header.inc.php)が読み込み済みのため含めない -->
<script type="text/javascript" src="../assets/modules/docmanager/js/docmanager.js?[+docmanager_js_ver+]"></script>
<script type="text/javascript">
    if (window.stopWork) window.stopWork();
    var baseurl = '[+baseurl+]';
    if (window.mainMenu && mainMenu.defaultTreeFrame) mainMenu.defaultTreeFrame();
    var lastImageCtrl;
    var lastFileCtrl;

    function BrowseServer(ctrl) {
        lastImageCtrl = ctrl;
        lastFileCtrl = '';
        window.evoOpenFilePicker(baseurl + 'manager/media/browser/evo/browser.php?type=images');
    }

    function BrowseFileServer(ctrl) {
        lastFileCtrl = ctrl;
        lastImageCtrl = '';
        window.evoOpenFilePicker(baseurl + 'manager/media/browser/evo/browser.php?type=files');
    }

    function SetUrl(url, width, height, alt) {
        var fieldName = lastFileCtrl || lastImageCtrl;
        var field = fieldName ? document.templatevariables[fieldName] : null;
        lastFileCtrl = '';
        lastImageCtrl = '';
        if (field) {
            field.value = url;
            field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    function loadTemplateVars(tplId) {
        document.getElementById('tvloading').style.display = 'block';
        // X-CSRF-Token は Evo.post が付ける。応答は HTML の文字列。失敗時は今までどおり何もしない
        Evo.post('[+ajax.endpoint+]', {'dmAction': 'templatevars', 'tplID': tplId})
            .then(function (response) {
                return response.ok ? response.text() : null;
            })
            .then(function (r) {
                if (r === null) {
                    return;
                }
                document.getElementById('results').innerHTML = r;
                document.getElementById('tvloading').style.display = 'none';
            })
            .catch(function () {});
    }

    function save() {
        document.newdocumentparent.submit();
    }

    function setMoveValue(pId, pName) {
        if (!pId || checkParentChildRelation(pId, pName)) {
            document.newdocumentparent.new_parent.value = pId;
            const label = document.getElementById('parentName');
            const id = document.createElement('strong');
            id.textContent = pId;
            label.textContent = 'Parent: ';
            label.append(id, ' (' + pName + ')');
        }
    }

    function checkParentChildRelation(pId, pName) {
        const id = document.newdocumentparent.id.value;
        const tdoc = document; // シェルではツリーと同一document
        let pn = tdoc.getElementById("node" + pId);
        if (!pn) return false;
        while (pn.p > 0) {
            pn = tdoc.getElementById("node" + pn.p);
            if (pn.id.substr(4) === id) {
                alert("Illegal Parent");
                return false;
            }
        }
        return true;
    }

    // フォームは画面の差し替えで消えるので、リスナーは積み重ならない
    Evo.ready(function () {
        const form = document.templatevariables;
        if (!form) {
            return;
        }
        form.addEventListener('change', function (e) {
            if (e.target.name === 'tid') {
                loadTemplateVars(e.target.dataset.templateId);
            }
        });
    });
</script>
<h1>[+lang.DM_module_title+]</h1>
<div id="actions">
    <ul class="actionButtons">
        <li id="Button1"><a href="index.php?a=2">[+lang.DM_close+]</a></li>
    </ul>
</div>
<div class="section">
    <div class="sectionHeader">[+lang.DM_action_title+]</div>
    <div class="sectionBody">
        <div class="tab-pane" id="docManagerPane">

            <div class="tab-page" id="tabTemplates">
                <h2 class="tab">[+lang.DM_change_template+]</h2>
                [+view.templates+]
            </div>

            <div class="tab-page" id="tabTemplateVariables">
                <h2 class="tab">[+lang.DM_template_variables+]</h2>
                [+view.templatevars+]
            </div>

            <div class="tab-page" id="tabDocPermissions">
                <h2 class="tab">[+lang.DM_doc_permissions+]</h2>
                [+view.documentgroups+]
            </div>

            <div class="tab-page" id="tabSortMenu">
                <h2 class="tab">[+lang.DM_sort_menu+] </h2>
                [+view.sort+]
            </div>

            <div class="tab-page" id="tabOther">
                <h2 class="tab">[+lang.DM_other+]</h2>
                [+view.misc+]
                [+view.changeauthors+]
            </div>
        </div>
        <script type="text/javascript">
            tpDM = new WebFXTabPane(document.getElementById('docManagerPane'));
        </script>
    </div>
</div>
[+view.documents+]
