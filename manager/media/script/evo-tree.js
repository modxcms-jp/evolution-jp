/**
 * 開閉できる行の木（ツリー）の動き。jQuery には依存しない。
 * 持つのは動きだけ（開閉・選んだ見た目・行のクリックの振り分け・行を見せるスクロール）。行が何を表すか、子をどこから取るか、
 * 押したら何をするかは、使う側が rules の関数で渡す（リソースツリーは resource-tree.js）。ドラッグは tree-dnd.js。
 *
 * 行の HTML（1 件を「ノード」と呼ぶ）。子の無いノードには、aria-expanded・.tree-toggle・.tree-children が無い:
 *   <div class="tree-node" data-id="<鍵>">
 *     <div class="tree-row" aria-expanded="false"><img class="tree-toggle"><img class="tree-node-icon"><span class="treeNode">名前</span></div>
 *     <div class="tree-children"></div>
 *   </div>
 * 開いているかは aria-expanded だけが持つ（閉じた .tree-children は shell.css が隠す）。選んでいる行は class の treeNodeSelected
 *
 * EvoTree.create(rules)
 * - rules.pane: 縦にスクロールする箱のセレクター
 * - rules.bar: 箱の上端に貼り付いたボタンの帯のセレクター（行を見せるとき、この下に隠れないようにする）
 * - rules.root: 根の行の入れ物のセレクター
 * - rules.sign(open): ＋－の画像の URL
 * - rules.load(node): 子の行の HTML で解決する Promise を返す
 * - rules.changed(): 開閉が変わったとき。まとめて閉じたときも 1 回
 * - rules.activate(node): 名前を押したとき（このあと、その行を選んだ見た目にする）
 * - rules.menu(node, event): アイコンを押したとき・行を右クリックしたとき
 * 返すものは、最後の return の一覧。node は省けず、無い行（null）を渡してよいのは rowOf()・isOpen()・canOpen()
 */
