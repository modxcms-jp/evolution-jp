/**
 * ツリーの行の名前を、その場の入力欄で変える動き。jQuery には依存しない。
 * 持つのは動きだけ（入力欄を出す・確定する・取りやめる）。今の値をどこから取るか・確定したら何をするかは、使う側が rules で渡す（リソースツリーは resource-tree.js、エレメントツリーは element-tree.js）。
 *
 * EvoTreeRename.start(rules)
 * - rules.label: 行の名前の要素。入力欄を出しているあいだ隠す
 * - rules.name: 入力欄の読み上げの名前（「エイリアス」など、変える項目の名前）
 * - rules.value: 入力欄に入れる今の値
 * - rules.commit(value): 確定したとき。保存できたら true、できなかったら false（入力欄を残す）で解決する Promise を返す。
 *   前後の空白を除いた値が空か、今の値と同じなら、呼ばずに取りやめる
 * - rules.done(byKey): 入力欄を閉じたとき（保存できたとき・取りやめたとき）。byKey は Enter か Esc で閉じたとき true
 * 返すものは {focus}。focus() は、保存できなかった理由を見せたあとに、入力欄へ戻る。
 *
 * キー: Enter で確定、Esc で取りやめ。日本語の変換を確定する Enter では、欄を確定しない。
 * 欄の外を押すなどしてフォーカスが外れたら確定する（別のウィンドウへ移ったときは、そのまま残す）。
 * 欄の中のクリック・キーは外へ伝えない（行を押した・行のキー操作・ドラッグの始まりとして扱われないように）
 *
 * EvoTreeRename.bindKey(rules): F2 で名前の変更を始める。対象は、フォーカスのある行。ページのどこにもフォーカスが無ければ、選んでいる行。
 * - rules.pane: ツリーの区画のセレクタ
 * - rules.rows: EvoTree.create() が返したもの
 * - rules.start(node): その行の名前の変更を始める
 */
(function () {
    'use strict';

    if (window.EvoTreeRename) {
        return;
    }

    function start(rules) {
        const input = document.createElement('input');
        // 保存の応答を待っているか・閉じたか
        let saving = false;
        let closed = false;
        // 保存を断られた値
        let refused = null;

        function close(byKey) {
            closed = true;
            input.remove();
            rules.label.hidden = false;
            rules.done(byKey);
        }

        function commit(byKey) {
            const value = input.value.trim();
            if (saving || closed) {
                return;
            }
            // ツリーが描き直されて、欄ごと無くなっていれば、何も送らない
            // 断られた値のまま欄の外を押したときも、同じ警告を繰り返さずに取りやめる
            if (!input.isConnected || value === '' || value === rules.value.trim() || (!byKey && value === refused)) {
                close(byKey);
                return;
            }
            saving = true;
            input.readOnly = true;
            rules.commit(value).then(function (saved) {
                saving = false;
                input.readOnly = false;
                if (saved) {
                    close(byKey);
                } else {
                    refused = value;
                }
            });
        }

        input.type = 'text';
        input.className = 'tree-rename';
        input.value = rules.value;
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('aria-label', rules.name);
        ['click', 'dblclick', 'mousedown', 'contextmenu', 'keydown'].forEach(function (type) {
            input.addEventListener(type, event => event.stopPropagation());
        });
        input.addEventListener('keydown', function (event) {
            // 変換を確定する Enter（Safari は、変換が終わったあとに keyCode 229 で送る）
            if (event.isComposing || event.keyCode === 229) {
                return;
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                commit(true);
            } else if (event.key === 'Escape' && !saving) {
                event.preventDefault();
                close(true);
            }
        });
        input.addEventListener('blur', function () {
            // 別のウィンドウへ移ったときは、戻ったときに続けられるように残す
            // 保存できない理由のダイアログが開いて外れたとき（まだ saving）も残す
            if (document.hasFocus() && !saving) {
                // ツリーの描き直しで欄が外れるとき、Chromium は外す前に blur を出す。外れたあとに確かめて、書きかけの名前を送らない
                setTimeout(() => commit(false), 0);
            }
        });

        rules.label.hidden = true;
        rules.label.after(input);
        input.focus({preventScroll: true});
        input.select();

        return {focus: () => input.focus({preventScroll: true})};
    }

    function bindKey(rules) {
        document.addEventListener('keydown', function (event) {
            const pane = document.querySelector(rules.pane);
            if (event.key !== 'F2' || event.defaultPrevented || event.repeat
                || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
                || !pane
                || document.querySelector('dialog[open], #evoShellModalOverlay:not(.hidden)')) {
                return;
            }
            const active = document.activeElement;
            if (active && active !== document.body && !pane.contains(active)) {
                return;
            }
            const row = active && active.matches('.tree-row') && rules.rows.nodeOf(active) ? active : rules.rows.selectedRow();
            const node = row && row.offsetHeight ? rules.rows.nodeOf(row) : null;
            if (node) {
                event.preventDefault();
                rules.start(node);
            }
        });
    }

    window.EvoTreeRename = {start: start, bindKey: bindKey};
})();
