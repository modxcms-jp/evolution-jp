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
    let currentSection;
    let words = [];
    let shown = new Set();
    // 表示させる元の項目に添える案内 [項目 => [条件（名前=値） => 当たった隠れた項目の名前]]
    const hints = new Map();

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
        currentSection = sectionId;
        markCurrent();
        select.value = sectionId || id;
        showCurrent();
        // 保存の応答で画面を描き直しても、同じ大分類を表示する（remember が 0 でも）
        window.evoSettingsCategory = id;
        if (remember) {
            WebFXTabPane.setCookie(COOKIE, id);
        }
    };

    // 一覧の選択と開閉。検索中は、結果が全部の大分類にまたがるので、どれも選ばず、すべて開く
    const markCurrent = () => {
        nav.querySelectorAll('button').forEach((button) => {
            const inCategory = words.length === 0 && button.dataset.settingsCategory === current;
            const section = button.dataset.settingsSection;
            if (!section && button.hasAttribute('aria-expanded')) {
                button.setAttribute('aria-expanded', inCategory || words.length ? 'true' : 'false');
            }
            if (inCategory && (!section || section === currentSection)) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
        });
    };

    // 検索中は、左の一覧と select を、当たった項目のある大分類と小見出しだけにし、件数を添える
    const markResults = () => {
        const countIn = (id) => {
            const area = document.getElementById(id);
            return [...shown].filter((item) => area.contains(item)).length;
        };
        nav.querySelectorAll('button').forEach((button) => {
            const count = words.length ? countIn(button.dataset.settingsSection || button.dataset.settingsCategory) : 0;
            button.parentElement.hidden = words.length > 0 && count === 0;
            button.querySelectorAll('.settings-nav__count').forEach((node) => node.remove());
            if (count) {
                const label = document.createElement('span');
                label.className = 'settings-nav__count';
                label.textContent = ` (${count})`;
                button.append(label);
            }
        });
        Array.from(select.options).forEach((option) => {
            const count = words.length ? countIn(option.value) : 0;
            option.dataset.label = option.dataset.label || option.textContent;
            option.textContent = option.dataset.label + (count ? ` (${count})` : '');
            // hidden の option を隠さないブラウザでは、選べない表示にする
            option.hidden = option.disabled = words.length > 0 && count === 0;
        });
        if (words.length) {
            select.selectedIndex = -1;
        } else {
            select.value = currentSection || current;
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

    const addHint = (controller, condition, name) => {
        const byCondition = hints.get(controller) || new Map();
        const key = condition.getAttribute('data-show-if');
        const names = byCondition.get(key) || new Set();
        if (name) {
            names.add(name);
        }
        hints.set(controller, byCondition.set(key, names));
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
            const title = item.querySelector(':scope > .field-head > [data-field-part="title"]');
            addHint(controller, condition, title ? title.textContent.trim() : '');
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
                    addHint(controller, node, '');
                    addShown(controller);
                }
            });
        }
    };

    const clearHints = () => {
        content.querySelectorAll('.settings-search-hint').forEach((hint) => {
            content.querySelectorAll(`[aria-describedby="${hint.id}"]`).forEach((radio) => radio.removeAttribute('aria-describedby'));
            hint.remove();
        });
        hints.clear();
    };

    // 元の項目に、どれを選ぶと何が表示されるかを添える。戻り値は添えた文
    const showHints = () => {
        const texts = [];
        hints.forEach((byCondition, controller) => {
            // 元の項目も隠れているときは、その元の項目の案内だけを出す
            if (hiddenCondition(controller)) {
                return;
            }
            byCondition.forEach((names, condition) => {
                const [name, value] = condition.split('=');
                const radio = controller.querySelector(`input[type=radio][name="${CSS.escape(name)}"][value="${CSS.escape(value)}"]`);
                if (!radio || !radio.closest('label')) {
                    return;
                }
                const template = names.size ? screen.dataset.hintText : screen.dataset.hintNonameText;
                const hint = document.createElement('p');
                hint.className = 'settings-search-hint';
                hint.id = `settingsSearchHint${texts.length}`;
                hint.textContent = template
                    .replace('{option}', () => radio.closest('label').textContent.trim())
                    .replace('{names}', () => Array.from(names).join(screen.dataset.hintSeparator));
                controller.append(hint);
                controller.querySelectorAll(`input[type=radio][name="${CSS.escape(name)}"]`)
                    .forEach((choice) => choice.setAttribute('aria-describedby', hint.id));
                texts.push(hint.textContent);
            });
        });
        return texts;
    };

    // kept は、語を変えずに絞り直すときに、出したまま残す項目（操作した項目が結果から消えないように）
    const filter = (kept = []) => {
        words = normalize(search.value).split(/\s+/).filter(Boolean);
        clearHints();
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
        markCurrent();
        markResults();
        const hintTexts = showHints();
        if (!words.length) {
            status.textContent = '';
        } else if (shown.size) {
            status.textContent = screen.dataset.countText.replace('%s', shown.size);
            // 案内は、件数の知らせと一緒に読み上げる（画面では項目の下に出る）
            if (hintTexts.length) {
                const spoken = document.createElement('span');
                spoken.className = 'is-visually-hidden';
                spoken.textContent = ` ${hintTexts.join(' ')}`;
                status.append(spoken);
            }
        } else {
            status.textContent = screen.dataset.emptyText;
        }
        showCurrent();
    };

    const clearSearch = () => {
        search.value = '';
        filter();
    };

    // 検索中は、検索を残したまま、結果の中のその場所へ移る。検索を消すと、最後に選んだ大分類を出す
    const open = (id, sectionId) => {
        selectCategory(id, sectionId);
        // 中身だけをスクロールする（scrollIntoView は、外側の箱もずらすことがある）
        const target = sectionId || words.length ? document.getElementById(sectionId || id) : null;
        content.scrollTop = target ? content.scrollTop + target.getBoundingClientRect().top - content.getBoundingClientRect().top : 0;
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

    // モーダルを閉じたら、描き直しのために覚えた大分類を捨てる
    if (!window.evoSettingsCloseBound) {
        window.evoSettingsCloseBound = true;
        document.addEventListener('evoshell:modalclose', () => {
            delete window.evoSettingsCategory;
        });
    }

    selectCategory(window.evoSettingsCategory || (remember && WebFXTabPane.getCookie(COOKIE)) || categories[0].id);
    if (!remember) {
        WebFXTabPane.removeCookie(COOKIE);
    }
});
