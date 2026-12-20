// ツリー領域(#treePane)のサイズはシェルのCSSが決める。tree.resizeTree() を呼ぶ外部のコードのために名前だけ残す
function resizeTree() {
}

function hideSorter() {
    currSorterState = "none";
    var floater = document.getElementById('floater');
    if (floater) {
        floater.style.display = currSorterState;
    }
}

function buildTreeRequestUrl(params) {
    var query = Object.keys(params).map(function (key) {
        return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
    }).join('&');

    return 'index.php?' + query;
}

function loadTreeRequest(params, callback, onError) {
    fetch(buildTreeRequestUrl(params), { credentials: 'same-origin' })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('tree request failed: HTTP ' + response.status);
            }
            return response.text();
        })
        .then(callback)
        .catch(function (error) {
            console.error(error);
            if (onError) {
                onError(error);
            }
        });
}

function sendTreeRequest(url) {
    fetch(url, { credentials: 'same-origin' })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('tree request failed: HTTP ' + response.status);
            }
        })
        .catch(function (error) {
            console.error(error);
        });
}

// 件数超過で省略したリソースの続きを読み込み、「残り N 件を表示」ノードと置き換える
function loadMoreNodes(el, indent, parent, offset) {
    var moreNode = el.parentNode;
    if (moreNode.loading) {
        return;
    }
    moreNode.loading = true;
    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": indent,
        "parent": parent,
        "offset": offset
    }, function (response) {
        if (response.indexOf('mx_loginbox') !== -1) {
            // セッション切れ
            top.location = 'index.php';
            return;
        }
        // 続きまで出した箱の印。描き直すときに、同じ件数の続きを出す（refreshTreeInPlace()）
        moreNode.parentNode.dataset.moreLoaded = '1';
        // 本文の文書がこの中にあるとして選んでいた行なら、読み込んだあとで選び直す
        var wasSelected = !!moreNode.querySelector('.treeNodeSelected');
        // 続きの行をいったん 1 つの箱に入れ、フォルダを開くときと同じ動きで広げる。
        // 動き終わったら箱を外し、行をフォルダの箱の直下へ戻す（「残り」のノードを :scope > .moreNode で探すため）
        var batch = document.createElement('div');
        batch.innerHTML = response;
        moreNode.parentNode.replaceChild(batch, moreNode);
        slideTreeBox(batch, true, true, function () {
            var parent = batch.parentNode;
            if (!parent) {
                // 動いている間にツリーが描き直された
                return;
            }
            while (batch.firstChild) {
                parent.insertBefore(batch.firstChild, batch);
            }
            parent.removeChild(batch);
            if (wasSelected) {
                selectPaneDocument();
            }
        });
    }, function () {
        // 失敗したらもう一度押せるようにする
        moreNode.loading = false;
    });
}

// node: 差し込み先。省略時は直前に指定された rpcNode（子の取得中に別の読み込みが重なっても取り違えないよう、子の取得は node を渡す）
function rpcLoadData(response, node) {
    var target = node || rpcNode;
    if (target == null) {
        return;
    }
    target.innerHTML = response;
    target.style.display = 'block';
    target.loaded = true;
    // シェルではメニューと同一document。フレーム時代のtop.mainMenu.documentは不要
    var elm = document.getElementById('buildText');
    if (elm) {
        elm.innerHTML = '';
        elm.style.display = 'none';
    }
    if (target.id === 'treeRoot') {
        syncTrash();
    }

    // check if our payload contains the login form :)
    if (document.getElementById('mx_loginbox')) {
        // yep! the seession has timed out
        target.innerHTML = '';
        top.location = 'index.php';
    }
    syncTreeToggleAll();
}

// 開いているフォルダの箱か（閉じる動きの途中のものは閉じている扱い）
function isTreeBoxOpen(box) {
    return box.style.display === 'block' && box.dataset.closing !== '1';
}

// 箱が見えているか（開いていて、外側の箱もすべて開いている）
function isTreeBoxVisible(box) {
    for (var el = box; el && el.id !== 'treeRoot'; el = el.parentNode) {
        if (el.classList && el.classList.contains('tree-children') && !isTreeBoxOpen(el)) {
            return false;
        }
    }
    return true;
}

// 「すべて展開」と「すべて折りたたむ」は 1 つ分の場所で出し分ける。1 つでも開いていれば折りたたむ、全部閉じていれば展開。
// 開閉のたびに呼ぶ（toggleNode・rpcLoadData・自動の折りたたみ）。押して隠れるボタンにフォーカスがあれば、残るほうへ移す
function syncTreeToggleAll() {
    var expand = document.getElementById('treeExpand');
    var collapse = document.getElementById('treeCollapse');
    var root = document.getElementById('treeRoot');
    if (!expand || !collapse || !root) {
        return;
    }
    var anyOpen = Array.prototype.some.call(root.querySelectorAll('.tree-children'), function (box) {
        return isTreeBoxOpen(box) && isTreeBoxVisible(box);
    });
    var focused = document.activeElement;
    // 出し分けは <td> で行う（<a> の display をテーマが決めていても、両方出てしまわないように）
    collapse.parentNode.hidden = !anyOpen;
    expand.parentNode.hidden = anyOpen;
    if (focused === expand && anyOpen) {
        collapse.focus();
    } else if (focused === collapse && !anyOpen) {
        expand.focus();
    }
}

