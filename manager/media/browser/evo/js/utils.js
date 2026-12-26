// 状態を持たない純粋なヘルパー群(HTMLエスケープ・表示整形・パス結合・アイコン)。

export function escapeHtml(value) {
    return (value == null ? '' : String(value))
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function formatSize(bytes) {
    if (bytes < 1024) {
        return bytes + ' B';
    }
    var units = ['KB', 'MB', 'GB'];
    var value = bytes;
    var i = -1;
    do {
        value /= 1024;
        i++;
    } while (value >= 1024 && i < units.length - 1);
    return value.toFixed(1) + ' ' + units[i];
}

export function formatDate(unixTime) {
    var d = new Date(unixTime * 1000);
    function pad(n) { return String(n).padStart(2, '0'); }
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}

// ファイルの URL に更新時刻を付ける。上書きしたあとに、ブラウザのキャッシュで古い画像が出ないようにする
export function withVersion(url, mtime) {
    if (!url || !mtime) {
        return url;
    }
    return url + (url.indexOf('?') === -1 ? '?' : '&') + 'v=' + encodeURIComponent(mtime);
}

export function joinPath(base, name) {
    return base ? base + '/' + name : name;
}

// フォルダのパスを、区切りごとの名前の並びにする('a/b' → ['a', 'b']。ルート '' → [])
export function pathSegments(path) {
    return path ? path.split('/').filter(Boolean) : [];
}

// パスを、親のフォルダのパスと最後の名前に分ける('a/b/c' → { parent: 'a/b', name: 'c' }。ルート '' → { parent: '', name: '' })
export function splitPath(path) {
    var segments = pathSegments(path);
    var name = segments.pop() || '';
    return { parent: segments.join('/'), name: name };
}

export function renderBreadcrumb(el, escapedType, folder, onNavigate) {
    var html = '<button type="button" class="evo-fb-crumb" data-path="">' + escapedType + '</button>';
    var acc = '';
    pathSegments(folder).forEach(function (segment) {
        acc = joinPath(acc, segment);
        html += '<span class="evo-fb-crumb-sep">/</span>';
        html += '<button type="button" class="evo-fb-crumb" data-path="' + escapeHtml(acc) + '">' + escapeHtml(segment) + '</button>';
    });
    el.innerHTML = html;
    el.querySelectorAll('.evo-fb-crumb').forEach(function (btn) {
        btn.addEventListener('click', function () {
            onNavigate(btn.getAttribute('data-path'));
        });
    });
}

// アイコン。形は images/icons/ の SVG と同じ(16 の枠に線 1.25)で、線は文字の色になる。大きく出すときは線を細くする
function lineIcon(path, size, attrs) {
    return '<svg viewBox="0 0 16 16" width="' + size + '" height="' + size + '" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="' +
        (size > 24 ? '.85' : '1.25') + '" stroke-linecap="round" stroke-linejoin="round"' + (attrs || '') + '><path d="' + path + '"/></svg>';
}

// フォルダーとファイルは面で描く。形は images/tree/ の folder.svg・page.svg と同じ(色は filebrowser.css の .evo-fb-folder-icon・.evo-fb-file-icon)
function solidIcon(content, size, className) {
    return '<svg viewBox="0 0 16 16" width="' + size + '" height="' + size + '" aria-hidden="true" class="' + className + '">' + content + '</svg>';
}

export function folderIcon(size) {
    return solidIcon('<path d="M1.5 3.6c0-.6.5-1.1 1.1-1.1h3.5l1.5 1.7h5.8c.6 0 1.1.5 1.1 1.1v7.1c0 .6-.5 1.1-1.1 1.1H2.6c-.6 0-1.1-.5-1.1-1.1z"/>', size, 'evo-fb-folder-icon');
}

export function fileIcon(size) {
    return solidIcon('<path d="M4 1.5h5.1l3.9 3.9v8.3a.8.8 0 0 1-.8.8H4a.8.8 0 0 1-.8-.8V2.3a.8.8 0 0 1 .8-.8z"/>' +
        '<path d="M9.1 1.5 13 5.4H9.9a.8.8 0 0 1-.8-.8z" fill="#fff" fill-opacity=".5"/>' +
        '<path d="M5.7 8h4.8M5.7 10.8h4.8" stroke="#fff" stroke-width="1" stroke-linecap="round"/>', size, 'evo-fb-file-icon');
}

export const ICON_TREE_ARROW = lineIcon('M6 3.5 10.5 8 6 12.5', 12);
// 名前の変更: 入力欄の枠を、文字のカーソル(I の形)が横切る形。ペン(中身の編集)と見分けられるようにする
export const ICON_RENAME = lineIcon('M2 4.5h7M2 11.5h7M2 4.5v7M11.5 2.5v11M10 2.5h3M10 13.5h3M4.5 8h3', 14);
export const ICON_DELETE = lineIcon('M2.5 4.25h11M6 4.25V2.5h4v1.75M4 4.25l.7 9.5h6.6l.7-9.5M6.75 6.75v4.5M9.25 6.75v4.5', 14);
// 開く: 四角から右上へ出る矢印
export const ICON_OPEN = lineIcon('M9 2.5h4.5V7M13.25 2.75 7.5 8.5M6.5 3.5H2.75v9.75h9.75V9.5', 14);
// ダウンロード: 下向きの矢印と受け皿
export const ICON_DOWNLOAD = lineIcon('M8 2v7.75M4.75 6.75 8 10l3.25-3.25M2.5 11v2.5h11V11', 14);
export const ICON_PREVIEW = lineIcon('M7 2.5a4.5 4.5 0 1 0 0 9a4.5 4.5 0 1 0 0-9zM10.3 10.3l3.4 3.4', 14);
