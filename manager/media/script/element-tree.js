// エレメントツリー（manager/frames/elements.php の #elementPane）の決まり。開閉・選択・キー操作は evo-tree.js が持つ。
// 行の HTML は manager/includes/controls/element_tree_view.class.php の ElementTreeView。
// 区画を出していないあいだは行を取らず、出したとき（evosidebar:shown）にまとめて取り直す。
(function () {
    'use strict';

    // 開いている行の鍵（ブラウザーごと）
    const OPEN_KEY = 'evo.shell.elementTreeOpen';

    let config = null;
    // 表示中の画面の URL。リダイレクトしない POST では、アドレスバーと違う
    let screenUrl = window.location.href;
    // 行を取り直す必要があるか（まだ取っていない・隠しているあいだに保存した）
    let stale = true;
    // 最後に見せたエレメントの鍵。同じものは、利用者が閉じたあとに開き直さない
    let revealed = null;
    // 行の要求の番号。後から始めた要求の応答だけを描く
    let requestId = 0;

    const rows = window.EvoTree.create({
        pane: '#elementPane',
        bar: '.tree-toolbar',
        root: '#elementRoot',
        load: node => fetchRows({ type: node.dataset.id, opened: openKeys().join() }),
        loaded: selectCurrent,
        changed: saveOpen,
        activate: function (node) {
            if (node.dataset.url) {
                window.EvoShell.navigate(node.dataset.url);
                return true;
            }
            // カテゴリーには画面が無いので開閉だけをし、開いている画面の行を選んだままにする
            if (rows.isOpen(node)) {
                rows.close([node]);
            } else {
                rows.open(node);
            }
            return false;
        },
        current: currentKey
    });

    function fetchRows(data) {
        return window.Evo.post('index.php?a=1&f=element_nodes', data).then(function (response) {
            if (!response.ok) {
                throw new Error('element tree request failed: HTTP ' + response.status);
            }
            return response.text();
        });
    }

    function openKeys() {
        try {
            return JSON.parse(localStorage.getItem(OPEN_KEY)) || [];
        } catch (e) {
            return [];
        }
    }

    // 閉じた種類の中のカテゴリーは、まだ行が無いことがある。画面にある行の分だけを書き換え、ほかの鍵は残す
    function saveOpen() {
        const drawn = Array.from(document.querySelectorAll('#elementRoot .tree-node'), node => node.dataset.id);
        const keys = openKeys().filter(key => !drawn.includes(key)).concat(rows.openNodes().map(node => node.dataset.id));
        try {
            localStorage.setItem(OPEN_KEY, JSON.stringify(keys));
        } catch (e) {
            // 覚えられなくても、今の画面では開閉できる
        }
    }

    // 本文に出ている画面の行の鍵。編集の画面はエレメント、一覧の画面は種類
    function currentKey() {
        const params = new URL(screenUrl, window.location.href).searchParams;
        const action = Number(params.get('a'));
        const find = screens => Object.keys(screens).find(type => screens[type] === action);
        const edited = find(config.edit);
        return edited ? edited + ':' + params.get('id') : find(config.list) || null;
    }

    function nodeOfKey(key) {
        return document.querySelector('#elementRoot [data-id="' + CSS.escape(key) + '"]');
    }

    function isShown() {
        const pane = document.getElementById('elementPane');
        return !!config && !pane.hidden;
    }

    // 行を取り直す。開閉とスクロールの位置は残す
    function refresh() {
        const id = ++requestId;
        const opened = openKeys().join();
        const key = currentKey();
        const reveal = key !== null && key !== revealed;
        stale = false;
        fetchRows({ opened: opened, reveal: reveal ? key : '' }).then(function (html) {
            if (id !== requestId) {
                return;
            }
            if (openKeys().join() !== opened) {
                // 待つあいだに開閉された
                refresh();
                return;
            }
            rows.setRows(html);
            follow(true);
        }).catch(function (error) {
            stale = true;
            console.error(error);
        });
    }

    // 表示中の画面の行だけを、選んだ見た目にする。行が無ければ null
    function selectCurrent() {
        const key = currentKey();
        const node = key === null ? null : nodeOfKey(key);
        if (node) {
            rows.select(rows.labelOf(rows.rowOf(node)));
        } else {
            document.querySelectorAll('#elementRoot .treeNodeSelected').forEach(el => el.classList.replace('treeNodeSelected', 'treeNode'));
        }
        return node;
    }

    // 表示中の画面の行を選ぶ。初めて見せる行なら、上の行を開いて見える所まで動かす。fresh: 取り直した直後
    function follow(fresh) {
        const key = currentKey();
        rows.markCurrent();
        const node = selectCurrent();
        if (key === null) {
            revealed = null;
            return;
        }
        if (!node) {
            // 閉じている種類の中など、まだ取っていない行
            if (!fresh && key !== revealed) {
                refresh();
            }
            return;
        }
        if (key === revealed) {
            return;
        }
        revealed = key;
        for (let parent = node.parentNode.closest('.tree-node'); parent; parent = parent.parentNode.closest('.tree-node')) {
            if (!rows.isOpen(parent)) {
                rows.open(parent);
            }
        }
        saveOpen();
        rows.scrollTo(rows.rowOf(node));
    }

    function update() {
        if (!isShown()) {
            return;
        }
        if (stale) {
            refresh();
        } else {
            follow(false);
        }
    }

    document.addEventListener('evosidebar:shown', update);

    // エレメントの画面で保存・削除などをしたら、取り直す（隠しているあいだは、出したときに）
    document.addEventListener('evoshell:posted', function (e) {
        const action = Number(new URL(e.detail.screenUrl, window.location.href).searchParams.get('a'));
        if (config && Object.values(config.edit).concat(Object.values(config.list), config.screens).includes(action)) {
            stale = true;
            if (isShown()) {
                refresh();
            }
        }
    });

    document.addEventListener('evoshell:load', function (e) {
        const detail = e.detail || {};
        screenUrl = detail.screenUrl || detail.url || window.location.href;
        update();
    });

    document.addEventListener('click', function (e) {
        if (window.Evo.closest(e, '#elementRefresh')) {
            refresh();
        }
    });

    window.EvoElementTree = {
        // 区画を描いたときに、elements.php が呼ぶ
        init: function () {
            config = JSON.parse(document.getElementById('elementPane').dataset.treeConfig);
            rows.bind();
        }
    };
})();