// すべて展開・折りたたむ: 描き直したあと、開閉状態（openedArray）をそろえてセッションへ保存する。
// 保存しないと、次に開閉状態を送るとき（編集画面を開くなど）に古い状態で上書きされ、ツリーを読み直すと元に戻る
function expandTree() {
    var root = document.getElementById('treeRoot');
    rpcNode = root;
    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": "1",
        "parent": "0",
        "expandAll": "1"
    }, function (response) {
        rpcLoadData(response, root);
        selectPaneDocument();
        var state = root ? root.querySelector('[data-tree-opened]') : null;
        if (!state) {
            return;
        }
        resetFolderState();
        state.getAttribute('data-tree-opened').split(',').forEach(function (id) {
            if (id) {
                openedArray[parseInt(id, 10)] = 1;
            }
        });
        state.parentNode.removeChild(state);
        saveFolderState();
    });
}

function collapseTree() {
    var root = document.getElementById('treeRoot');
    rpcNode = root;
    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": "1",
        "parent": "0",
        "expandAll": "0"
    }, function (response) {
        rpcLoadData(response, root);
        if (response.indexOf('mx_loginbox') !== -1) {
            // セッション切れ（rpcLoadData がログイン画面へ移す）
            return;
        }
        resetFolderState();
        saveFolderState();
    });
}

function resetFolderState() {
    for (var key in openedArray) {
        openedArray[key] = 0;
    }
}

// セッションの開閉状態でノードを読み込む（tree.php の部品の初期化で呼ぶ）。
// 保存のあとの読み直しもここを通るので、本文で開いている文書を選び直す
function restoreTree() {
    rpcNode = document.getElementById('treeRoot');
    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": "1",
        "parent": "0",
        "expandAll": "2"
    }, function (response) {
        rpcLoadData(response);
        revealPaneDocument();
    });
}

// 本文で開いている文書（#mainPane の [data-tree-document]。親は根から順に [data-tree-parents]）を返す
function paneDocument() {
    var pane = document.getElementById('mainPane');
    var el = pane ? pane.querySelector('[data-tree-document]') : null;
    if (!el) {
        return null;
    }
    return {
        id: parseInt(el.getAttribute('data-tree-document'), 10),
        parents: (el.getAttribute('data-tree-parents') || '').split(',').map(function (v) {
            return parseInt(v, 10);
        }).filter(function (v) {
            return v > 0;
        })
    };
}

// 本文で開いている文書をツリーで選ぶ。閉じている親のフォルダは根の側から順に開く（開閉状態も保存される）。
// リソース一覧など、ツリーの外から編集画面を開いたときのため。ツリーから開いたときは、もう見えているので選ぶだけになる。
// 親がツリーに無い（権限で見えない・「残り N 件を表示」で省略されている）ときは、そこで止める
function revealPaneDocument() {
    var root = document.getElementById('treeRoot');
    var doc = paneDocument();
    if (!doc || !root || !root.loaded) {
        return;
    }
    // 親を開くのを待つ間に別の画面へ移ったら、移った先の選択を上書きしないよう打ち切る
    function stillCurrent() {
        var cur = paneDocument();
        return cur !== null && cur.id === doc.id;
    }
    // この処理が開いたフォルダ（もとから開いていたものは入れない）。打ち切ったときに閉じ戻す
    var opened = [];
    doc.parents.reduce(function (chain, pid) {
        return chain.then(function (ok) {
            var box = document.getElementById('c' + pid);
            var sign = document.getElementById('s' + pid);
            if (!ok || !stillCurrent() || !box || !sign || box.dataset.loading === '1') {
                return false;
            }
            if (isTreeBoxOpen(box)) {
                return true;
            }
            opened.push(pid);
            return toggleNode(sign, treeNodeIndent(box), pid, 0, 0);
        });
    }, Promise.resolve(true)).then(function (ok) {
        if (stillCurrent()) {
            if (ok && treeAutoCollapseOn()) {
                collapseTreeToDocument(doc);
            }
            selectPaneDocument();
            return;
        }
        closeAbandonedFolders(opened);
        // 移った先の文書の処理は、ここで読み込んでいた親（読み込み中）で止まっていることがある。
        // 読み込みが済んだので、移った先の文書についてやり直す（文書の画面でなければ何もしない）
        revealPaneDocument();
    });
}

var TREE_AUTO_COLLAPSE_KEY = 'evo.tree.autoCollapse';

// 開いているリソースのフォルダだけを開く切り替え。状態はボタンの aria-pressed を正とし、
// ブラウザーの保存領域（ブラウザーごと）は、ツリーを描いたときにボタンへ戻すためだけに使う
function treeAutoCollapseOn() {
    var button = document.getElementById('treeAutoCollapse');
    return !!button && button.getAttribute('aria-pressed') === 'true';
}

