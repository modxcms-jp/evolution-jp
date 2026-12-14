// 選択の操作。state.selection(選んだファイル名の Set)を書き換えるのは、このモジュールだけ(読むのはどこからでもよい)。
// 範囲の起点(Shift+クリックで範囲を選ぶときの始まりのファイル)もここに持つ。起点の扱いは操作ごとに決まっている:
//
//   操作                     選択                                    起点                                          使う所
//   pick(name, { toggle })   name だけ。toggle なら name を足す・外す  name へ移す                                   クリック・Ctrl+クリック・スペース(足す・外す)
//   extendTo(name)           起点から name まで                      動かさない。無い・一覧に無いときだけ name に   Shift+クリック
//                                                                    してから選ぶ
//   add(names)               今の選択に names を足す                 動かさない                                    Shift+矢印
//   replace(names)           names                                   動かさない                                    囲み選択・右クリック・読み込んだあとの選択・Ctrl+A
//   clear()                  空                                      動かさない                                    読み込みの始め・選択の解除・Esc
//
// どの操作も、書き換えたあとに onChange() を 1 回呼ぶ(一覧のハイライトと選択の帯を直す)。state.selection は同じ Set のまま書き換える。

/**
 * @param {object} ctx
 * @param {object} ctx.state - state.selection を持つ
 * @param {() => string[]} ctx.getOrder - 一覧に描かれているファイル名の並び(範囲を選ぶのに使う)
 * @param {() => void} ctx.onChange - 選択を書き換えるたびに呼ぶ
 */
export function createSelection(ctx) {
    var state = ctx.state;

    // 範囲の起点(ファイル名。無ければ null)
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

    function pick(name, options) {
        if (options && options.toggle) {
            if (state.selection.has(name)) {
                state.selection.delete(name);
            } else {
                state.selection.add(name);
            }
        } else {
            state.selection.clear();
            state.selection.add(name);
        }
        anchor = name;
        ctx.onChange();
    }

    function extendTo(name) {
        if (anchor === null || ctx.getOrder().indexOf(anchor) === -1) {
            anchor = name;
        }
        selectRange(anchor, name);
        ctx.onChange();
    }

    function add(names) {
        names.forEach(function (name) { state.selection.add(name); });
        ctx.onChange();
    }

    function replace(names) {
        state.selection.clear();
        names.forEach(function (name) { state.selection.add(name); });
        ctx.onChange();
    }

    function clear() {
        state.selection.clear();
        ctx.onChange();
    }

    return { pick: pick, extendTo: extendTo, add: add, replace: replace, clear: clear };
}
