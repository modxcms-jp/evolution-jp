/**
 * 要素（スニペット・プラグイン・モジュール）の編集画面のプロパティの表で、「既定値を使う」の切り替えをする。
 *
 * 表の行は PHP（EvoElementPropertiesForm）が組む。行の入れ物 [data-prop] の data-default に既定値（JSON）、
 * 入力欄の入れ物 [data-prop-controls] に入力欄、チェックボックス [data-prop-use-default] が「既定値を使う」。
 * チェックすると、入力欄に既定値を戻して触れなく（disabled）し、外すと触れるようにする。
 * 画面を開いた時点の状態は PHP が disabled を付けて出すので、この JS は切り替えのときだけ動く。
 *
 * 使い方: EvoPropertyDefaults.init(document.forms['mutate']);
 */
// var への代入で定義する。シェルの画面遷移で再評価されるため（assets/docs/jquery-migration.md を参照）
var EvoPropertyDefaults = (function () {
    'use strict';

    function controls(row) {
        return row.querySelectorAll('[data-prop-controls] input, [data-prop-controls] select, [data-prop-controls] textarea');
    }

    function defaultValue(row) {
        try {
            return JSON.parse(row.getAttribute('data-default'));
        } catch (e) {
            return null;
        }
    }

    // 入力欄を既定値に戻す。既定値が無いときは空にする
    function reset(row) {
        const value = defaultValue(row);
        controls(row).forEach(function (el) {
            if (el.type === 'hidden') return;
            if (el.type === 'checkbox') {
                el.checked = Array.isArray(value) && value.indexOf(el.value) !== -1;
                return;
            }
            el.value = typeof value === 'string' ? value : '';
        });
    }

    function lock(row, locked) {
        controls(row).forEach(function (el) {
            el.disabled = locked;
        });
    }

    function init(form) {
        if (!form || !form.addEventListener || form.getAttribute('data-prop-defaults-bound')) return;
        form.setAttribute('data-prop-defaults-bound', '1');
        form.addEventListener('change', function (event) {
            const target = event.target;
            if (!target || !target.matches || !target.matches('input[data-prop-use-default]')) return;
            const row = target.closest('[data-prop]');
            if (!row) return;
            if (target.checked) reset(row);
            lock(row, target.checked);
        });
    }

    return {init: init};
})();