function setTreeAutoCollapseButton(on) {
    var button = document.getElementById('treeAutoCollapse');
    if (!button) {
        return;
    }
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
    button.classList.toggle('is-active', on);
}

// ツリーを描いたとき（tree.php の部品の初期化）に、覚えている切り替えをボタンへ戻す。覚えていなければオン
function syncTreeAutoCollapse() {
    var on = true;
    try {
        on = window.localStorage.getItem(TREE_AUTO_COLLAPSE_KEY) !== '0';
    } catch (e) {
        // 保存領域が使えなくても、切り替えはツリーを読み直すまで効く
    }
    setTreeAutoCollapseButton(on);
}

// オンにした瞬間に、今のリソースに合わせて閉じる（親を開き直すところから revealPaneDocument() に任せる）。オフにしても開閉は変えない
function toggleTreeAutoCollapse() {
    var on = !treeAutoCollapseOn();
    setTreeAutoCollapseButton(on);
    try {
        window.localStorage.setItem(TREE_AUTO_COLLAPSE_KEY, on ? '1' : '0');
    } catch (e) {
        // 保存領域が使えなくても、切り替えはツリーを読み直すまで効く
    }
    if (on) {
        revealPaneDocument();
    }
}

// 開いている文書の親（根まで）と、文書自身がフォルダならそれを残し、ほかの開いているフォルダを閉じる。
// 親がすべて開いていて、親が 1 つ以上ある（根直下の文書は、その行がある）ときだけ行う。
// 親がツリーに無い（権限で見えない）・根直下の文書の行が無いときは、今いる場所が分からないので閉じない。
// 文書の行が「残り N 件を表示」で省かれていても、親が開けていれば閉じる（閉じたあとは省略の行を見せる）。
// 見えているいちばん外側のフォルダだけを動かして閉じ、中のフォルダは動かさず閉じた状態にする。開閉の状態は 1 回だけ保存する
function collapseTreeToDocument(doc) {
    var root = document.getElementById('treeRoot');
    if (!root || (!doc.parents.length && !document.getElementById('node' + doc.id))) {
        return;
    }
    var keep = {};
    keep[doc.id] = true;
    var pathOpen = doc.parents.every(function (pid) {
        var box = document.getElementById('c' + pid);
        keep[pid] = true;
        return !!box && isTreeBoxOpen(box);
    });
    if (!pathOpen) {
        return;
    }
    var boxes = Array.prototype.filter.call(root.querySelectorAll('.tree-children'), function (box) {
        return !keep[parseInt(box.id.slice(1), 10)] && isTreeBoxOpen(box);
    });
    closeTreeBoxes(boxes);
}

// 親を開く途中で別の文書へ移ったときに、その処理が開いたフォルダを閉じ戻す（revealPaneDocument()）。
// 移った先の文書とその親は残す（移った先の処理がそのまま使う）。もう閉じられたものは触らない
function closeAbandonedFolders(ids) {
    if (!ids.length) {
        return;
    }
    var keep = {};
    var cur = paneDocument();
    if (cur) {
        keep[cur.id] = true;
        cur.parents.forEach(function (pid) {
            keep[pid] = true;
        });
    }
    var boxes = ids.map(function (id) {
        return keep[id] ? null : document.getElementById('c' + id);
    }).filter(function (box) {
        return box && isTreeBoxOpen(box);
    });
    closeTreeBoxes(boxes);
}

// 開いているフォルダの箱をまとめて閉じる。ほかの閉じる箱の中にある箱は動かさずに閉じた状態にし、
// いちばん外側の箱だけを動かして閉じる。開閉の状態は 1 回だけ保存する
function closeTreeBoxes(boxes) {
    if (!boxes.length) {
        return;
    }
    var outer = [];
    var inner = [];
    boxes.forEach(function (box) {
        var nested = boxes.some(function (other) {
            return other !== box && other.contains(box);
        });
        (nested ? inner : outer).push(box);
    });
    inner.forEach(function (box) {
        var id = parseInt(box.id.slice(1), 10);
        box.style.display = 'none';
        markTreeFolderClosed(id);
    });
    var rest = outer.length;
    outer.forEach(function (box) {
        var id = parseInt(box.id.slice(1), 10);
        markTreeFolderClosed(id);
        slideTreeBox(box, false, false, function () {
            // 閉じ終えると行の位置がずれるので、今選ばれている行を見せ直す（選び直しはしない）
            if (--rest === 0) {
                var selected = document.querySelector('#treeRoot span.treeNodeSelected');
                var row = selected ? selected.closest('.tree-row') : null;
                if (row) {
                    scrollTreeRowIntoView(row);
                }
            }
        });
    });
    saveFolderState();
    syncTreeToggleAll();
}

