// フォルダーのツリー。開閉・選んだ見た目・キー操作は、管理画面の共通の部品 EvoTree（manager/media/script/evo-tree.js）が持つ。
// ここにあるのは、行がフォルダーであることの決まりだけ（行の HTML・子の取得・一覧との同期・ドロップでの移動）。
// 置き場所と、押したときに何をするかは知らない（ctx で受ける）。

import { escapeHtml, joinPath, pathSegments, folderIcon } from './utils.js';
import { loadFailureMessage } from './api.js';
import { bindMoveDropTarget } from './dnd.js';

// 1 つの文書に 2 つ以上置ける（ファイルマネージャーの上でピッカーを開いたとき）ように、id に番号を付ける
var count = 0;

// 行の鍵（data-id）。ルートのパスは空文字で鍵にできないので、どのパスも頭に / を付ける
function keyOf(path) {
    return '/' + path;
}

function pathOf(node) {
    return node.dataset.id.slice(1);
}

/**
 * @param {object} ctx
 * @param {HTMLElement} ctx.treeEl - ツリーを描く箱
 * @param {string} [ctx.pane] - 縦にスクロールする箱のセレクター(省くと treeEl)
 * @param {string} [ctx.bar] - その上端に貼り付いた帯のセレクター
 * @param {string} [ctx.openKey] - 開いているフォルダーを覚える localStorage の鍵(省くと覚えない)
 * @param {string} ctx.label - 読み上げの名前
 * @param {string} ctx.rootLabel - ルートの行の名前(ルートのフォルダの名前)
 * @param {(path: string) => Promise<{folders}>} ctx.fetchFolders - foldersOnly=1でのlist取得
 * @param {(path: string) => (boolean|void)} ctx.onNavigate - false を返すと、選んだ見た目を変えない
 * @param {(dest: string, names: string[], sourceFolder: string) => void} ctx.onDropMove
 * @returns {{show: Function, load: Function, clear: Function, destroy: Function}}
 *   show(folder, folders): 一覧を読んだフォルダーを選び、その子を合わせる / load(): 一覧を出さずに、ルートの子を取る / clear(): どのフォルダーも選んでいない状態にする
 */
