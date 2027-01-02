/**
 * 管理画面の検索の入力欄（ResourceSearchForm の .search-form）の動き。フォームは画面の移動で描き直されるので、document で受ける。
 *
 * - 「絞り込み」のボタンで、絞り込みを開く・閉じる。閉じていても条件が入っていれば、ボタンに印（is-active）を付ける
 * - 「検索の書き方」を押すと、説明をダイアログで出す
 * - 「本文も探す」は、はじめはオン。切り替えるとブラウザーに覚える。押すと、語が入っていれば探し直す
 * - サイドバーの区画（data-search-live のフォーム）では、入力が止まるか Enter で探し、結果を区画の中に出す。本文の画面は変えない
 */
(function () {
    'use strict';

    const CONTENT_KEY = 'evo.search.alsoContent';

    const DELAY = 300;

    // サイドバーの検索の要求の番号。後から始めた要求の応答だけを描く
    let requestId = 0;
    let timer = null;

    function rememberedContent() {
        try {
            return localStorage.getItem(CONTENT_KEY) !== '0';
        } catch (e) {
            return true;
        }
    }

    function markFilters(form) {
        const active = Array.from(form.querySelectorAll('.search-filters [name]')).some(field => field.value.trim() !== '');
        form.querySelector('[data-search-filters]').classList.toggle('is-active', active);
    }

    // フォームを描いたとき。結果を出していない検索の画面では、「本文も探す」を覚えたとおりにする
    function init() {
        document.querySelectorAll('.search-form').forEach(function (form) {
            markFilters(form);
        });
        const form = document.querySelector('#mainPane .search-form');
        if (form && !document.querySelector('#mainPane .search-conds')) {
            form.elements.also_content.checked = rememberedContent();
            form.elements.q.focus();
        }
    }

    // ---- サイドバーの区画 ----

    function isLive(form) {
        return form.hasAttribute('data-search-live');
    }

    // 空でない条件。語も絞り込みも無ければ null（「本文も探す」だけでは探さない）
    function conditions(form) {
        const params = new URLSearchParams();
        new FormData(form).forEach(function (value, name) {
            if (name !== 'a' && value.trim() !== '') {
                params.append(name, value.trim());
            }
        });
        const names = Array.from(params.keys()).filter(name => name !== 'submitok' && name !== 'also_content');
        return names.length ? params : null;
    }

    function draw(pane, html, message, params) {
        const list = pane.querySelector('.search-pane__list');
        const table = pane.querySelector('.search-pane__table');
        list.innerHTML = html;
        list.removeAttribute('aria-busy');
        pane.querySelector('.search-pane__message').innerHTML = message;
        table.hidden = html === '';
        if (params) {
            table.href = 'index.php?a=71&' + params;
        }
        window.EvoSidebar.markCurrent();
    }

    function search(form) {
        clearTimeout(timer);
        // 読めない日付は、条件から落とさずにその欄で知らせる
        if (!form.reportValidity()) {
            return;
        }
        const id = ++requestId;
        const pane = form.closest('.search-pane');
        const params = conditions(form);
        if (!params) {
            draw(pane, '', '', null);
            return;
        }
        pane.querySelector('.search-pane__list').setAttribute('aria-busy', 'true');
        window.Evo.fetch('index.php?a=1&f=search_results&' + params).then(function (response) {
            if (!response.ok) {
                throw new Error('search request failed: HTTP ' + response.status);
            }
            return response.json();
        }).catch(function (error) {
            console.error(error);
            return { html: '', message: window.Evo.escapeHtml(pane.dataset.failed) };
        }).then(function (result) {
            if (id === requestId) {
                draw(pane, result.html, result.message, params);
            }
        });
    }

    function searchLater(form) {
        // 前の入力の応答がこのあと届いても描かない
        requestId++;
        clearTimeout(timer);
        timer = setTimeout(search, DELAY, form);
    }

    // 存在しない日付（2 月 30 日など）は、フォームを送る前にその欄で知らせる
    document.addEventListener('input', function (event) {
        const field = window.Evo.closest(event, '.search-form .DatePicker');
        if (field) {
            field.setCustomValidity(field.value.trim() === '' || window.EvoDatePicker.parse(field.value) ? '' : field.dataset.invalid);
        }
    });

    // 変換を終えるまでは探さない。確定の input が compositionend の前に来るブラウザーもあるので、両方で受ける
    ['input', 'compositionend'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            const form = window.Evo.closest(event, '.search-form[data-search-live]');
            if (form && event.target.name === 'q' && !event.isComposing) {
                searchLater(form);
            }
        });
    });

    // シェルの送信（本文の画面の移動）より先に受ける
    document.addEventListener('submit', function (event) {
        if (event.target.matches('.search-form[data-search-live]')) {
            event.preventDefault();
            event.stopPropagation();
            search(event.target);
        }
    }, true);

    document.addEventListener('click', function (event) {
        const again = window.Evo.closest(event, '[data-search-query]');
        const pane = document.getElementById('searchPane');
        if (again) {
            const form = again.closest('.search-pane').querySelector('.search-form');
            form.elements.q.value = again.dataset.searchQuery;
            search(form);
            form.elements.q.focus();
        } else if (window.Evo.closest(event, '[data-sidebar-show="search"]') && !pane.hidden && !document.body.classList.contains('tree-hidden')) {
            // 帯のボタンで開いたら、すぐ打てるようにする（sidebar.js が区画を出したあとに動く）
            const input = pane.querySelector('.search-box__input');
            input.focus();
            input.select();
        }
    });

    document.addEventListener('click', function (event) {
        const syntax = window.Evo.closest(event, '[data-search-syntax]');
        if (syntax) {
            const node = syntax.parentNode.querySelector('template').content.firstElementChild.cloneNode(true);
            window.EvoDialog.alert('', syntax.textContent, null, { node: node, wide: true, okLabel: window.EvoDialog.closeLabel });
            return;
        }
        const button = window.Evo.closest(event, '[data-search-filters]');
        if (!button) {
            return;
        }
        const filters = document.getElementById(button.getAttribute('aria-controls'));
        filters.hidden = !filters.hidden;
        button.setAttribute('aria-expanded', String(!filters.hidden));
    });

    document.addEventListener('change', function (event) {
        const form = window.Evo.closest(event, '.search-form');
        if (!form) {
            return;
        }
        markFilters(form);
        if (event.target.name === 'also_content') {
            try {
                localStorage.setItem(CONTENT_KEY, event.target.checked ? '1' : '0');
            } catch (e) {
                // 覚えられなくても、今の検索には効く
            }
            if (!isLive(form) && form.elements.q.value.trim() !== '') {
                form.requestSubmit();
            }
        }
        if (isLive(form) && event.target.name !== 'q') {
            search(form);
        }
    });

    window.Evo.ready(function () {
        const live = document.querySelector('.search-form[data-search-live]');
        if (live) {
            live.elements.also_content.checked = rememberedContent();
        }
        init();
    });
    document.addEventListener('evoshell:load', init);
})();
