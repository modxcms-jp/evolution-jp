// 右ペインのファイル/フォルダグリッド。一覧描画・選択(クリック/Ctrl/Shift/矩形選択)・
// D&D移動のドラッグソース/ドロップ先バインドを担う。

import { escapeHtml, formatSize, formatDate, joinPath, folderIcon, fileIcon, ICON_RENAME, ICON_DELETE } from './utils.js';
import { t } from './i18n.js';
import { bindMoveDropTarget, bindFileDragSource } from './dnd.js';
import { apiUrl, loadFailureMessage } from './api.js';
import { createMarquee } from './marquee.js';

/**
 * @param {object} ctx
 * @param {HTMLElement} ctx.gridEl
 * @param {HTMLElement} ctx.dropzoneEl - 矩形選択を受け付ける領域(gridElの親)
 * @param {HTMLElement} ctx.selectionCountEl
 * @param {object} ctx.state
 * @param {{pick: Function, extendTo: Function, add: Function, replace: Function}} ctx.selection - 選択の操作(js/selection.js)。選択を書き換えるのは、そこだけ
 * @param {object} ctx.config
 * @param {(path: string) => void} ctx.onNavigate - フォルダへ移動(joinPath済みのpathを渡す)
 * @param {Array<{kind: string, label: string, icon: string}>} ctx.itemActions - ファイルの行に並べる操作(入口ごとの内訳は filebrowser.js が決める。ここでは入口を判定しない)
 * @param {(kind: string, name: string) => void} ctx.runItemAction
 * @param {(name: string) => void} ctx.openFile - ダブルクリックで開く(入口の behaviors.openFile が決める)
 * @param {(name: string) => void} ctx.renameEntry
 * @param {(name: string, isFolder: boolean) => void} ctx.deleteEntry
 * @param {(dest: string, names: string[], sourceFolder: string) => void} ctx.onDropMove
 * @param {(count: number) => void} ctx.onSelectionChange - 選択バーを更新するたびに、選択の件数を通知する
 * @param {(name: string) => boolean} ctx.isCut - 切り取り中のファイルか(一覧で薄く表示する)
 * @param {(key: string) => void} ctx.onSort - 一覧表示の見出しを押したとき
 */
