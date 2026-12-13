// 選択の操作。state.selection(選んだファイル名の Set)を書き換えるのは、このモジュールだけ(読むのはどこからでもよい)。
// 範囲の起点(Shift+クリックで範囲を選ぶときの始まりのファイル)もここに持つ。起点を動かすのは pick() だけ:
//   replace()(囲み選択・右クリック・読み込んだあとの選択)と clear()(読み込みの始め・選択の解除)は起点を動かさない。
// どの操作も、書き換えたあとに onChange() を 1 回呼ぶ(一覧のハイライトと選択の帯を直す)。state.selection は同じ Set のまま書き換える。

/**
 * @param {object} ctx
 * @param {object} ctx.state - state.selection を持つ
 * @param {() => string[]} ctx.getOrder - 一覧に描かれているファイル名の並び(範囲を選ぶのに使う)
 * @param {() => void} ctx.onChange - 選択を書き換えるたびに呼ぶ
 */
export function createSelection(ctx) {
    var state = ctx.state;

    // Shift+クリックの範囲選択の起点(直前に pick() したファイル名)
    var anchor = null;

    function selectRange(fromName, toName) {
        var visible = ctx.getOrder();
        var from = visible.indexOf(fromName);
        var to = visible.indexOf(toName);
        state.selection.clear();
        if (from === -1 || to === -1) {
            state.selection.add(toName);
            return;
        }
        var start = Math.min(from, to);
        var end = Math.max(from, to);
        for (var i = start; i <= end; i++) {
            state.selection.add(visible[i]);
        }
    }

    // 利用者がファイルを 1 つ指して選ぶ操作。range が真で起点があれば、起点から name までを選ぶ。
    // そうでなく toggle が真なら name を足す・外す。どちらでもなければ name だけにする。最後に起点を name にする
    // (keepAnchor が真なら起点を動かさない。Shift+矢印で範囲を伸ばし縮めするとき。ただし起点が無い・今の一覧に無いときは、
    //  fallbackAnchor(無ければ name)を起点にしてから範囲を選ぶ。起点が無いまま、押すたびに移った先の 1 件だけになるのを避ける。
    //  Shift+クリックは keepAnchor を使わず、起点が無ければ今までどおり)
    function pick(name, options) {
        var range = !!(options && options.range);
        var toggle = !!(options && options.toggle);
        var keepAnchor = !!(options && options.keepAnchor);
        if (keepAnchor && (anchor === null || ctx.getOrder().indexOf(anchor) === -1)) {
            anchor = (options && options.fallbackAnchor) || name;
        }
        if (range && anchor) {
            selectRange(anchor, name);
        } else if (toggle) {
            if (state.selection.has(name)) {
                state.selection.delete(name);
            } else {
                state.selection.add(name);
            }
        } else {
            state.selection.clear();
            state.selection.add(name);
        }
        if (!keepAnchor) {
            anchor = name;
        }
        ctx.onChange();
    }

    // 選択を names にする。起点は動かさない(resetAnchor が真なら起点を消す。矢印でフォルダへ移って選択が空になったとき)
    function replace(names, options) {
        if (options && options.resetAnchor) {
            anchor = null;
        }
        state.selection.clear();
        names.forEach(function (name) { state.selection.add(name); });
        ctx.onChange();
    }

    // 選択を空にする。起点は動かさない
    function clear() {
        state.selection.clear();
        ctx.onChange();
    }

    return { pick: pick, replace: replace, clear: clear };
}
