/**
 * 要素（テンプレート・チャンク・スニペット・プラグイン・モジュール・テンプレート変数）の編集画面を、
 * 保存の権限が無い人向けに、読み取り専用にする。保存の処理もサーバー側で断るので、これは見た目の整理。
 *
 * - テキスト欄・テキストエリア（textarea と、ボタン・チェック・選択以外の input）は readOnly にする
 * - 選択（select）・チェックボックス・ラジオ・ファイルの選択は readOnly が効かないので disabled にする。
 *   select には readonly の class を付けて、テキスト欄と同じ灰色の地にする
 * - 効く範囲は渡したフォームの中だけ。操作ボタンの領域（.actionButtons。複製・削除・「保存後の動作」の選択など）は除く
 * - あとから作られる欄（パラメーターの表など）と、エディター（TinyMCE など）が置き換えた欄には効かない。
 *   エディターの欄は readonly を引き継がないが、保存ボタンは出ず、保存の処理も断るので書き換えは保存できない
 *
 * 使い方: 読み取り専用で出すときだけ呼ぶ。
 *   EvoElementReadonly.apply(document.forms['mutate']);
 * 読み取り専用にするかどうかは、画面側が manager()->isElementFormReadOnly(種類) で決める（保存ボタンを出す条件も同じ判定）
 * （種類ごとの権限名をこの JS や画面に書かない）
 */
// var への代入で定義する。シェルの画面遷移で再評価されるため（assets/docs/jquery-migration.md を参照）
var EvoElementReadonly = (function () {
    'use strict';

    const SKIP_TYPES = ['hidden', 'submit', 'button', 'image', 'reset'];
    const DISABLE_TYPES = ['checkbox', 'radio', 'file'];

    function apply(form) {
        if (!form || !form.querySelectorAll) return;
        // プロパティの表の「既定値に戻す」「行を足す」ボタン（element-properties.js）も押せなくする
        form.querySelectorAll('[data-prop-reset], [data-prop-add-button]').forEach(function (el) {
            el.disabled = true;
        });
        form.querySelectorAll('textarea, select, input').forEach(function (el) {
            if (el.closest('.actionButtons')) return;
            const tag = el.tagName.toLowerCase();
            const type = (el.getAttribute('type') || 'text').toLowerCase();
            if (tag === 'select') {
                el.disabled = true;
                el.classList.add('readonly');
            } else if (tag === 'input' && DISABLE_TYPES.indexOf(type) !== -1) {
                el.disabled = true;
            } else if (tag === 'textarea' || SKIP_TYPES.indexOf(type) === -1) {
                el.readOnly = true;
            }
        });
    }

    return {apply: apply};
})();
