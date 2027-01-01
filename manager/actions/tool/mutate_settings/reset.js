/**
 * システム設定の「既定値に戻す」。行の data-default と欄の値が違うときだけボタンを出し、押すと欄の値を戻す。
 * 戻した値は、保存するまで反映しない
 */
Evo.ready(() => {
    const screen = document.getElementById('settingsScreen');
    if (!screen || screen.dataset.resetReady) {
        return;
    }
    screen.dataset.resetReady = '1';

    const form = screen.closest('form');
    const text = (value) => value.replace(/\r\n?/g, '\n');
    const list = (values) => values.filter((value) => value !== '').sort().join(',');
    const fire = (element, type) => element.dispatchEvent(new Event(type, {bubbles: true}));
    const options = (select) => Array.from(select.options, (option) => option.value);

    // 欄の種類ごとの、今の値の読み方と、値の入れ方。accepts は、その値を欄で表せるか
    const TYPES = {
        radio: {
            read: (controls) => (controls.find((control) => control.checked) || {}).value,
            accepts: (controls, value) => controls.some((control) => control.value === value),
            write: (controls, value) => {
                const radio = controls.find((control) => control.value === value);
                radio.checked = true;
                fire(radio, 'change');
            },
        },
        checkbox: {
            read: (controls) => list(controls.filter((control) => control.checked).map((control) => control.value)),
            normalize: (value) => list(value.split(',')),
            accepts: (controls, value) => value.split(',')
                .every((item) => item === '' || controls.some((control) => control.value === item)),
            write: (controls, value) => {
                const checked = value.split(',');
                controls.forEach((control) => {
                    control.checked = checked.includes(control.value);
                });
                fire(controls[0], 'change');
            },
        },
        select: {
            read: ([select]) => select.value,
            accepts: ([select], value) => options(select).includes(value),
            write: ([select], value) => {
                select.value = value;
                fire(select, 'change');
            },
        },
        // コンテンツタイプ: 送る欄は hidden で、見える一覧を並べ直す。並びは比べない
        list: {
            read: ([input]) => list(input.value.split(',')),
            normalize: (value) => list(value.split(',')),
            write: ([input], value) => {
                const select = input.form.elements.lst_custom_contenttype;
                select.replaceChildren(...list(value.split(',')).split(',').map((item) => new Option(item, item)));
                input.value = list(value.split(','));
                fire(input, 'change');
            },
            focus: ([input]) => input.form.elements.lst_custom_contenttype,
        },
        text: {
            read: ([field]) => text(field.value),
            normalize: text,
            write: ([field], value) => {
                field.value = value;
                fire(field, 'input');
                fire(field, 'change');
            },
        },
    };

    const typeOf = (control) => {
        if (control.type === 'radio' || control.type === 'checkbox') {
            return TYPES[control.type];
        }
        if (control.tagName === 'SELECT') {
            return TYPES.select;
        }
        return control.type === 'hidden' ? TYPES.list : TYPES.text;
    };

    // 行の data-field と同じ name（複数選択は name[]）の欄
    const parts = (row) => {
        const name = CSS.escape(row.dataset.field);
        const controls = Array.from(row.querySelectorAll(`[name="${name}"], [name="${name}[]"]`));
        const type = controls.length ? typeOf(controls[0]) : null;
        const value = type && type.normalize ? type.normalize(row.dataset.default) : row.dataset.default;
        return {controls, type, value};
    };

    const update = (row) => {
        const {controls, type, value} = parts(row);
        row.querySelector('.setting-reset').hidden = !type
            || (type.accepts && !type.accepts(controls, value))
            || type.read(controls) === value;
    };

    const onEdit = (event) => {
        const row = event.target.closest('.field-row--stacked[data-default]');
        if (row) {
            update(row);
        }
    };
    form.addEventListener('input', onEdit);
    form.addEventListener('change', onEdit);

    screen.addEventListener('click', (event) => {
        const button = event.target.closest('.setting-reset');
        if (!button) {
            return;
        }
        const row = button.closest('.field-row--stacked');
        const {controls, type, value} = parts(row);
        type.write(controls, value);
        // テンプレートの一括変更の選択は、戻す前に選んでいたテンプレートについてのものなので外す
        row.querySelectorAll('[name="reset_template"]').forEach((radio) => {
            radio.checked = false;
        });
        // ボタンは隠れるので、フォーカスを欄へ移す
        const target = type.focus ? type.focus(controls) : controls.find((control) => control.checked) || controls[0];
        target.focus({preventScroll: true});
        update(row);
    });

    const updateAll = () => screen.querySelectorAll('.field-row--stacked[data-default]').forEach(update);
    updateAll();
    // 読み込み直しや「戻る」で、ブラウザが欄の値を戻すのは、この時点より後（pageshow まで）のことがある。
    // シェルの画面遷移で開いたときは読み込みが済んでいるので、window にリスナーを足さない
    if (document.readyState !== 'complete') {
        window.addEventListener('pageshow', updateAll, {once: true});
    }
});
