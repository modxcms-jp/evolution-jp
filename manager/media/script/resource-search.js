/**
 * 管理画面の検索の入力欄（ResourceSearchForm の .search-form）の動き。フォームは画面の移動で描き直されるので、document で受ける。
 *
 * - 「絞り込み」のボタンで、絞り込みを開く・閉じる。閉じていても条件が入っていれば、ボタンに印（is-active）を付ける
 * - 「本文も探す」はブラウザーに覚える。押すと、語が入っていれば探し直す
 */
(function () {
    'use strict';

    const CONTENT_KEY = 'evo.search.alsoContent';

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
            try {
                form.elements.also_content.checked = localStorage.getItem(CONTENT_KEY) === '1';
            } catch (e) {
                // 保存領域が使えないときは、オフから始める
            }
            form.elements.q.focus();
        }
    }

    document.addEventListener('click', function (event) {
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
            if (form.elements.q.value.trim() !== '') {
                form.requestSubmit();
            }
        }
    });

    window.Evo.ready(init);
    document.addEventListener('evoshell:load', init);
})();