export function createTree(ctx) {
    var treeEl = ctx.treeEl;
    var id = treeEl.id || 'evoFolderTree' + (++count);
    var boxCount = 0;
    // 一覧に出ているフォルダーと、その子のフォルダー。一覧をまだ読んでいなければ null
    var shown = null;
    // 上のフォルダーを開いて見せている途中か（子の取得を待つ間に true）
    var revealing = false;

    treeEl.id = id;
    treeEl.innerHTML = '<div class="tree-holder is-trim-title"><div role="tree" aria-label="' + escapeHtml(ctx.label) + '">' +
        '<div id="' + id + 'Root" role="group">' + nodeHtml(ctx.rootLabel, '', true) + '</div></div></div>';

    var rows = window.EvoTree.create({
        pane: ctx.pane || '#' + id,
        bar: ctx.bar,
        root: '#' + id + 'Root',
        load: loadChildren,
        loaded: function (node) {
            node.dataset.loaded = '1';
            bindRows(rows.boxOf(node));
            restoreOpen(rows.boxOf(node));
            if (revealing) {
                reveal();
            }
        },
        changed: function () {
            dropFailures();
            saveOpen();
        },
        activate: function (node) {
            return ctx.onNavigate(pathOf(node));
        },
        current: function () { return shown && keyOf(shown.folder); }
    });
    rows.bind();
    bindRows(treeEl);
    rows.rowOf(findNode('')).setAttribute('aria-expanded', 'true');
    rows.rowsChanged();

    // 子の入れ物は、子の無いフォルダーにも置く（あとで子ができたとき、行を作り直さずに開ける）
    function nodeHtml(name, path, hasChildren) {
        var boxId = id + 'Box' + (++boxCount);
        return '<div class="tree-node" data-id="' + escapeHtml(keyOf(path)) + '">' +
            '<div class="tree-row" role="treeitem" tabindex="-1" aria-owns="' + boxId + '"' + (hasChildren ? ' aria-expanded="false"' : '') + '>' +
            '<span class="tree-toggle' + (hasChildren ? '' : ' is-empty') + '" aria-hidden="true"></span>' +
            '<span class="tree-node-icon" aria-hidden="true">' + folderIcon(16) + '</span>' +
            '<span class="treeNode" title="' + escapeHtml(name) + '"><span class="tree-node-title">' + escapeHtml(name) + '</span></span>' +
            '</div><div id="' + boxId + '" class="tree-children" role="group"></div></div>';
    }

    function setHasChildren(node, hasChildren) {
        var row = rows.rowOf(node);
        if (hasChildren === row.hasAttribute('aria-expanded')) {
            return;
        }
        row.querySelector('.tree-toggle').classList.toggle('is-empty', !hasChildren);
        if (hasChildren) {
            row.setAttribute('aria-expanded', 'false');
        } else {
            // ほかの画面で消されたフォルダーの行が残っていることがある
            rows.boxOf(node).replaceChildren();
            row.removeAttribute('aria-expanded');
        }
    }

    function findNode(path) {
        return treeEl.querySelector('[data-id="' + CSS.escape(keyOf(path)) + '"]');
    }

    function bindRows(box) {
        box.querySelectorAll('.tree-node').forEach(function (node) {
            bindMoveDropTarget(rows.rowOf(node), function () { return pathOf(node); }, ctx.onDropMove);
        });
    }

    function savedOpen() {
        try {
            return JSON.parse(localStorage.getItem(ctx.openKey)) || [];
        } catch (e) {
            return [];
        }
    }

    // 閉じたフォルダーの中は、まだ行が無いことがある。画面にある行の分だけを書き換え、ほかの鍵は残す
    function saveOpen() {
        if (!ctx.openKey) {
            return;
        }
        var drawn = new Set(Array.from(treeEl.querySelectorAll('.tree-node'), function (node) { return node.dataset.id; }));
        var keys = savedOpen().filter(function (key) { return !drawn.has(key); })
            .concat(rows.openNodes().map(function (node) { return node.dataset.id; }));
        try {
            localStorage.setItem(ctx.openKey, JSON.stringify(keys));
        } catch (e) {
            // 覚えられなくても、今の画面では開閉できる
        }
    }

    // 描いたばかりの行のうち、前に開いていたものを開く。1 つ開くたびに saveOpen() が書き換えるので、先に全部選ぶ
    function restoreOpen(box) {
        if (!ctx.openKey) {
            return;
        }
        var keys = new Set(savedOpen());
        Array.from(box.children).filter(function (node) {
            return keys.has(node.dataset.id) && rows.canOpen(node);
        }).forEach(rows.open);
    }

    // 取れなかったときは、その場所に理由の行を出す（閉じれば消し、開き直したら取り直す）
    function loadChildren(node) {
        var path = pathOf(node);
        return ctx.fetchFolders(path).then(function (data) {
            return data.folders.map(function (folder) {
                return nodeHtml(folder.name, joinPath(path, folder.name), folder.hasChildren);
            }).join('');
        }, function (err) {
            return '<div class="tree-row is-leaf" data-load-failed><span class="emptyNode">' + escapeHtml(loadFailureMessage(err)) + '</span></div>';
        });
    }

    function dropFailures() {
        treeEl.querySelectorAll('[data-load-failed]').forEach(function (row) {
            var node = row.closest('.tree-node');
            if (!rows.isOpen(node)) {
                rows.boxOf(node).innerHTML = '';
            }
        });
    }

    // 子の行を folders に合わせる。残っているフォルダーの行はそのまま使い、開閉とフォーカスを保つ
    function setChildren(node, folders) {
        var path = pathOf(node);
        var box = rows.boxOf(node);
        var old = {};
        Array.from(box.children).forEach(function (child) {
            if (child.dataset.id) {
                old[child.dataset.id] = child;
            }
        });
        var children = folders.map(function (folder) {
            var childPath = joinPath(path, folder.name);
            var child = old[keyOf(childPath)];
            if (child) {
                setHasChildren(child, folder.hasChildren);
                return child;
            }
            var made = document.createElement('div');
            made.innerHTML = nodeHtml(folder.name, childPath, folder.hasChildren);
            bindRows(made);
            return made.firstChild;
        });
        // 並びが同じなら触らない（動かすだけでも、行のフォーカスが外れる）
        if (children.length !== box.childNodes.length || children.some(function (child, i) { return child !== box.childNodes[i]; })) {
            box.replaceChildren.apply(box, children);
            restoreOpen(box);
        }
        node.dataset.loaded = '1';
        setHasChildren(node, folders.length > 0);
        if (folders.length > 0 && !rows.isOpen(node)) {
            rows.open(node);
        }
    }

    // shown の上のフォルダーを根から順に開き、着いたら子を合わせて選ぶ。
    // 子の取得を待つときはいったん戻り、行を描いたとき（loaded）に続きをする
    function reveal() {
        var segments = pathSegments(shown.folder);
        var path = '';
        revealing = true;
        for (var i = 0; i < segments.length; i++) {
            var node = findNode(path);
            if (!node) {
                break;
            }
            if (!rows.isOpen(node) || (!node.dataset.loaded && rows.boxOf(node).innerHTML === '')) {
                rows.open(node);
            }
            if (rows.isLoading(node)) {
                return;
            }
            path = joinPath(path, segments[i]);
        }
        revealing = false;
        selectShown();
    }

    // ツリーに無いフォルダーなら、どの行も選ばない
    function selectShown() {
        var node = findNode(shown.folder);
        if (node) {
            setChildren(node, shown.folders);
            rows.select(rows.labelOf(rows.rowOf(node)));
            rows.scrollTo(rows.rowOf(node));
        } else {
            unselect();
        }
        rows.rowsChanged();
    }

    function unselect() {
        treeEl.querySelectorAll('.treeNodeSelected').forEach(function (el) {
            el.classList.replace('treeNodeSelected', 'treeNode');
        });
    }

    return {
        show: function (folder, folders) {
            shown = { folder: folder, folders: folders };
            reveal();
        },
        load: function () {
            var root = findNode('');
            if (!root.dataset.loaded && !rows.isLoading(root)) {
                rows.open(root);
            }
        },
        clear: function () {
            shown = null;
            revealing = false;
            unselect();
            rows.rowsChanged();
        },
        destroy: rows.destroy
    };
}
