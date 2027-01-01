/**
 * システム設定の大分類の切り替えと検索。
 * 大分類の切り替えは hidden 属性、検索の表示の切り替えは data-search-miss 属性で行う
 * （条件の行 data-show-if が書き換える style.display とは分ける）。
 */
Evo.ready(() => {
    const screen = document.getElementById('settingsScreen');
    if (!screen || screen.dataset.ready) {
        return;
    }
    screen.dataset.ready = '1';

    const COOKIE = 'evo_settings_category';
    const form = screen.closest('form');
    const toolbar = screen.querySelector('.settings-toolbar');
    const search = screen.querySelector('.settings-search');
    const status = screen.querySelector('.settings-search-status');
    const select = screen.querySelector('.settings-category-select');
    const content = screen.querySelector('.settings-content');
    const nav = screen.querySelector('.settings-nav');
    const categories = Array.from(content.querySelectorAll('.settings-category'));
    const items = Array.from(content.querySelectorAll('.field-row--stacked, [data-settings-item]'));
    const remember = screen.dataset.remember !== '0';
    let current = '';
    let words = [];
    let shown = new Set();

    const normalize = (text) => text.normalize('NFKC').toLowerCase();

    const showCurrent = () => {
        categories.forEach((category) => {
            category.hidden = words.length === 0 && category.id !== current;
        });
    };

    const selectCategory = (id, sectionId) => {
        if (!categories.some((category) => category.id === id)) {
            id = categories[0].id;
        }
        current = id;
        nav.querySelectorAll('button').forEach((button) => {
            const inCategory = button.dataset.settingsCategory === id;
            const section = button.dataset.settingsSection;
            if (!section && button.hasAttribute('aria-expanded')) {
                button.setAttribute('aria-expanded', inCategory ? 'true' : 'false');
            }
            if (inCategory && (!section || section === sectionId)) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
        });
        select.value = sectionId || id;
        showCurrent();
        if (remember) {
            WebFXTabPane.setCookie(COOKIE, id);
        }
    };

    // 条件に合わず隠れている、いちばん内側の data-show-if の要素
    const hiddenCondition = (element) => {
        for (let node = element.closest('[data-show-if]'); node; node = node.parentElement.closest('[data-show-if]')) {
            if (node.style.display === 'none') {
                return node;
            }
        }
        return null;
    };

    // 条件の要素を出し入れするラジオがある項目
    const controllerOf = (condition) => {
        const name = condition.getAttribute('data-show-if').split('=')[0];
        const radio = content.querySelector(`input[type=radio][name="${CSS.escape(name)}"]`);
        return radio ? radio.closest('.field-row--stacked, [data-settings-item]') : null;
    };

    // 当たった項目を結果に足す。隠れている項目は、表示させる元の項目を足す
    const addShown = (item) => {
        const condition = hiddenCondition(item);
        if (!condition) {
            shown.add(item);
            return;
        }
        const controller = controllerOf(condition);
        if (controller && controller !== item) {
            addShown(controller);
        }
    };

    // 項目の検索の対象。body はプラグインの欄の中身（項目そのものか、その写し）
    const textOf = (item, body = item) => {
        const category = item.closest('.settings-category');
        const group = item.closest('.settings-group');
        const heading = group && group.querySelector(':scope > .settings-section');
        const texts = [category.querySelector('.settings-category__title').textContent, heading ? heading.textContent : ''];
        if (item.classList.contains('field-row--stacked')) {
            const parts = item.querySelectorAll(':scope > .field-head > [data-field-part="title"], :scope > [data-field-part="help"]');
            texts.push(item.dataset.field, ...Array.from(parts, (part) => part.textContent));
        } else {
            texts.push(body.textContent, ...Array.from(body.querySelectorAll('[name]'), (field) => field.getAttribute('name')));
        }
        return normalize(texts.join('\n'));
    };

    // プラグインの欄の写しから、script・style と、条件で隠れた要素を除く
    const visibleBody = (item) => {
        const body = item.cloneNode(true);
        body.querySelectorAll('script, style').forEach((node) => node.remove());
        body.querySelectorAll('[data-show-if]').forEach((node) => {
            if (node.style.display === 'none') {
                node.remove();
            }
        });
        return body;
    };

    const matches = (text) => words.every((word) => text.includes(word));

    // プラグインの欄で、当たりが条件で隠れた中だけなら、欄の代わりに表示させる元の項目を出す
    const addMatch = (item) => {
        if (item.classList.contains('field-row--stacked')) {
            if (matches(textOf(item))) {
                addShown(item);
            }
            return;
        }
        if (matches(textOf(item, visibleBody(item)))) {
            addShown(item);
        } else if (matches(textOf(item))) {
            item.querySelectorAll('[data-show-if]').forEach((node) => {
                const controller = node.style.display === 'none' ? controllerOf(node) : null;
                if (controller) {
                    addShown(controller);
                }
            });
        }
    };

    // kept は、語を変えずに絞り直すときに、出したまま残す項目（操作した項目が結果から消えないように）
    const filter = (kept = []) => {
        words = normalize(search.value).split(/\s+/).filter(Boolean);
        shown = new Set(words.length ? kept.filter((item) => !hiddenCondition(item)) : []);
        if (words.length) {
            items.forEach(addMatch);
        }
        const miss = (element, missed) => element.toggleAttribute('data-search-miss', words.length > 0 && missed);
        items.forEach((item) => miss(item, !shown.has(item)));
        content.querySelectorAll('.settings-group:not([data-settings-item])').forEach((group) => {
            miss(group, !group.querySelector('.field-row--stacked:not([data-search-miss])'));
        });
        categories.forEach((category) => {
            miss(category, !category.querySelector('.field-row--stacked:not([data-search-miss]), [data-settings-item]:not([data-search-miss])'));
        });
        screen.classList.toggle('is-searching', words.length > 0);
        if (!words.length) {
            status.textContent = '';
        } else if (shown.size) {
            status.textContent = screen.dataset.countText.replace('%s', shown.size);
        } else {
            status.textContent = screen.dataset.emptyText;
        }
        showCurrent();
    };

    const clearSearch = () => {
        search.value = '';
        filter();
    };

    // 見ている位置が画面の上端より下なら、画面の先頭へ戻す
    const scrollToTop = () => {
        if (screen.classList.contains('is-stuck')) {
            screen.scrollIntoView({block: 'start'});
        }
    };

    const open = (id, sectionId) => {
        clearSearch();
        selectCategory(id, sectionId);
        if (sectionId) {
            document.getElementById(sectionId).scrollIntoView({block: 'start'});
        } else {
            scrollToTop();
        }
    };

    nav.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (button) {
            open(button.dataset.settingsCategory, button.dataset.settingsSection);
        }
    });

    // 検索欄と select の change は、本文の欄の未保存の印に数えない（欄に届く前に止める）
    toolbar.addEventListener('change', (event) => {
        event.stopPropagation();
        if (event.target === select) {
            const section = document.getElementById(select.value);
            const category = section.closest('.settings-category');
            open(category.id, section === category ? undefined : section.id);
        }
    }, true);

    search.addEventListener('input', (event) => {
        if (!event.isComposing) {
            filter();
        }
    });
    search.addEventListener('compositionend', () => filter());
    search.addEventListener('keydown', (event) => {
        if (event.isComposing) {
            return;
        }
        if (event.key === 'Enter') {
            event.preventDefault();
        } else if (event.key === 'Escape' && search.value !== '') {
            event.preventDefault();
            clearSearch();
        }
    });

    // 条件の行が出し入れされたら、検索の結果を合わせる
    form.addEventListener('change', () => {
        if (words.length) {
            filter([...shown]);
        }
    });

    new IntersectionObserver((entries) => {
        const {isIntersecting, boundingClientRect} = entries[0];
        screen.classList.toggle('is-stuck', !isIntersecting && boundingClientRect.top < window.innerHeight / 2);
    }).observe(screen.querySelector('.settings-sentinel'));

    selectCategory((remember && WebFXTabPane.getCookie(COOKIE)) || categories[0].id);
    if (!remember) {
        WebFXTabPane.removeCookie(COOKIE);
    }
    // 読み込み直しで検索欄に語が戻っているとき
    if (search.value) {
        filter();
    }
});
