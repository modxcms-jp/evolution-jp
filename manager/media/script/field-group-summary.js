/**
 * 投稿画面の、閉じた欄のまとまり（details[data-field-group]）の見出しに、中にある欄の名前を並べる。
 *
 * まとまりの中で見えている欄の行（data-field）から作る。ManagerManager などが隠した・移した欄は出ず、変えた名前はそのまま出る。
 * 出す所は、見出しの中の [data-group-summary]。使い方は assets/docs/jquery-migration.md の「編集画面の行と data-field 属性」
 */
(function () {
    'use strict';

    // 欄の名前。欄が見えていなければ空文字。shown は、まとまりの中の見えている入力欄（親の行ごと隠れた、入れ子の欄は入らない）
    function fieldName(row, shown) {
        const title = Evo.fieldPart(row.dataset.field, 'title');
        return title && shown.some(el => el.closest('[data-field]') === row) ? title.textContent.trim() : '';
    }

    function refresh() {
        document.querySelectorAll('details[data-field-group] > summary [data-group-summary]').forEach(function (output) {
            const group = output.closest('details');
            const rows = group.querySelectorAll('[data-field]:not([data-field=""])');
            const shown = Evo.shownFieldControls(group);
            output.textContent = Array.from(rows, row => fieldName(row, shown)).filter(Boolean).join(' ・ ');
        });
    }

    // シェルは画面を開き直すたびにこのスクリプトを動かし直すので、document への登録は 1 回だけにする
    if (!window.EvoFieldGroupSummary) {
        window.EvoFieldGroupSummary = true;
        // 欄を隠す・移す・名前を変える処理のあと（Evo.hideEmptyFieldGroups()）
        document.addEventListener('evo:fieldgroups', refresh);
    }

    // このスクリプトはフォームより前で読まれる
    Evo.ready(refresh);
})();