export function createGrid(ctx) {
    var gridEl = ctx.gridEl;
    var state = ctx.state;

    function itemActionsHtml(isFolder) {
        var extra = isFolder ? '' : ctx.itemActions.map(function (a) {
            return '  <button type="button" class="evo-fb-icon-btn" data-role="action-' + escapeHtml(a.kind) + '" title="' + escapeHtml(a.label) + '">' + a.icon + '</button>';
        }).join('');
        return '' +
            '<span class="evo-fb-item-actions">' +
            extra +
            (ctx.config.canModify ? modifyActionsHtml() : '') +
            '</span>';
    }

    function modifyActionsHtml() {
        return '' +
            '  <button type="button" class="evo-fb-icon-btn" data-role="rename" title="' + escapeHtml(t('fb_rename')) + '">' + ICON_RENAME + '</button>' +
            '  <button type="button" class="evo-fb-icon-btn evo-fb-icon-danger" data-role="delete" title="' + escapeHtml(t('delete')) + '">' + ICON_DELETE + '</button>';
    }

    var LIST_COLUMNS = [
        { key: 'name', label: 'fb_col_name' },
        { key: 'mtime', label: 'fb_col_mtime' },
        { key: 'type', label: 'fb_col_type' },
        { key: 'size', label: 'fb_col_size' }
    ];

    function extensionOf(name) {
        var dot = name.lastIndexOf('.');
        return dot > 0 ? name.slice(dot + 1).toLowerCase() : '';
    }

    function typeLabel(entry, isFolder) {
        if (isFolder) {
            return t('fb_type_folder');
        }
        var ext = extensionOf(entry.name);
        return ext ? t('fb_type_file', ext.toUpperCase()) : t('fb_type_file_noext');
    }

    function listMetaHtml(entry, isFolder) {
        if (state.view !== 'list') {
            return '';
        }
        return '<span class="evo-fb-meta">' +
            '<span class="evo-fb-meta-date">' + (entry.mtime ? formatDate(entry.mtime) : '') + '</span>' +
            '<span class="evo-fb-meta-type">' + escapeHtml(typeLabel(entry, isFolder)) + '</span>' +
            '<span class="evo-fb-meta-size">' + (isFolder ? '' : formatSize(entry.size)) + '</span>' +
            '</span>';
    }

    function listHeadHtml() {
        return '<div class="evo-fb-list-head" role="row">' + LIST_COLUMNS.map(function (col) {
            var active = state.sortKey === col.key;
            var ariaSort = active ? (state.sortDir === 'asc' ? 'ascending' : 'descending') : 'none';
            var arrow = active ? (state.sortDir === 'asc' ? ' ▲' : ' ▼') : '';
            return '<button type="button" class="evo-fb-list-col evo-fb-list-col-' + col.key + (active ? ' is-active' : '') + '"' +
                ' data-sort="' + col.key + '" role="columnheader" aria-sort="' + ariaSort + '">' +
                escapeHtml(t(col.label)) + '<span class="evo-fb-list-sort" aria-hidden="true">' + arrow + '</span></button>';
        }).join('') + '</div>';
    }

    function folderItemHtml(folder) {
        return '' +
            '<div class="evo-fb-item evo-fb-item-folder" data-name="' + escapeHtml(folder.name) + '" data-kind="folder">' +
            '  <button type="button" class="evo-fb-item-main">' +
            '    <span class="evo-fb-thumb evo-fb-thumb-folder" aria-hidden="true">' + folderIcon(40) + '</span>' +
            '    <span class="evo-fb-name">' + escapeHtml(folder.name) + '</span>' +
            listMetaHtml(folder, true) +
            '  </button>' +
            itemActionsHtml(true) +
            '</div>';
    }

    function thumbSrc(file) {
        if (file.thumb === 'api') {
            return apiUrl(ctx.config, { action: 'thumb', folder: state.folder, file: file.name, v: file.mtime + '-' + ctx.config.thumbVersion });
        }
        return file.thumb;
    }

    // サムネイルを読めなかった(404・500 など)ときは、壊れた画像の印ではなくアイコンにする。
    // img の error はバブリングしないので capture で受ける。gridEl はこの画面のもので、一覧を描き直しても残る
    gridEl.addEventListener('error', function (e) {
        var img = e.target;
        if (!img || img.tagName !== 'IMG' || !img.classList.contains('evo-fb-thumb-img')) {
            return;
        }
        img.parentNode.innerHTML = fileIcon(40);
    }, true);

    function fileItemHtml(file) {
        var src = thumbSrc(file);
        var thumb = src
            ? '<img class="evo-fb-thumb-img" src="' + escapeHtml(src) + '" alt="" loading="lazy">'
            : fileIcon(40);
        var meta = listMetaHtml(file, false);
        var formatBadge = '';
        var nameDescription = '';
        if (file.contentFormat) {
            var ext = (file.name.split('.').pop() || '').toUpperCase();
            var formatTitle = escapeHtml(t('fb_content_format_title', ext, String(file.contentFormat).toUpperCase()));
            formatBadge = '<span class="evo-fb-format-badge" role="img" title="' + formatTitle + '" aria-label="' + formatTitle + '">!</span>';
            // サムネイルのボタンの名前は、中の印の名前を読み上げに出さない(aria-label が勝つ)。Tab が止まる名前のボタンに注意を足す
            nameDescription = ' aria-description="' + formatTitle + '"';
        }

        return '' +
            '<div class="evo-fb-item evo-fb-item-file' + (state.selection.has(file.name) ? ' is-checked' : '') + (ctx.isCut(file.name) ? ' is-cut' : '') + '" draggable="' + (ctx.config.canModify ? 'true' : 'false') + '" data-name="' + escapeHtml(file.name) + '" data-kind="file">' +
            '  <button type="button" class="evo-fb-item-thumb-btn" data-role="thumb" tabindex="-1" aria-label="' + escapeHtml(file.name) + '">' +
            '    <span class="evo-fb-thumb-wrap">' +
            '      <span class="evo-fb-thumb" aria-hidden="true">' + thumb + '</span>' +
            formatBadge +
            '    </span>' +
            '  </button>' +
            '  <button type="button" class="evo-fb-item-name-btn" data-role="name"' + nameDescription + '>' +
            '    <span class="evo-fb-name">' + escapeHtml(file.name) + '</span>' +
            meta +
            '  </button>' +
            itemActionsHtml(false) +
            '</div>';
    }

    // 一覧に描かれているファイルの名前を、並びの順に返す(範囲選択と Ctrl+A が使う)
    function fileNames() {
        return Array.prototype.map.call(
            gridEl.querySelectorAll('.evo-fb-item-file'),
            function (el) { return el.getAttribute('data-name'); }
        );
    }

    // --- インライン名前変更(エクスプローラの「選択済みをもう一度クリック」相当) ---

    var pendingRenameTimer = null;

    function cancelPendingRename() {
        if (pendingRenameTimer) {
            clearTimeout(pendingRenameTimer);
            pendingRenameTimer = null;
        }
    }

    function schedulePendingRename(item, name) {
        pendingRenameTimer = setTimeout(function () {
            pendingRenameTimer = null;
            startInlineRename(item, name);
        }, 450);
    }

    function startInlineRename(item, name) {
        var nameEl = item.querySelector('.evo-fb-name');
        if (!nameEl || item.querySelector('.evo-fb-rename-input')) {
            return;
        }

        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'evo-fb-rename-input';
        input.value = name;
        nameEl.replaceWith(input);
        input.focus();

        var dot = name.lastIndexOf('.');
        if (dot > 0) {
            input.setSelectionRange(0, dot);
        } else {
            input.select();
        }

        var settled = false;
        function restoreLabel() {
            var span = document.createElement('span');
            span.className = 'evo-fb-name';
            span.textContent = name;
            input.replaceWith(span);
        }
        function settle() {
            if (settled) {
                return;
            }
            settled = true;
            var newName = input.value.trim();
            if (newName && newName !== name) {
                ctx.renameInline(name, newName);
            } else {
                restoreLabel();
            }
        }
        input.addEventListener('click', function (e) {
            e.stopPropagation();
        });
        input.addEventListener('keydown', function (e) {
            e.stopPropagation();
            // 変換中の Enter・Escape は、変換の確定・取り消しに使われる
            // Safari は変換の確定後に isComposing=false・keyCode=229 の Enter を送る
            if (e.isComposing || e.keyCode === 229) {
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                settle();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                settled = true;
                restoreLabel();
            }
        });
        input.addEventListener('blur', settle);
    }

    // 名前で一覧のファイルを探して、その場の入力を始める。一覧に描かれていなければ false
    function startRename(name) {
        // 入力中にもう一度始めると、blur で送った直後に古い名前で 2 回目が始まるので、何もしない
        if (gridEl.querySelector('.evo-fb-rename-input')) {
            return true;
        }
        var item = Array.from(gridEl.querySelectorAll('.evo-fb-item-file')).find(function (el) {
            return el.getAttribute('data-name') === name;
        });
        if (!item) {
            return false;
        }
        cancelPendingRename();
        startInlineRename(item, name);
        return true;
    }

    // --- キーボードで項目を移る・ファイルを選ぶ ---
    // 受けるキーと、キーごとの意味(移る向き)は filebrowser.js の KEY_BINDINGS に書く。ここはキーの名前を知らない

    function listItems() {
        return Array.prototype.slice.call(gridEl.querySelectorAll('.evo-fb-item'));
    }

    // target(フォーカスのある要素)が一覧のどこにあるか。一覧の外(見出しの行・ツリー・ツールバー・選択の帯)は null。
    // 一覧そのもの(dropzone)は { item: null }。項目の中は { item, kind, name, primary }:
    //   kind は 'file'・'folder'、primary は項目の主のボタン(ファイルの名前・サムネイル、フォルダのボタン)の中か(行の操作のアイコンは false)
    function locate(target) {
        if (target === ctx.dropzoneEl) {
            return { item: null };
        }
        var item = target.closest && target.closest('.evo-fb-item');
        if (!item || !gridEl.contains(item)) {
            return null;
        }
        return {
            item: item,
            kind: item.getAttribute('data-kind'),
            name: item.getAttribute('data-name'),
            primary: !!target.closest('[data-role="name"], [data-role="thumb"], .evo-fb-item-main')
        };
    }

    // 項目へフォーカスを置く(フォルダはそのボタン、ファイルは名前のボタン)。すでにその項目の中にあれば動かさない
    function focusItem(item) {
        if (!item.contains(document.activeElement)) {
            var button = item.querySelector(item.getAttribute('data-kind') === 'folder' ? '.evo-fb-item-main' : '[data-role="name"]');
            button.focus({ preventScroll: true });
        }
    }

    // 移り先の項目の番号。dir は prev・next(並びの前後)、above・below(アイコン表示の上下の行)。端では動かない(折り返さない)
    function nextIndex(items, index, dir) {
        var last = items.length - 1;
        if (dir === 'prev') {
            return Math.max(index - 1, 0);
        }
        if (dir === 'next') {
            return Math.min(index + 1, last);
        }
        // アイコン表示の列の数は、先頭の項目と同じ高さに並んでいる項目の数
        var cols = items.filter(function (el) { return el.offsetTop === items[0].offsetTop; }).length;
        if (dir === 'above') {
            return index - cols >= 0 ? index - cols : index;
        }
        if (index + cols <= last) {
            return index + cols;
        }
        // 下の行が途中までしかなく真下に項目が無いときは最後の項目へ。下の行が無ければ動かない
        return Math.floor(index / cols) < Math.floor(last / cols) ? last : index;
    }

    // 一覧の入れ物の中だけをスクロールして、項目を見せる(scrollIntoView はモーダルの外の画面まで動かすことがあるので使わない)。
    // リスト表示は、上に貼り付く見出しの行に隠れないようにする
    function revealItem(item) {
        var box = ctx.dropzoneEl.getBoundingClientRect();
        var rect = item.getBoundingClientRect();
        var head = gridEl.querySelector('.evo-fb-list-head');
        var topEdge = head ? Math.max(box.top, head.getBoundingClientRect().bottom) : box.top;
        if (item.offsetTop === gridEl.querySelector('.evo-fb-item').offsetTop) {
            // 先頭の行へ移ったときは、一番上まで戻す(見出しの行や上の余白まで見せる)
            ctx.dropzoneEl.scrollTop = 0;
        } else if (rect.top < topEdge) {
            ctx.dropzoneEl.scrollTop -= topEdge - rect.top;
        } else if (rect.bottom > box.bottom) {
            ctx.dropzoneEl.scrollTop += rect.bottom - box.bottom;
        }
    }

    // target から dir の向きの項目へカーソル(フォーカス)を移す。一覧そのものにフォーカスがあるときは、向きによらず、選んでいる最初の項目(無ければ先頭の項目)へ。
    // mode は選択(印)の扱い:
    //   'focus'  選択を変えない
    //   'mark'   通った項目(移る前の項目と移った先)を選択に足す。フォルダは選択に入らない
    function moveFocus(target, dir, mode) {
        var from = locate(target);
        var items = listItems();
        if (!from || items.length === 0) {
            return;
        }
        // 名前の変更の待ちが残っていると、移った後に前の項目で名前の変更が始まってフォーカスを取られる
        cancelPendingRename();
        var dest = from.item
            ? items[nextIndex(items, items.indexOf(from.item), dir)]
            : gridEl.querySelector('.evo-fb-item.is-checked') || items[0];
        if (mode === 'mark') {
            var passed = [from.item, dest].filter(function (item) {
                return item && item.getAttribute('data-kind') === 'file';
            }).map(function (item) { return item.getAttribute('data-name'); });
            if (passed.length > 0) {
                ctx.selection.add(passed);
            }
        }
        focusItem(dest);
        revealItem(dest);
    }

    // キーでファイルを選ぶ。toggle が真なら選択に足す・外す(Ctrl+クリックと同じ)、偽ならそのファイルだけにする(クリックと同じ)
    function pickFile(name, toggle) {
        cancelPendingRename();
        ctx.selection.pick(name, { toggle: toggle });
    }

    // 選んでいる最初の項目へフォーカスを置く(見える所へのスクロールは filebrowser.js の scrollToSelected)。選んでいなければ false
    function focusSelected() {
        var item = gridEl.querySelector('.evo-fb-item.is-checked');
        if (!item) {
            return false;
        }
        focusItem(item);
        return true;
    }

    // 名前のフォルダの項目へフォーカスを置いて見せる(上のフォルダへ戻ったあと、今までいたフォルダへ)。見つかれば true
    function focusFolder(name) {
        var item = Array.prototype.find.call(gridEl.querySelectorAll('.evo-fb-item-folder'), function (el) {
            return el.getAttribute('data-name') === name;
        });
        if (!item) {
            return false;
        }
        focusItem(item);
        revealItem(item);
        return true;
    }

    function updateSelectionBar() {
        var count = state.selection.size;
        ctx.selectionCountEl.textContent = t('fb_selected_count', count);
        ctx.onSelectionChange(count);
    }

    // state.selectionをグリッドDOM(ハイライト)へ反映する
    function updateSelectionDom() {
        gridEl.querySelectorAll('.evo-fb-item-file').forEach(function (item) {
            item.classList.toggle('is-checked', state.selection.has(item.getAttribute('data-name')));
        });
        updateSelectionBar();
    }

    // 切り取り中の表示を、クリップボードの今の状態に合わせる
    function updateCutDom() {
        gridEl.querySelectorAll('.evo-fb-item-file').forEach(function (item) {
            item.classList.toggle('is-cut', ctx.isCut(item.getAttribute('data-name')));
        });
    }

    function bindItemEvents() {
        gridEl.querySelectorAll('.evo-fb-item').forEach(function (item) {
            var isFolder = item.getAttribute('data-kind') === 'folder';
            var name = item.getAttribute('data-name');

            if (isFolder) {
                item.querySelector('.evo-fb-item-main').addEventListener('click', function () {
                    ctx.onNavigate(joinPath(state.folder, name));
                });
                bindMoveDropTarget(item, function () { return joinPath(state.folder, name); }, ctx.onDropMove);
            } else {
                bindFileDragSource(
                    item,
                    function () { return state.selection.has(name) ? Array.from(state.selection) : [name]; },
                    function () { return state.folder; }
                );

                var thumbBtn = item.querySelector('[data-role="thumb"]');
                var nameBtn = item.querySelector('[data-role="name"]');

                // クリックで選択する(名前と同じ。Ctrl・Shift も同じ)。プレビューは虫めがね・帯・右クリックから開く。
                // サムネイルのクリックでは名前の変更を始めない(始めるのは名前のクリックだけ)。ダブルクリックはファイルを開く
                // (ピッカーなら選択の確定)。サムネイルのボタンは Tab の止まりに入れず(tabindex="-1")、名前のボタンだけに止まる
                function selectByClick(e) {
                    if (e.shiftKey) {
                        ctx.selection.extendTo(name);
                    } else {
                        ctx.selection.pick(name, { toggle: e.ctrlKey || e.metaKey });
                    }
                }

                thumbBtn.addEventListener('click', function (e) {
                    cancelPendingRename();
                    selectByClick(e);
                });
                thumbBtn.addEventListener('dblclick', function () {
                    cancelPendingRename();
                    ctx.openFile(name);
                });

                // エクスプローラ準拠: ファイル名クリック=選択、Ctrl/Cmd+クリック=追加選択、
                // Shift+クリック=範囲の起点から範囲選択(起点は動かさない)、ダブルクリック=ファイルを開く、
                // 単独選択中の項目を修飾キーなしでもう一度クリック=名前をインライン編集
                nameBtn.addEventListener('click', function (e) {
                    cancelPendingRename();
                    var wasSoleSelected = !e.shiftKey && !e.ctrlKey && !e.metaKey
                        && state.selection.size === 1 && state.selection.has(name);
                    selectByClick(e);

                    if (wasSoleSelected && ctx.config.canModify) {
                        // ダブルクリックと区別するため、一呼吸おく
                        schedulePendingRename(item, name);
                    }
                });
                nameBtn.addEventListener('dblclick', function () {
                    cancelPendingRename();
                    ctx.openFile(name);
                });

                ctx.itemActions.forEach(function (a) {
                    item.querySelector('[data-role="action-' + a.kind + '"]').addEventListener('click', function (e) {
                        e.stopPropagation();
                        ctx.runItemAction(a.kind, name);
                    });
                });
            }

            if (!ctx.config.canModify) {
                return;
            }
            item.querySelector('[data-role="rename"]').addEventListener('click', function (e) {
                e.stopPropagation();
                ctx.renameEntry(name, isFolder);
            });
            item.querySelector('[data-role="delete"]').addEventListener('click', function (e) {
                e.stopPropagation();
                ctx.deleteEntry(name, isFolder);
            });
        });
    }

    function applyFilterAndSort() {
        var term = state.search.trim().toLowerCase();

        var folders = state.rawFolders.filter(function (f) {
            return !term || f.name.toLowerCase().indexOf(term) !== -1;
        });
        var files = state.rawFiles.filter(function (f) {
            return !term || f.name.toLowerCase().indexOf(term) !== -1;
        });

        var dir = state.sortDir === 'asc' ? 1 : -1;
        var key = state.sortKey;
        function cmp(a, b) {
            if (key === 'mtime' || key === 'size') {
                return ((a[key] || 0) - (b[key] || 0)) * dir;
            }
            if (key === 'type') {
                var byType = extensionOf(a.name).localeCompare(extensionOf(b.name), 'ja');
                if (byType !== 0) {
                    return byType * dir;
                }
            }
            return a.name.localeCompare(b.name, 'ja') * dir;
        }
        folders = folders.slice().sort(cmp);
        files = files.slice().sort(cmp);

        return { folders: folders, files: files };
    }

    function renderList() {
        var data = applyFilterAndSort();
        gridEl.classList.toggle('evo-fb-grid--list', state.view === 'list');

        if (data.folders.length === 0 && data.files.length === 0) {
            gridEl.innerHTML = '<div class="evo-fb-empty">' + escapeHtml(t(state.search ? 'fb_no_match' : 'fb_empty_folder')) + '</div>';
            return;
        }

        gridEl.innerHTML = (state.view === 'list' ? listHeadHtml() : '') +
            data.folders.map(folderItemHtml).join('') + data.files.map(fileItemHtml).join('');
        gridEl.querySelectorAll('.evo-fb-list-head [data-sort]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                ctx.onSort(btn.getAttribute('data-sort'));
            });
        });
        bindItemEvents();
    }

    function renderError(err) {
        gridEl.innerHTML = '<div class="evo-fb-empty evo-fb-error">' + escapeHtml(loadFailureMessage(err)) + '</div>';
    }

    function renderLoading() {
        gridEl.innerHTML = '<div class="evo-fb-empty">' + escapeHtml(t('fb_loading')) + '</div>';
    }

    createMarquee({
        container: ctx.dropzoneEl,
        getItems: function () { return gridEl.querySelectorAll('.evo-fb-item-file'); },
        getName: function (item) { return item.getAttribute('data-name'); },
        isAdditiveKey: function (e) { return e.ctrlKey || e.metaKey; },
        getSelected: function () { return Array.from(state.selection); },
        onChange: function (names) {
            ctx.selection.replace(names);
        }
    });

    return {
        renderList: renderList,
        fileNames: fileNames,
        locate: locate,
        moveFocus: moveFocus,
        pickFile: pickFile,
        focusFolder: focusFolder,
        focusSelected: focusSelected,
        startRename: startRename,
        renderLoading: renderLoading,
        renderError: renderError,
        updateSelectionDom: updateSelectionDom,
        updateCutDom: updateCutDom,
        updateSelectionBar: updateSelectionBar
    };
}