// 親を開かずに、見えていれば選ぶ（並べ替え・すべて展開など、ツリーを描き直したとき）
// 文書が「残り N 件を表示」で省かれているときは、開いている直接の親の中のその行を選んだ見た目にして、
// この中にあることだけを示す（続きを読み込むかは利用者が決める。数千件のフォルダでツリーを重くしない）
function selectPaneDocument() {
    var doc = paneDocument();
    if (!doc || selectTreeNode(doc.id)) {
        return;
    }
    var pid = doc.parents[doc.parents.length - 1];
    var box = pid ? document.getElementById('c' + pid) : null;
    if (!box || box.style.display !== 'block') {
        return;
    }
    var more = box.querySelector(':scope > .moreNode');
    var label = more ? more.querySelector('.emptyNode') : null;
    if (!label) {
        return;
    }
    clearTreeSelection();
    label.classList.add('treeNodeSelected');
    scrollTreeRowIntoView(more);
}

// フォルダの子を取るときの indent（ResourceTreeView::children() が根を 1、その子のフォルダを 2 として数える）
function treeNodeIndent(box) {
    var indent = 2;
    for (var el = box.parentNode; el && el.id !== 'treeRoot'; el = el.parentNode) {
        if (el.classList && el.classList.contains('tree-children')) {
            indent++;
        }
    }
    return indent;
}

// 文書のノードを選んだ見た目にし、ツリーの中で見えていなければスクロールして見せる。ノードが無ければ false
function selectTreeNode(id) {
    var node = document.getElementById('node' + id);
    var row = node ? node.querySelector(':scope > .tree-row') : null;
    var span = row ? row.querySelector(':scope > span') : null;
    if (!span) {
        return false;
    }
    setSelected(span);
    scrollTreeRowIntoView(row);
    return true;
}

// ツリーの行が見えていなければ、縦にスクロールして見せる。
// scrollIntoView() は使わない（上端に貼り付いたボタンの帯 .tree-toolbar の下に隠れる・横のスクロールまで動く）
function scrollTreeRowIntoView(row) {
    var pane = document.getElementById('treePane');
    if (!pane) {
        return;
    }
    var bar = pane.querySelector('.tree-toolbar');
    var paneRect = pane.getBoundingClientRect();
    var rowRect = row.getBoundingClientRect();
    var top = paneRect.top + (bar ? bar.offsetHeight : 0);
    if (rowRect.top < top) {
        pane.scrollTop -= top - rowRect.top;
    } else if (rowRect.bottom > paneRect.bottom) {
        pane.scrollTop += rowRect.bottom - paneRect.bottom;
    }
}

// 選んだ見た目を外す。「残り N 件を表示」の行（emptyNode）は、自分の見た目を残す
function clearTreeSelection() {
    document.querySelectorAll('span.treeNodeSelected').forEach(function (el) {
        el.classList.remove('treeNodeSelected');
        if (!el.classList.contains('emptyNode')) {
            el.classList.add('treeNode');
        }
    });
}

function setSelected(elSel) {
    clearTreeSelection();
    elSel.className = "treeNodeSelected";
}

function updateTree() {
    rpcNode = document.getElementById('treeRoot');
    var dt = document.sortFrm.dt.value;
    var t_sortby = document.sortFrm.sortby.value;
    var t_sortdir = document.sortFrm.sortdir.value;

    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": "1",
        "parent": "0",
        "expandAll": "2",
        "dt": dt,
        "tree_sortby": t_sortby,
        "tree_sortdir": t_sortdir
    }, function (response) {
        rpcLoadData(response);
        selectPaneDocument();
    });
}

// ゴミ箱のボタンと帯を、根の印（nodes.php の #binFull と件数）とボタンの aria-pressed にそろえる。
// 空のときは押せなくし、帯も閉じる（開いていた状態は nodes.php がセッションから外す）
function syncTrash() {
    var button = document.getElementById('treeTrash');
    var panel = document.getElementById('treeTrashPanel');
    if (!button || !panel) {
        return;
    }
    var bin = document.getElementById('binFull');
    var count = bin ? parseInt(bin.getAttribute('data-count'), 10) || 0 : 0;
    var text = tree.trashText;
    var open = count > 0 && button.getAttribute('aria-pressed') === 'true';

    button.className = count > 0 ? 'treeButton' : 'treeButtonDisabled';
    button.classList.toggle('is-active', open);
    button.setAttribute('aria-pressed', open ? 'true' : 'false');
    button.setAttribute('aria-disabled', count > 0 ? 'false' : 'true');
    button.title = count > 0 ? text.full : text.empty;
    button.innerHTML = count > 0 ? text.iconFull : text.iconEmpty;

    panel.hidden = !open;
    panel.querySelector('.tree-trash-count').textContent = text.count.replace('%s', String(count));
}