(function () {
    'use strict';

    if (window.EvoTree) {
        return;
    }

    const SLIDE_MS = 180;

    // 箱を高さ 0 との間で短く広げ縮めする。子の箱では、aria-expanded を変えたあとに呼ぶ（終われば、隠すかは CSS が決める）。
    // fromEmpty: 取得したばかりの行を、高さ 0 から広げる
    // onDone: 動き終わったら呼ぶ（動かさないときもすぐ呼ぶ。途中で別の動きに切り替わったときは呼ばない）
    function slide(box, open, fromEmpty, onDone) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        // 途中から向きを変えるので、動いている最中の値を先に測ってから止める。
        // 閉じるときは CSS がもう隠しているので、測る前に見せる（止めると消えるので、下でもう一度見せる）
        box.style.display = 'block';
        const measured = !fromEmpty && (!open || !!box.slideCancel);
        const from = measured ? box.getBoundingClientRect().height : 0;
        const fromOpacity = measured ? parseFloat(getComputedStyle(box).opacity) : 0;
        if (box.slideCancel) box.slideCancel();

        let timer = null;
        function finish() {
            box.slideCancel();
            if (onDone) onDone();
        }
        function onEnd(e) {
            if (e.target === box && e.propertyName === 'height') finish();
        }
        box.slideCancel = function () {
            clearTimeout(timer);
            box.removeEventListener('transitionend', onEnd);
            box.classList.remove('treeSlide');
            ['display', 'height', 'opacity', 'overflow'].forEach(name => { box.style[name] = ''; });
            delete box.slideCancel;
        };

        box.style.display = 'block';
        const to = open ? box.scrollHeight : 0;
        if (reduce || (from === 0 && to === 0)) {
            finish();
            return;
        }
        box.style.overflow = 'hidden';
        box.style.height = from + 'px';
        box.style.opacity = fromOpacity;
        void box.offsetHeight; // 開始の状態を確定させてから目的の値へ
        box.classList.add('treeSlide');
        box.style.height = to + 'px';
        box.style.opacity = open ? 1 : 0;
        box.addEventListener('transitionend', onEnd);
        // transitionend が来なかったときの保険
        timer = setTimeout(finish, SLIDE_MS + 120);
    }

    // 行のノード。ノードでない行（data-id の無い行）は null
    function nodeOf(row) {
        return row && row.parentNode.dataset.id ? row.parentNode : null;
    }

    // ノードの行。プラグインが別の HTML に替えていれば null
    function rowOf(node) {
        return node ? node.querySelector(':scope > .tree-row') : null;
    }

    // 子の行の入れ物。ノードの直下で、.tree-row の後ろに置く（閉じたときに隠す CSS と同じ決まり）。プラグインが作り直した行では、無いこともある
    function boxOf(node) {
        return node.querySelector(':scope > .tree-children');
    }

    // true・false。開閉できないノードでは null
    function expanded(node) {
        const row = rowOf(node);
        const value = row && boxOf(node) ? row.getAttribute('aria-expanded') : null;
        return value === null ? null : value === 'true';
    }

    function isOpen(node) {
        return expanded(node) === true;
    }

    function isLoading(node) {
        return !!boxOf(node).dataset.loading;
    }

    // 閉じていて、開けるか（子を取得している途中は除く）
    function canOpen(node) {
        return expanded(node) === false && !isLoading(node);
    }

    function create(rules) {
        function setExpanded(node, open) {
            const row = rowOf(node);
            row.setAttribute('aria-expanded', open ? 'true' : 'false');
            const sign = row.querySelector('.tree-toggle');
            if (sign) sign.src = rules.sign(open);
        }

        function openNodes() {
            return Array.from(document.querySelectorAll(rules.root + ' .tree-row[aria-expanded="true"]'), nodeOf).filter(isOpen);
        }

        // 開く。子が描けたら true で解決する（取れなかった・待つ間に閉じられたときは false）
        function open(node) {
            const box = boxOf(node);
            let drawn = Promise.resolve(false);
            setExpanded(node, true);
            if (box.innerHTML !== '') {
                slide(box, true);
                drawn = Promise.resolve(true);
            } else if (!isLoading(node)) {
                // 取得中に開き直したときは、取得を重ねず、応答を待つ
                box.dataset.loading = '1';
                drawn = rules.load(node).then(function (html) {
                    delete box.dataset.loading;
                    box.innerHTML = html;
                    if (!isOpen(node)) {
                        return false;
                    }
                    slide(box, true, true);
                    return true;
                }).catch(function (error) {
                    // 開いた印は残す。閉じて開けば、取り直す
                    delete box.dataset.loading;
                    console.error(error);
                    return false;
                });
            }
            rules.changed();
            return drawn;
        }

        // まとめて閉じる。ほかの閉じるノードの中にあるものは動かさずに閉じた状態にし、いちばん外側だけを動かす
        function close(nodes, onDone) {
            if (!nodes.length) {
                return;
            }
            const closing = new Set(nodes);
            const outer = nodes.filter(function (node) {
                let el = node.parentNode;
                while (el && !closing.has(el)) el = el.parentNode;
                return !el;
            });
            nodes.forEach(node => setExpanded(node, false));
            let rest = outer.length;
            outer.forEach(node => slide(boxOf(node), false, false, function () {
                if (--rest === 0 && onDone) onDone();
            }));
            rules.changed();
        }

        // ノードでない行（「続きを表示」など）を、html の行に替えて広げる。
        // 動くあいだだけ 1 つの箱に入れ、終わったら行を元の並びの中へ戻す
        function replaceRow(row, html, onDone) {
            const batch = document.createElement('div');
            batch.innerHTML = html;
            row.replaceWith(batch);
            slide(batch, true, true, function () {
                // 動いている間にツリーが描き直されていたら、何もしない
                if (batch.parentNode) {
                    batch.replaceWith(...batch.childNodes);
                    onDone();
                }
            });
        }

        function selectedRow() {
            const label = document.querySelector(rules.root + ' .treeNodeSelected');
            return label && label.closest('.tree-row');
        }

        // 行の名前（ノードでない行の .emptyNode でもよい）を選んだ見た目にする
        function select(label) {
            document.querySelectorAll(rules.root + ' .treeNodeSelected').forEach(function (el) {
                el.classList.remove('treeNodeSelected');
                if (!el.classList.contains('emptyNode')) {
                    el.classList.add('treeNode');
                }
            });
            label.classList.remove('treeNode');
            label.classList.add('treeNodeSelected');
        }

        // 行が見えていなければ、縦にスクロールして見せる。
        // scrollIntoView() は使わない（上端に貼り付いた帯の下に隠れる・横のスクロールまで動く）
        function scrollTo(row) {
            const pane = document.querySelector(rules.pane);
            const paneRect = pane.getBoundingClientRect();
            const rowRect = row.getBoundingClientRect();
            const top = paneRect.top + pane.querySelector(rules.bar).offsetHeight;
            if (rowRect.top < top) {
                pane.scrollTop -= top - rowRect.top;
            } else if (rowRect.bottom > paneRect.bottom) {
                pane.scrollTop += rowRect.bottom - paneRect.bottom;
            }
        }

        function onClick(event) {
            const node = nodeOf(event.target.closest('.tree-row'));
            const label = event.target.closest('.treeNode, .treeNodeSelected');
            if (!node) {
                return;
            }
            if (event.target.closest('.tree-toggle')) {
                if (isOpen(node)) {
                    close([node]);
                } else if (expanded(node) === false) {
                    open(node);
                }
            } else if (event.target.closest('.tree-node-icon')) {
                rules.menu(node, event);
            } else if (label) {
                rules.activate(node);
                select(label);
            }
        }

        // 行のどこでもメニューを出す
        function onContextMenu(event) {
            const node = nodeOf(event.target.closest('.tree-row'));
            if (node) {
                rules.menu(node, event);
            }
        }

        // 箱を描いたときに呼ぶ（箱ごと取り替えたら、新しい箱でまた呼ぶ）
        function bind() {
            const pane = document.querySelector(rules.pane);
            pane.addEventListener('click', onClick);
            pane.addEventListener('contextmenu', onContextMenu);
        }

        return {bind, nodeOf, rowOf, boxOf, isOpen, canOpen, isLoading, openNodes, open, close, replaceRow, selectedRow, select, scrollTo};
    }

    window.EvoTree = {create: create};
})();
