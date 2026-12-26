// リソースツリー（manager/frames/tree.php の #treePane）の決まり。ページを読んだときに 1 回だけ動く（部品の読み直しでは動き直さない）。
// 開閉・選択・クリックの振り分けは evo-tree.js、ドラッグの動きは tree-dnd.js、名前の入力欄の動きは tree-rename.js が持つ。行の HTML は manager/includes/controls/resource_tree_view.class.php の ResourceTreeView
(function () {
    'use strict';

    // ツリーから選ぶときの tree.ca の値と、選んだ行を渡す関数（画面が window に置く）
    var TREE_PICKERS = {move: 'setMoveValue', parent: 'setParent', link: 'setLink'};

    // 本文の画面・メニュー・モジュールが使う窓口（manager-shell.md）。ca は、行を押したときの動き
    var treeClickMode = 'open';
    window.tree = {
        get ca() {
            return treeClickMode;
        },
        // 移動先・親・リンク先をツリーから選ぶ画面が値を入れたら、サイドバーをリソースに切り替える
        set ca(mode) {
            var changed = treeClickMode !== mode;
            treeClickMode = mode;
            if (TREE_PICKERS[mode]) {
                EvoSidebar.show('resources');
            }
            // DocManager はクリックのたびに同じ値を入れ直すので、変わったときだけ開く
            if (changed && mode === 'move') {
                EvoSidebar.openDrawer();
            }
        },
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

    // 右クリックメニューを開いた行のリソース（EvoDocumentActions.fromRow() の doc）
    var menuDocument = null;

    // 開閉・選択などの動き
    var rows = EvoTree.create({
        pane: '#treePane',
        bar: '.tree-toolbar',
        root: '#treeRoot',
        load: node => fetchTreeRows({parent: node.dataset.id}),
        changed: function () {
            saveFolderState();
            syncTreeToggleAll();
        },
        activate: function (node, event) {
            if (!isRenameClick(node, event)) {
                activateTreeRow(node.dataset);
            } else if (event.detail === 1) {
                startRename(node);
            }
        },
        menu: openTreeMenu,
        current: function () {
            var doc = paneDocument();
            return doc ? doc.id : null;
        }
    });

    window.EvoResourceTree = {
        // ツリーの部品を描いたとき（全体の読み込みでも、部品の読み直しでも）に、tree.php の最後で呼ぶ
        init: function () {
            var pane = document.getElementById('treePane');
            treeConfig = JSON.parse(pane.dataset.treeConfig);
            // 部品を読み直すと #treePane ごと替わるので、新しいほうに付ける
            pane.addEventListener('click', onTreeClick);
            rows.bind();
            syncTreeAutoCollapse();
            EvoShell.syncTreePin();
            if (treeConfig.canLoad) {
                restoreTree();
            }
        },
        // 右クリックメニューの項目（tree.php の #mx_contextmenu）。処理は一覧の行メニューと同じ EvoDocumentActions.perform()。
        // 移る・送る前に、その行を選んだ見た目にする。削除・復元・完全な削除では選ばない
        // 「名前を変更」はツリーだけの項目で、ここで処理する
        menu: function (key) {
            var id = menuDocument.id;
            if (key === 'rename') {
                startRename(document.getElementById('node' + id));
                return;
            }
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

    // ボタンと、リソースでない行（「残り N 件を表示」・サイト名）を押したとき。リソースの行は evo-tree.js が受ける
    function onTreeClick(event) {
        var button = event.target.closest('[data-tree-action]');
        var root = event.target.closest('.tree-root-row .rootNode');
        var more = event.target.closest('.moreNode .emptyNode');
        if (button) {
            event.preventDefault();
            treeActions[button.dataset.treeAction]();
        } else if (root) {
            activateTreeRow(root.parentNode.dataset);
        } else if (more) {
            loadMoreNodes(more.parentNode);
        }
    }

    // 行・サイト名を押したとき。移動先・親・リンク先を選ぶ画面（tree.ca を変える）のあいだは、その画面が window に置いた関数へ渡す
    function activateTreeRow(data) {
        var id = Number(data.id);
        var picker = TREE_PICKERS[tree.ca];
        if (picker) {
            try {
                // 選んだ結果は本文に出る。選べない行だった（false）ときは、選び直せるよう開いたままにする
                if (window[picker](id, data.title) !== false) {
                    EvoSidebar.closeDrawer();
                }
            } catch (oException) {
                alert(tree.ca === 'link' ? treeConfig.text.linkFailed : treeConfig.text.parentFailed);
            }
        } else if (tree.ca === 'open') {
            EvoShell.navigate('index.php?a=' + data.screen + (id ? '&id=' + id : ''));
        }
    }

    // 右クリックメニュー（共通のメニュー ContextMenu。開閉・位置・キーボードは EvoContextMenu）を開く。
    // at は押した位置か、メニューキーのときの名前の要素（evo-tree.js）。閉じたら行へフォーカスを戻す
    function openTreeMenu(node, at) {
        var menu = document.getElementById('mx_contextmenu');
        var target = EvoDocumentActions.fromRow(treeNodeId(node), node.dataset);
        menuDocument = target.doc;
        // 項目は、リソースの状態で出し分ける（決まりは一覧の行メニューと同じ DocumentMenu の表）
        EvoDocumentActions.applyMenuState(menu, target.state);
        menu.querySelector('.cntxMnuTitle').textContent = target.doc.title || '\u00a0';
        EvoContextMenu.open(menu, Object.assign({rtl: treeConfig.rtl, opener: rows.rowOf(node)}, at));
    }

    // 並べ替えの小窓
    function showSorter(open) {
        document.getElementById('floater').style.display = open ? 'block' : 'none';
    }

    function readTreeResponse(response) {
        if (!response.ok) {
            throw new Error('tree request failed: HTTP ' + response.status);
        }
        return response.text();
    }

    // フォルダーの子の行を取る
    function fetchTreeRows(params) {
        return Evo.fetch('index.php?a=1&f=nodes&' + new URLSearchParams(params)).then(readTreeResponse);
    }

    // 根の行を取る・開閉の状態を保存する（manager/frames/nodes.php）。
    // どちらもサーバーに覚えてある開閉を書き換えるので、前の要求が終わってから送る。
    // 並べて送ると届く順が入れ替わり、古い開閉が残ることがある
    var lastTreePost = Promise.resolve();

    function postTree(data) {
        var post = lastTreePost.then(function () {
            return Evo.post('index.php?a=1&f=nodes', data);
        }).then(readTreeResponse);
        lastTreePost = post.catch(function () {});
        return post;
    }

    // 開いているフォルダーの ID（カンマ区切り）。根を描き終えるまでは null で、送らない
    // （空で上書きすると、セッションに覚えてある開閉が消える）
    function openedFolderIds() {
        return treeRootState() ? rows.openNodes().map(treeNodeId).join() : null;
    }

    function saveFolderState() {
        var opened = openedFolderIds();
        if (opened !== null) {
            postTree({savestateonly: 1, opened: opened}).catch(console.error);
        }
    }

    // 根の描き直しの要求の番号（rootRequest は最後に始めたもの、rootDrawn は最後に描いたもの）。
    // あとの要求の行を描いたあとに届いた、前の要求の応答は描かない
    var rootRequest = 0;
    var rootDrawn = 0;

    // 根から描き直す。今の開閉を同じ要求で保存し、そのとおりに開いて描く（まだ描いていなければ、セッションの状態で）。
    // once: この 1 回だけ送る値（並べ替え・ゴミ箱の開閉。サーバーが覚えるので、取り直すときは送らない）。
    // draw は描くための値で、取り直すときも送る。draw.expandAll: すべて展開する。draw.shown: 続きまで出す件数（nodes.php の shown）。
    // draw.also: 開いて描くフォルダーを足す。
    // done には、描き直す前に選んでいた行の名前のセレクターを渡す
    function loadTreeRoot(once, done, draw) {
        var root = document.getElementById('treeRoot');
        var request = ++rootRequest;
        var opened = openedFolderIds();
        var data = {};
        if (draw && draw.expandAll) {
            data.expandAll = 1;
        }
        if (draw && draw.shown) {
            data.shown = draw.shown;
        }
        if (opened !== null) {
            data.opened = [opened, draw && draw.also].filter(Boolean).join();
        }
        postTree(Object.assign(data, once)).then(function (html) {
            if (!root.isConnected) {
                // 待つあいだに、ツリーの部品ごと読み直された。新しい部品は init() が描く
                return;
            }
            if (request < rootDrawn) {
                // あとの要求の行を、もう描いた
                if (done) {
                    done(selectedTreeLabelSelector());
                }
                return;
            }
            if (opened !== null && opened !== openedFolderIds()) {
                // 待つあいだに開閉された。届いた行は古いので、今の開閉で取り直す
                loadTreeRoot({}, done, draw);
                return;
            }
            var selected = selectedTreeLabelSelector();
            rootDrawn = request;
            rows.setRows(html);
            // メニューの「読み込み中」（shell-menu.js の reloadtree()）
            var elm = document.getElementById('buildText');
            if (elm) {
                elm.innerHTML = '';
                elm.style.display = 'none';
            }
            syncTrash();
            syncTreeToggleAll();
            if (done) {
                done(selected);
            }
        }).catch(console.error);
    }

    // 件数超過で省略したリソースの続きを読み込み、「残り N 件を表示」ノードと置き換える
    function loadMoreNodes(moreNode) {
        if (moreNode.loading) {
            return;
        }
        moreNode.loading = true;
        fetchTreeRows({
            parent: moreNode.closest('.tree-node').dataset.id,
            offset: moreNode.dataset.offset
        }).then(function (response) {
            // 続きまで出した箱の印。描き直すときに、同じ件数の続きを出す（refreshTreeInPlace()）
            moreNode.parentNode.dataset.moreLoaded = '1';
            // 本文の文書がこの中にあるとして選んでいた行なら、読み込んだあとで選び直す
            var wasSelected = !!moreNode.querySelector('.treeNodeSelected');
            rows.replaceRow(moreNode, response, function () {
                if (wasSelected) {
                    selectPaneDocument();
                }
            });
        }).catch(function (error) {
            console.error(error);
            // 失敗したらもう一度押せるようにする
            moreNode.loading = false;
        });
    }

    // 「すべて展開」と「すべて折りたたむ」は 1 つ分の場所で出し分ける。1 つでも開いていれば折りたたむ、全部閉じていれば展開。
    // 開閉のたびと、根を描いたときに呼ぶ。押して隠れるボタンにフォーカスがあれば、残るほうへ移す
    function syncTreeToggleAll() {
        var expand = document.getElementById('treeExpand');
        var collapse = document.getElementById('treeCollapse');
        // 閉じたフォルダーの中で開いているものは、見えていないので数えない
        var anyOpen = !!document.querySelector('#treeRoot .tree-row[aria-expanded="true"]:not(.tree-node > .tree-row[aria-expanded="false"] ~ .tree-children *)');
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

    // すべて展開: どこが開いたかは描き直すまで分からないので、そのあとで保存する
    function expandTree() {
        loadTreeRoot({}, function () {
            selectPaneDocument();
            saveFolderState();
        }, {expandAll: 1});
    }

    // すべて折りたたむ: 描いてあれば、その場で閉じて保存する（描き直しを待つあいだの開閉と食い違わない）
    function collapseTree() {
        if (treeRootState()) {
            rows.close(rows.openNodes());
        } else {
            loadTreeRoot({opened: ''});
        }
    }

    // ツリーを取り直す（EvoResourceTree.init() と、メニュー・ツリーの「ツリーを再読み込み」が呼ぶ）。
    // 保存のあとの読み直しもここを通るので、本文で開いている文書を選び直す
    function restoreTree() {
        loadTreeRoot({}, revealPaneDocument);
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
                if (rows.canOpen(node)) {
                    opened.push(pid);
                    return rows.open(node);
                }
                return rows.isOpen(node) && !rows.isLoading(node);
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
            return rows.isOpen(document.getElementById('node' + pid));
        });
        if (pathOpen) {
            closeOtherFolders(rows.openNodes(), doc);
        }
    }

    // 親を開く途中で別の文書へ移ったときに、その処理が開いたフォルダを閉じ戻す（revealPaneDocument()）。
    // 移った先の文書とその親は残す（移った先の処理がそのまま使う）。もう閉じられたものは触らない
    function closeAbandonedFolders(ids) {
        closeOtherFolders(ids.map(function (id) {
            return document.getElementById('node' + id);
        }).filter(rows.isOpen), paneDocument());
    }

    // nodes のうち、doc（paneDocument() の値）とその親のほかを閉じる
    function closeOtherFolders(nodes, doc) {
        var keep = doc ? doc.parents.concat(doc.id) : [];
        rows.close(nodes.filter(function (node) {
            return keep.indexOf(treeNodeId(node)) === -1;
        }), function () {
            // 閉じ終えると行の位置がずれるので、今選ばれている行を見せ直す（選び直しはしない）
            var selected = rows.selectedRow();
            if (selected) {
                revealRow(selected);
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
        var more = rows.isOpen(node) ? rows.boxOf(node).querySelector(':scope > .moreNode') : null;
        var label = more ? more.querySelector('.emptyNode') : null;
        if (!label) {
            return;
        }
        rows.select(label);
        revealRow(more);
    }

    // サイドバーがほかの区画を出しているあいだに見せようとした行。隠れていると位置を測れないので、出したときに見せる
    var hiddenReveal = null;

    // 選んだ行が見えていなければ、スクロールして見せる
    function revealRow(row) {
        if (document.getElementById('treePane').hidden) {
            hiddenReveal = row;
            return;
        }
        rows.scrollTo(row);
    }

    document.addEventListener('evosidebar:shown', function (e) {
        if (e.detail.view !== 'resources') {
            return;
        }
        var row = hiddenReveal;
        hiddenReveal = null;
        if (row && row.isConnected) {
            rows.scrollTo(row);
        }
    });

    // 文書のノードを選んだ見た目にし、ツリーの中で見えていなければスクロールして見せる。ノードが無ければ false
    function selectTreeNode(id) {
        var row = rows.rowOf(document.getElementById('node' + id));
        var label = row ? rows.labelOf(row) : null;
        if (!label) {
            return false;
        }
        rows.select(label);
        revealRow(row);
        return true;
    }

    // 選んでいる行の名前を、描き直したあとに探すためのセレクター。選んでいなければ空
    function selectedTreeLabelSelector() {
        var row = rows.selectedRow();
        if (!row) {
            return '';
        }
        var node = rows.nodeOf(row);
        return node
            ? '#' + node.id + ' > .tree-row > .treeNode'
            : '#' + row.closest('.tree-node').id + ' > .tree-children > .moreNode > .emptyNode';
    }

    function updateTree() {
        var form = document.sortFrm;
        loadTreeRoot({
            tree_sortby: form.sortby.value,
            tree_sortdir: form.sortdir.value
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

        loadTreeRoot({tree_trash_open: open ? 1 : 0}, selectPaneDocument);
    }

    function emptyTrash() {
        EvoDialog.confirm(treeConfig.text.confirmEmptyTrash, '', function (ok) {
            if (ok) {
                EvoCsrf.post("index.php?a=64");
            }
        });
    }

    // 小窓の外を押したら閉じる（開くボタンは、押すたびに開け閉めする）
    document.addEventListener('click', function (event) {
        if (!Evo.closest(event, '#floater, #treeSort')) {
            showSorter(false);
        }
    });

    // シェルで画面を移ったとき・ページ全体を読んだときに、本文の文書をツリーで選ぶ
    document.addEventListener('evoshell:load', function (event) {
        rows.markCurrent();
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

    // 置く処理・元に戻す処理・名前を変える処理の応答を待っているか。待っているあいだは、次のドラッグと名前の変更を始めない
    var treePlacing = false;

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
        if (side === 'after' && rows.isOpen(ref)) {
            // 開いているフォルダーの下側は、最初の子の前
            ref = rows.boxOf(ref).querySelector(':scope > [data-id]');
            side = 'before';
            if (!ref) {
                return null;
            }
        }
        var parent = treeNodeParentId(ref);
        var parentRow = parent ? rows.rowOf(document.getElementById('node' + parent)) : null;
        // 同じ隙間は、上の行からでも下の行からでも、同じ 1 本の線にする（下の行の前。箱の最後だけは上の行の後ろ）
        var next = side === 'before' ? ref : treeSiblingNode(ref, true);
        var row = rows.rowOf(next || ref);
        var fromRow = rows.rowOf(from);
        var refRow = rows.rowOf(ref);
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
            return treeNodeId(rows.nodeOf(row));
        },
        canDrag: function (row) {
            // 行を押したときの動きが「開く」のときだけ（移動先・親・リンク先を選ぶ画面のあいだは動かさない）
            return !treePlacing
                && treeConfig.canMove
                && tree.ca === 'open'
                && !row.querySelector('.tree-rename')
                && rows.nodeOf(row) !== null
                && !isTreeRowFixed(row);
        },
        target: function (dragged, row, ratio) {
            var from = rows.nodeOf(dragged);
            // サイト名の行と、ツリーの下の空いた場所は、ルートへの移動
            if (!row || row.classList.contains('tree-root-row')) {
                var rootRow = document.querySelector('#treeHolder .tree-root-row');
                return rootRow && treeConfig.canUseRoot && treeNodeParentId(from) !== 0
                    ? {row: rootRow, place: 'into', parent: 0}
                    : null;
            }
            var node = rows.nodeOf(row);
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
            var node = rows.nodeOf(row);
            return rows.canOpen(node) && !row.classList.contains('is-dragging');
        },
        open: function (row) {
            rows.open(rows.nodeOf(row));
        },
        drop: function (dragged, target) {
            var node = rows.nodeOf(dragged);
            placeTreeNode(dragged, treeNodeId(node), treeNodeParentId(node), target);
        }
    };

    // 本文でそのリソースを編集していて、保存していない変更があるか。あれば、動かすと書きかけの画面が古い場所のままになる
    function isPaneEditing(id) {
        var doc = paneDocument();
        return doc !== null && doc.id === id && EvoShell.isPaneDirty();
    }

    // 置く処理（a=146）・元に戻す処理（a=145 の format=json）・名前を変える処理（a=147）を送り、onResult の返り値で解決する Promise を返す。
    // JSON でない応答（エラー、プラグインの exit）は、できなかったものとして failed の文を出す。
    // 結果は onResult で処理する。本文の保存は、onResult が終わる（evotree:placed で本文の欄が合う）まで待たせる
    function postTreePlacement(url, data, failed, onResult) {
        treePlacing = true;
        var done = Evo.post(url, data).then(function (response) {
            return response.json();
        }).catch(function (error) {
            console.error(error);
            return {ok: false, message: failed, reload: true};
        }).then(function (result) {
            treePlacing = false;
            return onResult(result);
        });
        EvoShell.holdSubmit(done);
        return done;
    }

    // closed: ダイアログを閉じたら呼ぶ（省ける）
    function showTreePlacementError(result, closed) {
        EvoDialog.alert(Evo.escapeHtml(result.message), result.title || '', closed || null, {icon: 'warning'});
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
        postTreePlacement('index.php?a=146', data, treeConfig.text.placeFailed, function (result) {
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
        return postTreePlacement(url, {}, treeConfig.text.placeFailed, function (result) {
            if (result.ok) {
                showTreePlacement(result);
                EvoNotice.show(result.message);
            } else {
                showTreePlacementError(result);
            }
            return !result.retry;
        });
    }

    // 投稿画面に、欄を動いたあとの値へ合わせさせる（document-form.js）。result の形は showTreePlacement() と同じ
    function syncPlacedFields(result) {
        document.dispatchEvent(new CustomEvent('evotree:placed', {detail: {
            id: result.id,
            from: result.from,
            to: result.to,
            parentTitle: result.parentTitle,
            path: treePathTo(result.to),
            menuindex: result.menuindex,
            isfolder: result.isfolder
        }}));
    }

    // 動いたあとのツリーと本文を新しくする。result の形は EvoDocumentUndo::placement()（document_undo.class.inc.php）。
    // inserted: 行の間に入れたとき true
    function showTreePlacement(result, inserted) {
        // 取り直さない・取り直しが間に合わないときも保存で古い場所へ戻らないように、投稿画面が先に欄を合わせる
        syncPlacedFields(result);
        syncPaneAfterChange([result.id, result.from, result.to]);
        refreshTreeInPlace({reveal: result.id, revealIn: result.to, inserted: inserted && result.from !== result.to});
    }

    // 本文がリソースの画面（概要・編集・子リソースの一覧）なら、そのリソースの ID。ほかの画面では null
    function shownDocumentId() {
        var params = new URL(window.location.href).searchParams;
        return ['3', '27', '120'].indexOf(params.get('a')) === -1 ? null : parseInt(params.get('id'), 10) || 0;
    }

    // 本文が、動いた・名前の変わったリソース（ids。親も含める）の画面なら新しくする。ほかの画面は触らない（書きかけの入力を残す）
    function syncPaneAfterChange(ids) {
        if (ids.indexOf(shownDocumentId()) === -1) {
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
        rows.openNodes().forEach(function (node) {
            var id = treeNodeId(node);
            var box = rows.boxOf(node);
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
        var arrived = opts.inserted ? rows.rowOf(document.getElementById('node' + opts.reveal)) : null;
        var shown = shownTreeRows(opts.revealIn || 0, !!arrived && !arrived.classList.contains('is-folder'));
        var shownParam = Object.keys(shown).map(function (id) {
            return id + ':' + shown[id];
        }).join('|');

        loadTreeRoot({}, function (selected) {
            // 中身を 1 回で差し替えるので、#treePane のスクロールの位置はそのまま残る
            Object.keys(shown).forEach(function (id) {
                var box = document.getElementById('c' + id);
                if (box) {
                    box.dataset.moreLoaded = '1';
                }
            });

            var label = selected ? document.querySelector(selected) : null;
            if (label) {
                rows.select(label);
            }
            if (opts.reveal) {
                // 続きの中にあって行が無ければ、「残り N 件を表示」の行を見せる
                var placed = document.querySelector('#node' + opts.reveal + ' > .tree-row');
                var row = placed || document.querySelector('#c' + (opts.revealIn || 0) + ' > .moreNode');
                if (row) {
                    rows.scrollTo(row);
                }
                if (placed) {
                    placed.classList.add('is-placed');
                    placed.addEventListener('animationend', function () {
                        placed.classList.remove('is-placed');
                    });
                }
            }
        }, {shown: shownParam, also: opts.revealIn});
    }

    EvoTreeDnd.bind(resourceTreeDragRules);

    // ---- 名前の変更 ----
    // F2・選んでいる行のクリック・右クリックの「名前を変更」で、行の名前を入力欄に替える（欄の動きは tree-rename.js）。変えるのは、ツリーに出ている名前の元の項目
    // （題名・メニュータイトル・エイリアス）。どの項目かと今の値は、始めるときにサーバーから取る（a=147。rename_document.processor.php）。
    // 行に出ている文字は、保存されている値と違うことがある（エイリアスの .html、全角・半角など）

    function startRename(node) {
        var row = rows.rowOf(node);
        if (!row || !treeConfig.canRename || treePlacing || tree.ca !== 'open' || document.querySelector('#treePane .tree-rename')) {
            return;
        }
        var id = treeNodeId(node);
        if (isPaneEditing(id)) {
            EvoDialog.alert(Evo.escapeHtml(treeConfig.text.renameUnsaved), '', null, {icon: 'warning'});
            return;
        }
        // 今の値を取るあいだも、ドラッグと次の名前の変更を始めない
        treePlacing = true;
        row.classList.add('is-busy');
        Evo.fetch('index.php?a=147&id=' + id).then(response => response.json()).catch(function (error) {
            console.error(error);
            return {ok: false, message: treeConfig.text.renameFailed, reload: true};
        }).then(function (target) {
            treePlacing = false;
            row.classList.remove('is-busy');
            if (!target.ok) {
                showTreePlacementError(target);
            } else if (row.isConnected) {
                openRenameInput(row, target);
            }
        });
    }

    function openRenameInput(row, target) {
        var editor = EvoTreeRename.start({
            label: rows.labelOf(row),
            name: target.label,
            value: target.value,
            commit: function (value) {
                var data = {op: 'save', id: target.id, field: target.field, value: value};
                return postTreePlacement('index.php?a=147', data, treeConfig.text.renameFailed, function (result) {
                    if (!result.ok) {
                        showTreePlacementError(result, () => editor.focus());
                        return false;
                    }
                    if (result.message) {
                        showRenamed(result);
                    }
                    return true;
                });
            },
            done: function (byKey) {
                // キーで閉じたら行へ戻す。欄の外を押したときは、押した所のフォーカスを奪わない
                if (byKey && row.isConnected) {
                    row.focus({preventScroll: true});
                }
            }
        });
    }

    function showRenamed(result) {
        // 取り直さないとき（応答を待つあいだに書き始めたなど）も、保存で前の名前へ戻らないように、投稿画面が先に欄を合わせる（document-form.js）
        document.dispatchEvent(new CustomEvent('evotree:renamed', {detail: {id: result.id, fields: result.fields}}));
        if (result.placement) {
            syncPlacedFields(result.placement);
        }
        syncPaneAfterChange([result.id, result.parent].concat(result.placement ? result.placement.from : []));
        refreshTreeInPlace({reveal: result.id, revealIn: result.parent});
        EvoNotice.show(result.message);
        if (result.warning) {
            EvoDialog.alert(result.warning.message, result.warning.title, null, {icon: 'warning'});
        }
    }

    // 名前の変更として扱うクリックか。本文で開いていて、選んでいる行をマウスで押したとき（ダブルクリックの 2 回目も含む。
    // 開き直しも、2 度目の開始もしないため）。Enter・Space（detail が 0）とゴミ箱の中のリソースは、開く動きのまま
    function isRenameClick(node, event) {
        return event.detail > 0 && treeConfig.canRename && tree.ca === 'open' && node.dataset.deleted !== '1'
            && rows.selectedRow() === rows.rowOf(node) && shownDocumentId() === treeNodeId(node);
    }

    // F2 で名前を変える行。フォーカスのある行、無ければ選んでいる行（本文で開いているリソース）
    function renameTargetNode() {
        var active = document.activeElement;
        var pane = document.getElementById('treePane');
        if (active && active !== document.body && !pane.contains(active)) {
            return null;
        }
        var row = active && active.matches('#treeRoot .tree-row') ? active : rows.selectedRow();
        return row && row.offsetHeight ? rows.nodeOf(row) : null;
    }

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'F2' || event.defaultPrevented || event.repeat
            || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || !document.getElementById('treePane')
            || document.querySelector('dialog[open], #evoShellModalOverlay:not(.hidden)')) {
            return;
        }
        var node = renameTargetNode();
        if (node) {
            event.preventDefault();
            startRename(node);
        }
    });
})();