// ゴミ箱を開け閉めする。開いている間は削除済みもツリーに出し、空にする帯を出す（ログアウトまで覚える）
function toggleTrash() {
    var button = document.getElementById('treeTrash');
    if (!button || button.getAttribute('aria-disabled') === 'true') {
        return;
    }
    var open = button.getAttribute('aria-pressed') !== 'true';
    button.setAttribute('aria-pressed', open ? 'true' : 'false');
    syncTrash();

    rpcNode = document.getElementById('treeRoot');
    loadTreeRequest({
        "a": "1",
        "f": "nodes",
        "indent": "1",
        "parent": "0",
        "expandAll": "2",
        "tree_trash_open": open ? "1" : "0"
    }, function (response) {
        rpcLoadData(response);
        selectPaneDocument();
    });
}

//Raymond: added getFolderState,saveFolderState
function getFolderState() {
    if (openedArray == [0]) {
        return "&opened=";
    }
    oarray = "&opened=";
    for (key in openedArray) {
        if (openedArray[key] == 1) {
            oarray += key + "|";
        }
    }
    return oarray.replace(/\|$/, '');
}

function saveFolderState() {
    var folderState = getFolderState();
    var url = 'index.php?a=1&f=nodes&savestateonly=1' + folderState;
    sendTreeRequest(url);
}

function showSorter(event) {
    if (event && typeof event.stopPropagation === 'function') {
        event.stopPropagation();
    }

    if (currSorterState === "none") {
        currSorterState = "block";
        document.getElementById('floater').style.display = currSorterState;
    } else {
        hideSorter();
    }
}

