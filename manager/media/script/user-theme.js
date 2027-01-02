// ヘッダーのユーザーのメニューの「テーマ」（manager/frames/menu.php）。選ぶと、ページを読み直さずにテーマの CSS を替え、自分の設定として保存する。
// 項目は [data-theme-choice="<テーマの名前>"]（data-theme-css に CSS の URL）。開閉とキー操作は context-menu.js。
// 「配色」も同じで、<html> の data-theme を替える（auto は属性なし。OS の設定に従う）。
// テーマは、持っている配色を :root の --evo-color-schemes（例: light dark）で知らせる。無い配色は項目を出さず、1 つも無ければ「配色」ごと出さない。
// ページを読んだときに 1 回だけ動く（ヘッダーの読み直しでは動き直さない）
(function () {
    'use strict';

    // 最後に選んだ項目の番号。古い選択の結果で、あとの選択を上書きしない
    let latest = 0;
    // 保存できたテーマ（失敗したときに戻す先）。まだ選んでいなければ null
    let saved = null;
    // 保存は、選んだ順に 1 つずつ送る
    let queue = Promise.resolve();

    function choices() {
        return Array.from(document.querySelectorAll('[data-theme-choice]'));
    }

    function checked() {
        const item = choices().find(el => el.getAttribute('aria-checked') === 'true');
        return item ? item.dataset.themeChoice : '';
    }

    function mark(name) {
        choices().forEach(el => el.setAttribute('aria-checked', String(el.dataset.themeChoice === name)));
    }

    // テーマの CSS を替える。新しい CSS を読み終えてから古いものを外す（途中で素の見た目を出さない）
    function show(name, turn) {
        const links = document.querySelectorAll('link[data-manager-theme]');
        const last = links[links.length - 1];
        const item = choices().find(el => el.dataset.themeChoice === name);
        return new Promise(function (resolve, reject) {
            const link = last.cloneNode();
            link.addEventListener('load', function () {
                if (turn !== latest) {
                    link.remove();
                    resolve();
                    return;
                }
                document.querySelectorAll('link[data-manager-theme]').forEach(el => el !== link && el.remove());
                document.dispatchEvent(new CustomEvent('evo:themechange'));
                resolve();
            });
            link.addEventListener('error', function () {
                link.remove();
                reject(new Error('theme css'));
            });
            link.href = item.dataset.themeCss;
            last.after(link);
        });
    }

    function save(name) {
        return Evo.post('index.php?a=1&f=theme', {theme: name}).then(response => response.json()).then(function (result) {
            if (!result.ok) {
                throw new Error('theme save');
            }
            saved = name;
        });
    }

    document.addEventListener('click', function (event) {
        const item = Evo.closest(event, '[data-theme-choice]');
        if (!item) {
            return;
        }
        const name = item.dataset.themeChoice;
        const before = checked();
        if (name === before) {
            return;
        }
        if (saved === null) {
            saved = before;
        }
        const turn = ++latest;
        const failed = item.parentElement.dataset.failed;
        mark(name);
        const shown = show(name, turn);
        // CSS を読めないテーマは保存しない
        queue = queue.then(() => shown).then(() => save(name)).catch(function () {
            EvoContextMenu.hide('evoUserMenu');
            EvoDialog.alert(Evo.escapeHtml(failed), '', null, {icon: 'warning'});
            if (turn === latest) {
                mark(saved);
                return show(saved, turn).catch(function () {});
            }
        });
    });

    const root = document.documentElement;
    let savedScheme = root.dataset.theme || 'auto';

    function showScheme(name) {
        if (name === 'auto') {
            delete root.dataset.theme;
        } else {
            root.dataset.theme = name;
        }
        document.querySelectorAll('[data-color-scheme-choice]')
            .forEach(el => el.setAttribute('aria-checked', String(el.dataset.colorSchemeChoice === name)));
        document.dispatchEvent(new CustomEvent('evo:themechange'));
    }

    function syncSchemeMenu() {
        const item = document.querySelector('[aria-controls="evoColorSchemeMenu"]');
        if (!item) {
            return;
        }
        const names = getComputedStyle(root).getPropertyValue('--evo-color-schemes').split(/\s+/).filter(Boolean);
        item.hidden = names.length === 0;
        document.querySelectorAll('[data-color-scheme-choice]').forEach(function (el) {
            el.hidden = el.dataset.colorSchemeChoice !== 'auto' && !names.includes(el.dataset.colorSchemeChoice);
        });
    }

    document.addEventListener('click', function (event) {
        const item = Evo.closest(event, '[data-color-scheme-choice]');
        const name = item ? item.dataset.colorSchemeChoice : '';
        if (!item || name === (root.dataset.theme || 'auto')) {
            return;
        }
        const failed = item.parentElement.dataset.failed;
        showScheme(name);
        queue = queue.then(() => Evo.post('index.php?a=1&f=theme', {color_scheme: name}))
            .then(response => response.json())
            .then(function (result) {
                if (!result.ok) {
                    throw new Error('color scheme save');
                }
                savedScheme = name;
            })
            .catch(function () {
                EvoContextMenu.hide('evoUserMenu');
                EvoDialog.alert(Evo.escapeHtml(failed), '', null, {icon: 'warning'});
                // あとから別の配色を選んでいたら、そちらを残す
                if ((root.dataset.theme || 'auto') === name) {
                    showScheme(savedScheme);
                }
            });
    });

    // OS の明るさが変わったら、テーマの色を写している JS（shell.js）に取り直させる
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
        document.dispatchEvent(new CustomEvent('evo:themechange'));
    });
    document.addEventListener('evo:themechange', syncSchemeMenu);
    document.addEventListener('evo:menuready', syncSchemeMenu);
    document.addEventListener('DOMContentLoaded', syncSchemeMenu);
})();
