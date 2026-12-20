// リソースツリー（manager/frames/tree.php の #treePane）の動き。ページを読んだときに 1 回だけ動く（部品の読み直しでは動き直さない）。
// 行の HTML は manager/includes/controls/resource_tree_view.class.php の ResourceTreeView
(function () {
    'use strict';

    // 本文の画面・メニュー・モジュールが使う窓口（manager-shell.md）。ca は、行を押したときの動き
    window.tree = {
        ca: 'open',
        saveFolderState: saveFolderState,
        restoreTree: restoreTree,
        expandTree: expandTree,
        collapseTree: collapseTree,
        updateTree: updateTree,
        reload: function () {
            EvoShell.reloadTree();
        },
        // リソース id が ancestorId の子孫か（行の入れ子で見る）。移動先・親を選ぶ画面が、自分の子孫を断るのに使う
        isInside: function (id, ancestorId) {
            var ancestor = document.getElementById('node' + ancestorId);
            var node = document.getElementById('node' + id);
            return !!ancestor && ancestor !== node && ancestor.contains(node);
        }
    };

    // #treePane の data-tree-config（tree.php の $treeConfig）。ツリーの部品を読み直すと新しくなる
    var treeConfig = null;

    var rpcNode = null;
    // 右クリックメニューを開いた行のリソース（EvoDocumentActions.fromRow() の doc）
    var menuDocument = null;

    window.EvoResourceTree = {
        // ツリーの部品を描いたとき（全体の読み込みでも、部品の読み直しでも）に、tree.php の最後で呼ぶ
        init: function () {
            var pane = document.getElementById('treePane');
            var config = JSON.parse(pane.dataset.treeConfig);
            if (!treeConfig) {
                // 初めて開く・閉じるときに、アイコンが遅れて出ないようにする
                [config.signOpen, config.signClosed].forEach(function (src) {
                    new Image().src = src;
                });
            }
            treeConfig = config;
            // 部品を読み直すと #treePane ごと替わるので、新しいほうに付ける
            pane.addEventListener('click', onTreeClick);
            pane.addEventListener('contextmenu', onTreeContextMenu);
            syncTreeAutoCollapse();
            EvoShell.syncTreePin();
            if (config.canLoad) {
                restoreTree();
            }
        },
        // 右クリックメニューの項目（tree.php の #mx_contextmenu）。処理は一覧の行メニューと同じ EvoDocumentActions.perform()。
        // 移る・送る前に、その行を選んだ見た目にする。削除・復元・完全な削除では選ばない
        menu: function (key) {
            var id = menuDocument.id;
            EvoDocumentActions.perform(key, menuDocument, '', ['6', '63', '64'].indexOf(key) !== -1 ? null : function () {
                selectTreeNode(id);
            });
        }
    };

    // ツリーの上のボタン（tree.php の data-tree-action）
    var treeActions = {
        expand: expandTree,
        collapse: collapseTree,
        'auto-collapse': toggleTreeAutoCollapse,
        'new-document': () => EvoShell.navigate('index.php?a=4'),
        'new-weblink': () => EvoShell.navigate('index.php?a=72'),
        refresh: () => mainMenu.reloadtree(),
        sorter: () => showSorter(document.getElementById('floater').style.display !== 'block'),
        'close-sorter': () => showSorter(false),
        sort: function () {
            updateTree();
            showSorter(false);
        },
        trash: toggleTrash,
        'empty-trash': emptyTrash,
        pin: () => EvoShell.toggleTreePin(),
        hide: () => mainMenu.hideTreeFrame(true)
    };

    function onTreeClick(event) {
        var button = event.target.closest('[data-tree-action]');
        if (button) {
            event.preventDefault();
            treeActions[button.dataset.treeAction]();
            return;
        }
        var row = event.target.closest('.tree-row, .tree-root-row');
        var node = treeRowNode(row);
        var label = event.target.closest('.treeNode, .treeNodeSelected');
        if (event.target.closest('.moreNode .emptyNode')) {
            loadMoreNodes(row);
        } else if (event.target.closest('.tree-root-row .rootNode')) {
            activateTreeRow(row.dataset);
        } else if (!node) {
            return;
        } else if (event.target.closest('.tree-toggle')) {
            toggleNode(node);
        } else if (event.target.closest('.tree-node-icon')) {
            openTreeMenu(node, event);
        } else if (label) {
            activateTreeRow(node.dataset);
            selectTreeLabel(label);
        }
    }

    // リソースの行なら、行のどこでもメニューを出す
    function onTreeContextMenu(event) {
        var node = treeRowNode(event.target.closest('.tree-row'));
        if (node) {
            openTreeMenu(node, event);
        }
    }

    // 行・サイト名を押したとき。移動先・親・リンク先を選ぶ画面（tree.ca を変える）のあいだは、その画面が window に置いた関数へ渡す
    function activateTreeRow(data) {
        var id = Number(data.id);
        var picker = {move: 'setMoveValue', parent: 'setParent', link: 'setLink'}[tree.ca];
        if (picker) {
            try {
                window[picker](id, data.title);
            } catch (oException) {
                alert(tree.ca === 'link' ? treeConfig.text.linkFailed : treeConfig.text.parentFailed);
            }
        } else if (tree.ca === 'open') {
            EvoShell.navigate('index.php?a=' + data.screen + (id ? '&id=' + id : ''));
        }
    }

    // 右クリックメニュー（共通のメニュー ContextMenu。開閉・位置・キーボードは EvoContextMenu）を開く
    function openTreeMenu(node, event) {
        var menu = document.getElementById('mx_contextmenu');
        var target = EvoDocumentActions.fromRow(treeNodeId(node), node.dataset);
        menuDocument = target.doc;
        // 項目は、リソースの状態で出し分ける（決まりは一覧の行メニューと同じ DocumentMenu の表）
        EvoDocumentActions.applyMenuState(menu, target.state);
        menu.querySelector('.cntxMnuTitle').textContent = target.doc.title || '\u00a0';
        EvoContextMenu.open(menu, {x: event.clientX, y: event.clientY, rtl: treeConfig.rtl});
        event.preventDefault();
        // 同じクリック・右クリックが document に届いて、すぐ閉じないようにする
        event.stopPropagation();
    }

    // 並べ替えの小窓
    function showSorter(open) {
        document.getElementById('floater').style.display = open ? 'block' : 'none';
    }

    function buildTreeRequestUrl(params) {
        return 'index.php?' + new URLSearchParams(params).toString();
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

    // 根から描き直す。expandAll は 0: 閉じて、1: 全部開いて、2: セッションの開閉状態で開いて
    function loadTreeRoot(expandAll, params, done) {
        rpcNode = document.getElementById('treeRoot');
        loadTreeRequest(Object.assign({
            "a": "1",
            "f": "nodes",
            "parent": "0",
            "expandAll": expandAll
        }, params), function (response) {
            rpcLoadData(response);
            done(response);
        });
    }

    // 件数超過で省略したリソースの続きを読み込み、「残り N 件を表示」ノードと置き換える
    function loadMoreNodes(moreNode) {
        if (moreNode.loading) {
            return;
        }
        moreNode.loading = true;
        loadTreeRequest({
            "a": "1",
            "f": "nodes",
            "parent": moreNode.closest('.tree-node').dataset.id,
            "offset": moreNode.dataset.offset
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

    function rpcLoadData(response) {
        rpcNode.innerHTML = response;
        // シェルではメニューと同一document。フレーム時代のtop.mainMenu.documentは不要
        var elm = document.getElementById('buildText');
        if (elm) {
            elm.innerHTML = '';
            elm.style.display = 'none';
        }
        syncTrash();

        // check if our payload contains the login form :)
        if (document.getElementById('mx_loginbox')) {
            // yep! the seession has timed out
            rpcNode.innerHTML = '';
            top.location = 'index.php';
        }
        syncTreeToggleAll();
    }

    // 子の行の入れ物を高さ 0 との間で短く広げ縮めする。広げるのは aria-expanded を変えたあと（終われば、隠すかは CSS が決める）。
    // fromEmpty: 取得したばかりの行を、高さ 0 から広げる
    // onDone: 動き終わったら呼ぶ（動かさないときもすぐ呼ぶ。途中で別の動きに切り替わったときは呼ばない）
    var TREE_SLIDE_MS = 180;
    function slideTreeBox(box, open, fromEmpty, onDone) {
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        box.style.display = 'block';
        // 途中から向きを変えるので、動いている最中の値を先に測ってから止める
        var measured = !fromEmpty && (!open || !!box.slideCancel);
        var from = measured ? box.getBoundingClientRect().height : 0;
        var fromOpacity = measured ? parseFloat(getComputedStyle(box).opacity) : 0;
        if (box.slideCancel) box.slideCancel();

        function finish() {
            box.slideCancel();
            if (onDone) onDone();
        }
        function onEnd(e) {
            if (e.target === box && e.propertyName === 'height') finish();
        }
        var timer = null;
        box.slideCancel = function () {
            clearTimeout(timer);
            box.removeEventListener('transitionend', onEnd);
            box.classList.remove('treeSlide');
            ['display', 'height', 'opacity', 'overflow'].forEach(function (name) {
                box.style[name] = '';
            });
            delete box.slideCancel;
        };

        box.style.display = 'block';
        var to = open ? box.scrollHeight : 0;
        if (reduce || (from === 0 && to === 0)) {
            finish();
            return;
        }
        box.style.overflow = 'hidden';
        box.style.height = from + 'px';
        box.style.opacity = fromOpacity;
        void box.offsetHeight; // 開始の状態を確定させてから目的の値へ
        box.classList.add('treeSlide');
        box.style.height = to + 'px';
        box.style.opacity = open ? 1 : 0;
        box.addEventListener('transitionend', onEnd);
        // transitionend が来なかったときの保険
        timer = setTimeout(finish, TREE_SLIDE_MS + 120);
    }

    // 子の行の入れ物。プラグインが作り直した行では、.tree-node の直下とは限らず、無いこともある
    function treeNodeBox(node) {
        return node.querySelector('.tree-children');
    }

    // 開閉の状態。正は、行の aria-expanded だけ。true・false と、開閉できない行では null
    function treeNodeExpanded(node) {
        var row = treeNodeRow(node);
        var value = row && treeNodeBox(node) ? row.getAttribute('aria-expanded') : null;
        return value === null ? null : value === 'true';
    }

    function isTreeNodeOpen(node) {
        return treeNodeExpanded(node) === true;
    }

    // 閉じていて、開けるフォルダーか（子を取得している途中は除く）
    function canOpenTreeNode(node) {
        return treeNodeExpanded(node) === false && !treeNodeBox(node).dataset.loading;
    }

    function setTreeNodeOpen(node, open) {
        var row = treeNodeRow(node);
        row.setAttribute('aria-expanded', open ? 'true' : 'false');
        row.querySelector('.tree-toggle').src = open ? treeConfig.signOpen : treeConfig.signClosed;
    }

    function openedTreeNodes() {
        return Array.from(document.querySelectorAll('#treeRoot .tree-row[aria-expanded="true"]'), treeRowNode)
            .filter(isTreeNodeOpen);
    }

    function toggleNode(node) {
        if (isTreeNodeOpen(node)) {
            closeTreeNodes([node]);
        } else if (treeNodeExpanded(node) === false) {
            openTreeNode(node);
        }
    }

    // 開く。子が描けたら true で解決する（取れなかった・待つ間に閉じられたときは false）。revealPaneDocument() が親を順に開くのに使う
    function openTreeNode(node) {
        var box = treeNodeBox(node);
        var drawn = Promise.resolve(false);
        setTreeNodeOpen(node, true);
        if (box.innerHTML !== '') {
            slideTreeBox(box, true);
            drawn = Promise.resolve(true);
        } else if (!box.dataset.loading) {
            // 取得中に開き直したときは、取得を重ねず、応答を待つ
            box.dataset.loading = '1';
            // 失敗したら何もしない（閉じて開けば、取り直す）
            drawn = Evo.fetch(buildTreeRequestUrl({
                "a": "1",
                "f": "nodes",
                "parent": node.dataset.id
            }))
                .then(function (response) {
                    return response.ok ? response.text() : null;
                })
                .catch(function () {
                    return null;
                })
                .then(function (html) {
                    delete box.dataset.loading;
                    if (html === null) {
                        return false;
                    }
                    box.innerHTML = html;
                    if (!isTreeNodeOpen(node)) {
                        return false;
                    }
                    slideTreeBox(box, true, true);
                    return true;
                });
        }
        saveFolderState();
        syncTreeToggleAll();
        return drawn;
    }

    // フォルダーをまとめて閉じる。ほかの閉じるフォルダーの中にあるものは動かさずに閉じた状態にし、いちばん外側だけを動かす。
    // 開閉の状態は 1 回だけ保存する
    function closeTreeNodes(nodes, onDone) {
        if (!nodes.length) {
            return;
        }
        var closing = new Set(nodes);
        var outer = nodes.filter(function (node) {
            for (var el = node.parentNode; el; el = el.parentNode) {
                if (closing.has(el)) {
                    return false;
                }
            }
            return true;
        });
        nodes.forEach(function (node) {
            setTreeNodeOpen(node, false);
        });
        var rest = outer.length;
        outer.forEach(function (node) {
            slideTreeBox(treeNodeBox(node), false, false, function () {
                if (--rest === 0 && onDone) {
                    onDone();
                }
            });
        });
        saveFolderState();
        syncTreeToggleAll();
    }

    // 「すべて展開」と「すべて折りたたむ」は 1 つ分の場所で出し分ける。1 つでも開いていれば折りたたむ、全部閉じていれば展開。
    // 開閉のたびと、根を描いたときに呼ぶ。押して隠れるボタンにフォーカスがあれば、残るほうへ移す
    function syncTreeToggleAll() {
        var expand = document.getElementById('treeExpand');
        var collapse = document.getElementById('treeCollapse');
        // 閉じたフォルダーの中で開いているものは、見えていないので数えない
        var anyOpen = !!document.querySelector('#treeRoot .tree-row[aria-expanded="true"]:not([aria-expanded="false"] ~ .tree-children *)');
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

    // すべて展開・折りたたむ: 描き直したあと、開閉の状態をセッションへ保存する
    function expandTree() {
        loadTreeRoot(1, {}, function () {
            selectPaneDocument();
            saveFolderState();
        });
    }

    function collapseTree() {
        loadTreeRoot(0, {}, saveFolderState);
    }

    // セッションの開閉状態でノードを読み込む（EvoResourceTree.init() が呼ぶ）。
    // 保存のあとの読み直しもここを通るので、本文で開いている文書を選び直す
    function restoreTree() {
        loadTreeRoot(2, {}, revealPaneDocument);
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
        var doc = paneDocument();
        if (!doc || !treeRootState()) {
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
                var node = document.getElementById('node' + pid);
                if (!ok || !stillCurrent() || !node) {
                    return false;
                }
                if (canOpenTreeNode(node)) {
                    opened.push(pid);
                    return openTreeNode(node);
                }
                return isTreeNodeOpen(node) && !treeNodeBox(node).dataset.loading;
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

    // ツリーを描いたとき（EvoResourceTree.init()）に、覚えている切り替えをボタンへ戻す。覚えていなければオン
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
        if (!doc.parents.length && !document.getElementById('node' + doc.id)) {
            return;
        }
        var pathOpen = doc.parents.every(function (pid) {
            return isTreeNodeOpen(document.getElementById('node' + pid));
        });
        if (pathOpen) {
            closeOtherFolders(openedTreeNodes(), doc);
        }
    }

    // 親を開く途中で別の文書へ移ったときに、その処理が開いたフォルダを閉じ戻す（revealPaneDocument()）。
    // 移った先の文書とその親は残す（移った先の処理がそのまま使う）。もう閉じられたものは触らない
    function closeAbandonedFolders(ids) {
        closeOtherFolders(ids.map(function (id) {
            return document.getElementById('node' + id);
        }).filter(isTreeNodeOpen), paneDocument());
    }

    // nodes のうち、doc（paneDocument() の値）とその親のほかを閉じる
    function closeOtherFolders(nodes, doc) {
        var keep = doc ? doc.parents.concat(doc.id) : [];
        closeTreeNodes(nodes.filter(function (node) {
            return keep.indexOf(treeNodeId(node)) === -1;
        }), function () {
            // 閉じ終えると行の位置がずれるので、今選ばれている行を見せ直す（選び直しはしない）
            var selected = document.querySelector('#treeRoot span.treeNodeSelected');
            if (selected) {
                scrollTreeRowIntoView(selected.closest('.tree-row'));
            }
        });
    }

    // 親を開かずに、見えていれば選ぶ（並べ替え・すべて展開など、ツリーを描き直したとき）
    // 文書が「残り N 件を表示」で省かれているときは、開いている直接の親の中のその行を選んだ見た目にして、
    // この中にあることだけを示す（続きを読み込むかは利用者が決める。数千件のフォルダでツリーを重くしない）
    function selectPaneDocument() {
        var doc = paneDocument();
        if (!doc || selectTreeNode(doc.id)) {
            return;
        }
        var node = document.getElementById('node' + doc.parents[doc.parents.length - 1]);
        var more = isTreeNodeOpen(node) ? treeNodeBox(node).querySelector(':scope > .moreNode') : null;
        var label = more ? more.querySelector('.emptyNode') : null;
        if (!label) {
            return;
        }
        clearTreeSelection();
        label.classList.add('treeNodeSelected');
        scrollTreeRowIntoView(more);
    }

    // 文書のノードを選んだ見た目にし、ツリーの中で見えていなければスクロールして見せる。ノードが無ければ false
    function selectTreeNode(id) {
        var node = document.getElementById('node' + id);
        var row = node ? node.querySelector(':scope > .tree-row') : null;
        var span = row ? row.querySelector(':scope > span') : null;
        if (!span) {
            return false;
        }
        selectTreeLabel(span);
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

    function selectTreeLabel(elSel) {
        clearTreeSelection();
        elSel.className = "treeNodeSelected";
    }

    function updateTree() {
        var form = document.sortFrm;
        loadTreeRoot(2, {
            "dt": form.dt.value,
            "tree_sortby": form.sortby.value,
            "tree_sortdir": form.sortdir.value
        }, selectPaneDocument);
    }

    // 根の応答の終わりの印（ResourceTreeView::rootMark()）。並びとゴミ箱の件数を持つ。根を描き終えていなければ null
    function treeRootState() {
        return document.querySelector('#treeRoot [data-tree-state]');
    }

    // ゴミ箱のボタンと帯を、根の印の件数とボタンの aria-pressed にそろえる。
    // 空のときは押せなくし、帯も閉じる（開いていた状態は nodes.php がセッションから外す）
    function syncTrash() {
        var button = document.getElementById('treeTrash');
        var panel = document.getElementById('treeTrashPanel');
        if (!button || !panel) {
            return;
        }
        var state = treeRootState();
        var count = state ? Number(state.dataset.trash) : 0;
        var text = treeConfig.text;
        var open = count > 0 && button.getAttribute('aria-pressed') === 'true';

        button.className = count > 0 ? 'treeButton' : 'treeButtonDisabled';
        button.classList.toggle('is-active', open);
        button.setAttribute('aria-pressed', open ? 'true' : 'false');
        button.setAttribute('aria-disabled', count > 0 ? 'false' : 'true');
        button.title = count > 0 ? text.trash : text.trashEmpty;
        button.innerHTML = count > 0 ? treeConfig.trashIcon : treeConfig.trashIconEmpty;

        panel.hidden = !open;
        panel.querySelector('.tree-trash-count').textContent = text.trashCount.replace('%s', String(count));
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

        loadTreeRoot(2, {"tree_trash_open": open ? "1" : "0"}, selectPaneDocument);
    }

    function emptyTrash() {
        EvoDialog.confirm(treeConfig.text.confirmEmptyTrash, '', function (ok) {
            if (ok) {
                EvoCsrf.post("index.php?a=64");
            }
        });
    }

    // 開いているフォルダーの ID を並べた、開閉状態の引数
    function getFolderState() {
        return '&opened=' + openedTreeNodes().map(treeNodeId).join('|');
    }

    // 根を描き終えるまでは保存しない（空で上書きすると、覚えてある開閉が消える）
    function saveFolderState() {
        if (treeRootState()) {
            sendTreeRequest('index.php?a=1&f=nodes&savestateonly=1' + getFolderState());
        }
    }

    // 小窓の外を押したら閉じる（開くボタンは、押すたびに開け閉めする）
    document.addEventListener('click', function (event) {
        if (!Evo.closest(event, '#floater, #treeSort')) {
            showSorter(false);
        }
    });

    // シェルで画面を移ったとき・ページ全体を読んだときに、本文の文書をツリーで選ぶ
    document.addEventListener('evoshell:load', function (event) {
        // 同じ画面の取り直し（EvoShell.reloadPane()）では、開いているフォルダーを変えない
        if (event.detail && event.detail.reloaded) {
            selectPaneDocument();
            return;
        }
        revealPaneDocument();
    });
    document.addEventListener('DOMContentLoaded', revealPaneDocument);

    // ---- ドラッグでの移動・並べ替え ----
    // 行をつかんで別の行の上に落とすと、そのリソースの子にする。ツリーの並びが menuindex のときは、行の間に落とすとその位置へ入れる
    // （サーバーは a=146。place_document.processor.php）。
    // つかむ・印・待って開く・端での縦の送りは tree-dnd.js が持ち、ここはリソースの決まりと、落としたあとの処理を持つ。

    // 置く処理・元に戻す処理の応答を待っているか。待っているあいだは、次のドラッグを始めない
    var treePlacing = false;

    // 行のノード（#node<ID>。リソースの値を data 属性に持つ）。「残り N 件を表示」の行・サイト名の行など、リソースでない行は null
    function treeRowNode(row) {
        return row && row.parentNode.dataset.id ? row.parentNode : null;
    }

    function treeNodeId(node) {
        return Number(node.dataset.id);
    }

    function treeNodeParentId(node) {
        return Number(node.dataset.parent) || 0;
    }

    // ゴミ箱にある・文書グループで届かない・許可するリソースの範囲の外の行。動かせず、移動先にもできない（最後の確かめはサーバー）
    function isTreeRowFixed(row) {
        return row.classList.contains('is-out-of-scope') || !!row.querySelector('.deletedNode, .protectedNode');
    }

    // 行の間に落とすとみなす、行の上端・下端からの割合。残りの真ん中は「その子にする」
    var TREE_GAP_RATIO = 0.25;

    // ツリーの並び（例: menuindex ASC）
    function treeSort() {
        var state = treeRootState();
        return state ? state.dataset.sort : '';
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
        } while (el && !el.dataset.id);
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
        if (side === 'after' && isTreeNodeOpen(ref)) {
            // 開いているフォルダーの下側は、最初の子の前
            ref = treeNodeBox(ref).querySelector(':scope > [data-id]');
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
            || (parent ? !parentRow || isTreeRowFixed(parentRow) : !treeConfig.canUseRoot)) {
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
                && treeConfig.canMove
                && tree.ca === 'open'
                && treeRowNode(row) !== null
                && !isTreeRowFixed(row);
        },
        target: function (dragged, row, ratio) {
            var from = treeRowNode(dragged);
            // サイト名の行と、ツリーの下の空いた場所は、ルートへの移動
            if (!row || row.classList.contains('tree-root-row')) {
                var rootRow = document.querySelector('#treeHolder .tree-root-row');
                return rootRow && treeConfig.canUseRoot && treeNodeParentId(from) !== 0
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
            return canOpenTreeNode(node) && !row.classList.contains('is-dragging');
        },
        open: function (row) {
            openTreeNode(treeRowNode(row));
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
    // 結果は onResult で処理する。本文の保存は、onResult が終わる（evotree:placed で本文の欄が合う）まで待たせる
    function postTreePlacement(url, data, onResult) {
        treePlacing = true;
        var done = Evo.post(url, data).then(function (response) {
            return response.json();
        }).catch(function (error) {
            console.error(error);
            return {ok: false, message: treeConfig.text.placeFailed, reload: true};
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
            EvoDialog.alert(Evo.escapeHtml(treeConfig.text.placeUnsaved), '', null, {icon: 'warning'});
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
            EvoDialog.alert(Evo.escapeHtml(treeConfig.text.undoUnsaved), '', null, {icon: 'warning'});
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
        // 取り直さない・取り直しが間に合わないときも保存で古い場所へ戻らないように、投稿画面が先に欄を合わせる（document-form.js）
        document.dispatchEvent(new CustomEvent('evotree:placed', {detail: {
            id: result.id,
            from: result.from,
            to: result.to,
            parentTitle: result.parentTitle,
            path: treePathTo(result.to),
            menuindex: result.menuindex,
            isfolder: result.isfolder
        }}));
        syncPaneAfterPlacement(result);
        refreshTreeInPlace({reveal: result.id, revealIn: result.to, inserted: inserted && result.from !== result.to});
    }

    // 本文が、動いたリソースに関わる画面なら新しくする。ほかの画面は触らない（書きかけの入力を残す）
    function syncPaneAfterPlacement(result) {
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
        openedTreeNodes().forEach(function (node) {
            var id = treeNodeId(node);
            var box = treeNodeBox(node);
            if (id !== into && box.dataset.moreLoaded !== '1') {
                return;
            }
            var count = box.querySelectorAll('[data-parent="' + id + '"] > .tree-row:not(.is-folder)').length;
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

        // 開閉の状態は、保存し終えてから取り直す（取り直しはセッションの状態で開く）。移した先も開く
        return Evo.fetch('index.php?a=1&f=nodes&savestateonly=1' + getFolderState() + '|' + (opts.revealIn || 0)).then(function (response) {
            return response.text();
        }).then(function () {
            return Evo.fetch(buildTreeRequestUrl({
                "a": "1",
                "f": "nodes",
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
            rpcNode = document.getElementById('treeRoot');
            rpcLoadData(html);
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
                selectTreeLabel(span);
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

    EvoTreeDnd.bind(resourceTreeDragRules);
})();
