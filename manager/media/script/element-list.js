// エレメントの一覧（a=138〜142）の、まとめての操作の確認と送信。
// 一覧の画面（element_list.static.php）が、帯のボタン（button[data-element-op]）に確認の文（data-confirm。
// {n} は選んだ件数、{category} は選んだカテゴリーの名前）と見出し（data-confirm-title）、送り先（formaction）を持たせる。
// カテゴリーの選択欄（select[data-element-category]）は、選ぶまで「カテゴリーを変更」を押せなくする。
// シェルは画面を開き直すたびにスクリプトを動かし直すので、登録は 1 回だけにする。
if (!window.EvoElementList) {
    window.EvoElementList = {};
    (function () {
        // 画面を開くたびに、選択欄の状態をボタンへ反映する（ブラウザーが戻るで選択欄の値を戻すことがある）
        window.EvoElementList.sync = function () {
            document.querySelectorAll('select[data-element-category]').forEach(function (select) {
                const button = select.form && select.form.querySelector('button[data-element-op="category"]');
                if (button) {
                    button.disabled = select.value === '';
                }
            });
        };

        document.addEventListener('change', function (e) {
            if (e.target instanceof HTMLSelectElement && e.target.hasAttribute('data-element-category')) {
                window.EvoElementList.sync();
            }
        });

        // 選んだ ID は、チェックした行と、ほかのページの分の hidden（data-table.js）の batch[]
        document.addEventListener('click', function (e) {
            const button = window.Evo.closest(e, 'button[data-element-op]');
            if (!button || !button.form) {
                return;
            }
            e.preventDefault();
            const count = Array.from(button.form.querySelectorAll('input[name="batch[]"]')).filter(function (el) {
                return el.type !== 'checkbox' || el.checked;
            }).length;
            if (!count) {
                return;
            }
            let message = String(button.dataset.confirm || '').split('{n}').join(count);
            const select = button.form.querySelector('select[data-element-category]');
            if (select && button.dataset.elementOp === 'category') {
                message = message.split('{category}').join(window.Evo.escapeHtml(select.options[select.selectedIndex].text));
            }
            window.EvoDialog.confirm(message, button.dataset.confirmTitle || '', function (ok) {
                if (ok) {
                    button.form.requestSubmit(button);
                }
            });
        });
    })();
}

if (window.Evo && typeof window.Evo.ready === 'function') {
    window.Evo.ready(window.EvoElementList.sync);
}