function initTreeSorterHandlers() {
    document.addEventListener('click', function (event) {
        var floater = document.getElementById('floater');
        if (!floater || currSorterState === "none") {
            return;
        }
        if (floater.contains(event.target)) {
            return;
        }
        hideSorter();
    });

    var floater = document.getElementById('floater');
    if (floater) {
        floater.addEventListener('click', function (event) {
            event.stopPropagation();
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTreeSorterHandlers, { once: true });
} else {
    initTreeSorterHandlers();
}

// シェルで画面を移ったとき・ページ全体を読んだときに、本文の文書をツリーで選ぶ。
// ツリーの部品を読み直すとこのファイルも読み直されるので、登録は 1 回だけにする
if (!window.treeRevealBound) {
    window.treeRevealBound = true;
    document.addEventListener('evoshell:load', function (event) {
        // 同じ画面の取り直し（EvoShell.reloadPane()）では、開いているフォルダーを変えない
        if (event.detail && event.detail.reloaded) {
            selectPaneDocument();
            return;
        }
        revealPaneDocument();
    });
    document.addEventListener('DOMContentLoaded', function () {
        revealPaneDocument();
    });
}

// ---- ドラッグでの移動・並べ替え ----
// 行をつかんで別の行の上に落とすと、そのリソースの子にする。ツリーの並びが menuindex のときは、行の間に落とすとその位置へ入れる
// （サーバーは a=146。place_document.processor.php）。
// つかむ・印・待って開く・端での縦の送りは tree-dnd.js が持ち、ここはリソースの決まりと、落としたあとの処理を持つ。
// 利用者の権限と文言は tree.php が tree.placement に入れる（ツリーの部品を読み直すと新しくなる）

// 置く処理・元に戻す処理の応答を待っているか。待っているあいだは、次のドラッグを始めない
var treePlacing = false;

// 行のノード（#node<ID>）。「残り N 件を表示」の行・サイト名の行など、リソースでない行は null
function treeRowNode(row) {
    var node = row ? row.parentNode : null;
    return node && /^node\d+$/.test(node.id) ? node : null;
}

function treeNodeId(node) {
    return parseInt(node.id.slice(4), 10);
}

function treeNodeParentId(node) {
    return parseInt(node.getAttribute('p'), 10) || 0;
}

// ゴミ箱にある・文書グループで届かない・許可するリソースの範囲の外の行。動かせず、移動先にもできない（最後の確かめはサーバー）
function isTreeRowFixed(row) {
    return row.classList.contains('is-out-of-scope') || !!row.querySelector('.deletedNode, .protectedNode');
}

// 行の間に落とすとみなす、行の上端・下端からの割合。残りの真ん中は「その子にする」
var TREE_GAP_RATIO = 0.25;

// ツリーの並び（例: menuindex ASC）。根を描いたときの印（nodes.php）から読む
function treeSort() {
    var state = document.getElementById('treeSortState');
    return state ? state.getAttribute('data-sort') : '';
}

// ノードの行。プラグイン（OnManagerNodePrerender・OnManagerNodeRender）が別の HTML に替えていれば null
function treeNodeRow(node) {
    return node ? node.querySelector(':scope > .tree-row') : null;
}

// 同じ箱の、すぐ次（前）のリソースのノード
function treeSiblingNode(node, forward) {
    var el = node;
    do {
        el = forward ? el.nextElementSibling : el.previousElementSibling;
    } while (el && !/^node\d+$/.test(el.id));
    return el;
}

// 続きを読み込む形の箱では、フォルダーが先、ページが後に並ぶ（nodes.php が境目に data-tree-split を付ける）。
// その箱では、フォルダーどうし・ページどうしの間だけに入れられる
function isSameTreeSplitSide(fromRow, refRow) {
    var box = refRow.closest('.tree-children');
    return !box || !box.querySelector(':scope > [data-tree-split]')
        || fromRow.classList.contains('is-folder') === refRow.classList.contains('is-folder');
}

// 行の間への差し込み。ref のノードの前（before）か後ろ（after）に入れる。入れられない・今の場所と変わらないなら null
function treeGapTarget(from, ref, side) {
    var box = document.getElementById('c' + treeNodeId(ref));
    if (side === 'after' && box && isTreeBoxOpen(box)) {
        // 開いているフォルダーの下側は、最初の子の前
        ref = box.querySelector(':scope > [id^="node"]');
        side = 'before';
        if (!ref) {
            return null;
        }
    }
    var parent = treeNodeParentId(ref);
    var parentRow = parent ? treeNodeRow(document.getElementById('node' + parent)) : null;
    // 同じ隙間は、上の行からでも下の行からでも、同じ 1 本の線にする（下の行の前。箱の最後だけは上の行の後ろ）
    var next = side === 'before' ? ref : treeSiblingNode(ref, true);
    var row = treeNodeRow(next || ref);
    var fromRow = treeNodeRow(from);
    var refRow = treeNodeRow(ref);
    if (!row || !fromRow || !refRow || from.contains(ref) || treeSiblingNode(ref, side === 'after') === from
        || !isSameTreeSplitSide(fromRow, refRow)
        || (parent ? !parentRow || isTreeRowFixed(parentRow) : !tree.placement.canUseRoot)) {
        return null;
    }
    return {
        row: row,
        place: next ? 'before' : 'after',
        parent: parent,
        ref: treeNodeId(ref),
        side: side
    };
}

var resourceTreeDragRules = {
    pane: '#treePane',
    bar: '.tree-toolbar',
    row: '#treeHolder .tree-row, #treeHolder .tree-root-row',
    type: 'application/x-evo-resource',
    value: function (row) {
        return treeNodeId(treeRowNode(row));
    },
    canDrag: function (row) {
        // 行を押したときの動きが「開く」のときだけ（移動先・親・リンク先を選ぶ画面のあいだは動かさない）
        return !treePlacing
            && tree.placement.canMove
            && ['open', 'docinfo', 'doclist'].indexOf(tree.ca) !== -1
            && treeRowNode(row) !== null
            && !isTreeRowFixed(row);
    },
    target: function (dragged, row, ratio) {
        var from = treeRowNode(dragged);
        // サイト名の行と、ツリーの下の空いた場所は、ルートへの移動
        if (!row || row.classList.contains('tree-root-row')) {
            var rootRow = document.querySelector('#treeHolder .tree-root-row');
            return rootRow && tree.placement.canUseRoot && treeNodeParentId(from) !== 0
                ? {row: rootRow, place: 'into', parent: 0}
                : null;
        }
        var node = treeRowNode(row);
        if (node && treeSort().indexOf('menuindex ') === 0 && (ratio < TREE_GAP_RATIO || ratio >= 1 - TREE_GAP_RATIO)) {
            return treeGapTarget(from, node, ratio < TREE_GAP_RATIO ? 'before' : 'after');
        }
        // 自分自身と子孫（#node の入れ子で分かる）、今の親、動かせない行には落とせない
        if (!node || from.contains(node) || treeNodeId(node) === treeNodeParentId(from) || isTreeRowFixed(row)) {
            return null;
        }
        return {row: row, place: 'into', parent: treeNodeId(node)};
    },
    canOpen: function (row) {
        var node = treeRowNode(row);
        var box = node ? document.getElementById('c' + treeNodeId(node)) : null;
        return !!box && !isTreeBoxOpen(box) && box.dataset.loading !== '1' && !row.classList.contains('is-dragging');
    },
    open: function (row) {
        var id = treeNodeId(treeRowNode(row));
        toggleNode(document.getElementById('s' + id), treeNodeIndent(document.getElementById('c' + id)), id, 0, 0);
    },
    drop: function (dragged, target) {
        var node = treeRowNode(dragged);
        placeTreeNode(dragged, treeNodeId(node), treeNodeParentId(node), target);
    }
};

// 本文でそのリソースを編集していて、保存していない変更があるか。あれば、動かすと書きかけの画面が古い場所のままになる
function isPaneEditing(id) {
    var doc = paneDocument();
    return doc !== null && doc.id === id && EvoShell.isPaneDirty();
}

// 置く処理（a=146）・元に戻す処理（a=145 の format=json）を送り、onResult の返り値で解決する Promise を返す。
// JSON でない応答（エラー、プラグインの exit）は、動かせなかったものとして扱う。
// 結果は onResult で処理する。本文の保存は、onResult が本文の欄を合わせる（syncPaneFields()）まで待たせる
function postTreePlacement(url, data, onResult) {
    treePlacing = true;
    var done = Evo.post(url, data).then(function (response) {
        return response.json();
    }).catch(function (error) {
        console.error(error);
        return {ok: false, message: tree.placement.text.failed, reload: true};
    }).then(function (result) {
        treePlacing = false;
        return onResult(result);
    });
    EvoShell.holdSubmit(done);
    return done;
}

function showTreePlacementError(result) {
    EvoDialog.alert(Evo.escapeHtml(result.message), result.title || '', null, {icon: 'warning'});
    if (result.reload) {
        refreshTreeInPlace();
    }
}

// target: 落とした先（resourceTreeDragRules.target() が返したもの）。ref があれば、行の間への差し込み
function placeTreeNode(row, id, from, target) {
    if (isPaneEditing(id)) {
        EvoDialog.alert(Evo.escapeHtml(tree.placement.text.unsaved), '', null, {icon: 'warning'});
        return;
    }
    row.classList.add('is-busy');
    var data = {id: id, parent: target.parent, from: from};
    if (target.ref) {
        Object.assign(data, {ref: target.ref, side: target.side, sort: treeSort()});
    }
    postTreePlacement('index.php?a=146', data, function (result) {
        row.classList.remove('is-busy');
        if (!result.ok) {
            showTreePlacementError(result);
            return;
        }
        if (!result.message) {
            if (result.reload) {
                refreshTreeInPlace();
            }
            return;
        }
        showTreePlacement(result, !!target.ref);
        EvoNotice.show(result.message, {action: {
            label: result.undoLabel,
            onPress: function () {
                return undoTreePlacement(id, result.undo);
            }
        }});
        if (result.warning) {
            EvoDialog.alert(result.warning.message, result.warning.title, null, {icon: 'warning'});
        }
    });
}

// 知らせの「元に戻す」。送らなかったときと、あとの操作で変わっていて何も戻さなかったとき（retry。
// 新しいほうを先に戻せば、また戻せる）は false（知らせを残す）。ほかは、戻せなくても番号をもう使えないので true
function undoTreePlacement(id, url) {
    if (treePlacing) {
        return false;
    }
    if (isPaneEditing(id)) {
        EvoDialog.alert(Evo.escapeHtml(tree.placement.text.undoUnsaved), '', null, {icon: 'warning'});
        return false;
    }
    return postTreePlacement(url, {}, function (result) {
        if (result.ok) {
            showTreePlacement(result);
            EvoNotice.show(result.message);
        } else {
            showTreePlacementError(result);
        }
        return !result.retry;
    });
}

// 動いたあとのツリーと本文を新しくする。result の形は EvoDocumentUndo::placement()（document_undo.class.inc.php）。
// inserted: 行の間に入れたとき true
function showTreePlacement(result, inserted) {
    if (result.to) {
        openedArray[result.to] = 1;
    }
    syncPaneAfterPlacement(result);
    refreshTreeInPlace({reveal: result.id, revealIn: result.to, inserted: inserted && result.from !== result.to});
}

// 本文が、動いたリソースに関わる画面なら新しくする。ほかの画面は触らない（書きかけの入力を残す）
function syncPaneAfterPlacement(result) {
    // 取り直さない・取り直しが間に合わないときも、保存で古い場所へ戻らないように、先に欄を合わせる
    syncPaneFields(result);
    var params = new URL(window.location.href).searchParams;
    var shown = parseInt(params.get('id'), 10) || 0;
    if (['3', '27', '120'].indexOf(params.get('a')) === -1 || [result.id, result.from, result.to].indexOf(shown) === -1) {
        return;
    }
    // 別の画面への移動・保存の応答を待っているときに取り直すと、その結果を捨ててしまう
    if (!EvoShell.isPaneLoading() && !EvoShell.isPaneDirty()) {
        EvoShell.reloadPane();
    }
}

// 本文の投稿画面の欄のうち、移動で変わった値（親・並び順・フォルダーかどうか・ツリーで選ぶための親の並び）を、
// 応答の値に合わせる。利用者が変えた欄は残し、未保存の印（documentDirty）は変えない
function syncPaneFields(result) {
    var doc = paneDocument();
    if (!doc) {
        return;
    }
    var form = document.querySelector('#mainPane [data-tree-document]');
    var fields = form.elements || {};
    if (doc.id === result.id) {
        if (fields.parent && fields.parent.value === String(result.from)) {
            fields.parent.value = result.to;
            var label = document.getElementById('parentName');
            if (label) {
                label.textContent = result.to + ' (' + result.parentTitle + ')';
            }
        }
    }
    // 並び順は、並べ替えで番号がずれた兄弟も合わせる
    if (doc.id in result.menuindex && fields.menuindex) {
        if (fields.menuindex.value === fields.menuindex.defaultValue) {
            fields.menuindex.value = result.menuindex[doc.id];
        }
        fields.menuindex.defaultValue = result.menuindex[doc.id];
    }
    // 子のあるリソースは、フォルダーのチェックを外せない（fields.php の fieldIsfolder() と同じ）
    if (doc.id in result.isfolder && fields.isfolder && fields.isfoldercheck) {
        fields.isfolder.value = result.isfolder[doc.id];
        fields.isfoldercheck.checked = fields.isfoldercheck.disabled = result.isfolder[doc.id] === 1;
    }

    var index = doc.parents.indexOf(result.id);
    var parents = index === -1 && doc.id !== result.id ? null : treePathTo(result.to);
    if (parents) {
        form.setAttribute(
            'data-tree-parents',
            parents.concat(index === -1 ? [] : doc.parents.slice(index)).join(',')
        );
    }
}

// ルートから $id までの ID の並び（$id を含む。ルートは空）。途中の行がツリーに無ければ null
function treePathTo(id) {
    var path = [];
    while (id) {
        var node = document.getElementById('node' + id);
        if (!node) {
            return null;
        }
        path.unshift(id);
        id = treeNodeParentId(node);
    }
    return path;
}

// 「残り N 件を表示」で続きまで出した箱ごとの、出しているページの数。移した先（into）は、すべて出しているか、
// ページを出している行の間に入れた（inserted）なら 1 件増やして、動かした行や最後の行が「残り N 件」に入らないようにする
function shownTreeRows(into, inserted) {
    var shown = {};
    document.querySelectorAll('#treeRoot .tree-children').forEach(function (box) {
        var id = parseInt(box.id.slice(1), 10);
        if (!isTreeBoxOpen(box) || (id !== into && box.dataset.moreLoaded !== '1')) {
            return;
        }
        var count = box.querySelectorAll('div[p="' + id + '"] > .tree-row:not(.is-folder)').length;
        if (id === into && (inserted || !box.querySelector(':scope > .moreNode'))) {
            count++;
        }
        if (count) {
            shown[id] = count;
        }
    });
    return shown;
}

// ツリーを、見えている状態のまま取り直す（開いているフォルダー・縦のスクロール・選んでいる行・出した続きを残す）。
// restoreTree() と違い、本文の文書の親を開く処理と、ほかのフォルダーを閉じる処理を通さない。
// options.reveal: 取り直したあとで見せ、短く目立たせる行の ID。options.revealIn: その親。
// options.inserted: 別の親から、行の間へ入れたとき true
function refreshTreeInPlace(options) {
    var opts = options || {};
    var arrived = opts.inserted ? treeNodeRow(document.getElementById('node' + opts.reveal)) : null;
    var shown = shownTreeRows(opts.revealIn || 0, !!arrived && !arrived.classList.contains('is-folder'));
    var shownParam = Object.keys(shown).map(function (id) {
        return id + ':' + shown[id];
    }).join('|');

    // 開閉の状態は、保存し終えてから取り直す（取り直しはセッションの状態で開く）
    return Evo.fetch('index.php?a=1&f=nodes&savestateonly=1' + getFolderState()).then(function (response) {
        return response.text();
    }).then(function () {
        return Evo.fetch(buildTreeRequestUrl({
            "a": "1",
            "f": "nodes",
            "indent": "1",
            "parent": "0",
            "expandAll": "2",
            "shown": shownParam
        }));
    }).then(function (response) {
        if (!response.ok) {
            throw new Error('tree request failed: HTTP ' + response.status);
        }
        return response.text();
    }).then(function (html) {
        var selected = document.querySelector('#treeRoot span.treeNodeSelected');
        var selectedRow = selected ? selected.closest('.tree-row') : null;
        var selectedNode = treeRowNode(selectedRow);
        // 「残り N 件を表示」の行を選んだ見た目にしているとき（selectPaneDocument()）の、その箱
        var selectedMore = selectedRow && !selectedNode ? selectedRow.parentNode.id : '';

        // 中身を 1 回で差し替えるので、#treePane のスクロールの位置はそのまま残る
        rpcLoadData(html, document.getElementById('treeRoot'));
        Object.keys(shown).forEach(function (id) {
            var box = document.getElementById('c' + id);
            if (box) {
                box.dataset.moreLoaded = '1';
            }
        });

        var span = selectedNode
            ? document.querySelector('#' + selectedNode.id + ' > .tree-row > span.treeNode')
            : null;
        if (span) {
            setSelected(span);
        }
        var moreLabel = selectedMore ? document.querySelector('#' + selectedMore + ' > .moreNode > .emptyNode') : null;
        if (moreLabel) {
            moreLabel.classList.add('treeNodeSelected');
        }
        if (opts.reveal) {
            // 続きの中にあって行が無ければ、「残り N 件を表示」の行を見せる
            var placed = document.querySelector('#node' + opts.reveal + ' > .tree-row');
            var row = placed || document.querySelector('#c' + (opts.revealIn || 0) + ' > .moreNode');
            if (row) {
                scrollTreeRowIntoView(row);
            }
            if (placed) {
                placed.classList.add('is-placed');
                placed.addEventListener('animationend', function () {
                    placed.classList.remove('is-placed');
                });
            }
        }
    }).catch(function (error) {
        console.error(error);
    });
}

if (!window.treeDragBound) {
    window.treeDragBound = true;
    EvoTreeDnd.bind(resourceTreeDragRules);
}
