/**
 * 要素（スニペット・プラグイン・モジュール）の編集画面のプロパティの表で、「既定値に戻す」ボタンを動かす。
 * 「追加のパラメーター」の足す行（[data-prop-add-button]）では、最後の名前と値の組 [data-prop-add-pair] を空にして複製し、
 * [data-prop-add-list] に足す。
 *
 * 表の行は PHP（EvoElementPropertiesForm）が組む。行（tr）の中に、入力欄の入れ物 [data-prop]（data-type に型、
 * data-default に既定値の JSON。既定値が無ければ null）、見出しのセルの「既定値に戻す」ボタン [data-prop-reset]、
 * 入れ物の中の既定値の知らせ [data-prop-default-hint] がある。
 * 入力欄（テキスト・textarea・セレクト・ラジオボタン・チェックボックス）はいつも触れる。値が既定値と違うあいだだけ、ボタンと既定値の知らせを出す（hidden を外す）。
 * ボタンを押すと、入力欄を既定値に戻す（既定値が無ければ空にする）。読み取り専用の欄では動かさない。
 * 比べ方は PHP の EvoElementProperties::sameValue()（保存の比べ方）と同じ（list-multi は集合、integer は整数にそろえた文字列、
 * ほかは改行を LF にそろえた文字列）。
 *
 * 「設定」タブの「manifest.json の場所」（[data-manifest-view]）を押すと、同じ場所の <template data-manifest-source> に入れた
 * ファイルの文字列を、EvoDialog で表示する（読むだけ）。
 *
 * 使い方: EvoPropertyDefaults.init(document.forms['mutate']);
 */
// var への代入で定義する。シェルの画面遷移で再評価されるため（assets/docs/jquery-migration.md を参照）
var EvoPropertyDefaults = (function () {
    'use strict';

    function controls(box) {
        return Array.prototype.slice.call(box.querySelectorAll('[data-prop-controls] input, [data-prop-controls] select, [data-prop-controls] textarea'))
            .filter(function (el) {
                return el.type !== 'hidden';
            });
    }

    function defaultValue(box) {
        try {
            return JSON.parse(box.getAttribute('data-default'));
        } catch (e) {
            return null;
        }
    }

    function lineFeeds(text) {
        return String(text).replace(/\r\n?/g, '\n');
    }

    function currentValue(box) {
        const list = controls(box);
        if (box.getAttribute('data-type') === 'list-multi') {
            return list.filter(function (el) {
                return el.checked;
            }).map(function (el) {
                return el.value;
            });
        }
        if (list.length && list[0].type === 'radio') {
            const checked = list.filter(function (el) {
                return el.checked;
            })[0];
            return checked ? checked.value : '';
        }
        return list.length ? list[0].value : '';
    }

    function set(items) {
        return Array.from(new Set(items.map(String))).sort().join('\n');
    }

    function isDefault(box) {
        const value = currentValue(box);
        const def = defaultValue(box);
        if (box.getAttribute('data-type') === 'list-multi') {
            return set(value) === set(Array.isArray(def) ? def : []);
        }
        const other = lineFeeds(def === null ? '' : def);
        if (box.getAttribute('data-type') === 'integer') {
            return integerText(value) === integerText(other);
        }
        return lineFeeds(value) === other;
    }

    // 前後の空白を除き、整数として読める文字列は先頭の 0 を落とす（`05` と `5` は同じ。PHP の sameValue() と同じ）
    function integerText(text) {
        const trimmed = String(text).trim();
        return /^-?[0-9]{1,18}$/.test(trimmed) ? String(parseInt(trimmed, 10)) : trimmed;
    }

    function update(box) {
        const row = box.closest('tr');
        if (!row) return;
        const same = isDefault(box);
        const button = row.querySelector('[data-prop-reset]');
        const hint = box.querySelector('[data-prop-default-hint]');
        if (button) button.hidden = same;
        if (hint) hint.hidden = same;
    }

    function reset(box) {
        const def = defaultValue(box);
        controls(box).forEach(function (el) {
            if (el.type === 'checkbox') {
                el.checked = Array.isArray(def) && def.indexOf(el.value) !== -1;
            } else if (el.type === 'radio') {
                el.checked = el.value === (typeof def === 'string' ? def : '');
            } else {
                el.value = typeof def === 'string' ? def : '';
            }
        });
        update(box);
        // 値が変わったことを、フォームの変更を見張る処理（change）にも伝える
        const first = controls(box)[0];
        if (first) first.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function locked(box) {
        return controls(box).some(function (el) {
            return el.disabled || el.readOnly;
        });
    }

    // 「追加のパラメーター」の足す行: 最後の組を空にして複製し、並べる。読み取り専用（ボタンが disabled）のときは何もしない
    function addPair(button) {
        const cell = button.closest('td');
        const list = cell ? cell.querySelector('[data-prop-add-list]') : null;
        const last = list ? list.lastElementChild : null;
        if (!last || button.disabled) return;
        const pair = last.cloneNode(true);
        pair.querySelectorAll('input, textarea').forEach(function (el) {
            el.value = '';
        });
        list.appendChild(pair);
        const first = pair.querySelector('input, textarea');
        if (first) first.focus();
    }

    // 「manifest.json の場所」を押したとき、PHP が埋め込んだファイルの文字列（<template data-manifest-source>）を、
    // 等幅の <pre> に textContent で入れてダイアログに出す（HTML としては解釈しない）
    function showManifest(trigger) {
        const source = trigger.parentNode ? trigger.parentNode.querySelector('template[data-manifest-source]') : null;
        if (!source || typeof EvoDialog === 'undefined') return;
        const pre = document.createElement('pre');
        pre.className = 'evo-dialog-pre';
        pre.textContent = source.content.textContent;
        EvoDialog.alert('', trigger.textContent.trim(), null, {node: pre, wide: true, okLabel: EvoDialog.closeLabel});
    }

    function init(form) {
        if (!form || !form.addEventListener || form.getAttribute('data-prop-defaults-bound')) return;
        form.setAttribute('data-prop-defaults-bound', '1');
        const onEdit = function (event) {
            const box = event.target && event.target.closest ? event.target.closest('[data-prop]') : null;
            if (box) update(box);
        };
        form.addEventListener('input', onEdit);
        form.addEventListener('change', onEdit);
        form.addEventListener('click', function (event) {
            const viewer = event.target && event.target.closest ? event.target.closest('[data-manifest-view]') : null;
            if (viewer) {
                showManifest(viewer);
                return;
            }
            const adder = event.target && event.target.closest ? event.target.closest('[data-prop-add-button]') : null;
            if (adder) {
                addPair(adder);
                return;
            }
            const button = event.target && event.target.closest ? event.target.closest('[data-prop-reset]') : null;
            const row = button ? button.closest('tr') : null;
            const box = row ? row.querySelector('[data-prop]') : null;
            if (!box || button.disabled || locked(box)) return;
            reset(box);
            const first = controls(box)[0];
            if (first) first.focus();
        });
    }

    return {init: init};
})();
