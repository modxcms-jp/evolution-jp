function addContentType() {
    var i, o, exists = false;
    var txt = document.settings.txt_custom_contenttype;
    var lst = document.settings.lst_custom_contenttype;
    for (i = 0; i < lst.options.length; i++) {
        if (lst.options[i].value == txt.value) {
            exists = true;
            break;
        }
    }
    if (!exists) {
        o = new Option(txt.value, txt.value);
        lst.options[lst.options.length] = o;
        updateContentType();
    }
    txt.value = '';
}

function removeContentType() {
    var i;
    var lst = document.settings.lst_custom_contenttype;
    for (i = 0; i < lst.options.length; i++) {
        if (lst.options[i].selected) {
            lst.remove(i);
            break;
        }
    }
    updateContentType();
}

function updateContentType() {
    var i, o, ol = [];
    var lst = document.settings.lst_custom_contenttype;
    var ct = document.settings.custom_contenttype;
    while (lst.options.length) {
        ol[ol.length] = lst.options[0].value;
        lst.options[0] = null;
    }
    if (ol.sort) ol.sort();
    ct.value = ol.join(",");
    for (i = 0; i < ol.length; i++) {
        o = new Option(ol[i], ol[i]);
        lst.options[lst.options.length] = o;
    }
    // 未保存の印と「既定値に戻す」のボタンは change を見る
    ct.dispatchEvent(new Event('change', {bubbles: true}));
}

/**
 * @param element el were language selection comes from
 * @param string lkey language key to look up
 * @param id elupd html element to update with results
 * @param string default_str default value of string for loaded manager language - allows some level of confirmation of change from default
 */
function confirmLangChange(el, lkey, elupd) {
    lang_current = document.getElementById(elupd).value;
    lang_default = document.getElementById(lkey + '_hidden').value;
    proceed = true;
    if (lang_current != lang_default) {
        proceed = confirm(lang_chg);
    }
    if (proceed) {
        //document.getElementById(elupd).value = '';
        lang = el.value;
        Evo.post('index.php', {'a': '118', 'action': 'get', 'lang': lang, 'key': lkey})
            .then(function (response) {
                // エラーの応答（403 など）は欄に入れない
                return response.ok ? response.text() : null;
            })
            .then(function (resp) {
                if (resp !== null) {
                    const field = document.getElementById(elupd);
                    field.value = resp;
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                    field.dispatchEvent(new Event('change', {bubbles: true}));
                }
            })
            .catch(function () {});
    }
}

/**
 * 条件の行。data-show-if="<名前>=<値>" の要素を、同じ名前のラジオの選択に合わせて出し入れする。
 * 読み込み時に 1 回当て（サーバーが初めの表示を決められないプラグインの出力も合わせる）、
 * そのあとはラジオが切り替わるたびに当てる。
 */
Evo.ready(() => {
    const form = document.forms.settings;
    if (!form) {
        return;
    }
    const apply = (name, value) => {
        document.querySelectorAll('[data-show-if]').forEach((el) => {
            const condition = el.getAttribute('data-show-if');
            const eq = condition.indexOf('=');
            if (condition.slice(0, eq) !== name) {
                return;
            }
            el.style.display = condition.slice(eq + 1) === value ? '' : 'none';
        });
    };
    form.addEventListener('change', (event) => {
        const radio = event.target;
        if (radio && radio.type === 'radio' && radio.checked) {
            apply(radio.name, radio.value);
        }
    });
    form.querySelectorAll('input[type=radio]:checked').forEach((radio) => apply(radio.name, radio.value));
});
