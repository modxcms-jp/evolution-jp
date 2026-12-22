// 投稿画面の欄を、ツリーでの移動・並べ替え（と「元に戻す」）・名前の変更の結果に合わせる。古い値のまま保存すると、元の場所やフォルダーの状態へ戻るため。
// resource-tree.js が出すイベント evotree:placed を受けて、その場で合わせ終える（待たせてある保存は、このあとに送られる。EvoShell.holdSubmit()）。
// detail: id（動かしたリソース）・from / to（元の親・新しい親）・parentTitle・path（根から新しい親までの ID。ツリーに無ければ null）・
//   menuindex / isfolder（変わったリソースの ID => 値）
// シェルは画面を開き直すたびにスクリプトを動かし直すので、登録は 1 回だけにする。
if (!window.EvoDocumentForm) {
    window.EvoDocumentForm = true;
    document.addEventListener('evotree:placed', function (event) {
        const form = document.querySelector('#mainPane form[data-tree-document]');
        if (!form) {
            return;
        }
        const placed = event.detail;
        const fields = form.elements;
        const id = Number(form.dataset.treeDocument);

        // 利用者が変えた欄は残し、未保存の印（documentDirty）は変えない
        if (id === placed.id && fields.parent && fields.parent.value === String(placed.from)) {
            fields.parent.value = placed.to;
            const label = document.getElementById('parentName');
            if (label) {
                label.textContent = placed.to + ' (' + placed.parentTitle + ')';
            }
        }
        // 並び順は、並べ替えで番号がずれた兄弟も合わせる
        if (id in placed.menuindex && fields.menuindex) {
            if (fields.menuindex.value === fields.menuindex.defaultValue) {
                fields.menuindex.value = placed.menuindex[id];
            }
            fields.menuindex.defaultValue = placed.menuindex[id];
        }
        // 子のあるリソースは、フォルダーのチェックを外せない（fields.php の fieldIsfolder() と同じ）
        if (id in placed.isfolder && fields.isfolder && fields.isfoldercheck) {
            fields.isfolder.value = placed.isfolder[id];
            fields.isfoldercheck.checked = fields.isfoldercheck.disabled = placed.isfolder[id] === 1;
        }

        // ツリーで選ぶための親の並び。動いたのがこの文書か、その祖先のとき
        const parents = form.dataset.treeParents.split(',').filter(Boolean).map(Number);
        const index = parents.indexOf(placed.id);
        if (placed.path && (id === placed.id || index !== -1)) {
            form.dataset.treeParents = placed.path.concat(index === -1 ? [] : parents.slice(index)).join(',');
        }
    });

    // ツリーでの名前の変更に合わせる。detail: id（リソース）・fields（変わった項目の名前 => 値。題名・エイリアスと、一緒に変わった contentType・isfolder）
    document.addEventListener('evotree:renamed', function (event) {
        const form = document.querySelector('#mainPane form[data-tree-document]');
        // 下書きの画面の欄は、下書きの値なので変えない（送り先が a=5 のフォームだけが、公開側の文書を保存する）
        if (!form || Number(form.dataset.treeDocument) !== event.detail.id || form.elements.a.value !== '5') {
            return;
        }
        Object.entries(event.detail.fields).forEach(function ([name, value]) {
            const field = form.elements[name];
            if (!field) {
                return;
            }
            // 利用者が変えた欄は残す
            if (field.options ? Array.from(field.options).every(o => o.selected === o.defaultSelected) : field.value === field.defaultValue) {
                field.value = value;
            }
            if (name === 'isfolder' && form.elements.isfoldercheck) {
                form.elements.isfoldercheck.checked = value === '1';
            }
        });
    });
}
