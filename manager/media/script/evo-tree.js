/**
 * 開閉できる行の木（ツリー）の動き。jQuery には依存しない。メニューキーの見分けに EvoContextMenu（context-menu.js）を使う。
 * 持つのは動きだけ（開閉・選んだ見た目・行のクリックの振り分け・行を見せるスクロール・フォーカスとキー操作・読み上げの印）。
 * 行が何を表すか、子をどこから取るか、押したら何をするかは、使う側が rules の関数で渡す（リソースツリーは resource-tree.js）。ドラッグは tree-dnd.js。
 *
 * 行の HTML（1 件を「ノード」と呼ぶ）。子の無いノードには、aria-expanded・aria-owns・.tree-toggle・.tree-children が無い:
 *   <div role="tree" aria-label="…">                                     ← .tree-holder を付けた箱の中に置く（tree.css）
 *     <div role="treeitem" aria-expanded="true" aria-owns="treeRoot" tabindex="0">サイト名など（ノードでない行も置ける）</div>
 *     <div id="treeRoot" role="group">                                      ← rules.root
 *       <div class="tree-node" data-id="<鍵>">
 *         <div class="tree-row" role="treeitem" aria-expanded="false" aria-owns="c<鍵>" tabindex="-1">
 *           <span class="tree-toggle" aria-hidden="true"></span><span class="tree-node-icon" aria-hidden="true"><img alt=""></span><span class="treeNode">名前</span></div>
 *         <div id="c<鍵>" class="tree-children" role="group"></div>
 *       </div>
 *     </div>
 *   </div>
 * 開いているかは aria-expanded だけが持つ（閉じた .tree-children を隠すのも、.tree-toggle の向きを変えるのも tree.css）。選んでいる見た目は名前の class の treeNodeSelected。
 * rules.current() の鍵の行には aria-current="page" を付ける（行を描くたびと markCurrent() のとき）。
 * 行の子は、行のすぐ後ろの role="group" に入れる（aria-owns でも結ぶ）。深さは、この入れ子からブラウザーが決めるので aria-level は書かない。
 * キーで移れる行は role="treeitem" の行で、Tab で止まる行は tabindex="0" の 1 つだけ（ほかは -1）。押すのは行の直下の span（名前）
 *
 * キー（行にフォーカスがあるとき。Shift+F10 のほかは、修飾キーと一緒なら何もしない）:
 *   上・下: 見えている前・次の行 / 右: 閉じたノードを開く。開いていれば最初の子へ / 左: 開いたノードを閉じる。ほかは親へ（右から左に書く言語では左右が逆）
 *   Home・End: 最初・最後の行 / Enter・Space: 名前を押したのと同じ / メニューキー・Shift+F10: ブラウザーの contextmenu を受けて rules.menu()
 *
 * EvoTree.create(rules)
 * - rules.pane: 縦にスクロールする箱のセレクター
 * - rules.bar: 箱の上端に貼り付いたボタンの帯のセレクター（行を見せるとき、この下に隠れないようにする）。帯が無ければ省く
 * - rules.root: 根の行の入れ物（role="group"）のセレクター。これを含む role="tree" の要素がツリー
 * - rules.load(node): 子の行の HTML で解決する Promise を返す
 * - rules.loaded(node): 省ける。rules.load() の行を描いたとき
 * - rules.changed(): 開閉が変わったとき。まとめて閉じたときも 1 回
 * - rules.activate(node, event): 名前を押したとき（このあと、その行を選んだ見た目にする。false を返すと、選んだ見た目を変えない）。event は click（Enter・Space では event.detail が 0）
 * - rules.menu(node, at): 省くと、アイコンは名前と同じ動きになり、右クリックはブラウザーのメニューのまま。アイコンを押したとき・行を右クリックしたとき・メニューキー。at は、押した位置 {x, y} か、キーのとき {anchor: 名前の要素}
 * - rules.hasMenu(node): 省ける。false を返した行は、rules.menu を省いたときと同じ動きになる
 * - rules.current(): 今開いている（本文に出ている）ノードの鍵。無ければ null
 * 使う側が行を足したり消したりしたら、そのあとに rowsChanged() を呼ぶ。ページより先に消えるツリーは、消すときに destroy() を呼ぶ
 * ツリーの箱ごと描き直したとき（bind() のあとの最初の setRows()）、フォーカスのあった行が置き換えで消えて body に落ちていれば、その行（無ければ見えている親）へ戻す。
 * ツリーの外へフォーカスが移ったとき・行が残ったままフォーカスが外れたとき（本文の空いた所を押した、など）は、その行を忘れる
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

    // キーで移れる行（ノードの行のほか、サイト名・「続きを表示」などの行）
    const ITEM = '[role="treeitem"]';

    // 行の子の入れ物（行のすぐ後ろの role="group"）。無ければ null
    function groupOf(row) {
        const next = row.nextElementSibling;
        return next && next.matches('[role="group"]') ? next : null;
    }

    // 入れ物を持つ行（入れ物のすぐ前の行）。いちばん外の入れ物では、ツリーの外なので null
    function ownerOf(group) {
        const prev = group.previousElementSibling;
        return prev && prev.matches(ITEM) ? prev : null;
    }

    // 行の入っている入れ物
    function groupAround(el) {
        return el.parentElement.closest('[role="group"]');
    }

    // 親の行。いちばん上の行では null
    function parentRow(row) {
        const group = groupAround(row);
        return group && ownerOf(group);
    }

    // 閉じた行の中にあって、見えていない行か
    function isHidden(row) {
        for (let group = groupAround(row); group; group = groupAround(group)) {
            const owner = ownerOf(group);
            if (owner && owner.getAttribute('aria-expanded') === 'false') {
                return true;
            }
        }
        return false;
    }

    // 行の名前（押すと行を押したのと同じになる部分）。aria-hidden の span（開閉の印・サイト名の行の画像）は名前でない
    function labelOf(row) {
        return row.querySelector(':scope > span:not([aria-hidden])');
    }

    // 行と、その親の行のノードの鍵（近い順）。描き直したあとに同じ行を探すのに使う。ノードでない行は飛ばす
    function keysOf(row) {
        const keys = [];
        for (; row; row = parentRow(row)) {
            const node = nodeOf(row);
            if (node) {
                keys.push(node.dataset.id);
            }
        }
        return keys;
    }

    function create(rules) {
        // 最後にフォーカスのあった行の keysOf()。ツリーの外へ移ったら null
        let lastFocus = null;
        // 箱を描き直した（bind() を呼んだ）あと、まだ行を描いていない
        let rebound = false;

        function setExpanded(node, open) {
            rowOf(node).setAttribute('aria-expanded', open ? 'true' : 'false');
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
                    markCurrent();
                    if (rules.loaded) {
                        rules.loaded(node);
                    }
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
            syncTabStop();
            let rest = outer.length;
            outer.forEach(node => slide(boxOf(node), false, false, function () {
                if (--rest === 0 && onDone) onDone();
            }));
            rules.changed();
        }

        // ノードでない行（「続きを表示」など）を、html の行に替えて広げる。
        // 動くあいだだけ 1 つの箱に入れ、終わったら行を元の並びの中へ戻す
        // Tab で止まる行だったら、増えた最初の行へ移す（フォーカスがあれば、フォーカスも）
        function replaceRow(row, html, onDone) {
            const focused = row === document.activeElement;
            const stop = row.getAttribute('tabindex') === '0';
            const batch = document.createElement('div');
            batch.innerHTML = html;
            row.replaceWith(batch);
            markCurrent();
            const first = batch.querySelector(ITEM);
            if (stop && first) {
                setTabStop(first);
            }
            syncTabStop(focused);
            slide(batch, true, true, function () {
                // 動いている間にツリーが描き直されていたら、何もしない
                if (batch.parentNode) {
                    // 要素を動かすとフォーカスが外れるので、戻す
                    const active = batch.contains(document.activeElement) ? document.activeElement : null;
                    batch.replaceWith(...batch.childNodes);
                    if (active) {
                        active.focus({preventScroll: true});
                    }
                    onDone();
                }
            });
        }

        // 根の行を html で描き直す。Tab で止まる行（とフォーカス）は、同じ鍵の行、無ければ見えている近い親に残す。
        // 箱ごと描き直したあとの最初なら、body に落ちたフォーカスを、最後にフォーカスのあった行へ戻す
        function setRows(html) {
            const root = document.querySelector(rules.root);
            const stop = root.querySelector(ITEM + '[tabindex="0"]');
            let focused = !!stop && stop === document.activeElement;
            let keys = keysOf(stop);
            const active = document.activeElement;
            if (rebound && lastFocus && (!active || active === document.body)) {
                keys = lastFocus;
                focused = true;
            }
            rebound = false;
            root.innerHTML = html;
            markCurrent();
            keys.some(function (key) {
                const row = rowOf(root.querySelector('[data-id="' + CSS.escape(key) + '"]'));
                if (row) {
                    setTabStop(row);
                }
                return !!row;
            });
            syncTabStop(focused);
        }

        function selectedRow() {
            const label = document.querySelector(rules.root + ' .treeNodeSelected');
            return label && label.closest('.tree-row');
        }

        // 行の名前（ノードでない行の .emptyNode でもよい）を選んだ見た目にする
        // フォーカスがツリーの外にあれば、選んだ行を Tab で止まる行にする
        function select(label) {
            document.querySelectorAll(rules.root + ' .treeNodeSelected').forEach(function (el) {
                el.classList.remove('treeNodeSelected');
                if (!el.classList.contains('emptyNode')) {
                    el.classList.add('treeNode');
                }
            });
            label.classList.remove('treeNode');
            label.classList.add('treeNodeSelected');
            const row = label.closest(ITEM);
            if (row && !treeOf().contains(document.activeElement) && !isHidden(row)) {
                setTabStop(row);
            }
        }

        // rules.current() の行に aria-current="page" を付ける（ほかの行からは外す）
        function markCurrent() {
            const key = rules.current();
            const row = key === null ? null : rowOf(document.querySelector(rules.root + ' [data-id="' + CSS.escape(String(key)) + '"]'));
            document.querySelectorAll(rules.root + ' [aria-current]').forEach(function (other) {
                if (other !== row) {
                    other.removeAttribute('aria-current');
                }
            });
            if (row) {
                row.setAttribute('aria-current', 'page');
            }
        }

        function treeOf() {
            return document.querySelector(rules.root).closest('[role="tree"]');
        }

        // 見えている行（閉じた行の中のものを除く）
        function shownRows() {
            return Array.from(treeOf().querySelectorAll(ITEM)).filter(row => !isHidden(row));
        }

        // Tab で止まる行を row の 1 つにする
        function setTabStop(row) {
            treeOf().querySelectorAll(ITEM + '[tabindex="0"]').forEach(function (el) {
                if (el !== row) {
                    el.tabIndex = -1;
                }
            });
            row.tabIndex = 0;
        }

        // Tab で止まる行が閉じた中に隠れた・無くなったら、見えている親へ移す（フォーカスがあれば、フォーカスも）。
        // 親が無ければ、選んでいる行か最初の行。focus: 描き直す前の行にフォーカスがあった（その行へフォーカスを移す）
        function syncTabStop(focus) {
            const stop = treeOf().querySelector(ITEM + '[tabindex="0"]');
            let row = stop;
            while (row && isHidden(row)) {
                row = parentRow(row);
            }
            if (!row) {
                const selected = selectedRow();
                row = selected && !isHidden(selected) ? selected : treeOf().querySelector(ITEM);
            }
            if (!row) {
                return;
            }
            const moveFocus = focus || (row !== stop && stop === document.activeElement);
            setTabStop(row);
            if (moveFocus && row !== document.activeElement) {
                row.focus({preventScroll: true});
            }
        }

        // キーで行へ移る
        function focusRow(row) {
            scrollTo(row);
            setTabStop(row);
            row.focus({preventScroll: true});
        }

        // 行が見えていなければ、縦にスクロールして見せる。
        // scrollIntoView() は使わない（上端に貼り付いた帯の下に隠れる・横のスクロールまで動く）
        function scrollTo(row) {
            const pane = document.querySelector(rules.pane);
            const paneRect = pane.getBoundingClientRect();
            const rowRect = row.getBoundingClientRect();
            const top = paneRect.top + (rules.bar ? pane.querySelector(rules.bar).offsetHeight : 0);
            if (rowRect.top < top) {
                pane.scrollTop -= top - rowRect.top;
            } else if (rowRect.bottom > paneRect.bottom) {
                pane.scrollTop += rowRect.bottom - paneRect.bottom;
            }
        }

        function hasMenu(node) {
            return !!rules.menu && (!rules.hasMenu || rules.hasMenu(node));
        }

        function menu(node, event, at) {
            event.preventDefault();
            // 同じクリック・右クリックが document に届いて、すぐ閉じないようにする
            event.stopPropagation();
            rules.menu(node, at);
        }

        // 押した行へフォーカスを移す（ドラッグできる行では、Firefox が押し下げで移さないことがある）。
        // 箱の空いた所を押したら、Tab で止まる行へ移す（続けて矢印キーで操作できるように）。ボタンの帯と、プラグインが足したリンクや欄では移さない。
        // マウスで移したフォーカスには、:focus-visible の枠が出ない
        function onClick(event) {
            const item = event.target.closest(ITEM);
            if (item && item !== document.activeElement && treeOf().contains(item)) {
                item.focus({preventScroll: true});
            } else if (!item && !event.target.closest((rules.bar ? rules.bar + ', ' : '') + 'a, button, input, select, textarea, label, [tabindex]')) {
                const stop = treeOf().querySelector(ITEM + '[tabindex="0"]');
                if (stop) {
                    stop.focus({preventScroll: true});
                }
            }
            const node = nodeOf(event.target.closest('.tree-row'));
            const label = event.target.closest('.treeNode, .treeNodeSelected')
                || (node && !hasMenu(node) && event.target.closest('.tree-node-icon') ? labelOf(event.target.closest('.tree-row')) : null);
            if (!node) {
                return;
            }
            if (event.target.closest('.tree-toggle')) {
                if (isOpen(node)) {
                    close([node]);
                } else if (expanded(node) === false) {
                    open(node);
                }
            } else if (hasMenu(node) && event.target.closest('.tree-node-icon')) {
                menu(node, event, {x: event.clientX, y: event.clientY});
            } else if (label) {
                if (rules.activate(node, event) !== false) {
                    select(label);
                }
            }
        }

        // 行のどこでもメニューを出す。メニューキー・Shift+F10 の contextmenu は、フォーカスのある行に来る
        function onContextMenu(event) {
            const row = event.target.closest('.tree-row');
            const node = nodeOf(row);
            if (!node || !hasMenu(node)) {
                return;
            }
            const viaKey = EvoContextMenu.isKeyboardContextMenu(event);
            menu(node, event, viaKey ? {anchor: labelOf(row) || row} : {x: event.clientX, y: event.clientY});
        }

        // フォーカスのあった行を覚える（ツリーの外へ移ったら忘れる）。メニューの項目などから戻ってきたときは、また覚える
        function onDocumentFocusIn(event) {
            const root = document.querySelector(rules.root);
            const tree = root && treeOf();
            const row = event.target;
            if (!tree || !tree.contains(row)) {
                lastFocus = null;
            } else if (row.matches(ITEM)) {
                setTabStop(row);
                lastFocus = keysOf(row);
            }
        }

        // 行からフォーカスが外れたあと、行が残っていて、フォーカスがどこにも無ければ（body）忘れる。
        // 行が置き換えで消えたとき（ツリーの読み直し）は覚えたままにし、描き直したあとに戻す
        function onFocusOut(event) {
            const row = event.target;
            if (!row.matches(ITEM)) {
                return;
            }
            setTimeout(function () {
                const active = document.activeElement;
                if (row.isConnected && (!active || active === document.body)) {
                    lastFocus = null;
                }
            }, 0);
        }

        // キーの割り当ては先頭の説明のとおり。文字キーでの頭出しはしない（入力欄の外の文字キーを使う拡張機能とぶつかる）
        function onKeyDown(event) {
            const row = event.target;
            if (!row.matches(ITEM) || !treeOf().contains(row)
                || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.isComposing) {
                return;
            }
            const rtl = getComputedStyle(row).direction === 'rtl';
            const key = rtl ? ({ArrowLeft: 'ArrowRight', ArrowRight: 'ArrowLeft'}[event.key] || event.key) : event.key;
            const node = nodeOf(row);
            let target = null;
            if (key === 'ArrowDown' || key === 'ArrowUp') {
                const list = shownRows();
                target = list[list.indexOf(row) + (key === 'ArrowDown' ? 1 : -1)];
            } else if (key === 'Home' || key === 'End') {
                const list = shownRows();
                target = list[key === 'Home' ? 0 : list.length - 1];
            } else if (key === 'ArrowRight') {
                // 閉じていれば開く（子を取る間は、フォーカスを動かさない）。開いていれば最初の子へ
                if (node && expanded(node) === false) {
                    open(node);
                } else {
                    const group = groupOf(row);
                    target = group && group.querySelector(ITEM);
                }
            } else if (key === 'ArrowLeft') {
                if (node && isOpen(node)) {
                    close([node]);
                } else {
                    target = parentRow(row);
                }
            } else if (key === 'Enter' || key === ' ') {
                const label = labelOf(row);
                // 押しっぱなし（リピート）で、続けて開かない
                if (label && !event.repeat) {
                    label.click();
                }
            } else {
                return;
            }
            event.preventDefault();
            if (target) {
                focusRow(target);
            }
        }

        // 箱を描いたときに呼ぶ（箱ごと取り替えたら、新しい箱でまた呼ぶ）
        function bind() {
            const pane = document.querySelector(rules.pane);
            pane.addEventListener('click', onClick);
            pane.addEventListener('contextmenu', onContextMenu);
            pane.addEventListener('keydown', onKeyDown);
            pane.addEventListener('focusout', onFocusOut);
            rebound = true;
        }

        // 使う側が行を足したり消したりしたあとの、aria-current と Tab で止まる行の合わせ直し
        function rowsChanged() {
            markCurrent();
            syncTabStop();
        }

        document.addEventListener('focusin', onDocumentFocusIn);

        function destroy() {
            document.removeEventListener('focusin', onDocumentFocusIn);
        }

        return {bind, destroy, rowsChanged, nodeOf, rowOf, boxOf, labelOf, isOpen, canOpen, isLoading, openNodes, open, close, replaceRow, setRows, selectedRow, select, markCurrent, scrollTo};
    }

    window.EvoTree = {create: create};
})();
