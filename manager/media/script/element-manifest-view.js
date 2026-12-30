/**
 * 要素（テンプレート・チャンク・スニペット・プラグイン・モジュール・テンプレート変数）の編集画面の「設定」タブで、
 * 「manifest.json の場所」（[data-manifest-view]）を押すと、manifest.json の中身をダイアログ（EvoDialog）で見せる。読むだけ。
 *
 * 中身は PHP（EvoElementPropertiesForm::render()）が、読んだ文字列をそのまま、場所のボタンの隣の
 * <template data-manifest-source> に埋め込む。ここでは textContent で等幅の <pre> に入れる（HTML としては解釈しない）。
 *
 * 同じタブの「ファイルを上書きする」（[data-element-file-overwrite]）は、確認のあと element_file_overwrite=1 を足して、
 * この画面の保存ボタンを押す。
 *
 * 使い方: EvoElementManifestView.init(document.forms['mutate']);
 */
// var への代入で定義する。シェルの画面遷移で再評価されるため（assets/docs/jquery-migration.md を参照）
var EvoElementManifestView = (function () {
    'use strict';

    function show(trigger) {
        const source = trigger.parentNode ? trigger.parentNode.querySelector('template[data-manifest-source]') : null;
        if (!source || typeof EvoDialog === 'undefined') return;
        const pre = document.createElement('pre');
        pre.className = 'evo-dialog-pre';
        pre.textContent = source.content.textContent;
        EvoDialog.alert('', trigger.textContent.trim(), null, {node: pre, wide: true, okLabel: EvoDialog.closeLabel});
    }

    function overwrite(form, trigger) {
        EvoDialog.confirm(trigger.getAttribute('data-evo-confirm'), '', function (ok) {
            if (!ok) return;
            const field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'element_file_overwrite';
            field.value = '1';
            form.appendChild(field);
            // 入力の不備で送れなかったときは、次の保存に残さない
            form.addEventListener('invalid', function () { field.remove(); }, {capture: true, once: true});
            form.querySelector('#actions .primary a').click();
        });
    }

    function init(form) {
        if (!form || !form.addEventListener || form.getAttribute('data-manifest-view-bound')) return;
        form.setAttribute('data-manifest-view-bound', '1');
        form.addEventListener('click', function (event) {
            const trigger = event.target && event.target.closest ? event.target.closest('[data-manifest-view]') : null;
            if (trigger) show(trigger);
            const button = event.target && event.target.closest ? event.target.closest('[data-element-file-overwrite]') : null;
            if (button) overwrite(form, button);
        });
    }

    return {init: init};
})();
