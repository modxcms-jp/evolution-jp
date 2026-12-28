// エレメントツリー（manager/frames/elements.php の #elementPane）の決まり。開閉・選択・キー操作は evo-tree.js が持つ。
// 行の HTML は manager/includes/controls/element_tree_view.class.php の ElementTreeView。
// 区画を出していないあいだは行を取らず、出したとき（evosidebar:shown）にまとめて取り直す。
(function () {
    'use strict';

    // 開いている行の鍵（ブラウザーごと）
    const OPEN_KEY = 'evo.shell.elementTreeOpen';

    // 画面ごと読み直したあとに出す知らせ
    const NOTICE_KEY = 'evo.shell.elementTreeNotice';

    let config = null;
    // 表示中の画面の URL。リダイレクトしない POST では、アドレスバーと違う
    let screenUrl = window.location.href;
    // 行を取り直す必要があるか（まだ取っていない・隠しているあいだに保存した）
    let stale = true;
    // 最後に見せたエレメントの鍵。同じものは、利用者が閉じたあとに開き直さない
    let revealed = null;
    // 行の要求の番号。後から始めた要求の応答だけを描く
    let requestId = 0;
    // メニューを開いた行
    let menuNode = null;
    // 操作の応答を待っているか
    let busy = false;
    // 本文に触れないようにしている Promise の数（lockPane()）
    let paneLocks = 0;

    const rows = window.EvoTree.create({
        pane: '#elementPane',
        bar: '.tree-toolbar',
        root: '#elementRoot',
        load: node => fetchRows({ type: node.dataset.id, opened: openKeys().join() }),
        loaded: selectCurrent,
        changed: saveOpen,
        activate: function (node, event) {
            if (isRenameClick(node, event)) {
                if (event.detail === 1) {
                    startRename(node);
                }
                return true;
            }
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
        current: currentKey,
        hasMenu: node => 'type' in node.dataset || canRenameCategory(node),
        menu: function (node, at) {
            menuNode = node;
            const type = node.dataset.type;
            const menu = window.EvoContextMenu.get('evoElementRowMenu-' + (type || 'category'));
            if (type) {
                window.EvoContextMenu.applyState(menu, config.menu[type].hide, { inactive: 'inactive' in node.dataset });
            }
            menu.querySelector('.cntxMnuTitle').textContent = nameOf(node) || '\u00a0';
            window.EvoContextMenu.open(menu, Object.assign({ rtl: config.rtl, opener: rows.rowOf(node) }, at));
        }
    });

    function nameOf(node) {
        return rows.rowOf(node).querySelector('.tree-node-title').textContent;
    }

    // カテゴリーの行の id。カテゴリーの行でなければ null
    function categoryIdOf(node) {
        const found = node.dataset.id.match(/:c(\d+)$/);
        return found && found[1];
    }

    // エレメントの行が入っているカテゴリーの id。カテゴリーが無ければ '0'
    function categoryOf(node) {
        return categoryIdOf(node.parentNode.closest('.tree-node')) || '0';
    }

    function canRenameCategory(node) {
        return config.renameCategory && categoryIdOf(node) !== null;
    }

    function fetchRows(data) {
        return window.Evo.post('index.php?a=1&f=element_nodes', data).then(function (response) {
            if (!response.ok) {
                throw new Error('element tree request failed: HTTP ' + response.status);
            }
            updateTrashButton(response.headers.get('X-Evo-Element-Trash'));
            return response.text();
        });
    }

    // 区画の見出しのゴミ箱のボタン。0 件なら薄くして、押せなくする
    function updateTrashButton(count) {
        const button = document.getElementById('elementTrash');
        if (!button || count === null) {
            return;
        }
        const filled = Number(count) > 0;
        const label = config.trash.label.replace('%d', count);
        button.className = (filled ? 'treeButton' : 'treeButtonDisabled') + ' sidebar-heading__menu';
        button.innerHTML = filled ? config.trash.icon : config.trash.iconEmpty;
        button.title = label;
        button.setAttribute('aria-label', label);
        button.setAttribute('aria-disabled', String(!filled));
        if (filled) {
            button.href = config.trash.url;
        } else {
            button.removeAttribute('href');
        }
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

    // 行を取り直す。開閉とスクロールの位置は残す。target: 上の行を開いて見せるエレメントの鍵（省くと、表示中の画面の行）。
    // focus: フォーカスがどこにも無ければ（知らせのボタンを押したあと）、target の行へ移す
    function refresh(target, focus) {
        const id = ++requestId;
        const opened = openKeys().join();
        const key = currentKey();
        const reveal = target || (key !== null && key !== revealed ? key : '');
        stale = false;
        fetchRows({ opened: opened, reveal: reveal }).then(function (html) {
            if (id !== requestId) {
                return;
            }
            if (openKeys().join() !== opened) {
                // 待つあいだに開閉された
                refresh(target, focus);
                return;
            }
            rows.setRows(html);
            follow(true);
            const node = target ? nodeOfKey(target) : null;
            if (node) {
                show(node);
                const active = document.activeElement;
                if (focus && (!active || active === document.body || active.closest('#evoNotice'))) {
                    rows.rowOf(node).focus({ preventScroll: true });
                }
            }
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

    // 上の行を開いて、見える所まで動かす
    function show(node) {
        for (let parent = node.parentNode.closest('.tree-node'); parent; parent = parent.parentNode.closest('.tree-node')) {
            if (!rows.isOpen(parent)) {
                rows.open(parent);
            }
        }
        saveOpen();
        rows.scrollTo(rows.rowOf(node));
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
        show(node);
    }

    // closed: ダイアログを閉じたら呼ぶ（省ける）
    function warn(message, closed, title) {
        window.EvoDialog.alert(window.Evo.escapeHtml(message), title || '', closed || null, { icon: 'warning' });
    }

    // 本文の入力か、待っている移動・保存の結果が、取り直すと失われるか
    function isPaneBusy() {
        return window.EvoShell.isPaneLoading() || window.EvoShell.isPaneDirty();
    }

    // 本文に書きかけがあって、このエレメントの操作を始められないか。開いている編集画面をあとで保存すると、ここでの変更が古い値に戻る。
    // 画面ごと読み直す操作（reload）では、どの画面の入力も消える
    function isHeldByPane(key, reload) {
        return (reload || currentKey() === key) && isPaneBusy();
    }

    // 操作の応答を読む。JSON でない応答（権限が無い、プラグインの exit など）は、できなかったものとして扱う
    function readResult(request) {
        return request.then(response => response.json()).catch(function (error) {
            console.error(error);
            return { ok: false, message: config.text.failed };
        });
    }

    // 知らせを出す。undo があれば「元に戻す」を付け、warning があればダイアログでも知らせる。
    // undo: {url, data, key: 戻すエレメントの鍵（応答の id で分かるときは省く）, reload: 画面ごと読み直すか}
    function announce(notice) {
        const action = notice.undo ? {
            label: config.text.undo,
            onPress: () => undoOperation(notice.type, notice.undo)
        } : null;
        window.EvoNotice.show(notice.message, { action: action });
        if (notice.warning) {
            warn(notice.warning, null, notice.title);
        }
    }

    // 管理画面ごと読み直したあとに知らせる。移っている途中の画面が使い切らないように、知らせはサーバーに積まない
    function keepNotice(notice) {
        sessionStorage.setItem(NOTICE_KEY, JSON.stringify(notice));
    }

    // 操作を送る
    function send(node, operation, data, reveal) {
        const { id: key, type } = node.dataset;
        const row = rows.rowOf(node);
        const operations = config.menu[type].operations;
        const removes = operation === operations.delete;
        const undoMove = operation === operations.category
            ? { url: operation.url, data: { 'batch[]': key.split(':')[1], to_category: categoryOf(node) }, key: key, reload: operation.reload }
            : null;
        busy = true;
        row.classList.add('is-busy');
        const done = readResult(window.Evo.post(operation.url, data));
        // 消す画面に書き始めると、応答のあとに移るときに失われる
        if (removes && currentKey() === key) {
            lockPane(done);
        }
        done.then(function (result) {
            busy = false;
            row.classList.remove('is-busy');
            if (result.confirm) {
                window.EvoDialog.confirm(window.Evo.escapeHtml(result.message), operation.title, function (ok) {
                    if (ok) {
                        send(node, operation, Object.assign({ force: 1 }, data), reveal);
                    }
                });
                return;
            }
            if (!result.ok) {
                // 開いているあいだに行を置き換えると、閉じたときにフォーカスが戻る行が無くなる
                warn(result.message, () => refresh());
                return;
            }
            // 移す・増やす操作では、その行を見せる
            refresh(reveal ? (result.id ? type + ':' + result.id : key) : undefined);
            const undo = result.undo ? { url: result.undo, data: {}, reload: operation.reload } : undoMove;
            const notice = { type: type, message: result.message, undo: undo };
            if (result.reload) {
                keepNotice(notice);
            } else {
                announce(notice);
            }
            if (removes) {
                leaveDeleted(type, key, result.reload);
            } else if (result.reload) {
                window.EvoShell.reloadAll();
            } else {
                refreshPane(type, key);
            }
        });
    }

    // 本文が消したエレメントの画面なら、その種類の一覧へ移る。移っている途中なら、届いた画面を見て決める
    function leaveDeleted(type, key, reload) {
        if (window.EvoShell.isPaneLoading()) {
            document.addEventListener('evoshell:load', () => leaveDeleted(type, key, reload), { once: true });
        } else if (currentKey() === key) {
            const url = nodeOfKey(type).dataset.url;
            if (reload) {
                window.location.assign(url);
            } else {
                window.EvoShell.navigate(url);
            }
        } else if (reload) {
            window.EvoShell.reloadAll();
        } else {
            refreshPane(type, key);
        }
    }

    // 知らせの「元に戻す」（削除・カテゴリーの変更）。送らなかったときは false（知らせを残す）
    function undoOperation(type, undo) {
        if (busy) {
            return false;
        }
        if (isHeldByPane(undo.key, undo.reload)) {
            warn(config.text.unsaved);
            return false;
        }
        busy = true;
        return readResult(window.Evo.post(undo.url, undo.data)).then(function (result) {
            busy = false;
            if (!result.ok) {
                warn(result.message, () => refresh(), result.title);
                return true;
            }
            const key = undo.key || type + ':' + result.id;
            const notice = { type: type, message: result.message, warning: result.warning, title: result.title };
            if (result.reload) {
                keepNotice(Object.assign({ reveal: key }, notice));
                window.EvoShell.reloadAll();
            } else {
                refresh(key, true);
                announce(notice);
                refreshPane(type, key);
            }
            return true;
        });
    }

    // 本文が、このエレメントの編集・この種類の一覧・カテゴリーの一覧・ゴミ箱なら、新しくする。入力中・移動や保存の応答待ちなら触らない
    function refreshPane(type, key) {
        const action = Number(new URL(screenUrl, window.location.href).searchParams.get('a'));
        if (([key, type].includes(currentKey()) || action === config.screens[0] || action === config.trash.screen) && !isPaneBusy()) {
            window.EvoShell.reloadPane();
        }
    }

    // ---- 名前の変更 ----
    // F2・選んでいる行のクリック・メニューの「名前を変更」で、行の名前を入力欄に替える。カテゴリーの行は F2 とメニューだけ（欄の動きは tree-rename.js）。
    // 変えられるかと今の名前は、始めるときにサーバーで確かめる（a=148。rename_element.processor.php）

    // 名前の変更として扱うクリックか。本文で編集画面を開いていて、選んでいる行をマウスで押したとき（ダブルクリックの 2 回目も含む。
    // 開き直しも、2 度目の開始もしないため）。Enter・Space（detail が 0）は、開く動きのまま
    function isRenameClick(node, event) {
        return event.detail > 0 && config.savable.includes(node.dataset.type)
            && rows.selectedRow() === rows.rowOf(node) && currentKey() === node.dataset.id;
    }

    // 名前を変えると、本文に出ている編集画面の中身も古くなるか（そのエレメントの画面と、呼び出しのタグが書き換わる本文の画面）
    function isPaneAffected(type, key) {
        const action = Number(new URL(screenUrl, window.location.href).searchParams.get('a'));
        return currentKey() === key || (config.tagTypes.includes(type) && config.tagScreens.includes(action));
    }

    function startRename(node) {
        const { id: key, type } = node.dataset;
        const row = rows.rowOf(node);
        if (canRenameCategory(node)) {
            startCategoryRename(node);
            return;
        }
        if (busy || !config.savable.includes(type) || document.querySelector('#elementPane .tree-rename')) {
            return;
        }
        // 書きかけの画面をあとで保存すると、名前や呼び出しのタグが古い値に戻る
        if (isPaneAffected(type, key) && isPaneBusy()) {
            warn(config.text.unsaved);
            return;
        }
        busy = true;
        row.classList.add('is-busy');
        const query = '&type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(key.split(':')[1]);
        readResult(window.Evo.fetch('index.php?a=148' + query)).then(function (target) {
            busy = false;
            row.classList.remove('is-busy');
            if (!target.ok) {
                warn(target.message, () => refresh());
            } else if (row.isConnected) {
                openRenameInput(node, target.value);
            }
        });
    }

    // カテゴリーの名前の変更（a=502）。カテゴリーは全種類で共通なので、ほかの種類の行の名前も変わる
    function startCategoryRename(node) {
        const row = rows.rowOf(node);
        if (busy || document.querySelector('#elementPane .tree-rename')) {
            return;
        }
        const editor = window.EvoTreeRename.start({
            label: rows.labelOf(row),
            name: config.text.name,
            value: nameOf(node),
            commit: function (value) {
                busy = true;
                const done = readResult(window.Evo.post('index.php?a=502&format=json', { id: categoryIdOf(node), category: value })).then(function (result) {
                    busy = false;
                    if (!result.ok) {
                        warn(result.message, () => editor.focus());
                        return false;
                    }
                    refresh();
                    window.EvoNotice.show(result.message);
                    refreshCategoryPane();
                    return true;
                });
                window.EvoShell.holdSubmit(done);
                return done;
            },
            done: function (byKey) {
                if (byKey && row.isConnected) {
                    row.focus({ preventScroll: true });
                }
            }
        });
    }

    // 本文が、カテゴリーの名前の出る画面（エレメントの一覧・編集、カテゴリーの一覧）なら、新しくする。入力中なら触らない
    function refreshCategoryPane() {
        if (window.EvoShell.isPaneLoading()) {
            document.addEventListener('evoshell:load', refreshCategoryPane, { once: true });
            return;
        }
        const action = Number(new URL(screenUrl, window.location.href).searchParams.get('a'));
        if ((currentKey() !== null || action === config.screens[0]) && !window.EvoShell.isPaneDirty()) {
            window.EvoShell.reloadPane();
        }
    }

    function openRenameInput(node, name) {
        const { id: key, type } = node.dataset;
        const row = rows.rowOf(node);
        const editor = window.EvoTreeRename.start({
            label: rows.labelOf(row),
            name: config.text.name,
            value: name,
            commit: function (value) {
                // 始めるときの応答を待つあいだに、本文を書き始めていることがある。移っている途中の画面は、届いてから取り直す
                if (isPaneAffected(type, key) && window.EvoShell.isPaneDirty()) {
                    warn(config.text.unsaved, () => editor.focus());
                    return Promise.resolve(false);
                }
                busy = true;
                const data = { op: 'save', type: type, id: key.split(':')[1], value: value };
                const done = readResult(window.Evo.post('index.php?a=148', data)).then(function (result) {
                    busy = false;
                    if (!result.ok) {
                        warn(result.message, () => editor.focus());
                        return false;
                    }
                    if (result.message) {
                        refresh(key);
                        window.EvoNotice.show(result.message);
                        refreshRenamedPane(type, key);
                    }
                    return true;
                });
                window.EvoShell.holdSubmit(done);
                lockPane(done);
                return done;
            },
            done: function (byKey) {
                // キーで閉じたら行へ戻す。欄の外を押したときは、押した所のフォーカスを奪わない
                if (byKey && row.isConnected) {
                    row.focus({ preventScroll: true });
                }
            }
        });
    }

    // promise が終わる（失敗も含む）まで、本文に入力できないようにする。
    // 名前を変えているあいだに書き始めた画面をあとで保存すると、名前や呼び出しのタグが古い値に戻る
    function lockPane(promise) {
        const pane = document.getElementById('mainPane');
        const unlock = function () {
            paneLocks--;
            pane.inert = paneLocks > 0;
        };
        paneLocks++;
        pane.inert = true;
        promise.then(unlock, unlock);
    }

    // 欄の外（ほかの行など）を押して確定すると、移った先が書き換える前の本文を読んでいることがあるので、届くのを待って取り直す
    function refreshRenamedPane(type, key) {
        if (window.EvoShell.isPaneLoading()) {
            document.addEventListener('evoshell:load', () => refreshRenamedPane(type, key), { once: true });
        } else if (isPaneAffected(type, key) && !window.EvoShell.isPaneDirty()) {
            lockPane(window.EvoShell.reloadPane());
        } else {
            refreshPane(type, key);
        }
    }

    // ---- ドラッグでのカテゴリーの変更 ----
    // エレメントの行を、同じ種類の中の別のカテゴリーへ落とす。動きは tree-dnd.js、サーバーはメニューの「カテゴリーを変更」と同じ a=144

    // 行の上に落とすと入る先の行（カテゴリーか、カテゴリーを外す種類の行）。別の種類なら null
    function dropNodeOf(from, row) {
        const node = row && rows.nodeOf(row);
        if (!node || node.dataset.id.split(':')[0] !== from.dataset.type) {
            return null;
        }
        return 'type' in node.dataset ? node.parentNode.closest('.tree-node') : node;
    }

    window.EvoTreeDnd.bind({
        pane: '#elementPane',
        bar: '.tree-toolbar',
        row: '#elementRoot .tree-row',
        type: 'application/x-evo-element',
        value: row => rows.nodeOf(row).dataset.id,
        canDrag: function (row) {
            return !busy && !row.querySelector('.tree-rename') && config.savable.includes(rows.nodeOf(row).dataset.type);
        },
        target: function (dragged, row) {
            const from = rows.nodeOf(dragged);
            const node = dropNodeOf(from, row);
            const category = node && (categoryIdOf(node) || '0');
            return node && category !== categoryOf(from) ? { row: rows.rowOf(node), place: 'into', category: category } : null;
        },
        canOpen: row => rows.canOpen(rows.nodeOf(row)),
        open: row => rows.open(rows.nodeOf(row)),
        drop: function (dragged, target) {
            const node = rows.nodeOf(dragged);
            const operation = config.menu[node.dataset.type].operations.category;
            if (isHeldByPane(node.dataset.id, operation.reload)) {
                warn(config.text.unsaved);
                return;
            }
            send(node, operation, { 'batch[]': node.dataset.id.split(':')[1], to_category: target.category }, true);
        }
    });

    function chooseCategory(node, operation) {
        const parent = categoryOf(node);
        window.Evo.fetch('index.php?a=1&f=element_categories').then(response => response.json()).then(function (choices) {
            const fields = [
                { name: 'category', label: config.text.category, type: 'select', options: choices, value: parent },
                { name: 'created', label: config.text.newCategory, maxLength: config.categoryMaxLength }
            ];
            window.EvoDialog.form(window.Evo.escapeHtml(nameOf(node)), fields, operation.title, function (values) {
                if (values && (values.category !== parent || values.created.trim() !== '')) {
                    send(node, operation, { 'batch[]': node.dataset.id.split(':')[1], to_category: values.category, new_category: values.created }, true);
                }
            });
        }).catch(function (error) {
            console.error(error);
            warn(config.text.failed);
        });
    }

    // 行のメニューの項目（ContextMenu::addItems() が onclick から呼ぶ）。name は edit・rename・duplicate・操作の名前
    function runMenu(name) {
        const node = menuNode;
        if (name === 'edit') {
            window.EvoShell.navigate(node.dataset.url);
            return;
        }
        if (busy) {
            return;
        }
        if (name === 'rename') {
            startRename(node);
            return;
        }
        const operation = config.menu[node.dataset.type].operations[name];
        if (name !== 'duplicate' && isHeldByPane(node.dataset.id, operation.reload)) {
            warn(config.text.unsaved);
            return;
        }
        if (name === 'category') {
            chooseCategory(node, operation);
            return;
        }
        const message = operation.confirm.split('{name}').join(window.Evo.escapeHtml(nameOf(node)));
        const id = node.dataset.id.split(':')[1];
        window.EvoDialog.confirm(message, operation.title, function (ok) {
            if (ok && name === 'duplicate') {
                send(node, { url: operation.url + '&id=' + id }, {}, true);
            } else if (ok) {
                send(node, operation, { 'batch[]': id }, false);
            }
        });
    }

    window.EvoTreeRename.bindKey({ pane: '#elementPane', rows: rows, start: startRename });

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
        if (config && Object.values(config.edit).concat(Object.values(config.list), config.screens, config.trash.screen).includes(action)) {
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
            const notice = JSON.parse(sessionStorage.getItem(NOTICE_KEY));
            if (notice !== null) {
                sessionStorage.removeItem(NOTICE_KEY);
                window.Evo.ready(function () {
                    announce(notice);
                    if (notice.reveal) {
                        refresh(notice.reveal);
                    }
                });
            }
        },
        menu: runMenu
    };
})();
