// フォルダーのツリーを、サイドバーのファイルの区画（manager/frames/files.php の #filesPane）に置く。
// 区画はページを読んだときからあり、ファイルマネージャーの画面（a=31）は入れ替わるので、画面の側が開くたびに attach() でつなぐ。
// ツリーは、区画を初めて出したときに作る（出すまで一覧を取らない）。

import { createTree } from './tree.js';
import { setMessages, t } from './i18n.js';
import { apiUrl, fetchJson } from './api.js';

var pane = document.getElementById('filesPane');
var config = pane && pane.dataset.treeConfig ? JSON.parse(pane.dataset.treeConfig) : null;
var tree = null;
// 最後につないだ画面（attach() の ctx）と、そこに出ているフォルダー（{ folder, folders }。一覧を読み終えるまでは null）
var browser = null;
var shown = null;

// 画面が入れ替わったあとの、前の画面は使わない
function isOpen() {
    return !!browser && browser.root.isConnected;
}

// 画面が出ていればその中で移る。出ていなければ、そのフォルダーで開く（開き終わるまで、選んだ行は変えない）
function navigate(path) {
    if (!isOpen()) {
        window.EvoShell.navigate(config.screenUrl + '&folder=' + encodeURIComponent(path));
        return false;
    }
    browser.onNavigate(path);
    window.EvoSidebar.closeDrawer();
    return true;
}

function start() {
    if (!config || pane.hidden) {
        return;
    }
    if (!tree) {
        setMessages(config.lang);
        tree = createTree({
            treeEl: pane.querySelector('[data-role="tree"]'),
            pane: '#filesPane',
            bar: '.tree-toolbar',
            openKey: 'evo.shell.fileTreeOpen',
            label: t('fb_tree_label'),
            rootLabel: config.rootLabel,
            fetchFolders: function (path) {
                return fetchJson(apiUrl(config, { action: 'list', folder: path, foldersOnly: '1' }));
            },
            onNavigate: navigate,
            // つかめるのは画面の一覧のファイルだけなので、画面は必ず出ている
            onDropMove: function (dest, names, sourceFolder) { browser.onDropMove(dest, names, sourceFolder); }
        });
    }
    if (!isOpen()) {
        tree.load();
    } else if (shown) {
        tree.show(shown.folder, shown.folders);
    }
}

// ファイルマネージャーの画面をつなぐ。返すものは createTree() と同じ形で、画面はツリーの置き場所を知らない
export function attach(ctx) {
    browser = ctx;
    shown = null;
    return {
        show: function (folder, folders) {
            if (browser !== ctx) {
                return;
            }
            shown = { folder: folder, folders: folders };
            if (tree) {
                tree.show(folder, folders);
            }
        },
        destroy: function () {}
    };
}

document.addEventListener('evosidebar:shown', start);
document.addEventListener('evoshell:load', function () {
    if (tree && !isOpen()) {
        tree.clear();
    }
});
start();
