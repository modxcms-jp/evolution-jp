// フォルダーのツリーを、ファイルブラウザの画面の中の左に置く（ピッカー）。表示・非表示の切り替えも受け持つ。

import { createTree } from './tree.js';
import { createPrefs } from './prefs.js';

// ctx は filebrowser.js が behaviors.createTree() に渡すもの
export function createPaneTree(ctx) {
    var treeEl = ctx.root.querySelector('[data-role="tree"]');
    var toggleBtn = ctx.root.querySelector('[data-action="toggle-tree"]');
    var prefs = createPrefs(ctx.config.entry, ctx.config.defaults);
    var tree = createTree(Object.assign({ treeEl: treeEl }, ctx));

    function apply(open) {
        treeEl.hidden = !open;
        toggleBtn.setAttribute('aria-expanded', String(open));
    }

    toggleBtn.setAttribute('aria-controls', treeEl.id);
    toggleBtn.addEventListener('click', function () {
        var open = treeEl.hidden;
        prefs.set('tree', open ? 'open' : 'closed');
        apply(open);
    });
    apply(prefs.get('tree') === 'open');

    return tree;
}
